<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Data Controller نقشه اشغال صفحه «رزروها در یک نگاه».
 *
 * این کلاس فقط عملیات خواندنی انجام می‌دهد و هیچ وضعیت،
 * موجودی، سفارش یا Workflow را تغییر نمی‌دهد.
 */
class GFCB_Admin_Overview_Occupancy {

    const NONCE_ACTION = 'gfcb_overview_occupancy';

    const AJAX_MAP = 'gfcb_overview_occupancy_map';

    const AJAX_MONTH = 'gfcb_overview_month_summary';

    const AJAX_PREVIEW = 'gfcb_overview_reservation_preview';

    private static bool $initialized = false;

    public static function init(): void {
        if ( self::$initialized ) {
            return;
        }

        self::$initialized = true;

        add_action(
            'wp_ajax_' . self::AJAX_MAP,
            [
                __CLASS__,
                'ajax_map',
            ]
        );

        add_action(
            'wp_ajax_' . self::AJAX_MONTH,
            [
                __CLASS__,
                'ajax_month_summary',
            ]
        );

        add_action(
            'wp_ajax_' . self::AJAX_PREVIEW,
            [
                __CLASS__,
                'ajax_reservation_preview',
            ]
        );
    }

    /**
     * خروجی اصلی نقشه اشغال.
     */
    public static function render(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            return;
        }

        $catalog = self::calendar_catalog();

        echo '<section class="gfcb-occupancy" id="gfcb-overview-occupancy">';

        echo '<div class="gfcb-occupancy-head">';

        echo '<div>';
        echo '<h3>نقشه اشغال و ظرفیت</h3>';
        echo '<p>مشاهده یکپارچه ظرفیت آزاد و رزروهای تأییدشده همه تقویم‌ها.</p>';
        echo '</div>';

        echo '<div class="gfcb-occupancy-head-actions">';

        echo '<span class="gfcb-occupancy-updated">';
        echo 'آخرین به‌روزرسانی: ';
        echo '<b>—</b>';
        echo '</span>';

        echo '<button type="button" class="button gfcb-occupancy-refresh">';
        echo '<span class="dashicons dashicons-update" aria-hidden="true"></span>';
        echo 'به‌روزرسانی';
        echo '</button>';

        echo '<div class="gfcb-occupancy-density">';
        echo '<button type="button" class="is-active" data-density="normal">عادی</button>';
        echo '<button type="button" data-density="compact">فشرده</button>';
        echo '</div>';

        echo '</div>';

        /*
         * پایان gfcb-occupancy-head.
         *
         * بدون این تگ، تقویم ماهانه، Toolbar، Summary و نقشه
         * همگی داخل Header فلکس قرار می‌گیرند.
         */
        echo '</div>';

        echo '<div class="gfcb-occupancy-month">';

        echo '<div class="gfcb-occupancy-month-head">';

        echo '<div>';
        echo '<strong class="gfcb-occupancy-month-title">در حال بارگذاری ماه…</strong>';
        echo '<span>برای مشاهده جزئیات هر روز روی آن کلیک کنید.</span>';
        echo '</div>';

        echo '<div class="gfcb-occupancy-month-nav">';
        echo '<button type="button" class="button gfcb-occupancy-month-prev">ماه قبل</button>';
        echo '<button type="button" class="button gfcb-occupancy-month-today">ماه جاری</button>';
        echo '<button type="button" class="button gfcb-occupancy-month-next">ماه بعد</button>';

        echo '<button type="button" class="button gfcb-occupancy-month-toggle" aria-expanded="true">';
        echo '<span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span>';
        echo '<span>جمع‌کردن</span>';
        echo '</button>';

        echo '</div>';

        echo '</div>';

        echo '<div class="gfcb-occupancy-month-weekdays">';

        foreach ( GFCB_Jalali::$weekdays as $weekday ) {
            echo '<span>'
                . esc_html( $weekday )
                . '</span>';
        }

        echo '</div>';

        echo '<div class="gfcb-occupancy-month-loading" hidden>';
        echo '<span class="spinner is-active"></span>';
        echo '<span>در حال دریافت تقویم ماهانه…</span>';
        echo '</div>';

        echo '<div class="gfcb-occupancy-month-error" hidden></div>';

        echo '<div class="gfcb-occupancy-month-grid"></div>';

        echo '</div>';

        if ( empty( $catalog ) ) {
            echo '<div class="gfcb-occupancy-empty">';
            echo 'هیچ تقویم فعالی برای نمایش وجود ندارد.';
            echo '</div>';
            echo '</section>';
            return;
        }

        echo '<div class="gfcb-occupancy-toolbar">';

        echo '<div class="gfcb-occupancy-nav">';
        echo '<button type="button" class="button gfcb-occupancy-prev">هفته قبل</button>';
        echo '<button type="button" class="button gfcb-occupancy-today">امروز</button>';
        echo '<button type="button" class="button gfcb-occupancy-next">هفته بعد</button>';
        echo '</div>';

        echo '<div class="gfcb-occupancy-zoom" role="group" aria-label="مقیاس زمانی">';

        $zooms = [
            'day'    => 'امروز',
            'week'   => 'هفته',
            'month'  => 'ماه',
            'season' => 'فصل',
        ];

        foreach ( $zooms as $zoom => $label ) {
            echo '<button type="button" data-zoom="'
                . esc_attr( $zoom )
                . '" class="'
                . (
                    $zoom === 'week'
                        ? 'is-active'
                        : ''
                )
                . '">'
                . esc_html( $label )
                . '</button>';
        }

        echo '</div>';

        echo '<label>';
        echo '<span>نوع تقویم</span>';
        echo '<select class="gfcb-occupancy-type">';

        echo '<option value="">همه نوع‌ها</option>';
        echo '<option value="hourly">ساعتی</option>';
        echo '<option value="daily">روزانه</option>';
        echo '<option value="weekly">هفتگی</option>';
        echo '<option value="monthly">ماهانه</option>';

        echo '</select>';
        echo '</label>';

        echo '<label>';
        echo '<span>تقویم</span>';
        echo '<select class="gfcb-occupancy-calendar">';
        echo '<option value="0">همه تقویم‌ها</option>';

        foreach ( $catalog as $calendar ) {
            echo '<option value="'
                . esc_attr( $calendar['id'] )
                . '" data-type="'
                . esc_attr( $calendar['type'] )
                . '">';

            echo esc_html(
                $calendar['name']
                . ' — '
                . $calendar['type_label']
            );

            echo '</option>';
        }

        echo '</select>';
        echo '</label>';

        echo '<label class="gfcb-occupancy-search-wrap">';
        echo '<span>جستجو</span>';
        echo '<input type="search" class="gfcb-occupancy-search" placeholder="شماره سفارش یا نام مشتری">';
        echo '</label>';

        echo '<label class="gfcb-occupancy-check">';
        echo '<input type="checkbox" class="gfcb-occupancy-hide-empty">';
        echo '<span>مخفی‌کردن ردیف‌های خالی</span>';
        echo '</label>';

        echo '</div>';

        echo '<div class="gfcb-occupancy-period">';

        echo '<strong class="gfcb-occupancy-period-label">در حال بارگذاری…</strong>';

        echo '<div class="gfcb-occupancy-legend">';
        echo '<span><i class="is-free"></i> آزاد</span>';
        echo '<span><i class="is-partial"></i> دارای رزرو</span>';
        echo '<span><i class="is-full"></i> تکمیل</span>';
        echo '<span><i class="is-unavailable"></i> غیرفعال</span>';
        echo '<span><i class="is-offday"></i> تعطیل ثابت</span>';
        echo '<span><i class="is-holiday"></i> تعطیل رسمی</span>';
        echo '</div>';

        echo '</div>';

        echo '<div class="gfcb-occupancy-summary">';

        echo '<div>';
        echo '<span>سفارش‌ها</span>';
        echo '<b data-summary="reservation_count">۰</b>';
        echo '</div>';

        echo '<div>';
        echo '<span>در حال اجرا</span>';
        echo '<b data-summary="current_count">۰</b>';
        echo '</div>';

        echo '<div>';
        echo '<span>آینده</span>';
        echo '<b data-summary="future_count">۰</b>';
        echo '</div>';

