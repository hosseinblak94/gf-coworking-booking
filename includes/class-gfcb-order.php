<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * چرخه‌ی عمر ساده‌ی سفارش.
 *
 * تنها نقطه‌ی تغییر وضعیت سفارش است. وضعیت‌ها در GFCB_Order_Status
 * تعریف شده‌اند.
 *
 * مسیر پرداخت یکسان است و تفاوت تقویم خودکار و دستی فقط در این است
 * که سفارش دستی پس از پرداخت و ثبت موجودی در awaiting_review می‌ماند
 * تا مدیر آن را تأیید یا رد کند.
 *
 * رد یا لغو سفارش پرداخت‌شده در یک Transaction موجودی را آزاد و
 * مبلغ را به کیف پول مالک سفارش برمی‌گرداند.
 *
 * Hookهای خروجی (برای اطلاع‌رسانی):
 *   gfcb_order_awaiting_review ( $reservation_id )
 *   gfcb_order_confirmed       ( $reservation_id, $by_admin )
 *   gfcb_order_rejected        ( $reservation_id, $reason, $refunded )
 *   gfcb_order_cancelled       ( $reservation_id, $reason, $refunded )
 *   gfcb_order_failed          ( $reservation_id, $cancelled_by_user )
 *   gfcb_order_expired         ( $reservation_id )
 */
class GFCB_Order {

    /** فراخواننده باید پیش از این متد تراکنش Hold را شروع کرده باشد. */
    public static function lock_reservation_for_hold(
        int $reservation_id, int $user_id, int $calendar_id = 0
    ): object {
        global $wpdb;
        if ( $reservation_id <= 0 || $user_id < 0 || $calendar_id < 0 ) {
            return new WP_Error( 'order_hold_context_invalid', 'زمینه سفارش برای Hold معتبر نیست.' );
        }
        $row = $wpdb->get_row( $wpdb->prepare(
            'SELECT * FROM ' . GFCB_DB::reservations_table() . ' WHERE id = %d FOR UPDATE',
            $reservation_id
        ) );
        if ( $wpdb->last_error !== '' || ! $row ) {
            return new WP_Error( 'order_hold_reservation_missing', 'سفارش برای رزرو منابع یافت نشد.' );
        }
        $refunded = $row->refunded_amount ?? 0;
        if (
            (int) $row->user_id !== $user_id
            || ( $calendar_id > 0 && (int) $row->calendar_id !== $calendar_id )
            || ! GFCB_Order_Status::is_payable( (string) $row->status )
            || ! empty( $row->trashed_at ) || ! empty( $row->paid_at )
            || ! is_numeric( $refunded ) || ! is_finite( (float) $refunded ) || (float) $refunded !== 0.0
            || self::payment_deadline_passed( $row )
        ) {
            return new WP_Error( 'order_hold_state_changed', 'مالک، وضعیت یا مهلت اصلی سفارش برای Hold معتبر نیست.' );
        }
        return $row;
    }

