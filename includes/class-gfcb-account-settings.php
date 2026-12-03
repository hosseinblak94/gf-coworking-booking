<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * تنظیمات حساب کاربری و احراز هویت.
 */
class GFCB_Account_Settings {

    private const OPTION_KEY = 'gfcb_account_settings';

    public static function init(): void {
        add_action(
            'admin_post_gfcb_save_account_settings',
            [ __CLASS__, 'handle_save' ]
        );

        add_action(
            'admin_post_gfcb_save_finance_settings',
            [ __CLASS__, 'handle_finance_save' ]
        );

        add_action(
            'admin_post_gfcb_save_finance_notifications',
            [ __CLASS__, 'handle_finance_notifications_save' ]
        );
    }

    public static function finance_notice_config(
        string $event,
        string $audience
    ): array {
        $s = self::settings();
        $events = self::finance_notification_events();
        $sms = GFCB_SMS::settings();
        $gateway = $sms['active_gateway'] ?? '';

        $gateway = is_string( $gateway )
            && in_array( $gateway, [ 'melipayamak', 'kavenegar' ], true )
                ? $gateway : '';

        $customer = $audience === 'customer';
        $legacy_on = ! array_key_exists(
            'finance_event_' . $event,
            $s
        ) || ! empty(
            $s[ 'finance_event_' . $event ]
        );

        $title = $events[ $event ] ?? 'رویداد مالی';

        $cfg = [
            'email_enabled' => $legacy_on && ! empty(
                $s[ $customer ? 'finance_email_enabled' : 'finance_admin_email_enabled' ]
            ) ? 1 : 0,
            'sms_enabled' => $customer && $legacy_on
                && ! empty( $s['finance_sms_enabled'] ) ? 1 : 0,
            'subject' => $customer ? $title : 'امور مالی: ' . $title,
            'body' => "رویداد ثبت‌شده: {title}\nکاربر: {name} (#{user_id})\nشماره: {number}\nمبلغ: {amount} تومان\nوضعیت: {status}\nپیگیری: {url}",
            'pattern' => $customer
                ? (string) ( $s['finance_sms_pattern_id'] ?? '' ) : '',
            'vars' => '{number};{amount};{status}',
            'pattern_gateway' => $customer
                ? (string) ( $s['finance_sms_gateway'] ?? '' ) : '',
        ];

        $prefix = 'finance_notice_' . $event . '_' . $audience . '_';

        foreach ( $cfg as $key => $default ) {
            if ( array_key_exists( $prefix . $key, $s ) ) {
                $value = $s[ $prefix . $key ];
                $cfg[ $key ] = is_scalar( $value ) ? $value : '';
            }
        }

        $cfg['gateway'] = $gateway;

        if (
            ! isset( $events[ $event ] )
            || ! in_array( $audience, [ 'customer', 'global_admin' ], true )
        ) {
            $cfg['email_enabled'] = 0;
            $cfg['sms_enabled'] = 0;
        }

        return $cfg;
    }

    private static function render_finance_notice_panel(
        string $event,
        string $audience
    ): void {
        $cfg = self::finance_notice_config( $event, $audience );
        $prefix = 'finance_notice_' . $event . '_' . $audience . '_';
        $suffix = $event . '-' . $audience;
        $label = $audience === 'customer' ? 'کاربر' : 'مدیرکل';

        echo '<fieldset class="gfcb-cal-notify-recipient" data-wallet-audience-panel="'
            . esc_attr( $audience )
            . '" id="gfcb-wallet-audience-panel-'
            . esc_attr( $suffix )
            . '"><legend>'
            . esc_html( $label )
            . '</legend><div class="gfcb-notice-channels">';

        foreach ( [ 'email' => 'ایمیل', 'sms' => 'پیامک الگویی' ] as $channel => $name ) {
            $enabled = ! empty( $cfg[ $channel . '_enabled' ] );

            echo '<article class="gfcb-notice-channel'
                . ( $enabled ? ' is-enabled' : '' )
                . '" data-notice-channel="'
                . esc_attr( $channel )
                . '">';

            echo '<header><h4>'
                . esc_html( $name )
                . '</h4><label class="gfcb-notice-switch">';

            echo '<input type="checkbox" data-notice-enable name="'
                . esc_attr( $prefix . $channel . '_enabled' )
                . '" value="1"'
                . checked( $enabled, true, false )
                . '> فعال</label></header>';

            echo '<div class="gfcb-notice-fields" data-notice-fields'
                . ( $enabled ? '' : ' hidden' )
                . '>';


            $fields = $channel === 'email'
                ? [ 'subject' => 'موضوع ایمیل', 'body' => 'متن ایمیل' ]
                : [
                    'pattern' => 'شناسه الگو',
                    'vars' => 'متغیرهای الگو با جداکننده ;',
                ];

            foreach ( $fields as $field => $field_label ) {

                $value = $field === 'pattern'
                    && $cfg['pattern_gateway'] !== $cfg['gateway']
                        ? '' : (string) $cfg[ $field ];

                echo '<label class="gfcb-field"><span>'
                    . esc_html( $field_label )
                    . '</span>';

                if ( $field === 'body' ) {
                    echo '<textarea rows="6" maxlength="4000" name="'
                        . esc_attr( $prefix . $field )
                        . '">'
                        . esc_textarea( $value )
                        . '</textarea>';
                } else {
                    echo '<input type="text" maxlength="'
                        . ( $field === 'vars' ? '4000' : '191' )
                        . '" name="'
                        . esc_attr( $prefix . $field )
                        . '" value="'
                        . esc_attr( $value )
                        . '"'
                        . ( $channel === 'sms' ? ' dir="ltr"' : '' )
                        . '>';
                }

                echo '</label>';
            }

            echo '</div></article>';
        }

        echo '</div></fieldset>';
    }

