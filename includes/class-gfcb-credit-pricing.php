<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * محاسبه Quote اعتبار اختصاصی بدون تغییر دیتابیس.
 */
class GFCB_Credit_Pricing {

    /**
     * محاسبه Quote یک Grant برای رزرو.
     *
     * @return array|WP_Error
     */
    public static function quote(
        int $credit_id,
        int $user_id,
        int $calendar_id,
        string $calendar_mode,
        array $pricing,
        float $fields_total = 0
    ) {
        $credit_id = absint( $credit_id );
        $user_id = absint( $user_id );
        $calendar_id = absint( $calendar_id );
        $calendar_mode = sanitize_key(
            $calendar_mode
        );
        $fields_total = self::money(
            $fields_total
        );

        if (
            $credit_id <= 0
            || $user_id <= 0
            || $calendar_id <= 0
        ) {
            return new WP_Error(
                'gfcb_credit_quote_invalid_input',
                __( 'اطلاعات محاسبه اعتبار معتبر نیست.', 'gfcb' )
            );
        }

        $credit = GFCB_User_Credits::get(
            $credit_id
        );

        if ( ! $credit ) {
            return new WP_Error(
                'gfcb_credit_quote_not_found',
                __( 'اعتبار انتخاب‌شده یافت نشد.', 'gfcb' )
            );
        }

        $validation = self::validate_credit(
            $credit,
            $user_id,
            $calendar_id,
            $pricing
        );

        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        $restrictions = self::decode_restrictions(
            $credit->restrictions ?? ''
        );

        $restriction_validation = self::validate_restrictions(
            $restrictions,
            $calendar_mode,
            $pricing
        );

        if ( is_wp_error( $restriction_validation ) ) {
            return $restriction_validation;
        }

        $available = GFCB_User_Credits::available(
            $credit
        );

        $pre_tax_total = self::money(
            (float) (
                $pricing['pre_tax_total'] ?? 0
            )
        );

        $addons_total = self::money(
            (float) (
                $pricing['addons_total'] ?? 0
            )
        );

        /*
         * مبلغ پایه مشمول مالیات قبل از اعتبار:
         * مبلغ واحدها پس از تخفیف و Coupon + افزودنی + فیلد قیمت‌دار.
         */
        $taxable_before_credit = self::money(
            $pre_tax_total
                + $addons_total
                + $fields_total
        );

        $minimum_order_amount = self::money(
            $restrictions['minimum_order_amount'] ?? 0
        );

        if (
            $minimum_order_amount > 0
            && $taxable_before_credit
                < $minimum_order_amount
        ) {
            return new WP_Error(
                'gfcb_credit_quote_minimum_order',
                sprintf(
                    __(
                        'حداقل مبلغ سفارش برای این اعتبار %s تومان است.',
                        'gfcb'
                    ),
                    number_format_i18n(
                        $minimum_order_amount
                    )
                )
            );
        }

        $quote = [
            'credit_id'       => $credit_id,
            'credit_type'     => (string) $credit->credit_type,
            'unit_type'       => (string) $credit->unit_type,
            'quantity'        => 0.0,
            'discount_amount' => 0.0,
            'allocated_items' => [],
        ];

        switch ( (string) $credit->credit_type ) {
            case GFCB_User_Credits::TYPE_FREE_DURATION:
            case GFCB_User_Credits::TYPE_FREE_DAYS:
                $duration_quote = self::quote_duration(
                    $credit,
                    $available,
                    $calendar_mode,
                    $pricing
                );

                if ( is_wp_error( $duration_quote ) ) {
                    return $duration_quote;
                }

                $quote = array_merge(
                    $quote,
                    $duration_quote
                );
                break;

            case GFCB_User_Credits::TYPE_FIXED_DISCOUNT:
            case GFCB_User_Credits::TYPE_FREE_AMOUNT:
                $maximum_amount = self::money(
                    $available['amount'] ?? 0
                );

                if ( $maximum_amount <= 0 ) {
                    return new WP_Error(
                        'gfcb_credit_quote_no_amount',
                        __( 'مانده مبلغ این اعتبار به پایان رسیده است.', 'gfcb' )
                    );
                }

                $eligible_total = self::eligible_amount_total(
                    $taxable_before_credit,
                    $addons_total,
                    $fields_total,
                    $restrictions
                );

                $discount = min(
                    $maximum_amount,
                    $eligible_total
                );

                $quote['quantity'] = $discount;
                $quote['discount_amount'] = self::money(
                    $discount
                );
                break;

            case GFCB_User_Credits::TYPE_PERCENT_DISCOUNT:
                $available_percent = self::money(
                    $available['quantity'] ?? 0
                );

                $percent = min(
                    100,
                    $available_percent
                );

                if ( $percent <= 0 ) {
                    return new WP_Error(
                        'gfcb_credit_quote_no_percent',
                        __( 'درصد قابل استفاده این اعتبار به پایان رسیده است.', 'gfcb' )
                    );
                }

                $eligible_total = self::eligible_amount_total(
                    $taxable_before_credit,
                    $addons_total,
                    $fields_total,
                    $restrictions
                );

                $quote['quantity'] = $percent;
                $quote['discount_amount'] = self::money(
                    $eligible_total
                        * $percent
                        / 100
                );
                break;

            case GFCB_User_Credits::TYPE_FREE_BOOKING:
                $available_uses = self::money(
                    $available['quantity'] ?? 0
                );

                if ( $available_uses < 1 ) {
                    return new WP_Error(
                        'gfcb_credit_quote_no_use',
                        __( 'تعداد استفاده این اعتبار به پایان رسیده است.', 'gfcb' )
                    );
                }

                $eligible_total = self::eligible_amount_total(
                    $taxable_before_credit,
                    $addons_total,
                    $fields_total,
                    $restrictions
                );

                $quote['quantity'] = 1;
                $quote['discount_amount'] = self::money(
                    $eligible_total
                );
                break;

            default:
                return new WP_Error(
                    'gfcb_credit_quote_type_unsupported',
                    __( 'نوع اعتبار برای محاسبه قابل استفاده نیست.', 'gfcb' )
                );
        }

        $credit_discount = min(
            self::money(
                $quote['discount_amount']
            ),
            $taxable_before_credit
        );

        if ( $credit_discount <= 0 ) {
            return new WP_Error(
                'gfcb_credit_quote_zero_discount',
                __( 'این اعتبار تخفیفی برای انتخاب فعلی ایجاد نمی‌کند.', 'gfcb' )
            );
        }

        /*
         * مالیات پس از اعمال اعتبار محاسبه می‌شود.
         */
        $taxable_after_credit = self::money(
            max(
                0,
                $taxable_before_credit
                    - $credit_discount
            )
        );

        $tax_enabled = ! empty(
            $pricing['tax_enabled']
        );

        $tax_percent = self::money(
            (float) (
                $pricing['tax_percent'] ?? 0
            )
        );

        $tax_amount = (
            $tax_enabled
            && $tax_percent > 0
        )
            ? self::money(
                $taxable_after_credit
                    * $tax_percent
                    / 100
            )
            : 0.0;

        $final_total = self::money(
            $taxable_after_credit
                + $tax_amount
        );

        $original_total = self::money(
            $taxable_before_credit
                + (
                    $tax_enabled
                    && $tax_percent > 0
                        ? $taxable_before_credit
                            * $tax_percent
                            / 100
                        : 0
                )
        );

        return [
            'valid'                 => true,
            'credit_id'             => $credit_id,
            'credit_type'           => (string) $credit->credit_type,
            'unit_type'             => (string) $credit->unit_type,
            'quantity'              => self::money(
                $quote['quantity']
            ),
            'credit_discount'       => $credit_discount,
            'allocated_items'       => $quote['allocated_items'],
            'pre_tax_before_credit' => $taxable_before_credit,
            'pre_tax_after_credit'  => $taxable_after_credit,
            'tax_enabled'           => $tax_enabled,
            'tax_percent'           => $tax_percent,
            'tax_amount'            => $tax_amount,
            'original_total'        => $original_total,
            'total'                 => $final_total,
            'savings'               => self::money(
                max(
                    0,
                    $original_total
                        - $final_total
                )
            ),
        ];
    }

