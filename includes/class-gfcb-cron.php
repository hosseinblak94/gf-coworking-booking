<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Reconciliation خودکار (نسل ۴.۰).
 * تراکنش‌های pending که کاربر پس از پرداخت به callback برنگشته را
 * با verify مجدد نجات می‌دهد؛ جلوگیری از «پول کسر شد، رزرو ثبت نشد».
 */
class GFCB_Cron {

    const HOOK = 'gfcb_reconcile_pending';
    const REMINDER_HOOK = 'gfcb_reservation_reminders';

    const MIN_AGE_MINUTES = 15;
    const MAX_AGE_HOURS   = 24;

    const REMINDER_MAX_ATTEMPTS = 5;
    const REMINDER_CLAIM_MINUTES = 15;

    /** مدت نگهداری پیش‌فرض لاگ‌ها (روز). */
    const LOG_RETENTION_DAYS = 30;

    /** کلید throttle برای پاک‌سازی روزانه‌ی لاگ‌ها. */
    const CLEANUP_FLAG = 'gfcb_logs_cleanup_done';

    /** Lock اجرای هم‌زمان Cron. */
    const RUN_LOCK_KEY = 'gfcb_cron_run_lock';

    /** حداکثر مدت Lock. */
    const RUN_LOCK_TTL = 20 * MINUTE_IN_SECONDS;

    /** مدت نگهداری Challengeهای قدیمی. */
    const AUTH_CHALLENGE_RETENTION_DAYS = 7;

    /** مدت نگهداری اعلان‌های خوانده‌شده. */
    const READ_NOTIFICATION_RETENTION_DAYS = 180;

    /** انقضای Payment Intent شارژ کیف پول. */
    const TOPUP_MAX_AGE_HOURS = 24;

    public static function init(): void {
        add_filter(
            'cron_schedules',
            [ __CLASS__, 'reminder_schedules' ]
        );

        add_action(
            self::HOOK,
            [ __CLASS__, 'run' ]
        );

        add_action(
            self::REMINDER_HOOK,
            [ __CLASS__, 'run_reminders' ]
        );

        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event(
                time() + 300,
                'hourly',
                self::HOOK
            );
        }

        if (
            wp_get_schedule( self::REMINDER_HOOK )
            !== 'gfcb_every_minute'
        ) {
            wp_clear_scheduled_hook(
                self::REMINDER_HOOK
            );
        }

