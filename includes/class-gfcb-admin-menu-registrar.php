<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ثبت منوهای مدیریت بدون بارگذاری controller سنگین سفارش‌ها.
 */
class GFCB_Admin_Menu_Registrar {

    const SLUG = 'gfcb';

    public static function init(): void {
        add_action(
            'admin_menu',
            [
                __CLASS__,
                'register',
            ]
        );

        add_action(
            'admin_head',
            [ __CLASS__, 'hide_hidden_pages' ],
            99
        );

        add_filter(
            'parent_file',
            [ __CLASS__, 'parent_file' ]
        );

        add_filter(
            'submenu_file',
            [ __CLASS__, 'submenu_file' ]
        );
    }

    /**
     * مسیرهای مخفی و زیرمنوی نماینده هر مسیر.
     */
    private static function hidden_pages(): array {
        $pages = [
            self::SLUG . '-order-requests' => self::SLUG . '-tickets',
            self::SLUG . '-gateway' => self::SLUG . '-config',
            self::SLUG . '-codes' => self::SLUG . '-config',
        ];

        if (
            is_readable(
                GFCB_PATH
                    . 'includes/admin/class-gfcb-admin-finance-nav.php'
            )
        ) {
            $pages[ self::SLUG . '-wallet-withdrawals' ] = self::SLUG . '-wallet';
            $pages[ self::SLUG . '-credits' ] = self::SLUG . '-wallet';
        }

        return $pages;
    }

    /**
     * زیرمنوی فعال فقط برای صفحه‌های ثبت‌شده زیر منوی افزونه.
     */
    private static function current_submenu(): string {
        global $pagenow, $plugin_page, $_parent_pages;

        if (
            $pagenow !== 'admin.php'
            || ! is_string( $plugin_page )
            || (
                $plugin_page !== self::SLUG
                && ( $_parent_pages[ $plugin_page ] ?? '' ) !== self::SLUG
            )
        ) {
            return '';
        }

        $hidden_pages = self::hidden_pages();

        return $hidden_pages[ $plugin_page ] ?? $plugin_page;
    }

    /**
     * حذف فقط از فهرست نمایشی، پس از تشخیص مسیر و عنوان صفحه.
     */
    public static function hide_hidden_pages(): void {
        foreach ( array_keys( self::hidden_pages() ) as $page ) {
            remove_submenu_page(
                self::SLUG,
                $page
            );
        }
    }

    public static function parent_file( $parent_file ) {
        return self::current_submenu() !== ''
            ? self::SLUG
            : $parent_file;
    }

    public static function submenu_file( $submenu_file ) {
        $current_submenu = self::current_submenu();

        return $current_submenu !== ''
            ? $current_submenu
            : $submenu_file;
    }