    /**
     * اعتبارهای فعال و قابل استفاده کاربر برای یک تقویم.
     */
    public static function available_for_user(
        int $user_id,
        int $calendar_id
    ): array {
        $credits = GFCB_User_Credits::for_user(
            $user_id,
            true
        );

        $result = [];

        foreach ( $credits as $credit ) {
            if (
                ! GFCB_User_Credits::calendar_allowed(
                    $credit,
                    $calendar_id
                )
            ) {
                continue;
            }

            if (
                ! empty( $credit->starts_at )
                && strtotime(
                    (string) $credit->starts_at
                ) > current_time( 'timestamp' )
            ) {
                continue;
            }

            if (
                ! empty( $credit->expires_at )
                && strtotime(
                    (string) $credit->expires_at
                ) < current_time( 'timestamp' )
            ) {
                continue;
            }

            $available = GFCB_User_Credits::available(
                $credit
            );

            $remaining = (
                (string) $credit->unit_type
                === GFCB_User_Credits::UNIT_AMOUNT
            )
                ? (float) $available['amount']
                : (float) $available['quantity'];

            if ( $remaining <= 0 ) {
                continue;
            }

            $credit->available_quantity = (float) $available['quantity'];
            $credit->available_amount   = (float) $available['amount'];

            $result[] = $credit;
        }

        return $result;
    }

