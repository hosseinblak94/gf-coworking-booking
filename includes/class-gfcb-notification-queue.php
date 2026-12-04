<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * صف پایدار اطلاع‌رسانی.
 *
 * هر گیرنده و هر کانال یک آیتم مستقل دارد. پردازش صف با
 * claim اتمیک انجام می‌شود تا cronهای هم‌زمان یک پیام را
 * بیش از یک بار ارسال نکنند.
 */
class GFCB_Notification_Queue {

    const STATUS_PENDING    = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_SENT       = 'sent';
    const STATUS_FAILED     = 'failed';
    const STATUS_CANCELLED  = 'cancelled';

    const CHANNEL_EMAIL = 'email';
    const CHANNEL_SMS   = 'sms';

    const AUDIENCE_CUSTOMER       = 'customer';
    const AUDIENCE_CALENDAR_ADMIN = 'calendar_admin';
    const AUDIENCE_GLOBAL_ADMIN   = 'global_admin';

    const DEFAULT_MAX_ATTEMPTS = 5;

    const CRON_HOOK     = 'gfcb_process_notification_queue';
    const CRON_SCHEDULE = 'gfcb_five_minutes';

    const CLAIM_TIMEOUT_MINUTES = 15;
    const BATCH_SIZE             = 20;

    /**
     * راه‌اندازی cron مستقل صف اطلاع‌رسانی.
     */
    public static function init(): void {
        add_filter(
            'cron_schedules',
            [
                __CLASS__,
                'register_cron_schedule',
            ]
        );

        add_action(
            self::CRON_HOOK,
            [
                __CLASS__,
                'process',
            ]
        );

        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event(
                time() + 300,
                self::CRON_SCHEDULE,
                self::CRON_HOOK
            );
        }
    }

    /**
     * افزودن فاصله پنج‌دقیقه‌ای به WP-Cron.
     */
    public static function register_cron_schedule(
        array $schedules
    ): array {
        if ( ! isset( $schedules[ self::CRON_SCHEDULE ] ) ) {
            $schedules[ self::CRON_SCHEDULE ] = [
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display'  => 'هر پنج دقیقه — صف اطلاع‌رسانی',
            ];
        }

        return $schedules;
    }

    /**
     * eventهای مورد انتظار workflow جدید.     */
    public static function allowed_events(): array {
        return [
            'payment_success',
            'payment_failed',
            'refund_needed',
            'approval_pending',
            'approval_approved',
            'approval_rejected',
            'reservation_reminder',
            'reservation_rescheduled',
            'reservation_cancelled',
            'customer_request_created',
            'customer_request_reviewed',
            'admin_manual_message',
            'reschedule_adjustment_settled',
            'wallet_withdrawal_created',
            'wallet_withdrawal_status',
            'wallet_topup_verified',
            'credit_granted',
            'coupon_assigned',
            'support_ticket_created',
            'support_ticket_customer_reply',
            'support_ticket_admin_reply',
            'support_cancel_created',
            'support_change_created',
            'support_request_customer_reply',
            'support_request_admin_reply',
            'support_request_reviewed',
        ];
    }

    private static function is_removed_global_workflow(
        string $event,
        string $audience
    ): bool {
        return $audience === self::AUDIENCE_GLOBAL_ADMIN
            && (
                array_key_exists(
                    $event,
                    GFCB_Notify::workflow_event_labels()
                )
                || array_key_exists(
                    $event,
                    GFCB_Notify::event_labels()
                )
            );
    }

    public static function allowed_audiences(): array {
        return [
            self::AUDIENCE_CUSTOMER,
            self::AUDIENCE_CALENDAR_ADMIN,
            self::AUDIENCE_GLOBAL_ADMIN,
        ];
    }

    public static function allowed_channels(): array {
        return [
            self::CHANNEL_EMAIL,
            self::CHANNEL_SMS,
        ];
    }

    public static function allowed_statuses(): array {
        return [
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
            self::STATUS_SENT,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
        ];
    }

    /**
     * افزودن یک پیام به صف.
     *
     * هر گیرنده و هر کانال باید یک آیتم مستقل داشته باشد.
     *
     * @return int|WP_Error
     */
    public static function enqueue(
        string $event_type,
        string $audience,
        string $channel,
        string $recipient,
        string $message,
        array $args = []
    ) {
        global $wpdb;

        $event_type = sanitize_key(
            $event_type
        );

        $audience = sanitize_key(
            $audience
        );

        $channel = sanitize_key(
            $channel
        );

        if (
            self::is_removed_global_workflow(
                $event_type,
                $audience
            )
        ) {
            return new WP_Error(
                'global_workflow_removed',
                'اطلاع‌رسانی مستقل رویدادهای مدیرکل حذف شده است.'
            );
        }

        if (
            ! in_array(
                $event_type,
                self::allowed_events(),
                true
            )
        ) {
            return new WP_Error(
                'invalid_notification_event',
                'رویداد اطلاع‌رسانی معتبر نیست.'
            );
        }

        if (
            ! in_array(
                $audience,
                self::allowed_audiences(),
                true
            )
        ) {
            return new WP_Error(
                'invalid_notification_audience',
                'مخاطب اطلاع‌رسانی معتبر نیست.'
            );
        }

        if (
            ! in_array(
                $channel,
                self::allowed_channels(),
                true
            )
        ) {
            return new WP_Error(
                'invalid_notification_channel',
                'کانال اطلاع‌رسانی معتبر نیست.'
            );
        }

        $recipient = self::sanitize_recipient(
            $channel,
            $recipient
        );

        if ( is_wp_error( $recipient ) ) {
            return $recipient;
        }

        $message = self::sanitize_message(
            $message
        );

        if ( $message === '' ) {
            return new WP_Error(
                'empty_notification_message',
                'متن اطلاع‌رسانی خالی است.'
            );
        }

        $subject = sanitize_text_field(
            (string) ( $args['subject'] ?? '' )
        );

        if (
            $channel === self::CHANNEL_EMAIL
            && $subject === ''
        ) {
            $subject = 'اطلاع‌رسانی سفارش';
        }

        $reservation_id = absint(
            $args['reservation_id'] ?? 0
        );

        if ( $reservation_id > 0 ) {
            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'notification_reservation_not_found',
                    'رزرو مرتبط با اطلاع‌رسانی یافت نشد.'
                );
            }
        }

        $payload = self::encode_payload(
            $args['payload'] ?? null
        );

        if ( is_wp_error( $payload ) ) {
            return $payload;
        }

        $max_attempts = absint(
            $args['max_attempts']
                ?? self::DEFAULT_MAX_ATTEMPTS
        );

        $max_attempts = max(
            1,
            min( 20, $max_attempts )
        );

        $available_at = self::sanitize_available_at(
            (string) ( $args['available_at'] ?? '' )
        );

        $idempotency_key = self::sanitize_idempotency_key(
            (string) ( $args['idempotency_key'] ?? '' )
        );

        if ( $idempotency_key === '' ) {
            return new WP_Error(
                'missing_notification_idempotency_key',
                'کلید یکتای اطلاع‌رسانی ارسال نشده است.'
            );
        }

        $existing_id = self::find_by_idempotency_key(
            $idempotency_key
        );

        if ( $existing_id > 0 ) {
            return $existing_id;
        }

        $now = current_time( 'mysql' );

        $inserted = $wpdb->insert(
            GFCB_DB::notification_queue_table(),
            [
                'reservation_id' => $reservation_id,
                'event_type'     => $event_type,
                'audience'       => $audience,
                'channel'        => $channel,
                'recipient'      => $recipient,
                'subject'        => $subject !== ''
                    ? $subject
                    : null,
                'message'        => $message,
                'payload'        => $payload,
                'status'         => self::STATUS_PENDING,
                'attempts'       => 0,
                'max_attempts'   => $max_attempts,
                'available_at'   => $available_at,
                'claimed_at'     => null,
                'sent_at'        => null,
                'last_error'     => null,
                'idempotency_key'=> $idempotency_key,
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
            [
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            ]
        );

        if ( false === $inserted ) {
            /*
             * ممکن است پردازش دیگری همان کلید یکتا را
             * چند میلی‌ثانیه زودتر ثبت کرده باشد.
             */
            $existing_id = self::find_by_idempotency_key(
                $idempotency_key
            );

            if ( $existing_id > 0 ) {
                return $existing_id;
            }

            return new WP_Error(
                'notification_queue_insert_failed',
                'افزودن اطلاع‌رسانی به صف ناموفق بود.'
            );
        }

        $queue_id = (int) $wpdb->insert_id;



        return $queue_id;
    }

    /**
     * پیدا کردن آیتم صف با کلید یکتا.
     */
    public static function find_by_idempotency_key(
        string $idempotency_key
    ): int {
        global $wpdb;

        $idempotency_key = self::sanitize_idempotency_key(
            $idempotency_key
        );

        if ( $idempotency_key === '' ) {
            return 0;
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id
                 FROM ' . GFCB_DB::notification_queue_table() . '
                 WHERE idempotency_key = %s
                 LIMIT 1',
                $idempotency_key
            )
        );
    }

    /**
     * دریافت یک آیتم صف.
     */
    public static function get(
        int $queue_id
    ): ?object {
        global $wpdb;

        if ( $queue_id <= 0 ) {
            return null;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::notification_queue_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $queue_id
            )
        );

        if ( ! $row ) {
            return null;
        }

        $row->payload = self::decode_payload(
            $row->payload ?? null
        );

        return $row;
    }

    /**
     * دریافت آیتم‌های یک رزرو.
     */
    public static function get_for_reservation(
        int $reservation_id,
        int $limit = 100
    ): array {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return [];
        }

        $limit = max(
            1,
            min( 500, $limit )
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::notification_queue_table() . '
                 WHERE reservation_id = %d
                 ORDER BY id DESC
                 LIMIT %d',
                $reservation_id,
                $limit
            )
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        foreach ( $rows as $row ) {
            $row->payload = self::decode_payload(
                $row->payload ?? null
            );
        }

        return $rows;
    }
    
    public static function display_message(
        object $item
    ): string {
        $message = (string) (
            $item->message
            ?? ''
        );

        $channel = sanitize_key(
            (string) (
                $item->channel
                ?? ''
            )
        );

        /*
         * ایمیل و خلاصه پیام دستی نباید به‌عنوان قالب موقعیتی بازنویسی شوند.
         */
        if (
            $channel !== self::CHANNEL_SMS
            || (string) ( $item->event_type ?? '' ) === 'admin_manual_message'
        ) {
            return $message;
        }

        $payload = is_array(
            $item->payload
            ?? null
        )
            ? $item->payload
            : [];

        $pattern_vars = $payload['pattern_vars']
            ?? '';

        if ( is_array( $pattern_vars ) ) {
            $values = array_values(
                $pattern_vars
            );

        } else {
            $pattern_vars = trim(
                (string) $pattern_vars
            );

            $values = $pattern_vars !== ''
                ? explode(
                    ';',
                    $pattern_vars
                )
                : [];
        }

        $values = array_map(
            static function ( $value ): string {
                $value = trim(
                    (string) $value
                );

                return $value !== ''
                    ? $value
                    : '—';
            },
            $values
        );

        foreach ( $values as $index => $value ) {
            $message = str_replace(
                '{' . $index . '}',
                $value,
                $message
            );
        }

        /*
         * در رکوردهای قدیمی ممکن است payload ناقص باشد. در این
         * شرایط نباید Placeholder خام به مدیر نمایش داده شود.
         */
        $message = preg_replace(
            '/\{\d+\}/u',
            '—',
            $message
        );

        return is_string( $message )
            ? $message
            : '';
    }
    
    public static function query(
        array $args = []
    ): array {
        global $wpdb;

        $channel = sanitize_key(
            (string) (
                $args['channel']
                ?? ''
            )
        );

        $status = sanitize_key(
            (string) (
                $args['status']
                ?? ''
            )
        );

        $search = sanitize_text_field(
            (string) (
                $args['search']
                ?? ''
            )
        );

        $reservation_id = absint(
            $args['reservation_id']
            ?? 0
        );

        $limit = max(
            1,
            min(
                500,
                absint(
                    $args['limit']
                    ?? 50
                )
            )
        );

        $offset = max(
            0,
            absint(
                $args['offset']
                ?? 0
            )
        );

        [
            $where_sql,
            $where_params,
        ] = self::query_conditions(
            $channel,
            $status,
            $search,
            $reservation_id
        );

        $sql = 'SELECT *
                FROM ' . GFCB_DB::notification_queue_table() . '
                WHERE ' . $where_sql . '
                ORDER BY id DESC
                LIMIT %d OFFSET %d';

        $params = array_merge(
            $where_params,
            [
                $limit,
                $offset,
            ]
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        foreach ( $rows as $row ) {
            $row->payload = self::decode_payload(
                $row->payload
                ?? null
            );
        }

        return $rows;
    }

    public static function count(
        array $args = []
    ): int {
        global $wpdb;

        $channel = sanitize_key(
            (string) (
                $args['channel']
                ?? ''
            )
        );

        $status = sanitize_key(
            (string) (
                $args['status']
                ?? ''
            )
        );

        $search = sanitize_text_field(
            (string) (
                $args['search']
                ?? ''
            )
        );

        $reservation_id = absint(
            $args['reservation_id']
            ?? 0
        );

        [
            $where_sql,
            $where_params,
        ] = self::query_conditions(
            $channel,
            $status,
            $search,
            $reservation_id
        );

        $sql = 'SELECT COUNT(*)
                FROM ' . GFCB_DB::notification_queue_table() . '
                WHERE ' . $where_sql;

        if ( ! empty( $where_params ) ) {
            $sql = $wpdb->prepare(
                $sql,
                $where_params
            );
        }

        return (int) $wpdb->get_var(
            $sql
        );
    }

    public static function retry_failed(
        int $queue_id,
        int $admin_id = 0
    ) {
        global $wpdb;

        if ( $queue_id <= 0 ) {
            return new WP_Error(
                'invalid_notification_queue_id',
                'شناسه اطلاع‌رسانی معتبر نیست.'
            );
        }

        $item = self::get(
            $queue_id
        );

        if ( ! $item ) {
            return new WP_Error(
                'notification_queue_item_not_found',
                'رکورد اطلاع‌رسانی یافت نشد.'
            );
        }

        if (
            (string) (
                $item->status
                ?? ''
            ) !== self::STATUS_FAILED
        ) {
            return new WP_Error(
                'notification_retry_status_invalid',
                'فقط اطلاع‌رسانی ناموفق قابل ارسال مجدد است.'
            );
        }

        if (
            (string) $item->event_type
                === 'reservation_reminder'
            && ! self::reminder_matches(
                $item,
                GFCB_Reservation::get(
                    (int) $item->reservation_id
                )
            )
        ) {
            return new WP_Error(
                'notification_retry_stale_reminder',
                'یادآوری چرخه قبلی یا سفارش غیرفعال قابل ارسال مجدد نیست.'
            );
        }

        $channel = sanitize_key(
            (string) (
                $item->channel
                ?? ''
            )
        );

        if (
            ! in_array(
                $channel,
                self::allowed_channels(),
                true
            )
        ) {
            return new WP_Error(
                'notification_retry_channel_invalid',
                'کانال اطلاع‌رسانی معتبر نیست.'
            );
        }

        if (
            (string) $item->event_type === 'admin_manual_message'
            && $channel === self::CHANNEL_SMS
        ) {
            $validation = self::prepare_manual_sms(
                is_array( $item->payload ?? null ) ? $item->payload : []
            );
            if ( is_wp_error( $validation ) ) {
                return $validation;
            }
        }

        $now = current_time(
            'mysql'
        );

        /*
         * attempts صفر می‌شود تا چرخه تلاش Queue دوباره از ابتدا
         * و با همان max_attempts اجرا شود.
         */
        $transaction = false;

        try {
            if (
                (string) $item->event_type
                === 'reservation_reminder'
            ) {
                if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
                    return new WP_Error(
                        'notification_retry_transaction_failed',
                        'شروع تراکنش ارسال مجدد ناموفق بود.'
                    );
                }

                $transaction = true;

                $reservation = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT *
                         FROM ' . GFCB_DB::reservations_table() . '
                         WHERE id = %d
                         FOR UPDATE',
                        (int) $item->reservation_id
                    )
                );

                if ( $wpdb->last_error !== '' ) {
                    return new WP_Error(
                        'notification_retry_database_error',
                        'قفل‌گذاری سفارش برای ارسال مجدد ناموفق بود.'
                    );
                }

                if ( ! self::reminder_matches( $item, $reservation ) ) {
                    return new WP_Error(
                        'notification_retry_stale_reminder',
                        'یادآوری چرخه قبلی یا سفارش غیرفعال قابل ارسال مجدد نیست.'
                    );
                }
            }

            $updated = $wpdb->query(
                $wpdb->prepare(
                    'UPDATE ' . GFCB_DB::notification_queue_table() . '
                     SET status = %s,
                         reminder_sync_pending = CASE
                             WHEN event_type = %s THEN 1
                             ELSE 0
                         END,
                         attempts = 0,
                         available_at = %s,
                         claimed_at = NULL,
                         sent_at = NULL,
                         last_error = NULL,
                         updated_at = %s
                     WHERE id = %d
                       AND status = %s',
                    self::STATUS_PENDING,
                    'reservation_reminder',
                    $now,
                    $now,
                    $queue_id,
                    self::STATUS_FAILED
                )
            );

            if ( false === $updated ) {
                return new WP_Error(
                    'notification_retry_database_error',
                    'خطای دیتابیس هنگام ثبت ارسال مجدد.'
                );
            }

            if ( 1 !== (int) $updated ) {
                return new WP_Error(
                    'notification_retry_conflict',
                    'وضعیت اطلاع‌رسانی هم‌زمان تغییر کرده است. صفحه را تازه‌سازی کنید.'
                );
            }

            if ( $transaction ) {
                if ( false === $wpdb->query( 'COMMIT' ) ) {
                    return new WP_Error(
                        'notification_retry_commit_failed',
                        'ثبت نهایی ارسال مجدد ناموفق بود.'
                    );
                }

                $transaction = false;
            }
        } finally {
            if ( $transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }
        }

        if (
            (string) $item->event_type
            === 'reservation_reminder'
        ) {
            self::sync_reminder_delivery_status(
                $item
            );
        }

        $reservation_id = (int) (
            $item->reservation_id
            ?? 0
        );

        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::log(
                'info',
                $channel,
                $channel === self::CHANNEL_SMS
                    ? 'پیامک ناموفق برای ارسال مجدد در صف قرار گرفت.'
                    : 'ایمیل ناموفق برای ارسال مجدد در صف قرار گرفت.',
                [
                    'reservation_id' => $reservation_id,
                    'queue_id'       => $queue_id,
                    'event'          => (string) (
                        $item->event_type
                        ?? ''
                    ),
                    'audience'       => (string) (
                        $item->audience
                        ?? ''
                    ),
                    'recipient'      => (string) (
                        $item->recipient
                        ?? ''
                    ),
                    'admin_id'       => max(
                        0,
                        $admin_id
                    ),
                ]
            );
        }



        return true;
    }
    
    public static function release_pending_now(
        int $queue_id,
        int $admin_id = 0
    ) {
        global $wpdb;

        if ( $queue_id <= 0 ) {
            return new WP_Error(
                'invalid_notification_queue_id',
                'شناسه اطلاع‌رسانی معتبر نیست.'
            );
        }

        $item = self::get(
            $queue_id
        );

        if ( ! $item ) {
            return new WP_Error(
                'notification_queue_item_not_found',
                'رکورد اطلاع‌رسانی یافت نشد.'
            );
        }

        if (
            (string) (
                $item->status
                ?? ''
            ) !== self::STATUS_PENDING
        ) {
            return new WP_Error(
                'notification_release_status_invalid',
                'فقط اطلاع‌رسانی در صف قابل انتقال به زمان فعلی است.'
            );
        }

        if ( ! empty( $item->claimed_at ) ) {
            return new WP_Error(
                'notification_release_already_claimed',
                'این اطلاع‌رسانی هم‌اکنون توسط پردازشگر صف دریافت شده است.'
            );
        }

        $now = current_time(
            'mysql'
        );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::notification_queue_table() . '
                 SET available_at = %s,
                     updated_at = %s
                 WHERE id = %d
                   AND status = %s
                   AND claimed_at IS NULL',
                $now,
                $now,
                $queue_id,
                self::STATUS_PENDING
            )
        );

        if ( false === $updated ) {
            return new WP_Error(
                'notification_release_database_error',
                'خطای دیتابیس هنگام تغییر زمان ارسال.'
            );
        }

        if ( 1 !== (int) $updated ) {
            return new WP_Error(
                'notification_release_conflict',
                'وضعیت اطلاع‌رسانی هم‌زمان تغییر کرده است. صفحه را تازه‌سازی کنید.'
            );
        }

        $channel = sanitize_key(
            (string) (
                $item->channel
                ?? ''
            )
        );

        $reservation_id = (int) (
            $item->reservation_id
            ?? 0
        );

        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::log(
                'info',
                $channel,
                $channel === self::CHANNEL_SMS
                    ? 'پیامک زمان‌بندی‌شده به ابتدای صف منتقل شد.'
                    : 'ایمیل زمان‌بندی‌شده به ابتدای صف منتقل شد.',
                [
                    'reservation_id' => $reservation_id,
                    'queue_id'       => $queue_id,
                    'event'          => (string) (
                        $item->event_type
                        ?? ''
                    ),
                    'recipient'      => (string) (
                        $item->recipient
                        ?? ''
                    ),
                    'admin_id'       => max(
                        0,
                        $admin_id
                    ),
                ]
            );
        }



        return true;
    }
    
    public static function cancel_pending(
        int $queue_id,
        int $admin_id = 0
    ) {
        global $wpdb;

        if ( $queue_id <= 0 ) {
            return new WP_Error(
                'invalid_notification_queue_id',
                'شناسه اطلاع‌رسانی معتبر نیست.'
            );
        }

        $item = self::get(
            $queue_id
        );

        if ( ! $item ) {
            return new WP_Error(
                'notification_queue_item_not_found',
                'رکورد اطلاع‌رسانی یافت نشد.'
            );
        }

        if (
            (string) (
                $item->status
                ?? ''
            ) !== self::STATUS_PENDING
        ) {
            return new WP_Error(
                'notification_cancel_status_invalid',
                'فقط اطلاع‌رسانی در صف قابل لغو است.'
            );
        }

        if ( ! empty( $item->claimed_at ) ) {
            return new WP_Error(
                'notification_cancel_already_claimed',
                'این اطلاع‌رسانی هم‌اکنون توسط پردازشگر صف دریافت شده و قابل لغو نیست.'
            );
        }

        $now = current_time(
            'mysql'
        );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::notification_queue_table() . '
                 SET status = %s,
                     reminder_sync_pending = CASE
                         WHEN event_type = %s THEN 1
                         ELSE 0
                     END,
                     claimed_at = NULL,
                     last_error = NULL,
                     updated_at = %s
                 WHERE id = %d
                   AND status = %s
                   AND claimed_at IS NULL',
                self::STATUS_CANCELLED,
                'reservation_reminder',
                $now,
                $queue_id,
                self::STATUS_PENDING
            )
        );

        if ( false === $updated ) {
            return new WP_Error(
                'notification_cancel_database_error',
                'خطای دیتابیس هنگام لغو اطلاع‌رسانی.'
            );
        }

        if ( 1 !== (int) $updated ) {
            return new WP_Error(
                'notification_cancel_conflict',
                'وضعیت اطلاع‌رسانی هم‌زمان تغییر کرده است. صفحه را تازه‌سازی کنید.'
            );
        }

        $channel = sanitize_key(
            (string) (
                $item->channel
                ?? ''
            )
        );

        $reservation_id = (int) (
            $item->reservation_id
            ?? 0
        );

        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::log(
                'info',
                $channel,
                $channel === self::CHANNEL_SMS
                    ? 'پیامک در صف توسط مدیر لغو شد.'
                    : 'ایمیل در صف توسط مدیر لغو شد.',
                [
                    'reservation_id' => $reservation_id,
                    'queue_id'       => $queue_id,
                    'event'          => (string) (
                        $item->event_type
                        ?? ''
                    ),
                    'recipient'      => (string) (
                        $item->recipient
                        ?? ''
                    ),
                    'admin_id'       => max(
                        0,
                        $admin_id
                    ),
                ]
            );
        }

        /*
         * اگر Queue Item مربوط به Reminder باشد، وضعیت کلی Reminder
         * رزرو نیز باید دوباره محاسبه شود.
         */
        if (
            (string) (
                $item->event_type
                ?? ''
            ) === 'reservation_reminder'
        ) {
            self::sync_reminder_delivery_status(
                $item
            );
        }

        return true;
    }

    public static function delete(
        int $queue_id,
        int $admin_id = 0
    ) {
        $result = self::delete_many(
            [
                $queue_id,
            ],
            $admin_id
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return true;
    }

    public static function delete_many(
        array $queue_ids,
        int $admin_id = 0
    ) {
        global $wpdb;

        $queue_ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'absint',
                        $queue_ids
                    )
                )
            )
        );

        if ( empty( $queue_ids ) ) {
            return new WP_Error(
                'empty_notification_queue_ids',
                'هیچ اطلاع‌رسانی برای حذف انتخاب نشده است.'
            );
        }

        if ( count( $queue_ids ) > 500 ) {
            return new WP_Error(
                'notification_bulk_delete_limit',
                'در هر عملیات حداکثر ۵۰۰ اطلاع‌رسانی قابل حذف است.'
            );
        }

        $table = GFCB_DB::notification_queue_table();

        $placeholders = implode(
            ', ',
            array_fill(
                0,
                count( $queue_ids ),
                '%d'
            )
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT
                    id,
                    reservation_id,
                    event_type,
                    audience,
                    channel,
                    recipient,
                    status,
                    claimed_at,
                    reminder_sync_pending
                 FROM {$table}
                 WHERE id IN ({$placeholders})
                 FOR UPDATE",
                $queue_ids
            )
        );

        if (
            ! is_array( $rows )
            || count( $rows ) !== count( $queue_ids )
        ) {
            return new WP_Error(
                'notification_bulk_delete_missing_rows',
                'یک یا چند رکورد انتخاب‌شده یافت نشد یا قبلاً حذف شده است.'
            );
        }

        foreach ( $rows as $row ) {
            if (
                (string) ( $row->event_type ?? '' )
                    === 'reservation_reminder'
                && (
                    (string) ( $row->status ?? '' )
                        !== self::STATUS_FAILED
                    || ! empty( $row->reminder_sync_pending )
                )
            ) {
                return new WP_Error(
                    'notification_reminder_delete_forbidden',
                    'فقط یادآوری ناموفق پس از تکمیل همگام‌سازی قابل حذف است؛ یادآوری در صف را از گزینه لغو متوقف کنید.'
                );
            }

            $channel = sanitize_key(
                (string) (
                    $row->channel
                    ?? ''
                )
            );

            if (
                ! in_array(
                    $channel,
                    self::allowed_channels(),
                    true
                )
            ) {
                return new WP_Error(
                    'notification_delete_channel_invalid',
                    'کانال یکی از اطلاع‌رسانی‌های انتخاب‌شده معتبر نیست.'
                );
            }

            if (
                (string) (
                    $row->status
                    ?? ''
                ) === self::STATUS_PROCESSING
                || ! empty(
                    $row->claimed_at
                )
            ) {
                return new WP_Error(
                    'notification_delete_processing',
                    'اطلاع‌رسانی در حال پردازش قابل حذف نیست. پس از پایان پردازش دوباره تلاش کنید.'
                );
            }
        }

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'notification_delete_transaction_failed',
                'شروع تراکنش حذف اطلاع‌رسانی ناموفق بود؛ هیچ رکوردی حذف نشد.'
            );
        }

        try {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                        id,
                        reservation_id,
                        event_type,
                        audience,
                        channel,
                        recipient,
                        status,
                        claimed_at,
                        reminder_sync_pending
                     FROM {$table}
                     WHERE id IN ({$placeholders})
                     FOR UPDATE",
                    $queue_ids
                )
            );

            if (
                ! is_array( $rows )
                || count( $rows ) !== count( $queue_ids )
            ) {
                throw new RuntimeException(
                    'یک یا چند رکورد انتخاب‌شده یافت نشد یا قبلاً حذف شده است.'
                );
            }

            foreach ( $rows as $row ) {
                if (
                    (string) ( $row->event_type ?? '' )
                        === 'reservation_reminder'
                    && (
                        (string) ( $row->status ?? '' )
                            !== self::STATUS_FAILED
                        || ! empty( $row->reminder_sync_pending )
                    )
                ) {
                    throw new RuntimeException(
                        'فقط یادآوری ناموفق پس از تکمیل همگام‌سازی قابل حذف است؛ هیچ رکورد دیگری حذف نشد.'
                    );
                }

                $channel = sanitize_key(
                    (string) (
                        $row->channel
                        ?? ''
                    )
                );

                if (
                    ! in_array(
                        $channel,
                        self::allowed_channels(),
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'کانال یکی از اطلاع‌رسانی‌های انتخاب‌شده معتبر نیست.'
                    );
                }

                if (
                    (string) (
                        $row->status
                        ?? ''
                    ) === self::STATUS_PROCESSING
                    || ! empty(
                        $row->claimed_at
                    )
                ) {
                    throw new RuntimeException(
                        'اطلاع‌رسانی در حال پردازش قابل حذف نیست.'
                    );
                }
            }

            $delete_params = array_merge(
                $queue_ids,
                [
                    self::STATUS_PROCESSING,
                    'reservation_reminder',
                    'reservation_reminder',
                    self::STATUS_FAILED,
                ]
            );

            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$table}
                     WHERE id IN ({$placeholders})
                       AND status <> %s
                       AND (
                           event_type <> %s
                           OR (
                               event_type = %s
                               AND status = %s
                               AND reminder_sync_pending = 0
                           )
                       )
                       AND claimed_at IS NULL",
                    $delete_params
                )
            );

            if ( false === $deleted ) {
                throw new RuntimeException(
                    'خطای دیتابیس هنگام حذف اطلاع‌رسانی‌ها.'
                );
            }

            if ( count( $queue_ids ) !== (int) $deleted ) {
                throw new RuntimeException(
                    'وضعیت یک یا چند اطلاع‌رسانی هم‌زمان تغییر کرده است.'
                );
            }

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException(
                    'ثبت نهایی حذف اطلاع‌رسانی ناموفق بود؛ نتیجه عملیات را دوباره بررسی کنید.'
                );
            }

        } catch ( Throwable $exception ) {
            $wpdb->query(
                'ROLLBACK'
            );

            return new WP_Error(
                'notification_bulk_delete_failed',
                $exception->getMessage()
            );
        }

        if ( class_exists( 'GFCB_Logger' ) ) {
            foreach ( $rows as $row ) {
                $channel = sanitize_key(
                    (string) $row->channel
                );

                GFCB_Logger::log(
                    'info',
                    $channel,
                    $channel === self::CHANNEL_SMS
                        ? 'رکورد پیامک توسط مدیر حذف شد.'
                        : 'رکورد ایمیل توسط مدیر حذف شد.',
                    [
                        'reservation_id' => (int) (
                            $row->reservation_id
                            ?? 0
                        ),

                        'queue_id' => (int) $row->id,

                        'event' => (string) (
                            $row->event_type
                            ?? ''
                        ),

                        'audience' => (string) (
                            $row->audience
                            ?? ''
                        ),

                        'recipient' => (string) (
                            $row->recipient
                            ?? ''
                        ),

                        'admin_id' => max(
                            0,
                            $admin_id
                        ),
                    ]
                );
            }
        }

        return [
            'deleted' => count( $queue_ids ),
        ];
    }

    private static function query_conditions(
        string $channel,
        string $status,
        string $search,
        int $reservation_id
    ): array {
        global $wpdb;

        $where = [
            '1 = 1',
        ];

        $params = [];

        if (
            $channel !== ''
            && in_array(
                $channel,
                self::allowed_channels(),
                true
            )
        ) {
            $where[]  = 'channel = %s';
            $params[] = $channel;
        }

        if (
            $status !== ''
            && in_array(
                $status,
                self::allowed_statuses(),
                true
            )
        ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        if ( $reservation_id > 0 ) {
            $where[]  = 'reservation_id = %d';
            $params[] = $reservation_id;
        }

        if ( $search !== '' ) {
            $like = '%'
                . $wpdb->esc_like( $search )
                . '%';

            $where[] = '(
                recipient LIKE %s
                OR subject LIKE %s
                OR message LIKE %s
                OR event_type LIKE %s
                OR payload LIKE %s
            )';

            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        return [
            implode(
                ' AND ',
                $where
            ),
            $params,
        ];
    }

    /**
     * اجرای یک batch از صف.
     */
    public static function process(): void {
        global $wpdb;

        self::release_stale_claims();
        self::reconcile_reminder_delivery_status();

        $table = GFCB_DB::notification_queue_table();
        $now   = current_time( 'mysql' );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id
                 FROM {$table}
                 WHERE status = %s
                   AND attempts < max_attempts
                   AND available_at <= %s
                   AND claimed_at IS NULL
                 ORDER BY available_at ASC, id ASC
                 LIMIT %d",
                self::STATUS_PENDING,
                $now,
                self::BATCH_SIZE
            )
        );

        if (
            null === $rows
            && $wpdb->last_error !== ''
        ) {
            return;
        }

        foreach ( (array) $rows as $row ) {
            $queue_id = (int) (
                $row->id ?? 0
            );

            if ( $queue_id <= 0 ) {
                continue;
            }

            $item = self::claim(
                $queue_id
            );

            if ( ! $item ) {
                continue;
            }

            /*
             * آیتم قدیمیِ رویداد حذف‌شده نباید ارسال شود.
             * رکورد برای سابقه حفظ می‌شود و فقط وضعیت آن لغو می‌شود.
             */
            $cancel_reason = '';

            if (
                (string) $item->event_type
                    === 'reservation_reminder'
                && ! self::reminder_matches(
                    $item,
                    GFCB_Reservation::get(
                        (int) $item->reservation_id
                    )
                )
            ) {
                $cancel_reason = 'چرخه یا وضعیت یادآوری پیش از ارسال تغییر کرده است.';
            }

            if (
                (string) $item->event_type === 'admin_manual_message'
                && (string) $item->channel === self::CHANNEL_SMS
            ) {
                $validation = self::prepare_manual_sms(
                    is_array( $item->payload ?? null ) ? $item->payload : []
                );
                if ( is_wp_error( $validation ) ) {
                    $cancel_reason = $validation->get_error_message();
                }
            }

            $payload_source = is_array( $item->payload ?? null )
                ? ( $item->payload['source'] ?? '' )
                : '';

            if (
                in_array(
                    (string) $item->event_type,
                    [
                        'customer_request_created',
                        'customer_request_reviewed',
                    ],
                    true
                )
                && GFCB_Support_Notifications::global_settings_active()
            ) {
                $cancel_reason = 'رویداد قدیمی درخواست با انتشار تنظیمات همگانی جایگزین شده است؛ پیام دوباره ساخته نمی‌شود.';
            } elseif (
                $payload_source !== 'support'
                && array_key_exists(
                    (string) $item->event_type,
                    GFCB_Support_Notifications::events()
                )
            ) {
                $validation = GFCB_Support_Notifications::validate_delivery(
                    $item
                );

                if ( is_wp_error( $validation ) ) {
                    $cancel_reason = $validation->get_error_message();
                }
            }

            if (
                ! in_array(
                    (string) $item->event_type,
                    self::allowed_events(),
                    true
                )
            ) {
                $cancel_reason = 'این رویداد دیگر پشتیبانی نمی‌شود.';
            } elseif (
                self::is_removed_global_workflow(
                    (string) $item->event_type,
                    (string) $item->audience
                )
            ) {
                $cancel_reason = 'اطلاع‌رسانی مستقل رویدادهای مدیرکل حذف شده است.';
            } elseif (
                (
                    is_array(
                        $item->payload ?? null
                    )
                        ? (
                            $item->payload['source']
                            ?? ''
                        )
                        : ''
                ) === 'support'
            ) {
                $validation = GFCB_Support_Notifications::validate_delivery(
                    $item
                );

                if (
                    is_wp_error(
                        $validation
                    )
                ) {
                    $cancel_reason = $validation->get_error_message();
                }

            } elseif (
                in_array(
                    (string) $item->event_type,
                    [ 'credit_granted', 'coupon_assigned' ],
                    true
                )
            ) {
                $validation = GFCB_Benefit_Notifications::validate_delivery(
                    $item
                );

                if ( is_wp_error( $validation ) ) {
                    $cancel_reason = $validation->get_error_message();
                }
            } elseif (
                in_array(
                    (string) $item->event_type,
                    [
                        'wallet_withdrawal_created',
                        'wallet_withdrawal_status',
                        'wallet_topup_verified',
                    ],
                    true
                )
            ) {
                $validation = GFCB_Finance_Notifications::validate_delivery(
                    $item
                );

                if ( is_wp_error( $validation ) ) {
                    $cancel_reason = $validation->get_error_message();
                }
            }

            if (
                $cancel_reason === ''
                && (string) $item->audience === self::AUDIENCE_CALENDAR_ADMIN
                && array_key_exists(
                    (string) $item->event_type,
                    GFCB_Notify::workflow_event_labels()
                )
            ) {
                $recipients = (string) $item->channel === self::CHANNEL_EMAIL
                    ? GFCB_Finance_Notifications::admin_email_recipients()
                    : GFCB_Finance_Notifications::admin_mobile_recipients();

                $recipient = (string) $item->channel === self::CHANNEL_EMAIL
                    ? GFCB_User_Identity::normalize_email(
                        (string) $item->recipient
                    )
                    : GFCB_User_Identity::normalize_mobile(
                        (string) $item->recipient
                    );

                if (
                    ! in_array(
                        $recipient,
                        $recipients,
                        true
                    )
                ) {
                    $cancel_reason = 'گیرنده قبلی تقویم در فهرست مشترک مدیرکل نیست؛ پیام ارسال نشد.';
                }
            }

            if (
                $cancel_reason === ''
                && (string) $item->audience === self::AUDIENCE_CUSTOMER
                && (
                    array_key_exists(
                        (string) $item->event_type,
                        GFCB_Notify::workflow_event_labels()
                    )
                    || (string) $item->event_type === 'admin_manual_message'
                )
            ) {
                $owner_reservation = GFCB_Reservation::get(
                    (int) $item->reservation_id
                );

                $owner_id = $owner_reservation
                    ? (int) $owner_reservation->user_id
                    : 0;

                if ( $owner_id > 0 ) {
                    $current_recipient = GFCB_User_Identity::notification_contact(
                        $owner_id,
                        (string) $item->channel
                    );

                    $queued_recipient = (string) $item->channel === self::CHANNEL_EMAIL
                        ? GFCB_User_Identity::normalize_email(
                            (string) $item->recipient
                        )
                        : GFCB_User_Identity::normalize_mobile(
                            (string) $item->recipient
                        );

                    if (
                        $current_recipient === ''
                        || $current_recipient !== $queued_recipient
                    ) {
                        $cancel_reason = 'اطلاعات تماس مالک تغییر کرده یا معتبر نیست؛ پیام قدیمی به گیرنده دیگری منتقل نمی‌شود.';
                    }
                }
            }

            if ( $cancel_reason !== '' ) {
                $cancelled = $wpdb->update(
                    $table,
                    [
                        'status' => self::STATUS_CANCELLED,
                        'reminder_sync_pending' => (
                            (string) $item->event_type === 'reservation_reminder'
                        ) ? 1 : 0,
                        'claimed_at' => null,
                        'last_error' => $cancel_reason,
                        'updated_at' => current_time( 'mysql' ),
                    ],
                    [
                        'id' => $queue_id,
                        'status' => self::STATUS_PROCESSING,
                        'attempts' => (int) $item->attempts,
                        'claimed_at' => (string) $item->claimed_at,
                    ]
                );

                if ( false === $cancelled ) {
                    GFCB_Logger::error(
                        'notify',
                        'لغو آیتم صف انجام نشد.',
                        [
                            'queue_id' => $queue_id,
                        ]
                    );
                }

                if (
                    1 === (int) $cancelled
                    && (string) $item->event_type
                        === 'reservation_reminder'
                ) {
                    self::sync_reminder_delivery_status(
                        $item
                    );
                }

                continue;
            }

            $result = self::send(
                $item
            );

            if ( ! empty( $result['ok'] ) ) {
                self::mark_sent(
                    $item,
                    $result
                );

                continue;
            }

            self::mark_failed_attempt(
                $item,
                (string) (
                    $result['error']
                    ?? 'خطای نامشخص در ارسال اطلاع‌رسانی.'
                )
            );
        }
    }

    /**
     * claim اتمیک یک پیام.
     *
     * مقدار بازگشتی null یعنی آیتم توسط پردازش دیگری claim شده
     * یا دیگر در وضعیت قابل پردازش نیست.
     */
    private static function reminder_matches(
        object $item,
        ?object $reservation
    ): bool {
        $payload = is_array( $item->payload ?? null )
            ? $item->payload
            : [];

        return $reservation
            && (int) $reservation->reminder_cycle > 0
            && (
                $payload['reference'] ?? ''
            ) === 'reminder-' . (string) $reservation->reminder_cycle
            && ! empty( $reservation->reminder_queued_at )
            && ! empty( $reservation->remind_at )
            && (string) $reservation->remind_at <= current_time( 'mysql' )
            && in_array(
                (string) $reservation->status,
                [
                    GFCB_Order_Status::CONFIRMED,
                    GFCB_Order_Status::AWAITING_REVIEW,
                ],
                true
            );
    }

    private static function claim(
        int $queue_id
    ): ?object {
        global $wpdb;

        $table = GFCB_DB::notification_queue_table();

        $item = self::get( $queue_id );

        if ( ! $item ) {
            return null;
        }

        $transaction = false;

        try {
            if (
                (string) $item->event_type
                === 'reservation_reminder'
            ) {
                if (
                    false === $wpdb->query(
                        'START TRANSACTION'
                    )
                ) {
                    return null;
                }

                $transaction = true;

                $reservation = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT *
                         FROM ' . GFCB_DB::reservations_table() . '
                         WHERE id = %d
                         FOR UPDATE',
                        (int) $item->reservation_id
                    )
                );

                if ( $wpdb->last_error !== '' ) {
                    return null;
                }

                if (
                    ! self::reminder_matches(
                        $item,
                        $reservation
                    )
                ) {
                    $cancelled = $wpdb->update(
                        $table,
                        [
                            'status' => self::STATUS_CANCELLED,
                            'reminder_sync_pending' => 1,
                            'claimed_at' => null,
                            'last_error' => 'چرخه یا وضعیت یادآوری دیگر معتبر نیست.',
                            'updated_at' => current_time( 'mysql' ),
                        ],
                        [
                            'id' => $queue_id,
                            'status' => self::STATUS_PENDING,
                        ]
                    );

                    if (
                        false !== $cancelled
                        && false !== $wpdb->query( 'COMMIT' )
                    ) {
                        $transaction = false;
                    }

                    return null;
                }
            }

            $now = current_time( 'mysql' );

            $claimed = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table}
                     SET status = %s,
                         claimed_at = %s,
                         attempts = attempts + 1,
                         updated_at = %s
                     WHERE id = %d
                       AND status = %s
                       AND attempts < max_attempts
                       AND available_at <= %s
                       AND claimed_at IS NULL",
                    self::STATUS_PROCESSING,
                    $now,
                    $now,
                    $queue_id,
                    self::STATUS_PENDING,
                    $now
                )
            );

            if ( 1 !== (int) $claimed ) {
                return null;
            }

            $item = self::get( $queue_id );

            if ( ! $item ) {
                return null;
            }

            if ( $transaction ) {
                if (
                    false === $wpdb->query( 'COMMIT' )
                ) {
                    return null;
                }

                $transaction = false;
            }

            return $item;
        } finally {
            if ( $transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }
        }
    }

    /**
     * ارسال یک آیتم صف.
     */
    private static function send(
        object $item
    ): array {
        $channel = (string) (
            $item->channel ?? ''
        );

        if ( $channel === self::CHANNEL_EMAIL ) {
            return self::send_email(
                $item
            );
        }

        if ( $channel === self::CHANNEL_SMS ) {
            return self::send_sms(
                $item
            );
        }

        return [
            'ok'    => false,
            'error' => 'کانال اطلاع‌رسانی معتبر نیست.',
        ];
    }

    /**
     * ارسال ایمیل صف‌شده.
     */
    private static function send_email(
        object $item
    ): array {
        $recipient = sanitize_email(
            (string) ( $item->recipient ?? '' )
        );

        if (
            $recipient === ''
            || ! is_email( $recipient )
        ) {
            return [
                'ok'    => false,
                'error' => 'ایمیل گیرنده معتبر نیست.',
            ];
        }

        $subject = sanitize_text_field(
            (string) ( $item->subject ?? '' )
        );

        if ( $subject === '' ) {
            $subject = 'اطلاع‌رسانی سفارش';
        }

        $message = (string) (
            $item->message ?? ''
        );

        if ( trim( $message ) === '' ) {
            return [
                'ok'    => false,
                'error' => 'متن ایمیل خالی است.',
            ];
        }

        /*
         * قالب در زمان ارسال اعمال می‌شود، نه هنگام صف‌شدن؛ تا متن
         * snapshot در دیتابیس تمیز بماند و تغییر قالب روی آیتم‌های
         * در صف هم اثر بگذارد.
         */
        $payload = is_array(
            $item->payload ?? null
        )
            ? $item->payload
            : [];

        if (
            ( $payload['source'] ?? '' ) === 'finance'
            && (string) (
                $item->audience ?? ''
            ) === self::AUDIENCE_GLOBAL_ADMIN
        ) {
            if (
                ! is_callable(
                    [ 'GFCB_Finance_Notifications', 'admin_email_recipients' ]
                )
            ) {
                return [
                    'ok' => false,
                    'error' => 'بررسی گیرنده ایمیل مالی در دسترس نیست؛ ارسال متوقف شد.',
                ];
            }

            $current_recipients = GFCB_Finance_Notifications::admin_email_recipients();

            $normalized = GFCB_User_Identity::normalize_email(
                $recipient
            );

            if (
                ! in_array(
                    $normalized,
                    $current_recipients,
                    true
                )
            ) {
                return [
                    'ok' => false,
                    'error' => 'گیرنده دیگر در فهرست مشترک مدیرکل نیست؛ ایمیل مالی ارسال نشد.',
                ];
            }
        }

        $sent = wp_mail(
            $recipient,
            $subject,
            GFCB_Email_Template::render(
                $message,
                [ 'subject' => $subject ]
            ),
            GFCB_Email_Template::headers()
        );

        return [
            'ok'    => (bool) $sent,
            'error' => $sent
                ? ''
                : 'تابع wp_mail ارسال ایمیل را ناموفق اعلام کرد.',
        ];
    }

    /**
     * اعتبارسنجی مشترک پیامک دستی هنگام ثبت، پردازش و ارسال مجدد.
     * @return array|WP_Error
     */
    public static function prepare_manual_sms( array $payload ) {
        if ( ! class_exists( 'GFCB_SMS' ) ) {
            return new WP_Error( 'manual_sms_unavailable', 'ماژول پیامک در دسترس نیست.' );
        }

        foreach ( [ 'sms_gateway', 'pattern_id', 'pattern_vars' ] as $key ) {
            if ( ! is_string( $payload[ $key ] ?? null ) ) {
                return new WP_Error( 'manual_sms_payload_invalid', 'اطلاعات الگوی پیامک کامل یا معتبر نیست.' );
            }
        }

        $settings = GFCB_SMS::settings();
        $active = $settings['active_gateway'] ?? '';
        if (
            ! is_string( $active )
            || ! in_array( $active, [ 'melipayamak', 'kavenegar' ], true )
            || $payload['sms_gateway'] !== $active
        ) {
            return new WP_Error( 'manual_sms_gateway_changed', 'درگاه پیامک معتبر نیست یا تغییر کرده است؛ صفحه را تازه و الگوی همان درگاه را بررسی کنید.' );
        }

        $pattern_id = trim( sanitize_text_field( $payload['pattern_id'] ) );
        $vars = trim( sanitize_text_field( $payload['pattern_vars'] ) );
        $vars_length = function_exists( 'mb_strlen' ) ? mb_strlen( $vars ) : strlen( $vars );
        if ( $pattern_id === '' || strlen( $pattern_id ) > 191 || $vars === '' || $vars_length > 4000 ) {
            return new WP_Error( 'manual_sms_pattern_invalid', 'شناسه یا مقادیر الگو خالی است یا طول آن بیش از حد مجاز است.' );
        }

        $values = array_map( 'trim', explode( ';', $vars ) );
        if ( in_array( '', $values, true ) ) {
            return new WP_Error( 'manual_sms_empty_value', 'مقدار خالی میان متغیرها مجاز نیست؛ برای حفظ ترتیب از - استفاده کنید.' );
        }

        if ( $active === 'kavenegar' && count( $values ) > 3 ) {
            return new WP_Error( 'manual_sms_variable_limit', 'کاوه‌نگار در این افزونه حداکثر سه مقدار می‌پذیرد.' );
        }

        if (
            $active === 'melipayamak'
            && (
                ! preg_match( '/^[1-9][0-9]*$/D', $pattern_id )
                || (string) (int) $pattern_id !== $pattern_id
            )
        ) {
            return new WP_Error( 'manual_sms_pattern_id_invalid', 'شناسه الگوی ملی‌پیامک باید عدد صحیح مثبت باشد.' );
        }

        $payload['pattern_id'] = $pattern_id;
        $payload['pattern_vars'] = implode( ';', $values );
        return $payload;
    }

    /**
     * ارسال پیامک صف‌شده.
     *
     * پیامک فقط از طریق pattern ارسال می‌شود. payload باید شامل
     * pattern_id و pattern_vars باشد.
     */
    private static function send_sms(
        object $item
    ): array {
        $payload = is_array(
            $item->payload
            ?? null
        )
            ? $item->payload
            : [];

        if (
            ! class_exists( 'GFCB_SMS' )
            || ! method_exists(
                'GFCB_SMS',
                'gateway'
            )
        ) {
            return [
                'ok'    => false,
                'error' => 'ماژول پیامک در دسترس نیست.',
            ];
        }

        if ( (string) ( $item->event_type ?? '' ) === 'admin_manual_message' ) {
            $prepared = self::prepare_manual_sms( $payload );
            if ( is_wp_error( $prepared ) ) {
                return [ 'ok' => false, 'error' => $prepared->get_error_message() ];
            }
            $payload = $prepared;
        }

        $gateway_id = '';

        if ( array_key_exists( 'sms_gateway', $payload ) ) {
            $raw_gateway = $payload['sms_gateway'];

            if (
                ! is_string( $raw_gateway )
                || ! in_array(
                    $raw_gateway,
                    [ 'melipayamak', 'kavenegar' ],
                    true
                )
            ) {
                return [
                    'ok' => false,
                    'error' => 'درگاه ثبت‌شده پیامک معتبر نیست؛ ارسال متوقف شد.',
                ];
            }

            $gateway_id = $raw_gateway;
        }

        $gateway = GFCB_SMS::gateway(
            $gateway_id
        );

        if ( ! $gateway ) {
            return [
                'ok'    => false,
                'error' => 'درگاه پیامک در دسترس نیست.',
            ];
        }

        $recipient = (string) (
            $item->recipient
            ?? ''
        );

        $event_type = sanitize_key(
            (string) (
                $item->event_type
                ?? ''
            )
        );

        /*
         * همه پیامک‌های صف، از جمله پیام دستی، فقط الگویی ارسال می‌شوند.
         */
        $pattern_id = sanitize_text_field(
            (string) (
                $payload['pattern_id']
                ?? ''
            )
        );

        $pattern_vars = sanitize_text_field(
            (string) (
                $payload['pattern_vars']
                ?? ''
            )
        );

        if ( $pattern_id === '' ) {
            return [
                'ok'    => false,
                'error' => 'شناسه الگوی پیامک تنظیم نشده است.',
            ];
        }

        if (
            ! method_exists(
                $gateway,
                'send_pattern'
            )
        ) {
            return [
                'ok'    => false,
                'error' => 'درگاه انتخاب‌شده از ارسال پیامک الگویی پشتیبانی نمی‌کند.',
            ];
        }

        $send_result = $gateway->send_pattern(
            $recipient,
            $pattern_id,
            $pattern_vars,
            [
                'reservation_id' => (int) (
                    $item->reservation_id
                    ?? 0
                ),
                'event'    => $event_type,
                'target'   => (string) (
                    $item->audience
                    ?? ''
                ),
                'queue_id' => (int) (
                    $item->id
                    ?? 0
                ),
            ]
        );

        return [
            'ok' => ! empty(
                $send_result['ok']
            ),

            'error' => (string) (
                $send_result['error']
                ?? ''
            ),

            'provider_id' => (string) (
                $send_result['id']
                ?? ''
            ),
        ];
    }

    /**
     * علامت‌گذاری ارسال موفق.
     */
    private static function mark_sent(
        object $item,
        array $result
    ): void {
        global $wpdb;

        $queue_id       = (int) ( $item->id ?? 0 );
        $reservation_id = (int) ( $item->reservation_id ?? 0 );
        $now            = current_time( 'mysql' );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::notification_queue_table() . '
                 SET status = %s,
                     reminder_sync_pending = CASE
                         WHEN event_type = %s THEN 1
                         ELSE 0
                     END,
                     claimed_at = NULL,
                     sent_at = %s,
                     last_error = NULL,
                     updated_at = %s
                 WHERE id = %d
                   AND status = %s
                   AND attempts = %d
                   AND claimed_at = %s',
                self::STATUS_SENT,
                'reservation_reminder',
                $now,
                $now,
                $queue_id,
                self::STATUS_PROCESSING,
                (int) $item->attempts,
                (string) $item->claimed_at
            )
        );

        if ( 1 !== (int) $updated ) {
            return;
        }



        if (
            class_exists( 'GFCB_Logger' )
            && in_array(
                (string) ( $item->channel ?? '' ),
                [
                    self::CHANNEL_EMAIL,
                    self::CHANNEL_SMS,
                ],
                true
            )
        ) {
            $channel = (string) $item->channel;

            GFCB_Logger::log(
                'info',
                $channel,
                $channel === self::CHANNEL_SMS
                    ? 'پیامک ارسال شد.'
                    : 'ایمیل ارسال شد.',
                [
                    'reservation_id' => $reservation_id,
                    'queue_id'       => $queue_id,
                    'event'          => (string) ( $item->event_type ?? '' ),
                    'audience'       => (string) ( $item->audience ?? '' ),
                    'recipient'      => (string) ( $item->recipient ?? '' ),
                    'provider_id'    => (string) (
                        $result['provider_id'] ?? ''
                    ),
                ]
            );
        }

        if (
            (string) ( $item->event_type ?? '' )
            === 'reservation_reminder'
        ) {
            self::sync_reminder_delivery_status(
                $item
            );
        }
    }

    /**
     * مدیریت یک تلاش ناموفق.
     */
    private static function mark_failed_attempt(
        object $item,
        string $error_message
    ): void {
        global $wpdb;

        $queue_id       = (int) ( $item->id ?? 0 );
        $reservation_id = (int) ( $item->reservation_id ?? 0 );
        $attempts       = (int) ( $item->attempts ?? 0 );
        $max_attempts   = (int) ( $item->max_attempts ?? self::DEFAULT_MAX_ATTEMPTS );

        $error_message = sanitize_text_field(
            $error_message
        );

        if ( strlen( $error_message ) > 1000 ) {
            $error_message = substr(
                $error_message,
                0,
                1000
            );
        }

        $is_terminal = $attempts >= $max_attempts;

        $next_status = $is_terminal
            ? self::STATUS_FAILED
            : self::STATUS_PENDING;

        $available_at = $is_terminal
            ? current_time( 'mysql' )
            : self::next_retry_at( $attempts );

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::notification_queue_table() . '
                 SET status = %s,
                     reminder_sync_pending = CASE
                         WHEN event_type = %s THEN 1
                         ELSE 0
                     END,
                     claimed_at = NULL,
                     available_at = %s,
                     last_error = %s,
                     updated_at = %s
                 WHERE id = %d
                   AND status = %s
                   AND attempts = %d
                   AND claimed_at = %s',
                $next_status,
                'reservation_reminder',
                $available_at,
                $error_message,
                current_time( 'mysql' ),
                $queue_id,
                self::STATUS_PROCESSING,
                (int) $item->attempts,
                (string) $item->claimed_at
            )
        );

        if ( 1 !== (int) $updated ) {
            return;
        }

        if (
            class_exists( 'GFCB_Logger' )
            && in_array(
                (string) ( $item->channel ?? '' ),
                [
                    self::CHANNEL_EMAIL,
                    self::CHANNEL_SMS,
                ],
                true
            )
        ) {
            $channel = (string) $item->channel;

            GFCB_Logger::log(
                $is_terminal ? 'error' : 'warning',
                $channel,
                $channel === self::CHANNEL_SMS
                    ? 'ارسال پیامک ناموفق بود.'
                    : 'ارسال ایمیل ناموفق بود.',
                [
                    'reservation_id' => $reservation_id,
                    'queue_id'       => $queue_id,
                    'event'          => (string) ( $item->event_type ?? '' ),
                    'audience'       => (string) ( $item->audience ?? '' ),
                    'recipient'      => (string) ( $item->recipient ?? '' ),
                    'attempts'       => $attempts,
                    'max_attempts'   => $max_attempts,
                    'terminal'       => $is_terminal ? 1 : 0,
                    'error'          => $error_message,
                ]
            );
        }



        if (
            $is_terminal
            && (string) ( $item->event_type ?? '' )
                === 'reservation_reminder'
        ) {
            self::sync_reminder_delivery_status(
                $item
            );
        }
    }

    /**
     * هماهنگ‌سازی وضعیت نهایی Reminder با نتیجه تمام آیتم‌های Queue.
     *
     * reminder_sent فقط زمانی یک می‌شود که تمام آیتم‌های queue شده
     * با موفقیت sent شده باشند.
     */
    private static function sync_reminder_delivery_status(
        object $item
    ): void {
        global $wpdb;

        $reservation_id = (int) (
            $item->reservation_id ?? 0
        );

        if (
            $reservation_id <= 0
            || false === $wpdb->query( 'START TRANSACTION' )
        ) {
            return;
        }

        $committed = false;

        try {
            $reservation = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::reservations_table() . '
                     WHERE id = %d
                     FOR UPDATE',
                    $reservation_id
                )
            );

            if ( $wpdb->last_error !== '' ) {
                return;
            }

            if ( ! self::reminder_matches( $item, $reservation ) ) {
                $acknowledged = $wpdb->query(
                    $wpdb->prepare(
                        'UPDATE ' . GFCB_DB::notification_queue_table() . '
                         SET reminder_sync_pending = 0
                         WHERE id = %d
                           AND event_type = %s',
                        (int) ( $item->id ?? 0 ),
                        'reservation_reminder'
                    )
                );

                if (
                    false === $acknowledged
                    || false === $wpdb->query( 'COMMIT' )
                ) {
                    return;
                }

                $committed = true;
                return;
            }

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT status, payload
                     FROM ' . GFCB_DB::notification_queue_table() . '
                     WHERE reservation_id = %d
                       AND event_type = %s
                     FOR UPDATE',
                    $reservation_id,
                    'reservation_reminder'
                )
            );

            if (
                ! is_array( $rows )
                || $wpdb->last_error !== ''
            ) {
                return;
            }

            $counts = array_fill_keys(
                self::allowed_statuses(),
                0
            );

            $total = 0;

            foreach ( $rows as $row ) {
                $row->payload = self::decode_payload(
                    $row->payload
                );

                if (
                    ! self::reminder_matches(
                        $row,
                        $reservation
                    )
                ) {
                    continue;
                }

                ++$total;

                if ( isset( $counts[ $row->status ] ) ) {
                    ++$counts[ $row->status ];
                }
            }

            if ( $total === 0 ) {
                return;
            }

            $active = $counts[ self::STATUS_PENDING ]
                + $counts[ self::STATUS_PROCESSING ];

            $sent = $active === 0
                && $counts[ self::STATUS_SENT ] === $total;

            $failed = $active === 0 && ! $sent;

            $now = current_time( 'mysql' );

            $updated = $wpdb->update(
                GFCB_DB::reservations_table(),
                [
                    'reminder_sent' => $sent ? 1 : 0,

                    'reminder_completed_at' => $sent
                        ? $now
                        : null,

                    'reminder_failed_at' => $failed
                        ? $now
                        : null,

                    'reminder_claimed_at' => null,

                    'reminder_last_error' => $failed
                        ? 'حداقل یک کانال یادآوری چرخه فعلی ارسال نشد.'
                        : null,

                    'updated_at' => $now,
                ],
                [
                    'id' => $reservation_id,
                    'reminder_cycle' => (int) $reservation->reminder_cycle,
                ]
            );

            if ( false === $updated ) {
                return;
            }

            $acknowledged = $wpdb->query(
                $wpdb->prepare(
                    'UPDATE ' . GFCB_DB::notification_queue_table() . '
                     SET reminder_sync_pending = 0
                     WHERE reservation_id = %d
                       AND event_type = %s
                       AND reminder_sync_pending = 1',
                    $reservation_id,
                    'reservation_reminder'
                )
            );

            if (
                false === $acknowledged
                || false === $wpdb->query( 'COMMIT' )
            ) {
                return;
            }

            $committed = true;
        } finally {
            if ( ! $committed ) {
                $wpdb->query( 'ROLLBACK' );
            }
        }
    }

    /**
     * بازیابی همگام‌سازی‌های ناتمام یادآوری از همان صف موجود.
     */
    private static function reconcile_reminder_delivery_status(): void {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id
                 FROM ' . GFCB_DB::notification_queue_table() . '
                 WHERE event_type = %s
                   AND reminder_sync_pending = 1
                 ORDER BY id ASC
                 LIMIT %d',
                'reservation_reminder',
                self::BATCH_SIZE
            )
        );

        if ( ! is_array( $rows ) ) {
            return;
        }

        foreach ( $rows as $row ) {
            $item = self::get( (int) $row->id );

            if ( ! $item || empty( $item->reminder_sync_pending ) ) {
                continue;
            }

            self::sync_reminder_delivery_status( $item );
        }
    }

    /**
     * زمان retry براساس تعداد تلاش.
     */
    private static function next_retry_at(
        int $attempts
    ): string {
        $delays = [
            1 => 5,
            2 => 15,
            3 => 60,
            4 => 180,
            5 => 720,
        ];

        $minutes = $delays[ $attempts ]
            ?? 720;

        return current_datetime()
            ->modify(
                '+' . $minutes . ' minutes'
            )
            ->format(
                'Y-m-d H:i:s'
            );
    }

    /**
     * آزادکردن آیتم‌هایی که پردازش آن‌ها نیمه‌کاره مانده است.
     */
    private static function release_stale_claims(): void {
        global $wpdb;

        $table = GFCB_DB::notification_queue_table();

        $expired_at = gmdate(
            'Y-m-d H:i:s',
            current_time( 'timestamp' )
                - ( self::CLAIM_TIMEOUT_MINUTES * MINUTE_IN_SECONDS )
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id
                 FROM {$table}
                 WHERE status = %s
                   AND claimed_at IS NOT NULL
                   AND claimed_at < %s
                 ORDER BY claimed_at ASC, id ASC
                 LIMIT %d",
                self::STATUS_PROCESSING,
                $expired_at,
                self::BATCH_SIZE
            )
        );

        if ( ! is_array( $rows ) ) {
            return;
        }

        foreach ( $rows as $row ) {
            $item = self::get( (int) $row->id );

            if (
                ! $item
                || (string) $item->status !== self::STATUS_PROCESSING
                || empty( $item->claimed_at )
                || (string) $item->claimed_at >= $expired_at
            ) {
                continue;
            }

            $terminal = (int) $item->attempts >= (int) $item->max_attempts;

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table}
                     SET status = %s,
                         reminder_sync_pending = CASE
                             WHEN event_type = %s THEN 1
                             ELSE 0
                         END,
                         claimed_at = NULL,
                         last_error = %s,
                         updated_at = %s
                     WHERE id = %d
                       AND status = %s
                       AND attempts = %d
                       AND max_attempts = %d
                       AND claimed_at = %s
                       AND claimed_at < %s",
                    $terminal ? self::STATUS_FAILED : self::STATUS_PENDING,
                    'reservation_reminder',
                    $terminal
                        ? 'حداکثر تلاش‌ها پس از آزادسازی claim منقضی‌شده پایان یافت.'
                        : 'پردازش قبلی صف نیمه‌کاره ماند و مجدداً آزاد شد.',
                    current_time( 'mysql' ),
                    (int) $item->id,
                    self::STATUS_PROCESSING,
                    (int) $item->attempts,
                    (int) $item->max_attempts,
                    (string) $item->claimed_at,
                    $expired_at
                )
            );

            if (
                1 === (int) $updated
                && (string) $item->event_type === 'reservation_reminder'
            ) {
                self::sync_reminder_delivery_status( $item );
            }
        }
    }


    /**
     * ساخت کلید یکتای استاندارد برای هر گیرنده و کانال.
     */
    public static function make_idempotency_key(
        int $reservation_id,
        string $event_type,
        string $audience,
        string $channel,
        string $recipient,
        string $reference = ''
    ): string {
        $key_parts = [
            'notification',
            (string) $reservation_id,
            sanitize_key( $event_type ),
            sanitize_key( $audience ),
            sanitize_key( $channel ),
            strtolower(
                trim( $recipient )
            ),
        ];

        $reference = sanitize_text_field(
            $reference
        );

        if ( $reference !== '' ) {
            $key_parts[] = $reference;
        }

        $raw = implode(
            ':',
            $key_parts
        );

        return self::sanitize_idempotency_key(
            $raw
        );
    }

    /**
     * اعتبارسنجی گیرنده هر کانال.
     *
     * @return string|WP_Error
     */
    private static function sanitize_recipient(
        string $channel,
        string $recipient
    ) {
        $recipient = trim(
            $recipient
        );

        if ( $channel === self::CHANNEL_EMAIL ) {
            $recipient = sanitize_email(
                $recipient
            );

            if (
                $recipient === ''
                || ! is_email( $recipient )
            ) {
                return new WP_Error(
                    'invalid_notification_email',
                    'ایمیل گیرنده معتبر نیست.'
                );
            }

            return $recipient;
        }

        $recipient = str_replace(
            [
                ' ',
                '-',
                '(',
                ')',
            ],
            '',
            $recipient
        );

        $recipient = preg_replace(
            '/[^0-9+]/',
            '',
            $recipient
        );

        if (
            ! is_string( $recipient )
            || ! preg_match(
                '/^(?:\\+98|0098|98|0)?9\\d{9}$/',
                $recipient
            )
        ) {
            return new WP_Error(
                'invalid_notification_mobile',
                'شماره موبایل گیرنده معتبر نیست.'
            );
        }

        if ( str_starts_with( $recipient, '+98' ) ) {
            $recipient = '0' . substr(
                $recipient,
                3
            );
        } elseif ( str_starts_with( $recipient, '0098' ) ) {
            $recipient = '0' . substr(
                $recipient,
                4
            );
        } elseif (
            str_starts_with( $recipient, '98' )
            && strlen( $recipient ) === 12
        ) {
            $recipient = '0' . substr(
                $recipient,
                2
            );
        } elseif (
            str_starts_with( $recipient, '9' )
            && strlen( $recipient ) === 10
        ) {
            $recipient = '0' . $recipient;
        }

        return $recipient;
    }

    /**
     * پاک‌سازی متن با حفظ خطوط.
     */
    private static function sanitize_message(
        string $message
    ): string {
        return trim(
            sanitize_textarea_field(
                $message
            )
        );
    }

    /**
     * زمان قابل اجرا.
     */
    private static function sanitize_available_at(
        string $available_at
    ): string {
        $available_at = trim(
            $available_at
        );

        if (
            $available_at === ''
            || $available_at === '0000-00-00 00:00:00'
            || $available_at === '0000-00-00'
        ) {
            return current_time(
                'mysql'
            );
        }

        if (
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                $available_at
            )
        ) {
            return current_time(
                'mysql'
            );
        }

        $datetime = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $available_at,
            wp_timezone()
        );

        if ( ! $datetime ) {
            return current_time(
                'mysql'
            );
        }

        $errors = DateTimeImmutable::getLastErrors();

        if (
            is_array( $errors )
            && (
                ! empty( $errors['warning_count'] )
                || ! empty( $errors['error_count'] )
            )
        ) {
            return current_time(
                'mysql'
            );
        }

        if (
            $datetime->format(
                'Y-m-d H:i:s'
            ) !== $available_at
        ) {
            return current_time(
                'mysql'
            );
        }

        return $datetime->format(
            'Y-m-d H:i:s'
        );
    }

    /**
     * encode داده تکمیلی صف.
     *
     * @return string|null|WP_Error
     */
    private static function encode_payload( $payload ) {
        if (
            $payload === null
            || $payload === []
            || $payload === ''
        ) {
            return null;
        }

        $encoded = wp_json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE
        );

        if ( false === $encoded ) {
            return new WP_Error(
                'notification_payload_encode_failed',
                'ساختار داده اطلاع‌رسانی معتبر نیست.'
            );
        }

        return $encoded;
    }

    private static function decode_payload( $payload ) {
        if (
            ! is_string( $payload )
            || $payload === ''
        ) {
            return null;
        }

        $decoded = json_decode(
            $payload,
            true
        );

        return json_last_error() === JSON_ERROR_NONE
            ? $decoded
            : null;
    }

    /**
     * محدودسازی کلید برای VARCHAR(191).
     */
    private static function sanitize_idempotency_key(
        string $key
    ): string {
        $key = sanitize_text_field(
            $key
        );

        if ( strlen( $key ) > 191 ) {
            return 'sha256:' . hash(
                'sha256',
                $key
            );
        }

        return $key;
    }
}