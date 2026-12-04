<?php
/**
 * Plugin Name: GF Coworking Booking (رزرو فضای کار اشتراکی)
 * Description: افزونه مستقل رزرو فضای کار با تقویم شمسی، مدیریت موجودی، قیمت‌گذاری، تخفیف، افزودنی، پرداخت و اطلاع‌رسانی.
 * Version: 8.56.157
 * Author: Arash
 * Requires PHP: 8.2
 * Text Domain: gfcb
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'GFCB_VERSION', '8.56.157' );
define( 'GFCB_FILE', __FILE__ );
define( 'GFCB_PATH', plugin_dir_path( __FILE__ ) );
define( 'GFCB_URL', plugin_dir_url( __FILE__ ) );

define( 'GFCB_MAX_QTY', 50 );
define( 'GFCB_MAX_DAYS', 90 );

/*
 * ثبت Fatal Errorهای Bootstrap در فایل مستقل.
 *
 * این Logger موقت است و پس از تثبیت افزونه قابل حذف خواهد بود.
 */
register_shutdown_function(
    static function (): void {
        $error = error_get_last();

        if (
            ! is_array( $error )
            || ! in_array(
                (int) (
                    $error['type'] ?? 0
                ),
                [
                    E_ERROR,
                    E_PARSE,
                    E_CORE_ERROR,
                    E_COMPILE_ERROR,
                    E_USER_ERROR,
                    E_RECOVERABLE_ERROR,
                ],
                true
            )
        ) {
            return;
        }

        $message = implode(
            ' | ',
            [
                '[' . gmdate( 'Y-m-d H:i:s' ) . ' UTC]',
                'type=' . (int) $error['type'],
                'message=' . (string) $error['message'],
                'file=' . (string) $error['file'],
                'line=' . (int) $error['line'],
            ]
        ) . PHP_EOL;

        @file_put_contents(
            WP_CONTENT_DIR
                . '/gfcb-bootstrap-fatal.log',
            $message,
            FILE_APPEND
            | LOCK_EX
        );
    }
);

register_activation_hook( __FILE__, function () {
    /*
     * تمام کلاس‌هایی که مستقیماً داخل Activation Hook استفاده
     * می‌شوند باید همین‌جا و پیش از فراخوانی متدها بارگذاری شوند.
     */
    require_once GFCB_PATH . 'includes/class-gfcb-db.php';
    require_once GFCB_PATH . 'includes/class-gfcb-hourly-time.php';
    require_once GFCB_PATH . 'includes/class-gfcb-codes.php';
    require_once GFCB_PATH . 'includes/class-gfcb-reservation.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-shortcode.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-router.php';

    GFCB_DB::install();



    GFCB_Account_Shortcode::ensure_page();

    /*
     * ثبت Rewrite Ruleهای پنل حساب پس از ساخت صفحه.
     */
    GFCB_Account_Router::register_rules();

    flush_rewrite_rules(
        false
    );
} );

register_deactivation_hook( __FILE__, function () {

    $ts2 = wp_next_scheduled( 'gfcb_reconcile_pending' );
    if ( $ts2 ) {
        wp_unschedule_event( $ts2, 'gfcb_reconcile_pending' );
    }

    wp_clear_scheduled_hook(
        'gfcb_reservation_reminders'
    );

    $queue_timestamp = wp_next_scheduled(
        'gfcb_process_notification_queue'
    );

    while ( $queue_timestamp ) {
        wp_unschedule_event(
            $queue_timestamp,
            'gfcb_process_notification_queue'
        );

        $queue_timestamp = wp_next_scheduled(
            'gfcb_process_notification_queue'
        );
    }

    delete_option(
        'gfcb_account_rewrite_signature'
    );

    delete_transient(
        'gfcb_cron_run_lock'
    );

    flush_rewrite_rules(
        false
    );
} );

/**
 * هسته افزونه که در تمام درخواست‌های لازم بارگذاری می‌شود.
 */
