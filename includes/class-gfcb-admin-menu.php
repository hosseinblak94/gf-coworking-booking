<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * پنل مدیریت رزرو فضای کار.
 *
 * شامل تنظیمات تقویم‌ها، تخفیف، مالیات، افزودنی‌ها،
 * درگاه پرداخت و مدیریت سفارش‌ها است.
 */
class GFCB_Admin_Menu {

    const SLUG = 'gfcb';

    public static function init(): void {
        add_action( 'wp_ajax_gfcb_toggle_res_flag', [ __CLASS__, 'ajax_toggle_res_flag' ] );
        add_action( 'wp_ajax_gfcb_get_reservation_receipt', [ __CLASS__, 'ajax_get_reservation_receipt' ] );
        add_action( 'admin_post_gfcb_reservation_action', [ __CLASS__, 'handle_reservation_action' ] );
        add_action( 'admin_post_gfcb_export_reservations', [ __CLASS__, 'handle_export_reservations' ] );

        add_action(
            'admin_post_gfcb_export_reschedule_adjustments',
            [
                __CLASS__,
                'handle_export_reschedule_adjustments',
            ]
        );
        add_action( 'admin_post_gfcb_reservation_bulk_action', [ __CLASS__, 'handle_reservation_bulk_action' ] );
    
    }

    /**
     * توقف درخواست برای کاربران فاقد دسترسی مدیریت سایت.
     */
    private static function require_manage_options(
        string $message = 'دسترسی مجاز نیست.'
    ): void {
        if (
            current_user_can(
                'manage_options'
            )
        ) {
            return;
        }

        wp_die(
            esc_html( $message ),
            'خطای دسترسی',
            [
                'response'  => 403,
                'back_link' => true,
            ]
        );
    }

    /**
     * عملیات مجاز تک‌سفارش.
     */
    private static function reservation_action_is_allowed(
        string $action
    ): bool {
        return in_array(
            sanitize_key( $action ),
            [
                'approve_manual',
                'reject_manual',
                'trash',
                'restore_trash',
                'delete_permanently',
                'save_note',
                'toggle_star',
                'send_manual_notification',
            ],
            true
        );
    }

    /**
     * عملیات مجاز گروهی.
     */
    private static function bulk_action_is_allowed(
        string $action
    ): bool {
        return in_array(
            sanitize_key( $action ),
            [
                'mark_viewed',
                'trash',
                'restore_trash',
                'delete_permanently',
            ],
            true
        );
    }




    /* ---------- رزروها در یک نگاه (placeholder موقت) ---------- */
    public static function render_overview(): void {
        self::require_manage_options(
            'شما اجازه مشاهده گزارش‌ها را ندارید.'
        );
        global $wpdb;
        $r = GFCB_DB::reservations_table();

        echo '<div class="wrap gfcb-admin-wrap gfcb-overview-page"><div class="gfcb-panel">';
        echo '<div class="gfcb-panel-head"><div class="gfcb-panel-head-icon">📊</div><div class="gfcb-panel-head-text"><h2>رزروها در یک نگاه</h2><p>نمای کلی وضعیت رزروها، ظرفیت و تقویم‌های پرتقاضا.</p></div></div>';

        if (
            class_exists(
                'GFCB_Admin_Overview_Occupancy'
            )
        ) {
            GFCB_Admin_Overview_Occupancy::render();
        }

        // ۱) کارت‌های آماری (بازاستفاده از داشبورد موجود).
        self::render_dashboard();

        // ۲) تفکیک چندمحوری وضعیت سفارش‌ها.
        $overview_counts = self::reservation_state_counts();

        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-ov-title">وضعیت سفارش‌ها</h3>';
        echo '<div class="gfcb-ov-status-grid">';

        foreach (
            self::order_state_filter_labels()
            as $state_key => $state_label
        ) {
            $count = (int) (
                $overview_counts[ $state_key ]
                ?? 0
            );

            $link = add_query_arg(
                [
                    'page'  => self::SLUG,
                    'state' => $state_key,
                ],
                admin_url( 'admin.php' )
            );

            echo '<a class="gfcb-ov-status-item" href="' . esc_url( $link ) . '">';

            echo '<span class="gfcb-ov-status-badge">'
                . self::state_filter_badge(
                    $state_key,
                    $state_label
                )
                . '</span>';

            echo '<span class="gfcb-ov-status-num">'
                . esc_html(
                    self::en_to_fa_digits(
                        (string) number_format( $count )
                    )
                )
                . '</span>';

            echo '</a>';
        }

        echo '</div></div>';

        // ۲.۵) روند درآمد قطعی هفت روز اخیر.
        $approved_clause = GFCB_Reservation::state_filter_clause(
            'confirmed'
        );

        $approval_datetime = self::approval_datetime_sql();

        $days = [];
        $day_map = [];

        for ( $day_offset = 6; $day_offset >= 0; $day_offset-- ) {
            $gregorian_date = date(
                'Y-m-d',
                strtotime(
                    current_time( 'Y-m-d' )
                    . " -{$day_offset} day"
                )
            );

            $day_map[ $gregorian_date ] = 0.0;
        }

        if ( $approved_clause['sql'] !== '' ) {
            $chart_from = array_key_first( $day_map )
                . ' 00:00:00';

            $chart_to = array_key_last( $day_map )
                . ' 23:59:59';

            $chart_sql = "
                SELECT
                    DATE({$approval_datetime}) AS approval_day,
                    COALESCE(SUM(amount), 0) AS revenue
                FROM {$r}
                WHERE (
                    {$approved_clause['sql']}
                )
                AND {$approval_datetime} >= %s
                AND {$approval_datetime} <= %s
                GROUP BY DATE({$approval_datetime})
            ";

            $chart_params = array_merge(
                $approved_clause['params'],
                [
                    $chart_from,
                    $chart_to,
                ]
            );

            $chart_rows = $wpdb->get_results(
                $wpdb->prepare(
                    $chart_sql,
                    $chart_params
                )
            );

            foreach ( (array) $chart_rows as $chart_row ) {
                $chart_day = (string) (
                    $chart_row->approval_day ?? ''
                );

                if ( array_key_exists( $chart_day, $day_map ) ) {
                    $day_map[ $chart_day ] = (float) (
                        $chart_row->revenue ?? 0
                    );
                }
            }
        }

        foreach ( $day_map as $gregorian_date => $revenue ) {
            [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali(
                (int) substr( $gregorian_date, 0, 4 ),
                (int) substr( $gregorian_date, 5, 2 ),
                (int) substr( $gregorian_date, 8, 2 )
            );

            $days[] = [
                'label' => self::en_to_fa_digits(
                    sprintf(
                        '%02d/%02d',
                        $jm,
                        $jd
                    )
                ),

                'value' => $revenue,
            ];
        }

        /*
         * در رابط راست‌به‌چپ، جدیدترین روز ابتدا نمایش داده شود.
         */
        $days = array_reverse(
            $days
        );

        $max_rev = 0;
        foreach ( $days as $dd ) { if ( $dd['value'] > $max_rev ) { $max_rev = $dd['value']; } }

        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-ov-title">روند درآمد قطعی ۷ روز اخیر (تومان)</h3>';
        echo '<div class="gfcb-ov-chart">';
        foreach ( $days as $dd ) {
            $pct = $max_rev > 0 ? max( 3, (int) round( $dd['value'] / $max_rev * 100 ) ) : 3;
            echo '<div class="gfcb-ov-bar-col">';
            echo '<div class="gfcb-ov-bar-val">' . esc_html( self::en_to_fa_digits( (string) number_format( $dd['value'] ) ) ) . '</div>';
            echo '<div class="gfcb-ov-bar-track"><div class="gfcb-ov-bar-fill" style="height:' . (int) $pct . '%;"></div></div>';
            echo '<div class="gfcb-ov-bar-lbl">' . esc_html( $dd['label'] ) . '</div>';
            echo '</div>';
        }
        echo '</div></div>';

        // ۳) درآمد قطعی این ماه به تفکیک تقویم.
        $month_start = current_time( 'Y-m-01' )
            . ' 00:00:00';

        $cal_rows = [];

        if ( $approved_clause['sql'] !== '' ) {
            $calendar_sql = "
                SELECT
                    calendar_id,
                    COUNT(*) AS cnt,
                    COALESCE(SUM(amount), 0) AS revenue
                FROM {$r}
                WHERE (
                    {$approved_clause['sql']}
                )
                AND {$approval_datetime} >= %s
                GROUP BY calendar_id
                ORDER BY revenue DESC
                LIMIT 10
            ";

            $calendar_params = array_merge(
                $approved_clause['params'],
                [
                    $month_start,
                ]
            );

            $cal_rows = $wpdb->get_results(
                $wpdb->prepare(
                    $calendar_sql,
                    $calendar_params
                )
            );
        }

        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-ov-title">تقویم‌های پرتقاضا (این ماه)</h3>';
        if ( empty( $cal_rows ) ) {
            echo '<p class="gfcb-ov-empty">در این ماه رزرو قطعی ثبت نشده است.</p>';
        } else {
            echo '<table class="gfcb-table"><thead><tr><th>تقویم</th><th>نوع</th><th>تعداد رزرو</th><th>درآمد (تومان)</th></tr></thead><tbody>';
            foreach ( $cal_rows as $cr ) {
                $cal_obj = GFCB_DB::get_calendar( (int) $cr->calendar_id );
                $cname   = $cal_obj->name ?? ( '#' . $cr->calendar_id );
                $ctype   = $cal_obj ? self::admin_calendar_type_label( (string) ( $cal_obj->type ?? '' ) ) : 'نامشخص';
                $clink   = add_query_arg( [ 'page' => self::SLUG, 'cal' => (int) $cr->calendar_id ], admin_url( 'admin.php' ) );
                echo '<tr>';
                echo '<td><a href="' . esc_url( $clink ) . '"><strong>' . esc_html( $cname ) . '</strong></a></td>';
                echo '<td>' . esc_html( $ctype ) . '</td>';
                echo '<td>' . esc_html( self::en_to_fa_digits( (string) number_format( (int) $cr->cnt ) ) ) . '</td>';
                echo '<td><strong>' . esc_html( self::en_to_fa_digits( (string) number_format( (float) $cr->revenue ) ) ) . '</strong></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';

        // ۴) میان‌برهای سریع.
        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-ov-title">دسترسی سریع</h3>';
        echo '<div class="gfcb-ov-links">';
        echo '<a class="gfcb-btn-primary" href="' . esc_url( add_query_arg( [ 'page' => self::SLUG ], admin_url( 'admin.php' ) ) ) . '">مشاهده همه سفارش‌ها</a>';
        echo '<a class="gfcb-btn-primary" href="' . esc_url(
            add_query_arg(
                [
                    'page'  => self::SLUG,
                    'group' => 'awaiting_review',
                ],
                admin_url( 'admin.php' )
            )
        ) . '">در انتظار تأیید مدیر</a>';
        echo '<a class="gfcb-btn-primary" href="' . esc_url( add_query_arg( [ 'page' => self::SLUG . '-revenue' ], admin_url( 'admin.php' ) ) ) . '">گزارش درآمد کامل</a>';
        echo '</div></div>';

        echo '</div></div>';
    }

    /**
     * شمارنده فیلترهای چندمحوری صفحه «رزروها در یک نگاه».
     *
     * شرط هر شمارنده مستقیماً از state_filter_clause گرفته می‌شود
     * تا عدد کارت و نتیجه لینک‌شده از یک تعریف وضعیت استفاده کنند.
     */
    private static function reservation_state_counts(): array {
        global $wpdb;

        $table         = GFCB_DB::reservations_table();
        $select_parts  = [];
        $select_params = [];
        $counts        = [];

        foreach (
            self::order_state_filter_labels()
            as $state_key => $state_label
        ) {
            unset( $state_label );

            $counts[ $state_key ] = 0;

            $state_clause = GFCB_Reservation::state_filter_clause(
                $state_key
            );

            if ( $state_clause['sql'] === '' ) {
                continue;
            }

            /*
             * state_key فقط از Allowlist داخلی
             * order_state_filter_labels() می‌آید.
             */
            $select_parts[] = sprintf(
                'SUM(
                    CASE
                        WHEN (%1$s) THEN 1
                        ELSE 0
                    END
                ) AS `%2$s_total`',
                $state_clause['sql'],
                $state_key
            );

            $select_params = array_merge(
                $select_params,
                $state_clause['params']
            );
        }

        if ( empty( $select_parts ) ) {
            return $counts;
        }

        $sql = 'SELECT '
            . implode( ', ', $select_parts )
            . ' FROM '
            . $table;

        if ( ! empty( $select_params ) ) {
            $sql = $wpdb->prepare(
                $sql,
                $select_params
            );
        }

        $row = $wpdb->get_row(
            $sql
        );

        if ( ! $row ) {
            return $counts;
        }

        foreach (
            self::order_state_filter_labels()
            as $state_key => $state_label
        ) {
            unset( $state_label );

            $property = $state_key
                . '_total';

            $counts[ $state_key ] = (int) (
                $row->$property
                ?? 0
            );
        }

        return $counts;
    }

    /* ---------- تنظیمات (درگاه + کدها + اطلاع‌رسانی + تقویم رسمی + ظاهر) ---------- */
    public static function render_config(): void {
        $tab = sanitize_key( $_GET['tab'] ?? 'gateway' );

        if ( $tab === 'account' ) {
            $tab = 'notify';
        }

        echo '<div class="wrap gfcb-admin-wrap" dir="rtl">';
        echo '<h2 class="nav-tab-wrapper" style="margin-bottom:16px;">';

        $tabs = [
            'gateway'    => 'درگاه پرداخت',
            'codes'      => 'شماره‌گذاری و کدها',
            'notify'     => 'تنظیمات پیامک و ایمیل',
            'contact'    => 'اطلاعات مجموعه',
            'official'   => 'تقویم رسمی',
            'appearance' => 'ظاهر و رنگ‌ها',
            'email'      => 'قالب ایمیل',
        ];

        foreach ( $tabs as $k => $label ) {
            $active = $tab === $k ? ' nav-tab-active' : '';

            echo '<a href="?page='
                . esc_attr( self::SLUG . '-config' )
                . '&tab='
                . esc_attr( $k )
                . '" class="nav-tab'
                . $active
                . '">'
                . esc_html( $label )
                . '</a>';
        }

        echo '</h2>';

        if (
            $tab === 'gateway'
            && class_exists( 'GFCB_Admin_Payment_Settings' )
        ) {
            GFCB_Admin_Payment_Settings::render_gateway();
        } elseif (
            $tab === 'codes'
            && class_exists( 'GFCB_Admin_Payment_Settings' )
        ) {
            GFCB_Admin_Payment_Settings::render_codes();
        } elseif (
            $tab === 'notify'
            && class_exists( 'GFCB_Admin_Notifications' )
        ) {
            GFCB_Admin_Notifications::render_notifications();
        } elseif (
            $tab === 'contact'
            && class_exists( 'GFCB_Admin_Config' )
        ) {
            GFCB_Admin_Config::render_contact();
        } elseif (
            $tab === 'official'
            && class_exists( 'GFCB_Admin_Settings' )
        ) {
            GFCB_Admin_Settings::render_official_holidays_tab();
        } elseif (
            $tab === 'appearance'
            && class_exists( 'GFCB_Admin_Settings' )
        ) {
            GFCB_Admin_Settings::render_appearance_tab();
        } elseif (
            $tab === 'email'
            && class_exists( 'GFCB_Admin_Config' )
        ) {
            GFCB_Admin_Config::render_email_template();
        }

        echo '</div>';
    }

    /* ---------- صفحه‌ی تنظیمات (بازاستفاده از رندر موجود) ---------- */
    public static function render_settings(): void {
        self::require_manage_options(
            'شما اجازه مدیریت تقویم‌ها را ندارید.'
        );

        echo '<div class="wrap gfcb-admin-wrap">';
        if ( method_exists( 'GFCB_Admin', 'render_settings_page' ) ) {
            GFCB_Admin::render_settings_page();
        } else {
            echo '<h1>تنظیمات</h1><p>ماژول تنظیمات در دسترس نیست.</p>';
        }
        echo '</div>';
    }


    
    public static function render_revenue(): void {
        self::require_manage_options(
            'شما اجازه مشاهده گزارش درآمد را ندارید.'
        );
        $from_j = isset( $_GET['from'] )
            ? sanitize_text_field(
                wp_unslash( $_GET['from'] )
            )
            : '';

        $to_j = isset( $_GET['to'] )
            ? sanitize_text_field(
                wp_unslash( $_GET['to'] )
            )
            : '';

        $from_g = self::jalali_input_to_greg(
            $from_j
        );

        $to_g = self::jalali_input_to_greg(
            $to_j
        );

        if ( ! $from_g ) {
            $from_g = current_time( 'Y-m-01' );
        }

        if ( ! $to_g ) {
            $to_g = current_time( 'Y-m-d' );
        }

        $from_dt = $from_g . ' 00:00:00';
        $to_dt   = $to_g . ' 23:59:59';

        global $wpdb;

        $reservations_table = GFCB_DB::reservations_table();
        $transactions_table = GFCB_DB::transactions_table();

        /*
         * مبلغ نرمال‌شده به تومان.
         */
        $amount_toman_sql = "
            CASE
                WHEN currency = 'IRR' THEN amount / 10
                ELSE amount
            END
        ";

        $aliased_amount_toman_sql = "
            CASE
                WHEN r.currency = 'IRR' THEN r.amount / 10
                ELSE r.amount
            END
        ";

        /*
         * برای جلوگیری از دوباره‌شماری callback یا پرداخت مجدد،
         * هر رزرو فقط یک‌بار با آخرین تاریخ تراکنش verified وارد
         * جریان نقدی می‌شود.
         */
        $verified_payments_sql = "
            SELECT
                reservation_id,
                MAX(
                    COALESCE(
                        verified_at,
                        created_at
                    )
                ) AS paid_at
            FROM {$transactions_table}
            WHERE status = %s
            GROUP BY reservation_id
        ";

        /*
         * جریان نقدی ورودی به تفکیک تقویم.
         */
        $cash_rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT
                    r.calendar_id,
                    COUNT(*) AS paid_count,
                    COALESCE(
                        SUM({$aliased_amount_toman_sql}),
                        0
                    ) AS paid_amount
                FROM {$reservations_table} r
                INNER JOIN (
                    {$verified_payments_sql}
                ) verified
                    ON verified.reservation_id = r.id
                WHERE verified.paid_at >= %s
                  AND verified.paid_at <= %s
                GROUP BY r.calendar_id
                ORDER BY paid_amount DESC
                ",
                'verified',
                $from_dt,
                $to_dt
            )
        );

        if (
            null === $cash_rows
            && $wpdb->last_error !== ''
        ) {
            $cash_rows = [];
        }

        /*
         * درآمد قطعی براساس تاریخ تأیید.
         */
        $approved_clause = GFCB_Reservation::state_filter_clause(
            'confirmed'
        );

        $approval_datetime = self::approval_datetime_sql();

        $approved_rows = [];

        if ( $approved_clause['sql'] !== '' ) {
            $approved_sql = "
                SELECT
                    calendar_id,
                    COUNT(*) AS approved_count,
                    COALESCE(
                        SUM({$amount_toman_sql}),
                        0
                    ) AS approved_revenue
                FROM {$reservations_table}
                WHERE (
                    {$approved_clause['sql']}
                )
                AND {$approval_datetime} >= %s
                AND {$approval_datetime} <= %s
                GROUP BY calendar_id
                ORDER BY approved_revenue DESC
            ";

            $approved_params = array_merge(
                $approved_clause['params'],
                [
                    $from_dt,
                    $to_dt,
                ]
            );

            $approved_rows = $wpdb->get_results(
                $wpdb->prepare(
                    $approved_sql,
                    $approved_params
                )
            );

            if (
                null === $approved_rows
                && $wpdb->last_error !== ''
            ) {
                $approved_rows = [];
            }
        }

        /*
         * مبالغ پرداخت‌شده در انتظار تأیید مدیر.
         * بازه زمانی این بخش براساس تاریخ پرداخت موفق است.
         */
        $pending_clause = GFCB_Reservation::state_filter_clause(
            'awaiting_review'
        );

        $pending_rows = [];

        if ( $pending_clause['sql'] !== '' ) {
            $pending_sql = "
                SELECT
                    r.calendar_id,
                    COUNT(*) AS pending_count,
                    COALESCE(
                        SUM({$aliased_amount_toman_sql}),
                        0
                    ) AS pending_amount
                FROM {$reservations_table} r
                INNER JOIN (
                    {$verified_payments_sql}
                ) verified
                    ON verified.reservation_id = r.id
                WHERE (
                    {$pending_clause['sql']}
                )
                AND verified.paid_at >= %s
                AND verified.paid_at <= %s
                GROUP BY r.calendar_id
            ";

            $pending_params = array_merge(
                [
                    'verified',
                ],
                $pending_clause['params'],
                [
                    $from_dt,
                    $to_dt,
                ]
            );

            $pending_rows = $wpdb->get_results(
                $wpdb->prepare(
                    $pending_sql,
                    $pending_params
                )
            );

            if (
                null === $pending_rows
                && $wpdb->last_error !== ''
            ) {
                $pending_rows = [];
            }
        }

        /*
         * بازگشت وجه به کیف پول براساس زمان واریز.
         */
        $refunded_count  = 0;
        $refunded_amount = 0.0;

        $refunded_row = $wpdb->get_row(
            $wpdb->prepare(
                "
                SELECT
                    COUNT(*) AS refunded_count,
                    COALESCE(
                        SUM(
                            CASE
                                WHEN currency = 'IRR' THEN refunded_amount / 10
                                ELSE refunded_amount
                            END
                        ),
                        0
                    ) AS refunded_amount
                FROM {$reservations_table}
                WHERE refunded_amount > 0
                  AND refunded_at >= %s
                  AND refunded_at <= %s
                ",
                $from_dt,
                $to_dt
            )
        );

        if ( $refunded_row ) {
            $refunded_count = (int) (
                $refunded_row->refunded_count ?? 0
            );

            $refunded_amount = (float) (
                $refunded_row->refunded_amount ?? 0
            );
        }

        $adjustment_summary = [
            'total_count'      => 0,
            'payable_count'    => 0,
            'refundable_count' => 0,
            'payable_amount'   => 0,
            'refundable_amount'=> 0,
            'net_amount'       => 0,
        ];

        $adjustment_rows = [];

        if (
            class_exists(
                'GFCB_Reschedule_Adjustments'
            )
        ) {
            $adjustment_summary = GFCB_Reschedule_Adjustments::summary(
                $from_dt,
                $to_dt
            );

            $adjustment_rows = GFCB_Reschedule_Adjustments::query(
                [
                    'status'    => GFCB_Reschedule_Adjustments::STATUS_SETTLED,
                    'date_from' => $from_dt,
                    'date_to'   => $to_dt,
                    'limit'     => 100,
                    'offset'    => 0,
                ]
            );
        }

        /*
         * ادغام آمار تقویم‌ها.
         */
        $calendar_report = [];

        foreach ( (array) $cash_rows as $row ) {
            $calendar_id = (int) $row->calendar_id;

            $calendar_report[ $calendar_id ] = [
                'paid_count'       => (int) $row->paid_count,
                'paid_amount'      => (float) $row->paid_amount,
                'approved_count'   => 0,
                'approved_revenue' => 0.0,
                'pending_count'    => 0,
                'pending_amount'   => 0.0,
            ];
        }

        foreach ( (array) $approved_rows as $row ) {
            $calendar_id = (int) $row->calendar_id;

            if ( ! isset( $calendar_report[ $calendar_id ] ) ) {
                $calendar_report[ $calendar_id ] = [
                    'paid_count'       => 0,
                    'paid_amount'      => 0.0,
                    'approved_count'   => 0,
                    'approved_revenue' => 0.0,
                    'pending_count'    => 0,
                    'pending_amount'   => 0.0,
                ];
            }

            $calendar_report[ $calendar_id ]['approved_count'] = (int) (
                $row->approved_count ?? 0
            );

            $calendar_report[ $calendar_id ]['approved_revenue'] = (float) (
                $row->approved_revenue ?? 0
            );
        }

        foreach ( (array) $pending_rows as $row ) {
            $calendar_id = (int) $row->calendar_id;

            if ( ! isset( $calendar_report[ $calendar_id ] ) ) {
                $calendar_report[ $calendar_id ] = [
                    'paid_count'       => 0,
                    'paid_amount'      => 0.0,
                    'approved_count'   => 0,
                    'approved_revenue' => 0.0,
                    'pending_count'    => 0,
                    'pending_amount'   => 0.0,
                ];
            }

            $calendar_report[ $calendar_id ]['pending_count'] = (int) (
                $row->pending_count ?? 0
            );

            $calendar_report[ $calendar_id ]['pending_amount'] = (float) (
                $row->pending_amount ?? 0
            );
        }

        uasort(
            $calendar_report,
            static function ( array $left, array $right ): int {
                return $right['approved_revenue']
                    <=> $left['approved_revenue'];
            }
        );

        $paid_count_total       = 0;
        $paid_amount_total      = 0.0;
        $approved_count_total   = 0;
        $approved_revenue_total = 0.0;
        $pending_count_total    = 0;
        $pending_amount_total   = 0.0;

        foreach ( $calendar_report as $calendar_data ) {
            $paid_count_total += (int) $calendar_data['paid_count'];
            $paid_amount_total += (float) $calendar_data['paid_amount'];

            $approved_count_total += (int) $calendar_data['approved_count'];
            $approved_revenue_total += (float) $calendar_data['approved_revenue'];

            $pending_count_total += (int) $calendar_data['pending_count'];
            $pending_amount_total += (float) $calendar_data['pending_amount'];
        }

        echo '<div class="wrap gfcb-admin-wrap">';
        echo '<div class="gfcb-panel gfcb-revenue-panel">';

        echo '<div class="gfcb-panel-head">';
        echo '<div class="gfcb-panel-head-icon">📈</div>';
        echo '<div class="gfcb-panel-head-text">';
        echo '<h2>گزارش مالی سفارش‌ها</h2>';
        echo '<p>جریان نقدی، درآمد قطعی، مبالغ در انتظار تأیید و بازپرداخت را به‌صورت جداگانه بررسی کنید.</p>';
        echo '</div>';
        echo '</div>';

        // فرم بازه.
        echo '<div class="gfcb-panel-card gfcb-revenue-filter">';
        echo '<form method="get" class="gfcb-res-filter">';

        echo '<input type="hidden" name="page" value="'
            . esc_attr( self::SLUG . '-revenue' )
            . '">';

        echo '<label class="gfcb-field">';
        echo 'از (شمسی)';
        echo '<input type="text" name="from" class="gfcb-jdate" readonly value="'
            . esc_attr( $from_j )
            . '" placeholder="1405/01/01" dir="ltr" style="cursor:pointer;">';
        echo '</label>';

        echo '<label class="gfcb-field">';
        echo 'تا (شمسی)';
        echo '<input type="text" name="to" class="gfcb-jdate" readonly value="'
            . esc_attr( $to_j )
            . '" placeholder="1405/12/29" dir="ltr" style="cursor:pointer;">';
        echo '</label>';

        echo '<button type="submit" class="gfcb-btn-primary">نمایش گزارش</button>';

        echo '</form>';
        echo '</div>';

        // خلاصه مالی.
        echo '<div class="gfcb-dash">';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $paid_count_total ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">تعداد پرداخت موفق</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $paid_amount_total ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">جریان نقدی ورودی (تومان)</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $approved_count_total ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">تعداد سفارش تأییدشده</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $approved_revenue_total ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">درآمد قطعی (تومان)</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card is-warn">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $pending_amount_total ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">مبلغ در انتظار تأیید مدیر</div>';
        echo '</div>';
        

        echo '<div class="gfcb-dash-card is-muted">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $refunded_amount ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">وجه بازگشت داده‌شده</div>';
        echo '</div>';

        echo '</div>';

        echo '<div class="gfcb-panel-card">';

        echo '<table class="gfcb-table gfcb-revenue-table">';
        echo '<thead><tr>';
        echo '<th>تقویم</th>';
        echo '<th>پرداخت موفق</th>';
        echo '<th>جریان نقدی</th>';
        echo '<th>تأییدشده</th>';
        echo '<th>درآمد قطعی</th>';
        echo '<th>در انتظار تأیید</th>';
        echo '<th>مبلغ در انتظار</th>';
        echo '<th>سهم از درآمد قطعی</th>';
        echo '</tr></thead>';

        echo '<tbody>';

        if ( empty( $calendar_report ) ) {
            echo '<tr>';
            echo '<td colspan="8">در بازه انتخاب‌شده اطلاعات مالی‌ای یافت نشد.</td>';
            echo '</tr>';
        } else {
            foreach ( $calendar_report as $calendar_id => $calendar_data ) {
                $calendar = GFCB_DB::get_calendar(
                    (int) $calendar_id
                );

                $calendar_name = $calendar
                    ? (
                        $calendar->name
                        ?: 'تقویم #' . $calendar_id
                    )
                    : 'تقویم حذف‌شده #' . $calendar_id;

                $share = $approved_revenue_total > 0
                    ? round(
                        (
                            (float) $calendar_data['approved_revenue']
                            / $approved_revenue_total
                        ) * 100,
                        1
                    )
                    : 0;

                echo '<tr>';

                echo '<td>'
                    . esc_html( $calendar_name )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        number_format(
                            (int) $calendar_data['paid_count']
                        )
                    )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        number_format(
                            (float) $calendar_data['paid_amount']
                        )
                    )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        number_format(
                            (int) $calendar_data['approved_count']
                        )
                    )
                    . '</td>';

