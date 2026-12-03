<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت اختلاف مالی ناشی از تغییر زمان رزرو.
 *
 * این کلاس مستقل از Refund کامل سفارش است.
 */
class GFCB_Reschedule_Adjustments {

    const TYPE_PAYABLE    = 'payable';
    const TYPE_REFUNDABLE = 'refundable';

    const STATUS_PENDING   = 'pending';
    const STATUS_SETTLED   = 'settled';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_FAILED    = 'failed';

    const METHOD_WALLET = 'wallet';

    public static function allowed_types(): array {
        return [
            self::TYPE_PAYABLE,
            self::TYPE_REFUNDABLE,
        ];
    }

    public static function type_labels(): array {
        return [
            self::TYPE_PAYABLE
                => 'دریافت مابه‌التفاوت از مشتری',

            self::TYPE_REFUNDABLE
                => 'بازپرداخت مابه‌التفاوت به مشتری',
        ];
    }

    public static function allowed_statuses(): array {
        return [
            self::STATUS_PENDING,
            self::STATUS_SETTLED,
            self::STATUS_CANCELLED,
            self::STATUS_FAILED,
        ];
    }

    public static function status_labels(): array {
        return [
            self::STATUS_PENDING   => 'در انتظار تسویه',
            self::STATUS_SETTLED   => 'تسویه‌شده',
            self::STATUS_CANCELLED => 'لغوشده',
            self::STATUS_FAILED    => 'ناموفق',
        ];
    }

    public static function method_labels(): array {
        return [
            self::METHOD_WALLET => 'کیف پول',
        ];
    }

