<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدل بازپرداخت کامل سفارش.
 *
 * این کلاس در این مرحله به صفحه قدیمی بازپرداخت متصل نمی‌شود.
 * هر سفارش حداکثر یک پرونده بازپرداخت کامل دارد.
 */
class GFCB_Refunds {

    const STATUS_REQUIRED   = 'required';
    const STATUS_PENDING    = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED  = 'completed';
    const STATUS_FAILED     = 'failed';
    const STATUS_CANCELLED  = 'cancelled';

    const REASON_APPROVAL_REJECTED = 'approval_rejected';
    const REASON_CAPACITY_FAILED   = 'capacity_failed';
    const REASON_ADMIN_CANCELLED   = 'admin_cancelled';
    const REASON_CUSTOMER_CANCELLED = 'customer_cancelled';
    const REASON_PAYMENT_DUPLICATE = 'payment_duplicate';
    const REASON_OTHER             = 'other';

    /**
     * وضعیت‌های مجاز پرونده بازپرداخت.
     */
    public static function allowed_statuses(): array {
        return [
            self::STATUS_REQUIRED,
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
            self::STATUS_COMPLETED,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
        ];
    }
    
    /**
     * برچسب وضعیت‌های پرونده بازپرداخت.
     */
    public static function status_labels(): array {
        return [
            self::STATUS_REQUIRED   => 'نیازمند اقدام',
            self::STATUS_PENDING    => 'در انتظار پردازش',
            self::STATUS_PROCESSING => 'در حال پردازش',
            self::STATUS_COMPLETED  => 'انجام شده',
            self::STATUS_FAILED     => 'ناموفق',
            self::STATUS_CANCELLED  => 'لغوشده',
        ];
    }

    /**
     * دلایل استاندارد بازپرداخت.
     */
    public static function allowed_reasons(): array {
        return [
            self::REASON_APPROVAL_REJECTED,
            self::REASON_CAPACITY_FAILED,
            self::REASON_ADMIN_CANCELLED,
            self::REASON_CUSTOMER_CANCELLED,
            self::REASON_PAYMENT_DUPLICATE,
            self::REASON_OTHER,
        ];
    }
    
    /**
     * برچسب دلایل استاندارد بازپرداخت.
     */
    public static function reason_labels(): array {
        return [
            self::REASON_APPROVAL_REJECTED => 'تأیید نشدن سفارش',
            self::REASON_CAPACITY_FAILED   => 'عدم امکان ثبت ظرفیت',
            self::REASON_ADMIN_CANCELLED   => 'لغو سفارش توسط مدیر',
            self::REASON_CUSTOMER_CANCELLED=> 'لغو به درخواست مشتری',
            self::REASON_PAYMENT_DUPLICATE => 'پرداخت تکراری',
            self::REASON_OTHER             => 'سایر',
        ];
    }