    private static function finance_notice_changes() {
        if (
            ( $_POST['finance_notice_editor_version'] ?? '' ) !== '5'
            || ( $_POST['finance_notice_form_complete'] ?? '' ) !== '1'
        ) {
            return new WP_Error(
                'finance_editor_old',
                'فرم قدیمی یا ناقص است؛ صفحه اطلاع‌رسانی را تازه کنید. تغییری ذخیره نشد.'
            );
        }

        $read = static function ( string $key, bool $multiline = false ): string {
            $raw = $_POST[ $key ] ?? '';
            if ( ! is_string( $raw ) ) { return ''; }
            $raw = wp_unslash( $raw );
            return $multiline
                ? sanitize_textarea_field( $raw )
                : sanitize_text_field( $raw );
        };

        $gateway = self::finance_notice_config(
            'withdrawal_created',
            'customer'
        )['gateway'];

        $snapshot = $read( 'finance_gateway_snapshot' );
        $changes = [];
        $admin_email = false;
        $admin_sms = false;

        $allowed = [
            'name', 'user_id', 'title', 'number',
            'amount', 'status', 'url',
        ];

        foreach ( self::finance_notification_events() as $event => $label ) {
            foreach ( [ 'customer', 'global_admin' ] as $audience ) {
                $p = 'finance_notice_' . $event . '_' . $audience . '_';

                foreach ( [ 'email_enabled', 'sms_enabled' ] as $field ) {
                    $flag = $_POST[ $p . $field ] ?? '0';

                    if (
                        ! in_array(
                            $flag,
                            [ '0', '1' ],
                            true
                        )
                    ) {
                        return new WP_Error(
                            'finance_editor_flag',
                            'گزینه فعال‌سازی معتبر نیست؛ تغییری ذخیره نشد.'
                        );
                    }

                    $changes[ $p . $field ] = (int) $flag;
                }

                foreach (
                    [ 'subject', 'body', 'pattern', 'vars' ]
                    as $field
                ) {
                    if (
                        ! array_key_exists( $p . $field, $_POST )
                        || ! is_string( $_POST[ $p . $field ] )
                    ) {
                        return new WP_Error(
                            'finance_editor_incomplete',
                            'اطلاعات فرم کامل نیست؛ صفحه را تازه کنید.'
                        );
                    }

                    $value = $read(
                        $p . $field,
                        in_array( $field, [ 'body', 'vars' ], true )
                    );

                    $length = function_exists( 'mb_strlen' )
                        ? mb_strlen( $value ) : strlen( $value );

                    $limit = in_array( $field, [ 'subject', 'pattern' ], true )
                        ? 191 : 4000;

                    if ( $length > $limit ) {
                        return new WP_Error(
                            'finance_editor_length',
                            'طول یکی از فیلدها بیش از حد مجاز است.'
                        );
                    }

                    preg_match_all(
                        '/\{([a-zA-Z0-9_]+)\}/',
                        $value,
                        $matches
                    );

                    foreach ( $matches[1] as $token ) {
                        if ( ! in_array( $token, $allowed, true ) ) {
                            return new WP_Error(
                                'finance_editor_token',
                                'متغیر ناشناخته: ' . $token
                            );
                        }
                    }

                    $changes[ $p . $field ] = $value;
                }


                if (
                    $changes[ $p . 'email_enabled' ]
                    && (
                        $changes[ $p . 'subject' ] === ''
                        || $changes[ $p . 'body' ] === ''
                    )
                ) {
                    return new WP_Error(
                        'finance_editor_email',
                        'موضوع و متن ایمیل فعال الزامی است.'
                    );
                }

                if ( $changes[ $p . 'sms_enabled' ] ) {
                    if ( $gateway === '' || $snapshot !== $gateway ) {
                        return new WP_Error(
                            'finance_editor_gateway',
                            'درگاه اصلی تغییر کرده یا معتبر نیست؛ صفحه را تازه کنید.'
                        );
                    }

                    $pattern = $changes[ $p . 'pattern' ];

                    if (
                        $pattern === ''
                        || $changes[ $p . 'vars' ] === ''
                    ) {
                        return new WP_Error(
                            'finance_editor_pattern',
                            'الگو و متغیرهای پیامک فعال الزامی است.'
                        );
                    }

                    if (
                        $gateway === 'kavenegar'
                        && count(
                            explode( ';', $changes[ $p . 'vars' ] )
                        ) > 3
                    ) {
                        return new WP_Error(
                            'finance_editor_kavenegar',
                            'کاوه‌نگار در این افزونه حداکثر سه متغیر می‌پذیرد.'
                        );
                    }

                    if (
                        $gateway === 'melipayamak'
                        && (
                            ! preg_match(
                                '/^[1-9][0-9]*$/D',
                                $pattern
                            )
                            || (string) (int) $pattern !== $pattern
                        )
                    ) {
                        return new WP_Error(
                            'finance_editor_pattern_id',
                            'شناسه الگوی ملی‌پیامک باید عدد صحیح مثبت باشد.'
                        );
                    }
                }

                $changes[ $p . 'pattern_gateway' ] = $gateway;

                if ( $audience === 'global_admin' ) {
                    $admin_email = $admin_email
                        || $changes[ $p . 'email_enabled' ];
                    $admin_sms = $admin_sms
                        || $changes[ $p . 'sms_enabled' ];
                }
            }
        }

        if (
            $admin_email
            && GFCB_Finance_Notifications::admin_email_recipients() === []
        ) {
            return new WP_Error(
                'finance_editor_admin_email_empty',
                'برای ایمیل فعال مدیر، ایمیل معتبر را در تنظیمات اصلی افزونه ثبت کنید.'
            );
        }

        if (
            $admin_sms
            && GFCB_Finance_Notifications::admin_mobile_recipients() === []
        ) {
            return new WP_Error(
                'finance_editor_admin_mobile_empty',
                'برای پیامک فعال مدیر، شماره معتبر را در تنظیمات اصلی افزونه ثبت کنید.'
            );
        }

        return $changes;
    }