    /**
     * محاسبه سهمیه زمانی ساعتی به ترتیب تاریخ و ساعت.
     *
     * @return array|WP_Error
     */
    public static function quote_duration(
        object $credit,
        array $available,
        string $calendar_mode,
        array $pricing
    ) {
        $hourly = (string) $credit->credit_type
            === GFCB_User_Credits::TYPE_FREE_DURATION;

        $daily = (string) $credit->credit_type
            === GFCB_User_Credits::TYPE_FREE_DAYS;

        if (
            (
                $hourly
                && (
                    $calendar_mode !== 'hourly'
                    || $credit->unit_type
                        !== GFCB_User_Credits::UNIT_MINUTE
                )
            )
            || (
                $daily
                && (
                    $calendar_mode !== 'daily'
                    || $credit->unit_type
                        !== GFCB_User_Credits::UNIT_DAY
                )
            )
            || ( ! $hourly && ! $daily )
        ) {
            return new WP_Error(
                'credit_duration_mode',
                'نوع اعتبار با نوع تقویم سازگار نیست.'
            );
        }

        $unit = $hourly
            ? (int) ( $pricing['slot_minutes'] ?? 0 )
            : 1;

        if (
            $hourly
            && ! in_array( $unit, [ 30, 60 ], true )
        ) {
            return new WP_Error(
                'credit_duration_slot',
                'مدت واحد ساعتی معتبر نیست.'
            );
        }

        $source_items = $pricing['items'] ?? [];

        if (
            ! is_array( $source_items )
            || empty( $source_items )
        ) {
            return new WP_Error(
                'credit_duration_items',
                'واحد معتبری برای محاسبه اعتبار وجود ندارد.'
            );
        }

        $items = [];
        $weight = 0.0;

        foreach ( $source_items as $item ) {
            if (
                ! is_array( $item )
                || ! is_finite(
                    (float) ( $item['line_total'] ?? 0 )
                )
            ) {
                return new WP_Error(
                    'credit_duration_items',
                    'قیمت واحد رزرو معتبر نیست.'
                );
            }

            $line = max(
                0,
                (float) ( $item['line_total'] ?? 0 )
            );

            if ( $line <= 0 ) {
                continue;
            }

            $item['line_total'] = $line;
            $items[] = $item;
            $weight += $line;
        }

        $base = min(
            self::money( $weight ),
            self::money( $pricing['pre_tax_total'] ?? 0 )
        );

        $remaining = self::money(
            $available['quantity'] ?? 0
        );

        if (
            empty( $items )
            || $base <= 0
            || $remaining <= 0
        ) {
            return [
                'quantity' => 0.0,
                'discount_amount' => 0.0,
                'allocated_items' => [],
            ];
        }

        usort(
            $items,
            static function ( array $a, array $b ): int {
                return strcmp(
                    ( $a['gdate'] ?? '' )
                        . ' '
                        . ( $a['slot'] ?? '' ),
                    ( $b['gdate'] ?? '' )
                        . ' '
                        . ( $b['slot'] ?? '' )
                );
            }
        );

        $cumulative = 0.0;
        $previous = 0.0;
        $quantity = 0.0;
        $discount = 0.0;
        $allocated = [];
        $last = count( $items ) - 1;

        foreach ( $items as $index => $item ) {
            $cumulative += $item['line_total'];

            $endpoint = $index === $last
                ? $base
                : min(
                    $base,
                    self::money(
                        $base * $cumulative / $weight
                    )
                );

            $net = self::money(
                $endpoint - $previous
            );

            $previous = $endpoint;

            if (
                $remaining <= 0
                || $net <= 0
            ) {
                continue;
            }

            $used = min( $unit, $remaining );

            $line_discount = self::money(
                $net * $used / $unit
            );

            if ( $line_discount <= 0 ) {
                continue;
            }

            $allocated[] = [
                'gdate' => sanitize_text_field(
                    $item['gdate'] ?? ''
                ),
                'slot' => $hourly
                    ? sanitize_text_field(
                        $item['slot'] ?? ''
                    )
                    : '',
                'allocated_minutes' => $hourly ? $used : 0,
                'allocated_days' => $daily ? $used : 0,
                'discount_amount' => $line_discount,
            ];

            $remaining = self::money(
                $remaining - $used
            );

            $quantity += $used;
            $discount += $line_discount;
        }

        return [
            'quantity' => self::money( $quantity ),
            'discount_amount' => min(
                $base,
                self::money( $discount )
            ),
            'allocated_items' => $allocated,
        ];
    }

