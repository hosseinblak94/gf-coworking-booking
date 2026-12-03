<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت Challengeهای احراز هویت.
 *
 * این کلاس ارسال پیامک را انجام نمی‌دهد. وظیفه آن ایجاد، نگهداری،
 * بررسی و مصرف اتمیک Challenge است. ارسال پیام در لایه احراز هویت
 * و از طریق GFCB_SMS انجام خواهد شد.
 */
class GFCB_Auth_Challenge {

    public const PURPOSE_LOGIN              = 'login';
    public const PURPOSE_REGISTER           = 'register';
    public const PURPOSE_PASSWORD_RESET     = 'password_reset';
    public const PURPOSE_MOBILE_CHANGE      = 'mobile_change';
    public const PURPOSE_EMAIL_CHANGE       = 'email_change';
    public const PURPOSE_EMAIL_VERIFY       = 'email_verify';
    public const PURPOSE_RESERVATION_VERIFY = 'reservation_verify';
    public const PURPOSE_RESERVATION_CLAIM  = 'reservation_claim';

    private const DEFAULT_TTL_SECONDS        = 300;
    private const DEFAULT_RESEND_SECONDS     = 60;
    private const DEFAULT_MAX_ATTEMPTS       = 5;
    private const DESTINATION_WINDOW_SECONDS = 600;
    private const IP_WINDOW_SECONDS          = 600;
    private const DESTINATION_WINDOW_LIMIT   = 5;
    private const IP_WINDOW_LIMIT            = 15;

    /**
     * Purposeهای مجاز.
     *
     * @return string[]
     */
    public static function allowed_purposes(): array {
        return [
            self::PURPOSE_LOGIN,
            self::PURPOSE_REGISTER,
            self::PURPOSE_PASSWORD_RESET,
            self::PURPOSE_MOBILE_CHANGE,
            self::PURPOSE_EMAIL_CHANGE,
            self::PURPOSE_EMAIL_VERIFY,
            self::PURPOSE_RESERVATION_VERIFY,
            self::PURPOSE_RESERVATION_CLAIM,
        ];
    }

    /**
     * ایجاد Challenge جدید.
     *
     * مقدار code فقط برای ارسال فوری به سرویس پیامک برگردانده می‌شود
     * و نباید در Log، Option، Session یا خروجی عمومی ذخیره شود.
     *
     * @return array|WP_Error
     */
    public static function create(
        string $purpose,
        string $destination_type,
        string $destination,
        array $args = []
    ) {
        global $wpdb;

        $purpose = sanitize_key( $purpose );

        if (
            ! in_array(
                $purpose,
                self::allowed_purposes(),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_challenge_invalid_purpose',
                __( 'عملیات احراز هویت معتبر نیست.', 'gfcb' )
            );
        }

        $destination_type = sanitize_key(
            $destination_type
        );

        if (
            ! in_array(
                $destination_type,
                GFCB_User_Identity::allowed_types(),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_challenge_invalid_destination_type',
                __( 'نوع مقصد کد تأیید معتبر نیست.', 'gfcb' )
            );
        }

        $normalized_destination = GFCB_User_Identity::normalize(
            $destination_type,
            $destination
        );

        if ( $normalized_destination === '' ) {
            return new WP_Error(
                'gfcb_challenge_invalid_destination',
                $destination_type === GFCB_User_Identity::TYPE_MOBILE
                    ? __( 'شماره همراه معتبر نیست.', 'gfcb' )
                    : __( 'نشانی ایمیل معتبر نیست.', 'gfcb' )
            );
        }

        $user_id = absint(
            $args['user_id'] ?? 0
        );

        if (
            $user_id > 0
            && ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_challenge_invalid_user',
                __( 'حساب کاربری معتبر نیست.', 'gfcb' )
            );
        }

        $ttl = self::bounded_integer(
            $args['ttl'] ?? self::DEFAULT_TTL_SECONDS,
            60,
            1800,
            self::DEFAULT_TTL_SECONDS
        );