    /**
     * ساخت Adjustment جدید.
     *
     * @return int|WP_Error
     */
    public static function create(
        array $data
    ) {
        global $wpdb;

        $reservation_id = absint(
            $data['reservation_id']
            ?? 0
        );

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_adjustment_reservation_id',
                'شناسه سفارش برای ثبت اختلاف مالی معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'adjustment_reservation_not_found',
                'سفارش مرتبط با اختلاف مالی یافت نشد.'
            );
        }

        $old_amount = max(
            0,
            (float) (
                $data['old_amount']
                ?? 0
            )
        );

        $new_amount = max(
            0,
            (float) (
                $data['new_amount']
                ?? 0
            )
        );

        $difference = round(
            abs(
                $new_amount - $old_amount
            ),
            2
        );

        if ( $difference <= 0 ) {
            return new WP_Error(
                'empty_adjustment_difference',
                'برای این تغییر اختلاف مبلغی وجود ندارد.'
            );
        }

        $expected_type = $new_amount > $old_amount
            ? self::TYPE_PAYABLE
            : self::TYPE_REFUNDABLE;

        $adjustment_type = sanitize_key(
            (string) (
                $data['adjustment_type']
                ?? $expected_type
            )
        );

        if (
            $adjustment_type !== $expected_type
            || ! in_array(
                $adjustment_type,
                self::allowed_types(),
                true
            )
        ) {
            return new WP_Error(
                'invalid_adjustment_type',
                'نوع اختلاف مالی با مبالغ قبلی و جدید مطابقت ندارد.'
            );
        }

        if (
            ( $data['status'] ?? self::STATUS_PENDING )
                !== self::STATUS_PENDING
            || ( $data['method'] ?? '' ) !== ''
            || ( $data['reference'] ?? '' ) !== ''
        ) {
            return new WP_Error(
                'adjustment_initial_settlement_invalid',
                'اختلاف مبلغ باید بدون ادعای تسویه ساخته شود؛ تسویه فقط با سند واقعی کیف پول انجام می‌شود.'
            );
        }

        $status = self::STATUS_PENDING;
        $method = '';
        $reference = '';

        $currency = strtoupper(
            sanitize_text_field(
                (string) (
                    $data['currency']
                    ?? $reservation->currency
                    ?? 'IRT'
                )
            )
        );

        if (
            $currency !== GFCB_Wallet::CURRENCY_IRT
            || $currency !== (string) $reservation->currency
        ) {
            return new WP_Error(
                'adjustment_currency_invalid',
                'واحد پول اختلاف مبلغ باید با سفارش و کیف پول یکسان باشد.'
            );
        }

        $idempotency_key = sanitize_text_field(
            (string) (
                $data['idempotency_key']
                ?? ''
            )
        );

        if ( $idempotency_key === '' ) {
            $idempotency_key = self::make_idempotency_key(
                $reservation_id,
                $old_amount,
                $new_amount,
                (string) (
                    $data['reference_seed']
                    ?? wp_generate_uuid4()
                )
            );
        }

        $existing_id = self::find_by_idempotency_key(
            $idempotency_key
        );

        if ( $existing_id > 0 ) {
            return $existing_id;
        }

        $old_items = self::encode_items(
            $data['old_items']
            ?? []
        );

        $new_items = self::encode_items(
            $data['new_items']
            ?? []
        );

        if (
            is_wp_error( $old_items )
            || is_wp_error( $new_items )
        ) {
            return new WP_Error(
                'adjustment_items_encode_failed',
                'ذخیره Snapshot واحدهای رزرو ناموفق بود.'
            );
        }

        $now = current_time(
            'mysql'
        );


        $inserted = $wpdb->insert(
            GFCB_DB::reschedule_adjustments_table(),
            [
                'reservation_id'   => $reservation_id,
                'old_amount'       => $old_amount,
                'new_amount'       => $new_amount,
                'difference_amount'=> $difference,
                'currency'         => $currency,
                'adjustment_type'  => $adjustment_type,
                'status'           => $status,
                'method'           => $method !== ''
                    ? $method
                    : null,
                'reference'        => $reference !== ''
                    ? $reference
                    : null,
                'note'             => sanitize_textarea_field(
                    (string) (
                        $data['note']
                        ?? ''
                    )
                ),
                'old_items'       => $old_items,
                'new_items'       => $new_items,
                'created_by'      => absint(
                    $data['created_by']
                    ?? 0
                ),
                'settled_by'      => 0,
                'settled_at'      => null,
                'cancelled_by'    => 0,
                'cancelled_at'    => null,
                'idempotency_key' => $idempotency_key,
                'created_at'      => $now,
                'updated_at'      => $now,
            ]
        );

        if ( false === $inserted ) {
            $existing_id = self::find_by_idempotency_key(
                $idempotency_key
            );

            if ( $existing_id > 0 ) {
                return $existing_id;
            }

            return new WP_Error(
                'adjustment_insert_failed',
                'ثبت اختلاف مالی تغییر رزرو ناموفق بود.',
                [
                    'database_error' => (string) $wpdb->last_error,
                ]
            );
        }

        $adjustment_id = (int) $wpdb->insert_id;



        return $adjustment_id;
    }

    public static function get(
        int $adjustment_id
    ): ?object {
        global $wpdb;

        if ( $adjustment_id <= 0 ) {
            return null;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::reschedule_adjustments_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $adjustment_id
            )
        );

        return $row
            ? self::decode_row( $row )
            : null;
    }

    public static function get_for_reservation(
        int $reservation_id
    ): array {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return [];
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::reschedule_adjustments_table() . '
                 WHERE reservation_id = %d
                 ORDER BY id DESC',
                $reservation_id
            )
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        return array_map(
            [
                __CLASS__,
                'decode_row',
            ],
            $rows
        );
    }

    public static function query(
        array $args = []
    ): array {
        global $wpdb;

        $type = sanitize_key(
            (string) (
                $args['type']
                ?? ''
            )
        );

        $status = sanitize_key(
            (string) (
                $args['status']
                ?? ''
            )
        );

        $reservation_id = absint(
            $args['reservation_id']
            ?? 0
        );

        $date_from = sanitize_text_field(
            (string) (
                $args['date_from']
                ?? ''
            )
        );

        $date_to = sanitize_text_field(
            (string) (
                $args['date_to']
                ?? ''
            )
        );

        $limit = max(
            1,
            min(
                5000,
                absint(
                    $args['limit']
                    ?? 100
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
            $params,
        ] = self::query_conditions(
            $type,
            $status,
            $reservation_id,
            $date_from,
            $date_to
        );

        $sql = 'SELECT *
                FROM ' . GFCB_DB::reschedule_adjustments_table() . '
                WHERE ' . $where_sql . '
                ORDER BY id DESC
                LIMIT %d OFFSET %d';

        $params[] = $limit;
        $params[] = $offset;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        return array_map(
            [
                __CLASS__,
                'decode_row',
            ],
            $rows
        );
    }

    public static function count(
        array $args = []
    ): int {
        global $wpdb;

        [
            $where_sql,
            $params,
        ] = self::query_conditions(
            sanitize_key(
                (string) (
                    $args['type']
                    ?? ''
                )
            ),
            sanitize_key(
                (string) (
                    $args['status']
                    ?? ''
                )
            ),
            absint(
                $args['reservation_id']
                ?? 0
            ),
            sanitize_text_field(
                (string) (
                    $args['date_from']
                    ?? ''
                )
            ),
            sanitize_text_field(
                (string) (
                    $args['date_to']
                    ?? ''
                )
            )
        );

        $sql = 'SELECT COUNT(*)
                FROM ' . GFCB_DB::reschedule_adjustments_table() . '
                WHERE ' . $where_sql;

        if ( ! empty( $params ) ) {
            $sql = $wpdb->prepare(
                $sql,
                $params
            );
        }

        return (int) $wpdb->get_var(
            $sql
        );
    }

    public static function summary(
        string $date_from,
        string $date_to
    ): array {
        global $wpdb;

        $table = GFCB_DB::reschedule_adjustments_table();

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COUNT(*) AS total_count,

                    SUM(
                        CASE
                            WHEN adjustment_type = %s
                            THEN 1 ELSE 0
                        END
                    ) AS payable_count,

                    SUM(
                        CASE
                            WHEN adjustment_type = %s
                            THEN 1 ELSE 0
                        END
                    ) AS refundable_count,

                    COALESCE(
                        SUM(
                            CASE
                                WHEN adjustment_type = %s
                                THEN
                                    CASE
                                        WHEN currency = 'IRR'
                                        THEN difference_amount / 10
                                        ELSE difference_amount
                                    END
                                ELSE 0
                            END
                        ),
                        0
                    ) AS payable_amount,

                    COALESCE(
                        SUM(
                            CASE
                                WHEN adjustment_type = %s
                                THEN
                                    CASE
                                        WHEN currency = 'IRR'
                                        THEN difference_amount / 10
                                        ELSE difference_amount
                                    END
                                ELSE 0
                            END
                        ),
                        0
                    ) AS refundable_amount

                 FROM {$table}
                 WHERE status = %s
                   AND settled_at >= %s
                   AND settled_at <= %s",
                self::TYPE_PAYABLE,
                self::TYPE_REFUNDABLE,
                self::TYPE_PAYABLE,
                self::TYPE_REFUNDABLE,
                self::STATUS_SETTLED,
                $date_from,
                $date_to
            )
        );

        $payable_amount = (float) (
            $row->payable_amount
            ?? 0
        );

        $refundable_amount = (float) (
            $row->refundable_amount
            ?? 0
        );

        return [
            'total_count' => (int) (
                $row->total_count
                ?? 0
            ),

            'payable_count' => (int) (
                $row->payable_count
                ?? 0
            ),

            'refundable_count' => (int) (
                $row->refundable_count
                ?? 0
            ),

            'payable_amount' => $payable_amount,

            'refundable_amount' => $refundable_amount,

            'net_amount' => $payable_amount
                - $refundable_amount,
        ];
    }

    private static function query_conditions(
        string $type,
        string $status,
        int $reservation_id,
        string $date_from,
        string $date_to
    ): array {
        $where  = [ '1 = 1' ];
        $params = [];

        if (
            $type !== ''
            && in_array(
                $type,
                self::allowed_types(),
                true
            )
        ) {
            $where[]  = 'adjustment_type = %s';
            $params[] = $type;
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

        if ( $date_from !== '' ) {
            $where[]  = 'COALESCE(settled_at, created_at) >= %s';
            $params[] = $date_from;
        }

        if ( $date_to !== '' ) {
            $where[]  = 'COALESCE(settled_at, created_at) <= %s';
            $params[] = $date_to;
        }

        return [
            implode(
                ' AND ',
                $where
            ),
            $params,
        ];
    }

    public static function settle(
        int $adjustment_id,
        int $admin_id,
        string $method,
        string $reference,
        string $note = ''
    ) {
        global $wpdb;

        if (
            $admin_id <= 0
            || $admin_id !== get_current_user_id()
            || ! current_user_can( 'manage_options' )
        ) {
            return new WP_Error(
                'adjustment_settlement_forbidden',
                'اجازه ثبت تسویه این اختلاف مبلغ را ندارید.'
            );
        }

        $adjustment = self::get(
            $adjustment_id
        );

        if ( ! $adjustment ) {
            return new WP_Error(
                'adjustment_not_found',
                'رکورد اختلاف مالی یافت نشد.'
            );
        }

        if (
            ! in_array(
                (string) $adjustment->status,
                [ self::STATUS_PENDING, self::STATUS_SETTLED ],
                true
            )
        ) {
            return new WP_Error(
                'adjustment_status_not_pending',
                'این اختلاف مالی در وضعیت قابل تسویه نیست.'
            );
        }

        $method = sanitize_key( $method );
        $reference = sanitize_text_field( $reference );

        if (
            $method !== self::METHOD_WALLET
            || ! preg_match(
                '/^WALLET-TXN-([1-9][0-9]*)$/D',
                $reference,
                $match
            )
        ) {
            return new WP_Error(
                'adjustment_wallet_reference_required',
                'تسویه فقط با شناسه واقعی سند کیف پول مجاز است.'
            );
        }

        $wallet_transaction = GFCB_Wallet::get_transaction(
            (int) $match[1]
        );

        $reservation = GFCB_Reservation::get(
            (int) $adjustment->reservation_id
        );

        $payable = (string) $adjustment->adjustment_type
            === self::TYPE_PAYABLE;

        $expected_type = $payable
            ? GFCB_Wallet::TYPE_RESCHEDULE_PAYMENT
            : (
                (string) $adjustment->adjustment_type
                    === self::TYPE_REFUNDABLE
                        ? GFCB_Wallet::TYPE_RESCHEDULE_REFUND
                        : ''
            );

        $difference = (float) $adjustment->difference_amount;

        if (
            ! $reservation
            || ! is_object( $wallet_transaction )
            || $expected_type === ''
            || ! is_finite( $difference )
            || $difference <= 0
            || (string) $reservation->currency
                !== GFCB_Wallet::CURRENCY_IRT
            || (string) $adjustment->currency
                !== (string) $reservation->currency
            || (int) ( $wallet_transaction->user_id ?? 0 )
                !== (int) $reservation->user_id
            || (int) ( $wallet_transaction->reservation_id ?? 0 )
                !== (int) $reservation->id
            || (string) ( $wallet_transaction->transaction_type ?? '' )
                !== $expected_type
            || (string) ( $wallet_transaction->direction ?? '' )
                !== ( $payable ? 'debit' : 'credit' )
            || (string) ( $wallet_transaction->status ?? '' )
                !== GFCB_Wallet::STATUS_COMPLETED
            || (string) ( $wallet_transaction->idempotency_key ?? '' )
                !== 'reschedule-wallet-' . $adjustment_id
            || ! is_finite(
                (float) ( $wallet_transaction->amount ?? 0 )
            )
            || round(
                (float) ( $wallet_transaction->amount ?? 0 ),
                2
            ) !== round( $difference, 2 )
        ) {
            return new WP_Error(
                'adjustment_wallet_proof_invalid',
                'سند کیف پول با مالک، سفارش، نوع یا مبلغ این اختلاف مطابقت ندارد.'
            );
        }

        if (
            (string) $adjustment->status
            === self::STATUS_SETTLED
        ) {
            return (
                (string) $adjustment->method === self::METHOD_WALLET
                && (string) $adjustment->reference === $reference
            )
                ? true
                : new WP_Error(
                    'adjustment_settlement_proof_conflict',
                    'سند ارائه‌شده با تسویه ثبت‌شده یکسان نیست.'
                );
        }

        $now = current_time( 'mysql' );

        $settlement_note = sanitize_textarea_field(
            $note
        );

        $updated = $wpdb->update(
            GFCB_DB::reschedule_adjustments_table(),
            [
                'status' => self::STATUS_SETTLED,
                'method' => self::METHOD_WALLET,
                'reference' => $reference,
                'note' => trim(
                    (string) $adjustment->note
                    . (
                        $settlement_note !== ''
                            ? "\n" . $settlement_note
                            : ''
                    )
                ),
                'settled_by' => $admin_id,
                'settled_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $adjustment_id,
                'status' => self::STATUS_PENDING,
            ]
        );

        if ( $updated !== 1 ) {
            return new WP_Error(
                'adjustment_settlement_failed',
                'ثبت تسویه معتبر اختلاف مبلغ کامل نشد.'
            );
        }

        return true;
    }

    public static function cancel(
        int $adjustment_id,
        int $admin_id
    ) {
        global $wpdb;

        $adjustment = self::get(
            $adjustment_id
        );

        if ( ! $adjustment ) {
            return new WP_Error(
                'adjustment_not_found',
                'رکورد اختلاف مالی یافت نشد.'
            );
        }

        if (
            (string) $adjustment->status
            !== self::STATUS_PENDING
        ) {
            return new WP_Error(
                'adjustment_cancel_status_invalid',
                'فقط اختلاف مالی در انتظار تسویه قابل لغو است.'
            );
        }

        $now = current_time(
            'mysql'
        );

        $updated = $wpdb->update(
            GFCB_DB::reschedule_adjustments_table(),
            [
                'status'       => self::STATUS_CANCELLED,
                'cancelled_by' => max(
                    0,
                    $admin_id
                ),
                'cancelled_at' => $now,
                'updated_at'   => $now,
            ],
            [
                'id'     => $adjustment_id,
                'status' => self::STATUS_PENDING,
            ]
        );

        if ( false === $updated ) {
            return new WP_Error(
                'adjustment_cancel_failed',
                'لغو اختلاف مالی ناموفق بود.'
            );
        }

        $cancelled = (
            1 === (int) $updated
        );



        return $cancelled;
    }


    private static function find_by_idempotency_key(
        string $key
    ): int {
        global $wpdb;

        if ( $key === '' ) {
            return 0;
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id
                 FROM ' . GFCB_DB::reschedule_adjustments_table() . '
                 WHERE idempotency_key = %s
                 LIMIT 1',
                $key
            )
        );
    }

    private static function make_idempotency_key(
        int $reservation_id,
        float $old_amount,
        float $new_amount,
        string $reference
    ): string {
        $raw = implode(
            ':',
            [
                'reschedule-adjustment',
                $reservation_id,
                number_format( $old_amount, 2, '.', '' ),
                number_format( $new_amount, 2, '.', '' ),
                sanitize_text_field( $reference ),
            ]
        );

        return strlen( $raw ) <= 191
            ? $raw
            : 'sha256:' . hash(
                'sha256',
                $raw
            );
    }

    private static function encode_items(
        $items
    ) {
        if ( ! is_array( $items ) ) {
            $items = [];
        }

        $encoded = wp_json_encode(
            $items
        );

        if ( false === $encoded ) {
            return new WP_Error(
                'adjustment_items_json_failed',
                'تبدیل واحدهای رزرو به JSON ناموفق بود.'
            );
        }

        return $encoded;
    }

    private static function decode_row(
        object $row
    ): object {
        foreach (
            [
                'old_items',
                'new_items',
            ]
            as $field
        ) {
            $decoded = json_decode(
                (string) (
                    $row->{$field}
                    ?? ''
                ),
                true
            );

            $row->{$field} = is_array(
                $decoded
            )
                ? $decoded
                : [];
        }

        return $row;
    }
}