    /**
     * ساخت یا دریافت پرونده بازپرداخت کامل سفارش.
     *
     * اگر پرونده قبلاً ساخته شده باشد، شناسه همان رکورد
     * بازگردانده می‌شود.
     *
     * @return int|WP_Error
     */
    public static function require_refund(
        int $reservation_id,
        string $reason_code,
        array $args = []
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_refund_reservation_id',
                'شناسه رزرو نامعتبر است.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'refund_reservation_not_found',
                'رزرو موردنظر برای بازپرداخت یافت نشد.'
            );
        }

        $existing = self::get_by_reservation(
            $reservation_id
        );

        if ( $existing ) {
            return (int) $existing->id;
        }

        $state = class_exists( 'GFCB_Order_Status' )
            ? GFCB_Order_Status::state( $reservation )
            : [];

        if (
            ! empty( $state )
            && ( $state['payment_status'] ?? '' )
                !== GFCB_Order_Status::PAYMENT_PAID
        ) {
            return new WP_Error(
                'refund_payment_not_paid',
                'فقط سفارش پرداخت‌شده قابل ارجاع به بازپرداخت است.'
            );
        }

        $amount = (float) (
            $reservation->amount ?? 0
        );

        if ( $amount <= 0 ) {
            return new WP_Error(
                'invalid_refund_amount',
                'مبلغ سفارش برای بازپرداخت معتبر نیست.'
            );
        }

        $currency = strtoupper(
            sanitize_text_field(
                (string) (
                    $reservation->currency ?? 'IRT'
                )
            )
        );

        if (
            ! in_array(
                $currency,
                [
                    'IRT',
                    'IRR',
                ],
                true
            )
        ) {
            $currency = 'IRT';
        }

        $reason_code = sanitize_key(
            $reason_code
        );

        if (
            ! in_array(
                $reason_code,
                self::allowed_reasons(),
                true
            )
        ) {
            $reason_code = self::REASON_OTHER;
        }

        $transaction_id = absint(
            $args['transaction_id']
                ?? self::latest_verified_transaction_id(
                    $reservation_id
                )
        );

        $requested_by = absint(
            $args['requested_by'] ?? 0
        );

        $reason_note = sanitize_textarea_field(
            (string) ( $args['reason_note'] ?? '' )
        );

        $idempotency_key = self::make_idempotency_key(
            $reservation_id
        );

        $now = current_time( 'mysql' );

        $inserted = $wpdb->insert(
            GFCB_DB::refunds_table(),
            [
                'reservation_id' => $reservation_id,
                'transaction_id' => $transaction_id,
                'amount'         => $amount,
                'currency'       => $currency,
                'status'         => self::STATUS_REQUIRED,
                'reason_code'    => $reason_code,
                'reason_note'    => $reason_note !== ''
                    ? $reason_note
                    : null,
                'method'         => null,
                'reference'      => null,
                'requested_at'   => $now,
                'requested_by'   => $requested_by,
                'processing_at'  => null,
                'processed_at'   => null,
                'processed_by'   => 0,
                'failed_at'      => null,
                'last_error'     => null,
                'idempotency_key'=> $idempotency_key,
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
            [
                '%d',
                '%d',
                '%f',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            ]
        );

        if ( false === $inserted ) {
            /*
             * ممکن است پردازش هم‌زمان پرونده همین سفارش را
             * زودتر ساخته باشد.
             */
            $existing = self::get_by_reservation(
                $reservation_id
            );

            if ( $existing ) {
                return (int) $existing->id;
            }

            return new WP_Error(
                'refund_insert_failed',
                'ساخت پرونده بازپرداخت ناموفق بود.'
            );
        }

        $refund_id = (int) $wpdb->insert_id;

        if (
            $refund_id > 0
            && class_exists( 'GFCB_Reservation_Events' )
        ) {
            GFCB_Reservation_Events::record(
                $reservation_id,
                GFCB_Reservation_Events::REFUND_REQUIRED,
                [
                    'actor_type' => $requested_by > 0
                        ? GFCB_Reservation_Events::ACTOR_ADMIN
                        : GFCB_Reservation_Events::ACTOR_SYSTEM,

                    'actor_id' => $requested_by,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::REFUND_REQUIRED,
                        $reservation_id,
                        (string) $refund_id
                    ),

                    'context' => [
                        'refund_id'   => $refund_id,
                        'amount'      => $amount,
                        'currency'    => (string) $reservation->currency,
                        'reason_code' => $reason_code,
                    ],
                ]
            );
        }

        return $refund_id;
    }

    /**
     * دریافت پرونده با شناسه.
     */
    public static function get(
        int $refund_id
    ): ?object {
        global $wpdb;

        if ( $refund_id <= 0 ) {
            return null;
        }

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::refunds_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $refund_id
            )
        ) ?: null;
    }

    /**
     * دریافت پرونده بازپرداخت یک سفارش.
     */
    public static function get_by_reservation(
        int $reservation_id
    ): ?object {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return null;
        }

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::refunds_table() . '
                 WHERE reservation_id = %d
                 LIMIT 1',
                $reservation_id
            )
        ) ?: null;
    }

    /**
     * دریافت پرونده‌های بازپرداخت برای پنل مدیریت.
     */
    public static function query(
        array $args = []
    ): array {
        global $wpdb;

        $refunds_table      = GFCB_DB::refunds_table();
        $reservations_table = GFCB_DB::reservations_table();

        $where  = [ '1 = 1' ];
        $params = [];

        $status = sanitize_key(
            (string) ( $args['status'] ?? '' )
        );

        if (
            $status !== ''
            && in_array(
                $status,
                self::allowed_statuses(),
                true
            )
        ) {
            $where[]  = 'refund.status = %s';
            $params[] = $status;
        }

        $calendar_id = absint(
            $args['calendar_id'] ?? 0
        );

        if ( $calendar_id > 0 ) {
            $where[]  = 'reservation.calendar_id = %d';
            $params[] = $calendar_id;
        }

        $search = sanitize_text_field(
            (string) ( $args['search'] ?? '' )
        );

        if ( $search !== '' ) {
            $like = '%'
                . $wpdb->esc_like( $search )
                . '%';

            $where[] = '(
                reservation.booking_number LIKE %s
                OR reservation.tracking_code LIKE %s
                OR reservation.customer_email LIKE %s
                OR reservation.customer_mobile LIKE %s
                OR refund.reference LIKE %s
            )';

            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ( ! empty( $args['date_from'] ) ) {
            $where[]  = 'refund.requested_at >= %s';
            $params[] = sanitize_text_field(
                (string) $args['date_from']
            );
        }

        if ( ! empty( $args['date_to'] ) ) {
            $where[]  = 'refund.requested_at <= %s';
            $params[] = sanitize_text_field(
                (string) $args['date_to']
            );
        }

        $orderby_allow = [
            'id',
            'requested_at',
            'processed_at',
            'amount',
            'status',
        ];

        $orderby = in_array(
            $args['orderby'] ?? '',
            $orderby_allow,
            true
        )
            ? $args['orderby']
            : 'requested_at';

        $order = strtoupper(
            (string) ( $args['order'] ?? 'DESC' )
        ) === 'ASC'
            ? 'ASC'
            : 'DESC';

        $limit = isset( $args['limit'] )
            ? max(
                1,
                min(
                    1000,
                    absint( $args['limit'] )
                )
            )
            : 50;

        $offset = isset( $args['offset'] )
            ? max(
                0,
                absint( $args['offset'] )
            )
            : 0;

        $sql = "
            SELECT
                refund.*,
                reservation.calendar_id,
                reservation.booking_number,
                reservation.tracking_code,
                reservation.customer_email,
                reservation.customer_mobile,
                reservation.customer_data,
                reservation.created_at AS reservation_created_at,
                reservation.workflow_version,
                reservation.row_version
            FROM {$refunds_table} refund
            INNER JOIN {$reservations_table} reservation
                ON reservation.id = refund.reservation_id
            WHERE " . implode( ' AND ', $where ) . "
            ORDER BY refund.{$orderby} {$order}
            LIMIT %d OFFSET %d
        ";

        $params[] = $limit;
        $params[] = $offset;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );

        if (
            null === $rows
            && $wpdb->last_error !== ''
        ) {
            return [];
        }

        return is_array( $rows )
            ? $rows
            : [];
    }
    
    /**
     * شمارش پرونده‌های بازپرداخت برای pagination.
     */
    public static function count(
        array $args = []
    ): int {
        global $wpdb;

        $refunds_table      = GFCB_DB::refunds_table();
        $reservations_table = GFCB_DB::reservations_table();

        $where  = [ '1 = 1' ];
        $params = [];

        $status = sanitize_key(
            (string) ( $args['status'] ?? '' )
        );

        if (
            $status !== ''
            && in_array(
                $status,
                self::allowed_statuses(),
                true
            )
        ) {
            $where[]  = 'refund.status = %s';
            $params[] = $status;
        }

        $calendar_id = absint(
            $args['calendar_id'] ?? 0
        );

        if ( $calendar_id > 0 ) {
            $where[]  = 'reservation.calendar_id = %d';
            $params[] = $calendar_id;
        }

        $search = sanitize_text_field(
            (string) ( $args['search'] ?? '' )
        );

        if ( $search !== '' ) {
            $like = '%'
                . $wpdb->esc_like( $search )
                . '%';

            $where[] = '(
                reservation.booking_number LIKE %s
                OR reservation.tracking_code LIKE %s
                OR reservation.customer_email LIKE %s
                OR reservation.customer_mobile LIKE %s
                OR refund.reference LIKE %s
            )';

            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ( ! empty( $args['date_from'] ) ) {
            $where[]  = 'refund.requested_at >= %s';
            $params[] = sanitize_text_field(
                (string) $args['date_from']
            );
        }

        if ( ! empty( $args['date_to'] ) ) {
            $where[]  = 'refund.requested_at <= %s';
            $params[] = sanitize_text_field(
                (string) $args['date_to']
            );
        }

        $sql = "
            SELECT COUNT(*)
            FROM {$refunds_table} refund
            INNER JOIN {$reservations_table} reservation
                ON reservation.id = refund.reservation_id
            WHERE " . implode( ' AND ', $where );

        if ( ! empty( $params ) ) {
            $sql = $wpdb->prepare(
                $sql,
                $params
            );
        }

        $count = $wpdb->get_var(
            $sql
        );

        if (
            null === $count
            && $wpdb->last_error !== ''
        ) {
            return 0;
        }

        return (int) $count;
    }
    
    /**
     * شمارش پرونده‌های بازپرداخت براساس وضعیت.
     *
     * شمارنده‌ها می‌توانند با تقویم و جست‌وجو محدود شوند.
     */
    public static function status_counts(
        array $args = []
    ): array {
        global $wpdb;

        $refunds_table      = GFCB_DB::refunds_table();
        $reservations_table = GFCB_DB::reservations_table();

        $where  = [ '1 = 1' ];
        $params = [];

        $calendar_id = absint(
            $args['calendar_id'] ?? 0
        );

        if ( $calendar_id > 0 ) {
            $where[]  = 'reservation.calendar_id = %d';
            $params[] = $calendar_id;
        }

        $search = sanitize_text_field(
            (string) ( $args['search'] ?? '' )
        );

        if ( $search !== '' ) {
            $like = '%'
                . $wpdb->esc_like( $search )
                . '%';

            $where[] = '(
                reservation.booking_number LIKE %s
                OR reservation.tracking_code LIKE %s
                OR reservation.customer_email LIKE %s
                OR reservation.customer_mobile LIKE %s
                OR refund.reference LIKE %s
            )';

            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "
            SELECT
                refund.status,
                COUNT(*) AS total
            FROM {$refunds_table} refund
            INNER JOIN {$reservations_table} reservation
                ON reservation.id = refund.reservation_id
            WHERE " . implode( ' AND ', $where ) . '
            GROUP BY refund.status';

        if ( ! empty( $params ) ) {
            $sql = $wpdb->prepare(
                $sql,
                $params
            );
        }

        $rows = $wpdb->get_results(
            $sql
        );

        $counts = [
            'all' => 0,
        ];

        foreach (
            self::allowed_statuses()
            as $status
        ) {
            $counts[ $status ] = 0;
        }

        if (
            null === $rows
            && $wpdb->last_error !== ''
        ) {
            return $counts;
        }

        foreach ( (array) $rows as $row ) {
            $status = sanitize_key(
                (string) $row->status
            );

            $total = (int) (
                $row->total ?? 0
            );

            $counts['all'] += $total;

            if ( array_key_exists( $status, $counts ) ) {
                $counts[ $status ] = $total;
            }
        }

        return $counts;
    }

    /**
     * شروع پردازش بازپرداخت.
     */
    public static function mark_processing(
        int $refund_id
    ): bool {
        return self::transition(
            $refund_id,
            [
                self::STATUS_REQUIRED,
                self::STATUS_PENDING,
                self::STATUS_FAILED,
            ],
            self::STATUS_PROCESSING,
            [
                'processing_at' => current_time( 'mysql' ),
                'failed_at'     => null,
                'last_error'    => null,
            ]
        );
    }

    /**
     * ثبت انجام کامل بازپرداخت.
     */
    public static function complete(
        int $refund_id,
        int $processed_by,
        array $args = []
    ): bool {
        $refund = self::get(
            $refund_id
        );

        if ( ! $refund ) {
            return false;
        }

        $method = sanitize_key(
            (string) ( $args['method'] ?? 'manual' )
        );

        $reference = sanitize_text_field(
            (string) ( $args['reference'] ?? '' )
        );

        $record_event = ! array_key_exists(
            'record_event',
            $args
        )
            || ! empty( $args['record_event'] );

        $completed = self::transition(
            $refund_id,
            [
                self::STATUS_REQUIRED,
                self::STATUS_PENDING,
                self::STATUS_PROCESSING,
                self::STATUS_FAILED,
            ],
            self::STATUS_COMPLETED,
            [
                'method'         => $method,
                'reference'      => $reference !== ''
                    ? $reference
                    : null,
                'processed_at'   => current_time( 'mysql' ),
                'processed_by'   => absint( $processed_by ),
                'last_error'     => null,
                'failed_at'      => null,
            ]
        );

        if (
            $completed
            && $record_event
            && class_exists( 'GFCB_Reservation_Events' )
        ) {
            GFCB_Reservation_Events::record(
                (int) $refund->reservation_id,
                GFCB_Reservation_Events::REFUND_COMPLETED,
                [
                    'actor_type' => $processed_by > 0
                        ? GFCB_Reservation_Events::ACTOR_ADMIN
                        : GFCB_Reservation_Events::ACTOR_SYSTEM,

                    'actor_id' => absint( $processed_by ),

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::REFUND_COMPLETED,
                        (int) $refund->reservation_id,
                        (string) $refund_id
                    ),

                    'context' => [
                        'refund_id' => $refund_id,
                        'method'    => $method,
                        'reference' => $reference,
                    ],
                ]
            );
        }

        return $completed;
    }

    /**
     * ثبت شکست بازپرداخت.
     */
    public static function fail(
        int $refund_id,
        string $error_message
    ): bool {
        $error_message = sanitize_textarea_field(
            $error_message
        );

        if ( $error_message === '' ) {
            $error_message = 'خطای نامشخص در پردازش بازپرداخت.';
        }

        return self::transition(
            $refund_id,
            [
                self::STATUS_REQUIRED,
                self::STATUS_PENDING,
                self::STATUS_PROCESSING,
            ],
            self::STATUS_FAILED,
            [
                'failed_at'  => current_time( 'mysql' ),
                'last_error' => $error_message,
            ]
        );
    }

    /**
     * transition شرطی وضعیت پرونده.
     */
    private static function transition(
        int $refund_id,
        array $from_statuses,
        string $to_status,
        array $fields = []
    ): bool {
        global $wpdb;

        if (
            $refund_id <= 0
            || ! in_array(
                $to_status,
                self::allowed_statuses(),
                true
            )
        ) {
            return false;
        }

        $from_statuses = array_values(
            array_intersect(
                $from_statuses,
                self::allowed_statuses()
            )
        );

        if ( empty( $from_statuses ) ) {
            return false;
        }

        $placeholders = implode(
            ',',
            array_fill(
                0,
                count( $from_statuses ),
                '%s'
            )
        );

        $set_parts = [
            'status = %s',
            'updated_at = %s',
        ];

        $values = [
            $to_status,
            current_time( 'mysql' ),
        ];

        $allowed_fields = [
            'method',
            'reference',
            'processing_at',
            'processed_at',
            'processed_by',
            'failed_at',
            'last_error',
        ];

        foreach ( $fields as $field => $value ) {
            if (
                ! in_array(
                    $field,
                    $allowed_fields,
                    true
                )
            ) {
                continue;
            }

            if ( $value === null ) {
                $set_parts[] = "{$field} = NULL";
                continue;
            }

            if ( $field === 'processed_by' ) {
                $set_parts[] = "{$field} = %d";
                $values[]    = absint( $value );
                continue;
            }

            $set_parts[] = "{$field} = %s";
            $values[]    = (string) $value;
        }

        $values[] = $refund_id;

        foreach ( $from_statuses as $status ) {
            $values[] = $status;
        }

        $sql = 'UPDATE ' . GFCB_DB::refunds_table()
            . ' SET ' . implode( ', ', $set_parts )
            . " WHERE id = %d AND status IN ({$placeholders})";

        $updated = $wpdb->query(
            $wpdb->prepare(
                $sql,
                $values
            )
        );

        if ( false === $updated ) {
            return false;
        }

        return 1 === (int) $updated;
    }

    /**
     * آخرین تراکنش verifyشده سفارش.
     */
    private static function latest_verified_transaction_id(
        int $reservation_id
    ): int {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id
                 FROM ' . GFCB_DB::transactions_table() . '
                 WHERE reservation_id = %d
                   AND status = %s
                 ORDER BY id DESC
                 LIMIT 1',
                $reservation_id,
                'verified'
            )
        );
    }

    private static function make_idempotency_key(
        int $reservation_id
    ): string {
        return 'full-refund:' . $reservation_id;
    }
    
}