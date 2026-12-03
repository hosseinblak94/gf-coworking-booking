<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GFCB_Finance_Notifications {

    public static function init(): void {
        static $registered = false;

        if ( $registered ) {
            return;
        }

        $registered = true;

        add_action(
            'gfcb_wallet_topup_verified',
            [ __CLASS__, 'topup_verified' ],
            20,
            2
        );

        add_action(
            'gfcb_wallet_withdrawal_created',
            [ __CLASS__, 'withdrawal_created' ],
            20,
            2
        );

        add_action(
            'gfcb_wallet_withdrawal_status_changed',
            [ __CLASS__, 'withdrawal_status_changed' ],
            30,
            3
        );
    }

    private static function enabled(
        string $event
    ): bool {
        $events = GFCB_Account_Settings::finance_notification_events();

        if ( ! isset( $events[ $event ] ) ) {
            return false;
        }

        foreach ( [ 'customer', 'global_admin' ] as $audience ) {
            $cfg = GFCB_Account_Settings::finance_notice_config(
                $event,
                $audience
            );

            if (
                ! empty( $cfg['email_enabled'] )
                || ! empty( $cfg['sms_enabled'] )
            ) {
                return true;
            }
        }

        return false;
    }

    private static function event_key(
        string $event,
        string $reference
    ): string {
        if ( $event === 'wallet_withdrawal_created' ) {
            return 'withdrawal_created';
        }

        if ( $event === 'wallet_topup_verified' ) {
            return 'wallet_topup_verified';
        }

        if (
            $event === 'wallet_withdrawal_status'
            && preg_match(
                '/-(paid|rejected)$/D',
                $reference,
                $m
            )
        ) {
            return 'withdrawal_' . $m[1];
        }

        return '';
    }

    private static function finance_recipients(
        int $user_id,
        string $audience,
        string $channel
    ): array {
        if (
            ! in_array(
                $channel,
                [ 'email', 'sms' ],
                true
            )
        ) {
            return [];
        }

        if ( $audience === 'global_admin' ) {
            return $channel === 'email'
                ? self::admin_email_recipients()
                : self::admin_mobile_recipients();
        }

        if ( $audience !== 'customer' ) {
            return [];
        }

        $user = get_userdata( $user_id );

        if (
            ! $user
            || ! is_user_member_of_blog(
                $user_id,
                get_current_blog_id()
            )
        ) {
            return [];
        }

        if ( $channel === 'email' ) {
            $email = GFCB_User_Identity::normalize_email(
                (string) $user->user_email
            );

            return $email !== '' && is_email( $email )
                ? [ $email ]
                : [];
        }

        $mobile = GFCB_User_Identity::notification_contact(
            $user_id,
            'sms'
        );

        return $mobile !== ''
            ? [ $mobile ]
            : [];
    }

    private static function queue_configured(
        string $event,
        int $user_id,
        int $entity_id,
        string $reference,
        string $number,
        float $amount,
        string $status,
        string $title
    ): void {
        $rule = self::event_key( $event, $reference );

        if ( $rule === '' ) {
            throw new RuntimeException(
                'finance_event_not_supported'
            );
        }

        $user = get_userdata( $user_id );

        foreach ( [ 'customer', 'global_admin' ] as $audience ) {
            $cfg = GFCB_Account_Settings::finance_notice_config(
                $rule,
                $audience
            );

            $url = $audience === 'customer'
                ? GFCB_Account_Shortcode::account_url( 'wallet' )
                : add_query_arg(
                    $event === 'wallet_topup_verified'
                        ? [
                            'page' => 'gfcb-wallet',
                            'tab' => 'accounts',
                            'user_id' => $user_id,
                        ]
                        : [
                            'page' => 'gfcb-wallet',
                            'tab' => 'withdrawals',
                            'view' => $entity_id,
                        ],
                    admin_url( 'admin.php' )
                );

            $tokens = [
                '{name}' => sanitize_text_field(
                    $user
                        ? (string) $user->display_name
                        : 'کاربر #' . $user_id
                ),
                '{user_id}' => (string) $user_id,
                '{title}' => sanitize_text_field( $title ),
                '{number}' => $number,
                '{amount}' => number_format(
                    $amount,
                    2,
                    '.',
                    ''
                ),
                '{status}' => $status,
                '{url}' => $url,
            ];

            foreach ( [ 'email', 'sms' ] as $channel ) {
                if ( empty( $cfg[ $channel . '_enabled' ] ) ) {
                    continue;
                }

                try {
                    if (
                        $audience === 'global_admin'
                        && $channel === 'email'
                    ) {
                        $approval = self::validate_admin_email_recipients();

                        if ( is_wp_error( $approval ) ) {
                            throw new RuntimeException(
                                $approval->get_error_message()
                            );
                        }
                    }

                    $recipients = self::finance_recipients(
                        $user_id,
                        $audience,
                        $channel
                    );

                    if ( empty( $recipients ) ) {
                        throw new RuntimeException(
                            'گیرنده معتبر برای کانال مالی وجود ندارد.'
                        );
                    }

                    $subject = strtr(
                        (string) $cfg['subject'],
                        $tokens
                    );

                    $message = strtr(
                        (string) $cfg['body'],
                        $tokens
                    );

                    $payload = [
                        'rule' => $rule,
                    ];

                    if ( $channel === 'sms' ) {
                        if (
                            ! in_array(
                                $cfg['gateway'],
                                [ 'melipayamak', 'kavenegar' ],
                                true
                            )
                        ) {
                            throw new RuntimeException(
                                'درگاه اصلی پیامک معتبر نیست.'
                            );
                        }

                        $payload['sms_gateway'] = $cfg['gateway'];

                        if (
                            $cfg['pattern_gateway'] !== $cfg['gateway']
                            || trim( (string) $cfg['pattern'] ) === ''
                            || trim( (string) $cfg['vars'] ) === ''
                        ) {
                            throw new RuntimeException(
                                'الگوی وابسته به درگاه اصلی آماده نیست.'
                            );
                        }

                        $safe = array_map(
                            static function ( $value ): string {
                                $value = trim(
                                    str_replace(
                                        [ ';', "\r", "\n" ],
                                        [ '،', ' ', ' ' ],
                                        (string) $value
                                    )
                                );

                                return $value === ''
                                    ? '-' : $value;
                            },
                            $tokens
                        );

                        $payload['pattern_id'] = (string) $cfg['pattern'];
                        $payload['pattern_template'] = (string) $cfg['vars'];
                        $payload['pattern_vars'] = strtr(
                            (string) $cfg['vars'],
                            $safe
                        );

                        $message = $title
                            . "\n"
                            . $payload['pattern_vars'];
                    }

                    foreach ( $recipients as $recipient ) {
                        self::enqueue_channel(
                            $event,
                            $user_id,
                            $entity_id,
                            $reference,
                            $channel,
                            $recipient,
                            $message,
                            $subject,
                            $payload,
                            $audience
                        );
                    }
                } catch ( Throwable $error ) {
                    self::log_error(
                        $event,
                        $entity_id,
                        $audience . ':' . $channel . ':' . $error->getMessage(),
                        $channel
                    );
                }
            }
        }
    }

    public static function validate_delivery(
        object $item
    ) {
        $p = is_array( $item->payload ?? null )
            ? $item->payload : [];

        $rule = self::event_key(
            (string) $item->event_type,
            (string) ( $p['reference'] ?? '' )
        );

        $audience = (string) $item->audience;
        $channel = (string) $item->channel;
        $user_id = (int) ( $p['user_id'] ?? 0 );

        if (
            ( $p['source'] ?? '' ) !== 'finance'
            || $rule === ''
            || $user_id <= 0
            || ! in_array(
                $audience,
                [ 'customer', 'global_admin' ],
                true
            )
            || ! in_array(
                $channel,
                [ 'email', 'sms' ],
                true
            )
        ) {
            return new WP_Error(
                'finance_delivery_invalid',
                'رویداد یا گیرنده مالی معتبر نیست.'
            );
        }

        $cfg = GFCB_Account_Settings::finance_notice_config(
            $rule,
            $audience
        );

        if ( empty( $cfg[ $channel . '_enabled' ] ) ) {
            return new WP_Error(
                'finance_delivery_disabled',
                'کانال این رویداد مالی غیرفعال است.'
            );
        }

        if (
            $audience === 'global_admin'
            && $channel === 'email'
        ) {
            $approval = self::validate_admin_email_recipients();

            if ( is_wp_error( $approval ) ) {
                return $approval;
            }
        }

        $recipient = $channel === 'email'
            ? GFCB_User_Identity::normalize_email(
                (string) $item->recipient
            )
            : GFCB_User_Identity::normalize_mobile(
                (string) $item->recipient
            );

        if (
            ! in_array(
                $recipient,
                self::finance_recipients(
                    $user_id,
                    $audience,
                    $channel
                ),
                true
            )
        ) {
            return new WP_Error(
                'finance_delivery_recipient',
                'گیرنده مالی تغییر کرده یا دیگر معتبر نیست.'
            );
        }

        if ( $channel === 'sms' ) {
            if (
                ! in_array(
                    $cfg['gateway'],
                    [ 'melipayamak', 'kavenegar' ],
                    true
                )
                || ( $p['sms_gateway'] ?? '' ) !== $cfg['gateway']
                || $cfg['pattern_gateway'] !== $cfg['gateway']
            ) {
                return new WP_Error(
                    'finance_delivery_gateway',
                    'درگاه اصلی یا وابستگی الگو تغییر کرده است؛ پیام قبلی ارسال نشد.'
                );
            }

            if (
                ! is_string( $p['pattern_id'] ?? null )
                || trim( $p['pattern_id'] ) === ''
                || $p['pattern_id'] !== (string) $cfg['pattern']
                || ! is_string( $p['pattern_template'] ?? null )
                || trim( $p['pattern_template'] ) === ''
                || $p['pattern_template'] !== (string) $cfg['vars']
                || ! is_string( $p['pattern_vars'] ?? null )
                || trim( $p['pattern_vars'] ) === ''
            ) {
                return new WP_Error(
                    'finance_delivery_pattern_changed',
                    'الگو یا ترتیب متغیرها معتبر نیست یا تغییر کرده است؛ پیامک قبلی ارسال نشد.'
                );
            }
        }

        return true;
    }

    public static function admin_email_recipients(): array {
        return self::admin_recipients(
            'email'
        );
    }

    public static function admin_mobile_recipients(): array {
        return self::admin_recipients(
            'sms'
        );
    }

    private static function admin_recipients(
        string $channel
    ): array {
        if (
            ! in_array(
                $channel,
                [ 'email', 'sms' ],
                true
            )
        ) {
            return [];
        }

        try {
            $settings = GFCB_Notify::settings();

            $key = $channel === 'email'
                ? 'admin_email'
                : 'admin_mobile';

            $raw = $settings[ $key ] ?? '';

            if ( ! is_string( $raw ) ) {
                return [];
            }

            $out = [];

            foreach (
                GFCB_Notify::split_recipients( $raw )
                as $value
            ) {
                $recipient = $channel === 'email'
                    ? GFCB_User_Identity::normalize_email(
                        $value
                    )
                    : GFCB_User_Identity::normalize_mobile(
                        $value
                    );

                if (
                    $recipient === ''
                    || (
                        $channel === 'email'
                        && ! is_email( $recipient )
                    )
                ) {
                    continue;
                }

                $out[ $recipient ] = $recipient;
            }

            return array_values( $out );
        } catch ( Throwable $error ) {
            self::log_error(
                'global_admin_recipients',
                0,
                $error->getMessage()
            );

            return [];
        }
    }

    public static function validate_admin_email_recipients() {
        if (
            self::admin_email_recipients() === []
        ) {
            return new WP_Error(
                'finance_admin_email_missing',
                'ایمیل معتبر مدیر در تنظیمات اصلی افزونه ثبت نشده است.'
            );
        }

        return true;
    }

    public static function withdrawal_created(
        int $withdrawal_id,
        int $user_id
    ): void {
        try {
            if (
                ! self::enabled(
                    'withdrawal_created'
                )
            ) {
                return;
            }

            $row = GFCB_Wallet::get_withdrawal(
                $withdrawal_id
            );

            if (
                ! $row
                || (int) $row->user_id !== $user_id
            ) {
                throw new RuntimeException(
                    'withdrawal_owner_mismatch'
                );
            }

            self::assert_wallet(
                $user_id,
                (int) $row->wallet_id
            );

            self::queue_notice(
                'wallet_withdrawal_created',
                $user_id,
                $withdrawal_id,
                'withdrawal-' . $withdrawal_id . '-created',
                (string) $row->withdrawal_number,
                (float) $row->amount,
                'ثبت درخواست',
                'ثبت درخواست برداشت'
            );

        } catch ( Throwable $exception ) {
            self::log_error(
                'wallet_withdrawal_created',
                $withdrawal_id,
                $exception->getMessage()
            );
        }
    }

    public static function withdrawal_status_changed(
        int $withdrawal_id,
        string $status,
        array $snapshot = []
    ): void {
        try {
            if (
                ! in_array(
                    $status,
                    [
                        GFCB_Wallet::WITHDRAWAL_PAID,
                        GFCB_Wallet::WITHDRAWAL_REJECTED,
                    ],
                    true
                )
                || ! self::enabled(
                    'withdrawal_' . $status
                )
            ) {
                return;
            }

            if ( $snapshot === [] ) {
                $row = GFCB_Wallet::get_withdrawal(
                    $withdrawal_id
                );

                if (
                    ! $row
                    || (string) $row->status !== $status
                ) {
                    throw new RuntimeException(
                        'withdrawal_status_snapshot_unavailable'
                    );
                }

                $snapshot = (array) $row;
            }

            if (
                (int) ( $snapshot['id'] ?? 0 ) !== $withdrawal_id
                || (string) ( $snapshot['status'] ?? '' ) !== $status
                || (int) ( $snapshot['row_version'] ?? 0 ) <= 0
            ) {
                throw new RuntimeException(
                    'withdrawal_status_snapshot_invalid'
                );
            }

            $user_id = (int) (
                $snapshot['user_id'] ?? 0
            );

            self::assert_wallet(
                $user_id,
                (int) ( $snapshot['wallet_id'] ?? 0 )
            );

            $labels = GFCB_Wallet::withdrawal_status_labels();

            self::queue_notice(
                'wallet_withdrawal_status',
                $user_id,
                $withdrawal_id,
                'withdrawal-'
                    . $withdrawal_id
                    . '-v'
                    . (int) $snapshot['row_version']
                    . '-'
                    . $status,
                (string) ( $snapshot['withdrawal_number'] ?? '' ),
                (float) ( $snapshot['amount'] ?? 0 ),
                (string) ( $labels[ $status ] ?? $status ),
                'تغییر وضعیت برداشت'
            );

        } catch ( Throwable $exception ) {
            self::log_error(
                'wallet_withdrawal_status',
                $withdrawal_id,
                $exception->getMessage()
            );
        }
    }

    public static function topup_verified(
        int $topup_id,
        int $user_id
    ): void {
        try {
            if (
                ! self::enabled(
                    'wallet_topup_verified'
                )
            ) {
                return;
            }

            global $wpdb;

            $topup = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::wallet_topups_table() . '
                     WHERE id = %d
                     LIMIT 1',
                    $topup_id
                )
            );

            $ledger = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::wallet_transactions_table() . '
                     WHERE idempotency_key = %s
                     LIMIT 1',
                    'wallet-topup-credit-' . $topup_id
                )
            );

            if (
                ! $topup
                || (int) $topup->user_id !== $user_id
                || (string) $topup->status
                    !== GFCB_Wallet_Topup::STATUS_VERIFIED
                || ! GFCB_Wallet_Topup::ledger_matches(
                    $topup,
                    $ledger
                )
            ) {
                throw new RuntimeException(
                    'verified_topup_ledger_mismatch'
                );
            }

            self::queue_notice(
                'wallet_topup_verified',
                $user_id,
                $topup_id,
                'topup-' . $topup_id,
                (string) $topup->topup_number,
                (float) $topup->amount,
                'واریز به کیف پول',
                'شارژ موفق کیف پول'
            );

        } catch ( Throwable $exception ) {
            self::log_error(
                'wallet_topup_verified',
                $topup_id,
                $exception->getMessage()
            );
        }
    }

    private static function assert_wallet(
        int $user_id,
        int $wallet_id
    ): void {
        $account = GFCB_Wallet::get_account(
            $user_id,
            GFCB_Wallet::CURRENCY_IRT,
            false
        );

        if (
            $user_id <= 0
            || $wallet_id <= 0
            || ! $account
            || (int) $account->id !== $wallet_id
        ) {
            throw new RuntimeException(
                'finance_notification_wallet_mismatch'
            );
        }
    }

    private static function queue_notice(
        string $event,
        int $user_id,
        int $entity_id,
        string $reference,
        string $number,
        float $amount,
        string $status,
        string $title
    ): void {
        $number = trim(
            sanitize_text_field( $number )
        );

        $status = trim(
            sanitize_text_field( $status )
        );

        if (
            $user_id <= 0
            || $entity_id <= 0
            || ! is_finite( $amount )
            || $amount <= 0
            || $number === ''
            || $status === ''
        ) {
            throw new RuntimeException(
                'finance_notification_data_invalid'
            );
        }

        if ( ! get_userdata( $user_id ) ) {
            throw new RuntimeException(
                'finance_notification_user_missing'
            );
        }

        self::queue_configured(
            $event,
            $user_id,
            $entity_id,
            $reference,
            $number,
            $amount,
            $status,
            $title
        );
    }

    private static function enqueue_channel(
        string $event,
        int $user_id,
        int $entity_id,
        string $reference,
        string $channel,
        string $recipient,
        string $message,
        string $title,
        array $payload,
        string $audience = GFCB_Notification_Queue::AUDIENCE_CUSTOMER
    ): void {
        $key = GFCB_Notification_Queue::make_idempotency_key(
            0,
            $event,
            $audience,
            $channel,
            $recipient,
            $reference
        );

        $result = GFCB_Notification_Queue::enqueue(
            $event,
            $audience,
            $channel,
            $recipient,
            $message,
            [
                'reservation_id' => 0,
                'subject' => $title,
                'idempotency_key' => $key,
                'payload' => array_merge(
                    [
                        'source' => 'finance',
                        'user_id' => $user_id,
                        'entity_id' => $entity_id,
                        'reference' => $reference,
                    ],
                    $payload
                ),
            ]
        );

        if ( is_wp_error( $result ) ) {
            self::log_error(
                $event,
                $entity_id,
                $channel . ':' . $result->get_error_message(),
                $channel
            );
        } elseif ( (int) $result <= 0 ) {
            self::log_error(
                $event,
                $entity_id,
                $channel . ':finance_notification_queue_id_invalid',
                $channel
            );
        }
    }

    private static function log_error(
        string $event,
        int $entity_id,
        string $error,
        string $channel = 'payment'
    ): void {
        try {
            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    in_array(
                        $channel,
                        [ 'payment', 'email', 'sms' ],
                        true
                    )
                        ? $channel
                        : 'payment',
                    'صف‌شدن اطلاع‌رسانی مالی نیازمند بررسی است.',
                    [
                        'event' => $event,
                        'entity_id' => $entity_id,
                        'error' => $error,
                    ]
                );

                return;
            }
        } catch ( Throwable $exception ) {}

        error_log(
            '[GFCB finance notification] '
                . $event
                . ' #'
                . $entity_id
        );
    }
}