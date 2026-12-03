<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GFCB_Hourly_Time {

    public static function settings( object $calendar ): array {
        $extra = GFCB_DB::get_extra_settings(
            (int) $calendar->id
        );

        return [
            'show_prices' => ! array_key_exists(
                'hourly_show_prices',
                $extra
            ) || ! empty( $extra['hourly_show_prices'] ),

            'time_display' => (
                $extra['hourly_time_display'] ?? 'start'
            ) === 'range' ? 'range' : 'start',
        ];
    }

    public static function duration(
        array $items,
        object $calendar
    ): int {
        $saved = (int) (
            $items['slot_minutes'] ?? 0
        );

        if ( in_array( $saved, [ 30, 60 ], true ) ) {
            return $saved;
        }

        $current = (int) (
            $calendar->slot_minutes ?? 60
        );

        return in_array(
            $current,
            [ 30, 60 ],
            true
        ) ? $current : 60;
    }

    public static function validate_selection(
        object $calendar,
        array $slots,
        bool $check_booking_time = false
    ): array|WP_Error {
        if (
            (string) ( $calendar->type ?? '' ) !== 'hourly'
            || (
                $check_booking_time
                && (int) ( $calendar->is_active ?? 0 ) !== 1
            )
        ) {
            return new WP_Error(
                'hourly_calendar_unavailable',
                'تقویم ساعتی موردنظر در دسترس نیست.'
            );
        }

        if ( empty( $slots ) ) {
            return new WP_Error(
                'hourly_selection_empty',
                'حداقل یک ساعت معتبر انتخاب کنید.'
            );
        }

        $grid = GFCB_Jalali::build_slots(
            (int) $calendar->open_hour,
            (int) $calendar->close_hour,
            self::duration( [], $calendar )
        );

        $allowed = array_fill_keys(
            array_column( $grid, 'start' ),
            true
        );

        $timezone = wp_timezone();
        $now = time();
        $deadline = null;

        if (
            $check_booking_time
            && ! empty( $calendar->booking_until )
        ) {
            $until_time = (string) (
                $calendar->booking_until_time ?? ''
            );

            if ( $until_time === '' ) {
                $until_time = '23:59:59';

            } elseif (
                preg_match(
                    '/^\d{2}:\d{2}$/',
                    $until_time
                )
            ) {
                $until_time .= ':00';
            }

            $deadline_text = (string) $calendar->booking_until
                . ' '
                . $until_time;

            if (
                ! preg_match(
                    '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                    $deadline_text
                )
            ) {
                return new WP_Error(
                    'hourly_deadline_invalid',
                    'تنظیم مهلت رزرو تقویم معتبر نیست.'
                );
            }

            $deadline = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $deadline_text,
                $timezone
            );

            if (
                ! $deadline
                || $deadline->format( 'Y-m-d H:i:s' )
                    !== $deadline_text
            ) {
                return new WP_Error(
                    'hourly_deadline_invalid',
                    'تنظیم مهلت رزرو تقویم معتبر نیست.'
                );
            }
        }

        $offdays_raw = (string) (
            $calendar->weekly_offdays ?? ''
        );

        $offdays = $offdays_raw !== ''
            ? array_map(
                'intval',
                explode( ',', $offdays_raw )
            )
            : [];

        $out = [];

        foreach ( $slots as $item ) {
            if ( ! is_array( $item ) ) {
                return new WP_Error(
                    'hourly_unit_invalid',
                    'ساختار یکی از ساعت‌های انتخاب‌شده معتبر نیست.'
                );
            }

            $gdate = $item['gdate'] ?? null;
            $slot = $item['slot'] ?? null;

            if (
                ! is_string( $gdate )
                || ! is_string( $slot )
                || ! preg_match(
                    '/^\d{4}-\d{2}-\d{2}$/',
                    $gdate
                )
                || ! isset( $allowed[ $slot ] )
            ) {
                return new WP_Error(
                    'hourly_grid_mismatch',
                    'یکی از ساعت‌ها با بازه فعالیت یا طول اسلات تقویم مطابقت ندارد.'
                );
            }

            if (
                ! checkdate(
                    (int) substr( $gdate, 5, 2 ),
                    (int) substr( $gdate, 8, 2 ),
                    (int) substr( $gdate, 0, 4 )
                )
            ) {
                return new WP_Error(
                    'hourly_date_invalid',
                    'یکی از تاریخ‌های انتخاب‌شده معتبر نیست.'
                );
            }

            $start_text = $gdate . ' ' . $slot;

            $start = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $start_text,
                $timezone
            );

            if (
                ! $start
                || $start->format( 'Y-m-d H:i:s' )
                    !== $start_text
            ) {
                return new WP_Error(
                    'hourly_datetime_invalid',
                    'تاریخ یا ساعت انتخاب‌شده معتبر نیست.'
                );
            }

            $weekday = (
                (int) $start->format( 'w' ) + 1
            ) % 7;

            if (
                in_array(
                    $weekday,
                    $offdays,
                    true
                )
            ) {
                return new WP_Error(
                    'hourly_weekly_offday',
                    'یکی از ساعت‌ها در روز تعطیل هفتگی تقویم قرار دارد.'
                );
            }

            if ( $check_booking_time ) {
                if ( $start->getTimestamp() <= $now ) {
                    return new WP_Error(
                        'hourly_start_passed',
                        'زمان شروع یکی از ساعت‌های انتخاب‌شده گذشته است.'
                    );
                }

                if (
                    $deadline
                    && $start->getTimestamp()
                        > $deadline->getTimestamp()
                ) {
                    return new WP_Error(
                        'hourly_after_deadline',
                        'یکی از ساعت‌ها خارج از مهلت مجاز رزرو است.'
                    );
                }
            }

            $out[ $gdate . '|' . $slot ] = [
                'gdate' => $gdate,
                'slot'  => $slot,
            ];

            if ( count( $out ) > GFCB_MAX_DAYS ) {
                return new WP_Error(
                    'hourly_selection_limit',
                    'تعداد ساعت‌های انتخاب‌شده بیش از سقف مجاز است.'
                );
            }
        }

        return array_values( $out );
    }

    public static function snapshot_items(
        array $items,
        object $calendar
    ): array {
        if (
            (string) ( $calendar->type ?? '' )
            === 'hourly'
        ) {
            $items['slot_minutes'] = self::duration(
                [],
                $calendar
            );
        }

        return $items;
    }

    public static function capacity_tier(
        object $reservation,
        object $calendar
    ): ?int {
        if (
            GFCB_Pricing::get_price_mode(
                (int) $calendar->id
            ) !== 'tiered'
        ) {
            return null;
        }

        if (
            isset( $reservation->tier_index )
            && $reservation->tier_index !== ''
        ) {
            return (int) $reservation->tier_index;
        }

        return GFCB_Pricing::match_user_tier_index(
            (int) $calendar->id,
            max(
                1,
                (int) (
                    $reservation->users_count ?? 1
                )
            )
        );
    }

    public static function time_label(
        array $slot,
        int $minutes,
        string $display
    ): string {
        $start = substr(
            (string) ( $slot['start'] ?? '' ),
            0,
            5
        );

        if ( $display !== 'range' ) {
            return $start;
        }

        $end = substr(
            (string) ( $slot['end'] ?? '' ),
            0,
            5
        );

        if ( $minutes === 60 ) {
            return (int) substr( $start, 0, 2 )
                . '-'
                . (int) substr( $end, 0, 2 );
        }

        return $start . '-' . $end;
    }

    private static function reservation_rows(
        int $calendar_id,
        bool $lock = false
    ): \Generator {
        global $wpdb;

        $table = GFCB_DB::reservations_table();
        $cursor = 0;

        do {
            $sql = $wpdb->prepare(
                "SELECT id, items
                 FROM {$table}
                 WHERE calendar_id = %d
                   AND id > %d
                 ORDER BY id ASC
                 LIMIT 200",
                $calendar_id,
                $cursor
            );

            if ( $lock ) {
                $sql .= ' FOR UPDATE';
            }

            $rows = $wpdb->get_results( $sql );

            if ( ! is_array( $rows ) ) {
                throw new RuntimeException(
                    'خواندن مدت رزروهای قبلی ناموفق بود.'
                );
            }

            foreach ( $rows as $row ) {
                $cursor = (int) $row->id;
                yield $row;
            }

        } while ( count( $rows ) === 200 );
    }

    public static function needs_snapshot(
        int $calendar_id
    ): bool {
        foreach (
            self::reservation_rows( $calendar_id )
            as $row
        ) {
            $items = json_decode(
                (string) $row->items,
                true
            );

            if (
                ! is_array( $items )
                || ! in_array(
                    (int) (
                        $items['slot_minutes'] ?? 0
                    ),
                    [ 30, 60 ],
                    true
                )
            ) {
                return true;
            }
        }

        return false;
    }

    public static function save_calendar_row(
        int $calendar_id,
        array $fields,
        bool $confirm_legacy = false
    ): bool {
        global $wpdb;

        $calendars = GFCB_DB::calendars_table();
        $reservations = GFCB_DB::reservations_table();
        $bookings = GFCB_DB::bookings_table();

        if (
            false === $wpdb->query(
                'START TRANSACTION'
            )
        ) {
            return false;
        }

        try {
            $calendar = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$calendars}
                     WHERE id = %d
                     FOR UPDATE",
                    $calendar_id
                )
            );

            if ( ! $calendar ) {
                throw new RuntimeException(
                    'تقویم هنگام ذخیره یافت نشد.'
                );
            }

            $old_minutes = self::duration(
                [],
                $calendar
            );

            $new_minutes = (int) (
                $fields['slot_minutes']
                ?? $old_minutes
            );

            if (
                (string) $calendar->type === 'hourly'
                && $new_minutes !== $old_minutes
            ) {
                $orphans = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(*)
                         FROM {$bookings} AS b
                         LEFT JOIN {$reservations} AS r
                            ON r.id = b.entry_id
                         WHERE b.calendar_id = %d
                           AND b.status = 'confirmed'
                           AND b.slot_start IS NOT NULL
                           AND r.id IS NULL",
                        $calendar_id
                    )
                );

                if ( $orphans === null ) {
                    throw new RuntimeException(
                        'بررسی ارتباط رزروهای قبلی ناموفق بود.'
                    );
                }

                if ( (int) $orphans > 0 ) {
                    throw new RuntimeException(
                        'رزرو قطعی فاقد سفارش مرتبط وجود دارد؛ تغییر طول واحد بدون تعیین مدت واقعی آن مجاز نیست.'
                    );
                }

                foreach (
                    self::reservation_rows(
                        $calendar_id,
                        true
                    )
                    as $reservation
                ) {
                    $items = json_decode(
                        (string) $reservation->items,
                        true
                    );

                    if ( ! is_array( $items ) ) {
                        throw new RuntimeException(
                            'اطلاعات یکی از سفارش‌های قبلی معتبر نیست.'
                        );
                    }

                    if (
                        in_array(
                            (int) (
                                $items['slot_minutes'] ?? 0
                            ),
                            [ 30, 60 ],
                            true
                        )
                    ) {
                        continue;
                    }

                    if ( ! $confirm_legacy ) {
                        throw new RuntimeException(
                            'ثبت مدت سفارش‌های قدیمی به تأیید مدیر نیاز دارد.'
                        );
                    }

                    $items['slot_minutes'] = $old_minutes;
                    $encoded = wp_json_encode( $items );

                    if ( false === $encoded ) {
                        throw new RuntimeException(
                            'آماده‌سازی مدت سفارش قبلی ناموفق بود.'
                        );
                    }

                    $saved = $wpdb->update(
                        $reservations,
                        [
                            'items' => $encoded,
                        ],
                        [
                            'id' => (int) $reservation->id,
                        ]
                    );

                    if ( false === $saved ) {
                        throw new RuntimeException(
                            'ذخیره مدت سفارش قبلی ناموفق بود.'
                        );
                    }
                }
            }

            $updated = $wpdb->update(
                $calendars,
                $fields,
                [
                    'id' => $calendar_id,
                ]
            );

            if ( false === $updated ) {
                throw new RuntimeException(
                    'ذخیره تنظیمات تقویم ناموفق بود.'
                );
            }

            if (
                false === $wpdb->query(
                    'COMMIT'
                )
            ) {
                throw new RuntimeException(
                    'نهایی‌کردن تنظیمات تقویم ناموفق بود.'
                );
            }

            return true;

        } catch ( Throwable $throwable ) {
            $wpdb->query( 'ROLLBACK' );

            if (
                class_exists( 'GFCB_Logger' )
            ) {
                GFCB_Logger::error(
                    'calendar',
                    'ذخیره تنظیمات ساعتی ناموفق بود.',
                    [
                        'calendar_id' => $calendar_id,
                        'error' => $throwable->getMessage(),
                    ]
                );
            }

            return false;
        }
    }

    private static function booking_rows(
        int $calendar_id,
        string $from,
        string $to,
        bool $lock = false
    ): array {
        global $wpdb;

        $bookings = GFCB_DB::bookings_table();
        $reservations = GFCB_DB::reservations_table();

        $sql = $wpdb->prepare(
            "SELECT
                b.gdate,
                b.slot_start,
                b.qty,
                b.tier_index,
                b.entry_id,
                r.items AS reservation_items
             FROM {$bookings} AS b
             LEFT JOIN {$reservations} AS r
                ON r.id = b.entry_id
             WHERE b.calendar_id = %d
               AND b.status = 'confirmed'
               AND b.slot_start IS NOT NULL
               AND b.gdate BETWEEN %s AND %s",
            $calendar_id,
            $from,
            $to
        );

        if ( $lock ) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $wpdb->get_results( $sql );

        if ( ! is_array( $rows ) ) {
            throw new RuntimeException(
                'خواندن موجودی ساعتی ناموفق بود.'
            );
        }

        return $rows;
    }

    private static function minute_of_day(
        string $time
    ): int {
        return (
            (int) substr( $time, 0, 2 ) * 60
        ) + (int) substr( $time, 3, 2 );
    }

    private static function peak_usage(
        array $rows,
        object $calendar,
        string $slot,
        int $minutes,
        ?int $tier_index
    ): int {
        $start = self::minute_of_day( $slot );
        $end = $start + $minutes;
        $events = [];

        foreach ( $rows as $row ) {
            $row_tier = $row->tier_index === null
                ? null
                : (int) $row->tier_index;

            if ( $row_tier !== $tier_index ) {
                continue;
            }

            $items = json_decode(
                (string) (
                    $row->reservation_items ?? ''
                ),
                true
            );

            $items = is_array( $items )
                ? $items
                : [];

            $row_start = self::minute_of_day(
                (string) $row->slot_start
            );

            $row_end = $row_start
                + self::duration(
                    $items,
                    $calendar
                );

            $overlap_start = max(
                $start,
                $row_start
            );

            $overlap_end = min(
                $end,
                $row_end
            );

            if (
                $overlap_start >= $overlap_end
            ) {
                continue;
            }

            $qty = max(
                0,
                (int) $row->qty
            );

            $events[ $overlap_start ] = (
                $events[ $overlap_start ] ?? 0
            ) + $qty;

            $events[ $overlap_end ] = (
                $events[ $overlap_end ] ?? 0
            ) - $qty;
        }

        ksort(
            $events,
            SORT_NUMERIC
        );

        $running = 0;
        $peak = 0;

        foreach ( $events as $change ) {
            $running += $change;
            $peak = max(
                $peak,
                $running
            );
        }

        return $peak;
    }

    public static function usage_map(
        int $calendar_id,
        string $from,
        string $to
    ): array {
        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if ( ! $calendar ) {
            return [];
        }

        $rows = self::booking_rows(
            $calendar_id,
            $from,
            $to
        );

        $by_date = [];

        foreach ( $rows as $row ) {
            $by_date[ (string) $row->gdate ][] = $row;
        }

        $minutes = self::duration(
            [],
            $calendar
        );

        $slots = GFCB_Jalali::build_slots(
            (int) $calendar->open_hour,
            (int) $calendar->close_hour,
            $minutes
        );

        $map = [];

        foreach ( $by_date as $gdate => $day_rows ) {
            $tiers = [];

            foreach ( $day_rows as $row ) {
                $key = $row->tier_index === null
                    ? 'null'
                    : (string) (int) $row->tier_index;

                $tiers[ $key ] = $row->tier_index === null
                    ? null
                    : (int) $row->tier_index;
            }

            foreach ( $slots as $slot ) {
                $key = $gdate . ' ' . $slot['start'];

                foreach ( $tiers as $tier_key => $tier ) {
                    $map[ $key ][ $tier_key ] =
                        self::peak_usage(
                            $day_rows,
                            $calendar,
                            (string) $slot['start'],
                            $minutes,
                            $tier
                        );
                }
            }
        }

        return $map;
    }

    public static function used_qty(
        int $calendar_id,
        string $gdate,
        string $slot,
        ?int $tier_index = null,
        ?int $minutes = null,
        bool $lock = false
    ): int {
        global $wpdb;

        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if ( ! $calendar ) {
            return 0;
        }

        if ( $lock ) {
            $table = GFCB_DB::calendars_table();

            $locked_id = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id
                     FROM {$table}
                     WHERE id = %d
                     FOR UPDATE",
                    $calendar_id
                )
            );

            if (
                (int) $locked_id !== $calendar_id
            ) {
                throw new RuntimeException(
                    'قفل‌گذاری تقویم ساعتی ناموفق بود.'
                );
            }
        }

        $duration = in_array(
            $minutes,
            [ 30, 60 ],
            true
        )
            ? $minutes
            : self::duration(
                [],
                $calendar
            );

        return self::peak_usage(
            self::booking_rows(
                $calendar_id,
                $gdate,
                $gdate,
                $lock
            ),
            $calendar,
            $slot,
            $duration,
            $tier_index
        );
    }
}