    private static function validate_credit(
        object $credit,
        int $user_id,
        int $calendar_id,
        array $pricing
    ) {
        if ( (int) $credit->user_id !== $user_id ) {
            return new WP_Error(
                'gfcb_credit_quote_user_mismatch',
                __( 'این اعتبار متعلق به حساب شما نیست.', 'gfcb' )
            );
        }

        if (
            (string) $credit->status
            !== GFCB_User_Credits::STATUS_ACTIVE
        ) {
            return new WP_Error(
                'gfcb_credit_quote_inactive',
                __( 'این اعتبار فعال نیست.', 'gfcb' )
            );
        }

        if (
            ! GFCB_User_Credits::calendar_allowed(
                $credit,
                $calendar_id
            )
        ) {
            return new WP_Error(
                'gfcb_credit_quote_calendar_mismatch',
                __( 'این اعتبار برای تقویم انتخاب‌شده قابل استفاده نیست.', 'gfcb' )
            );
        }

        if (
            ! empty( $credit->starts_at )
            && strtotime(
                (string) $credit->starts_at
            ) > current_time( 'timestamp' )
        ) {
            return new WP_Error(
                'gfcb_credit_quote_not_started',
                __( 'زمان استفاده از این اعتبار هنوز آغاز نشده است.', 'gfcb' )
            );
        }

        if (
            ! empty( $credit->expires_at )
            && strtotime(
                (string) $credit->expires_at
            ) < current_time( 'timestamp' )
        ) {
            return new WP_Error(
                'gfcb_credit_quote_expired',
                __( 'این اعتبار منقضی شده است.', 'gfcb' )
            );
        }

        if (
            (int) $credit->max_uses > 0
            && (int) $credit->used_count
                >= (int) $credit->max_uses
        ) {
            return new WP_Error(
                'gfcb_credit_quote_max_uses',
                __( 'تعداد استفاده مجاز این اعتبار به پایان رسیده است.', 'gfcb' )
            );
        }

        if (
            empty( $pricing['items'] )
            || ! is_array( $pricing['items'] )
        ) {
            return new WP_Error(
                'gfcb_credit_quote_empty_booking',
                __( 'واحد معتبری برای رزرو انتخاب نشده است.', 'gfcb' )
            );
        }

        return true;
    }

