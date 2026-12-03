<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Ajax {

    public static function init(): void {
        $actions = [
            'get_month', 'apply_coupon',
            'get_week',
            'get_periods',
            'submit', 'repay',
        ];

        foreach ( $actions as $a ) {
            add_action( "wp_ajax_gfcb_{$a}", [ __CLASS__, $a ] );
            add_action( "wp_ajax_nopriv_gfcb_{$a}", [ __CLASS__, $a ] );
        }

        /*
         * Quote اعتبار فقط برای کاربر احراز هویت‌شده قابل دریافت است.
         */
        add_action(
            'wp_ajax_gfcb_credit_quote',
            [
                __CLASS__,
                'credit_quote',
            ]
        );
    }

    /**
     * بررسی وابستگی‌های Endpoint پیش از اجرای منطق اصلی.
     *
     * در صورت نبود یک Service، پاسخ JSON استاندارد داده می‌شود و
     * درخواست به Fatal Error تبدیل نمی‌شود.
     */
    private static function ensure_dependencies(
        array $required_classes,
        string $operation
    ): void {
        $missing = [];

        foreach ( $required_classes as $class_name ) {
            $class_name = sanitize_text_field(
                (string) $class_name
            );

            if (
                $class_name === ''
                || class_exists(
                    $class_name
                )
            ) {
                continue;
            }

            $missing[] = $class_name;
        }

        if ( empty( $missing ) ) {
            return;
        }

        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::error(
                'ajax',
                'وابستگی‌های Endpoint فرانت کامل بارگذاری نشده‌اند.',
                [
                    'operation' => sanitize_key(
                        $operation
                    ),
                    'missing' => $missing,
                ]
            );
        }

        /*
         * Status Code عمداً 200 باقی می‌ماند تا Handlerهای قدیمی
         * jQuery نیز متن خطا را از response.data دریافت کنند.
         */
        wp_send_json_error(
            [
                'code' => 'service_unavailable',
                'message' => 'بخشی از سرویس رزرو در دسترس نیست. لطفاً صفحه را تازه کنید یا با مدیریت سایت تماس بگیرید.',
                'missing_services' => current_user_can(
                    'manage_options'
                )
                    ? $missing
                    : [],
            ]
        );
    }

    private static function rate_ok( string $bucket, int $max, int $window ): bool {
        $ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) : 'na';
        $key = 'gfcb_rl_' . $bucket . '_' . md5( $ip );
        $n   = (int) get_transient( $key );

        if ( $n >= $max ) {
            return false;
        }

        set_transient( $key, $n + 1, $window );

        return true;
    }

    private static function money( $a ): string {
        return number_format_i18n( (float) $a ) . ' تومان';
    }

    private static function calendar_price_mode( int $cal ): string {
        return GFCB_Pricing::get_price_mode( $cal );
    }

    private static function calendar_tier_inventory_mode( int $cal ): string {
        return GFCB_Pricing::get_tier_inventory_mode( $cal );
    }

    private static function normalize_users(
        int $cal,
        $raw
    ): ?int {
        if (
            ( ! is_int( $raw ) && ! is_string( $raw ) )
            || ! preg_match(
                '/^[1-9][0-9]*$/D',
                (string) $raw
            )
        ) {
            return null;
        }

        $users = filter_var(
            $raw,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ]
        );

        if ( $users === false ) {
            return null;
        }

        $mode = self::calendar_price_mode( $cal );

        if ( $mode === 'fixed' ) {
            return $users <= GFCB_MAX_QTY
                ? $users
                : null;
        }

        if ( $mode !== 'tiered' ) {
            return null;
        }

        $tier = GFCB_Pricing::match_user_tier(
            $cal,
            $users
        );

        return $tier !== null
            ? $users
            : null;
    }
    
    /**
     * اعتبارسنجی اندیس پله‌ی ارسالی از کلاینت.
     * اگر اندیس معتبر و در بازه‌ی پله‌های تقویم باشد همان را برمی‌گرداند؛ در غیر این صورت null.
     */
    private static function normalize_tier_index(
        int $cal,
        $raw
    ): ?int {
        if ( $raw === null || $raw === '' ) {
            return null;
        }

        if (
            ( ! is_int( $raw ) && ! is_string( $raw ) )
            || ! preg_match(
                '/^(?:0|[1-9][0-9]*)$/D',
                (string) $raw
            )
        ) {
            return null;
        }

        $idx = filter_var(
            $raw,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                ],
            ]
        );

        if ( $idx === false ) {
            return null;
        }

        $tiers = GFCB_Pricing::get_user_tiers( $cal );

        return isset( $tiers[ $idx ] )
            ? $idx
            : null;
    }

    private static function tier_payload( int $cal ): array {
        $tiers = GFCB_Pricing::get_user_tiers( $cal );

        return array_map( function ( $t, $i ) {
            return [
                'index'     => (int) $i,
                'min'       => (int) $t['min'],
                'max'       => (int) $t['max'],
                // پله‌ی اصلی تقویم همیشه قیمت معتبر دارد (نباید null شود).
                'price'     => round( (float) ( $t['price'] ?? 0 ), 2 ),
                'inventory' => array_key_exists( 'inventory', $t ) ? (int) $t['inventory'] : null,
            ];
        }, $tiers, array_keys( $tiers ) );
    }

    private static function parse_dates_input( $raw ): array {
        $decoded = is_array( $raw )
            ? $raw
            : (
                is_string( $raw )
                    ? json_decode( wp_unslash( $raw ), true )
                    : null
            );

        if (
            ! is_array( $decoded )
            || ! array_is_list( $decoded )
            || count( $decoded ) > GFCB_MAX_DAYS
        ) {
            return [];
        }

        foreach ( $decoded as $date ) {
            if (
                ! is_string( $date )
                || ! preg_match(
                    '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',
                    $date
                )
            ) {
                return [];
            }
        }

        return array_values(
            array_unique( $decoded )
        );
    }

    private static function parse_slots_input( $raw ): array {
        if ( is_array( $raw ) ) {
            $decoded = $raw;

        } elseif ( is_string( $raw ) ) {
            $decoded = json_decode(
                wp_unslash( $raw ),
                true
            );

        } else {
            return [];
        }

        if (
            ! is_array( $decoded )
            || ! array_is_list( $decoded )
            || count( $decoded ) > GFCB_MAX_DAYS
        ) {
            return [];
        }

        $out = [];

        foreach ( $decoded as $item ) {
            if ( ! is_array( $item ) ) {
                return [];
            }

            $gdate = $item['gdate']
                ?? $item['g']
                ?? '';

            $slot = $item['slot']
                ?? $item['s']
                ?? '';

            if (
                ! is_string( $gdate )
                || ! is_string( $slot )
            ) {
                return [];
            }

            $gdate = sanitize_text_field( $gdate );
            $slot = sanitize_text_field( $slot );

            if (
                preg_match(
                    '/^\d{2}:\d{2}$/',
                    $slot
                )
            ) {
                $slot .= ':00';
            }

            if (
                ! preg_match(
                    '/^\d{4}-\d{2}-\d{2}$/',
                    $gdate
                )
                || ! preg_match(
                    '/^\d{2}:\d{2}:00$/',
                    $slot
                )
            ) {
                return [];
            }

            $out[ $gdate . '|' . $slot ] = [
                'gdate' => $gdate,
                'slot'  => $slot,
            ];

            if ( count( $out ) > GFCB_MAX_DAYS ) {
                return [];
            }
        }

        return array_values( $out );
    }

    private static function parse_anchors_input( $raw ): array {
        return self::parse_dates_input( $raw );
    }

    private static function first_tier_users( int $cal ): int {
        $tiers = GFCB_Pricing::get_user_tiers( $cal );

        if ( empty( $tiers ) ) {
            return 1;
        }

        return max( 1, (int) $tiers[0]['min'] );
    }

    private static function item_tiers_for_row( ?object $row ): array {
        if ( ! $row || ! isset( $row->price_json ) || $row->price_json === null ) {
            return [];
        }

        $tiers = GFCB_DB::sanitize_price_json( $row->price_json );

        return array_map( function ( $t, $i ) {
            return [
                'index'     => (int) $i,
                'min'       => (int) $t['min'],
                'max'       => (int) $t['max'],
                // override فقط اگر قیمت واقعاً تنظیم شده؛ وگرنه null تا فرانت از قیمت پله‌ی اصلی استفاده کند.
                'price'     => ( array_key_exists( 'price', $t ) && $t['price'] !== null && $t['price'] !== '' ) ? round( (float) $t['price'], 2 ) : null,
                'inventory' => ( array_key_exists( 'inventory', $t ) && $t['inventory'] !== null && $t['inventory'] !== '' ) ? (int) $t['inventory'] : null,
            ];
        }, $tiers, array_keys( $tiers ) );
    }

    private static function slot_tiers_for_row(
        ?object $row,
        string $slot,
        object $calendar,
        array $tiers
    ): array {
        $out = [];

        foreach ( $tiers as $tier ) {
            $price = GFCB_Pricing::hourly_slot_price(
                $calendar,
                $row,
                $slot,
                (int) $tier['min'],
                'tiered',
                (int) $tier['index']
            );

            $out[] = [
                'index'  => (int) $tier['index'],
                'min'    => (int) $tier['min'],
                'max'    => (int) $tier['max'],
                'price'  => $price['price'],
                'valid'  => $price['valid'],
                'custom' => $price['custom'],
            ];
        }

        return $out;
    }

    private static function tier_availability_for_day( int $cal, string $gdate ): array {
        $out = [];
        $tiers = GFCB_Pricing::get_user_tiers( $cal );

        foreach ( $tiers as $i => $t ) {
            $users = max( 1, (int) $t['min'] );
            $out[ (int) $i ] = GFCB_Inventory::available_qty( $cal, $gdate, '', $users, (int) $i );
        }

        return $out;
    }

    private static function tier_availability_for_slot( int $cal, string $gdate, string $slot ): array {
        $out = [];
        $tiers = GFCB_Pricing::get_user_tiers( $cal );

        foreach ( $tiers as $i => $t ) {
            $users = max( 1, (int) $t['min'] );
            $out[ (int) $i ] = GFCB_Inventory::available_slot_qty( $cal, $gdate, $slot, '', $users, (int) $i );
        }

        return $out;
    }

    private static function tier_availability_for_period( int $cal, string $anchor ): array {
        $out = [];
        $tiers = GFCB_Pricing::get_user_tiers( $cal );

        foreach ( $tiers as $i => $t ) {
            $users = max( 1, (int) $t['min'] );
            $out[ (int) $i ] = GFCB_Inventory::available_period_qty( $cal, $anchor, '', $users, (int) $i );
        }

        return $out;
    }

    private static function max_tier_availability( array $map ): int {
        if ( empty( $map ) ) {
            return 0;
        }

        return max( array_map( 'intval', array_values( $map ) ) );
    }



    /**
     * داده‌ی افزودنی‌های مجاز یک تقویم برای فرانت.
     */
    private static function addons_payload(
        int $cal
    ): array {
        $out = [];
        $calendar = GFCB_DB::get_calendar( $cal );
        $quantity_enabled = $calendar && in_array( (string) $calendar->type, [ 'daily', 'hourly', 'weekly', 'monthly' ], true );

        if (
            ! class_exists( 'GFCB_Addons' )
            || ! method_exists(
                'GFCB_Addons',
                'get_for_calendar'
            )
        ) {
            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    'ajax',
                    'سرویس افزودنی‌ها هنگام دریافت تقویم در دسترس نبود.',
                    [
                        'calendar_id' => $cal,
                    ]
                );
            }

            return [];
        }

        foreach (
            GFCB_Addons::get_for_calendar(
                $cal
            )
            as $a
        ) {
            $price = (float) $a->price;
            // موجودی در دسترس (base − confirmed)؛ null یعنی بی‌نهایت.
            $available = GFCB_Addons::available( $a );
            $out[] = [
                'id'            => (int) $a->id,
                'name'          => $a->name,
                'description'   => (string) ( $a->description ?? '' ),
                'price'         => $quantity_enabled ? round( $price, 2 ) : (int) round( $price ),
                'quantity_enabled' => $quantity_enabled
                    && (int) ( $a->quantity_enabled ?? 1 ) === 1,
                'quantity_max' => GFCB_MAX_QTY,
                'inventory_mode' => 'global',
                'price_label'   => $price > 0 ? self::money( $price ) : 'رایگان',
                'is_free'       => $price <= 0,
                'pricing_basis' => $a->pricing_basis,
                'inventory'     => $available === null ? null : (int) $available,
                'is_required'   => (int) $a->is_required === 1,
                'icon'          => (string) ( $a->icon ?? '' ),
                'color'         => (string) ( $a->color ?? '' ),
            ];
        }

        return $out;
    }

    /* ============================================================
     *  رزرو روزانه
     * ============================================================ */


    public static function get_month(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );



        self::ensure_dependencies(
            [
                'GFCB_DB',
                'GFCB_Jalali',
                'GFCB_Addons',
                'GFCB_Pricing',
                'GFCB_Inventory',
            ],
            'get_month'
        );

        $cal = absint( $_POST['calendar_id'] ?? 0 );
        $jy  = absint( $_POST['jy'] ?? 0 );
        $jm  = absint( $_POST['jm'] ?? 0 );

        if ( ! $cal ) {
            wp_send_json_error( [ 'message' => 'تقویم نامعتبر' ] );
        }

        if ( ! $jy || ! $jm ) {
            [ $jy, $jm ] = GFCB_Jalali::today_jalali();
        }

        if ( $jm < 1 || $jm > 12 ) {
            wp_send_json_error( [ 'message' => 'ماه نامعتبر' ] );
        }

        $calendar = GFCB_Pricing::booking_calendar(
            $cal,
            [ 'daily' ]
        );

        if ( is_wp_error( $calendar ) ) {
            wp_send_json_error( [
                'code' => $calendar->get_error_code(),
                'message' => $calendar->get_error_message(),
            ] );
        }

        $month = GFCB_Jalali::build_month( $jy, $jm );
        $today = current_time( 'Y-m-d' );

        $days_arr = $month['days'];
        $from = $days_arr[0]['gdate'] ?? $today;
        $to   = $days_arr[ count( $days_arr ) - 1 ]['gdate'] ?? $today;

        $day_rows = GFCB_DB::get_days( $cal, $from, $to );

        // گرم‌کردن map مصرف روزانه‌ی کل ماه با یک کوئری (حذف N+1).
        GFCB_Inventory::warm_daily_range( $cal, $from, $to );

        $def_price = (float) $calendar->default_price;
        $special_label = $calendar->special_label ?? 'ویژه';
        $special_color = $calendar->special_color ?? '#f59e0b';
        $booking_until = ! empty( $calendar->booking_until ) ? (string) $calendar->booking_until : '';
        $show_inv = ! isset( $calendar->show_inventory ) || (int) $calendar->show_inventory === 1;
        $price_mode = self::calendar_price_mode( $cal );
        $tier_inventory_mode = self::calendar_tier_inventory_mode( $cal );
        $default_users = $price_mode === 'tiered' ? self::first_tier_users( $cal ) : 1;

        $offdays = ( $calendar->type === 'daily' && (string) $calendar->weekly_offdays !== '' )
            ? array_map( 'intval', explode( ',', $calendar->weekly_offdays ) )
            : [];

        $official = class_exists( 'GFCB_Admin' ) && method_exists( 'GFCB_Admin', 'official_holidays_gmap' )
            ? GFCB_Admin::official_holidays_gmap() : [];

        foreach ( $month['days'] as &$day ) {
            $g   = $day['gdate'];
            $row = $day_rows[ $g ] ?? null;

            $price     = ( $row && $row->price !== null ) ? (float) $row->price : $def_price;
            $inventory = ( $row && $row->inventory !== null ) ? (int) $row->inventory : (int) $calendar->default_inventory;
            $has_custom_inventory = ( $row && $row->inventory !== null );
            $active    = $row ? (bool) $row->is_active : true;
            $note      = $row && $row->note ? $row->note : '';
            $special   = $row && ( $row->price !== null || $row->price_json !== null );

            $past      = ( $g < $today );
            $after_until = ( $booking_until !== '' && $g > $booking_until );
            $is_offday = in_array( (int) ( $day['col'] ?? -1 ), $offdays, true );

            $tier_availability = [];
            if ( $price_mode === 'tiered' ) {
                // موجودی هر پله همیشه محاسبه می‌شود (چه shared چه per_tier)
                // تا با تغییر پله در فرانت، موجودیِ مؤثر همان پله نمایش داده شود.
                $tier_availability = self::tier_availability_for_day( $cal, $g );
                $avail = self::max_tier_availability( $tier_availability );
            } else {
                $avail = GFCB_Inventory::available_qty( $cal, $g, '', $default_users );
            }

            $day['price']       = round( $price, 2 );
            $day['price_label'] = self::money( $price );
            $day['available']   = $avail;
            $day['inventory']   = $inventory;
            $day['is_past']     = $past;
            $day['offday']      = $is_offday;
            $day['active']      = $active && $avail > 0 && ! $past && ! $after_until && ! $is_offday;
            $day['is_active']   = $active; // وضعیت خام «فعال/غیرفعال دستی» (مستقل از موجودی).
            $day['after_until'] = $after_until;
            // تکمیل: فعال ولی موجودی صفر.
            $day['soldout']     = ( $active && $avail <= 0 && ! $past && ! $after_until && ! $is_offday );
            $day['note']        = $note;
            $day['is_special']  = $special;
            $day['custom_inventory'] = $has_custom_inventory;
            $day['custom_tiers'] = self::item_tiers_for_row( $row );
            $day['tier_availability'] = $tier_availability;

            /*
             * تعطیلی رسمی فقط بر اساس تاریخ موجود در تقویم رسمی
             * تشخیص داده می‌شود.
             *
             * این شرط عمداً به متن note وابسته نیست؛ زیرا ممکن است
             * مدیر برای یک روز غیرفعال دستی، متنی مشابه عنوان یکی از
             * مناسبت‌های رسمی وارد کرده باشد.
             *
             * تعطیل ثابت هفته نیز از $is_offday تشخیص داده می‌شود
             * و مستقل از تعطیلی رسمی باقی می‌ماند.
             */
            $official_title = isset( $official[ $g ] )
                ? sanitize_text_field(
                    (string) $official[ $g ]
                )
                : '';

            $day_note = sanitize_text_field(
                (string) $note
            );

            $day['holiday'] = (
                ! $active
                && ! $is_offday
                && $official_title !== ''
            );

            $day['special_text'] = $day['holiday']
                ? $official_title
                : $day_note;

            // فقط رنگ کاستوم واقعی کاربر؛ رنگ برچسب ویژه در نبود آن از تم می‌آید.
            $day_lc = ( $row && ! empty( $row->label_color ) ) ? $row->label_color : '';
            $day['custom_color']  = $day_lc;
            $day['special_color'] = $day_lc !== '' ? $day_lc : $special_color;
        }
        unset( $day );

        GFCB_Inventory::clear_warm();

        $display_quote = GFCB_Pricing::quote_saved_time_discounts(
            $cal,
            array_map(
                static fn( array $day ): array => [
                    'gdate' => $day['gdate'],
                    'line_total' => 0.0,
                ],
                $month['days']
            ),
            0.0
        );

        if ( is_wp_error( $display_quote ) ) {
            wp_send_json_error(
                [
                    'message' => $display_quote->get_error_message(),
                ],
                409
            );
        }

        foreach ( $month['days'] as $index => &$day ) {
            $day['time_discount_percent'] = (float) (
                $display_quote['items'][ $index ]['time_discount_percent']
                ?? 0
            );
        }

        unset( $day );

        $rules = GFCB_Pricing::get_discount_rules( $cal );

        wp_send_json_success( [
            'month'               => $month,
            'title'               => $month['name'] . ' ' . $month['jy'],
            'default_price'       => $def_price,
            'default_label'       => self::money( $def_price ),
            'price_mode'          => $price_mode,
            'selection_mode'      => in_array( ( $calendar->selection_mode ?? 'scattered' ), [ 'scattered', 'contiguous' ], true )
                ? $calendar->selection_mode
                : 'scattered',
            'tier_inventory_mode' => $tier_inventory_mode,
            'tiers'               => self::tier_payload( $cal ),
            'show_inventory'      => $show_inv,
            'discount_rules'      => array_values( $rules ),
            'addons'              => self::addons_payload( $cal ),
        ] );
    }




    
    /* ============================================================
     *  رزرو ساعتی
     * ============================================================ */

    public static function get_week(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );

        self::ensure_dependencies(
            [
                'GFCB_DB',
                'GFCB_Jalali',
                'GFCB_Addons',
                'GFCB_Pricing',
                'GFCB_Inventory',
            ],
            'get_week'
        );

        $cal = absint( $_POST['calendar_id'] ?? 0 );
        $jy  = absint( $_POST['jy'] ?? 0 );
        $jm  = absint( $_POST['jm'] ?? 0 );
        $jd  = absint( $_POST['jd'] ?? 0 );

        if ( ! $cal ) {
            wp_send_json_error( [ 'message' => 'تقویم نامعتبر' ] );
        }

        $calendar = GFCB_Pricing::booking_calendar(
            $cal,
            [ 'hourly' ]
        );

        if ( is_wp_error( $calendar ) ) {
            wp_send_json_error( [
                'code' => $calendar->get_error_code(),
                'message' => $calendar->get_error_message(),
            ] );
        }

        if ( ! $jy || ! $jm || ! $jd ) {
            [ $jy, $jm, $jd ] = GFCB_Jalali::today_jalali_full();
        }

        $hourly_display = GFCB_Hourly_Time::settings(
            $calendar
        );

        $week  = GFCB_Jalali::build_week( $jy, $jm, $jd );
        $slots = GFCB_Jalali::build_slots(
            (int) $calendar->open_hour,
            (int) $calendar->close_hour,
            (int) $calendar->slot_minutes
        );

        $today  = current_time( 'Y-m-d' );
        $now_ts = current_time( 'timestamp' );
        $from   = $week['start_gdate'];
        $to     = $week['end_gdate'];

        $day_rows = GFCB_DB::get_days( $cal, $from, $to );

        // گرم‌کردن map مصرف ساعتی کل هفته با یک کوئری (حذف N+1).
        GFCB_Inventory::warm_slot_range( $cal, $from, $to );

        $def_price = (float) $calendar->default_price;
        $slot_min  = (int) $calendar->slot_minutes;
        $factor    = max( 1, $slot_min ) / 60;

        $price_mode = self::calendar_price_mode( $cal );
        $tier_inventory_mode = self::calendar_tier_inventory_mode( $cal );
        $default_users = $price_mode === 'tiered' ? self::first_tier_users( $cal ) : 1;

        $calendar_tiers = self::tier_payload( $cal );

        $show_inv = ! isset( $calendar->show_inventory ) || (int) $calendar->show_inventory === 1;
        $special_label = $calendar->special_label ?? 'ویژه';
        $special_color = $calendar->special_color ?? '#f59e0b';

        $booking_until = ! empty( $calendar->booking_until ) ? (string) $calendar->booking_until : '';
        $booking_until_time = ! empty( $calendar->booking_until_time ) ? (string) $calendar->booking_until_time : '';
        $booking_until_ts = null;
        if ( $booking_until !== '' ) {
            $bt = $booking_until_time !== '' ? $booking_until_time : '23:59:59';
            $booking_until_ts = strtotime( $booking_until . ' ' . $bt );
        }

        $offdays = ( (string) $calendar->weekly_offdays !== '' )
            ? array_map( 'intval', explode( ',', $calendar->weekly_offdays ) )
            : [];

        $official = class_exists( 'GFCB_Admin' ) && method_exists( 'GFCB_Admin', 'official_holidays_gmap' )
            ? GFCB_Admin::official_holidays_gmap() : [];

        $grid = [];

        foreach ( $week['days'] as $day ) {
            $g   = $day['gdate'];
            $row = $day_rows[ $g ] ?? null;

            $is_offday = in_array( (int) ( $day['col'] ?? -1 ), $offdays, true );

            $day_active = $row ? (bool) $row->is_active : true;

            $cells = [];

            foreach ( $slots as $sl ) {
                $slot = $sl['start'];

                $tier_availability = [];
                if ( $price_mode === 'tiered' ) {
                    // موجودی هر پله همیشه محاسبه می‌شود (چه shared چه per_tier).
                    $tier_availability = self::tier_availability_for_slot( $cal, $g, $slot );
                    $avail = self::max_tier_availability( $tier_availability );
                } else {
                    $avail = GFCB_Inventory::available_slot_qty( $cal, $g, $slot, '', $default_users );
                }

                $slot_ts = strtotime( $g . ' ' . $slot );
                $past    = ( $g < $today ) || ( $g === $today && $slot_ts && $slot_ts <= $now_ts );
                $after_until = ( $booking_until_ts !== null && $slot_ts && $slot_ts > $booking_until_ts );

                // ساعت‌های غیرفعال‌شده (در slot_prices._off) — مستقل از فعال/غیرفعال بودن روز.
                $slot_off = GFCB_DB::slot_is_disabled( $row, $slot );

                $slot_tiers = $price_mode === 'tiered'
                    ? self::slot_tiers_for_row(
                        $row,
                        $slot,
                        $calendar,
                        $calendar_tiers
                    )
                    : [];

                $resolved_price = GFCB_Pricing::hourly_slot_price(
                    $calendar,
                    $row,
                    $slot,
                    $default_users,
                    $price_mode
                );

                $eff_slot_price = $resolved_price['price'];
                $has_custom_price = $resolved_price['custom'];

                $cells[] = [
                    'start'        => $slot,
                    'end'          => $sl['end'],
                    'label'        => GFCB_Hourly_Time::time_label(
                        $sl,
                        $slot_min,
                        $hourly_display['time_display']
                    ),
                    'available'    => $avail,
                    'price'        => $eff_slot_price,
                    'price_label'  => self::money( $eff_slot_price ),
                    'has_custom_price' => $has_custom_price,
                    'custom_tiers' => $slot_tiers,
                    'tier_availability' => $tier_availability,
                    'is_past'      => $past,
                    'offday'       => $is_offday,
                    'active' => (
                        $day_active
                        && ! $slot_off
                        && $avail > 0
                        && ! $past
                        && ! $after_until
                        && ! $is_offday
                    ),

                    'disabled' => $slot_off,

                    'soldout' => (
                        ! $slot_off
                        && $avail <= 0
                        && ! $past
                        && ! $after_until
                        && ! $is_offday
                    ),

                    'after_until' => $after_until,
                ];
            }

            $day_note = (
                $row
                && $row->note
            )
                ? (string) $row->note
                : '';

            /*
             * وجود صرفاً کلید _off به معنی قیمت ویژه نیست.
             */
            $special_slot_prices = $row
                ? GFCB_DB::sanitize_slot_prices(
                    $row->slot_prices ?? []
                )
                : [];

            unset(
                $special_slot_prices['_off']
            );

            $day_special = (
                $row
                && (
                    $row->price !== null
                    || $row->price_json !== null
                    || ! empty( $special_slot_prices )
                )
            );

            $day_special_text = $day_note !== ''
                ? $day_note
                : (
                    $day_special
                        ? 'ویژه'
                        : ''
                );
            $day_lc      = ( $row && ! empty( $row->label_color ) ) ? $row->label_color : '';
            $day_color   = $day_lc !== '' ? $day_lc : $special_color;

            $grid[] = [
                'gdate'         => $g,
                'jy'            => $day['jy'],
                'jm'            => $day['jm'],
                'jd'            => $day['jd'],
                'jname'         => $day['jname'],
                'col'           => $day['col'],
                'offday'        => $is_offday,
                'active'        => $day_active,
                'holiday'       => ( ! $day_active && isset( $official[ $g ] ) ),
                'is_special'    => $day_special,
                'special_text'  => $day_special_text,
                'special_color' => $day_color,
                'custom_color'  => $day_lc,
                'custom_tiers'  => self::item_tiers_for_row( $row ),
                'cells'         => $cells,
            ];
        }

        GFCB_Inventory::clear_warm();

        $display_items = [];

        foreach ( $grid as $day ) {
            foreach ( $day['cells'] as $cell ) {
                $display_items[] = [
                    'gdate' => $day['gdate'],
                    'slot' => $cell['start'],
                    'line_total' => 0.0,
                ];
            }
        }

        $display_quote = GFCB_Pricing::quote_saved_time_discounts(
            $cal,
            $display_items,
            0.0
        );

        if ( is_wp_error( $display_quote ) ) {
            wp_send_json_error(
                [
                    'message' => $display_quote->get_error_message(),
                ],
                409
            );
        }

        $display_index = 0;

        foreach ( $grid as &$day ) {
            foreach ( $day['cells'] as &$cell ) {
                $cell['time_discount_percent'] = (float) (
                    $display_quote['items'][ $display_index ]['time_discount_percent']
                    ?? 0
                );

                $display_index++;
            }

            unset( $cell );
        }

        unset( $day );

        $rules = GFCB_Pricing::get_discount_rules( $cal );

        wp_send_json_success( [
            'week' => [
                'label'       => $week['label'],
                'start_gdate' => $week['start_gdate'],
                'end_gdate'   => $week['end_gdate'],
                'prev_gdate'  => $week['prev_gdate'],
                'next_gdate'  => $week['next_gdate'],
            ],
            'grid'                => $grid,
            'slots'               => $slots,
            'slot_minutes'        => $slot_min,
            'show_prices'         => $hourly_display['show_prices'],
            'time_display'        => $hourly_display['time_display'],
            'selection_mode'      => $calendar->selection_mode,
            'default_price'       => $def_price,
            'slot_price'          => (int) round( $def_price * $factor ),
            'slot_label'          => self::money( $def_price * $factor ),
            'price_mode'          => $price_mode,
            'tier_inventory_mode' => $tier_inventory_mode,
            'tiers'               => self::tier_payload( $cal ),
            'show_inventory'      => $show_inv,
            'discount_rules'      => array_values( $rules ),
            'special_color'       => $special_color,
            'special_label'       => $special_label,
            'addons'              => self::addons_payload( $cal ),
        ] );
    }



    /* ============================================================
     *  رزرو دوره‌ای — هفتگی/ماهانه
     * ============================================================ */

    public static function get_periods(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );

        self::ensure_dependencies(
            [
                'GFCB_DB',
                'GFCB_Jalali',
                'GFCB_Addons',
                'GFCB_Pricing',
                'GFCB_Inventory',
            ],
            'get_periods'
        );

        $cal = absint( $_POST['calendar_id'] ?? 0 );

        if ( ! $cal ) {
            wp_send_json_error( [ 'message' => 'تقویم نامعتبر' ] );
        }

        $calendar = GFCB_Pricing::booking_calendar(
            $cal,
            [ 'weekly', 'monthly' ]
        );

        if ( is_wp_error( $calendar ) ) {
            wp_send_json_error( [
                'code' => $calendar->get_error_code(),
                'message' => $calendar->get_error_message(),
            ] );
        }

        $is_weekly = ( $calendar->type === 'weekly' );
        $count = 60;

        $price_mode = self::calendar_price_mode( $cal );
        $tier_inventory_mode = self::calendar_tier_inventory_mode( $cal );
        $default_users = $price_mode === 'tiered' ? self::first_tier_users( $cal ) : 1;

        $until = $calendar->booking_until ?: null;
        $offdays = ( (string) $calendar->weekly_offdays === '' )
            ? []
            : array_map( 'intval', explode( ',', $calendar->weekly_offdays ) );

        $list = $is_weekly
            ? GFCB_Jalali::build_weeks_list( $count, $until, $offdays )
            : GFCB_Jalali::build_months_list( $count, $until );

        $anchors = array_map( fn( $p ) => $p['anchor'], $list );
        $overrides = GFCB_DB::get_period_overrides( $cal, $anchors );

        // گرم‌کردن map مصرف دوره‌ای همه‌ی anchorها با یک کوئری (حذف N+1).
        GFCB_Inventory::warm_daily_anchors( $cal, $anchors );

        $def_price = (float) $calendar->default_price;
        $special_label = $calendar->special_label ?? 'ویژه';
        $special_color = $calendar->special_color ?? '#f59e0b';
        $show_inv = ! isset( $calendar->show_inventory ) || (int) $calendar->show_inventory === 1;

        $official = class_exists( 'GFCB_Admin' ) && method_exists( 'GFCB_Admin', 'official_holidays_gmap' )
            ? GFCB_Admin::official_holidays_gmap() : [];

        $periods = [];

        foreach ( $list as $p ) {
            $a = $p['anchor'];
            $ov = $overrides[ $a ] ?? null;
            $disabled = ( $ov && (int) $ov->is_active === 0 );

            $tier_availability = [];

            if ( $disabled ) {
                $avail = 0;
            } elseif ( $price_mode === 'tiered' ) {
                // موجودی هر پله همیشه محاسبه می‌شود (چه shared چه per_tier).
                $tier_availability = self::tier_availability_for_period( $cal, $a );
                $avail = self::max_tier_availability( $tier_availability );
            } else {
                $avail = GFCB_Inventory::available_period_qty( $cal, $a, '', $default_users );
            }

            $custom_price = ( $ov && $ov->price !== null ) ? round( (float) $ov->price, 2 ) : null;
            $custom_tiers = self::item_tiers_for_row( $ov );

            $ov_note = ( $ov && $ov->note ) ? $ov->note : '';
            $is_special = ( $custom_price !== null || ! empty( $custom_tiers ) );
            $special_text = $ov_note !== '' ? $ov_note : ( $is_special ? 'ویژه' : '' );

            $ov_lc = ( $ov && ! empty( $ov->label_color ) ) ? $ov->label_color : '';
            $ov_color = $ov_lc !== '' ? $ov_lc : $special_color;

            // شمارش تعطیلی‌های مناسبتی (رسمی) داخل هفته — جمعه (col=6) نادیده گرفته می‌شود.
            $holiday_days = 0;
            if ( $is_weekly && ! empty( $p['days'] ) ) {
                foreach ( $p['days'] as $wd ) {
                    if ( (int) ( $wd['col'] ?? -1 ) === 6 ) { continue; } // جمعه را نشمار
                    if ( isset( $official[ $wd['gdate'] ?? '' ] ) ) { $holiday_days++; }
                }
            }

            // سال/ماه شمسیِ مبدأ هر دوره — برای گروه‌بندی و ناوبری ماه در فرانت.
            if ( isset( $p['jy'], $p['jm'] ) ) {
                $p_jy = (int) $p['jy'];
                $p_jm = (int) $p['jm'];
            } else {
                $ref = $p['sat_g'] ?? $a;
                [ $rgy, $rgm, $rgd ] = array_map( 'intval', explode( '-', $ref ) );
                [ $p_jy, $p_jm ] = GFCB_Jalali::gregorian_to_jalali( $rgy, $rgm, $rgd );
            }

            $periods[] = [
                'anchor'        => $a,
                'label'         => $p['label'],
                'jy'            => $p_jy,
                'jm'            => $p_jm,
                'available'     => $avail,
                'soldout'       => ( ! $disabled && $avail <= 0 ),
                'disabled'      => $disabled,
                'holiday'       => ( $disabled && isset( $official[ $a ] ) ),
                'holiday_days'  => $holiday_days,
                'is_special'    => $is_special,
                'note'          => $ov_note,
                'special_text'  => $special_text,
                'special_color' => $ov_color,
                'custom_color'  => $ov_lc,
                'custom_price'  => $custom_price,
                'custom_tiers'  => $custom_tiers,
                'tier_availability' => $tier_availability,
                'days'          => $p['days'] ?? [],
            ];
        }

        GFCB_Inventory::clear_warm();

        $rules = GFCB_Pricing::get_discount_rules( $cal );

        wp_send_json_success( [
            'period_type'         => $is_weekly ? 'weekly' : 'monthly',
            'selection_mode'      => in_array( ( $calendar->selection_mode ?? 'scattered' ), [ 'scattered', 'contiguous' ], true )
                ? $calendar->selection_mode
                : 'scattered',
            'price_mode'          => $price_mode,
            'tier_inventory_mode' => $tier_inventory_mode,
            'fixed_price'         => round( $def_price, 2 ),
            'fixed_label'         => self::money( $def_price ),
            'booking_until'       => $until,
            'periods'             => $periods,
            'tiers'               => self::tier_payload( $cal ),
            'max_users'           => GFCB_Pricing::max_users( $cal ),
            'show_inventory'      => $show_inv,
            'discount_rules'      => array_values( $rules ),
            'addons'              => self::addons_payload( $cal ),
        ] );
    }





    /* ============================================================
     *  اعمال کد تخفیف — مشترک بین همه‌ی انواع
     * ============================================================ */

    public static function apply_coupon(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );

        if ( ( $_POST['quote_only'] ?? '' ) === '1' ) {
            self::quote_base_pricing();
            return;
        }

        if (
            ! self::rate_ok(
                'coupon',
                20,
                MINUTE_IN_SECONDS
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'تعداد تلاش زیاد است. کمی بعد دوباره امتحان کنید.',
                ]
            );
        }

        $cal = absint(
            $_POST['calendar_id'] ?? 0
        );

        $calendar = GFCB_Pricing::booking_calendar( $cal );

        if ( is_wp_error( $calendar ) ) {
            wp_send_json_error( [
                'code' => $calendar->get_error_code(),
                'message' => $calendar->get_error_message(),
            ], 422 );
        }

        $raw_coupon = $_POST['coupon'] ?? '';

        if ( ! is_string( $raw_coupon ) ) {
            wp_send_json_error( [
                'message' => 'ساختار کد تخفیف معتبر نیست.',
            ], 400 );
        }

        $coupon = GFCB_Coupons::normalize( $raw_coupon );

        if ( $coupon === '' ) {
            wp_send_json_error( [
                'message' => 'کد تخفیف را وارد کنید.',
            ] );
        }

        try {
            $p = self::server_pricing_independent(
                $cal,
                (string) $calendar->type,
                $_POST
            );
        } catch ( Throwable $error ) {
            $p = null;
        }

        if ( $p === null ) {
            wp_send_json_error( [
                'code' => 'pricing',
                'message' => 'انتخاب‌ها یا قیمت‌گذاری آن‌ها معتبر نیست؛ زمان‌ها را دوباره انتخاب کنید.',
            ], 422 );
        }

        if ( ! $p['coupon_valid'] ) {
            wp_send_json_error(
                [
                    'message' => $p['coupon_message']
                        ?: 'کد تخفیف نامعتبر است.',
                ]
            );
        }

        wp_send_json_success(
            [
                'pricing' => $p,
                'message' => $p['coupon_message'],
                'labels'  => [
                    'subtotal' => self::money(
                        $p['subtotal']
                    ),
                    'discount' => self::money(
                        $p['discount_amount']
                    ),
                    'coupon' => self::money(
                        $p['coupon_amount']
                    ),
                    'total' => self::money(
                        $p['total']
                    ),
                ],
            ]
        );
    }
    
    
    /** امضای قیمت پایه؛ شامل فیلدهای قیمت‌دار، اعتبار و سهم کیف پول نیست. */
    private static function base_pricing_signature(
        int $calendar_id,
        array $pricing,
        string $requested_coupon
    ): string {
        $values = [];

        foreach (
            [
                'items',
                'subtotal',
                'time_discount_amount',
                'time_discount_items',
                'time_discount_revision',
                'time_discount_active',
                'price_mode',
                'discount_percent',
                'discount_amount',
                'coupon_code',
                'coupon_valid',
                'coupon_amount',
                'pre_tax_total',
                'addons_total',
                'addon_items',
                '_addon_quantities',
                'tax_enabled',
                'tax_percent',
                'tax_amount',
                'total',
                'qty',
                'users',
                'slot_minutes',
                '_tier_index',
                '_dates',
                '_slots',
                '_anchors',
            ]
            as $key
        ) {
            $values[ $key ] = $pricing[ $key ] ?? null;
        }

        $json = wp_json_encode(
            [
                'purpose' => 'gfcb_base_pricing_v4',
                'calendar_id' => $calendar_id,
                'calendar_type' => (string) ( GFCB_DB::get_calendar( $calendar_id )->type ?? '' ),
                'user_id' => get_current_user_id(),
                'requested_coupon' => $requested_coupon,
                'pricing' => $values,
            ]
        );

        if ( ! is_string( $json ) ) {
            throw new RuntimeException(
                'ساخت امضای قیمت پایه ناموفق بود.'
            );
        }

        return hash_hmac( 'sha256', $json, wp_salt( 'nonce' ) );
    }

    /** فقط‌خواندنی؛ از apply_coupon و پس از بررسی nonce فراخوانی می‌شود. */
    private static function quote_base_pricing(): void {
        if ( ! self::rate_ok( 'base_quote', 60, MINUTE_IN_SECONDS ) ) {
            wp_send_json_error(
                [
                    'code' => 'rate_limit',
                    'message' => 'تعداد بررسی قیمت زیاد است؛ کمی بعد تلاش کنید.',
                ],
                429
            );
        }

        $raw = $_POST['booking_data'] ?? null;

        if ( ! is_string( $raw ) || strlen( $raw ) > 24000 ) {
            wp_send_json_error(
                [
                    'code' => 'base_quote_input',
                    'message' => 'ساختار درخواست قیمت معتبر نیست.',
                ],
                400
            );
        }

        $data = json_decode( wp_unslash( $raw ), true );

        if (
            ! is_array( $data )
            || ! is_string( $data['coupon'] ?? '' )
        ) {
            wp_send_json_error(
                [
                    'code' => 'base_quote_input',
                    'message' => 'اطلاعات انتخاب‌ها یا کوپن معتبر نیست.',
                ],
                400
            );
        }

        $calendar_id = absint(
            $_POST['calendar_id'] ?? 0
        );

        $calendar = GFCB_Pricing::booking_calendar(
            $calendar_id
        );

        if ( is_wp_error( $calendar ) ) {
            wp_send_json_error(
                [
                    'code' => $calendar->get_error_code(),
                    'message' => $calendar->get_error_message(),
                ],
                422
            );
        }

        try {
            $pricing = self::server_pricing_independent(
                $calendar_id,
                (string) $calendar->type,
                $data
            );

            $requested_coupon = GFCB_Coupons::normalize(
                $data['coupon'] ?? ''
            );

            if (
                ! is_array( $pricing )
                || empty( $pricing['items'] )
                || ! empty( $pricing['pricing_error'] )
                || empty( $pricing['tier_valid'] )
            ) {
                wp_send_json_error(
                    [
                        'code' => 'base_quote_pricing',
                        'message' => 'محاسبه قیمت انتخاب‌ها ممکن نیست؛ انتخاب‌ها را بازبینی کنید.',
                    ],
                    422
                );
            }

            $selection_key = $calendar->type === 'daily' ? '_dates'
                : ( $calendar->type === 'hourly' ? '_slots' : '_anchors' );
            $quoted_selection = $pricing[ $selection_key ] ?? null;
            if ( ! is_array( $quoted_selection ) || count( $pricing['items'] ) !== count( $quoted_selection ) ) {
                wp_send_json_error( [
                    'code' => 'base_quote_selection',
                    'message' => 'بخشی از واحدهای انتخاب‌شده قابل قیمت‌گذاری نیستند.',
                ], 422 );
            }

            if (
                $requested_coupon !== ''
                && empty( $pricing['coupon_valid'] )
            ) {
                wp_send_json_error(
                    [
                        'code' => 'base_quote_coupon',
                        'message' => $pricing['coupon_message']
                            ?: 'کد تخفیف قابل اعمال نیست.',
                    ],
                    422
                );
            }

            $signature = self::base_pricing_signature(
                $calendar_id,
                $pricing,
                $requested_coupon
            );
        } catch ( Throwable $error ) {
            GFCB_Logger::error(
                'pricing',
                'ساخت Quote قیمت پایه ناموفق بود.',
                [
                    'calendar_id' => $calendar_id,
                    'exception_class' => get_class( $error ),
                ]
            );

            wp_send_json_error(
                [
                    'code' => 'base_quote_failed',
                    'message' => 'بررسی قیمت انجام نشد؛ صفحه را تازه و دوباره تلاش کنید.',
                ],
                422
            );
        }

        wp_send_json_success(
            [
                'pricing' => $pricing,
                'calendar_type' => (string) $calendar->type,
                'base_quote_signature' => $signature,
                'scope' => 'base_without_fields_credit_wallet',
            ]
        );
    }

    /* ============================================================
     *  ثبت رزرو مستقل + شروع پرداخت (فاز ۴)
     * ============================================================ */

    private static function server_pricing_independent( int $cal, string $mode, array $data ): ?array {
        $GLOBALS['gfcb_last_coupon_id'] = 0;

        $calendar = GFCB_Pricing::booking_calendar( $cal );

        if (
            is_wp_error( $calendar )
            || $mode !== (string) $calendar->type
        ) {
            return null;
        }

        $selection_key = match ( $mode ) {
            'hourly' => 'slots',
            'weekly', 'monthly' => 'anchors',
            default => 'dates',
        };

        foreach ( [ 'dates', 'slots', 'anchors' ] as $key ) {
            if (
                $key !== $selection_key
                && array_key_exists( $key, $data )
            ) {
                return null;
            }
        }

        $selection = match ( $selection_key ) {
            'slots' => self::parse_slots_input(
                $data['slots'] ?? []
            ),
            'anchors' => self::parse_anchors_input(
                $data['anchors'] ?? []
            ),
            default => self::parse_dates_input(
                $data['dates'] ?? []
            ),
        };

        $selection = GFCB_Pricing::validate_booking_selection(
            $calendar,
            $selection
        );

        if (
            is_wp_error( $selection )
            || ! is_string( $data['coupon'] ?? '' )
        ) {
            return null;
        }

        $raw_quantities = $data['addon_quantities'] ?? [];
        $raw_ids = $data['addon_ids'] ?? [];

        if (
            ! is_array( $raw_quantities )
            || ! is_array( $raw_ids )
        ) {
            return null;
        }

        foreach ( $raw_ids as $id ) {
            if ( ! is_int( $id ) && ! is_string( $id ) ) {
                return null;
            }
        }

        $addon_ids = array_map( 'absint', $raw_ids );

        $addon_quantities = GFCB_Addons::normalize_selected_quantities(
            $raw_quantities
        );

        if ( is_wp_error( $addon_quantities ) ) {
            return null;
        }

        foreach ( [ 'qty', 'users', 'tier_index' ] as $key ) {
            if (
                array_key_exists( $key, $data )
                && $data[ $key ] !== null
                && ! is_int( $data[ $key ] )
                && ! is_string( $data[ $key ] )
            ) {
                return null;
            }
        }

        $raw_qty = $data['qty'] ?? 1;

        if (
            ( ! is_int( $raw_qty ) && ! is_string( $raw_qty ) )
            || ! preg_match(
                '/^[1-9][0-9]*$/D',
                (string) $raw_qty
            )
        ) {
            return null;
        }

        $qty = filter_var(
            $raw_qty,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => GFCB_MAX_QTY,
                ],
            ]
        );

        if ( $qty === false ) {
            return null;
        }

        $users = self::normalize_users(
            $cal,
            $data['users'] ?? $qty
        );

        if ( $users === null ) {
            return null;
        }

        $raw_tier_index = $data['tier_index'] ?? null;

        $tier_index = self::normalize_tier_index(
            $cal,
            $raw_tier_index
        );

        if (
            $raw_tier_index !== null
            && $raw_tier_index !== ''
            && $tier_index === null
        ) {
            return null;
        }

        $price_mode = self::calendar_price_mode( $cal );

        if ( $price_mode === 'tiered' ) {
            $tier = GFCB_Pricing::resolve_tier(
                $cal,
                $tier_index,
                $users
            );

            if (
                $tier === null
                || $users < (int) $tier['min']
                || $users > (int) $tier['max']
            ) {
                return null;
            }
        } elseif ( $price_mode === 'fixed' ) {
            if (
                $users !== $qty
                || $tier_index !== null
            ) {
                return null;
            }
        } else {
            return null;
        }

        $rules = GFCB_Pricing::get_discount_rules( $cal );

        $coupon = GFCB_Coupons::normalize(
            $data['coupon'] ?? ''
        );

        if ( $mode === 'weekly' || $mode === 'monthly' ) {
            $p = GFCB_Pricing::calculate_period(
                $cal,
                $selection,
                $users,
                $rules,
                $coupon,
                $tier_index,
                $addon_ids,
                0,
                0,
                $addon_quantities
            );

            $p['time_discount_amount'] = 0.0;
            $p['time_discount_items'] = [];
            $p['time_discount_revision'] = 0;
            $p['time_discount_active'] = false;
        } elseif ( $mode === 'hourly' ) {
            $p = GFCB_Pricing::calculate_slots(
                $cal,
                $selection,
                $qty,
                $rules,
                $coupon,
                $users,
                $tier_index,
                $addon_ids,
                true,
                0,
                0,
                $addon_quantities
            );
        } else {
            $p = GFCB_Pricing::calculate(
                $cal,
                $selection,
                $qty,
                $rules,
                $coupon,
                $users,
                $tier_index,
                $addon_ids,
                0,
                0,
                $addon_quantities
            );
        }

        if (
            ! empty( $p['pricing_error'] )
            || empty( $p['tier_valid'] )
            || empty( $p['items'] )
            || count( $p['items'] ) !== count( $selection )
            || (
                $mode === 'hourly'
                && empty( $p['selection_valid'] )
            )
        ) {
            return null;
        }

        $p[ '_' . $selection_key ] = $selection;
        $p['_addon_quantities'] = $addon_quantities;
        $p['_users'] = (int) $p['users'];
        $p['_tier_index'] = $tier_index;

        return $p;
    }

    private static function close_failed_submission( int $reservation_id, string $reason ): void {
        $closed = GFCB_Order::expire( $reservation_id, $reason );
        if ( $closed === true ) {
            return;
        }
        GFCB_Logger::error( 'order', 'بستن سفارش پس از شکست ثبت کامل نشد.', [
            'reservation_id' => $reservation_id,
            'error_code' => is_wp_error( $closed ) ? $closed->get_error_code() : 'unexpected_result',
        ] );
        wp_send_json_error( [
            'code' => 'order_cleanup_failed',
            'message' => 'بستن سفارش شماره ' . $reservation_id . ' کامل نشد؛ پیش از تلاش مجدد با پشتیبانی تماس بگیرید.',
            'reservation_id' => $reservation_id,
        ], 409 );
    }

    /**
     * Quote سمت سرور اعتبار اختصاصی.
     */
    public static function credit_quote(): void {
        check_ajax_referer(
            'gfcb_front',
            'nonce'
        );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error(
                [
                    'code'    => 'authentication_required',
                    'message' => 'برای استفاده از اعتبار باید وارد حساب کاربری شوید.',
                ],
                401
            );
        }

        if (
            ! self::rate_ok(
                'credit_quote',
                30,
                60
            )
        ) {
            wp_send_json_error(
                [
                    'code'    => 'rate_limit',
                    'message' => 'تعداد درخواست‌ها زیاد است. کمی بعد تلاش کنید.',
                ],
                429
            );
        }

        $calendar_id = absint(
            $_POST['calendar_id'] ?? 0
        );

        $credit_id = absint(
            $_POST['credit_id'] ?? 0
        );

        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if (
            ! $calendar
            || $credit_id <= 0
        ) {
            wp_send_json_error(
                [
                    'code'    => 'invalid_credit_quote',
                    'message' => 'تقویم یا اعتبار معتبر نیست.',
                ],
                422
            );
        }

        $mode = sanitize_key(
            (string) (
                $_POST['mode']
                ?? $calendar->type
                ?? 'daily'
            )
        );
        if (
            ! in_array( $mode, [ 'daily', 'hourly', 'weekly', 'monthly' ], true )
            || $mode !== (string) $calendar->type
        ) {
            wp_send_json_error( [
                'code' => 'credit_calendar_mode',
                'message' => 'نوع رزرو با تقویم محاسبه اعتبار تطبیق ندارد.',
            ], 422 );
        }

        $booking_raw = isset(
            $_POST['booking_data']
        )
            ? wp_unslash(
                (string) $_POST['booking_data']
            )
            : '';

        $booking_data = json_decode(
            $booking_raw,
            true
        );

        if ( ! is_array( $booking_data ) ) {
            $booking_data = $_POST;
        }

        $pricing = self::server_pricing_independent(
            $calendar_id,
            $mode,
            $booking_data
        );

        if (
            $pricing === null
            || ! empty( $pricing['pricing_error'] )
            || empty( $pricing['tier_valid'] )
            || empty( $pricing['items'] )
        ) {
            wp_send_json_error(
                [
                    'code'    => 'invalid_booking',
                    'message' => 'اطلاعات رزرو برای محاسبه اعتبار معتبر نیست.',
                ],
                422
            );
        }

        $customer_fields_raw = $_POST['customer_fields'] ?? [];

        if ( is_array( $customer_fields_raw ) ) {
            $customer_fields_raw = wp_unslash(
                $customer_fields_raw
            );
        } elseif ( is_string( $customer_fields_raw ) ) {
            $customer_fields_raw = json_decode(
                wp_unslash( $customer_fields_raw ),
                true
            );
        } else {
            $customer_fields_raw = null;
        }

        if ( ! is_array( $customer_fields_raw ) ) {
            wp_send_json_error(
                [
                    'code'    => 'invalid_customer_fields',
                    'message' => 'ساختار اطلاعات فرم برای محاسبه اعتبار معتبر نیست. صفحه را تازه و دوباره تلاش کنید.',
                ],
                422
            );
        }

        $field_pricing = GFCB_Custom_Fields::compute_price(
            $calendar_id,
            $customer_fields_raw
        );

        $fields_total = (float) (
            $field_pricing['total'] ?? 0
        );

        if ( (int) ( $GLOBALS['gfcb_last_coupon_id'] ?? 0 ) > 0 ) {
            wp_send_json_error(
                [
                    'code'    => 'coupon_credit_conflict',
                    'message' => 'برای استفاده از اعتبار اختصاصی، ابتدا کد تخفیف را حذف کنید.',
                ],
                422
            );
        }

        $quote = GFCB_Credit_Pricing::quote(
            $credit_id,
            get_current_user_id(),
            $calendar_id,
            $mode,
            $pricing,
            $fields_total
        );

        if ( is_wp_error( $quote ) ) {
            wp_send_json_error(
                [
                    'code'    => $quote->get_error_code(),
                    'message' => $quote->get_error_message(),
                ],
                422
            );
        }

        wp_send_json_success(
            [
                'quote' => $quote,
                'formatted' => [
                    'credit_discount' => self::money(
                        $quote['credit_discount']
                    ),
                    'tax_amount' => self::money(
                        $quote['tax_amount']
                    ),
                    'total' => self::money(
                        $quote['total']
                    ),
                    'savings' => self::money(
                        $quote['savings']
                    ),
                ],
            ]
        );
    }

    public static function submit(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );

        self::ensure_dependencies(
            [
                'GFCB_DB',
                'GFCB_Reservation',
                'GFCB_Custom_Fields',
                'GFCB_Addons',
                'GFCB_Pricing',
                'GFCB_Inventory',
                'GFCB_Coupons',
                'GFCB_Payment_Controller',
            ],
            'submit'
        );

        if ( ! self::rate_ok( 'submit', 10, 60 ) ) {
            wp_send_json_error( [ 'code' => 'rate', 'message' => 'درخواست‌های زیاد. کمی بعد دوباره تلاش کنید.' ] );
        }

        // ثبت سفارش همیشه به حساب کاربری واردشده نیاز دارد.
        if ( ! is_user_logged_in() ) {
            $redirect = wp_validate_redirect(
                wp_get_referer() ?: '',
                home_url( '/' )
            );

            wp_send_json_error( [
                'code'      => 'login_required',
                'message'   => 'برای ثبت رزرو و پرداخت باید وارد حساب کاربری شوید.',
                'login_url' => wp_login_url( $redirect ),
            ] );
        }

        $cal = absint( $_POST['calendar_id'] ?? 0 );

        $calendar = GFCB_Pricing::booking_calendar( $cal );

        if ( is_wp_error( $calendar ) ) {
            wp_send_json_error( [
                'code' => $calendar->get_error_code(),
                'message' => $calendar->get_error_message(),
            ] );
        }

        $mode = (string) $calendar->type;

        // 1) اعتبارسنجی فیلدهای دلخواه مشتری (سمت سرور)
        $cf_raw = ( isset( $_POST['gfcb_cf'] ) && is_array( $_POST['gfcb_cf'] ) ) ? wp_unslash( $_POST['gfcb_cf'] ) : [];
        $cf     = GFCB_Custom_Fields::validate( $cal, $cf_raw );

        if ( empty( $cf['ok'] ) ) {
            wp_send_json_error( [
                'code'    => 'fields',
                'message' => 'لطفاً فیلدهای فرم را کامل و درست پر کنید.',
                'errors'  => $cf['errors'],
            ] );
        }

        // مقصد اطلاع‌رسانی مشتری: اولویت با تنظیم اختصاصی تقویم، سپس فیلدهای پیش‌فرض، سپس حساب کاربری.
        $customer_email  = (string) ( $cf['email'] ?? '' );
        $customer_mobile = (string) ( $cf['mobile'] ?? '' );

        $extra_for_notify = GFCB_DB::get_extra_settings( $cal );
        $notify_field_map = is_array( $extra_for_notify['notify_field_map'] ?? null ) ? $extra_for_notify['notify_field_map'] : [];

        $email_key  = sanitize_key( $notify_field_map['email'] ?? '' );
        $mobile_key = sanitize_key( $notify_field_map['mobile'] ?? '' );

        if ( $email_key !== '' && ! empty( $cf['data'][ $email_key ] ) ) {
            $mapped_email = sanitize_email( (string) $cf['data'][ $email_key ] );
            if ( is_email( $mapped_email ) ) {
                $customer_email = $mapped_email;
            }
        }

        if ( $mobile_key !== '' && ! empty( $cf['data'][ $mobile_key ] ) ) {
            $mapped_mobile = preg_replace( '/\D+/', '', (string) $cf['data'][ $mobile_key ] );
            if ( preg_match( '/^09\d{9}$/', $mapped_mobile ) ) {
                $customer_mobile = $mapped_mobile;
            }
        }

        // fallback حساب کاربری
        $current_user_id = get_current_user_id();
        if ( $current_user_id ) {
            $u = get_userdata( $current_user_id );

            if ( $customer_email === '' && $u && is_email( $u->user_email ) ) {
                $customer_email = $u->user_email;
            }

            if ( $customer_mobile === '' ) {
                foreach ( [ 'billing_phone', 'mobile', 'phone', 'gfcb_mobile' ] as $meta_key ) {
                    $mv = preg_replace( '/\D+/', '', (string) get_user_meta( $current_user_id, $meta_key, true ) );
                    if ( preg_match( '/^09\d{9}$/', $mv ) ) {
                        $customer_mobile = $mv;
                        break;
                    }
                }
            }
        }

        // فاز C6: قفل ضدارسال دوباره — جلوگیری از رزرو تکراری بر اثر کلیک/رفرش سریع.
        $fp_ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) : 'na';
        $fp_data = (string) ( $_POST['booking_data'] ?? '' ) . '|' . wp_json_encode( $cf_raw ) . '|' . $cal;
        $dedupe_key = 'gfcb_dedupe_' . md5( $fp_ip . '|' . $fp_data );
        if ( get_transient( $dedupe_key ) ) {
            wp_send_json_error( [ 'code' => 'duplicate', 'message' => 'این درخواست هم‌اکنون در حال پردازش است. چند لحظه صبر کنید.' ] );
        }
        set_transient( $dedupe_key, 1, 20 );

        // 2) داده‌ی رزرو از فیلد hidden مستقل
        $booking_raw = isset( $_POST['booking_data'] ) ? wp_unslash( (string) $_POST['booking_data'] ) : '';
        $data = json_decode( $booking_raw, true );
        if ( ! is_array( $data ) ) { $data = $_POST; }

        // 3) محاسبه‌ی قیمت سمت سرور
        try {
            $pricing = self::server_pricing_independent(
                $cal,
                $mode,
                $data
            );
        } catch ( Throwable $error ) {
            GFCB_Logger::error(
                'pricing',
                'محاسبه قیمت هنگام ثبت سفارش ناموفق بود.',
                [
                    'calendar_id' => $cal,
                    'exception_class' => get_class( $error ),
                ]
            );

            $pricing = null;
        }

        if (
            $pricing === null
            || ! isset( $pricing['total'] )
            || ! empty( $pricing['pricing_error'] )
        ) {
            delete_transient(
                $dedupe_key
            );

            wp_send_json_error(
                [
                    'code'    => 'pricing',
                    'message' => 'اطلاعات رزرو نامعتبر است. لطفاً واحدهای رزرو را دوباره انتخاب کنید.',
                ],
                400
            );
        }

        $requested_coupon = GFCB_Coupons::normalize( $data['coupon'] ?? '' );
        if ( $requested_coupon !== '' && empty( $pricing['coupon_valid'] ) ) {
            delete_transient( $dedupe_key );
            wp_send_json_error( [
                'code' => in_array( $mode, [ 'daily', 'hourly', 'weekly', 'monthly' ], true ) ? 'base_quote_changed' : 'coupon_changed',
                'message' => ( $pricing['coupon_message'] ?? '' ) ?: 'کوپن دیگر قابل اعمال نیست؛ آن را دوباره بررسی یا حذف کنید.',
            ], 409 );
        }

        if ( in_array( $mode, [ 'daily', 'hourly', 'weekly', 'monthly' ], true ) ) {
            $signature = $data['base_quote_signature'] ?? '';
            $needs_quote = in_array( $mode, [ 'weekly', 'monthly' ], true )
                || ! empty( $pricing['time_discount_active'] )
                || ! empty( $data['addon_quantities'] );
            $valid_quote = false;

            if ( is_string( $signature ) && $signature !== '' ) {
                try {
                    $valid_quote = hash_equals(
                        self::base_pricing_signature(
                            $cal,
                            $pricing,
                            GFCB_Coupons::normalize(
                                $data['coupon'] ?? ''
                            )
                        ),
                        $signature
                    );
                } catch ( Throwable $error ) {
                    $valid_quote = false;
                }
            }

            if (
                ! is_string( $signature )
                || (
                    ( $needs_quote || $signature !== '' )
                    && ! $valid_quote
                )
            ) {
                delete_transient( $dedupe_key );

                wp_send_json_error(
                    [
                        'code' => 'base_quote_changed',
                        'message' => 'قیمت پایه یا شرایط تغییر کرده است؛ صفحه را تازه کنید و پیش‌نمایش را دوباره تأیید کنید.',
                    ],
                    409
                );
            }
        }

        $amount = (float) $pricing['total'];

        if (
            ! is_finite( $amount )
            || $amount < 0
        ) {
            delete_transient(
                $dedupe_key
            );

            wp_send_json_error(
                [
                    'code'    => 'amount',
                    'message' => 'مبلغ رزرو نامعتبر است.',
                ],
                400
            );
        }

        /*
         * 3.5) هزینه گزینه‌های فیلدهای فرم.
         *
         * مالیات باید روی مبلغ نهایی قبل از پرداخت محاسبه شود؛
         * بنابراین فیلدهای قیمت‌دار نیز مشمول همان درصد مالیات هستند.
         */
        $field_pricing = GFCB_Custom_Fields::compute_price(
            $cal,
            $cf_raw
        );

        $fields_total = round(
            max(
                0,
                (float) (
                    $field_pricing['total']
                    ?? 0
                )
            ),
            2
        );

        $fields_tax_amount = 0.0;

        if ( $fields_total > 0 ) {
            $tax_enabled = ! empty(
                $pricing['tax_enabled']
            );

            $tax_percent = max(
                0,
                (float) (
                    $pricing['tax_percent']
                    ?? 0
                )
            );

            if (
                $tax_enabled
                && $tax_percent > 0
            ) {
                $fields_tax_amount = round(
                    $fields_total
                    * $tax_percent
                    / 100,
                    2
                );
            }

            $amount = round(
                $amount
                    + $fields_total
                    + $fields_tax_amount,
                2
            );

            $pricing['tax_amount'] = round(
                (float) (
                    $pricing['tax_amount']
                    ?? 0
                )
                + $fields_tax_amount,
                2
            );

            /*
             * total برای Snapshot و سرویس‌های بعدی همگام می‌شود.
             */
            $pricing['total'] = $amount;
        }

        $user_id = get_current_user_id();

        $credit_id = absint(
            $data['credit_id']
            ?? $_POST['credit_id']
            ?? 0
        );

        $credit_quote = null;

        if ( $credit_id > 0 ) {
            if ( $user_id <= 0 ) {
                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => 'credit_login_required',
                        'message' => 'برای استفاده از اعتبار باید وارد حساب کاربری شوید.',
                    ],
                    401
                );
            }

            if ( ! class_exists( 'GFCB_Credit_Pricing' ) ) {
                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => 'credit_module_unavailable',
                        'message' => 'ماژول محاسبه اعتبار در دسترس نیست.',
                    ],
                    500
                );
            }

            if ( (int) ( $GLOBALS['gfcb_last_coupon_id'] ?? 0 ) > 0 ) {
                delete_transient( $dedupe_key );
                wp_send_json_error(
                    [
                        'code'    => 'coupon_credit_conflict',
                        'message' => 'اعتبار اختصاصی و کد تخفیف هم‌زمان قابل استفاده نیستند؛ یکی را انتخاب کنید.',
                    ],
                    422
                );
            }

            $credit_quote = GFCB_Credit_Pricing::quote(
                $credit_id,
                $user_id,
                $cal,
                $mode,
                $pricing,
                $fields_total
            );

            if ( is_wp_error( $credit_quote ) ) {
                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => $credit_quote->get_error_code(),
                        'message' => $credit_quote->get_error_message(),
                    ],
                    422
                );
            }

            $pricing['credit_discount'] = (float) (
                $credit_quote['credit_discount'] ?? 0
            );

            $pricing['tax_amount'] = (float) (
                $credit_quote['tax_amount'] ?? 0
            );

            $amount = (float) (
                $credit_quote['total'] ?? $amount
            );
        }

        $amount = round( $amount, 2 );

        if (
            ! is_finite( $amount )
            || $amount < 0
        ) {
            delete_transient( $dedupe_key );

            wp_send_json_error(
                [
                    'code' => 'amount',
                    'message' => 'مبلغ نهایی رزرو معتبر نیست.',
                ],
                400
            );
        }

        $free_coupon_id = (int) (
            $GLOBALS['gfcb_last_coupon_id'] ?? 0
        );

        $coupon_discount = (float) (
            $pricing['coupon_amount'] ?? 0
        );

        if ( $amount === 0.0 ) {
            if ( $user_id <= 0 ) {
                delete_transient( $dedupe_key );

                wp_send_json_error(
                    [
                        'code' => 'login_required',
                        'message' => 'برای ثبت رزرو رایگان وارد حساب کاربری شوید.',
                        'login_url' => wp_login_url(
                            wp_get_referer() ?: home_url( '/' )
                        ),
                    ]
                );
            }

            $credit_covered = is_array( $credit_quote )
                && (float) (
                    $credit_quote['credit_discount'] ?? 0
                ) > 0
                && (float) (
                    $credit_quote['quantity'] ?? 0
                ) > 0;

            if (
                ! $credit_covered
                && (
                    $free_coupon_id <= 0
                    || ! is_finite( $coupon_discount )
                    || $coupon_discount <= 0
                )
            ) {
                delete_transient( $dedupe_key );

                wp_send_json_error(
                    [
                        'code' => 'free_proof',
                        'message' => 'پوشش معتبر اعتبار یا کوپن برای سفارش رایگان وجود ندارد.',
                    ],
                    422
                );
            }
        }

        $use_wallet = ! empty(
            $data['use_wallet']
            ?? $_POST['use_wallet']
            ?? 0
        );

        $wallet_amount = 0.0;
        $gateway_payable = max(
            0,
            round(
                $amount,
                2
            )
        );

        if ( $use_wallet ) {
            if ( $user_id <= 0 ) {
                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => 'wallet_login_required',
                        'message' => 'برای استفاده از کیف پول باید وارد حساب کاربری شوید.',
                    ],
                    401
                );
            }

            $wallet_balance = GFCB_Wallet::balance(
                $user_id
            );

            $wallet_amount = min(
                $gateway_payable,
                max(
                    0,
                    (float) (
                        $wallet_balance['available']
                        ?? 0
                    )
                )
            );

            $wallet_amount = round(
                $wallet_amount,
                2
            );

            $gateway_payable = round(
                max(
                    0,
                    $gateway_payable
                        - $wallet_amount
                ),
                2
            );
        }

        // 4) آیتم‌های رزرو بر اساس نوع
        $items = [];
        if ( $mode === 'weekly' || $mode === 'monthly' ) {
            $items = [ 'anchors' => $pricing['_anchors'] ?? [] ];
        } elseif ( $mode === 'hourly' ) {
            $items = [ 'slots' => $pricing['_slots'] ?? [] ];
        } else {
            $items = [ 'dates' => $pricing['_dates'] ?? [] ];
        }

        // فاز D7: نزدیک‌ترین تاریخ رزرو برای یادآوری (استخراج از آیتم‌ها).
        $all_dates = [];
        if ( $mode === 'weekly' || $mode === 'monthly' ) {
            foreach ( (array) ( $items['anchors'] ?? [] ) as $d ) {
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) ) { $all_dates[] = (string) $d; }
            }
        } elseif ( $mode === 'hourly' ) {
            foreach ( (array) ( $items['slots'] ?? [] ) as $slot ) {
                $g = is_array( $slot ) ? ( $slot['gdate'] ?? '' ) : '';
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $g ) ) { $all_dates[] = (string) $g; }
            }
        } else {
            foreach ( (array) ( $items['dates'] ?? [] ) as $d ) {
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) ) { $all_dates[] = (string) $d; }
            }
        }
        sort( $all_dates );
        $first_date = $all_dates[0] ?? null;

        // فاز 5.7: لحظه‌ی دقیق یادآوری بر اساس نوع تقویم و آیتم‌ها.
        $remind_at = class_exists( 'GFCB_Notify' )
            ? GFCB_Notify::compute_remind_at( $mode, $items )
            : null;

        /*
         * مالک رزرو فقط از Session احراز هویت‌شده تعیین می‌شود.
         *
         * ایمیل یا شماره همراه ارسالی فرم برای اتصال رزرو به حساب
         * کافی نیست؛ زیرا مهمان می‌تواند اطلاعات تماس شخص دیگری را
         * وارد کند. رزرو مهمان تا زمان Claim امن با user_id=0 می‌ماند.
         */
        $customer_data = is_array(
            $cf['data'] ?? null
        )
            ? $cf['data']
            : [];

        unset(
            $customer_data['_coupon_quote']
        );

        $customer_data['_fields_total'] = $fields_total;

        unset( $customer_data['_time_discount_quote'] );

        $time_snapshot = GFCB_Pricing::time_discount_snapshot( $pricing );

        if ( $time_snapshot !== null ) {
            $customer_data['_time_discount_quote'] = $time_snapshot;
        }

        if ( $free_coupon_id > 0 ) {
            $customer_data['_coupon_quote'] = [
                'coupon_id' => $free_coupon_id,
                'discount_amount' => round(
                    $coupon_discount,
                    2
                ),
                'code' => (string) (
                    $pricing['coupon_code'] ?? ''
                ),
            ];
        }

        $customer_data['_field_schema'] = is_array(
            $cf['field_schema'] ?? null
        )
            ? $cf['field_schema']
            : [];

        if ( $fields_total > 0 ) {
            $customer_data['_field_prices'] = is_array(
                $field_pricing['items'] ?? null
            )
                ? $field_pricing['items']
                : [];

            $customer_data['_fields_tax_amount'] = $fields_tax_amount;
        }

        if ( is_array( $credit_quote ) ) {
            $customer_data['_credit_quote'] = [
                'credit_id' => $credit_id,
                'credit_type' => sanitize_key(
                    (string) (
                        $credit_quote['credit_type'] ?? ''
                    )
                ),
                'unit_type' => sanitize_key(
                    (string) (
                        $credit_quote['unit_type'] ?? ''
                    )
                ),
                'quantity' => (float) (
                    $credit_quote['quantity'] ?? 0
                ),
                'discount_amount' => (float) (
                    $credit_quote['credit_discount'] ?? 0
                ),
                'allocated_items' => is_array(
                    $credit_quote['allocated_items'] ?? null
                )
                    ? $credit_quote['allocated_items']
                    : [],
            ];
        }

        // 5) ساخت رزرو (pending)
        $reservation_id = GFCB_Reservation::create(
            [
                'calendar_id'     => $cal,
                'user_id'         => $user_id,
                'customer_data'   => $customer_data,
                'items'           => $items,
                'addon_items'     => $pricing['addon_items'] ?? [],
                'users_count'     => $pricing['_users'] ?? 1,
                'tier_index'      => $pricing['_tier_index'] ?? null,
                'coupon_id'       => (int) (
                    $GLOBALS['gfcb_last_coupon_id']
                    ?? 0
                ),
                'subtotal'        => $pricing['subtotal'] ?? 0,
                'discount_total'  => (
                    (float) (
                        $pricing['discount_amount']
                        ?? 0
                    )
                    + (float) (
                        $pricing['time_discount_amount']
                        ?? 0
                    )
                    + (float) (
                        $pricing['coupon_amount']
                        ?? 0
                    )
                    + (float) (
                        $pricing['credit_discount']
                        ?? 0
                    )
                ),
                'credit_discount_total' => (float) (
                    $pricing['credit_discount'] ?? 0
                ),
                'addons_total'    => $pricing['addons_total'] ?? 0,
                'tax_total'       => $pricing['tax_amount'] ?? 0,
                'amount'          => max(
                    0,
                    (float) $amount
                ),
                'wallet_paid_total' => $wallet_amount,
                'gateway_payable_total' => $gateway_payable,
                'wallet_hold_transaction_id' => 0,
                'customer_email'  => $customer_email,
                'customer_mobile' => $customer_mobile,

                'first_reservation_date' => $first_date,
                'remind_at'              => $remind_at,
            ]
        );

        if ( ! $reservation_id ) {
            wp_send_json_error(
                [
                    'code'    => 'db',
                    'message' => 'خطا در ثبت رزرو. دوباره تلاش کنید.',
                ]
            );
        }

        $coupon_usage = null;

        $reservation_coupon_id = (int) (
            $GLOBALS['gfcb_last_coupon_id']
            ?? 0
        );

        if ( $reservation_coupon_id > 0 ) {
            $coupon_usage = GFCB_Coupons::hold(
                $reservation_coupon_id,
                $user_id,
                $reservation_id,
                'coupon-hold-reservation-'
                    . $reservation_id
            );

            if ( is_wp_error( $coupon_usage ) ) {
                self::close_failed_submission( $reservation_id, 'رزرو حق استفاده کوپن انجام نشد.' );

                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => $coupon_usage->get_error_code(),
                        'message' => $coupon_usage->get_error_message(),
                    ],
                    409
                );
            }
        }

        $reservation_credit = null;

        if (
            $credit_id > 0
            && is_array( $credit_quote )
        ) {
            $reservation_credit = GFCB_User_Credits::hold(
                $credit_id,
                $user_id,
                $reservation_id,
                $cal,
                (float) (
                    $credit_quote['quantity'] ?? 0
                ),
                (float) (
                    $credit_quote['credit_discount'] ?? 0
                ),
                'credit-hold-reservation-'
                    . $reservation_id
            );

            if ( is_wp_error( $reservation_credit ) ) {
                self::close_failed_submission( $reservation_id, 'رزرو اعتبار سفارش انجام نشد.' );

                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => $reservation_credit->get_error_code(),
                        'message' => $reservation_credit->get_error_message(),
                    ],
                    409
                );
            }
        }

        $wallet_hold = null;

        if ( $wallet_amount > 0 ) {
            $wallet_hold = GFCB_Wallet::hold_for_order(
                $user_id,
                $wallet_amount,
                $reservation_id,
                'wallet-hold-reservation-'
                    . $reservation_id
            );

            if ( is_wp_error( $wallet_hold ) ) {
                self::close_failed_submission( $reservation_id, 'رزرو مبلغ کیف پول انجام نشد.' );

                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => $wallet_hold->get_error_code(),
                        'message' => $wallet_hold->get_error_message(),
                    ],
                    409
                );
            }

            GFCB_Reservation::update(
                $reservation_id,
                [
                    'wallet_hold_transaction_id' => (int) $wallet_hold->id,
                ]
            );
        }

        if ( class_exists( 'GFCB_Upload' ) ) {
            $files_attached = GFCB_Upload::attach_customer_files(
                $reservation_id,
                is_array( $cf['data'] ?? null )
                    ? $cf['data']
                    : []
            );

            if ( ! $files_attached ) {
                self::close_failed_submission( $reservation_id, 'اتصال فایل به سفارش ناموفق بود.' );

                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => 'file_attach_failed',
                        'message' => 'اتصال فایل به سفارش ناموفق بود. لطفاً دوباره تلاش کنید یا با پشتیبانی تماس بگیرید.',
                    ]
                );
            }
        }

        /*
         * tokenهای OTP فقط پس از ایجاد موفق Reservation مصرف می‌شوند.
         */
        if ( class_exists( 'GFCB_OTP' ) ) {
            foreach (
                (array) ( $cf['otp_tokens'] ?? [] )
                as $otp_item
            ) {
                if (
                    ! is_array( $otp_item )
                    || empty( $otp_item['mobile'] )
                    || empty( $otp_item['token'] )
                ) {
                    continue;
                }

                GFCB_OTP::consume(
                    (string) $otp_item['mobile'],
                    (string) $otp_item['token']
                );
            }
        }

        /*
         * اگر اعتبار مبلغ نهایی را صفر کرده باشد، سفارش بدون درگاه
         * و با تراکنش verified از نوع credit تکمیل می‌شود.
         */
        if (
            $amount === 0.0
            && $reservation_credit
        ) {
            $completed = GFCB_Credit_Checkout::complete_free_reservation(
                $reservation_id
            );

            if (
                is_wp_error( $completed )
                && ! GFCB_Order::payment_result_is_final(
                    $completed
                )
            ) {
                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => $completed->get_error_code(),
                        'message' => $completed->get_error_message(),
                    ],
                    500
                );
            }

            wp_send_json_success(
                [
                    'reservation_id' => $reservation_id,
                    'redirect_url' => GFCB_Payment_Controller::result_url(
                        $reservation_id
                    ),
                ]
            );
        }

        if (
            $gateway_payable <= 0.01
            && $wallet_hold
        ) {
            $wallet_completed = GFCB_Wallet_Checkout::complete(
                $reservation_id
            );

            if (
                is_wp_error( $wallet_completed )
                && ! GFCB_Order::payment_result_is_final(
                    $wallet_completed
                )
            ) {
                delete_transient(
                    $dedupe_key
                );

                wp_send_json_error(
                    [
                        'code'    => $wallet_completed->get_error_code(),
                        'message' => $wallet_completed->get_error_message(),
                    ],
                    500
                );
            }

            wp_send_json_success(
                [
                    'reservation_id' => $reservation_id,
                    'redirect_url' => GFCB_Payment_Controller::result_url(
                        $reservation_id
                    ),
                ]
            );
        }

        // شروع درگاه فقط برای سهم باقی‌مانده.
        $pay = GFCB_Payment_Controller::start(
            $reservation_id
        );

        if ( empty( $pay['ok'] ) ) {
            wp_send_json_error(
                [
                    'code' => 'gateway',
                    'message' => $pay['error']
                        ?? 'خطا در اتصال به درگاه پرداخت.',
                ]
            );
        }

        wp_send_json_success(
            [
                'reservation_id' => $reservation_id,
                'redirect_url'   => $pay['redirect_url'],
            ]
        );
    }

    public static function repay(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );

        if ( ! self::rate_ok( 'repay', 8, 60 ) ) {
            wp_send_json_error( [ 'message' => 'درخواست‌های زیاد. کمی بعد دوباره تلاش کنید.' ] );
        }

        $rid = absint( $_POST['rid'] ?? 0 );
        $rsv = $rid ? GFCB_Reservation::get( $rid ) : null;

        if ( ! $rsv ) {
            wp_send_json_error( [ 'message' => 'رزرو یافت نشد.' ] );
        }

        if (
            (int) $rsv->user_id <= 0
            || (int) $rsv->user_id !== get_current_user_id()
        ) {
            wp_send_json_error( [ 'message' => 'این سفارش متعلق به حساب شما نیست.' ] );
        }

        if (
            (string) $rsv->status
            !== GFCB_Order_Status::FAILED
        ) {
            wp_send_json_error(
                [
                    'code' => 'retry_status_invalid',
                    'message' => 'پرداخت مجدد فقط برای سفارش پرداخت‌ناموفق مجاز است.',
                ],
                409
            );
        }

        if ( GFCB_Order::payment_deadline_passed( $rsv ) ) {
            $closed = GFCB_Order::expire(
                $rid,
                'مهلت ۱۵ دقیقه‌ای پرداخت پایان یافت و سفارش لغو شد.'
            );

            wp_send_json_error(
                [
                    'code' => 'retry_deadline_passed',
                    'message' => $closed === true
                        ? 'مهلت پرداخت پایان یافته و سفارش لغو شده است؛ صفحه را تازه کنید.'
                        : (
                            is_wp_error( $closed )
                                ? $closed->get_error_message()
                                : 'تعیین تکلیف سفارش کامل نشد.'
                        ),
                ],
                409
            );
        }

        if ( ! GFCB_Order::can_retry_payment( $rsv ) ) {
            wp_send_json_error(
                [
                    'code' => 'retry_not_allowed',
                    'message' => 'پرداخت مجدد در دسترس نیست؛ نتیجه پرداخت را در جزئیات سفارش بررسی کنید.',
                ],
                409
            );
        }

        // پیش از اتصال به درگاه، موجودی واحدهای رزرو بررسی می‌شود.
        $availability = GFCB_Inventory::reservation_units_available( $rid );

        if ( empty( $availability['ok'] ) ) {
            wp_send_json_error(
                [
                    'message' => 'متأسفانه ظرفیت یک یا چند واحد این رزرو تکمیل شده و امکان پرداخت مجدد وجود ندارد.',
                ]
            );
        }

        if ( (string) $rsv->currency !== 'IRT' ) {
            wp_send_json_error( [
                'message' => 'پرداخت مجدد سفارش غیرتومانی نیازمند بررسی مدیریت است.',
            ], 409 );
        }

        $calendar = GFCB_Pricing::booking_calendar(
            (int) $rsv->calendar_id
        );

        if ( is_wp_error( $calendar ) ) {
            wp_send_json_error( [
                'code' => $calendar->get_error_code(),
                'message' => $calendar->get_error_message(),
            ], 409 );
        }

        $selection_key = match ( (string) $calendar->type ) {
            'hourly' => 'slots',
            'weekly', 'monthly' => 'anchors',
            default => 'dates',
        };

        $selection = is_array( $rsv->items )
            ? ( $rsv->items[ $selection_key ] ?? null )
            : null;

        if ( ! is_array( $selection ) ) {
            wp_send_json_error( [
                'message' => 'ساختار واحدهای سفارش برای پرداخت مجدد معتبر نیست.',
            ], 409 );
        }

        $selection = GFCB_Pricing::validate_booking_selection(
            $calendar,
            $selection
        );

        if ( is_wp_error( $selection ) ) {
            wp_send_json_error( [
                'code' => $selection->get_error_code(),
                'message' => $selection->get_error_message(),
            ], 409 );
        }

        $restart_result = GFCB_Order::restart_payment( $rid );

        if ( is_wp_error( $restart_result ) ) {
            wp_send_json_error( [ 'message' => $restart_result->get_error_message() ] );
        }

        $pay = GFCB_Payment_Controller::start( $rid );

        if ( empty( $pay['ok'] ) ) {
            wp_send_json_error( [ 'message' => $pay['error'] ?? 'خطا در اتصال به درگاه پرداخت.' ] );
        }

        wp_send_json_success( [ 'redirect_url' => $pay['redirect_url'] ] );
    }
}