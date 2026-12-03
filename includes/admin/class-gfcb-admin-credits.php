<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت اعتبارهای اختصاصی کاربران.
 */
class GFCB_Admin_Credits {

    private const PAGE_SLUG = 'gfcb-credits';
    private const PAGE_SIZE = 20;

    public static function init(): void {
        add_action(
            'admin_post_gfcb_credit_create',
            [ __CLASS__, 'handle_create' ]
        );

        add_action(
            'admin_post_gfcb_credit_adjust',
            [ __CLASS__, 'handle_adjust' ]
        );

        add_action(
            'admin_post_gfcb_credit_status',
            [ __CLASS__, 'handle_status' ]
        );

        add_action(
            'admin_init',
            [ __CLASS__, 'maybe_redirect_coupon_page' ]
        );
    }

    public static function maybe_redirect_coupon_page(): void {
        global $pagenow;

        if (
            $pagenow !== 'admin.php'
            || wp_doing_ajax()
            || ! current_user_can( 'manage_options' )
            || strtoupper(
                (string) (
                    $_SERVER['REQUEST_METHOD'] ?? 'GET'
                )
            ) !== 'GET'
        ) {
            return;
        }

        $raw_page = $_GET['page'] ?? '';
        $raw_tab = $_GET['tab'] ?? '';

        if (
            ! is_string( $raw_page )
            || ! is_string( $raw_tab )
            || sanitize_key(
                wp_unslash( $raw_page )
            ) !== 'gfcb-settings'
            || sanitize_key(
                wp_unslash( $raw_tab )
            ) !== 'coupons'
        ) {
            return;
        }

        $args = [
            'page' => self::PAGE_SLUG,
            'benefit' => 'coupons',
        ];

        $raw_coupon = $_GET['coupon'] ?? 0;

        $coupon_id = is_scalar( $raw_coupon )
            ? absint( $raw_coupon )
            : 0;

        if ( $coupon_id > 0 ) {
            $args['coupon'] = $coupon_id;
        }

        wp_safe_redirect(
            add_query_arg(
                $args,
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function render(): void {
        self::require_access();

        $raw_tab = $_GET['benefit'] ?? 'credits';

        $tab = is_string( $raw_tab )
            ? sanitize_key( wp_unslash( $raw_tab ) )
            : 'credits';

        $tabs = [
            'credits' => 'اعتبارهای اختصاصی',
        ];

        if ( current_user_can( 'manage_options' ) ) {
            $tabs['coupons'] = 'کدهای تخفیف و کوپن‌ها';
            $tabs['notifications'] = 'اطلاع‌رسانی';
        }

        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'credits';
        }

        echo '<div class="wrap gfcb-admin-wrap gfcb-benefits-page" dir="rtl">';
        echo '<h1>'
            . esc_html( $tabs[ $tab ] )
            . '</h1>';

        if (
            ! class_exists( 'GFCB_Admin_Finance_Nav' )
            || ! current_user_can( 'manage_options' )
        ) {
            echo '<nav class="nav-tab-wrapper" aria-label="اعتبار و کوپن">';

            foreach ( $tabs as $key => $label ) {
                $url = add_query_arg(
                    [
                        'page' => self::PAGE_SLUG,
                        'benefit' => $key,
                    ],
                    admin_url( 'admin.php' )
                );

                echo '<a class="nav-tab'
                    . ( $tab === $key ? ' nav-tab-active' : '' )
                    . '" href="'
                    . esc_url( $url )
                    . '"'
                    . ( $tab === $key ? ' aria-current="page"' : '' )
                    . '>'
                    . esc_html( $label )
                    . '</a>';
            }

            echo '</nav>';
        }

        if ( $tab === 'coupons' ) {
            require_once GFCB_PATH
                . 'includes/class-gfcb-admin-settings.php';

            GFCB_Admin_Settings::render_coupons_tab();
        } elseif ( $tab === 'notifications' ) {
            GFCB_Benefit_Notifications::render_settings();
        } else {
            self::render_notice();

            $raw_view = $_GET['view'] ?? 0;

            $credit_id = is_scalar( $raw_view )
                ? absint( $raw_view )
                : 0;

            if ( $credit_id > 0 ) {
                self::render_single(
                    $credit_id
                );
            } else {
                self::render_list();
            }
        }

        echo '</div>';
    }

    private static function render_list(): void {
        $page = max(
            1,
            absint(
                $_GET['paged'] ?? 1
            )
        );

        $offset = (
            $page - 1
        ) * self::PAGE_SIZE;

        $status = sanitize_key(
            (string) (
                $_GET['status'] ?? ''
            )
        );

        $args = [
            'limit'  => self::PAGE_SIZE,
            'offset' => $offset,
        ];

        $count_args = [];

        if (
            in_array(
                $status,
                [
                    GFCB_User_Credits::STATUS_ACTIVE,
                    GFCB_User_Credits::STATUS_DISABLED,
                    GFCB_User_Credits::STATUS_EXPIRED,
                ],
                true
            )
        ) {
            $args['status'] = $status;
            $count_args['status'] = $status;
        } else {
            $status = '';
        }

        $credits = GFCB_User_Credits::query(
            $args
        );

        $total = GFCB_User_Credits::count(
            $count_args
        );

        $total_pages = max(
            1,
            (int) ceil(
                $total / self::PAGE_SIZE
            )
        );

        $type_labels = GFCB_User_Credits::type_labels();

        echo '<div class="gfcb-panel-page-head"><div>';
        echo '<h2>اعتبارهای اختصاصی کاربران</h2>';
        echo '<p>اعطای اعتبار هدیه، مشاهده مانده و دسترسی به تاریخچه مصرف.</p>';
        echo '</div></div>';

        self::render_create_form();

        echo '<div class="gfcb-benefit-stats">';

        self::status_tab(
            '',
            'همه',
            GFCB_User_Credits::count(),
            $status
        );

        self::status_tab(
            GFCB_User_Credits::STATUS_ACTIVE,
            'فعال',
            GFCB_User_Credits::count(
                [
                    'status' => GFCB_User_Credits::STATUS_ACTIVE,
                ]
            ),
            $status
        );

        self::status_tab(
            GFCB_User_Credits::STATUS_DISABLED,
            'غیرفعال',
            GFCB_User_Credits::count(
                [
                    'status' => GFCB_User_Credits::STATUS_DISABLED,
                ]
            ),
            $status
        );

        self::status_tab(
            GFCB_User_Credits::STATUS_EXPIRED,
            'منقضی‌شده',
            GFCB_User_Credits::count(
                [
                    'status' => GFCB_User_Credits::STATUS_EXPIRED,
                ]
            ),
            $status
        );

        echo '</div>';

        echo '<div class="gfcb-panel-card">';

        if ( empty( $credits ) ) {
            echo '<p>اعتباری یافت نشد.</p>';
            echo '</div>';
            return;
        }

        echo '<div class="gfcb-table-wrap gfcb-admin-entity-table-wrap">';
        echo '<table class="gfcb-table gfcb-admin-entity-table">';
        echo '<thead><tr>';
        echo '<th>کاربر</th>';
        echo '<th>عنوان</th>';
        echo '<th>نوع</th>';
        echo '<th>تقویم</th>';
        echo '<th>اعطاشده</th>';
        echo '<th>مصرف‌شده</th>';
        echo '<th>رزروشده</th>';
        echo '<th>مانده</th>';
        echo '<th>وضعیت</th>';
        echo '<th>عملیات</th>';
        echo '</tr></thead><tbody>';

        foreach ( $credits as $credit ) {
            $user = get_userdata(
                (int) $credit->user_id
            );

            $calendar_label = GFCB_User_Credits::calendar_scope_label(
                $credit
            );

            $available = GFCB_User_Credits::available(
                $credit
            );

            $is_amount = (
                (string) $credit->unit_type
                === GFCB_User_Credits::UNIT_AMOUNT
            );

            $granted = $is_amount
                ? (float) $credit->granted_amount
                : (float) $credit->granted_quantity;

            $used = $is_amount
                ? (float) $credit->used_amount
                : (float) $credit->used_quantity;

            $held = $is_amount
                ? (float) $credit->held_amount
                : (float) $credit->held_quantity;

            $remaining = $is_amount
                ? (float) $available['amount']
                : (float) $available['quantity'];

            $unit = self::unit_label(
                (string) $credit->unit_type
            );

            $view_url = add_query_arg(
                [
                    'page' => self::PAGE_SLUG,
                    'view' => (int) $credit->id,
                ],
                admin_url( 'admin.php' )
            );

            echo '<tr>';

            echo '<td>'
                . esc_html(
                    $user
                        ? (string) $user->display_name
                        : 'کاربر حذف‌شده'
                )
                . '<br><small>#'
                . esc_html( (string) $credit->user_id )
                . '</small></td>';

            echo '<td>'
                . esc_html(
                    (string) $credit->title
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    $type_labels[ (string) $credit->credit_type ]
                    ?? (string) $credit->credit_type
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    $calendar_label
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    self::value( $granted, $unit )
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    self::value( $used, $unit )
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    self::value( $held, $unit )
                )
                . '</td>';

            echo '<td><strong>'
                . esc_html(
                    self::value( $remaining, $unit )
                )
                . '</strong></td>';

            echo '<td>'
                . esc_html(
                    self::status_label(
                        (string) $credit->status
                    )
                )
                . '</td>';

            echo '<td><a class="button button-small" href="'
                . esc_url( $view_url )
                . '">جزئیات و اصلاح</a></td>';

            echo '</tr>';
        }

        echo '</tbody></table></div></div>';

        if ( $total_pages > 1 ) {
            echo paginate_links(
                [
                    'base' => add_query_arg(
                        [
                            'page'   => self::PAGE_SLUG,
                            'status' => $status,
                            'paged'  => '%#%',
                        ],
                        admin_url( 'admin.php' )
                    ),
                    'format'  => '',
                    'current' => $page,
                    'total'   => $total_pages,
                ]
            );
        }
    }

    private static function render_create_form(): void {
        $types = [
            GFCB_User_Credits::TYPE_FREE_DURATION => [
                'label' => 'اعتبار ساعتی',
                'mode' => 'hourly',
            ],
            GFCB_User_Credits::TYPE_FREE_DAYS => [
                'label' => 'اعتبار روزانه',
                'mode' => 'daily',
            ],
        ];

        $seed_user_id = GFCB_Admin_Customers::seed_user_id();

        echo '<details class="gfcb-credit-create"'
            . ( $seed_user_id > 0 ? ' open' : '' )
            . '>';
        echo '<summary><span><strong>اعطای اعتبار جدید</strong>';
        echo '<small>برای یک کاربر یا چند کاربر</small></span>';
        echo '<span aria-hidden="true">＋</span></summary>';

        echo '<form class="gfcb-credit-grant-form" method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field(
            'gfcb_credit_create',
            'gfcb_credit_create_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_credit_create">';
        echo '<input type="hidden" name="credit_request_id" value="'
            . esc_attr( wp_generate_uuid4() )
            . '">';

        echo '<div class="gfcb-credit-form-grid">';

        echo '<section class="gfcb-credit-form-users">';
        echo '<h3>۱. دریافت‌کنندگان</h3>';

        GFCB_Admin_User_Picker::render(
            'user_ids',
            $seed_user_id > 0 ? [ $seed_user_id ] : []
        );

        echo '<p class="description">اعتبار کامل به هر کاربر داده می‌شود؛ بین کاربران تقسیم نمی‌شود.</p>';
        echo '</section>';

        echo '<section class="gfcb-credit-form-config">';
        echo '<h3>۲. مشخصات اعتبار</h3>';

        echo '<label class="gfcb-field"><span>عنوان اعتبار</span>';
        echo '<input type="text" name="title" maxlength="191" placeholder="مثلاً هدیه عضویت" required>';
        echo '</label>';

        echo '<div class="gfcb-field-row">';
        echo '<label class="gfcb-field"><span>نوع اعتبار</span>';
        echo '<select name="credit_type" required>';

        foreach ( $types as $key => $item ) {
            echo '<option value="'
                . esc_attr( $key )
                . '" data-calendar-type="'
                . esc_attr( $item['mode'] )
                . '">'
                . esc_html( $item['label'] )
                . '</option>';
        }

        echo '</select></label>';

        echo '<label class="gfcb-field"><span>مقدار اعتبار</span>';
        echo '<input type="number" name="quantity" min="0.5" step="0.5" value="1" required>';
        echo '</label></div>';

        echo '<p class="description gfcb-credit-quantity-hint">';
        echo 'مقدار اعتبار ساعتی با گام نیم‌ساعت و اعتبار روزانه با روز کامل است.';
        echo '</p>';

        echo '<label class="gfcb-field"><span>دامنه استفاده</span>';
        echo '<select name="calendar_scope" required>';
        echo '<option value="all">تمام تقویم‌های هم‌نوع</option>';
        echo '<option value="selected">فقط تقویم‌های منتخب</option>';
        echo '</select></label>';

        echo '<fieldset class="gfcb-credit-calendar-list" hidden>';
        echo '<legend>تقویم‌های مجاز</legend>';

        foreach ( GFCB_DB::get_calendars() as $calendar ) {
            if (
                ! in_array(
                    $calendar->type,
                    [ 'hourly', 'daily' ],
                    true
                )
            ) {
                continue;
            }

            echo '<div class="gfcb-credit-calendar-option" data-calendar-type="'
                . esc_attr( $calendar->type )
                . '"><label>';

            echo '<input type="checkbox" name="calendar_ids[]" value="'
                . esc_attr( (int) $calendar->id )
                . '"> '
                . esc_html(
                    $calendar->name
                        ?: 'تقویم #' . (int) $calendar->id
                )
                . '</label></div>';
        }

        echo '</fieldset>';
        echo '<p class="gfcb-credit-scope-message" role="alert"></p>';

        echo '<label class="gfcb-field"><span>تاریخ انقضا</span>';
        echo '<input type="text" class="gfcb-jdate" name="expires_at" readonly autocomplete="off" inputmode="none" placeholder="بدون انقضا؛ یا انتخاب تاریخ شمسی" dir="ltr">';
        echo '</label>';

        echo '<p class="description">';
        echo 'اعتبار تا پایان روز انتخاب‌شده معتبر است. مانده بین تقویم‌های مجاز مشترک خواهد بود.';
        echo '</p>';

        echo '</section></div>';

        echo '<footer class="gfcb-credit-create-actions">';
        echo '<span>پوشش فقط هزینه رزرو؛ نه افزودنی‌ها و فیلدهای قیمت‌دار.</span>';
        echo '<button type="submit" class="button button-primary">';
        echo 'ثبت اعتبار برای دریافت‌کنندگان';
        echo '</button></footer>';

        echo '</form></details>';
    }

    private static function render_single(
        int $credit_id
    ): void {
        $credit = GFCB_User_Credits::get(
            $credit_id
        );

        if ( ! $credit ) {
            echo '<div class="notice notice-error"><p>اعتبار یافت نشد.</p></div>';
            return;
        }

        $user = get_userdata(
            (int) $credit->user_id
        );

        $calendar_label = GFCB_User_Credits::calendar_scope_label(
            $credit
        );

        $available = GFCB_User_Credits::available(
            $credit
        );

        $ledger = GFCB_User_Credits::ledger(
            $credit_id
        );

        $is_amount = (
            (string) $credit->unit_type
            === GFCB_User_Credits::UNIT_AMOUNT
        );

        $unit = self::unit_label(
            (string) $credit->unit_type
        );

        $granted = $is_amount
            ? (float) $credit->granted_amount
            : (float) $credit->granted_quantity;

        $used = $is_amount
            ? (float) $credit->used_amount
            : (float) $credit->used_quantity;

        $held = $is_amount
            ? (float) $credit->held_amount
            : (float) $credit->held_quantity;

        $remaining = $is_amount
            ? (float) $available['amount']
            : (float) $available['quantity'];

        echo '<p><a href="'
            . esc_url(
                add_query_arg(
                    [
                        'page' => self::PAGE_SLUG,
                    ],
                    admin_url( 'admin.php' )
                )
            )
            . '">← بازگشت به اعتبارها</a></p>';

        echo '<div class="gfcb-panel-page-head">';
        echo '<div><h1>'
            . esc_html(
                (string) $credit->title
            )
            . '</h1><p>'
            . esc_html(
                $user
                    ? (string) $user->display_name
                    : 'کاربر حذف‌شده'
            )
            . ' - '
            . esc_html(
                $calendar_label
            )
            . '</p></div>';
        echo '</div>';

        echo '<div class="gfcb-dash-grid">';

        self::summary_box(
            'اعطاشده',
            self::value( $granted, $unit )
        );

        self::summary_box(
            'مصرف‌شده',
            self::value( $used, $unit )
        );

        self::summary_box(
            'رزروشده',
            self::value( $held, $unit )
        );

        self::summary_box(
            'مانده',
            self::value( $remaining, $unit )
        );

        echo '</div>';

        echo '<div class="gfcb-admin-two-col">';

        echo '<section class="gfcb-panel-card">';
        echo '<h2>اصلاح سقف اعتبار</h2>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_credit_adjust_'
                . $credit_id,
            'gfcb_credit_adjust_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_credit_adjust">';

        echo '<input type="hidden" name="credit_operation_id" value="'
            . esc_attr( wp_generate_uuid4() )
            . '">';
        echo '<input type="hidden" name="credit_id" value="'
            . esc_attr( $credit_id )
            . '">';
        echo '<input type="hidden" name="row_version" value="'
            . esc_attr( (int) $credit->row_version )
            . '">';

        echo '<table class="form-table gfcb-panel-form-table"><tbody>';

        echo '<tr><th>نوع اصلاح</th><td>';
        echo '<select name="direction">';
        echo '<option value="increase">افزایش</option>';
        echo '<option value="decrease">کاهش</option>';
        echo '</select>';
        echo '</td></tr>';

        echo '<tr><th>مقدار</th><td>';
        echo '<input type="number" name="value" min="0.01" step="0.01" required>';
        echo '<p class="description">واحد: '
            . esc_html( $unit )
            . '</p>';
        echo '</td></tr>';

        echo '<tr><th>دلیل</th><td>';
        echo '<textarea name="reason" rows="4" class="large-text" required></textarea>';
        echo '</td></tr>';

        echo '</tbody></table>';

        submit_button(
            'ثبت اصلاح'
        );

        echo '</form>';

        echo '<hr>';

        echo '<h2>وضعیت اعتبار</h2>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_credit_status_'
                . $credit_id,
            'gfcb_credit_status_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_credit_status">';

        echo '<input type="hidden" name="credit_operation_id" value="'
            . esc_attr( wp_generate_uuid4() )
            . '">';
        echo '<input type="hidden" name="credit_id" value="'
            . esc_attr( $credit_id )
            . '">';
        echo '<input type="hidden" name="row_version" value="'
            . esc_attr( (int) $credit->row_version )
            . '">';

        echo '<select name="status">';
        echo '<option value="active" '
            . selected(
                (string) $credit->status,
                GFCB_User_Credits::STATUS_ACTIVE,
                false
            )
            . '>فعال</option>';
        echo '<option value="disabled" '
            . selected(
                (string) $credit->status,
                GFCB_User_Credits::STATUS_DISABLED,
                false
            )
            . '>غیرفعال</option>';
        echo '</select>';

        echo '<textarea name="reason" rows="3" class="large-text" placeholder="دلیل تغییر وضعیت" required></textarea>';

        submit_button(
            'ذخیره وضعیت',
            'secondary'
        );

        echo '</form>';
        echo '</section>';

        echo '<section class="gfcb-panel-card">';
        echo '<h2>تاریخچه اعتبار</h2>';

        if ( empty( $ledger ) ) {
            echo '<p>تاریخچه‌ای ثبت نشده است.</p>';
        } else {
            echo '<div class="gfcb-table-wrap">';
            echo '<table class="gfcb-table">';
            echo '<thead><tr>';
            echo '<th>رویداد</th>';
            echo '<th>مقدار</th>';
            echo '<th>مبلغ</th>';
            echo '<th>رزرو</th>';
            echo '<th>تاریخ</th>';
            echo '</tr></thead><tbody>';

            foreach ( $ledger as $entry ) {
                echo '<tr>';
                echo '<td>'
                    . esc_html(
                        (string) $entry->event_type
                    )
                    . '</td>';
                echo '<td>'
                    . esc_html(
                        self::value(
                            (float) $entry->quantity,
                            $unit
                        )
                    )
                    . '</td>';
                echo '<td>'
                    . esc_html(
                        number_format_i18n(
                            (float) $entry->amount
                        )
                    )
                    . '</td>';
                echo '<td>'
                    . (
                        (int) $entry->reservation_id > 0
                            ? '#'
                                . esc_html(
                                    (string) $entry->reservation_id
                                )
                            : '—'
                    )
                    . '</td>';
                echo '<td>'
                    . esc_html(
                        self::datetime(
                            (string) $entry->created_at
                        )
                    )
                    . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table></div>';
        }

        echo '</section>';
        echo '</div>';
    }

    public static function handle_create(): void {
        self::require_access();

        check_admin_referer(
            'gfcb_credit_create',
            'gfcb_credit_create_nonce'
        );

        $ids = GFCB_Admin_User_Picker::validate_selection(
            $_POST['user_ids'] ?? ''
        );

        if ( is_wp_error( $ids ) ) {
            self::redirect_error(
                $ids->get_error_message()
            );
        }

        $read = static function ( string $key ): string {
            $value = $_POST[ $key ] ?? '';

            return is_scalar( $value )
                ? sanitize_text_field(
                    wp_unslash( (string) $value )
                )
                : '';
        };

        $request_id = $read(
            'credit_request_id'
        );

        if (
            ! preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $request_id
            )
        ) {
            self::redirect_error(
                'شناسه عملیات معتبر نیست؛ صفحه را دوباره باز کنید.'
            );
        }

        $type = sanitize_key(
            $read( 'credit_type' )
        );

        if (
            ! in_array(
                $type,
                [
                    GFCB_User_Credits::TYPE_FREE_DURATION,
                    GFCB_User_Credits::TYPE_FREE_DAYS,
                ],
                true
            )
        ) {
            self::redirect_error(
                'برای اعطای جدید فقط اعتبار ساعتی یا روزانه مجاز است.'
            );
        }

        $raw_quantity = GFCB_User_Identity::normalize_digits(
            $read( 'quantity' )
        );

        $quantity = is_numeric( $raw_quantity )
            ? (float) $raw_quantity
            : 0;

        $step = $type === GFCB_User_Credits::TYPE_FREE_DURATION
            ? 0.5
            : 1;

        if (
            ! is_finite( $quantity )
            || $quantity <= 0
            || abs(
                $quantity / $step
                    - round( $quantity / $step )
            ) > 0.000001
        ) {
            self::redirect_error(
                'ساعت باید مضرب نیم‌ساعت و تعداد روز باید عدد صحیح و مثبت باشد.'
            );
        }

        $payload = [
            'calendar_id' => 0,
            'credit_type' => $type,
            'title' => $read( 'title' ),
            'quantity' => $type
                === GFCB_User_Credits::TYPE_FREE_DURATION
                    ? round( $quantity * 60 )
                    : round( $quantity ),
            'amount' => 0,
            'max_uses' => 0,
            'starts_at' => '',
            'expires_at' => $read( 'expires_at' ),
            'restrictions' => [
                'minimum_order_amount' => 0,
                'include_addons' => 0,
                'calendar_scope' => $read(
                    'calendar_scope'
                ),
                'allowed_calendar_ids' => wp_unslash(
                    $_POST['calendar_ids'] ?? []
                ),
            ],
        ];

        if ( $payload['title'] === '' ) {
            self::redirect_error(
                'عنوان اعتبار الزامی است.'
            );
        }

        $scope = GFCB_User_Credits::validate_calendar_scope(
            0,
            $type,
            $payload['restrictions']
        );

        if ( is_wp_error( $scope ) ) {
            self::redirect_error(
                $scope->get_error_message()
            );
        }

        $payload['restrictions'] = array_merge(
            $payload['restrictions'],
            $scope
        );

        if (
            ! is_finite( $payload['quantity'] )
            || ! is_finite( $payload['amount'] )
            || ! is_finite(
                $payload['restrictions']['minimum_order_amount']
            )
        ) {
            self::redirect_error(
                'مقدار اعتبار معتبر نیست.'
            );
        }

        $expires_input = GFCB_User_Identity::normalize_digits(
            $payload['expires_at']
        );

        $payload['expires_at'] = '';

        if ( $expires_input !== '' ) {
            if (
                ! preg_match(
                    '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/D',
                    $expires_input,
                    $parts
                )
                || (int) $parts[1] < 1200
                || (int) $parts[2] < 1
                || (int) $parts[2] > 12
                || (int) $parts[3] < 1
                || (int) $parts[3] > GFCB_Jalali::days_in_month(
                    (int) $parts[1],
                    (int) $parts[2]
                )
            ) {
                self::redirect_error(
                    'تاریخ انقضای شمسی معتبر نیست.'
                );
            }

            [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian(
                (int) $parts[1],
                (int) $parts[2],
                (int) $parts[3]
            );

            if ( ! checkdate( $gm, $gd, $gy ) ) {
                self::redirect_error(
                    'تاریخ انقضا معتبر نیست.'
                );
            }

            $value = sprintf(
                '%04d-%02d-%02d 23:59:59',
                $gy,
                $gm,
                $gd
            );

            $expires = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $value,
                wp_timezone()
            );

            $errors = DateTimeImmutable::getLastErrors();

            if (
                ! $expires
                || (
                    is_array( $errors )
                    && (
                        $errors['warning_count']
                        || $errors['error_count']
                    )
                )
                || $expires->format(
                    'Y-m-d H:i:s'
                ) !== $value
                || $expires->getTimestamp() <= time()
            ) {
                self::redirect_error(
                    'تاریخ انقضا باید امروز یا یک روز آینده باشد.'
                );
            }

            $payload['expires_at'] = $expires->format(
                DateTimeInterface::ATOM
            );
        }

        $fingerprint = wp_json_encode(
            $payload
        );

        if ( ! is_string( $fingerprint ) ) {
            self::redirect_error(
                'اطلاعات اعتبار قابل پردازش نیست.'
            );
        }

        $report = [
            'success' => [],
            'failed' => [],
            'notification_queued' => 0,
            'notification_errors' => [],
        ];

        foreach ( $ids as $user_id ) {
            $result = GFCB_User_Credits::create_grant(
                $user_id,
                $payload['calendar_id'],
                $payload['credit_type'],
                $payload['title'],
                $payload['quantity'],
                $payload['amount'],
                $payload['max_uses'],
                $payload['starts_at'],
                $payload['expires_at'],
                $payload['restrictions'],
                get_current_user_id(),
                hash(
                    'sha256',
                    'credit-batch|'
                        . get_current_user_id()
                        . '|'
                        . $request_id
                        . '|'
                        . $user_id
                        . '|'
                        . $fingerprint
                )
            );

            if (
                is_wp_error( $result )
                || ! is_object( $result )
                || empty( $result->id )
            ) {
                $report['failed'][ $user_id ] =
                    is_wp_error( $result )
                        ? $result->get_error_message()
                        : 'ثبت اعتبار انجام نشد.';
            } else {
                $report['success'][ $user_id ] =
                    (int) $result->id;

                $notification = GFCB_Benefit_Notifications::credit_granted(
                    (int) $result->id
                );

                $report['notification_queued'] +=
                    $notification['queued'];

                if ( ! empty( $notification['errors'] ) ) {
                    $report['notification_errors'][ $user_id ] =
                        implode(
                            ' | ',
                            $notification['errors']
                        );
                }
            }
        }

        set_transient(
            'gfcb_credit_batch_'
                . get_current_user_id()
                . '_'
                . $request_id,
            $report,
            10 * MINUTE_IN_SECONDS
        );

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => self::PAGE_SLUG,
                    'gfcb_credit_batch' => $request_id,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function handle_adjust(): void {
        self::require_access();

        $raw_id = $_POST['credit_id'] ?? 0;

        $credit_id = is_scalar( $raw_id )
            ? absint( $raw_id )
            : 0;

        check_admin_referer(
            'gfcb_credit_adjust_' . $credit_id,
            'gfcb_credit_adjust_nonce'
        );

        $raw_version = $_POST['row_version'] ?? 0;

        $version = is_scalar( $raw_version )
            ? absint( $raw_version )
            : 0;

        if (
            $credit_id <= 0
            || $version <= 0
        ) {
            self::redirect_error(
                'شناسه یا نسخه اعتبار معتبر نیست؛ صفحه را تازه کنید.'
            );
        }

        $raw_value = $_POST['value'] ?? '';

        $value = is_scalar( $raw_value )
            ? GFCB_User_Identity::normalize_digits(
                sanitize_text_field(
                    wp_unslash(
                        (string) $raw_value
                    )
                )
            )
            : '';

        $raw_direction = $_POST['direction'] ?? '';

        $direction = is_string( $raw_direction )
            ? sanitize_key(
                wp_unslash( $raw_direction )
            )
            : '';

        $raw_reason = $_POST['reason'] ?? '';

        $reason = is_string( $raw_reason )
            ? sanitize_textarea_field(
                wp_unslash( $raw_reason )
            )
            : '';

        $result = GFCB_User_Credits::admin_adjust(
            $credit_id,
            $direction,
            is_numeric( $value )
                ? (float) $value
                : 0,
            $reason,
            get_current_user_id(),
            $version,
            self::operation_key(
                'adjust',
                $credit_id
            )
        );

        self::redirect_result(
            [
                'view' => $credit_id,
            ],
            $result
        );
    }

    public static function handle_status(): void {
        self::require_access();

        $raw_id = $_POST['credit_id'] ?? 0;

        $credit_id = is_scalar( $raw_id )
            ? absint( $raw_id )
            : 0;

        check_admin_referer(
            'gfcb_credit_status_' . $credit_id,
            'gfcb_credit_status_nonce'
        );

        $raw_version = $_POST['row_version'] ?? 0;

        $version = is_scalar( $raw_version )
            ? absint( $raw_version )
            : 0;

        if (
            $credit_id <= 0
            || $version <= 0
        ) {
            self::redirect_error(
                'شناسه یا نسخه اعتبار معتبر نیست؛ صفحه را تازه کنید.'
            );
        }

        $raw_status = $_POST['status'] ?? '';

        $status = is_string( $raw_status )
            ? sanitize_key(
                wp_unslash( $raw_status )
            )
            : '';

        $raw_reason = $_POST['reason'] ?? '';

        $reason = is_string( $raw_reason )
            ? sanitize_textarea_field(
                wp_unslash( $raw_reason )
            )
            : '';

        $result = GFCB_User_Credits::set_status(
            $credit_id,
            $status,
            $reason,
            get_current_user_id(),
            $version,
            self::operation_key(
                'status',
                $credit_id
            )
        );

        self::redirect_result(
            [
                'view' => $credit_id,
            ],
            $result
        );
    }

    private static function operation_key(
        string $action,
        int $credit_id
    ): string {
        $raw = $_POST['credit_operation_id'] ?? '';

        $id = is_string( $raw )
            ? sanitize_text_field(
                wp_unslash( $raw )
            )
            : '';

        if (
            ! preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $id
            )
        ) {
            self::redirect_error(
                'شناسه عملیات معتبر نیست؛ فرم را دوباره از صفحه تازه باز کنید.'
            );
        }

        return hash(
            'sha256',
            implode(
                '|',
                [
                    'credit-' . $action,
                    get_current_user_id(),
                    $credit_id,
                    $id,
                ]
            )
        );
    }

    private static function redirect_result(
        array $args,
        $result
    ): void {
        $args['page'] = self::PAGE_SLUG;

        if ( is_wp_error( $result ) ) {
            $args['gfcb_credit_error'] = rawurlencode(
                $result->get_error_message()
            );
        } else {
            $args['gfcb_credit_saved'] = 1;
        }

        wp_safe_redirect(
            add_query_arg(
                $args,
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    private static function redirect_error(
        string $message
    ): void {
        self::redirect_result(
            [],
            new WP_Error(
                'gfcb_credit_admin_error',
                $message
            )
        );
    }

    private static function render_notice(): void {
        $raw_batch = $_GET['gfcb_credit_batch']
            ?? '';

        $batch = is_string( $raw_batch )
            ? sanitize_text_field(
                wp_unslash( $raw_batch )
            )
            : '';

        if (
            preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $batch
            )
        ) {
            $report = get_transient(
                'gfcb_credit_batch_'
                    . get_current_user_id()
                    . '_'
                    . $batch
            );

            if ( is_array( $report ) ) {
                $success = (array) (
                    $report['success'] ?? []
                );

                $failed = (array) (
                    $report['failed'] ?? []
                );

                $notification_errors = (array) (
                    $report['notification_errors'] ?? []
                );

                $class = empty( $failed )
                    && empty( $notification_errors )
                        ? 'notice-success'
                        : 'notice-warning';

                echo '<div class="notice '
                    . esc_attr( $class )
                    . '"><p>';

                echo esc_html(
                    'ثبت اعتبار برای '
                        . count( $success )
                        . ' کاربر تأیید شد؛ ناموفق: '
                        . count( $failed )
                        . ' کاربر.'
                );

                echo '<br>'
                    . esc_html(
                        'پیام‌های ثبت‌شده در صف: '
                            . (int) (
                                $report['notification_queued'] ?? 0
                            )
                            . '؛ این تعداد، تأیید تحویل پیام نیست.'
                    );

                foreach (
                    $notification_errors
                    as $user_id => $error
                ) {
                    echo '<br>'
                        . esc_html(
                            'اطلاع‌رسانی کاربر #'
                                . (int) $user_id
                                . ': '
                                . (string) $error
                        );
                }

                echo '</p>';

                if ( ! empty( $failed ) ) {
                    echo '<ul>';

                    foreach (
                        $failed
                        as $user_id => $message
                    ) {
                        echo '<li>'
                            . esc_html(
                                'کاربر #'
                                    . (int) $user_id
                                    . ': '
                                    . (string) $message
                            )
                            . '</li>';
                    }

                    echo '</ul>';
                }

                echo '</div>';
            } else {
                echo '<div class="notice notice-info"><p>';
                echo 'گزارش موقت این عملیات در دسترس نیست. پیش از ارسال عملیات تازه، سوابق اعتبارها را بررسی کنید.';
                echo '</p></div>';
            }

            return;
        }

        if ( ! empty( $_GET['gfcb_credit_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo 'عملیات اعتبار با موفقیت انجام شد.';
            echo '</p></div>';
        }

        if ( ! empty( $_GET['gfcb_credit_error'] ) ) {
            $raw_error = $_GET['gfcb_credit_error'];

            echo '<div class="notice notice-error"><p>';

            echo esc_html(
                is_string( $raw_error )
                    ? sanitize_text_field(
                        wp_unslash( $raw_error )
                    )
                    : 'خطای نامعتبر'
            );

            echo '</p></div>';
        }
    }

    private static function status_tab(
        string $key,
        string $label,
        int $count,
        string $current
    ): void {
        $args = [
            'page' => self::PAGE_SLUG,
        ];

        if ( $key !== '' ) {
            $args['status'] = $key;
        }

        echo '<a class="gfcb-res-status-tab'
            . ( $current === $key ? ' is-active' : '' )
            . '" href="'
            . esc_url(
                add_query_arg(
                    $args,
                    admin_url( 'admin.php' )
                )
            )
            . '">';

        echo esc_html( $label );
        echo ' <span class="gfcb-tab-count">'
            . esc_html( number_format_i18n( $count ) )
            . '</span>';
        echo '</a>';
    }

    private static function summary_box(
        string $label,
        string $value
    ): void {
        echo '<div class="gfcb-dash-card">';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '<strong>' . esc_html( $value ) . '</strong>';
        echo '</div>';
    }

    private static function unit_label(
        string $unit
    ): string {
        $labels = [
            GFCB_User_Credits::UNIT_MINUTE  => 'دقیقه',
            GFCB_User_Credits::UNIT_DAY     => 'روز',
            GFCB_User_Credits::UNIT_AMOUNT  => 'تومان',
            GFCB_User_Credits::UNIT_USE     => 'بار',
            GFCB_User_Credits::UNIT_PERCENT => 'درصد',
        ];

        return $labels[ $unit ]
            ?? $unit;
    }

    private static function value(
        float $value,
        string $unit
    ): string {
        return GFCB_User_Credits::format_quantity(
            $value,
            $unit
        );
    }


    private static function status_label(
        string $status
    ): string {
        $labels = [
            GFCB_User_Credits::STATUS_ACTIVE   => 'فعال',
            GFCB_User_Credits::STATUS_DISABLED => 'غیرفعال',
            GFCB_User_Credits::STATUS_EXPIRED  => 'منقضی‌شده',
        ];

        return $labels[ $status ]
            ?? $status;
    }

    private static function datetime(
        string $value
    ): string {
        $timestamp = strtotime(
            $value
        );

        return $timestamp
            ? wp_date( 'Y/m/d H:i', $timestamp )
            : $value;
    }

    private static function require_access(): void {
        if (
            current_user_can( 'manage_options' )
            || current_user_can( 'gfcb_manage_reservations' )
        ) {
            return;
        }

        wp_die(
            'شما اجازه مدیریت اعتبارها را ندارید.',
            'دسترسی غیرمجاز',
            [
                'response' => 403,
            ]
        );
    }
}