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
        // فقط تقویم‌های روز-محور (روزانه/ساعتی) روزهای تعطیل رسمی را غیرفعال می‌کنند.
        // در هفتگی/ماهانه تعطیلی فقط نمایش داده می‌شود و نباید کل دوره غیرفعال شود.
        if ( ! $calendar_id || ! in_array( $type, [ 'daily', 'hourly' ], true ) ) {
            return 0;
        }

        $all = get_option( self::official_holidays_option_key(), [] );

        if ( ! is_array( $all ) || empty( $all ) ) {
            return 0;
        }

        $applied = 0;

        foreach ( $all as $year => $items ) {
            if ( ! is_array( $items ) ) {
                continue;
            }

            foreach ( $items as $it ) {
                $date = self::fa_to_en_digits( (string) ( $it['date'] ?? '' ) );

                if ( ! preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $date, $m ) ) {
                    continue;
                }

                [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian(
                    (int) $m[1],
                    (int) $m[2],
                    (int) $m[3]
                );

                $gdate = sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );

                GFCB_DB::upsert_day( $calendar_id, $gdate, [
                    'is_active' => 0,
                    'note'      => sanitize_text_field( $it['title'] ?? 'تعطیل رسمی' ),
                ] );
                $applied++;
            }
        }

        return $applied;
    }

    /** نقشه‌ی تاریخ‌های میلادی تعطیلات رسمی: [ 'YYYY-MM-DD' => عنوان ]. */
    public static function official_holidays_gmap(): array {
        $all = get_option( self::official_holidays_option_key(), [] );
        $map = [];
        if ( ! is_array( $all ) ) { return $map; }

        foreach ( $all as $year => $items ) {
            if ( ! is_array( $items ) ) { continue; }
            foreach ( $items as $it ) {
                $date = self::fa_to_en_digits( (string) ( $it['date'] ?? '' ) );
                if ( ! preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $date, $m ) ) { continue; }
                [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian( (int) $m[1], (int) $m[2], (int) $m[3] );
                $gdate = sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
                $map[ $gdate ] = sanitize_text_field( $it['title'] ?? 'تعطیل رسمی' );
            }
        }
        return $map;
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