        $resend_after = self::bounded_integer(
            $args['resend_after'] ?? self::DEFAULT_RESEND_SECONDS,
            30,
            600,
            self::DEFAULT_RESEND_SECONDS
        );

        $max_attempts = self::bounded_integer(
            $args['max_attempts'] ?? self::DEFAULT_MAX_ATTEMPTS,
            3,
            10,
            self::DEFAULT_MAX_ATTEMPTS
        );

        $operation_key = trim(
            (string) (
                $args['operation_key'] ?? ''
            )
        );

        $destination_hash = GFCB_User_Identity::identity_hash(
            $destination_type,
            $normalized_destination
        );

        $ip_hash = self::request_ip_hash();

        $rate_limit = self::check_rate_limit(
            $purpose,
            $destination_hash,
            $ip_hash
        );

        if ( is_wp_error( $rate_limit ) ) {
            return $rate_limit;
        }

        $table = GFCB_DB::auth_challenges_table();

        $now_timestamp = time();
        $now            = gmdate(
            'Y-m-d H:i:s',
            $now_timestamp
        );

        $expires_at = gmdate(
            'Y-m-d H:i:s',
            $now_timestamp + $ttl
        );

        $resend_available_at = gmdate(
            'Y-m-d H:i:s',
            $now_timestamp + $resend_after
        );

