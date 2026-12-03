<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت هویت‌های یکتای کاربران.
 *
 * حساب اصلی همچنان کاربر استاندارد وردپرس است. این کلاس فقط نگاشت
 * هویت‌های قابل ورود مانند شماره همراه را به wp_users مدیریت می‌کند.
 */
class GFCB_User_Identity {

    public const TYPE_MOBILE = 'mobile';
    public const TYPE_EMAIL  = 'email';

    /**
     * اطلاعات تماس مشخصات کاربری، فقط برای اطلاع‌رسانی.
     * این متد اثبات مالکیت شماره یا مجوز ورود محسوب نمی‌شود.
     */
    public static function notification_contact(
        int $user_id,
        string $channel
    ): string {
        if (
            $user_id <= 0
            || ! in_array( $channel, [ 'email', 'sms' ], true )
        ) {
            return '';
        }

        $user = get_userdata( $user_id );

        if (
            ! $user
            || ! is_user_member_of_blog(
                $user_id,
                get_current_blog_id()
            )
        ) {
            return '';
        }

        if ( $channel === 'email' ) {
            return self::normalize_email(
                (string) $user->user_email
            );
        }

        $identity = self::get_for_user(
            $user_id,
            self::TYPE_MOBILE
        );

        $raw_mobile = $identity
            ? $identity->identity_value
            : get_user_meta(
                $user_id,
                'gfcb_mobile',
                true
            );

        return is_string( $raw_mobile )
            ? self::normalize_mobile( $raw_mobile )
            : '';
    }

    /**
     * انواع هویت پشتیبانی‌شده.
     *
     * @return string[]
     */
    public static function allowed_types(): array {
        return [
            self::TYPE_MOBILE,
            self::TYPE_EMAIL,
        ];
    }

    /**
     * تبدیل ارقام فارسی و عربی به انگلیسی.
     */
    public static function normalize_digits( string $value ): string {
        return strtr(
            $value,
            [
                '۰' => '0',
                '۱' => '1',
                '۲' => '2',
                '۳' => '3',
                '۴' => '4',
                '۵' => '5',
                '۶' => '6',
                '۷' => '7',
                '۸' => '8',
                '۹' => '9',
                '٠' => '0',
                '١' => '1',
                '٢' => '2',
                '٣' => '3',
                '٤' => '4',
                '٥' => '5',
                '٦' => '6',
                '٧' => '7',
                '٨' => '8',
                '٩' => '9',
            ]
        );
    }

    /**
     * عادی‌سازی شماره همراه ایران به فرمت 09xxxxxxxxx.
     *
     * در صورت نامعتبر بودن، رشته خالی برمی‌گرداند.
     */
    public static function normalize_mobile( string $mobile ): string {
        $mobile = self::normalize_digits( trim( $mobile ) );
        $mobile = preg_replace( '/[\s().-]+/u', '', $mobile );

        if ( ! is_string( $mobile ) ) {
            return '';
        }

        if (
            preg_match(
                '/^(?:\+98|0098|98)(0?9[0-9]{9})$/D',
                $mobile,
                $match
            )
        ) {
            $mobile = $match[1];
        }

        if ( preg_match( '/^9[0-9]{9}$/D', $mobile ) ) {
            $mobile = '0' . $mobile;
        }

        return preg_match( '/^09[0-9]{9}$/D', $mobile ) === 1
            ? $mobile
            : '';
    }

    /**
     * عادی‌سازی ایمیل.
     *
     * در صورت نامعتبر بودن، رشته خالی برمی‌گرداند.
     */
    public static function normalize_email( string $email ): string {
        $email = strtolower(
            trim(
                sanitize_email( $email )
            )
        );

        if (
            $email === ''
            || ! is_email( $email )
        ) {
            return '';
        }

        return $email;
    }

    /**
     * عادی‌سازی هویت براساس نوع آن.
     */
    public static function normalize(
        string $type,
        string $value
    ): string {
        $type = sanitize_key( $type );

        if ( $type === self::TYPE_MOBILE ) {
            return self::normalize_mobile( $value );
        }

        if ( $type === self::TYPE_EMAIL ) {
            return self::normalize_email( $value );
        }

        return '';
    }

