<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Snapshot و Breakdown مالی سفارش.
 */
class GFCB_Order_Financials {

    public static function breakdown(
        object $reservation
    ): array {
        $customer_data = is_array(
            $reservation->customer_data ?? null
        )
            ? $reservation->customer_data
            : [];

        $subtotal = self::money(
            $reservation->subtotal ?? 0
        );

        $fields_total = self::money(
            $customer_data['_fields_total']
            ?? 0
        );

        $fields_tax_amount = self::money(
            $customer_data['_fields_tax_amount']
            ?? 0
        );

        $addons_total = self::money(
            $reservation->addons_total ?? 0
        );

        $discount_total = self::money(
            $reservation->discount_total ?? 0
        );

        $credit_discount = self::money(
            $reservation->credit_discount_total
            ?? 0
        );

        $standard_discount = self::money(
            max(
                0,
                $discount_total
                    - $credit_discount
            )
        );

        $tax_total = self::money(
            $reservation->tax_total ?? 0
        );

        $amount = self::money(
            $reservation->amount ?? 0
        );

        $wallet_paid = self::money(
            $reservation->wallet_paid_total
            ?? 0
        );

        $gateway_payable = isset(
            $reservation->gateway_payable_total
        )
            ? self::money(
                $reservation->gateway_payable_total
            )
            : self::money(
                max(
                    0,
                    $amount - $wallet_paid
                )
            );

        $refund_amount = self::money(
            $reservation->refunded_amount ?? 0
        );

        $coupon_code = '';

        $coupon_id = absint(
            $reservation->coupon_id ?? 0
        );

        if (
            $coupon_id > 0
            && class_exists( 'GFCB_Coupons' )
        ) {
            $coupon = GFCB_Coupons::get(
                $coupon_id
            );

            if ( $coupon ) {
                $coupon_code = (string) $coupon->code;
            }
        }

        $cost_rows = [
            [
                'key'    => 'subtotal',
                'label'  => 'مبلغ پایه رزرو',
                'amount' => $subtotal,
                'kind'   => 'charge',
            ],
        ];

        if ( $fields_total > 0 ) {
            $cost_rows[] = [
                'key'    => 'fields',
                'label'  => 'گزینه‌های سفارشی',
                'amount' => $fields_total,
                'kind'   => 'charge',
            ];
        }

        $addon_labels = [];
        foreach ( is_array( $reservation->addon_items ?? null ) ? $reservation->addon_items : [] as $item ) {
            if ( ! is_array( $item ) || ! array_key_exists( 'quantity_schema', $item ) ) {
                continue;
            }
            $quantity = class_exists( 'GFCB_Addons' )
                ? GFCB_Addons::snapshot_inventory_quantity( $item )
                : new WP_Error( 'addon_display_service', 'بررسی تعداد ممکن نیست.' );
            if ( is_wp_error( $quantity ) ) {
                $addon_labels[] = 'تعداد ثبت‌شده نیازمند بررسی است';
            } else {
                $name = is_string( $item['name'] ?? null ) ? $item['name'] : 'افزودنی #' . $item['id'];
                $addon_labels[] = $name . ': ' . number_format_i18n( $quantity );
            }
        }
        if ( $addons_total > 0 || $addon_labels !== [] ) {
            $cost_rows[] = [
                'key'    => 'addons',
                'label'  => 'افزودنی‌ها' . ( $addon_labels === [] ? '' : ' (تعداد انتخابی: ' . implode( '؛ ', $addon_labels ) . ')' ),
                'amount' => $addons_total,
                'kind'   => 'charge',
            ];
        }

        if ( $standard_discount > 0 ) {
            $discount_label = $coupon_code !== ''
                ? 'تخفیف‌های رزرو و کوپن (' . $coupon_code . ')'
                : 'تخفیف‌های رزرو';

            $cost_rows[] = [
                'key'    => 'discount',
                'label'  => $discount_label,
                'amount' => -1 * $standard_discount,
                'kind'   => 'discount',
            ];
        }

        if ( $credit_discount > 0 ) {
            $cost_rows[] = [
                'key'    => 'credit_discount',
                'label'  => 'اعتبار اختصاصی',
                'amount' => -1 * $credit_discount,
                'kind'   => 'credit',
            ];
        }

        if ( $tax_total > 0 ) {
            $cost_rows[] = [
                'key'    => 'tax',
                'label'  => 'مالیات',
                'amount' => $tax_total,
                'kind'   => 'tax',
            ];
        }

        $payment_rows = [];

        if ( $wallet_paid > 0 ) {
            $payment_rows[] = [
                'key'    => 'wallet',
                'label'  => 'پرداخت از کیف پول',
                'amount' => $wallet_paid,
                'kind'   => 'payment',
            ];
        }

        if ( $gateway_payable > 0 ) {
            $payment_rows[] = [
                'key'    => 'gateway',
                'label'  => 'پرداخت از درگاه',
                'amount' => $gateway_payable,
                'kind'   => 'payment',
            ];
        }

        $refund_row = null;

        if ( $refund_amount > 0 ) {
            $refund_row = [
                'key'    => 'refund',
                'label'  => 'بازگشت وجه به کیف پول',
                'amount' => $refund_amount,
                'kind'   => 'refund',
            ];
        }

        return [
            'subtotal'              => $subtotal,
            'fields_total'          => $fields_total,
            'fields_tax_amount'     => $fields_tax_amount,
            'addons_total'          => $addons_total,
            'discount_total'        => $discount_total,
            'standard_discount'     => $standard_discount,
            'credit_discount_total' => $credit_discount,
            'tax_total'             => $tax_total,
            'amount'                => $amount,
            'wallet_paid_total'     => $wallet_paid,
            'gateway_payable_total' => $gateway_payable,
            'refund_amount'         => $refund_amount,
            'coupon_code'           => $coupon_code,
            'currency'              => strtoupper(
                sanitize_text_field(
                    (string) (
                        $reservation->currency
                        ?? 'IRT'
                    )
                )
            ),
            'currency_label' => (
                (string) (
                    $reservation->currency
                    ?? 'IRT'
                )
            ) === 'IRR'
                ? 'ریال'
                : 'تومان',
            'cost_rows'    => $cost_rows,
            'payment_rows' => $payment_rows,
            'refund_row'   => $refund_row,
        ];
    }

    public static function text_summary(
        object $reservation
    ): string {
        $financial = self::breakdown(
            $reservation
        );

        $lines = [];

        foreach ( $financial['cost_rows'] as $row ) {
            $prefix = (float) $row['amount'] < 0
                ? '− '
                : '';

            $lines[] = (string) $row['label']
                . ': '
                . $prefix
                . number_format_i18n(
                    abs(
                        (float) $row['amount']
                    )
                )
                . ' '
                . $financial['currency_label'];
        }

        $lines[] = 'مبلغ نهایی سفارش: '
            . number_format_i18n(
                $financial['amount']
            )
            . ' '
            . $financial['currency_label'];

        foreach ( $financial['payment_rows'] as $row ) {
            $lines[] = (string) $row['label']
                . ': '
                . number_format_i18n(
                    (float) $row['amount']
                )
                . ' '
                . $financial['currency_label'];
        }

        if ( is_array( $financial['refund_row'] ) ) {
            $lines[] = (string) $financial['refund_row']['label']
                . ': '
                . number_format_i18n(
                    (float) $financial['refund_row']['amount']
                )
                . ' '
                . $financial['currency_label'];
        }

        return implode(
            "\n",
            $lines
        );
    }

    private static function money(
        $amount
    ): float {
        return round(
            max(
                0,
                (float) $amount
            ),
            2
        );
    }
}