<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Inventory {

    /**
     * map مصرفِ گرم‌شده برای بازه‌ی جاری (برای حذف N+1 در ساخت تقویم).
     * وقتی warm_* صدا زده شود، confirmed_* به‌جای کوئری تکی از این map می‌خوانند.
     */
    private static array $warm_daily = [];   // [cal][gdate][tier_key] = used
    private static array $warm_slot  = [];   // [cal]["gdate slot"][tier_key] = used
    private static bool  $warm_daily_on = false;
    private static bool  $warm_slot_on  = false;

    /**
     * گرم‌کردن map روزانه/دوره‌ای برای یک بازه (یک کوئری).
     * پس از این، confirmed_qty و confirmed_period_qty از کش می‌خوانند.
     */
    public static function warm_daily_range( int $cal, string $from, string $to ): void {
        self::$warm_daily[ $cal ] = GFCB_DB::usage_tier_map( $cal, $from, $to );
        self::$warm_daily_on = true;
    }

    /**
     * گرم‌کردن map روزانه/دوره‌ای برای مجموعه‌ای از anchorها (هفتگی/ماهانه).
     */
    public static function warm_daily_anchors( int $cal, array $anchors ): void {
        self::$warm_daily[ $cal ] = GFCB_DB::usage_tier_map_for_anchors( $cal, $anchors );
        self::$warm_daily_on = true;
    }

    /**
     * گرم‌کردن map ساعتی برای یک بازه (یک کوئری).
     */
    public static function warm_slot_range( int $cal, string $from, string $to ): void {
        self::$warm_slot[ $cal ] = GFCB_DB::slot_usage_tier_map( $cal, $from, $to );
        self::$warm_slot_on = true;
    }

    /**
     * پاک‌کردن حالت گرم (پس از پایان ساخت تقویم یا هر نوشتن).
     */
    public static function clear_warm(): void {
        self::$warm_daily = [];
        self::$warm_slot = [];
        self::$warm_daily_on = false;
        self::$warm_slot_on = false;
    }

    /**
     * ساخت Snapshot خواندنی موجودی برای داشبورد مدیریتی.
     *
     * این متد هیچ وضعیت یا موجودی‌ای را تغییر نمی‌دهد و صرفاً از
     * همان منطق موجودی تقویم اصلی استفاده می‌کند.
     *
     * خروجی:
     *
     * [
     *     'calendar' => [...],
     *     'from'     => 'Y-m-d',
     *     'to'       => 'Y-m-d',
     *     'rows'     => [
     *         [
     *             'key'        => 'shared یا tier_0',
     *             'tier_index' => null یا int,
     *             'label'      => 'موجودی مشترک یا ۱ تا ۳ نفر',
     *             'cells'      => [...],
     *         ],
     *     ],
     * ]
     *
     * @return array|WP_Error
     */
    public static function occupancy_snapshot(
        int $calendar_id,
        string $from,
        string $to
    ) {
        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if ( ! $calendar ) {
            return new WP_Error(
                'occupancy_calendar_not_found',
                'تقویم موردنظر برای محاسبه اشغال یافت نشد.'
            );
        }

        if (
            ! self::valid_snapshot_date(
                $from
            )
            || ! self::valid_snapshot_date(
                $to
            )
        ) {
            return new WP_Error(
                'occupancy_invalid_date',
                'بازه زمانی نقشه اشغال معتبر نیست.'
            );
        }

        if ( $from > $to ) {
            return new WP_Error(
                'occupancy_invalid_range',
                'تاریخ شروع نقشه اشغال بعد از تاریخ پایان است.'
            );
        }

        $range_days = (
            (int) floor(
                (
                    strtotime( $to . ' 00:00:00' )
                    - strtotime( $from . ' 00:00:00' )
                ) / DAY_IN_SECONDS
            )
        ) + 1;

        if (
            $range_days < 1
            || $range_days > 93
        ) {
            return new WP_Error(
                'occupancy_range_too_large',
                'حداکثر بازه مجاز برای نقشه اشغال ۹۳ روز است.'
            );
        }

        $calendar_type = sanitize_key(
            (string) (
                $calendar->type
                ?? ''
            )
        );

        if (
            ! in_array(
                $calendar_type,
                [
                    'hourly',
                    'daily',
                    'weekly',
                    'monthly',
                ],
                true
            )
        ) {
            return new WP_Error(
                'occupancy_calendar_type_invalid',
                'نوع تقویم برای نقشه اشغال پشتیبانی نمی‌شود.'
            );
        }

        $price_mode = in_array(
            (string) (
                $calendar->price_mode
                ?? 'tiered'
            ),
            [
                'fixed',
                'tiered',
            ],
            true
        )
            ? (string) $calendar->price_mode
            : 'tiered';

        $inventory_mode = in_array(
            (string) (
                $calendar->tier_inventory_mode
                ?? 'shared'
            ),
            [
                'shared',
                'per_tier',
            ],
            true
        )
            ? (string) $calendar->tier_inventory_mode
            : 'shared';

        $tiers = $price_mode === 'tiered'
            ? GFCB_Pricing::get_user_tiers(
                $calendar_id
            )
            : [];

        $row_definitions = self::occupancy_row_definitions(
            $calendar,
            $price_mode,
            $inventory_mode,
            $tiers
        );

        if ( empty( $row_definitions ) ) {
            return new WP_Error(
                'occupancy_rows_empty',
                'ردیف معتبری برای نمایش موجودی تقویم یافت نشد.'
            );
        }

        try {
            if ( $calendar_type === 'hourly' ) {
                self::warm_slot_range(
                    $calendar_id,
                    $from,
                    $to
                );

            } else {
                self::warm_daily_range(
                    $calendar_id,
                    $from,
                    $to
                );
            }

            $rows = [];

            foreach ( $row_definitions as $definition ) {
                $cells = self::occupancy_cells_for_row(
                    $calendar,
                    $calendar_type,
                    $from,
                    $to,
                    $definition
                );

                $rows[] = [
                    'key' => (string) $definition['key'],

                    'tier_index' => $definition['tier_index'],

                    'label' => (string) $definition['label'],

                    'users' => (int) $definition['users'],

                    'cells' => $cells,
                ];
            }

        } finally {
            self::clear_warm();
        }

        return [
            'calendar' => [
                'id'   => (int) $calendar->id,
                'name' => (string) (
                    $calendar->name
                    ?: '#' . (int) $calendar->id
                ),

                'type' => $calendar_type,

                'price_mode' => $price_mode,

                'tier_inventory_mode' => $inventory_mode,

                'default_inventory' => max(
                    0,
                    (int) (
                        $calendar->default_inventory
                        ?? 0
                    )
                ),

                'open_hour' => max(
                    0,
                    min(
                        23,
                        (int) (
                            $calendar->open_hour
                            ?? 8
                        )
                    )
                ),

                'close_hour' => max(
                    1,
                    min(
                        24,
                        (int) (
                            $calendar->close_hour
                            ?? 18
                        )
                    )
                ),

                'slot_minutes' => in_array(
                    (int) (
                        $calendar->slot_minutes
                        ?? 60
                    ),
                    [
                        30,
                        60,
                    ],
                    true
                )
                    ? (int) $calendar->slot_minutes
                    : 60,
            ],

            'from' => $from,
            'to'   => $to,
            'rows' => $rows,
        ];
    }

    /**
     * اعتبارسنجی تاریخ میلادی Snapshot.
     */
    private static function valid_snapshot_date(
        string $date
    ): bool {
        if (
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $date
            )
        ) {
            return false;
        }

        [
            $year,
            $month,
            $day,
        ] = array_map(
            'intval',
            explode(
                '-',
                $date
            )
        );

        return checkdate(
            $month,
            $day,
            $year
        );
    }

    /**
     * تعریف ردیف‌های موجودی مشترک یا Tier-based.
     */
    private static function occupancy_row_definitions(
        object $calendar,
        string $price_mode,
        string $inventory_mode,
        array $tiers
    ): array {
        if (
            $price_mode === 'tiered'
            && $inventory_mode === 'per_tier'
        ) {
            $rows = [];

            foreach ( $tiers as $tier_index => $tier ) {
                $min = max(
                    1,
                    (int) (
                        $tier['min']
                        ?? 1
                    )
                );

                $max = max(
                    $min,
                    (int) (
                        $tier['max']
                        ?? $min
                    )
                );

                $rows[] = [
                    'key' => 'tier_'
                        . (int) $tier_index,

                    'tier_index' => (int) $tier_index,

                    'label' => $min === $max
                        ? $min . ' نفر'
                        : $min . ' تا ' . $max . ' نفر',

                    'users' => $min,
                ];
            }

            return $rows;
        }

        /*
         * shared یک ردیف دارد.
         *
         * در حالت tiered برای محاسبه مبنای موجودی از اولین Tier
         * استفاده می‌شود؛ اما مصرف موجودی همچنان مشترک است و توسط
         * متدهای موجودی اصلی با tier_index = null خوانده می‌شود.
         */
        $users = 1;

        if (
            $price_mode === 'tiered'
            && ! empty( $tiers )
        ) {
            $users = max(
                1,
                (int) (
                    $tiers[0]['min']
                    ?? 1
                )
            );
        }

        return [
            [
                'key'        => 'shared',
                'tier_index' => null,
                'label'      => 'موجودی مشترک',
                'users'      => $users,
            ],
        ];
    }

    /**
     * ساخت Cellهای یک ردیف موجودی.
     */
    private static function occupancy_cells_for_row(
        object $calendar,
        string $calendar_type,
        string $from,
        string $to,
        array $definition
    ): array {
        if ( $calendar_type === 'hourly' ) {
            return self::occupancy_hourly_cells(
                $calendar,
                $from,
                $to,
                $definition
            );
        }

        if ( $calendar_type === 'daily' ) {
            return self::occupancy_daily_cells(
                $calendar,
                $from,
                $to,
                $definition
            );
        }

        return self::occupancy_period_cells(
            $calendar,
            $calendar_type,
            $from,
            $to,
            $definition
        );
    }

    /**
     * Cellهای تقویم ساعتی.
     */
    private static function occupancy_hourly_cells(
        object $calendar,
        string $from,
        string $to,
        array $definition
    ): array {
        $cells = [];

        $open_hour = max(
            0,
            min(
                23,
                (int) (
                    $calendar->open_hour
                    ?? 8
                )
            )
        );

        $close_hour = max(
            $open_hour + 1,
            min(
                24,
                (int) (
                    $calendar->close_hour
                    ?? 18
                )
            )
        );

        $slot_minutes = in_array(
            (int) (
                $calendar->slot_minutes
                ?? 60
            ),
            [
                30,
                60,
            ],
            true
        )
            ? (int) $calendar->slot_minutes
            : 60;

        $slots = GFCB_Jalali::build_slots(
            $open_hour,
            $close_hour,
            $slot_minutes
        );

        foreach (
            self::occupancy_date_range(
                $from,
                $to
            )
            as $gdate
        ) {
            foreach ( $slots as $slot ) {
                $slot_start = (string) $slot['start'];

                $used = self::confirmed_slot_qty(
                    (int) $calendar->id,
                    $gdate,
                    $slot_start,
                    $definition['tier_index']
                );

                $available = self::available_slot_qty(
                    (int) $calendar->id,
                    $gdate,
                    $slot_start,
                    '',
                    (int) $definition['users'],
                    $definition['tier_index']
                );

                $cells[] = [
                    'key' => $gdate
                        . ' '
                        . $slot_start,

                    'gdate' => $gdate,

                    'slot_start' => $slot_start,

                    'slot_end' => (string) $slot['end'],

                    'label' => (string) $slot['label'],

                    'used' => max(
                        0,
                        $used
                    ),

                    'available' => max(
                        0,
                        $available
                    ),

                    'capacity' => max(
                        0,
                        $used + $available
                    ),

                    'state' => self::occupancy_cell_state(
                        $used,
                        $available
                    ),
                ];
            }
        }

        return $cells;
    }

    /**
     * Cellهای تقویم روزانه.
     */
    private static function occupancy_daily_cells(
        object $calendar,
        string $from,
        string $to,
        array $definition
    ): array {
        $cells = [];

        foreach (
            self::occupancy_date_range(
                $from,
                $to
            )
            as $gdate
        ) {
            $used = self::confirmed_qty(
                (int) $calendar->id,
                $gdate,
                $definition['tier_index']
            );

            $available = self::available_qty(
                (int) $calendar->id,
                $gdate,
                '',
                (int) $definition['users'],
                $definition['tier_index']
            );

            $cells[] = [
                'key'   => $gdate,
                'gdate' => $gdate,

                'used' => max(
                    0,
                    $used
                ),

                'available' => max(
                    0,
                    $available
                ),

                'capacity' => max(
                    0,
                    $used + $available
                ),

                'state' => self::occupancy_cell_state(
                    $used,
                    $available
                ),
            ];
        }

        return $cells;
    }

    /**
     * Cellهای تقویم هفتگی و ماهانه.
     */
    private static function occupancy_period_cells(
        object $calendar,
        string $calendar_type,
        string $from,
        string $to,
        array $definition
    ): array {
        $periods = $calendar_type === 'weekly'
            ? self::occupancy_week_anchors(
                $from,
                $to
            )
            : self::occupancy_month_anchors(
                $from,
                $to
            );

        $anchors = array_column(
            $periods,
            'anchor'
        );

        if ( ! empty( $anchors ) ) {
            self::warm_daily_anchors(
                (int) $calendar->id,
                $anchors
            );
        }

        $cells = [];

        foreach ( $periods as $period ) {
            $anchor = (string) $period['anchor'];

            $used = self::confirmed_period_qty(
                (int) $calendar->id,
                $anchor,
                $definition['tier_index']
            );

            $available = self::available_period_qty(
                (int) $calendar->id,
                $anchor,
                '',
                (int) $definition['users'],
                $definition['tier_index']
            );

            $cells[] = [
                'key'    => $anchor,
                'anchor' => $anchor,
                'label'  => (string) $period['label'],

                'from' => (string) (
                    $period['from']
                    ?? $anchor
                ),

                'to' => (string) (
                    $period['to']
                    ?? $anchor
                ),

                'used' => max(
                    0,
                    $used
                ),

                'available' => max(
                    0,
                    $available
                ),

                'capacity' => max(
                    0,
                    $used + $available
                ),

                'state' => self::occupancy_cell_state(
                    $used,
                    $available
                ),
            ];
        }

        return $cells;
    }

    /**
     * بازه روزانه شامل ابتدا و انتها.
     */
    private static function occupancy_date_range(
        string $from,
        string $to
    ): array {
        $dates = [];

        $current = strtotime(
            $from . ' 00:00:00'
        );

        $end = strtotime(
            $to . ' 00:00:00'
        );

        while (
            $current !== false
            && $end !== false
            && $current <= $end
        ) {
            $dates[] = gmdate(
                'Y-m-d',
                $current
            );

            $current = strtotime(
                '+1 day',
                $current
            );
        }

        return $dates;
    }

    /**
     * Anchorهای هفتگی داخل بازه.
     */
    private static function occupancy_week_anchors(
        string $from,
        string $to
    ): array {
        [
            $from_year,
            $from_month,
            $from_day,
        ] = array_map(
            'intval',
            explode(
                '-',
                $from
            )
        );

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $from_year,
            $from_month,
            $from_day
        );

        $anchor = GFCB_Jalali::week_anchor(
            $jy,
            $jm,
            $jd
        );

        $periods = [];
        $cursor  = strtotime(
            $anchor . ' 00:00:00'
        );

        $end = strtotime(
            $to . ' 00:00:00'
        );

        while (
            $cursor !== false
            && $end !== false
            && $cursor <= $end
        ) {
            $start_date = gmdate(
                'Y-m-d',
                $cursor
            );

            $end_date = gmdate(
                'Y-m-d',
                strtotime(
                    '+6 days',
                    $cursor
                )
            );

            [
                $start_gy,
                $start_gm,
                $start_gd,
            ] = array_map(
                'intval',
                explode(
                    '-',
                    $start_date
                )
            );

            [
                $end_gy,
                $end_gm,
                $end_gd,
            ] = array_map(
                'intval',
                explode(
                    '-',
                    $end_date
                )
            );

            [
                $start_jy,
                $start_jm,
                $start_jd,
            ] = GFCB_Jalali::gregorian_to_jalali(
                $start_gy,
                $start_gm,
                $start_gd
            );

            [
                $end_jy,
                $end_jm,
                $end_jd,
            ] = GFCB_Jalali::gregorian_to_jalali(
                $end_gy,
                $end_gm,
                $end_gd
            );

            $label = $start_jm === $end_jm
                ? $start_jd
                    . ' تا '
                    . $end_jd
                    . ' '
                    . GFCB_Jalali::$months[ $end_jm ]
                : $start_jd
                    . ' '
                    . GFCB_Jalali::$months[ $start_jm ]
                    . ' تا '
                    . $end_jd
                    . ' '
                    . GFCB_Jalali::$months[ $end_jm ];

            $periods[] = [
                'anchor' => $start_date,
                'from'   => $start_date,
                'to'     => $end_date,
                'label'  => $label,
            ];

            $cursor = strtotime(
                '+7 days',
                $cursor
            );
        }

        return $periods;
    }

    /**
     * Anchorهای ماه شمسی داخل بازه.
     */
    private static function occupancy_month_anchors(
        string $from,
        string $to
    ): array {
        [
            $from_year,
            $from_month,
            $from_day,
        ] = array_map(
            'intval',
            explode(
                '-',
                $from
            )
        );

        [
            $to_year,
            $to_month,
            $to_day,
        ] = array_map(
            'intval',
            explode(
                '-',
                $to
            )
        );

        [
            $from_jy,
            $from_jm,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $from_year,
            $from_month,
            $from_day
        );

        [
            $to_jy,
            $to_jm,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $to_year,
            $to_month,
            $to_day
        );

        $periods = [];

        $year  = $from_jy;
        $month = $from_jm;

        while (
            $year < $to_jy
            || (
                $year === $to_jy
                && $month <= $to_jm
            )
        ) {
            $anchor = GFCB_Jalali::month_anchor(
                $year,
                $month
            );

            $last_day = GFCB_Jalali::days_in_month(
                $year,
                $month
            );

            [
                $end_gy,
                $end_gm,
                $end_gd,
            ] = GFCB_Jalali::jalali_to_gregorian(
                $year,
                $month,
                $last_day
            );

            $periods[] = [
                'anchor' => $anchor,
                'from'   => $anchor,

                'to' => sprintf(
                    '%04d-%02d-%02d',
                    $end_gy,
                    $end_gm,
                    $end_gd
                ),

                'label' => GFCB_Jalali::$months[ $month ]
                    . ' '
                    . $year,
            ];

            $month++;

            if ( $month > 12 ) {
                $month = 1;
                $year++;
            }
        }

        return $periods;
    }

    /**
     * وضعیت نمایشی Cell موجودی.
     */
    private static function occupancy_cell_state(
        int $used,
        int $available
    ): string {
        if (
            $used > 0
            && $available <= 0
        ) {
            return 'full';
        }

        if (
            $used > 0
            && $available > 0
        ) {
            return 'partial';
        }

        if ( $available > 0 ) {
            return 'free';
        }

        return 'unavailable';
    }

    /**
     * مصرف یک آیتم از یک ردیف map، دقیقاً منطبق با کوئری‌های اصلی:
     *   tier_index === null  → فقط رزروهای بدون پله (کلید 'null')  [حالت shared/fixed]
     *   tier_index مشخص      → فقط همان پله                        [حالت per_tier]
     */
    private static function sum_from_row( array $row, ?int $tier_index ): int {
        if ( $tier_index === null ) {
            return (int) ( $row['null'] ?? 0 );
        }
        return (int) ( $row[ $tier_index ] ?? 0 );
    }

    /* ============================================================
     *  کمک‌متدهای مشترک برای fixed / tiered
     * ============================================================ */



    private static function tier_context( object $calendar ): array {
        $price_mode = in_array( $calendar->price_mode ?? 'tiered', [ 'fixed', 'tiered' ], true )
            ? $calendar->price_mode
            : 'tiered';

        $inv_mode = in_array( $calendar->tier_inventory_mode ?? 'shared', [ 'shared', 'per_tier' ], true )
            ? $calendar->tier_inventory_mode
            : 'shared';

        return [
            'price_mode' => $price_mode,
            'inv_mode'   => $inv_mode,
        ];
    }

    public static function tier_index_for_users( int $cal, int $users ): ?int {
        return GFCB_Pricing::match_user_tier_index( $cal, $users );
    }

    private static function get_day_row( int $cal, string $g ) {
        $days = GFCB_DB::get_days( $cal, $g, $g );

        return $days[ $g ] ?? null;
    }

    private static function unit_inventory( object $calendar, ?object $row ): int {
        if ( $row && isset( $row->inventory ) && $row->inventory !== null ) {
            return max( 0, (int) $row->inventory );
        }

        return max( 0, (int) $calendar->default_inventory );
    }

    /**
     * موجودی مبنای یک پله برای یک واحد روز/دوره.
     *
     * اولویت:
     * 1) inventory داخل price_json همان واحد
     * 2) inventory داخل user_tiers تقویم
     * 3) inventory کاستوم همان واحد
     * 4) default_inventory تقویم
     */
    private static function tier_base_inventory( object $calendar, ?object $row, int $tier_index ): int {
        // پله‌ی سراسری متناظر با tier_index را می‌یابیم تا تطبیق بر اساس (min,max) باشد،
        // نه اندیس آرایه (price_json ممکن است فقط زیرمجموعه‌ای از پله‌ها باشد و usort آن را مرتب کند).
        $gtiers = GFCB_Pricing::get_user_tiers( (int) $calendar->id );
        $gt = ( isset( $gtiers[ $tier_index ] ) ) ? $gtiers[ $tier_index ] : null;

        // 1) موجودی اختصاصی داخل price_json همان واحد (تطبیق با min/max)
        if ( $gt && $row && isset( $row->price_json ) && $row->price_json !== null ) {
            $pj = GFCB_DB::sanitize_price_json( $row->price_json );
            $match = GFCB_Pricing::tier_in_json_by_pair( $pj, (int) $gt['min'], (int) $gt['max'] );
            if ( $match !== null && array_key_exists( 'inventory', $match ) ) {
                return max( 0, (int) $match['inventory'] );
            }
        }

        // 2) موجودی اختصاصی پله در تعریف سراسری تقویم
        if ( $gt && array_key_exists( 'inventory', $gt ) ) {
            return max( 0, (int) $gt['inventory'] );
        }

        // 3) موجودی کاستوم روز / 4) پیش‌فرض تقویم
        return self::unit_inventory( $calendar, $row );
    }

    /**
     * موجودی مبنای یک پله برای اسلات ساعتی.
     *
     * اولویت:
     * 1) inventory داخل slot_prices همان اسلات
     * 2) inventory داخل price_json روز
     * 3) inventory داخل user_tiers تقویم
     * 4) inventory کاستوم روز
     * 5) default_inventory تقویم
     */
    private static function slot_tier_base_inventory( object $calendar, ?object $row, string $slot, int $tier_index ): int {
        // پله‌ی سراسری متناظر با tier_index (تطبیق با min/max به‌جای اندیس آرایه)
        $gtiers = GFCB_Pricing::get_user_tiers( (int) $calendar->id );
        $gt = ( isset( $gtiers[ $tier_index ] ) ) ? $gtiers[ $tier_index ] : null;

        if ( $gt && $row && isset( $row->slot_prices ) && $row->slot_prices !== null ) {
            $map = json_decode( (string) $row->slot_prices, true );

            if ( is_array( $map ) && isset( $map[ $slot ] ) && is_array( $map[ $slot ] ) ) {
                $tiers = GFCB_DB::sanitize_price_json( $map[ $slot ] );
                $match = GFCB_Pricing::tier_in_json_by_pair( $tiers, (int) $gt['min'], (int) $gt['max'] );
                if ( $match !== null && array_key_exists( 'inventory', $match ) ) {
                    return max( 0, (int) $match['inventory'] );
                }
            }
        }

        return self::tier_base_inventory( $calendar, $row, $tier_index );
    }

    /**
     * موجودی مبنای یک اسلات ساعتی در حالت fixed.
     * اولویت: موجودی اختصاصی ساعت داخل slot_prices → موجودی روز/پیش‌فرض تقویم.
     */
    private static function slot_fixed_base_inventory( object $calendar, ?object $row, string $slot ): int {
        if ( $row && isset( $row->slot_prices ) && $row->slot_prices !== null ) {
            $map = json_decode( (string) $row->slot_prices, true );

            if ( is_array( $map ) && isset( $map[ $slot ] ) && is_array( $map[ $slot ] ) ) {
                $v = $map[ $slot ];
                $is_list = ( array_keys( $v ) === range( 0, count( $v ) - 1 ) );

                if ( ! $is_list && array_key_exists( 'inventory', $v ) && $v['inventory'] !== '' && $v['inventory'] !== null ) {
                    return max( 0, (int) $v['inventory'] );
                }
            }
        }

        return self::unit_inventory( $calendar, $row );
    }

    /**
     * تعداد واحد مصرف‌شده به‌ازای هر آیتم بر اساس حالت قیمت.
     * fixed: تعداد نفرات ؛ tiered: همیشه ۱ واحد.
     */
    private static function unit_qty_for_context( object $calendar, int $requested_qty ): int {
        $ctx = self::tier_context( $calendar );

        if ( $ctx['price_mode'] === 'tiered' ) {
            return 1;
        }

        return max( 1, min( GFCB_MAX_QTY, absint( $requested_qty ) ) );
    }

    private static function tier_index_for_context( object $calendar, int $users ): ?int {
        $ctx = self::tier_context( $calendar );

        if ( $ctx['price_mode'] !== 'tiered' || $ctx['inv_mode'] !== 'per_tier' ) {
            return null;
        }

        return self::tier_index_for_users( (int) $calendar->id, $users );
    }

    /* ============================================================
     *  رزرو روزانه — slot_start IS NULL
     * ============================================================ */

    public static function confirmed_qty( int $cal, string $g, ?int $tier_index = null ): int {
        // مسیر سریع: اگر map بازه گرم شده باشد، بدون کوئری از کش می‌خوانیم.
        if ( self::$warm_daily_on && isset( self::$warm_daily[ $cal ] ) ) {
            $row = self::$warm_daily[ $cal ][ $g ] ?? [];
            return self::sum_from_row( $row, $tier_index );
        }

        global $wpdb;

        $sql = "SELECT COALESCE(SUM(qty),0) FROM " . GFCB_DB::bookings_table() .
            " WHERE calendar_id=%d AND gdate=%s AND slot_start IS NULL AND status='confirmed'";

        if ( $tier_index === null ) {
            return (int) $wpdb->get_var( $wpdb->prepare(
                $sql . " AND tier_index IS NULL",
                $cal,
                $g
            ) );
        }

        return (int) $wpdb->get_var( $wpdb->prepare(
            $sql . " AND tier_index=%d",
            $cal,
            $g,
            $tier_index
        ) );
    }

    public static function available_qty( int $cal, string $g, string $exclude = '', int $users = 1, ?int $tier_index = null ): int {
        $calendar = GFCB_DB::get_calendar( $cal );

        if ( ! $calendar ) {
            return 0;
        }

        $day = GFCB_Pricing::get_day_data( $cal, $g );

        if ( ! $day['exists'] || ! $day['active'] ) {
            return 0;
        }

        if ( self::is_offday( $cal, $g ) ) {
            return 0;
        }

        $ctx = self::tier_context( $calendar );
        $row = self::get_day_row( $cal, $g );

        if ( $ctx['price_mode'] === 'tiered' ) {
            $tier_index = ( $tier_index !== null )
                ? $tier_index
                : self::tier_index_for_users( $cal, max( 1, absint( $users ) ) );

            if ( $tier_index === null ) {
                return 0;
            }

            // مبنای موجودی همیشه بر اساس پله (تا موجودیِ کاستومِ هر پله رعایت شود)،
            // چه shared چه per_tier.
            $base = self::tier_base_inventory( $calendar, $row, $tier_index );

            // شمارش مصرف: per_tier ← بر اساس همان پله؛ shared ← مشترک بین همه‌ی پله‌ها.
            $used = ( $ctx['inv_mode'] === 'per_tier' )
                ? self::confirmed_qty( $cal, $g, $tier_index )
                : self::confirmed_qty( $cal, $g );

            return max( 0, $base - $used );
        }

        $base = self::unit_inventory( $calendar, $row );

        return max(
            0,
            $base
            - self::confirmed_qty( $cal, $g )
        );
    }

    /**
     * آیا این تاریخ در تقویم روزانه/ساعتی جزو روزهای تعطیل ثابت هفته است؟
     * col: ۰=شنبه ... ۶=جمعه
     */
    public static function is_offday( int $cal, string $g ): bool {
        $calendar = GFCB_DB::get_calendar( $cal );

        if ( ! $calendar || ! in_array( $calendar->type, [ 'daily', 'hourly' ], true ) ) {
            return false;
        }

        $off = (string) ( $calendar->weekly_offdays ?? '' );

        if ( $off === '' ) {
            return false;
        }

        $offdays = array_map( 'intval', explode( ',', $off ) );

        $w   = (int) gmdate( 'w', strtotime( $g ) );
        $col = ( $w + 1 ) % 7;

        return in_array( $col, $offdays, true );
    }

    /* ============================================================
     *  رزرو ساعتی — slot_start = HH:MM:SS
     * ============================================================ */

    public static function confirmed_slot_qty(
        int $cal,
        string $g,
        string $slot,
        ?int $tier_index = null
    ): int {
        if (
            self::$warm_slot_on
            && isset( self::$warm_slot[ $cal ] )
        ) {
            $row = self::$warm_slot[ $cal ][
                $g . ' ' . $slot
            ] ?? [];

            return self::sum_from_row(
                $row,
                $tier_index
            );
        }

        return GFCB_Hourly_Time::used_qty(
            $cal,
            $g,
            $slot,
            $tier_index
        );
    }

    public static function available_slot_qty( int $cal, string $g, string $slot, string $exclude = '', int $users = 1, ?int $tier_index = null ): int {
        $calendar = GFCB_DB::get_calendar( $cal );

        if ( ! $calendar ) {
            return 0;
        }

        $day = GFCB_Pricing::get_day_data( $cal, $g );

        if ( ! $day['exists'] || ! $day['active'] ) {
            return 0;
        }

        if ( self::is_offday( $cal, $g ) ) {
            return 0;
        }

        $ctx = self::tier_context( $calendar );
        $row = self::get_day_row( $cal, $g );

        // ساعت‌های غیرفعال‌شده‌ی این روز (slot_prices._off) — موجودی صفر.
        if ( GFCB_DB::slot_is_disabled( $row, $slot ) ) {
            return 0;
        }

        if ( $ctx['price_mode'] === 'tiered' ) {
            $tier_index = ( $tier_index !== null )
                ? $tier_index
                : self::tier_index_for_users( $cal, max( 1, absint( $users ) ) );

            if ( $tier_index === null ) {
                return 0;
            }

            // مبنای موجودی همیشه بر اساس پله (چه shared چه per_tier).
            $base = self::slot_tier_base_inventory( $calendar, $row, $slot, $tier_index );

            // شمارش مصرف: per_tier ← بر اساس همان پله؛ shared ← مشترک.
            $used = ( $ctx['inv_mode'] === 'per_tier' )
                ? self::confirmed_slot_qty( $cal, $g, $slot, $tier_index )
                : self::confirmed_slot_qty( $cal, $g, $slot );

            return max( 0, $base - $used );
        }

        $base = self::slot_fixed_base_inventory( $calendar, $row, $slot );

        return max(
            0,
            $base
            - self::confirmed_slot_qty( $cal, $g, $slot )
        );
    }

    /* ============================================================
     *  رزرو دوره‌ای — هفتگی/ماهانه
     * ============================================================ */

    public static function confirmed_period_qty( int $cal, string $anchor, ?int $tier_index = null ): int {
        // مسیر سریع: از همان map روزانه‌ی گرم‌شده استفاده می‌کنیم (anchor = gdate).
        if ( self::$warm_daily_on && isset( self::$warm_daily[ $cal ] ) ) {
            $row = self::$warm_daily[ $cal ][ $anchor ] ?? [];
            return self::sum_from_row( $row, $tier_index );
        }

        global $wpdb;

        $sql = "SELECT COALESCE(SUM(qty),0) FROM " . GFCB_DB::bookings_table() .
            " WHERE calendar_id=%d AND gdate=%s AND slot_start IS NULL AND status='confirmed'";

        if ( $tier_index === null ) {
            return (int) $wpdb->get_var( $wpdb->prepare(
                $sql . " AND tier_index IS NULL",
                $cal,
                $anchor
            ) );
        }

        return (int) $wpdb->get_var( $wpdb->prepare(
            $sql . " AND tier_index=%d",
            $cal,
            $anchor,
            $tier_index
        ) );
    }

    public static function available_period_qty( int $cal, string $anchor, string $exclude = '', int $users = 1, ?int $tier_index = null ): int {
        $calendar = GFCB_DB::get_calendar( $cal );

        if ( ! $calendar ) {
            return 0;
        }

        $overrides = GFCB_DB::get_period_overrides( $cal, [ $anchor ] );
        $row = $overrides[ $anchor ] ?? null;

        if ( $row && (int) $row->is_active === 0 ) {
            return 0;
        }

        $ctx = self::tier_context( $calendar );

        if ( $ctx['price_mode'] === 'tiered' ) {
            $tier_index = ( $tier_index !== null )
                ? $tier_index
                : self::tier_index_for_users( $cal, max( 1, absint( $users ) ) );

            if ( $tier_index === null ) {
                return 0;
            }

            // مبنای موجودی همیشه بر اساس پله (چه shared چه per_tier).
            $base = self::tier_base_inventory( $calendar, $row, $tier_index );

            // شمارش مصرف: per_tier ← بر اساس همان پله؛ shared ← مشترک.
            $used = ( $ctx['inv_mode'] === 'per_tier' )
                ? self::confirmed_period_qty( $cal, $anchor, $tier_index )
                : self::confirmed_period_qty( $cal, $anchor );

            return max( 0, $base - $used );
        }

        $base = self::unit_inventory( $calendar, $row );

        return max(
            0,
            $base
            - self::confirmed_period_qty( $cal, $anchor )
        );
    }

    /**
     * بررسی موجودی همه‌ی واحدهای یک رزرو (بدون قفل، فقط چک سبک).
     * خروجی: [ 'ok' => bool, 'full' => آرایه‌ی آیتم‌های پرشده ]
     * برای «پرداخت مجدد» رزروهای لغوشده استفاده می‌شود.
     */
    public static function reservation_units_available( int $reservation_id ): array {
        global $wpdb;

        $collected = self::collect_reservation_items( $reservation_id );
        if ( ! $collected['valid'] || empty( $collected['items'] ) ) {
            return [ 'ok' => false, 'full' => [] ];
        }

        $b    = GFCB_DB::bookings_table();
        $full = [];

        foreach ( $collected['items'] as $item ) {
            $base = self::base_inventory_for_item( $item );

            if ( $item['slot_start'] === null ) {
                $used = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COALESCE(SUM(qty),0) FROM {$b} WHERE calendar_id=%d AND gdate=%s AND slot_start IS NULL AND status='confirmed'",
                    (int) $item['calendar_id'], (string) $item['gdate']
                ) );
            } else {
                $used = GFCB_Hourly_Time::used_qty(
                    (int) $item['calendar_id'],
                    (string) $item['gdate'],
                    (string) $item['slot_start'],
                    $item['tier_index'] === null
                        ? null
                        : (int) $item['tier_index'],
                    isset( $item['slot_minutes'] )
                        ? (int) $item['slot_minutes']
                        : null
                );
            }

            if ( ( $base - $used ) < (int) $item['qty'] ) {
                $full[] = $item;
            }
        }

        return [ 'ok' => empty( $full ), 'full' => $full ];
    }

    /**
     * موجودی مصرف‌شده‌ی confirmed یک آیتم زیر قفل ردیف (FOR UPDATE).
     * باید داخل یک تراکنش فعال فراخوانی شود.
     */
    private static function locked_confirmed_qty(
        array $item
    ): int {
        global $wpdb;

        $cal = (int) $item['calendar_id'];
        $g = (string) $item['gdate'];

        if ( $item['slot_start'] !== null ) {
            return GFCB_Hourly_Time::used_qty(
                $cal,
                $g,
                (string) $item['slot_start'],
                $item['tier_index'] === null
                    ? null
                    : (int) $item['tier_index'],
                isset( $item['slot_minutes'] )
                    ? (int) $item['slot_minutes']
                    : null,
                true
            );
        }

        $b = GFCB_DB::bookings_table();

        $sql = "SELECT COALESCE(SUM(qty),0)
            FROM {$b}
            WHERE calendar_id=%d
              AND gdate=%s
              AND slot_start IS NULL
              AND status='confirmed'";

        $params = [ $cal, $g ];

        if ( $item['tier_index'] === null ) {
            $sql .= " AND tier_index IS NULL";
        } else {
            $sql .= " AND tier_index=%d";
            $params[] = (int) $item['tier_index'];
        }

        $sql .= " FOR UPDATE";

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    /**
     * موجودی مبنای یک آیتم بر اساس نوع آن.
     */
    private static function base_inventory_for_item(
        array $item
    ): int {
        $cal = (int) $item['calendar_id'];
        $calendar = GFCB_DB::get_calendar( $cal );

        if ( ! $calendar ) {
            return 0;
        }

        $tier_index = $item['tier_index'];

        if ( $item['kind'] === 'period' ) {
            $overrides = GFCB_DB::get_period_overrides(
                $cal,
                [ $item['gdate'] ]
            );

            $row = $overrides[ $item['gdate'] ] ?? null;

            if ( $tier_index !== null ) {
                return self::tier_base_inventory(
                    $calendar,
                    $row,
                    (int) $tier_index
                );
            }

            return self::unit_inventory(
                $calendar,
                $row
            );
        }

        $row = self::get_day_row(
            $cal,
            $item['gdate']
        );

        if ( $item['kind'] === 'slot' ) {
            $capacity_tier = (
                $item['capacity_tier_index']
                ?? $tier_index
            );

            if ( $capacity_tier !== null ) {
                return self::slot_tier_base_inventory(
                    $calendar,
                    $row,
                    (string) $item['slot_start'],
                    (int) $capacity_tier
                );
            }

            return self::slot_fixed_base_inventory(
                $calendar,
                $row,
                (string) $item['slot_start']
            );
        }

        if ( $tier_index !== null ) {
            return self::tier_base_inventory(
                $calendar,
                $row,
                (int) $tier_index
            );
        }

        return self::unit_inventory(
            $calendar,
            $row
        );
    }

    /**
     * تعداد مصرف‌شده‌ی confirmed یک افزودنی زیر قفل ردیف (FOR UPDATE).
     * باید داخل تراکنش فعال فراخوانی شود.
     */
    private static function locked_addon_confirmed( int $addon_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(qty),0) FROM " . GFCB_DB::addon_bookings_table() .
            " WHERE addon_id=%d AND status='confirmed' FOR UPDATE",
            $addon_id
        ) );
    }

    /**
     * تأیید موجودی بر اساس شناسه سفارش.
     */
    public static function confirm_booking_by_reservation(
        int $reservation_id,
        string $txn = '',
        bool $manage_transaction = true,
        ?string &$failure_code = null
    ): bool {
        return self::confirm_booking_native(
            $reservation_id,
            $txn,
            $manage_transaction,
            $failure_code
        );
    }

    public static function replace_confirmed_units(
        int $reservation_id,
        array $new_items,
        array $reservation_changes,
        string $expected_updated_at,
        array $adjustment_data = [],
        ?callable $pricing_guard = null
    ) {
        global $wpdb;

        if ( ! is_callable( $pricing_guard ) ) {
            return new WP_Error( 'reschedule_pricing_guard_missing', 'کنترل قیمت داخل تراکنش مشخص نشده است.' );
        }

        $expected_snapshot = $reservation_changes['_reschedule_snapshot']
            ?? null;

        if (
            ! is_string( $expected_snapshot )
            || ! preg_match(
                '/^[a-f0-9]{64}$/D',
                $expected_snapshot
            )
        ) {
            return new WP_Error(
                'reschedule_snapshot_invalid',
                'اطلاعات کنترل پیش‌نمایش معتبر نیست.'
            );
        }

        $ticket_context = $reservation_changes['_reschedule_ticket']
            ?? null;

        if (
            ! is_array( $ticket_context )
            || ! is_int( $ticket_context['ticket_id'] ?? null )
            || ! is_int( $ticket_context['ticket_version'] ?? null )
            || $ticket_context['ticket_id'] < 0
            || $ticket_context['ticket_version'] < 0
            || (
                ( $ticket_context['ticket_id'] === 0 )
                !== ( $ticket_context['ticket_version'] === 0 )
            )
        ) {
            return new WP_Error(
                'reschedule_ticket_context_invalid',
                'اطلاعات کنترلی پرونده تغییر معتبر نیست.'
            );
        }

        unset(
            $reservation_changes['_reschedule_snapshot'],
            $reservation_changes['_reschedule_ticket']
        );

        $credit_reschedule_data = is_array(
            $reservation_changes['_credit_reschedule']
            ?? null
        )
            ? $reservation_changes['_credit_reschedule']
            : [];

        unset(
            $reservation_changes['_credit_reschedule']
        );

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_reschedule_reservation_id',
                'شناسه سفارش برای جابه‌جایی معتبر نیست.'
            );
        }


        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'reschedule_reservation_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        if ( ! $calendar ) {
            return new WP_Error(
                'reschedule_calendar_not_found',
                'تقویم مرتبط با سفارش یافت نشد.'
            );
        }

        $new_items = GFCB_Hourly_Time::snapshot_items(
            $new_items,
            $calendar
        );

        $target = self::collect_items_from_payload(
            $reservation,
            $calendar,
            $new_items
        );

        if (
            ! $target['valid']
            || empty( $target['items'] )
        ) {
            return new WP_Error(
                'invalid_reschedule_target_items',
                'واحدهای مقصد برای جابه‌جایی معتبر نیستند.'
            );
        }

        $current = self::collect_reservation_items(
            $reservation_id
        );

        if (
            ! $current['valid']
            || empty( $current['items'] )
        ) {
            return new WP_Error(
                'invalid_reschedule_current_items',
                'واحدهای فعلی سفارش معتبر نیستند.'
            );
        }

        /*
         * Snapshot افزودنی‌های مقصد از قیمت‌گذاری جدید خوانده
         * می‌شود. اگر وجود نداشت، افزودنی فعلی سفارش حفظ می‌شود.
         */
        $target_addon_items = is_array(
            $reservation_changes['addon_items']
            ?? null
        )
            ? $reservation_changes['addon_items']
            : (
                is_array(
                    $reservation->addon_items
                )
                    ? $reservation->addon_items
                    : []
            );

        /*
         * تعداد موردنیاز افزودنی براساس تعداد کاربران و تعداد
         * واحدهای جدید محاسبه می‌شود.
         */
        $target_addon_needs = self::collect_addon_needs_from_snapshot(
            $target_addon_items,
            max(
                1,
                (int) (
                    $reservation->users_count
                    ?? 1
                )
            ),
            count(
                $target['items']
            )
        );

        if ( is_wp_error( $target_addon_needs ) ) {
            return $target_addon_needs;
        }

        $reservation_table = GFCB_DB::reservations_table();
        $booking_table     = GFCB_DB::bookings_table();

        $calendar_id = (int) $reservation->calendar_id;
        $engine_check = GFCB_DB::assert_innodb_tables( [
            GFCB_DB::reservations_table(), GFCB_DB::bookings_table(),
            GFCB_DB::calendars_table(), GFCB_DB::days_table(),
            GFCB_DB::addons_table(), GFCB_DB::addon_bookings_table(),
            GFCB_DB::coupons_table(), GFCB_DB::coupon_usages_table(),
            GFCB_DB::user_credits_table(), GFCB_DB::reservation_credits_table(),
            GFCB_DB::user_credit_ledger_table(), GFCB_DB::reschedule_adjustments_table(),
            GFCB_DB::wallet_accounts_table(), GFCB_DB::wallet_transactions_table(),
            GFCB_DB::notification_queue_table(), GFCB_DB::tickets_table(),
            $wpdb->options,
        ] );
        if ( is_wp_error( $engine_check ) ) {
            return $engine_check;
        }
        if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) ) {
            return new WP_Error( 'reschedule_isolation_failed', 'آماده‌سازی تراکنش مستقل تغییر زمان ناموفق بود.' );
        }

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return new WP_Error(
                'reschedule_transaction_start_failed',
                'شروع تراکنش جابه‌جایی رزرو ناموفق بود.'
            );
        }

        try {
            $locked_reservation = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$reservation_table}
                     WHERE id = %d
                     FOR UPDATE",
                    $reservation_id
                )
            );

            if ( ! $locked_reservation ) {
                throw new RuntimeException(
                    'سفارش هنگام قفل‌گذاری یافت نشد.'
                );
            }

            /*
             * updated_at قفل خوش‌بینانه بین پیش‌نمایش و اعمال است.
             */
            if (
                (string) (
                    $locked_reservation->updated_at
                    ?? ''
                ) !== $expected_updated_at
            ) {
                throw new RuntimeException(
                    'سفارش توسط مدیر یا فرایند دیگری تغییر کرده است. صفحه را تازه کنید.'
                );
            }

            $actual_snapshot = GFCB_Refund_Policy::reservation_snapshot(
                $locked_reservation
            );

            if (
                $actual_snapshot === ''
                || ! hash_equals(
                    $expected_snapshot,
                    $actual_snapshot
                )
            ) {
                throw new RuntimeException(
                    'اطلاعات سفارش با پیش‌نمایش تأییدشده یکسان نیست.'
                );
            }

            $locked_pricing = GFCB_DB::lock_reschedule_pricing( $locked_reservation );

            if ( (array) $calendar !== (array) $locked_pricing['calendar'] ) {
                throw new RuntimeException(
                    'تنظیمات تقویم هنگام تعهد تغییر کرده است؛ پیش‌نمایش جدید بگیرید.'
                );
            }

            GFCB_Addons::flush_all_cache();
            GFCB_Coupons::flush_all_cache();
            self::clear_warm();

            $guard_result = $pricing_guard(
                $locked_reservation,
                $locked_pricing['calendar'],
                $locked_pricing['tax']
            );

            if ( $guard_result !== true ) {
                throw new RuntimeException(
                    is_wp_error( $guard_result )
                        ? $guard_result->get_error_message()
                        : 'کنترل قیمت قفل‌شده تأیید نشد.'
                );
            }

            if (
                ! is_numeric( $locked_reservation->amount )
                || ! is_finite( (float) $locked_reservation->amount )
                || (float) $locked_reservation->amount < 0
                || ! is_numeric( $reservation_changes['amount'] ?? null )
                || ! is_finite(
                    (float) $reservation_changes['amount']
                )
                || (float) $reservation_changes['amount'] < 0
                || (string) $locked_reservation->currency
                    !== GFCB_Wallet::CURRENCY_IRT
            ) {
                throw new RuntimeException(
                    'مبالغ یا واحد پول تغییر رزرو معتبر نیست.'
                );
            }

            $old_cash = round(
                (float) $locked_reservation->amount,
                2
            );
            $new_cash = round(
                (float) $reservation_changes['amount'],
                2
            );
            $cash_difference = round(
                $new_cash - $old_cash,
                2
            );

            if (
                ( abs( $cash_difference ) > 0.0 )
                !== ! empty( $adjustment_data )
            ) {
                throw new RuntimeException(
                    'رکورد تسویه با اختلاف واقعی مبلغ سفارش تطبیق ندارد.'
                );
            }

            if ( ! empty( $adjustment_data ) ) {
                if (
                    ! is_numeric( $adjustment_data['old_amount'] ?? null )
                    || ! is_numeric( $adjustment_data['new_amount'] ?? null )
                    || ! is_finite( (float) $adjustment_data['old_amount'] )
                    || ! is_finite( (float) $adjustment_data['new_amount'] )
                    || round(
                        (float) $adjustment_data['old_amount'],
                        2
                    ) !== $old_cash
                    || round(
                        (float) $adjustment_data['new_amount'],
                        2
                    ) !== $new_cash
                    || ( $adjustment_data['currency'] ?? '' )
                        !== (string) $locked_reservation->currency
                    || ( $adjustment_data['adjustment_type'] ?? '' )
                        !== (
                            $cash_difference > 0
                                ? GFCB_Reschedule_Adjustments::TYPE_PAYABLE
                                : GFCB_Reschedule_Adjustments::TYPE_REFUNDABLE
                        )
                ) {
                    throw new RuntimeException(
                        'مشخصات تسویه با مبلغ قفل‌شده سفارش یکسان نیست.'
                    );
                }
            }

            if (
                ! GFCB_Order_Status::holds_inventory(
                    (string) $locked_reservation->status
                )
            ) {
                throw new RuntimeException(
                    'فقط سفارش دارای موجودی قطعی قابل جابه‌جایی است.'
                );
            }

            if ( $ticket_context['ticket_id'] > 0 ) {
                $locked_ticket = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT *
                         FROM ' . GFCB_DB::tickets_table() . '
                         WHERE id = %d
                         FOR UPDATE',
                        $ticket_context['ticket_id']
                    )
                );

                if (
                    ! $locked_ticket
                    || $wpdb->last_error !== ''
                    || (int) $locked_ticket->reservation_id
                        !== $reservation_id
                    || (int) $locked_ticket->user_id
                        !== (int) $locked_reservation->user_id
                    || (int) $locked_ticket->row_version
                        !== $ticket_context['ticket_version']
                    || (string) $locked_ticket->status
                        === GFCB_Tickets::STATUS_CLOSED
                    || GFCB_Tickets::request_context( $locked_ticket )
                        !== 'order_change'
                ) {
                    throw new RuntimeException(
                        'پرونده تغییر، مالکیت یا نسخه آن تغییر کرده است؛ پیش‌نمایش را دوباره بگیرید.'
                    );
                }
            } else {
                $new_request = GFCB_Tickets::resolve_order_request(
                    $locked_reservation,
                    'order_change',
                    0
                );

                if (
                    is_wp_error( $new_request )
                    || $new_request !== null
                ) {
                    throw new RuntimeException(
                        is_wp_error( $new_request )
                            ? $new_request->get_error_message()
                            : 'درخواست تغییر جدیدی به سفارش متصل شده است؛ جزئیات سفارش را تازه و پیش‌نمایش را دوباره بررسی کنید.'
                    );
                }
            }
            
            $queue_table = GFCB_DB::notification_queue_table();

            $active_reminders = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, status
                     FROM {$queue_table}
                     WHERE reservation_id = %d
                       AND event_type = %s
                       AND status IN (%s, %s)
                     FOR UPDATE",
                    $reservation_id,
                    'reservation_reminder',
                    GFCB_Notification_Queue::STATUS_PENDING,
                    GFCB_Notification_Queue::STATUS_PROCESSING
                )
            );

            if ( ! is_array( $active_reminders ) ) {
                throw new RuntimeException(
                    'بررسی Reminderهای فعال سفارش ناموفق بود.'
                );
            }

            foreach ( $active_reminders as $reminder ) {
                if (
                    (string) (
                        $reminder->status
                        ?? ''
                    ) === GFCB_Notification_Queue::STATUS_PROCESSING
                ) {
                    throw new RuntimeException(
                        'Reminder قبلی سفارش هم‌اکنون در حال ارسال است. پس از پایان ارسال دوباره تلاش کنید.'
                    );
                }
            }

            $old_booking_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$booking_table}
                     WHERE entry_id = %d
                       AND status = 'confirmed'
                     FOR UPDATE",
                    $reservation_id
                )
            );

            if (
                ! is_array( $old_booking_rows )
                || empty( $old_booking_rows )
            ) {
                throw new RuntimeException(
                    'هیچ موجودی قطعی فعالی برای سفارش یافت نشد.'
                );
            }

            /*
             * رکوردهای موجودی افزودنی سفارش نیز قفل می‌شوند.
             */
            $addon_booking_table = GFCB_DB::addon_bookings_table();

            $old_addon_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$addon_booking_table}
                     WHERE entry_id = %d
                       AND status = 'confirmed'
                     FOR UPDATE",
                    $reservation_id
                )
            );

            if ( ! is_array( $old_addon_rows ) ) {
                throw new RuntimeException(
                    'خواندن موجودی افزودنی‌های فعلی ناموفق بود.'
                );
            }

            /*
             * موجودی قبلی داخل همین Transaction موقتاً از محاسبه
             * confirmed خارج می‌شود. در صورت هر خطا Rollback خواهد شد.
             */
            $marked_replacing = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$booking_table}
                     SET status = 'replacing'
                     WHERE entry_id = %d
                       AND status = 'confirmed'",
                    $reservation_id
                )
            );

            if (
                false === $marked_replacing
                || (int) $marked_replacing
                    !== count( $old_booking_rows )
            ) {
                throw new RuntimeException(
                    'آماده‌سازی موجودی قبلی برای جابه‌جایی ناموفق بود.'
                );
            }

            /*
             * افزودنی‌های قبلی هم موقتاً از موجودی confirmed
             * خارج می‌شوند تا موجودی مقصد بدون سهم سفارش فعلی
             * محاسبه شود.
             */
            $marked_addons_replacing = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$addon_booking_table}
                     SET status = 'replacing'
                     WHERE entry_id = %d
                       AND status = 'confirmed'",
                    $reservation_id
                )
            );

            if ( false === $marked_addons_replacing ) {
                throw new RuntimeException(
                    'آماده‌سازی موجودی افزودنی‌های قبلی ناموفق بود.'
                );
            }

            foreach ( $target['items'] as $item ) {
                $base = self::base_inventory_for_item(
                    $item
                );

                $used = self::locked_confirmed_qty(
                    $item
                );

                $available = $base - $used;

                if (
                    $available
                    < (int) $item['qty']
                ) {
                    throw new RuntimeException(
                        sprintf(
                            'موجودی مقصد %s کافی نیست.',
                            self::item_debug_label(
                                $item
                            )
                        )
                    );
                }
            }

            /*
             * موجودی افزودنی‌های مقصد بررسی می‌شود.
             */
            foreach (
                $target_addon_needs
                as $addon_id => $needed_qty
            ) {
                $addon = GFCB_Addons::get(
                    (int) $addon_id
                );

                if ( ! $addon ) {
                    throw new RuntimeException(
                        'یکی از افزودنی‌های سفارش یافت نشد.'
                    );
                }

                /*
                 * مقدار null یعنی موجودی نامحدود.
                 */
                if ( $addon->inventory === null ) {
                    continue;
                }

                $used = self::locked_addon_confirmed(
                    (int) $addon_id
                );

                $available = (int) $addon->inventory
                    - $used;

                if (
                    $available
                    < (int) $needed_qty
                ) {
                    throw new RuntimeException(
                        sprintf(
                            'موجودی افزودنی «%s» کافی نیست.',
                            (string) $addon->name
                        )
                    );
                }
            }

            $adjustment_id = 0;

            if ( ! empty( $adjustment_data ) ) {
                if (
                    ! class_exists(
                        'GFCB_Reschedule_Adjustments'
                    )
                ) {
                    throw new RuntimeException(
                        'سرویس اختلاف مالی تغییر رزرو در دسترس نیست.'
                    );
                }

                $adjustment_data['reservation_id'] = $reservation_id;

                $adjustment_data['old_items'] = is_array(
                    $reservation->items
                )
                    ? $reservation->items
                    : [];

                $adjustment_data['new_items'] = $new_items;

                $adjustment_result = GFCB_Reschedule_Adjustments::create(
                    $adjustment_data
                );

                if ( is_wp_error( $adjustment_result ) ) {
                    throw new RuntimeException(
                        $adjustment_result->get_error_message()
                    );
                }

                $adjustment_id = (int) $adjustment_result;

                if ( $adjustment_id <= 0 ) {
                    throw new RuntimeException(
                        'ثبت اختلاف مالی تغییر رزرو ناموفق بود.'
                    );
                }

                if (
                    ! class_exists(
                        'GFCB_Reschedule_Finance'
                    )
                ) {
                    throw new RuntimeException(
                        'سرویس تسویه کیف پول تغییر رزرو در دسترس نیست.'
                    );
                }

                $wallet_settlement = GFCB_Reschedule_Finance::settle_wallet_in_transaction(
                    $adjustment_id,
                    $reservation,
                    absint(
                        $adjustment_data['created_by'] ?? 0
                    )
                );

                if (
                    is_wp_error( $wallet_settlement )
                    || ! is_object( $wallet_settlement )
                    || (string) $wallet_settlement->status
                        !== GFCB_Reschedule_Adjustments::STATUS_SETTLED
                    || (string) $wallet_settlement->method
                        !== GFCB_Reschedule_Adjustments::METHOD_WALLET
                ) {
                    throw new RuntimeException(
                        is_wp_error( $wallet_settlement )
                            ? $wallet_settlement->get_error_message()
                            : 'سند معتبر تسویه کیف پول دریافت نشد.'
                    );
                }
            }

            if ( ! empty( $credit_reschedule_data ) ) {
                if (
                    ! class_exists(
                        'GFCB_User_Credits'
                    )
                    || ! method_exists(
                        'GFCB_User_Credits',
                        'apply_reschedule_in_transaction'
                    )
                ) {
                    throw new RuntimeException(
                        'سرویس تغییر اعتبار Reschedule در دسترس نیست.'
                    );
                }

                $credit_reschedule_result = GFCB_User_Credits::apply_reschedule_in_transaction(
                    $credit_reschedule_data
                );

                if ( is_wp_error( $credit_reschedule_result ) ) {
                    throw new RuntimeException(
                        $credit_reschedule_result->get_error_message()
                    );
                }
            }

            $cancelled_old = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$booking_table}
                     SET status = 'cancelled'
                     WHERE entry_id = %d
                       AND status = 'replacing'",
                    $reservation_id
                )
            );

            if (
                false === $cancelled_old
                || (int) $cancelled_old
                    !== count( $old_booking_rows )
            ) {
                throw new RuntimeException(
                    'لغو موجودی قبلی هنگام جابه‌جایی ناموفق بود.'
                );
            }

            /*
             * رکوردهای افزودنی قبلی نیز لغو می‌شوند.
             */
            $cancelled_old_addons = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$addon_booking_table}
                     SET status = 'cancelled'
                     WHERE entry_id = %d
                       AND status = 'replacing'",
                    $reservation_id
                )
            );

            if ( false === $cancelled_old_addons ) {
                throw new RuntimeException(
                    'لغو موجودی افزودنی‌های قبلی ناموفق بود.'
                );
            }

            $transaction_reference = '';

            foreach ( $old_booking_rows as $old_row ) {
                if (
                    ! empty(
                        $old_row->transaction_id
                    )
                ) {
                    $transaction_reference = (string) $old_row->transaction_id;
                    break;
                }
            }

            foreach ( $target['items'] as $item ) {
                $inserted = $wpdb->insert(
                    $booking_table,
                    [
                        'calendar_id' => (int) $item['calendar_id'],
                        'gdate'       => (string) $item['gdate'],
                        'slot_start'  => $item['slot_start'],
                        'qty'         => (int) $item['qty'],
                        'tier_index'  => $item['tier_index'],
                        'entry_id'    => $reservation_id,

                        'transaction_id' => sanitize_text_field(
                            $transaction_reference
                        ),

                        'status'     => 'confirmed',
                        'created_at' => current_time(
                            'mysql'
                        ),
                    ],
                    [
                        '%d',
                        '%s',
                        '%s',
                        '%d',
                        '%d',
                        '%d',
                        '%s',
                        '%s',
                        '%s',
                    ]
                );

                if ( false === $inserted ) {
                    throw new RuntimeException(
                        'ثبت موجودی مقصد ناموفق بود.'
                    );
                }
            }

            /*
             * موجودی افزودنی‌ها براساس تعداد واحد جدید ثبت می‌شود.
             */
            foreach (
                $target_addon_needs
                as $addon_id => $needed_qty
            ) {
                $inserted_addon = $wpdb->insert(
                    $addon_booking_table,
                    [
                        'addon_id' => (int) $addon_id,
                        'entry_id' => $reservation_id,
                        'qty'      => (int) $needed_qty,
                        'status'   => 'confirmed',

                        'created_at' => current_time(
                            'mysql'
                        ),
                    ],
                    [
                        '%d',
                        '%d',
                        '%d',
                        '%s',
                        '%s',
                    ]
                );

                if ( false === $inserted_addon ) {
                    throw new RuntimeException(
                        'ثبت موجودی افزودنی‌های مقصد ناموفق بود.'
                    );
                }
            }

            $update_fields = [
                'items' => wp_json_encode(
                    $new_items
                ),

                'updated_at'  => current_time(
                    'mysql'
                ),

                'reminder_cycle'      => (int) $locked_reservation->reminder_cycle + 1,
                'reminder_sent'       => 0,
                'reminder_queued_at'  => null,
                'reminder_claimed_at' => null,
                'reminder_completed_at'=> null,
                'reminder_failed_at'  => null,
                'reminder_attempts'   => 0,
                'reminder_last_error' => null,
            ];

            if (
                array_key_exists(
                    '_time_discount_quote',
                    $reservation_changes
                )
            ) {
                $raw_customer = $locked_reservation->customer_data;
                $customer = is_array( $raw_customer )
                    ? $raw_customer
                    : json_decode( (string) $raw_customer, true );

                if ( ! is_array( $customer ) ) {
                    throw new RuntimeException(
                        'ساختار اطلاعات سفارش برای ثبت تخفیف زمانی معتبر نیست.'
                    );
                }

                $next_customer = $customer;
                unset( $next_customer['_time_discount_quote'] );

                $snapshot = $reservation_changes['_time_discount_quote'];

                if ( $snapshot !== null ) {
                    if (
                        ! is_array( $snapshot )
                        || ! is_numeric( $snapshot['amount'] ?? null )
                        || ! is_finite( (float) $snapshot['amount'] )
                        || (float) $snapshot['amount'] <= 0
                        || ! is_array( $snapshot['items'] ?? null )
                    ) {
                        throw new RuntimeException(
                            'Snapshot تخفیف زمانی معتبر نیست.'
                        );
                    }

                    $next_customer['_time_discount_quote'] = $snapshot;
                }

                if ( $next_customer !== $customer ) {
                    $encoded_customer = wp_json_encode( $next_customer );

                    if ( ! is_string( $encoded_customer ) ) {
                        throw new RuntimeException(
                            'ثبت Snapshot تخفیف زمانی ناموفق بود.'
                        );
                    }

                    $update_fields['customer_data'] = $encoded_customer;
                }
            }

            $allowed_change_fields = [
                'addon_items',
                'subtotal',
                'discount_total',
                'credit_discount_total',
                'addons_total',
                'tax_total',
                'amount',
                'first_reservation_date',
                'remind_at',
            ];

            foreach (
                $allowed_change_fields
                as $field
            ) {
                if (
                    array_key_exists(
                        $field,
                        $reservation_changes
                    )
                ) {
                    $value = $reservation_changes[ $field ];

                    if (
                        $field === 'addon_items'
                        && ! is_string( $value )
                    ) {
                        $value = wp_json_encode(
                            is_array( $value )
                                ? $value
                                : []
                        );
                    }

                    $update_fields[ $field ] = $value;
                }
            }

            $updated_reservation = $wpdb->update(
                $reservation_table,
                $update_fields,
                [
                    'id' => $reservation_id,
                ]
            );

            if ( false === $updated_reservation ) {
                throw new RuntimeException(
                    'به‌روزرسانی سفارش هنگام جابه‌جایی ناموفق بود.'
                );
            }

            if ( 1 !== (int) $updated_reservation ) {
                throw new RuntimeException(
                    'نسخه سفارش تغییر کرده است. صفحه را تازه کنید.'
                );
            }

            /*
             * Reminderهای Pending قبلی دیگر معتبر نیستند.
             * رکوردهای Sent برای تاریخچه نگهداری می‌شوند.
             */

            $cancelled_reminders = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$queue_table}
                     SET status = %s,
                         claimed_at = NULL,
                         updated_at = %s
                     WHERE reservation_id = %d
                       AND event_type = %s
                       AND status = %s",
                    GFCB_Notification_Queue::STATUS_CANCELLED,
                    current_time( 'mysql' ),
                    $reservation_id,
                    'reservation_reminder',
                    GFCB_Notification_Queue::STATUS_PENDING
                )
            );

            if ( false === $cancelled_reminders ) {
                throw new RuntimeException(
                    'لغو Reminder قبلی سفارش ناموفق بود.'
                );
            }

            $committed = $wpdb->query(
                'COMMIT'
            );

            if ( false === $committed ) {
                throw new RuntimeException(
                    'نهایی‌کردن تراکنش جابه‌جایی ناموفق بود.'
                );
            }

            return [
                'old_items' => is_array(
                    $reservation->items
                )
                    ? $reservation->items
                    : [],

                'new_items' => $new_items,

                'updated_at' => $update_fields['updated_at'],

                'adjustment_id' => $adjustment_id,
            ];

        } catch ( Throwable $throwable ) {
            $wpdb->query(
                'ROLLBACK'
            );

            return new WP_Error(
                'reservation_reschedule_failed',
                $throwable->getMessage()
            );
        } finally {
            GFCB_DB::flush_pricing_cache( $calendar_id );
            GFCB_Addons::flush_all_cache();
            GFCB_Coupons::flush_all_cache();
            self::clear_warm();
        }
    }

    /**
     * آزادسازی منابع قطعی یک سفارش برای ارجاع به بازپرداخت.
     *
     * این متد:
     *
     * - transaction را شروع یا commit نمی‌کند؛
     * - وضعیت خود سفارش را تغییر نمی‌دهد؛
     * - فقط bookingهای اصلی و افزودنی‌ها را آزاد می‌کند؛
     * - در صورت آزادشدن booking اصلی، مصرف کوپن را برمی‌گرداند.
     *
     * فراخواننده موظف است این متد را داخل transaction اجرا کند.
     *
     * @return array|WP_Error
     */
    public static function release_confirmed_resources_for_refund(
        int $reservation_id
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_refund_release_reservation_id',
                'شناسه سفارش برای آزادسازی منابع معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'refund_release_reservation_not_found',
                'سفارش موردنظر برای آزادسازی منابع یافت نشد.'
            );
        }

        $bookings_updated = $wpdb->update(
            GFCB_DB::bookings_table(),
            [
                'status' => 'cancelled',
            ],
            [
                'entry_id' => $reservation_id,
                'status'   => 'confirmed',
            ],
            [
                '%s',
            ],
            [
                '%d',
                '%s',
            ]
        );

        if ( false === $bookings_updated ) {
            return new WP_Error(
                'refund_release_bookings_failed',
                'آزادسازی موجودی اصلی سفارش ناموفق بود.',
                [
                    'database_error' => (string) $wpdb->last_error,
                ]
            );
        }

        /*
         * inventory_status=confirmed بدون هیچ booking قطعی،
         * نشان‌دهنده ناسازگاری داده است و نباید نادیده گرفته شود.
         */
        if ( 0 === (int) $bookings_updated ) {
            return new WP_Error(
                'refund_release_no_confirmed_bookings',
                'هیچ موجودی قطعی برای این سفارش یافت نشد.'
            );
        }

        $addon_bookings_updated = $wpdb->update(
            GFCB_DB::addon_bookings_table(),
            [
                'status' => 'cancelled',
            ],
            [
                'entry_id' => $reservation_id,
                'status'   => 'confirmed',
            ],
            [
                '%s',
            ],
            [
                '%d',
                '%s',
            ]
        );

        if ( false === $addon_bookings_updated ) {
            return new WP_Error(
                'refund_release_addons_failed',
                'آزادسازی موجودی افزودنی‌های سفارش ناموفق بود.',
                [
                    'database_error' => (string) $wpdb->last_error,
                ]
            );
        }

        $coupon_id      = (int) ( $reservation->coupon_id ?? 0 );
        $coupon_updated = 0;

        if ( $coupon_id > 0 ) {
            $coupon_updated = $wpdb->query(
                $wpdb->prepare(
                    'UPDATE ' . GFCB_DB::coupons_table() . '
                     SET used_count = GREATEST( 0, used_count - 1 )
                     WHERE id = %d',
                    $coupon_id
                )
            );

            if ( false === $coupon_updated ) {
                return new WP_Error(
                    'refund_release_coupon_failed',
                    'بازگرداندن مصرف کد تخفیف ناموفق بود.',
                    [
                        'database_error' => (string) $wpdb->last_error,
                        'coupon_id'      => $coupon_id,
                    ]
                );
            }
        }

        return [
            'bookings_released'       => (int) $bookings_updated,
            'addon_bookings_released' => (int) $addon_bookings_updated,
            'coupon_id'               => $coupon_id,
            'coupon_updated'          => (int) $coupon_updated,
        ];
    }



    private static function collect_items_from_payload(
        object $reservation,
        object $calendar,
        array $data
    ): array {
        $calendar_id = (int) $reservation->calendar_id;

        $users = max(
            1,
            (int) (
                $reservation->users_count
                ?? 1
            )
        );

        $unit_qty = self::unit_qty_for_context(
            $calendar,
            $users
        );

        $tier_context = self::tier_context(
            $calendar
        );

        if (
            $tier_context['price_mode']
                === 'tiered'
            && $tier_context['inv_mode']
                === 'per_tier'
        ) {
            $tier_index = (
                $reservation->tier_index !== null
                && $reservation->tier_index !== ''
            )
                ? (int) $reservation->tier_index
                : self::tier_index_for_context(
                    $calendar,
                    $users
                );

        } else {
            $tier_index = null;
        }

        $items = [];

        if (
            ! empty( $data['slots'] )
            && is_array( $data['slots'] )
        ) {
            foreach ( $data['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                $gdate = sanitize_text_field(
                    (string) (
                        $slot['gdate']
                        ?? ''
                    )
                );

                $slot_start = sanitize_text_field(
                    (string) (
                        $slot['slot']
                        ?? ''
                    )
                );

                if (
                    preg_match(
                        '/^\d{2}:\d{2}$/',
                        $slot_start
                    )
                ) {
                    $slot_start .= ':00';
                }

                if (
                    ! preg_match(
                        '/^\d{4}-\d{2}-\d{2}$/',
                        $gdate
                    )
                    || ! preg_match(
                        '/^\d{2}:\d{2}:\d{2}$/',
                        $slot_start
                    )
                ) {
                    continue;
                }

                $items[
                    $gdate . '|' . $slot_start
                ] = [
                    'calendar_id' => $calendar_id,
                    'gdate'       => $gdate,
                    'slot_start'  => $slot_start,
                    'qty'         => $unit_qty,
                    'tier_index'  => $tier_index,
                    'kind'        => 'slot',

                    'slot_minutes' => GFCB_Hourly_Time::duration(
                        $data,
                        $calendar
                    ),

                    'capacity_tier_index' => GFCB_Hourly_Time::capacity_tier(
                        $reservation,
                        $calendar
                    ),
                ];
            }

        } elseif (
            ! empty( $data['anchors'] )
            && is_array( $data['anchors'] )
        ) {
            foreach ( $data['anchors'] as $anchor ) {
                $anchor = sanitize_text_field(
                    (string) $anchor
                );

                if (
                    ! preg_match(
                        '/^\d{4}-\d{2}-\d{2}$/',
                        $anchor
                    )
                ) {
                    continue;
                }

                $items[ $anchor ] = [
                    'calendar_id' => $calendar_id,
                    'gdate'       => $anchor,
                    'slot_start'  => null,
                    'qty'         => $unit_qty,
                    'tier_index'  => $tier_index,
                    'kind'        => 'period',
                ];
            }

        } elseif (
            ! empty( $data['dates'] )
            && is_array( $data['dates'] )
        ) {
            foreach ( $data['dates'] as $date ) {
                $date = sanitize_text_field(
                    (string) $date
                );

                if (
                    ! preg_match(
                        '/^\d{4}-\d{2}-\d{2}$/',
                        $date
                    )
                ) {
                    continue;
                }

                $items[ $date ] = [
                    'calendar_id' => $calendar_id,
                    'gdate'       => $date,
                    'slot_start'  => null,
                    'qty'         => $unit_qty,
                    'tier_index'  => $tier_index,
                    'kind'        => 'daily',
                ];
            }
        }

        return [
            'items' => array_values(
                $items
            ),
            'valid' => ! empty(
                $items
            ),
        ];
    }

    private static function item_debug_label(
        array $item
    ): string {
        $label = (string) (
            $item['gdate']
            ?? ''
        );

        if (
            ! empty(
                $item['slot_start']
            )
        ) {
            $label .= ' '
                . substr(
                    (string) $item['slot_start'],
                    0,
                    5
                );
        }

        return $label !== ''
            ? $label
            : 'نامشخص';
    }

    /** جمع‌آوری آیتم‌های موجودی مستقیماً از رکورد رزرو. */
    private static function collect_reservation_items( int $reservation_id ): array {
        $rsv = GFCB_Reservation::get( $reservation_id );
        if ( ! $rsv ) {
            return [ 'items' => [], 'valid' => false ];
        }

        $cal = absint( $rsv->calendar_id );
        $calendar = $cal ? GFCB_DB::get_calendar( $cal ) : null;
        if ( ! $calendar ) {
            return [ 'items' => [], 'valid' => false ];
        }

        $items    = [];
        $data     = is_array( $rsv->items ) ? $rsv->items : [];
        $users    = max( 1, (int) ( $rsv->users_count ?? 1 ) );
        $unit_qty = self::unit_qty_for_context( $calendar, $users );

        $ctx = self::tier_context( $calendar );
        if ( $ctx['price_mode'] === 'tiered' && $ctx['inv_mode'] === 'per_tier' ) {
            $tier_index = ( $rsv->tier_index !== null && $rsv->tier_index !== '' )
                ? (int) $rsv->tier_index
                : self::tier_index_for_context( $calendar, $users );
        } else {
            $tier_index = null;
        }

        if ( ! empty( $data['anchors'] ) && is_array( $data['anchors'] ) ) {
            foreach ( $data['anchors'] as $a ) {
                $a = sanitize_text_field( (string) $a );
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $a ) ) {
                    $items[] = [ 'calendar_id' => $cal, 'gdate' => $a, 'slot_start' => null, 'qty' => $unit_qty, 'tier_index' => $tier_index, 'kind' => 'period' ];
                }
            }
        } elseif ( ! empty( $data['slots'] ) && is_array( $data['slots'] ) ) {
            foreach ( $data['slots'] as $s ) {
                if ( ! is_array( $s ) ) { continue; }
                $g    = sanitize_text_field( (string) ( $s['gdate'] ?? '' ) );
                $slot = sanitize_text_field( (string) ( $s['slot'] ?? '' ) );
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $g ) && preg_match( '/^\d{2}:\d{2}:\d{2}$/', $slot ) ) {
                    $items[] = [
                        'calendar_id' => $cal,
                        'gdate' => $g,
                        'slot_start' => $slot,
                        'qty' => $unit_qty,
                        'tier_index' => $tier_index,
                        'kind' => 'slot',

                        'slot_minutes' => GFCB_Hourly_Time::duration(
                            $data,
                            $calendar
                        ),

                        'capacity_tier_index' => GFCB_Hourly_Time::capacity_tier(
                            $rsv,
                            $calendar
                        ),
                    ];
                }
            }
        } elseif ( ! empty( $data['dates'] ) && is_array( $data['dates'] ) ) {
            foreach ( $data['dates'] as $d ) {
                $d = sanitize_text_field( (string) $d );
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
                    $items[] = [ 'calendar_id' => $cal, 'gdate' => $d, 'slot_start' => null, 'qty' => $unit_qty, 'tier_index' => $tier_index, 'kind' => 'daily' ];
                }
            }
        }

        return [ 'items' => $items, 'valid' => true ];
    }

    private static function collect_addon_needs_from_snapshot(
        array $addon_items,
        int $users,
        int $unit_count
    ): array|WP_Error {
        $users = max(
            1,
            $users
        );

        $unit_count = max(
            1,
            $unit_count
        );

        $selected = GFCB_Addons::selected_quantities_from_snapshot( $addon_items );
        if ( is_wp_error( $selected ) ) {
            return $selected;
        }
        $needs = [];

        foreach ( $addon_items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }

            $addon_id = absint(
                $item['id']
                ?? $item['addon_id']
                ?? 0
            );

            if ( $addon_id <= 0 ) {
                continue;
            }

            if ( array_key_exists( 'quantity_schema', $item ) ) {
                $needs[ $addon_id ] = ( $needs[ $addon_id ] ?? 0 ) + $selected[ $addon_id ];
                continue;
            }

            $basis = sanitize_key(
                (string) (
                    $item['basis']
                    ?? 'flat'
                )
            );

            if ( $basis === 'per_person' ) {
                $qty = $users;

            } elseif ( $basis === 'per_person_unit' ) {
                $qty = $users
                    * $unit_count;

            } else {
                $qty = 1;
            }

            $needs[ $addon_id ] = (
                $needs[ $addon_id ]
                ?? 0
            ) + $qty;
        }

        return $needs;
    }

    /** دریافت افزودنی‌های رزرو مستقیماً از رکورد رزرو. */
    private static function collect_reservation_addons(
        int $reservation_id
    ): array|WP_Error {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return [];
        }

        $addons = is_array(
            $reservation->addon_items
        )
            ? $reservation->addon_items
            : [];

        $collected = self::collect_reservation_items(
            $reservation_id
        );

        $unit_count = (
            ! empty( $collected['valid'] )
            && is_array( $collected['items'] )
        )
            ? count( $collected['items'] )
            : 1;

        return self::collect_addon_needs_from_snapshot(
            $addons,
            max(
                1,
                (int) (
                    $reservation->users_count
                    ?? 1
                )
            ),
            $unit_count
        );
    }

    /**
     * تأیید اتمیک موجودی مستقیماً بر اساس رکورد رزرو.
     */
    public static function confirm_booking_native(
        int $reservation_id,
        string $txn = '',
        bool $manage_transaction = true,
        ?string &$failure_code = null
    ): bool {
        global $wpdb;

        $failure_code = null;

        if ( $reservation_id <= 0 ) {
            $failure_code = 'booking_reservation_invalid';

            return false;
        }

        if (
            $manage_transaction
            && false === $wpdb->query( 'START TRANSACTION' )
        ) {
            $failure_code = 'booking_begin_failed';

            return false;
        }

        try {
            $locked = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT id FROM ' . GFCB_DB::reservations_table() . '
                     WHERE id = %d FOR UPDATE',
                    $reservation_id
                )
            );

            if ( ! $locked ) {
                throw new RuntimeException(
                    'booking_reservation_missing'
                );
            }

            $rsv = GFCB_Reservation::get( $reservation_id );

            if (
                ! $rsv
                || ! in_array(
                    (string) $rsv->status,
                    [
                        GFCB_Order_Status::PENDING,
                        GFCB_Order_Status::FAILED,
                        GFCB_Order_Status::AWAITING_REVIEW,
                        GFCB_Order_Status::CONFIRMED,
                    ],
                    true
                )
            ) {
                throw new RuntimeException(
                    'booking_order_status_invalid'
                );
            }

            $bookings = GFCB_DB::bookings_table();

            $already = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$bookings}
                     WHERE entry_id = %d
                       AND status = 'confirmed'",
                    $reservation_id
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException(
                    'booking_existing_read_failed'
                );
            }

            if ( (int) $already === 0 ) {
                $collected = self::collect_reservation_items(
                    $reservation_id
                );

                if (
                    empty( $collected['valid'] )
                    || empty( $collected['items'] )
                ) {
                    throw new RuntimeException(
                        'booking_items_invalid'
                    );
                }

                $calendar_lock = $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT id FROM ' . GFCB_DB::calendars_table() . '
                         WHERE id = %d FOR UPDATE',
                        (int) $rsv->calendar_id
                    )
                );

                if ( ! $calendar_lock ) {
                    throw new RuntimeException(
                        'booking_calendar_missing'
                    );
                }

                $items = $collected['items'];

                $addon_needs = self::collect_reservation_addons(
                    $reservation_id
                );
                if ( is_wp_error( $addon_needs ) ) {
                    throw new RuntimeException( $addon_needs->get_error_message() );
                }

                ksort(
                    $addon_needs,
                    SORT_NUMERIC
                );

                foreach ( $items as $item ) {
                    $base = self::base_inventory_for_item(
                        $item
                    );

                    if ( $wpdb->last_error !== '' ) {
                        throw new RuntimeException(
                            'booking_base_capacity_read_failed'
                        );
                    }

                    $used = self::locked_confirmed_qty(
                        $item
                    );

                    if ( $wpdb->last_error !== '' ) {
                        throw new RuntimeException(
                            'booking_capacity_read_failed'
                        );
                    }

                    if (
                        $base - $used
                        < (int) $item['qty']
                    ) {
                        throw new RuntimeException(
                            'booking_capacity_unavailable'
                        );
                    }
                }

                foreach ( $addon_needs as $aid => $need ) {
                    $addon = $wpdb->get_row(
                        $wpdb->prepare(
                            'SELECT id, inventory
                             FROM ' . GFCB_DB::addons_table() . '
                             WHERE id = %d FOR UPDATE',
                            (int) $aid
                        )
                    );

                    if ( ! $addon ) {
                        throw new RuntimeException(
                            'booking_addon_missing'
                        );
                    }

                    if ( $addon->inventory !== null ) {
                        $used = self::locked_addon_confirmed(
                            (int) $aid
                        );

                        if ( $wpdb->last_error !== '' ) {
                            throw new RuntimeException(
                                'booking_addon_capacity_read_failed'
                            );
                        }

                        if (
                            (int) $addon->inventory - $used
                            < (int) $need
                        ) {
                            throw new RuntimeException(
                                'booking_addon_capacity_unavailable'
                            );
                        }
                    }
                }

                foreach ( $items as $item ) {
                    $inserted = $wpdb->insert(
                        $bookings,
                        [
                            'calendar_id'    => (int) $item['calendar_id'],
                            'gdate'          => (string) $item['gdate'],
                            'slot_start'     => $item['slot_start'],
                            'qty'            => (int) $item['qty'],
                            'tier_index'     => $item['tier_index'],
                            'entry_id'       => $reservation_id,
                            'transaction_id' => sanitize_text_field( $txn ),
                            'status'         => 'confirmed',
                            'created_at'     => current_time( 'mysql' ),
                        ]
                    );

                    if ( $inserted !== 1 ) {
                        throw new RuntimeException(
                            'booking_insert_failed'
                        );
                    }
                }

                foreach ( $addon_needs as $aid => $need ) {
                    $inserted = $wpdb->insert(
                        GFCB_DB::addon_bookings_table(),
                        [
                            'addon_id'   => (int) $aid,
                            'entry_id'   => $reservation_id,
                            'qty'        => (int) $need,
                            'status'     => 'confirmed',
                            'created_at' => current_time( 'mysql' ),
                        ]
                    );

                    if ( $inserted !== 1 ) {
                        throw new RuntimeException(
                            'booking_addon_insert_failed'
                        );
                    }
                }
            }

            if (
                (int) $rsv->coupon_id > 0
                && ! GFCB_Coupons::commit_for_reservation(
                    $reservation_id,
                    false
                )
            ) {
                throw new RuntimeException(
                    'booking_coupon_commit_failed'
                );
            }

            if (
                $manage_transaction
                && false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'booking_commit_failed'
                );
            }

            return true;
        } catch ( Throwable $exception ) {
            $failure_code = $exception->getMessage();

            if ( $manage_transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }

            return false;
        }
    }
}