add_action( 'plugins_loaded', function () {

    require_once GFCB_PATH . 'includes/class-gfcb-db.php';
    require_once GFCB_PATH . 'includes/class-gfcb-hourly-time.php';
    require_once GFCB_PATH . 'includes/class-gfcb-logger.php';
    require_once GFCB_PATH . 'includes/class-gfcb-codes.php';
    require_once GFCB_PATH . 'includes/class-gfcb-user-identity.php';
    require_once GFCB_PATH . 'includes/class-gfcb-auth-challenge.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-settings.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-router.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-auth.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-registration.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-password-reset.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-security.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-email.php';
    require_once GFCB_PATH . 'includes/class-gfcb-reservation.php';
    require_once GFCB_PATH . 'includes/class-gfcb-order-financials.php';
    require_once GFCB_PATH . 'includes/class-gfcb-order-status.php';
    require_once GFCB_PATH . 'includes/class-gfcb-order.php';
    require_once GFCB_PATH . 'includes/class-gfcb-order-requests.php';
    require_once GFCB_PATH . 'includes/class-gfcb-tickets.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-tickets.php';
    require_once GFCB_PATH . 'includes/class-gfcb-wallet.php';
    require_once GFCB_PATH . 'includes/class-gfcb-wallet-topup.php';
    require_once GFCB_PATH . 'includes/class-gfcb-wallet-checkout.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-wallet.php';
    require_once GFCB_PATH . 'includes/class-gfcb-user-credits.php';
    require_once GFCB_PATH . 'includes/class-gfcb-user-notifications.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-notifications.php';
    require_once GFCB_PATH . 'includes/class-gfcb-credit-pricing.php';
    require_once GFCB_PATH . 'includes/class-gfcb-credit-reschedule.php';
    require_once GFCB_PATH . 'includes/class-gfcb-credit-checkout.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-credits.php';
    require_once GFCB_PATH . 'includes/class-gfcb-notification-queue.php';
    require_once GFCB_PATH . 'includes/class-gfcb-finance-notifications.php';
    require_once GFCB_PATH . 'includes/class-gfcb-benefit-notifications.php';
    require_once GFCB_PATH . 'includes/class-gfcb-refund-policy.php';
    require_once GFCB_PATH . 'includes/class-gfcb-reschedule-adjustments.php';
    require_once GFCB_PATH . 'includes/class-gfcb-reschedule-finance.php';
    require_once GFCB_PATH . 'includes/class-gfcb-jalali.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-date.php';
    require_once GFCB_PATH . 'includes/class-gfcb-coupons.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-coupons.php';
    require_once GFCB_PATH . 'includes/class-gfcb-addons.php';
    require_once GFCB_PATH . 'includes/class-gfcb-pricing.php';
    require_once GFCB_PATH . 'includes/class-gfcb-inventory.php';
    require_once GFCB_PATH . 'includes/class-gfcb-http.php';
    require_once GFCB_PATH . 'includes/class-gfcb-gateway.php';
    require_once GFCB_PATH . 'includes/class-gfcb-gateway-zarinpal.php';
    require_once GFCB_PATH . 'includes/class-gfcb-gateway-zibal.php';
    require_once GFCB_PATH . 'includes/class-gfcb-gateway-sadad.php';
    require_once GFCB_PATH . 'includes/class-gfcb-gateway-parsian.php';
    require_once GFCB_PATH . 'includes/class-gfcb-payment-controller.php';
    require_once GFCB_PATH . 'includes/class-gfcb-custom-fields.php';
    require_once GFCB_PATH . 'includes/class-gfcb-renderer.php';
    require_once GFCB_PATH . 'includes/class-gfcb-shortcode.php';
    require_once GFCB_PATH . 'includes/class-gfcb-result-shortcode.php';
    require_once GFCB_PATH . 'includes/class-gfcb-my-reservations-shortcode.php';
    require_once GFCB_PATH . 'includes/class-gfcb-account-shortcode.php';
    require_once GFCB_PATH . 'includes/class-gfcb-ajax.php';
    require_once GFCB_PATH . 'includes/class-gfcb-otp.php';
    require_once GFCB_PATH . 'includes/class-gfcb-upload.php';
    require_once GFCB_PATH . 'includes/class-gfcb-theme.php';
    require_once GFCB_PATH . 'includes/class-gfcb-confirmation.php';
    require_once GFCB_PATH . 'includes/class-gfcb-email-template.php';
    require_once GFCB_PATH . 'includes/class-gfcb-admin.php';
    require_once GFCB_PATH . 'includes/class-gfcb-admin-bar.php';


    /*
     * دو فایل سنگین پنل فقط در درخواست‌های مدیریت بارگذاری می‌شوند.
     * در admin-ajax.php و admin-post.php هم is_admin() درست است،
     * پس همه‌ی اکشن‌های AJAX و فرم‌های پنل سالم می‌مانند.
     */
    if ( is_admin() ) {
        require_once GFCB_PATH
            . 'includes/class-gfcb-admin-loader.php';

        GFCB_Admin_Loader::load();
    }
    require_once GFCB_PATH . 'includes/class-gfcb-sms-gateway.php';
    require_once GFCB_PATH . 'includes/class-gfcb-sms-melipayamak.php';
    require_once GFCB_PATH . 'includes/class-gfcb-sms-kavenegar.php';
    require_once GFCB_PATH . 'includes/class-gfcb-sms.php';
    require_once GFCB_PATH . 'includes/class-gfcb-notify.php';
    require_once GFCB_PATH . 'includes/class-gfcb-support-notifications.php';
    require_once GFCB_PATH . 'includes/class-gfcb-cron.php';


    // به‌روزرسانی schema هنگام تغییر نسخه.
    if ( get_option( 'gfcb_db_version' ) !== GFCB_VERSION ) {
        GFCB_DB::install();
        update_option( 'gfcb_columns_checked', GFCB_VERSION, false );
    } elseif ( get_option( 'gfcb_columns_checked' ) !== GFCB_VERSION ) {
        /*
         * تضمین ستون‌های تکمیلی فقط یک‌بار برای هر نسخه اجرا می‌شود،
         * نه در هر درخواست. اجرای قبلی روی هر page load چهار کوئری
         * SHOW TABLES/SHOW COLUMNS تولید می‌کرد.
         */
        GFCB_DB::ensure_columns();
        update_option( 'gfcb_columns_checked', GFCB_VERSION, false );
    }

    // راه‌اندازی هسته.
    GFCB_Account_Settings::init();

    add_action(
        'deleted_user',
        [ 'GFCB_User_Identity', 'deleted_user' ]
    );
    GFCB_Account_Router::init();
    GFCB_Payment_Controller::init();
    GFCB_Shortcode::init();
    GFCB_Result_Shortcode::init();
    GFCB_My_Reservations_Shortcode::init();
    GFCB_Account_Shortcode::init();
    GFCB_Account_Tickets::init();
    GFCB_Account_Auth::init();
    GFCB_Account_Registration::init();
    GFCB_Account_Password_Reset::init();
    GFCB_Account_Security::init();
    GFCB_Account_Email::init();
    GFCB_Ajax::init();
    GFCB_OTP::init();
    GFCB_Upload::init();
    GFCB_Admin::init();
    GFCB_Admin_Bar::init();
    GFCB_Wallet_Topup::init();
    GFCB_User_Notifications::init();

    if ( is_admin() && class_exists( 'GFCB_Admin_Menu' ) ) {
        GFCB_Admin_Menu::init();
    }


    GFCB_Cron::init();
    GFCB_Notification_Queue::init();
    GFCB_Notify::init();
    GFCB_Support_Notifications::init();
    GFCB_Finance_Notifications::init();
    GFCB_Benefit_Notifications::init();

}, 5 );