                echo '<td><strong>'
                    . esc_html(
                        number_format(
                            (float) $calendar_data['approved_revenue']
                        )
                    )
                    . '</strong></td>';

                echo '<td>'
                    . esc_html(
                        number_format(
                            (int) $calendar_data['pending_count']
                        )
                    )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        number_format(
                            (float) $calendar_data['pending_amount']
                        )
                    )
                    . '</td>';

                echo '<td>'
                    . esc_html( (string) $share )
                    . '٪</td>';

                echo '</tr>';
            }
        }

        echo '</tbody>';
        echo '</table>';

        echo '</div>';

        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-panel-section-title">بازگشت وجه به کیف پول در این بازه</h3>';

        echo '<div class="gfcb-dash">';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $refunded_count ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">تعداد سفارش‌های دارای بازگشت وجه</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html( number_format( $refunded_amount ) )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">مبلغ بازگشت‌داده‌شده به کیف پول</div>';
        echo '</div>';

        echo '</div>';
        echo '</div>';

        echo '<div class="gfcb-panel-card">';

        echo '<div class="gfcb-panel-section-head">';

        echo '<div>';
        echo '<h3 class="gfcb-panel-section-title">اختلاف‌های مالی تغییر رزرو</h3>';
        echo '<p class="gfcb-panel-hint">دریافت‌ها و بازپرداخت‌های جزئی ناشی از تغییر تاریخ یا ساعت رزرو.</p>';
        echo '</div>';

        echo '</div>';

        $adjustment_export_url = wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'gfcb_export_reschedule_adjustments',
                    'from'   => $from_j,
                    'to'     => $to_j,
                ],
                admin_url( 'admin-post.php' )
            ),
            'gfcb_export_reschedule_adjustments'
        );

        echo '<div class="gfcb-dash">';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html(
                number_format(
                    (int) $adjustment_summary['payable_count']
                )
            )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">تعداد دریافت مابه‌التفاوت</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html(
                number_format(
                    (float) $adjustment_summary['payable_amount']
                )
            )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">مبلغ دریافتی از مشتریان</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card is-warn">';
        echo '<div class="gfcb-dash-num">'
            . esc_html(
                number_format(
                    (int) $adjustment_summary['refundable_count']
                )
            )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">تعداد بازپرداخت اختلاف</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card is-warn">';
        echo '<div class="gfcb-dash-num">'
            . esc_html(
                number_format(
                    (float) $adjustment_summary['refundable_amount']
                )
            )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">مبلغ بازپرداخت‌شده</div>';
        echo '</div>';

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html(
                number_format(
                    (float) $adjustment_summary['net_amount']
                )
            )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">خالص اختلاف‌های مالی</div>';
        echo '</div>';

        echo '</div>';

        echo '<div class="gfcb-adjustment-export-row">';

        echo '<a class="gfcb-btn-sm" href="'
            . esc_url( $adjustment_export_url )
            . '">خروجی CSV اختلاف‌ها</a>';

        echo '</div>';

        echo '<div class="gfcb-table-wrap">';
        echo '<table class="gfcb-table">';
        echo '<thead><tr>';
        echo '<th>#</th>';
        echo '<th>سفارش</th>';
        echo '<th>نوع تسویه</th>';
        echo '<th>مبلغ قبلی</th>';
        echo '<th>مبلغ جدید</th>';
        echo '<th>اختلاف</th>';
        echo '<th>روش</th>';
        echo '<th>کد پیگیری</th>';
        echo '<th>زمان تسویه</th>';
        echo '</tr></thead><tbody>';

        if ( empty( $adjustment_rows ) ) {
            echo '<tr><td colspan="9">در این بازه اختلاف مالی ثبت نشده است.</td></tr>';

        } else {
            $type_labels = GFCB_Reschedule_Adjustments::type_labels();
            $method_labels = GFCB_Reschedule_Adjustments::method_labels();

            foreach ( $adjustment_rows as $adjustment ) {
                $reservation_id = (int) $adjustment->reservation_id;

                $reservation = GFCB_Reservation::get(
                    $reservation_id
                );

                $booking_number = $reservation
                    ? (
                        $reservation->booking_number
                        ?: '#' . $reservation_id
                    )
                    : '#' . $reservation_id;

                $type = sanitize_key(
                    (string) $adjustment->adjustment_type
                );

                $method = sanitize_key(
                    (string) (
                        $adjustment->method
                        ?? ''
                    )
                );

                $currency = (string) $adjustment->currency === 'IRR'
                    ? 'ریال'
                    : 'تومان';

                $reservation_url = add_query_arg(
                    [
                        'page' => self::SLUG,
                        'view' => $reservation_id,
                    ],
                    admin_url( 'admin.php' )
                );

                echo '<tr>';

                echo '<td>'
                    . esc_html(
                        (string) (int) $adjustment->id
                    )
                    . '</td>';

                echo '<td><a href="'
                    . esc_url( $reservation_url )
                    . '">'
                    . esc_html( $booking_number )
                    . '</a></td>';

                echo '<td>'
                    . esc_html(
                        $type_labels[ $type ]
                        ?? $type
                    )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        number_format(
                            (float) $adjustment->old_amount
                        )
                    )
                    . ' '
                    . esc_html( $currency )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        number_format(
                            (float) $adjustment->new_amount
                        )
                    )
                    . ' '
                    . esc_html( $currency )
                    . '</td>';

                echo '<td><strong>'
                    . esc_html(
                        number_format(
                            (float) $adjustment->difference_amount
                        )
                    )
                    . ' '
                    . esc_html( $currency )
                    . '</strong></td>';

                echo '<td>'
                    . esc_html(
                        $method_labels[ $method ]
                        ?? $method
                    )
                    . '</td>';

                echo '<td dir="ltr">'
                    . esc_html(
                        (string) (
                            $adjustment->reference
                            ?? '—'
                        )
                    )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        self::admin_datetime_label(
                            (string) (
                                $adjustment->settled_at
                                ?? ''
                            )
                        )
                    )
                    . '</td>';

                echo '</tr>';
            }
        }

        echo '</tbody></table>';
        echo '</div>';
        echo '</div>';

        echo '</div>';
        echo '</div>';
    }

    /** تبدیل ورودی تاریخ شمسی (YYYY/MM/DD) به میلادی YYYY-MM-DD؛ خالی = null. */
    private static function jalali_input_to_greg( string $j ): string {
        $j = self::fa_to_en_digits_local( $j );
        if ( ! preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $j, $m ) ) {
            return '';
        }
        if ( ! class_exists( 'GFCB_Jalali' ) ) { return ''; }
        [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian( (int) $m[1], (int) $m[2], (int) $m[3] );
        return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
    }

    private static function fa_to_en_digits_local( string $s ): string {
        $fa = [ '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩' ];
        $en = [ '0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9' ];
        return str_replace( $fa, $en, trim( $s ) );
    }

    private static function en_to_fa_digits( string $s ): string {
        $en = [ '0','1','2','3','4','5','6','7','8','9' ];
        $fa = [ '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹' ];
        return str_replace( $en, $fa, $s );
    }



    /**
     * عبارت SQL تاریخ مؤثر درآمد سفارش: زمان پرداخت.
     */
    private static function approval_datetime_sql(): string {
        return 'COALESCE(
            paid_at,
            created_at
        )';
    }

    /**
     * آمار بالای صفحه سفارش‌ها.
     */
    private static function dashboard_stats(): array {
        global $wpdb;

        $table       = GFCB_DB::reservations_table();
        $month_start = current_time( 'Y-m-01' ) . ' 00:00:00';

        $tab_counts = self::reservation_tab_counts();

        $approved_clause = GFCB_Reservation::admin_group_clause(
            'confirmed'
        );

        $month_revenue = 0.0;

        if ( $approved_clause['sql'] !== '' ) {
            $approval_datetime = self::approval_datetime_sql();

            $sql = "
                SELECT COALESCE(
                    SUM(
                        CASE
                            WHEN (
                                {$approved_clause['sql']}
                            )
                            AND {$approval_datetime} >= %s
                            THEN amount
                            ELSE 0
                        END
                    ),
                    0
                )
                FROM {$table}
            ";

            $params = array_merge(
                $approved_clause['params'],
                [
                    $month_start,
                ]
            );

            $month_revenue = (float) $wpdb->get_var(
                $wpdb->prepare(
                    $sql,
                    $params
                )
            );
        }

        return [
            'confirmed' => (int) (
                $tab_counts['confirmed']['total']
                ?? 0
            ),

            'awaiting_review' => (int) (
                $tab_counts['awaiting_review']['total']
                ?? 0
            ),

            'unpaid' => (int) (
                $tab_counts['unpaid']['total']
                ?? 0
            ),

            'closed' => (int) (
                $tab_counts['closed']['total']
                ?? 0
            ),

            'month_revenue' => $month_revenue,
        ];
    }

    /**
     * کارت‌های خلاصه‌ی صفحه سفارش‌ها.
     */
    private static function render_dashboard(): void {
        $stats = self::dashboard_stats();

        $cards = [
            [ 'confirmed', 'تأییدشده', '' ],
            [ 'unpaid', 'پرداخت‌نشده', ' is-muted' ],
            [ 'awaiting_review', 'در انتظار تأیید', ' is-warn' ],
            [ 'closed', 'رد، لغو و منقضی', ' is-muted' ],
        ];

        echo '<div class="gfcb-dash">';

        foreach ( $cards as $card ) {
            $url = add_query_arg(
                [
                    'page'  => self::SLUG,
                    'group' => $card[0],
                ],
                admin_url( 'admin.php' )
            );

            echo '<div class="gfcb-dash-card' . esc_attr( $card[2] ) . '">';
            echo '<a href="' . esc_url( $url ) . '">';
            echo '<div class="gfcb-dash-num">'
                . esc_html(
                    number_format_i18n(
                        $stats[ $card[0] ]
                    )
                )
                . '</div>';
            echo '<div class="gfcb-dash-lbl">'
                . esc_html( $card[1] )
                . '</div>';
            echo '</a>';
            echo '</div>';
        }

        echo '<div class="gfcb-dash-card">';
        echo '<div class="gfcb-dash-num">'
            . esc_html(
                number_format_i18n(
                    $stats['month_revenue']
                )
            )
            . '</div>';
        echo '<div class="gfcb-dash-lbl">درآمد قطعی این ماه (تومان)</div>';
        echo '</div>';

        echo '</div>';
    }
    