    public static function finance_keys(): array {
        return [
            'wallet_enabled',
            'credits_enabled',
            'wallet_topup_minimum',
            'wallet_topup_maximum',
            'wallet_withdraw_minimum',
            'wallet_withdraw_maximum',
        ];
    }

    public static function finance_notification_events(): array {
        return [
            'withdrawal_created' => 'ثبت درخواست برداشت',
            'withdrawal_rejected' => 'رد درخواست برداشت',
            'withdrawal_paid' => 'تسویه درخواست برداشت',
            'wallet_topup_verified' => 'شارژ موفق کیف پول',
        ];
    }

    public static function render_finance_notifications(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی مجاز نیست.' );
        }

        $events = self::finance_notification_events();
        $raw = $_GET['finance_event'] ?? 'withdrawal_created';
        $active = is_string( $raw ) && isset( $events[ $raw ] )
            ? $raw : 'withdrawal_created';



        $gateway = self::finance_notice_config(
            $active,
            'customer'
        )['gateway'];

        echo '<section class="gfcb-notice-builder gfcb-cal-notify-form" data-gfcb-notice-group data-wallet-notices data-active="'
            . esc_attr( $active )
            . '">';

        echo '<header class="gfcb-notice-heading"><div>';
        echo '<span class="gfcb-eyebrow">بخش دوم</span>';
        echo '<h2>اطلاع‌رسانی برداشت و شارژ کیف پول</h2>';
        echo '<p>یک رویداد را انتخاب کنید و کانال‌های کاربر و مدیرکل را تنظیم کنید. انتخاب تب، ارسال را فعال نمی‌کند. درگاه پیامک از تنظیمات اصلی افزونه خوانده می‌شود.</p>';
        echo '</div><span class="gfcb-notice-dirty" hidden>تغییرات ذخیره نشده</span></header>';

        if (
            ( $_GET['finance_notifications_saved'] ?? '' ) === '1'
        ) {
            echo '<div class="notice notice-success inline"><p>تنظیمات این بخش ذخیره شد.</p></div>';
        }

        echo '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field(
            'gfcb_save_finance_notifications',
            'gfcb_finance_notifications_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_finance_notifications">';
        echo '<input type="hidden" name="finance_notice_editor_version" value="5">';
        echo '<input type="hidden" name="finance_gateway_snapshot" value="'
            . esc_attr( $gateway )
            . '">';
        echo '<input type="hidden" name="gfcb_active_notice" value="'
            . esc_attr( $active )
            . '">';


        echo '<div class="gfcb-cal-notify-layout">';
        echo '<div class="gfcb-notice-tabs" role="tablist" aria-label="رویداد مالی" aria-orientation="vertical">';

        foreach ( $events as $event => $title ) {
            $on = false;

            foreach ( [ 'customer', 'global_admin' ] as $target ) {
                $cfg = self::finance_notice_config( $event, $target );
                $on = $on || ! empty( $cfg['email_enabled'] )
                    || ! empty( $cfg['sms_enabled'] );
            }

            echo '<button type="button" role="tab" data-notice-tab="'
                . esc_attr( $event )
                . '" id="gfcb-wallet-tab-'
                . esc_attr( $event )
                . '" aria-controls="gfcb-wallet-panel-'
                . esc_attr( $event )
                . '" aria-selected="'
                . ( $event === $active ? 'true' : 'false' )
                . '" tabindex="'
                . ( $event === $active ? '0' : '-1' )
                . '" class="'
                . ( $on ? 'is-enabled' : '' )
                . '"><strong>'
                . esc_html( $title )
                . '</strong><span data-notice-state>'
                . ( $on ? 'فعال' : 'خاموش' )
                . '</span></button>';
        }

        echo '</div><div class="gfcb-cal-notify-panels">';

        foreach ( $events as $event => $title ) {
            echo '<section class="gfcb-notice-panel" role="tabpanel" data-notice-panel="'
                . esc_attr( $event )
                . '" id="gfcb-wallet-panel-'
                . esc_attr( $event )
                . '" aria-labelledby="gfcb-wallet-tab-'
                . esc_attr( $event )
                . '"'
                . ( $event === $active ? '' : ' hidden' )
                . '>';

            echo '<h3>' . esc_html( $title ) . '</h3>';

            self::render_finance_notice_panel(
                $event,
                'customer'
            );

            self::render_finance_notice_panel(
                $event,
                'global_admin'
            );

            echo '</section>';
        }

        echo '</div></div>';

        echo '<details class="gfcb-notice-help">';
        echo '<summary>گیرنده مدیر و راهنمای متغیرها</summary>';

        echo '<p>گیرنده مدیر همان مدیر عمومی افزونه است. تمام ایمیل‌ها و شماره‌های او فقط از تنظیمات اصلی افزونه خوانده می‌شوند؛ فهرست مستقلی در بخش مالی وجود ندارد.</p>';

        echo '<p><a class="button" href="'
            . esc_url(
                add_query_arg(
                    [
                        'page' => 'gfcb-config',
                        'tab' => 'notify',
                    ],
                    admin_url( 'admin.php' )
                )
            )
            . '">ویرایش اطلاعات تماس مدیر در تنظیمات اصلی</a></p>';