add_action( 'wp_enqueue_scripts', function () {
    if ( ! gfcb_page_needs_assets() ) {
        return;
    }

    $min = (
        defined( 'SCRIPT_DEBUG' )
        && SCRIPT_DEBUG
    ) ? '' : '.min';

    $css_rel = 'assets/css/gfcb-front' . $min . '.css';

    if (
        $min !== ''
        && ! file_exists( GFCB_PATH . $css_rel )
    ) {
        $css_rel = 'assets/css/gfcb-front.css';
    }

    wp_enqueue_style(
        'gfcb-front',
        GFCB_URL . $css_rel,
        [],
        GFCB_VERSION
    );

    if ( class_exists( 'GFCB_Theme' ) ) {
        wp_add_inline_style(
            'gfcb-front',
            GFCB_Theme::css_vars()
        );
    }

}, 20 );

/**
 * ثبت اسکریپت‌های فرانت ماژولار (register، نه enqueue).
 * core پایه است؛ هر ویجت به core وابسته است و جداگانه enqueue می‌شود.
 */
function gfcb_register_front_scripts(): void {
    if ( wp_script_is( 'gfcb-core', 'registered' ) ) {
        return;
    }
    $min = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
    $pick = function ( string $name ) use ( $min ) {
        $rel = 'assets/js/' . $name . $min . '.js';
        if ( $min !== '' && ! file_exists( GFCB_PATH . $rel ) ) {
            $rel = 'assets/js/' . $name . '.js';
        }
        return GFCB_URL . $rel;
    };

    wp_register_script( 'gfcb-core',   $pick( 'gfcb-core' ),   [ 'jquery' ],    GFCB_VERSION, true );
    wp_register_script( 'gfcb-daily',  $pick( 'gfcb-daily' ),  [ 'gfcb-core' ], GFCB_VERSION, true );
    wp_register_script( 'gfcb-hourly', $pick( 'gfcb-hourly' ), [ 'gfcb-core' ], GFCB_VERSION, true );
    wp_register_script( 'gfcb-period', $pick( 'gfcb-period' ), [ 'gfcb-core' ], GFCB_VERSION, true );

    $tax = class_exists( 'GFCB_Pricing' )
        ? GFCB_Pricing::get_tax_settings()
        : [ 'enabled' => false, 'percent' => 0 ];

    wp_localize_script( 'gfcb-core', 'gfcb_front', [
        'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
        'nonce'      => wp_create_nonce( 'gfcb_front' ),
        'taxEnabled' => $tax['enabled'] ?? false,
        'taxPercent' => $tax['percent'] ?? 0,
        'provinces'  => class_exists( 'GFCB_Custom_Fields' ) ? GFCB_Custom_Fields::iran_provinces() : [],
    ] );
}

