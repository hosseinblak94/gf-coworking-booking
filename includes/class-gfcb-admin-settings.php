<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Admin_Settings {

    private static function can_manage_calendars(): bool {
        return current_user_can(
            'manage_options'
        );
    }

    public static function init(): void {
        add_action( 'admin_post_gfcb_save_appearance', [ __CLASS__, 'handle_save_appearance' ] );
        add_action( 'wp_ajax_gfcb_admin_save_coupon',  [ __CLASS__, 'ajax_save_coupon' ] );
        add_action( 'wp_ajax_gfcb_admin_delete_coupon', [ __CLASS__, 'ajax_delete_coupon' ] );
        add_action( 'wp_ajax_gfcb_admin_save_tax',     [ __CLASS__, 'ajax_save_tax' ] );
        add_action( 'wp_ajax_gfcb_admin_save_addon',   [ __CLASS__, 'ajax_save_addon' ] );
        add_action( 'wp_ajax_gfcb_admin_delete_addon', [ __CLASS__, 'ajax_delete_addon' ] );
        add_action( 'wp_ajax_gfcb_admin_save_official', [ __CLASS__, 'ajax_save_official' ] );
        add_action( 'wp_ajax_gfcb_admin_fetch_official', [ __CLASS__, 'ajax_fetch_official' ] );
    }
    public static function render_tax_tab(): void {
        $tax = GFCB_Pricing::get_tax_settings();
        ?>
        <div class="gfcb-panel">
            <div class="gfcb-panel-head">
                <div class="gfcb-panel-head-icon">٪</div>
                <div class="gfcb-panel-head-text">
                    <h2>مالیات بر ارزش افزوده</h2>
                    <p>درصد مالیات را تنظیم کنید. مالیات روی مبلغ نهایی، بعد از اعمال تخفیف و کد تخفیف محاسبه می‌شود.</p>
                </div>
            </div>

            <div class="gfcb-panel-grid">
                <div class="gfcb-panel-card gfcb-tax-form">
                    <label class="gfcb-toggle">
                        <input type="checkbox" class="gfcb-tax-enabled" <?php checked( $tax['enabled'] ); ?>>
                        <span class="gfcb-toggle-track"><span class="gfcb-toggle-dot"></span></span>
                        <span class="gfcb-toggle-label">مالیات بر ارزش افزوده فعال باشد</span>
                    </label>

                    <div class="gfcb-field">
                        <label>درصد مالیات</label>
                        <input type="number" class="gfcb-tax-percent" min="0" max="100" step="0.01"
                               value="<?php echo esc_attr( $tax['percent'] ); ?>" placeholder="مثلاً ۹">
                    </div>

                    <div class="gfcb-panel-actions">
                        <button type="button" class="gfcb-btn-primary gfcb-tax-save">ذخیره تنظیمات مالیات</button>
                        <span class="gfcb-tax-msg gfcb-panel-msg"></span>
                    </div>
                </div>

                <div class="gfcb-panel-note">
                    <div class="gfcb-panel-note-icon">💡</div>
                    <p>وقتی مالیات فعال باشد، به‌صورت خودکار در پیش‌نمایش سفارش کاربر و در مبلغ نهایی پرداخت اعمال می‌شود.</p>
                </div>
            </div>
        </div>
        <?php
    }
    
    public static function render_addons_tab(): void {
        $addons    = GFCB_Addons::get_all();
        $calendars = GFCB_DB::get_calendars();

        $calendar_names = [];

        foreach ( $calendars as $calendar ) {
            $calendar_id = absint(
                $calendar->id ?? 0
            );

            if ( $calendar_id <= 0 ) {
                continue;
            }

            $calendar_names[ $calendar_id ] = (string) (
                $calendar->name
                ?: 'تقویم #' . $calendar_id
            );
        }

        ?>
        <div class="gfcb-panel">
            <div class="gfcb-panel-head">
                <div class="gfcb-panel-head-icon">➕</div>
                <div class="gfcb-panel-head-text">
                    <h2>افزودنی‌ها</h2>
                    <p>افزودنی‌هایی مثل «اینترنت نامحدود» یا «کمد» بسازید و مشخص کنید در کدام تقویم‌ها و با چه قیمتی در دسترس باشند.</p>
                </div>
            </div>
            <div class="gfcb-panel-grid gfcb-grid-list">
                <div class="gfcb-panel-card">
                    <div class="gfcb-panel-card-head">
                        <h3 class="gfcb-panel-card-title">افزودنی‌های ساخته‌شده</h3>
                        <button type="button" class="gfcb-btn-primary gfcb-addon-new">+ افزودنی جدید</button>
                    </div>

                <div class="gfcb-addon-list" style="margin-top:14px;">
                    <?php if ( empty( $addons ) ) : ?>
                        <p class="gfcb-fs-hint">هنوز افزودنی‌ای ساخته نشده است.</p>
                    <?php else : foreach ( $addons as $a ) :
                        $inv = ( $a->inventory === null )
                            ? 'بی‌نهایت'
                            : (int) $a->inventory;

                        $price_lbl = (
                            (float) $a->price <= 0
                        )
                            ? 'رایگان'
                            : number_format_i18n( $a->price ) . ' تومان';

                        $addon_calendar_ids = GFCB_Addons::decode_calendar_ids(
                            $a->calendar_ids
                        );

                        if ( empty( $addon_calendar_ids ) ) {
                            $addon_calendar_label = 'همه تقویم‌ها';
                        } else {
                            $addon_calendar_labels = [];

                            foreach ( $addon_calendar_ids as $addon_calendar_id ) {
                                $addon_calendar_labels[] = $calendar_names[
                                    $addon_calendar_id
                                ] ?? 'تقویم #' . $addon_calendar_id;
                            }

                            $addon_calendar_label = implode(
                                '، ',
                                $addon_calendar_labels
                            );
                        }

                        ?>
                        <div class="gfcb-addon-card" data-id="<?php echo esc_attr( $a->id ); ?>"
                             data-json="<?php echo esc_attr( wp_json_encode( [
                                 'id'            => (int) $a->id,
                                 'name'          => $a->name,
                                 'description'   => $a->description,
                                 'price'         => (float) $a->price,
                                 'pricing_basis' => $a->pricing_basis,
                                 'inventory'     => $a->inventory === null ? '' : (int) $a->inventory,
                                 'calendar_ids'  => GFCB_Addons::decode_calendar_ids( $a->calendar_ids ),
                                 'quantity_enabled' => (int) ( $a->quantity_enabled ?? 1 ),
                                 'is_required'   => (int) $a->is_required,
                                 'icon'          => $a->icon,
                                 'color'         => $a->color,
                                 'is_active'     => (int) $a->is_active,
                                 'sort_order'    => (int) $a->sort_order,
                             ] ) ); ?>">
                            <div class="gfcb-addon-card-head">
                                <b><?php echo esc_html( $a->name ); ?></b>
                                <?php if ( ! (int) $a->is_active ) : ?><span class="gfcb-badge-off">غیرفعال</span><?php endif; ?>
                                <?php if ( (int) $a->is_required ) : ?><span class="gfcb-badge-req">اجباری</span><?php endif; ?>
                            </div>
                            <div class="gfcb-addon-card-meta">
                                <span><?php echo esc_html( $price_lbl ); ?></span>
                                <span>|</span>
                                <span><?php echo esc_html( GFCB_Addons::basis_label( $a->pricing_basis ) ); ?></span>
                                <span>|</span>
                                <span>موجودی: <?php echo esc_html( $inv ); ?></span>
                                <span>|</span>
                                <span class="gfcb-addon-calendar-label">
                                    تقویم‌ها:
                                    <?php echo esc_html( $addon_calendar_label ); ?>
                                </span>
                            </div>
                            <div class="gfcb-addon-card-actions">
                                <button type="button" class="button gfcb-addon-edit">ویرایش</button>
                                <button type="button" class="button gfcb-addon-delete">حذف</button>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
                </div>

                <div class="gfcb-panel-card">
                    <div class="gfcb-addon-form" style="display:none;">
                        <h3 class="gfcb-panel-card-title gfcb-addon-form-title">افزودنی جدید</h3>
                    <input type="hidden" class="gfcb-addon-id" value="0">

                    <label>نام افزودنی</label>
                    <input type="text" class="gfcb-addon-name" placeholder="مثلاً اینترنت نامحدود">

                    <label>توضیح کوتاه</label>
                    <input type="text" class="gfcb-addon-desc" placeholder="متن کوتاه توضیح">

                    <label>قیمت به تومان (صفر یعنی رایگان)</label>
                    <input type="number" class="gfcb-addon-price" min="0" step="1000" value="0">

                    <label>مبنای محاسبه قیمت</label>
                    <select class="gfcb-addon-basis">
                        <option value="flat">مقدار ثابت</option>
                        <option value="per_person">بر اساس تعداد افراد</option>
                        <option value="per_person_unit">بر اساس تعداد افراد × واحدهای رزرو</option>
                    </select>

                    <label class="gfcb-check">
                        <input type="checkbox" class="gfcb-addon-inf-inv"> موجودی بی‌نهایت
                    </label>
                    <label class="gfcb-addon-inv-wrap">موجودی</label>
                    <input type="number" class="gfcb-addon-inv" min="0" step="1" value="">

                    <div class="gfcb-addon-calendar-scope">
                        <label class="gfcb-addon-section-label">
                            دسترسی افزودنی در تقویم‌ها
                        </label>

                        <div class="gfcb-addon-scope-options">
                            <label class="gfcb-addon-scope-option">
                                <input
                                    type="radio"
                                    name="gfcb_addon_calendar_scope"
                                    class="gfcb-addon-scope"
                                    value="all"
                                    checked
                                >
                                <span>
                                    <b>همه تقویم‌ها</b>
                                    <small>این افزودنی در تمام تقویم‌های فعلی و آینده نمایش داده شود.</small>
                                </span>
                            </label>

                            <label class="gfcb-addon-scope-option">
                                <input
                                    type="radio"
                                    name="gfcb_addon_calendar_scope"
                                    class="gfcb-addon-scope"
                                    value="selected"
                                >
                                <span>
                                    <b>فقط تقویم‌های انتخاب‌شده</b>
                                    <small>افزودنی فقط در تقویم‌هایی که انتخاب می‌کنید فعال باشد.</small>
                                </span>
                            </label>
                        </div>

                        <div class="gfcb-addon-calendar-selector" style="display:none;">
                            <?php if ( empty( $calendars ) ) : ?>
                                <div class="notice notice-warning inline">
                                    <p>هنوز تقویمی ایجاد نشده است.</p>
                                </div>
                            <?php else : ?>
                                <div class="gfcb-addon-calendar-toolbar">
                                    <button
                                        type="button"
                                        class="button gfcb-addon-cal-select-all"
                                    >
                                        انتخاب همه
                                    </button>

                                    <button
                                        type="button"
                                        class="button gfcb-addon-cal-clear"
                                    >
                                        پاک‌کردن انتخاب‌ها
                                    </button>
                                </div>

                                <div class="gfcb-addon-cals">
                                    <?php foreach ( $calendars as $calendar ) : ?>
                                        <?php
                                        $calendar_id = absint(
                                            $calendar->id ?? 0
                                        );

                                        if ( $calendar_id <= 0 ) {
                                            continue;
                                        }

                                        $calendar_name = (string) (
                                            $calendar->name
                                            ?: 'تقویم #' . $calendar_id
                                        );
                                        ?>

                                        <label class="gfcb-addon-calendar-item">
                                            <input
                                                type="checkbox"
                                                class="gfcb-addon-cal"
                                                value="<?php echo esc_attr( $calendar_id ); ?>"
                                            >

                                            <span>
                                                <?php echo esc_html( $calendar_name ); ?>
                                            </span>

                                            <?php if ( empty( $calendar->is_active ) ) : ?>
                                                <small>غیرفعال</small>
                                            <?php endif; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <label>آیکون (ایموجی یا متن کوتاه)</label>
                    <input type="text" class="gfcb-addon-icon" maxlength="64" placeholder="مثلاً 📶">

                    <label>رنگ برچسب (مثل #4f46e5)</label>
                    <input type="text" class="gfcb-addon-color" placeholder="#4f46e5">

                    <label class="gfcb-check">
                        <input type="checkbox" class="gfcb-addon-quantity-enabled"> امکان انتخاب تعداد افزودنی
                    </label>
                    <p class="description">
                        اگر غیرفعال باشد، تعداد انتخابی همیشه یک است.
                        مبنای محاسبه قیمت، مستقل از این گزینه اعمال می‌شود.
                    </p>

                    <label class="gfcb-check">
                        <input type="checkbox" class="gfcb-addon-required"> افزودنی اجباری باشد
                    </label>

                    <label class="gfcb-check">
                        <input type="checkbox" class="gfcb-addon-active" checked> فعال باشد
                    </label>

                    <label>ترتیب نمایش</label>
                    <input type="number" class="gfcb-addon-sort" step="1" value="0">

                    <div style="margin-top:14px;">
                        <button type="button" class="button button-primary gfcb-addon-save">ذخیره</button>
                        <button type="button" class="button gfcb-addon-cancel">انصراف</button>
                    </div>
                    <div class="gfcb-addon-msg gfcb-panel-msg"></div>
                    </div>
                    <div class="gfcb-addon-empty gfcb-panel-empty">برای افزودن یا ویرایش، از ستون کناری یک افزودنی انتخاب کنید.</div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function ajax_save_addon(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );
        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error( [ 'message' => 'دسترسی مجاز نیست.' ] );
        }

        $id = absint(
            $_POST['id'] ?? 0
        );

        $calendar_scope = sanitize_key(
            wp_unslash(
                $_POST['calendar_scope'] ?? 'all'
            )
        );

        $calendar_ids = isset( $_POST['calendar_ids'] )
            && is_array( $_POST['calendar_ids'] )
                ? array_values(
                    array_unique(
                        array_filter(
                            array_map(
                                'absint',
                                wp_unslash(
                                    $_POST['calendar_ids']
                                )
                            )
                        )
                    )
                )
                : [];

        if (
            $calendar_scope === 'selected'
            && empty( $calendar_ids )
        ) {
            wp_send_json_error(
                [
                    'message' => 'حداقل یک تقویم را برای افزودنی انتخاب کنید.',
                ],
                400
            );
        }

        if ( $calendar_scope !== 'selected' ) {
            $calendar_ids = [];
        }

        $res = GFCB_Addons::save( [
            'name'          => $_POST['name'] ?? '',
            'description'   => $_POST['description'] ?? '',
            'price'         => $_POST['price'] ?? 0,
            'pricing_basis' => $_POST['pricing_basis'] ?? 'flat',
            'inventory'      => $_POST['inventory'] ?? '',
            'calendar_scope' => $calendar_scope,
            'calendar_ids'   => $calendar_ids,
            'quantity_enabled' => ! empty( $_POST['quantity_enabled'] ),
            'is_required'    => ! empty( $_POST['is_required'] ),
            'icon'          => $_POST['icon'] ?? '',
            'color'         => $_POST['color'] ?? '',
            'is_active'     => ! empty( $_POST['is_active'] ),
            'sort_order'    => $_POST['sort_order'] ?? 0,
        ], $id );

        if ( is_wp_error( $res ) ) {
            wp_send_json_error( [ 'message' => $res->get_error_message() ] );
        }

        wp_send_json_success( [ 'message' => 'افزودنی ذخیره شد.', 'id' => (int) $res ] );
    }

    public static function ajax_delete_addon(): void {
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
                    'message' => 'شناسه افزودنی نامعتبر است.',
                ],
                400
            );
        }

        $result = GFCB_Addons::delete( $id );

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
                'message' => 'افزودنی حذف شد.',
            ]
        );
    }


    public static function ajax_save_tax(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );
        if ( ! self::can_manage_calendars() ) wp_send_json_error( [ 'message' => 'دسترسی مجاز نیست.' ] );

        $enabled = ! empty( $_POST['enabled'] );
        $percent = max( 0, min( 100, (float) ( $_POST['percent'] ?? 0 ) ) );

        update_option( 'gfcb_tax_enabled', $enabled );
        update_option( 'gfcb_tax_percent', $percent );

        wp_send_json_success( [ 'message' => 'تنظیمات مالیات ذخیره شد.' ] );
    }
    
    public static function render_official_holidays_tab(): void {
        [ $today_jy ] = GFCB_Jalali::today_jalali();
        $year = absint( $_GET['official_year'] ?? $today_jy );
        if ( $year < 1300 || $year > 1600 ) { $year = $today_jy; }

        $all = get_option( GFCB_Admin::official_holidays_option_key(), [] );
        if ( ! is_array( $all ) ) { $all = []; }
        $items = ( is_array( $all[ $year ] ?? null ) ) ? $all[ $year ] : [];

        // نگاشت تاریخ شمسی → عنوان، برای مصرف در JS.
        $map = [];
        foreach ( $items as $it ) {
            $d = GFCB_Admin::fa_to_en_digits( (string) ( $it['date'] ?? '' ) );
            if ( preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $d, $m ) ) {
                $key = sprintf( '%04d/%02d/%02d', (int) $m[1], (int) $m[2], (int) $m[3] );
                $map[ $key ] = (string) ( $it['title'] ?? 'تعطیل رسمی' );
            }
        }

        $count = count( $map );
        ?>
        <div class="gfcb-panel gfcb-official-page gfcb-official-cal" data-year="<?php echo esc_attr( $year ); ?>"
             data-holidays="<?php echo esc_attr( wp_json_encode( (object) $map ) ); ?>">
            <div class="gfcb-panel-head">
                <div class="gfcb-panel-head-icon">📅</div>
                <div class="gfcb-panel-head-text">
                    <h2>تقویم رسمی</h2>
                    <p>روی هر روز کلیک کنید تا تعطیل/فعال شود. جمعه‌ها به‌صورت خودکار تعطیل هستند.</p>
                </div>
            </div>

            <div class="gfcb-official-toolbar">
                <div class="gfcb-official-year-nav">
                    <a class="gfcb-btn-sm" href="<?php echo esc_url( add_query_arg( [ 'page' => 'gfcb-config', 'tab' => 'official', 'official_year' => $year - 1 ], admin_url( 'admin.php' ) ) ); ?>">‹ سال قبل</a>
                    <b class="gfcb-official-year-label"><?php echo esc_html( $year ); ?></b>
                    <a class="gfcb-btn-sm" href="<?php echo esc_url( add_query_arg( [ 'page' => 'gfcb-config', 'tab' => 'official', 'official_year' => $year + 1 ], admin_url( 'admin.php' ) ) ); ?>">سال بعد ›</a>
                </div>
                <div class="gfcb-official-legend">
                    <span><i class="gfcb-lg gfcb-lg-holiday"></i> تعطیل رسمی</span>
                    <span><i class="gfcb-lg gfcb-lg-friday"></i> جمعه</span>
                </div>
                <div class="gfcb-official-counter">مجموع تعطیلات رسمی امسال: <b class="gfcb-official-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></b></div>
            </div>

            <div class="gfcb-official-months">
                <?php
                $weekday_labels = [ 'ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج' ];
                for ( $mn = 1; $mn <= 12; $mn++ ) :
                    $month = GFCB_Jalali::build_month( $year, $mn );
                ?>
                <div class="gfcb-official-month">
                    <div class="gfcb-official-month-name"><?php echo esc_html( $month['name'] ); ?></div>
                    <div class="gfcb-official-weekdays">
                        <?php foreach ( $weekday_labels as $wl ) : ?>
                            <span<?php echo ( $wl === 'ج' ) ? ' class="is-friday"' : ''; ?>><?php echo esc_html( $wl ); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="gfcb-official-grid">
                        <?php
                        $first_col = $month['days'][0]['col'] ?? 0;
                        for ( $sp = 0; $sp < $first_col; $sp++ ) { echo '<span class="gfcb-od gfcb-od-empty"></span>'; }
                        foreach ( $month['days'] as $day ) :
                            $jkey = sprintf( '%04d/%02d/%02d', $year, $mn, $day['jd'] );
                            $is_friday = ( (int) $day['col'] === 6 );
                            $has_entry = isset( $map[ $jkey ] );
                            $entry_title = $has_entry ? (string) $map[ $jkey ] : '';
                            // جمعه‌ی معمولی (عنوان «جمعه») فقط زرد؛ جمعه‌ی مناسبت‌دار یا روز عادیِ تعطیل، قرمز.
                            $is_occasion = $has_entry && ( $entry_title !== 'جمعه' );
                            $cls = 'gfcb-od';
                            if ( $is_friday )   { $cls .= ' is-friday'; }
                            if ( $is_occasion ) { $cls .= ' is-holiday'; }
                            $title = $has_entry ? $entry_title : '';
                        ?>
                            <span class="<?php echo esc_attr( $cls ); ?>"
                                  data-date="<?php echo esc_attr( $jkey ); ?>"
                                  data-title="<?php echo esc_attr( $title ); ?>"
                                  title="<?php echo esc_attr( $title ); ?>"><?php echo esc_html( $day['jd'] ); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endfor; ?>
            </div>

            <div class="gfcb-panel-actions" style="margin-top:18px;">
                <button type="button" class="gfcb-btn-primary gfcb-official-save">ذخیره تعطیلی‌ها</button>
                <button type="button" class="gfcb-btn-sm gfcb-official-fetch">دریافت خودکار تعطیلات از اینترنت</button>
                <button type="button" class="gfcb-btn-sm gfcb-official-reset">پاک‌کردن مناسبت‌ها و حفظ جمعه‌ها</button>
                <span class="gfcb-official-saved" style="display:none;color:#22c55e;margin-right:10px;">ذخیره شد ✓</span>
            </div>

            <p class="gfcb-panel-hint" style="margin-top:12px;">این تعطیلی‌ها هنگام ساخت تقویم رزرو جدید، در صورت انتخاب «با تعطیلی‌های رسمی»، روی روزهای تقویم اعمال می‌شوند.</p>
            <p class="gfcb-panel-hint" style="margin-top:6px;">برای سال جاری، اطلاعات مستقیماً از تقویم زنده time.ir دریافت می‌شود. برای سال‌های دیگر از آرشیو pipe2time.ir استفاده می‌شود که ممکن است شامل اصلاحات جدید تقویم نباشد.</p>
        </div>
        <?php
    }

    /** ذخیره‌ی تعطیلی‌های رسمی یک سال (AJAX). */
    public static function ajax_save_official(): void {
        check_ajax_referer( 'gfcb_admin', 'nonce' );
        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error( [ 'message' => 'دسترسی مجاز نیست.' ] );
        }

        $year = absint( $_POST['year'] ?? 0 );
        if ( $year < 1300 || $year > 1600 ) {
            wp_send_json_error( [ 'message' => 'سال نامعتبر است.' ] );
        }

        $raw = isset( $_POST['holidays'] ) && is_array( $_POST['holidays'] ) ? wp_unslash( $_POST['holidays'] ) : [];
        $items = [];
        foreach ( $raw as $r ) {
            $date  = GFCB_Admin::fa_to_en_digits( (string) ( $r['date'] ?? '' ) );
            $title = sanitize_text_field(
                (string) (
                    $r['title'] ?? ''
                )
            );

            if (
                preg_match(
                    '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/',
                    $date,
                    $m
                )
            ) {
                $item_year  = (int) $m[1];
                $item_month = (int) $m[2];
                $item_day   = (int) $m[3];

                $normalized_date = sprintf(
                    '%04d/%02d/%02d',
                    $item_year,
                    $item_month,
                    $item_day
                );

                $items[] = [
                    'date'  => $normalized_date,
                    'title' => $title !== ''
                        ? $title
                        : 'تعطیل رسمی',
                ];
            }
        }

        // افزودن خودکار همه‌ی جمعه‌های سال به‌عنوان تعطیل رسمی.
        $has = [];
        foreach ( $items as $it ) { $has[ (string) $it['date'] ] = true; }

        for ( $mn = 1; $mn <= 12; $mn++ ) {
            $month = GFCB_Jalali::build_month( $year, $mn );
            foreach ( $month['days'] as $day ) {
                if ( (int) $day['col'] === 6 ) { // جمعه
                    $jkey = sprintf( '%04d/%02d/%02d', $year, $mn, (int) $day['jd'] );
                    if ( empty( $has[ $jkey ] ) ) {
                        $items[] = [ 'date' => $jkey, 'title' => 'جمعه' ];
                        $has[ $jkey ] = true;
                    }
                }
            }
        }

        $previous_all = get_option(
            GFCB_Admin::official_holidays_option_key(),
            []
        );

        if ( ! is_array( $previous_all ) ) {
            $previous_all = [];
        }

        $all = $previous_all;
        $all[ $year ] = $items;

        update_option(
            GFCB_Admin::official_holidays_option_key(),
            $all,
            false
        );

        $sync = GFCB_Admin::sync_official_holidays_to_calendars(
            $previous_all,
            $all
        );

        wp_send_json_success(
            [
                'count'              => count( $items ),
                'synced_calendars'   => (int) $sync['calendars_updated'],
                'synced_days'        => (int) $sync['days_updated'],
                'legacy_adopted'     => (int) $sync['legacy_adopted'],
                'sync_failed'        => count( $sync['failed_calendars'] ),
            ]
        );
    }
    public static function ajax_fetch_official(): void {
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

        $year = absint(
            $_POST['year'] ?? 0
        );

        if (
            $year < 1390
            || $year > 1410
        ) {
            wp_send_json_error(
                [
                    'message' => 'دریافت خودکار اطلاعات برای سال‌های ۱۳۹۰ تا ۱۴۱۰ پشتیبانی می‌شود.',
                ],
                400
            );
        }

        [ $current_jalali_year ] = GFCB_Jalali::today_jalali();

        if ( $year === (int) $current_jalali_year ) {
            /*
             * صفحه سالانه time.ir به‌صورت Server Rendered در دسترس است.
             * این مسیر فقط سال جاری جلالی را برمی‌گرداند و ?year را نادیده می‌گیرد.
             */
            $url = apply_filters(
                'gfcb_time_ir_events_html_url',
                'https://www.time.ir/event-year',
                $year
            );

            $response = wp_safe_remote_get(
                $url,
                [
                    'timeout'     => 25,
                    'redirection' => 3,
                    'headers'     => [
                        'Accept'        => 'text/html,application/xhtml+xml',
                        'Cache-Control' => 'no-cache',
                        'User-Agent'    => 'Mozilla/5.0 (compatible; GF-Coworking-Booking/'
                            . (
                                defined( 'GFCB_VERSION' )
                                    ? GFCB_VERSION
                                    : 'unknown'
                            )
                            . '; +' . home_url( '/' ) . ')',
                    ],
                ]
            );

            if ( is_wp_error( $response ) ) {
                wp_send_json_error(
                    [
                        'message' => 'ارتباط مستقیم با time.ir برقرار نشد: '
                            . sanitize_text_field(
                                $response->get_error_message()
                            )
                            . '؛ اطلاعات قبلی تغییر نکردند.',
                    ],
                    502
                );
            }

            $status_code = (int) wp_remote_retrieve_response_code(
                $response
            );

            if ( $status_code !== 200 ) {
                wp_send_json_error(
                    [
                        'message' => 'time.ir صفحه تقویم سال جاری را با پاسخ معتبر برنگرداند. کد پاسخ: '
                            . $status_code
                            . '؛ اطلاعات قبلی تغییر نکردند.',
                    ],
                    502
                );
            }

            $body = (string) wp_remote_retrieve_body(
                $response
            );

            if (
                trim( $body ) === ''
                || strlen( $body ) > 5 * MB_IN_BYTES
            ) {
                wp_send_json_error(
                    [
                        'message' => 'پاسخ صفحه تقویم time.ir خالی یا بیش از اندازه بزرگ است؛ اطلاعات قبلی تغییر نکردند.',
                    ],
                    502
                );
            }

            $holidays = self::parse_time_ir_event_year_html(
                $body,
                $year
            );

            $source = 'time.ir-live';
        } else {
            /*
             * آینه pipe2time.ir یک snapshot آرشیوی است، نه فید زنده.
             * برای سال‌هایی غیر از سال جاری، مسیر قدیمی حفظ می‌شود.
             */
            $url = sprintf(
                'https://hmarzban.github.io/pipe2time.ir/api/%d/events.json',
                $year
            );

            $url = apply_filters(
                'gfcb_time_ir_events_json_url',
                $url,
                $year
            );

            $response = wp_safe_remote_get(
                $url,
                [
                    'timeout'     => 20,
                    'redirection' => 2,
                    'headers'     => [
                        'Accept'     => 'application/json',
                        'User-Agent' => 'GF-Coworking-Booking/'
                            . (
                                defined( 'GFCB_VERSION' )
                                    ? GFCB_VERSION
                                    : 'unknown'
                            ),
                    ],
                ]
            );

            if ( is_wp_error( $response ) ) {
                wp_send_json_error(
                    [
                        'message' => 'دریافت آرشیو تعطیلات ناموفق بود: '
                            . sanitize_text_field(
                                $response->get_error_message()
                            ),
                    ],
                    502
                );
            }

            $status_code = (int) wp_remote_retrieve_response_code(
                $response
            );

            if ( $status_code !== 200 ) {
                wp_send_json_error(
                    [
                        'message' => 'آرشیو تقویم پاسخ معتبر نداد. کد پاسخ: '
                            . $status_code,
                    ],
                    502
                );
            }

            $body = (string) wp_remote_retrieve_body(
                $response
            );

            if (
                trim( $body ) === ''
                || strlen( $body ) > 5 * MB_IN_BYTES
            ) {
                wp_send_json_error(
                    [
                        'message' => 'پاسخ آرشیو تقویم خالی یا بیش از اندازه بزرگ بود.',
                    ],
                    502
                );
            }

            $decoded = json_decode(
                $body,
                true
            );

            if (
                json_last_error() !== JSON_ERROR_NONE
                || ! is_array( $decoded )
            ) {
                wp_send_json_error(
                    [
                        'message' => 'ساختار پاسخ آرشیو تقویم معتبر نیست.',
                    ],
                    502
                );
            }

            $holidays = self::parse_time_ir_events_json(
                $decoded,
                $year
            );

            $source = 'pipe2time-snapshot';
        }

        if ( empty( $holidays ) ) {
            wp_send_json_error(
                [
                    'message' => (
                        $source === 'time.ir-live'
                            ? 'هیچ تعطیلی رسمی معتبری از صفحه زنده time.ir استخراج نشد. ممکن است ساختار صفحه تغییر کرده باشد.'
                            : 'هیچ تعطیلی رسمی معتبری در آرشیو سال انتخاب‌شده پیدا نشد.'
                    )
                    . ' داده‌های قبلی تغییر نکردند.',
                ],
                404
            );
        }

        wp_send_json_success(
            [
                'holidays' => $holidays,
                'count'    => count( $holidays ),
                'source'   => $source,
            ]
        );
    }

    /**
     * استخراج تعطیلات رسمی از HTML زنده تقویم سالانه time.ir.
     *
     * نام کلاس‌ها در time.ir دارای hash هستند؛ بنابراین فقط بخش‌های
     * معنایی EventListItem، __root__date، __root__event و __holiday بررسی می‌شوند.
     */
    private static function parse_time_ir_event_year_html(
        string $html,
        int $year
    ): array {
        if (
            preg_match_all(
                '#<div class="EventListItem[^"]*__root[^"]*">(.*?)</div>#s',
                $html,
                $matches
            ) === false
        ) {
            return [];
        }

        $month_names = [
            'فروردین' => 1,
            'اردیبهشت' => 2,
            'خرداد' => 3,
            'تیر' => 4,
            'مرداد' => 5,
            'امرداد' => 5,
            'شهریور' => 6,
            'مهر' => 7,
            'آبان' => 8,
            'آذر' => 9,
            'دی' => 10,
            'بهمن' => 11,
            'اسفند' => 12,
        ];

        $holidays = [];

        foreach ( $matches[1] as $row ) {
            if ( ! str_contains( $row, '__holiday' ) ) {
                continue;
            }

            if (
                preg_match(
                    '#__root__date[^"]*"[^>]*>(.*?)</span>#s',
                    $row,
                    $date_match
                ) !== 1
                || preg_match(
                    '#__root__event[^"]*"[^>]*>(.*?)</span>#s',
                    $row,
                    $event_match
                ) !== 1
            ) {
                continue;
            }

            $date_text = html_entity_decode(
                wp_strip_all_tags( $date_match[1] ),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );

            $date_text = GFCB_Admin::fa_to_en_digits(
                $date_text
            );

            $date_text = trim(
                preg_replace(
                    '/[\x{00A0}\x{200B}-\x{200F}\s]+/u',
                    ' ',
                    $date_text
                )
            );

            if (
                ! preg_match(
                    '/^(\d{1,2})\s+(.+)$/u',
                    $date_text,
                    $date_parts
                )
            ) {
                continue;
            }

            $day = absint( $date_parts[1] );

            $month_name = preg_replace(
                '/[\x{064B}-\x{0652}\x{0670}]/u',
                '',
                trim( $date_parts[2] )
            );

            $month_name = str_replace(
                [ 'ي', 'ك', '‌', '​' ],
                [ 'ی', 'ک', '', '' ],
                is_string( $month_name ) ? $month_name : ''
            );

            $month_name = preg_replace(
                '/\s+/u',
                '',
                $month_name
            );

            $month = $month_names[ $month_name ] ?? 0;

            if (
                $month < 1
                || $month > 12
                || $day < 1
                || $day > GFCB_Jalali::days_in_month( $year, $month )
            ) {
                continue;
            }

            $title = html_entity_decode(
                wp_strip_all_tags( $event_match[1] ),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );

            $title = trim(
                preg_replace(
                    '/[\x{00A0}\x{200B}-\x{200F}\s]+/u',
                    ' ',
                    $title
                )
            );

            $title = sanitize_text_field(
                is_string( $title ) ? $title : ''
            );

            if ( $title === '' ) {
                continue;
            }

            $date = sprintf(
                '%04d/%02d/%02d',
                $year,
                $month,
                $day
            );

            if ( isset( $holidays[ $date ] ) ) {
                $existing_title = (string) $holidays[ $date ]['title'];

                if (
                    $existing_title !== $title
                    && ! str_contains( $existing_title, $title )
                ) {
                    $holidays[ $date ]['title'] = $existing_title
                        . '، '
                        . $title;
                }

                continue;
            }

            $holidays[ $date ] = [
                'date'  => $date,
                'title' => $title,
            ];
        }

        ksort( $holidays );

        return array_values( $holidays );
    }
    /**
     * استخراج تعطیلات رسمی از صفحه‌ی سالانه time.ir.
     *
     * time.ir مناسبت‌ها را داخل divهای EventListItem دارد و تعطیلی‌ها
     * با کلاس‌های __date__holiday یا __event__holiday مشخص می‌شوند.
     */
    private static function parse_time_ir_events_json(
        array $payload,
        int $year
    ): array {
        $events = [];

        $collect_events = function (
            array $items
        ) use (
            &$collect_events,
            &$events
        ): void {
            foreach ( $items as $item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }

                if (
                    array_key_exists( 'isHoliday', $item )
                    && isset( $item['jDate'] )
                ) {
                    $events[] = $item;
                    continue;
                }

                if (
                    isset( $item['events'] )
                    && is_array( $item['events'] )
                ) {
                    $collect_events(
                        $item['events']
                    );

                    continue;
                }

                $contains_arrays = false;

                foreach ( $item as $value ) {
                    if ( is_array( $value ) ) {
                        $contains_arrays = true;
                        break;
                    }
                }

                if ( $contains_arrays ) {
                    $collect_events(
                        $item
                    );
                }
            }
        };

        $collect_events(
            $payload
        );

        $holidays = [];

        foreach ( $events as $event ) {
            $is_holiday = (
                $event['isHoliday'] === true
                || $event['isHoliday'] === 1
                || $event['isHoliday'] === '1'
                || $event['isHoliday'] === 'true'
            );

            if ( ! $is_holiday ) {
                continue;
            }

            $jalali_date = GFCB_Admin::fa_to_en_digits(
                (string) (
                    $event['jDate'] ?? ''
                )
            );

            $jalali_date = str_replace(
                '-',
                '/',
                trim( $jalali_date )
            );

            if (
                ! preg_match(
                    '/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/',
                    $jalali_date,
                    $date_match
                )
            ) {
                continue;
            }

            $event_year  = (int) $date_match[1];
            $event_month = (int) $date_match[2];
            $event_day   = (int) $date_match[3];

            if (
                $event_year !== $year
                || $event_month < 1
                || $event_month > 12
                || $event_day < 1
                || $event_day > 31
            ) {
                continue;
            }

            $date = sprintf(
                '%04d/%02d/%02d',
                $event_year,
                $event_month,
                $event_day
            );

            $title = GFCB_Admin::fa_to_en_digits(
                (string) (
                    $event['text'] ?? ''
                )
            );

            $title = html_entity_decode(
                $title,
                ENT_QUOTES,
                'UTF-8'
            );

            $title = wp_strip_all_tags(
                $title
            );

            /*
             * پیشوند تاریخ ابتدای عنوان حذف می‌شود:
             * 1 فروردین جشن نوروز → جشن نوروز
             */
            $title = preg_replace(
                '/^\s*\d{1,2}\s+[^\s]+\s*/u',
                '',
                $title
            );

            /*
             * توضیحات تاریخ قمری یا میلادی داخل کروشه حذف می‌شوند.
             */
            $title = preg_replace(
                '/\x5B[^\x5D]+\x5D/u',
                '',
                (string) $title
            );

            $title = trim(
                preg_replace(
                    '/\s+/u',
                    ' ',
                    (string) $title
                )
            );

            if ( $title === '' ) {
                $title = 'تعطیل رسمی';
            }

            $title = sanitize_text_field(
                $title
            );

            if ( isset( $holidays[ $date ] ) ) {
                $existing_title = (string) (
                    $holidays[ $date ]['title']
                    ?? ''
                );

                if (
                    $existing_title !== $title
                    && mb_strpos(
                        $existing_title,
                        $title
                    ) === false
                ) {
                    $holidays[ $date ]['title'] = $existing_title
                        . '، '
                        . $title;
                }

                continue;
            }

            $holidays[ $date ] = [
                'date'  => $date,
                'title' => $title,
            ];
        }

        ksort(
            $holidays
        );

        return array_values(
            $holidays
        );
    }

    /* ---------------- تب کوپن‌ها ---------------- */
    public static function render_coupons_tab(): void {
        $coupons   = GFCB_Coupons::get_all();
        $calendars = GFCB_DB::get_calendars();
        $edit_id   = absint( $_GET['coupon'] ?? 0 );
        $editing   = $edit_id ? GFCB_Coupons::get( $edit_id ) : null;

        if ( ! GFCB_DB::coupon_first_order_schema_ready() ) {
            echo '<div class="notice notice-error"><p>ستون‌های جدید کوپن کامل نصب نشده‌اند؛ ذخیره و استفاده از کوپن متوقف است.</p></div>';
            return;
        }

        $expires_j = '';

        if (
            $editing
            && $editing->expires_at
            && preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $editing->expires_at
            )
        ) {
            $expires_j = GFCB_Admin::greg_to_jalali_slash(
                $editing->expires_at
            );
        }

        $allowed_user_ids = $editing
            ? json_decode(
                (string) ( $editing->allowed_user_ids ?? '[]' ),
                true
            )
            : [];

        $allowed_user_ids = is_array( $allowed_user_ids )
            ? array_map( 'absint', $allowed_user_ids )
            : [];

        $seed_user_id = GFCB_Admin_Customers::seed_user_id();

        if ( ! $editing && $seed_user_id > 0 ) {
            $allowed_user_ids = [ $seed_user_id ];
        }

        $coupon_scope = $editing
            ? (string) $editing->scope_type
            : ( $seed_user_id > 0 ? 'users' : 'public' );
        ?>
        <div class="gfcb-panel gfcb-coupons-panel">
            <div class="gfcb-panel-head">
                <div class="gfcb-panel-head-icon">%</div>
                <div class="gfcb-panel-head-text">
                    <h2>کدهای تخفیف</h2>
                    <p>مدیریت کدهای موجود و تنظیم شرایط کد تخفیف، بدون اسکرول افقی.</p>
                </div>
            </div>

            <div class="gfcb-panel-card gfcb-coupon-list-card">
                <h3 class="gfcb-panel-card-title">کدهای تخفیف موجود</h3>

                <?php if ( $coupons ) : ?>
                    <table class="gfcb-table gfcb-coupons-table">
                        <caption class="screen-reader-text">فهرست کدهای تخفیف</caption>
                        <thead>
                            <tr>
                                <th scope="col">کد</th>
                                <th scope="col">نوع</th>
                                <th scope="col">مقدار</th>
                                <th scope="col">استفاده</th>
                                <th scope="col">شرط اولین سفارش</th>
                                <th scope="col">جمع‌شونده</th>
                                <th scope="col">انقضا</th>
                                <th scope="col">وضعیت</th>
                                <th scope="col">عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $coupons as $cp ) : ?>
                                <?php
                                $exp_j = (
                                    $cp->expires_at
                                    && preg_match(
                                        '/^\d{4}-\d{2}-\d{2}$/',
                                        $cp->expires_at
                                    )
                                )
                                    ? GFCB_Admin::greg_to_jalali_slash(
                                        $cp->expires_at
                                    )
                                    : '';

                                $first_order_label = [
                                    'none' => 'بدون شرط',
                                    'global' => 'اولین سفارش کلی',
                                    'calendar' => 'اولین سفارش تقویم #'
                                        . (int) $cp->calendar_id,
                                ][ $cp->first_order_scope ] ?? 'نامعتبر';
                                ?>

                                <tr>
                                    <td data-label="کد">
                                        <b dir="ltr"><?php echo esc_html( $cp->code ); ?></b>
                                    </td>

                                    <td data-label="نوع">
                                        <span><?php echo $cp->type === 'fixed' ? 'مبلغ ثابت' : 'درصدی'; ?></span>
                                    </td>

                                    <td data-label="مقدار">
                                        <span><?php
                                            echo $cp->type === 'fixed'
                                                ? esc_html(
                                                    number_format_i18n(
                                                        $cp->amount
                                                    )
                                                ) . ' تومان'
                                                : esc_html(
                                                    (int) $cp->amount
                                                ) . '٪';
                                        ?></span>
                                    </td>

                                    <td data-label="استفاده">
                                        <span><?php
                                            echo esc_html(
                                                (int) $cp->used_count
                                            );

                                            echo (int) $cp->usage_limit > 0
                                                ? ' / ' . (int) $cp->usage_limit
                                                : '';
                                        ?></span>
                                    </td>

                                    <td data-label="شرط اولین سفارش">
                                        <span><?php echo esc_html( $first_order_label ); ?></span>
                                    </td>

                                    <td data-label="جمع‌شونده">
                                        <span><?php echo (int) $cp->stackable ? 'بله' : 'خیر'; ?></span>
                                    </td>

                                    <td data-label="انقضا">
                                        <span><?php echo esc_html( $exp_j ?: 'بدون انقضا' ); ?></span>
                                    </td>

                                    <td data-label="وضعیت">
                                        <span class="gfcb-coupon-status <?php echo (int) $cp->is_active ? 'is-active' : 'is-inactive'; ?>">
                                            <?php echo (int) $cp->is_active ? 'فعال' : 'غیرفعال'; ?>
                                        </span>
                                    </td>

                                    <td data-label="عملیات">
                                        <a
                                            class="gfcb-coupon-edit"
                                            href="?page=gfcb-settings&tab=coupons&coupon=<?php echo esc_attr( $cp->id ); ?>"
                                        >ویرایش</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <p class="description">هنوز کد تخفیفی ساخته نشده است.</p>
                <?php endif; ?>
            </div>

            <div class="gfcb-panel-card gfcb-coupon-editor-card">
                <h3 class="gfcb-panel-card-title">
                    <?php echo $editing ? 'ویرایش کد تخفیف' : 'کد تخفیف جدید'; ?>
                </h3>

                <div class="gfcb-coupon-form" data-id="<?php echo esc_attr( $editing->id ?? 0 ); ?>">
                    <div class="gfcb-coupon-fields">
                        <div class="gfcb-field">
                            <label for="gfcb-cp-code">کد تخفیف (انگلیسی/عدد)</label>
                            <input
                                id="gfcb-cp-code"
                                type="text"
                                class="gfcb-cp-code"
                                dir="ltr"
                                value="<?php echo esc_attr( $editing->code ?? '' ); ?>"
                                placeholder="مثلاً NOWRUZ1405"
                            >
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-type">نوع تخفیف</label>
                            <select id="gfcb-cp-type" class="gfcb-cp-type">
                                <option value="percent" <?php selected( $editing->type ?? 'percent', 'percent' ); ?>>درصدی</option>
                                <option value="fixed" <?php selected( $editing->type ?? '', 'fixed' ); ?>>مبلغ ثابت (تومان)</option>
                            </select>
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-amount">مقدار (درصد یا تومان)</label>
                            <input
                                id="gfcb-cp-amount"
                                type="number"
                                class="gfcb-cp-amount"
                                min="0"
                                step="1"
                                value="<?php echo esc_attr( (int) round( $editing->amount ?? 0 ) ); ?>"
                            >
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-min">حداقل مبلغ سفارش (تومان، ۰ = بدون محدودیت)</label>
                            <input
                                id="gfcb-cp-min"
                                type="number"
                                class="gfcb-cp-min"
                                min="0"
                                step="1"
                                value="<?php echo esc_attr( (int) round( $editing->min_total ?? 0 ) ); ?>"
                            >
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-limit">سقف تعداد استفاده (۰ = نامحدود)</label>
                            <input
                                id="gfcb-cp-limit"
                                type="number"
                                class="gfcb-cp-limit"
                                min="0"
                                step="1"
                                value="<?php echo esc_attr( (int) ( $editing->usage_limit ?? 0 ) ); ?>"
                            >
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-user-limit">سقف استفاده هر کاربر (۰ = نامحدود)</label>
                            <input
                                id="gfcb-cp-user-limit"
                                type="number"
                                class="gfcb-cp-user-limit"
                                min="0"
                                step="1"
                                value="<?php echo esc_attr( (int) ( $editing->per_user_limit ?? 0 ) ); ?>"
                            >
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-scope">دامنه کد تخفیف</label>
                            <select id="gfcb-cp-scope" class="gfcb-cp-scope">
                                <option value="public" <?php selected( $coupon_scope, 'public' ); ?>>عمومی</option>
                                <option value="users" <?php selected( $coupon_scope, 'users' ); ?>>کاربران مشخص</option>
                            </select>
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-cal">مخصوص تقویم (اختیاری)</label>
                            <select id="gfcb-cp-cal" class="gfcb-cp-cal">
                                <option value="0">همه تقویم‌ها</option>
                                <?php foreach ( $calendars as $c ) : ?>
                                    <option
                                        value="<?php echo esc_attr( $c->id ); ?>"
                                        <?php selected( (int) ( $editing->calendar_id ?? 0 ), (int) $c->id ); ?>
                                    ><?php echo esc_html( $c->name ?: ( '#' . $c->id ) ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="gfcb-coupon-user-scope gfcb-coupon-full">
                            <label>انتخاب کاربران مجاز</label>
                            <?php
                            GFCB_Admin_User_Picker::render(
                                'allowed_user_ids',
                                $allowed_user_ids,
                                'gfcb-cp-users'
                            );
                            ?>
                            <p class="description">این کد فقط برای کاربران انتخاب‌شده قابل استفاده است.</p>
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-first-order">شرط اولین سفارش</label>
                            <select id="gfcb-cp-first-order" class="gfcb-cp-first-order">
                                <option value="none" <?php selected( $editing->first_order_scope ?? 'none', 'none' ); ?>>بدون شرط اولین سفارش</option>
                                <option value="global" <?php selected( $editing->first_order_scope ?? 'none', 'global' ); ?>>اولین سفارش کلی حساب در این سایت</option>
                                <option value="calendar" <?php selected( $editing->first_order_scope ?? 'none', 'calendar' ); ?>>اولین سفارش حساب در تقویم انتخابی</option>
                            </select>
                        </div>

                        <div class="gfcb-field">
                            <label for="gfcb-cp-expires">تاریخ انقضا (شمسی، خالی = بدون انقضا)</label>
                            <input
                                id="gfcb-cp-expires"
                                type="text"
                                class="gfcb-cp-expires gfcb-jdate"
                                dir="ltr"
                                readonly
                                value="<?php echo esc_attr( $expires_j ); ?>"
                                placeholder="انتخاب تاریخ"
                            >
                        </div>

                        <p class="description gfcb-coupon-full">
                            حالت تقویمی به انتخاب یک تقویم مشخص نیاز دارد.
                            صلاحیت هنگام Hold سفارش تثبیت می‌شود، نه بر اساس ترتیب اولین پرداخت.
                            لغو یا بازپرداخت سفارش دارای سابقه پرداخت، صلاحیت را بازنمی‌گرداند.
                        </p>
                    </div>

                    <div class="gfcb-coupon-options">
                        <div>
                            <label class="gfcb-check">
                                <input
                                    type="checkbox"
                                    class="gfcb-cp-stackable"
                                    <?php checked( (int) ( $editing->stackable ?? 0 ), 1 ); ?>
                                >
                                جمع‌شونده با تخفیف حجمی باشد
                            </label>
                            <p class="description">
                                اگر تیک نخورد، فقط یکی از «کد تخفیف» یا «تخفیف حجمی»
                                — هرکدام بیشتر باشد — اعمال می‌شود.
                            </p>
                        </div>

                        <div>
                            <label class="gfcb-check">
                                <input
                                    type="checkbox"
                                    class="gfcb-cp-active"
                                    <?php checked( (int) ( $editing->is_active ?? 1 ), 1 ); ?>
                                >
                                فعال باشد
                            </label>
                        </div>
                    </div>

                    <div class="gfcb-panel-actions gfcb-coupon-actions">
                        <button type="button" class="gfcb-cp-save">
                            <?php echo $editing ? 'ذخیره تغییرات' : 'ایجاد کد'; ?>
                        </button>

                        <?php if ( $editing ) : ?>
                            <a class="gfcb-btn-new" href="?page=gfcb-settings&tab=coupons">+ کد جدید</a>
                            <button
                                type="button"
                                class="gfcb-cp-delete"
                                data-id="<?php echo esc_attr( $editing->id ); ?>"
                            >حذف کد</button>
                        <?php endif; ?>
                    </div>

                    <div class="gfcb-cp-msg gfcb-panel-msg" role="status" aria-live="polite"></div>
                </div>
            </div>
        </div>
        <?php
    }
    /* -------- AJAX کوپن -------- */
    public static function ajax_save_coupon(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if ( ! self::can_manage_calendars() ) {
            wp_send_json_error(
                [ 'message' => 'دسترسی مجاز نیست.' ]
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

        $id = absint( $read( 'id' ) );

        $previous = $id > 0
            ? GFCB_Coupons::get( $id )
            : null;

        if (
            $id > 0
            && ! $previous
        ) {
            wp_send_json_error(
                [
                    'message' => 'کد تخفیف موردنظر یافت نشد.',
                ]
            );
        }

        $scope = $read( 'scope_type' );
        $first_order_scope = $_POST['first_order_scope'] ?? null;
        $raw_calendar = $_POST['calendar_id'] ?? null;
        if (
            ! is_string( $first_order_scope )
            || ! in_array( $first_order_scope, [ 'none', 'global', 'calendar' ], true )
            || ! is_string( $raw_calendar )
            || ! preg_match( '/^(?:0|[1-9][0-9]{0,18})$/D', $raw_calendar )
            || (string) (int) $raw_calendar !== $raw_calendar
        ) {
            wp_send_json_error( [ 'message' => 'شرط اولین سفارش یا تقویم معتبر نیست؛ صفحه مدیریت را تازه کنید.' ] );
        }
        $calendar_id = (int) $raw_calendar;

        if (
            ! in_array(
                $scope,
                [ 'public', 'users' ],
                true
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'دامنه کد تخفیف معتبر نیست.',
                ]
            );
        }

        $ids = [];

        if ( $scope === 'users' ) {
            $old_ids = $previous
                ? json_decode(
                    (string) $previous->allowed_user_ids,
                    true
                )
                : [];

            $limit = max(
                GFCB_Admin_User_Picker::MAX_SELECTION,
                is_array( $old_ids )
                    ? count( $old_ids )
                    : 0
            );

            $ids = GFCB_Admin_User_Picker::validate_selection(
                $_POST['allowed_user_ids'] ?? '',
                $limit
            );

            if ( is_wp_error( $ids ) ) {
                wp_send_json_error(
                    [
                        'message' => $ids->get_error_message(),
                    ]
                );
            }
        }

        $expires_g = '';

        $raw_exp = GFCB_Admin::fa_to_en_digits(
            $read( 'expires_at' )
        );

        if ( $raw_exp !== '' ) {
            if (
                ! preg_match(
                    '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/',
                    $raw_exp,
                    $parts
                )
                || (int) $parts[1] < 1
                || (int) $parts[2] < 1
                || (int) $parts[2] > 12
                || (int) $parts[3] < 1
                || (int) $parts[3] > GFCB_Jalali::days_in_month(
                    (int) $parts[1],
                    (int) $parts[2]
                )
            ) {
                wp_send_json_error(
                    [
                        'message' => 'تاریخ انقضای شمسی معتبر نیست.',
                    ]
                );
            }

            [ $gy, $gm, $gd ] = GFCB_Jalali::jalali_to_gregorian(
                (int) $parts[1],
                (int) $parts[2],
                (int) $parts[3]
            );

            if ( ! checkdate( $gm, $gd, $gy ) ) {
                wp_send_json_error(
                    [
                        'message' => 'تاریخ انقضا معتبر نیست.',
                    ]
                );
            }

            $expires_g = sprintf(
                '%04d-%02d-%02d',
                $gy,
                $gm,
                $gd
            );
        }

        foreach ( [ 'amount', 'min_total' ] as $key ) {
            if (
                ! is_finite(
                    (float) $read( $key )
                )
            ) {
                wp_send_json_error(
                    [
                        'message' => 'مبلغ کد تخفیف معتبر نیست.',
                    ]
                );
            }
        }

        $result = GFCB_Coupons::save(
            [
                'code' => $read( 'code' ),
                'type' => $read( 'type' ),
                'amount' => $read( 'amount' ),
                'min_total' => $read( 'min_total' ),
                'usage_limit' => $read( 'usage_limit' ),
                'per_user_limit' => $read( 'per_user_limit' ),
                'scope_type' => $scope,
                'allowed_user_ids' => $ids,
                'stackable' => ! empty( $_POST['stackable'] ),
                'calendar_id' => $calendar_id,
                'first_order_scope' => $first_order_scope,
                'expires_at' => $expires_g,
                'is_active' => ! empty( $_POST['is_active'] ),
            ],
            $id
        );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error(
                [
                    'message' => $result->get_error_message(),
                ]
            );
        }

        $notification = GFCB_Benefit_Notifications::coupon_assigned(
            (int) $result,
            $previous
        );

        $message = 'کد تخفیف ذخیره شد. پیام‌های صف‌شده: '
            . $notification['queued']
            . '.';

        if ( ! empty( $notification['errors'] ) ) {
            $message .= ' برای برخی اطلاع‌رسانی‌ها خطا ثبت شد؛ لاگ‌ها را بررسی کنید.';
        }

        wp_send_json_success(
            [
                'id' => $result,
                'message' => $message,
                'notifications' => $notification,
            ]
        );
    }

    public static function ajax_delete_coupon(): void {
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
                    'message' => 'شناسه کد تخفیف نامعتبر است.',
                ],
                400
            );
        }

        $result = GFCB_Coupons::delete( $id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error(
                [
                    'message' => $result->get_error_message(),
                ],
                $result->get_error_code() === 'coupon_has_usage' ? 409 : 500
            );
        }

        wp_send_json_success(
            [
                'message' => 'کد تخفیف حذف شد.',
            ]
        );
    }
    
    public static function handle_save_appearance(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'دسترسی مجاز نیست.' ); }
        check_admin_referer( 'gfcb_save_appearance' );
        if ( ! empty( $_GET['gfcb_reset'] ) ) {
            delete_option( GFCB_Theme::OPTION );
        } else {
            GFCB_Theme::save( $_POST['gfcb_colors'] ?? [] );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=gfcb-settings&tab=appearance&saved=1' ) );
        exit;
    }

    public static function render_appearance_tab(): void {
        $colors = GFCB_Theme::colors();
        $labels = GFCB_Theme::labels();
        if ( isset( $_GET['saved'] ) ) {
            echo '<div class="notice notice-success inline"><p>رنگ‌ها ذخیره شد.</p></div>';
        }
        ?>
        <div class="gfcb-panel gfcb-appearance">
            <div class="gfcb-panel-head">
                <div class="gfcb-panel-head-icon">🎨</div>
                <div class="gfcb-panel-head-text">
                    <h2>ظاهر و رنگ‌ها</h2>
                    <p>رنگ‌های افزونه را متناسب با برند خود تنظیم کنید. تغییرات پس از ذخیره در کل پنل و فرم رزرو اعمال می‌شوند.</p>
                </div>
            </div>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'gfcb_save_appearance' ); ?>
                <input type="hidden" name="action" value="gfcb_save_appearance">
                <div class="gfcb-panel-card">
                    <div class="gfcb-appearance-grid">
                        <?php foreach ( $labels as $key => $label ) : ?>
                            <label class="gfcb-appearance-row">
                                <span class="gfcb-appearance-label"><?php echo esc_html( $label ); ?></span>
                                <span class="gfcb-appearance-picker">
                                    <input type="color" name="gfcb_colors[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $colors[ $key ] ); ?>">
                                    <code><?php echo esc_html( $colors[ $key ] ); ?></code>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="gfcb-panel-actions">
                        <button type="submit" class="gfcb-btn-primary">ذخیره رنگ‌ها</button>
                        <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gfcb_save_appearance&gfcb_reset=1' ), 'gfcb_save_appearance' ) ); ?>" class="gfcb-btn-new" onclick="return confirm('رنگ‌ها به حالت پیش‌فرض بازگردند؟');">بازگردانی به پیش‌فرض</a>
                    </div>
                </div>
            </form>
        </div>
        <?php
    }
}