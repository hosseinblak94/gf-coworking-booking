<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * تنظیمات درگاه پرداخت و شماره‌گذاری سفارش‌ها.
 */
class GFCB_Admin_Payment_Settings {

    const SLUG = 'gfcb';

    public static function init(): void {
        add_action(
            'admin_post_gfcb_save_gateway',
            [
                __CLASS__,
                'handle_save_gateway',
            ]
        );

        add_action(
            'admin_post_gfcb_save_codes',
            [
                __CLASS__,
                'handle_save_codes',
            ]
        );
    }

    private static function require_manage_options(): void {
        if (
            current_user_can(
                'manage_options'
            )
        ) {
            return;
        }

        wp_die(
            'شما اجازه مدیریت تنظیمات پرداخت را ندارید.',
            'خطای دسترسی',
            [
                'response'  => 403,
                'back_link' => true,
            ]
        );
    }

    public static function render_gateway(): void {
        self::require_manage_options();

        $options = get_option(
            'gfcb_gateway_settings',
            []
        );

        if ( ! is_array( $options ) ) {
            $options = [];
        }

        $merchant = esc_attr(
            $options['zarinpal_merchant_id'] ?? ''
        );

        $active_gateway = $options['active_gateway']
            ?? 'zarinpal';

        $result_page = absint(
            $options['result_page'] ?? 0
        );

        if ( isset( $_GET['gfcb_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>تنظیمات ذخیره شد.</p></div>';
        }

        echo '<div class="wrap gfcb-admin-wrap"><div class="gfcb-panel gfcb-gateway-panel">';
        echo '<div class="gfcb-panel-head"><div class="gfcb-panel-head-icon">💳</div><div class="gfcb-panel-head-text"><h2>درگاه پرداخت</h2><p>تنظیمات درگاه پرداخت و صفحه نتیجه را مدیریت کنید.</p></div></div>';

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

        wp_nonce_field(
            'gfcb_save_gateway',
            'gfcb_gateway_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_gateway">';
        echo '<div class="gfcb-panel-card"><table class="form-table gfcb-panel-form-table"><tbody>';

        echo '<tr><th><label>درگاه فعال</label></th><td>';
        echo '<select name="active_gateway" id="gfcb-active-gateway">';
        echo '<option value="zarinpal"' . selected( $active_gateway, 'zarinpal', false ) . '>زرین‌پال</option>';
        echo '<option value="zibal"' . selected( $active_gateway, 'zibal', false ) . '>زیبال</option>';
        echo '<option value="sadad"' . selected( $active_gateway, 'sadad', false ) . '>سداد (بانک ملی)</option>';
        echo '<option value="parsian"' . selected( $active_gateway, 'parsian', false ) . '>پارسیان (PEC)</option>';
        echo '</select>';
        echo '</td></tr>';

        echo '<tr class="gfcb-gw-row" data-gw="zarinpal"><th><label>مرچنت‌کد زرین‌پال</label></th><td>';
        echo '<input type="text" class="regular-text" name="zarinpal_merchant_id" value="' . $merchant . '" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" dir="ltr">';
        echo '<p class="description">کد ۳۶ کاراکتری پذیرنده از پنل زرین‌پال.</p>';
        echo '</td></tr>';

        echo '<tr class="gfcb-gw-row" data-gw="zibal"><th><label>مرچنت زیبال</label></th><td>';
        echo '<input type="text" class="regular-text" name="zibal_merchant" value="' . esc_attr( $options['zibal_merchant'] ?? '' ) . '" placeholder="zibal یا کد مرچنت" dir="ltr">';
        echo '<p class="description">برای تست می‌توانید از مقدار <code>zibal</code> استفاده کنید.</p>';
        echo '</td></tr>';

        echo '<tr class="gfcb-gw-row" data-gw="sadad"><th><label>مرچنت‌آیدی سداد</label></th><td>';
        echo '<input type="text" class="regular-text" name="sadad_merchant_id" value="' . esc_attr( $options['sadad_merchant_id'] ?? '' ) . '" dir="ltr">';
        echo '</td></tr>';

        echo '<tr class="gfcb-gw-row" data-gw="sadad"><th><label>ترمینال‌آیدی سداد</label></th><td>';
        echo '<input type="text" class="regular-text" name="sadad_terminal_id" value="' . esc_attr( $options['sadad_terminal_id'] ?? '' ) . '" dir="ltr">';
        echo '</td></tr>';

        echo '<tr class="gfcb-gw-row" data-gw="sadad"><th><label>کلید سداد (Base64)</label></th><td>';
        echo '<input type="password" class="regular-text" name="sadad_key" value="' . esc_attr( $options['sadad_key'] ?? '' ) . '" dir="ltr" autocomplete="new-password">';
        echo '<p class="description">کلید رمزنگاری دریافت‌شده از بانک ملی.</p>';
        echo '</td></tr>';

        echo '<tr class="gfcb-gw-row" data-gw="parsian"><th><label>پین ترمینال پارسیان</label></th><td>';
        echo '<input type="password" class="regular-text" name="parsian_pin" value="' . esc_attr( $options['parsian_pin'] ?? '' ) . '" dir="ltr" autocomplete="new-password">';
        echo '<p class="description">LoginAccount یا پین ترمینال پارسیان. این درگاه به php-soap نیاز دارد.</p>';
        echo '</td></tr>';

        echo '<tr><th>واحد پول</th><td>';
        echo '<strong>تومان (IRT)</strong>';
        echo '<p class="description">تمام قیمت‌ها و مبالغ سفارش‌های جدید به تومان هستند. تبدیل لازم برای ارسال مبلغ به درگاه، فقط داخل رابط درگاه انجام می‌شود.</p>';
        echo '</td></tr>';

        echo '<tr><th><label>صفحه نتیجه پشتیبان</label></th><td>';

        wp_dropdown_pages(
            [
                'name'              => 'result_page',
                'selected'          => $result_page,
                'show_option_none'  => '— صفحه اصلی سایت —',
                'option_none_value' => 0,
            ]
        );

        echo '<p class="description">این صفحه فقط وقتی استفاده می‌شود که URL صفحه مبدأ رزرو در دسترس نباشد. صفحه انتخاب‌شده باید شورت‌کد <code>[gfcb_result]</code> داشته باشد.</p>';
        echo '</td></tr>';

        echo '<tr><th><label>متن‌های نتیجه پرداخت</label></th><td>';
        echo '<p class="description">متن نتیجه پرداخت برای هر تقویم از تب «تأییدیه‌ها» تنظیم می‌شود.</p>';
        echo '</td></tr>';

        echo '<tr><th>ورود کاربر</th><td>';
        echo '<strong>همیشه اجباری</strong>';
        echo '<p class="description">مشاهده تقویم و قیمت‌ها آزاد است؛ ثبت رزرو و شروع پرداخت فقط پس از ورود به حساب کاربری انجام می‌شود.</p>';
        echo '</td></tr>';

        echo '</tbody></table></div>';

        submit_button(
            'ذخیره تنظیمات',
            'primary',
            'submit',
            true,
            [
                'class' => 'gfcb-btn-primary',
            ]
        );

        echo '</form></div></div>';

        ?>
        <script>
        (function(){
            var select = document.getElementById('gfcb-active-gateway');

            if (!select) {
                return;
            }

            function toggleGatewayRows(){
                var gateway = select.value;

                document.querySelectorAll('.gfcb-gw-row').forEach(function(row){
                    row.style.display = (
                        row.getAttribute('data-gw') === gateway
                    )
                        ? ''
                        : 'none';
                });
            }

            select.addEventListener(
                'change',
                toggleGatewayRows
            );

            toggleGatewayRows();
        })();
        </script>
        <?php
    }

    public static function handle_save_gateway(): void {
        self::require_manage_options();

        check_admin_referer(
            'gfcb_save_gateway',
            'gfcb_gateway_nonce'
        );

        $active_gateway = sanitize_key(
            wp_unslash(
                $_POST['active_gateway'] ?? 'zarinpal'
            )
        );

        if (
            ! in_array(
                $active_gateway,
                [
                    'zarinpal',
                    'zibal',
                    'sadad',
                    'parsian',
                ],
                true
            )
        ) {
            $active_gateway = 'zarinpal';
        }


        $settings = [
            'active_gateway' => $active_gateway,

            'zarinpal_merchant_id' => sanitize_text_field(
                wp_unslash(
                    $_POST['zarinpal_merchant_id'] ?? ''
                )
            ),

            'zibal_merchant' => sanitize_text_field(
                wp_unslash(
                    $_POST['zibal_merchant'] ?? ''
                )
            ),

            'sadad_merchant_id' => sanitize_text_field(
                wp_unslash(
                    $_POST['sadad_merchant_id'] ?? ''
                )
            ),

            'sadad_terminal_id' => sanitize_text_field(
                wp_unslash(
                    $_POST['sadad_terminal_id'] ?? ''
                )
            ),

            'sadad_key' => sanitize_text_field(
                wp_unslash(
                    $_POST['sadad_key'] ?? ''
                )
            ),

            'parsian_pin' => sanitize_text_field(
                wp_unslash(
                    $_POST['parsian_pin'] ?? ''
                )
            ),

            'currency' => 'IRT',

            'result_page' => absint(
                $_POST['result_page'] ?? 0
            ),

            'require_login' => 1,
        ];

        update_option(
            'gfcb_gateway_settings',
            $settings
        );

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'       => self::SLUG . '-config',
                    'tab'        => 'gateway',
                    'gfcb_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function render_codes(): void {
        self::require_manage_options();

        if ( ! class_exists( 'GFCB_Codes' ) ) {
            echo '<div class="wrap gfcb-admin-wrap"><h1>شماره‌گذاری و کدها</h1><p>ماژول کدها در دسترس نیست.</p></div>';
            return;
        }

        $settings = GFCB_Codes::get_settings();

        if ( isset( $_GET['gfcb_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>تنظیمات ذخیره شد.</p></div>';

        } elseif ( isset( $_GET['gfcb_reset'] ) ) {
            $reset_type = sanitize_key(
                wp_unslash(
                    $_GET['gfcb_reset']
                )
            );

            $reset_label = $reset_type === 'booking'
                ? 'شماره رزرو'
                : 'کد پیگیری';

            echo '<div class="notice notice-warning is-dismissible"><p>شمارنده «'
                . esc_html( $reset_label )
                . '» ریست شد.</p></div>';
        }

        echo '<div class="wrap gfcb-admin-wrap"><div class="gfcb-panel gfcb-codes-panel">';
        echo '<div class="gfcb-panel-head"><div class="gfcb-panel-head-icon">#</div><div class="gfcb-panel-head-text"><h2>شماره‌گذاری و کدها</h2><p>فرمت شماره رزرو و کد پیگیری را جداگانه تنظیم کنید.</p></div></div>';

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<div class="gfcb-codes-grid">';

        wp_nonce_field(
            'gfcb_save_codes',
            'gfcb_codes_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_codes">';

        foreach (
            [
                'booking'  => 'شماره رزرو',
                'tracking' => 'کد پیگیری',
            ]
            as $type => $title
        ) {
            $config = $settings[ $type ];

            echo '<div class="gfcb-panel-card gfcb-code-card">';
            echo '<h3 class="gfcb-panel-card-title">' . esc_html( $title ) . '</h3>';
            echo '<table class="form-table gfcb-panel-form-table" role="presentation"><tbody>';

            echo '<tr><th><label>پیشوند</label></th><td>';
            echo '<input type="text" name="' . esc_attr( $type ) . '[prefix]" value="' . esc_attr( $config['prefix'] ) . '" dir="ltr">';
            echo '</td></tr>';

            echo '<tr><th><label>پسوند</label></th><td>';
            echo '<input type="text" name="' . esc_attr( $type ) . '[suffix]" value="' . esc_attr( $config['suffix'] ) . '" dir="ltr">';
            echo '</td></tr>';

            echo '<tr><th><label>تعداد ارقام یا کاراکتر</label></th><td>';
            echo '<input type="number" min="1" max="20" name="' . esc_attr( $type ) . '[digits]" value="' . esc_attr( $config['digits'] ) . '">';
            echo '</td></tr>';

            echo '<tr><th><label>تولید تصادفی</label></th><td>';
            echo '<label><input type="checkbox" name="' . esc_attr( $type ) . '[random]" value="1"' . checked( ! empty( $config['random'] ), true, false ) . '> کدها تصادفی تولید شوند</label>';
            echo '</td></tr>';

            echo '<tr><th><label>نوع کاراکتر</label></th><td>';
            echo '<select name="' . esc_attr( $type ) . '[mode]">';
            echo '<option value="numeric"' . selected( $config['mode'], 'numeric', false ) . '>فقط عدد</option>';
            echo '<option value="alnum"' . selected( $config['mode'], 'alnum', false ) . '>عدد و حرف</option>';
            echo '</select>';
            echo '</td></tr>';

            echo '<tr><th><label>شماره شروع</label></th><td>';
            echo '<input type="number" min="0" name="' . esc_attr( $type ) . '[start]" value="' . esc_attr( $config['start'] ) . '">';

            $sample_core = ! empty( $config['random'] )
                ? str_repeat(
                    $config['mode'] === 'alnum'
                        ? 'X'
                        : '7',
                    max(
                        1,
                        (int) $config['digits']
                    )
                )
                : str_repeat(
                    $config['mode'] === 'alnum'
                        ? 'A'
                        : '0',
                    max(
                        1,
                        (int) $config['digits'] - 1
                    )
                ) . '1';

            echo '<p class="description">نمونه خروجی: <code dir="ltr">'
                . esc_html(
                    $config['prefix']
                    . $sample_core
                    . $config['suffix']
                )
                . '</code></p>';

            echo '</td></tr>';

            echo '<tr><th><label>ریست شمارنده</label></th><td>';
            echo '<button type="submit" class="gfcb-btn-sm" name="gfcb_reset_type" value="' . esc_attr( $type ) . '" onclick="return confirm(\'شمارنده این بخش ریست شود؟\');">ریست شمارنده</button>';
            echo '</td></tr>';

            echo '</tbody></table></div>';
        }

        echo '</div>';

        submit_button(
            'ذخیره تنظیمات',
            'primary',
            'submit',
            true,
            [
                'class' => 'gfcb-btn-primary',
            ]
        );

        echo '</form></div></div>';
    }

    public static function handle_save_codes(): void {
        self::require_manage_options();

        check_admin_referer(
            'gfcb_save_codes',
            'gfcb_codes_nonce'
        );

        if ( ! class_exists( 'GFCB_Codes' ) ) {
            wp_safe_redirect(
                add_query_arg(
                    [
                        'page' => self::SLUG . '-config',
                        'tab'  => 'codes',
                    ],
                    admin_url( 'admin.php' )
                )
            );

            exit;
        }

        $reset_type = isset( $_POST['gfcb_reset_type'] )
            ? sanitize_key(
                wp_unslash(
                    $_POST['gfcb_reset_type']
                )
            )
            : '';

        if (
            in_array(
                $reset_type,
                [
                    'booking',
                    'tracking',
                ],
                true
            )
        ) {
            GFCB_Codes::reset_counter(
                $reset_type
            );

            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'       => self::SLUG . '-config',
                        'tab'        => 'codes',
                        'gfcb_reset' => $reset_type,
                    ],
                    admin_url( 'admin.php' )
                )
            );

            exit;
        }

        $settings = [];

        foreach (
            [
                'booking',
                'tracking',
            ]
            as $type
        ) {
            $raw = isset( $_POST[ $type ] )
                && is_array( $_POST[ $type ] )
                    ? wp_unslash( $_POST[ $type ] )
                    : [];

            $settings[ $type ] = [
                'digits' => (int) (
                    $raw['digits'] ?? 5
                ),

                'mode' => (string) (
                    $raw['mode'] ?? 'numeric'
                ),

                'start' => (int) (
                    $raw['start'] ?? 1
                ),

                'prefix' => (string) (
                    $raw['prefix'] ?? ''
                ),

                'suffix' => (string) (
                    $raw['suffix'] ?? ''
                ),

                'random' => ! empty(
                    $raw['random']
                ) ? 1 : 0,
            ];
        }

        GFCB_Codes::save_settings(
            $settings
        );

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'       => self::SLUG . '-config',
                    'tab'        => 'codes',
                    'gfcb_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }
}