    public static function can_retry_payment(
        object $reservation
    ): bool {
        if (
            (int) ( $reservation->id ?? 0 ) <= 0
            || (int) ( $reservation->user_id ?? 0 ) <= 0
            || (string) ( $reservation->status ?? '' )
                !== GFCB_Order_Status::FAILED
            || ! empty( $reservation->paid_at )
            || (float) ( $reservation->refunded_amount ?? 0 ) > 0
            || self::payment_deadline_passed( $reservation )
        ) {
            return false;
        }

        global $wpdb;

        $verified = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id
                 FROM ' . GFCB_DB::transactions_table() . '
                 WHERE reservation_id = %d
                   AND status = %s
                 LIMIT 1',
                (int) $reservation->id,
                'verified'
            )
        );

        return $wpdb->last_error === ''
            && $verified === null;
    }

    public const PAYMENT_WINDOW_SECONDS = 15 * MINUTE_IN_SECONDS;
    public const LATE_PAYMENT_KEY_PREFIX = 'late-order-payment-';

    private static function payment_timestamp(
        string $value
    ): int {
        $value = trim( $value );

        if (
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',
                $value
            )
        ) {
            return 0;
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $value,
            wp_timezone()
        );

        return (
            $date
            && $date->format( 'Y-m-d H:i:s' ) === $value
        )
            ? $date->getTimestamp()
            : 0;
    }

    public static function payment_deadline(
        object $reservation
    ): int {
        $created = self::payment_timestamp(
            (string) ( $reservation->created_at ?? '' )
        );

        return $created > 0
            ? $created + self::PAYMENT_WINDOW_SECONDS
            : 0;
    }

    public static function payment_deadline_passed(
        object $reservation
    ): bool {
        $deadline = self::payment_deadline(
            $reservation
        );

        return $deadline <= 0 || time() >= $deadline;
    }

    public static function payment_result_is_final(
        $result
    ): bool {
        return $result === true
            || (
                is_wp_error( $result )
                && in_array(
                    $result->get_error_code(),
                    [
                        'order_capacity_lost',
                        'order_late_payment_refunded',
                        'order_payment_window_closed',
                    ],
                    true
                )
            );
    }

    private static function refund_late_payment_if_required(
        int $reservation_id,
        int $transaction_id
    ): ?WP_Error {
        global $wpdb;

        if (
            $reservation_id <= 0
            || $transaction_id <= 0
        ) {
            return null;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if (
            ! $reservation
            || GFCB_Order_Status::holds_inventory(
                (string) $reservation->status
            )
        ) {
            return null;
        }

        $receipt = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::transactions_table() . '
                 WHERE id = %d
                   AND reservation_id = %d
                   AND status = %s',
                $transaction_id,
                $reservation_id,
                'verified'
            )
        );

        if ( ! $receipt ) {
            return null;
        }

        $deadline = self::payment_deadline(
            $reservation
        );

        $verified_at = self::payment_timestamp(
            (string) ( $receipt->verified_at ?? '' )
        );

        if ( $deadline <= 0 || $verified_at <= 0 ) {
            return new WP_Error(
                'order_payment_time_invalid',
                'زمان ثبت سفارش یا تأیید پرداخت معتبر نیست؛ بررسی پرداخت لازم است.'
            );
        }

        $closed_unpaid = in_array(
            (string) $reservation->status,
            [
                GFCB_Order_Status::CANCELLED,
                GFCB_Order_Status::EXPIRED,
            ],
            true
        ) && empty( $reservation->paid_at );

        $late_open = GFCB_Order_Status::is_payable(
            (string) $reservation->status
        ) && $verified_at >= $deadline;

        if ( ! $closed_unpaid && ! $late_open ) {
            return null;
        }

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'order_late_payment_begin_failed',
                'شروع تعیین تکلیف پرداخت دیررس ناموفق بود.'
            );
        }

        $failure = null;
        $cash_refund = 0.0;
        $bank = false;
        $reason = '';

        try {
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::reservations_table() . '
                     WHERE id = %d
                     FOR UPDATE',
                    $reservation_id
                )
            );

            $receipt = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::transactions_table() . '
                     WHERE id = %d
                       AND reservation_id = %d
                       AND status = %s
                     FOR UPDATE',
                    $transaction_id,
                    $reservation_id,
                    'verified'
                )
            );

            if (
                ! $row
                || ! $receipt
                || $wpdb->last_error !== ''
            ) {
                throw new RuntimeException(
                    'late_payment_records_missing'
                );
            }

            if (
                GFCB_Order_Status::holds_inventory(
                    (string) $row->status
                )
            ) {
                $wpdb->query( 'ROLLBACK' );
                return null;
            }

            $deadline = self::payment_deadline( $row );
            $verified_at = self::payment_timestamp(
                (string) $receipt->verified_at
            );

            if ( $deadline <= 0 || $verified_at <= 0 ) {
                throw new RuntimeException(
                    'late_payment_time_invalid'
                );
            }

            $closed_unpaid = in_array(
                (string) $row->status,
                [
                    GFCB_Order_Status::CANCELLED,
                    GFCB_Order_Status::EXPIRED,
                ],
                true
            ) && empty( $row->paid_at );

            $late_open = GFCB_Order_Status::is_payable(
                (string) $row->status
            ) && $verified_at >= $deadline;

            if ( ! $closed_unpaid && ! $late_open ) {
                $wpdb->query( 'ROLLBACK' );
                return null;
            }

            foreach (
                [
                    'amount',
                    'wallet_paid_total',
                    'gateway_payable_total',
                    'refunded_amount',
                ]
                as $field
            ) {
                if (
                    ! is_finite( (float) $row->$field )
                    || (float) $row->$field < 0
                ) {
                    throw new RuntimeException(
                        'late_payment_order_amount_invalid'
                    );
                }
            }

            $gateway = (string) $receipt->gateway;
            $bank = isset(
                GFCB_Payment_Controller::registry()[ $gateway ]
            );

            if (
                ! $bank
                && ! in_array(
                    $gateway,
                    [ 'wallet', 'credit', 'coupon' ],
                    true
                )
            ) {
                throw new RuntimeException(
                    'late_payment_gateway_invalid'
                );
            }

            $order_amount = round(
                (float) $row->amount,
                2
            );

            $wallet_amount = round(
                (float) $row->wallet_paid_total,
                2
            );

            $gateway_amount = round(
                (float) $row->gateway_payable_total,
                2
            );

            $receipt_amount = round(
                (float) $receipt->amount,
                2
            );

            $expected_amount = $bank
                ? $gateway_amount
                : (
                    $gateway === 'wallet'
                        ? $order_amount
                        : 0.0
                );

            if (
                (int) $row->user_id <= 0
                || (string) $row->currency !== GFCB_Wallet::CURRENCY_IRT
                || (string) $receipt->currency !== (string) $row->currency
                || ! is_finite( (float) $receipt->amount )
                || $receipt_amount < 0
                || $order_amount !== round(
                    $wallet_amount + $gateway_amount,
                    2
                )
                || $receipt_amount !== $expected_amount
                || ( $bank && $receipt_amount <= 0 )
            ) {
                throw new RuntimeException(
                    'late_payment_receipt_invalid'
                );
            }

            if (
                ! $bank
                && (
                    (string) $receipt->ref_id
                        !== strtoupper( $gateway ) . '-' . $reservation_id
                    || (
                        $gateway === 'wallet'
                        && (
                            $gateway_amount != 0.0
                            || $wallet_amount <= 0
                        )
                    )
                    || (
                        $gateway !== 'wallet'
                        && (
                            $order_amount != 0.0
                            || $wallet_amount != 0.0
                            || $gateway_amount != 0.0
                        )
                    )
                )
            ) {
                throw new RuntimeException(
                    'late_internal_receipt_invalid'
                );
            }

            $cash_refund = $bank
                ? $receipt_amount
                : 0.0;

            $key = self::LATE_PAYMENT_KEY_PREFIX
                . $transaction_id;

            $is_expected_refund = static function (
                $item
            ) use (
                $row,
                $reservation_id,
                $cash_refund
            ): bool {
                return is_object( $item )
                    && (int) $item->user_id === (int) $row->user_id
                    && (int) $item->reservation_id === $reservation_id
                    && (string) $item->transaction_type === GFCB_Wallet::TYPE_ORDER_REFUND
                    && (string) $item->direction === 'credit'
                    && (string) $item->fund_type === GFCB_Wallet::FUND_WITHDRAWABLE
                    && (string) $item->status === GFCB_Wallet::STATUS_COMPLETED
                    && round( (float) $item->amount, 2 ) === $cash_refund;
            };

            if ( $bank ) {
                $existing = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT *
                         FROM ' . GFCB_DB::wallet_transactions_table() . '
                         WHERE idempotency_key = %s
                         FOR UPDATE',
                        $key
                    )
                );

                if ( $wpdb->last_error !== '' ) {
                    throw new RuntimeException(
                        'late_payment_refund_read_failed'
                    );
                }

                if ( $existing ) {
                    if (
                        ! $is_expected_refund( $existing )
                        || (string) $row->status !== GFCB_Order_Status::CANCELLED
                        || ! empty( $row->paid_at )
                        || round( (float) $row->refunded_amount, 2 ) < $cash_refund
                    ) {
                        throw new RuntimeException(
                            'late_payment_refund_conflict'
                        );
                    }

                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'order_late_payment_refunded',
                        'وجه این پرداخت قبلاً به کیف پول بازگردانده شده است.'
                    );
                }
            }

            $booking = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id
                     FROM ' . GFCB_DB::bookings_table() . '
                     WHERE entry_id = %d
                       AND status = %s
                     LIMIT 1
                     FOR UPDATE',
                    $reservation_id,
                    'confirmed'
                )
            );

            if ( $wpdb->last_error !== '' || $booking ) {
                throw new RuntimeException(
                    'late_payment_inventory_conflict'
                );
            }

            $reason = $bank
                ? 'پرداخت خارج از مهلت یا پس از بسته‌شدن سفارش دریافت شد و به کیف پول بازگشت.'
                : 'سفارش پیش از نهایی‌سازی بسته شد و رسید داخلی بدون برداشت نهایی باطل شد.';

            $reason .= ' شناسه رسید: ' . $transaction_id;

            $released = self::release_holds(
                $row,
                $reason
            );

            if ( is_wp_error( $released ) ) {
                $failure = $released;

                throw new RuntimeException(
                    'late_payment_hold_release_failed'
                );
            }

            if ( $bank ) {
                $credit = GFCB_Wallet::credit_in_transaction(
                    (int) $row->user_id,
                    $cash_refund,
                    GFCB_Wallet::FUND_WITHDRAWABLE,
                    GFCB_Wallet::TYPE_ORDER_REFUND,
                    [
                        'reservation_id' => $reservation_id,
                        'idempotency_key' => $key,
                        'description' => $reason,
                    ]
                );

                if ( is_wp_error( $credit ) ) {
                    $failure = $credit;

                    throw new RuntimeException(
                        'late_payment_wallet_credit_failed'
                    );
                }

                if ( ! $is_expected_refund( $credit ) ) {
                    throw new RuntimeException(
                        'late_payment_wallet_result_invalid'
                    );
                }
            } else {
                $voided = $wpdb->update(
                    GFCB_DB::transactions_table(),
                    [
                        'status' => 'cancelled',
                        'error_code' => 'order_payment_window_closed',
                        'error_message' => $reason,
                    ],
                    [
                        'id' => $transaction_id,
                        'status' => 'verified',
                    ]
                );

                if ( $voided !== 1 ) {
                    throw new RuntimeException(
                        'late_internal_receipt_void_failed'
                    );
                }
            }

            $now = current_time( 'mysql' );

            $updated = $wpdb->update(
                GFCB_DB::reservations_table(),
                [
                    'status' => GFCB_Order_Status::CANCELLED,
                    'decision_note' => trim(
                        (string) $row->decision_note . "\n" . $reason
                    ),
                    'decided_at' => $row->decided_at ?: $now,
                    'decided_by' => (int) $row->decided_by,
                    'refunded_amount' => round(
                        (float) $row->refunded_amount + $cash_refund,
                        2
                    ),
                    'refunded_at' => $cash_refund > 0
                        ? $now
                        : $row->refunded_at,
                    'updated_at' => $now,
                ],
                [
                    'id' => $reservation_id,
                    'status' => (string) $row->status,
                ]
            );

            if (
                $updated === false
                || false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'late_payment_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            GFCB_Logger::error(
                'payment',
                'تعیین تکلیف پرداخت خارج از مهلت کامل نشد.',
                [
                    'reservation_id' => $reservation_id,
                    'transaction_id' => $transaction_id,
                    'error' => $exception->getMessage(),
                ]
            );

            return $failure ?? new WP_Error(
                'order_late_payment_failed',
                'تعیین تکلیف پرداخت کامل نشد؛ رسید برای بررسی و تلاش مجدد حفظ شده است.'
            );
        }

        GFCB_Coupons::flush_all_cache();

        try {
            do_action(
                $bank
                    ? 'gfcb_order_late_payment_refunded'
                    : 'gfcb_order_cancelled',
                $reservation_id,
                $reason,
                $cash_refund
            );
        } catch ( Throwable $exception ) {
            GFCB_Logger::warning(
                'notification',
                'عملیات مالی انجام شد، اما اطلاع‌رسانی آن کامل نشد.',
                [
                    'reservation_id' => $reservation_id,
                    'transaction_id' => $transaction_id,
                    'error' => $exception->getMessage(),
                ]
            );
        }

        return new WP_Error(
            $bank
                ? 'order_late_payment_refunded'
                : 'order_payment_window_closed',
            $bank
                ? 'وجه دریافتی به کیف پول بازگردانده شد؛ سفارش دوباره فعال نمی‌شود.'
                : 'مهلت پرداخت پایان یافته و سفارش لغو شده است.'
        );
    }

    /**
     * حالت تأیید تقویم: auto یا manual.
     */
    public static function approval_mode( int $calendar_id ): string {
        $extra = GFCB_DB::get_extra_settings( $calendar_id );

        return GFCB_Order_Status::sanitize_mode(
            (string) ( $extra['approval_mode'] ?? '' )
        );
    }

    /**
     * ثبت پرداخت موفق.
     *
     * کیف پول Commit می‌شود، موجودی قطعی ثبت می‌شود و سفارش به
     * confirmed (تأیید خودکار) یا awaiting_review (تأیید دستی) می‌رود.
     * اگر ظرفیت پس از پرداخت از دست رفته باشد، سفارش لغو و کل مبلغ به
     * کیف پول برگردانده می‌شود و خطای order_capacity_lost برمی‌گردد.
     *
     * @return true|WP_Error
     */
    public static function pay_verified(
        int $reservation_id,
        int $transaction_id
    ) {
        global $wpdb;

        if (
            $reservation_id <= 0
            || $transaction_id <= 0
        ) {
            return new WP_Error(
                'order_payment_ids_invalid',
                'شناسه سفارش یا تراکنش معتبر نیست.'
            );
        }

        $late_result = self::refund_late_payment_if_required(
            $reservation_id,
            $transaction_id
        );

        if ( $late_result !== null ) {
            return $late_result;
        }

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'order_payment_begin_failed',
                'شروع نهایی‌سازی پرداخت ناموفق بود.'
            );
        }

        $failure = null;
        $capacity_lost = false;
        $reason = 'ظرفیت انتخابی پس از پرداخت در دسترس نبود.';

        try {
            $table = GFCB_DB::reservations_table();

            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE id = %d
                     FOR UPDATE",
                    $reservation_id
                )
            );

            $transaction = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::transactions_table() . '
                     WHERE id = %d
                       AND reservation_id = %d
                       AND status = %s
                     FOR UPDATE',
                    $transaction_id,
                    $reservation_id,
                    'verified'
                )
            );

            if (
                ! $row
                || ! $transaction
                || (int) $row->user_id <= 0
                || (string) $row->currency !== GFCB_Wallet::CURRENCY_IRT
                || (string) $transaction->currency !== (string) $row->currency
            ) {
                throw new RuntimeException(
                    'order_payment_receipt_invalid'
                );
            }

            $from = (string) $row->status;

            if ( GFCB_Order_Status::holds_inventory( $from ) ) {
                $wpdb->query( 'ROLLBACK' );

                return true;
            }

            if ( ! GFCB_Order_Status::is_payable( $from ) ) {
                throw new RuntimeException(
                    'order_payment_status_invalid'
                );
            }

            foreach (
                [
                    'amount',
                    'wallet_paid_total',
                    'gateway_payable_total',
                    'credit_discount_total',
                ]
                as $field
            ) {
                $value = (float) $row->$field;

                if (
                    ! is_finite( $value )
                    || $value < 0
                ) {
                    throw new RuntimeException(
                        'order_payment_amount_invalid'
                    );
                }
            }

            $amount = round(
                (float) $row->amount,
                2
            );

            $wallet_amount = round(
                (float) $row->wallet_paid_total,
                2
            );

            $gateway_amount = round(
                (float) $row->gateway_payable_total,
                2
            );

            if (
                $amount !== round(
                    $wallet_amount + $gateway_amount,
                    2
                )
            ) {
                throw new RuntimeException(
                    'order_payment_split_mismatch'
                );
            }

            $gateway = (string) $transaction->gateway;
            $expected_receipt = $gateway_amount;

            if ( $gateway === 'wallet' ) {
                if (
                    $gateway_amount != 0.0
                    || $wallet_amount <= 0
                ) {
                    throw new RuntimeException(
                        'order_wallet_receipt_invalid'
                    );
                }

                $expected_receipt = $amount;
            } elseif ( $gateway === 'credit' ) {
                if (
                    $amount != 0.0
                    || round(
                        (float) $row->credit_discount_total,
                        2
                    ) <= 0
                ) {
                    throw new RuntimeException(
                        'order_credit_receipt_invalid'
                    );
                }
            } elseif ( $gateway === 'coupon' ) {
                if (
                    $amount != 0.0
                    || $wallet_amount != 0.0
                    || $gateway_amount != 0.0
                    || round(
                        (float) $row->credit_discount_total,
                        2
                    ) !== 0.0
                    || (string) $transaction->ref_id
                        !== 'COUPON-' . $reservation_id
                ) {
                    throw new RuntimeException(
                        'order_coupon_receipt_invalid'
                    );
                }

                $proof = GFCB_Credit_Checkout::validate_coupon_coverage(
                    $row,
                    true
                );

                if ( is_wp_error( $proof ) ) {
                    $failure = $proof;

                    throw new RuntimeException(
                        'order_coupon_coverage_invalid'
                    );
                }
            } elseif (
                ! isset(
                    GFCB_Payment_Controller::registry()[ $gateway ]
                )
                || $gateway_amount <= 0
            ) {
                throw new RuntimeException(
                    'order_gateway_receipt_invalid'
                );
            }
            if (
                ! is_finite( (float) $transaction->amount )
                || round(
                    (float) $transaction->amount,
                    2
                ) !== $expected_receipt
            ) {
                throw new RuntimeException(
                    'order_payment_receipt_amount_mismatch'
                );
            }

            $links = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT user_id, status, discount_amount
                     FROM ' . GFCB_DB::reservation_credits_table() . '
                     WHERE reservation_id = %d
                     ORDER BY id ASC
                     FOR UPDATE',
                    $reservation_id
                )
            );

            if (
                ! is_array( $links )
                || $wpdb->last_error !== ''
            ) {
                throw new RuntimeException(
                    'order_payment_credit_read_failed'
                );
            }

            if (
                $gateway === 'coupon'
                && ! empty( $links )
            ) {
                throw new RuntimeException(
                    'order_coupon_credit_conflict'
                );
            }

            $credit_total = 0.0;

            foreach ( $links as $link ) {
                if (
                    (int) $link->user_id !== (int) $row->user_id
                    || ! in_array(
                        (string) $link->status,
                        [
                            GFCB_User_Credits::LINK_HELD,
                            GFCB_User_Credits::LINK_COMMITTED,
                        ],
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'order_payment_credit_link_invalid'
                    );
                }

                $credit_total += (float) $link->discount_amount;
            }

            if (
                round( $credit_total, 2 )
                !== round(
                    (float) $row->credit_discount_total,
                    2
                )
            ) {
                throw new RuntimeException(
                    'order_payment_credit_total_mismatch'
                );
            }

            $inventory_error = null;

            $confirmed = GFCB_Inventory::confirm_booking_by_reservation(
                $reservation_id,
                (string) $transaction->ref_id,
                false,
                $inventory_error
            );

            if ( ! $confirmed ) {
                if (
                    ! in_array(
                        $inventory_error,
                        [
                            'booking_capacity_unavailable',
                            'booking_addon_capacity_unavailable',
                        ],
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'order_inventory_finalization_failed'
                    );
                }

                $capacity_lost = true;
            }

            $result = self::settle_wallet_hold(
                $row,
                true,
                false
            );

            if ( is_wp_error( $result ) ) {
                $failure = $result;

                throw new RuntimeException(
                    'order_wallet_finalization_failed'
                );
            }

            if ( $capacity_lost ) {
                $result = self::close(
                    $reservation_id,
                    GFCB_Order_Status::CANCELLED,
                    0,
                    $reason,
                    100.0,
                    [
                        GFCB_Order_Status::PENDING,
                        GFCB_Order_Status::FAILED,
                    ],
                    true,
                    false
                );

                if ( is_wp_error( $result ) ) {
                    $failure = $result;

                    throw new RuntimeException(
                        'order_capacity_refund_failed'
                    );
                }
            } else {
                $result = self::settle_credits(
                    $reservation_id,
                    true,
                    'ثبت پرداخت و موجودی سفارش',
                    false
                );

                if ( is_wp_error( $result ) ) {
                    $failure = $result;

                    throw new RuntimeException(
                        'order_credit_finalization_failed'
                    );
                }

                $manual = (string) $row->approval_mode
                    === GFCB_Order_Status::MODE_MANUAL;

                $now = current_time( 'mysql' );

                $updated = $wpdb->update(
                    $table,
                    [
                        'status' => $manual
                            ? GFCB_Order_Status::AWAITING_REVIEW
                            : GFCB_Order_Status::CONFIRMED,
                        'paid_at' => $now,
                        'decided_at' => $manual ? null : $now,
                        'updated_at' => $now,
                    ],
                    [
                        'id' => $reservation_id,
                        'status' => $from,
                    ]
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'order_payment_status_update_failed'
                    );
                }
            }

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException(
                    'order_payment_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            GFCB_Logger::error(
                'payment',
                'نهایی‌سازی سفارش پرداخت‌شده ناموفق بود.',
                [
                    'reservation_id' => $reservation_id,
                    'transaction_id' => $transaction_id,
                    'error' => $exception->getMessage(),
                ]
            );

            return $failure ?? new WP_Error(
                'order_payment_finalize_failed',
                'نهایی‌سازی سفارش تکمیل نشد؛ نتیجه پرداخت نیاز به پیگیری دارد.'
            );
        }

        GFCB_Coupons::flush_all_cache();

        if ( $capacity_lost ) {
            do_action(
                'gfcb_order_cancelled',
                $reservation_id,
                $reason,
                $amount
            );

            return new WP_Error(
                'order_capacity_lost',
                'ظرفیت انتخابی در دسترس نبود؛ مبلغ پرداختی به کیف پول بازگردانده شد.'
            );
        }

        if ( $manual ) {
            do_action(
                'gfcb_order_awaiting_review',
                $reservation_id
            );
        } else {
            do_action(
                'gfcb_order_confirmed',
                $reservation_id,
                false
            );
        }

        return true;
    }

    /**
     * شکست قطعی پرداخت تا پایان مهلت، قابل تلاش مجدد است.
     * انصراف یا پایان مهلت، سفارش را از مسیر مرکزی می‌بندد.
     *
     * @return true|WP_Error
     */
    public static function fail_payment(
        int $reservation_id,
        bool $cancelled_by_user = false,
        string $message = ''
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'order_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        $status = (string) $reservation->status;

        if (
            in_array(
                $status,
                [
                    GFCB_Order_Status::CANCELLED,
                    GFCB_Order_Status::EXPIRED,
                    GFCB_Order_Status::REJECTED,
                ],
                true
            )
        ) {
            return true;
        }

        if ( ! GFCB_Order_Status::is_payable( $status ) ) {
            return new WP_Error(
                'order_payment_failure_status_conflict',
                'وضعیت این سفارش با ثبت پرداخت ناموفق سازگار نیست.'
            );
        }

        $message = sanitize_textarea_field(
            $message
        );

        if (
            $cancelled_by_user
            || self::payment_deadline_passed( $reservation )
        ) {
            if ( $message === '' ) {
                $message = $cancelled_by_user
                    ? 'کاربر از پرداخت انصراف داد و سفارش لغو شد.'
                    : 'مهلت ۱۵ دقیقه‌ای پرداخت پایان یافت و سفارش لغو شد.';
            }

            return self::close_unpaid(
                $reservation_id,
                GFCB_Order_Status::CANCELLED,
                0,
                $message
            );
        }

        if ( $status === GFCB_Order_Status::FAILED ) {
            return true;
        }

        global $wpdb;

        $verified = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id
                 FROM ' . GFCB_DB::transactions_table() . '
                 WHERE reservation_id = %d
                   AND status = %s
                 LIMIT 1',
                $reservation_id,
                'verified'
            )
        );

        if ( $wpdb->last_error !== '' ) {
            return new WP_Error(
                'order_payment_receipt_check_failed',
                'بررسی رسید پرداخت کامل نشد.'
            );
        }

        if ( $verified !== null ) {
            return new WP_Error(
                'order_verified_payment_requires_reconciliation',
                'سفارش رسید تأییدشده دارد و ابتدا باید نتیجه آن تعیین تکلیف شود.'
            );
        }

        if ( $message === '' ) {
            $message = 'پرداخت ناموفق بود؛ تلاش مجدد فقط تا پایان مهلت اولیه سفارش مجاز است.';
        }

        $result = self::transition(
            $reservation_id,
            [ GFCB_Order_Status::PENDING ],
            GFCB_Order_Status::FAILED,
            [
                'decision_note' => $message,
            ]
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        do_action(
            'gfcb_order_failed',
            $reservation_id,
            false
        );

        return true;
    }

    /**
     * بازگرداندن سفارش ناموفق به وضعیت منتظر پرداخت.
     *
     * @return true|WP_Error
     */
    public static function restart_payment( int $reservation_id ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'order_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if ( ! self::can_retry_payment( $reservation ) ) {
            return new WP_Error(
                'order_retry_not_allowed',
                'پرداخت مجدد فقط برای سفارش پرداخت‌ناموفق، پیش از پایان مهلت و بدون رسید موفق مجاز است.'
            );
        }

        return self::transition(
            $reservation_id,
            [ GFCB_Order_Status::FAILED ],
            GFCB_Order_Status::PENDING,
            []
        );
    }

    /**
     * انقضای سفارش پرداخت‌نشده و آزادسازی Holdهای مالی آن.
     *
     * @return true|WP_Error
     */
    public static function expire(
        int $reservation_id,
        string $reason = ''
    ) {
        $reason = sanitize_textarea_field( $reason );

        if ( $reason === '' ) {
            $reason = 'مهلت پرداخت سفارش به پایان رسید.';
        }

        return self::close_unpaid(
            $reservation_id,
            GFCB_Order_Status::CANCELLED,
            0,
            $reason
        );
    }

    /**
     * بستن سفارش پرداخت‌نشده همراه با آزادسازی Holdها.
     *
     * این متد مالک تراکنش است.
     * تمام تغییرهای این عملیات پیش از Commit انجام می‌شوند.
     *
     * @return true|WP_Error
     */
    private static function close_unpaid(
        int $reservation_id,
        string $target,
        int $actor_id,
        string $reason
    ) {
        global $wpdb;

        if (
            $reservation_id <= 0
            || ! in_array(
                $target,
                [
                    GFCB_Order_Status::CANCELLED,
                    GFCB_Order_Status::EXPIRED,
                ],
                true
            )
        ) {
            return new WP_Error(
                'order_unpaid_close_invalid',
                'اطلاعات بستن سفارش معتبر نیست.'
            );
        }

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'order_unpaid_begin_failed',
                'شروع عملیات سفارش ناموفق بود.'
            );
        }

        $failure = null;
        $reason = sanitize_textarea_field( $reason );

        try {
            $table = GFCB_DB::reservations_table();

            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE id = %d
                     FOR UPDATE",
                    $reservation_id
                )
            );

            if ( ! $row ) {
                throw new RuntimeException(
                    'unpaid_order_missing'
                );
            }

            $from = (string) $row->status;

            if ( $from === $target ) {
                $wpdb->query( 'ROLLBACK' );

                return true;
            }

            if (
                ! GFCB_Order_Status::is_payable( $from )
                || ! empty( $row->paid_at )
                || (float) $row->refunded_amount > 0
            ) {
                throw new RuntimeException(
                    'unpaid_order_status_invalid'
                );
            }

            $verified = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id
                     FROM ' . GFCB_DB::transactions_table() . '
                     WHERE reservation_id = %d
                       AND status = %s
                     LIMIT 1
                     FOR UPDATE',
                    $reservation_id,
                    'verified'
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException(
                    'unpaid_payment_check_failed'
                );
            }

            if ( $verified ) {
                $failure = new WP_Error(
                    'order_verified_payment_requires_reconciliation',
                    'این سفارش پرداخت تأییدشده دارد؛ ابتدا باید نتیجه پرداخت آن تعیین تکلیف شود.'
                );

                throw new RuntimeException(
                    'unpaid_order_has_verified_payment'
                );
            }

            $booking = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id
                     FROM ' . GFCB_DB::bookings_table() . '
                     WHERE entry_id = %d
                       AND status = %s
                     LIMIT 1
                     FOR UPDATE',
                    $reservation_id,
                    'confirmed'
                )
            );

            if (
                $wpdb->last_error !== ''
                || $booking
            ) {
                throw new RuntimeException(
                    'unpaid_order_inventory_conflict'
                );
            }

            $committed_credit = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id
                     FROM ' . GFCB_DB::reservation_credits_table() . '
                     WHERE reservation_id = %d
                       AND status IN (%s, %s, %s)
                     LIMIT 1
                     FOR UPDATE',
                    $reservation_id,
                    GFCB_User_Credits::LINK_COMMITTED,
                    GFCB_User_Credits::LINK_PARTIAL_REFUND,
                    GFCB_User_Credits::LINK_REFUNDED
                )
            );

            if (
                $wpdb->last_error !== ''
                || $committed_credit
            ) {
                throw new RuntimeException(
                    'unpaid_order_credit_conflict'
                );
            }

            $result = self::release_holds(
                $row,
                $reason
            );

            if ( is_wp_error( $result ) ) {
                $failure = $result;

                throw new RuntimeException(
                    'unpaid_order_release_failed'
                );
            }

            $now = current_time( 'mysql' );

            $updated = $wpdb->update(
                $table,
                [
                    'status' => $target,
                    'decision_note' => $reason,
                    'decided_at' => $now,
                    'decided_by' => absint( $actor_id ),
                    'updated_at' => $now,
                ],
                [
                    'id' => $reservation_id,
                    'status' => $from,
                ]
            );

            if (
                $updated !== 1
                || false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'unpaid_order_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            GFCB_Logger::error(
                'order',
                'بستن سفارش پرداخت‌نشده ناموفق بود.',
                [
                    'reservation_id' => $reservation_id,
                    'error' => $exception->getMessage(),
                ]
            );

            return $failure ?? new WP_Error(
                'order_unpaid_close_failed',
                'لغو یا انقضای سفارش کامل نشد؛ صفحه را تازه کنید.'
            );
        }

        GFCB_Coupons::flush_all_cache();

        if ( $target === GFCB_Order_Status::EXPIRED ) {
            do_action(
                'gfcb_order_expired',
                $reservation_id
            );
        } else {
            do_action(
                'gfcb_order_cancelled',
                $reservation_id,
                $reason,
                0.0
            );
        }

        return true;
    }

    /**
     * تأیید سفارش در انتظار بررسی.
     *
     * @return true|WP_Error
     */
    public static function approve(
        int $reservation_id,
        int $admin_id,
        string $note = ''
    ) {
        if (
            $admin_id <= 0
            || $admin_id !== get_current_user_id()
            || ! current_user_can( 'manage_options' )
        ) {
            return new WP_Error(
                'order_approval_forbidden',
                'اجازه تأیید این سفارش را ندارید.'
            );
        }

        $reservation = GFCB_Reservation::get( $reservation_id );

        if ( ! $reservation ) {
            return new WP_Error(
                'order_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if (
            GFCB_Order_Status::CONFIRMED
            === (string) $reservation->status
        ) {
            return true;
        }

        $result = self::transition(
            $reservation_id,
            [ GFCB_Order_Status::AWAITING_REVIEW ],
            GFCB_Order_Status::CONFIRMED,
            [
                'decision_note' => sanitize_textarea_field( $note ),
                'decided_at'    => current_time( 'mysql' ),
                'decided_by'    => $admin_id,
            ]
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        do_action(
            'gfcb_order_confirmed',
            $reservation_id,
            true
        );

        return true;
    }

    /**
     * رد سفارش در انتظار بررسی.
     *
     * موجودی آزاد و کل مبلغ پرداختی به کیف پول برگردانده می‌شود.
     *
     * @return true|WP_Error
     */
    public static function reject(
        int $reservation_id,
        int $admin_id,
        string $reason = ''
    ) {
        $reservation = GFCB_Reservation::get( $reservation_id );

        if ( ! $reservation ) {
            return new WP_Error(
                'order_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if (
            GFCB_Order_Status::REJECTED
            === (string) $reservation->status
        ) {
            return true;
        }

        return self::close(
            $reservation_id,
            GFCB_Order_Status::REJECTED,
            $admin_id,
            $reason,
            100.0,
            [ GFCB_Order_Status::AWAITING_REVIEW ]
        );
    }

    /**
     * لغو سفارش.
     *
     * سفارش پرداخت‌شده به نسبت $refund_percent به کیف پول برمی‌گردد.
     * سفارش پرداخت‌نشده فقط لغو و Holdهای آن آزاد می‌شود.
     *
     * @return true|WP_Error
     */
    public static function cancel(
        int $reservation_id,
        int $actor_id,
        string $reason = '',
        float $refund_percent = 100.0,
        array $policy_context = []
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'order_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        $status = (string) $reservation->status;

        if ( GFCB_Order_Status::CANCELLED === $status ) {
            return true;
        }

        if ( GFCB_Order_Status::holds_inventory( $status ) ) {
            return self::close(
                $reservation_id,
                GFCB_Order_Status::CANCELLED,
                $actor_id,
                $reason,
                $refund_percent,
                [
                    GFCB_Order_Status::AWAITING_REVIEW,
                    GFCB_Order_Status::CONFIRMED,
                ],
                false,
                true,
                $policy_context
            );
        }

        return self::close_unpaid(
            $reservation_id,
            GFCB_Order_Status::CANCELLED,
            $actor_id,
            $reason
        );
    }

    /**
     * بستن سفارش پرداخت‌شده در تراکنش واحد این عملیات.
     *
     * آزادسازی موجودی، بازگشت اعتبار، واریز کیف پول و ثبت وضعیت
     * همگی پیش از Commit انجام می‌شوند.
     *
     * force_paid فقط برای شکست ظرفیت پس از پرداخت است؛
     * در این حالت، مقصد cancelled و درصد بازپرداخت 100 است.
     *
     * @return true|WP_Error
     */
    private static function close(
        int $reservation_id,
        string $target,
        int $actor_id,
        string $reason,
        float $refund_percent,
        array $allowed_from,
        bool $force_paid = false,
        bool $manage_transaction = true,
        array $policy_context = []
    ) {
        global $wpdb;

        if (
            $reservation_id <= 0
            || ! in_array(
                $target,
                [
                    GFCB_Order_Status::REJECTED,
                    GFCB_Order_Status::CANCELLED,
                ],
                true
            )
            || ! is_finite( $refund_percent )
            || $refund_percent < 0
            || $refund_percent > 100
        ) {
            return new WP_Error(
                'order_close_invalid',
                'اطلاعات رد یا لغو سفارش معتبر نیست.'
            );
        }

        if (
            $manage_transaction
            && false === $wpdb->query( 'START TRANSACTION' )
        ) {
            return new WP_Error(
                'order_transaction_failed',
                'شروع عملیات سفارش ناموفق بود.'
            );
        }

        $failure = null;
        $reason = sanitize_textarea_field( $reason );
        $refund_percent = round( $refund_percent, 2 );

        try {
            $table = GFCB_DB::reservations_table();

            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE id = %d
                     FOR UPDATE",
                    $reservation_id
                )
            );

            if ( ! $row ) {
                throw new RuntimeException(
                    'order_close_reservation_missing'
                );
            }

            $from = (string) $row->status;

            if ( $from === $target ) {
                if ( $manage_transaction ) {
                    $wpdb->query( 'ROLLBACK' );
                }

                return true;
            }

            $had_inventory = GFCB_Order_Status::holds_inventory(
                $from
            );

            if (
                ! in_array( $from, $allowed_from, true )
                || ( ! $had_inventory && ! $force_paid )
                || (
                    $force_paid
                    && (
                        $target !== GFCB_Order_Status::CANCELLED
                        || $refund_percent != 100.0
                    )
                )
            ) {
                throw new RuntimeException(
                    'order_close_status_conflict'
                );
            }

            if (
                (int) $row->user_id <= 0
                || (string) $row->currency !== GFCB_Wallet::CURRENCY_IRT
                || ! is_finite( (float) $row->amount )
                || (float) $row->amount < 0
            ) {
                throw new RuntimeException(
                    'order_close_financial_data_invalid'
                );
            }

            if ( $policy_context !== [] ) {
                $expected_snapshot = $policy_context[
                    'reservation_snapshot'
                ] ?? null;

                $expected_settings = $policy_context[
                    'settings'
                ] ?? null;

                $actual_snapshot = GFCB_Refund_Policy::reservation_snapshot(
                    $row
                );

                if (
                    ! is_string( $expected_snapshot )
                    || $expected_snapshot === ''
                    || $actual_snapshot === ''
                    || ! is_array( $expected_settings )
                    || ! hash_equals(
                        $expected_snapshot,
                        $actual_snapshot
                    )
                ) {
                    $failure = new WP_Error(
                        'order_refund_snapshot_changed',
                        'سفارش پس از پیش‌نمایش لغو تغییر کرده است؛ صفحه را تازه و پیش‌نمایش را دوباره بررسی کنید.'
                    );

                    throw new RuntimeException(
                        'order_refund_snapshot_changed'
                    );
                }

                if (
                    array_key_exists(
                        'ticket_id',
                        $policy_context
                    )
                ) {
                    $ticket_id = $policy_context['ticket_id'];

                    $ticket_version = $policy_context[
                        'ticket_version'
                    ] ?? 0;

                    if (
                        ! is_int( $ticket_id )
                        || ! is_int( $ticket_version )
                        || $ticket_id <= 0
                        || $ticket_version <= 0
                    ) {
                        $failure = new WP_Error(
                            'order_refund_ticket_invalid',
                            'شناسه یا نسخه تیکت لغو معتبر نیست.'
                        );

                        throw new RuntimeException(
                            'order_refund_ticket_invalid'
                        );
                    }

                    $ticket_row = $wpdb->get_row(
                        $wpdb->prepare(
                            'SELECT *
                             FROM ' . GFCB_DB::tickets_table() . '
                             WHERE id = %d
                             FOR UPDATE',
                            $ticket_id
                        )
                    );

                    if (
                        ! $ticket_row
                        || $wpdb->last_error !== ''
                        || (int) $ticket_row->row_version
                            !== $ticket_version
                        || (string) $ticket_row->status
                            === GFCB_Tickets::STATUS_CLOSED
                    ) {
                        $failure = new WP_Error(
                            'order_refund_ticket_changed',
                            'تیکت پس از پیش‌نمایش تغییر کرده یا بسته شده است؛ صفحه را تازه کنید.'
                        );

                        throw new RuntimeException(
                            'order_refund_ticket_changed'
                        );
                    }

                    $frozen_quote = GFCB_Refund_Policy::ticket_quote(
                        $ticket_row,
                        $row
                    );

                    if ( is_wp_error( $frozen_quote ) ) {
                        $failure = $frozen_quote;

                        throw new RuntimeException(
                            'order_refund_ticket_quote_invalid'
                        );
                    }

                    $policy = $frozen_quote['policy'];
                } else {
                    $calendar_row = $wpdb->get_row(
                        $wpdb->prepare(
                            'SELECT type, extra_settings
                             FROM '
                                . GFCB_DB::calendars_table()
                                . '
                             WHERE id = %d
                             FOR UPDATE',
                            (int) $row->calendar_id
                        )
                    );

                    $raw_settings = $calendar_row
                        ? (string) (
                            $calendar_row->extra_settings
                            ?? ''
                        )
                        : '';

                    $settings = $raw_settings === ''
                        ? []
                        : json_decode(
                            $raw_settings,
                            true
                        );

                    $policy_row = clone $row;

                    if (
                        ! is_array(
                            $policy_row->items ?? null
                        )
                    ) {
                        $raw_items = (string) (
                            $policy_row->items ?? ''
                        );

                        $policy_row->items = $raw_items === ''
                            ? []
                            : json_decode(
                                $raw_items,
                                true
                            );
                    }

                    $policy = (
                        $calendar_row
                        && is_array( $settings )
                        && is_array( $policy_row->items )
                    )
                        ? GFCB_Refund_Policy::evaluate(
                            $policy_row,
                            $settings,
                            time(),
                            (string) $calendar_row->type
                        )
                        : [
                            'valid' => false,
                        ];
                }

                if (
                    empty( $policy['valid'] )
                    || (
                        $policy['settings'] ?? null
                    ) !== $expected_settings
                    || round(
                        (float) $policy['percent'],
                        2
                    ) !== $refund_percent
                ) {
                    $failure = new WP_Error(
                        'order_refund_policy_changed',
                        'سیاست یا مهلت بازپرداخت تغییر کرده است؛ پیش‌نمایش لغو را دوباره بررسی کنید.'
                    );

                    throw new RuntimeException(
                        'order_refund_policy_changed'
                    );
                }

                $refund_percent = (float) $policy['percent'];
            }

            $receipt = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id
                     FROM ' . GFCB_DB::transactions_table() . '
                     WHERE reservation_id = %d
                       AND status = %s
                       AND currency = %s
                     LIMIT 1
                     FOR UPDATE',
                    $reservation_id,
                    'verified',
                    (string) $row->currency
                )
            );

            if ( ! $receipt ) {
                throw new RuntimeException(
                    'order_close_verified_payment_missing'
                );
            }

            /*
             * سهم کیف پول باید قبلاً مصرف شده باشد.
             * Hold مصرف‌نشده نباید مبنای واریز بازپرداخت قرار بگیرد.
             */
            if ( (float) $row->wallet_paid_total > 0 ) {
                $hold = GFCB_Wallet::get_transaction(
                    (int) $row->wallet_hold_transaction_id
                );

                if (
                    ! $hold
                    || (string) $hold->transaction_type !== GFCB_Wallet::TYPE_ORDER_HOLD
                    || (string) $hold->status !== GFCB_Wallet::STATUS_COMPLETED
                    || (int) $hold->reservation_id !== $reservation_id
                    || (int) $hold->user_id !== (int) $row->user_id
                    || round( (float) $hold->amount, 2 ) !== round( (float) $row->wallet_paid_total, 2 )
                ) {
                    throw new RuntimeException(
                        'order_close_wallet_payment_invalid'
                    );
                }
            }

            if ( $had_inventory ) {
                $result = GFCB_Inventory::release_confirmed_resources_for_refund(
                    $reservation_id
                );

                if ( is_wp_error( $result ) ) {
                    $failure = $result;

                    throw new RuntimeException(
                        'order_close_inventory_failed'
                    );
                }
            } else {
                /*
                 * شکست ظرفیت پس از پرداخت:
                 * Hold اعتبار و کوپن هنوز ممکن است مصرف نشده باشند.
                 */
                $result = GFCB_User_Credits::release_for_reservation(
                    $reservation_id,
                    $reason,
                    false
                );

                if ( is_wp_error( $result ) ) {
                    $failure = $result;

                    throw new RuntimeException(
                        'order_close_credit_hold_failed'
                    );
                }

                if (
                    ! GFCB_Coupons::release_for_reservation(
                        $reservation_id,
                        false
                    )
                ) {
                    throw new RuntimeException(
                        'order_close_coupon_hold_failed'
                    );
                }
            }

            $result = GFCB_User_Credits::refund_for_reservation(
                $reservation_id,
                $refund_percent,
                $reason,
                false
            );

            if ( is_wp_error( $result ) ) {
                $failure = $result;

                throw new RuntimeException(
                    'order_close_credit_refund_failed'
                );
            }

            $refund_amount = round(
                (float) $row->amount * $refund_percent / 100,
                2
            );

            if ( $refund_amount > 0 ) {
                $result = GFCB_Wallet::refund_to_wallet_in_transaction(
                    (int) $row->user_id,
                    $reservation_id,
                    $refund_amount,
                    'order-refund-' . $reservation_id,
                    'بازگشت وجه سفارش به کیف پول'
                );

                if ( is_wp_error( $result ) ) {
                    $failure = $result;

                    throw new RuntimeException(
                        'order_close_wallet_refund_failed'
                    );
                }
            }

            $now = current_time( 'mysql' );

            $updated = $wpdb->update(
                $table,
                [
                    'status' => $target,
                    'decision_note' => $reason,
                    'decided_at' => $now,
                    'decided_by' => absint( $actor_id ),
                    'paid_at' => $row->paid_at ?: $now,
                    'refunded_amount' => $refund_amount,
                    'refunded_at' => $refund_amount > 0
                        ? $now
                        : null,
                    'updated_at' => $now,
                ],
                [
                    'id' => $reservation_id,
                    'status' => $from,
                ]
            );

            if (
                $updated !== 1
                || (
                    $manage_transaction
                    && false === $wpdb->query( 'COMMIT' )
                )
            ) {
                throw new RuntimeException(
                    'order_close_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            if ( $manage_transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }

            GFCB_Logger::error(
                'order',
                'رد یا لغو سفارش کامل نشد.',
                [
                    'reservation_id' => $reservation_id,
                    'error' => $exception->getMessage(),
                ]
            );

            return $failure ?? new WP_Error(
                'order_close_failed',
                'رد یا لغو سفارش کامل نشد؛ عملیات را دوباره بررسی کنید.'
            );
        }

        if ( ! $manage_transaction ) {
            return true;
        }

        GFCB_Coupons::flush_all_cache();

        do_action(
            $target === GFCB_Order_Status::REJECTED
                ? 'gfcb_order_rejected'
                : 'gfcb_order_cancelled',
            $reservation_id,
            $reason,
            $refund_amount
        );

        return true;
    
    }

    /**
     * تغییر اتمیک وضعیت از یکی از وضعیت‌های مبدأ.
     *
     * @return true|WP_Error
     */
    private static function transition(
        int $reservation_id,
        array $from,
        string $to,
        array $fields
    ) {
        global $wpdb;

        $fields['status']     = $to;
        $fields['updated_at'] = current_time( 'mysql' );

        foreach ( $from as $source ) {
            $rows = $wpdb->update(
                GFCB_DB::reservations_table(),
                $fields,
                [
                    'id'     => $reservation_id,
                    'status' => $source,
                ]
            );

            if ( false === $rows ) {
                return new WP_Error(
                    'order_update_failed',
                    'ثبت وضعیت جدید سفارش ناموفق بود.'
                );
            }

            if ( 1 === (int) $rows ) {
                return true;
            }
        }

        return new WP_Error(
            'order_status_conflict',
            'وضعیت سفارش تغییر کرده است. صفحه را تازه کنید.'
        );
    }



    /**
     * آزادسازی Holdهای کیف پول، اعتبار و کوپن.
     */
    private static function release_holds(
        object $reservation,
        string $reason
    ) {
        $wallet = self::settle_wallet_hold(
            $reservation,
            false,
            false
        );

        if ( is_wp_error( $wallet ) ) {
            return $wallet;
        }

        $credit = self::settle_credits(
            (int) $reservation->id,
            false,
            $reason,
            false
        );

        if ( is_wp_error( $credit ) ) {
            return $credit;
        }

        if (
            ! GFCB_Coupons::release_for_reservation(
                (int) $reservation->id,
                false
            )
        ) {
            return new WP_Error(
                'order_coupon_release_failed',
                'آزادسازی Hold کوپن سفارش ناموفق بود.'
            );
        }

        return true;
    }

    /**
     * Commit یا Release مبلغ رزروشده‌ی کیف پول. اگر Hold فعالی نباشد
     * هیچ کاری انجام نمی‌شود.
     */
    private static function settle_wallet_hold(
        object $reservation,
        bool $commit,
        bool $manage_transaction = true
    ) {
        $hold_id = (int) $reservation->wallet_hold_transaction_id;
        $wallet_amount = (float) $reservation->wallet_paid_total;

        if (
            ! is_finite( $wallet_amount )
            || $wallet_amount < 0
        ) {
            return new WP_Error(
                'order_wallet_amount_invalid',
                'مبلغ کیف پول سفارش معتبر نیست.'
            );
        }

        if ( $hold_id <= 0 ) {
            return ( ! $commit || $wallet_amount == 0.0 )
                ? true
                : new WP_Error(
                    'order_wallet_hold_required',
                    'Hold کیف پول برای مبلغ این سفارش وجود ندارد.'
                );
        }

        $hold = GFCB_Wallet::get_transaction( $hold_id );

        if (
            ! $hold
            || (string) $hold->transaction_type !== GFCB_Wallet::TYPE_ORDER_HOLD
            || (int) $hold->reservation_id !== (int) $reservation->id
            || (int) $hold->user_id !== (int) $reservation->user_id
            || round( (float) $hold->amount, 2 ) !== round( $wallet_amount, 2 )
            || $wallet_amount <= 0
        ) {
            return new WP_Error(
                'order_wallet_hold_mismatch',
                'Hold کیف پول با مالک، مبلغ یا شناسه سفارش مطابقت ندارد.'
            );
        }

        $status = (string) $hold->status;

        /*
         * مصرف دوباره‌ی Hold مصرف‌شده بی‌اثر است.
         * آزادسازی آن مجاز نیست و باید از مسیر بازپرداخت انجام شود.
         */
        if ( $status === GFCB_Wallet::STATUS_COMPLETED ) {
            return $commit
                ? true
                : new WP_Error(
                    'order_wallet_already_paid',
                    'مبلغ کیف پول این سفارش مصرف شده و با آزادسازی Hold قابل بازگشت نیست.'
                );
        }

        if (
            ! $commit
            && $status === GFCB_Wallet::STATUS_RELEASED
        ) {
            return true;
        }

        if ( $status !== GFCB_Wallet::STATUS_HELD ) {
            return new WP_Error(
                'order_wallet_hold_status_invalid',
                'وضعیت Hold کیف پول برای این عملیات معتبر نیست.'
            );
        }

        $key = (
            $commit
                ? 'wallet-order-commit-'
                : 'wallet-order-release-'
        ) . (int) $reservation->id;

        $result = $commit
            ? GFCB_Wallet::commit_order_hold(
                $hold_id,
                $key,
                '',
                $manage_transaction
            )
            : GFCB_Wallet::release_order_hold(
                $hold_id,
                $key,
                '',
                $manage_transaction
            );

        if ( is_wp_error( $result ) ) {
            self::log_error(
                'wallet',
                'تعیین تکلیف Hold کیف پول سفارش ناموفق بود.',
                (int) $reservation->id,
                $result
            );

            return $result;
        }

        if (
            ! is_object( $result )
            || (int) $result->related_transaction_id !== $hold_id
            || (int) $result->reservation_id !== (int) $reservation->id
            || (int) $result->user_id !== (int) $reservation->user_id
            || (string) $result->status !== GFCB_Wallet::STATUS_COMPLETED
            || (string) $result->transaction_type !== (
                $commit
                    ? GFCB_Wallet::TYPE_ORDER_PAYMENT
                    : GFCB_Wallet::TYPE_ORDER_RELEASE
            )
            || round( (float) $result->amount, 2 ) !== round( $wallet_amount, 2 )
        ) {
            return new WP_Error(
                'order_wallet_finish_result_invalid',
                'سند نهایی پرداخت یا آزادسازی کیف پول معتبر نیست.'
            );
        }

        return true;
    }

    /**
     * Commit یا Release اعتبار اختصاصی نگه‌داشته‌شده برای سفارش.
     */
    private static function settle_credits(
        int $reservation_id,
        bool $commit,
        string $reason,
        bool $manage_transaction = true
    ) {
        $result = $commit
            ? GFCB_User_Credits::commit_for_reservation(
                $reservation_id,
                $reason,
                $manage_transaction
            )
            : GFCB_User_Credits::release_for_reservation(
                $reservation_id,
                $reason,
                $manage_transaction
            );

        if ( is_wp_error( $result ) ) {
            self::log_error(
                'credit',
                'تعیین تکلیف اعتبار سفارش ناموفق بود.',
                $reservation_id,
                $result
            );

            return $result;
        }

        if ( $result !== true ) {
            return new WP_Error(
                'order_credit_result_invalid',
                'نتیجه تعیین تکلیف اعتبار سفارش معتبر نیست.'
            );
        }

        return true;
    }

    private static function log_error(
        string $channel,
        string $message,
        int $reservation_id,
        WP_Error $error
    ): void {
        GFCB_Logger::error(
            $channel,
            $message,
            [
                'reservation_id' => $reservation_id,
                'error_code'     => $error->get_error_code(),
                'error_message'  => $error->get_error_message(),
            ]
        );
    }
}