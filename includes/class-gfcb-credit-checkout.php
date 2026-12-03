<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * تکمیل سفارش‌هایی که مبلغ نهایی آن‌ها با اعتبار اختصاصی یا کوپن صفر شده است.
 */
class GFCB_Credit_Checkout {

    /**
     * @return true|WP_Error
     */
    public static function complete_free_reservation(
        int $reservation_id
    ) {
        global $wpdb;

        $reservation_id = absint( $reservation_id );

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'free_checkout_id',
                'شناسه رزرو معتبر نیست.'
            );
        }

        $lock_name = 'gfcb-free-' . md5(
            ( defined( 'DB_NAME' ) ? DB_NAME : '' )
                . '|'
                . GFCB_DB::reservations_table()
                . '|'
                . $reservation_id
        );

        $locked = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, %d)',
                $lock_name,
                3
            )
        );

        if ( (string) $locked !== '1' ) {
            return new WP_Error(
                'free_checkout_lock',
                'قفل نهایی‌سازی دریافت نشد؛ دوباره تلاش کنید.'
            );
        }

        try {
            $r = GFCB_Reservation::get( $reservation_id );

            if (
                ! $r
                || (int) $r->user_id <= 0
                || $r->currency !== GFCB_Wallet::CURRENCY_IRT
            ) {
                return new WP_Error(
                    'free_checkout_owner',
                    'رزرو رایگان معتبر و متعلق به حساب کاربری یافت نشد.'
                );
            }

            foreach (
                [ 'amount', 'wallet_paid_total', 'gateway_payable_total' ]
                as $field
            ) {
                $value = (float) $r->$field;

                if (
                    ! is_finite( $value )
                    || $value < 0
                    || round( $value, 2 ) !== 0.0
                ) {
                    return new WP_Error(
                        'free_checkout_amount',
                        'این سفارش مبلغ قابل پرداخت دارد.'
                    );
                }
            }

            if ( (int) $r->wallet_hold_transaction_id > 0 ) {
                return new WP_Error(
                    'free_checkout_wallet',
                    'سفارش رایگان نباید Hold مبلغ کیف پول داشته باشد.'
                );
            }

            $credit_total = (float) $r->credit_discount_total;

            if (
                ! is_finite( $credit_total )
                || $credit_total < 0
            ) {
                return new WP_Error(
                    'free_checkout_credit',
                    'مبلغ اعتبار سفارش معتبر نیست.'
                );
            }

            if ( round( $credit_total, 2 ) > 0 ) {
                $links = GFCB_User_Credits::links_for_reservation(
                    $reservation_id
                );

                $sum = 0.0;

                foreach ( $links as $link ) {
                    $discount = (float) $link->discount_amount;

                    if (
                        (int) $link->user_id !== (int) $r->user_id
                        || ! in_array(
                            $link->status,
                            [
                                GFCB_User_Credits::LINK_HELD,
                                GFCB_User_Credits::LINK_COMMITTED,
                            ],
                            true
                        )
                        || ! is_finite( $discount )
                        || $discount < 0
                    ) {
                        return new WP_Error(
                            'free_checkout_credit_link',
                            'ارتباط اعتبار با سفارش معتبر نیست.'
                        );
                    }

                    $sum += $discount;
                }

                if (
                    empty( $links )
                    || round( $sum, 2 ) !== round( $credit_total, 2 )
                ) {
                    return new WP_Error(
                        'free_checkout_credit_total',
                        'مجموع اعتبار معتبر با سفارش تطبیق ندارد.'
                    );
                }

                $gateway = 'credit';
            } else {
                $proof = self::validate_coupon_coverage( $r );

                if ( is_wp_error( $proof ) ) {
                    return $proof;
                }

                $gateway = 'coupon';
            }

            $reference = strtoupper( $gateway )
                . '-'
                . $reservation_id;

            $transaction = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::transactions_table() . '
                     WHERE reservation_id = %d
                       AND gateway = %s
                       AND ref_id = %s
                       AND status = %s
                     ORDER BY id DESC
                     LIMIT 1',
                    $reservation_id,
                    $gateway,
                    $reference,
                    'verified'
                )
            );

            if ( $wpdb->last_error !== '' ) {
                return new WP_Error(
                    'free_checkout_receipt_read',
                    'خواندن رسید داخلی ناموفق بود.'
                );
            }

            if ( ! $transaction ) {
                $now = current_time( 'mysql' );

                $inserted = $wpdb->insert(
                    GFCB_DB::transactions_table(),
                    [
                        'reservation_id' => $reservation_id,
                        'gateway' => $gateway,
                        'authority' => null,
                        'ref_id' => $reference,
                        'amount' => 0,
                        'currency' => (string) $r->currency,
                        'status' => 'verified',
                        'gateway_status' => $gateway . '_applied',
                        'created_at' => $now,
                        'verified_at' => $now,
                    ],
                    [
                        '%d', '%s', '%s', '%s', '%f',
                        '%s', '%s', '%s', '%s', '%s',
                    ]
                );

                if ( $inserted !== 1 ) {
                    return new WP_Error(
                        'free_checkout_receipt_insert',
                        'ثبت رسید داخلی ناموفق بود.'
                    );
                }

                $transaction_id = (int) $wpdb->insert_id;
            } else {
                $transaction_id = (int) $transaction->id;
            }

            return GFCB_Order::pay_verified(
                $reservation_id,
                $transaction_id
            );
        } finally {
            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock_name
                )
            );
        }
    }

    public static function validate_coupon_coverage(
        object $r,
        bool $for_update = false
    ) {
        global $wpdb;

        $data = is_array( $r->customer_data ?? null )
            ? $r->customer_data
            : json_decode(
                (string) ( $r->customer_data ?? '' ),
                true
            );

        $quote = is_array( $data )
            ? ( $data['_coupon_quote'] ?? null )
            : null;

        $id = (int) ( $r->id ?? 0 );
        $user_id = (int) ( $r->user_id ?? 0 );
        $coupon_id = (int) ( $r->coupon_id ?? 0 );

        if (
            $id <= 0
            || $user_id <= 0
            || $coupon_id <= 0
            || ! is_array( $quote )
            || (int) (
                $quote['coupon_id'] ?? 0
            ) !== $coupon_id
        ) {
            return new WP_Error(
                'free_coupon_snapshot',
                'Snapshot معتبر کوپن برای این سفارش وجود ندارد.'
            );
        }

        $discount = (float) (
            $quote['discount_amount'] ?? 0
        );

        $subtotal = (float) (
            $r->subtotal ?? 0
        );

        $total_discount = (float) (
            $r->discount_total ?? 0
        );

        if (
            ! is_finite( $discount )
            || ! is_finite( $subtotal )
            || ! is_finite( $total_discount )
            || $discount <= 0
            || $subtotal <= 0
            || round( $discount, 2 ) > round(
                min( $subtotal, $total_discount ),
                2
            )
        ) {
            return new WP_Error(
                'free_coupon_discount',
                'مبلغ تخفیف کوپن با سفارش تطبیق ندارد.'
            );
        }

        foreach (
            [
                (float) ( $r->addons_total ?? 0 ),
                (float) ( $r->tax_total ?? 0 ),
                (float) ( $data['_fields_total'] ?? 0 ),
            ]
            as $fee
        ) {
            if (
                ! is_finite( $fee )
                || $fee < 0
                || round( $fee, 2 ) !== 0.0
            ) {
                return new WP_Error(
                    'free_coupon_fees',
                    'هزینه افزودنی، فیلد یا مالیات با کوپن رزرو پوشش داده نمی‌شود.'
                );
            }
        }

        $sql = 'SELECT coupon_id, user_id, status
                FROM ' . GFCB_DB::coupon_usages_table() . '
                WHERE reservation_id = %d
                  AND coupon_id = %d
                  AND user_id = %d
                  AND status IN (%s, %s)
                LIMIT 1'
            . ( $for_update ? ' FOR UPDATE' : '' );

        $usage = $wpdb->get_row(
            $wpdb->prepare(
                $sql,
                $id,
                $coupon_id,
                $user_id,
                'held',
                'committed'
            )
        );

        if (
            ! $usage
            || $wpdb->last_error !== ''
        ) {
            return new WP_Error(
                'free_coupon_hold',
                'Hold یا مصرف معتبر کوپن برای این سفارش یافت نشد.'
            );
        }

        return true;
    }
}