/**
 * enqueue شرطی core + ویجت یک نوع تقویم مشخص.
 * $mode: 'daily' | 'hourly' | 'period'
 */
function gfcb_enqueue_front_widget( string $mode ): void {
    $allowed_modes = [
        'daily',
        'hourly',
        'period',
    ];

    $mode = in_array(
        $mode,
        $allowed_modes,
        true
    ) ? $mode : 'daily';

    gfcb_register_front_scripts();

    wp_enqueue_script( 'gfcb-core' );
    wp_enqueue_script( 'gfcb-' . $mode );
}

/**
 * تشخیص نیاز صفحه به اسِت‌های شورت‌کدهای افزونه.
 */
function gfcb_page_needs_assets(): bool {
    if ( wp_doing_ajax() ) {
        return false;
    }

    if ( apply_filters( 'gfcb_force_load_assets', false ) ) {
        return true;
    }

    $post = get_post();
    if ( ! $post instanceof WP_Post ) {
        return false;
    }

    $content = (string) $post->post_content;

    // نسل مستقل: شورت‌کدهای خودمان.
    if (
        has_shortcode( $content, 'gfcb_booking' )
        || has_shortcode( $content, 'gfcb_result' )
        || has_shortcode( $content, 'gfcb_my_reservations' )
        || has_shortcode( $content, 'gfcb_account' )
    ) {
        return true;
    }

    return false;
}

/**
 * جلوگیری از ذخیره‌شدن خروجی صفحه رزرو در کش صفحه.
 *
 * این تابع فقط برای صفحاتی فراخوانی می‌شود که تقویم رزرو دارند.
 * هدر no-cache برای LiteSpeed و Cache-Control خصوصی برای لایه‌های
 * کش سازگار در مسیر پاسخ ارسال می‌شود.
 */
function gfcb_mark_booking_page_uncacheable(): void {
    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true );
    }

    // API رسمی LiteSpeed Cache؛ در نبود افزونه نیز بی‌خطر است.
    do_action( 'litespeed_control_set_nocache' );

    if ( ! headers_sent() ) {
        nocache_headers();
        header( 'X-LiteSpeed-Cache-Control: no-cache' );
    }
}

/**
 * تشخیص زودهنگام صفحات دارای شورت‌کد رزرو.
 * برای صفحه‌سازها نیز خود callback شورت‌کد، تابع بالا را اجرا می‌کند.
 */
function gfcb_disable_booking_page_cache(): void {
    if ( is_admin() || wp_doing_ajax() ) {
        return;
    }

    $post = get_post();

    if (
        ! $post instanceof WP_Post
        || ! has_shortcode(
            (string) $post->post_content,
            'gfcb_booking'
        )
    ) {
        return;
    }

    gfcb_mark_booking_page_uncacheable();
}

add_action(
    'template_redirect',
    'gfcb_disable_booking_page_cache',
    0
);

