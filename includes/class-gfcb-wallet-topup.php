<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GFCB_Wallet_Topup {

    public const STATUS_PENDING   = 'pending';
    public const STATUS_VERIFIED  = 'verified';
    public const STATUS_FAILED    = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    public static function init(): void {
        add_action(
            'admin_post_gfcb_wallet_topup_start',
            [ __CLASS__, 'start' ]
        );

        add_action(
            'template_redirect',
            [ __CLASS__, 'maybe_handle_callback' ],
            1
        );
    }

    public static function start(): void {
        if (
            strtoupper(
                (string) (
                    $_SERVER['REQUEST_METHOD']
                    ?? ''
                )
            ) !== 'POST'
        ) {
            wp_die(
                'شروع شارژ کیف پول فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [
                    'response' => 405,
                ]
            );
        }

        if ( ! is_user_logged_in() ) {
            auth_redirect();
        }

        check_admin_referer(
            'gfcb_wallet_topup_start',
            'gfcb_wallet_topup_nonce'
        );

        $user_id = get_current_user_id();

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::module_enabled(
                'wallet'
            )
        ) {
            self::redirect_wallet(
                'error',
                'ماژول کیف پول غیرفعال است.'
            );
        }

        $amount = self::normalize_amount(
            $_POST['amount'] ?? 0
        );

        $limits = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::wallet_topup_limits()
            : [
                'minimum' => 10000,
                'maximum' => 50000000,
            ];

        $minimum = (float) $limits['minimum'];
        $maximum = (float) $limits['maximum'];

        if (
            $amount < $minimum
            || $amount > $maximum
        ) {
            self::redirect_wallet(
                'error',
                sprintf(
                    'مبلغ شارژ باید بین %s و %s تومان باشد.',
                    number_format_i18n( $minimum ),
                    number_format_i18n( $maximum )
                )
            );
        }

        $account = GFCB_Wallet::get_account(
            $user_id,
            GFCB_Wallet::CURRENCY_IRT,
            true
        );

        if ( ! $account ) {
            self::redirect_wallet(
                'error',
                'کیف پول کاربر قابل ایجاد نیست.'
            );
        }

        $gateway = GFCB_Payment_Controller::get_gateway();

        if ( ! $gateway ) {
            self::redirect_wallet(
                'error',
                'درگاه پرداخت در دسترس نیست.'
            );
        }

        $request_id = sanitize_text_field(
            wp_unslash(
                $_POST['gfcb_topup_request_id'] ?? ''
            )
        );

        $idempotency_key = self::request_key(
            $user_id,
            $request_id
        );

        if ( $idempotency_key === '' ) {
            self::redirect_wallet(
                'error',
                'شناسه فرم شارژ معتبر نیست؛ صفحه کیف پول را تازه و فرم جدید را ارسال کنید.'
            );
        }

        global $wpdb;

        $table = GFCB_DB::wallet_topups_table();

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE idempotency_key = %s
                 LIMIT 1",
                $idempotency_key
            )
        );

        if ( $existing ) {
            if (
                abs(
                    (float) $existing->amount
                    - $amount
                ) > 0.00001
            ) {
                self::redirect_wallet(
                    'error',
                    'این شناسه فرم قبلاً با مبلغ دیگری استفاده شده است؛ صفحه را تازه کنید.'
                );
            }

            if (
                (string) $existing->status
                === self::STATUS_VERIFIED
            ) {
                if (
                    ! self::ledger_matches(
                        $existing,
                        self::read_ledger(
                            (int) $existing->id
                        )
                    )
                ) {
                    self::log_error(
                        (int) $existing->id,
                        'verified_topup_ledger_mismatch'
                    );

                    self::redirect_wallet(
                        'error',
                        'وضعیت شارژ و دفتر مالی مطابقت ندارند؛ مدیر باید بررسی کند.'
                    );
                }

                self::redirect_wallet(
                    'success',
                    'این شارژ قبلاً تأیید و در دفتر مالی ثبت شده است.'
                );
            }

            self::redirect_wallet(
                'error',
                'این درخواست قبلاً ارسال شده است؛ پیش از تلاش جدید، وضعیت درخواست قبلی را بررسی کنید.'
            );
        }

        $topup_number = self::generate_number();
        $now = current_time( 'mysql' );
        $source_url = GFCB_Account_Shortcode::account_url(
            'wallet'
        );

        $inserted = $wpdb->insert(
            $table,
            [
                'topup_number'   => $topup_number,
                'wallet_id'      => (int) $account->id,
                'user_id'        => $user_id,
                'gateway'        => $gateway->id(),
                'authority'      => null,
                'ref_id'         => null,
                'amount'         => $amount,
                'currency'       => GFCB_Wallet::CURRENCY_IRT,
                'status'         => self::STATUS_PENDING,
                'gateway_status' => null,
                'source_url'     => $source_url,
                'idempotency_key'=> $idempotency_key,
                'created_at'     => $now,
                'updated_at'     => $now,
                'verified_at'    => null,
                'failed_at'      => null,
            ]
        );

        if ( $inserted !== 1 ) {
            self::redirect_wallet(
                'error',
                'ثبت درخواست شارژ انجام نشد.'
            );
        }

        $topup_id = (int) $wpdb->insert_id;

        $result = $gateway->request(
            $topup_id,
            $amount,
            [
                'callback_url' => self::callback_url(
                    $topup_id,
                    $gateway->id()
                ),
                'description' => 'شارژ کیف پول '
                    . $topup_number,
                'email' => wp_get_current_user()->user_email,
            ]
        );

        if (
            empty( $result['ok'] )
            || empty( $result['redirect_url'] )
            || empty( $result['authority'] )
        ) {
            $wpdb->update(
                $table,
                [
                    'status' => self::STATUS_FAILED,
                    'gateway_status' => sanitize_text_field(
                        $result['error'] ?? 'request_failed'
                    ),
                    'failed_at' => current_time( 'mysql' ),
                    'updated_at'=> current_time( 'mysql' ),
                ],
                [
                    'id' => $topup_id,
                ]
            );

            self::redirect_wallet(
                'error',
                $result['error']
                    ?? 'اتصال به درگاه انجام نشد.'
            );
        }

        $authority = sanitize_text_field(
            (string) $result['authority']
        );

        $gateway_redirect_url = esc_url_raw(
            (string) $result['redirect_url'],
            [
                'https',
                'http',
            ]
        );

        if (
            $authority === ''
            || strlen(
                $authority
            ) > 191
            || $gateway_redirect_url === ''
            || ! wp_parse_url(
                $gateway_redirect_url,
                PHP_URL_HOST
            )
        ) {
            self::log_error(
                $topup_id,
                'wallet_topup_gateway_response_invalid'
            );

            self::redirect_wallet(
                'error',
                'اطلاعات انتقال به درگاه معتبر نیست.'
            );
        }

        $authority_saved = $wpdb->update(
            $table,
            [
                'authority' => $authority,
                'updated_at' => current_time( 'mysql' ),
            ],
            [
                'id' => $topup_id,
                'status' => self::STATUS_PENDING,
            ]
        );

        if ( $authority_saved !== 1 ) {
            self::log_error(
                $topup_id,
                'wallet_topup_authority_save_failed'
            );

            self::redirect_wallet(
                'error',
                'ذخیره شناسه درگاه انجام نشد؛ انتقال به درگاه متوقف شد.'
            );
        }

        /*
         * URL درگاه خارجی است؛ wp_safe_redirect آن را به Host سایت
         * محدود می‌کند. URL قبلاً توسط Gateway تولید و Validate شده است.
         */
        wp_redirect(
            $gateway_redirect_url,
            302,
            'GFCB Wallet Topup'
        );

        exit;
    }

    public static function maybe_handle_callback(): void {
        $get = wp_unslash( $_GET );
        $post = wp_unslash( $_POST );

        if (
            (
                $get['gfcb_wallet_callback']
                ?? $post['gfcb_wallet_callback']
                ?? ''
            ) !== '1'
        ) {
            return;
        }

        foreach ( $post as $key => $value ) {
            if (
                array_key_exists( $key, $get )
                && $get[ $key ] !== $value
            ) {
                self::redirect_wallet(
                    'error',
                    'پارامترهای بازگشت از درگاه متناقض است.'
                );
            }
        }

        $query = array_merge( $get, $post );
        $raw_id = $query['topup_id'] ?? null;

        if (
            ! is_scalar( $raw_id )
            || is_bool( $raw_id )
            || ! preg_match(
                '/^[1-9][0-9]*$/D',
                (string) $raw_id
            )
        ) {
            self::redirect_wallet(
                'error',
                'شناسه درخواست شارژ معتبر نیست.'
            );
        }

        $topup_id = (int) $raw_id;

        global $wpdb;

        $table = GFCB_DB::wallet_topups_table();

        $topup = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE id = %d
                 LIMIT 1",
                $topup_id
            )
        );

        if (
            ! $topup
            || ! self::callback_matches(
                $topup,
                $query
            )
        ) {
            self::redirect_wallet(
                'error',
                'شناسه درگاه یا Authority بازگشتی با درخواست شارژ مطابقت ندارد.'
            );
        }

        if (
            (string) $topup->currency
                !== GFCB_Wallet::CURRENCY_IRT
            || ! is_finite(
                (float) $topup->amount
            )
            || (float) $topup->amount <= 0
            || (int) $topup->user_id <= 0
            || (int) $topup->wallet_id <= 0
        ) {
            self::log_error(
                $topup_id,
                'wallet_topup_record_invalid'
            );

            self::redirect_wallet(
                'error',
                'اطلاعات مالی شارژ معتبر نیست؛ مدیر باید بررسی کند.'
            );
        }

        if (
            (string) $topup->status
            === self::STATUS_VERIFIED
        ) {
            if (
                ! self::ledger_matches(
                    $topup,
                    self::read_ledger(
                        $topup_id
                    )
                )
            ) {
                self::log_error(
                    $topup_id,
                    'verified_topup_ledger_mismatch'
                );

                self::redirect_wallet(
                    'error',
                    'وضعیت شارژ و دفتر مالی مطابقت ندارند؛ مدیر باید بررسی کند.'
                );
            }

            self::redirect_wallet(
                'success',
                'شارژ کیف پول قبلاً تأیید و در دفتر مالی ثبت شده است.'
            );
        }

        if (
            (string) $topup->status
            !== self::STATUS_PENDING
        ) {
            self::redirect_wallet(
                'error',
                'این درخواست شارژ در وضعیت قابل پردازش نیست؛ در صورت برداشت بانکی با پشتیبانی تماس بگیرید.'
            );
        }

        $gateway_id = (string) $topup->gateway;

        $gateway = GFCB_Payment_Controller::get_gateway(
            $gateway_id
        );

        if ( ! $gateway ) {
            self::redirect_wallet(
                'error',
                'درگاه پرداخت قابل بازیابی نیست.'
            );
        }

        try {
            $verify_result = $gateway->verify(
                $query,
                (float) $topup->amount
            );
        } catch ( Throwable $exception ) {
            self::log_error(
                $topup_id,
                'gateway_verification_exception'
            );

            self::redirect_wallet(
                'error',
                'ارتباط تأیید پرداخت کامل نشد؛ وضعیت نهایی شارژ را در کیف پول بررسی کنید.'
            );
        }

        if (
            empty(
                $verify_result['ok']
            )
        ) {
            $wpdb->update(
                $table,
                [
                    'gateway_status' => sanitize_text_field(
                        (string) (
                            $verify_result['error']
                            ?? 'verify_failed'
                        )
                    ),
                    'updated_at' => current_time( 'mysql' ),
                ],
                [
                    'id' => $topup_id,
                    'status' => self::STATUS_PENDING,
                    'gateway' => $gateway_id,
                    'authority' => (string) $topup->authority,
                ]
            );

            self::log_error(
                $topup_id,
                'gateway_verification_not_confirmed'
            );

            self::redirect_wallet(
                'error',
                'تأیید این پاسخ کامل نشد؛ وضعیت نهایی شارژ و موجودی را در کیف پول بررسی کنید. درخواست نهایی‌نشده برای بررسی مجدد حفظ می‌شود.'
            );
        }

        $ref_id = sanitize_text_field(
            (string) (
                $verify_result['ref_id'] ?? ''
            )
        );

        if ( $ref_id === '' ) {
            self::log_error(
                $topup_id,
                'gateway_reference_missing'
            );

            self::redirect_wallet(
                'error',
                'مرجع تأیید بانکی دریافت نشد؛ درخواست نیازمند بررسی است.'
            );
        }

        if (
            false === $wpdb->query(
                'START TRANSACTION'
            )
        ) {
            self::log_error(
                $topup_id,
                'wallet_topup_transaction_start_failed'
            );

            self::redirect_wallet(
                'error',
                'ثبت مالی شروع نشد؛ وضعیت پرداخت باید بررسی شود.'
            );
        }

        $already_verified = false;

        try {
            $locked = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $topup_id
                )
            );

            if (
                ! $locked
                || ! self::callback_matches(
                    $locked,
                    $query
                )
                || (int) $locked->user_id
                    !== (int) $topup->user_id
                || (int) $locked->wallet_id
                    !== (int) $topup->wallet_id
                || (string) $locked->currency
                    !== (string) $topup->currency
                || (float) $locked->amount
                    !== (float) $topup->amount
            ) {
                throw new RuntimeException(
                    'wallet_topup_locked_record_changed'
                );
            }

            if (
                (string) $locked->status
                === self::STATUS_VERIFIED
            ) {
                if (
                    ! self::ledger_matches(
                        $locked,
                        self::read_ledger(
                            $topup_id,
                            true
                        )
                    )
                ) {
                    throw new RuntimeException(
                        'wallet_topup_verified_ledger_mismatch'
                    );
                }

                $already_verified = true;

            } else {
                if (
                    (string) $locked->status
                    !== self::STATUS_PENDING
                ) {
                    throw new RuntimeException(
                        'wallet_topup_status_invalid'
                    );
                }

                $transaction = GFCB_Wallet::credit_in_transaction(
                    (int) $locked->user_id,
                    (float) $locked->amount,
                    GFCB_Wallet::FUND_WITHDRAWABLE,
                    GFCB_Wallet::TYPE_CHARGE,
                    [
                        'idempotency_key' => 'wallet-topup-credit-'
                            . $topup_id,
                        'reference' => $ref_id,
                        'description' => 'شارژ کیف پول از درگاه',
                    ]
                );

                if (
                    is_wp_error(
                        $transaction
                    )
                    || ! is_object(
                        $transaction
                    )
                ) {
                    throw new RuntimeException(
                        'wallet_topup_credit_failed'
                    );
                }

                $expected = clone $locked;
                $expected->ref_id = $ref_id;

                if (
                    ! self::ledger_matches(
                        $expected,
                        $transaction
                    )
                ) {
                    throw new RuntimeException(
                        'wallet_topup_credit_ledger_mismatch'
                    );
                }

                $updated = $wpdb->update(
                    $table,
                    [
                        'ref_id' => $ref_id,
                        'status' => self::STATUS_VERIFIED,
                        'gateway_status' => sanitize_text_field(
                            (string) (
                                $verify_result['status']
                                ?? 'verified'
                            )
                        ),
                        'verified_at' => current_time( 'mysql' ),
                        'failed_at' => null,
                        'updated_at' => current_time( 'mysql' ),
                    ],
                    [
                        'id' => $topup_id,
                        'status' => self::STATUS_PENDING,
                    ]
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'wallet_topup_update_conflict'
                    );
                }
            }

            if (
                false === $wpdb->query(
                    'COMMIT'
                )
            ) {
                throw new RuntimeException(
                    'wallet_topup_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query(
                'ROLLBACK'
            );

            self::log_error(
                $topup_id,
                $exception->getMessage()
            );

            self::redirect_wallet(
                'error',
                'ثبت نهایی شارژ قطعی نشد؛ در صورت برداشت بانکی، وضعیت درخواست و Ledger باید توسط مدیر بررسی شود.'
            );
        }

        if ( ! $already_verified ) {
            try {
                do_action(
                    'gfcb_wallet_topup_verified',
                    $topup_id,
                    (int) $topup->user_id
                );
            } catch ( Throwable $exception ) {
                self::log_error(
                    $topup_id,
                    'wallet_topup_post_commit_hook_failed'
                );
            }
        }

        self::redirect_wallet(
            'success',
            $already_verified
                ? 'شارژ قبلاً در دفتر مالی ثبت شده است.'
                : 'شارژ کیف پول با موفقیت انجام شد.'
        );
    }

    private static function callback_url(
        int $topup_id,
        string $gateway_id
    ): string {
        return add_query_arg(
            [
                'gfcb_wallet_callback' => 1,
                'topup_id'             => $topup_id,
                'gateway'              => $gateway_id,
            ],
            home_url( '/' )
        );
    }

    private static function redirect_wallet(
        string $status,
        string $message
    ): void {
        $url = class_exists( 'GFCB_Account_Shortcode' )
            ? GFCB_Account_Shortcode::account_url(
                'wallet',
                [
                    'gfcb_topup_status' => sanitize_key(
                        $status
                    ),
                    'gfcb_topup_message' => sanitize_text_field(
                        $message
                    ),
                ]
            )
            : home_url( '/' );

        wp_safe_redirect(
            $url
        );

        exit;
    }

    public static function normalize_amount(
        $value
    ): float {
        return GFCB_Wallet::parse_user_amount(
            $value
        );
    }

    public static function request_key(
        int $user_id,
        string $request_id
    ): string {
        $request_id = strtolower(
            trim(
                $request_id
            )
        );

        if (
            $user_id <= 0
            || ! preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $request_id
            )
        ) {
            return '';
        }

        return hash(
            'sha256',
            'wallet-topup|'
                . $user_id
                . '|'
                . $request_id
        );
    }

    public static function callback_matches(
        object $topup,
        array $query
    ): bool {
        $aliases = [
            'zarinpal' => [
                'Authority',
                'authority',
            ],
            'zibal' => [
                'trackId',
                'track_id',
            ],
            'sadad' => [
                'token',
                'Token',
            ],
            'parsian' => [
                'Token',
                'token',
            ],
        ];

        $gateway = (string) (
            $topup->gateway ?? ''
        );

        $raw_id = $query['topup_id'] ?? null;

        if (
            ! is_scalar(
                $raw_id
            )
            || is_bool(
                $raw_id
            )
            || ! preg_match(
                '/^[1-9][0-9]*$/D',
                (string) $raw_id
            )
            || (int) $raw_id
                !== (int) (
                    $topup->id ?? 0
                )
            || ! is_string(
                $query['gateway'] ?? null
            )
            || sanitize_key(
                $query['gateway']
            ) !== $gateway
            || ! isset(
                $aliases[ $gateway ]
            )
        ) {
            return false;
        }

        $expected = (string) (
            $topup->authority ?? ''
        );

        if (
            $expected === ''
            || strlen(
                $expected
            ) > 191
        ) {
            return false;
        }

        $authority = null;

        foreach (
            $aliases[ $gateway ]
            as $key
        ) {
            if (
                ! array_key_exists(
                    $key,
                    $query
                )
            ) {
                continue;
            }

            $value = $query[
                $key
            ];

            if (
                ! is_scalar(
                    $value
                )
                || is_bool(
                    $value
                )
            ) {
                return false;
            }

            $value = trim(
                (string) $value
            );

            if (
                $value === ''
                || strlen(
                    $value
                ) > 191
                || sanitize_text_field(
                    $value
                ) !== $value
            ) {
                return false;
            }

            if (
                $authority !== null
                && ! hash_equals(
                    $authority,
                    $value
                )
            ) {
                return false;
            }

            $authority = $value;
        }

        return (
            $authority !== null
            && hash_equals(
                $expected,
                $authority
            )
        );
    }

    public static function ledger_matches(
        object $topup,
        ?object $entry
    ): bool {
        if (
            ! $entry
            || (int) (
                $topup->id ?? 0
            ) <= 0
            || (int) (
                $topup->user_id ?? 0
            ) <= 0
            || (int) (
                $topup->wallet_id ?? 0
            ) <= 0
            || (string) (
                $topup->currency ?? ''
            ) !== GFCB_Wallet::CURRENCY_IRT
        ) {
            return false;
        }

        $amount = (float) (
            $topup->amount ?? 0
        );

        $credited = (float) (
            $entry->amount ?? 0
        );

        $withdrawable = (float) (
            $entry->withdrawable_amount ?? 0
        );

        $nonwithdrawable = (float) (
            $entry->nonwithdrawable_amount ?? 0
        );

        if (
            ! is_finite( $amount )
            || ! is_finite( $credited )
            || ! is_finite( $withdrawable )
            || ! is_finite( $nonwithdrawable )
            || $amount <= 0
        ) {
            return false;
        }

        $reference = (string) (
            $topup->ref_id ?? ''
        );

        return (
            (int) (
                $entry->user_id ?? 0
            ) === (int) $topup->user_id
            && (int) (
                $entry->wallet_id ?? 0
            ) === (int) $topup->wallet_id
            && (string) (
                $entry->idempotency_key ?? ''
            ) === 'wallet-topup-credit-'
                . (int) $topup->id
            && (string) (
                $entry->transaction_type ?? ''
            ) === GFCB_Wallet::TYPE_CHARGE
            && (string) (
                $entry->fund_type ?? ''
            ) === GFCB_Wallet::FUND_WITHDRAWABLE
            && (string) (
                $entry->direction ?? ''
            ) === 'credit'
            && (string) (
                $entry->status ?? ''
            ) === GFCB_Wallet::STATUS_COMPLETED
            && abs(
                $credited - $amount
            ) < 0.00001
            && abs(
                $withdrawable - $amount
            ) < 0.00001
            && abs(
                $nonwithdrawable
            ) < 0.00001
            && (
                $reference === ''
                || (string) (
                    $entry->reference ?? ''
                ) === $reference
            )
        );
    }

    private static function read_ledger(
        int $topup_id,
        bool $lock = false
    ): ?object {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM '
                    . GFCB_DB::wallet_transactions_table()
                    . ' WHERE idempotency_key = %s
                        LIMIT 1'
                    . (
                        $lock
                            ? ' FOR UPDATE'
                            : ''
                    ),
                'wallet-topup-credit-'
                    . $topup_id
            )
        ) ?: null;
    }

    private static function log_error(
        int $topup_id,
        string $error
    ): void {
        if (
            class_exists(
                'GFCB_Logger'
            )
        ) {
            GFCB_Logger::error(
                'wallet',
                'بررسی یا تکمیل شارژ کیف پول نیازمند پیگیری است.',
                [
                    'topup_id' => $topup_id,
                    'error' => $error,
                ]
            );
        }
    }

    private static function generate_number(): string {
        try {
            $random = strtoupper(
                bin2hex(
                    random_bytes( 5 )
                )
            );
        } catch ( Throwable $exception ) {
            $random = (string) wp_rand(
                1000000000,
                9999999999
            );
        }

        return 'TU-' . $random;
    }
}