        echo '<div>';
        echo '<span>ظرفیت آزاد</span>';
        echo '<b data-summary="available">۰</b>';
        echo '</div>';

        echo '<div class="is-danger">';
        echo '<span>نیازمند اقدام</span>';
        echo '<b data-summary="needs_action_count">۰</b>';
        echo '</div>';

        echo '</div>';

        echo '<div class="gfcb-occupancy-loading" hidden>';
        echo '<span class="spinner is-active"></span>';
        echo '<span>در حال دریافت نقشه اشغال…</span>';
        echo '</div>';

        echo '<div class="gfcb-occupancy-error" hidden></div>';

        echo '<div class="gfcb-occupancy-board"></div>';

        echo '<aside class="gfcb-occupancy-drawer" hidden>';

        echo '<button type="button" class="gfcb-occupancy-drawer-close" aria-label="بستن">×</button>';

        echo '<div class="gfcb-occupancy-drawer-content"></div>';

        echo '</aside>';

        echo '<div class="gfcb-occupancy-drawer-backdrop" hidden></div>';

        echo '</section>';
    }

    /**
     * فهرست تقویم‌های فعال قابل نمایش در داشبورد.
     */
    public static function calendar_catalog(): array {
        $calendars = GFCB_DB::get_calendars();

        $catalog = [];

        foreach ( (array) $calendars as $calendar ) {
            if (
                ! $calendar
                || empty( $calendar->id )
                || isset( $calendar->is_active )
                    && (int) $calendar->is_active !== 1
            ) {
                continue;
            }

            $type = sanitize_key(
                (string) (
                    $calendar->type
                    ?? ''
                )
            );

            if (
                ! in_array(
                    $type,
                    [
                        'hourly',
                        'daily',
                        'weekly',
                        'monthly',
                    ],
                    true
                )
            ) {
                continue;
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

            $tiers = [];

            if (
                $price_mode === 'tiered'
                && $inventory_mode === 'per_tier'
            ) {
                foreach (
                    GFCB_Pricing::get_user_tiers(
                        (int) $calendar->id
                    )
                    as $tier_index => $tier
                ) {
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

                    $tiers[] = [
                        'index' => (int) $tier_index,

                        'min' => $min,

                        'max' => $max,

                        'label' => $min === $max
                            ? $min . ' نفر'
                            : $min . ' تا ' . $max . ' نفر',

                        'inventory' => array_key_exists(
                            'inventory',
                            $tier
                        )
                            ? max(
                                0,
                                (int) $tier['inventory']
                            )
                            : null,
                    ];
                }
            }

            $catalog[] = [
                'id' => (int) $calendar->id,

                'name' => trim(
                    (string) (
                        $calendar->name
                        ?? ''
                    )
                ) !== ''
                    ? (string) $calendar->name
                    : '#' . (int) $calendar->id,

                'type' => $type,

                'type_label' => self::calendar_type_label(
                    $type
                ),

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

                'tiers' => $tiers,
            ];
        }

        usort(
            $catalog,
            static function (
                array $left,
                array $right
            ): int {
                $type_order = [
                    'hourly'  => 10,
                    'daily'   => 20,
                    'weekly'  => 30,
                    'monthly' => 40,
                ];

                $left_type = $type_order[
                    $left['type']
                ] ?? 100;

                $right_type = $type_order[
                    $right['type']
                ] ?? 100;

                if ( $left_type !== $right_type ) {
                    return $left_type <=> $right_type;
                }

                return strnatcasecmp(
                    $left['name'],
                    $right['name']
                );
            }
        );

        return $catalog;
    }

    /**
     * AJAX نقشه اشغال یک تقویم.
     */
    public static function ajax_map(): void {
        self::authorize_ajax();

        $calendar_id = absint(
            $_POST['calendar_id']
            ?? 0
        );

        $calendar_type = sanitize_key(
            wp_unslash(
                $_POST['calendar_type']
                ?? ''
            )
        );

        if (
            $calendar_type !== ''
            && ! in_array(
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
            $calendar_type = '';
        }

        $zoom = self::normalize_zoom(
            sanitize_key(
                wp_unslash(
                    $_POST['zoom']
                    ?? 'week'
                )
            )
        );

        $focus = self::normalize_date(
            sanitize_text_field(
                wp_unslash(
                    $_POST['focus']
                    ?? current_time( 'Y-m-d' )
                )
            )
        );

        $force_refresh = ! empty(
            $_POST['force']
        );

        if ( $focus === '' ) {
            wp_send_json_error(
                [
                    'message' => 'تاریخ مرجع نقشه اشغال معتبر نیست.',
                ],
                400
            );
        }

        $range = self::resolve_range(
            $zoom,
            $focus
        );

        if ( is_wp_error( $range ) ) {
            wp_send_json_error(
                [
                    'message' => $range->get_error_message(),
                ],
                400
            );
        }

        $cache_key = 'gfcb_occ_map_'
            . md5(
                wp_json_encode(
                    [
                        'calendar_id'   => $calendar_id,
                        'calendar_type' => $calendar_type,
                        'zoom'          => $zoom,
                        'focus'         => $focus,
                        'from'          => $range['from'],
                        'to'            => $range['to'],
                        'version'       => GFCB_VERSION,
                    ]
                )
            );

        if ( ! $force_refresh ) {
            $cached_payload = get_transient(
                $cache_key
            );

            if ( is_array( $cached_payload ) ) {
                wp_send_json_success(
                    $cached_payload
                );
            }
        }

        $catalog = self::calendar_catalog();

        $selected = [];

        foreach ( $catalog as $catalog_item ) {
            if (
                $calendar_id > 0
                && (int) $catalog_item['id'] !== $calendar_id
            ) {
                continue;
            }

            if (
                $calendar_type !== ''
                && (string) $catalog_item['type'] !== $calendar_type
            ) {
                continue;
            }

            $selected[] = $catalog_item;
        }

        if ( empty( $selected ) ) {
            wp_send_json_success(
                [
                    'zoom'      => $zoom,
                    'focus'     => $focus,
                    'range'     => $range,
                    'calendars' => [],
                    'summary'   => self::empty_summary(),

                    'navigation' => self::navigation_payload(
                        $zoom,
                        $focus,
                        $range
                    ),
                ]
            );
        }

        $calendar_payloads = [];

        $aggregate = self::empty_summary();

        foreach ( $selected as $catalog_item ) {
            $calendar = GFCB_DB::get_calendar(
                (int) $catalog_item['id']
            );

            if ( ! $calendar ) {
                continue;
            }

            $snapshot = GFCB_Inventory::occupancy_snapshot(
                (int) $calendar->id,
                $range['from'],
                $range['to']
            );

            if ( is_wp_error( $snapshot ) ) {
                continue;
            }

            $snapshot = self::decorate_snapshot_dates(
                $snapshot
            );

            $snapshot = self::adapt_snapshot_to_zoom(
                $snapshot,
                $zoom
            );

            $events = self::booking_events(
                $calendar,
                $range['from'],
                $range['to']
            );

            if ( is_wp_error( $events ) ) {
                continue;
            }

            $summary = self::snapshot_summary(
                $snapshot,
                $events
            );

            $aggregate = self::merge_summary(
                $aggregate,
                $summary
            );

            $calendar_payloads[] = [
                'calendar' => $snapshot['calendar'],

                'rows' => $snapshot['rows'],

                'events' => $events,

                'summary' => $summary,
            ];
        }

        $payload = [
            'zoom'      => $zoom,
            'focus'     => $focus,
            'range'     => $range,
            'calendars' => $calendar_payloads,
            'summary'   => $aggregate,

            'navigation' => self::navigation_payload(
                $zoom,
                $focus,
                $range
            ),
        ];

        set_transient(
            $cache_key,
            $payload,
            30
        );

        wp_send_json_success(
            $payload
        );
    }
        /**
     * خلاصه ماهانه ظرفیت و سفارش‌ها.
     */
    public static function ajax_month_summary(): void {
        self::authorize_ajax();

        $focus = self::normalize_date(
            sanitize_text_field(
                wp_unslash(
                    $_POST['focus']
                    ?? current_time( 'Y-m-d' )
                )
            )
        );

        $force_refresh = ! empty(
            $_POST['force']
        );

        if ( $focus === '' ) {
            wp_send_json_error(
                [
                    'message' => 'تاریخ مرجع تقویم ماهانه معتبر نیست.',
                ],
                400
            );
        }

        $calendar_id = absint(
            $_POST['calendar_id']
            ?? 0
        );

        $calendar_type = sanitize_key(
            wp_unslash(
                $_POST['calendar_type']
                ?? ''
            )
        );

        if (
            $calendar_type !== ''
            && ! in_array(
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
            $calendar_type = '';
        }

        [
            $focus_gy,
            $focus_gm,
            $focus_gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $focus
            )
        );

        [
            $jy,
            $jm,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $focus_gy,
            $focus_gm,
            $focus_gd
        );

        $month = GFCB_Jalali::build_month(
            $jy,
            $jm
        );

        $month_days = $month['days'];

        if ( empty( $month_days ) ) {
            wp_send_json_error(
                [
                    'message' => 'روزهای ماه شمسی قابل محاسبه نیست.',
                ],
                500
            );
        }

        $from = (string) $month_days[0]['gdate'];

        $to = (string) $month_days[
            count( $month_days ) - 1
        ]['gdate'];

        $cache_key = 'gfcb_occ_month_'
            . md5(
                wp_json_encode(
                    [
                        'calendar_id'   => $calendar_id,
                        'calendar_type' => $calendar_type,
                        'jy'            => $jy,
                        'jm'            => $jm,
                        'from'          => $from,
                        'to'            => $to,
                        'version'       => GFCB_VERSION,
                    ]
                )
            );

        if ( ! $force_refresh ) {
            $cached_payload = get_transient(
                $cache_key
            );

            if ( is_array( $cached_payload ) ) {
                wp_send_json_success(
                    $cached_payload
                );
            }
        }

        $days = [];

        foreach ( $month_days as $month_day ) {
            $gdate = (string) $month_day['gdate'];

            $days[ $gdate ] = [
                'gdate' => $gdate,

                'jalali' => self::jalali_date_payload(
                    $gdate
                ),

                'col' => (int) (
                    $month_day['col']
                    ?? 0
                ),

                'reservation_ids' => [],

                'action_ids' => [],

                'available_calendar_ids' => [],

                'occupied_amount' => 0,

                'current_count' => 0,
            ];
        }

        $catalog = self::calendar_catalog();

        foreach ( $catalog as $catalog_item ) {
            if (
                $calendar_id > 0
                && (int) $catalog_item['id'] !== $calendar_id
            ) {
                continue;
            }

            if (
                $calendar_type !== ''
                && (string) $catalog_item['type'] !== $calendar_type
            ) {
                continue;
            }

            $calendar = GFCB_DB::get_calendar(
                (int) $catalog_item['id']
            );

            if ( ! $calendar ) {
                continue;
            }

            $snapshot = GFCB_Inventory::occupancy_snapshot(
                (int) $calendar->id,
                $from,
                $to
            );

            if ( ! is_wp_error( $snapshot ) ) {
                foreach (
                    $snapshot['rows']
                    ?? []
                    as $row
                ) {
                    foreach (
                        $row['cells']
                        ?? []
                        as $cell
                    ) {
                        $cell_from = (string) (
                            $cell['from']
                            ?? $cell['gdate']
                            ?? $cell['anchor']
                            ?? ''
                        );

                        $cell_to = (string) (
                            $cell['to']
                            ?? $cell_from
                        );

                        if (
                            $cell_from === ''
                            || $cell_to === ''
                        ) {
                            continue;
                        }

                        foreach ( $days as $gdate => $day ) {
                            if (
                                $gdate < $cell_from
                                || $gdate > $cell_to
                            ) {
                                continue;
                            }

                            $used = max(
                                0,
                                (int) (
                                    $cell['used']
                                    ?? 0
                                )
                            );

                            $available = max(
                                0,
                                (int) (
                                    $cell['available']
                                    ?? 0
                                )
                            );

                            $days[ $gdate ]['occupied_amount'] += $used;

                            if ( $available > 0 ) {
                                $days[ $gdate ]['available_calendar_ids'][
                                    (int) $calendar->id
                                ] = true;
                            }
                        }
                    }
                }
            }

            $events = self::booking_events(
                $calendar,
                $from,
                $to
            );

            if ( is_wp_error( $events ) ) {
                continue;
            }

            foreach ( $events as $event ) {
                $event_from = (string) (
                    $event['start_date']
                    ?? ''
                );

                $event_to = (string) (
                    $event['end_date']
                    ?? $event_from
                );

                if (
                    $event_from === ''
                    || $event_to === ''
                ) {
                    continue;
                }

                foreach ( $days as $gdate => $day ) {
                    if (
                        $gdate < $event_from
                        || $gdate > $event_to
                    ) {
                        continue;
                    }

                    $reservation_id = (int) (
                        $event['reservation_id']
                        ?? 0
                    );

                    if ( $reservation_id > 0 ) {
                        $days[ $gdate ]['reservation_ids'][
                            $reservation_id
                        ] = true;

                        if ( ! empty( $event['needs_action'] ) ) {
                            $days[ $gdate ]['action_ids'][
                                $reservation_id
                            ] = true;
                        }
                    }

                    if (
                        (string) (
                            $event['temporal_status']
                            ?? ''
                        ) === 'current'
                    ) {
                        $days[ $gdate ]['current_count']++;
                    }
                }
            }
        }

        $today = current_time(
            'Y-m-d'
        );

        $official_holidays = (
            class_exists( 'GFCB_Admin' )
            && method_exists(
                'GFCB_Admin',
                'official_holidays_gmap'
            )
        )
            ? GFCB_Admin::official_holidays_gmap()
            : [];

        $output_days = [];

        foreach ( $days as $gdate => $day ) {
            $reservation_count = count(
                $day['reservation_ids']
            );

            $available_calendar_count = count(
                $day['available_calendar_ids']
            );

            $action_count = count(
                $day['action_ids']
            );

            $temporal = $gdate < $today
                ? 'past'
                : (
                    $gdate === $today
                        ? 'today'
                        : 'future'
                );

            $holiday_title = isset(
                $official_holidays[ $gdate ]
            )
                ? sanitize_text_field(
                    (string) $official_holidays[ $gdate ]
                )
                : '';

            $is_weekend = (
                $day['jalali']['weekday']
                ?? ''
            ) === 'جمعه';

            $is_official_holiday = (
                $holiday_title !== ''
                && $holiday_title !== 'جمعه'
            );

            $output_days[] = [
                'gdate' => $gdate,

                'jalali' => $day['jalali'],

                'col' => $day['col'],

                'reservation_count' => $reservation_count,

                'available_calendar_count' => $available_calendar_count,

                'occupied_amount' => (int) $day['occupied_amount'],

                'action_count' => $action_count,

                'current_count' => (int) $day['current_count'],

                'temporal' => $temporal,

                'is_weekend' => $is_weekend,

                'is_official_holiday' => $is_official_holiday,

                'holiday_title' => $holiday_title,

                'load_level' => self::month_load_level(
                    $reservation_count,
                    $available_calendar_count
                ),
            ];
        }

        $previous_focus = self::shift_jalali_month(
            $jy,
            $jm,
            -1
        );

        $next_focus = self::shift_jalali_month(
            $jy,
            $jm,
            1
        );

        $payload = [
            'month' => [
                'jy' => $jy,
                'jm' => $jm,

                'label' => GFCB_Jalali::$months[ $jm ]
                    . ' '
                    . $jy,

                'from' => $from,
                'to'   => $to,

                'first_col' => (int) (
                    $month_days[0]['col']
                    ?? 0
                ),
            ],

            'days' => $output_days,

            'navigation' => [
                'previous' => $previous_focus,
                'next'     => $next_focus,
                'today'    => current_time( 'Y-m-d' ),
            ],
        ];

        set_transient(
            $cache_key,
            $payload,
            30
        );

        wp_send_json_success(
            $payload
        );
    }

    private static function month_load_level(
        int $reservation_count,
        int $available_calendar_count
    ): string {
        if ( $reservation_count <= 0 ) {
            return $available_calendar_count > 0
                ? 'free'
                : 'unavailable';
        }

        if ( $available_calendar_count <= 0 ) {
            return 'full';
        }

        if ( $reservation_count >= 8 ) {
            return 'high';
        }

        if ( $reservation_count >= 4 ) {
            return 'medium';
        }

        return 'low';
    }


    /**
     * AJAX جزئیات سریع یک سفارش.
     */
    public static function ajax_reservation_preview(): void {
        self::authorize_ajax();

        $reservation_id = absint(
            $_POST['reservation_id']
            ?? 0
        );

        if ( $reservation_id <= 0 ) {
            wp_send_json_error(
                [
                    'message' => 'شناسه سفارش معتبر نیست.',
                ],
                400
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if (
            ! $reservation
            || ! empty( $reservation->trashed_at )
        ) {
            wp_send_json_error(
                [
                    'message' => 'سفارش موردنظر یافت نشد.',
                ],
                404
            );
        }

        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        $customer_data = is_array(
            $reservation->customer_data
            ?? null
        )
            ? $reservation->customer_data
            : [];

        $customer_name = trim(
            (string) (
                $customer_data['first_name']
                ?? ''
            )
            . ' '
            . (string) (
                $customer_data['last_name']
                ?? ''
            )
        );

        if ( $customer_name === '' ) {
            $customer_name = '—';
        }

        $request = class_exists(
            'GFCB_Order_Requests'
        )
            ? GFCB_Order_Requests::view_for_reservation(
                (int) $reservation->id
            )
            : [];

        $request_status = sanitize_key(
            (string) (
                $request['status']
                ?? ''
            )
        );

        $has_open_request = ! empty(
            $request['is_open']
        );

        $reservation_range_label = self::reservation_range_label(
            (int) $reservation->id,
            $calendar
        );

        wp_send_json_success(
            [
                'reservation' => [
                    'id' => (int) $reservation->id,

                    'booking_number' => (string) (
                        $reservation->booking_number
                        ?: '#' . (int) $reservation->id
                    ),

                    'tracking_code' => (string) (
                        $reservation->tracking_code
                        ?? ''
                    ),

                    'customer_name' => $customer_name,

                    'customer_mobile' => (string) (
                        $reservation->customer_mobile
                        ?? ''
                    ),

                    'customer_email' => (string) (
                        $reservation->customer_email
                        ?? ''
                    ),

                    'calendar_id' => (int) $reservation->calendar_id,

                    'calendar_name' => $calendar
                        ? (string) (
                            $calendar->name
                            ?: '#' . (int) $calendar->id
                        )
                        : '#' . (int) $reservation->calendar_id,

                    'calendar_type' => $calendar
                        ? sanitize_key(
                            (string) (
                                $calendar->type
                                ?? ''
                            )
                        )
                        : '',

                    'reservation_range_label' => $reservation_range_label,

                    'users_count' => max(
                        1,
                        (int) (
                            $reservation->users_count
                            ?? 1
                        )
                    ),

                    'tier_index' => $reservation->tier_index !== null
                        ? (int) $reservation->tier_index
                        : null,

                    'amount' => (float) (
                        $reservation->amount
                        ?? 0
                    ),

                    'currency' => (string) (
                        $reservation->currency
                        ?? 'IRT'
                    ),

                    'status' => (string) $reservation->status,

                    'status_label' => GFCB_Order_Status::label(
                        (string) $reservation->status
                    ),

                    'has_open_request' => $has_open_request,

                    'request_type' => sanitize_key(
                        (string) (
                            $request['type']
                            ?? ''
                        )
                    ),

                    'detail_url' => add_query_arg(
                        [
                            'page' => 'gfcb',
                            'view' => (int) $reservation->id,
                        ],
                        admin_url( 'admin.php' )
                    ),
                ],
            ]
        );
    }

    /**
     * رزروهای confirmed یک تقویم در بازه.
     *
     * برای هفتگی و ماهانه، بازه Anchorها نیز محاسبه می‌شود تا
     * دوره‌ای که روز focus داخل آن است از قلم نیفتد.
     *
     * @return array|WP_Error
     */
    private static function booking_events(
        object $calendar,
        string $from,
        string $to
    ) {
        global $wpdb;

        $calendar_id = (int) $calendar->id;

        $calendar_type = sanitize_key(
            (string) (
                $calendar->type
                ?? ''
            )
        );

        $query_from = $from;
        $query_to   = $to;

        if ( $calendar_type === 'weekly' ) {
            $query_from = self::week_anchor_for_date(
                $from
            );

            $query_to = self::week_anchor_for_date(
                $to
            );

        } elseif ( $calendar_type === 'monthly' ) {
            $query_from = self::month_anchor_for_date(
                $from
            );

            $query_to = self::month_anchor_for_date(
                $to
            );
        }

        $booking_table = GFCB_DB::bookings_table();
        $reservation_table = GFCB_DB::reservations_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT
                    b.id,
                    b.calendar_id,
                    b.gdate,
                    b.slot_start,
                    b.qty,
                    b.tier_index,
                    b.entry_id,
                    r.booking_number,
                    r.customer_data,
                    r.customer_mobile,
                    r.customer_email,
                    r.users_count,
                    r.status,
                    r.trashed_at
                 FROM {$booking_table} AS b
                 INNER JOIN {$reservation_table} AS r
                    ON r.id = b.entry_id
                 WHERE b.calendar_id = %d
                   AND b.status = 'confirmed'
                   AND b.gdate BETWEEN %s AND %s
                   AND r.trashed_at IS NULL
                 ORDER BY
                    b.gdate ASC,
                    b.slot_start ASC,
                    b.entry_id ASC,
                    b.tier_index ASC,
                    b.id ASC",
                $calendar_id,
                $query_from,
                $query_to
            )
        );

        if (
            null === $rows
            && $wpdb->last_error !== ''
        ) {
            return new WP_Error(
                'occupancy_booking_query_failed',
                'دریافت رزروهای نقشه اشغال ناموفق بود.'
            );
        }

        if ( $calendar_type === 'hourly' ) {
            return self::group_hourly_events(
                $calendar,
                (array) $rows
            );
        }

        if ( $calendar_type === 'daily' ) {
            return self::group_daily_events(
                (array) $rows
            );
        }

        return self::group_period_events(
            $calendar_type,
            (array) $rows
        );
    }

    /**
     * ادغام Slotهای متوالی یک سفارش ساعتی.
     */
    private static function group_hourly_events(
        object $calendar,
        array $rows
    ): array {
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

        $groups = [];

        foreach ( $rows as $row ) {
            $slot_start = self::normalize_time(
                (string) (
                    $row->slot_start
                    ?? ''
                )
            );

            if ( $slot_start === '' ) {
                continue;
            }

            $tier_key = $row->tier_index !== null
                ? (string) (int) $row->tier_index
                : 'shared';

            $group_key = (int) $row->entry_id
                . '|'
                . (string) $row->gdate
                . '|'
                . $tier_key
                . '|'
                . max(
                    1,
                    (int) (
                        $row->qty
                        ?? 1
                    )
                );

            if ( ! isset( $groups[ $group_key ] ) ) {
                $groups[ $group_key ] = [];
            }

            $groups[ $group_key ][] = $row;
        }

        $events = [];

        foreach ( $groups as $group_rows ) {
            usort(
                $group_rows,
                static function (
                    object $left,
                    object $right
                ): int {
                    return strcmp(
                        (string) $left->slot_start,
                        (string) $right->slot_start
                    );
                }
            );

            $segment = [];

            foreach ( $group_rows as $row ) {
                if ( empty( $segment ) ) {
                    $segment[] = $row;
                    continue;
                }

                $previous = $segment[
                    count( $segment ) - 1
                ];

                $expected = self::time_add_minutes(
                    (string) $previous->slot_start,
                    $slot_minutes
                );

                $current = self::normalize_time(
                    (string) $row->slot_start
                );

                if ( $expected === $current ) {
                    $segment[] = $row;
                    continue;
                }

                $events[] = self::hourly_segment_payload(
                    $segment,
                    $slot_minutes
                );

                $segment = [
                    $row,
                ];
            }

            if ( ! empty( $segment ) ) {
                $events[] = self::hourly_segment_payload(
                    $segment,
                    $slot_minutes
                );
            }
        }

        usort(
            $events,
            [
                __CLASS__,
                'sort_events',
            ]
        );

        return $events;
    }

    private static function hourly_segment_payload(
        array $segment,
        int $slot_minutes
    ): array {
        $first = $segment[0];

        $last = $segment[
            count( $segment ) - 1
        ];

        $start_time = self::normalize_time(
            (string) $first->slot_start
        );

        $end_time = self::time_add_minutes(
            (string) $last->slot_start,
            $slot_minutes
        );

        return self::event_payload(
            $first,
            'hourly',
            (string) $first->gdate,
            (string) $first->gdate,
            $start_time,
            $end_time,
            count( $segment )
        );
    }

    /**
     * ادغام روزهای متوالی یک سفارش روزانه.
     */
    private static function group_daily_events(
        array $rows
    ): array {
        $groups = [];

        foreach ( $rows as $row ) {
            $tier_key = $row->tier_index !== null
                ? (string) (int) $row->tier_index
                : 'shared';

            $group_key = (int) $row->entry_id
                . '|'
                . $tier_key
                . '|'
                . max(
                    1,
                    (int) (
                        $row->qty
                        ?? 1
                    )
                );

            if ( ! isset( $groups[ $group_key ] ) ) {
                $groups[ $group_key ] = [];
            }

            $groups[ $group_key ][] = $row;
        }

        $events = [];

        foreach ( $groups as $group_rows ) {
            usort(
                $group_rows,
                static function (
                    object $left,
                    object $right
                ): int {
                    return strcmp(
                        (string) $left->gdate,
                        (string) $right->gdate
                    );
                }
            );

            $segment = [];

            foreach ( $group_rows as $row ) {
                if ( empty( $segment ) ) {
                    $segment[] = $row;
                    continue;
                }

                $previous = $segment[
                    count( $segment ) - 1
                ];

                $expected = gmdate(
                    'Y-m-d',
                    strtotime(
                        (string) $previous->gdate
                        . ' +1 day'
                    )
                );

                if (
                    $expected
                    === (string) $row->gdate
                ) {
                    $segment[] = $row;
                    continue;
                }

                $events[] = self::daily_segment_payload(
                    $segment
                );

                $segment = [
                    $row,
                ];
            }

            if ( ! empty( $segment ) ) {
                $events[] = self::daily_segment_payload(
                    $segment
                );
            }
        }

        usort(
            $events,
            [
                __CLASS__,
                'sort_events',
            ]
        );

        return $events;
    }

    private static function daily_segment_payload(
        array $segment
    ): array {
        $first = $segment[0];

        $last = $segment[
            count( $segment ) - 1
        ];

        return self::event_payload(
            $first,
            'daily',
            (string) $first->gdate,
            (string) $last->gdate,
            '',
            '',
            count( $segment )
        );
    }

    /**
     * رویدادهای هفتگی و ماهانه.
     */
    private static function group_period_events(
        string $calendar_type,
        array $rows
    ): array {
        $events = [];

        foreach ( $rows as $row ) {
            $start_date = (string) $row->gdate;

            if ( $calendar_type === 'weekly' ) {
                $end_date = gmdate(
                    'Y-m-d',
                    strtotime(
                        $start_date
                        . ' +6 days'
                    )
                );

            } else {
                [
                    $gy,
                    $gm,
                    $gd,
                ] = array_map(
                    'intval',
                    explode(
                        '-',
                        $start_date
                    )
                );

                [
                    $jy,
                    $jm,
                ] = GFCB_Jalali::gregorian_to_jalali(
                    $gy,
                    $gm,
                    $gd
                );

                $last_day = GFCB_Jalali::days_in_month(
                    $jy,
                    $jm
                );

                [
                    $end_gy,
                    $end_gm,
                    $end_gd,
                ] = GFCB_Jalali::jalali_to_gregorian(
                    $jy,
                    $jm,
                    $last_day
                );

                $end_date = sprintf(
                    '%04d-%02d-%02d',
                    $end_gy,
                    $end_gm,
                    $end_gd
                );
            }

            $events[] = self::event_payload(
                $row,
                $calendar_type,
                $start_date,
                $end_date,
                '',
                '',
                1
            );
        }

        usort(
            $events,
            [
                __CLASS__,
                'sort_events',
            ]
        );

        return $events;
    }

    private static function event_payload(
        object $row,
        string $type,
        string $start_date,
        string $end_date,
        string $start_time,
        string $end_time,
        int $unit_count
    ): array {
        $customer_data = self::decode_customer_data(
            $row->customer_data
            ?? null
        );

        $customer_name = trim(
            (string) (
                $customer_data['first_name']
                ?? ''
            )
            . ' '
            . (string) (
                $customer_data['last_name']
                ?? ''
            )
        );

        if ( $customer_name === '' ) {
            $customer_name = '—';
        }

        $request = class_exists(
            'GFCB_Order_Requests'
        )
            ? GFCB_Order_Requests::view_for_reservation(
                (int) $row->id
            )
            : [];

        $request_status = sanitize_key(
            (string) (
                $request['status']
                ?? ''
            )
        );

        $has_open_request = ! empty(
            $request['is_open']
        );

        $needs_action = (
            (string) $row->status
                === GFCB_Order_Status::AWAITING_REVIEW
            || $has_open_request
        );

        return [
            'reservation_id' => (int) $row->entry_id,

            'booking_number' => (string) (
                $row->booking_number
                ?: '#' . (int) $row->entry_id
            ),

            'customer_name' => $customer_name,

            'customer_mobile' => (string) (
                $row->customer_mobile
                ?? ''
            ),

            'customer_email' => (string) (
                $row->customer_email
                ?? ''
            ),

            'type' => $type,

            'start_date' => $start_date,

            'end_date' => $end_date,

            'start_date_jalali' => self::jalali_date_payload(
                $start_date
            ),

            'end_date_jalali' => self::jalali_date_payload(
                $end_date
            ),

            'start_time' => $start_time,

            'end_time' => $end_time,

            'qty' => max(
                1,
                (int) (
                    $row->qty
                    ?? 1
                )
            ),

            'unit_count' => max(
                1,
                $unit_count
            ),

            'users_count' => max(
                1,
                (int) (
                    $row->users_count
                    ?? 1
                )
            ),

            'tier_index' => $row->tier_index !== null
                ? (int) $row->tier_index
                : null,

            'status' => (string) $row->status,

            'status_label' => GFCB_Order_Status::label(
                (string) $row->status
            ),

            'has_open_request' => $has_open_request,

            'needs_action' => $needs_action,

            'temporal_status' => self::temporal_status(
                $start_date,
                $end_date,
                $start_time,
                $end_time
            ),
        ];
    }

    /**
     * افزودن برچسب‌های شمسی به Cellهای Snapshot.
     *
     * تاریخ میلادی به‌عنوان کلید داخلی حفظ می‌شود، اما هیچ‌گاه
     * مستقیماً در UI نمایش داده نخواهد شد.
     */
    private static function decorate_snapshot_dates(
        array $snapshot
    ): array {
        if (
            empty( $snapshot['rows'] )
            || ! is_array( $snapshot['rows'] )
        ) {
            return $snapshot;
        }

        $calendar_id = (int) (
            $snapshot['calendar']['id']
            ?? 0
        );

        $calendar_type = sanitize_key(
            (string) (
                $snapshot['calendar']['type']
                ?? ''
            )
        );

        $official_holidays = (
            class_exists( 'GFCB_Admin' )
            && method_exists(
                'GFCB_Admin',
                'official_holidays_gmap'
            )
        )
            ? GFCB_Admin::official_holidays_gmap()
            : [];

        foreach (
            $snapshot['rows']
            as $row_index => $row
        ) {
            if (
                empty( $row['cells'] )
                || ! is_array( $row['cells'] )
            ) {
                continue;
            }

            foreach (
                $row['cells']
                as $cell_index => $cell
            ) {
                $gdate = (string) (
                    $cell['gdate']
                    ?? $cell['anchor']
                    ?? $cell['from']
                    ?? ''
                );

                if ( $gdate === '' ) {
                    continue;
                }

                $date_payload = self::jalali_date_payload(
                    $gdate
                );

                $holiday_title = isset(
                    $official_holidays[ $gdate ]
                )
                    ? sanitize_text_field(
                        (string) $official_holidays[ $gdate ]
                    )
                    : '';

                $is_fixed_offday = (
                    $calendar_id > 0
                    && in_array(
                        $calendar_type,
                        [
                            'hourly',
                            'daily',
                        ],
                        true
                    )
                    && GFCB_Inventory::is_offday(
                        $calendar_id,
                        $gdate
                    )
                );

                $snapshot['rows'][ $row_index ]['cells'][ $cell_index ]['jalali'] =
                    $date_payload;

                $snapshot['rows'][ $row_index ]['cells'][ $cell_index ]['is_official_holiday'] =
                    $holiday_title !== ''
                    && $holiday_title !== 'جمعه';

                $snapshot['rows'][ $row_index ]['cells'][ $cell_index ]['is_weekend'] =
                    (
                        $date_payload['weekday']
                        ?? ''
                    ) === 'جمعه';

                $snapshot['rows'][ $row_index ]['cells'][ $cell_index ]['is_fixed_offday'] =
                    $is_fixed_offday;

                $snapshot['rows'][ $row_index ]['cells'][ $cell_index ]['holiday_title'] =
                    $holiday_title;

                if (
                    isset(
                        $cell['from']
                    )
                ) {
                    $snapshot['rows'][ $row_index ]['cells'][ $cell_index ]['from_jalali'] =
                        self::jalali_date_payload(
                            (string) $cell['from']
                        );
                }

                if (
                    isset(
                        $cell['to']
                    )
                ) {
                    $snapshot['rows'][ $row_index ]['cells'][ $cell_index ]['to_jalali'] =
                        self::jalali_date_payload(
                            (string) $cell['to']
                        );
                }
            }
        }

        return $snapshot;
    }

    /**
     * اطلاعات نمایشی تاریخ شمسی.
     */
    private static function jalali_date_payload(
        string $gdate
    ): array {
        if (
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $gdate
            )
        ) {
            return [
                'full'         => '',
                'short'        => '',
                'day'          => 0,
                'month'        => 0,
                'year'         => 0,
                'month_name'   => '',
                'weekday'      => '',
                'weekday_short'=> '',
            ];
        }

        [
            $gy,
            $gm,
            $gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $gdate
            )
        );

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        );

        $week_number = (
            (
                (int) gmdate(
                    'w',
                    strtotime( $gdate )
                )
            ) + 1
        ) % 7;

        $weekday = GFCB_Jalali::$weekdays[
            $week_number
        ] ?? '';

        return [
            'full' => sprintf(
                '%04d/%02d/%02d',
                $jy,
                $jm,
                $jd
            ),

            'short' => sprintf(
                '%02d/%02d',
                $jm,
                $jd
            ),

            'day'   => $jd,
            'month' => $jm,
            'year'  => $jy,

            'month_name' => GFCB_Jalali::$months[
                $jm
            ] ?? '',

            'weekday' => $weekday,

            'weekday_short' => $weekday !== ''
                ? mb_substr(
                    $weekday,
                    0,
                    1
                )
                : '',
        ];
    }

    /**
     * تطبیق سطح جزئیات Snapshot با Zoom انتخاب‌شده.
     *
     * تقویم ساعتی:
     * day            => Slotها
     * week و month   => خلاصه روز
     * season         => خلاصه ماه
     *
     * تقویم روزانه:
     * day/week/month => روزها
     * season         => خلاصه ماه
     */
    private static function adapt_snapshot_to_zoom(
        array $snapshot,
        string $zoom
    ): array {
        $calendar_type = sanitize_key(
            (string) (
                $snapshot['calendar']['type']
                ?? ''
            )
        );

        $snapshot['calendar']['axis_type'] = $calendar_type;

        if (
            $calendar_type === 'hourly'
            && $zoom !== 'day'
        ) {
            if ( $zoom === 'season' ) {
                $snapshot['rows'] = self::aggregate_rows_by_jalali_month(
                    $snapshot['rows']
                    ?? []
                );

                $snapshot['calendar']['axis_type'] = 'month_summary';

            } else {
                $snapshot['rows'] = self::aggregate_rows_by_day(
                    $snapshot['rows']
                    ?? []
                );

                $snapshot['calendar']['axis_type'] = 'daily';
            }

            return $snapshot;
        }

        if (
            $calendar_type === 'daily'
            && $zoom === 'season'
        ) {
            $snapshot['rows'] = self::aggregate_rows_by_jalali_month(
                $snapshot['rows']
                ?? []
            );

            $snapshot['calendar']['axis_type'] = 'month_summary';
        }

        return $snapshot;
    }

    /**
     * تبدیل Slotهای ساعتی به Cell روزانه.
     */
    private static function aggregate_rows_by_day(
        array $rows
    ): array {
        foreach ( $rows as $row_index => $row ) {
            $grouped = [];

            foreach (
                $row['cells']
                ?? []
                as $cell
            ) {
                $gdate = (string) (
                    $cell['gdate']
                    ?? ''
                );

                if ( $gdate === '' ) {
                    continue;
                }

                if ( ! isset( $grouped[ $gdate ] ) ) {
                    $grouped[ $gdate ] = [
                        'key'   => $gdate,
                        'gdate' => $gdate,

                        'jalali' => is_array(
                            $cell['jalali']
                            ?? null
                        )
                            ? $cell['jalali']
                            : self::jalali_date_payload(
                                $gdate
                            ),

                        'used'      => 0,
                        'available' => 0,
                        'capacity'  => 0,
                    ];
                }

                $grouped[ $gdate ]['used'] += max(
                    0,
                    (int) (
                        $cell['used']
                        ?? 0
                    )
                );

                $grouped[ $gdate ]['available'] += max(
                    0,
                    (int) (
                        $cell['available']
                        ?? 0
                    )
                );

                $grouped[ $gdate ]['capacity'] += max(
                    0,
                    (int) (
                        $cell['capacity']
                        ?? 0
                    )
                );
            }

            ksort(
                $grouped
            );

            foreach ( $grouped as $key => $cell ) {
                $grouped[ $key ]['state'] = self::aggregate_cell_state(
                    (int) $cell['used'],
                    (int) $cell['available']
                );
            }

            $rows[ $row_index ]['cells'] = array_values(
                $grouped
            );
        }

        return $rows;
    }

    /**
     * تجمیع روزها یا Slotها براساس ماه شمسی.
     */
    private static function aggregate_rows_by_jalali_month(
        array $rows
    ): array {
        foreach ( $rows as $row_index => $row ) {
            $grouped = [];

            foreach (
                $row['cells']
                ?? []
                as $cell
            ) {
                $gdate = (string) (
                    $cell['gdate']
                    ?? $cell['anchor']
                    ?? $cell['from']
                    ?? ''
                );

                if ( $gdate === '' ) {
                    continue;
                }

                $jalali = is_array(
                    $cell['jalali']
                    ?? null
                )
                    ? $cell['jalali']
                    : self::jalali_date_payload(
                        $gdate
                    );

                $jalali_year = (int) (
                    $jalali['year']
                    ?? 0
                );

                $jalali_month = (int) (
                    $jalali['month']
                    ?? 0
                );

                if (
                    $jalali_year <= 0
                    || $jalali_month <= 0
                    || $jalali_month > 12
                ) {
                    continue;
                }

                $group_key = sprintf(
                    '%04d-%02d',
                    $jalali_year,
                    $jalali_month
                );

                if ( ! isset( $grouped[ $group_key ] ) ) {
                    $month_start = GFCB_Jalali::month_anchor(
                        $jalali_year,
                        $jalali_month
                    );

                    $last_day = GFCB_Jalali::days_in_month(
                        $jalali_year,
                        $jalali_month
                    );

                    [
                        $end_gy,
                        $end_gm,
                        $end_gd,
                    ] = GFCB_Jalali::jalali_to_gregorian(
                        $jalali_year,
                        $jalali_month,
                        $last_day
                    );

                    $month_end = sprintf(
                        '%04d-%02d-%02d',
                        $end_gy,
                        $end_gm,
                        $end_gd
                    );

                    $grouped[ $group_key ] = [
                        'key' => 'jmonth:'
                            . $group_key,

                        'anchor' => $month_start,

                        'from' => $month_start,

                        'to' => $month_end,

                        'label' => (
                            GFCB_Jalali::$months[
                                $jalali_month
                            ]
                            ?? ''
                        )
                            . ' '
                            . $jalali_year,

                        'jalali' => [
                            'full' => '',
                            'short' => '',

                            'day' => 1,

                            'month' => $jalali_month,

                            'year' => $jalali_year,

                            'month_name' => GFCB_Jalali::$months[
                                $jalali_month
                            ] ?? '',

                            'weekday' => '',

                            'weekday_short' => '',
                        ],

                        'used'      => 0,
                        'available' => 0,
                        'capacity'  => 0,
                    ];
                }

                $grouped[ $group_key ]['used'] += max(
                    0,
                    (int) (
                        $cell['used']
                        ?? 0
                    )
                );

                $grouped[ $group_key ]['available'] += max(
                    0,
                    (int) (
                        $cell['available']
                        ?? 0
                    )
                );

                $grouped[ $group_key ]['capacity'] += max(
                    0,
                    (int) (
                        $cell['capacity']
                        ?? 0
                    )
                );
            }

            ksort(
                $grouped
            );

            foreach ( $grouped as $key => $cell ) {
                $grouped[ $key ]['state'] = self::aggregate_cell_state(
                    (int) $cell['used'],
                    (int) $cell['available']
                );
            }

            $rows[ $row_index ]['cells'] = array_values(
                $grouped
            );
        }

        return $rows;
    }

    private static function aggregate_cell_state(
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

    private static function empty_summary(): array {
        return [
            'used'               => 0,
            'available'          => 0,
            'full_cells'         => 0,
            'partial_cells'      => 0,
            'free_cells'         => 0,
            'reservation_count'  => 0,
            'past_count'         => 0,
            'current_count'      => 0,
            'future_count'       => 0,
            'needs_action_count' => 0,
        ];
    }

    private static function merge_summary(
        array $current,
        array $next
    ): array {
        foreach (
            array_keys(
                self::empty_summary()
            )
            as $key
        ) {
            $current[ $key ] = (
                (int) (
                    $current[ $key ]
                    ?? 0
                )
            ) + (
                (int) (
                    $next[ $key ]
                    ?? 0
                )
            );
        }

        return $current;
    }

    private static function snapshot_summary(
        array $snapshot,
        array $events
    ): array {
        $used = 0;
        $available = 0;
        $full_cells = 0;
        $partial_cells = 0;
        $free_cells = 0;

        foreach (
            $snapshot['rows']
            ?? []
            as $row
        ) {
            foreach (
                $row['cells']
                ?? []
                as $cell
            ) {
                $used += max(
                    0,
                    (int) (
                        $cell['used']
                        ?? 0
                    )
                );

                $available += max(
                    0,
                    (int) (
                        $cell['available']
                        ?? 0
                    )
                );

                $state = (string) (
                    $cell['state']
                    ?? ''
                );

                if ( $state === 'full' ) {
                    $full_cells++;

                } elseif ( $state === 'partial' ) {
                    $partial_cells++;

                } elseif ( $state === 'free' ) {
                    $free_cells++;
                }
            }
        }

        $past = 0;
        $current = 0;
        $future = 0;
        $needs_action = 0;

        foreach ( $events as $event ) {
            $temporal = (string) (
                $event['temporal_status']
                ?? ''
            );

            if ( $temporal === 'past' ) {
                $past++;

            } elseif ( $temporal === 'current' ) {
                $current++;

            } elseif ( $temporal === 'future' ) {
                $future++;
            }

            if ( ! empty( $event['needs_action'] ) ) {
                $needs_action++;
            }
        }

        return [
            'used'      => $used,
            'available' => $available,

            'full_cells'    => $full_cells,
            'partial_cells' => $partial_cells,
            'free_cells'    => $free_cells,

            'reservation_count' => count(
                array_unique(
                    array_map(
                        static function (
                            array $event
                        ): int {
                            return (int) (
                                $event['reservation_id']
                                ?? 0
                            );
                        },
                        $events
                    )
                )
            ),

            'past_count'    => $past,
            'current_count' => $current,
            'future_count'  => $future,

            'needs_action_count' => $needs_action,
        ];
    }

    private static function authorize_ajax(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'شما اجازه مشاهده نقشه اشغال را ندارید.',
                ],
                403
            );
        }

        check_ajax_referer(
            self::NONCE_ACTION,
            'nonce'
        );
    }

    private static function normalize_zoom(
        string $zoom
    ): string {
        return in_array(
            $zoom,
            [
                'day',
                'week',
                'month',
                'season',
            ],
            true
        )
            ? $zoom
            : 'week';
    }

    private static function normalize_date(
        string $date
    ): string {
        if (
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $date
            )
        ) {
            return '';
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
        )
            ? sprintf(
                '%04d-%02d-%02d',
                $year,
                $month,
                $day
            )
            : '';
    }

    /**
     * @return array|WP_Error
     */
    private static function resolve_range(
        string $zoom,
        string $focus
    ) {
        [
            $gy,
            $gm,
            $gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $focus
            )
        );

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        );

        if ( $zoom === 'day' ) {
            return [
                'from'  => $focus,
                'to'    => $focus,
                'label' => self::jalali_date_label(
                    $focus
                ),
            ];
        }

        if ( $zoom === 'week' ) {
            $week = GFCB_Jalali::build_week(
                $jy,
                $jm,
                $jd
            );

            return [
                'from'  => (string) $week['start_gdate'],
                'to'    => (string) $week['end_gdate'],
                'label' => (string) $week['label'],
                'days'  => $week['days'],
            ];
        }

        if ( $zoom === 'month' ) {
            $month = GFCB_Jalali::build_month(
                $jy,
                $jm
            );

            $days = $month['days'];

            if ( empty( $days ) ) {
                return new WP_Error(
                    'occupancy_month_empty',
                    'روزهای ماه موردنظر قابل محاسبه نیست.'
                );
            }

            return [
                'from' => (string) $days[0]['gdate'],

                'to' => (string) $days[
                    count( $days ) - 1
                ]['gdate'],

                'label' => (string) $month['name']
                    . ' '
                    . (int) $month['jy'],

                'days' => $days,
            ];
        }

        $start_anchor = GFCB_Jalali::month_anchor(
            $jy,
            $jm
        );

        $total_month = (
            $jm - 1
        ) + 2;

        $end_jy = $jy
            + intdiv(
                $total_month,
                12
            );

        $end_jm = (
            $total_month % 12
        ) + 1;

        $last_day = GFCB_Jalali::days_in_month(
            $end_jy,
            $end_jm
        );

        [
            $end_gy,
            $end_gm,
            $end_gd,
        ] = GFCB_Jalali::jalali_to_gregorian(
            $end_jy,
            $end_jm,
            $last_day
        );

        return [
            'from' => $start_anchor,

            'to' => sprintf(
                '%04d-%02d-%02d',
                $end_gy,
                $end_gm,
                $end_gd
            ),

            'label' => GFCB_Jalali::$months[ $jm ]
                . ' تا '
                . GFCB_Jalali::$months[ $end_jm ]
                . ' '
                . $end_jy,
        ];
    }

    private static function navigation_payload(
        string $zoom,
        string $focus,
        array $range
    ): array {
        if ( $zoom === 'day' ) {
            return [
                'previous' => gmdate(
                    'Y-m-d',
                    strtotime(
                        $focus . ' -1 day'
                    )
                ),

                'next' => gmdate(
                    'Y-m-d',
                    strtotime(
                        $focus . ' +1 day'
                    )
                ),
            ];
        }

        if ( $zoom === 'week' ) {
            return [
                'previous' => gmdate(
                    'Y-m-d',
                    strtotime(
                        $range['from']
                        . ' -7 days'
                    )
                ),

                'next' => gmdate(
                    'Y-m-d',
                    strtotime(
                        $range['from']
                        . ' +7 days'
                    )
                ),
            ];
        }

        [
            $gy,
            $gm,
            $gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $focus
            )
        );

        [
            $jy,
            $jm,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        );

        $step = $zoom === 'season'
            ? 3
            : 1;

        return [
            'previous' => self::shift_jalali_month(
                $jy,
                $jm,
                -$step
            ),

            'next' => self::shift_jalali_month(
                $jy,
                $jm,
                $step
            ),
        ];
    }

    private static function shift_jalali_month(
        int $jy,
        int $jm,
        int $offset
    ): string {
        $total = (
            $jy * 12
        ) + (
            $jm - 1
        ) + $offset;

        $new_jy = intdiv(
            $total,
            12
        );

        $new_jm = (
            $total % 12
        );

        if ( $new_jm < 0 ) {
            $new_jm += 12;
            $new_jy--;
        }

        $new_jm++;

        [
            $gy,
            $gm,
            $gd,
        ] = GFCB_Jalali::jalali_to_gregorian(
            $new_jy,
            $new_jm,
            1
        );

        return sprintf(
            '%04d-%02d-%02d',
            $gy,
            $gm,
            $gd
        );
    }

    private static function week_anchor_for_date(
        string $date
    ): string {
        [
            $gy,
            $gm,
            $gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $date
            )
        );

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        );

        return GFCB_Jalali::week_anchor(
            $jy,
            $jm,
            $jd
        );
    }

    private static function month_anchor_for_date(
        string $date
    ): string {
        [
            $gy,
            $gm,
            $gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $date
            )
        );

        [
            $jy,
            $jm,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        );

        return GFCB_Jalali::month_anchor(
            $jy,
            $jm
        );
    }

    private static function normalize_time(
        string $time
    ): string {
        if (
            ! preg_match(
                '/^(\d{2}):(\d{2})(?::\d{2})?$/',
                $time,
                $matches
            )
        ) {
            return '';
        }

        $hour = (int) $matches[1];

        $minute = (int) $matches[2];

        if (
            $hour < 0
            || $hour > 23
            || $minute < 0
            || $minute > 59
        ) {
            return '';
        }

        return sprintf(
            '%02d:%02d',
            $hour,
            $minute
        );
    }

    private static function time_add_minutes(
        string $time,
        int $minutes
    ): string {
        $normalized = self::normalize_time(
            $time
        );

        if ( $normalized === '' ) {
            return '';
        }

        [
            $hour,
            $minute,
        ] = array_map(
            'intval',
            explode(
                ':',
                $normalized
            )
        );

        $total = (
            $hour * 60
        ) + $minute + $minutes;

        $total = max(
            0,
            min(
                24 * 60,
                $total
            )
        );

        return sprintf(
            '%02d:%02d',
            intdiv(
                $total,
                60
            ),
            $total % 60
        );
    }

    private static function temporal_status(
        string $start_date,
        string $end_date,
        string $start_time,
        string $end_time
    ): string {
        $start = strtotime(
            $start_date
            . (
                $start_time !== ''
                    ? ' ' . $start_time . ':00'
                    : ' 00:00:00'
            )
        );

        $end = strtotime(
            $end_date
            . (
                $end_time !== ''
                    ? ' ' . $end_time . ':00'
                    : ' 23:59:59'
            )
        );

        $now = current_time(
            'timestamp'
        );

        if (
            $end !== false
            && $end < $now
        ) {
            return 'past';
        }

        if (
            $start !== false
            && $start <= $now
            && $end !== false
            && $end >= $now
        ) {
            return 'current';
        }

        return 'future';
    }

    private static function decode_customer_data(
        $raw
    ): array {
        if ( is_array( $raw ) ) {
            return $raw;
        }

        if (
            ! is_string( $raw )
            || $raw === ''
        ) {
            return [];
        }

        $decoded = json_decode(
            $raw,
            true
        );

        return is_array( $decoded )
            ? $decoded
            : [];
    }

    private static function reservation_range_label(
        int $reservation_id,
        ?object $calendar
    ): string {
        global $wpdb;

        if (
            $reservation_id <= 0
            || ! $calendar
        ) {
            return '—';
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT gdate, slot_start
                 FROM ' . GFCB_DB::bookings_table() . '
                 WHERE entry_id = %d
                   AND status = %s
                 ORDER BY gdate ASC, slot_start ASC',
                $reservation_id,
                'confirmed'
            )
        );

        if ( empty( $rows ) ) {
            return '—';
        }

        $first = $rows[0];

        $last = $rows[
            count( $rows ) - 1
        ];

        $first_gdate = (string) (
            $first->gdate
            ?? ''
        );

        $last_gdate = (string) (
            $last->gdate
            ?? $first_gdate
        );

        $first_date = self::jalali_date_payload(
            $first_gdate
        );

        $last_date = self::jalali_date_payload(
            $last_gdate
        );

        $type = sanitize_key(
            (string) (
                $calendar->type
                ?? ''
            )
        );

        if ( $type === 'hourly' ) {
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

            $start_time = self::normalize_time(
                (string) (
                    $first->slot_start
                    ?? ''
                )
            );

            $end_time = self::time_add_minutes(
                (string) (
                    $last->slot_start
                    ?? ''
                ),
                $slot_minutes
            );

            $date_label = $first_date['full'] === $last_date['full']
                ? $first_date['full']
                : $first_date['full']
                    . ' تا '
                    . $last_date['full'];

            if (
                $start_time === ''
                || $end_time === ''
            ) {
                return $date_label;
            }

            return $date_label
                . ' — '
                . $start_time
                . ' تا '
                . $end_time;
        }

        if ( $type === 'weekly' ) {
            $end_gdate = gmdate(
                'Y-m-d',
                strtotime(
                    $first_gdate
                    . ' +6 days'
                )
            );

            $end_date = self::jalali_date_payload(
                $end_gdate
            );

            return $first_date['full']
                . ' تا '
                . $end_date['full'];
        }

        if ( $type === 'monthly' ) {
            [
                $anchor_gy,
                $anchor_gm,
                $anchor_gd,
            ] = array_map(
                'intval',
                explode(
                    '-',
                    $first_gdate
                )
            );

            [
                $anchor_jy,
                $anchor_jm,
            ] = GFCB_Jalali::gregorian_to_jalali(
                $anchor_gy,
                $anchor_gm,
                $anchor_gd
            );

            $last_day = GFCB_Jalali::days_in_month(
                $anchor_jy,
                $anchor_jm
            );

            [
                $end_gy,
                $end_gm,
                $end_gd,
            ] = GFCB_Jalali::jalali_to_gregorian(
                $anchor_jy,
                $anchor_jm,
                $last_day
            );

            $end_date = self::jalali_date_payload(
                sprintf(
                    '%04d-%02d-%02d',
                    $end_gy,
                    $end_gm,
                    $end_gd
                )
            );

            return $first_date['full']
                . ' تا '
                . $end_date['full'];
        }

        return $first_date['full'] === $last_date['full']
            ? $first_date['full']
            : $first_date['full']
                . ' تا '
                . $last_date['full'];
    }

    private static function jalali_date_label(
        string $gdate
    ): string {
        [
            $gy,
            $gm,
            $gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $gdate
            )
        );

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        );

        return sprintf(
            '%04d/%02d/%02d',
            $jy,
            $jm,
            $jd
        );
    }

    private static function calendar_type_label(
        string $type
    ): string {
        $labels = [
            'hourly'  => 'ساعتی',
            'daily'   => 'روزانه',
            'weekly'  => 'هفتگی',
            'monthly' => 'ماهانه',
        ];

        return $labels[ $type ]
            ?? $type;
    }

    private static function sort_events(
        array $left,
        array $right
    ): int {
        $left_key = (string) (
            $left['start_date']
            ?? ''
        )
            . ' '
            . (string) (
                $left['start_time']
                ?? ''
            );

        $right_key = (string) (
            $right['start_date']
            ?? ''
        )
            . ' '
            . (string) (
                $right['start_time']
                ?? ''
            );

        return strcmp(
            $left_key,
            $right_key
        );
    }
}