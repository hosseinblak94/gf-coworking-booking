<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * بارگذاری شرطی کلاس‌های بخش مدیریت.
 */
class GFCB_Admin_Loader {

    public static function load(): void {
        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-user-picker.php';

        GFCB_Admin_User_Picker::init();

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-customers.php';

        GFCB_Admin_Customers::init();

        require_once GFCB_PATH
            . 'includes/class-gfcb-admin-menu-registrar.php';

        GFCB_Admin_Menu_Registrar::init();

        $page = self::request_key(
            $_GET['page'] ?? ''
        );

        $action = self::request_key(
            $_REQUEST['action'] ?? ''
        );

        $tab = self::request_key(
            $_GET['tab'] ?? ''
        );



        self::load_admin_controller(
            $page,
            $action
        );

        self::load_overview_occupancy(
            $page,
            $action
        );

        self::load_reservation_detail(
            $page
        );

        self::load_order_requests(
            $page,
            $action
        );

        self::load_tickets(
            $page,
            $action
        );

        self::load_finance_navigation(
            $page
        );

        self::load_wallet(
            $page,
            $action
        );

        self::load_credits(
            $page,
            $action
        );

        self::load_reschedule_preview(
            $page,
            $action
        );

        self::load_calendar_edit(
            $page,
            $action
        );

        self::load_admin_settings(
            $page,
            $action,
            $tab
        );

        self::load_logs(
            $page,
            $action
        );

        self::load_config(
            $page,
            $action,
            $tab
        );

        self::load_notifications(
            $page,
            $action,
            $tab
        );

        self::load_payment_settings(
            $page,
            $action,
            $tab
        );
    }
    
