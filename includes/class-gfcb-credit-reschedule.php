<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * محاسبه اعتبار مقصد هنگام تغییر زمان رزرو.
 */
class GFCB_Credit_Reschedule {

    /**
     * @return array|WP_Error|null
     */
    public static function quote(
        object $reservation,
        string $calendar_type,
        array $pricing
    ) {
        $links = GFCB_User_Credits::links_for_reservation(
            (int) $reservation->id
        );

        $link = null;

        foreach ( $links as $candidate ) {
            if (
                in_array(
                    (string) $candidate->status,
                    [
                        GFCB_User_Credits::LINK_COMMITTED,
                        GFCB_User_Credits::LINK_PARTIAL_REFUND,
                    ],
                    true
                )
            ) {
                if (
                    $link !== null
                    || (int) $candidate->reservation_id !== (int) $reservation->id
                    || (int) $candidate->user_id !== (int) $reservation->user_id
                    || (int) $reservation->user_id <= 0
                ) {
                    return new WP_Error(
                        'credit_reschedule_link_context',
                        'مالکیت یا یکتایی اعتبار متصل به سفارش معتبر نیست.'
                    );
                }
                $link = $candidate;
            }
        }

        if ( ! $link ) {
            return null;
        }

        $credit = GFCB_User_Credits::get(
            (int) $link->credit_id
        );

        if ( ! $credit ) {
            return new WP_Error(
                'gfcb_credit_reschedule_grant_missing',
                'Grant اعتبار سفارش یافت نشد.'
            );
        }

        if ( (int) $credit->user_id !== (int) $reservation->user_id ) {
            return new WP_Error(
                'credit_reschedule_grant_owner',
                'مالک اعتبار با مالک سفارش تطبیق ندارد.'
            );
        }

        if (
            ! GFCB_User_Credits::calendar_allowed(
                $credit,
                (int) $reservation->calendar_id
            )
        ) {
            return new WP_Error(
                'credit_reschedule_scope',
                'اعتبار این سفارش در تقویم مقصد مجاز نیست.'
            );
        }

        $available = GFCB_User_Credits::available(
            $credit
        );

        $current_quantity = max(
            0,
            (float) $link->quantity
                - (float) $link->refunded_quantity
        );

        $pre_tax_total = max(
            0,
            (float) (
                $pricing['pre_tax_total'] ?? 0
            )
        );

        $addons_total = max(
            0,
            (float) (
                $pricing['addons_total'] ?? 0
            )
        );

        $fields_total = max(
            0,
            (float) (
                $pricing['fields_total'] ?? 0
            )
        );

        $restrictions = json_decode(
            (string) $credit->restrictions,
            true
        );

        $restrictions = is_array( $restrictions )
            ? $restrictions
            : [];

        $include_addons = ! empty(
            $restrictions['include_addons']
        );

        $eligible_total = $include_addons
            ? $pre_tax_total
                + $addons_total
                + $fields_total
            : $pre_tax_total;

        $new_quantity = $current_quantity;
        $credit_discount = 0.0;
        $allocated_items = [];

        switch ( (string) $credit->credit_type ) {
            case GFCB_User_Credits::TYPE_FREE_DURATION:
            case GFCB_User_Credits::TYPE_FREE_DAYS:
                $now = current_datetime()->format(
                    'Y-m-d H:i:s'
                );

                $can_expand = (
                    $credit->status
                        === GFCB_User_Credits::STATUS_ACTIVE
                    && (
                        empty( $credit->starts_at )
                        || $credit->starts_at <= $now
                    )
                    && (
                        empty( $credit->expires_at )
                        || $credit->expires_at >= $now
                    )
                );

                $budget = $current_quantity
                    + (
                        $can_expand
                            ? (float) $available['quantity']
                            : 0
                    );

                $allocation = GFCB_Credit_Pricing::quote_duration(
                    $credit,
                    [ 'quantity' => $budget ],
                    $calendar_type,
                    $pricing
                );

                if ( is_wp_error( $allocation ) ) {
                    return $allocation;
                }

                $new_quantity = (float) $allocation['quantity'];

                $credit_discount = (float) $allocation['discount_amount'];

                $allocated_items = $allocation['allocated_items'];
                break;

            case GFCB_User_Credits::TYPE_FIXED_DISCOUNT:
            case GFCB_User_Credits::TYPE_FREE_AMOUNT:
                $maximum_amount = $current_quantity
                    + (float) $available['amount'];

                $new_quantity = min(
                    $maximum_amount,
                    $eligible_total
                );

                $credit_discount = $new_quantity;
                break;

            case GFCB_User_Credits::TYPE_PERCENT_DISCOUNT:
                $new_quantity = $current_quantity;

                $credit_discount = round(
                    $eligible_total
                    * min(
                        100,
                        $new_quantity
                    )
                    / 100,
                    2
                );
                break;

            case GFCB_User_Credits::TYPE_FREE_BOOKING:
                $new_quantity = $current_quantity >= 1
                    ? 1
                    : 0;

                $credit_discount = $new_quantity >= 1
                    ? $eligible_total
                    : 0;
                break;

            default:
                return new WP_Error(
                    'gfcb_credit_reschedule_type_invalid',
                    'نوع اعتبار سفارش برای Reschedule پشتیبانی نمی‌شود.'
                );
        }

        $credit_discount = round(
            min(
                max( 0, $credit_discount ),
                $pre_tax_total
                    + $addons_total
                    + $fields_total
            ),
            2
        );

        $taxable_after_credit = max(
            0,
            $pre_tax_total
                + $addons_total
                + $fields_total
                - $credit_discount
        );

        $tax_percent = max(
            0,
            (float) (
                $pricing['tax_percent'] ?? 0
            )
        );

        $tax_amount = ! empty(
            $pricing['tax_enabled']
        )
            ? round(
                $taxable_after_credit
                * $tax_percent
                / 100,
                2
            )
            : 0;

        $new_total = round(
            $taxable_after_credit
                + $tax_amount,
            2
        );

        return [
            'link_id' => (int) $link->id,
            'credit_id' => (int) $credit->id,
            'credit_type' => (string) $credit->credit_type,
            'unit_type' => (string) $credit->unit_type,
            'old_quantity' => round(
                $current_quantity,
                2
            ),
            'new_quantity' => round(
                $new_quantity,
                2
            ),
            'old_discount_amount' => (float) $link->discount_amount,
            'new_discount_amount' => $credit_discount,
            'allocated_items' => $allocated_items,
            'tax_amount' => $tax_amount,
            'total' => $new_total,
        ];
    }
}