        echo '<p><code>{name} {user_id} {title} {number} {amount} {status} {url}</code></p>';
        echo '<p>مبلغ برحسب تومان است. متن، گزارش رویداد ثبت‌شده است؛ نه اعلام موجودی فعلی. خاموش‌کردن کانال، پیام معلق همان کانال را نیز متوقف می‌کند.</p>';
        echo '<p>پیامک کاربر و مدیرکل فقط الگویی است. متن الگو را در پنل سرویس پیامکی تنظیم کنید و اینجا شناسه و ترتیب متغیرها را وارد کنید. کاوه‌نگار در این افزونه حداکثر سه متغیر می‌پذیرد. تغییر درگاه، شناسه الگو یا ترتیب متغیرها، ارسال پیامک‌های قبلی همان تنظیم را متوقف می‌کند؛ پیام جایگزین خودکار ساخته نمی‌شود.</p>';

        echo '</details>';

        echo '<input type="hidden" name="finance_notice_form_complete" value="1">';

        echo '<footer class="gfcb-notice-actions">';
        echo '<span>فقط تنظیمات برداشت و شارژ ذخیره می‌شوند؛ تغییر تب، ذخیره‌سازی نیست.</span>';
        echo '<button class="button button-primary" type="submit">ذخیره اطلاع‌رسانی برداشت و شارژ</button>';
        echo '</footer></form></section>';
    }

    public static function handle_finance_notifications_save(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی مجاز نیست.' );
        }

        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
            wp_die( 'فقط POST مجاز است.' );
        }

        check_admin_referer(
            'gfcb_save_finance_notifications',
            'gfcb_finance_notifications_nonce'
        );

        $changes = self::finance_notice_changes();

        if ( is_wp_error( $changes ) ) {
            wp_die(
                esc_html( $changes->get_error_message() )
            );
        }

        $result = self::save_section(
            $changes,
            array_keys( $changes )
        );

        if ( is_wp_error( $result ) ) {
            wp_die(
                esc_html( $result->get_error_message() )
            );
        }

        $event = $_POST['gfcb_active_notice'] ?? '';
        $events = self::finance_notification_events();

        if ( ! is_string( $event ) || ! isset( $events[ $event ] ) ) {
            $event = 'withdrawal_created';
        }



        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-credits',
                    'benefit' => 'notifications',
                    'finance_notifications_saved' => 1,
                    'finance_event' => $event,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function render_refund_policy_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die(
                'دسترسی تنظیمات مالی را ندارید.',
                'دسترسی غیرمجاز',
                [ 'response' => 403 ]
            );
        }

        $calendars = GFCB_DB::get_calendars();

        if ( ! is_array( $calendars ) ) {
            echo '<div class="notice notice-error inline"><p>فهرست تقویم‌ها قابل خواندن نیست.</p></div>';
            return;
        }

        $raw = $_GET['refund_calendar_id'] ?? '0';

        $calendar_id = (
            is_string( $raw )
            && preg_match( '/^[0-9]+$/D', $raw )
        )
            ? absint( $raw )
            : 0;

        if ( $calendar_id > 0 ) {
            $back = add_query_arg(
                [
                    'page' => 'gfcb-wallet',
                    'tab' => 'refund-policy',
                ],
                admin_url( 'admin.php' )
            );

            echo '<p><a class="button" href="'
                . esc_url( $back )
                . '">بازگشت به فهرست تقویم‌ها</a></p>';

            $calendar = GFCB_DB::get_calendar(
                $calendar_id
            );

            if ( ! $calendar ) {
                echo '<div class="notice notice-error"><p>تقویم یافت نشد.</p></div>';
                return;
            }

            if (
                ! is_callable(
                    [
                        'GFCB_Admin_Calendar_Edit',
                        'render_tab_refund_policy',
                    ]
                )
            ) {
                echo '<div class="notice notice-error"><p>ویرایشگر سیاست بارگذاری نشده است.</p></div>';
                return;
            }

            GFCB_Admin_Calendar_Edit::render_tab_refund_policy(
                $calendar,
                true
            );

            return;
        }

        $display = get_option( 'gfcb_contact_settings', [] );
        $display = is_array( $display ) ? $display : [];

        $title = trim(
            (string) ( $display['cancellation_policy_title'] ?? '' )
        );

        if ( $title === '' ) {
            $title = 'شرایط لغو و بازپرداخت';
        }

        echo '<section class="gfcb-panel-card gfcb-refund-display">';
        echo '<h2>عنوان و محل نمایش قانون لغو</h2>';
        echo '<p>متن قانون از سیاست همان تقویم ساخته می‌شود. تنظیمات این بخش فقط عنوان و محل نمایش آن را تعیین می‌کنند.</p>';

        if ( ( $_GET['policy_display_saved'] ?? '' ) === '1' ) {
            echo '<div class="notice notice-success inline"><p>تنظیمات نمایش قانون ذخیره شد.</p></div>';
        }

        echo '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field( 'gfcb_save_contact', 'gfcb_contact_nonce' );

        echo '<input type="hidden" name="action" value="gfcb_save_contact">';
        echo '<input type="hidden" name="contact_mode" value="policy">';
        echo '<input type="hidden" name="refund_calendar_id" value="'
            . esc_attr( (string) $calendar_id )
            . '">';

        echo '<table class="form-table gfcb-panel-form-table"><tbody>';
        echo '<tr><th><label for="gfcb-cancellation-policy-title">عنوان قانون</label></th><td>';

        echo '<input id="gfcb-cancellation-policy-title" type="text" class="large-text" name="cancellation_policy_title" maxlength="191" required value="'
            . esc_attr( $title )
            . '"></td></tr>';

        echo '<tr><th>محل‌های نمایش</th><td>';

        foreach (
            [
                'show_policy_booking' => 'مرحله تأیید و پرداخت تقویم',
                'show_policy_tracking' => 'پیگیری و جزئیات سفارش مشتری',
            ]
            as $key => $label
        ) {
            echo '<label class="gfcb-refund-display-option"><input type="checkbox" name="'
                . esc_attr( $key )
                . '" value="1" '
                . checked(
                    ! isset( $display[ $key ] )
                        || ! empty( $display[ $key ] ),
                    true,
                    false
                )
                . '> '
                . esc_html( $label )
                . '</label>';
        }

        echo '</td></tr></tbody></table>';

        submit_button( 'ذخیره تنظیمات نمایش قانون' );

        echo '</form></section>';

        echo '<section class="gfcb-panel-card gfcb-refund-picker">';
        echo '<h2>سیاست لغو و بازپرداخت تقویم‌ها</h2>';
        echo '<p>برای ویرایش، روی تقویم کلیک کنید. تغییر سیاست فقط برای درخواست‌های جدید است؛ محاسبه ثبت‌شده تیکت‌های قبلی بازنویسی نمی‌شود.</p>';

        if ( $calendars === [] ) {
            echo '<p>هنوز تقویمی ثبت نشده است.</p>';
        }

        $types = [
            'daily' => 'روزانه',
            'hourly' => 'ساعتی',
            'weekly' => 'هفتگی',
            'monthly' => 'ماهانه',
        ];

        echo '<div class="gfcb-refund-calendars">';

        foreach ( $calendars as $calendar ) {
            $id = (int) $calendar->id;

            $name = trim( (string) $calendar->name );
            $name = $name !== '' ? $name : 'تقویم';

            $policy = GFCB_Refund_Policy::settings( $id );

            $mode = ! empty( $policy['_refund_invalid'] )
                ? 'نیازمند اصلاح قانون'
                : (
                    (int) $policy['refund_policy_version'] === 2
                        ? 'سیاست چندپله‌ای'
                        : 'قانون قبلی؛ قابل تبدیل به چندپله‌ای'
                );

            $url = add_query_arg(
                [
                    'page' => 'gfcb-wallet',
                    'tab' => 'refund-policy',
                    'refund_calendar_id' => $id,
                ],
                admin_url( 'admin.php' )
            );

            echo '<a class="gfcb-refund-calendar'
                . ( $id === $calendar_id ? ' is-active' : '' )
                . '" href="'
                . esc_url( $url )
                . '"'
                . ( $id === $calendar_id ? ' aria-current="page"' : '' )
                . '>';

            echo '<strong>' . esc_html( $name ) . '</strong>';
            echo '<span>'
                . esc_html( $types[ $calendar->type ] ?? 'تقویم' )
                . ' | #'
                . esc_html( (string) $id )
                . '</span>';
            $inactive = isset( $calendar->is_active )
                && (int) $calendar->is_active === 0;

            echo '<small>'
                . esc_html(
                    $mode
                    . (
                        $inactive
                            ? ' | تقویم غیرفعال'
                            : ''
                    )
                )
                . '</small>';

            echo '<span class="gfcb-refund-calendar-open">مشاهده و ویرایش</span>';
            echo '</a>';
        }

        echo '</div></section>';


    }

    public static function render_finance(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی تنظیمات مالی را ندارید.' );
        }

        $settings = self::settings();

        echo '<section class="gfcb-panel-card">';
        echo '<h2>تنظیمات کیف پول و اعتبار</h2>';
        echo '<p>مبالغ به تومان هستند؛ موجودی و درخواست‌های قبلی با ذخیره این فرم بازنویسی نمی‌شوند.</p>';



        if ( ( $_GET['finance_saved'] ?? '' ) === '1' ) {
            echo '<div class="notice notice-success inline"><p>';
            echo 'تنظیمات مالی ذخیره شد.';
            echo '</p></div>';
        }

        echo '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field(
            'gfcb_save_finance_settings',
            'gfcb_finance_settings_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_finance_settings">';
        echo '<table class="form-table gfcb-panel-form-table"><tbody>';

        foreach (
            [
                'wallet_enabled' => 'کیف پول کاربران',
                'credits_enabled' => 'اعتبارهای اختصاصی',
            ]
            as $key => $label
        ) {
            echo '<tr><th>'
                . esc_html( $label )
                . '</th><td><label>';

            echo '<input type="checkbox" name="'
                . esc_attr( $key )
                . '" value="1"'
                . checked( ! empty( $settings[ $key ] ), true, false )
                . '> فعال باشد';

            echo '</label></td></tr>';
        }

        foreach (
            [
                'wallet_topup_minimum' => 'حداقل شارژ',
                'wallet_topup_maximum' => 'حداکثر شارژ',
                'wallet_withdraw_minimum' => 'حداقل برداشت',
                'wallet_withdraw_maximum' => 'حداکثر برداشت',
            ]
            as $key => $label
        ) {
            echo '<tr><th>'
                . esc_html( $label )
                . '</th><td>';

            $current = $settings[ $key ] ?? null;

            $whole = is_numeric( $current )
                && is_finite( (float) $current )
                && (float) $current >= 1000
                && floor( (float) $current ) === (float) $current;

            echo '<input type="number" name="'
                . esc_attr( $key )
                . '" min="1000" step="1" dir="ltr" required value="'
                . esc_attr(
                    $whole
                        ? number_format(
                            (float) $current,
                            0,
                            '.',
                            ''
                        )
                        : ''
                )
                . '"> تومان';

            if ( ! $whole ) {
                echo '<p class="description">مقدار فعلی صحیح و معتبر نیست؛ مبلغ صحیح جدید را وارد کنید. مقدار قبلی تا ذخیره این فرم تغییر نمی‌کند.</p>';
            }

            echo '</td></tr>';
        }

        echo '</tbody></table>';

        submit_button(
            'ذخیره تنظیمات مالی'
        );

        echo '</form></section>';
    }

    public static function handle_finance_save(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die(
                'دسترسی غیرمجاز.',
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
                'ذخیره تنظیمات فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [ 'response' => 405 ]
            );
        }

        check_admin_referer(
            'gfcb_save_finance_settings',
            'gfcb_finance_settings_nonce'
        );

        if (
            ! class_exists( 'GFCB_Wallet' )
            || ! method_exists(
                'GFCB_Wallet',
                'parse_user_amount'
            )
        ) {
            wp_die(
                'اعتبارسنج مبلغ در دسترس نیست؛ تنظیمات تغییر نکرد.',
                'خطای تنظیمات',
                [ 'response' => 500 ]
            );
        }

        $changes = [
            'wallet_enabled' => (
                $_POST['wallet_enabled'] ?? ''
            ) === '1' ? 1 : 0,

            'credits_enabled' => (
                $_POST['credits_enabled'] ?? ''
            ) === '1' ? 1 : 0,
        ];

        $amount_keys = [
            'wallet_topup_minimum',
            'wallet_topup_maximum',
            'wallet_withdraw_minimum',
            'wallet_withdraw_maximum',
        ];

        foreach ( $amount_keys as $key ) {
            $amount = GFCB_Wallet::parse_user_amount(
                wp_unslash(
                    $_POST[ $key ] ?? ''
                )
            );

            if (
                ! is_finite( $amount )
                || $amount < 1000
                || floor( $amount ) !== $amount
            ) {
                wp_die(
                    'محدودیت‌های مبلغ باید عدد صحیح و حداقل ۱۰۰۰ تومان باشند؛ تنظیمات تغییر نکرد.',
                    'مبلغ نامعتبر',
                    [
                        'response' => 400,
                        'back_link' => true,
                    ]
                );
            }

            $changes[ $key ] = $amount;
        }

        if (
            $changes['wallet_topup_maximum']
                < $changes['wallet_topup_minimum']
            || $changes['wallet_withdraw_maximum']
                < $changes['wallet_withdraw_minimum']
        ) {
            wp_die(
                'حداکثر مبلغ نباید کمتر از حداقل باشد؛ تنظیمات تغییر نکرد.',
                'محدودیت نامعتبر',
                [
                    'response' => 400,
                    'back_link' => true,
                ]
            );
        }

        $result = self::save_section(
            $changes,
            self::finance_keys()
        );

        if ( is_wp_error( $result ) ) {
            wp_die(
                esc_html(
                    $result->get_error_message()
                ),
                'خطای ذخیره تنظیمات',
                [
                    'response' => 409,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-wallet',
                    'tab' => 'finance-settings',
                    'finance_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    /**
     * @return true|WP_Error
     */
    private static function save_section(
        array $changes,
        array $allowed_keys
    ) {
        global $wpdb;

        $changes = array_intersect_key(
            $changes,
            array_fill_keys(
                $allowed_keys,
                true
            )
        );

        $lock_name = 'gfcb-settings-'
            . md5(
                $wpdb->options
                . '|'
                . (
                    defined( 'DB_NAME' )
                        ? DB_NAME
                        : ''
                )
            );

        $locked = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, %d)',
                $lock_name,
                3
            )
        );

        if ( (string) $locked !== '1' ) {
            return new WP_Error(
                'gfcb_settings_lock_failed',
                'قفل ذخیره تنظیمات دریافت نشد؛ هیچ تغییری انجام نشد. دوباره تلاش کنید.'
            );
        }

        try {
            wp_cache_delete(
                self::OPTION_KEY,
                'options'
            );

            wp_cache_delete(
                'alloptions',
                'options'
            );

            wp_cache_delete(
                'notoptions',
                'options'
            );

            $saved = get_option(
                self::OPTION_KEY,
                []
            );

            if ( ! is_array( $saved ) ) {
                return new WP_Error(
                    'gfcb_settings_storage_invalid',
                    'ساختار تنظیمات موجود معتبر نیست؛ تنظیمات بازنویسی نشد.'
                );
            }

            $current = wp_parse_args(
                $saved,
                self::defaults()
            );

            $next = array_replace(
                $current,
                $changes
            );

            if ( $next === $current ) {
                return true;
            }

            if (
                ! update_option(
                    self::OPTION_KEY,
                    $next,
                    false
                )
            ) {
                return new WP_Error(
                    'gfcb_settings_save_failed',
                    'ذخیره تنظیمات انجام نشد؛ صفحه را تازه و مقدارهای ثبت‌شده را بررسی کنید.'
                );
            }

            return true;

        } finally {
            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock_name
                )
            );
        }
    }

    public static function defaults(): array {
        return [
            'registration_enabled'  => 1,
            'otp_login_enabled'     => 1,
            'password_login_enabled'=> 1,
            'default_login_method'  => 'otp',
            'otp_ttl_seconds'       => 300,
            'otp_resend_seconds'    => 60,
            'otp_max_attempts'      => 5,

            'wallet_enabled'        => 1,
            'credits_enabled'       => 1,
            'coupons_enabled'       => 1,
            'tickets_enabled'       => 1,
            'notifications_enabled' => 1,

            'wallet_topup_minimum'  => 10000,
            'wallet_topup_maximum'  => 50000000,
            'wallet_withdraw_minimum'=> 10000,
            'wallet_withdraw_maximum'=> 50000000,
            'finance_email_enabled' => 0,
            'finance_admin_email_enabled' => 0,
            'finance_sms_enabled' => 0,
            'finance_sms_gateway' => '',
            'finance_sms_pattern_id' => '',
        ];
    }

    public static function settings(): array {
        $saved = get_option(
            self::OPTION_KEY,
            []
        );

        $settings = wp_parse_args(
            is_array( $saved )
                ? $saved
                : [],
            self::defaults()
        );

        $settings['otp_login_enabled'] = 1;
        $settings['password_login_enabled'] = 1;
        $settings['default_login_method'] = 'otp';

        $settings['coupons_enabled'] = 1;
        $settings['tickets_enabled'] = 1;
        $settings['notifications_enabled'] = 1;

        return $settings;
    }

    public static function registration_enabled(): bool {
        $settings = self::settings();

        return ! empty(
            $settings['registration_enabled']
        );
    }

    public static function otp_login_enabled(): bool {
        $settings = self::settings();

        return ! empty(
            $settings['otp_login_enabled']
        );
    }

    public static function password_login_enabled(): bool {
        $settings = self::settings();

        return ! empty(
            $settings['password_login_enabled']
        );
    }

    public static function module_enabled(
        string $module
    ): bool {
        $settings = self::settings();

        $allowed = [
            'wallet',
            'credits',
            'coupons',
            'tickets',
            'notifications',
        ];

        $module = sanitize_key(
            $module
        );

        if (
            ! in_array(
                $module,
                $allowed,
                true
            )
        ) {
            return false;
        }

        return ! empty(
            $settings[
                $module . '_enabled'
            ]
        );
    }

    public static function wallet_topup_limits(): array {
        $settings = self::settings();

        $minimum = max(
            1000,
            (float) (
                $settings['wallet_topup_minimum']
                ?? 10000
            )
        );

        $maximum = max(
            $minimum,
            (float) (
                $settings['wallet_topup_maximum']
                ?? 50000000
            )
        );

        return [
            'minimum' => $minimum,
            'maximum' => $maximum,
        ];
    }

    public static function wallet_withdraw_limits(): array {
        $settings = self::settings();

        $minimum = max(
            1000,
            (float) (
                $settings['wallet_withdraw_minimum']
                ?? 10000
            )
        );

        $maximum = max(
            $minimum,
            (float) (
                $settings['wallet_withdraw_maximum']
                ?? 50000000
            )
        );

        return [
            'minimum' => $minimum,
            'maximum' => $maximum,
        ];
    }

    public static function default_login_method(): string {
        $settings = self::settings();

        $method = sanitize_key(
            (string) (
                $settings['default_login_method']
                ?? 'otp'
            )
        );

        if (
            $method === 'otp'
            && self::otp_login_enabled()
        ) {
            return 'otp';
        }

        if (
            $method === 'password'
            && self::password_login_enabled()
        ) {
            return 'password';
        }

        return self::otp_login_enabled()
            ? 'otp'
            : 'password';
    }

    /**
     * تنظیمات ورودی GFCB_Auth_Challenge::create().
     */
    public static function challenge_args(): array {
        $settings = self::settings();

        return [
            'ttl' => max(
                60,
                min(
                    1800,
                    absint(
                        $settings['otp_ttl_seconds']
                        ?? 300
                    )
                )
            ),
            'resend_after' => max(
                30,
                min(
                    600,
                    absint(
                        $settings['otp_resend_seconds']
                        ?? 60
                    )
                )
            ),
            'max_attempts' => max(
                3,
                min(
                    10,
                    absint(
                        $settings['otp_max_attempts']
                        ?? 5
                    )
                )
            ),
        ];
    }

    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die(
                'شما اجازه مدیریت تنظیمات حساب را ندارید.',
                'دسترسی غیرمجاز',
                [ 'response' => 403 ]
            );
        }

        $settings = self::settings();

        $account_page_id = absint(
            get_option( 'gfcb_account_page', 0 )
        );

        $pages = get_pages(
            [
                'sort_column' => 'post_title',
                'sort_order' => 'ASC',
            ]
        );





        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-panel-section-title">ورود و ایجاد حساب</h3>';

        echo '<p>روش پیش‌فرض ورود، کد تأیید پیامکی است. ورود با رمز عبور نیز به‌عنوان روش جایگزین در دسترس است.</p>';
        echo '<p>کدهای پیامکی از الگوی «کد تأیید (OTP)» در تنظیمات پیامک و ایمیل ارسال می‌شوند.</p>';


        echo '<table class="form-table gfcb-panel-form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row">ایجاد حساب جدید</th><td><label>';

        echo '<input type="checkbox" name="registration_enabled" value="1" '
            . checked(
                ! empty( $settings['registration_enabled'] ),
                true,
                false
            )
            . '> ثبت‌نام کاربران جدید مجاز باشد';

        echo '</label></td></tr>';
        echo '</tbody></table>';

        echo '<p class="description">تأیید شماره همراه برای ثبت‌نام لازم است. تأیید ایمیل اختیاری است و وضعیت آن در مشخصات حساب نمایش داده می‌شود.</p>';
        echo '</div>';

        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-panel-section-title">امنیت کد پیامکی</h3>';
        echo '<table class="form-table gfcb-panel-form-table" role="presentation"><tbody>';

        $limits = [
            'otp_ttl_seconds' => [
                'label' => 'مدت اعتبار کد',
                'min' => 60,
                'max' => 1800,
                'help' => 'ثانیه؛ بین ۶۰ تا ۱۸۰۰.',
            ],
            'otp_resend_seconds' => [
                'label' => 'فاصله ارسال مجدد',
                'min' => 30,
                'max' => 600,
                'help' => 'ثانیه؛ بین ۳۰ تا ۶۰۰.',
            ],
            'otp_max_attempts' => [
                'label' => 'حداکثر تلاش ناموفق',
                'min' => 3,
                'max' => 10,
                'help' => 'بین ۳ تا ۱۰ بار برای هر کد.',
            ],
        ];

        foreach ( $limits as $key => $field ) {
            $id = 'gfcb-account-' . $key;

            echo '<tr><th scope="row"><label for="'
                . esc_attr( $id )
                . '">'
                . esc_html( $field['label'] )
                . '</label></th><td>';

            echo '<input type="number" id="'
                . esc_attr( $id )
                . '" name="'
                . esc_attr( $key )
                . '" min="'
                . esc_attr( (string) $field['min'] )
                . '" max="'
                . esc_attr( (string) $field['max'] )
                . '" value="'
                . esc_attr( (string) absint( $settings[ $key ] ) )
                . '" required>';

            echo '<p class="description">'
                . esc_html( $field['help'] )
                . '</p></td></tr>';
        }

        echo '</tbody></table>';
        echo '</div>';

        echo '<div class="gfcb-panel-card">';
        echo '<h3 class="gfcb-panel-section-title">صفحه پنل حساب</h3>';
        echo '<label for="gfcb-account-page">صفحه حساب کاربری</label> ';
        echo '<select id="gfcb-account-page" name="account_page_id">';
        echo '<option value="0">حفظ صفحه فعلی</option>';

        foreach ( $pages as $page ) {
            echo '<option value="'
                . esc_attr( (string) $page->ID )
                . '" '
                . selected( $account_page_id, (int) $page->ID, false )
                . '>'
                . esc_html( (string) $page->post_title )
                . '</option>';
        }

        echo '</select>';
        echo '<p class="description">صفحه انتخاب‌شده باید دارای شورت‌کد <code>[gfcb_account]</code> باشد.</p>';
        echo '</div>';


    }

    public static function handle_save( bool $validate_only = false ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die(
                'دسترسی غیرمجاز.',
                'دسترسی غیرمجاز',
                [ 'response' => 403 ]
            );
        }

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
            'gfcb_save_account_settings',
            'gfcb_account_settings_nonce'
        );

        $settings = [
            'registration_enabled' => (
                isset( $_POST['registration_enabled'] )
                && $_POST['registration_enabled'] === '1'
            ) ? 1 : 0,
            'otp_login_enabled' => 1,
            'password_login_enabled' => 1,
            'default_login_method' => 'otp',
            'coupons_enabled' => 1,
            'tickets_enabled' => 1,
            'notifications_enabled' => 1,
        ];

        $limits = [
            'otp_ttl_seconds' => [ 60, 1800 ],
            'otp_resend_seconds' => [ 30, 600 ],
            'otp_max_attempts' => [ 3, 10 ],
        ];

        foreach ( $limits as $key => $range ) {
            $raw = $_POST[ $key ] ?? '';

            if ( ! is_string( $raw ) ) {
                wp_die(
                    'ساختار تنظیمات کد تأیید معتبر نیست.',
                    'تنظیمات نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }

            $raw = GFCB_User_Identity::normalize_digits(
                trim( wp_unslash( $raw ) )
            );

            if ( ! preg_match( '/^[0-9]{1,5}$/D', $raw ) ) {
                wp_die(
                    'مقادیر امنیت کد تأیید باید عدد صحیح باشند.',
                    'مقدار نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }

            $value = (int) $raw;

            if ( $value < $range[0] || $value > $range[1] ) {
                wp_die(
                    'یکی از مقادیر امنیت کد تأیید خارج از بازه مجاز است.',
                    'مقدار نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }

            $settings[ $key ] = $value;
        }

        $raw_page_id = $_POST['account_page_id'] ?? '0';

        if (
            ! is_string( $raw_page_id )
            || ! preg_match( '/^[0-9]+$/D', $raw_page_id )
        ) {
            wp_die(
                'شناسه صفحه حساب معتبر نیست.',
                'صفحه نامعتبر',
                [ 'response' => 422, 'back_link' => true ]
            );
        }

        $account_page_id = absint( $raw_page_id );

        if ( $account_page_id > 0 ) {
            $page = get_post( $account_page_id );

            if (
                ! $page instanceof WP_Post
                || $page->post_type !== 'page'
                || ! has_shortcode(
                    (string) $page->post_content,
                    'gfcb_account'
                )
            ) {
                wp_die(
                    'صفحه انتخاب‌شده باید یک برگه دارای شورت‌کد [gfcb_account] باشد.',
                    'صفحه نامعتبر',
                    [ 'response' => 422, 'back_link' => true ]
                );
            }
        }

        if ( $validate_only ) {
            return;
        }

        $result = self::save_section(
            $settings,
            array_keys( $settings )
        );

        if ( is_wp_error( $result ) ) {
            $prefix = (
                ( $_POST['action'] ?? '' ) === 'gfcb_save_notify'
            )
                ? 'تنظیمات پیامک و اطلاعات تماس ذخیره شده‌اند، اما ذخیره تنظیمات حساب کامل نشد. '
                : '';

            wp_die(
                esc_html(
                    $prefix . $result->get_error_message()
                ),
                'خطای ذخیره تنظیمات',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $previous_account_page_id = absint(
            get_option( 'gfcb_account_page', 0 )
        );

        if ( $account_page_id > 0 ) {
            update_option(
                'gfcb_account_page',
                $account_page_id,
                false
            );

            if (
                absint( get_option( 'gfcb_account_page', 0 ) )
                !== $account_page_id
            ) {
                wp_die(
                    'تنظیمات ورود ذخیره شد، اما تغییر صفحه حساب تأیید نشد. صفحه را تازه و مقدار ثبت‌شده را بررسی کنید.',
                    'خطای ذخیره صفحه',
                    [ 'response' => 500, 'back_link' => true ]
                );
            }
        }

        $current_account_page_id = absint(
            get_option( 'gfcb_account_page', 0 )
        );

        if (
            $previous_account_page_id !== $current_account_page_id
            && class_exists( 'GFCB_Account_Router' )
        ) {
            GFCB_Account_Router::flush_rules();
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-config',
                    'tab' => 'notify',
                    'gfcb_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }
}