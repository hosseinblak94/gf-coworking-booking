<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Pricing {

    private static ?array $tax_settings_scope = null;

    public static function booking_calendar(
        int $calendar_id,
        array $allowed_types = [ 'daily', 'hourly', 'weekly', 'monthly' ]
    ): object {
        $calendar = GFCB_DB::get_calendar( $calendar_id );

        if (
            ! $calendar
            || (int) ( $calendar->is_active ?? 0 ) !== 1
            || ! in_array( (string) $calendar->type, $allowed_types, true )
        ) {
            return new WP_Error(
                'booking_calendar_unavailable',
                'تقویم فعال و سازگار با این درخواست یافت نشد.'
            );
        }

        $gate = GFCB_Shortcode::schedule_gate( $calendar_id );

        if ( empty( $gate['open'] ) ) {
            return new WP_Error(
                'booking_schedule_closed',
                $gate['message'] ?: 'ثبت رزرو برای این تقویم بسته است.'
            );
        }

        return $calendar;
    }

    /**
     * اعتبارسنجی انتخاب جدید یا شروع دوباره پرداخت.
     * این متد برای بازپردازش رسید بانکی قبلی استفاده نمی‌شود.
     */
    public static function validate_booking_selection(
        object $calendar,
        array $selection
    ): array|WP_Error {
        $type = (string) ( $calendar->type ?? '' );
        $calendar_id = (int) ( $calendar->id ?? 0 );

        if (
            $calendar_id <= 0
            || (int) ( $calendar->is_active ?? 0 ) !== 1
            || ! in_array(
                $type,
                [ 'daily', 'hourly', 'weekly', 'monthly' ],
                true
            )
            || ! array_is_list( $selection )
            || $selection === []
            || count( $selection ) > GFCB_MAX_DAYS
        ) {
            return new WP_Error(
                'booking_selection_invalid',
                'تقویم یا تعداد و ساختار انتخاب‌ها معتبر نیست.'
            );
        }

        if ( $type === 'hourly' ) {
            $selection = GFCB_Hourly_Time::validate_selection(
                $calendar,
                $selection,
                true
            );

            if ( is_wp_error( $selection ) ) {
                return $selection;
            }

            $dates = array_column( $selection, 'gdate' );
        } else {
            $today = current_time( 'Y-m-d' );
            [ $jy, $jm, $jd ] = GFCB_Jalali::today_jalali_full();

            $first_allowed = match ( $type ) {
                'weekly' => GFCB_Jalali::week_anchor( $jy, $jm, $jd ),
                'monthly' => GFCB_Jalali::month_anchor( $jy, $jm ),
                default => $today,
            };

            $until = (string) ( $calendar->booking_until ?? '' );

            if ( $until !== '' ) {
                if (
                    ! preg_match(
                        '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',
                        $until
                    )
                ) {
                    return new WP_Error(
                        'booking_deadline_invalid',
                        'تاریخ پایان رزرو تقویم معتبر نیست.'
                    );
                }

                $deadline = DateTimeImmutable::createFromFormat(
                    '!Y-m-d',
                    $until,
                    wp_timezone()
                );

                if (
                    ! $deadline
                    || $deadline->format( 'Y-m-d' ) !== $until
                ) {
                    return new WP_Error(
                        'booking_deadline_invalid',
                        'تاریخ پایان رزرو تقویم معتبر نیست.'
                    );
                }
            }

            foreach ( $selection as $date ) {
                if (
                    ! is_string( $date )
                    || ! preg_match(
                        '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',
                        $date
                    )
                ) {
                    return new WP_Error(
                        'booking_date_invalid',
                        'ساختار یکی از تاریخ‌ها معتبر نیست.'
                    );
                }

                $parsed = DateTimeImmutable::createFromFormat(
                    '!Y-m-d',
                    $date,
                    wp_timezone()
                );

                if (
                    ! $parsed
                    || $parsed->format( 'Y-m-d' ) !== $date
                ) {
                    return new WP_Error(
                        'booking_date_invalid',
                        'یکی از تاریخ‌های انتخاب‌شده واقعی و معتبر نیست.'
                    );
                }

                if (
                    $date < $first_allowed
                    || ( $until !== '' && $date > $until )
                ) {
                    return new WP_Error(
                        'booking_date_outside_range',
                        'یکی از انتخاب‌ها گذشته یا خارج از بازه مجاز رزرو است.'
                    );
                }

                if ( $type === 'daily' ) {
                    if (
                        GFCB_Inventory::is_offday(
                            $calendar_id,
                            $date
                        )
                    ) {
                        return new WP_Error(
                            'booking_weekly_offday',
                            'یکی از روزهای انتخاب‌شده تعطیل هفتگی تقویم است.'
                        );
                    }
                } else {
                    [ $gy, $gm, $gd ] = array_map(
                        'intval',
                        explode( '-', $date )
                    );

                    [ $sy, $sm, $sd ] = GFCB_Jalali::gregorian_to_jalali(
                        $gy,
                        $gm,
                        $gd
                    );

                    $anchor = $type === 'weekly'
                        ? GFCB_Jalali::week_anchor( $sy, $sm, $sd )
                        : GFCB_Jalali::month_anchor( $sy, $sm );

                    if ( $date !== $anchor ) {
                        return new WP_Error(
                            'booking_anchor_invalid',
                            'تاریخ دوره باید شروع معتبر هفته یا ماه شمسی باشد.'
                        );
                    }
                }
            }

            $selection = array_values(
                array_unique( $selection )
            );

            $dates = $selection;
        }

        global $wpdb;

        $rows = in_array(
            $type,
            [ 'weekly', 'monthly' ],
            true
        )
            ? GFCB_DB::get_period_overrides(
                $calendar_id,
                $dates
            )
            : GFCB_DB::get_days(
                $calendar_id,
                min( $dates ),
                max( $dates )
            );

        if ( $wpdb->last_error !== '' ) {
            return new WP_Error(
                'booking_units_read_failed',
                'بررسی وضعیت واحدهای رزرو انجام نشد.'
            );
        }

        foreach ( $selection as $item ) {
            $date = $type === 'hourly'
                ? $item['gdate']
                : $item;

            $row = $rows[ $date ] ?? null;

            if (
                ( $row && (int) $row->is_active !== 1 )
                || (
                    $type === 'hourly'
                    && GFCB_DB::slot_is_disabled(
                        $row,
                        $item['slot']
                    )
                )
            ) {
                return new WP_Error(
                    'booking_unit_disabled',
                    'یکی از روزها، دوره‌ها یا ساعت‌های انتخاب‌شده غیرفعال است.'
                );
            }
        }

        return $selection;
    }

    public static function get_day_data( int $calendar_id, string $gdate ): array {
        $cal = GFCB_DB::get_calendar( $calendar_id );

        if ( ! $cal ) {
            return [
                'exists'     => false,
                'price'      => 0,
                'inventory'  => 0,
                'active'     => false,
                'note'       => '',
                'is_special' => false,
            ];
        }

        $days = GFCB_DB::get_days( $calendar_id, $gdate, $gdate );
        $day  = $days[ $gdate ] ?? null;

        return [
            'exists'     => true,
            'price'      => max( 0, $day && $day->price !== null ? (float) $day->price : (float) $cal->default_price ),
            'inventory'  => max( 0, $day && $day->inventory !== null ? (int) $day->inventory : (int) $cal->default_inventory ),
            'active'     => $day ? (bool) $day->is_active : true,
            'note'       => $day && $day->note ? $day->note : '',
            'is_special' => $day && ( $day->price !== null || $day->price_json !== null || $day->slot_prices !== null ),
        ];
    }

    public static function get_discount_rules( int $calendar_id, array $field_rules = [] ): array {
        if ( ! empty( $field_rules ) ) {
            return self::sort_rules( $field_rules );
        }

        $cal = GFCB_DB::get_calendar( $calendar_id );

        if ( ! $cal || empty( $cal->discount_rules ) ) {
            return [];
        }

        $rules = json_decode( $cal->discount_rules, true );

        return is_array( $rules ) ? self::sort_rules( $rules ) : [];
    }



    /** محاسبه روی قواعد مجاز ورودی؛ بدون ذخیره یا فعال‌سازی. */
    public static function quote_time_discount_items(
        object $calendar,
        array $items,
        array $rules
    ) {
        $type = (string) $calendar->type;

        if ( ! in_array( $type, [ 'daily', 'hourly' ], true ) ) {
            return new WP_Error(
                'time_quote_type',
                'تخفیف زمانی برای هفتگی و ماهانه مجاز نیست.'
            );
        }

        if ( count( $items ) > 1000 || count( $rules ) > 50 ) {
            return new WP_Error(
                'time_quote_limit',
                'تعداد واحدها یا بازه‌های تخفیف بیش از حد مجاز است.'
            );
        }

        $tz = wp_timezone();

        $valid_date = static function ( $value ) use ( $tz ): bool {
            if (
                ! is_string( $value )
                || ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value )
            ) {
                return false;
            }

            $date = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $value,
                $tz
            );

            return $date && $date->format( 'Y-m-d' ) === $value;
        };

        foreach ( $rules as $rule ) {
            if (
                ! is_array( $rule )
                || ! is_string( $rule['id'] ?? null )
                || $rule['id'] === ''
                || ( $rule['calendar_type'] ?? '' ) !== $type
                || ! $valid_date( $rule['from'] ?? null )
                || ! $valid_date( $rule['to'] ?? null )
                || $rule['from'] > $rule['to']
                || ! is_array( $rule['weekdays'] ?? null )
                || $rule['weekdays'] === []
                || (
                    ! is_int( $rule['percent'] ?? null )
                    && ! is_float( $rule['percent'] ?? null )
                )
                || ! is_finite( (float) $rule['percent'] )
                || $rule['percent'] <= 0
                || $rule['percent'] >= 100
                || ! is_string( $rule['start'] ?? null )
                || ! is_string( $rule['end'] ?? null )
            ) {
                return new WP_Error(
                    'time_quote_rule',
                    'ساختار یکی از قواعد زمانی معتبر نیست.'
                );
            }

            foreach ( $rule['weekdays'] as $day ) {
                if ( ! is_int( $day ) || $day < 0 || $day > 6 ) {
                    return new WP_Error(
                        'time_quote_weekday',
                        'روزهای یکی از قواعد معتبر نیستند.'
                    );
                }
            }

            if (
                (
                    $type === 'daily'
                    && ( $rule['start'] !== '' || $rule['end'] !== '' )
                )
                || (
                    $type === 'hourly'
                    && (
                        ! preg_match(
                            '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',
                            $rule['start']
                        )
                        || ! preg_match(
                            '/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/D',
                            $rule['end']
                        )
                        || $rule['start'] >= $rule['end']
                    )
                )
            ) {
                return new WP_Error(
                    'time_quote_hours',
                    'بازه ساعت یکی از قواعد معتبر نیست.'
                );
            }
        }

        $grid = [];

        if ( $type === 'hourly' ) {
            foreach (
                GFCB_Jalali::build_slots(
                    (int) $calendar->open_hour,
                    (int) $calendar->close_hour,
                    GFCB_Hourly_Time::duration( [], $calendar )
                )
                as $slot
            ) {
                $grid[ $slot['start'] ] = $slot['end'];
            }
        }

        $rows = [];
        $before_total = 0.0;
        $discount_total = 0.0;

        foreach ( $items as $item ) {
            if (
                ! is_array( $item )
                || ! $valid_date( $item['gdate'] ?? null )
                || (
                    ! is_int( $item['before'] ?? null )
                    && ! is_float( $item['before'] ?? null )
                )
                || ! is_finite( (float) $item['before'] )
                || $item['before'] < 0
                || ! is_string( $item['start'] ?? null )
                || ! is_string( $item['end'] ?? null )
                || (
                    $type === 'daily'
                    && ( $item['start'] !== '' || $item['end'] !== '' )
                )
                || (
                    $type === 'hourly'
                    && ( $grid[ $item['start'] ] ?? null ) !== $item['end']
                )
            ) {
                return new WP_Error(
                    'time_quote_item',
                    'تاریخ، ساعت یا مبلغ یکی از واحدها معتبر نیست.'
                );
            }

            $date = new DateTimeImmutable( $item['gdate'], $tz );
            $weekday = ( (int) $date->format( 'w' ) + 1 ) % 7;
            $percent = 0.0;
            $rule_id = '';

            foreach ( $rules as $rule ) {
                if (
                    $item['gdate'] < $rule['from']
                    || $item['gdate'] > $rule['to']
                    || ! in_array( $weekday, $rule['weekdays'], true )
                    || (
                        $type === 'hourly'
                        && (
                            $item['start'] < $rule['start'] . ':00'
                            || $item['end'] > $rule['end'] . ':00'
                        )
                    )
                ) {
                    continue;
                }

                $candidate = (float) $rule['percent'];

                if (
                    $candidate > $percent
                    || (
                        $candidate === $percent
                        && strcmp( $rule['id'], $rule_id ) < 0
                    )
                ) {
                    $percent = $candidate;
                    $rule_id = $rule['id'];
                }
            }

            $before = round( (float) $item['before'], 2 );
            $discount = round( $before * $percent / 100, 2 );

            $item['before'] = $before;
            $item['discount'] = $discount;
            $item['after'] = round( max( 0, $before - $discount ), 2 );
            $item['time_discount_percent'] = $percent;
            $item['time_discount_rule_id'] = $rule_id;
            $rows[] = $item;

            $before_total += $before;
            $discount_total += $discount;

            if (
                ! is_finite( $before_total )
                || ! is_finite( $discount_total )
            ) {
                return new WP_Error(
                    'time_quote_amount',
                    'جمع مبالغ معتبر نیست.'
                );
            }
        }

        return [
            'items' => $rows,
            'before_total' => round( $before_total, 2 ),
            'discount_total' => round( $discount_total, 2 ),
            'after_total' => round(
                max( 0, $before_total - $discount_total ),
                2
            ),
        ];
    }

    /** مرجع مشترک تخفیف زمانی برای قیمت رزرو و نمایش تقویم. */
    public static function quote_saved_time_discounts(
        int $calendar_id,
        array $items,
        float $subtotal
    ) {
        $cal = GFCB_DB::get_calendar( $calendar_id );

        if (
            ! $cal
            || ! in_array( (string) $cal->type, [ 'daily', 'hourly' ], true )
        ) {
            return new WP_Error(
                'saved_time_discount_type',
                'تقویم معتبر روزانه یا ساعتی یافت نشد.'
            );
        }

        $raw = (string) ( $cal->extra_settings ?? '' );
        $extra = $raw === '' ? [] : json_decode( $raw, true );

        if ( ! is_array( $extra ) ) {
            return new WP_Error(
                'saved_time_discount_storage',
                'ساختار تنظیمات قیمت معتبر نیست؛ ثبت رزرو متوقف شد.'
            );
        }

        $stored = $extra['time_discounts'] ?? [];
        $revision = $extra['time_discounts_revision'] ?? 0;

        if (
            ! is_array( $stored )
            || ! is_int( $revision )
            || $revision < 0
        ) {
            return new WP_Error(
                'saved_time_discount_revision',
                'ساختار یا نسخه تخفیف‌های زمانی معتبر نیست.'
            );
        }

        $rules = [];

        foreach ( $stored as $id => $rule ) {
            if ( ! is_array( $rule ) ) {
                return new WP_Error(
                    'saved_time_discount_rule',
                    'ساختار یکی از قواعد زمانی معتبر نیست.'
                );
            }

            if ( ( $rule['status'] ?? '' ) !== 'active' ) {
                continue;
            }

            if ( ! is_string( $id ) || ( $rule['id'] ?? '' ) !== $id ) {
                return new WP_Error(
                    'saved_time_discount_id',
                    'شناسه یکی از قواعد زمانی معتبر نیست.'
                );
            }

            $rules[] = $rule;
        }

        $items = array_values( $items );

        $result = [
            'items' => $items,
            'subtotal' => $subtotal,
            'amount' => 0.0,
            'applied' => [],
            'revision' => $revision,
            'has_active' => $rules !== [],
        ];

        if ( $rules === [] ) {
            return $result;
        }

        $hourly = (string) $cal->type === 'hourly';
        $ends = [];

        if ( $hourly ) {
            foreach (
                GFCB_Jalali::build_slots(
                    (int) $cal->open_hour,
                    (int) $cal->close_hour,
                    GFCB_Hourly_Time::duration( [], $cal )
                )
                as $slot
            ) {
                $ends[ $slot['start'] ] = $slot['end'];
            }
        }

        $input = [];

        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                return new WP_Error(
                    'saved_time_discount_item',
                    'واحد قیمت‌گذاری معتبر نیست.'
                );
            }

            $start = $hourly ? ( $item['slot'] ?? null ) : '';
            $end = $hourly && is_string( $start )
                ? ( $ends[ $start ] ?? null )
                : '';

            if ( ! is_string( $start ) || ! is_string( $end ) ) {
                return new WP_Error(
                    'saved_time_discount_grid',
                    'ساعت با شبکه زمانی تقویم مطابقت ندارد.'
                );
            }

            $input[] = [
                'gdate' => $item['gdate'] ?? null,
                'start' => $start,
                'end' => $end,
                'before' => $item['line_total'] ?? null,
            ];
        }

        $quote = self::quote_time_discount_items(
            $cal,
            $input,
            $rules
        );

        if ( is_wp_error( $quote ) ) {
            return $quote;
        }

        foreach ( $quote['items'] as $index => $line ) {
            $result['items'][ $index ]['base_line_total'] = $line['before'];
            $result['items'][ $index ]['line_total'] = $line['after'];
            $result['items'][ $index ]['time_discount_percent'] = $line['time_discount_percent'];

            if ( $line['discount'] > 0 ) {
                $result['applied'][] = [
                    'gdate' => $line['gdate'],
                    'slot' => $line['start'],
                    'rule_id' => $line['time_discount_rule_id'],
                    'percent' => $line['time_discount_percent'],
                    'before' => $line['before'],
                    'discount' => $line['discount'],
                    'after' => $line['after'],
                ];
            }
        }

        $result['subtotal'] = $quote['before_total'];
        $result['amount'] = $quote['discount_total'];

        return $result;
    }

    /** خطای قیمت‌گذاری نباید به رزرو صفرمبلغ تبدیل شود. */
    private static function time_discount_pricing_error(
        string $message
    ): array {
        $GLOBALS['gfcb_last_coupon_id'] = 0;

        return [
            'items' => [],
            'subtotal' => 0,
            'pre_tax_total' => 0,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'coupon_code' => '',
            'coupon_valid' => false,
            'coupon_message' => $message,
            'coupon_amount' => 0,
            'addons_total' => 0,
            'addon_items' => [],
            'tax_enabled' => false,
            'tax_percent' => 0,
            'tax_amount' => 0,
            'total' => 0,
            'tier_valid' => false,
            'selection_valid' => false,
            'selection_error' => $message,
            'pricing_error' => $message,
            'time_discount_amount' => 0,
            'time_discount_items' => [],
            'time_discount_revision' => 0,
        ];
    }

    /** Snapshot سروری مشترک برای ساخت سفارش و تغییر زمان. */
    public static function time_discount_snapshot(
        array $pricing
    ): ?array {
        if ( (float) ( $pricing['time_discount_amount'] ?? 0 ) <= 0 ) {
            return null;
        }

        return [
            'amount' => round(
                (float) $pricing['time_discount_amount'],
                2
            ),
            'revision' => (int) $pricing['time_discount_revision'],
            'items' => $pricing['time_discount_items'],
        ];
    }

    /** حالت قیمت‌گذاری تقویم: fixed یا tiered */
    public static function get_price_mode( int $calendar_id ): string {
        $cal = GFCB_DB::get_calendar( $calendar_id );
        $m = $cal->price_mode ?? 'tiered';

        return in_array( $m, [ 'fixed', 'tiered' ], true ) ? $m : 'tiered';
    }

    /** حالت موجودی پله‌ای: shared یا per_tier */
    public static function get_tier_inventory_mode( int $calendar_id ): string {
        $cal = GFCB_DB::get_calendar( $calendar_id );
        $m = $cal->tier_inventory_mode ?? 'shared';

        return in_array( $m, [ 'shared', 'per_tier' ], true ) ? $m : 'shared';
    }

    private static function sort_rules( array $rules ): array {
        $clean = [];

        foreach ( $rules as $r ) {
            $min = absint( $r['min_days'] ?? 0 );
            $pct = (float) ( $r['percent'] ?? 0 );

            if ( $min > 0 && $pct > 0 ) {
                $clean[] = [
                    'min_days' => $min,
                    'percent'  => min( 100, $pct ),
                ];
            }
        }

        usort( $clean, fn( $a, $b ) => $b['min_days'] <=> $a['min_days'] );

        return $clean;
    }

    public static function get_discount_percent( int $count, array $rules ): float {
        foreach ( $rules as $r ) {
            if ( $count >= (int) $r['min_days'] ) {
                return (float) $r['percent'];
            }
        }

        return 0;
    }

    /** تنظیمات سراسری مالیات بر ارزش افزوده */
    public static function get_tax_settings(): array {
        if ( self::$tax_settings_scope !== null ) {
            return self::$tax_settings_scope;
        }
        return [
            'enabled' => (bool) get_option( 'gfcb_tax_enabled', false ),
            'percent' => (float) get_option( 'gfcb_tax_percent', 0 ),
        ];
    }

    public static function with_tax_settings( array $settings, callable $callback ): mixed {
        if (
            ! is_bool( $settings['enabled'] ?? null )
            || ! is_numeric( $settings['percent'] ?? null )
            || ! is_finite( (float) $settings['percent'] )
            || (float) $settings['percent'] < 0
        ) {
            return new WP_Error( 'reschedule_tax_context', 'زمینه مالیات قفل‌شده معتبر نیست.' );
        }
        $previous = self::$tax_settings_scope;
        self::$tax_settings_scope = [
            'enabled' => $settings['enabled'],
            'percent' => (float) $settings['percent'],
        ];
        try {
            return $callback();
        } finally {
            self::$tax_settings_scope = $previous;
        }
    }

    /**
     * هستهٔ مشترک: تخفیف زمانی، حجمی، کوپن و سپس مالیات.
     * افزودنی‌ها مشمول این تخفیف‌ها نیستند.
     */
    private static function apply_discounts_and_tax(
        int $calendar_id,
        float $subtotal,
        int $unit_count,
        array $field_rules,
        string $coupon_code,
        float $addons_total = 0,
        float $time_discount = 0,
        int $user_id = 0,
        int $reservation_id = 0
    ): array {
        $rules = self::get_discount_rules( $calendar_id, $field_rules );
        $pct = self::get_discount_percent( $unit_count, $rules );

        if (
            ! is_finite( $time_discount )
            || $time_discount < 0
            || $time_discount > $subtotal
        ) {
            throw new InvalidArgumentException(
                'مبلغ تخفیف زمانی معتبر نیست.'
            );
        }

        $time_discount = round( $time_discount, 2 );
        $after_time = max( 0, $subtotal - $time_discount );
        $multi_disc = round( $after_time * $pct / 100, 2 );
        $after_multi = max( 0, $after_time - $multi_disc );

        $coupon_disc = 0;
        $coupon_label = '';
        $coupon_valid = false;
        $coupon_msg = '';
        $coupon_code = GFCB_Coupons::normalize( $coupon_code );

        $GLOBALS['gfcb_last_coupon_id'] = 0;

        if ( $coupon_code !== '' ) {
            $check = GFCB_Coupons::validate(
                $coupon_code,
                $subtotal,
                $calendar_id,
                $user_id,
                $reservation_id
            );

            if ( ! empty( $check['context_error'] ) ) {
                return self::time_discount_pricing_error(
                    'بازقیمت‌گذاری کوپن سفارش ممکن نیست: '
                        . $check['message']
                );
            }

            if ( $check['valid'] ) {
                $coupon = $check['coupon'];
                $stackable = (int) $coupon->stackable === 1;

                if ( $stackable ) {
                    $coupon_disc = GFCB_Coupons::calc_discount(
                        $coupon,
                        $after_multi
                    );
                } else {
                    $coupon_only = GFCB_Coupons::calc_discount(
                        $coupon,
                        $subtotal
                    );

                    if ( $coupon_only >= $time_discount + $multi_disc ) {
                        $coupon_disc = $coupon_only;
                        $time_discount = 0;
                        $multi_disc = 0;
                        $pct = 0;
                        $after_multi = $subtotal;
                    } else {
                        $coupon_disc = 0;
                    }
                }

                $coupon_valid = ( $coupon_disc > 0 || $stackable );
                $coupon_msg = $coupon_valid
                    ? 'کد تخفیف اعمال شد.'
                    : (
                        $time_discount > 0
                            ? 'تخفیف‌های خودکار بیشتر از این کد است و اعمال شدند.'
                            : 'تخفیف حجمی بیشتر از این کد است و اعمال شد.'
                    );

                $coupon_label = $coupon->type === 'percent'
                    ? ( (int) $coupon->amount . '٪' )
                    : ( number_format_i18n( $coupon->amount ) . ' تومان' );

                $GLOBALS['gfcb_last_coupon_id'] = $coupon_valid
                    ? (int) $coupon->id
                    : 0;
            } else {
                $coupon_msg = $check['message'];
            }
        }

        $pre_tax_total = max( 0, $after_multi - $coupon_disc );
        $addons_total = max( 0, (float) $addons_total );
        $taxable = $pre_tax_total + $addons_total;

        $tax = self::get_tax_settings();
        $tax_amount = 0;

        if ( $tax['enabled'] && $tax['percent'] > 0 ) {
            $tax_amount = round( $taxable * $tax['percent'] / 100, 2 );
        }

        $grand_total = $taxable + $tax_amount;

        return [
            'time_discount_amount' => $time_discount,
            'discount_percent' => $pct,
            'discount_amount' => $multi_disc,
            'coupon_code' => $coupon_valid ? $coupon_code : '',
            'coupon_valid' => $coupon_valid,
            'coupon_message' => $coupon_msg,
            'coupon_amount' => $coupon_disc,
            'coupon_label' => $coupon_label,
            'pre_tax_total' => $pre_tax_total,
            'addons_total' => $addons_total,
            'tax_enabled' => $tax['enabled'],
            'tax_percent' => $tax['percent'],
            'tax_amount' => $tax_amount,
            'total' => $grand_total,
        ];
    }

    /**
     * تعیین قیمت واحد یک آیتم با منطق مشترک:
     * 1) price_json پله‌ای اختصاصی واحد
     * 2) price تک‌قیمتی اختصاصی واحد
     * 3) قیمت پایه بر اساس حالت تقویم
     */
    private static function resolve_unit_price( object $cal, ?object $row, int $users, string $price_mode, ?int $tier_index = null ): array {
        $pj = ( $row && isset( $row->price_json ) && $row->price_json !== null )
            ? GFCB_DB::sanitize_price_json( $row->price_json )
            : [];

        if ( ! empty( $pj ) ) {
            // در حالت پله‌ای، اگر tier_index معتبر داریم باید همان پله‌ی انتخاب‌شده مبنا باشد؛
            // نه صرفاً match بر اساس users. این مخصوصاً برای موجودی shared مهم است.
            $gt = null;
            if ( $price_mode === 'tiered' ) {
                $gt = self::resolve_tier( (int) $cal->id, $tier_index, $users );
            }

            if ( $gt !== null ) {
                $t = self::tier_in_json_by_pair( $pj, (int) $gt['min'], (int) $gt['max'] );
            } else {
                $t = self::match_tier_in( $pj, $users );
            }

            // اگر برای پله‌ی انتخاب‌شده override وجود ندارد، قیمت از پله‌ی اصلی تقویم می‌آید.
            // price_json ممکن است فقط برای موجودی بعضی پله‌ها override داشته باشد.
            if ( $t === null ) {
                if ( $price_mode === 'tiered' ) {
                    $fallback = $gt !== null ? (float) $gt['price'] : 0;
                    return [
                        'price'  => $fallback,
                        'valid'  => $fallback > 0,
                        'custom' => false,
                    ];
                }

                return [
                    'price'  => 0,
                    'valid'  => false,
                    'custom' => true,
                ];
            }

            // اگر این پله قیمت اختصاصی دارد، همان را بگیر.
            if ( array_key_exists( 'price', $t ) && $t['price'] !== null && $t['price'] !== '' ) {
                return [
                    'price'  => (float) $t['price'],
                    'valid'  => true,
                    'custom' => true,
                ];
            }

            // اگر این پله فقط موجودی override دارد، قیمت از پله‌ی اصلی تقویم می‌آید.
            if ( $gt === null ) {
                $gt = self::match_user_tier( (int) $cal->id, $users );
            }

            return [
                'price'  => $gt !== null ? (float) $gt['price'] : max( 0, (float) $cal->default_price ),
                'valid'  => true,
                'custom' => true,
            ];
        }

        if ( $row && isset( $row->price ) && $row->price !== null ) {
            return [
                'price'  => max( 0, (float) $row->price ),
                'valid'  => true,
                'custom' => true,
            ];
        }

        if ( $price_mode === 'tiered' ) {
            $gt = self::resolve_tier(
                (int) $cal->id,
                $tier_index,
                $users
            );

            if ( $gt === null ) {
                return [
                    'price'  => 0,
                    'valid'  => false,
                    'custom' => false,
                ];
            }

            return [
                'price'  => (float) $gt['price'],
                'valid'  => true,
                'custom' => false,
            ];
        }

        return [
            'price'  => max( 0, (float) $cal->default_price ),
            'valid'  => true,
            'custom' => false,
        ];
    }

    /**
     * قیمت اختصاصی یک اسلات از ستون slot_prices.
     *
     * مقدار هر اسلات می‌تواند:
     * - عدد ثابت
     * - آرایه پله‌ای [{min,max,price,inventory?}, ...]
     */
    /**
     * قیمت مؤثر یک اسلات پس از اعمال ضریب مدت.
     */
    public static function hourly_slot_price(
        object $calendar,
        ?object $row,
        string $slot,
        int $users,
        string $price_mode,
        ?int $tier_index = null
    ): array {
        $tier = $price_mode === 'tiered'
            ? self::resolve_tier(
                (int) $calendar->id,
                $tier_index,
                $users
            )
            : null;

        if (
            $price_mode === 'tiered'
            && $tier === null
        ) {
            return [
                'price'  => 0.0,
                'valid'  => false,
                'custom' => false,
            ];
        }

        $override = self::slot_price_override(
            $row,
            $slot,
            $users,
            $tier
        );

        if ( $override === false ) {
            return [
                'price'  => 0.0,
                'valid'  => false,
                'custom' => true,
            ];
        }

        $rate = $override !== null
            ? [
                'price'  => (float) $override,
                'valid'  => true,
                'custom' => true,
            ]
            : self::resolve_unit_price(
                $calendar,
                $row,
                $users,
                $price_mode,
                $tier_index
            );

        $minutes = GFCB_Hourly_Time::duration(
            [],
            $calendar
        );

        return [
            'price' => round(
                (float) $rate['price'] * $minutes / 60,
                2
            ),
            'valid' => (bool) $rate['valid'],
            'custom' => (bool) $rate['custom'],
        ];
    }

    private static function slot_price_override( ?object $row, string $slot, int $users, ?array $gtier = null ) {
        if ( ! $row || ! isset( $row->slot_prices ) || $row->slot_prices === null ) {
            return null;
        }

        $map = json_decode( (string) $row->slot_prices, true );

        if ( ! is_array( $map ) || ! array_key_exists( $slot, $map ) ) {
            return null;
        }

        $val = $map[ $slot ];

        if ( is_array( $val ) ) {
            $is_list = ( array_keys( $val ) === range( 0, count( $val ) - 1 ) );

            // آبجکت fixed {price, inventory}
            if ( ! $is_list && ( array_key_exists( 'price', $val ) || array_key_exists( 'inventory', $val ) ) ) {
                if ( array_key_exists( 'price', $val ) && $val['price'] !== '' && $val['price'] !== null ) {
                    return max( 0, (float) $val['price'] );
                }
                return null; // فقط موجودی داشت؛ قیمت اختصاصی نداریم
            }

            $pj = GFCB_DB::sanitize_price_json( $val );

            if ( empty( $pj ) ) {
                return null;
            }

            $t = $gtier !== null
                ? self::tier_in_json_by_pair(
                    $pj,
                    (int) $gtier['min'],
                    (int) $gtier['max']
                )
                : self::match_tier_in(
                    $pj,
                    $users
                );

            if ( $t === null ) {
                return $gtier !== null
                    ? null
                    : false;
            }

            if (
                ! array_key_exists( 'price', $t )
                || $t['price'] === null
                || $t['price'] === ''
            ) {
                return null;
            }

            return max(
                0.0,
                (float) $t['price']
            );
        }

        if ( $val === '' || $val === null ) {
            return null;
        }

        return max( 0, (float) $val );
    }

    /**
     * محاسبه قیمت رزرو روزانه.
     *
     * fixed:
     *   قیمت خط = قیمت واحد × تعداد افراد
     *   qty همان تعداد افراد است.
     *
     * tiered:
     *   قیمت خط = قیمت پله انتخاب‌شده
     *   qty همیشه ۱ است.
     */
    public static function calculate(
        int $calendar_id,
        array $gdates,
        int $qty = 1,
        array $field_rules = [],
        string $coupon_code = '',
        int $users = 1,
        ?int $tier_index = null,
        array $addon_ids = [],
        int $user_id = 0,
        int $reservation_id = 0,
        array $addon_quantities = []
    ): array {
        $gdates = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $gdates ) ) ) );

        $cal = GFCB_DB::get_calendar( $calendar_id );
        $price_mode = self::get_price_mode( $calendar_id );

        if ( $price_mode === 'tiered' ) {
            $qty   = 1;
            $users = max( 1, absint( $users ) );
        } else {
            $qty   = max( 1, min( GFCB_MAX_QTY, absint( $qty ) ) );
            $users = $qty;
        }

        $items = [];
        $subtotal = 0;
        $valid = true;

        $tier = ( $price_mode === 'tiered' ) ? self::resolve_tier( $calendar_id, $tier_index, $users ) : null;
        $tier_label = $tier ? ( $tier['min'] . ' تا ' . $tier['max'] . ' نفر' ) : '';

        if ( $cal && ! empty( $gdates ) ) {
            $min = min( $gdates );
            $max = max( $gdates );
            $day_rows = GFCB_DB::get_days( $calendar_id, $min, $max );

            foreach ( $gdates as $g ) {
                $row = $day_rows[ $g ] ?? null;
                $active = $row ? (bool) $row->is_active : true;

                if ( ! $active ) {
                    continue;
                }

                $u = self::resolve_unit_price( $cal, $row, $users, $price_mode, $tier_index );

                if ( ! $u['valid'] ) {
                    $valid = false;
                    break;
                }

                $line = ( $price_mode === 'tiered' )
                    ? $u['price']
                    : ( $u['price'] * $qty );

                $items[] = [
                    'gdate'      => $g,
                    'price'      => $u['price'],
                    'line_total' => $line,
                    'custom'     => $u['custom'],
                ];

                $subtotal += $line;
            }
        }

        if ( ! $valid ) {
            $items = [];
            $subtotal = 0;
        }

        $time_quote = self::quote_saved_time_discounts(
            $calendar_id,
            $items,
            (float) $subtotal
        );

        if ( is_wp_error( $time_quote ) ) {
            return self::time_discount_pricing_error(
                $time_quote->get_error_message()
            );
        }

        $subtotal = $time_quote['subtotal'];

        $addons = GFCB_Addons::compute_selected(
            $addon_ids, $calendar_id, max( 1, (int) $users ), count( $items ), 'unit', $addon_quantities
        );
        if ( is_wp_error( $addons ) ) {
            return self::time_discount_pricing_error( $addons->get_error_message() );
        }

        $dt = self::apply_discounts_and_tax(
            $calendar_id,
            $subtotal,
            count( $items ),
            $field_rules,
            $coupon_code,
            $addons['total'],
            $time_quote['amount'],
            $user_id,
            $reservation_id
        );
        

        $items = $dt['time_discount_amount'] > 0
            ? $time_quote['items']
            : $items;

        return array_merge( [
            'items'      => $items,
            'days_count' => count( $items ),
            'qty'        => $qty,
            'users'      => $users,
            'price_mode' => $price_mode,
            'tier_valid' => ( $price_mode === 'tiered' ) ? ( $tier !== null ) : true,
            'tier_label' => $tier_label,
            'subtotal'   => $subtotal,
            'time_discount_items' => $dt['time_discount_amount'] > 0
                ? $time_quote['applied']
                : [],
            'time_discount_revision' => $time_quote['revision'],
            'time_discount_active' => $time_quote['has_active'],
            'addon_items' => $addons['items'],
            'addons_total' => $addons['total'],
        ], $dt );
    }

    /**
     * محاسبه قیمت رزرو ساعتی.
     *
     * اولویت قیمت اسلات:
     * 1) قیمت اختصاصی همان اسلات از slot_prices
     * 2) قیمت/پله اختصاصی روز × ضریب اسلات
     * 3) قیمت پایه تقویم/پله سراسری × ضریب اسلات
     */
    public static function calculate_slots(
        int $calendar_id,
        array $slots,
        int $qty = 1,
        array $field_rules = [],
        string $coupon_code = '',
        int $users = 1,
        ?int $tier_index = null,
        array $addon_ids = [],
        bool $check_booking_time = false,
        int $user_id = 0,
        int $reservation_id = 0,
        array $addon_quantities = []
    ): array {
        $cal = GFCB_DB::get_calendar( $calendar_id );

        $price_mode = self::get_price_mode(
            $calendar_id
        );

        $slot_minutes = $cal
            ? GFCB_Hourly_Time::duration(
                [],
                $cal
            )
            : 60;

        if ( $price_mode === 'tiered' ) {
            $qty = 1;
            $users = max(
                1,
                absint( $users )
            );
        } else {
            $qty = max(
                1,
                min(
                    GFCB_MAX_QTY,
                    absint( $qty )
                )
            );

            $users = $qty;
        }

        $selection = $cal
            ? GFCB_Hourly_Time::validate_selection(
                $cal,
                $slots,
                $check_booking_time
            )
            : new WP_Error(
                'hourly_calendar_missing',
                'تقویم ساعتی یافت نشد.'
            );

        $selection_error = is_wp_error( $selection )
            ? $selection->get_error_message()
            : '';

        $clean = is_wp_error( $selection )
            ? []
            : $selection;

        $day_rows = [];

        if ( $cal && ! empty( $clean ) ) {
            $gdates = array_map(
                fn( $s ) => $s['gdate'],
                $clean
            );

            $day_rows = GFCB_DB::get_days(
                $calendar_id,
                min( $gdates ),
                max( $gdates )
            );
        }

        $items = [];
        $subtotal = 0;
        $valid = $selection_error === '';

        $tier = $price_mode === 'tiered'
            ? self::resolve_tier(
                $calendar_id,
                $tier_index,
                $users
            )
            : null;

        $tier_label = $tier
            ? $tier['min'] . ' تا ' . $tier['max'] . ' نفر'
            : '';

        foreach ( $clean as $s ) {
            $row = $day_rows[ $s['gdate'] ] ?? null;
            $active = $row
                ? (bool) $row->is_active
                : true;

            if (
                ! $cal
                || ! $active
                || GFCB_DB::slot_is_disabled(
                    $row,
                    $s['slot']
                )
            ) {
                $valid = false;
                $selection_error = 'یکی از روزها یا ساعت‌های انتخاب‌شده غیرفعال است.';
                break;
            }

            $resolved_price = self::hourly_slot_price(
                $cal,
                $row,
                $s['slot'],
                $users,
                $price_mode,
                $tier_index
            );

            if ( ! $resolved_price['valid'] ) {
                $valid = false;
                $selection_error = 'قیمت یکی از ساعت‌ها برای پله انتخاب‌شده معتبر نیست.';
                break;
            }

            $unit_price = $resolved_price['price'];
            $custom = $resolved_price['custom'];

            $line = $price_mode === 'tiered'
                ? $unit_price
                : $unit_price * $qty;

            $items[] = [
                'gdate'      => $s['gdate'],
                'slot'       => $s['slot'],
                'price'      => $unit_price,
                'line_total' => $line,
                'custom'     => $custom,
            ];

            $subtotal += $line;
        }

        if ( ! $valid ) {
            $items = [];
            $subtotal = 0;
        }

        $time_quote = self::quote_saved_time_discounts(
            $calendar_id,
            $items,
            (float) $subtotal
        );

        if ( is_wp_error( $time_quote ) ) {
            return self::time_discount_pricing_error(
                $time_quote->get_error_message()
            );
        }

        $subtotal = $time_quote['subtotal'];

        $selected_minutes = count( $items )
            * $slot_minutes;

        $hours_count = $selected_minutes / 60;

        $addons = GFCB_Addons::compute_selected(
            $addon_ids,
            $calendar_id,
            $users,
            $hours_count,
            'hour',
            $addon_quantities
        );
        if ( is_wp_error( $addons ) ) {
            return self::time_discount_pricing_error( $addons->get_error_message() );
        }

        $completed_hours = intdiv(
            $selected_minutes,
            60
        );

        $dt = self::apply_discounts_and_tax(
            $calendar_id,
            $subtotal,
            $completed_hours,
            $field_rules,
            $coupon_code,
            $addons['total'],
            $time_quote['amount'],
            $user_id,
            $reservation_id
        );

        $items = $dt['time_discount_amount'] > 0
            ? $time_quote['items']
            : $items;

        return array_merge(
            [
                'items'            => $items,
                'slots_count'      => count( $items ),
                'slot_minutes'     => $slot_minutes,
                'duration_minutes' => $selected_minutes,
                'hours_count'      => $hours_count,
                'qty'              => $qty,
                'users'            => $users,
                'price_mode'       => $price_mode,
                'selection_valid'  => $valid && ! empty( $items ),
                'selection_error'  => $selection_error,
                'tier_valid'       => $price_mode === 'tiered'
                    ? $tier !== null
                    : true,
                'tier_label'       => $tier_label,
                'subtotal'         => $subtotal,
                'time_discount_items' => $dt['time_discount_amount'] > 0
                    ? $time_quote['applied']
                    : [],
                'time_discount_revision' => $time_quote['revision'],
                'time_discount_active' => $time_quote['has_active'],
                'addon_items'      => $addons['items'],
                'addons_total'     => $addons['total'],
            ],
            $dt
        );
    }

    /**
     * دریافت پله‌های قیمتی تعداد کاربر یک تقویم.
     *
     * ساختار هر پله:
     * [
     *   'min' => int,
     *   'max' => int,
     *   'price' => float,
     *   'inventory' => int? // اختیاری، برای حالت per_tier
     * ]
     */
    public static function get_user_tiers( int $calendar_id ): array {
        $cal = GFCB_DB::get_calendar( $calendar_id );

        if ( ! $cal || empty( $cal->user_tiers ) ) {
            return [];
        }

        $tiers = json_decode( $cal->user_tiers, true );

        return GFCB_DB::sanitize_user_tiers( is_array( $tiers ) ? $tiers : [] );
    }

    /** پله‌ی منطبق با تعداد کاربر در پله‌های سراسری تقویم */
    public static function match_user_tier( int $calendar_id, int $users ): ?array {
        return self::match_tier_in( self::get_user_tiers( $calendar_id ), $users );
    }

    /** اندیس پله‌ی منطبق با تعداد کاربر در پله‌های سراسری تقویم */
    public static function match_user_tier_index( int $calendar_id, int $users ): ?int {
        $tiers = self::get_user_tiers( $calendar_id );

        foreach ( $tiers as $i => $t ) {
            if ( $users >= (int) $t['min'] && $users <= (int) $t['max'] ) {
                return (int) $i;
            }
        }

        return null;
    }

    /** پله‌ی منطبق با تعداد کاربر در یک آرایه‌ی پله‌ای دلخواه */
    public static function match_tier_in( array $tiers, int $users ): ?array {
        foreach ( $tiers as $t ) {
            if ( $users >= (int) $t['min'] && $users <= (int) $t['max'] ) {
                return $t;
            }
        }

        return null;
    }
    
    /**
     * پله‌ی سراسری منتخب: اگر اندیس معتبر باشد بر اساس اندیس، در غیر این صورت بر اساس تعداد نفر.
     */
    public static function resolve_tier( int $calendar_id, ?int $tier_index, int $users ): ?array {
        $tiers = self::get_user_tiers( $calendar_id );
        if ( empty( $tiers ) ) { return null; }
        if ( $tier_index !== null && isset( $tiers[ $tier_index ] ) ) { return $tiers[ $tier_index ]; }
        return self::match_tier_in( $tiers, $users );
    }

    /** یافتن پله در یک price_json بر اساس جفت (min,max). */
    public static function tier_in_json_by_pair( array $tiers, int $min, int $max ): ?array {
        foreach ( $tiers as $t ) {
            if ( (int) $t['min'] === $min && (int) $t['max'] === $max ) { return $t; }
        }
        return null;
    }

    /** سقف تعداد کاربر بر اساس بزرگ‌ترین max در پله‌ها */
    public static function max_users( int $calendar_id ): int {
        $tiers = self::get_user_tiers( $calendar_id );
        $max = 0;

        foreach ( $tiers as $t ) {
            $max = max( $max, (int) $t['max'] );
        }

        return $max;
    }

    /**
     * محاسبه قیمت رزرو دوره‌ای (هفتگی/ماهانه).
     *
     * fixed:
     *   قیمت خط = قیمت واحد × تعداد افراد
     *
     * tiered:
     *   قیمت خط = قیمت پله انتخاب‌شده
     *   هر دوره فقط ۱ واحد از موجودی مربوطه مصرف می‌کند.
     */
    public static function calculate_period(
        int $calendar_id,
        array $anchors,
        int $users = 1,
        array $field_rules = [],
        string $coupon_code = '',
        ?int $tier_index = null,
        array $addon_ids = [],
        int $user_id = 0,
        int $reservation_id = 0,
        array $addon_quantities = []
    ): array {
        $anchors = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $anchors ) ) ) );
        $users   = max( 1, absint( $users ) );

        $cal = GFCB_DB::get_calendar( $calendar_id );
        $price_mode = self::get_price_mode( $calendar_id );

        $qty = ( $price_mode === 'tiered' ) ? 1 : $users;

        $items = [];
        $subtotal = 0;
        $valid = true;

        $tier = ( $price_mode === 'tiered' ) ? self::resolve_tier( $calendar_id, $tier_index, $users ) : null;
        $tier_label = $tier ? ( $tier['min'] . ' تا ' . $tier['max'] . ' نفر' ) : '';
        $unit_price = 0;

        $overrides = ( $cal && ! empty( $anchors ) )
            ? GFCB_DB::get_period_overrides( $calendar_id, $anchors )
            : [];

        if ( $cal && ! empty( $anchors ) ) {
            foreach ( $anchors as $a ) {
                $ov = $overrides[ $a ] ?? null;

                if ( $ov && (int) $ov->is_active === 0 ) {
                    continue;
                }

                $u = self::resolve_unit_price( $cal, $ov, $users, $price_mode, $tier_index );
                if ( ! $u['valid'] ) {
                    $valid = false;
                    break;
                }

                $line = ( $price_mode === 'tiered' )
                    ? $u['price']
                    : ( $u['price'] * $users );

                if ( $unit_price <= 0 ) {
                    $unit_price = $u['price'];
                }

                $items[] = [
                    'anchor'     => $a,
                    'price'      => $u['price'],
                    'line_total' => $line,
                    'custom'     => $u['custom'],
                ];

                $subtotal += $line;
            }
        }

        if ( ! $valid ) {
            $items = [];
            $subtotal = 0;
        }

        $addons = GFCB_Addons::compute_selected(
            $addon_ids, $calendar_id, max( 1, (int) $users ), count( $items ), 'unit', $addon_quantities
        );
        if ( is_wp_error( $addons ) ) {
            return self::time_discount_pricing_error( $addons->get_error_message() );
        }

        $dt = self::apply_discounts_and_tax(
            $calendar_id,
            $subtotal,
            count( $items ),
            $field_rules,
            $coupon_code,
            $addons['total'],
            0,
            $user_id,
            $reservation_id
        );

        return array_merge( [
            'items'         => $items,
            'periods_count' => count( $items ),
            'qty'           => $qty,
            'users'         => $users,
            'price_mode'    => $price_mode,
            'tier_valid'    => ( $price_mode === 'tiered' ) ? ( $tier !== null ) : true,
            'tier_label'    => $tier_label,
            'unit_price'    => $unit_price,
            'subtotal'   => $subtotal,
            'addon_items' => $addons['items'],
            'addons_total' => $addons['total'],
        ], $dt );
    }
}