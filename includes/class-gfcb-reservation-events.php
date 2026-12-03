<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ثبت و بازیابی تاریخچه عملیاتی سفارش‌ها.
 *
 * این کلاس هیچ تغییری در وضعیت سفارش ایجاد نمی‌کند؛
 * فقط رویدادی را ثبت می‌کند که قبلاً با موفقیت انجام شده است.
 */
class GFCB_Reservation_Events {

    const RESERVATION_CREATED    = 'reservation_created';
    const WORKFLOW_ACTIVATED     = 'workflow_activated';
    const PAYMENT_STARTED        = 'payment_started';
    const PAYMENT_VERIFIED       = 'payment_verified';
    const PAYMENT_FAILED         = 'payment_failed';
    const PAYMENT_CANCELLED      = 'payment_cancelled';
    const INVENTORY_CONFIRMED    = 'inventory_confirmed';
    const INVENTORY_RELEASED     = 'inventory_released';
    const APPROVAL_PENDING       = 'approval_pending';
    const APPROVAL_APPROVED      = 'approval_approved';
    const APPROVAL_REJECTED      = 'approval_rejected';
    const APPROVAL_OVERDUE       = 'approval_overdue';
    const REFUND_REQUIRED        = 'refund_required';
    const REFUND_PROCESSING      = 'refund_processing';
    const REFUND_COMPLETED       = 'refund_completed';
    const REFUND_FAILED          = 'refund_failed';
    const NOTIFICATION_QUEUED    = 'notification_queued';
    const NOTIFICATION_SENT      = 'notification_sent';
    const NOTIFICATION_FAILED    = 'notification_failed';
    const CUSTOMER_REQUESTED     = 'customer_request_created';
    const CUSTOMER_REQUEST_REVIEWED = 'customer_request_reviewed';
    const RESERVATION_CANCELLED  = 'reservation_cancelled';
    const RESERVATION_EXPIRED    = 'reservation_expired';
    const RESERVATION_ARCHIVED   = 'reservation_archived';
    const RESERVATION_RESTORED   = 'reservation_restored';
    const RESERVATION_REOPENED   = 'reservation_reopened';
    const RESERVATION_RESCHEDULED = 'reservation_rescheduled';

    const RESCHEDULE_ADJUSTMENT_REQUIRED
        = 'reschedule_adjustment_required';

    const RESCHEDULE_ADJUSTMENT_SETTLED
        = 'reschedule_adjustment_settled';

    const ACTOR_SYSTEM   = 'system';
    const ACTOR_ADMIN    = 'admin';
    const ACTOR_CUSTOMER = 'customer';
    const ACTOR_CRON     = 'cron';
    const ACTOR_GATEWAY  = 'gateway';

    /**
     * فهرست eventهای مجاز.
     */
    public static function allowed_event_types(): array {
        return [
            self::RESERVATION_CREATED,
            self::WORKFLOW_ACTIVATED,
            self::PAYMENT_STARTED,
            self::PAYMENT_VERIFIED,
            self::PAYMENT_FAILED,
            self::PAYMENT_CANCELLED,
            self::INVENTORY_CONFIRMED,
            self::INVENTORY_RELEASED,
            self::APPROVAL_PENDING,
            self::APPROVAL_APPROVED,
            self::APPROVAL_REJECTED,
            self::APPROVAL_OVERDUE,
            self::REFUND_REQUIRED,
            self::REFUND_PROCESSING,
            self::REFUND_COMPLETED,
            self::REFUND_FAILED,
            self::NOTIFICATION_QUEUED,
            self::NOTIFICATION_SENT,
            self::NOTIFICATION_FAILED,
            self::CUSTOMER_REQUESTED,
            self::CUSTOMER_REQUEST_REVIEWED,
            self::RESERVATION_CANCELLED,
            self::RESERVATION_EXPIRED,
            self::RESERVATION_ARCHIVED,
            self::RESERVATION_RESTORED,
            self::RESERVATION_REOPENED,
            self::RESERVATION_RESCHEDULED,
            self::RESCHEDULE_ADJUSTMENT_REQUIRED,
            self::RESCHEDULE_ADJUSTMENT_SETTLED,
        ];
    }

    /**
     * فهرست actorهای مجاز.
     */
    public static function allowed_actor_types(): array {
        return [
            self::ACTOR_SYSTEM,
            self::ACTOR_ADMIN,
            self::ACTOR_CUSTOMER,
            self::ACTOR_CRON,
            self::ACTOR_GATEWAY,
        ];
    }