    private static function validate_restrictions(
        array $restrictions,
        string $calendar_mode,
        array $pricing
    ) {
        $allowed_weekdays = array_values(
            array_filter(
                array_map(
                    'absint',
                    (array) (
                        $restrictions['allowed_weekdays'] ?? []
                    )
                ),
                static fn( int $day ): bool => (
                    $day >= 0
                    && $day <= 6
                )
            )
        );

        $start_time = self::normalize_time(
            $restrictions['allowed_start_time'] ?? ''
        );

        $end_time = self::normalize_time(
            $restrictions['allowed_end_time'] ?? ''
        );

        foreach ( (array) $pricing['items'] as $item ) {
            $date = sanitize_text_field(
                $item['gdate']
                ?? $item['anchor']
                ?? ''
            );

            if (
                $date !== ''
                && ! empty( $allowed_weekdays )
            ) {
                $timestamp = strtotime(
                    $date . ' 12:00:00'
                );

                if (
                    $timestamp
                    && ! in_array(
                        (int) wp_date( 'w', $timestamp ),
                        $allowed_weekdays,
                        true
                    )
                ) {
                    return new WP_Error(
                        'gfcb_credit_quote_weekday_restricted',
                        __( 'این اعتبار در یکی از روزهای انتخاب‌شده قابل استفاده نیست.', 'gfcb' )
                    );
                }
            }

            if (
                $calendar_mode === 'hourly'
                && (
                    $start_time !== ''
                    || $end_time !== ''
                )
            ) {
                $slot_time = self::normalize_time(
                    $item['slot'] ?? ''
                );

                if (
                    $slot_time === ''
                    || (
                        $start_time !== ''
                        && $slot_time < $start_time
                    )
                    || (
                        $end_time !== ''
                        && $slot_time >= $end_time
                    )
                ) {
                    return new WP_Error(
                        'gfcb_credit_quote_time_restricted',
                        __( 'این اعتبار در یکی از ساعت‌های انتخاب‌شده قابل استفاده نیست.', 'gfcb' )
                    );
                }
            }
        }

        return true;
    }

    private static function eligible_amount_total(
        float $taxable_total,
        float $addons_total,
        float $fields_total,
        array $restrictions
    ): float {
        if ( ! empty( $restrictions['include_addons'] ) ) {
            return self::money(
                $taxable_total
            );
        }

        return self::money(
            max(
                0,
                $taxable_total
                    - $addons_total
                    - $fields_total
            )
        );
    }

    private static function decode_restrictions(
        $raw
    ): array {
        if ( is_array( $raw ) ) {
            return $raw;
        }

        $decoded = json_decode(
            (string) $raw,
            true
        );

        return is_array( $decoded )
            ? $decoded
            : [];
    }

    private static function normalize_time(
        $value
    ): string {
        $value = sanitize_text_field(
            (string) $value
        );

        if (
            preg_match(
                '/^([01]\d|2[0-3]):([0-5]\d)/',
                $value,
                $matches
            )
        ) {
            return $matches[1]
                . ':'
                . $matches[2];
        }

        return '';
    }

    private static function money(
        $value
    ): float {
        return round(
            max(
                0,
                (float) $value
            ),
            2
        );
    }
}