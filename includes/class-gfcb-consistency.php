<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * بررسی ناسازگاری داده‌های Workflow.
 *
 * این کلاس فقط گزارش تولید می‌کند و هیچ داده‌ای را تغییر نمی‌دهد.
 */
class GFCB_Consistency {

    const CACHE_KEY = 'gfcb_workflow_consistency_scan';
    const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

    public static function init(): void {
        add_action(
            'admin_notices',
            [
                __CLASS__,
                'admin_notice',
            ],
            20
        );
    }

    /**
     * حذف cache اسکن.
     */
    public static function clear_cache(): void {
        delete_transient(
            self::CACHE_KEY
        );
    }

    /**
     * اجرای اسکن.
     *
     * @return array{
     *     total:int,
     *     critical:int,
     *     warning:int,
     *     scanned:int,
     *     issues:array
     * }
     */
    public static function scan(
        int $limit = 500,
        bool $force = false
    ): array {
        global $wpdb;

        $limit = max(
            1,
            min( 2000, $limit )
        );

        if ( ! $force ) {
            $cached = get_transient(
                self::CACHE_KEY
            );

            if ( is_array( $cached ) ) {
                return $cached;
            }
        }

        if (
            ! class_exists( 'GFCB_DB' )
            || ! class_exists( 'GFCB_Order_Status' )
        ) {
            return [
                'total'    => 0,
                'critical' => 0,
                'warning'  => 0,
                'scanned'  => 0,
                'issues'   => [],
            ];
        }

        $reservations_table = GFCB_DB::reservations_table();
        $transactions_table = GFCB_DB::transactions_table();
        $refunds_table      = GFCB_DB::refunds_table();

        $adjustments_table = GFCB_DB::reschedule_adjustments_table();

        $events_table = GFCB_DB::reservation_events_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT
                    reservation.id,
                    reservation.workflow_version,
                    reservation.row_version,
                    reservation.order_status,
                    reservation.payment_status,
                    reservation.approval_status,
                    reservation.inventory_status,
                    reservation.refund_status,
                    reservation.approval_mode,
                    reservation.approval_due_at,
                    reservation.refund_needed,
                    reservation.refund_flagged_at,
                    reservation.refund_resolved_at,
                    reservation.archived_at,
                    reservation.archived_by,
                    reservation.archive_reason,
                    reservation.archive_previous_order_status,
                    reservation.amount,
                    reservation.currency,

                    latest_adjustment.id
                        AS latest_adjustment_id,

                    latest_adjustment.old_amount
                        AS latest_adjustment_old_amount,

                    latest_adjustment.new_amount
                        AS latest_adjustment_new_amount,

                    latest_adjustment.difference_amount
                        AS latest_adjustment_difference,

                    latest_adjustment.adjustment_type
                        AS latest_adjustment_type,

                    latest_adjustment.status
                        AS latest_adjustment_status,

                    latest_adjustment.method
                        AS latest_adjustment_method,

                    latest_adjustment.reference
                        AS latest_adjustment_reference,

                    latest_adjustment.settled_at
                        AS latest_adjustment_settled_at,

                    EXISTS(
                        SELECT 1
                        FROM {$events_table} reschedule_event
                        WHERE reschedule_event.reservation_id
                            = reservation.id
                          AND reschedule_event.event_type
                            = 'reservation_rescheduled'
                        LIMIT 1
                    ) AS has_reschedule_event,

                    EXISTS(
                        SELECT 1
                        FROM {$transactions_table} transaction_row
                        WHERE transaction_row.reservation_id = reservation.id
                          AND transaction_row.status = %s
                        LIMIT 1
                    ) AS has_verified_transaction,

                    EXISTS(
                        SELECT 1
                        FROM {$refunds_table} refund_row
                        WHERE refund_row.reservation_id = reservation.id
                        LIMIT 1
                    ) AS has_refund_record

                FROM {$reservations_table} reservation

                LEFT JOIN {$adjustments_table} latest_adjustment
                    ON latest_adjustment.id = (
                        SELECT MAX(adjustment_lookup.id)
                        FROM {$adjustments_table} adjustment_lookup
                        WHERE adjustment_lookup.reservation_id
                            = reservation.id
                          AND adjustment_lookup.status = 'settled'
                    )

                ORDER BY reservation.id DESC
                LIMIT %d
                ",
                'verified',
                $limit
            )
        );

        $issues = [];

        if (
            null === $rows
            && $wpdb->last_error !== ''
        ) {
            return [
                'total'    => 0,
                'critical' => 0,
                'warning'  => 0,
                'scanned'  => 0,
                'issues'   => [],
            ];
        }

        foreach ( (array) $rows as $row ) {
            $reservation_id = (int) (
                $row->id ?? 0
            );

            if ( $reservation_id <= 0 ) {
                continue;
            }

            /*
             * در معماری Clean-Slate تمام سفارش‌های جدید باید از
             * لحظه ساخت Workflow V1 باشند. وجود نسخه صفر یک خطای
             * واقعی در مسیر ساخت سفارش است.
             */
            $workflow_version = (int) (
                $row->workflow_version ?? 0
            );

            if (
                $workflow_version
                < GFCB_Order_Status::WORKFLOW_V1
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'legacy_workflow_reservation_detected',
                    'critical',
                    'سفارش با workflow_version قدیمی ثبت شده است.'
                );

                /*
                 * وضعیت‌های چندمحوری این رکورد قابل اعتماد نیستند،
                 * بنابراین سایر قوانین Scanner روی آن اجرا نمی‌شوند.
                 */
                continue;
            }

            $order_status = (string) (
                $row->order_status ?? ''
            );

            $payment_status = (string) (
                $row->payment_status ?? ''
            );

            $approval_status = (string) (
                $row->approval_status ?? ''
            );

            $inventory_status = (string) (
                $row->inventory_status ?? ''
            );

            $refund_status = (string) (
                $row->refund_status ?? ''
            );

            $approval_mode = (string) (
                $row->approval_mode ?? ''
            );

            $has_verified_transaction = ! empty(
                $row->has_verified_transaction
            );

            $has_refund_record = ! empty(
                $row->has_refund_record
            );
            
            $latest_adjustment_id = (int) (
                $row->latest_adjustment_id
                ?? 0
            );

            $latest_adjustment_old_amount = (float) (
                $row->latest_adjustment_old_amount
                ?? 0
            );

            $latest_adjustment_new_amount = (float) (
                $row->latest_adjustment_new_amount
                ?? 0
            );

            $latest_adjustment_difference = (float) (
                $row->latest_adjustment_difference
                ?? 0
            );

            $latest_adjustment_type = sanitize_key(
                (string) (
                    $row->latest_adjustment_type
                    ?? ''
                )
            );

            $latest_adjustment_status = sanitize_key(
                (string) (
                    $row->latest_adjustment_status
                    ?? ''
                )
            );

            $latest_adjustment_method = sanitize_key(
                (string) (
                    $row->latest_adjustment_method
                    ?? ''
                )
            );

            $latest_adjustment_reference = trim(
                (string) (
                    $row->latest_adjustment_reference
                    ?? ''
                )
            );

            $latest_adjustment_settled_at = trim(
                (string) (
                    $row->latest_adjustment_settled_at
                    ?? ''
                )
            );

            $has_reschedule_event = ! empty(
                $row->has_reschedule_event
            );

            if (
                (int) ( $row->row_version ?? 0 )
                <= 0
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'invalid_row_version',
                    'critical',
                    'row_version سفارش معتبر نیست.'
                );
            }

            if (
                $order_status
                === GFCB_Order_Status::ORDER_ARCHIVED
                && empty( $row->archived_at )
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'archived_without_timestamp',
                    'warning',
                    'سفارش آرشیوشده فاقد archived_at است.'
                );
            }

            if (
                $order_status
                !== GFCB_Order_Status::ORDER_ARCHIVED
                && ! empty( $row->archived_at )
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'active_with_archive_metadata',
                    'warning',
                    'سفارش غیرآرشیوشده هنوز metadata آرشیو دارد.'
                );
            }

            if (
                $order_status
                === GFCB_Order_Status::ORDER_ACTIVE
                && $approval_status
                    === GFCB_Order_Status::APPROVAL_APPROVED
                && $refund_status
                    === GFCB_Order_Status::REFUND_NONE
                && $inventory_status
                    !== GFCB_Order_Status::INVENTORY_CONFIRMED
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'approved_without_inventory',
                    'critical',
                    'سفارش تأییدشده موجودی confirmed ندارد.'
                );
            }

            if (
                $payment_status
                    === GFCB_Order_Status::PAYMENT_PAID
                && $approval_status
                    === GFCB_Order_Status::APPROVAL_PENDING
                && $refund_status
                    === GFCB_Order_Status::REFUND_NONE
                && $inventory_status
                    !== GFCB_Order_Status::INVENTORY_CONFIRMED
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'pending_approval_without_inventory',
                    'critical',
                    'سفارش در انتظار تأیید، موجودی confirmed ندارد.'
                );
            }

            if (
                $approval_mode
                    === GFCB_Approval::MODE_MANUAL
                && $approval_status
                    === GFCB_Order_Status::APPROVAL_PENDING
                && empty( $row->approval_due_at )
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'manual_pending_without_deadline',
                    'warning',
                    'سفارش manual pending فاقد مهلت بررسی است.'
                );
            }

            if (
                $approval_status
                    === GFCB_Order_Status::APPROVAL_REJECTED
                && $payment_status
                    === GFCB_Order_Status::PAYMENT_PAID
                && $refund_status
                    === GFCB_Order_Status::REFUND_NONE
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'rejected_without_refund',
                    'critical',
                    'سفارش ردشده پرداخت‌شده فاقد وضعیت Refund است.'
                );
            }

            if (
                $refund_status
                    === GFCB_Order_Status::REFUND_COMPLETED
                && $payment_status
                    !== GFCB_Order_Status::PAYMENT_REFUNDED
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'refund_completed_payment_not_refunded',
                    'critical',
                    'Refund completed است اما Payment refunded نیست.'
                );
            }

            if (
                $payment_status
                    === GFCB_Order_Status::PAYMENT_REFUNDED
                && $refund_status
                    !== GFCB_Order_Status::REFUND_COMPLETED
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'payment_refunded_refund_not_completed',
                    'critical',
                    'Payment refunded است اما Refund completed نیست.'
                );
            }

            if (
                $refund_status
                    !== GFCB_Order_Status::REFUND_NONE
                && ! $has_refund_record
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'refund_status_without_record',
                    'critical',
                    'سفارش وضعیت Refund دارد ولی پرونده gfcb_refunds ندارد.'
                );
            }

            if (
                $has_verified_transaction
                && ! in_array(
                    $payment_status,
                    [
                        GFCB_Order_Status::PAYMENT_PAID,
                        GFCB_Order_Status::PAYMENT_REFUNDED,
                    ],
                    true
                )
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'verified_transaction_payment_mismatch',
                    'critical',
                    'تراکنش verified وجود دارد اما وضعیت پرداخت paid/refunded نیست.'
                );
            }

            if (
                in_array(
                    $payment_status,
                    [
                        GFCB_Order_Status::PAYMENT_PAID,
                        GFCB_Order_Status::PAYMENT_REFUNDED,
                    ],
                    true
                )
                && ! $has_verified_transaction
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'paid_without_verified_transaction',
                    'warning',
                    'وضعیت پرداخت paid/refunded است ولی تراکنش verified یافت نشد.'
                );
            }

            if (
                $refund_status
                    === GFCB_Order_Status::REFUND_NONE
                && ! empty( $row->refund_needed )
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'refund_flag_without_refund_status',
                    'critical',
                    'refund_needed فعال است ولی refund_status برابر none است.'
                );
            }

            if (
                in_array(
                    $refund_status,
                    [
                        GFCB_Order_Status::REFUND_REQUIRED,
                        GFCB_Order_Status::REFUND_PENDING,
                        GFCB_Order_Status::REFUND_PROCESSING,
                        GFCB_Order_Status::REFUND_FAILED,
                    ],
                    true
                )
                && empty( $row->refund_needed )
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'refund_status_without_flag',
                    'warning',
                    'refund_status فعال است ولی refund_needed صفر است.'
                );
            }

            if (
                $refund_status
                    === GFCB_Order_Status::REFUND_COMPLETED
                && ! empty( $row->refund_needed )
            ) {
                self::add_issue(
                    $issues,
                    $reservation_id,
                    'completed_refund_still_flagged',
                    'critical',
                    'بازپرداخت کامل شده ولی refund_needed هنوز فعال است.'
                );
            }
            
            if ( $latest_adjustment_id > 0 ) {
                $calculated_difference = round(
                    abs(
                        $latest_adjustment_new_amount
                        - $latest_adjustment_old_amount
                    ),
                    2
                );

                if (
                    abs(
                        $calculated_difference
                        - $latest_adjustment_difference
                    ) > 0.01
                ) {
                    self::add_issue(
                        $issues,
                        $reservation_id,
                        'reschedule_adjustment_difference_mismatch',
                        'critical',
                        'مبلغ اختلاف Adjustment با مبلغ قبلی و جدید مطابقت ندارد.'
                    );
                }

                $expected_adjustment_type = (
                    $latest_adjustment_new_amount
                    > $latest_adjustment_old_amount
                )
                    ? GFCB_Reschedule_Adjustments::TYPE_PAYABLE
                    : GFCB_Reschedule_Adjustments::TYPE_REFUNDABLE;

                if (
                    $latest_adjustment_type
                    !== $expected_adjustment_type
                ) {
                    self::add_issue(
                        $issues,
                        $reservation_id,
                        'reschedule_adjustment_type_mismatch',
                        'critical',
                        'نوع Adjustment با اختلاف مبلغ مطابقت ندارد.'
                    );
                }

                if (
                    $latest_adjustment_status
                    === GFCB_Reschedule_Adjustments::STATUS_SETTLED
                    && (
                        $latest_adjustment_method === ''
                        || $latest_adjustment_reference === ''
                    )
                ) {
                    self::add_issue(
                        $issues,
                        $reservation_id,
                        'settled_adjustment_without_reference',
                        'critical',
                        'Adjustment تسویه‌شده فاقد روش یا کد پیگیری است.'
                    );
                }

                if (
                    $latest_adjustment_status
                    === GFCB_Reschedule_Adjustments::STATUS_SETTLED
                    && $latest_adjustment_settled_at === ''
                ) {
                    self::add_issue(
                        $issues,
                        $reservation_id,
                        'settled_adjustment_without_timestamp',
                        'warning',
                        'Adjustment تسویه‌شده فاقد زمان تسویه است.'
                    );
                }

                if (
                    abs(
                        (float) (
                            $row->amount
                            ?? 0
                        )
                        - $latest_adjustment_new_amount
                    ) > 0.01
                ) {
                    self::add_issue(
                        $issues,
                        $reservation_id,
                        'reservation_amount_adjustment_mismatch',
                        'critical',
                        'مبلغ فعلی سفارش با مبلغ جدید آخرین Adjustment مطابقت ندارد.'
                    );
                }

                if ( ! $has_reschedule_event ) {
                    self::add_issue(
                        $issues,
                        $reservation_id,
                        'adjustment_without_reschedule_event',
                        'warning',
                        'Adjustment تسویه‌شده وجود دارد اما Event تغییر زمان یافت نشد.'
                    );
                }
            }
        }

        $critical = 0;
        $warning  = 0;

        foreach ( $issues as $issue ) {
            if ( $issue['severity'] === 'critical' ) {
                $critical++;
            } else {
                $warning++;
            }
        }

        $result = [
            'total'    => count( $issues ),
            'critical' => $critical,
            'warning'  => $warning,
            'scanned'  => count( (array) $rows ),
            'issues'   => $issues,
        ];

        set_transient(
            self::CACHE_KEY,
            $result,
            self::CACHE_TTL
        );

        return $result;
    }

    private static function add_issue(
        array &$issues,
        int $reservation_id,
        string $code,
        string $severity,
        string $message
    ): void {
        $issues[] = [
            'reservation_id' => $reservation_id,
            'code'           => sanitize_key( $code ),
            'severity'       => $severity === 'critical'
                ? 'critical'
                : 'warning',
            'message'        => sanitize_text_field( $message ),
        ];
    }

    public static function admin_notice(): void {
        if (
            ! current_user_can( 'manage_options' )
        ) {
            return;
        }

        $scan = self::scan(
            500,
            false
        );

        if ( empty( $scan['total'] ) ) {
            return;
        }

        echo '<div class="notice notice-warning">';
        echo '<p><strong>بررسی سازگاری Workflow:</strong> ';
        echo esc_html(
            number_format_i18n(
                (int) $scan['total']
            )
        );
        echo ' مورد ناسازگاری شناسایی شد. ';

        echo 'بحرانی: '
            . esc_html(
                number_format_i18n(
                    (int) $scan['critical']
                )
            )
            . ' — هشدار: '
            . esc_html(
                number_format_i18n(
                    (int) $scan['warning']
                )
            );

        echo '</p>';

        $examples = array_slice(
            $scan['issues'],
            0,
            5
        );

        if ( ! empty( $examples ) ) {
            echo '<ul style="margin:6px 20px 10px;list-style:disc;">';

            foreach ( $examples as $issue ) {
                $url = add_query_arg(
                    [
                        'page' => 'gfcb',
                        'view' => (int) $issue['reservation_id'],
                    ],
                    admin_url( 'admin.php' )
                );

                echo '<li>';

                echo '<a href="'
                    . esc_url( $url )
                    . '">سفارش #'
                    . esc_html(
                        (string) $issue['reservation_id']
                    )
                    . '</a>: ';

                echo esc_html(
                    $issue['message']
                );

                echo '</li>';
            }

            echo '</ul>';
        }

        echo '<p>این بررسی فقط گزارش می‌دهد و هیچ داده‌ای را خودکار تغییر نمی‌دهد.</p>';
        echo '</div>';
    }
}