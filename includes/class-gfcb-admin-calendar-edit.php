<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Admin_Calendar_Edit {
    
    private static function can_manage_calendars(): bool {
        return current_user_can(
            'manage_options'
        );
    }
    
    private static function can_manage_notifications(): bool {
        return current_user_can(
            'manage_options'
        );
    }

    public static function init(): void {
        add_action( 'wp_ajax_gfcb_admin_month',              [ __CLASS__, 'ajax_month' ] );
        add_action( 'wp_ajax_gfcb_admin_save_day',           [ __CLASS__, 'ajax_save_day' ] );
        add_action( 'wp_ajax_gfcb_admin_bulk_disable_slots', [ __CLASS__, 'ajax_bulk_disable_slots' ] );
        add_action( 'wp_ajax_gfcb_admin_save_calendar',      [ __CLASS__, 'ajax_save_calendar' ] );
        add_action( 'wp_ajax_gfcb_admin_save_fields',        [ __CLASS__, 'ajax_save_fields' ] );
        add_action( 'wp_ajax_gfcb_admin_save_confirmation',  [ __CLASS__, 'ajax_save_confirmation' ] );
        add_action( 'admin_post_gfcb_save_cal_notify',       [ __CLASS__, 'handle_save_cal_notify' ] );
        add_action( 'admin_post_gfcb_save_refund_policy',    [ __CLASS__, 'handle_save_refund_policy' ] );
        add_action( 'admin_post_gfcb_save_time_discount', [ __CLASS__, 'handle_save_time_discount' ] );
        add_action( 'wp_ajax_gfcb_admin_save_schedule',      [ __CLASS__, 'ajax_save_schedule' ] );
        add_action( 'wp_ajax_gfcb_admin_delete_calendar',    [ __CLASS__, 'ajax_delete_calendar' ] );
        add_action( 'wp_ajax_gfcb_admin_duplicate_calendar', [ __CLASS__, 'ajax_duplicate_calendar' ] );
        add_action( 'wp_ajax_gfcb_admin_toggle_calendar',    [ __CLASS__, 'ajax_toggle_calendar' ] );
        add_action( 'wp_ajax_gfcb_admin_periods',            [ __CLASS__, 'ajax_periods' ] );
        add_action( 'wp_ajax_gfcb_admin_apply_official',     [ __CLASS__, 'ajax_apply_official' ] );
    }
    public static function ajax_delete_calendar(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        $id = absint( $_POST['id'] ?? 0 );

        if ( $id <= 0 ) {
            wp_send_json_error(
                [
                    'message' => 'شناسه تقویم نامعتبر است.',
                ],
                400
            );
        }

        $result = GFCB_DB::delete_calendar( $id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error(
                [
                    'message' => $result->get_error_message(),
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'message' => 'تقویم با موفقیت حذف شد.',
            ]
        );
    }

    public static function ajax_duplicate_calendar(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        $calendar_id = absint(
            $_POST['id'] ?? 0
        );

        if ( $calendar_id <= 0 ) {
            wp_send_json_error(
                [
                    'message' => 'شناسه تقویم نامعتبر است.',
                ],
                400
            );
        }

        $source_calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if ( ! $source_calendar ) {
            wp_send_json_error(
                [
                    'message' => 'تقویم مبدأ یافت نشد.',
                ],
                404
            );
        }

        $new_calendar_id = GFCB_DB::duplicate_calendar(
            $calendar_id
        );

        if ( $new_calendar_id <= 0 ) {
            wp_send_json_error(
                [
                    'code'    => 'calendar_duplicate_failed',
                    'message' => 'رونوشت‌گیری تقویم ناموفق بود. هیچ تقویم ناقصی ذخیره نشده است.',
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'id'      => $new_calendar_id,
                'message' => 'رونوشت تقویم ساخته شد.',
            ]
        );
    }

    public static function ajax_toggle_calendar(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        $calendar_id = absint(
            $_POST['id'] ?? 0
        );

        if ( $calendar_id <= 0 ) {
            wp_send_json_error(
                [
                    'message' => 'شناسه تقویم نامعتبر است.',
                ],
                400
            );
        }

        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if ( ! $calendar ) {
            wp_send_json_error(
                [
                    'message' => 'تقویم موردنظر یافت نشد.',
                ],
                404
            );
        }

        $active = (int) ( $calendar->is_active ?? 1 ) !== 1;

        $updated = GFCB_DB::set_calendar_active(
            $calendar_id,
            $active
        );

        if ( ! $updated ) {
            wp_send_json_error(
                [
                    'code'    => 'calendar_toggle_failed',
                    'message' => 'تغییر وضعیت تقویم ناموفق بود.',
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'id'      => $calendar_id,
                'active'  => $active ? 1 : 0,
                'message' => $active
                    ? 'تقویم فعال شد.'
                    : 'تقویم غیرفعال شد.',
            ]
        );
    }
    /* ---------------- تب تقویم‌ها ---------------- */
    public static function render_calendars_tab(): void {
        $view = sanitize_key( $_GET['view'] ?? '' );
        if ( $view === '' ) {
            if ( isset( $_GET['new'] ) ) { $view = 'new'; }
            elseif ( absint( $_GET['cal'] ?? 0 ) ) { $view = 'edit'; }
            else { $view = 'list'; }
        }
        if ( $view === 'new' ) { self::render_calendar_editor( 0, true ); }
        elseif ( $view === 'edit' ) { self::render_calendar_editor( absint( $_GET['cal'] ?? 0 ), false ); }
        else { self::render_calendars_list(); }
    }
    
    /**
     * آمار کارت‌های تقویم‌ها به‌صورت گروهی.
     *
     * به‌جای اجرای دو کوئری برای هر تقویم، همه‌ی آمارهای لازم
     * در یک کوئری محاسبه و به‌صورت map برگردانده می‌شوند.
     *
     * @return array<int,array{count:int,revenue:float}>
     */
    private static function calendar_cards_stats_map(): array {
        global $wpdb;

        $table = GFCB_DB::reservations_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT
                    calendar_id,
                    COUNT(*) AS confirmed_count,
                    COALESCE( SUM( amount ), 0 ) AS confirmed_revenue
                 FROM {$table}
                 WHERE status = %s
                 GROUP BY calendar_id",
                GFCB_Order_Status::CONFIRMED
            )
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        $map = [];

        foreach ( $rows as $row ) {
            $calendar_id = (int) ( $row->calendar_id ?? 0 );

            if ( $calendar_id <= 0 ) {
                continue;
            }

            $map[ $calendar_id ] = [
                'count'   => (int) ( $row->confirmed_count ?? 0 ),
                'revenue' => (float) ( $row->confirmed_revenue ?? 0 ),
            ];
        }

        return $map;
    }

    /**
     * فهرست مدیریتی تقویم‌ها.
     *
     * یک نمای لیستی Responsive برای دسکتاپ و موبایل با نمایش همیشگی
     * شورت‌کد، پیش‌نمایش، مدل قیمت و آمار رزرو.
     */
    private static function render_calendars_list(): void {
        $calendars = GFCB_DB::get_calendars();

        $q = isset( $_GET['q'] )
            ? sanitize_text_field( wp_unslash( $_GET['q'] ) )
            : '';

        $f_type = isset( $_GET['ftype'] )
            ? sanitize_key( wp_unslash( $_GET['ftype'] ) )
            : '';

        $f_status = isset( $_GET['fstat'] )
            ? sanitize_key( wp_unslash( $_GET['fstat'] ) )
            : '';

        $f_price = isset( $_GET['fprice'] )
            ? sanitize_key( wp_unslash( $_GET['fprice'] ) )
            : '';

        $orderby = isset( $_GET['orderby'] )
            ? sanitize_key( wp_unslash( $_GET['orderby'] ) )
            : 'newest';

        $type_meta = [
            'daily' => [
                'label' => 'روزانه',
                'icon'  => '📅',
                'class' => 'daily',
            ],

            'hourly' => [
                'label' => 'ساعتی',
                'icon'  => '◷',
                'class' => 'hourly',
            ],

            'weekly' => [
                'label' => 'هفتگی',
                'icon'  => '▦',
                'class' => 'weekly',
            ],

            'monthly' => [
                'label' => 'ماهانه',
                'icon'  => '▣',
                'class' => 'monthly',
            ],
        ];

        $stats_map = self::calendar_cards_stats_map();

        $total          = count( $calendars );
        $active_count   = 0;
        $inactive_count = 0;
        $booking_count  = 0;

        foreach ( $calendars as $calendar ) {
            $is_active = (
                ! isset( $calendar->is_active )
                || (int) $calendar->is_active === 1
            );

            if ( $is_active ) {
                $active_count++;
            } else {
                $inactive_count++;
            }

            $calendar_stats = $stats_map[ (int) $calendar->id ] ?? [];

            $booking_count += (int) (
                $calendar_stats['count'] ?? 0
            );
        }

        $rows = [];

        foreach ( $calendars as $calendar ) {
            $is_active = (
                ! isset( $calendar->is_active )
                || (int) $calendar->is_active === 1
            );

            $type = (string) (
                $calendar->type ?? 'daily'
            );

            $price_mode = (string) (
                $calendar->price_mode ?? 'fixed'
            );

            $tier_inventory_mode = (string) (
                $calendar->tier_inventory_mode ?? 'shared'
            );

            if (
                $q !== ''
                && mb_stripos(
                    (string) $calendar->name,
                    $q
                ) === false
            ) {
                continue;
            }

            if (
                $f_type !== ''
                && $type !== $f_type
            ) {
                continue;
            }

            if (
                $f_status === 'active'
                && ! $is_active
            ) {
                continue;
            }

            if (
                $f_status === 'inactive'
                && $is_active
            ) {
                continue;
            }

            if (
                $f_price === 'fixed'
                && $price_mode !== 'fixed'
            ) {
                continue;
            }

            if (
                $f_price === 'tier_shared'
                && (
                    $price_mode !== 'tiered'
                    || $tier_inventory_mode !== 'shared'
                )
            ) {
                continue;
            }

            if (
                $f_price === 'tier_independent'
                && (
                    $price_mode !== 'tiered'
                    || $tier_inventory_mode !== 'per_tier'
                )
            ) {
                continue;
            }

            $rows[] = $calendar;
        }

        usort(
            $rows,
            static function ( object $a, object $b ) use (
                $orderby,
                $stats_map
            ): int {
                $a_stats = $stats_map[ (int) $a->id ] ?? [
                    'count'   => 0,
                    'revenue' => 0,
                ];

                $b_stats = $stats_map[ (int) $b->id ] ?? [
                    'count'   => 0,
                    'revenue' => 0,
                ];

                switch ( $orderby ) {
                    case 'name':
                        return strnatcasecmp(
                            (string) $a->name,
                            (string) $b->name
                        );

                    case 'bookings':
                        return (int) $b_stats['count']
                            <=> (int) $a_stats['count'];

                    case 'revenue':
                        return (float) $b_stats['revenue']
                            <=> (float) $a_stats['revenue'];

                    case 'oldest':
                        return (int) $a->id
                            <=> (int) $b->id;

                    case 'newest':
                    default:
                        return (int) $b->id
                            <=> (int) $a->id;
                }
            }
        );

        $new_url = admin_url(
            'admin.php?page=gfcb-settings&tab=calendars&view=new'
        );

        ?>
        <div class="gfcb-cal-manager gfcb-cm-list-page">
            <div class="gfcb-cm-head">
                <div class="gfcb-cm-head-titles">
                    <h2>تقویم‌های رزرو</h2>
                    <p>ساخت، ویرایش و مدیریت تقویم‌های رزرو مجموعه</p>
                </div>

                <a
                    class="gfcb-cm-new-btn"
                    href="<?php echo esc_url( $new_url ); ?>"
                >
                    <span aria-hidden="true">＋</span>
                    تقویم جدید
                </a>
            </div>

            <div class="gfcb-cm-stats">
                <div class="gfcb-cm-stat">
                    <span class="gfcb-cm-stat-icon total">▣</span>
                    <span class="gfcb-cm-stat-content">
                        <small>کل تقویم‌ها</small>
                        <b><?php echo esc_html( number_format_i18n( $total ) ); ?></b>
                    </span>
                </div>

                <div class="gfcb-cm-stat">
                    <span class="gfcb-cm-stat-icon active">✓</span>
                    <span class="gfcb-cm-stat-content">
                        <small>فعال</small>
                        <b><?php echo esc_html( number_format_i18n( $active_count ) ); ?></b>
                    </span>
                </div>

                <div class="gfcb-cm-stat">
                    <span class="gfcb-cm-stat-icon inactive">⊘</span>
                    <span class="gfcb-cm-stat-content">
                        <small>غیرفعال</small>
                        <b><?php echo esc_html( number_format_i18n( $inactive_count ) ); ?></b>
                    </span>
                </div>

                <div class="gfcb-cm-stat">
                    <span class="gfcb-cm-stat-icon booking">⌁</span>
                    <span class="gfcb-cm-stat-content">
                        <small>رزرو قطعی</small>
                        <b><?php echo esc_html( number_format_i18n( $booking_count ) ); ?></b>
                    </span>
                </div>
            </div>

            <form class="gfcb-cm-toolbar" method="get">
                <input
                    type="hidden"
                    name="page"
                    value="gfcb-settings"
                >

                <input
                    type="hidden"
                    name="tab"
                    value="calendars"
                >

                <div class="gfcb-cm-search-wrap">
                    <span aria-hidden="true">⌕</span>
                    <input
                        type="search"
                        name="q"
                        class="gfcb-cm-search"
                        value="<?php echo esc_attr( $q ); ?>"
                        placeholder="جست‌وجوی نام تقویم..."
                    >
                </div>

                <select name="ftype" class="gfcb-cm-filter">
                    <option value="">همه نوع‌ها</option>

                    <?php foreach ( $type_meta as $key => $meta ) : ?>
                        <option
                            value="<?php echo esc_attr( $key ); ?>"
                            <?php selected( $f_type, $key ); ?>
                        >
                            <?php echo esc_html( $meta['label'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="fstat" class="gfcb-cm-filter">
                    <option value="">همه وضعیت‌ها</option>
                    <option value="active" <?php selected( $f_status, 'active' ); ?>>فعال</option>
                    <option value="inactive" <?php selected( $f_status, 'inactive' ); ?>>غیرفعال</option>
                </select>

                <select name="fprice" class="gfcb-cm-filter">
                    <option value="">همه روش‌های قیمت‌گذاری</option>
                    <option value="fixed" <?php selected( $f_price, 'fixed' ); ?>>قیمت ثابت</option>
                    <option value="tier_shared" <?php selected( $f_price, 'tier_shared' ); ?>>پله‌ای مشترک</option>
                    <option value="tier_independent" <?php selected( $f_price, 'tier_independent' ); ?>>پله‌ای مستقل</option>
                </select>

                <select name="orderby" class="gfcb-cm-filter">
                    <option value="newest" <?php selected( $orderby, 'newest' ); ?>>تازه‌ترین</option>
                    <option value="oldest" <?php selected( $orderby, 'oldest' ); ?>>قدیمی‌ترین</option>
                    <option value="name" <?php selected( $orderby, 'name' ); ?>>نام تقویم</option>
                    <option value="bookings" <?php selected( $orderby, 'bookings' ); ?>>بیشترین رزرو</option>
                    <option value="revenue" <?php selected( $orderby, 'revenue' ); ?>>بیشترین درآمد</option>
                </select>

                <button type="submit" class="gfcb-cm-filter-btn">
                    اعمال فیلتر
                </button>
            </form>

            <?php if ( empty( $calendars ) ) : ?>
                <div class="gfcb-cm-empty">
                    <div class="gfcb-cm-empty-icon">📅</div>
                    <h3>هنوز تقویمی نساخته‌اید</h3>
                    <p>برای شروع دریافت رزرو، اولین تقویم را بسازید.</p>
                    <a class="gfcb-cm-new-btn" href="<?php echo esc_url( $new_url ); ?>">
                        تقویم جدید
                    </a>
                </div>

            <?php elseif ( empty( $rows ) ) : ?>
                <div class="gfcb-cm-empty">
                    <h3>تقویمی پیدا نشد</h3>
                    <p>فیلترهای انتخاب‌شده را تغییر دهید.</p>
                </div>

            <?php else : ?>
                <div class="gfcb-cm-bulk" hidden>
                    <span class="gfcb-cm-bulk-count"></span>

                    <button
                        type="button"
                        class="button gfcb-cm-bulk-deactivate"
                    >
                        غیرفعال‌کردن
                    </button>

                    <button
                        type="button"
                        class="button gfcb-cm-bulk-delete"
                    >
                        حذف
                    </button>
                </div>

                <div class="gfcb-cm-table-wrap">
                    <table class="gfcb-cm-table">
                        <thead>
                            <tr>
                                <th class="check-column">
                                    <input
                                        type="checkbox"
                                        class="gfcb-cm-selall"
                                    >
                                </th>
                                <th>نام تقویم</th>
                                <th>نوع</th>
                                <th>قیمت و موجودی</th>
                                <th>وضعیت</th>
                                <th>رزرو قطعی</th>
                                <th>درآمد</th>
                                <th>شورت‌کد</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ( $rows as $calendar ) : ?>
                                <?php
                                $calendar_id = (int) $calendar->id;

                                $is_active = (
                                    ! isset( $calendar->is_active )
                                    || (int) $calendar->is_active === 1
                                );

                                $type = (string) (
                                    $calendar->type ?? 'daily'
                                );

                                $type_data = $type_meta[ $type ] ?? [
                                    'label' => 'نامشخص',
                                    'icon'  => '📅',
                                    'class' => 'unknown',
                                ];

                                $price_mode = (string) (
                                    $calendar->price_mode ?? 'fixed'
                                );

                                $tier_inventory_mode = (string) (
                                    $calendar->tier_inventory_mode ?? 'shared'
                                );

                                $tiers = json_decode(
                                    (string) ( $calendar->user_tiers ?? '' ),
                                    true
                                );

                                $tiers_count = is_array( $tiers )
                                    ? count( $tiers )
                                    : 0;

                                if ( $price_mode === 'fixed' ) {
                                    $pricing_label = 'قیمت ثابت';

                                    $inventory_text = 'موجودی: '
                                        . number_format_i18n(
                                            max(
                                                0,
                                                (int) (
                                                    $calendar->default_inventory
                                                    ?? 0
                                                )
                                            )
                                        );
                                } elseif (
                                    $tier_inventory_mode === 'per_tier'
                                ) {
                                    $pricing_label = 'پله‌ای مستقل';

                                    $inventory_text = number_format_i18n(
                                        $tiers_count
                                    ) . ' پله';
                                } else {
                                    $pricing_label = 'پله‌ای مشترک';

                                    $inventory_text = 'موجودی: '
                                        . number_format_i18n(
                                            max(
                                                0,
                                                (int) (
                                                    $calendar->default_inventory
                                                    ?? 0
                                                )
                                            )
                                        );
                                }

                                $stats = $stats_map[ $calendar_id ] ?? [
                                    'count'   => 0,
                                    'revenue' => 0,
                                ];

                                $shortcode = '[gfcb_booking id="'
                                    . $calendar_id
                                    . '"]';

                                $edit_url = admin_url(
                                    'admin.php?page=gfcb-settings'
                                    . '&tab=calendars'
                                    . '&view=edit'
                                    . '&cal='
                                    . $calendar_id
                                );

                                $orders_url = admin_url(
                                    'admin.php?page=gfcb&cal='
                                    . $calendar_id
                                );

                                $preview_url = add_query_arg(
                                    'gfcb_preview',
                                    $calendar_id,
                                    home_url( '/' )
                                );
                                ?>

                                <tr
                                    class="<?php echo $is_active ? '' : 'is-inactive'; ?>"
                                    data-id="<?php echo esc_attr( $calendar_id ); ?>"
                                >
                                    <td class="check-column">
                                        <input
                                            type="checkbox"
                                            class="gfcb-cm-cb"
                                            value="<?php echo esc_attr( $calendar_id ); ?>"
                                        >
                                    </td>

                                    <td
                                        class="gfcb-cm-name-cell"
                                        data-label="نام تقویم"
                                    >
                                        <a
                                            class="gfcb-cm-row-title"
                                            href="<?php echo esc_url( $edit_url ); ?>"
                                        >
                                            <?php echo esc_html(
                                                $calendar->name
                                                ?: 'تقویم #' . $calendar_id
                                            ); ?>
                                        </a>

                                        <div class="gfcb-cm-row-actions">
                                            <a href="<?php echo esc_url( $edit_url ); ?>">
                                                ویرایش
                                            </a>

                                            <a href="<?php echo esc_url( $orders_url ); ?>">
                                                مشاهده رزروها
                                            </a>

                                            <a
                                                href="<?php echo esc_url( $preview_url ); ?>"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                پیش‌نمایش
                                            </a>

                                            <button
                                                type="button"
                                                class="gfcb-cm-link-btn gfcb-cal-act copysc"
                                                data-shortcode="<?php echo esc_attr( $shortcode ); ?>"
                                            >
                                                کپی شورت‌کد
                                            </button>
                                        </div>
                                    </td>

                                    <td data-label="نوع">
                                        <span class="gfcb-cm-type-chip <?php echo esc_attr( $type_data['class'] ); ?>">
                                            <span aria-hidden="true"><?php echo esc_html( $type_data['icon'] ); ?></span>
                                            <?php echo esc_html( $type_data['label'] ); ?>
                                        </span>
                                    </td>

                                    <td data-label="قیمت و موجودی">
                                        <span class="gfcb-cm-price-chip <?php echo $price_mode === 'fixed' ? 'fixed' : 'tiered'; ?>">
                                            <?php echo esc_html( $pricing_label ); ?>
                                        </span>

                                        <small class="gfcb-cm-inventory">
                                            <?php echo esc_html( $inventory_text ); ?>
                                        </small>
                                    </td>

                                    <td data-label="وضعیت">
                                        <span class="gfcb-cm-status <?php echo $is_active ? 'active' : 'inactive'; ?>">
                                            <?php echo $is_active ? 'فعال' : 'غیرفعال'; ?>
                                        </span>
                                    </td>

                                    <td data-label="رزرو قطعی">
                                        <strong class="gfcb-cm-number">
                                            <?php echo esc_html(
                                                number_format_i18n(
                                                    (int) $stats['count']
                                                )
                                            ); ?>
                                        </strong>
                                    </td>

                                    <td data-label="درآمد">
                                        <strong class="gfcb-cm-revenue">
                                            <?php echo esc_html(
                                                number_format_i18n(
                                                    (float) $stats['revenue']
                                                )
                                            ); ?>
                                        </strong>
                                        <small>تومان</small>
                                    </td>

                                    <td
                                        class="gfcb-cm-shortcode-cell"
                                        data-label="شورت‌کد"
                                    >
                                        <code><?php echo esc_html( $shortcode ); ?></code>

                                        <button
                                            type="button"
                                            class="gfcb-cm-copy gfcb-cal-act copysc"
                                            data-shortcode="<?php echo esc_attr( $shortcode ); ?>"
                                            aria-label="کپی شورت‌کد"
                                            title="کپی شورت‌کد"
                                        >
                                            ⧉
                                        </button>
                                    </td>

                                    <td
                                        class="gfcb-cm-menu-cell"
                                        data-label="عملیات"
                                    >
                                        <button
                                            type="button"
                                            class="gfcb-cm-more-btn"
                                            aria-expanded="false"
                                            aria-label="نمایش عملیات"
                                        >
                                            ⋯
                                        </button>

                                        <div class="gfcb-cm-more-menu">
                                            <a href="<?php echo esc_url( $edit_url ); ?>">
                                                ویرایش
                                            </a>

                                            <a href="<?php echo esc_url( $orders_url ); ?>">
                                                مشاهده رزروها
                                            </a>

                                            <a
                                                href="<?php echo esc_url( $preview_url ); ?>"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                پیش‌نمایش
                                            </a>

                                            <button
                                                type="button"
                                                class="gfcb-cal-act copysc"
                                                data-shortcode="<?php echo esc_attr( $shortcode ); ?>"
                                            >
                                                کپی شورت‌کد
                                            </button>

                                            <button
                                                type="button"
                                                class="gfcb-cal-act dup"
                                                data-id="<?php echo esc_attr( $calendar_id ); ?>"
                                            >
                                                کپی تقویم
                                            </button>

                                            <button
                                                type="button"
                                                class="gfcb-cal-act toggle"
                                                data-id="<?php echo esc_attr( $calendar_id ); ?>"
                                                data-active="<?php echo $is_active ? '1' : '0'; ?>"
                                            >
                                                <?php echo $is_active
                                                    ? 'غیرفعال‌کردن'
                                                    : 'فعال‌کردن'; ?>
                                            </button>

                                            <button
                                                type="button"
                                                class="danger gfcb-cm-del"
                                                data-id="<?php echo esc_attr( $calendar_id ); ?>"
                                                data-name="<?php echo esc_attr(
                                                    $calendar->name
                                                    ?: 'تقویم #' . $calendar_id
                                                ); ?>"
                                            >
                                                حذف تقویم
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="gfcb-cm-modal" style="display:none;">
            <div class="gfcb-cm-modal-box">
                <h4>حذف تقویم</h4>

                <p class="gfcb-cm-modal-text">
                    آیا از حذف «<span class="gfcb-cm-modal-name"></span>» مطمئن هستید؟
                </p>

                <div class="gfcb-cm-modal-actions">
                    <button
                        type="button"
                        class="button gfcb-cm-modal-cancel"
                    >
                        انصراف
                    </button>

                    <button
                        type="button"
                        class="button button-primary gfcb-cm-modal-confirm"
                    >
                        حذف قطعی
                    </button>
                </div>
            </div>
        </div>
        <?php
    }


    private static function render_calendar_form( $cal ): void {
        $is_new = ! $cal;
        $rules  = GFCB_Admin::rules_array( $cal->discount_rules ?? '' );

        $cal_type            = $cal->type ?? 'daily';
        $price_mode          = $cal->price_mode ?? ( $is_new ? 'fixed' : 'fixed' );
        $tier_inventory_mode = $cal->tier_inventory_mode ?? 'shared';

        // booking_until (میلادی → شمسی برای نمایش)
        $booking_until_g = $cal->booking_until ?? '';
        $booking_until_j = '';
        if ( $booking_until_g && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $booking_until_g ) ) {
            $booking_until_j = GFCB_Admin::greg_to_jalali_slash( $booking_until_g );
        }
        $booking_until_time = ( $cal && ! empty( $cal->booking_until_time ) )
            ? substr( (string) $cal->booking_until_time, 0, 5 )
            : '';

        // تفکیک ساعت/دقیقه برای انتخاب‌گر دوکشویی.
        $bu_hh = '';
        $bu_mm = '';
        if ( $booking_until_time !== '' && preg_match( '/^(\d{2}):(\d{2})$/', $booking_until_time, $bm ) ) {
            $bu_hh = $bm[1];
            $bu_mm = $bm[2];
        }

        // گزینه‌های ساعت (۰ تا ۲۳)
        $bu_hh_options = '<option value="">ساعت</option>';
        for ( $hh = 0; $hh < 24; $hh++ ) {
            $hv = sprintf( '%02d', $hh );
            $bu_hh_options .= sprintf(
                '<option value="%1$s"%2$s>%1$s</option>',
                esc_attr( $hv ),
                selected( $bu_hh, $hv, false )
            );
        }

        // گزینه‌های دقیقه (۰۰/۱۵/۳۰/۴۵)
        $bu_mm_options = '<option value="">دقیقه</option>';
        foreach ( [ '00', '15', '30', '45' ] as $mv ) {
            $bu_mm_options .= sprintf(
                '<option value="%1$s"%2$s>%1$s</option>',
                esc_attr( $mv ),
                selected( $bu_mm, $mv, false )
            );
        }
        $offdays_arr = ( $cal && (string) $cal->weekly_offdays !== '' )
            ? array_map( 'intval', explode( ',', $cal->weekly_offdays ) ) : [];

        // پیش‌فرض‌های booking_until برای هر نوع (JS هنگام تغییر نوع می‌گذارد)
        $default_untils = [
            'daily'   => GFCB_Admin::greg_to_jalali_slash( GFCB_Jalali::end_of_jalali_year() ),
            'hourly'  => GFCB_Admin::greg_to_jalali_slash( GFCB_Jalali::end_of_jalali_year() ),
            'weekly'  => GFCB_Admin::greg_to_jalali_slash( GFCB_Jalali::add_jalali_months( 2 ) ),
            'monthly' => GFCB_Admin::greg_to_jalali_slash( GFCB_Jalali::add_jalali_months( 3 ) ),
        ];

        // پله‌ها
        $tiers = [];
        if ( $cal && ! empty( $cal->user_tiers ) ) {
            $decoded = json_decode( $cal->user_tiers, true );
            if ( is_array( $decoded ) ) { $tiers = GFCB_DB::sanitize_user_tiers( $decoded ); }
        }

        // مقدار قیمت پیش‌فرض
        $price_val = ( $cal && $cal->default_price !== null && (float) $cal->default_price > 0 )
            ? (string) (int) round( $cal->default_price ) : '';

        // فیلدهای مشتری (JSON) — بدون تغییر منطق
        $ff = [];
        if ( $cal && ! empty( $cal->form_fields ) ) {
            $decoded = json_decode( (string) $cal->form_fields, true );
            if ( is_array( $decoded ) ) { $ff = $decoded; }
        }

        // تنظیمات تکمیلی تقویم.
        $calendar_extra = $cal
            ? GFCB_DB::get_extra_settings( (int) $cal->id )
            : [];

        // سوییچ فعال‌سازی فیلدهای مشتری؛ پیش‌فرض خاموش.
        $fields_enabled = ! empty(
            $calendar_extra['fields_enabled']
        ) ? 1 : 0;

        // شیوه تأیید اختصاصی تقویم؛ پیش‌فرض تأیید خودکار.
        $approval_mode = GFCB_Order_Status::sanitize_mode(
            (string) (
                $calendar_extra['approval_mode']
                ?? ''
            )
        );
        ?>
        <div class="gfcb-cal-form gfcb-cf"
             data-id="<?php echo esc_attr( $cal->id ?? 0 ); ?>"
             data-is-new="<?php echo $is_new ? '1' : '0'; ?>"
             data-type="<?php echo esc_attr( $cal_type ); ?>"
             data-price-mode="<?php echo esc_attr( $price_mode ); ?>"
             data-tier-inventory-mode="<?php echo esc_attr( $tier_inventory_mode ); ?>"
             data-default-untils="<?php echo esc_attr( wp_json_encode( $default_untils ) ); ?>">

            <div class="gfcb-cf-error" style="display:none;"></div>


            <?php if ( $cal ) : ?>
            <div class="gfcb-shortcode-box">
                <span class="gfcb-shortcode-label">شورت‌کد نمایش این تقویم:</span>
                <code class="gfcb-shortcode-value">[gfcb_booking id="<?php echo (int) $cal->id; ?>"]</code>
                <button type="button" class="button gfcb-shortcode-copy" data-shortcode='[gfcb_booking id="<?php echo (int) $cal->id; ?>"]'>کپی</button>
                <span class="gfcb-shortcode-copied" style="display:none;color:#22c55e;">کپی شد ✓</span>
            </div>
            <?php endif; ?>

            <!-- نوار مراحل -->
            <div class="gfcb-wz-bar">
                <div class="gfcb-wz-tab active" data-step="1"><span>۱ · پایه</span></div>
                <div class="gfcb-wz-tab" data-step="2"><span>۲ · قیمت و موجودی</span></div>
                <div class="gfcb-wz-tab" data-step="3"><span>۳ · فیلدهای مشتری</span></div>
            </div>

            <div class="gfcb-wz-steps">

                <!-- ============ مرحله ۱: پایه ============ -->
                <div class="gfcb-wz-step active" data-step="1">
                    <label>نام تقویم</label>
                    <input type="text" class="gfcb-c-name<?php echo $cal ? ' gfcb-locked' : ''; ?>"
                           value="<?php echo esc_attr( $cal->name ?? '' ); ?>"
                           placeholder="مثلاً اتاق جلسات" <?php echo $cal ? 'readonly' : ''; ?>>

                    <div class="gfcb-wz-base-row">
                        <div class="gfcb-wz-card gfcb-wz-type-card">
                            <label>نوع رزرو</label>
                            <select class="gfcb-c-type<?php echo $cal ? ' gfcb-locked' : ''; ?>" <?php echo $cal ? 'disabled' : ''; ?>>
                                <option value="daily"   <?php selected( $cal_type, 'daily' ); ?>>روزانه</option>
                                <option value="hourly"  <?php selected( $cal_type, 'hourly' ); ?>>ساعتی</option>
                                <option value="weekly"  <?php selected( $cal_type, 'weekly' ); ?>>هفتگی</option>
                                <option value="monthly" <?php selected( $cal_type, 'monthly' ); ?>>ماهانه</option>
                            </select>
                            <?php if ( $cal ) : ?>
                                <input type="hidden" class="gfcb-c-type-locked" value="<?php echo esc_attr( $cal_type ); ?>">
                            <?php endif; ?>
                        </div>

                        <div class="gfcb-wz-card gfcb-pricemode-field">
                            <label>حالت قیمت‌گذاری</label>
                            <select class="gfcb-c-pricemode<?php echo $cal ? ' gfcb-locked' : ''; ?>" <?php disabled( (bool) $cal ); ?>>
                                <option value="fixed"  <?php selected( $price_mode, 'fixed' ); ?>>قیمت ثابت + تعداد افراد</option>
                                <option value="tiered" <?php selected( $price_mode, 'tiered' ); ?>>پله‌ای بر اساس بازه تعداد نفرات</option>
                            </select>
                        </div>

                        <div class="gfcb-wz-card gfcb-tierinv-field" style="<?php echo $price_mode === 'tiered' ? '' : 'display:none;'; ?>">
                            <label>حالت موجودی پله‌ها</label>
                            <select class="gfcb-c-tierinv<?php echo $cal ? ' gfcb-locked' : ''; ?>" <?php disabled( (bool) $cal ); ?>>
                                <option value="shared"   <?php selected( $tier_inventory_mode, 'shared' ); ?>>موجودی مشترک بین همه‌ی پله‌ها</option>
                                <option value="per_tier" <?php selected( $tier_inventory_mode, 'per_tier' ); ?>>موجودی اختصاصی برای هر پله</option>
                            </select>
                        </div>
                    </div>

                    <div class="gfcb-wz-card" style="margin-top:16px;">
                        <label for="gfcb-calendar-approval-mode">
                            شیوه تأیید سفارش‌های این تقویم
                        </label>

                        <select
                            id="gfcb-calendar-approval-mode"
                            class="gfcb-c-approval-mode"
                        >
                            <?php foreach ( GFCB_Order_Status::mode_labels() as $mode_key => $mode_label ) : ?>
                                <option
                                    value="<?php echo esc_attr( $mode_key ); ?>"
                                    <?php selected( $approval_mode, $mode_key ); ?>
                                >
                                    <?php echo esc_html( $mode_label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <p class="gfcb-wz-hint">
                            در تأیید دستی، سفارش پس از پرداخت موفق تا تأیید یا رد مدیر
                            در وضعیت «در انتظار تأیید» می‌ماند. با رد سفارش، کل مبلغ
                            به کیف پول مشتری بازمی‌گردد.
                        </p>
                    </div>

                    <?php if ( $cal ) : ?>
                        <p class="gfcb-wz-hint gfcb-wz-hint-warn">نوع رزرو و حالت قیمت‌گذاری پس از ساخت قابل تغییر نیستند تا رزروهای قبلی سازگار بمانند.</p>
                    <?php else : ?>
                        <p class="gfcb-new-hint gfcb-wz-hint">نام و نوع و حالت قیمت‌گذاری را مشخص کنید؛ سپس در مرحله بعد قیمت، موجودی و پله‌ها را تنظیم کنید.</p>
                    <?php endif; ?>

                    <?php self::render_front_options( $cal ); ?>

                    <!-- تنظیمات ساعتی — یک سطر: شروع/پایان/اسلات/حالت (مورد ۴) -->
                    <div class="gfcb-hourly-fields" style="<?php echo $cal_type === 'hourly' ? '' : 'display:none;'; ?>">
                        <div class="gfcb-cf-row gfcb-cf-row-4">
                            <div class="gfcb-cf-field">
                                <label>ساعت شروع کار (۰ تا ۲۳)</label>
                                <input type="number" class="gfcb-c-open" min="0" max="23" value="<?php echo esc_attr( $cal->open_hour ?? 8 ); ?>">
                            </div>
                            <div class="gfcb-cf-field">
                                <label>ساعت پایان کار (۱ تا ۲۴)</label>
                                <input type="number" class="gfcb-c-close" min="1" max="24" value="<?php echo esc_attr( $cal->close_hour ?? 18 ); ?>">
                            </div>
                            <div class="gfcb-cf-field">
                                <label>طول هر اسلات</label>
                                <select class="gfcb-c-slot">
                                    <option value="60" <?php selected( (int) ( $cal->slot_minutes ?? 60 ), 60 ); ?>>۶۰ دقیقه</option>
                                    <option value="30" <?php selected( (int) ( $cal->slot_minutes ?? 60 ), 30 ); ?>>۳۰ دقیقه</option>
                                </select>
                            </div>
                            <div class="gfcb-cf-field gfcb-hourly-until-field">
                                <label>رزرو تا تاریخ (شمسی، اختیاری)</label>
                                <input type="text" class="gfcb-c-until gfcb-jdate" readonly value="<?php echo esc_attr( $booking_until_j ); ?>"
                                       placeholder="انتخاب تاریخ" dir="ltr">
                            </div>
                            <div class="gfcb-cf-field gfcb-hourly-until-time-field">
                                <label>رزرو تا ساعت (اختیاری)</label>
                                <div class="gfcb-timepick">
                                    <select class="gfcb-tp-hh">
                                        <?php echo $bu_hh_options; ?>
                                    </select>
                                    <span class="gfcb-tp-sep">:</span>
                                    <select class="gfcb-tp-mm">
                                        <?php echo $bu_mm_options; ?>
                                    </select>
                                    <input type="hidden" class="gfcb-c-until-time" value="<?php echo esc_attr( $booking_until_time ); ?>">
                                </div>
                            </div>
                            <div class="gfcb-cf-field gfcb-mode-field-inline" style="<?php echo $cal_type === 'hourly' ? '' : 'display:none;'; ?>">
                                <label>حالت انتخاب</label>
                                <select class="gfcb-c-mode">
                                    <option value="scattered"  <?php selected( ( $cal->selection_mode ?? 'scattered' ), 'scattered' ); ?>>پراکنده</option>
                                    <option value="contiguous" <?php selected( ( $cal->selection_mode ?? 'scattered' ), 'contiguous' ); ?>>پیوسته</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- حالت انتخاب + رزرو تا تاریخ در یک سطر (روزانه/هفتگی/ماهانه) -->
                    <div class="gfcb-period-row" style="<?php echo in_array( $cal_type, [ 'daily', 'weekly', 'monthly' ], true ) ? '' : 'display:none;'; ?>">
                        <div class="gfcb-cf-row gfcb-cf-row-2">
                            <div class="gfcb-cf-field gfcb-mode-field">
                                <label>حالت انتخاب</label>
                                <select class="gfcb-c-mode">
                                    <option value="scattered"  <?php selected( ( $cal->selection_mode ?? 'scattered' ), 'scattered' ); ?>>پراکنده (هر واحدی آزاد است)</option>
                                    <option value="contiguous" <?php selected( ( $cal->selection_mode ?? 'scattered' ), 'contiguous' ); ?>>پیوسته (فقط واحدهای متوالی)</option>
                                </select>
                            </div>
                            <div class="gfcb-cf-field gfcb-until-field">
                                <label>رزرو تا تاریخ (شمسی، اختیاری)</label>
                                <input type="text" class="gfcb-c-until gfcb-jdate" readonly value="<?php echo esc_attr( $booking_until_j ); ?>"
                                       placeholder="انتخاب تاریخ" dir="ltr">
                            </div>
                        </div>
                    </div>

                    <!-- روزهای تعطیل هفته (ساعتی/روزانه/هفتگی) -->
                        <div class="gfcb-offdays-field" style="<?php echo in_array( $cal_type, [ 'daily', 'hourly' ], true ) ? '' : 'display:none;'; ?>">
                        <label>روزهای تعطیل ثابت هفته</label>
                        <div class="gfcb-offdays">
                            <?php foreach ( GFCB_Jalali::$weekdays as $wi => $wname ) : ?>
                                <label class="gfcb-offday-chip">
                                    <input type="checkbox" class="gfcb-c-offday" value="<?php echo esc_attr( $wi ); ?>"
                                        <?php checked( in_array( $wi, $offdays_arr, true ) ); ?>>
                                    <span><?php echo esc_html( $wname ); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- ============ مرحله ۲: قیمت و موجودی ============ -->
                <div class="gfcb-wz-step" data-step="2">

                    <!-- ردیف: نوع تقویم اولیه (برچسب/رنگ ویژه از تب «ظاهر و رنگ‌ها» می‌آید) -->
                    <div class="gfcb-wz-grid gfcb-wz-special-line">
                        <?php if ( ! $cal ) : ?>
                        <div class="gfcb-wz-col gfcb-wz-card gfcb-official-choice">
                            <label>نوع تقویم اولیه</label>
                            <label class="gfcb-check"><input type="radio" name="gfcb_use_official_holidays" class="gfcb-c-official-mode" value="raw" checked> تقویم خام</label>
                            <label class="gfcb-check"><input type="radio" name="gfcb_use_official_holidays" class="gfcb-c-official-mode" value="official"> با تعطیلی‌های رسمی</label>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- ردیف: نمایش موجودی / قیمت پیش‌فرض / موجودی پیش‌فرض -->
                    <div class="gfcb-wz-grid gfcb-wz-price-row">
                        <div class="gfcb-wz-col gfcb-wz-card gfcb-pricefixed-wrap">
                            <label>قیمت پیش‌فرض (تومان)</label>
                            <input type="number" class="gfcb-c-price" step="1" min="0"
                                   value="<?php echo esc_attr( $price_val ); ?>" placeholder="قیمت هر واحد">
                        </div>
                        <div class="gfcb-wz-col gfcb-wz-card gfcb-definv-wrap">
                            <label>موجودی پیش‌فرض (تعداد واحد/اتاق)</label>
                            <input type="number" class="gfcb-c-inv" min="1" value="<?php echo esc_attr( $cal->default_inventory ?? 1 ); ?>">
                        </div>
                        <div class="gfcb-wz-col gfcb-wz-card gfcb-showinv-card">
                            <label class="gfcb-check">
                                <input type="checkbox" class="gfcb-c-show-inv" <?php checked( ! isset( $cal->show_inventory ) || (int) $cal->show_inventory === 1 ); ?>>
                                نمایش موجودی به کاربر
                            </label>
                        </div>
                    </div>

                    <!-- پله‌های قیمتی/موجودی -->
                    <div class="gfcb-tiers-wrap" style="<?php echo ( $price_mode === 'tiered' ) ? '' : 'display:none;'; ?>">
                        <label style="margin-top:14px;">پله‌های قیمت و موجودی بر اساس تعداد نفرات</label>
                        <p class="gfcb-wz-hint">کاربر یکی از این پله‌ها را انتخاب می‌کند. در حالت «موجودی اختصاصی هر پله»، موجودی هر پله از فیلد موجودی همان پله خوانده می‌شود.</p>
                        <div class="gfcb-tiers">
                            <?php if ( ! empty( $tiers ) ) : foreach ( $tiers as $t ) : ?>
                                <div class="gfcb-tier-row gfcb-tier-row-flat">
                                    <div class="gfcb-tf gfcb-tf-range">
                                        <span class="gfcb-tf-lbl">تعداد نفرات</span>
                                        <div class="gfcb-tf-inputs">
                                            <input type="number" class="gfcb-t-min" min="1" value="<?php echo esc_attr( $t['min'] ?? '' ); ?>" placeholder="از">
                                            <span class="gfcb-tf-dash">تا</span>
                                            <input type="number" class="gfcb-t-max" min="1" value="<?php echo esc_attr( $t['max'] ?? '' ); ?>" placeholder="تا">
                                        </div>
                                    </div>
                                    <div class="gfcb-tf gfcb-tf-price">
                                        <span class="gfcb-tf-lbl">قیمت (تومان)</span>
                                        <input type="number" class="gfcb-t-price" min="0" step="1" value="<?php echo esc_attr( (int) round( $t['price'] ?? 0 ) ); ?>" placeholder="مثلاً ۱۰۰۰۰۰">
                                    </div>
                                    <div class="gfcb-tf gfcb-tf-inv gfcb-t-inv-wrap"<?php echo ( $price_mode === 'tiered' && $tier_inventory_mode === 'per_tier' ) ? '' : ' style="display:none;"'; ?>>
                                        <span class="gfcb-tf-lbl">موجودی</span>
                                        <input type="number" class="gfcb-t-inv" min="0" step="1" value="<?php echo esc_attr( array_key_exists( 'inventory', $t ) ? (int) $t['inventory'] : '' ); ?>">
                                    </div>
                                    <button type="button" class="gfcb-t-del" title="حذف">×</button>
                                </div>
                            <?php endforeach; endif; ?>
                        </div>
                        <button type="button" class="gfcb-t-add">+ افزودن پله</button>
                    </div>

                    <!-- بخش واحد تخفیف: تیک‌ها + قوانین -->
                    <div class="gfcb-wz-card gfcb-discount-section">
                        <div class="gfcb-discount-header">
                            <div class="gfcb-discount-toggles">
                                <label class="gfcb-check gfcb-coupon-toggle-box">
                                    <input type="checkbox" class="gfcb-c-enable-coupon" <?php echo ( ! isset( $cal ) || (string) ( $cal->enable_coupon ?? '1' ) !== '0' ) ? 'checked' : ''; ?>>
                                    فعال‌سازی کد تخفیف در این تقویم
                                </label>
                                <label class="gfcb-check gfcb-volrules-toggle-box">
                                    <input type="checkbox" class="gfcb-c-enable-volrules" <?php echo ( isset( $cal ) && ! empty( $rules ) ) ? 'checked' : ''; ?>>
                                    فعال‌سازی قوانین تخفیف حجمی
                                </label>
                            </div>
                            <div class="gfcb-discount-head-right">
                                <span class="gfcb-discount-title">قوانین تخفیف حجمی</span>
                                <button type="button" class="gfcb-r-add">+ افزودن قانون تخفیف</button>
                            </div>
                        </div>
                        <div class="gfcb-volume-discount-box">
                            <div class="gfcb-rules">
                                <?php if ( ! empty( $rules ) ) : foreach ( $rules as $r ) : ?>
                                    <div class="gfcb-rule-row">
                                        <span class="gfcb-rule-txt">با انتخاب</span>
                                        <input type="number" class="gfcb-r-days" min="1" value="<?php echo esc_attr( $r['min_days'] ); ?>">
                                        <span class="gfcb-rule-txt gfcb-unit-txt"><?php echo esc_html( GFCB_Admin::unit_word( $cal_type ) ); ?></span>
                                        <input type="number" class="gfcb-r-pct" min="1" max="100" value="<?php echo esc_attr( $r['percent'] ); ?>">
                                        <span class="gfcb-rule-txt">٪ تخفیف</span>
                                        <button type="button" class="gfcb-r-del" title="حذف">×</button>
                                    </div>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============ مرحله ۳: فیلدهای مشتری ============ -->
                <div class="gfcb-wz-step" data-step="3">
                    <div class="gfcb-wz-card gfcb-fields-toggle-card" style="margin-bottom:16px;">
                        <label class="gfcb-switch">
                            <input type="checkbox" class="gfcb-c-fields-enabled" <?php checked( $fields_enabled, 1 ); ?>>
                            <span class="gfcb-switch-track"></span>
                            <span class="gfcb-switch-label">فعال‌سازی فیلدهای مشتری</span>
                        </label>
                        <p class="gfcb-ff-hint">اگر خاموش باشد، رزرو فقط شامل «انتخاب واحد» و «پیش‌نمایش پرداخت» است و هیچ فیلد مشتری‌ای از کاربر گرفته نمی‌شود. اگر روشن باشد، فیلدهای زیر بر اساس ترتیب، شکست صفحه و موقعیت تقویم به کاربر نمایش داده می‌شوند.</p>
                    </div>

                    <div class="gfcb-form-fields" data-fields="<?php echo esc_attr( wp_json_encode( $ff ) ); ?>"<?php echo $fields_enabled ? '' : ' style="display:none;"'; ?>>
                        <h3>فیلدهای فرم مشتری</h3>
                        <p class="gfcb-ff-hint">فیلدهایی که مشتری هنگام رزرو پر می‌کند. برای جای‌گذاری ویجت تقویم بین صفحات، فیلد «تقویم رزرو» را اضافه کنید.</p>
                        <input type="hidden" class="gfcb-c-form-position" value="pages">
                        <div class="gfcb-ff-list"></div>
                        <p class="gfcb-ff-buttons">
                            <button type="button" class="button button-primary gfcb-ff-add">+ افزودن فیلد</button>
                            <button type="button" class="button gfcb-ff-defaults">افزودن پک اطلاعات فردی</button>
                        </p>
                    </div>

                    <div class="gfcb-form-actions">
                        <button type="button" class="gfcb-c-save"><?php echo $cal ? 'ذخیره تغییرات' : 'ساخت تقویم'; ?></button>
                        <?php if ( $cal ) : ?>
                            <button type="button" class="gfcb-c-delete" data-id="<?php echo esc_attr( $cal->id ); ?>">حذف تقویم</button>
                        <?php endif; ?>
                    </div>
                </div>

            </div><!-- .gfcb-wz-steps -->

            <div class="gfcb-wz-nav">
                <button type="button" class="gfcb-wz-prev" style="display:none;">‹ قبلی</button>
                <button type="button" class="gfcb-wz-next">بعدی ›</button>
            </div>
        </div>
        <?php
    }

    private static function render_calendar_editor( int $cal_id, bool $is_new ): void {
        $cal = ( ! $is_new && $cal_id ) ? GFCB_DB::get_calendar( $cal_id ) : null;

        if ( ! $is_new && ! $cal ) {
            echo '<div class="gfcb-cm-empty"><p>تقویم یافت نشد.</p><a class="gfcb-cm-new-btn" href="' . esc_url( admin_url( 'admin.php?page=gfcb-settings&tab=calendars' ) ) . '">بازگشت به لیست</a></div>';
            return;
        }

        $list_url = admin_url( 'admin.php?page=gfcb-settings&tab=calendars' );
        $title    = $is_new ? 'ساخت تقویم جدید' : ( 'ویرایش: ' . ( $cal->name ?: ( 'تقویم #' . $cal->id ) ) );

        // در حالت ساخت جدید، فقط فرم ساده نمایش داده می‌شود (بدون تب).
        if ( $is_new ) {
            ?>
            <div class="gfcb-cal-editor is-new-view">
                <div class="gfcb-ed-head">
                    <div class="gfcb-ed-crumb"><a href="<?php echo esc_url( $list_url ); ?>">تقویم‌ها</a><span>›</span><span class="gfcb-ed-crumb-cur">تقویم جدید</span></div>
                    <div class="gfcb-ed-head-actions">
                        <a class="button gfcb-ed-back" href="<?php echo esc_url( $list_url ); ?>">‹ بازگشت به لیست</a>
                    </div>
                </div>
                <h2 class="gfcb-ed-title"><?php echo esc_html( $title ); ?></h2>
                <div class="gfcb-ed-new-layout"><div class="gfcb-admin-side gfcb-ed-form-wrap">
                    <?php self::render_calendar_form( $cal ); ?>
                </div></div>
            </div>
            <?php
            return;
        }

        // حالت ویرایش: ساختار تب‌محور.
        $active_tab = sanitize_key( $_GET['ct'] ?? 'base' );
        $tabs = [
            'base'         => 'پایه و قیمت',
            'fields'       => 'فیلدهای مشتری',
            'confirmation' => 'تأییدیه‌ها',
            'refund'       => 'سیاست لغو',
            'notify'       => 'اطلاع‌رسانی',
            'schedule'     => 'زمان‌بندی',
        ];
        if ( in_array( (string) $cal->type, [ 'daily', 'hourly' ], true ) ) {
            $tabs['time_discount_preview'] = 'تخفیف زمانی';
        }
        if ( ! self::can_manage_notifications() ) {
            unset(
                $tabs['notify']
            );

            if ( $active_tab === 'notify' ) {
                $active_tab = 'base';
            }
        }
        if ( ! isset( $tabs[ $active_tab ] ) ) { $active_tab = 'base'; }

        $tab_url = function ( $t ) use ( $cal ) {
            return admin_url( 'admin.php?page=gfcb-settings&tab=calendars&view=edit&cal=' . (int) $cal->id . '&ct=' . $t );
        };
        ?>
        <div class="gfcb-cal-editor is-edit-view">
            <div class="gfcb-ed-head">
                <div class="gfcb-ed-crumb"><a href="<?php echo esc_url( $list_url ); ?>">تقویم‌ها</a><span>›</span><span class="gfcb-ed-crumb-cur"><?php echo esc_html( $cal->name ?: ( '#' . $cal->id ) ); ?></span></div>
                <div class="gfcb-ed-head-actions">
                    <a class="button gfcb-ed-back" href="<?php echo esc_url( $list_url ); ?>">‹ بازگشت به لیست</a>
                    <a class="button" href="<?php echo esc_url( add_query_arg( 'gfcb_preview', (int) $cal->id, home_url( '/' ) ) ); ?>" target="_blank" rel="noopener">پیش‌نمایش فرانت</a>
                </div>
            </div>
            <h2 class="gfcb-ed-title"><?php echo esc_html( $title ); ?></h2>

            <div class="gfcb-ed-tabs">
                <?php foreach ( $tabs as $key => $label ) : ?>
                    <a class="gfcb-ed-tab<?php echo $active_tab === $key ? ' active' : ''; ?>" href="<?php echo esc_url( $tab_url( $key ) ); ?>"><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </div>

            <div class="gfcb-ed-tabpanel">
                <?php
                if ( $active_tab === 'base' ) {
                    self::render_tab_base( $cal );
                } elseif ( $active_tab === 'fields' ) {
                    self::render_tab_fields( $cal );
                } elseif ( $active_tab === 'confirmation' ) {
                    self::render_tab_confirmation( $cal );
                } elseif ( $active_tab === 'refund' ) {
                    self::render_tab_refund_policy( $cal );
                } elseif ( $active_tab === 'notify' ) {
                    self::render_tab_notify( $cal );
                } elseif ( $active_tab === 'schedule' ) {
                    self::render_tab_schedule( $cal );
                } elseif ( $active_tab === 'time_discount_preview' ) {
                    self::render_tab_time_discount_preview( $cal );
                }
                ?>
            </div>
        </div>
        <?php
    }

    /** بازه‌های مستقل تخفیف زمانی در همان تنظیمات تقویم. */
    private static function time_discount_state( object $cal ): array|WP_Error {
        $raw = (string) ( $cal->extra_settings ?? '' );
        $extra = $raw === '' ? [] : json_decode( $raw, true );

        if ( ! is_array( $extra ) ) {
            return new WP_Error(
                'td_storage',
                'ساختار تنظیمات تقویم معتبر نیست.'
            );
        }

        $rules = $extra['time_discounts'] ?? [];
        $revision = $extra['time_discounts_revision'] ?? 0;

        if (
            ! is_array( $rules )
            || count( $rules ) > 50
            || ! is_int( $revision )
            || $revision < 0
            || $revision === PHP_INT_MAX
        ) {
            return new WP_Error(
                'td_storage',
                'فهرست یا نسخه بازه‌های تخفیف معتبر نیست.'
            );
        }

        foreach ( $rules as $id => $rule ) {
            if (
                ! is_string( $id )
                || ! preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                    $id
                )
                || ! is_array( $rule )
                || ( $rule['id'] ?? '' ) !== $id
                || ! in_array(
                    $rule['status'] ?? '',
                    [ 'active', 'inactive', 'draft' ],
                    true
                )
            ) {
                return new WP_Error(
                    'td_rule',
                    'یکی از بازه‌های ذخیره‌شده معتبر نیست؛ اطلاعات بازنویسی نشد.'
                );
            }
        }

        $check = GFCB_Pricing::quote_time_discount_items(
            $cal,
            [],
            array_values( $rules )
        );

        if ( is_wp_error( $check ) ) {
            return $check;
        }

        return [
            'rules' => $rules,
            'revision' => $revision,
        ];
    }

    private static function render_tab_time_discount_preview( object $cal ): void {
        if ( ! self::can_manage_calendars() ) {
            wp_die(
                'دسترسی مجاز نیست.',
                'خطا',
                [ 'response' => 403 ]
            );
        }

        if (
            ! in_array(
                (string) $cal->type,
                [ 'daily', 'hourly' ],
                true
            )
        ) {
            echo '<p>تخفیف زمانی فقط برای تقویم روزانه و ساعتی است.</p>';
            return;
        }

        $state = self::time_discount_state( $cal );

        if ( is_wp_error( $state ) ) {
            echo '<div class="notice notice-error inline"><p>'
                . esc_html( $state->get_error_message() )
                . '</p></div>';
            return;
        }

        echo '<div class="gfcb-panel"><div class="gfcb-panel-card">';
        echo '<h3>بازه‌های تخفیف زمانی</h3>';
        echo '<p>هر بازه مستقیماً ذخیره می‌شود. گزینه فعال، اعمال آن در محاسبات جدید را کنترل می‌کند. در هم‌پوشانی بازه‌ها، بیشترین درصد اعمال می‌شود؛ درصدها با هم جمع نمی‌شوند.</p>';

        if ( ( $_GET['td_saved'] ?? '' ) === '1' ) {
            echo '<div class="notice notice-success inline"><p>تغییرات ذخیره شد.</p></div>';
        }

        if ( count( $state['rules'] ) < 50 ) {
            echo '<details class="gfcb-cal-notify-options" open><summary>بازه جدید</summary>';

            self::render_time_discount_form(
                $cal,
                null,
                $state['revision']
            );

            echo '</details>';
        }

        foreach ( $state['rules'] as $rule ) {
            $weekday_labels = [];

            foreach ( $rule['weekdays'] as $weekday ) {
                $weekday_labels[] = GFCB_Jalali::$weekdays[ $weekday ];
            }

            $label = GFCB_Admin::greg_to_jalali_slash( $rule['from'] )
                . ' تا '
                . GFCB_Admin::greg_to_jalali_slash( $rule['to'] )
                . ' | '
                . (string) $rule['percent']
                . '٪ | '
                . (
                    $rule['status'] === 'active'
                        ? 'فعال'
                        : 'غیرفعال'
                )
                . ' | '
                . implode( '، ', $weekday_labels );

            if ( (string) $cal->type === 'hourly' ) {
                $label .= ' | '
                    . $rule['start']
                    . ' تا '
                    . $rule['end'];
            }

            echo '<details class="gfcb-cal-notify-options"><summary>'
                . esc_html( $label )
                . '</summary>';

            self::render_time_discount_form(
                $cal,
                $rule,
                $state['revision']
            );

            echo '</details>';
        }

        echo '</div></div>';
    }

    private static function render_time_discount_form(
        object $cal,
        ?array $rule,
        int $revision
    ): void {
        $existing = $rule !== null;
        $today = current_datetime()->setTime( 0, 0 );

        $rule = $rule ?? [
            'id' => wp_generate_uuid4(),
            'from' => $today->format( 'Y-m-d' ),
            'to' => $today->modify( '+6 days' )->format( 'Y-m-d' ),
            'weekdays' => range( 0, 6 ),
            'percent' => 10,
            'start' => sprintf( '%02d:00', (int) $cal->open_hour ),
            'end' => sprintf( '%02d:00', (int) $cal->close_hour ),
            'status' => 'inactive',
        ];

        echo '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field(
            'gfcb_save_time_discount_' . (int) $cal->id,
            'gfcb_td_nonce'
        );

        foreach (
            [
                'action' => 'gfcb_save_time_discount',
                'calendar_id' => (string) $cal->id,
                'td_type' => (string) $cal->type,
                'td_revision' => (string) $revision,
                'td_id' => $rule['id'],
            ]
            as $name => $value
        ) {
            echo '<input type="hidden" name="'
                . esc_attr( $name )
                . '" value="'
                . esc_attr( $value )
                . '">';
        }

        foreach (
            [
                'from' => 'از تاریخ شمسی',
                'to' => 'تا تاریخ شمسی',
            ]
            as $key => $label
        ) {
            echo '<label class="gfcb-field"><span>'
                . esc_html( $label )
                . '</span><input type="text" class="gfcb-jdate" readonly name="td_'
                . esc_attr( $key )
                . '" value="'
                . esc_attr(
                    GFCB_Admin::greg_to_jalali_slash(
                        $rule[ $key ]
                    )
                )
                . '"></label>';
        }

        echo '<fieldset><legend>روزهای هفته</legend><div class="gfcb-offdays">';

        foreach ( GFCB_Jalali::$weekdays as $day => $label ) {
            echo '<label class="gfcb-offday-chip"><input type="checkbox" name="td_weekdays[]" value="'
                . esc_attr( (string) $day )
                . '"'
                . checked(
                    in_array( $day, $rule['weekdays'], true ),
                    true,
                    false
                )
                . '><span>'
                . esc_html( $label )
                . '</span></label>';
        }

        echo '</div></fieldset>';

        echo '<label class="gfcb-field"><span>درصد تخفیف</span><input type="number" name="td_percent" min="0.01" max="99.99" step="0.01" required value="'
            . esc_attr( (string) $rule['percent'] )
            . '"></label>';

        if ( (string) $cal->type === 'hourly' ) {
            foreach (
                [
                    'start' => 'از ساعت؛ مانند 08:00',
                    'end' => 'تا ساعت؛ مانند 18:00 یا 24:00',
                ]
                as $key => $label
            ) {
                echo '<label class="gfcb-field"><span>'
                    . esc_html( $label )
                    . '</span><input type="text" dir="ltr" name="td_'
                    . esc_attr( $key )
                    . '" maxlength="5" required value="'
                    . esc_attr( $rule[ $key ] )
                    . '"></label>';
            }

            echo '<p>هر واحد ساعتی باید به‌طور کامل داخل بازه ساعت باشد تا تخفیف بگیرد.</p>';
        }

        echo '<label class="gfcb-check"><input type="checkbox" name="td_active" value="1"'
            . checked(
                $rule['status'] === 'active',
                true,
                false
            )
            . '>فعال باشد</label>';

        echo '<div class="gfcb-panel-actions"><button type="submit" class="button button-primary" name="td_operation" value="'
            . ( $existing ? 'update' : 'create' )
            . '">ذخیره بازه</button>';

        if ( $existing ) {
            echo '<button type="submit" class="button button-link-delete" name="td_operation" value="delete" formnovalidate onclick="return confirm(\'این بازه حذف شود؟\');">حذف بازه</button>';
        }

        echo '</div></form>';
    }

    public static function handle_save_time_discount(): void {
        if ( ! self::can_manage_calendars() ) {
            wp_die(
                'دسترسی مجاز نیست.',
                'خطا',
                [ 'response' => 403 ]
            );
        }

        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
            wp_die(
                'ذخیره فقط با POST مجاز است.',
                'خطا',
                [ 'response' => 405 ]
            );
        }

        $read = static function ( string $key ): string {
            $value = $_POST[ $key ] ?? '';

            if (
                ! is_string( $value )
                || strlen( $value ) > 100
            ) {
                throw new InvalidArgumentException(
                    'ساختار فرم معتبر نیست.'
                );
            }

            return sanitize_text_field(
                wp_unslash( $value )
            );
        };

        try {
            $raw_id = $read( 'calendar_id' );
            $id = absint( $raw_id );
            $raw_revision = $read( 'td_revision' );
            $expected = (int) $raw_revision;
            $rule_id = $read( 'td_id' );
            $operation = $read( 'td_operation' );
            $type = $read( 'td_type' );

            if (
                $id <= 0
                || (string) $id !== $raw_id
                || $expected < 0
                || (string) $expected !== $raw_revision
                || ! preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                    $rule_id
                )
                || ! in_array(
                    $operation,
                    [ 'create', 'update', 'delete' ],
                    true
                )
                || ! in_array(
                    $type,
                    [ 'daily', 'hourly' ],
                    true
                )
            ) {
                throw new InvalidArgumentException(
                    'شناسه، نسخه یا عملیات معتبر نیست.'
                );
            }
        } catch ( InvalidArgumentException $error ) {
            wp_die(
                esc_html( $error->getMessage() ),
                'خطا',
                [ 'response' => 400 ]
            );
        }

        check_admin_referer(
            'gfcb_save_time_discount_' . $id,
            'gfcb_td_nonce'
        );

        global $wpdb;

        $engine = GFCB_DB::assert_innodb_tables(
            [ GFCB_DB::calendars_table() ]
        );

        if ( is_wp_error( $engine ) ) {
            wp_die(
                esc_html( $engine->get_error_message() ),
                'خطا',
                [ 'response' => 409 ]
            );
        }

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            wp_die(
                'شروع تراکنش ناموفق بود.',
                'خطا',
                [ 'response' => 500 ]
            );
        }

        $failure = null;

        try {
            $cal = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT * FROM '
                        . GFCB_DB::calendars_table()
                        . ' WHERE id = %d FOR UPDATE',
                    $id
                )
            );

            if (
                ! $cal
                || $wpdb->last_error !== ''
                || (string) $cal->type !== $type
            ) {
                throw new RuntimeException(
                    'تقویم یافت نشد یا نوع آن تغییر کرده است.'
                );
            }

            $state = self::time_discount_state( $cal );

            if ( is_wp_error( $state ) ) {
                throw new RuntimeException(
                    $state->get_error_message()
                );
            }

            if ( $state['revision'] !== $expected ) {
                throw new RuntimeException(
                    'بازه‌ها تغییر کرده‌اند؛ صفحه را تازه و دوباره ذخیره کنید.'
                );
            }

            $rules = $state['rules'];
            $exists = array_key_exists( $rule_id, $rules );

            if (
                (
                    $operation === 'create'
                    && (
                        $exists
                        || count( $rules ) >= 50
                    )
                )
                || (
                    $operation !== 'create'
                    && ! $exists
                )
            ) {
                throw new RuntimeException(
                    'بازه تغییر کرده یا سقف ۵۰ بازه تکمیل شده است.'
                );
            }

            if ( $operation === 'delete' ) {
                unset( $rules[ $rule_id ] );
            } else {
                $parse_date = static function ( string $value ): string {
                    $value = GFCB_Admin::fa_to_en_digits( $value );

                    if (
                        ! preg_match(
                            '/^(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})$/D',
                            $value,
                            $m
                        )
                    ) {
                        throw new RuntimeException(
                            'تاریخ شمسی معتبر وارد کنید.'
                        );
                    }

                    $y = (int) $m[1];
                    $month = (int) $m[2];
                    $day = (int) $m[3];

                    if (
                        $y < 1300
                        || $y > 1600
                        || $month < 1
                        || $month > 12
                        || $day < 1
                        || $day > GFCB_Jalali::days_in_month(
                            $y,
                            $month
                        )
                    ) {
                        throw new RuntimeException(
                            'تاریخ شمسی معتبر نیست.'
                        );
                    }

                    [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian(
                        $y,
                        $month,
                        $day
                    );

                    if ( ! checkdate( $gm, $gd, $gy ) ) {
                        throw new RuntimeException(
                            'تاریخ معتبر نیست.'
                        );
                    }

                    return sprintf(
                        '%04d-%02d-%02d',
                        $gy,
                        $gm,
                        $gd
                    );
                };

                $days = $_POST['td_weekdays'] ?? [];

                if (
                    ! is_array( $days )
                    || $days === []
                    || count( $days ) > 7
                ) {
                    throw new RuntimeException(
                        'حداقل یک روز هفته انتخاب کنید.'
                    );
                }

                $weekdays = [];

                foreach ( $days as $day ) {
                    if (
                        ! is_string( $day )
                        || ! preg_match( '/^[0-6]$/D', $day )
                    ) {
                        throw new RuntimeException(
                            'روزهای هفته معتبر نیستند.'
                        );
                    }

                    $weekdays[] = (int) $day;
                }

                $percent = GFCB_Admin::fa_to_en_digits(
                    $read( 'td_percent' )
                );

                $active = $read( 'td_active' );

                if (
                    ! preg_match(
                        '/^[0-9]{1,2}(?:\.[0-9]{1,2})?$/D',
                        $percent
                    )
                    || ! in_array(
                        $active,
                        [ '', '1' ],
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'درصد یا وضعیت معتبر نیست.'
                    );
                }

                $now = current_time( 'mysql' );

                $entry = array_merge(
                    $exists ? $rules[ $rule_id ] : [],
                    [
                        'id' => $rule_id,
                        'calendar_type' => $type,
                        'from' => $parse_date(
                            $read( 'td_from' )
                        ),
                        'to' => $parse_date(
                            $read( 'td_to' )
                        ),
                        'weekdays' => array_values(
                            array_unique( $weekdays )
                        ),
                        'percent' => (float) $percent,
                        'start' => $type === 'hourly'
                            ? GFCB_Admin::fa_to_en_digits(
                                $read( 'td_start' )
                            )
                            : '',
                        'end' => $type === 'hourly'
                            ? GFCB_Admin::fa_to_en_digits(
                                $read( 'td_end' )
                            )
                            : '',
                        'status' => $active === '1'
                            ? 'active'
                            : 'inactive',
                        'created_by' => $exists
                            ? (
                                $rules[ $rule_id ]['created_by']
                                ?? get_current_user_id()
                            )
                            : get_current_user_id(),
                        'created_at' => $exists
                            ? (
                                $rules[ $rule_id ]['created_at']
                                ?? $now
                            )
                            : $now,
                        'updated_by' => get_current_user_id(),
                        'updated_at' => $now,
                    ]
                );

                $check = GFCB_Pricing::quote_time_discount_items(
                    $cal,
                    [],
                    [ $entry ]
                );

                if ( is_wp_error( $check ) ) {
                    throw new RuntimeException(
                        $check->get_error_message()
                    );
                }

                unset( $entry['preview_hash'] );

                $rules[ $rule_id ] = $entry;
            }

            if (
                ! GFCB_DB::save_extra_settings(
                    $id,
                    [
                        'time_discounts' => $rules,
                        'time_discounts_revision' => $expected + 1,
                    ]
                )
            ) {
                throw new RuntimeException(
                    'ذخیره بازه‌های تخفیف ناموفق بود.'
                );
            }

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException(
                    'ثبت نهایی تغییرات تأیید نشد.'
                );
            }
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' );
            $failure = $error->getMessage();
        } finally {
            GFCB_DB::flush_pricing_cache( $id );
        }

        if ( $failure !== null ) {
            wp_die(
                esc_html( $failure ),
                'خطا در ذخیره تخفیف زمانی',
                [
                    'response' => 409,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-settings',
                    'tab' => 'calendars',
                    'view' => 'edit',
                    'cal' => $id,
                    'ct' => 'time_discount_preview',
                    'td_saved' => '1',
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    /** تب فیلدهای مشتری. */
    private static function render_tab_fields( object $cal ): void {
        // فرم‌ساز فیلدهای مشتری (همان Field Designer موجود) را در یک فرم مستقل نمایش می‌دهیم.
        $ff = [];
        if ( ! empty( $cal->form_fields ) ) {
            $decoded = json_decode( (string) $cal->form_fields, true );
            if ( is_array( $decoded ) ) { $ff = $decoded; }
        }
        ?>
        <div class="gfcb-cal-form gfcb-cf gfcb-fields-only-form" data-id="<?php echo esc_attr( $cal->id ); ?>" data-is-new="0">
            <div class="gfcb-form-fields" data-fields="<?php echo esc_attr( wp_json_encode( $ff ) ); ?>">
                <h3>فیلدهای فرم مشتری</h3>
                <p class="gfcb-ff-hint">فیلدهایی که مشتری هنگام رزرو پر می‌کند. برای جای‌گذاری ویجت تقویم بین صفحات، فیلد «تقویم رزرو» را اضافه کنید.</p>
                <input type="hidden" class="gfcb-c-form-position" value="pages">
                <div class="gfcb-ff-list"></div>
                <p class="gfcb-ff-buttons">
                    <button type="button" class="button button-primary gfcb-ff-add">+ افزودن فیلد</button>
                    <button type="button" class="button gfcb-ff-defaults">افزودن پک اطلاعات فردی</button>
                </p>
            </div>
            <div class="gfcb-form-actions">
                <button type="button" class="gfcb-c-save-fields">ذخیره فیلدها</button>
            </div>
        </div>
        <?php
    }

    /** پیش‌فرض‌های تأییدیه‌ها (منتقل‌شده به GFCB_Confirmation). */
    public static function confirmation_defaults(): array {
        return GFCB_Confirmation::defaults();
    }

    /** تنظیمات تأییدیه یک تقویم (منتقل‌شده به GFCB_Confirmation). */
    public static function confirmation_settings(
        int $calendar_id
    ): array {
        return GFCB_Confirmation::settings( $calendar_id );
    }

    /** تب تأییدیه‌ها (صفحه‌ی نتیجه‌ی پرداخت) — مخصوص هر تقویم. */
    private static function render_tab_confirmation( object $cal ): void {
        $c = self::confirmation_settings(
            (int) $cal->id
        );
        ?>
        <div class="gfcb-conf-form" data-id="<?php echo esc_attr( $cal->id ); ?>">
            <h3>تأییدیه‌ها و صفحه‌ی نتیجه‌ی پرداخت</h3>
            <p class="gfcb-ff-hint">متن نمایش‌داده‌شده به کاربر پس از هر رویداد پرداخت را برای این تقویم تنظیم کنید. می‌توانید از placeholderها استفاده کنید.</p>

            <div class="gfcb-wz-grid gfcb-wz-toggles-row" style="grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;">
                <label class="gfcb-check gfcb-wz-card">
                    <input type="checkbox" class="gfcb-conf-has-booking" <?php checked( ! empty( $c['has_booking_number'] ) ); ?>>
                    این تقویم «شماره رزرو» داشته باشد
                </label>
                <label class="gfcb-check gfcb-wz-card">
                    <input type="checkbox" class="gfcb-conf-has-tracking" <?php checked( ! empty( $c['has_tracking_code'] ) ); ?>>
                    این تقویم «کد پیگیری» داشته باشد
                </label>
            </div>
            <p class="gfcb-wz-hint">فرمت شماره رزرو و کد پیگیری از پنل «شماره‌گذاری و کدها» خوانده می‌شود؛ اینجا فقط فعال/غیرفعال بودنشان برای این تقویم تعیین می‌شود.</p>

            <label>متن پرداخت موفق و تأیید خودکار</label>
            <textarea class="gfcb-conf-auto-success gfcb-var-target" rows="5"><?php echo esc_textarea( $c['auto_success_text'] ); ?></textarea>
            <p class="gfcb-ff-hint">این متن زمانی نمایش داده می‌شود که سفارش پس از پرداخت به‌صورت خودکار تأیید شده باشد.</p>

            <label>متن پرداخت موفق و انتظار تأیید مدیر</label>
            <textarea class="gfcb-conf-manual-pending gfcb-var-target" rows="5"><?php echo esc_textarea( $c['manual_pending_text'] ); ?></textarea>
            <p class="gfcb-ff-hint">این متن برای سفارش پرداخت‌شده‌ای نمایش داده می‌شود که هنوز مدیر آن را تأیید یا رد نکرده است.</p>

            <label>متن پرداخت ناموفق / انصراف</label>
            <textarea class="gfcb-conf-failed gfcb-var-target" rows="3"><?php echo esc_textarea( $c['failed_text'] ); ?></textarea>

            <label>متن پرداخت موفق ولی نیازمند بازپرداخت</label>
            <textarea class="gfcb-conf-refund gfcb-var-target" rows="3"><?php echo esc_textarea( $c['refund_text'] ); ?></textarea>

            <p class="gfcb-conf-tokens">روی هر متغیر کلیک کنید تا در آخرین کادر متنی درج شود:</p>
            <div class="gfcb-varpick-list" style="margin-bottom:12px;">
                <?php foreach ( [ '{name}','{booking_number}','{tracking_code}','{ref_id}','{calendar}','{amount}','{currency}','{email}','{mobile}' ] as $tag ) : ?>
                    <button type="button" class="button gfcb-var-btn" data-var="<?php echo esc_attr( $tag ); ?>"><code><?php echo esc_html( $tag ); ?></code></button>
                <?php endforeach; ?>
                <span class="description">برای فیلدهای فرم: <code>{field:کلید}</code> یا <code>{field_شناسه}</code></span>
            </div>

            <div class="gfcb-form-actions">
                <button type="button" class="gfcb-conf-save">ذخیره تأییدیه‌ها</button>
            </div>
        </div>
        <?php
    }

    public static function render_tab_refund_policy(
        object $cal,
        bool $finance_context = false
    ): void {
        if ( ! self::can_manage_calendars() ) {
            wp_die(
                'دسترسی مجاز نیست.',
                'دسترسی غیرمجاز',
                [ 'response' => 403 ]
            );
        }

        $calendar_id = (int) ( $cal->id ?? 0 );

        if ( $calendar_id <= 0 ) {
            wp_die(
                'شناسه تقویم معتبر نیست.',
                'درخواست نامعتبر',
                [ 'response' => 400 ]
            );
        }

        if ( ! $finance_context ) {
            $url = add_query_arg(
                [
                    'page' => 'gfcb-wallet',
                    'tab' => 'refund-policy',
                    'refund_calendar_id' => $calendar_id,
                ],
                admin_url( 'admin.php' )
            );

            echo '<div class="gfcb-panel-card"><h3>سیاست لغو و بازپرداخت</h3>';
            echo '<p>ویرایش سیاست این تقویم در بخش امور مالی انجام می‌شود.</p>';
            echo '<a class="button button-primary" href="'
                . esc_url( $url )
                . '">ویرایش سیاست</a></div>';

            return;
        }

        $settings = GFCB_Refund_Policy::settings(
            $calendar_id
        );

        $rules = GFCB_Refund_Policy::editor_rules(
            $settings
        );

        wp_enqueue_script(
            'gfcb-refund-editor',
            GFCB_URL . 'assets/js/gfcb-refund-editor.js',
            [],
            GFCB_VERSION,
            true
        );

        $render_row = static function (
            $index,
            array $rule
        ): void {
            printf(
                '<div class="gfcb-refund-rule" data-refund-row>'
                . '<label class="gfcb-field"><span>حداقل روز کامل مانده تا شروع</span>'
                . '<input type="number" name="refund_rules[%1$s][days]" min="0" max="365" step="1" value="%2$s" required></label>'
                . '<label class="gfcb-field"><span>درصد بازپرداخت نقدی</span>'
                . '<input type="number" name="refund_rules[%1$s][percent]" min="0" max="100" step="0.01" value="%3$s" required></label>'
                . '<button type="button" class="button" data-refund-remove>حذف پله</button>'
                . '</div>',
                esc_attr( (string) $index ),
                esc_attr( (string) ( $rule['days'] ?? '' ) ),
                esc_attr( (string) ( $rule['percent'] ?? '' ) )
            );
        };
        ?>
        <section class="gfcb-panel-card gfcb-refund-editor">
            <h2>
                سیاست تقویم:
                <?php echo esc_html( (string) $cal->name ); ?>
            </h2>

            <?php if ( ! empty( $_GET['refund_saved'] ) ) : ?>
                <div class="notice notice-success inline">
                    <p>سیاست چندپله‌ای ذخیره شد.</p>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $settings['_refund_invalid'] ) ) : ?>
                <div class="notice notice-error inline">
                    <p>قانون ذخیره‌شده معتبر نیست؛ پله‌ها را اصلاح و دوباره ذخیره کنید.</p>
                </div>
            <?php elseif ( (int) $settings['refund_policy_version'] !== 2 ) : ?>
                <div class="gfcb-refund-warning">
                    ردیف‌ها از قانون فعلی آماده شده‌اند. با ذخیره این فرم،
                    مدل چندپله‌ای برای درخواست‌های جدید فعال می‌شود.
                    در سیاست زمانی فعال جدید، پس از آخرین مهلت و از لحظه شروع رزرو مبلغی بازگشت نخواهد شد.
                    محاسبه ثبت‌شده تیکت‌های قبلی تغییر نمی‌کند.
                </div>
            <?php endif; ?>

            <form
                method="post"
                action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                data-gfcb-refund-editor
                data-refund-next="<?php echo esc_attr( (string) count( $rules ) ); ?>"
            >
                <?php
                wp_nonce_field(
                    'gfcb_save_refund_policy_' . $calendar_id,
                    'gfcb_refund_policy_nonce'
                );
                ?>

                <input type="hidden" name="action" value="gfcb_save_refund_policy">
                <input type="hidden" name="calendar_id" value="<?php echo esc_attr( (string) $calendar_id ); ?>">
                <input type="hidden" name="refund_policy_editor" value="3">

                <input type="hidden" name="refund_policy_enabled" value="1">

                <div class="gfcb-refund-warning">
                    ثبت درخواست پس از آخرین مهلت دارای بازپرداخت، حق بازگشت وجه ایجاد نمی‌کند.
                    تأخیر رسیدگی مدیر، حق ثبت‌شده درخواست معتبر قبلی را تغییر نمی‌دهد.
                </div>

                <p class="description">
                    روز کامل یعنی ۲۴ ساعت. پله‌ها هنگام ذخیره از مهلت بیشتر به کمتر مرتب می‌شوند.
                    روز صفر یعنی تا پیش از شروع رزرو.
                </p>

                <div class="gfcb-refund-rules" data-refund-rows>
                    <?php
                    foreach ( $rules as $index => $rule ) {
                        $render_row( $index, $rule );
                    }
                    ?>
                </div>

                <p class="gfcb-refund-warning" data-refund-empty <?php if ( $rules !== [] ) { echo 'hidden'; } ?>>
                    هیچ مهلت قابل بازپرداختی تعریف نشده است؛
                    برای درخواست‌های جدید مبلغی بازگشت نخواهد شد.
                </p>

                <p>
                    <button type="button" class="button" data-refund-add>
                        افزودن پله بازپرداخت
                    </button>
                </p>

                <p class="description">
                    فقط مهلت‌ها و درصدهای همین فرم ملاک‌اند. پس از پایان آخرین مهلت،
                    و از لحظه شروع رزرو، مبلغی بازگشت داده نمی‌شود.
                    حذف همه پله‌ها یعنی این تقویم برای درخواست‌های جدید بازپرداخت ندارد.
                </p>

                <template data-refund-template>
                    <?php
                    $render_row(
                        '__index__',
                        [
                            'days' => '',
                            'percent' => '',
                        ]
                    );
                    ?>
                </template>

                <input
                    type="hidden"
                    name="refund_rule_count"
                    value="<?php echo esc_attr( (string) count( $rules ) ); ?>"
                >

                <?php submit_button( 'ذخیره سیاست این تقویم' ); ?>
            </form>
        </section>
        <?php
    }

    public static function handle_save_refund_policy(): void {
        if ( ! self::can_manage_calendars() ) {
            wp_die(
                'دسترسی مجاز نیست.',
                'دسترسی غیرمجاز',
                [ 'response' => 403 ]
            );
        }

        if (
            strtoupper(
                (string) (
                    $_SERVER['REQUEST_METHOD'] ?? ''
                )
            ) !== 'POST'
        ) {
            wp_die(
                'ذخیره سیاست فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [ 'response' => 405 ]
            );
        }

        $raw_id = $_POST['calendar_id'] ?? '';

        if (
            ! is_string( $raw_id )
            || ! preg_match(
                '/^[1-9][0-9]*$/D',
                $raw_id
            )
        ) {
            wp_die(
                'شناسه تقویم معتبر نیست.',
                'درخواست نامعتبر',
                [ 'response' => 400 ]
            );
        }

        $calendar_id = (int) $raw_id;

        check_admin_referer(
            'gfcb_save_refund_policy_' . $calendar_id,
            'gfcb_refund_policy_nonce'
        );

        if (
            ! GFCB_DB::get_calendar(
                $calendar_id
            )
        ) {
            wp_die(
                'تقویم یافت نشد؛ سیاستی ذخیره نشد.',
                'تقویم نامعتبر',
                [ 'response' => 404 ]
            );
        }

        if (
            ( $_POST['refund_policy_enabled'] ?? '' )
            !== '1'
        ) {
            wp_die(
                'فرم سیاست قدیمی یا نامعتبر است؛ صفحه را تازه کنید. تغییری ذخیره نشد.',
                'فرم نامعتبر',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        if (
            ( $_POST['refund_policy_editor'] ?? '' ) !== '3'
        ) {
            wp_die(
                'این فرم قدیمی است؛ صفحه سیاست را تازه کنید. تغییری ذخیره نشد.',
                'فرم قدیمی',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $raw_rules = $_POST['refund_rules'] ?? [];
        $raw_count = $_POST['refund_rule_count'] ?? '';

        if (
            ! is_array( $raw_rules )
            || ! is_string( $raw_count )
            || ! preg_match( '/^[0-9]{1,3}$/D', $raw_count )
            || (int) $raw_count !== count( $raw_rules )
        ) {
            wp_die(
                'همه ردیف‌های فرم دریافت نشده‌اند؛ صفحه را تازه و دوباره تلاش کنید. تغییری ذخیره نشد.',
                'فرم ناقص',
                [ 'response' => 400, 'back_link' => true ]
            );
        }

        $rules = GFCB_Refund_Policy::validate_rules(
            wp_unslash( $raw_rules )
        );

        if ( is_wp_error( $rules ) ) {
            wp_die(
                esc_html( $rules->get_error_message() ),
                'پله نامعتبر',
                [ 'response' => 400, 'back_link' => true ]
            );
        }

        $settings = [
            'refund_policy_enabled' => 1,
            'refund_policy_version' => 2,
            'refund_rules' => $rules,
        ];

        if (
            ! GFCB_DB::save_extra_settings(
                $calendar_id,
                $settings
            )
        ) {
            wp_die(
                'ذخیره سیاست تأیید نشد؛ صفحه را تازه و مقادیر ثبت‌شده را بررسی کنید.',
                'خطای ذخیره',
                [
                    'response' => 500,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-wallet',
                    'tab' => 'refund-policy',
                    'refund_calendar_id' => $calendar_id,
                    'refund_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function ajax_save_confirmation(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'code'    => 'forbidden',
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }
        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id || ! GFCB_DB::get_calendar( $id ) ) {
            wp_send_json_error( [ 'message' => 'تقویم یافت نشد.' ] );
        }

        $auto_success_text = sanitize_textarea_field(
            wp_unslash(
                $_POST['auto_success_text'] ?? ''
            )
        );

        $manual_pending_text = sanitize_textarea_field(
            wp_unslash(
                $_POST['manual_pending_text'] ?? ''
            )
        );

        $failed_text = sanitize_textarea_field(
            wp_unslash(
                $_POST['failed_text'] ?? ''
            )
        );

        $refund_text = sanitize_textarea_field(
            wp_unslash(
                $_POST['refund_text'] ?? ''
            )
        );

        $defaults = self::confirmation_defaults();

        $conf = [
            'has_booking_number' => ! empty(
                $_POST['has_booking_number']
            ) ? 1 : 0,

            'has_tracking_code' => ! empty(
                $_POST['has_tracking_code']
            ) ? 1 : 0,

            'auto_success_text' => $auto_success_text !== ''
                ? $auto_success_text
                : $defaults['auto_success_text'],

            'manual_pending_text' => $manual_pending_text !== ''
                ? $manual_pending_text
                : $defaults['manual_pending_text'],

            'failed_text' => $failed_text !== ''
                ? $failed_text
                : $defaults['failed_text'],

            'refund_text' => $refund_text !== ''
                ? $refund_text
                : $defaults['refund_text'],
        ];

        /*
         * کلید قدیمی برای سازگاری با نسخه‌های قبل حفظ می‌شود.
         */
        $conf['success_text'] = $conf['auto_success_text'];

        $saved = GFCB_DB::save_extra_settings(
            $id,
            [
                'confirmation' => $conf,
            ]
        );

        if ( ! $saved ) {
            wp_send_json_error(
                [
                    'code'    => 'confirmation_save_failed',
                    'message' => 'ذخیره تنظیمات تأییدیه ناموفق بود.',
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'message' => 'تأییدیه‌ها ذخیره شد.',
            ]
        );
    }


    /* ============================================================
       تب اطلاع‌رسانی هر تقویم (بازنویسی نسل ۶ — مشتری + مدیر مالی)
       ذخیره در extra_settings['notify_v2'] از طریق admin-post.
       ============================================================ */
    private static function render_tab_notify( object $cal ): void {
        $cal_id = (int) $cal->id;
        $labels = GFCB_Notify::workflow_event_labels();
        $groups = GFCB_Notify::workflow_event_groups(
            GFCB_Order::approval_mode( $cal_id )
        );
        $defs = GFCB_Notify::event_defs();

        $saved_extra = GFCB_DB::get_extra_settings( $cal_id );
        $field_map = is_array( $saved_extra['notify_field_map'] ?? null )
            ? $saved_extra['notify_field_map']
            : [];

        $email_field_key = sanitize_key( $field_map['email'] ?? '' );
        $mobile_field_key = sanitize_key( $field_map['mobile'] ?? '' );

        $form_fields = [];

        if ( ! empty( $cal->form_fields ) ) {
            $decoded = json_decode( (string) $cal->form_fields, true );

            if ( is_array( $decoded ) ) {
                $form_fields = GFCB_DB::sanitize_form_fields( $decoded );
            }
        }

        $email_candidates = [];
        $mobile_candidates = [];

        foreach ( $form_fields as $field ) {
            $key = sanitize_key( $field['key'] ?? '' );

            if ( $key === '' ) {
                continue;
            }

            $type = $field['type'] ?? '';
            $label = $field['label'] ?? $key;
            $system = $field['system'] ?? '';

            if ( $type === 'email' || $system === 'email' ) {
                $email_candidates[ $key ] = $label;
            }

            if (
                in_array( $type, [ 'tel', 'phone_verified' ], true )
                || in_array( $system, [ 'phone', 'mobile' ], true )
            ) {
                $mobile_candidates[ $key ] = $label;
            }
        }

        $editor_events = [];

        foreach ( $groups as $group ) {
            foreach ( (array) ( $group['events'] ?? [] ) as $event ) {
                if (
                    ! isset( $labels[ $event ] )
                    || in_array(
                        $event,
                        [
                            'customer_request_created',
                            'customer_request_reviewed',
                        ],
                        true
                    )
                ) {
                    continue;
                }

                $editor_events[ $event ] = [
                    'label' => $labels[ $event ],
                    'group' => (string) ( $group['label'] ?? '' ),
                    'config' => GFCB_Notify::calendar_event_cfg(
                        $cal_id,
                        $event
                    ),
                ];
            }
        }

        if ( $editor_events === [] ) {
            echo '<p>رویدادی برای تنظیم اطلاع‌رسانی وجود ندارد.</p>';
            return;
        }

        $raw_active = $_GET['gfcb_active_notice'] ?? '';
        $active_event = is_string( $raw_active )
            ? sanitize_key( wp_unslash( $raw_active ) )
            : '';

        if ( ! isset( $editor_events[ $active_event ] ) ) {
            $active_event = (string) array_key_first( $editor_events );
        }

        $contacts = GFCB_Notify::settings();
        $settings_url = add_query_arg(
            [
                'page' => 'gfcb-config',
                'tab' => 'notify',
            ],
            admin_url( 'admin.php' )
        );

        $support_url = add_query_arg(
            [
                'page' => 'gfcb-tickets',
                'tab' => 'notifications',
            ],
            admin_url( 'admin.php' )
        );

        $audiences = [
            'customer' => 'مشتری',
            'calendar_admin' => 'مدیرکل',
        ];

        $prefix = 'gfcb-calendar-notice-' . $cal_id . '-';
        ?>
        <?php if ( isset( $_GET['gfcb_notify_saved'] ) ) : ?>
            <div class="notice notice-success is-dismissible">
                <p>اطلاع‌رسانی این تقویم ذخیره شد.</p>
            </div>
        <?php endif; ?>

        <form
            method="post"
            action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
            class="gfcb-cal-notify-form gfcb-notice-builder"
            data-gfcb-notice-group
            data-calendar-notices
            data-active="<?php echo esc_attr( $active_event ); ?>"
        >
            <?php wp_nonce_field( 'gfcb_save_cal_notify', 'gfcb_cal_notify_nonce' ); ?>
            <input type="hidden" name="action" value="gfcb_save_cal_notify">
            <input type="hidden" name="id" value="<?php echo esc_attr( $cal_id ); ?>">
            <input
                type="hidden"
                name="gfcb_active_notice"
                value="<?php echo esc_attr( $active_event ); ?>"
            >

            <header class="gfcb-notice-heading">
                <div>
                    <h2>اطلاع‌رسانی این تقویم</h2>
                    <p>یک رویداد را انتخاب کنید و کانال‌های مشتری و مدیرکل را تنظیم کنید. انتخاب تب، ارسال را فعال نمی‌کند.</p>
                </div>
                <span class="gfcb-notice-dirty" hidden>تغییرات ذخیره نشده</span>
            </header>

            <details class="gfcb-cal-notify-options">
                <summary>منبع اطلاعات مشتری و گیرندگان مدیرکل</summary>

                <div class="gfcb-cal-notify-contact-grid">
                    <label class="gfcb-field">
                        <span>فیلد ایمیل مشتری</span>
                        <select name="notify_field_map[email]">
                            <option value="">پیش‌فرض؛ ایمیل ثبت‌شده در رزرو</option>
                            <?php foreach ( $email_candidates as $key => $caption ) : ?>
                                <option
                                    value="<?php echo esc_attr( $key ); ?>"
                                    <?php selected( $email_field_key, $key ); ?>
                                ><?php echo esc_html( $caption ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="gfcb-field">
                        <span>فیلد موبایل مشتری</span>
                        <select name="notify_field_map[mobile]">
                            <option value="">پیش‌فرض؛ موبایل ثبت‌شده در رزرو</option>
                            <?php foreach ( $mobile_candidates as $key => $caption ) : ?>
                                <option
                                    value="<?php echo esc_attr( $key ); ?>"
                                    <?php selected( $mobile_field_key, $key ); ?>
                                ><?php echo esc_html( $caption ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <p class="gfcb-cal-notify-contact-info">
                    مدیرکل:
                    <bdi><?php echo esc_html( (string) ( $contacts['admin_email'] ?? '' ) ); ?></bdi>
                    |
                    <bdi><?php echo esc_html( (string) ( $contacts['admin_mobile'] ?? '' ) ); ?></bdi>
                </p>

                <a href="<?php echo esc_url( $settings_url ); ?>">ویرایش گیرندگان در تنظیمات اصلی</a>
            </details>

            <p class="gfcb-cal-notify-support-link">
                اطلاع‌رسانی تیکت‌ها و درخواست‌های مشتری از
                <a href="<?php echo esc_url( $support_url ); ?>">تنظیمات همگانی پشتیبانی</a>
                مدیریت می‌شود.
            </p>

            <div class="gfcb-cal-notify-layout">
                <div
                    class="gfcb-notice-tabs"
                    role="tablist"
                    aria-label="رویدادهای اطلاع‌رسانی"
                    aria-orientation="vertical"
                >
                    <?php foreach ( $editor_events as $event => $entry ) : ?>
                        <?php
                        $active_count = 0;

                        foreach ( $audiences as $aud => $caption ) {
                            foreach ( [ 'email', 'sms' ] as $channel ) {
                                if ( ! empty( $entry['config'][ $aud ][ $channel . '_enabled' ] ) ) {
                                    $active_count++;
                                }
                            }
                        }
                        ?>
                        <button
                            type="button"
                            role="tab"
                            data-notice-tab="<?php echo esc_attr( $event ); ?>"
                            id="<?php echo esc_attr( $prefix . $event . '-tab' ); ?>"
                            aria-controls="<?php echo esc_attr( $prefix . $event . '-panel' ); ?>"
                            aria-selected="<?php echo $event === $active_event ? 'true' : 'false'; ?>"
                            tabindex="<?php echo $event === $active_event ? '0' : '-1'; ?>"
                        >
                            <span>
                                <small><?php echo esc_html( $entry['group'] ); ?></small>
                                <strong><?php echo esc_html( $entry['label'] ); ?></strong>
                            </span>
                            <span data-notice-state>
                                <?php
                                echo esc_html(
                                    $active_count > 0
                                        ? number_format_i18n( $active_count ) . ' کانال فعال'
                                        : 'خاموش'
                                );
                                ?>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="gfcb-cal-notify-panels">
                    <?php foreach ( $editor_events as $event => $entry ) : ?>
                        <section
                            class="gfcb-notice-panel"
                            role="tabpanel"
                            tabindex="0"
                            data-notice-panel="<?php echo esc_attr( $event ); ?>"
                            id="<?php echo esc_attr( $prefix . $event . '-panel' ); ?>"
                            aria-labelledby="<?php echo esc_attr( $prefix . $event . '-tab' ); ?>"
                        >
                            <h3><?php echo esc_html( $entry['label'] ); ?></h3>

                            <?php foreach ( $audiences as $aud => $caption ) : ?>
                                <?php
                                $cfg = (array) ( $entry['config'][ $aud ] ?? [] );
                                $definition = (array) ( $defs[ $event ][ $aud ] ?? [] );
                                $base = 'ntf[' . $aud . '][' . $event . ']';
                                ?>
                                <fieldset class="gfcb-cal-notify-recipient">
                                    <legend><?php echo esc_html( $caption ); ?></legend>
                                    <input
                                        type="hidden"
                                        name="<?php echo esc_attr( $base . '[present]' ); ?>"
                                        value="1"
                                    >

                                    <div class="gfcb-notice-channels">
                                        <?php foreach ( [ 'email' => 'ایمیل', 'sms' => 'پیامک الگویی' ] as $channel => $channel_label ) : ?>
                                            <section
                                                class="gfcb-notice-channel"
                                                data-notice-channel="<?php echo esc_attr( $channel ); ?>"
                                            >
                                                <header>
                                                    <h4><?php echo esc_html( $channel_label ); ?></h4>
                                                    <label class="gfcb-notice-switch">
                                                        <input
                                                            type="checkbox"
                                                            data-notice-enable
                                                            name="<?php echo esc_attr( $base . '[' . $channel . '_enabled]' ); ?>"
                                                            value="1"
                                                            <?php checked( ! empty( $cfg[ $channel . '_enabled' ] ) ); ?>
                                                        >
                                                        فعال
                                                    </label>
                                                </header>

                                                <div class="gfcb-notice-fields" data-notice-fields>
                                                    <?php
                                                    $fields = $channel === 'email'
                                                        ? [
                                                            'email_subject' => 'موضوع ایمیل',
                                                            'email_body' => 'متن ایمیل',
                                                        ]
                                                        : [
                                                            'sms_pattern_id' => 'شناسه الگو',
                                                            'sms_pattern_vars' => 'متغیرهای الگو به‌ترتیب، با جداکننده ;',
                                                        ];
                                                    ?>

                                                    <?php foreach ( $fields as $key => $field_label ) : ?>
                                                        <label class="gfcb-field">
                                                            <span><?php echo esc_html( $field_label ); ?></span>

                                                            <?php if ( $key === 'email_body' ) : ?>
                                                                <textarea
                                                                    class="gfcb-var-target"
                                                                    rows="6"
                                                                    name="<?php echo esc_attr( $base . '[' . $key . ']' ); ?>"
                                                                ><?php echo esc_textarea( (string) ( $cfg[ $key ] ?? '' ) ); ?></textarea>
                                                            <?php else : ?>
                                                                <input
                                                                    type="text"
                                                                    class="<?php echo $key === 'sms_pattern_id' ? '' : 'gfcb-var-target'; ?>"
                                                                    name="<?php echo esc_attr( $base . '[' . $key . ']' ); ?>"
                                                                    value="<?php echo esc_attr( (string) ( $cfg[ $key ] ?? '' ) ); ?>"
                                                                    <?php if ( $channel === 'sms' ) : ?>dir="ltr"<?php endif; ?>
                                                                >
                                                            <?php endif; ?>
                                                        </label>
                                                    <?php endforeach; ?>

                                                    <?php if ( $channel === 'sms' && ! empty( $definition['sms_help'] ) ) : ?>
                                                        <details class="gfcb-cal-notify-sample">
                                                            <summary>راهنمای الگوی این رویداد</summary>
                                                            <pre class="gfcb-sms-help"><?php echo esc_html( (string) $definition['sms_help'] ); ?></pre>
                                                        </details>
                                                    <?php endif; ?>
                                                </div>
                                            </section>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                            <?php endforeach; ?>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>

            <details class="gfcb-notice-help">
                <summary>متغیرهای قابل درج و راهنمای استفاده</summary>
                <p>ابتدا داخل فیلد موردنظر کلیک کنید و سپس متغیر را انتخاب کنید. درج متغیر در فیلدهای تب فعال انجام می‌شود.</p>

                <div class="gfcb-varpick-list">
                    <?php foreach ( GFCB_Notify::base_tags() as $tag => $tag_label ) : ?>
                        <button
                            type="button"
                            class="button gfcb-var-btn"
                            data-var="<?php echo esc_attr( $tag ); ?>"
                        >
                            <?php echo esc_html( $tag_label ); ?>
                            <code><?php echo esc_html( $tag ); ?></code>
                        </button>
                    <?php endforeach; ?>
                </div>

                <p>فیلدهای فرم: <code>{field:کلید}</code> یا <code>{field_شناسه}</code></p>
            </details>

            <div class="gfcb-notice-actions">
                <span>همه رویدادهای این تقویم با هم ذخیره می‌شوند؛ تغییر تب، ذخیره‌سازی نیست.</span>
                <?php submit_button( 'ذخیره همه تنظیمات این تقویم', 'primary', 'submit', false ); ?>
            </div>

            <input type="hidden" name="gfcb_cal_notify_complete" value="1">
        </form>
        <?php
    }

    /** ذخیره‌ی اطلاع‌رسانی هر تقویم (admin-post) در notify_v2. */
    public static function handle_save_cal_notify(): void {
        if ( ! self::can_manage_notifications() ) {
            wp_die(
                'شما اجازه مدیریت اطلاع‌رسانی این تقویم را ندارید.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }

        if ( ! self::can_manage_calendars() ) {
            wp_die(
                'شما اجازه دسترسی به تنظیمات این تقویم را ندارید.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }

        check_admin_referer(
            'gfcb_save_cal_notify',
            'gfcb_cal_notify_nonce'
        );

        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id || ! GFCB_DB::get_calendar( $id ) ) { wp_die( 'تقویم یافت نشد.' ); }

        if (
            ( $_POST['gfcb_cal_notify_complete'] ?? null )
            !== '1'
        ) {
            wp_die(
                'فرم قدیمی یا ناقص است؛ صفحه را تازه کنید. هیچ تنظیمی ذخیره نشد.'
            );
        }

        $raw = (
            isset( $_POST['ntf'] )
            && is_array( $_POST['ntf'] )
        )
            ? wp_unslash( $_POST['ntf'] )
            : [];

        $editable_events = [];

        foreach (
            GFCB_Notify::workflow_event_groups(
                GFCB_Order::approval_mode( $id )
            )
            as $group
        ) {
            $editable_events = array_merge(
                $editable_events,
                $group['events']
            );
        }

        $editable_events = array_values(
            array_unique( $editable_events )
        );

        foreach ( $editable_events as $event ) {
            foreach ( [ 'customer', 'calendar_admin' ] as $audience ) {
                $submitted = $raw[ $audience ][ $event ] ?? null;

                if (
                    ! is_array( $submitted )
                    || ( $submitted['present'] ?? null ) !== '1'
                ) {
                    wp_die(
                        'بخشی از تنظیمات رویدادها ارسال نشده است؛ هیچ تنظیمی ذخیره نشد.'
                    );
                }

                foreach (
                    [
                        'email_subject',
                        'email_body',
                        'sms_pattern_id',
                        'sms_pattern_vars',
                    ]
                    as $field
                ) {
                    if ( ! is_string( $submitted[ $field ] ?? null ) ) {
                        wp_die(
                            'ساختار قالب اطلاع‌رسانی معتبر نیست؛ هیچ تنظیمی ذخیره نشد.'
                        );
                    }
                }

                foreach ( [ 'email_enabled', 'sms_enabled' ] as $field ) {
                    if (
                        array_key_exists( $field, $submitted )
                        && $submitted[ $field ] !== '1'
                    ) {
                        wp_die(
                            'مقدار فعال‌بودن کانال معتبر نیست؛ هیچ تنظیمی ذخیره نشد.'
                        );
                    }
                }
            }
        }

        $current_extra = GFCB_DB::get_extra_settings(
            $id
        );

        /*
         * تنظیمات ذخیره‌شده‌ی رویدادهایی که در این فرم نیستند حفظ می‌شوند.
         */
        $out = is_array(
            $current_extra['notify_v2'] ?? null
        )
            ? $current_extra['notify_v2']
            : [];


        foreach ( $editable_events as $ev ) {

            foreach (
                [
                    'customer',
                    'calendar_admin',
                ]
                as $aud
            ) {
                /*
                 * اگر Event یا Audience واقعاً در فرم ارسال نشده باشد،
                 * تنظیمات ذخیره‌شده قبلی آن نباید پاک شوند.
                 */
                if (
                    ! isset(
                        $raw[ $aud ]
                    )
                    || ! is_array(
                        $raw[ $aud ]
                    )
                    || ! array_key_exists(
                        $ev,
                        $raw[ $aud ]
                    )
                    || ! is_array(
                        $raw[ $aud ][ $ev ]
                    )
                ) {
                    continue;
                }

                $r = $raw[ $aud ][ $ev ];

                $row = [
                    'enabled' => (
                        ! empty( $r['email_enabled'] )
                        || ! empty( $r['sms_enabled'] )
                    ) ? 1 : 0,

                    'email_enabled' => ! empty(
                        $r['email_enabled']
                    ) ? 1 : 0,

                    'sms_enabled' => ! empty(
                        $r['sms_enabled']
                    ) ? 1 : 0,

                    'email_subject' => trim(
                        sanitize_text_field(
                            (string) (
                                $r['email_subject']
                                ?? ''
                            )
                        )
                    ),

                    'email_body' => trim(
                        sanitize_textarea_field(
                            (string) (
                                $r['email_body']
                                ?? ''
                            )
                        )
                    ),

                    'sms_pattern_id' => trim(
                        sanitize_text_field(
                            (string) (
                                $r['sms_pattern_id']
                                ?? ''
                            )
                        )
                    ),

                    'sms_pattern_vars' => trim(
                        sanitize_text_field(
                            (string) (
                                $r['sms_pattern_vars']
                                ?? ''
                            )
                        )
                    ),
                ];


                $out[ $ev ][ $aud ] = $row;
            }
        }

        $raw_map = ( isset( $_POST['notify_field_map'] ) && is_array( $_POST['notify_field_map'] ) )
            ? wp_unslash( $_POST['notify_field_map'] ) : [];
        $notify_field_map = [
            'email'  => sanitize_key( $raw_map['email'] ?? '' ),
            'mobile' => sanitize_key( $raw_map['mobile'] ?? '' ),
        ];

        $saved = GFCB_DB::save_extra_settings(
            $id,
            [
                'notify_v2'        => $out,
                'notify_field_map' => $notify_field_map,
            ]
        );

        if ( ! $saved ) {
            wp_die(
                'ذخیره تنظیمات اطلاع‌رسانی این تقویم ناموفق بود.',
                'خطای ذخیره تنظیمات',
                [
                    'response'  => 500,
                    'back_link' => true,
                ]
            );
        }

        /*
         * Read-back Validation:
         * فقط موفقیت UPDATE کافی نیست؛ مقادیر Pattern ارسال‌شده نیز
         * باید عیناً از دیتابیس قابل خواندن باشند.
         */
        $stored_extra = GFCB_DB::get_extra_settings(
            $id
        );

        $stored_notify = is_array(
            $stored_extra['notify_v2']
            ?? null
        )
            ? $stored_extra['notify_v2']
            : [];

        foreach (
            [
                'customer',
                'calendar_admin',
            ]
            as $aud
        ) {
            foreach (
                is_array(
                    $raw[ $aud ]
                    ?? null
                )
                    ? $raw[ $aud ]
                    : []
                as $event => $submitted_event
            ) {
                if ( ! is_array( $submitted_event ) ) {
                    continue;
                }

                $event = sanitize_key(
                    (string) $event
                );

                if (
                    ! in_array(
                        $event,
                        $editable_events,
                        true
                    )
                ) {
                    continue;
                }

                $expected_pattern_id = trim(
                    sanitize_text_field(
                        (string) (
                            $submitted_event['sms_pattern_id']
                            ?? ''
                        )
                    )
                );

                $stored_pattern_id = trim(
                    (string) (
                        $stored_notify[ $event ][ $aud ]['sms_pattern_id']
                        ?? ''
                    )
                );

                if (
                    $expected_pattern_id
                    !== $stored_pattern_id
                ) {
                    wp_die(
                        sprintf(
                            'شناسه الگوی رویداد «%s» برای مخاطب «%s» به‌درستی ذخیره نشد.',
                            esc_html(
                                GFCB_Notify::workflow_event_labels()[ $event ]
                                ?? $event
                            ),
                            $aud === 'customer'
                                ? 'مشتری'
                                : 'مدیر مالی'
                        ),
                        'خطای اعتبارسنجی ذخیره',
                        [
                            'response'  => 500,
                            'back_link' => true,
                        ]
                    );
                }
            }
        }

        $raw_active = $_POST['gfcb_active_notice'] ?? '';
        $active_notice = is_string( $raw_active )
            ? sanitize_key( wp_unslash( $raw_active ) )
            : '';

        if ( ! in_array( $active_notice, $editable_events, true ) ) {
            $active_notice = (string) ( $editable_events[0] ?? '' );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-settings',
                    'tab' => 'calendars',
                    'view' => 'edit',
                    'cal' => $id,
                    'ct' => 'notify',
                    'gfcb_notify_saved' => 1,
                    'gfcb_active_notice' => $active_notice,
                ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /** تب زمان‌بندی و محدودیت‌های ثبت رزرو — مخصوص هر تقویم. */
    private static function render_tab_schedule( object $cal ): void {
        $saved = GFCB_DB::get_extra_settings( (int) $cal->id );
        $sc = is_array( $saved['schedule'] ?? null ) ? $saved['schedule'] : [];

        $open_from_j  = ! empty( $sc['open_from'] ) ? GFCB_Admin::greg_to_jalali_slash( $sc['open_from'] ) : '';
        $open_until_j = ! empty( $sc['open_until'] ) ? GFCB_Admin::greg_to_jalali_slash( $sc['open_until'] ) : '';
        $closed_msg   = $sc['closed_message'] ?? 'مهلت ثبت رزرو برای این تقویم به پایان رسیده است.';
        $notyet_msg   = $sc['notyet_message'] ?? 'ثبت رزرو برای این تقویم هنوز آغاز نشده است.';
        $max_total    = isset( $sc['max_total'] ) ? (int) $sc['max_total'] : 0;
        $full_msg     = $sc['full_message'] ?? 'ظرفیت کل این تقویم تکمیل شده است.';
        ?>
        <div class="gfcb-sched-form" data-id="<?php echo esc_attr( $cal->id ); ?>">
            <h3>زمان‌بندی و محدودیت‌های ثبت رزرو</h3>
            <p class="gfcb-ff-hint">بازه‌ی مجاز برای ثبت رزرو و سقف کل رزروها را برای این تقویم تعیین کنید. خالی گذاشتن هر مورد = بدون محدودیت.</p>

            <div class="gfcb-wz-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;">
                <div class="gfcb-wz-card">
                    <label>ثبت رزرو از تاریخ (شمسی)</label>
                    <input type="text" class="gfcb-sc-from gfcb-jdate" readonly value="<?php echo esc_attr( $open_from_j ); ?>" placeholder="بدون محدودیت" style="direction:ltr;text-align:left;cursor:pointer;">
                </div>
                <div class="gfcb-wz-card">
                    <label>ثبت رزرو تا تاریخ (شمسی)</label>
                    <input type="text" class="gfcb-sc-until gfcb-jdate" readonly value="<?php echo esc_attr( $open_until_j ); ?>" placeholder="بدون محدودیت" style="direction:ltr;text-align:left;cursor:pointer;">
                </div>
            </div>

            <label>پیام «هنوز آغاز نشده» (قبل از تاریخ شروع)</label>
            <textarea class="gfcb-sc-notyet" rows="2"><?php echo esc_textarea( $notyet_msg ); ?></textarea>

            <label>پیام «مهلت تمام شد» (بعد از تاریخ پایان)</label>
            <textarea class="gfcb-sc-closed" rows="2"><?php echo esc_textarea( $closed_msg ); ?></textarea>

            <div class="gfcb-wz-card" style="margin-top:16px;">
                <label>سقف کل رزروهای قطعی این تقویم (۰ = نامحدود)</label>
                <input type="number" class="gfcb-sc-max" min="0" step="1" value="<?php echo esc_attr( $max_total ); ?>">
            </div>

            <label>پیام «ظرفیت کل تکمیل شد»</label>
            <textarea class="gfcb-sc-full" rows="2"><?php echo esc_textarea( $full_msg ); ?></textarea>

            <div class="gfcb-form-actions">
                <button type="button" class="gfcb-sched-save">ذخیره زمان‌بندی</button>
                <button type="button" class="gfcb-apply-official" data-id="<?php echo esc_attr( $cal->id ); ?>">اعمال تعطیلی‌های رسمی روی این تقویم</button>
            </div>
        </div>
        <?php
    }

    public static function ajax_save_schedule(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'code'    => 'forbidden',
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }
        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id || ! GFCB_DB::get_calendar( $id ) ) {
            wp_send_json_error( [ 'message' => 'تقویم یافت نشد.' ] );
        }

        // تبدیل تاریخ‌های شمسی به میلادی.
        $to_greg = function ( $j ) {
            $j = GFCB_Admin::fa_to_en_digits( sanitize_text_field( (string) $j ) );
            if ( preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $j, $m ) ) {
                [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian( (int) $m[1], (int) $m[2], (int) $m[3] );
                return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
            }
            return '';
        };

        $sc = [
            'open_from'      => $to_greg( $_POST['from'] ?? '' ),
            'open_until'     => $to_greg( $_POST['until'] ?? '' ),
            'notyet_message' => sanitize_textarea_field( wp_unslash( $_POST['notyet_message'] ?? '' ) ),
            'closed_message' => sanitize_textarea_field( wp_unslash( $_POST['closed_message'] ?? '' ) ),
            'max_total'      => max( 0, (int) ( $_POST['max_total'] ?? 0 ) ),
            'full_message'   => sanitize_textarea_field( wp_unslash( $_POST['full_message'] ?? '' ) ),
        ];

        $saved = GFCB_DB::save_extra_settings(
            $id,
            [ 'schedule' => $sc ]
        );

        if ( ! $saved ) {
            wp_send_json_error(
                [
                    'code' => 'schedule_save_failed',
                    'message' => 'ذخیره زمان‌بندی تأیید نشد؛ صفحه را تازه کنید.',
                ],
                500
            );
        }

        wp_send_json_success(
            [ 'message' => 'زمان‌بندی ذخیره شد.' ]
        );
    }
    public static function ajax_apply_official(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'code'    => 'forbidden',
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }
        $id = absint( $_POST['id'] ?? 0 );
        $cal = $id ? GFCB_DB::get_calendar( $id ) : null;
        if ( ! $cal ) {
            wp_send_json_error( [ 'message' => 'تقویم یافت نشد.' ] );
        }

        // بررسی وجود داده‌ی تعطیلی رسمی.
        $all = get_option( GFCB_Admin::official_holidays_option_key(), [] );
        $total = 0;
        if ( is_array( $all ) ) {
            foreach ( $all as $items ) { if ( is_array( $items ) ) { $total += count( $items ); } }
        }
        if ( $total === 0 ) {
            wp_send_json_error( [ 'message' => 'هیچ تعطیلی رسمی ذخیره نشده است. ابتدا در تب «تقویم رسمی» تعطیلی‌ها را وارد و ذخیره کنید.' ] );
        }

        $applied = GFCB_Admin::apply_official_holidays_to_calendar( (int) $id, (string) $cal->type );
        GFCB_DB::flush_days_cache( (int) $id );

        wp_send_json_success( [
            'applied' => $applied,
            'message' => $applied > 0
                ? ( number_format_i18n( $applied ) . ' روز تعطیل رسمی روی این تقویم اعمال شد.' )
                : 'هیچ روزی اعمال نشد (شاید تاریخ‌ها با بازه‌ی تقویم هم‌خوانی ندارند).',
        ] );
    }

    /** تب پایه: تنظیمات + ویجت کاستوم‌سازی واحد*/
    private static function render_tab_base( object $cal ): void {
        echo '<div class="gfcb-ed-base-layout">';
        echo '<div class="gfcb-ed-base-settings">';
        self::render_edit_settings_form( $cal );
        echo '</div>';
        echo '<div class="gfcb-ed-base-units">';
        self::render_calendar_units_widget( $cal );
        echo '</div>';
        echo '</div>';
    }

    /**
     * فرم تنظیمات در حالت ویرایش (تمیز، بدون ساختار مرحله‌ای).
     * نوع رزرو و حالت قیمت‌گذاری فقط نمایش داده می‌شوند (غیرقابل‌تغییر).
     * بقیه (روزهای تعطیل، موجودی، قیمت، تخفیف، برچسب) قابل‌ویرایش‌اند.
     */
    private static function render_front_options( ?object $cal ): void {
        $extra = $cal
            ? GFCB_DB::get_extra_settings( (int) $cal->id )
            : [];

        $show_prices = ! array_key_exists(
            'daily_show_prices',
            $extra
        ) || ! empty( $extra['daily_show_prices'] );
        ?>

        <div class="gfcb-wz-card">
            <?php if ( ! $cal || (string) $cal->type === 'daily' ) : ?>
                <label class="gfcb-check">
                    <input
                        type="checkbox"
                        class="gfcb-c-daily-show-prices"
                        value="1"
                        <?php checked( $show_prices ); ?>
                    >
                    نمایش قیمت داخل سلول‌های تقویم روزانه
                </label>

                <p class="gfcb-wz-hint">
                    فقط قیمت داخل سلول‌ها کنترل می‌شود؛
                    قیمت بالای تقویم فقط در حالت ثابت نمایش داده می‌شود؛ صورتحساب همیشه قابل مشاهده است.
                </p>
            <?php endif; ?>

            <label>توضیحات تقویم در فرانت</label>

            <textarea
                class="large-text gfcb-c-front-note"
                rows="4"
            ><?php
                echo esc_textarea(
                    (string) ( $extra['front_note'] ?? '' )
                );
            ?></textarea>

            <p class="gfcb-wz-hint">
                اختیاری؛ زیر قیمت هر واحد نمایش داده می‌شود.
                اگر خالی باشد، باکس نمایش داده نمی‌شود.
            </p>
        </div>

        <?php
    }

    private static function render_edit_settings_form( object $cal ): void {
        $rules = GFCB_Admin::rules_array( $cal->discount_rules ?? '' );
        $cal_type = $cal->type ?? 'daily';
        $price_mode = $cal->price_mode ?? 'fixed';
        $tier_inventory_mode = $cal->tier_inventory_mode ?? 'shared';

        $calendar_extra = GFCB_DB::get_extra_settings(
            (int) $cal->id
        );

        $approval_mode = GFCB_Order_Status::sanitize_mode(
            (string) (
                $calendar_extra['approval_mode']
                ?? ''
            )
        );

        $offdays_arr = ( (string) $cal->weekly_offdays !== '' )
            ? array_map( 'intval', explode( ',', $cal->weekly_offdays ) ) : [];

        $tiers = [];
        if ( ! empty( $cal->user_tiers ) ) {
            $decoded = json_decode( $cal->user_tiers, true );
            if ( is_array( $decoded ) ) { $tiers = GFCB_DB::sanitize_user_tiers( $decoded ); }
        }
        $price_val = ( $cal->default_price !== null && (float) $cal->default_price > 0 )
            ? (string) (int) round( $cal->default_price ) : '';

        $type_labels = [ 'daily' => 'روزانه', 'hourly' => 'ساعتی', 'weekly' => 'هفتگی', 'monthly' => 'ماهانه' ];
        $pm_labels   = [ 'fixed' => 'قیمت ثابت + تعداد افراد', 'tiered' => 'پله‌ای بر اساس بازه تعداد نفرات' ];
        $tim_labels  = [ 'shared' => 'موجودی مشترک بین پله‌ها', 'per_tier' => 'موجودی اختصاصی هر پله' ];
        $tiered = ( $price_mode === 'tiered' );
        $per_tier = $tiered && $tier_inventory_mode === 'per_tier';

        // رزرو تا تاریخ (میلادی → شمسی برای نمایش در فیلد)
        $booking_until_g = $cal->booking_until ?? '';
        $booking_until_j = '';
        if ( $booking_until_g && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $booking_until_g ) ) {
            $booking_until_j = GFCB_Admin::greg_to_jalali_slash( $booking_until_g );
        }

        // رزرو تا ساعت — انتخاب‌گر دوکشویی (این متغیرها در این تابع scope مستقل دارند و باید جدا ساخته شوند)
        $booking_until_time = ( $cal && ! empty( $cal->booking_until_time ) )
            ? substr( (string) $cal->booking_until_time, 0, 5 )
            : '';

        $bu_hh = '';
        $bu_mm = '';
        if ( $booking_until_time !== '' && preg_match( '/^(\d{2}):(\d{2})$/', $booking_until_time, $bm ) ) {
            $bu_hh = $bm[1];
            $bu_mm = $bm[2];
        }

        $bu_hh_options = '<option value="">ساعت</option>';
        for ( $hh = 0; $hh < 24; $hh++ ) {
            $hv = sprintf( '%02d', $hh );
            $bu_hh_options .= sprintf(
                '<option value="%1$s"%2$s>%1$s</option>',
                esc_attr( $hv ),
                selected( $bu_hh, $hv, false )
            );
        }

        $bu_mm_options = '<option value="">دقیقه</option>';
        foreach ( [ '00', '15', '30', '45' ] as $mv ) {
            $bu_mm_options .= sprintf(
                '<option value="%1$s"%2$s>%1$s</option>',
                esc_attr( $mv ),
                selected( $bu_mm, $mv, false )
            );
        }
        ?>
        <div class="gfcb-cal-form gfcb-edit-form" data-id="<?php echo esc_attr( $cal->id ); ?>" data-is-new="0"
             data-type="<?php echo esc_attr( $cal_type ); ?>"
             data-price-mode="<?php echo esc_attr( $price_mode ); ?>"
             data-tier-inventory-mode="<?php echo esc_attr( $tier_inventory_mode ); ?>">

            <?php self::render_front_options( $cal ); ?>

            <!-- ۱: شورت‌کد -->
            <div class="gfcb-shortcode-box">
                <span class="gfcb-shortcode-label">شورت‌کد نمایش این تقویم:</span>
                <code class="gfcb-shortcode-value">[gfcb_booking id="<?php echo (int) $cal->id; ?>"]</code>
                <button type="button" class="button gfcb-shortcode-copy" data-shortcode='[gfcb_booking id="<?php echo (int) $cal->id; ?>"]'>کپی</button>
                <span class="gfcb-shortcode-copied" style="display:none;color:#22c55e;">کپی شد ✓</span>
            </div>

            <!-- ۲: نام (غیرقابل‌تغییر) — مقدار به‌صورت hidden برای سازگاری با ذخیره -->
            <label>نام تقویم</label>
            <input type="text" class="gfcb-c-name gfcb-locked" value="<?php echo esc_attr( $cal->name ?? '' ); ?>" readonly>

            <!-- ۳: نوع/حالت (فقط نمایش) -->
            <div class="gfcb-ed-readonly-row">
                <div class="gfcb-ed-ro-card"><span class="gfcb-ed-ro-label">نوع رزرو</span><b><?php echo esc_html( $type_labels[ $cal_type ] ?? $cal_type ); ?></b></div>
                <div class="gfcb-ed-ro-card"><span class="gfcb-ed-ro-label">حالت قیمت‌گذاری</span><b><?php echo esc_html( $pm_labels[ $price_mode ] ?? $price_mode ); ?></b></div>
                <?php if ( $tiered ) : ?>
                <div class="gfcb-ed-ro-card"><span class="gfcb-ed-ro-label">حالت موجودی پله</span><b><?php echo esc_html( $tim_labels[ $tier_inventory_mode ] ?? $tier_inventory_mode ); ?></b></div>
                <?php endif; ?>
            </div>

            <div class="gfcb-wz-card" style="margin-top:16px;">
                <label for="gfcb-edit-approval-mode">
                    شیوه تأیید سفارش‌های این تقویم
                </label>

                <select
                    id="gfcb-edit-approval-mode"
                    class="gfcb-c-approval-mode"
                >
                    <?php foreach ( GFCB_Order_Status::mode_labels() as $mode_key => $mode_label ) : ?>
                        <option
                            value="<?php echo esc_attr( $mode_key ); ?>"
                            <?php selected( $approval_mode, $mode_key ); ?>
                        >
                            <?php echo esc_html( $mode_label ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <p class="gfcb-wz-hint">
                    این تنظیم فقط روی سفارش‌های جدید اثر خواهد گذاشت.
                    سفارش‌های قبلی شیوه تأیید ثبت‌شده خود را حفظ می‌کنند.
                </p>
            </div>

            <p class="gfcb-wz-hint gfcb-wz-hint-warn">نوع رزرو و حالت قیمت‌گذاری پس از ساخت قابل تغییر نیستند.</p>

            <!-- مقادیر قفل‌شده برای ارسال در ذخیره -->
            <input type="hidden" class="gfcb-c-type-locked" value="<?php echo esc_attr( $cal_type ); ?>">
            <input type="hidden" class="gfcb-c-pricemode" value="<?php echo esc_attr( $price_mode ); ?>">
            <input type="hidden" class="gfcb-c-tierinv" value="<?php echo esc_attr( $tier_inventory_mode ); ?>">

            <!-- تنظیمات ساعتی (قابل ویرایش هنگام ویرایش تقویم ساعتی) -->
            <?php if ( $cal_type === 'hourly' ) : ?>
            <div class="gfcb-hourly-fields">
                <div class="gfcb-wz-grid">
                    <div class="gfcb-wz-card gfcb-wz-col">
                        <label>ساعت شروع کار (۰ تا ۲۳)</label>
                        <input type="number" class="gfcb-c-open" min="0" max="23" value="<?php echo esc_attr( (int) ( $cal->open_hour ?? 8 ) ); ?>">
                    </div>
                    <div class="gfcb-wz-card gfcb-wz-col">
                        <label>ساعت پایان کار (۱ تا ۲۴)</label>
                        <input type="number" class="gfcb-c-close" min="1" max="24" value="<?php echo esc_attr( (int) ( $cal->close_hour ?? 18 ) ); ?>">
                    </div>
                    <?php
                    $hourly_display = GFCB_Hourly_Time::settings(
                        $cal
                    );
                    ?>

                    <div class="gfcb-wz-card gfcb-wz-col">
                        <label>طول هر واحد زمانی</label>

                        <select class="gfcb-c-slot">
                            <option value="60" <?php selected( (int) ( $cal->slot_minutes ?? 60 ), 60 ); ?>>۶۰ دقیقه</option>
                            <option value="30" <?php selected( (int) ( $cal->slot_minutes ?? 60 ), 30 ); ?>>۳۰ دقیقه</option>
                        </select>

                        <p class="gfcb-wz-hint">
                            مدت رزروهای قبلی با تغییر این گزینه عوض نمی‌شود.
                        </p>
                    </div>

                    <div class="gfcb-wz-card gfcb-wz-col">
                        <label>نمایش قیمت داخل سلول‌ها</label>

                        <label class="gfcb-check">
                            <input
                                type="checkbox"
                                class="gfcb-c-hourly-show-prices"
                                value="1"
                                <?php checked( $hourly_display['show_prices'] ); ?>
                            >

                            قیمت داخل واحدهای زمانی نمایش داده شود
                        </label>

                        <p class="gfcb-wz-hint">
                            قیمت بالای تقویم فقط در حالت ثابت نمایش داده می‌شود؛ صورتحساب همیشه قابل مشاهده است.
                        </p>
                    </div>

                    <div class="gfcb-wz-card gfcb-wz-col">
                        <label>شیوه نمایش واحدهای زمانی</label>

                        <select class="gfcb-c-hourly-time-display">
                            <option
                                value="start"
                                <?php selected( $hourly_display['time_display'], 'start' ); ?>
                            >
                                فقط ساعت شروع
                            </option>

                            <option
                                value="range"
                                <?php selected( $hourly_display['time_display'], 'range' ); ?>
                            >
                                بازه شروع تا پایان
                            </option>
                        </select>
                    </div>
                    <div class="gfcb-wz-card gfcb-wz-col gfcb-hourly-until-field">
                        <label>رزرو تا تاریخ (شمسی، اختیاری)</label>
                        <input type="text" class="gfcb-c-until gfcb-jdate" readonly value="<?php echo esc_attr( $booking_until_j ); ?>"
                               placeholder="انتخاب تاریخ" style="direction:ltr;text-align:left;cursor:pointer;">
                    </div>
                    <div class="gfcb-wz-card gfcb-wz-col gfcb-hourly-until-time-field">
                        <label>رزرو تا ساعت (اختیاری)</label>
                        <div class="gfcb-timepick">
                            <select class="gfcb-tp-hh">
                                <?php echo $bu_hh_options; ?>
                            </select>
                            <span class="gfcb-tp-sep">:</span>
                            <select class="gfcb-tp-mm">
                                <?php echo $bu_mm_options; ?>
                            </select>
                            <input type="hidden" class="gfcb-c-until-time" value="<?php echo esc_attr( $booking_until_time ); ?>">
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ( in_array( $cal_type, [ 'daily', 'hourly', 'weekly', 'monthly' ], true ) ) : ?>
            <div class="gfcb-mode-field">
                <label>حالت انتخاب</label>
                <select class="gfcb-c-mode">
                    <option value="scattered"  <?php selected( ( $cal->selection_mode ?? 'scattered' ), 'scattered' ); ?>>پراکنده (هر واحدی آزاد است)</option>
                    <option value="contiguous" <?php selected( ( $cal->selection_mode ?? 'scattered' ), 'contiguous' ); ?>>پیوسته (فقط واحدهای متوالی)</option>
                </select>
            </div>
            <?php endif; ?>

            <!-- ۴: روزهای تعطیل ثابت (قابل‌ویرایش، برای daily/hourly/weekly) -->
            <?php if ( in_array( $cal_type, [ 'daily', 'hourly' ], true ) ) : ?>
            <div class="gfcb-offdays-field">
                <label>روزهای تعطیل ثابت هفته</label>
                <div class="gfcb-offdays">
                    <?php foreach ( GFCB_Jalali::$weekdays as $wi => $wname ) : ?>
                        <label class="gfcb-offday-chip">
                            <input type="checkbox" class="gfcb-c-offday" value="<?php echo esc_attr( $wi ); ?>" <?php checked( in_array( $wi, $offdays_arr, true ) ); ?>>
                            <span><?php echo esc_html( $wname ); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- ۵: نمایش موجودی + قیمت پیش‌فرض + موجودی پیش‌فرض (قابل‌ویرایش، بسته به حالت) -->
            <div class="gfcb-wz-grid gfcb-wz-price-row">
                <?php if ( ! $tiered ) : ?>
                <div class="gfcb-wz-col gfcb-wz-card gfcb-pricefixed-wrap">
                    <label>قیمت پیش‌فرض (تومان)</label>
                    <input type="number" class="gfcb-c-price" step="1" min="0" value="<?php echo esc_attr( $price_val ); ?>" placeholder="قیمت هر واحد">
                </div>
                <?php endif; ?>
                <?php if ( ! $per_tier ) : ?>
                <div class="gfcb-wz-col gfcb-wz-card gfcb-definv-wrap">
                    <label><?php echo $tiered ? 'موجودی مشترک پله‌ها' : 'موجودی پیش‌فرض (تعداد واحد/اتاق)'; ?></label>
                    <input type="number" class="gfcb-c-inv" min="1" value="<?php echo esc_attr( $cal->default_inventory ?? 1 ); ?>">
                </div>
                <?php endif; ?>
                <div class="gfcb-wz-col gfcb-wz-card gfcb-showinv-card">
                    <label class="gfcb-check">
                        <input type="checkbox" class="gfcb-c-show-inv" <?php checked( ! isset( $cal->show_inventory ) || (int) $cal->show_inventory === 1 ); ?>>
                        نمایش موجودی به کاربر
                    </label>
                </div>
            </div>

            <!-- پله‌ها (فقط در حالت پله‌ای، قابل‌ویرایش) -->
            <?php if ( $tiered ) : ?>
            <div class="gfcb-tiers-wrap">
                <label>پله‌های قیمت و موجودی بر اساس تعداد نفرات</label>
                <div class="gfcb-tiers">
                    <?php foreach ( $tiers as $t ) : ?>
                        <div class="gfcb-tier-row gfcb-tier-row-flat">
                            <div class="gfcb-tf gfcb-tf-range">
                                <span class="gfcb-tf-lbl">تعداد نفرات</span>
                                <div class="gfcb-tf-inputs">
                                    <input type="number" class="gfcb-t-min" min="1" value="<?php echo esc_attr( $t['min'] ?? '' ); ?>" placeholder="از">
                                    <span class="gfcb-tf-dash">تا</span>
                                    <input type="number" class="gfcb-t-max" min="1" value="<?php echo esc_attr( $t['max'] ?? '' ); ?>" placeholder="تا">
                                </div>
                            </div>
                            <div class="gfcb-tf gfcb-tf-price">
                                <span class="gfcb-tf-lbl">قیمت (تومان)</span>
                                <input type="number" class="gfcb-t-price" min="0" step="1" value="<?php echo esc_attr( (int) round( $t['price'] ?? 0 ) ); ?>" placeholder="مثلاً ۱۰۰۰۰۰">
                            </div>
                            <div class="gfcb-tf gfcb-tf-inv gfcb-t-inv-wrap"<?php echo $per_tier ? '' : ' style="display:none;"'; ?>>
                                <span class="gfcb-tf-lbl">موجودی</span>
                                <input type="number" class="gfcb-t-inv" min="0" step="1" value="<?php echo esc_attr( array_key_exists( 'inventory', $t ) ? (int) $t['inventory'] : '' ); ?>">
                            </div>
                            <button type="button" class="gfcb-t-del" title="حذف">×</button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="gfcb-t-add">+ افزودن پله</button>
            </div>
            <?php endif; ?>

            <!-- ۶: تخفیف -->
            <div class="gfcb-wz-card gfcb-discount-section">
                <div class="gfcb-discount-header">
                    <div class="gfcb-discount-toggles">
                        <label class="gfcb-check gfcb-coupon-toggle-box">
                            <input type="checkbox" class="gfcb-c-enable-coupon" <?php echo ( (string) ( $cal->enable_coupon ?? '1' ) !== '0' ) ? 'checked' : ''; ?>>
                            فعال‌سازی کد تخفیف در این تقویم
                        </label>
                        <label class="gfcb-check gfcb-volrules-toggle-box">
                            <input type="checkbox" class="gfcb-c-enable-volrules" <?php echo ! empty( $rules ) ? 'checked' : ''; ?>>
                            فعال‌سازی قوانین تخفیف حجمی
                        </label>
                    </div>
                    <div class="gfcb-discount-head-right">
                        <span class="gfcb-discount-title">قوانین تخفیف حجمی</span>
                        <button type="button" class="gfcb-r-add">+ افزودن قانون تخفیف</button>
                    </div>
                </div>
                <div class="gfcb-volume-discount-box">
                    <div class="gfcb-rules">
                        <?php foreach ( $rules as $r ) : ?>
                            <div class="gfcb-rule-row">
                                <span class="gfcb-rule-txt">با انتخاب</span>
                                <input type="number" class="gfcb-r-days" min="1" value="<?php echo esc_attr( $r['min_days'] ); ?>">
                                <span class="gfcb-rule-txt gfcb-unit-txt"><?php echo esc_html( GFCB_Admin::unit_word( $cal_type ) ); ?></span>
                                <input type="number" class="gfcb-r-pct" min="1" max="100" value="<?php echo esc_attr( $r['percent'] ); ?>">
                                <span class="gfcb-rule-txt">٪ تخفیف</span>
                                <button type="button" class="gfcb-r-del" title="حذف">×</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- برچسب/رنگ واحد ویژه از تب «ظاهر و رنگ‌ها» کنترل می‌شود (حذف‌شده از فرم). -->

            <!-- رزرو تا تاریخ (روزانه/هفتگی/ماهانه) — قابل‌ویرایش هنگام ویرایش تقویم -->
            <?php if ( in_array( $cal_type, [ 'daily', 'weekly', 'monthly' ], true ) ) : ?>
            <div class="gfcb-until-field">
                <label>رزرو تا تاریخ (شمسی، اختیاری)</label>
                <input type="text" class="gfcb-c-until gfcb-jdate" readonly value="<?php echo esc_attr( $booking_until_j ); ?>"
                       placeholder="انتخاب تاریخ" style="direction:ltr;text-align:left;cursor:pointer;">
            </div>
            <?php else : ?>
            <input type="hidden" class="gfcb-c-until" value="<?php echo esc_attr( $booking_until_j ); ?>">
            <?php endif; ?>
            <input type="hidden" class="gfcb-c-form-position" value="pages">

            <div class="gfcb-form-actions">
                <button type="button" class="gfcb-c-save">ذخیره تغییرات</button>
                <button type="button" class="gfcb-c-delete" data-id="<?php echo esc_attr( $cal->id ); ?>">حذف تقویم</button>
            </div>
        </div>
        <?php
    }

    /** ویجت کاستوم‌سازی هر واحد (روز/ساعت/هفته/ماه) — منتقل‌شده از نسخه‌ی قبل. */
    private static function render_calendar_units_widget( object $cal ): void {
        [ $jy, $jm ] = GFCB_Jalali::today_jalali();
        $cal_type = $cal->type ?? 'daily';
        $is_period = in_array( $cal_type, [ 'weekly', 'monthly' ], true );
        $price_mode = $cal->price_mode ?? 'fixed';
        $tier_inventory_mode = $cal->tier_inventory_mode ?? 'shared';
        $tiers = [];
        if ( ! empty( $cal->user_tiers ) ) {
            $decoded = json_decode( $cal->user_tiers, true );
            if ( is_array( $decoded ) ) { $tiers = GFCB_DB::sanitize_user_tiers( $decoded ); }
        }
        $tiers_json = array_map( function( $t ){
            return [
                'min'       => (int) ( $t['min'] ?? 0 ),
                'max'       => (int) ( $t['max'] ?? 0 ),
                'price'     => (int) round( $t['price'] ?? 0 ),
                'inventory' => array_key_exists( 'inventory', $t ) ? (int) $t['inventory'] : '',
            ];
        }, $tiers );
        ?>
        <div class="gfcb-admin-main">
        <?php if ( $is_period ) : ?>
            <h3>مدیریت <?php echo $cal_type === 'weekly' ? 'هفته‌ها' : 'ماه‌ها'; ?></h3>
            <p class="gfcb-admin-hint">روی هر <?php echo $cal_type === 'weekly' ? 'هفته' : 'ماه'; ?> کلیک کنید تا آن را فعال/غیرفعال کنید یا برایش قیمت/موجودی اختصاصی بگذارید.</p>

            <div class="gfcb-periods-admin"
                 data-cal="<?php echo esc_attr( $cal->id ); ?>"
                 data-type="<?php echo esc_attr( $cal_type ); ?>"
                 data-price-mode="<?php echo esc_attr( $price_mode ); ?>"
                 data-tier-inventory-mode="<?php echo esc_attr( $tier_inventory_mode ); ?>"
                 data-fixed-price="<?php echo esc_attr( (int) round( (float) ( $cal->default_price ?? 0 ) ) ); ?>"
                 data-tiers="<?php echo esc_attr( wp_json_encode( $tiers_json ) ); ?>">
                <div class="gfcb-periods-list"><div class="gfcb-adm-loading">در حال بارگذاری…</div></div>
            </div>

            <div class="gfcb-period-modal" style="display:none;">
                <div class="gfcb-adm-modal-box">
                    <h4>ویرایش <?php echo $cal_type === 'weekly' ? 'هفته' : 'ماه'; ?>: <span class="gfcb-pm-label"></span></h4>
                    <input type="hidden" class="gfcb-pm-anchor">
                    <label class="gfcb-check"><input type="checkbox" class="gfcb-pm-active" checked> فعال و قابل رزرو باشد</label>
                    <div class="gfcb-pm-fixed-wrap">
                        <label>قیمت اختصاصی این دوره (تومان، خالی = قیمت عادی)</label>
                        <input type="number" class="gfcb-pm-price" step="1" min="0" placeholder="قیمت عادی تقویم">
                        <label>موجودی اختصاصی این دوره (خالی = موجودی پیش‌فرض)</label>
                        <input type="number" class="gfcb-pm-inv" step="1" min="0" placeholder="موجودی پیش‌فرض تقویم">
                    </div>
                    <div class="gfcb-pm-tiers-wrap" style="display:none;">
                        <label>قیمت و موجودی اختصاصی این دوره برای هر پله</label>
                        <p class="gfcb-pm-tiers-hint">عددهای هر پله مقدار مؤثر فعلی هستند؛ اگر تغییری ندهید همان مقدار عادی تقویم استفاده می‌شود.</p>
                        <div class="gfcb-pm-tiers"></div>
                    </div>
                    <label>توضیح کوتاه (اختیاری)</label>
                    <input type="text" class="gfcb-pm-note" maxlength="60" placeholder="مثلاً هفته‌ی تعطیلات نوروز">
                    <label>رنگ اختصاصی برچسب این دوره (اختیاری)</label>
                    <div class="gfcb-color-row">
                        <input type="color" class="gfcb-pm-color" value="#f59e0b">
                        <button type="button" class="gfcb-pm-color-clear">حذف رنگ اختصاصی</button>
                    </div>
                    <div class="gfcb-adm-modal-actions">
                        <button class="gfcb-pm-save">ذخیره</button>
                        <button class="gfcb-pm-cancel">انصراف</button>
                    </div>
                </div>
            </div>
        <?php else : ?>
            <h3>پیش‌نمایش و ویرایش <?php echo $cal_type === 'hourly' ? 'روزها و ساعت‌ها' : 'روزها'; ?></h3>
            <p class="gfcb-admin-hint">روی هر روز کلیک کنید تا قیمت، موجودی، وضعیت و توضیح آن را ویرایش کنید. روزهای گذشته قفل هستند.</p>

            <?php if ( $cal_type === 'hourly' ) : ?>
                <?php
                $hourly_slots = GFCB_Jalali::build_slots(
                    (int) ( $cal->open_hour ?? 8 ),
                    (int) ( $cal->close_hour ?? 18 ),
                    (int) ( $cal->slot_minutes ?? 60 )
                );

                $hourly_end_times = [];

                foreach ( $hourly_slots as $hourly_slot ) {
                    $slot_end = (string) (
                        $hourly_slot['end'] ?? ''
                    );

                    if ( $slot_end !== '' ) {
                        $hourly_end_times[ $slot_end ] = $slot_end;
                    }
                }
                ?>

                <details class="gfcb-hourly-bulk-disable">
                    <summary class="gfcb-hourly-bulk-summary">
                        <span class="gfcb-hourly-bulk-summary-icon">⏱</span>

                        <span class="gfcb-hourly-bulk-summary-text">
                            <b>غیرفعال‌سازی سریع ساعت‌ها</b>
                            <small>
                                چند روز این ماه و یک بازه زمانی را مشخص کنید.
                            </small>
                        </span>

                        <span
                            class="gfcb-hourly-bulk-summary-arrow"
                            aria-hidden="true"
                        >
                            ‹
                        </span>
                    </summary>

                    <div class="gfcb-hourly-bulk-body">
                        <div class="gfcb-hourly-bulk-fields">
                            <label class="gfcb-hourly-bulk-days-field">
                                <span>روزهای ماه</span>

                                <input
                                    type="text"
                                    class="gfcb-hourly-bulk-days"
                                    placeholder="مثلاً 11,12,13,14"
                                    inputmode="numeric"
                                    dir="ltr"
                                    autocomplete="off"
                                >

                                <small>
                                    شماره روزها را با ویرگول جدا کنید.
                                </small>
                            </label>

                            <label>
                                <span>از ساعت</span>

                                <select class="gfcb-hourly-bulk-start">
                                    <?php foreach ( $hourly_slots as $hourly_slot ) : ?>
                                        <option value="<?php echo esc_attr( $hourly_slot['start'] ); ?>">
                                            <?php
                                            echo esc_html(
                                                substr(
                                                    (string) $hourly_slot['start'],
                                                    0,
                                                    5
                                                )
                                            );
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label>
                                <span>تا ساعت</span>

                                <select class="gfcb-hourly-bulk-end">
                                    <?php foreach ( $hourly_end_times as $hourly_end_time ) : ?>
                                        <option value="<?php echo esc_attr( $hourly_end_time ); ?>">
                                            <?php
                                            echo esc_html(
                                                substr(
                                                    $hourly_end_time,
                                                    0,
                                                    5
                                                )
                                            );
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>

                        <div class="gfcb-hourly-bulk-actions">
                            <button
                                type="button"
                                class="button button-primary gfcb-hourly-bulk-disable-btn"
                            >
                                اعمال غیرفعال‌سازی
                            </button>

                            <div class="gfcb-hourly-bulk-message"></div>
                        </div>
                    </div>
                </details>
            <?php endif; ?>

            <div class="gfcb-admin-calendar"
                 data-cal="<?php echo esc_attr( $cal->id ); ?>"
                 data-type="<?php echo esc_attr( $cal_type ); ?>"
                 data-price-mode="<?php echo esc_attr( $price_mode ); ?>"
                 data-tier-inventory-mode="<?php echo esc_attr( $tier_inventory_mode ); ?>"
                 data-tiers="<?php echo esc_attr( wp_json_encode( $tiers_json ) ); ?>"
                 data-open="<?php echo esc_attr( (int) ( $cal->open_hour ?? 8 ) ); ?>"
                 data-close="<?php echo esc_attr( (int) ( $cal->close_hour ?? 18 ) ); ?>"
                 data-slot-minutes="<?php echo esc_attr( (int) ( $cal->slot_minutes ?? 60 ) ); ?>"
                 data-def-price="<?php echo esc_attr( (int) round( (float) ( $cal->default_price ?? 0 ) ) ); ?>"
                 data-def-inv="<?php echo esc_attr( (int) ( $cal->default_inventory ?? 1 ) ); ?>"
                 data-jy="<?php echo esc_attr( $jy ); ?>"
                 data-jm="<?php echo esc_attr( $jm ); ?>">
                <div class="gfcb-adm-nav">
                    <button class="gfcb-nav-btn gfcb-adm-prev">‹ ماه قبل</button>
                    <span class="gfcb-adm-title">…</span>
                    <button class="gfcb-nav-btn gfcb-adm-next">ماه بعد ›</button>
                </div>
                <div class="gfcb-widget gfcb-adm-widget<?php echo $cal_type === 'hourly' ? ' gfcb-widget-hourly' : ''; ?>">
                    <div class="gfcb-adm-weekdays gfcb-weekdays">
                        <span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span>
                    </div>
                    <div class="gfcb-adm-grid gfcb-grid"><div class="gfcb-adm-loading">در حال بارگذاری…</div></div>
                </div>
            </div>

            <div class="gfcb-adm-modal" style="display:none;">
                <div class="gfcb-adm-modal-box">
                    <h4>ویرایش روز <span class="gfcb-m-date"></span></h4>
                    <input type="hidden" class="gfcb-m-gdate">
                    <label class="gfcb-check"><input type="checkbox" class="gfcb-m-active" checked> فعال و قابل انتخاب باشد</label>
                    <div class="gfcb-m-fixed-wrap">
                        <label>قیمت اختصاصی (تومان)</label>
                        <input type="number" class="gfcb-m-price" step="1" min="0" placeholder="<?php echo esc_attr( (int) round( (float) ( $cal->default_price ?? 0 ) ) ); ?>">
                        <label>موجودی اختصاصی</label>
                        <input type="number" class="gfcb-m-inv" min="0" placeholder="<?php echo esc_attr( (int) ( $cal->default_inventory ?? 0 ) ); ?>">
                    </div>
                    <div class="gfcb-m-tiers-wrap" style="display:none;">
                        <label>قیمت و موجودی اختصاصی پله‌های این روز</label>
                        <p class="gfcb-m-tiers-hint">عددهای هر پله مقدار مؤثر فعلی هستند؛ فقط مقدار تغییرکرده به‌عنوان مقدار اختصاصی ذخیره می‌شود.</p>
                        <div class="gfcb-m-shared-inv" style="display:none;"></div>
                        <div class="gfcb-m-tiers"></div>
                    </div>
                    <label>توضیح کوتاه زیر روز</label>
                    <input type="text" class="gfcb-m-note" maxlength="60" placeholder="مثلاً تعطیل رسمی">
                    <label>رنگ اختصاصی برچسب این روز (اختیاری)</label>
                    <div class="gfcb-color-row">
                        <input type="color" class="gfcb-m-color" value="#f59e0b">
                        <button type="button" class="gfcb-m-color-clear">حذف رنگ اختصاصی</button>
                    </div>
                    <div class="gfcb-adm-modal-actions">
                        <button class="gfcb-m-save">ذخیره روز</button>
                        <button class="gfcb-m-cancel">انصراف</button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        </div>
        <?php
    }
    /* -------- AJAX تقویم -------- */
    public static function ajax_month(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );
        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error();
        }
        $cal = absint( $_POST['cal'] ?? 0 );
        $jy  = absint( $_POST['jy'] ?? 0 );
        $jm  = absint( $_POST['jm'] ?? 0 );
        if ( ! $jy || ! $jm ) [ $jy, $jm ] = GFCB_Jalali::today_jalali();

        $month = GFCB_Jalali::build_month( $jy, $jm );
        $today = current_time( 'Y-m-d' );

        $days_arr = $month['days'];
        $from = $days_arr[0]['gdate'] ?? $today;
        $to   = $days_arr[ count( $days_arr ) - 1 ]['gdate'] ?? $today;
        $day_rows = GFCB_DB::get_days( $cal, $from, $to );
        $calendar = GFCB_DB::get_calendar( $cal );
        $def_price = $calendar ? (float) $calendar->default_price : 0;
        $def_inv   = $calendar ? (int) $calendar->default_inventory : 1;
        $booking_until = ( $calendar && ! empty( $calendar->booking_until ) ) ? (string) $calendar->booking_until : '';
        $offdays = ( $calendar && in_array( $calendar->type, [ 'daily', 'hourly' ], true ) && (string) $calendar->weekly_offdays !== '' )
            ? array_map( 'intval', explode( ',', $calendar->weekly_offdays ) )
            : [];

        $official = class_exists( 'GFCB_Admin' ) && method_exists( 'GFCB_Admin', 'official_holidays_gmap' )
            ? GFCB_Admin::official_holidays_gmap() : [];

        foreach ( $month['days'] as &$day ) {
            $row = $day_rows[ $day['gdate'] ] ?? null;
            $day['price']      = (int) round( ( $row && $row->price !== null ) ? $row->price : $def_price );
            $day['inventory']  = ( $row && $row->inventory !== null ) ? (int) $row->inventory : $def_inv;
            // مقادیر خام override (بدون fallback به پیش‌فرض) — برای نمایش صحیح در مدال ادمین.
            // '' یعنی این روز override ندارد و باید پیش‌فرض تقویم به‌عنوان placeholder نشان داده شود.
            $day['price_custom'] = ( $row && $row->price !== null ) ? (int) round( (float) $row->price ) : '';
            $day['inv_custom']   = ( $row && $row->inventory !== null ) ? (int) $row->inventory : '';
            $raw_active = $row ? (bool) $row->is_active : true;
            $day['after_until'] = ( $booking_until !== '' && $day['gdate'] > $booking_until );
            $day['active']     = $raw_active && ! $day['after_until'];
            $day['is_active']  = $raw_active;
            $day['note']       = $row && $row->note ? $row->note : '';
            $day['price_json'] = ( $row && $row->price_json !== null ) ? GFCB_DB::sanitize_price_json( $row->price_json ) : [];
            $day['is_special'] = $row && ( $row->price !== null || $row->price_json !== null );
            $day['is_past']    = ( $day['gdate'] < $today );
            $day['offday'] = in_array( (int) ( $day['col'] ?? -1 ), $offdays, true );
            $day['label_color'] = ( $row && ! empty( $row->label_color ) ) ? $row->label_color : '';
            $day['holiday'] = ( ! $raw_active && isset( $official[ $day['gdate'] ] ) );
            // تکمیل: روز فعال ولی موجودی مصرف‌شده به سقف رسیده.
            if ( $day['active'] && ! $day['after_until'] && ! $day['is_past'] && ! $day['offday'] && class_exists( 'GFCB_Inventory' ) ) {
                $pm = class_exists( 'GFCB_Pricing' ) ? GFCB_Pricing::get_price_mode( $cal ) : 'fixed';
                if ( $pm === 'tiered' ) {
                    // در حالت پله‌ای، روز فقط وقتی «تکمیل» است که هیچ پله‌ای موجودی نداشته باشد.
                    $tiers_list = GFCB_Pricing::get_user_tiers( $cal );
                    if ( empty( $tiers_list ) ) {
                        $day['soldout'] = false;
                    } else {
                        $any_available = false;
                        foreach ( array_keys( $tiers_list ) as $ti ) {
                            if ( GFCB_Inventory::available_qty( $cal, $day['gdate'], '', 1, (int) $ti ) > 0 ) {
                                $any_available = true;
                                break;
                            }
                        }
                        $day['soldout'] = ! $any_available;
                    }
                } else {
                    $day['soldout'] = ( GFCB_Inventory::available_qty( $cal, $day['gdate'], '', 1 ) <= 0 );
                }
            } else {
                $day['soldout'] = false;
            }
            $day['slot_prices'] = ( $row && ! empty( $row->slot_prices ) ) ? json_decode( (string) $row->slot_prices, true ) : [];
        }
        unset( $day );

        $special_color = $calendar->special_color ?? '#f59e0b';
        $special_label = $calendar->special_label ?? 'ویژه';
        $booking_until_time = ( $calendar && ! empty( $calendar->booking_until_time ) )
            ? substr( (string) $calendar->booking_until_time, 0, 5 )
            : '';
        wp_send_json_success( [
            'month'              => $month,
            'title'              => $month['name'].' '.$month['jy'],
            'special_color'      => $special_color,
            'special_label'      => $special_label,
            'booking_until'      => $booking_until,
            'booking_until_time' => $booking_until_time,
        ] );
    }

    /**
     * لیست دوره‌ها (هفته/ماه) برای مدیریت در ادمین — با override قیمت/فعال + price_json.
     */
    public static function ajax_periods(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );
        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error();
        }
        $cal = absint( $_POST['cal'] ?? 0 );
        $calendar = GFCB_DB::get_calendar( $cal );
        if ( ! $calendar ) wp_send_json_error( [ 'message' => 'تقویم یافت نشد' ] );

        $is_weekly = ( $calendar->type === 'weekly' );
        $count     = 60;

        $until   = $calendar->booking_until ?: null;
        $offdays = ( (string) $calendar->weekly_offdays === '' ) ? [] : array_map( 'intval', explode( ',', $calendar->weekly_offdays ) );

        $list = $is_weekly
            ? GFCB_Jalali::build_weeks_list( $count, $until, $offdays )
            : GFCB_Jalali::build_months_list( $count, $until );

        $anchors   = array_map( fn( $p ) => $p['anchor'], $list );
        $overrides = GFCB_DB::get_period_overrides( $cal, $anchors );

        // مثل فرانت: موجودی دوره‌ها با یک warm query محاسبه شود.
        GFCB_Inventory::warm_daily_anchors( $cal, $anchors );

        $def_price  = (int) round( (float) $calendar->default_price );
        $price_mode = GFCB_Pricing::get_price_mode( $cal );
        $tiers      = ( $price_mode === 'tiered' ) ? GFCB_Pricing::get_user_tiers( $cal ) : [];

        // برای حالت پله‌ای، موجودی را با اولین بازه‌ی معتبر محاسبه می‌کنیم، نه users=1.
        $default_users = 1;
        if ( $price_mode === 'tiered' && ! empty( $tiers ) ) {
            $first_tier = reset( $tiers );
            $default_users = isset( $first_tier['min'] ) ? max( 1, (int) $first_tier['min'] ) : 1;
        }

        $official = class_exists( 'GFCB_Admin' ) && method_exists( 'GFCB_Admin', 'official_holidays_gmap' )
            ? GFCB_Admin::official_holidays_gmap()
            : [];

        $out = [];
        foreach ( $list as $p ) {
            $a  = $p['anchor'];
            $ov = $overrides[ $a ] ?? null;

            $tiers_json = [];
            if ( $ov && $ov->price_json !== null ) {
                $pj = GFCB_DB::sanitize_price_json( $ov->price_json );
                foreach ( $pj as $t ) {
                    $tier_row = [
                        'index' => array_key_exists( 'index', $t ) ? (int) $t['index'] : count( $tiers_json ),
                        'min'   => (int) $t['min'],
                        'max'   => (int) $t['max'],
                    ];

                    $has_price = array_key_exists( 'price', $t ) && $t['price'] !== null && $t['price'] !== '';
                    $has_inv   = array_key_exists( 'inventory', $t ) && $t['inventory'] !== null && $t['inventory'] !== '';

                    // سازگاری با داده‌های خراب قبلی:
                    // اگر فقط موجودی کاستوم شده ولی price=0 ذخیره شده، price را به خروجی نده.
                    $legacy_zero_price = $has_price && $has_inv && (float) $t['price'] == 0.0;

                    if ( $has_price && ! $legacy_zero_price ) {
                        $tier_row['price'] = (int) round( (float) $t['price'] );
                    }

                    if ( $has_inv ) {
                        $tier_row['inventory'] = (int) $t['inventory'];
                    }

                    $tiers_json[] = $tier_row;
                }
            }

            $active = $ov ? ( (int) $ov->is_active === 1 ) : true;
            $available = $active ? GFCB_Inventory::available_period_qty( $cal, $a, '', $default_users ) : 0;

            // مثل فرانت: تعطیلی‌های رسمی داخل هفته شمرده می‌شود؛ جمعه شمرده نمی‌شود.
            $holiday_days = 0;
            if ( $is_weekly && ! empty( $p['days'] ) ) {
                foreach ( $p['days'] as $wd ) {
                    if ( (int) ( $wd['col'] ?? -1 ) === 6 ) { continue; }
                    if ( isset( $official[ $wd['gdate'] ?? '' ] ) ) { $holiday_days++; }
                }
            }

            $out[] = [
                'anchor'       => $a,
                'label'        => $p['label'],
                'active'       => $active,
                'available'    => $available,
                'holiday_days' => $holiday_days,
                'price'        => ( $ov && $ov->price !== null ) ? (int) round( $ov->price ) : '',
                'inventory'    => ( $ov && $ov->inventory !== null ) ? (int) $ov->inventory : '',
                'price_json'   => $tiers_json,
                'note'         => ( $ov && $ov->note ) ? $ov->note : '',
                'label_color'  => ( $ov && ! empty( $ov->label_color ) ) ? $ov->label_color : '',
                'is_custom'    => ( $ov && ( $ov->price !== null || ! empty( $tiers_json ) ) ),
                'days'         => $p['days'] ?? [],
            ];
        }

        GFCB_Inventory::clear_warm();

        wp_send_json_success( [
            'period_type'    => $is_weekly ? 'weekly' : 'monthly',
            'default_price'     => $def_price,
            'default_inventory' => (int) ( $calendar->default_inventory ?? 0 ),
            'special_color'     => $calendar->special_color ?? '#f59e0b',
            'price_mode'        => GFCB_Pricing::get_price_mode( $cal ),
            'periods'           => $out,
        ] );
    }

    public static function ajax_save_day(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        $calendar_id = absint(
            $_POST['cal'] ?? 0
        );

        $gdate = sanitize_text_field(
            wp_unslash( $_POST['gdate'] ?? '' )
        );

        if (
            $calendar_id <= 0
            || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $gdate )
        ) {
            wp_send_json_error(
                [
                    'message' => 'تقویم یا تاریخ ارسال‌شده نامعتبر است.',
                ],
                400
            );
        }

        $calendar = GFCB_DB::get_calendar( $calendar_id );

        if ( ! $calendar ) {
            wp_send_json_error(
                [
                    'message' => 'تقویم موردنظر یافت نشد.',
                ],
                404
            );
        }

        $fields = [
            'is_active' => ! empty( $_POST['active'] ) ? 1 : 0,
            'note'      => sanitize_text_field(
                wp_unslash( $_POST['note'] ?? '' )
            ),
        ];

        // قیمت/موجودی سطح روز فقط وقتی لمس می‌شوند که صریحاً ارسال شوند
        // (مثلاً از مودال روز). ویرایش یک ساعت، این‌ها را نمی‌فرستد تا قیمت/موجودی روز حفظ شود.
        if ( isset( $_POST['price'] ) ) {
            $fields['price'] = $_POST['price'];
        }
        if ( isset( $_POST['inventory'] ) ) {
            $fields['inventory'] = $_POST['inventory'];
        }

        // رنگ اختصاصی برچسب این روز — فقط اگر کلیدش پاس داده شود
        if ( isset( $_POST['label_color'] ) ) {
            $fields['label_color'] = sanitize_text_field(
                wp_unslash( $_POST['label_color'] )
            );
        }

        // price_json فقط وقتی صریحاً از مودال پله‌ای ارسال شود، لمس می‌شود.
        // ورودی: آرایه‌ای از { min, max, price } — پله‌های خالی حذف می‌شوند.
        if ( isset( $_POST['price_json'] ) ) {
            $raw_pj = $_POST['price_json'];
            if ( is_string( $raw_pj ) ) {
                $decoded = json_decode( wp_unslash( $raw_pj ), true );
                $raw_pj  = is_array( $decoded ) ? $decoded : [];
            }
            $clean = [];
            if ( is_array( $raw_pj ) ) {
                foreach ( $raw_pj as $t ) {
                    $mn = absint( $t['min'] ?? 0 );
                    $mx = absint( $t['max'] ?? 0 );
                    // قیمت خالی = این پله override ندارد → حذف
                    $pr_raw = $t['price'] ?? '';
                    $iv_raw = $t['inventory'] ?? '';

                    // اگر هم قیمت و هم موجودی خالی‌اند، این پله override ندارد.
                    if ( ( $pr_raw === '' || $pr_raw === null ) && ( $iv_raw === '' || $iv_raw === null ) ) continue;

                    $has_price = ! ( $pr_raw === '' || $pr_raw === null );
                    $has_inv   = ! ( $iv_raw === '' || $iv_raw === null );

                    $pr = $has_price ? max( 0, (float) $pr_raw ) : null;
                    $iv = $has_inv ? max( 0, absint( $iv_raw ) ) : null;

                    if ( $mn >= 1 && $mx >= $mn && ( $has_price || $has_inv ) ) {
                        $row = [ 'min' => $mn, 'max' => $mx ];
                        if ( $has_price ) { $row['price'] = $pr; }
                        if ( $has_inv )   { $row['inventory'] = $iv; }
                        $clean[] = $row;
                    }
                }
            }
            /*
             * آرایه خالی یعنی override پله‌ای پاک شود.
             * متد upsert_day مقدار خالی را به NULL تبدیل می‌کند.
             */
            $fields['price_json'] = $clean;
        }

        /*
         * slot_prices فقط برای تقویم ساعتی استفاده می‌شود.
         *
         * fixed:
         * { "08:00:00": 50000 }
         *
         * tiered:
         * {
         *     "08:00:00": [
         *         {
         *             "min": 1,
         *             "max": 2,
         *             "price": 100000,
         *             "inventory": 2
         *         }
         *     ]
         * }
         */
        if ( isset( $_POST['slot_prices'] ) ) {
            $raw_slot_prices = $_POST['slot_prices'];

            if ( is_string( $raw_slot_prices ) ) {
                $decoded = json_decode(
                    wp_unslash( $raw_slot_prices ),
                    true
                );

                $raw_slot_prices = is_array( $decoded )
                    ? $decoded
                    : [];
            }

            $fields['slot_prices'] = GFCB_DB::sanitize_slot_prices(
                $raw_slot_prices
            );
        }

        $day_id = GFCB_DB::upsert_day(
            $calendar_id,
            $gdate,
            $fields
        );

        if ( ! $day_id ) {
            wp_send_json_error(
                [
                    'code'    => 'day_save_failed',
                    'message' => 'ذخیره تنظیمات روز ناموفق بود. لطفاً دوباره تلاش کنید.',
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'id'      => (int) $day_id,
                'message' => 'تنظیمات روز ذخیره شد.',
            ]
        );
    }
    
    /**
     * غیرفعال‌کردن گروهی چند ساعت در چند روز یک ماه شمسی.
     */
    public static function ajax_bulk_disable_slots(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        $calendar_id = absint(
            $_POST['cal'] ?? 0
        );

        $jalali_year = absint(
            $_POST['jy'] ?? 0
        );

        $jalali_month = absint(
            $_POST['jm'] ?? 0
        );

        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if (
            ! $calendar
            || (string) $calendar->type !== 'hourly'
        ) {
            wp_send_json_error(
                [
                    'message' => 'تقویم ساعتی معتبر یافت نشد.',
                ],
                400
            );
        }

        if (
            $jalali_year < 1300
            || $jalali_year > 1600
            || $jalali_month < 1
            || $jalali_month > 12
        ) {
            wp_send_json_error(
                [
                    'message' => 'سال یا ماه انتخاب‌شده معتبر نیست.',
                ],
                400
            );
        }

        $raw_days = GFCB_Admin::fa_to_en_digits(
            (string) wp_unslash(
                $_POST['days'] ?? ''
            )
        );

        $day_numbers = preg_split(
            '/[\s,،;]+/u',
            trim( $raw_days )
        );

        $day_numbers = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'absint',
                        (array) $day_numbers
                    )
                )
            )
        );

        $days_in_month = GFCB_Jalali::days_in_month(
            $jalali_year,
            $jalali_month
        );

        $day_numbers = array_values(
            array_filter(
                $day_numbers,
                static function (
                    int $day
                ) use (
                    $days_in_month
                ): bool {
                    return (
                        $day >= 1
                        && $day <= $days_in_month
                    );
                }
            )
        );

        if ( empty( $day_numbers ) ) {
            wp_send_json_error(
                [
                    'message' => 'حداقل یک روز معتبر وارد کنید؛ مثلاً 11,12,13,14.',
                ],
                400
            );
        }

        sort(
            $day_numbers,
            SORT_NUMERIC
        );

        $start_time = sanitize_text_field(
            wp_unslash(
                $_POST['start_time'] ?? ''
            )
        );

        $end_time = sanitize_text_field(
            wp_unslash(
                $_POST['end_time'] ?? ''
            )
        );

        if (
            ! preg_match(
                '/^\d{2}:\d{2}:\d{2}$/',
                $start_time
            )
            || ! preg_match(
                '/^\d{2}:\d{2}:\d{2}$/',
                $end_time
            )
            || $end_time <= $start_time
        ) {
            wp_send_json_error(
                [
                    'message' => 'بازه زمانی انتخاب‌شده معتبر نیست.',
                ],
                400
            );
        }

        $calendar_slots = GFCB_Jalali::build_slots(
            (int) $calendar->open_hour,
            (int) $calendar->close_hour,
            (int) $calendar->slot_minutes
        );

        $slots_to_disable = [];

        foreach ( $calendar_slots as $slot ) {
            $slot_start = (string) (
                $slot['start'] ?? ''
            );

            if (
                $slot_start >= $start_time
                && $slot_start < $end_time
            ) {
                $slots_to_disable[] = $slot_start;
            }
        }

        if ( empty( $slots_to_disable ) ) {
            wp_send_json_error(
                [
                    'message' => 'هیچ ساعت قابل غیرفعال‌سازی داخل بازه انتخاب‌شده وجود ندارد.',
                ],
                400
            );
        }

        $gdates = [];

        foreach ( $day_numbers as $jalali_day ) {
            [ $gregorian_year, $gregorian_month, $gregorian_day ] =
                GFCB_Jalali::jalali_to_gregorian(
                    $jalali_year,
                    $jalali_month,
                    $jalali_day
                );

            $gdates[ $jalali_day ] = sprintf(
                '%04d-%02d-%02d',
                $gregorian_year,
                $gregorian_month,
                $gregorian_day
            );
        }

        $existing_rows = GFCB_DB::get_days(
            $calendar_id,
            min( $gdates ),
            max( $gdates )
        );

        $updated_days = 0;

        foreach ( $gdates as $jalali_day => $gdate ) {
            $existing = $existing_rows[ $gdate ]
                ?? null;

            $slot_prices = $existing
                ? GFCB_DB::sanitize_slot_prices(
                    $existing->slot_prices ?? []
                )
                : [];

            $disabled_slots = is_array(
                $slot_prices['_off'] ?? null
            )
                ? $slot_prices['_off']
                : [];

            $disabled_slots = array_values(
                array_unique(
                    array_merge(
                        $disabled_slots,
                        $slots_to_disable
                    )
                )
            );

            sort(
                $disabled_slots,
                SORT_STRING
            );

            $slot_prices['_off'] = $disabled_slots;

            /*
             * تمام اطلاعات فعلی روز حفظ می‌شود و فقط _off تغییر می‌کند.
             */
            $fields = [
                'is_active' => $existing
                    ? (int) (bool) $existing->is_active
                    : 1,

                'note' => $existing
                    ? (string) ( $existing->note ?? '' )
                    : '',

                'price' => (
                    $existing
                    && $existing->price !== null
                )
                    ? $existing->price
                    : '',

                'inventory' => (
                    $existing
                    && $existing->inventory !== null
                )
                    ? $existing->inventory
                    : '',

                'price_json' => (
                    $existing
                    && $existing->price_json !== null
                )
                    ? GFCB_DB::sanitize_price_json(
                        $existing->price_json
                    )
                    : [],

                'slot_prices' => $slot_prices,

                'label_color' => $existing
                    ? (string) (
                        $existing->label_color ?? ''
                    )
                    : '',
            ];

            $saved = GFCB_DB::upsert_day(
                $calendar_id,
                $gdate,
                $fields
            );

            if ( ! $saved ) {
                wp_send_json_error(
                    [
                        'message' => 'ذخیره ساعات روز '
                            . $jalali_day
                            . ' ناموفق بود.',
                    ],
                    500
                );
            }

            $updated_days++;
        }

        wp_send_json_success(
            [
                'message' => sprintf(
                    '%d ساعت در %d روز غیرفعال شد.',
                    count( $slots_to_disable ),
                    $updated_days
                ),

                'days_count'  => $updated_days,
                'slots_count' => count(
                    $slots_to_disable
                ),
            ]
        );
    }

    public static function ajax_save_calendar(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );
        if ( ! self::can_manage_calendars() ) wp_send_json_error();

        if (
            ( $_POST['front_options_present'] ?? '' ) !== '1'
            || ! isset( $_POST['front_note'] )
            || ! is_string( $_POST['front_note'] )
            || ! isset( $_POST['daily_show_prices'] )
            || ! in_array(
                $_POST['daily_show_prices'],
                [ '0', '1' ],
                true
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'اطلاعات نمایش فرانت کامل ارسال نشد. صفحه مدیریت را با بارگذاری کامل تازه کنید و دوباره ذخیره کنید.',
                ],
                400
            );
        }

        // قوانین تخفیف حجمی
        $days_arr = $_POST['rule_days'] ?? [];
        $pct_arr  = $_POST['rule_pct'] ?? [];
        $rules = [];
        foreach ( (array) $days_arr as $i => $d ) {
            $min = absint( $d );
            $pct = isset( $pct_arr[ $i ] ) ? (float) $pct_arr[ $i ] : 0;
            if ( $min > 0 && $pct > 0 ) $rules[] = [ 'min_days'=>$min,'percent'=>min(100,$pct) ];
        }

        // پله‌های قیمتی/موجودی تعداد کاربر
        $t_min   = $_POST['tier_min'] ?? [];
        $t_max   = $_POST['tier_max'] ?? [];
        $t_price = $_POST['tier_price'] ?? [];
        $t_inv   = $_POST['tier_inventory'] ?? [];

        $tiers = [];

        foreach ( (array) $t_min as $i => $mn ) {
            $mn = absint( $mn );
            $mx = isset( $t_max[ $i ] ) ? absint( $t_max[ $i ] ) : 0;
            $pr = isset( $t_price[ $i ] ) ? (float) $t_price[ $i ] : 0;
            $iv = isset( $t_inv[ $i ] ) && $t_inv[ $i ] !== '' ? max( 0, absint( $t_inv[ $i ] ) ) : null;

            if ( $mn >= 1 && $mx >= $mn && $pr >= 0 ) {
                $row = [
                    'min'   => $mn,
                    'max'   => $mx,
                    'price' => $pr,
                ];

                if ( $iv !== null ) {
                    $row['inventory'] = $iv;
                }

                $tiers[] = $row;
            }
        }
        
        // هشدار تغییر پله‌ها: چون رزروها با tier_index ذخیره می‌شوند،
        // تغییر ترتیب/تعداد/محدوده پله‌ها روی معنای رزروهای قبلی اثر می‌گذارد.
        $calendar_id_for_warning = absint( $_POST['id'] ?? 0 );
        $force_tier_change = ! empty( $_POST['force_tier_change'] );

        if ( $calendar_id_for_warning ) {
            $old_calendar = GFCB_DB::get_calendar( $calendar_id_for_warning );

            if ( $old_calendar && ! empty( $old_calendar->user_tiers ) ) {
                $old_tiers = json_decode( (string) $old_calendar->user_tiers, true );
                $old_sig = GFCB_DB::tiers_signature( is_array( $old_tiers ) ? $old_tiers : [] );
                $new_sig = GFCB_DB::tiers_signature( $tiers );

                if (
                    $old_sig !== $new_sig
                    && GFCB_DB::has_active_bookings_or_holds( $calendar_id_for_warning )
                    && ! $force_tier_change
                ) {
                    wp_send_json_error( [
                        'code'    => 'tier_change_warning',
                        'message' => 'این تقویم رزرو قطعی یا ظرفیت نگه‌داشته‌شده دارد. تغییر پله‌ها ممکن است روی معنای موجودی و رزروهای قبلی اثر بگذارد. اگر مطمئن هستید، دوباره ذخیره را تأیید کنید.',
                    ] );
                }
            }
        }

        // booking_until: jalali -> gregorian
        $booking_until = '';
        $raw_until = GFCB_Admin::fa_to_en_digits( sanitize_text_field( $_POST['booking_until'] ?? '' ) );
        if ( preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $raw_until, $mm ) ) {
            [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian( (int) $mm[1], (int) $mm[2], (int) $mm[3] );
            $booking_until = sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
        }
        $booking_until_time = sanitize_text_field( $_POST['booking_until_time'] ?? '' );

        $offdays = isset( $_POST['offdays'] ) && is_array( $_POST['offdays'] )
            ? array_map( 'intval', $_POST['offdays'] )
            : [];

        // قیمت پیش‌فرض: خالی مجاز است (۰ ذخیره می‌شود اما فیلد در UI خالی می‌ماند)
        $price_raw = $_POST['price'] ?? '';
        $price_val = ( $price_raw === '' ) ? 0 : (float) $price_raw;

        // حالت قیمت‌گذاری مؤثر: در ویرایش از DB (قفل)، در ساخت از فرم.
        $editing_id = absint( $_POST['id'] ?? 0 );
        if ( $editing_id ) {
            $existing_cal = GFCB_DB::get_calendar( $editing_id );
            $effective_price_mode = ( $existing_cal && in_array( $existing_cal->price_mode, [ 'fixed', 'tiered' ], true ) )
                ? $existing_cal->price_mode
                : sanitize_text_field( $_POST['price_mode'] ?? 'fixed' );
        } else {
            $effective_price_mode = sanitize_text_field( $_POST['price_mode'] ?? 'fixed' );
        }

        // نرمال‌سازی تا داده با فرانت هماهنگ بماند:
        // - پله‌ای: قیمت پیش‌فرض بی‌معناست → ۰ (پله‌ها حفظ می‌شوند).
        // - ثابت: پله‌ها بی‌معنا هستند → خالی.
        if ( $effective_price_mode === 'tiered' ) {
            $price_val = 0;
        } else {
            $tiers = [];
        }

        // اعتبارسنجی سمت سرور (دفاع در عمق؛ مکمل اعتبارسنجی JS).
        $tier_inv_mode = in_array( $_POST['tier_inventory_mode'] ?? 'shared', [ 'shared', 'per_tier' ], true )
            ? $_POST['tier_inventory_mode'] : 'shared';
        $inv_val = absint( $_POST['inventory'] ?? 0 );

        if ( $effective_price_mode === 'fixed' ) {
            if ( $price_val <= 0 ) {
                wp_send_json_error( [ 'code' => 'validation', 'message' => 'قیمت پیش‌فرض باید بزرگ‌تر از صفر باشد.' ] );
            }
            if ( $inv_val < 1 ) {
                wp_send_json_error( [ 'code' => 'validation', 'message' => 'موجودی پیش‌فرض باید حداقل ۱ باشد.' ] );
            }
        } else {
            if ( empty( $tiers ) ) {
                wp_send_json_error( [ 'code' => 'validation', 'message' => 'حداقل یک پله‌ی قیمت معتبر لازم است.' ] );
            }
            if ( $tier_inv_mode === 'shared' && $inv_val < 1 ) {
                wp_send_json_error( [ 'code' => 'validation', 'message' => 'در حالت موجودی مشترک، موجودی پیش‌فرض باید حداقل ۱ باشد.' ] );
            }
            if ( $tier_inv_mode === 'per_tier' ) {
                foreach ( $tiers as $tr ) {
                    if ( ! array_key_exists( 'inventory', $tr ) ) {
                        wp_send_json_error( [ 'code' => 'validation', 'message' => 'در حالت موجودی اختصاصی، موجودی هر پله باید وارد شود.' ] );
                    }
                }
            }
        }

        // اگر ذخیره از تب «پایه» است (نه تب فیلدهای مشتری)، فیلدهای مشتری دست‌نخورده بمانند.
        $skip_ff = ! empty( $_POST['skip_form_fields'] );
        if ( $skip_ff && $editing_id ) {
            $existing_for_ff = GFCB_DB::get_calendar( $editing_id );
            $form_fields_val = ( $existing_for_ff && ! empty( $existing_for_ff->form_fields ) )
                ? ( json_decode( (string) $existing_for_ff->form_fields, true ) ?: [] )
                : [];
        } else {
            $form_fields_val = json_decode( wp_unslash( $_POST['form_fields'] ?? '[]' ), true ) ?: [];
        }

        $new_slot_minutes = absint(
            $_POST['slot_minutes'] ?? 60
        );

        $new_slot_minutes = in_array(
            $new_slot_minutes,
            [ 30, 60 ],
            true
        ) ? $new_slot_minutes : 60;

        $legacy_confirmed = ! empty(
            $_POST['legacy_slot_minutes_confirmed']
        );

        $duration_calendar = $editing_id
            ? GFCB_DB::get_calendar( $editing_id )
            : null;

        if (
            $duration_calendar
            && (string) $duration_calendar->type === 'hourly'
            && $new_slot_minutes !== GFCB_Hourly_Time::duration(
                [],
                $duration_calendar
            )
            && ! $legacy_confirmed
        ) {
            try {
                $needs_snapshot = GFCB_Hourly_Time::needs_snapshot(
                    $editing_id
                );
            } catch ( Throwable $throwable ) {
                wp_send_json_error(
                    [
                        'code' => 'hourly_duration_read_failed',
                        'message' => 'بررسی مدت سفارش‌های قبلی ناموفق بود؛ طول واحد تغییر نکرد.',
                    ],
                    500
                );
            }

            if ( $needs_snapshot ) {
                wp_send_json_error(
                    [
                        'code' => 'hourly_legacy_duration_confirmation',
                        'message' => sprintf(
                            'بعضی سفارش‌های قبلی مدت ذخیره‌شده ندارند. آیا تأیید می‌کنید طول هر واحد آن سفارش‌ها %d دقیقه بوده است؟ فقط در صورت اطمینان تأیید کنید. در غیر این صورت انصراف دهید؛ مدت واقعی سفارش‌ها باید جداگانه مشخص شود.',
                            GFCB_Hourly_Time::duration(
                                [],
                                $duration_calendar
                            )
                        ),
                    ]
                );
            }
        }

        $id = GFCB_DB::save_calendar( [
            'form_fields'       => $form_fields_val,
            'form_position'     => ( ( $_POST['form_position'] ?? 'after' ) === 'before' ) ? 'before' : 'after',
            'enable_coupon'     => ! empty( $_POST['enable_coupon'] ) ? 1 : 0,
            'name'              => sanitize_text_field( $_POST['name'] ?? '' ),
            'type'              => sanitize_text_field( $_POST['type'] ?? 'daily' ),
            'default_price'     => $price_val,
            'default_inventory' => absint( $_POST['inventory'] ?? 1 ),
            'open_hour'         => absint( $_POST['open_hour'] ?? 8 ),
            'close_hour'        => absint( $_POST['close_hour'] ?? 18 ),
            'slot_minutes'      => $new_slot_minutes,
            'legacy_slot_minutes_confirmed' => $legacy_confirmed,
            'selection_mode'    => sanitize_text_field( $_POST['selection_mode'] ?? 'scattered' ),
            'discount_rules'    => $rules,
            'user_tiers'        => $tiers,
            'price_mode'        => sanitize_text_field( $_POST['price_mode'] ?? 'fixed' ),
            'tier_inventory_mode' => sanitize_text_field( $_POST['tier_inventory_mode'] ?? 'shared' ),
            'booking_until'      => $booking_until,
            'booking_until_time' => $booking_until_time,
            'weekly_offdays'     => $offdays,
            'special_label'     => sanitize_text_field( $_POST['special_label'] ?? '' ),
            'special_color'     => sanitize_text_field( $_POST['special_color'] ?? '' ),
            'show_inventory'    => ! empty( $_POST['show_inventory'] ) ? 1 : 0,
        ], absint( $_POST['id'] ?? 0 ) );

        if ( ! $id ) {
            wp_send_json_error(
                [
                    'code'    => 'save_failed',
                    'message' => 'ذخیره تقویم ناموفق بود. لطفاً دوباره تلاش کنید.',
                ],
                500
            );
        }

        $approval_mode = GFCB_Order_Status::sanitize_mode(
            sanitize_key(
                wp_unslash(
                    $_POST['approval_mode']
                    ?? ''
                )
            )
        );

        $extra_values = [
            'approval_mode' => $approval_mode,
        ];

        if (
            isset( $_POST['front_note'] )
            && is_string( $_POST['front_note'] )
        ) {
            $extra_values['front_note'] = sanitize_textarea_field(
                wp_unslash( $_POST['front_note'] )
            );
        }

        if ( isset( $_POST['daily_show_prices'] ) ) {
            $extra_values['daily_show_prices'] = ! empty(
                $_POST['daily_show_prices']
            ) ? 1 : 0;
        }

        $saved_calendar_for_display = GFCB_DB::get_calendar(
            (int) $id
        );

        if (
            $saved_calendar_for_display
            && (string) $saved_calendar_for_display->type === 'hourly'
            && isset( $_POST['hourly_show_prices'] )
        ) {
            $extra_values['hourly_show_prices'] = ! empty(
                $_POST['hourly_show_prices']
            ) ? 1 : 0;

            $extra_values['hourly_time_display'] = (
                sanitize_key(
                    wp_unslash(
                        $_POST['hourly_time_display'] ?? 'start'
                    )
                ) === 'range'
            ) ? 'range' : 'start';
        }

        $approval_saved = GFCB_DB::save_extra_settings(
            (int) $id,
            $extra_values
        );

        if ( ! $approval_saved ) {
            wp_send_json_error(
                [
                    'code'    => 'approval_mode_save_failed',
                    'message' => 'تقویم ذخیره شد، اما شیوه تأیید سفارش‌های آن ذخیره نشد.',
                ],
                500
            );
        }

        $saved_front = GFCB_DB::get_extra_settings(
            (int) $id
        );

        if (
            ! array_key_exists( 'front_note', $saved_front )
            || (string) $saved_front['front_note']
                !== (string) $extra_values['front_note']
            || ! array_key_exists(
                'daily_show_prices',
                $saved_front
            )
            || (int) $saved_front['daily_show_prices']
                !== (int) $extra_values['daily_show_prices']
        ) {
            wp_send_json_error(
                [
                    'message' => 'بازخوانی تنظیمات نمایش با مقادیر ذخیره‌شده مطابقت نداشت؛ ذخیره این بخش تأیید نشد.',
                ],
                500
            );
        }

        // سوییچ فعال‌سازی فیلدهای مشتری (در extra_settings).
        // مهم: فرم ویرایش (gfcb-edit-form) چک‌باکس fields_enabled و لیست فیلدها را ندارد و
        // skip_form_fields=1 می‌فرستد. در این حالت نباید fields_enabled را دست‌کاری کنیم،
        // وگرنه هر بار ذخیره‌ی تنظیمات پایه، فیلدهای مشتری در فرانت خاموش می‌شوند.
        if ( isset( $_POST['fields_enabled'] ) && ! $skip_ff ) {
            $fe = ! empty( $_POST['fields_enabled'] ) ? 1 : 0;
            // اگر سوییچ روشن است ولی هیچ فیلدی نیست، به‌صورت ایمن خاموش می‌شود.
            if ( $fe && empty( $form_fields_val ) ) {
                $fe = 0;
            }
            $extra_saved = GFCB_DB::save_extra_settings(
                (int) $id,
                [
                    'fields_enabled' => $fe,
                ]
            );

            if ( ! $extra_saved ) {
                wp_send_json_error(
                    [
                        'code'    => 'extra_settings_failed',
                        'message' => 'تقویم ذخیره شد، اما وضعیت فیلدهای مشتری ذخیره نشد.',
                    ],
                    500
                );
            }
        }

        // اگر تقویم جدید با گزینه‌ی «تعطیلی‌های رسمی» ساخته شده، تعطیلی‌ها را اعمال کن.
        $was_new = ! absint( $_POST['id'] ?? 0 );
        if (
            $was_new
            && ( $_POST['use_official_holidays'] ?? 'raw' ) === 'official'
            && method_exists( 'GFCB_Admin', 'apply_official_holidays_to_calendar' )
        ) {
            $saved_calendar = GFCB_DB::get_calendar( (int) $id );
            $saved_type = $saved_calendar ? (string) $saved_calendar->type : 'daily';
            GFCB_Admin::apply_official_holidays_to_calendar( (int) $id, $saved_type );
        }

        wp_send_json_success(
            [
                'id'                  => (int) $id,
                'approval_mode'       => $approval_mode,
                'front_options_saved' => true,
            ]
        );
    }

    /**
     * ذخیره‌ی مستقل فیلدهای مشتری (فقط form_fields) — از تب «فیلدهای مشتری».
     * بقیه‌ی تنظیمات تقویم دست‌نخورده می‌مانند.
     */
    public static function ajax_save_fields(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [
                    'code'    => 'forbidden',
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id ) {
            wp_send_json_error( [ 'message' => 'شناسه‌ی تقویم نامعتبر است.' ] );
        }

        $existing = GFCB_DB::get_calendar( $id );
        if ( ! $existing ) {
            wp_send_json_error( [ 'message' => 'تقویم یافت نشد.' ] );
        }

        if ( ! isset( $_POST['form_fields'] ) ) {
            wp_send_json_error(
                [
                    'code'    => 'missing_form_fields',
                    'message' => 'اطلاعات فیلدهای مشتری ارسال نشده است.',
                ],
                400
            );
        }

        $raw_fields = wp_unslash(
            (string) $_POST['form_fields']
        );

        if ( strlen( $raw_fields ) > 200000 ) {
            wp_send_json_error(
                [
                    'code'    => 'fields_payload_too_large',
                    'message' => 'حجم اطلاعات فیلدهای مشتری بیش از حد مجاز است.',
                ],
                413
            );
        }

        $fields = json_decode(
            $raw_fields,
            true
        );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            wp_send_json_error(
                [
                    'code'    => 'invalid_fields_json',
                    'message' => 'ساختار اطلاعات فیلدهای مشتری معتبر نیست. صفحه را تازه کرده و دوباره تلاش کنید.',
                ],
                400
            );
        }

        if ( ! is_array( $fields ) ) {
            wp_send_json_error(
                [
                    'code'    => 'invalid_fields_structure',
                    'message' => 'ساختار فیلدهای مشتری باید یک آرایه معتبر باشد.',
                ],
                400
            );
        }

        if ( count( $fields ) > 100 ) {
            wp_send_json_error(
                [
                    'code'    => 'too_many_form_fields',
                    'message' => 'تعداد فیلدهای مشتری بیش از حد مجاز است.',
                ],
                400
            );
        }

        if (
            empty( $fields )
            && empty( $_POST['confirm_empty'] )
        ) {
            wp_send_json_error(
                [
                    'code'    => 'empty_fields_confirmation_required',
                    'message' => 'برای حذف تمام فیلدهای مشتری، تأیید صریح لازم است.',
                ],
                409
            );
        }

        $clean_fields = GFCB_DB::sanitize_form_fields(
            $fields
        );

        $encoded_fields = wp_json_encode(
            $clean_fields
        );

        if ( false === $encoded_fields ) {
            wp_send_json_error(
                [
                    'code'    => 'fields_encode_failed',
                    'message' => 'ساختار فیلدهای مشتری نامعتبر است.',
                ],
                400
            );
        }

        global $wpdb;

        $updated = $wpdb->update(
            GFCB_DB::calendars_table(),
            [
                'form_fields' => $encoded_fields,
            ],
            [
                'id' => $id,
            ],
            [
                '%s',
            ],
            [
                '%d',
            ]
        );

        if ( false === $updated ) {
            wp_send_json_error(
                [
                    'code'    => 'fields_save_failed',
                    'message' => 'ذخیره فیلدهای مشتری ناموفق بود.',
                ],
                500
            );
        }

        GFCB_DB::flush_calendars_cache();

        wp_send_json_success(
            [
                'message'      => 'فیلدهای مشتری ذخیره شد.',
                'fields_count' => count( $clean_fields ),
            ]
        );
    }
}