private static function reservation_request_badge(
    object $r
): string {
    $request = class_exists(
        'GFCB_Order_Requests'
    )
        ? GFCB_Order_Requests::view_for_reservation(
            (int) $r->id
        )
        : [];

    if ( empty( $request ) ) {
        return '';
    }

    $request_type = sanitize_key(
        (string) (
            $request['request_type']
            ?? $request['type']
            ?? ''
        )
    );

    if ( $request_type === GFCB_Order_Requests::TYPE_CANCEL ) {
        $label = 'درخواست لغو';
    } elseif (
        $request_type
        === GFCB_Order_Requests::TYPE_CHANGE
    ) {
        $label = 'درخواست تغییر';
    } else {
        $label = 'درخواست سفارش';
    }

    return '<span class="gfcb-admin-request-badge">'
        . esc_html( $label )
        . '</span>';
}

    /* ---------- پنل رزروها ---------- */
    /**
     * دریافت AJAX رسید یک رزرو برای چاپ.
     */
    public static function ajax_get_reservation_receipt(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'شما اجازه مشاهده رسید سفارش را ندارید.',
                ],
                403
            );
        }

        check_ajax_referer( 'gfcb_admin_receipt', 'nonce' );

        $reservation_id = absint( $_POST['reservation_id'] ?? 0 );

        if ( $reservation_id <= 0 ) {
            wp_send_json_error(
                [
                    'message' => 'شناسه رزرو نامعتبر است.',
                ],
                400
            );
        }

        $reservation = GFCB_Reservation::get( $reservation_id );

        if ( ! $reservation ) {
            wp_send_json_error(
                [
                    'message' => 'رزرو موردنظر یافت نشد.',
                ],
                404
            );
        }

        $html = self::render_reservation_receipt_html( $reservation );

        if ( $html === '' ) {
            wp_send_json_error(
                [
                    'message' => 'ساخت رسید رزرو ناموفق بود.',
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'html' => $html,
            ]
        );
    }

    /**
     * ساخت HTML داخلی رسید یک رزرو.
     *
     * این خروجی فقط بعد از احراز دسترسی مدیر، توسط endpoint چاپ فراخوانی می‌شود.
     */
    private static function render_reservation_receipt_html( object $reservation ): string {
        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        $customer_data = is_array( $reservation->customer_data )
            ? $reservation->customer_data
            : [];

        $customer_name = trim(
            (string) ( $customer_data['first_name'] ?? '' )
            . ' '
            . (string) ( $customer_data['last_name'] ?? '' )
        );

        if ( $customer_name === '' ) {
            $customer_name = '—';
        }

        $customer_contact = (string) (
            $reservation->customer_email
            ?: $reservation->customer_mobile
        );

        if ( $customer_contact === '' ) {
            $customer_contact = '—';
        }

        $calendar_name = $calendar && ! empty( $calendar->name )
            ? (string) $calendar->name
            : '#' . (int) $reservation->calendar_id;

        $calendar_type = $calendar
            ? self::admin_calendar_type_label(
                (string) ( $calendar->type ?? '' )
            )
            : 'نامشخص';

        $request = class_exists(
            'GFCB_Order_Requests'
        )
            ? GFCB_Order_Requests::view_for_reservation(
                (int) $reservation->id
            )
            : [];

        $request_type = (string) (
            $request['request_type']
            ?? $request['type']
            ?? ''
        );

        if ( $request_type === 'cancel' ) {
            $request_label = 'درخواست لغو';
        } elseif ( $request_type === 'change' ) {
            $request_label = 'درخواست تغییر';
        } else {
            $request_label = 'درخواست';
        }

        $request_note = (string) (
            $request['note']
            ?? $request['message']
            ?? ''
        );

        $money_unit = $reservation->currency === 'IRR'
            ? 'ریال'
            : 'تومان';

        $tracking_url = ! empty( $reservation->tracking_code )
            ? add_query_arg(
                'gfcb_track',
                (string) $reservation->tracking_code,
                home_url( '/' )
            )
            : '';

        ob_start();
        ?>
        <div class="gfcb-print-receipt">
            <div class="gfcb-pr-head">
                <div>
                    <h2>رسید رزرو</h2>
                    <p><?php echo esc_html( $calendar_name ); ?></p>
                </div>

                <div class="gfcb-pr-status">
                    <?php
                    echo self::order_status_badge(
                        $reservation
                    );
                    ?>
                </div>
            </div>

            <?php if ( ! empty( $request ) ) : ?>
                <div class="gfcb-pr-alert">
                    <b><?php echo esc_html( $request_label ); ?></b>

                    <?php if ( ! empty( $request['status'] ) ) : ?>
                        <span>
                            وضعیت درخواست:
                            <?php echo esc_html( (string) $request['status'] ); ?>
                        </span>
                    <?php endif; ?>

                    <?php if ( $request_note !== '' ) : ?>
                        <p>
                            <?php echo nl2br( esc_html( $request_note ) ); ?>
                        </p>
                    <?php endif; ?>

                    <?php if ( ! empty( $request['admin_reply'] ) ) : ?>
                        <p>
                            <strong>پاسخ مدیر:</strong>
                            <?php echo nl2br( esc_html( (string) $request['admin_reply'] ) ); ?>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <h3>خلاصه رزرو</h3>

            <div class="gfcb-pr-grid">
                <div>
                    <span>شماره رزرو</span>
                    <b dir="ltr">
                        <?php
                        echo esc_html(
                            $reservation->booking_number
                                ?: '#' . (int) $reservation->id
                        );
                        ?>
                    </b>
                </div>

                <div>
                    <span>کد پیگیری</span>
                    <b dir="ltr">
                        <?php
                        echo esc_html(
                            $reservation->tracking_code
                                ?: '—'
                        );
                        ?>
                    </b>
                </div>

                <div>
                    <span>تقویم</span>
                    <b><?php echo esc_html( $calendar_name ); ?></b>
                </div>

                <div>
                    <span>نوع تقویم</span>
                    <b><?php echo esc_html( $calendar_type ); ?></b>
                </div>

                <div>
                    <span>مشتری</span>
                    <b><?php echo esc_html( $customer_name ); ?></b>
                </div>

                <div>
                    <span>ایمیل / موبایل</span>
                    <b dir="ltr">
                        <?php echo esc_html( $customer_contact ); ?>
                    </b>
                </div>

                <div>
                    <span>تاریخ ثبت</span>
                    <b>
                        <?php
                        echo esc_html(
                            self::admin_datetime_label(
                                (string) $reservation->created_at
                            )
                        );
                        ?>
                    </b>
                </div>

                <div>
                    <span>شناسه داخلی</span>
                    <b>#<?php echo esc_html( (string) (int) $reservation->id ); ?></b>
                </div>
            </div>

            <h3>جزئیات مالی</h3>

            <?php
            $financial = GFCB_Order_Financials::breakdown(
                $reservation
            );
            ?>

            <div class="gfcb-pr-grid">
                <?php foreach ( $financial['cost_rows'] as $row ) : ?>
                    <div>
                        <span><?php echo esc_html( (string) $row['label'] ); ?></span>

                        <b>
                            <?php if ( (float) $row['amount'] < 0 ) : ?>
                                −
                            <?php endif; ?>

                            <?php
                            echo esc_html(
                                number_format(
                                    abs(
                                        (float) $row['amount']
                                    )
                                )
                            );
                            ?>

                            <?php echo esc_html( $financial['currency_label'] ); ?>
                        </b>
                    </div>
                <?php endforeach; ?>

                <div>
                    <span>مبلغ نهایی سفارش</span>

                    <b>
                        <?php
                        echo esc_html(
                            number_format(
                                (float) $financial['amount']
                            )
                        );
                        ?>

                        <?php echo esc_html( $financial['currency_label'] ); ?>
                    </b>
                </div>

                <?php foreach ( $financial['payment_rows'] as $row ) : ?>
                    <div>
                        <span><?php echo esc_html( (string) $row['label'] ); ?></span>

                        <b>
                            <?php echo esc_html( number_format( (float) $row['amount'] ) ); ?>
                            <?php echo esc_html( $financial['currency_label'] ); ?>
                        </b>
                    </div>
                <?php endforeach; ?>

                <?php if ( is_array( $financial['refund_row'] ) ) : ?>
                    <div>
                        <span><?php echo esc_html( (string) $financial['refund_row']['label'] ); ?></span>

                        <b>
                            <?php
                            echo esc_html(
                                number_format(
                                    (float) $financial['refund_row']['amount']
                                )
                            );
                            ?>

                            <?php echo esc_html( $financial['currency_label'] ); ?>
                        </b>
                    </div>
                <?php endif; ?>
            </div>

            <h3>واحدهای رزروشده</h3>

            <div class="gfcb-pr-section">
                <?php
                echo self::admin_render_reservation_units(
                    $reservation,
                    $calendar
                );
                ?>
            </div>

            <h3>فیلدهای مشتری</h3>

            <div class="gfcb-pr-section">
                <?php
                echo self::admin_render_customer_fields(
                    $reservation
                );
                ?>
            </div>

            <?php if ( ! empty( $reservation->admin_note ) ) : ?>
                <h3>یادداشت داخلی مدیر</h3>

                <div class="gfcb-pr-note">
                    <?php
                    echo nl2br(
                        esc_html(
                            (string) $reservation->admin_note
                        )
                    );
                    ?>
                </div>
            <?php endif; ?>

            <?php if ( $tracking_url !== '' ) : ?>
                <div
                    class="gfcb-pr-qr"
                    data-qr="<?php echo esc_attr( $tracking_url ); ?>"
                >
                    <div class="gfcb-pr-qr-box"></div>
                    <span>اسکن برای پیگیری رزرو</span>
                </div>
            <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * کلید سنجاق وابسته به تب مدیریتی جاری.
     */
    private static function reservation_pin_context(
        string $group
    ): string {
        $group = sanitize_key(
            $group
        );

        if (
            ! in_array(
                $group,
                GFCB_Reservation::admin_group_keys(),
                true
            )
        ) {
            $group = 'all';
        }

        return 'group_' . $group;
    }

    /**
     * تبدیل مقدار ذخیره‌شده‌ی pinned_contexts به آرایه‌ای امن.
     */
    private static function reservation_pin_contexts(
        object $reservation
    ): array {
        $raw = (string) (
            $reservation->pinned_contexts ?? ''
        );

        if ( trim( $raw ) === '' ) {
            return [];
        }

        return array_values(
            array_unique(
                array_filter(
                    array_map(
                        'sanitize_key',
                        explode( ',', $raw )
                    )
                )
            )
        );
    }

    /**
     * عملیات چرخه‌ی عمر سفارش: آرشیو، سطل زباله و حذف دائمی.
     */
    /**
     * عملیات چرخه‌ی عمر سفارش داخل منوی سه‌نقطه.
     */
    private static function render_reservation_lifecycle_actions(
        object $reservation,
        bool $can_delete
    ): void {
        if ( ! $can_delete ) {
            return;
        }

        $reservation_id = (int) (
            $reservation->id ?? 0
        );

        if ( $reservation_id <= 0 ) {
            return;
        }

        $is_trashed = ! empty(
            $reservation->trashed_at
        );

        $render_link = static function (
            string $url,
            string $label,
            string $icon,
            string $confirm = '',
            bool $danger = false
        ): void {
            echo '<a class="gfcb-res-row-action'
                . ( $danger ? ' is-danger' : '' )
                . '" href="'
                . esc_url( $url )
                . '"';

            if ( $confirm !== '' ) {
                echo ' data-confirm="'
                    . esc_attr( $confirm )
                    . '"';
            }

            echo '>';

            echo '<span class="gfcb-res-row-action-icon" aria-hidden="true">'
                . esc_html( $icon )
                . '</span>';

            echo '<span>'
                . esc_html( $label )
                . '</span>';

            echo '</a>';
        };

        if ( $is_trashed ) {
            $restore_url = wp_nonce_url(
                add_query_arg(
                    [
                        'action' => 'gfcb_reservation_action',
                        'rid'    => $reservation_id,
                        'do'     => 'restore_trash',
                    ],
                    admin_url( 'admin-post.php' )
                ),
                'gfcb_reservation_action',
                'gfcb_rsv_nonce'
            );

            $delete_url = wp_nonce_url(
                add_query_arg(
                    [
                        'action' => 'gfcb_reservation_action',
                        'rid'    => $reservation_id,
                        'do'     => 'delete_permanently',
                    ],
                    admin_url( 'admin-post.php' )
                ),
                'gfcb_reservation_action',
                'gfcb_rsv_nonce'
            );

            $render_link(
                $restore_url,
                'بازیابی از سطل زباله',
                '↻',
                'سفارش از سطل زباله بازیابی شود؟'
            );

            $render_link(
                $delete_url,
                'حذف دائمی',
                '🗑',
                'سفارش و تمام اطلاعات وابسته برای همیشه حذف شوند؟ این عملیات قابل بازگشت نیست.',
                true
            );

            return;
        }

        $trash_url = wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'gfcb_reservation_action',
                    'rid'    => $reservation_id,
                    'do'     => 'trash',
                ],
                admin_url( 'admin-post.php' )
            ),
            'gfcb_reservation_action',
            'gfcb_rsv_nonce'
        );

        $render_link(
            $trash_url,
            'انتقال به سطل زباله',
            '🗑',
            'سفارش به سطل زباله منتقل شود؟',
            true
        );
    }

    public static function render_reservations(): void {
        self::require_manage_options(
            'شما اجازه مشاهده سفارش‌ها را ندارید.'
        );
        if ( isset( $_GET['view'] ) ) {
            if (
                class_exists(
                    'GFCB_Admin_Reservation_Detail'
                )
            ) {
                GFCB_Admin_Reservation_Detail::render(
                    absint(
                        $_GET['view']
                    )
                );
            } else {
                echo '<div class="notice notice-error"><p>';
                echo 'ماژول جزئیات سفارش بارگذاری نشده است.';
                echo '</p></div>';
            }

            return;
        }

        $can_manage = current_user_can(
            'manage_options'
        );

        $can_approve = $can_manage;
        $can_export  = $can_manage;
        $can_delete  = $can_manage;
        
        $group_filter = isset( $_GET['group'] )
            ? sanitize_key(
                wp_unslash( $_GET['group'] )
            )
            : 'all';

        if (
            ! in_array(
                $group_filter,
                GFCB_Reservation::admin_group_keys(),
                true
            )
        ) {
            $group_filter = 'all';
        }

        $state_filter = isset( $_GET['state'] )
            ? sanitize_key(
                wp_unslash( $_GET['state'] )
            )
            : '';

        if (
            $state_filter !== ''
            && ! in_array(
                $state_filter,
                GFCB_Reservation::state_filter_keys(),
                true
            )
        ) {
            $state_filter = '';
        }

        $cal = isset( $_GET['cal'] )
            ? absint( $_GET['cal'] )
            : (
                isset( $_GET['calendar_id'] )
                    ? absint( $_GET['calendar_id'] )
                    : 0
            );

        $search = isset( $_GET['s'] )
            ? sanitize_text_field( wp_unslash( $_GET['s'] ) )
            : '';

        $flag = isset( $_GET['flag'] )
            ? sanitize_key( wp_unslash( $_GET['flag'] ) )
            : '';
            
        $pin_context = self::reservation_pin_context(
            $group_filter
        );

        $new_only   = ! empty( $_GET['new'] );
        $paged      = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $orderby_req = sanitize_key( wp_unslash( $_GET['orderby'] ?? 'created_at' ) );
        $order_req   = strtoupper(
            sanitize_key( wp_unslash( $_GET['order'] ?? 'DESC' ) )
        );

        $sortable_map = [
            'date'     => 'created_at',
            'calendar' => 'calendar_id',
            'number'   => 'booking_number',
            'status'   => 'status',
            'customer' => 'customer_email',
        ];

        $orderby = $sortable_map[ $orderby_req ] ?? 'created_at';
        $order   = in_array( $order_req, [ 'ASC', 'DESC' ], true )
            ? $order_req
            : 'DESC';

        $per = 20;

        $args = [
            'state_filter'=> $state_filter,
            'calendar_id' => $cal,
            'search'      => $search,
            'limit'       => $per,
            'offset'      => ( $paged - 1 ) * $per,
            'orderby'     => $orderby,
            'order'       => $order,
            'pin_context' => $pin_context,
            'group_filter' => $group_filter,
        ];


        if ( $flag === 'starred' ) {
            $args['starred_only'] = 1;
        }

        if ( $new_only ) {
            $args['new_only'] = 1;
        }

        $rows  = GFCB_Reservation::query( $args );
        $total = GFCB_Reservation::count( $args );
        $pages = max( 1, (int) ceil( $total / $per ) );

        $calendars        = GFCB_DB::get_calendars();
        $selected_calendar = $cal
            ? GFCB_DB::get_calendar( $cal )
            : null;

        $tab_counts = self::reservation_tab_counts(
            $cal,
            $search
        );

        echo '<div class="wrap gfcb-admin-wrap gfcb-reservations-page"><div class="gfcb-panel">';
        echo '<div class="gfcb-panel-head"><div class="gfcb-panel-head-icon">📋</div><div class="gfcb-panel-head-text"><h2>رزروها</h2><p>همه‌ی رزروهای ثبت‌شده را مشاهده، فیلتر و مدیریت کنید.</p></div></div>';

        if ( ! empty( $_GET['gfcb_deleted'] ) ) {
            echo '<div class="notice notice-success inline"><p>رزرو و داده‌های وابسته به آن با موفقیت حذف شدند.</p></div>';
        }
        

        
        if ( ! empty( $_GET['gfcb_trashed'] ) ) {
            echo '<div class="notice notice-success inline">';
            echo '<p>سفارش به سطل زباله منتقل شد.</p>';
            echo '</div>';
        }

        if ( ! empty( $_GET['gfcb_trash_restored'] ) ) {
            echo '<div class="notice notice-success inline">';
            echo '<p>سفارش از سطل زباله بازیابی شد.</p>';
            echo '</div>';
        }

        if ( ! empty( $_GET['gfcb_permanently_deleted'] ) ) {
            echo '<div class="notice notice-success inline">';
            echo '<p>سفارش و تمام اطلاعات وابسته برای همیشه حذف شدند.</p>';
            echo '</div>';
        }

        if ( isset( $_GET['gfcb_bulk_action'] ) ) {
            $bulk_action = sanitize_key(
                wp_unslash( $_GET['gfcb_bulk_action'] )
            );

            $bulk_success = absint(
                $_GET['gfcb_bulk_ok'] ?? 0
            );

            $bulk_failed = absint(
                $_GET['gfcb_bulk_failed'] ?? 0
            );

        $bulk_labels = [
            'mark_viewed'        => 'علامت‌گذاری به‌عنوان مشاهده‌شده',
            'cancel'             => 'لغو سفارش‌ها',
            'trash'              => 'انتقال به سطل زباله',
            'restore_trash'      => 'بازیابی از سطل زباله',
            'delete_permanently' => 'حذف دائمی',
            'invalid'            => 'عملیات نامعتبر',
        ];

            $bulk_label = $bulk_labels[ $bulk_action ]
                ?? 'عملیات گروهی';

            $notice_class = $bulk_failed > 0
                ? 'notice-warning'
                : 'notice-success';

            $notice_text = sprintf(
                '%s: %s مورد موفق و %s مورد ناموفق.',
                $bulk_label,
                self::fa_num( (string) $bulk_success ),
                self::fa_num( (string) $bulk_failed )
            );

            echo '<div class="notice ' . esc_attr( $notice_class ) . ' inline"><p>';
            echo esc_html( $notice_text );
            echo '</p></div>';
        }

        echo '<div class="gfcb-res-ajax-region" aria-live="polite">';

        if ( $selected_calendar ) {
            echo '<div class="notice notice-info inline"><p>نمایش رزروهای تقویم: <strong>'
                . esc_html(
                    $selected_calendar->name
                    ?: ( '#' . $cal )
                )
                . '</strong> ';

            echo '<a class="gfcb-res-reset-filter" href="'
                . esc_url(
                    admin_url(
                        'admin.php?page=' . self::SLUG
                    )
                )
                . '">نمایش همه رزروها</a></p></div>';
        }

        self::render_dashboard();

        $group_tabs = self::reservation_group_labels();

        echo '<div class="gfcb-res-status-tabs">';

        foreach ( $group_tabs as $group_key => $group_label ) {
            $tab_args = [
                'page'  => self::SLUG,
                'group' => $group_key,
            ];

            if ( $cal ) {
                $tab_args['cal'] = $cal;
            }

            if ( $search !== '' ) {
                $tab_args['s'] = $search;
            }

            $tab_url = add_query_arg(
                $tab_args,
                admin_url( 'admin.php' )
            );

            $is_active = $group_filter === $group_key
                ? ' active'
                : '';

            $count_all = (int) (
                $tab_counts[ $group_key ]['total']
                ?? 0
            );

            $count_new = (int) (
                $tab_counts[ $group_key ]['new']
                ?? 0
            );

            $count_title = $count_new > 0
                ? self::fa_num( (string) $count_new )
                    . ' سفارش جدید'
                : '';

            echo '<a class="gfcb-res-status-tab'
                . esc_attr( $is_active )
                . '" href="'
                . esc_url( $tab_url )
                . '">';

            echo esc_html( $group_label );

            echo ' <span class="gfcb-tab-count'
                . ( $count_new > 0 ? ' has-new' : '' )
                . '" title="'
                . esc_attr( $count_title )
                . '">';

            echo esc_html(
                self::fa_num(
                    (string) $count_all
                )
            );

            echo '</span>';
            echo '</a>';
        }

        echo '</div>';

        $export_url = wp_nonce_url(
            add_query_arg(
            [
                'action' => 'gfcb_export_reservations',
                'group'  => $group_filter,
                's'      => $search,
                'cal'    => $cal,
            ],
                admin_url( 'admin-post.php' )
            ),
            'gfcb_export_reservations'
        );

        echo '<div class="gfcb-panel-card gfcb-res-toolbar">';

        echo '<div class="gfcb-bulkbar">';
        echo '<span class="gfcb-bulk-selected">۰ مورد انتخاب شده</span>';
        echo '<select name="bulk_do" form="gfcb-bulk-form">';
        echo '<option value="">عملیات گروهی</option>';

        /*
         * مشاهده‌گر می‌تواند وضعیت مشاهده‌شدن را مدیریت کند،
         * ولی اجازه تغییر وضعیت مالی یا عملیاتی ندارد.
         */
        echo '<option value="mark_viewed">علامت‌گذاری به‌عنوان مشاهده‌شده</option>';


        if ( $can_delete ) {
            if ( $group_filter === 'trash' ) {
                echo '<option value="restore_trash">بازیابی از سطل زباله</option>';
                echo '<option value="delete_permanently">حذف دائمی</option>';

            } else {
                echo '<option value="trash">انتقال به سطل زباله</option>';
            }
        }

        echo '</select>';
        echo '<button type="submit" class="button button-secondary gfcb-bulk-apply" form="gfcb-bulk-form">اعمال</button>';
        echo '</div>';

        echo '<form method="get" class="gfcb-res-filter">';
        echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';

        echo '<select name="cal"><option value="">همه تقویم‌ها</option>';
        foreach ( $calendars as $calendar ) {
            echo '<option value="' . esc_attr( (int) $calendar->id ) . '"' . selected( $cal, (int) $calendar->id, false ) . '>' . esc_html( $calendar->name ?: ( '#' . $calendar->id ) ) . '</option>';
        }
        echo '</select>';

        echo '<select name="group">';

        foreach (
            self::reservation_group_labels()
            as $group_key => $group_label
        ) {
            echo '<option value="'
                . esc_attr( $group_key )
                . '"'
                . selected(
                    $group_filter,
                    $group_key,
                    false
                )
                . '>'
                . esc_html( $group_label )
                . '</option>';
        }

        echo '</select>';

        echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="ایمیل، موبایل، شماره رزرو یا کد رهگیری">';
        submit_button( 'فیلتر', 'secondary', '', false );
        if ( $can_export ) {
            echo '<a class="gfcb-btn-primary" href="'
                . esc_url( $export_url )
                . '">خروجی CSV</a>';
        }
        echo '</form>';

        echo '</div>';

        echo '<form id="gfcb-bulk-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gfcb-bulk-form">';
        echo '<input type="hidden" name="action" value="gfcb_reservation_bulk_action">';
        echo '<input type="hidden" name="gfcb_bulk_nonce" value="' . esc_attr( wp_create_nonce( 'gfcb_reservation_bulk_action' ) ) . '">';

        $receipt_nonce = wp_create_nonce( 'gfcb_admin_receipt' );

        echo '<div class="gfcb-panel-card"><table class="gfcb-table gfcb-res-table"><thead><tr>';
        echo '<th class="gfcb-col-check"><input type="checkbox" class="gfcb-bulk-check-all"></th>';
        echo '<th>' . self::sort_link( 'number', 'سفارش', $orderby_req, $order ) . '</th>';
        echo '<th>کدها</th>';
        echo '<th>' . self::sort_link( 'calendar', 'تقویم', $orderby_req, $order ) . '</th>';
        echo '<th>' . self::sort_link( 'customer', 'مشتری', $orderby_req, $order ) . '</th>';
        echo '<th>مبلغ</th>';
        echo '<th>' . self::sort_link( 'status', 'وضعیت', $orderby_req, $order ) . '</th>';
        echo '<th>' . self::sort_link( 'date', 'تاریخ', $orderby_req, $order ) . '</th>';
        echo '</tr></thead><tbody>';

        if ( empty( $rows ) ) {
            echo '<tr><td colspan="8">رزروی یافت نشد.</td></tr>';
        } else {
            foreach ( $rows as $r ) {
                $cd    = is_array( $r->customer_data ) ? $r->customer_data : [];
                $name  = trim( ( $cd['first_name'] ?? '' ) . ' ' . ( $cd['last_name'] ?? '' ) );
                $cal_o = GFCB_DB::get_calendar( (int) $r->calendar_id );
                $view  = add_query_arg( [ 'page' => self::SLUG, 'view' => $r->id ], admin_url( 'admin.php' ) );

                $is_new = empty( $r->admin_viewed_at );

                $request_view = class_exists(
                    'GFCB_Order_Requests'
                )
                    ? GFCB_Order_Requests::view_for_reservation(
                        (int) $r->id
                    )
                    : [];

                $has_request = ! empty(
                    $request_view
                );

                $row_classes = [];
                if ( $is_new ) {
                    $row_classes[] = 'gfcb-res-new';
                }
                if ( $has_request ) {
                    $row_classes[] = 'gfcb-res-has-request';
                }

                $pinned_contexts = self::reservation_pin_contexts(
                    $r
                );

                $is_pinned = in_array(
                    $pin_context,
                    $pinned_contexts,
                    true
                );

                $is_starred = (
                    (int) ( $r->is_starred ?? 0 ) === 1
                );

                $nonce_fld = wp_create_nonce(
                    'gfcb_reservation_action'
                );

                echo '<tr class="'
                    . esc_attr( implode( ' ', $row_classes ) )
                    . '" data-reservation-id="'
                    . esc_attr( (int) $r->id )
                    . '">';
                echo '<td class="gfcb-col-check"><input type="checkbox" class="gfcb-bulk-check" name="ids[]" value="' . (int) $r->id . '"></td>';
                echo '<td class="gfcb-res-primary-cell">';

                echo '<div class="gfcb-res-id-head">';

                echo '<a class="gfcb-res-id-link" href="'
                    . esc_url( $view )
                    . '">#'
                    . esc_html( (string) (int) $r->id )
                    . '</a>';

                if ( $is_new ) {
                    echo '<span class="gfcb-new-dot" title="سفارش جدید"></span>';
                }

                echo '<div class="gfcb-res-icon-actions">';

                echo '<button type="button"'
                    . ' class="gfcb-res-icon-action gfcb-print-receipt-btn"'
                    . ' data-reservation-id="'
                    . esc_attr( (int) $r->id )
                    . '" data-nonce="'
                    . esc_attr( $receipt_nonce )
                    . '" title="نمایش و چاپ رسید"'
                    . ' aria-label="نمایش و چاپ رسید">'
                    . '▤'
                    . '</button>';

                if ( $can_approve ) {
                    echo '<button type="button"'
                        . ' class="gfcb-res-icon-action gfcb-res-ajax-flag'
                        . ( $is_pinned ? ' active' : '' )
                        . '" data-rid="'
                        . (int) $r->id
                        . '" data-flag="pin" data-context="'
                        . esc_attr( $pin_context )
                        . '" data-nonce="'
                        . esc_attr( $nonce_fld )
                        . '" title="'
                        . esc_attr(
                            $is_pinned
                                ? 'برداشتن سنجاق از این تب'
                                : 'سنجاق‌کردن در این تب'
                        )
                        . '" aria-label="'
                        . esc_attr(
                            $is_pinned
                                ? 'برداشتن سنجاق از این تب'
                                : 'سنجاق‌کردن در این تب'
                        )
                        . '">'
                        . '📌'
                        . '</button>';

                    echo '<button type="button"'
                        . ' class="gfcb-res-icon-action gfcb-res-ajax-flag'
                        . ( $is_starred ? ' active' : '' )
                        . '" data-rid="'
                        . (int) $r->id
                        . '" data-flag="star" data-nonce="'
                        . esc_attr( $nonce_fld )
                        . '" title="'
                        . esc_attr(
                            $is_starred
                                ? 'برداشتن ستاره'
                                : 'ستاره‌دارکردن'
                        )
                        . '" aria-label="'
                        . esc_attr(
                            $is_starred
                                ? 'برداشتن ستاره'
                                : 'ستاره‌دارکردن'
                        )
                        . '">'
                        . ( $is_starred ? '★' : '☆' )
                        . '</button>';
                }

                echo '</div>';
                echo '</div>';

                echo '<div class="gfcb-res-row-actions">';

                echo '<a href="'
                    . esc_url( $view )
                    . '">جزئیات</a>';

                self::render_reservation_lifecycle_actions(
                    $r,
                    $can_delete
                );

                echo '</div>';
                echo '</td>';
                $booking_number = trim(
                    (string) ( $r->booking_number ?? '' )
                );

                $tracking_code = trim(
                    (string) ( $r->tracking_code ?? '' )
                );

                echo '<td class="gfcb-res-codes-cell">';

                if ( $booking_number !== '' ) {
                    echo '<div class="gfcb-res-code-line">';
                    echo '<code dir="ltr">'
                        . esc_html( $booking_number )
                        . '</code>';
                    echo '<button type="button" class="gfcb-res-copy-code" data-copy="'
                        . esc_attr( $booking_number )
                        . '" title="کپی شماره رزرو">⧉</button>';
                    echo '</div>';
                }

                if ( $tracking_code !== '' ) {
                    echo '<div class="gfcb-res-code-line">';
                    echo '<code dir="ltr">'
                        . esc_html( $tracking_code )
                        . '</code>';
                    echo '<button type="button" class="gfcb-res-copy-code" data-copy="'
                        . esc_attr( $tracking_code )
                        . '" title="کپی کد پیگیری">⧉</button>';
                    echo '</div>';
                }

                if (
                    $booking_number === ''
                    && $tracking_code === ''
                ) {
                    echo '—';
                }

                echo '</td>';
                $cal_type_label = $cal_o ? self::admin_calendar_type_label( (string) ( $cal_o->type ?? '' ) ) : 'نامشخص';
                echo '<td><strong>' . esc_html( $cal_o->name ?? ('#' . $r->calendar_id) ) . '</strong><br><small style="color:#64748b;">' . esc_html( $cal_type_label ) . '</small></td>';
                 $customer_main = $name ?: '—';

                echo '<td>';
                echo '<strong>' . esc_html( $customer_main ) . '</strong>';

                if ( ! empty( $r->customer_email ) ) {
                    echo '<br><small dir="ltr" style="color:#64748b;">'
                        . esc_html( (string) $r->customer_email )
                        . '</small>';
                }

                if ( ! empty( $r->customer_mobile ) ) {
                    echo '<br><small dir="ltr" style="color:#64748b;">'
                        . esc_html( (string) $r->customer_mobile )
                        . '</small>';
                }

                echo '</td>';
                echo '<td><strong>' . esc_html( number_format( (float) $r->amount ) ) . '</strong> <small>' . esc_html( $r->currency === 'IRR' ? 'ریال' : 'تومان' ) . '</small></td>';
                echo '<td>';

                echo self::order_status_badge(
                    $r
                );



                echo ' '
                    . self::reservation_request_badge(
                        $r
                    );

                echo '</td>';
                echo '<td>' . self::admin_time_then_date_label( (string) $r->created_at ) . '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody></table></div>';
        echo '</form>';

        if ( $pages > 1 ) {
            echo '<div class="tablenav"><div class="tablenav-pages">';
            for ( $i = 1; $i <= $pages; $i++ ) {
                $url = add_query_arg(
                    [
                        'page'  => self::SLUG,
                        'paged' => $i,
                        'group' => $group_filter,
                        's'     => $search,
                        'cal'   => $cal,
                    ],
                    admin_url( 'admin.php' )
                );
                $cls = $i === $paged ? ' style="font-weight:bold;"' : '';
                echo '<a class="button button-small"' . $cls . ' href="' . esc_url( $url ) . '">' . $i . '</a> ';
            }
            echo '</div></div>';
        }

        echo '</div>';

        echo '<script>
        (function(){
            "use strict";

            var regionSelector = ".gfcb-res-ajax-region";
            var searchTimer = null;
            var activeRequest = null;
            var pendingHighlightId = "";

            function currentRegion(){
                return document.querySelector(regionSelector);
            }

            function setLoading(loading){
                var region = currentRegion();

                if (!region) {
                    return;
                }

                region.classList.toggle(
                    "is-loading",
                    !!loading
                );

                region.setAttribute(
                    "aria-busy",
                    loading ? "true" : "false"
                );
            }

            function replaceRegion(html, finalUrl, historyMode){
                var parser = new DOMParser();
                var nextDocument = parser.parseFromString(
                    html,
                    "text/html"
                );

                var nextRegion = nextDocument.querySelector(
                    regionSelector
                );

                var oldRegion = currentRegion();

                if (!nextRegion || !oldRegion) {
                    throw new Error(
                        "بخش سفارش‌ها در پاسخ سرور یافت نشد."
                    );
                }

                oldRegion.replaceWith(
                    nextRegion
                );

                if (pendingHighlightId) {
                    var updatedRow = nextRegion.querySelector(
                        "[data-reservation-id=\""
                        + String(pendingHighlightId).replace(/[^0-9]/g, "")
                        + "\"]"
                    );

                    if (updatedRow) {
                        updatedRow.classList.add(
                            "is-ajax-updated"
                        );

                        window.setTimeout(function(){
                            updatedRow.classList.remove(
                                "is-ajax-updated"
                            );
                        }, 1600);
                    }

                    pendingHighlightId = "";
                }

                if (
                    historyMode === "push"
                    && finalUrl
                ) {
                    window.history.pushState(
                        {
                            gfcbReservations: true
                        },
                        "",
                        finalUrl
                    );
                }

                if (
                    historyMode === "replace"
                    && finalUrl
                ) {
                    window.history.replaceState(
                        {
                            gfcbReservations: true
                        },
                        "",
                        finalUrl
                    );
                }

                setLoading(false);

                document.dispatchEvent(
                    new CustomEvent(
                        "gfcbReservationsUpdated"
                    )
                );
            }

            function loadUrl(
                url,
                historyMode,
                options
            ){
                var region = currentRegion();

                if (!region || !url) {
                    window.location.href = url;
                    return;
                }

                if (
                    activeRequest
                    && typeof activeRequest.abort === "function"
                ) {
                    activeRequest.abort();
                }

                activeRequest = new AbortController();

                setLoading(true);

                var requestOptions = Object.assign(
                    {
                        method: "GET",
                        credentials: "same-origin",
                        headers: {
                            "X-Requested-With": "XMLHttpRequest"
                        },
                        signal: activeRequest.signal
                    },
                    options || {}
                );

                fetch(
                    url,
                    requestOptions
                )
                .then(function(response){
                    if (!response.ok) {
                        throw new Error(
                            "پاسخ سرور معتبر نبود."
                        );
                    }

                    return response.text()
                        .then(function(html){
                            return {
                                html: html,
                                url: response.url || url
                            };
                        });
                })
                .then(function(result){
                    activeRequest = null;

                    replaceRegion(
                        result.html,
                        result.url,
                        historyMode
                    );
                })
                .catch(function(error){
                    activeRequest = null;
                    setLoading(false);

                    if (
                        error
                        && error.name === "AbortError"
                    ) {
                        return;
                    }

                    /*
                     * fallback: اگر AJAX ناموفق بود، لینک عادی همچنان کار کند.
                     */
                    if (
                        requestOptions.method === "GET"
                    ) {
                        window.location.href = url;
                    } else {
                        window.alert(
                            error && error.message
                                ? error.message
                                : "انجام عملیات ناموفق بود."
                        );
                    }
                });
            }

            function formUrl(form){
                var data = new FormData(form);
                var params = new URLSearchParams();

                data.forEach(function(value, key){
                    if (
                        value !== ""
                        && value !== null
                    ) {
                        params.append(
                            key,
                            value
                        );
                    }
                });

                var action = form.getAttribute("action")
                    || window.location.pathname;

                return action
                    + "?"
                    + params.toString();
            }

            /*
             * تب‌ها، مرتب‌سازی و صفحه‌بندی.
             */
            document.addEventListener("click", function(event){
                var link = event.target.closest(
                    ".gfcb-res-status-tab,"
                    + ".gfcb-res-table thead a,"
                    + ".gfcb-res-ajax-region .tablenav-pages a,"
                    + ".gfcb-res-reset-filter"
                );

                if (!link) {
                    return;
                }

                var url = link.getAttribute("href") || "";

                if (!url) {
                    return;
                }

                event.preventDefault();

                loadUrl(
                    url,
                    "push"
                );
            });

            /*
             * فیلترها.
             */
            document.addEventListener("submit", function(event){
                var form = event.target.closest(
                    ".gfcb-res-filter"
                );

                if (!form) {
                    return;
                }

                event.preventDefault();

                if (searchTimer) {
                    window.clearTimeout(
                        searchTimer
                    );

                    searchTimer = null;
                }

                loadUrl(
                    formUrl(form),
                    "push"
                );
            });

            /*
             * تغییر selectها بلافاصله فیلتر را اجرا می‌کند.
             */
            document.addEventListener("change", function(event){
                var field = event.target.closest(
                    ".gfcb-res-filter select"
                );

                if (!field) {
                    return;
                }

                var form = field.closest(
                    ".gfcb-res-filter"
                );

                if (!form) {
                    return;
                }

                loadUrl(
                    formUrl(form),
                    "push"
                );
            });

            /*
             * جست‌وجو با debounce.
             */
            document.addEventListener("input", function(event){
                var input = event.target.closest(
                    ".gfcb-res-filter input[type=search]"
                );

                if (!input) {
                    return;
                }

                var form = input.closest(
                    ".gfcb-res-filter"
                );

                if (!form) {
                    return;
                }

                if (searchTimer) {
                    window.clearTimeout(
                        searchTimer
                    );
                }

                searchTimer = window.setTimeout(
                    function(){
                        loadUrl(
                            formUrl(form),
                            "push"
                        );
                    },
                    500
                );
            });

            /*
             * عملیات آرشیو، سطل، بازیابی و حذف دائمی.
             */
            document.addEventListener("click", function(event){
                var action = event.target.closest(
                    ".gfcb-res-row-action[data-confirm]"
                );

                if (!action) {
                    return;
                }

                var message = action.getAttribute(
                    "data-confirm"
                ) || "";

                if (
                    message
                    && !window.confirm(message)
                ) {
                    event.preventDefault();
                    return;
                }

                var url = action.getAttribute("href") || "";

                if (!url) {
                    return;
                }

                event.preventDefault();

                loadUrl(
                    url,
                    "replace"
                );
            });

            /*
             * عملیات گروهی به‌صورت AJAX.
             */
            document.addEventListener("submit", function(event){
                var form = event.target.closest(
                    "#gfcb-bulk-form"
                );

                if (!form) {
                    return;
                }

                event.preventDefault();

                var selected = form.querySelectorAll(
                    ".gfcb-bulk-check:checked"
                );

                if (!selected.length) {
                    window.alert(
                        "حداقل یک سفارش را انتخاب کنید."
                    );
                    return;
                }

                var actionField = document.querySelector(
                    "[name=bulk_do][form=gfcb-bulk-form]"
                );

                if (
                    !actionField
                    || !actionField.value
                ) {
                    window.alert(
                        "یک عملیات گروهی انتخاب کنید."
                    );
                    return;
                }

                if (
                    actionField.value === "delete_permanently"
                    && !window.confirm(
                        "سفارش‌های انتخاب‌شده برای همیشه حذف شوند؟ این عملیات قابل بازگشت نیست."
                    )
                ) {
                    return;
                }

                var data = new FormData(form);

                /*
                 * select بیرون فرم است ولی با form attribute متصل است.
                 * برای سازگاری مرورگرها مقدار آن صریحاً اضافه می‌شود.
                 */
                data.set(
                    "bulk_do",
                    actionField.value
                );

                loadUrl(
                    form.getAttribute("action"),
                    "replace",
                    {
                        method: "POST",
                        body: data,
                        headers: {
                            "X-Requested-With": "XMLHttpRequest"
                        }
                    }
                );
            });

            /*
             * دکمه Back/Forward مرورگر.
             */
             window.addEventListener("popstate", function(){
                 loadUrl(
                     window.location.href,
                     "none"
                 );
             });

             window.GFCBReservationsAjax = {
                 refresh: function(reservationId){
                     pendingHighlightId = String(
                         reservationId || ""
                     ).replace(
                         /[^0-9]/g,
                         ""
                     );

                     loadUrl(
                         window.location.href,
                         "none"
                     );
                 }
             };
             })();


        /*
         * کپی شماره رزرو یا کد پیگیری.
         */
        document.addEventListener("click", function(e){
            var copyButton = e.target.closest(".gfcb-res-copy-code");

            if (!copyButton) {
                return;
            }

            e.preventDefault();

            var value = copyButton.getAttribute("data-copy") || "";

            if (!value) {
                return;
            }

            function copied(){
                var oldText = copyButton.textContent;

                copyButton.textContent = "✓";

                window.setTimeout(function(){
                    copyButton.textContent = oldText;
                }, 1200);
            }

            if (
                navigator.clipboard
                && navigator.clipboard.writeText
            ) {
                navigator.clipboard.writeText(value)
                    .then(copied)
                    .catch(function(){
                        window.prompt("کپی کنید:", value);
                    });
            } else {
                window.prompt("کپی کنید:", value);
            }
        });

        /*
         * سنجاق و ستاره.
         */
        document.addEventListener("click", function(e){
            var flagBtn = e.target.closest(".gfcb-res-ajax-flag");

            if (!flagBtn) {
                return;
            }

            e.preventDefault();

            var reservationId = flagBtn.getAttribute(
                "data-rid"
            ) || "";

            var body = new URLSearchParams();

            body.append("action", "gfcb_toggle_res_flag");
            body.append("rid", reservationId);
            body.append("flag", flagBtn.getAttribute("data-flag") || "");
            body.append("context", flagBtn.getAttribute("data-context") || "all");
            body.append("nonce", flagBtn.getAttribute("data-nonce") || "");

            flagBtn.disabled = true;

            fetch(ajaxurl, {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: body.toString()
            })
            .then(function(response){
                return response.json();
            })
            .then(function(response){
                flagBtn.disabled = false;

                if (
                    !response
                    || !response.success
                    || !response.data
                ) {
                    return;
                }

                flagBtn.classList.toggle(
                    "active",
                    !!response.data.active
                );

                if (response.data.label) {
                    flagBtn.textContent = response.data.label;

                    if (response.data.flag === "pin") {
                        flagBtn.setAttribute(
                            "title",
                            response.data.active
                                ? "برداشتن سنجاق از این تب"
                                : "سنجاق‌کردن در این تب"
                        );
                    }

                    if (response.data.flag === "star") {
                        flagBtn.setAttribute(
                            "title",
                            response.data.active
                                ? "برداشتن ستاره"
                                : "ستاره‌دارکردن"
                        );
                    }
                }

                if (
                    window.GFCBReservationsAjax
                    && typeof window.GFCBReservationsAjax.refresh === "function"
                ) {
                    window.GFCBReservationsAjax.refresh(
                        reservationId
                    );
                }
            })
            .catch(function(){
                flagBtn.disabled = false;
            });
        });


        </script>';

        echo '<script>
        document.addEventListener("click", function(e){
            var btn = e.target.closest(".gfcb-print-receipt-btn");

            if (!btn) {
                return;
            }

            e.preventDefault();

            var reservationId = btn.getAttribute("data-reservation-id") || "";
            var nonce = btn.getAttribute("data-nonce") || "";

            if (!reservationId || !nonce) {
                window.alert("اطلاعات لازم برای دریافت رسید کامل نیست.");
                return;
            }

            var printWindow = window.open(
                "",
                "_blank",
                "width=820,height=1000"
            );

            if (!printWindow) {
                window.alert("مرورگر پنجره چاپ را مسدود کرده است.");
                return;
            }

            printWindow.document.open();
            printWindow.document.write(
                "<!doctype html>" +
                "<html lang=\"fa\" dir=\"rtl\">" +
                "<head>" +
                "<meta charset=\"utf-8\">" +
                "<title>در حال دریافت رسید</title>" +
                "</head>" +
                "<body style=\"font-family:tahoma,Arial,sans-serif;direction:rtl;padding:32px;text-align:center;\">" +
                "در حال دریافت اطلاعات رسید..." +
                "</body>" +
                "</html>"
            );
            printWindow.document.close();

            btn.disabled = true;
            btn.classList.add("is-loading");

            var body = new URLSearchParams();
            body.append("action", "gfcb_get_reservation_receipt");
            body.append("reservation_id", reservationId);
            body.append("nonce", nonce);

            fetch(ajaxurl, {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: body.toString()
            })
            .then(function(response){
                return response.json();
            })
            .then(function(response){
                btn.disabled = false;
                btn.classList.remove("is-loading");

                if (
                    !response ||
                    !response.success ||
                    !response.data ||
                    !response.data.html
                ) {
                    var message = (
                        response &&
                        response.data &&
                        response.data.message
                    ) ? response.data.message : "دریافت رسید ناموفق بود.";

                    throw new Error(message);
                }

                var receiptHtml = response.data.html;
                var qrScript = "' . esc_js( GFCB_URL . 'assets/js/qrcode.min.js' ) . '";

                var documentHtml = `<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<title>رسید رزرو</title>
<style>
body {
    font-family: tahoma, Arial, sans-serif;
    direction: rtl;
    margin: 0;
    padding: 28px;
    color: #172033;
    background: #fff;
}

.gfcb-print-receipt {
    max-width: 760px;
    margin: auto;
}

.gfcb-pr-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    border-bottom: 2px solid #e5e7eb;
    padding-bottom: 14px;
    margin-bottom: 16px;
}

.gfcb-pr-head h2 {
    margin: 0 0 6px;
    font-size: 22px;
}

.gfcb-pr-head p {
    margin: 0;
    color: #64748b;
    font-size: 13px;
}

.gfcb-pr-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 8px;
    margin: 14px 0;
}

.gfcb-pr-grid div {
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 10px 12px;
    background: #f8fafc;
}

.gfcb-pr-grid span {
    display: block;
    color: #64748b;
    font-size: 12px;
    margin-bottom: 4px;
}

.gfcb-pr-grid b {
    font-size: 14px;
}

.gfcb-pr-alert {
    border: 1px solid #fecaca;
    background: #fff1f2;
    color: #991b1b;
    border-radius: 12px;
    padding: 12px 14px;
    margin: 12px 0;
}

.gfcb-pr-alert b {
    display: block;
    margin-bottom: 4px;
}

.gfcb-pr-alert p {
    margin: 6px 0 0;
}

.gfcb-pr-note {
    border: 1px solid #e5e7eb;
    background: #fffbeb;
    border-radius: 12px;
    padding: 12px 14px;
    line-height: 1.9;
}

h3 {
    font-size: 15px;
    margin: 18px 0 8px;
}

.gfcb-pr-section {
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 12px;
    margin-bottom: 12px;
}

.gfcb-adm-empty-box {
    color: #64748b;
}

.gfcb-adm-unit-grid,
.gfcb-adm-unit-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.gfcb-adm-unit-chip {
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 8px 10px;
    background: #fff;
}

.gfcb-adm-unit-chip span {
    display: block;
    margin-top: 4px;
    color: #64748b;
    font-size: 12px;
}

.gfcb-adm-customer-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}

.gfcb-adm-customer-field {
    border-bottom: 1px dashed #e5e7eb;
    padding: 7px 0;
}

.gfcb-adm-customer-field span {
    display: block;
    color: #64748b;
    font-size: 12px;
    margin-bottom: 4px;
}

.gfcb-adm-kv {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    border-bottom: 1px dashed #e5e7eb;
    padding: 7px 0;
}

.gfcb-adm-kv:last-child {
    border-bottom: 0;
}

.gfcb-pr-qr {
    text-align: center;
    margin-top: 18px;
}

.gfcb-pr-qr-box {
    display: inline-flex;
    padding: 10px;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
}

.gfcb-pr-qr span {
    display: block;
    margin-top: 6px;
    color: #64748b;
    font-size: 12px;
}

@media print {
    body {
        padding: 0;
    }
}

@media (max-width: 600px) {
    .gfcb-pr-grid,
    .gfcb-adm-customer-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>
<body>
${receiptHtml}
</body>
</html>`;

                printWindow.document.open();
                printWindow.document.write(documentHtml);
                printWindow.document.close();

                function printReceipt(){
                    window.setTimeout(function(){
                        printWindow.focus();
                        printWindow.print();
                    }, 350);
                }

                var qrWrap = printWindow.document.querySelector(
                    ".gfcb-pr-qr"
                );

                if (!qrWrap) {
                    printReceipt();
                    return;
                }

                var qrText = qrWrap.getAttribute("data-qr") || "";
                var qrBox = qrWrap.querySelector(".gfcb-pr-qr-box");

                if (!qrText || !qrBox) {
                    printReceipt();
                    return;
                }

                var script = printWindow.document.createElement("script");
                script.src = qrScript;

                    function qrFallback(){
                        if (!qrBox) {
                            return;
                        }

                        qrBox.innerHTML = "";

                        var fallback = printWindow.document.createElement("div");
                        fallback.style.direction = "ltr";
                        fallback.style.fontSize = "11px";
                        fallback.style.wordBreak = "break-all";
                        fallback.style.maxWidth = "220px";
                        fallback.textContent = qrText;

                        qrBox.appendChild(fallback);
                    }

                    function waitForQr(attempt){
                        attempt = attempt || 0;

                        var rendered = qrBox.querySelector("canvas, img");

                        if (rendered) {
                            window.setTimeout(printReceipt, 180);
                            return;
                        }

                        if (attempt >= 20) {
                            qrFallback();
                            printReceipt();
                            return;
                        }

                        window.setTimeout(function(){
                            waitForQr(attempt + 1);
                        }, 80);
                    }

                    script.onload = function(){
                        try {
                            if (!printWindow.QRCode) {
                                qrFallback();
                                printReceipt();
                                return;
                            }

                            new printWindow.QRCode(qrBox, {
                                text: qrText,
                                width: 128,
                                height: 128,
                                correctLevel: printWindow.QRCode.CorrectLevel
                                    ? printWindow.QRCode.CorrectLevel.M
                                    : undefined
                            });

                            waitForQr(0);

                        } catch (error) {
                            qrFallback();
                            printReceipt();
                        }
                    };

                    script.onerror = function(){
                        qrFallback();
                        printReceipt();
                    };

                printWindow.document.body.appendChild(script);
            })
            .catch(function(error){
                btn.disabled = false;
                btn.classList.remove("is-loading");

                var message = error && error.message
                    ? error.message
                    : "دریافت رسید ناموفق بود.";

                if (printWindow && !printWindow.closed) {
                    printWindow.document.open();
                    printWindow.document.write(
                        "<!doctype html>" +
                        "<html lang=\"fa\" dir=\"rtl\">" +
                        "<head>" +
                        "<meta charset=\"utf-8\">" +
                        "<title>خطا</title>" +
                        "</head>" +
                        "<body style=\"font-family:tahoma,Arial,sans-serif;direction:rtl;padding:32px;text-align:center;color:#991b1b;\">" +
                        "<p></p>" +
                        "</body>" +
                        "</html>"
                    );
                    printWindow.document.close();

                    var paragraph = printWindow.document.querySelector("p");

                    if (paragraph) {
                        paragraph.textContent = message;
                    }
                }
            });
        });
        </script>';

        echo '<script>
        document.addEventListener("change", function(e){
            if (e.target.classList.contains("gfcb-bulk-check-all")) {
                document.querySelectorAll(".gfcb-bulk-check").forEach(function(ch){
                    ch.checked = e.target.checked;
                });
            }

            if (
                e.target.classList.contains("gfcb-bulk-check") ||
                e.target.classList.contains("gfcb-bulk-check-all")
            ) {
                var n = document.querySelectorAll(".gfcb-bulk-check:checked").length;
                var el = document.querySelector(".gfcb-bulk-selected");
                if (el) {
                    el.textContent = n + " مورد انتخاب شده";
                }

                var all = document.querySelector(".gfcb-bulk-check-all");
                if (all) {
                    var boxes = document.querySelectorAll(".gfcb-bulk-check");
                    var checked = document.querySelectorAll(".gfcb-bulk-check:checked");
                    all.checked = boxes.length > 0 && checked.length === boxes.length;
                    all.indeterminate = checked.length > 0 && checked.length < boxes.length;
                }
            }
        });
        </script>';

        echo '</div></div>';
    }

private static function admin_date_label( string $gdate ): string {
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $gdate ) ) {
        return $gdate;
    }

    [ $gy, $gm, $gd ] = array_map( 'intval', explode( '-', $gdate ) );
    [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali( $gy, $gm, $gd );

    return self::en_to_fa_digits( sprintf( '%04d/%02d/%02d', $jy, $jm, $jd ) );
}

private static function admin_datetime_label( string $mysql ): string {
    if ( $mysql === '' ) {
        return '—';
    }

    $ts = strtotime( $mysql );
    if ( ! $ts ) {
        return $mysql;
    }

    [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali(
        (int) date( 'Y', $ts ),
        (int) date( 'm', $ts ),
        (int) date( 'd', $ts )
    );

    return self::en_to_fa_digits( sprintf( '%04d/%02d/%02d %s', $jy, $jm, $jd, date( 'H:i', $ts ) ) );
}

/** مثل admin_datetime_label ولی ساعت قبل از تاریخ (برای ستون تاریخ لیست سفارش‌ها). */
private static function admin_time_then_date_label( string $mysql ): string {
    if ( $mysql === '' ) {
        return '—';
    }

    $ts = strtotime( $mysql );
    if ( ! $ts ) {
        return $mysql;
    }

    [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali(
        (int) date( 'Y', $ts ),
        (int) date( 'm', $ts ),
        (int) date( 'd', $ts )
    );

    // خط اول: ساعت، خط دوم: تاریخ شمسی.
    return '<span class="gfcb-res-time">' . self::en_to_fa_digits( date( 'H:i', $ts ) ) . '</span>'
         . '<br><span class="gfcb-res-date">' . self::en_to_fa_digits( sprintf( '%04d/%02d/%02d', $jy, $jm, $jd ) ) . '</span>';
}

private static function admin_calendar_type_label( string $type ): string {
    $map = [
        'daily'   => 'روزانه',
        'hourly'  => 'ساعتی',
        'weekly'  => 'هفتگی',
        'monthly' => 'ماهانه',
    ];

    return $map[ $type ] ?? ( $type ?: 'نامشخص' );
}

private static function admin_slot_label( string $slot ): string {
    if ( preg_match( '/^\d{2}:\d{2}:\d{2}$/', $slot ) ) {
        return substr( $slot, 0, 5 );
    }

    return $slot;
}

private static function admin_render_reservation_units( object $r, ?object $cal ): string {
    $items = is_array( $r->items ) ? $r->items : [];

    if ( empty( $items ) ) {
        return '<div class="gfcb-adm-empty-box">واحدی برای این رزرو ثبت نشده است.</div>';
    }

    $type = $cal && ! empty( $cal->type ) ? (string) $cal->type : '';

    $chips = [];

    if ( ! empty( $items['dates'] ) && is_array( $items['dates'] ) ) {
        foreach ( $items['dates'] as $g ) {
            $chips[] = [
                'main' => self::admin_date_label( (string) $g ),
                'sub'  => 'روز',
            ];
        }
    } elseif ( ! empty( $items['slots'] ) && is_array( $items['slots'] ) ) {
        foreach ( $items['slots'] as $slot ) {
            $g = is_array( $slot ) ? ( $slot['gdate'] ?? '' ) : '';
            $s = is_array( $slot ) ? ( $slot['slot'] ?? '' ) : '';
            $chips[] = [
                'main' => self::admin_slot_label( (string) $s ),
                'sub'  => self::admin_date_label( (string) $g ),
            ];
        }
    } elseif ( ! empty( $items['anchors'] ) && is_array( $items['anchors'] ) ) {
        foreach ( $items['anchors'] as $a ) {
            $chips[] = [
                'main' => self::admin_date_label( (string) $a ),
                'sub'  => $type === 'monthly' ? 'ماه' : 'هفته',
            ];
        }
    }

    if ( empty( $chips ) ) {
        return '<div class="gfcb-adm-empty-box">واحدی برای این رزرو ثبت نشده است.</div>';
    }

    ob_start();
    ?>
    <div class="gfcb-adm-unit-grid">
        <?php foreach ( $chips as $c ) : ?>
            <div class="gfcb-adm-unit-chip">
                <b><?php echo esc_html( $c['main'] ); ?></b>
                <span><?php echo esc_html( $c['sub'] ); ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}

/** نسخه‌ی متنی واحدهای رزرو (برای خروجی CSV) — همان منطق chip ولی بدون HTML. */
private static function admin_render_reservation_units_text( object $r, ?object $cal ): string {
    $items = is_array( $r->items ) ? $r->items : [];
    if ( empty( $items ) ) { return ''; }

    $type  = $cal && ! empty( $cal->type ) ? (string) $cal->type : '';
    $parts = [];

    if ( ! empty( $items['dates'] ) && is_array( $items['dates'] ) ) {
        foreach ( $items['dates'] as $g ) {
            $parts[] = self::admin_date_label( (string) $g );
        }
    } elseif ( ! empty( $items['slots'] ) && is_array( $items['slots'] ) ) {
        foreach ( $items['slots'] as $slot ) {
            $g = is_array( $slot ) ? ( $slot['gdate'] ?? '' ) : '';
            $s = is_array( $slot ) ? ( $slot['slot'] ?? '' ) : '';
            $parts[] = self::admin_date_label( (string) $g ) . ' ' . self::admin_slot_label( (string) $s );
        }
    } elseif ( ! empty( $items['anchors'] ) && is_array( $items['anchors'] ) ) {
        $unit = $type === 'monthly' ? 'ماه' : 'هفته';
        foreach ( $items['anchors'] as $a ) {
            $parts[] = self::admin_date_label( (string) $a ) . ' (' . $unit . ')';
        }
    }

    return implode( ' | ', $parts );
}

private static function admin_render_customer_fields( object $r ): string {
    $cd = is_array( $r->customer_data ) ? $r->customer_data : [];

    if ( empty( $cd ) ) {
        return '<div class="gfcb-adm-empty-box">اطلاعاتی از مشتری ثبت نشده است.</div>';
    }

    $labels = [];
    if ( class_exists( 'GFCB_Custom_Fields' ) ) {
        foreach ( GFCB_Custom_Fields::get_for_calendar( (int) $r->calendar_id ) as $ff ) {
            if ( ! empty( $ff['key'] ) ) {
                $labels[ $ff['key'] ] = $ff['label'] ?? $ff['key'];
            }
        }
    }

    ob_start();
    ?>
    <div class="gfcb-adm-customer-grid">
        <?php foreach ( $cd as $k => $v ) : ?>
            <?php
            if ( strpos( (string) $k, '_' ) === 0 ) { continue; }
            $lbl = $labels[ $k ] ?? $k;

            if ( is_array( $v ) ) {
                $val = implode( '، ', array_filter( array_map( 'strval', $v ) ) );
            } else {
                $val = (string) $v;
            }

            if ( $val === '' ) { continue; }
            ?>
            <div class="gfcb-adm-customer-field">
                <span><?php echo esc_html( $lbl ); ?></span>
                <b><?php echo esc_html( $val ); ?></b>
            </div>
        <?php endforeach; ?>
    </div>
    <?php

    if ( ! empty( $cd['_field_prices'] ) && is_array( $cd['_field_prices'] ) ) {
        echo '<div class="gfcb-adm-subtitle">گزینه‌های دارای هزینه</div>';
        echo '<div class="gfcb-adm-unit-grid">';
        foreach ( $cd['_field_prices'] as $fp ) {
            echo '<div class="gfcb-adm-unit-chip">';
            echo '<b>' . esc_html( $fp['label'] ?? '' ) . '</b>';
            echo '<span>' . esc_html( number_format( (float) ( $fp['price'] ?? 0 ) ) ) . ' تومان</span>';
            echo '</div>';
        }
        echo '</div>';
    }

    return ob_get_clean();
}



    public static function ajax_toggle_res_flag(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        check_ajax_referer(
            'gfcb_reservation_action',
            'nonce'
        );

        $reservation_id = absint(
            $_POST['rid'] ?? 0
        );

        $flag = sanitize_key(
            wp_unslash( $_POST['flag'] ?? '' )
        );

        if (
            $reservation_id <= 0
            || ! in_array(
                $flag,
                [
                    'pin',
                    'star',
                ],
                true
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'درخواست نامعتبر است.',
                ],
                400
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            wp_send_json_error(
                [
                    'message' => 'رزرو موردنظر یافت نشد.',
                ],
                404
            );
        }

        if ( $flag === 'pin' ) {
            $context = sanitize_key(
                wp_unslash(
                    $_POST['context'] ?? 'all'
                )
            );

            if ( $context === '' ) {
                $context = 'all';
            }

            $contexts = self::reservation_pin_contexts(
                $reservation
            );

            $is_active = in_array(
                $context,
                $contexts,
                true
            );

            if ( $is_active ) {
                $contexts = array_values(
                    array_diff(
                        $contexts,
                        [
                            $context,
                        ]
                    )
                );

                $new_value = false;
            } else {
                $contexts[] = $context;

                $contexts = array_values(
                    array_unique(
                        array_map(
                            'sanitize_key',
                            $contexts
                        )
                    )
                );

                sort(
                    $contexts,
                    SORT_STRING
                );

                $new_value = true;
            }

            $updated = GFCB_Reservation::update(
                $reservation_id,
                [
                    'pinned_contexts' => implode(
                        ',',
                        $contexts
                    ),
                ]
            );

            if ( ! $updated ) {
                wp_send_json_error(
                    [
                        'message' => 'تغییر وضعیت سنجاق سفارش ناموفق بود.',
                    ],
                    500
                );
            }

            wp_send_json_success(
                [
                    'flag'    => 'pin',
                    'context' => $context,
                    'active'  => $new_value,
                    'label'   => '📌',
                ]
            );
        }

        $new_value = (
            (int) ( $reservation->is_starred ?? 0 ) === 1
        ) ? 0 : 1;

        $updated = GFCB_Reservation::update(
            $reservation_id,
            [
                'is_starred' => $new_value,
            ]
        );

        if ( ! $updated ) {
            wp_send_json_error(
                [
                    'message' => 'تغییر وضعیت ستاره رزرو ناموفق بود.',
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'flag'   => 'star',
                'active' => (bool) $new_value,
                'label'  => $new_value ? '★' : '☆',
            ]
        );
    }

    public static function handle_reservation_action(): void {
        check_admin_referer(
            'gfcb_reservation_action',
            'gfcb_rsv_nonce'
        );

        $rid = absint(
            $_POST['rid']
            ?? $_GET['rid']
            ?? 0
        );

        $do = sanitize_key(
            wp_unslash(
                $_POST['do']
                ?? $_GET['do']
                ?? ''
            )
        );

        if (
            ! self::reservation_action_is_allowed(
                $do
            )
            || ! current_user_can(
                'manage_options'
            )
        ) {
            wp_die(
                'شما اجازه انجام این عملیات را ندارید.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }

        if (
            $rid
            && $do === 'send_manual_notification'
        ) {
            $reservation = GFCB_Reservation::get(
                $rid
            );

            if ( ! $reservation ) {
                wp_die(
                    'رزرو موردنظر یافت نشد.',
                    'خطا',
                    [
                        'response'  => 404,
                        'back_link' => true,
                    ]
                );
            }

            if (
                ! class_exists(
                    'GFCB_Notification_Queue'
                )
            ) {
                wp_die(
                    'سرویس صف اطلاع‌رسانی در دسترس نیست.',
                    'خطای سرویس',
                    [
                        'response'  => 500,
                        'back_link' => true,
                    ]
                );
            }

            if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
                wp_die( 'ارسال پیام فقط با POST مجاز است.', 'درخواست نامعتبر', [ 'response' => 405 ] );
            }

            $read = static function ( string $key, bool $multiline = false ): string {
                $raw = $_POST[ $key ] ?? '';
                if ( ! is_string( $raw ) ) {
                    wp_die( 'ساختار اطلاعات پیام معتبر نیست.', 'پیام نامعتبر', [ 'response' => 400, 'back_link' => true ] );
                }
                $raw = wp_unslash( $raw );
                return $multiline
                    ? sanitize_textarea_field( $raw )
                    : sanitize_text_field( $raw );
            };

            $channel = sanitize_key( $read( 'notification_channel' ) );
            if (
                ! in_array(
                    $channel,
                    [ GFCB_Notification_Queue::CHANNEL_EMAIL, GFCB_Notification_Queue::CHANNEL_SMS ],
                    true
                )
            ) {
                wp_die( 'کانال اطلاع‌رسانی معتبر نیست.', 'پیام نامعتبر', [ 'response' => 400, 'back_link' => true ] );
            }

            $recipient = GFCB_User_Identity::notification_contact(
                (int) $reservation->user_id,
                $channel
            );

            if ( $recipient === '' ) {
                wp_die(
                    'اطلاعات تماس معتبر این کانال در مشخصات مالک سفارش ثبت نشده است.',
                    'گیرنده نامعتبر',
                    [
                        'response' => 400,
                        'back_link' => true,
                    ]
                );
            }
            $subject = $read( 'notification_subject' );
            $payload = [
                'source' => 'reservation_detail',
                'admin_id' => get_current_user_id(),
            ];

            if ( $channel === GFCB_Notification_Queue::CHANNEL_SMS ) {
                $payload['sms_gateway'] = $read( 'notification_sms_gateway' );
                $payload['pattern_id'] = $read( 'notification_pattern_id' );
                $payload['pattern_vars'] = $read( 'notification_pattern_vars' );
                $payload = GFCB_Notification_Queue::prepare_manual_sms( $payload );

                if ( is_wp_error( $payload ) ) {
                    wp_die( esc_html( $payload->get_error_message() ), 'پیام نامعتبر', [ 'response' => 400, 'back_link' => true ] );
                }

                $message = 'پیامک الگویی دستی'
                    . "\nشناسه الگو: " . $payload['pattern_id']
                    . "\nمقادیر الگو: " . $payload['pattern_vars'];
            } else {
                $message = $read( 'notification_message', true );
                if ( $message === '' ) {
                    wp_die( 'متن ایمیل نمی‌تواند خالی باشد.', 'پیام نامعتبر', [ 'response' => 400, 'back_link' => true ] );
                }
            }

            $manual_reference = 'admin-'
                . get_current_user_id()
                . '-'
                . wp_generate_uuid4();

            $queue_id = GFCB_Notification_Queue::enqueue(
                'admin_manual_message',
                GFCB_Notification_Queue::AUDIENCE_CUSTOMER,
                $channel,
                $recipient,
                $message,
                [
                    'reservation_id' => $rid,
                    'subject'        => $subject,
                    'available_at'   => current_time(
                        'mysql'
                    ),
                    'max_attempts'   => 5,

                    'payload' => $payload,

                    'idempotency_key' => GFCB_Notification_Queue::make_idempotency_key(
                        $rid,
                        'admin_manual_message',
                        GFCB_Notification_Queue::AUDIENCE_CUSTOMER,
                        $channel,
                        $recipient,
                        $manual_reference
                    ),
                ]
            );

            if ( is_wp_error( $queue_id ) ) {
                wp_die(
                    esc_html(
                        $queue_id->get_error_message()
                    ),
                    'خطا در ثبت اطلاع‌رسانی',
                    [
                        'response'  => 400,
                        'back_link' => true,
                    ]
                );
            }

            if ( (int) $queue_id <= 0 ) {
                wp_die(
                    'ثبت پیام در صف اطلاع‌رسانی ناموفق بود.',
                    'خطای دیتابیس',
                    [
                        'response'  => 500,
                        'back_link' => true,
                    ]
                );
            }

        } elseif ( $rid && $do === 'approve_manual' ) {
            $result = GFCB_Order::approve(
                $rid,
                get_current_user_id(),
                sanitize_textarea_field(
                    wp_unslash(
                        $_POST['approval_note'] ?? ''
                    )
                )
            );

            if ( is_wp_error( $result ) ) {
                wp_die(
                    esc_html(
                        $result->get_error_message()
                    ),
                    'خطا در تأیید سفارش',
                    [
                        'response'  => 409,
                        'back_link' => true,
                    ]
                );
            }

        } elseif ( $rid && $do === 'reject_manual' ) {
            /*
             * رد سفارش موجودی را آزاد و کل مبلغ پرداختی را به کیف پول
             * مشتری برمی‌گرداند.
             */
            $result = GFCB_Order::reject(
                $rid,
                get_current_user_id(),
                sanitize_textarea_field(
                    wp_unslash(
                        $_POST['rejection_reason'] ?? ''
                    )
                )
            );

            if ( is_wp_error( $result ) ) {
                wp_die(
                    esc_html(
                        $result->get_error_message()
                    ),
                    'خطا در رد سفارش',
                    [
                        'response'  => 409,
                        'back_link' => true,
                    ]
                );
            }


        } elseif ( $rid && $do === 'save_note' ) {
            $reservation = GFCB_Reservation::get( $rid );

            if ( ! $reservation ) {
                wp_die(
                    'رزرو موردنظر یافت نشد.',
                    'خطا',
                    [
                        'response'  => 404,
                        'back_link' => true,
                    ]
                );
            }

            $note = sanitize_textarea_field(
                wp_unslash( $_POST['admin_note'] ?? '' )
            );

            $note_updated = GFCB_Reservation::update(
                $rid,
                [
                    'admin_note' => $note,
                ]
            );

            if ( ! $note_updated ) {
                wp_die(
                    'ذخیره یادداشت مدیر ناموفق بود.',
                    'خطای دیتابیس',
                    [
                        'response'  => 500,
                        'back_link' => true,
                    ]
                );
            }


        } elseif ( $rid && $do === 'trash' ) {
            $result = GFCB_Reservation::move_to_trash(
                $rid,
                get_current_user_id()
            );

            if ( is_wp_error( $result ) ) {
                wp_die(
                    esc_html( $result->get_error_message() ),
                    'خطا در انتقال به سطل زباله',
                    [ 'response' => 500 ]
                );
            }

            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'         => self::SLUG,
                        'group'        => 'trash',
                        'gfcb_trashed' => 1,
                    ],
                    admin_url( 'admin.php' )
                )
            );

            exit;

        } elseif ( $rid && $do === 'restore_trash' ) {
            $result = GFCB_Reservation::restore_from_trash(
                $rid
            );

            if ( is_wp_error( $result ) ) {
                wp_die(
                    esc_html( $result->get_error_message() ),
                    'خطا در بازیابی سفارش',
                    [ 'response' => 500 ]
                );
            }

            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'                => self::SLUG,
                        'group'               => 'all',
                        'gfcb_trash_restored' => 1,
                    ],
                    admin_url( 'admin.php' )
                )
            );

            exit;

        } elseif ( $rid && $do === 'delete_permanently' ) {
            $reservation = GFCB_Reservation::get( $rid );

            if (
                ! $reservation
                || empty( $reservation->trashed_at )
            ) {
                wp_die(
                    'حذف دائمی فقط برای سفارش‌های داخل سطل زباله مجاز است.',
                    'عملیات نامعتبر',
                    [ 'response' => 409 ]
                );
            }

            $result = GFCB_Reservation::delete_permanently(
                $rid,
                false
            );

            if ( is_wp_error( $result ) ) {
                wp_die(
                    esc_html( $result->get_error_message() ),
                    'خطا در حذف دائمی سفارش',
                    [ 'response' => 409 ]
                );
            }

            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'                     => self::SLUG,
                        'group'                    => 'trash',
                        'gfcb_permanently_deleted' => 1,
                    ],
                    admin_url( 'admin.php' )
                )
            );

            exit;
        }

        wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'view' => $rid ], admin_url( 'admin.php' ) ) );
        exit;
    }
    
    public static function handle_export_reschedule_adjustments(): void {
        self::require_manage_options(
            'شما اجازه خروجی گرفتن از اختلاف‌های مالی را ندارید.'
        );

        check_admin_referer(
            'gfcb_export_reschedule_adjustments'
        );

        $from_j = sanitize_text_field(
            wp_unslash(
                $_GET['from']
                ?? ''
            )
        );

        $to_j = sanitize_text_field(
            wp_unslash(
                $_GET['to']
                ?? ''
            )
        );

        $from_g = self::jalali_input_to_greg(
            $from_j
        );

        $to_g = self::jalali_input_to_greg(
            $to_j
        );

        if ( ! $from_g ) {
            $from_g = current_time(
                'Y-m-01'
            );
        }

        if ( ! $to_g ) {
            $to_g = current_time(
                'Y-m-d'
            );
        }

        $rows = class_exists(
            'GFCB_Reschedule_Adjustments'
        )
            ? GFCB_Reschedule_Adjustments::query(
                [
                    'status'    => GFCB_Reschedule_Adjustments::STATUS_SETTLED,
                    'date_from' => $from_g . ' 00:00:00',
                    'date_to'   => $to_g . ' 23:59:59',
                    'limit'     => 5000,
                    'offset'    => 0,
                ]
            )
            : [];

        nocache_headers();

        $filename = 'gfcb-reschedule-adjustments-'
            . gmdate( 'Y-m-d-His' )
            . '.csv';

        header(
            'Content-Type: text/csv; charset=UTF-8'
        );

        header(
            'Content-Disposition: attachment; filename="'
            . $filename
            . '"'
        );

        $out = fopen(
            'php://output',
            'w'
        );

        fwrite(
            $out,
            "\xEF\xBB\xBF"
        );

        fputcsv(
            $out,
            [
                'شناسه',
                'شماره رزرو',
                'شناسه سفارش',
                'نوع تسویه',
                'مبلغ قبلی',
                'مبلغ جدید',
                'مبلغ اختلاف',
                'واحد پول',
                'روش تسویه',
                'کد پیگیری',
                'مدیر ثبت‌کننده',
                'زمان تسویه',
                'توضیحات',
            ]
        );

        $type_labels = GFCB_Reschedule_Adjustments::type_labels();
        $method_labels = GFCB_Reschedule_Adjustments::method_labels();

        foreach ( $rows as $adjustment ) {
            $reservation_id = (int) $adjustment->reservation_id;

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            $booking_number = $reservation
                ? (
                    $reservation->booking_number
                    ?: '#' . $reservation_id
                )
                : '#' . $reservation_id;

            $type = sanitize_key(
                (string) $adjustment->adjustment_type
            );

            $method = sanitize_key(
                (string) (
                    $adjustment->method
                    ?? ''
                )
            );

            fputcsv(
                $out,
                [
                    (int) $adjustment->id,
                    $booking_number,
                    $reservation_id,

                    $type_labels[ $type ]
                        ?? $type,

                    (float) $adjustment->old_amount,
                    (float) $adjustment->new_amount,
                    (float) $adjustment->difference_amount,
                    (string) $adjustment->currency,

                    $method_labels[ $method ]
                        ?? $method,

                    (string) (
                        $adjustment->reference
                        ?? ''
                    ),

                    (int) (
                        $adjustment->settled_by
                        ?? 0
                    ),

                    (string) (
                        $adjustment->settled_at
                        ?? ''
                    ),

                    (string) (
                        $adjustment->note
                        ?? ''
                    ),
                ]
            );
        }

        fclose(
            $out
        );

        exit;
    }
    
    public static function handle_export_reservations(): void {
        self::require_manage_options(
            'شما اجازه خروجی گرفتن از سفارش‌ها را ندارید.'
        );

        check_admin_referer(
            'gfcb_export_reservations'
        );
        
        $reservation_id = absint(
            $_GET['reservation_id']
            ?? 0
        );

        $group_filter = isset( $_GET['group'] )
            ? sanitize_key(
                wp_unslash( $_GET['group'] )
            )
            : 'all';

        if (
            ! in_array(
                $group_filter,
                GFCB_Reservation::admin_group_keys(),
                true
            )
        ) {
            $group_filter = 'all';
        }

        $cal = isset( $_GET['cal'] )
            ? absint( $_GET['cal'] )
            : 0;

        $search = isset( $_GET['s'] )
            ? sanitize_text_field(
                wp_unslash( $_GET['s'] )
            )
            : '';

        if ( $reservation_id > 0 ) {
            $single_reservation = GFCB_Reservation::get(
                $reservation_id
            );

            $rows = $single_reservation
                ? [ $single_reservation ]
                : [];

        } else {
            $rows = GFCB_Reservation::query(
                [
                    'group_filter' => $group_filter,
                    'calendar_id'  => $cal,
                    'search'       => $search,
                    'limit'        => 5000,
                    'offset'       => 0,
                    'orderby'      => 'id',
                    'order'        => 'DESC',
                ]
            );
        }

        nocache_headers();

        $filename = $reservation_id > 0
            ? 'gfcb-reservation-' . $reservation_id . '.csv'
            : 'gfcb-reservations-' . gmdate( 'Y-m-d-His' ) . '.csv';

        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

        $out = fopen( 'php://output', 'w' );

        // BOM برای خوانایی فارسی در Excel
        fwrite( $out, "\xEF\xBB\xBF" );

        fputcsv( $out, [
            'شماره رزرو',
            'تقویم',
            'نوع تقویم',
            'وضعیت',
            'نام مشتری',
            'ایمیل',
            'موبایل',
            'مبلغ',
            'واحد پول',
            'تاریخ ثبت (شمسی)',
            'ساعت ثبت',
            'واحدهای رزرو',
            'فیلدهای مشتری',
            'جمع هزینه گزینه‌ها',
            'کد رهگیری',
        ] );

        foreach ( $rows as $r ) {
            $cal_obj = GFCB_DB::get_calendar( (int) $r->calendar_id );
            $cd      = is_array( $r->customer_data ) ? $r->customer_data : [];
            $name    = trim( ( $cd['first_name'] ?? '' ) . ' ' . ( $cd['last_name'] ?? '' ) );
            $ref_id  = self::latest_ref_id_for_export( (int) $r->id );

            // تاریخ/ساعت شمسی (با ارقام لاتین برای سازگاری با Excel و مرتب‌سازی).
            $created_jdate = '';
            $created_time  = '';
            $ts = strtotime( (string) $r->created_at );
            if ( $ts ) {
                [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali(
                    (int) date( 'Y', $ts ),
                    (int) date( 'm', $ts ),
                    (int) date( 'd', $ts )
                );
                $created_jdate = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
                $created_time  = date( 'H:i', $ts );
            }

            $cal_type_label = $cal_obj ? self::admin_calendar_type_label( (string) ( $cal_obj->type ?? '' ) ) : 'نامشخص';

            fputcsv( $out, [
                (int) $r->id,
                $cal_obj->name ?? ( '#' . $r->calendar_id ),
                $cal_type_label,
                GFCB_Order_Status::label(
                    (string) $r->status
                ),
                $name,
                $r->customer_email,
                $r->customer_mobile,
                (float) $r->amount,
                ( $r->currency === 'IRR' ? 'ریال' : 'تومان' ),
                $created_jdate,
                $created_time,
                self::admin_render_reservation_units_text( $r, $cal_obj ),
                self::export_fields_str( $cd, (int) $r->calendar_id ),
                isset( $cd['_fields_total'] ) ? (float) $cd['_fields_total'] : 0,
                $ref_id,
            ] );
        }

        fclose( $out );
        exit;
    }
    
    private static function export_fields_str( array $cd, int $calendar_id ): string {
        $labels = [];
        if ( class_exists( 'GFCB_Custom_Fields' ) ) {
            foreach ( GFCB_Custom_Fields::get_for_calendar( $calendar_id ) as $ff ) {
                if ( ! empty( $ff['key'] ) ) { $labels[ $ff['key'] ] = $ff['label'] ?? $ff['key']; }
            }
        }
        $parts = [];
        foreach ( $cd as $k => $v ) {
            if ( strpos( (string) $k, '_' ) === 0 ) { continue; }
            $lbl = $labels[ $k ] ?? $k;
            $val = is_array( $v ) ? implode( '/', array_map( 'strval', $v ) ) : (string) $v;
            if ( $val === '' ) { continue; }
            $parts[] = $lbl . ': ' . $val;
        }
        return implode( ' | ', $parts );
    }

    private static function latest_ref_id_for_export( int $reservation_id ): string {
        global $wpdb;

        $ref = $wpdb->get_var( $wpdb->prepare(
            "SELECT ref_id FROM " . GFCB_DB::transactions_table() . "
             WHERE reservation_id = %d
             ORDER BY id DESC
             LIMIT 1",
            $reservation_id
        ) );

        return (string) ( $ref ?: '' );
    }

    
private static function sort_link( string $key, string $label, string $current_key, string $current_order ): string {
    $next_order = ( $current_key === $key && strtoupper( $current_order ) === 'ASC' ) ? 'DESC' : 'ASC';

    $args = $_GET;
    $args['orderby'] = $key;
    $args['order']   = $next_order;
    unset( $args['paged'] );

    $clean_args = [];
    foreach ( $args as $ak => $av ) {
        if ( is_scalar( $av ) ) {
            $clean_args[ sanitize_key( (string) $ak ) ] = sanitize_text_field( (string) $av );
        }
    }

    $url = add_query_arg( $clean_args, admin_url( 'admin.php' ) );

    $mark = '';
    if ( $current_key === $key ) {
        $mark = strtoupper( $current_order ) === 'ASC' ? ' ↑' : ' ↓';
    }

    return '<a class="gfcb-sort-link" href="' . esc_url( $url ) . '">' . esc_html( $label . $mark ) . '</a>';
}

private static function fa_num( string $s ): string {
    return strtr( $s, [
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹',
    ] );
}


    public static function handle_reservation_bulk_action(): void {
        check_admin_referer(
            'gfcb_reservation_bulk_action',
            'gfcb_bulk_nonce'
        );

        $action = sanitize_key(
            wp_unslash(
                $_POST['bulk_do'] ?? ''
            )
        );

        if (
            ! self::bulk_action_is_allowed(
                $action
            )
            || ! current_user_can(
                'manage_options'
            )
        ) {
            wp_die(
                'شما اجازه انجام این عملیات گروهی را ندارید.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }


        $reservation_ids = array_values(
            array_filter(
                array_unique(
                    array_map(
                        'absint',
                        (array) ( $_POST['ids'] ?? [] )
                    )
                )
            )
        );

        $redirect_url = wp_get_referer();

        if ( ! $redirect_url ) {
            $redirect_url = add_query_arg(
                [
                    'page' => self::SLUG,
                ],
                admin_url( 'admin.php' )
            );
        }

        $redirect_url = remove_query_arg(
            [
                'gfcb_bulk_action',
                'gfcb_bulk_ok',
                'gfcb_bulk_failed',
            ],
            $redirect_url
        );

        if ( empty( $reservation_ids ) ) {
            wp_safe_redirect(
                add_query_arg(
                    [
                        'gfcb_bulk_action' => 'invalid',
                        'gfcb_bulk_ok'     => 0,
                        'gfcb_bulk_failed' => 0,
                    ],
                    $redirect_url
                )
            );

            exit;
        }

        $success_count = 0;
        $failed_count  = 0;

        foreach ( $reservation_ids as $reservation_id ) {
            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                $failed_count++;
                continue;
            }

            $result = false;

            switch ( $action ) {
                case 'mark_viewed':
                    $result = GFCB_Reservation::update(
                        $reservation_id,
                        [
                            'admin_viewed_at' => current_time( 'mysql' ),
                        ]
                    );
                    break;


                case 'trash':
                    if ( ! empty( $reservation->trashed_at ) ) {
                        $result = true;
                        break;
                    }

                    $result = GFCB_Reservation::move_to_trash(
                        $reservation_id,
                        get_current_user_id()
                    );
                    break;

                case 'restore_trash':
                    if ( empty( $reservation->trashed_at ) ) {
                        $result = true;
                        break;
                    }

                    $result = GFCB_Reservation::restore_from_trash(
                        $reservation_id
                    );
                    break;

                case 'delete_permanently':
                    if ( empty( $reservation->trashed_at ) ) {
                        $result = new WP_Error(
                            'permanent_delete_outside_trash',
                            'حذف دائمی فقط برای سفارش‌های داخل سطل زباله مجاز است.'
                        );
                    } else {
                        $result = GFCB_Reservation::delete_permanently(
                            $reservation_id,
                            false
                        );
                    }
                    break;
            }

            if (
                is_wp_error( $result )
                || ! $result
            ) {
                $failed_count++;
                continue;
            }

            $success_count++;
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'gfcb_bulk_action' => $action,
                    'gfcb_bulk_ok'     => $success_count,
                    'gfcb_bulk_failed' => $failed_count,
                ],
                $redirect_url
            )
        );

        exit;
    }
    
    /**
     * تب‌های اصلی صفحه سفارش‌ها.
     */
    private static function reservation_group_labels(): array {
        return [
            'all'             => 'همه',
            'awaiting_review' => 'در انتظار تأیید',
            'confirmed'       => 'تأییدشده',
            'unpaid'          => 'پرداخت‌نشده',
            'closed'          => 'رد، لغو و منقضی',
            'requests'        => 'درخواست لغو/ویرایش',
            'trash'           => 'سطل زباله',
            'starred'         => '★ ستاره‌دار',
        ];
    }
    
    /**
     * شمارنده‌ی تمام تب‌های مدیریتی سفارش در یک query.
     *
     * شرط هر تب مستقیماً از GFCB_Reservation::admin_group_clause()
     * گرفته می‌شود؛ بنابراین لیست و شمارنده هیچ‌وقت تعریف متفاوت
     * نخواهند داشت.
     */
    private static function reservation_tab_counts(
        int $calendar_id = 0,
        string $search = ''
    ): array {
        global $wpdb;

        $table = GFCB_DB::reservations_table();

        $where        = [ '1 = 1' ];
        $where_params = [];

        if ( $calendar_id > 0 ) {
            $where[]        = 'calendar_id = %d';
            $where_params[] = $calendar_id;
        }

        if ( $search !== '' ) {
            $search_clause = GFCB_Reservation::search_clause(
                $search
            );

            if ( $search_clause['sql'] !== '' ) {
                $where[] = $search_clause['sql'];

                $where_params = array_merge(
                    $where_params,
                    $search_clause['params']
                );
            }
        }

        $select_parts  = [];
        $select_params = [];

        foreach (
            self::reservation_group_labels()
            as $group_key => $group_label
        ) {
            unset( $group_label );

            $group_clause = GFCB_Reservation::admin_group_clause(
                $group_key
            );

            if ( $group_clause['sql'] === '' ) {
                continue;
            }

            /*
             * group_key فقط از allow-list داخلی می‌آید و برای alias امن است.
             */
            $select_parts[] = sprintf(
                'SUM(
                    CASE
                        WHEN (%1$s) THEN 1
                        ELSE 0
                    END
                ) AS `%2$s_total`',
                $group_clause['sql'],
                $group_key
            );

            $select_params = array_merge(
                $select_params,
                $group_clause['params']
            );

            $select_parts[] = sprintf(
                'SUM(
                    CASE
                        WHEN (%1$s)
                            AND admin_viewed_at IS NULL
                        THEN 1
                        ELSE 0
                    END
                ) AS `%2$s_new`',
                $group_clause['sql'],
                $group_key
            );

            $select_params = array_merge(
                $select_params,
                $group_clause['params']
            );
        }

        $counts = [];

        foreach (
            self::reservation_group_labels()
            as $group_key => $group_label
        ) {
            unset( $group_label );

            $counts[ $group_key ] = [
                'total' => 0,
                'new'   => 0,
            ];
        }

        if ( empty( $select_parts ) ) {
            return $counts;
        }

        $sql = 'SELECT '
            . implode( ', ', $select_parts )
            . ' FROM '
            . $table
            . ' WHERE '
            . implode( ' AND ', $where );

        $params = array_merge(
            $select_params,
            $where_params
        );

        if ( ! empty( $params ) ) {
            $sql = $wpdb->prepare(
                $sql,
                $params
            );
        }

        $row = $wpdb->get_row(
            $sql
        );

        if ( ! $row ) {
            return $counts;
        }

        foreach (
            self::reservation_group_labels()
            as $group_key => $group_label
        ) {
            unset( $group_label );

            $total_property = $group_key
                . '_total';

            $new_property = $group_key
                . '_new';

            $counts[ $group_key ] = [
                'total' => (int) (
                    $row->$total_property ?? 0
                ),

                'new' => (int) (
                    $row->$new_property ?? 0
                ),
            ];
        }

        return $counts;
    }
    


    /**
     * برچسب وضعیت‌های سفارش؛ همان مقادیر ستون status.
     */
    private static function order_state_filter_labels(): array {
        return GFCB_Order_Status::labels();
    }

    /**
     * badge نمایشی یک وضعیت سفارش.
     */
    private static function state_filter_badge(
        string $state_key,
        string $label
    ): string {
        $tones = [
            'success' => 'var(--gfcb-success,#10b981)',
            'warning' => 'var(--gfcb-warning,#f59e0b)',
            'danger'  => 'var(--gfcb-danger,#ef4444)',
            'neutral' => 'var(--gfcb-text-soft,#64748b)',
        ];

        $color = $tones[ GFCB_Order_Status::tone( $state_key ) ]
            ?? $tones['neutral'];

        return sprintf(
            '<span class="gfcb-order-status-badge gfcb-order-status-%1$s" style="display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;color:#fff;font-size:12px;font-weight:700;background:%2$s;">%3$s</span>',
            esc_attr( $state_key ),
            esc_attr( $color ),
            esc_html( $label )
        );
    }

    /**
     * badge وضعیت یک سفارش.
     */
    private static function order_status_badge(
        object $reservation
    ): string {
        $status = (string) $reservation->status;

        return self::state_filter_badge(
            $status,
            GFCB_Order_Status::label( $status )
        );
    }
}