    private static function load_admin_controller(
        string $page,
        string $action
    ): void {
        $controller_pages = [
            'gfcb',
            'gfcb-settings',
            'gfcb-overview',
            'gfcb-config',
            'gfcb-revenue',
            'gfcb-order-requests',
            'gfcb-tickets',
            'gfcb-wallet',
            'gfcb-credits',
        ];

        $controller_actions = [
            'gfcb_toggle_res_flag',
            'gfcb_get_reservation_receipt',
            'gfcb_reservation_action',
            'gfcb_export_reservations',
            'gfcb_export_reschedule_adjustments',
            'gfcb_reservation_bulk_action',
        ];

        if (
            ! in_array(
                $page,
                $controller_pages,
                true
            )
            && ! in_array(
                $action,
                $controller_actions,
                true
            )
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/class-gfcb-admin-menu.php';
    }

    private static function load_overview_occupancy(
        string $page,
        string $action
    ): void {
        $overview_actions = [
            'gfcb_overview_occupancy_map',
            'gfcb_overview_month_summary',
            'gfcb_overview_reservation_preview',
        ];

        if (
            $page !== 'gfcb-overview'
            && ! in_array(
                $action,
                $overview_actions,
                true
            )
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-overview-occupancy.php';

        GFCB_Admin_Overview_Occupancy::init();
    }
    
    private static function load_reservation_detail(
        string $page
    ): void {
        $reservation_id = absint(
            $_GET['view'] ?? 0
        );

        if (
            $page !== 'gfcb'
            || $reservation_id <= 0
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-reservation-detail.php';
    }
    
    private static function load_order_requests(
        string $page,
        string $action
    ): void {
        if (
            $page !== 'gfcb-order-requests'
            && $action !== 'gfcb_order_request_review'
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-order-requests.php';

        GFCB_Admin_Order_Requests::init();
    }
    
    private static function load_tickets(
        string $page,
        string $action
    ): void {
        if (
            $page !== 'gfcb-tickets'
            && ! in_array(
                $action,
                [
                    'gfcb_ticket_manage',
                    'gfcb_ticket_cancel_reservation',
                ],
                true
            )
        ) {
            return;
        }

        $controller_path = GFCB_PATH
            . 'includes/admin/class-gfcb-admin-tickets.php';

        if ( ! file_exists( $controller_path ) ) {
            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    'admin_loader',
                    'فایل Controller مدیریت تیکت‌ها یافت نشد.',
                    [
                        'page'   => $page,
                        'action' => $action,
                    ]
                );
            }

            add_action(
                'admin_notices',
                static function (): void {
                    echo '<div class="notice notice-error"><p>';
                    echo esc_html__(
                        'فایل مدیریت تیکت‌های افزونه ناقص است. بسته افزونه را دوباره نصب کنید.',
                        'gfcb'
                    );
                    echo '</p></div>';
                }
            );

            return;
        }

        require_once $controller_path;

        if (
            class_exists( 'GFCB_Admin_Tickets' )
            && method_exists(
                'GFCB_Admin_Tickets',
                'init'
            )
        ) {
            GFCB_Admin_Tickets::init();
        }
    }
    
    private static function load_credits(
        string $page,
        string $action
    ): void {
        $raw_tab = $_GET['tab'] ?? '';

        $legacy_coupon_page = (
            $page === 'gfcb-settings'
            && is_string( $raw_tab )
            && sanitize_key(
                wp_unslash( $raw_tab )
            ) === 'coupons'
        );

        $credit_actions = [
            'gfcb_credit_create',
            'gfcb_credit_adjust',
            'gfcb_credit_status',
        ];

        if (
            $page !== 'gfcb-credits'
            && ! $legacy_coupon_page
            && ! in_array(
                $action,
                $credit_actions,
                true
            )
        ) {
            return;
        }

        $controller_path = GFCB_PATH
            . 'includes/admin/class-gfcb-admin-credits.php';

        if ( ! file_exists( $controller_path ) ) {
            return;
        }

        require_once $controller_path;

        GFCB_Admin_Credits::init();
    }
    
    private static function load_wallet(
        string $page,
        string $action
    ): void {
        $wallet_actions = [
            'gfcb_wallet_adjust',
            'gfcb_wallet_withdrawal_manage',
        ];

        if (
            ! in_array(
                $page,
                [
                    'gfcb-wallet',
                    'gfcb-wallet-withdrawals',
                ],
                true
            )
            && ! in_array(
                $action,
                $wallet_actions,
                true
            )
        ) {
            return;
        }

        $controller_path = GFCB_PATH
            . 'includes/admin/class-gfcb-admin-wallet.php';

        if ( ! file_exists( $controller_path ) ) {
            return;
        }

        require_once $controller_path;

        GFCB_Admin_Wallet::init();
    }
    
    private static function load_calendar_edit(
        string $page,
        string $action
    ): void {
        $calendar_pages = [
            'gfcb-settings',
        ];

        $calendar_actions = [
            'gfcb_admin_month',
            'gfcb_admin_save_day',
            'gfcb_admin_bulk_disable_slots',
            'gfcb_admin_save_calendar',
            'gfcb_admin_save_fields',
            'gfcb_admin_save_confirmation',
            'gfcb_save_cal_notify',
            'gfcb_save_refund_policy',
            'gfcb_save_time_discount',
            'gfcb_admin_save_schedule',
            'gfcb_admin_delete_calendar',
            'gfcb_admin_duplicate_calendar',
            'gfcb_admin_toggle_calendar',
            'gfcb_admin_periods',
            'gfcb_admin_apply_official',
        ];

        $finance_settings_page = (
            $page === 'gfcb-wallet'
            && in_array(
                self::request_key(
                    $_GET['tab'] ?? ''
                ),
                [
                    'finance-settings',
                    'refund-policy',
                ],
                true
            )
        );

        if (
            ! $finance_settings_page
            && ! in_array(
                $page,
                $calendar_pages,
                true
            )
            && ! in_array(
                $action,
                $calendar_actions,
                true
            )
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/class-gfcb-admin-calendar-edit.php';
    }
    
    private static function load_reschedule_preview(
        string $page,
        string $action
    ): void {
        $is_detail_page = (
            $page === 'gfcb'
            && absint(
                $_GET['view']
                ?? 0
            ) > 0
        );

        $is_action = in_array(
            $action,
            [
                'gfcb_reschedule_preview',
                'gfcb_reschedule_commit',
            ],
            true
        );

        if (
            ! $is_detail_page
            && ! $is_action
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-reschedule-preview.php';

        GFCB_Admin_Reschedule_Preview::init();
    }
    
    private static function load_admin_settings(
        string $page,
        string $action,
        string $tab
    ): void {
        $settings_page = (
            $page === 'gfcb-settings'
        );

        $config_page = (
            $page === 'gfcb-config'
            && in_array(
                $tab,
                [
                    'official',
                    'appearance',
                ],
                true
            )
        );

        $settings_actions = [
            'gfcb_save_appearance',
            'gfcb_admin_save_coupon',
            'gfcb_admin_delete_coupon',
            'gfcb_admin_save_tax',
            'gfcb_admin_save_addon',
            'gfcb_admin_delete_addon',
            'gfcb_admin_save_official',
            'gfcb_admin_fetch_official',
        ];

        if (
            ! $settings_page
            && ! $config_page
            && ! in_array(
                $action,
                $settings_actions,
                true
            )
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/class-gfcb-admin-settings.php';
    }

    private static function load_logs(
        string $page,
        string $action
    ): void {
        if (
            $page !== 'gfcb-logs'
            && ! in_array(
                $action,
                [
                    'gfcb_save_log_settings',
                    'gfcb_retry_notification',
                    'gfcb_manage_pending_notification',
                    'gfcb_delete_notification',
                    'gfcb_bulk_delete_notifications',
                ],
                true
            )
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-logs.php';

        GFCB_Admin_Logs::init();
    }

    private static function load_config(
        string $page,
        string $action,
        string $tab
    ): void {
        $is_config_page = (
            $page === 'gfcb-config'
            && in_array(
                $tab,
                [
                    'contact',
                    'email',
                ],
                true
            )
        );

        $is_config_action = in_array(
            $action,
            [
                'gfcb_save_contact',
                'gfcb_save_email_template',
            ],
            true
        );

        if (
            ! $is_config_page
            && ! $is_config_action
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-config.php';

        GFCB_Admin_Config::init();
    }

    private static function load_notifications(
        string $page,
        string $action,
        string $tab
    ): void {

        $is_notify_page = (
            $page === 'gfcb-config'
            && in_array(
                $tab,
                [ 'notify', 'account' ],
                true
            )
        );

        $is_notify_action = in_array(
            $action,
            [
                'gfcb_save_notify',
                'gfcb_send_test',
            ],
            true
        );

        if (
            ! $is_notify_page
            && ! $is_notify_action
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-notifications.php';

        GFCB_Admin_Notifications::init();
    }
    
    private static function load_payment_settings(
        string $page,
        string $action,
        string $tab
    ): void {
        $is_payment_page = in_array(
            $page,
            [
                'gfcb-gateway',
                'gfcb-codes',
            ],
            true
        );

        $is_config_tab = (
            $page === 'gfcb-config'
            && in_array(
                $tab,
                [
                    '',
                    'gateway',
                    'codes',
                ],
                true
            )
        );

        $is_payment_action = in_array(
            $action,
            [
                'gfcb_save_gateway',
                'gfcb_save_codes',
            ],
            true
        );

        if (
            ! $is_payment_page
            && ! $is_config_tab
            && ! $is_payment_action
        ) {
            return;
        }

        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-payment-settings.php';

        GFCB_Admin_Payment_Settings::init();
    }

    private static function load_finance_navigation(
        string $page
    ): void {
        if (
            ! is_admin()
            || ! in_array(
                $page,
                [
                    'gfcb-wallet',
                    'gfcb-wallet-withdrawals',
                    'gfcb-credits',
                ],
                true
            )
        ) {
            return;
        }

        $path = GFCB_PATH
            . 'includes/admin/class-gfcb-admin-finance-nav.php';

        if ( ! is_readable( $path ) ) {
            return;
        }

        require_once $path;

        GFCB_Admin_Finance_Nav::init();
    }

    private static function request_key( $value ): string {
        if (
            ! is_scalar( $value )
            || is_bool( $value )
        ) {
            return '';
        }

        return sanitize_key(
            wp_unslash(
                (string) $value
            )
        );
    }

}