        try {
            $token = self::generate_token();
            $code  = self::generate_code();
        } catch ( Throwable $exception ) {
            return new WP_Error(
                'gfcb_challenge_random_failure',
                __( 'ساخت کد امنیتی انجام نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }

        $token_hash = self::token_hash(
            $token
        );

        $code_hash = wp_hash_password(
            $code
        );

        $operation_key_hash = $operation_key !== ''
            ? self::operation_key_hash(
                $purpose,
                $operation_key
            )
            : null;

        $destination_masked = self::mask_destination(
            $destination_type,
            $normalized_destination
        );

        $user_agent_hash = self::request_user_agent_hash();

        $wpdb->query( 'START TRANSACTION' );

        try {
            /*
             * آخرین Challenge مقصد قفل می‌شود تا درخواست‌های هم‌زمان
             * نتوانند فاصله ارسال مجدد را دور بزنند.
             */
            $latest = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE purpose = %s
                       AND destination_type = %s
                       AND destination_hash = %s
                       AND consumed_at IS NULL
                     ORDER BY id DESC
                     LIMIT 1
                     FOR UPDATE",
                    $purpose,
                    $destination_type,
                    $destination_hash
                )
            );

            if (
                $latest
                && empty( $latest->verified_at )
                && ! empty( $latest->resend_available_at )
            ) {
                $resend_timestamp = strtotime(
                    (string) $latest->resend_available_at . ' UTC'
                );

                if (
                    $resend_timestamp !== false
                    && $resend_timestamp > $now_timestamp
                ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_challenge_resend_too_soon',
                        __( 'برای ارسال دوباره کد کمی صبر کنید.', 'gfcb' ),
                        [
                            'retry_after' => max(
                                1,
                                $resend_timestamp - $now_timestamp
                            ),
                        ]
                    );
                }
            }

            /*
             * Challengeهای قبلی همان مقصد و Purpose باطل می‌شوند.
             * بنابراین در هر لحظه فقط آخرین کد معتبر است.
             */
            $invalidated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table}
                     SET consumed_at = %s,
                         updated_at = %s
                     WHERE purpose = %s
                       AND destination_type = %s
                       AND destination_hash = %s
                       AND consumed_at IS NULL",
                    $now,
                    $now,
                    $purpose,
                    $destination_type,
                    $destination_hash
                )
            );

            if ( $invalidated === false ) {
                throw new RuntimeException(
                    'invalidate_previous_challenges_failed'
                );
            }

            $inserted = $wpdb->insert(
                $table,
                [
                    'challenge_token_hash' => $token_hash,
                    'purpose'              => $purpose,
                    'destination_type'     => $destination_type,
                    'destination_hash'     => $destination_hash,
                    'destination_masked'   => $destination_masked,
                    'user_id'              => $user_id,
                    'code_hash'            => $code_hash,
                    'operation_key_hash'   => $operation_key_hash,
                    'attempts'             => 0,
                    'max_attempts'         => $max_attempts,
                    'send_count'           => 1,
                    'last_sent_at'         => $now,
                    'expires_at'            => $expires_at,
                    'resend_available_at'  => $resend_available_at,
                    'verified_at'           => null,
                    'consumed_at'           => null,
                    'request_ip_hash'       => $ip_hash ?: null,
                    'user_agent_hash'       => $user_agent_hash ?: null,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ],
                [
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%d',
                    '%d',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'insert_challenge_failed'
                );
            }

            $challenge_id = (int) $wpdb->insert_id;

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    'auth',
                    'ایجاد Challenge احراز هویت ناموفق بود.',
                    [
                        'purpose'          => $purpose,
                        'destination_type' => $destination_type,
                        'user_id'          => $user_id,
                        'error'            => $exception->getMessage(),
                        'db_error'         => (string) $wpdb->last_error,
                    ]
                );
            }

            return new WP_Error(
                'gfcb_challenge_database_error',
                __( 'ارسال کد تأیید آماده نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }

        return [
            'id'             => $challenge_id,
            'token'          => $token,
            'code'           => $code,
            'purpose'        => $purpose,
            'destination'    => $normalized_destination,
            'masked'         => $destination_masked,
            'expires_in'     => $ttl,
            'resend_after'   => $resend_after,
            'max_attempts'   => $max_attempts,
        ];
    }

    /**
     * بررسی کد و علامت‌گذاری Challenge به‌عنوان تأییدشده.
     *
     * Verify به‌تنهایی Challenge را مصرف نمی‌کند. عملیات نهایی مانند
     * ورود یا ثبت‌نام باید بلافاصله consume() را فراخوانی کند.
     *
     * @return object|WP_Error
     */
    public static function verify(
        string $token,
        string $code,
        string $purpose,
        string $operation_key = ''
    ) {
        global $wpdb;

        $token = trim( $token );
        $code  = GFCB_User_Identity::normalize_digits(
            trim( $code )
        );

        $purpose = sanitize_key(
            $purpose
        );

        if (
            $token === ''
            || ! preg_match( '/^\d{6}$/', $code )
            || ! in_array(
                $purpose,
                self::allowed_purposes(),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_challenge_verify_invalid_input',
                __( 'کد تأیید یا درخواست معتبر نیست.', 'gfcb' )
            );
        }

        $table = GFCB_DB::auth_challenges_table();
        $now   = gmdate( 'Y-m-d H:i:s' );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $challenge = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE challenge_token_hash = %s
                     LIMIT 1
                     FOR UPDATE",
                    self::token_hash( $token )
                )
            );

            $validation = self::validate_locked_challenge(
                $challenge,
                $purpose,
                $operation_key,
                false
            );

            if ( is_wp_error( $validation ) ) {
                $wpdb->query( 'ROLLBACK' );
                return $validation;
            }

            if ( ! empty( $challenge->verified_at ) ) {
                $wpdb->query( 'COMMIT' );
                return $challenge;
            }

            $attempts     = (int) $challenge->attempts;
            $max_attempts = (int) $challenge->max_attempts;

            if ( $attempts >= $max_attempts ) {
                self::invalidate_locked(
                    (int) $challenge->id,
                    $now
                );

                $wpdb->query( 'COMMIT' );

                return new WP_Error(
                    'gfcb_challenge_attempts_exceeded',
                    __( 'تعداد تلاش‌های مجاز به پایان رسیده است. کد جدید دریافت کنید.', 'gfcb' )
                );
            }

            if (
                ! wp_check_password(
                    $code,
                    (string) $challenge->code_hash
                )
            ) {
                $new_attempts = $attempts + 1;

                $updated = $wpdb->update(
                    $table,
                    [
                        'attempts'   => $new_attempts,
                        'updated_at' => $now,
                    ],
                    [
                        'id' => (int) $challenge->id,
                    ],
                    [
                        '%d',
                        '%s',
                    ],
                    [
                        '%d',
                    ]
                );

                if ( $updated === false ) {
                    throw new RuntimeException(
                        'challenge_attempt_update_failed'
                    );
                }

                if ( $new_attempts >= $max_attempts ) {
                    self::invalidate_locked(
                        (int) $challenge->id,
                        $now
                    );
                }

                $wpdb->query( 'COMMIT' );

                return new WP_Error(
                    'gfcb_challenge_code_invalid',
                    __( 'کد تأیید نادرست است.', 'gfcb' ),
                    [
                        'remaining_attempts' => max(
                            0,
                            $max_attempts - $new_attempts
                        ),
                    ]
                );
            }

            $updated = $wpdb->update(
                $table,
                [
                    'verified_at' => $now,
                    'updated_at'  => $now,
                ],
                [
                    'id' => (int) $challenge->id,
                ],
                [
                    '%s',
                    '%s',
                ],
                [
                    '%d',
                ]
            );

            if ( $updated === false ) {
                throw new RuntimeException(
                    'challenge_verify_update_failed'
                );
            }

            $challenge->verified_at = $now;
            $challenge->updated_at  = $now;

            $wpdb->query( 'COMMIT' );

            return $challenge;
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_database_error(
                'verify',
                $purpose,
                $exception
            );

            return new WP_Error(
                'gfcb_challenge_verify_database_error',
                __( 'بررسی کد تأیید انجام نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }
    }

    /**
     * مصرف اتمیک Challenge تأییدشده.
     *
     * @return object|WP_Error
     */
    public static function consume(
        string $token,
        string $purpose,
        string $operation_key = '',
        int $expected_user_id = 0
    ) {
        global $wpdb;

        $token   = trim( $token );
        $purpose = sanitize_key( $purpose );

        if (
            $token === ''
            || ! in_array(
                $purpose,
                self::allowed_purposes(),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_challenge_consume_invalid_input',
                __( 'درخواست تأیید معتبر نیست.', 'gfcb' )
            );
        }

        $table = GFCB_DB::auth_challenges_table();
        $now   = gmdate( 'Y-m-d H:i:s' );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $challenge = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE challenge_token_hash = %s
                     LIMIT 1
                     FOR UPDATE",
                    self::token_hash( $token )
                )
            );

            $validation = self::validate_locked_challenge(
                $challenge,
                $purpose,
                $operation_key,
                true
            );

            if ( is_wp_error( $validation ) ) {
                $wpdb->query( 'ROLLBACK' );
                return $validation;
            }

            $expected_user_id = absint(
                $expected_user_id
            );

            if (
                $expected_user_id > 0
                && (int) $challenge->user_id !== $expected_user_id
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_challenge_user_mismatch',
                    __( 'کد تأیید متعلق به این حساب نیست.', 'gfcb' )
                );
            }

            $updated = $wpdb->update(
                $table,
                [
                    'consumed_at' => $now,
                    'updated_at'  => $now,
                ],
                [
                    'id'          => (int) $challenge->id,
                    'consumed_at' => null,
                ],
                [
                    '%s',
                    '%s',
                ],
                [
                    '%d',
                    null,
                ]
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'challenge_consume_conflict'
                );
            }

            $challenge->consumed_at = $now;
            $challenge->updated_at  = $now;

            $wpdb->query( 'COMMIT' );

            return $challenge;
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_database_error(
                'consume',
                $purpose,
                $exception
            );

            return new WP_Error(
                'gfcb_challenge_consume_database_error',
                __( 'مصرف کد تأیید انجام نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }
    }

    /**
     * ابطال Challenge؛ برای نمونه پس از خطای ارسال پیامک.
     *
     * @return true|WP_Error
     */
    public static function invalidate(
        string $token
    ) {
        global $wpdb;

        $token = trim( $token );

        if ( $token === '' ) {
            return new WP_Error(
                'gfcb_challenge_invalidate_invalid_token',
                __( 'شناسه Challenge معتبر نیست.', 'gfcb' )
            );
        }

        $now = gmdate( 'Y-m-d H:i:s' );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::auth_challenges_table() . '
                 SET consumed_at = %s,
                     updated_at = %s
                 WHERE challenge_token_hash = %s
                   AND consumed_at IS NULL',
                $now,
                $now,
                self::token_hash( $token )
            )
        );

        if ( $updated === false ) {
            return new WP_Error(
                'gfcb_challenge_invalidate_failed',
                __( 'ابطال کد تأیید انجام نشد.', 'gfcb' )
            );
        }

        return true;
    }

    /**
     * ابطال تمام Challengeهای فعال یک کاربر.
     *
     * برای تغییر رمز، موبایل یا ایمیل استفاده می‌شود تا Challengeهای
     * قبلی پس از تغییر اطلاعات امنیتی قابل استفاده نباشند.
     *
     * @return int|WP_Error
     */
    public static function invalidate_user_challenges(
        int $user_id
    ) {
        global $wpdb;

        $user_id = absint( $user_id );

        if ( $user_id <= 0 ) {
            return new WP_Error(
                'gfcb_challenge_invalidate_user_invalid',
                __( 'شناسه کاربر برای ابطال Challenge معتبر نیست.', 'gfcb' )
            );
        }

        $now = gmdate(
            'Y-m-d H:i:s'
        );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::auth_challenges_table() . '
                 SET consumed_at = %s,
                     updated_at = %s
                 WHERE user_id = %d
                   AND consumed_at IS NULL',
                $now,
                $now,
                $user_id
            )
        );

        if ( $updated === false ) {
            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    'auth',
                    'ابطال Challengeهای فعال کاربر ناموفق بود.',
                    [
                        'user_id'  => $user_id,
                        'db_error' => (string) $wpdb->last_error,
                    ]
                );
            }

            return new WP_Error(
                'gfcb_challenge_invalidate_user_failed',
                __( 'ابطال درخواست‌های امنیتی قبلی انجام نشد.', 'gfcb' )
            );
        }

        return (int) $updated;
    }


    /**
     * پاک‌سازی Challengeهای قدیمی.
     */
    public static function cleanup(
        int $retention_days = 7
    ): int {
        global $wpdb;

        $retention_days = self::bounded_integer(
            $retention_days,
            1,
            90,
            7
        );

        $before = gmdate(
            'Y-m-d H:i:s',
            time() - ( $retention_days * DAY_IN_SECONDS )
        );

        $deleted = $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM ' . GFCB_DB::auth_challenges_table() . '
                 WHERE expires_at < %s
                   AND (
                       consumed_at IS NOT NULL
                       OR verified_at IS NULL
                   )',
                $before
            )
        );

        return $deleted === false
            ? 0
            : (int) $deleted;
    }

    /**
     * اعتبارسنجی Challenge قفل‌شده.
     *
     * @return true|WP_Error
     */
    private static function validate_locked_challenge(
        $challenge,
        string $purpose,
        string $operation_key,
        bool $require_verified
    ) {
        if ( ! is_object( $challenge ) ) {
            return new WP_Error(
                'gfcb_challenge_not_found',
                __( 'کد تأیید یافت نشد یا منقضی شده است.', 'gfcb' )
            );
        }

        if ( (string) $challenge->purpose !== $purpose ) {
            return new WP_Error(
                'gfcb_challenge_purpose_mismatch',
                __( 'کد تأیید برای این عملیات صادر نشده است.', 'gfcb' )
            );
        }

        if ( ! empty( $challenge->consumed_at ) ) {
            return new WP_Error(
                'gfcb_challenge_already_consumed',
                __( 'این کد تأیید قبلاً استفاده شده است.', 'gfcb' )
            );
        }

        $expires_timestamp = strtotime(
            (string) $challenge->expires_at . ' UTC'
        );

        if (
            $expires_timestamp === false
            || $expires_timestamp <= time()
        ) {
            return new WP_Error(
                'gfcb_challenge_expired',
                __( 'زمان استفاده از کد تأیید به پایان رسیده است.', 'gfcb' )
            );
        }

        $stored_operation_hash = trim(
            (string) (
                $challenge->operation_key_hash ?? ''
            )
        );

        if ( $stored_operation_hash !== '' ) {
            if ( trim( $operation_key ) === '' ) {
                return new WP_Error(
                    'gfcb_challenge_operation_required',
                    __( 'اطلاعات عملیات تأیید ناقص است.', 'gfcb' )
                );
            }

            $expected_operation_hash = self::operation_key_hash(
                $purpose,
                $operation_key
            );

            if (
                ! hash_equals(
                    $stored_operation_hash,
                    $expected_operation_hash
                )
            ) {
                return new WP_Error(
                    'gfcb_challenge_operation_mismatch',
                    __( 'کد تأیید متعلق به این عملیات نیست.', 'gfcb' )
                );
            }
        } elseif ( trim( $operation_key ) !== '' ) {
            return new WP_Error(
                'gfcb_challenge_operation_mismatch',
                __( 'کد تأیید متعلق به این عملیات نیست.', 'gfcb' )
            );
        }

        if (
            $require_verified
            && empty( $challenge->verified_at )
        ) {
            return new WP_Error(
                'gfcb_challenge_not_verified',
                __( 'کد تأیید هنوز بررسی نشده است.', 'gfcb' )
            );
        }

        return true;
    }

    /**
     * کنترل محدودیت ارسال براساس مقصد و IP.
     *
     * @return true|WP_Error
     */
    private static function check_rate_limit(
        string $purpose,
        string $destination_hash,
        string $ip_hash
    ) {
        global $wpdb;

        $table = GFCB_DB::auth_challenges_table();

        $destination_from = gmdate(
            'Y-m-d H:i:s',
            time() - self::DESTINATION_WINDOW_SECONDS
        );

        $destination_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$table}
                 WHERE purpose = %s
                   AND destination_hash = %s
                   AND created_at >= %s",
                $purpose,
                $destination_hash,
                $destination_from
            )
        );

        if (
            $destination_count
            >= self::DESTINATION_WINDOW_LIMIT
        ) {
            return new WP_Error(
                'gfcb_challenge_destination_rate_limit',
                __( 'تعداد درخواست‌های کد تأیید زیاد است. کمی بعد تلاش کنید.', 'gfcb' ),
                [
                    'retry_after' => self::DESTINATION_WINDOW_SECONDS,
                ]
            );
        }

        if ( $ip_hash !== '' ) {
            $ip_from = gmdate(
                'Y-m-d H:i:s',
                time() - self::IP_WINDOW_SECONDS
            );

            $ip_count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$table}
                     WHERE request_ip_hash = %s
                       AND created_at >= %s",
                    $ip_hash,
                    $ip_from
                )
            );

            if ( $ip_count >= self::IP_WINDOW_LIMIT ) {
                return new WP_Error(
                    'gfcb_challenge_ip_rate_limit',
                    __( 'تعداد درخواست‌ها از این اتصال زیاد است. کمی بعد تلاش کنید.', 'gfcb' ),
                    [
                        'retry_after' => self::IP_WINDOW_SECONDS,
                    ]
                );
            }
        }

        return true;
    }

    /**
     * ابطال رکوردی که قبلاً با FOR UPDATE قفل شده است.
     */
    private static function invalidate_locked(
        int $challenge_id,
        string $now
    ): void {
        global $wpdb;

        $updated = $wpdb->update(
            GFCB_DB::auth_challenges_table(),
            [
                'consumed_at' => $now,
                'updated_at'  => $now,
            ],
            [
                'id' => $challenge_id,
            ],
            [
                '%s',
                '%s',
            ],
            [
                '%d',
            ]
        );

        if ( $updated === false ) {
            throw new RuntimeException(
                'invalidate_locked_challenge_failed'
            );
        }
    }

    /**
     * Token عمومی Challenge.
     */
    private static function generate_token(): string {
        return rtrim(
            strtr(
                base64_encode(
                    random_bytes( 32 )
                ),
                '+/',
                '-_'
            ),
            '='
        );
    }

    /**
     * کد شش‌رقمی.
     */
    private static function generate_code(): string {
        return str_pad(
            (string) random_int(
                0,
                999999
            ),
            6,
            '0',
            STR_PAD_LEFT
        );
    }

    /**
     * Hash کردن Token عمومی.
     */
    private static function token_hash(
        string $token
    ): string {
        return hash(
            'sha256',
            $token
        );
    }

    /**
     * اتصال Challenge به عملیات مشخص.
     */
    private static function operation_key_hash(
        string $purpose,
        string $operation_key
    ): string {
        return hash(
            'sha256',
            sanitize_key( $purpose )
                . '|'
                . trim( $operation_key )
        );
    }

    /**
     * Mask مقصد برای نمایش عمومی.
     */
    private static function mask_destination(
        string $type,
        string $destination
    ): string {
        if (
            $type === GFCB_User_Identity::TYPE_MOBILE
            && strlen( $destination ) === 11
        ) {
            return substr( $destination, 0, 4 )
                . '***'
                . substr( $destination, -4 );
        }

        if (
            $type === GFCB_User_Identity::TYPE_EMAIL
            && str_contains( $destination, '@' )
        ) {
            [ $local, $domain ] = array_pad(
                explode( '@', $destination, 2 ),
                2,
                ''
            );

            $visible = mb_substr(
                $local,
                0,
                min( 2, mb_strlen( $local ) )
            );

            return $visible . '***@' . $domain;
        }

        return '***';
    }

    /**
     * Hash پایدار IP درخواست.
     */
    private static function request_ip_hash(): string {
        $ip = isset( $_SERVER['REMOTE_ADDR'] )
            ? sanitize_text_field(
                wp_unslash(
                    $_SERVER['REMOTE_ADDR']
                )
            )
            : '';

        if (
            $ip === ''
            || filter_var(
                $ip,
                FILTER_VALIDATE_IP
            ) === false
        ) {
            return '';
        }

        return hash_hmac(
            'sha256',
            $ip,
            wp_salt( 'auth' )
        );
    }

    /**
     * Hash User-Agent بدون ذخیره مقدار خام.
     */
    private static function request_user_agent_hash(): string {
        $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] )
            ? sanitize_text_field(
                wp_unslash(
                    $_SERVER['HTTP_USER_AGENT']
                )
            )
            : '';

        if ( $user_agent === '' ) {
            return '';
        }

        return hash_hmac(
            'sha256',
            $user_agent,
            wp_salt( 'auth' )
        );
    }

    /**
     * محدود کردن مقدار عددی به بازه مجاز.
     */
    private static function bounded_integer(
        $value,
        int $minimum,
        int $maximum,
        int $default
    ): int {
        $value = absint( $value );

        if (
            $value < $minimum
            || $value > $maximum
        ) {
            return $default;
        }

        return $value;
    }

    /**
     * ثبت خطای دیتابیس بدون ثبت Token، کد یا مقصد.
     */
    private static function log_database_error(
        string $operation,
        string $purpose,
        Throwable $exception
    ): void {
        global $wpdb;

        if ( ! class_exists( 'GFCB_Logger' ) ) {
            return;
        }

        GFCB_Logger::error(
            'auth',
            'عملیات Challenge احراز هویت ناموفق بود.',
            [
                'operation' => $operation,
                'purpose'   => $purpose,
                'error'     => $exception->getMessage(),
                'db_error'  => (string) $wpdb->last_error,
            ]
        );
    }
}