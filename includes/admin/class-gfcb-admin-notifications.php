<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * صفحه و عملیات تنظیمات اطلاع‌رسانی مدیرکل.
 */
class GFCB_Admin_Notifications {



    public static function init(): void {
        add_action(
            'admin_post_gfcb_save_notify',
            [
                __CLASS__,
                'handle_save_notify',
            ]
        );

        add_action(
            'wp_ajax_gfcb_send_test',
            [
                __CLASS__,
                'ajax_send_test',
            ]
        );
    }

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

    /*
     * متدهای منتقل‌شده از GFCB_Admin_Menu در این قسمت قرار می‌گیرند.
     */

    /* ============================================================
       صفحه‌ی اطلاع‌رسانی مدیرکل (بازنویسی نسل ۶ — ایمیل + پیامک یکپارچه)
       ============================================================ */
    public static function render_notifications(): void {
        self::require_manage_options(
            'شما اجازه مدیریت تنظیمات پیامک و ایمیل را ندارید.'
        );

        $contacts = GFCB_Notify::settings();
        $sms = get_option( 'gfcb_sms_settings', [] );
        $sms = is_array( $sms ) ? $sms : [];

        echo '<div class="gfcb-panel gfcb-notify-panel">';

        echo '<div class="gfcb-panel-head">';
        echo '<div class="gfcb-panel-head-text">';
        echo '<h2>تنظیمات پیامک و ایمیل</h2>';
        echo '<p>سرویس پیامک و اطلاعات تماس مشترک مدیرکل را در این صفحه تنظیم کنید.</p>';
        echo '</div>';
        echo '</div>';

        if ( isset( $_GET['gfcb_saved'] ) ) {
            echo '<div class="notice notice-success inline"><p>';
            echo 'تنظیمات پیامک و ایمیل ذخیره شد.';
            echo '</p></div>';
        }

        echo '<form class="gfcb-communication-form" method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field(
            'gfcb_save_notify',
            'gfcb_notify_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_notify">';
        echo '<input type="hidden" name="gfcb_settings_editor" value="2">';

        wp_nonce_field(
            'gfcb_save_account_settings',
            'gfcb_account_settings_nonce',
            false
        );

        self::render_sms_gateway_box( $sms );

        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-panel-section-title">اطلاعات تماس و آزمون ارسال مدیرکل</h3>';
        echo '<p>اطلاع‌رسانی‌های مدیر در تقویم‌ها از همین اطلاعات تماس استفاده می‌کنند. تنظیم رویدادها همچنان داخل هر تقویم انجام می‌شود.</p>';

        echo '<table class="form-table gfcb-panel-form-table" role="presentation"><tbody>';

        echo '<tr>';
        echo '<th scope="row"><label for="gfcb-contact-admin-email">ایمیل مدیرکل</label></th>';
        echo '<td>';
        echo '<input id="gfcb-contact-admin-email" type="text" class="regular-text" name="admin_email" value="'
            . esc_attr( (string) $contacts['admin_email'] )
            . '" dir="ltr" autocomplete="off" placeholder="admin@example.com">';
        echo ' <button type="button" class="button gfcb-send-test" data-test="email">آزمون ارسال ایمیل</button>';
        echo '<p class="description">برای چند گیرنده، نشانی‌ها را با ویرگول جدا کنید. پیش از آزمون، تنظیمات را ذخیره کنید.</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row"><label for="gfcb-contact-admin-mobile">شماره همراه مدیرکل</label></th>';
        echo '<td>';
        echo '<input id="gfcb-contact-admin-mobile" type="text" class="regular-text" name="admin_mobile" value="'
            . esc_attr( (string) $contacts['admin_mobile'] )
            . '" dir="ltr" autocomplete="off" placeholder="09123456789">';
        echo ' <button type="button" class="button gfcb-send-test" data-test="sms">آزمون ارسال پیامک</button>';
        echo '<p class="description">شماره‌های دارای پیش‌شماره ایران به قالب 09 تبدیل می‌شوند. برای چند گیرنده، شماره‌ها را با ویرگول جدا کنید.</p>';
        echo '</td>';
        echo '</tr>';

        echo '</tbody></table>';
        echo '</div>';

        GFCB_Account_Settings::render();

        submit_button(
            'ذخیره همه تنظیمات'
        );

        echo '</form>';
        echo '</div>';
    }