        if ( ! wp_next_scheduled( self::REMINDER_HOOK ) ) {
            $scheduled = wp_schedule_event(
                time() + MINUTE_IN_SECONDS,
                'gfcb_every_minute',
                self::REMINDER_HOOK
            );

            if ( $scheduled === false ) {
                GFCB_Logger::error(
                    'cron',
                    'ثبت زمان‌بندی یک‌دقیقه‌ای یادآوری رزرو ناموفق بود.'
                );
            }
        }
    }

    public static function reminder_schedules(
        array $schedules
    ): array {
        $schedules['gfcb_every_minute'] = [
            'interval' => MINUTE_IN_SECONDS,
            'display' => 'هر دقیقه — یادآوری رزرو',
        ];

        return $schedules;
    }

    public static function run_reminders(): void {
        try {
            self::finalize_verified_receipts();
            self::expire_unpaid_orders();
            self::send_reminders();
        } catch ( Throwable $exception ) {
            GFCB_Logger::error(
                'cron',
                'پردازش زمان‌بندی سفارش و یادآوری کامل نشد.',
                [
                    'error' => $exception->getMessage(),
                ]
            );
        }
    }

    private static function expire_unpaid_orders(): void {
        global $wpdb;

        $cutoff = wp_date(
            'Y-m-d H:i:s',
            time() - GFCB_Order::PAYMENT_WINDOW_SECONDS,
            wp_timezone()
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT r.id
                 FROM ' . GFCB_DB::reservations_table() . ' r
                 WHERE r.status IN (%s, %s)
                   AND r.paid_at IS NULL
                   AND r.created_at <= %s
                   AND NOT EXISTS (
                       SELECT 1
                       FROM ' . GFCB_DB::transactions_table() . ' t
                       WHERE t.reservation_id = r.id
                         AND t.status = %s
                   )
                 ORDER BY r.id ASC
                 LIMIT 100',
                GFCB_Order_Status::PENDING,
                GFCB_Order_Status::FAILED,
                $cutoff,
                'verified'
            )
        );

        if ( ! is_array( $rows ) ) {
            return;
        }

        foreach ( $rows as $row ) {
            $result = GFCB_Order::expire(
                (int) $row->id,
                'مهلت ۱۵ دقیقه‌ای پرداخت پایان یافت و سفارش لغو شد.'
            );

            if (
                is_wp_error( $result )
                && $result->get_error_code()
                    !== 'order_verified_payment_requires_reconciliation'
            ) {
                GFCB_Logger::warning(
                    'order',
                    'بستن سفارش سررسیدشده کامل نشد.',
                    [
                        'reservation_id' => (int) $row->id,
                        'error' => $result->get_error_message(),
                    ]
                );
            }
        }
    }


    public static function run(): void {
        if (
            get_transient(
                self::RUN_LOCK_KEY
            )
        ) {
            return;
        }

        set_transient(
            self::RUN_LOCK_KEY,
            [
                'started_at' => current_time( 'mysql' ),
            ],
            self::RUN_LOCK_TTL
        );

        try {
            // پاک‌سازی خودکار لاگ‌ها و فایل‌های آپلود رهاشده.
            self::maybe_cleanup_logs();
            self::maybe_cleanup_uploads();

            /*
             * Maintenance ماژول‌های جدید.
             */
            $maintenance_result = [
                'expired_credits'     => self::expire_user_credits(),
                'expired_topups'      => self::expire_stale_topups(),
                'deleted_challenges'  => self::cleanup_auth_challenges(),
                'deleted_notifications'=> self::cleanup_read_notifications(),
            ];

            global $wpdb;

            $txn_table = GFCB_DB::transactions_table();

            $local_timestamp = current_time(
                'timestamp'
            );

            $min_time = gmdate(
                'Y-m-d H:i:s',
                $local_timestamp
                    - (
                        self::MIN_AGE_MINUTES
                        * MINUTE_IN_SECONDS
                    )
            );

            $max_time = gmdate(
                'Y-m-d H:i:s',
                $local_timestamp
                    - (
                        self::MAX_AGE_HOURS
                        * HOUR_IN_SECONDS
                    )
            );

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$txn_table}
                     WHERE status = 'pending'
                       AND authority IS NOT NULL
                       AND authority <> ''
                       AND created_at <= %s
                       AND created_at >= %s
                     ORDER BY id ASC
                     LIMIT 30",
                    $min_time,
                    $max_time
                )
            );

            if (
                null !== $rows
                || $wpdb->last_error === ''
            ) {
                foreach ( (array) $rows as $txn ) {
                    self::reconcile(
                        $txn
                    );
                }
            }


            self::expire_stale();
            self::purge_orphan_pending();

            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::info(
                    'cron',
                    'Maintenance دوره‌ای افزونه اجرا شد.',
                    $maintenance_result
                );
            }
        } catch ( Throwable $exception ) {
            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    'cron',
                    'اجرای Maintenance افزونه ناموفق بود.',
                    [
                        'error' => $exception->getMessage(),
                    ]
                );
            }
        } finally {
            delete_transient(
                self::RUN_LOCK_KEY
            );
        }
    }

    /**
     * ساخت پارامترهای callback متناسب با قرارداد هر درگاه.
     */
    private static function callback_query_for_transaction(
        object $transaction
    ): array {
        $gateway  = sanitize_key(
            (string) ( $transaction->gateway ?? '' )
        );

        $authority = sanitize_text_field(
            (string) ( $transaction->authority ?? '' )
        );

        if ( $authority === '' ) {
            return [];
        }

        switch ( $gateway ) {
            case 'zarinpal':
                return [
                    'Authority' => $authority,
                    'Status'    => 'OK',
                ];

            case 'zibal':
                return [
                    'trackId' => $authority,
                    'success' => '1',
                ];

            case 'sadad':
                return [
                    'Token'   => $authority,
                    'ResCode' => 0,
                ];

            case 'parsian':
                return [
                    'Token'  => $authority,
                    'status' => 0,
                ];
        }

        return [];
    }

    private static function reconcile( object $transaction ): void {
        $reservation_id = (int) (
            $transaction->reservation_id ?? 0
        );

        if ( $reservation_id <= 0 ) {
            return;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return;
        }

        $can_reconcile = GFCB_Order_Status::is_payable(
            (string) $reservation->status
        ) || (
            in_array(
                (string) $reservation->status,
                [
                    GFCB_Order_Status::CANCELLED,
                    GFCB_Order_Status::EXPIRED,
                ],
                true
            )
            && empty( $reservation->paid_at )
        );

        if ( ! $can_reconcile ) {
            return;
        }

        if ( ! class_exists( 'GFCB_Payment_Controller' ) ) {
            return;
        }

        $callback_query = self::callback_query_for_transaction(
            $transaction
        );

        if ( empty( $callback_query ) ) {
            return;
        }

        GFCB_Payment_Controller::finalize(
            $reservation_id,
            (string) $transaction->gateway,
            $callback_query,
            false
        );
    }

    private static function expire_stale(): void {
        global $wpdb;

        $transaction_table = GFCB_DB::transactions_table();

        $max_time = gmdate(
            'Y-m-d H:i:s',
            current_time( 'timestamp' )
                - ( self::MAX_AGE_HOURS * HOUR_IN_SECONDS )
        );

        $stale_transactions = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *
                 FROM {$transaction_table}
                 WHERE status = 'pending'
                   AND created_at < %s
                 ORDER BY id ASC
                 LIMIT 50",
                $max_time
            )
        );

        if (
            null === $stale_transactions
            && $wpdb->last_error !== ''
        ) {
            return;
        }

        foreach ( (array) $stale_transactions as $transaction ) {
            $transaction_id = (int) (
                $transaction->id ?? 0
            );

            $reservation_id = (int) (
                $transaction->reservation_id ?? 0
            );

            if (
                $transaction_id <= 0
                || $reservation_id <= 0
            ) {
                continue;
            }

            $transaction_updated = $wpdb->update(
                $transaction_table,
                [
                    'status' => 'expired',
                ],
                [
                    'id'     => $transaction_id,
                    'status' => 'pending',
                ],
                [
                    '%s',
                ],
                [
                    '%d',
                    '%s',
                ]
            );

            if ( false === $transaction_updated ) {
                continue;
            }

            /*
             * صفر یعنی transaction پیش از این توسط فرایند دیگری
             * از وضعیت pending خارج شده است.
             */
            if ( 0 === $transaction_updated ) {
                continue;
            }

            /*
             * اگر پرداخت دیگری برای همین سفارش هنوز در انتظار است،
             * سفارش نباید با تراکنش قدیمی منقضی شود.
             */
            $other_pending = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$transaction_table}
                     WHERE reservation_id = %d
                       AND status = 'pending'",
                    $reservation_id
                )
            );

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if (
                $other_pending === 0
                && $reservation
                && GFCB_Order_Status::is_payable( (string) $reservation->status )
            ) {
                $expire_result = GFCB_Order::expire(
                    $reservation_id,
                    'تراکنش در انتظار به‌دلیل پایان مهلت پرداخت منقضی شد.'
                );

                if ( is_wp_error( $expire_result ) ) {
                    continue;
                }
            }

            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::warning(
                    'payment',
                    'تراکنش در انتظار منقضی شد.',
                    [
                        'reservation_id' => $reservation_id,
                        'transaction_id' => $transaction_id,
                        'authority'      => (string) (
                            $transaction->authority ?? ''
                        ),
                        'gateway'        => (string) (
                            $transaction->gateway ?? ''
                        ),
                    ]
                );
            }
        }
    }

    /**
     * فاز C6: پاک‌سازی رزروهای pending «یتیم» —
     * رزروهایی که هرگز به درگاه نرسیدند (هیچ تراکنشی ندارند) و کهنه شده‌اند.
     * این‌ها را cancel می‌کند تا جدول رزروها متورم نشود.
     */
    private static function purge_orphan_pending(): void {
        global $wpdb;

        $rtable = GFCB_DB::reservations_table();
        $ttable = GFCB_DB::transactions_table();

        // آستانه: قدیمی‌تر از MAX_AGE_HOURS.
        $max_time = gmdate(
            'Y-m-d H:i:s',
            current_time( 'timestamp' )
                - ( self::MAX_AGE_HOURS * HOUR_IN_SECONDS )
        );

        $orphans = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                r.id
             FROM {$rtable} r
             LEFT JOIN {$ttable} t
                ON t.reservation_id = r.id
             WHERE r.status = %s
               AND r.created_at < %s
               AND t.id IS NULL
             LIMIT 100",
            GFCB_Order_Status::PENDING,
            $max_time
        ) );

        foreach ( (array) $orphans as $row ) {
            $reservation_id = (int) (
                $row->id ?? 0
            );

            if ( $reservation_id <= 0 ) {
                continue;
            }

            GFCB_Order::expire(
                $reservation_id,
                'سفارش بدون تراکنش پس از پایان مهلت پرداخت منقضی شد.'
            );
        }
    }
    
    
    /**
     * Queue کردن یادآوری سفارش‌هایی که موجودی قطعی دارند.
     *
     * سفارش تأییدشده و سفارش در انتظار بررسی مدیر هر دو یادآوری
     * می‌گیرند. هر سفارش ابتدا به‌صورت اتمیک claim می‌شود.
     */
    private static function send_reminders(): void {
        global $wpdb;

        $table = GFCB_DB::reservations_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, reminder_cycle
                 FROM {$table}
                 WHERE status IN (%s, %s)
                   AND reminder_sent = 0
                   AND reminder_attempts < %d
                   AND remind_at IS NOT NULL
                   AND remind_at <= %s
                   AND reminder_queued_at IS NULL
                 ORDER BY remind_at ASC
                 LIMIT 50",
                GFCB_Order_Status::CONFIRMED,
                GFCB_Order_Status::AWAITING_REVIEW,
                self::REMINDER_MAX_ATTEMPTS,
                current_time( 'mysql' )
            )
        );

        if ( ! is_array( $rows ) ) {
            return;
        }

        foreach ( $rows as $row ) {
            $reservation_id = (int) $row->id;

            if (
                $reservation_id <= 0
                || false === $wpdb->query( 'START TRANSACTION' )
            ) {
                continue;
            }

            $committed = false;
            $process_queue = false;

            try {
                $now = current_time( 'mysql' );

                $reservation = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT *
                         FROM {$table}
                         WHERE id = %d
                           AND reminder_cycle = %d
                           AND status IN (%s, %s)
                           AND reminder_sent = 0
                           AND reminder_attempts < %d
                           AND remind_at IS NOT NULL
                           AND remind_at <= %s
                           AND reminder_queued_at IS NULL
                         FOR UPDATE",
                        $reservation_id,
                        (int) $row->reminder_cycle,
                        GFCB_Order_Status::CONFIRMED,
                        GFCB_Order_Status::AWAITING_REVIEW,
                        self::REMINDER_MAX_ATTEMPTS,
                        $now
                    )
                );

                if ( ! $reservation ) {
                    continue;
                }

                $claimed = $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$table}
                         SET reminder_claimed_at = %s,
                             reminder_attempts = reminder_attempts + 1,
                             reminder_last_error = NULL,
                             updated_at = %s
                         WHERE id = %d",
                        $now,
                        $now,
                        $reservation_id
                    )
                );

                if ( 1 !== (int) $claimed ) {
                    throw new RuntimeException(
                        'ثبت تلاش یادآوری ناموفق بود.'
                    );
                }

                $result = GFCB_Notify::enqueue_workflow_event(
                    $reservation_id,
                    'reservation_reminder',
                    'reminder-' . (string) $reservation->reminder_cycle
                );

                if (
                    is_wp_error( $result )
                    || empty( $result['queued'] )
                ) {
                    $error = is_wp_error( $result )
                        ? $result->get_error_message()
                        : (
                            ! empty( $result['errors'] )
                                ? 'Reminder queue completed with channel configuration errors.'
                                : 'No active Reminder channel was configured.'
                        );

                    self::release_reminder_claim(
                        $reservation_id,
                        $error
                    );
                } else {
                    if (
                        ! self::mark_reminder_queued(
                            $reservation_id
                        )
                    ) {
                        throw new RuntimeException(
                            'ثبت وضعیت صف یادآوری ناموفق بود.'
                        );
                    }

                    $process_queue = true;
                }

                if ( false === $wpdb->query( 'COMMIT' ) ) {
                    throw new RuntimeException(
                        'ثبت تراکنش یادآوری ناموفق بود.'
                    );
                }

                $committed = true;
            } catch ( Throwable $error ) {
                GFCB_Logger::error(
                    'notify',
                    $error->getMessage(),
                    [
                        'reservation_id' => $reservation_id,
                    ]
                );
            } finally {
                if ( ! $committed ) {
                    $wpdb->query( 'ROLLBACK' );
                }
            }

            if ( $committed && $process_queue ) {
                GFCB_Notification_Queue::process();
            }
        }
    }
    
    /**
     * ثبت اینکه Reminder سفارش با موفقیت وارد Queue شده است.
     */
    private static function mark_reminder_queued(
        int $reservation_id
    ): bool {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return false;
        }

        $now = current_time( 'mysql' );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::reservations_table() . '
                 SET reminder_queued_at = COALESCE(
                        reminder_queued_at,
                        %s
                     ),
                     reminder_failed_at = NULL,
                     reminder_claimed_at = NULL,
                     reminder_last_error = NULL,
                     updated_at = %s
                 WHERE id = %d',
                $now,
                $now,
                $reservation_id
            )
        );

        if ( false === $updated ) {
            return false;
        }

        /*
         * صفر می‌تواند به معنی ثبت قبلی همین وضعیت باشد.
         * وجود reminder_queued_at نتیجه نهایی را مشخص می‌کند.
         */
        if ( 0 === (int) $updated ) {
            $queued_at = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT reminder_queued_at
                     FROM ' . GFCB_DB::reservations_table() . '
                     WHERE id = %d',
                    $reservation_id
                )
            );

            return ! empty( $queued_at );
        }

        return true;
    }
    
    /**
     * آزادکردن claim یک Reminder ناموفق برای retry بعدی.
     */
    private static function release_reminder_claim(
        int $reservation_id,
        string $error_message
    ): void {
        global $wpdb;

        $error_message = sanitize_text_field(
            $error_message
        );

        if ( strlen( $error_message ) > 255 ) {
            $error_message = substr(
                $error_message,
                0,
                255
            );
        }

        $wpdb->update(
            GFCB_DB::reservations_table(),
            [
                'reminder_claimed_at' => null,
                'reminder_last_error' => $error_message,
                'updated_at'          => current_time( 'mysql' ),
            ],
            [
                'id'            => $reservation_id,
                'reminder_sent' => 0,
            ],
            [
                '%s',
                '%s',
                '%s',
            ],
            [
                '%d',
                '%d',
            ]
        );
    }
    

    /**
     * اعمال دوباره‌ی رسیدهای verified که نهایی‌سازی آن‌ها کامل نشده است.
     *
     * اگر پس از verify، نهایی‌سازی سفارش شکست بخورد و Callback تکرار
     * نشود، سفارش با رسید verified در وضعیت قابل پرداخت می‌ماند.
     */
    private static function finalize_verified_receipts(): void {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT t.id, t.reservation_id
                 FROM ' . GFCB_DB::transactions_table() . ' t
                 INNER JOIN ' . GFCB_DB::reservations_table() . ' r
                    ON r.id = t.reservation_id
                 WHERE t.status = %s
                   AND (
                       r.status IN (%s, %s)
                       OR (
                           r.status IN (%s, %s)
                           AND r.paid_at IS NULL
                           AND NOT EXISTS (
                               SELECT 1
                               FROM ' . GFCB_DB::wallet_transactions_table() . ' w
                               WHERE w.idempotency_key = CONCAT(%s, t.id)
                                 AND w.transaction_type = %s
                                 AND w.status = %s
                           )
                       )
                   )
                 ORDER BY t.id ASC
                 LIMIT 30',
                'verified',
                GFCB_Order_Status::PENDING,
                GFCB_Order_Status::FAILED,
                GFCB_Order_Status::CANCELLED,
                GFCB_Order_Status::EXPIRED,
                GFCB_Order::LATE_PAYMENT_KEY_PREFIX,
                GFCB_Wallet::TYPE_ORDER_REFUND,
                GFCB_Wallet::STATUS_COMPLETED
            )
        );

        if ( ! is_array( $rows ) ) {
            return;
        }

        foreach ( $rows as $row ) {
            $result = GFCB_Order::pay_verified(
                (int) $row->reservation_id,
                (int) $row->id
            );

            if (
                is_wp_error( $result )
                && ! GFCB_Order::payment_result_is_final(
                    $result
                )
            ) {
                GFCB_Logger::error(
                    'cron',
                    'نهایی‌سازی دوباره رسید پرداخت کامل نشد.',
                    [
                        'reservation_id' => (int) $row->reservation_id,
                        'transaction_id' => (int) $row->id,
                        'error_code' => $result->get_error_code(),
                    ]
                );
            }
        }
    }


    private static function expire_user_credits(): int {
        if (
            ! class_exists( 'GFCB_User_Credits' )
            || ! method_exists(
                'GFCB_User_Credits',
                'expire_due'
            )
        ) {
            return 0;
        }

        return GFCB_User_Credits::expire_due(
            200
        );
    }

    private static function expire_stale_topups(): int {
        global $wpdb;

        if (
            ! method_exists(
                'GFCB_DB',
                'wallet_topups_table'
            )
        ) {
            return 0;
        }

        $threshold = gmdate(
            'Y-m-d H:i:s',
            current_time( 'timestamp' )
                - (
                    self::TOPUP_MAX_AGE_HOURS
                    * HOUR_IN_SECONDS
                )
        );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::wallet_topups_table() . '
                 SET status = %s,
                     gateway_status = %s,
                     failed_at = %s,
                     updated_at = %s
                 WHERE status = %s
                   AND created_at < %s',
                GFCB_Wallet_Topup::STATUS_CANCELLED,
                'cron_expired',
                current_time( 'mysql' ),
                current_time( 'mysql' ),
                GFCB_Wallet_Topup::STATUS_PENDING,
                $threshold
            )
        );

        return $updated === false
            ? 0
            : (int) $updated;
    }

    private static function cleanup_auth_challenges(): int {
        global $wpdb;

        if (
            ! method_exists(
                'GFCB_DB',
                'auth_challenges_table'
            )
        ) {
            return 0;
        }

        $threshold = gmdate(
            'Y-m-d H:i:s',
            current_time( 'timestamp' )
                - (
                    self::AUTH_CHALLENGE_RETENTION_DAYS
                    * DAY_IN_SECONDS
                )
        );

        $deleted = $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM ' . GFCB_DB::auth_challenges_table() . '
                 WHERE (
                    consumed_at IS NOT NULL
                    AND consumed_at < %s
                 )
                 OR (
                    expires_at < %s
                    AND created_at < %s
                 )',
                $threshold,
                gmdate( 'Y-m-d H:i:s' ),
                $threshold
            )
        );

        return $deleted === false
            ? 0
            : (int) $deleted;
    }

    private static function cleanup_read_notifications(): int {
        global $wpdb;

        if (
            ! method_exists(
                'GFCB_DB',
                'user_notifications_table'
            )
        ) {
            return 0;
        }

        $threshold = gmdate(
            'Y-m-d H:i:s',
            current_time( 'timestamp' )
                - (
                    self::READ_NOTIFICATION_RETENTION_DAYS
                    * DAY_IN_SECONDS
                )
        );

        $deleted = $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM ' . GFCB_DB::user_notifications_table() . '
                 WHERE is_read = 1
                   AND read_at IS NOT NULL
                   AND read_at < %s',
                $threshold
            )
        );

        return $deleted === false
            ? 0
            : (int) $deleted;
    }

    private static function maybe_cleanup_uploads(): void {
        if (
            ! class_exists( 'GFCB_Upload' )
            || ! method_exists(
                'GFCB_Upload',
                'cleanup_orphans'
            )
        ) {
            return;
        }

        $lock_key = 'gfcb_upload_cleanup_lock';

        if ( get_transient( $lock_key ) ) {
            return;
        }

        set_transient(
            $lock_key,
            1,
            DAY_IN_SECONDS
        );

        GFCB_Upload::cleanup_orphans(
            DAY_IN_SECONDS
        );
    }

    /**
     * پاک‌سازی لاگ‌های قدیمی با محدودیت اجرای حداکثر یک‌بار در روز.
     *
     * مدت نگهداری لاگ‌ها از تنظیمات افزونه خوانده می‌شود.
     */
    private static function maybe_cleanup_logs(): void {
        if ( ! class_exists( 'GFCB_Logger' ) || ! method_exists( 'GFCB_Logger', 'cleanup' ) ) {
            return;
        }

        // اگر امروز پاک‌سازی انجام شده، رد شو.
        if ( get_transient( self::CLEANUP_FLAG ) ) {
            return;
        }

        $opts = get_option( 'gfcb_log_settings', [] );
        $days = isset( $opts['retention_days'] ) ? absint( $opts['retention_days'] ) : self::LOG_RETENTION_DAYS;
        $days = max( 1, min( 365, $days ?: self::LOG_RETENTION_DAYS ) );

        GFCB_Logger::cleanup( $days );

        set_transient( self::CLEANUP_FLAG, 1, DAY_IN_SECONDS );
    }
}