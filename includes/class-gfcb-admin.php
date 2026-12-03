<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Admin {

    public static function can_manage_calendars(): bool {
        return current_user_can( 'manage_options' );
    }

    private static function require_manage_calendars(): void {
        if ( self::can_manage_calendars() ) {
            return;
        }

        wp_die(
            'شما اجازه مدیریت تقویم‌ها را ندارید.',
            'خطای دسترسی',
            [
                'response'  => 403,
                'back_link' => true,
            ]
        );
    }

    public static function init(): void {
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );

        // هوک‌های AJAX در کلاس‌های تخصصی ثبت می‌شوند.
        if ( class_exists( 'GFCB_Admin_Calendar_Edit' ) ) {
            GFCB_Admin_Calendar_Edit::init();
        }
        if ( class_exists( 'GFCB_Admin_Settings' ) ) {
            GFCB_Admin_Settings::init();
        }
    }
    public static function official_holidays_option_key(): string {
        return 'gfcb_official_holidays';
    }

    public static function assets( $hook ): void {
        $page = sanitize_key( $_GET['page'] ?? '' );

        /*
         * همه‌ی صفحه‌های افزونه با پیشوند gfcb ثبت می‌شوند
         * (gfcb، gfcb-settings، gfcb-overview، gfcb-config،
         * gfcb-revenue، gfcb-logs، gfcb-notifications
         * و صفحه‌های مخفی gfcb-gateway و gfcb-codes).
         *
         * تطبیق پیشوندی باعث می‌شود صفحه‌های جدید هم بدون
         * ویرایش این لیست، استایل و اسکریپت پنل را دریافت کنند.
         */
        if ( $page !== 'gfcb' && strpos( $page, 'gfcb-' ) !== 0 ) {
            return;
        }
        // انتخاب لوگو در تب «قالب ایمیل» به کتابخانه رسانه نیاز دارد.
        if ( $page === 'gfcb-config' ) {
            wp_enqueue_media();
        }

        // CSS فرانت هم لود می‌شود تا ویجت تقویم ادمین ظاهر شبیه فرانت داشته باشد.
        wp_enqueue_style( 'gfcb-front', GFCB_URL . 'assets/css/gfcb-front.css', [], GFCB_VERSION );
        wp_enqueue_style( 'gfcb-admin', GFCB_URL . 'assets/css/gfcb-admin.css', [ 'gfcb-front' ], GFCB_VERSION );
        wp_enqueue_style( 'gfcb-admin-form', GFCB_URL . 'assets/css/gfcb-admin-form.css', [ 'gfcb-admin' ], GFCB_VERSION );
        wp_enqueue_style( 'gfcb-admin-pages', GFCB_URL . 'assets/css/gfcb-admin-pages.css', [ 'gfcb-admin' ], GFCB_VERSION );

        $raw_calendar_tab = $_GET['ct'] ?? '';
        $is_calendar_notify = (
            $page === 'gfcb-settings'
            && is_string( $raw_calendar_tab )
            && wp_unslash( $raw_calendar_tab ) === 'notify'
        );

        if (
            $is_calendar_notify
            || in_array(
                $page,
                [
                    'gfcb-wallet',
                    'gfcb-wallet-withdrawals',
                    'gfcb-credits',
                    'gfcb-tickets',
                ],
                true
            )
        ) {
            wp_enqueue_style(
                'gfcb-admin-finance',
                GFCB_URL . 'assets/css/gfcb-admin-finance.css',
                [
                    'gfcb-admin-pages',
                    'gfcb-admin-form',
                ],
                GFCB_VERSION
            );
        }
        if ( class_exists( 'GFCB_Theme' ) ) {
            wp_add_inline_style( 'gfcb-admin', GFCB_Theme::css_vars() );
        }
        wp_enqueue_style(
            'gfcb-jalali-datepicker',
            GFCB_URL . 'assets/css/gfcb-jalali-datepicker.css',
            [],
            GFCB_VERSION
        );

        wp_enqueue_script(
            'gfcb-jalali-datepicker',
            GFCB_URL . 'assets/js/gfcb-jalali-datepicker.js',
            [ 'jquery' ],
            GFCB_VERSION,
            true
        );

        wp_enqueue_script(
            'gfcb-admin',
            GFCB_URL . 'assets/js/gfcb-admin.js',
            [
                'jquery',
                'gfcb-jalali-datepicker',
            ],
            GFCB_VERSION,
            true
        );

        wp_enqueue_script(
            'gfcb-admin-user-picker',
            GFCB_URL . 'assets/js/gfcb-admin-user-picker.js',
            [
                'jquery',
                'gfcb-admin',
            ],
            GFCB_VERSION,
            true
        );

        if (
            $is_calendar_notify
            || in_array(
                $page,
                [
                    'gfcb-credits',
                    'gfcb-tickets',
                ],
                true
            )
        ) {
            wp_enqueue_script(
                'gfcb-admin-benefits',
                GFCB_URL . 'assets/js/gfcb-admin-benefits.js',
                [ 'jquery' ],
                GFCB_VERSION,
                true
            );
        }
        wp_enqueue_script(
            'gfcb-admin-calendar',
            GFCB_URL . 'assets/js/gfcb-admin-calendar.js',
            [
                'jquery',
                'gfcb-admin',
            ],
            GFCB_VERSION,
            true
        );

        if (
            $page === 'gfcb-overview'
            && class_exists(
                'GFCB_Admin_Overview_Occupancy'
            )
        ) {
            wp_enqueue_style(
                'gfcb-admin-overview-occupancy',
                GFCB_URL
                    . 'assets/css/gfcb-admin-overview-occupancy.css',
                [
                    'gfcb-admin-pages',
                ],
                GFCB_VERSION
            );

            wp_enqueue_script(
                'gfcb-admin-overview-occupancy',
                GFCB_URL
                    . 'assets/js/gfcb-admin-overview-occupancy.js',
                [
                    'jquery',
                    'gfcb-admin',
                ],
                GFCB_VERSION,
                true
            );

            wp_localize_script(
                'gfcb-admin-overview-occupancy',
                'GFCB_OCCUPANCY',
                [
                    'ajaxUrl' => admin_url(
                        'admin-ajax.php'
                    ),

                    'nonce' => wp_create_nonce(
                        GFCB_Admin_Overview_Occupancy::NONCE_ACTION
                    ),

                    'mapAction' => GFCB_Admin_Overview_Occupancy::AJAX_MAP,

                    'monthAction' => GFCB_Admin_Overview_Occupancy::AJAX_MONTH,

                    'previewAction' => GFCB_Admin_Overview_Occupancy::AJAX_PREVIEW,

                    'today' => current_time(
                        'Y-m-d'
                    ),

                    'currentTime' => current_time(
                        'H:i'
                    ),

                    'refreshInterval' => 60000,

                    'catalog' => GFCB_Admin_Overview_Occupancy::calendar_catalog(),
                ]
            );
        }

        if (
            $page === 'gfcb'
            && absint(
                $_GET['view'] ?? 0
            ) > 0
        ) {
            wp_enqueue_style(
                'gfcb-admin-reservation-detail',
                GFCB_URL . 'assets/css/gfcb-admin-reservation-detail.css',
                [
                    'gfcb-admin-pages',
                ],
                GFCB_VERSION
            );

            wp_enqueue_script(
                'gfcb-admin-reservation-detail',
                GFCB_URL . 'assets/js/gfcb-admin-reservation-detail.js',
                [
                    'jquery',
                    'gfcb-admin',
                ],
                GFCB_VERSION,
                true
            );

            wp_localize_script(
                'gfcb-admin-reservation-detail',
                'GFCB_DETAIL',
                [
                    'ajaxUrl' => admin_url(
                        'admin-ajax.php'
                    ),

                    'qrScript' => GFCB_URL
                        . 'assets/js/qrcode.min.js',
                ]
            );
        }

        wp_localize_script( 'gfcb-admin', 'GFCB_ADMIN', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'gfcb_admin' ),
        ] );
    }

    public static function render_settings_page(): void {
        $raw_tab = $_GET['tab'] ?? 'calendars';

        $tab = is_string( $raw_tab )
            ? sanitize_key( wp_unslash( $raw_tab ) )
            : 'calendars';

        self::require_manage_calendars();

        $tabs = [
            'calendars' => 'تقویم‌های رزرو',
            'tax' => 'مالیات بر ارزش افزوده',
            'addons' => 'افزودنی‌ها',
        ];

        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'calendars';
        }

        echo '<div class="gfcb-admin-wrap" dir="rtl">';
        echo '<h2 class="nav-tab-wrapper">';

        foreach ( $tabs as $key => $label ) {
            $url = add_query_arg(
                [
                    'page' => 'gfcb-settings',
                    'tab' => $key,
                ],
                admin_url( 'admin.php' )
            );

            echo '<a class="nav-tab'
                . ( $tab === $key ? ' nav-tab-active' : '' )
                . '" href="'
                . esc_url( $url )
                . '">'
                . esc_html( $label )
                . '</a>';
        }

        echo '</h2>';

        if ( $tab === 'tax' ) {
            GFCB_Admin_Settings::render_tax_tab();
        } elseif ( $tab === 'addons' ) {
            GFCB_Admin_Settings::render_addons_tab();
        } else {
            GFCB_Admin_Calendar_Edit::render_calendars_tab();
        }

        echo '</div>';
    }
    
    public static function apply_official_holidays_to_calendar( int $calendar_id, string $type = 'daily' ): int {
        if ( $calendar_id <= 0 ) {
            return 0;
        }

        /*
         * انتخاب «با تعطیلی‌های رسمی» باید روی خود تقویم ثبت شود؛
         * در غیر این صورت پس از تغییر فهرست رسمی نمی‌توان تقویم‌های وابسته را پیدا کرد.
         */
        GFCB_DB::save_extra_settings(
            $calendar_id,
            [
                'official_holidays_enabled' => 1,
            ]
        );

        // تقویم‌های هفتگی/ماهانه نباید به‌خاطر یک روز، کل دوره را غیرفعال کنند.
        if ( ! in_array( $type, [ 'daily', 'hourly' ], true ) ) {
            return 0;
        }

        $holidays = self::official_holidays_gmap();

        if ( $holidays === [] ) {
            return 0;
        }

        global $wpdb;

        $days_table = GFCB_DB::days_table();
        $day_rows = GFCB_DB::get_days( $calendar_id );
        $applied = 0;

        foreach ( $holidays as $gdate => $title ) {
            $row = $day_rows[ $gdate ] ?? null;

            if ( ! $row ) {
                $created = GFCB_DB::upsert_day(
                    $calendar_id,
                    $gdate,
                    [
                        'is_active' => 0,
                        'note'      => $title,
                    ]
                );

                if ( $created ) {
                    $applied++;
                }

                continue;
            }

            /*
             * تعطیلی‌های دستی و توضیحات اختصاصی مدیر را بازنویسی نکن.
             * فقط روز فعال و بدون یادداشت را به‌عنوان تعطیلی رسمی علامت بزن.
             */
            if (
                (int) $row->is_active !== 1
                || trim( (string) ( $row->note ?? '' ) ) !== ''
            ) {
                continue;
            }

            $updated = $wpdb->update(
                $days_table,
                [
                    'is_active' => 0,
                    'note'      => $title,
                ],
                [
                    'id' => (int) $row->id,
                ],
                [ '%d', '%s' ],
                [ '%d' ]
            );

            if ( false !== $updated && $updated > 0 ) {
                $applied++;
            }
        }

        GFCB_DB::flush_days_cache( $calendar_id );

        return $applied;
    }

    /**
     * ساخت نقشه‌ی تاریخ‌های میلادی تعطیلات از یک snapshot مشخص.
     *
     * @param array $all داده‌ی تعطیلات رسمی بر اساس سال شمسی.
     * @return array<string,string> تاریخ میلادی YYYY-MM-DD => عنوان تعطیلی.
     */
    public static function official_holidays_gmap_from( array $all ): array {
        $map = [];

        foreach ( $all as $items ) {
            if ( ! is_array( $items ) ) {
                continue;
            }

            foreach ( $items as $item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }

                $date = self::fa_to_en_digits(
                    (string) ( $item['date'] ?? '' )
                );

                if (
                    ! preg_match(
                        '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/',
                        $date,
                        $matches
                    )
                ) {
                    continue;
                }

                $jy = (int) $matches[1];
                $jm = (int) $matches[2];
                $jd = (int) $matches[3];

                if (
                    $jy < 1300
                    || $jy > 1600
                    || $jm < 1
                    || $jm > 12
                    || $jd < 1
                    || $jd > GFCB_Jalali::days_in_month( $jy, $jm )
                ) {
                    continue;
                }

                [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian(
                    $jy,
                    $jm,
                    $jd
                );

                $gdate = sprintf(
                    '%04d-%02d-%02d',
                    $gy,
                    $gm,
                    $gd
                );

                $title = sanitize_text_field(
                    (string) ( $item['title'] ?? 'تعطیل رسمی' )
                );

                $map[ $gdate ] = $title !== ''
                    ? $title
                    : 'تعطیل رسمی';
            }
        }

        return $map;
    }

    /** نقشه‌ی تاریخ‌های میلادی تعطیلات رسمی فعلی. */
    public static function official_holidays_gmap(): array {
        $all = get_option(
            self::official_holidays_option_key(),
            []
        );

        return is_array( $all )
            ? self::official_holidays_gmap_from( $all )
            : [];
    }

    /**
     * همگام‌سازی فهرست رسمی جدید با تمام تقویم‌هایی که از منبع رسمی استفاده می‌کنند.
     *
     * تقویم‌های قدیمی فاقد نشانگر، فقط وقتی پذیرفته می‌شوند که دست‌کم سه
     * روز غیرفعال با عنوان دقیق تعطیلات رسمی قبلی داشته باشند.
     *
     * @return array{calendars_updated:int,days_updated:int,legacy_adopted:int,failed_calendars:array}
     */
    public static function sync_official_holidays_to_calendars(
        array $previous_all,
        array $new_all
    ): array {
        global $wpdb;

        $previous_map = self::official_holidays_gmap_from(
            $previous_all
        );

        $new_map = self::official_holidays_gmap_from(
            $new_all
        );

        $stats = [
            'calendars_updated' => 0,
            'days_updated'      => 0,
            'legacy_adopted'    => 0,
            'failed_calendars'  => [],
        ];

        if ( $previous_map === [] && $new_map === [] ) {
            return $stats;
        }

        $days_table = GFCB_DB::days_table();
        $calendars = GFCB_DB::get_calendars();

        if ( ! is_array( $calendars ) ) {
            return $stats;
        }

        foreach ( $calendars as $calendar ) {
            $calendar_id = (int) ( $calendar->id ?? 0 );
            $type = (string) ( $calendar->type ?? 'daily' );

            if ( $calendar_id <= 0 ) {
                continue;
            }

            $extra = GFCB_DB::get_extra_settings(
                $calendar_id
            );

            $enabled = (int) (
                $extra['official_holidays_enabled'] ?? 0
            ) === 1;

            $day_rows = null;

            /*
             * مهاجرت بدون تغییر دیتابیس برای تقویم‌های قدیمی:
             * نسخه‌های قبلی نشانگر انتخاب را ذخیره نمی‌کردند، اما روزهای
             * رسمی را با is_active=0 و note برابر عنوان رسمی ثبت می‌کردند.
             */
            if ( ! $enabled ) {
                if ( ! in_array( $type, [ 'daily', 'hourly' ], true ) ) {
                    continue;
                }

                $day_rows = GFCB_DB::get_days(
                    $calendar_id
                );

                $legacy_matches = 0;

                foreach ( $previous_map as $gdate => $old_title ) {
                    $row = $day_rows[ $gdate ] ?? null;

                    if (
                        $row
                        && (int) $row->is_active === 0
                        && (string) ( $row->note ?? '' ) === $old_title
                    ) {
                        $legacy_matches++;
                    }
                }

                if ( $legacy_matches < 3 ) {
                    continue;
                }

                if (
                    ! GFCB_DB::save_extra_settings(
                        $calendar_id,
                        [
                            'official_holidays_enabled' => 1,
                        ]
                    )
                ) {
                    $stats['failed_calendars'][] = $calendar_id;
                    continue;
                }

                $stats['legacy_adopted']++;
                $enabled = true;
            }

            if (
                ! $enabled
                || ! in_array( $type, [ 'daily', 'hourly' ], true )
            ) {
                continue;
            }

            if ( ! is_array( $day_rows ) ) {
                $day_rows = GFCB_DB::get_days(
                    $calendar_id
                );
            }

            $calendar_changed = false;
            $calendar_failed = false;

            /*
             * ۱) روزهایی که قبلاً تعطیل رسمی بودند ولی دیگر در منبع جدید نیستند،
             * فقط وقتی هنوز دقیقاً با اثر قبلی افزونه مطابقت دارند دوباره فعال می‌شوند.
             * ۲) اگر تاریخ باقی مانده ولی عنوانش تغییر کرده باشد، فقط یادداشت عوض می‌شود.
             */
            foreach ( $previous_map as $gdate => $old_title ) {
                $row = $day_rows[ $gdate ] ?? null;

                if (
                    ! $row
                    || (int) $row->is_active !== 0
                    || (string) ( $row->note ?? '' ) !== $old_title
                ) {
                    continue;
                }

                if ( ! array_key_exists( $gdate, $new_map ) ) {
                    $updated = $wpdb->update(
                        $days_table,
                        [
                            'is_active' => 1,
                            'note'      => null,
                        ],
                        [
                            'id' => (int) $row->id,
                        ],
                        [ '%d', '%s' ],
                        [ '%d' ]
                    );
                } elseif ( $new_map[ $gdate ] !== $old_title ) {
                    $updated = $wpdb->update(
                        $days_table,
                        [
                            'note' => $new_map[ $gdate ],
                        ],
                        [
                            'id' => (int) $row->id,
                        ],
                        [ '%s' ],
                        [ '%d' ]
                    );
                } else {
                    continue;
                }

                if ( false === $updated ) {
                    $calendar_failed = true;
                    continue;
                }

                if ( $updated > 0 ) {
                    $stats['days_updated']++;
                    $calendar_changed = true;
                }
            }

            /*
             * تاریخ‌هایی که در فهرست جدید اضافه شده‌اند:
             * ردیف تازه ساخته می‌شود یا فقط روز فعالِ بدون یادداشت غیرفعال می‌شود.
             * روزهای دستیِ از قبل غیرفعال/یادداشت‌دار دست‌نخورده می‌مانند.
             */
            foreach ( $new_map as $gdate => $new_title ) {
                if ( array_key_exists( $gdate, $previous_map ) ) {
                    continue;
                }

                $row = $day_rows[ $gdate ] ?? null;

                if ( ! $row ) {
                    $created = GFCB_DB::upsert_day(
                        $calendar_id,
                        $gdate,
                        [
                            'is_active' => 0,
                            'note'      => $new_title,
                        ]
                    );

                    if ( ! $created ) {
                        $calendar_failed = true;
                        continue;
                    }

                    $stats['days_updated']++;
                    $calendar_changed = true;
                    continue;
                }

                if (
                    (int) $row->is_active !== 1
                    || trim( (string) ( $row->note ?? '' ) ) !== ''
                ) {
                    continue;
                }

                $updated = $wpdb->update(
                    $days_table,
                    [
                        'is_active' => 0,
                        'note'      => $new_title,
                    ],
                    [
                        'id' => (int) $row->id,
                    ],
                    [ '%d', '%s' ],
                    [ '%d' ]
                );

                if ( false === $updated ) {
                    $calendar_failed = true;
                    continue;
                }

                if ( $updated > 0 ) {
                    $stats['days_updated']++;
                    $calendar_changed = true;
                }
            }

            if ( $calendar_changed ) {
                GFCB_DB::flush_days_cache(
                    $calendar_id
                );

                $stats['calendars_updated']++;
            }

            if ( $calendar_failed ) {
                $stats['failed_calendars'][] = $calendar_id;
            }
        }

        return $stats;
    }

    /** تبدیل تاریخ میلادی YYYY-MM-DD به رشته‌ی شمسی YYYY/MM/DD */
    public static function greg_to_jalali_slash( string $g ): string {
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $g ) ) return '';
        [ $gy, $gm, $gd ] = array_map( 'intval', explode( '-', $g ) );
        [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali( $gy, $gm, $gd );
        return sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
    }

    /** واژه‌ی واحد بر اساس نوع تقویم — برای برچسب تخفیف حجمی */
    public static function unit_word( string $type ): string {
        switch ( $type ) {
            case 'hourly':  return 'ساعت،';
            case 'weekly':  return 'هفته،';
            case 'monthly': return 'ماه،';
            default:        return 'روز،';
        }
    }
    public static function rules_array( $json ): array {
        $r = json_decode( (string) $json, true );
        if ( ! is_array( $r ) ) return [];
        $out = [];
        foreach ( $r as $x ) {
            $out[] = [ 'min_days' => absint( $x['min_days'] ?? 0 ), 'percent' => (float) ( $x['percent'] ?? 0 ) ];
        }
        return $out;
    }
    public static function fa_to_en_digits( string $s ): string {
        $fa = [ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ];
        $ar = [ '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ];
        $en = [ '0','1','2','3','4','5','6','7','8','9' ];
        return str_replace( $fa, $en, str_replace( $ar, $en, $s ) );
    }
}