    /** جعبه‌ی تنظیمات سرویس پیامک (مشترک). */
    private static function render_sms_gateway_box( array $sms ): void {
        $active = $sms['active_gateway'] ?? 'melipayamak';
        echo '<div class="gfcb-panel-card"><h3 class="gfcb-panel-section-title">سرویس پیامک</h3><table class="form-table gfcb-panel-form-table" role="presentation"><tbody>';
        echo '<tr><th><label>سرویس پیامکی</label></th><td><select name="sms_active_gateway" id="gfcb-sms-gateway">';
        echo '<option value="melipayamak" ' . selected( $active, 'melipayamak', false ) . '>ملی‌پیامک</option>';
        echo '<option value="kavenegar" ' . selected( $active, 'kavenegar', false ) . '>کاوه‌نگار</option>';
        echo '</select></td></tr>';

        echo '<tr class="gfcb-sms-row" data-sms="melipayamak"><th><label>نام کاربری ملی‌پیامک</label></th><td><input type="text" class="regular-text" name="melipayamak_username" value="' . esc_attr( $sms['melipayamak_username'] ?? '' ) . '" dir="ltr"></td></tr>';
        echo '<tr class="gfcb-sms-row" data-sms="melipayamak"><th><label>رمز عبور ملی‌پیامک</label></th><td><input type="password" class="regular-text" name="melipayamak_password" value="' . esc_attr( $sms['melipayamak_password'] ?? '' ) . '" dir="ltr" autocomplete="new-password"></td></tr>';
        echo '<tr class="gfcb-sms-row" data-sms="melipayamak"><th><label>شماره خط ارسال</label></th><td><input type="text" class="regular-text" name="melipayamak_from" value="' . esc_attr( $sms['melipayamak_from'] ?? '' ) . '" dir="ltr" placeholder="5000xxxx"></td></tr>';
        echo '<tr class="gfcb-sms-row" data-sms="kavenegar"><th><label>کلید API کاوه‌نگار</label></th><td><input type="text" class="regular-text" name="kavenegar_apikey" value="' . esc_attr( $sms['kavenegar_apikey'] ?? '' ) . '" dir="ltr" autocomplete="off"></td></tr>';
        echo '<tr class="gfcb-sms-row" data-sms="kavenegar"><th><label>شماره خط کاوه‌نگار</label></th><td><input type="text" class="regular-text" name="kavenegar_sender" value="' . esc_attr( $sms['kavenegar_sender'] ?? '' ) . '" dir="ltr" placeholder="10004346"></td></tr>';

        echo '<tr><th>کد تأیید (OTP) — شناسه الگو</th><td><input type="text" class="regular-text" name="otp_pattern_id" value="' . esc_attr( $sms['otp_pattern_id'] ?? '' ) . '" dir="ltr"></td></tr>';
        echo '<tr><th>OTP — متغیرهای الگو</th><td><input type="text" class="large-text code" name="otp_pattern_vars" value="' . esc_attr( $sms['otp_pattern_vars'] ?? '{code}' ) . '" dir="ltr"><p class="description">فقط <code>{code}</code> را بگذارید.</p></td></tr>';

        echo '<script>(function(){var s=document.getElementById("gfcb-sms-gateway");if(!s)return;function t(){var v=s.value;document.querySelectorAll(".gfcb-sms-row").forEach(function(r){r.style.display=(r.getAttribute("data-sms")===v)?"":"none";});}s.addEventListener("change",t);t();})();</script>';
        echo '</tbody></table></div>';
    }