    /**
     * Hash ثابت هویت برای Unique Index و جست‌وجوی دقیق.
     */
    public static function identity_hash(
        string $type,
        string $normalized_value
    ): string {
        return hash(
            'sha256',
            sanitize_key( $type )
                . '|'
                . $normalized_value
        );
    }

    /**
     * دریافت هویت مشخص یک کاربر.
     */
    public static function get_for_user(
        int $user_id,
        string $type
    ): ?object {
        global $wpdb;

        $user_id = absint( $user_id );
        $type    = sanitize_key( $type );

        if (
            $user_id <= 0
            || ! in_array( $type, self::allowed_types(), true )
        ) {
            return null;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::user_identities_table() . '
                 WHERE user_id = %d
                   AND identity_type = %s
                 LIMIT 1',
                $user_id,
                $type
            )
        );

        return is_object( $row ) ? $row : null;
    }

    /**
     * دریافت هویت با مقدار عادی‌سازی‌شده.
     */
    public static function find(
        string $type,
        string $value,
        bool $verified_only = false
    ): ?object {
        global $wpdb;

        $type       = sanitize_key( $type );
        $normalized = self::normalize( $type, $value );

        if (
            $normalized === ''
            || ! in_array( $type, self::allowed_types(), true )
        ) {
            return null;
        }

        $sql = 'SELECT i.*
                FROM ' . GFCB_DB::user_identities_table() . ' AS i
                INNER JOIN ' . $wpdb->users . ' AS u ON u.ID = i.user_id
                WHERE i.identity_type = %s
                  AND i.identity_hash = %s';

        $params = [
            $type,
            self::identity_hash( $type, $normalized ),
        ];

        if ( $verified_only ) {
            $sql .= ' AND i.is_verified = 1';
        }

        $sql .= ' LIMIT 1';

        $row = $wpdb->get_row(
            $wpdb->prepare(
                $sql,
                $params
            )
        );

        return is_object( $row ) ? $row : null;
    }

    /**
     * دریافت شناسه کاربر از هویت تأییدشده.
     */
    public static function find_verified_user_id(
        string $type,
        string $value
    ): int {
        $identity = self::find(
            $type,
            $value,
            true
        );

        if ( ! $identity ) {
            return 0;
        }

        $user_id = absint(
            $identity->user_id ?? 0
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return 0;
        }

        return $user_id;
    }

    /**
     * ثبت اولین هویت تأییدشده کاربر.
     *
     * اگر کاربر از قبل هویتی از همین نوع داشته باشد، این متد آن را
     * جایگزین نمی‌کند. تغییر هویت باید با replace_verified() انجام شود.
     *
     * @return object|WP_Error
     */
    public static function claim_verified(
        int $user_id,
        string $type,
        string $value,
        bool $is_primary = true
    ) {
        return self::persist_verified(
            $user_id,
            $type,
            $value,
            $is_primary,
            false
        );
    }

    public static function replace_verified_email(
        int $user_id,
        string $email
    ) {
        return self::persist_verified(
            $user_id,
            self::TYPE_EMAIL,
            $email,
            true,
            true
        );
    }

    public static function admin_replace_mobile(
        int $user_id,
        string $mobile
    ) {
        if (
            ! current_user_can( 'manage_options' )
            || ! current_user_can( 'edit_user', $user_id )
        ) {
            return new WP_Error(
                'gfcb_identity_admin_access',
                'اجازه تغییر شماره این حساب را ندارید.'
            );
        }

        $mobile = self::normalize_mobile( $mobile );

        if ( $mobile === '' ) {
            return new WP_Error(
                'gfcb_identity_admin_mobile',
                'شماره همراه معتبر نیست.'
            );
        }

        $old = self::get_for_user( $user_id, self::TYPE_MOBILE );
        $changed = ! $old
            || (string) $old->identity_value !== $mobile;

        $result = self::persist_verified(
            $user_id,
            self::TYPE_MOBILE,
            $mobile,
            true,
            true
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        if ( $changed ) {
            WP_Session_Tokens::get_instance( $user_id )->destroy_all();
            GFCB_Auth_Challenge::invalidate_user_challenges( $user_id );
        }

        update_user_meta( $user_id, 'gfcb_mobile', $mobile );
        update_user_meta( $user_id, 'billing_phone', $mobile );

        if (
            (string) get_user_meta( $user_id, 'gfcb_mobile', true ) !== $mobile
            || (string) get_user_meta( $user_id, 'billing_phone', true ) !== $mobile
        ) {
            return new WP_Error(
                'gfcb_identity_metadata_mismatch',
                'شماره ورود ثبت شد، اما هماهنگ‌سازی مشخصات کاربر کامل نشد؛ دوباره ذخیره کنید.'
            );
        }

        return $result;
    }

    public static function deleted_user( int $user_id ): void {
        foreach ( self::allowed_types() as $type ) {
            self::delete_for_user( $user_id, $type );
        }

        GFCB_Auth_Challenge::invalidate_user_challenges( $user_id );
    }



    /**
     * ثبت یا جایگزینی اتمیک هویت تأییدشده.
     *
     * @return object|WP_Error
     */
    private static function persist_verified(
        int $user_id,
        string $type,
        string $value,
        bool $is_primary,
        bool $allow_replace
    ) {
        global $wpdb;

        $user_id = absint( $user_id );
        $type    = sanitize_key( $type );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_identity_user_not_found',
                __( 'حساب کاربری معتبر نیست.', 'gfcb' )
            );
        }

        if ( ! in_array( $type, self::allowed_types(), true ) ) {
            return new WP_Error(
                'gfcb_identity_type_invalid',
                __( 'نوع هویت معتبر نیست.', 'gfcb' )
            );
        }

        $normalized = self::normalize(
            $type,
            $value
        );

        if ( $normalized === '' ) {
            return new WP_Error(
                'gfcb_identity_value_invalid',
                $type === self::TYPE_MOBILE
                    ? __( 'شماره همراه معتبر نیست.', 'gfcb' )
                    : __( 'نشانی ایمیل معتبر نیست.', 'gfcb' )
            );
        }

        $table         = GFCB_DB::user_identities_table();
        $identity_hash = self::identity_hash(
            $type,
            $normalized
        );
        $now = current_time( 'mysql' );

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'gfcb_identity_begin_failed',
                'شروع ذخیره امن هویت انجام نشد. دوباره تلاش کنید.'
            );
        }

        try {
            /*
             * ابتدا مقصد قفل می‌شود تا دو درخواست هم‌زمان نتوانند
             * یک هویت را برای دو حساب متفاوت ثبت کنند.
             */
            $target_identity = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE identity_type = %s
                       AND identity_hash = %s
                     LIMIT 1
                     FOR UPDATE",
                    $type,
                    $identity_hash
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException(
                    'identity_target_read_failed'
                );
            }

            if (
                $target_identity
                && (int) $target_identity->user_id !== $user_id
            ) {
                $target_owner_id = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT ID FROM {$wpdb->users}
                         WHERE ID = %d
                         LIMIT 1
                         FOR UPDATE",
                        (int) $target_identity->user_id
                    )
                );

                if ( $wpdb->last_error !== '' ) {
                    throw new RuntimeException(
                        'identity_target_owner_read_failed'
                    );
                }

                if ( (int) $target_owner_id > 0 ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_identity_already_in_use',
                        $type === self::TYPE_MOBILE
                            ? __( 'این شماره همراه قبلاً برای حساب دیگری ثبت شده است.', 'gfcb' )
                            : __( 'این ایمیل قبلاً برای حساب دیگری ثبت شده است.', 'gfcb' )
                    );
                }

                $orphan_deleted = $wpdb->delete(
                    $table,
                    [
                        'id' => (int) $target_identity->id,
                        'user_id' => (int) $target_identity->user_id,
                        'identity_type' => $type,
                        'identity_hash' => $identity_hash,
                    ],
                    [ '%d', '%d', '%s', '%s' ]
                );

                if ( $orphan_deleted !== 1 ) {
                    throw new RuntimeException(
                        'identity_orphan_release_failed'
                    );
                }

                $target_identity = null;
            }

            /*
             * هویت فعلی همین نوع برای کاربر نیز قفل می‌شود.
             */
            $current_identity = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE user_id = %d
                       AND identity_type = %s
                     LIMIT 1
                     FOR UPDATE",
                    $user_id,
                    $type
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException(
                    'identity_current_read_failed'
                );
            }

            if (
                $current_identity
                && (string) $current_identity->identity_hash !== $identity_hash
                && ! $allow_replace
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_identity_already_assigned',
                    __( 'برای این حساب قبلاً یک هویت از همین نوع ثبت شده است.', 'gfcb' )
                );
            }

            if ( $current_identity ) {
                $updated = $wpdb->update(
                    $table,
                    [
                        'identity_value' => $normalized,
                        'identity_hash'  => $identity_hash,
                        'is_primary'     => $is_primary ? 1 : 0,
                        'is_verified'    => 1,
                        'verified_at'    => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        'id' => (int) $current_identity->id,
                    ],
                    [
                        '%s',
                        '%s',
                        '%d',
                        '%d',
                        '%s',
                        '%s',
                    ],
                    [
                        '%d',
                    ]
                );

                if ( $updated === false ) {
                    throw new RuntimeException(
                        'identity_update_failed'
                    );
                }

                $identity_id = (int) $current_identity->id;
            } elseif ( $target_identity ) {
                /*
                 * این حالت برای Retry همان عملیات است؛ مقصد از قبل
                 * متعلق به همین کاربر است.
                 */
                $updated = $wpdb->update(
                    $table,
                    [
                        'identity_value' => $normalized,
                        'is_primary'     => $is_primary ? 1 : 0,
                        'is_verified'    => 1,
                        'verified_at'    => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        'id' => (int) $target_identity->id,
                    ],
                    [
                        '%s',
                        '%d',
                        '%d',
                        '%s',
                        '%s',
                    ],
                    [
                        '%d',
                    ]
                );

                if ( $updated === false ) {
                    throw new RuntimeException(
                        'identity_retry_update_failed'
                    );
                }

                $identity_id = (int) $target_identity->id;
            } else {
                $inserted = $wpdb->insert(
                    $table,
                    [
                        'user_id'        => $user_id,
                        'identity_type'  => $type,
                        'identity_value' => $normalized,
                        'identity_hash'  => $identity_hash,
                        'is_primary'     => $is_primary ? 1 : 0,
                        'is_verified'    => 1,
                        'verified_at'    => $now,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ],
                    [
                        '%d',
                        '%s',
                        '%s',
                        '%s',
                        '%d',
                        '%d',
                        '%s',
                        '%s',
                        '%s',
                    ]
                );

                if ( $inserted !== 1 ) {
                    throw new RuntimeException(
                        'identity_insert_failed'
                    );
                }

                $identity_id = (int) $wpdb->insert_id;
            }

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException(
                    'identity_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            $db_error = (string) $wpdb->last_error;
            $wpdb->query( 'ROLLBACK' );

            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    'identity',
                    'ثبت هویت کاربر ناموفق بود.',
                    [
                        'user_id'  => $user_id,
                        'type'     => $type,
                        'error'    => $exception->getMessage(),
                        'db_error' => $db_error,
                    ]
                );
            }

            return new WP_Error(
                'gfcb_identity_database_error',
                __( 'ثبت هویت کاربر انجام نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }

        $identity = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE id = %d
                 LIMIT 1",
                $identity_id
            )
        );

        if ( ! is_object( $identity ) ) {
            return new WP_Error(
                'gfcb_identity_not_found_after_save',
                __( 'هویت ذخیره شد، اما بازیابی آن انجام نشد.', 'gfcb' )
            );
        }

        return $identity;
    }

    /**
     * حذف هویت کاربر.
     *
     * این متد نباید برای تغییر شماره همراه استفاده شود. تغییر شماره
     * باید پس از OTP معتبر از replace_verified() عبور کند.
     *
     * @return true|WP_Error
     */
    public static function delete_for_user(
        int $user_id,
        string $type
    ) {
        global $wpdb;

        $user_id = absint( $user_id );
        $type    = sanitize_key( $type );

        if (
            $user_id <= 0
            || ! in_array( $type, self::allowed_types(), true )
        ) {
            return new WP_Error(
                'gfcb_identity_delete_invalid',
                __( 'اطلاعات حذف هویت معتبر نیست.', 'gfcb' )
            );
        }

        $deleted = $wpdb->delete(
            GFCB_DB::user_identities_table(),
            [
                'user_id'       => $user_id,
                'identity_type' => $type,
            ],
            [
                '%d',
                '%s',
            ]
        );

        if ( $deleted === false ) {
            return new WP_Error(
                'gfcb_identity_delete_failed',
                __( 'حذف هویت کاربر انجام نشد.', 'gfcb' )
            );
        }

        return true;
    }
}