    /**
     * ثبت رویداد جدید.
     *
     * اگر idempotency_key قبلاً ثبت شده باشد، شناسه همان
     * رویداد قبلی برگردانده می‌شود.
     *
     * @return int|WP_Error
     */
    public static function record(
        int $reservation_id,
        string $event_type,
        array $args = []
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_reservation_id',
                'شناسه رزرو نامعتبر است.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'reservation_not_found',
                'رزرو موردنظر یافت نشد.'
            );
        }

        $event_type = sanitize_key(
            $event_type
        );

        if (
            ! in_array(
                $event_type,
                self::allowed_event_types(),
                true
            )
        ) {
            return new WP_Error(
                'invalid_event_type',
                'نوع رویداد سفارش معتبر نیست.'
            );
        }

        $actor_type = sanitize_key(
            (string) ( $args['actor_type'] ?? self::ACTOR_SYSTEM )
        );

        if (
            ! in_array(
                $actor_type,
                self::allowed_actor_types(),
                true
            )
        ) {
            $actor_type = self::ACTOR_SYSTEM;
        }

        $actor_id = absint(
            $args['actor_id'] ?? 0
        );

        $idempotency_key = self::sanitize_idempotency_key(
            (string) ( $args['idempotency_key'] ?? '' )
        );

        if ( $idempotency_key !== '' ) {
            $existing_id = self::find_by_idempotency_key(
                $idempotency_key
            );

            if ( $existing_id > 0 ) {
                return $existing_id;
            }
        }

        $from_state = self::encode_json(
            $args['from_state'] ?? null
        );

        if ( is_wp_error( $from_state ) ) {
            return $from_state;
        }

        $to_state = self::encode_json(
            $args['to_state'] ?? null
        );

        if ( is_wp_error( $to_state ) ) {
            return $to_state;
        }

        $context = self::encode_json(
            $args['context'] ?? null
        );

        if ( is_wp_error( $context ) ) {
            return $context;
        }

        $note = sanitize_textarea_field(
            (string) ( $args['note'] ?? '' )
        );

        $inserted = $wpdb->insert(
            GFCB_DB::reservation_events_table(),
            [
                'reservation_id' => $reservation_id,
                'event_type'     => $event_type,
                'actor_type'     => $actor_type,
                'actor_id'       => $actor_id,
                'from_state'     => $from_state,
                'to_state'       => $to_state,
                'note'           => $note !== '' ? $note : null,
                'context'        => $context,
                'idempotency_key'=> $idempotency_key !== ''
                    ? $idempotency_key
                    : null,
                'created_at'     => current_time( 'mysql' ),
            ],
            [
                '%d',
                '%s',
                '%s',
                '%d',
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
             * ممکن است پردازش هم‌زمان همان idempotency key را
             * زودتر ثبت کرده باشد.
             */
            if ( $idempotency_key !== '' ) {
                $existing_id = self::find_by_idempotency_key(
                    $idempotency_key
                );

                if ( $existing_id > 0 ) {
                    return $existing_id;
                }
            }

            return new WP_Error(
                'reservation_event_insert_failed',
                'ثبت تاریخچه سفارش ناموفق بود.'
            );
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * پیدا کردن رویداد با idempotency key.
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
                 FROM ' . GFCB_DB::reservation_events_table() . '
                 WHERE idempotency_key = %s
                 LIMIT 1',
                $idempotency_key
            )
        );
    }

    /**
     * بررسی وجود یک رویداد idempotent.
     */
    public static function exists(
        string $idempotency_key
    ): bool {
        return self::find_by_idempotency_key(
            $idempotency_key
        ) > 0;
    }

    /**
     * دریافت تاریخچه یک رزرو.
     */
    public static function get_for_reservation(
        int $reservation_id,
        int $limit = 100,
        int $offset = 0
    ): array {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return [];
        }

        $limit = max(
            1,
            min( 500, $limit )
        );

        $offset = max(
            0,
            $offset
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::reservation_events_table() . '
                 WHERE reservation_id = %d
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d',
                $reservation_id,
                $limit,
                $offset
            )
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        foreach ( $rows as $row ) {
            $row->from_state = self::decode_json(
                $row->from_state ?? null
            );

            $row->to_state = self::decode_json(
                $row->to_state ?? null
            );

            $row->context = self::decode_json(
                $row->context ?? null
            );
        }

        return $rows;
    }

    /**
     * تعداد رویدادهای یک رزرو.
     */
    public static function count_for_reservation(
        int $reservation_id
    ): int {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return 0;
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*)
                 FROM ' . GFCB_DB::reservation_events_table() . '
                 WHERE reservation_id = %d',
                $reservation_id
            )
        );
    }

    /**
     * ساخت idempotency key استاندارد.
     */
    public static function make_idempotency_key(
        string $event_type,
        int $reservation_id,
        string $reference = ''
    ): string {
        $event_type = sanitize_key(
            $event_type
        );

        $reference = sanitize_text_field(
            $reference
        );

        $raw = implode(
            ':',
            array_filter(
                [
                    $event_type,
                    (string) $reservation_id,
                    $reference,
                ],
                static function ( $value ): bool {
                    return $value !== '';
                }
            )
        );

        return self::sanitize_idempotency_key(
            $raw
        );
    }

    /**
     * محدودسازی idempotency key برای ستون VARCHAR(191).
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

    /**
     * encode امن داده‌های JSON.
     *
     * @return string|null|WP_Error
     */
    private static function encode_json( $value ) {
        if (
            $value === null
            || $value === []
            || $value === ''
        ) {
            return null;
        }

        $encoded = wp_json_encode(
            $value,
            JSON_UNESCAPED_UNICODE
        );

        if ( false === $encoded ) {
            return new WP_Error(
                'reservation_event_json_encode_failed',
                'ساختار اطلاعات تاریخچه سفارش معتبر نیست.'
            );
        }

        return $encoded;
    }

    /**
     * decode امن JSON.
     */
    private static function decode_json( $value ) {
        if (
            ! is_string( $value )
            || $value === ''
        ) {
            return null;
        }

        $decoded = json_decode(
            $value,
            true
        );

        return json_last_error() === JSON_ERROR_NONE
            ? $decoded
            : null;
    }
}