    public static function register(): void {
        $capability = 'manage_options';



        $new_count = current_user_can( 'manage_options' )
            ? GFCB_Admin_Bar::new_reservation_count()
            : 0;

        $menu_badge = $new_count > 0
            ? ' <span class="awaiting-mod gfcb-live-menu-badge count-'
                . (int) $new_count
                . '"><span class="pending-count">'
                . (int) $new_count
                . '</span></span>'
            : '';

        add_menu_page(
            'رزرویشن',
            'رزرویشن' . $menu_badge,
            $capability,
            self::SLUG,
            [ 'GFCB_Admin_Menu', 'render_reservations' ],
            'dashicons-tickets-alt',
            26
        );

        add_submenu_page(
            self::SLUG,
            'مشاهده سفارش‌ها',
            'مشاهده سفارش‌ها' . $menu_badge,
            $capability,
            self::SLUG,
            [ 'GFCB_Admin_Menu', 'render_reservations' ]
        );

        add_submenu_page(
            self::SLUG,
            'مشتریان',
            'مشتریان',
            $capability,
            GFCB_Admin_Customers::SLUG,
            [ 'GFCB_Admin_Customers', 'render' ]
        );

        /*
         * یک ورودی مدیریتی برای هر دو نوع پرونده؛ مسیر قدیمی جزئیات
         * درخواست‌ها برای حفظ لینک‌ها و عملیات قبلی ثبت می‌ماند.
         */
        $pending_requests = 0;
        $pending_tickets = 0;

        if ( current_user_can( 'manage_options' ) ) {
            $pending_requests = GFCB_Order_Requests::count(
                [ 'status' => GFCB_Order_Requests::STATUS_PENDING ]
            ) + GFCB_Order_Requests::count(
                [ 'status' => GFCB_Order_Requests::STATUS_IN_REVIEW ]
            );

            $pending_tickets = GFCB_Tickets::count(
                [ 'status' => GFCB_Tickets::STATUS_OPEN ]
            ) + GFCB_Tickets::count(
                [ 'status' => GFCB_Tickets::STATUS_WAITING_SUPPORT ]
            );
        }

        $support_count = $pending_requests + $pending_tickets;

        $support_badge = $support_count > 0
            ? ' <span class="awaiting-mod count-'
                . (int) $support_count
                . '"><span class="pending-count">'
                . (int) $support_count
                . '</span></span>'
            : '';

        add_submenu_page(
            self::SLUG,
            'پشتیبانی و درخواست‌ها',
            'پشتیبانی و درخواست‌ها' . $support_badge,
            $capability,
            self::SLUG . '-tickets',
            [ 'GFCB_Admin_Tickets', 'render' ]
        );

        add_submenu_page(
            self::SLUG,
            'جزئیات درخواست سفارش',
            'جزئیات درخواست سفارش',
            $capability,
            self::SLUG . '-order-requests',
            [ 'GFCB_Admin_Order_Requests', 'render' ]
        );



        $pending_withdrawals = (
            class_exists( 'GFCB_Wallet' )
            && current_user_can( 'manage_options' )
        )
            ? GFCB_Wallet::withdrawal_count(
                [
                    'status' => GFCB_Wallet::WITHDRAWAL_PENDING,
                ]
            )
            : 0;

        $wallet_badge = $pending_withdrawals > 0
            ? ' <span class="awaiting-mod count-'
                . (int) $pending_withdrawals
                . '"><span class="pending-count">'
                . (int) $pending_withdrawals
                . '</span></span>'
            : '';

        add_submenu_page(
            self::SLUG,
            'امور مالی',
            'امور مالی' . $wallet_badge,
            $capability,
            self::SLUG . '-wallet',
            [ 'GFCB_Admin_Wallet', 'render' ]
        );

        add_submenu_page(
            self::SLUG,
            'درخواست‌های برداشت',
            'درخواست‌های برداشت' . $wallet_badge,
            $capability,
            self::SLUG . '-wallet-withdrawals',
            [ 'GFCB_Admin_Wallet', 'render_withdrawals_page' ]
        );

        add_submenu_page(
            self::SLUG,
            'اعتبار و کوپن',
            'اعتبار و کوپن',
            $capability,
            self::SLUG . '-credits',
            [ 'GFCB_Admin_Credits', 'render' ]
        );

        add_submenu_page(
            self::SLUG,
            'تقویم‌ها',
            'تقویم‌ها',
            $capability,
            self::SLUG . '-settings',
            [ 'GFCB_Admin_Menu', 'render_settings' ]
        );

        add_submenu_page(
            self::SLUG,
            'رزروها در یک نگاه',
            'رزروها در یک نگاه',
            $capability,
            self::SLUG . '-overview',
            [ 'GFCB_Admin_Menu', 'render_overview' ]
        );

        add_submenu_page(
            self::SLUG,
            'تنظیمات',
            'تنظیمات',
            $capability,
            self::SLUG . '-config',
            [ 'GFCB_Admin_Menu', 'render_config' ]
        );

        add_submenu_page(
            self::SLUG,
            'گزارش درآمد',
            'گزارش درآمد',
            $capability,
            self::SLUG . '-revenue',
            [ 'GFCB_Admin_Menu', 'render_revenue' ]
        );

        add_submenu_page(
            self::SLUG,
            'لاگ‌ها',
            'لاگ‌ها',
            $capability,
            self::SLUG . '-logs',
            [ 'GFCB_Admin_Logs', 'render' ]
        );

        add_submenu_page(
            self::SLUG,
            'درگاه پرداخت',
            'درگاه پرداخت',
            $capability,
            self::SLUG . '-gateway',
            [ 'GFCB_Admin_Payment_Settings', 'render_gateway' ]
        );

        add_submenu_page(
            self::SLUG,
            'شماره‌گذاری و کدها',
            'شماره‌گذاری و کدها',
            $capability,
            self::SLUG . '-codes',
            [ 'GFCB_Admin_Payment_Settings', 'render_codes' ]
        );
    }
}