    public static function handle_save_notify(): void {
        self::require_manage_options(
            'شما اجازه ذخیره تنظیمات پیامک و ایمیل را ندارید.'
        );

        if (
            strtoupper(
                (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
            ) !== 'POST'
        ) {
            wp_die(
                'ذخیره تنظیمات فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [ 'response' => 405 ]
            );
        }

        check_admin_referer(
            'gfcb_save_notify',
            'gfcb_notify_nonce'
        );

        if ( ( $_POST['gfcb_settings_editor'] ?? '' ) !== '2' ) {
            wp_die(
                'این فرم قدیمی است. صفحه تنظیمات را تازه کنید؛ تغییری ذخیره نشد.',
                'فرم قدیمی',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        GFCB_Account_Settings::handle_save( true );

        $read = static function ( string $key ): string {
            $value = $_POST[ $key ] ?? '';

            if ( ! is_string( $value ) ) {
                wp_die(
                    'ساختار داده ارسالی معتبر نیست.',
                    'درخواست نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }

            return trim( wp_unslash( $value ) );
        };

        $emails = [];
        $mobiles = [];

        foreach (
            preg_split( '/[,;\r\n]+/', $read( 'admin_email' ) )
            as $value
        ) {
            $value = trim( $value );

            if ( $value === '' ) {
                continue;
            }

            if ( ! is_email( $value ) ) {
                wp_die(
                    'یکی از نشانی‌های ایمیل مدیرکل معتبر نیست؛ تنظیمات ذخیره نشد.',
                    'ایمیل نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }

            $email = GFCB_User_Identity::normalize_email( $value );

            if ( $email === '' ) {
                wp_die(
                    'نشانی ایمیل قابل ثبت نیست؛ تنظیمات ذخیره نشد.',
                    'ایمیل نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }

            $emails[ $email ] = $email;
        }

        foreach (
            preg_split( '/[,;\r\n]+/', $read( 'admin_mobile' ) )
            as $value
        ) {
            $value = trim( $value );

            if ( $value === '' ) {
                continue;
            }

            $mobile = GFCB_User_Identity::normalize_mobile( $value );

            if ( $mobile === '' ) {
                wp_die(
                    'یکی از شماره‌های همراه مدیرکل معتبر نیست؛ تنظیمات ذخیره نشد.',
                    'شماره نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }

            $mobiles[ $mobile ] = $mobile;
        }

        $gateway = $read( 'sms_active_gateway' );

        if (
            ! in_array(
                $gateway,
                [ 'melipayamak', 'kavenegar' ],
                true
            )
        ) {
            wp_die(
                'سرویس پیامک انتخاب‌شده معتبر نیست.',
                'سرویس نامعتبر',
                [ 'response' => 422, 'back_link' => true ]
            );
        }

        $sms = get_option( 'gfcb_sms_settings', [] );

        if ( ! is_array( $sms ) ) {
            wp_die(
                'ساختار تنظیمات پیامک موجود معتبر نیست؛ تنظیمات بازنویسی نشد.',
                'خطای تنظیمات',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $sms['active_gateway'] = $gateway;

        foreach (
            [
                'melipayamak_username',
                'melipayamak_password',
                'melipayamak_from',
                'kavenegar_apikey',
                'kavenegar_sender',
                'otp_pattern_id',
                'otp_pattern_vars',
            ]
            as $key
        ) {
            $sms[ $key ] = sanitize_text_field( $read( $key ) );
        }

        unset(
            $sms['otp_mode'],
            $sms['otp_template']
        );

        if ( $sms['otp_pattern_vars'] === '' ) {
            $sms['otp_pattern_vars'] = '{code}';
        }

        if (
            $sms['otp_pattern_id'] !== ''
            && strpos( $sms['otp_pattern_vars'], '{code}' ) === false
        ) {
            wp_die(
                'متغیرهای الگوی کد تأیید باید شامل {code} باشند؛ تنظیمات ذخیره نشد.',
                'الگوی نامعتبر',
                [ 'response' => 422, 'back_link' => true ]
            );
        }

        $contacts = [
            'admin_email' => implode( ', ', array_values( $emails ) ),
            'admin_mobile' => implode( ', ', array_values( $mobiles ) ),
        ];

        update_option(
            'gfcb_sms_settings',
            $sms,
            false
        );

        if ( get_option( 'gfcb_sms_settings', [] ) !== $sms ) {
            wp_die(
                'ذخیره تنظیمات سرویس پیامک تأیید نشد؛ اطلاعات تماس تغییر نکرد.',
                'خطای ذخیره تنظیمات',
                [ 'response' => 500, 'back_link' => true ]
            );
        }

        update_option(
            'gfcb_notify_settings',
            $contacts,
            false
        );

        if ( get_option( 'gfcb_notify_settings', [] ) !== $contacts ) {
            wp_die(
                'تنظیمات سرویس پیامک ذخیره شد، اما ذخیره اطلاعات تماس مدیرکل تأیید نشد. صفحه را تازه و اطلاعات را بررسی کنید.',
                'خطای ذخیره اطلاعات تماس',
                [ 'response' => 500, 'back_link' => true ]
            );
        }

        GFCB_Account_Settings::handle_save();
    }



    public static function ajax_send_test(): void {
        check_ajax_referer(
            'gfcb_admin',
            'nonce'
        );

        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'شما اجازه ارسال پیام آزمایشی را ندارید.',
                ],
                403
            );
        }
        $type = sanitize_key( $_POST['test_type'] ?? '' );
        if ( ! class_exists( 'GFCB_Notify' ) ) {
            wp_send_json_error( [ 'message' => 'هسته‌ی اطلاع‌رسانی در دسترس نیست.' ] );
        }
        $res = ( $type === 'sms' ) ? GFCB_Notify::test_sms() : GFCB_Notify::test_email();
        if ( ! empty( $res['ok'] ) ) {
            wp_send_json_success( [ 'message' => $res['message'] ] );
        }
        wp_send_json_error( [ 'message' => $res['message'] ] );
    }
    
}
