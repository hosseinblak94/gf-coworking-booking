<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ناوبری مشترک صفحات مالی؛ بدون اجرای عملیات مالی.
 */
class GFCB_Admin_Finance_Nav {

    public static function init(): void {
        static $registered = false;

        if ( $registered ) {
            return;
        }

        $registered = true;

        add_action(
            'admin_notices',
            [ __CLASS__, 'render' ],
            5
        );


        add_filter(
            'admin_body_class',
            static function ( string $classes ): string {
                return $classes . ' gfcb-finance-screen';
            }
        );
    }

    private static function query_key(
        string $key
    ): string {
        $value = $_GET[ $key ] ?? '';

        return is_string( $value )
            ? sanitize_key(
                wp_unslash(
                    $value
                )
            )
            : '';
    }

    private static function current_section(): string {
        $page = self::query_key( 'page' );

        if ( $page === 'gfcb-wallet-withdrawals' ) {
            return 'withdrawals';
        }

        if ( $page === 'gfcb-wallet' ) {
            $tab = self::query_key( 'tab' );

            if (
                $tab === 'refund-policy'
                || (
                    $tab === 'finance-settings'
                    && absint(
                        self::query_key( 'refund_calendar_id' )
                    ) > 0
                )
            ) {
                return 'refund-policy';
            }

            if ( $tab === 'finance-settings' ) {
                return 'settings';
            }

            if (
                $tab === 'accounts'
                || (
                    $tab === ''
                    && absint(
                        self::query_key( 'user_id' )
                    ) > 0
                )
            ) {
                return 'accounts';
            }

            return 'withdrawals';
        }

        if ( $page === 'gfcb-credits' ) {
            $benefit = self::query_key( 'benefit' );

            if ( $benefit === 'coupons' ) {
                return 'coupons';
            }

            if ( $benefit === 'notifications' ) {
                return 'notifications';
            }

            return 'credits';
        }

        return '';
    }


    public static function render(): void {
        if (
            ! is_admin()
            || ! current_user_can( 'manage_options' )
        ) {
            return;
        }

        $current = self::current_section();

        if ( $current === '' ) {
            return;
        }

        $tabs = [
            'withdrawals' => [
                'label' => 'درخواست‌های برداشت',
                'args' => [
                    'page' => 'gfcb-wallet',
                    'tab' => 'withdrawals',
                ],
            ],
            'accounts' => [
                'label' => 'کیف پول کاربران',
                'args' => [
                    'page' => 'gfcb-wallet',
                    'tab' => 'accounts',
                ],
            ],
            'credits' => [
                'label' => 'اعتبارهای اختصاصی',
                'args' => [
                    'page' => 'gfcb-credits',
                    'benefit' => 'credits',
                ],
            ],
            'coupons' => [
                'label' => 'کدهای تخفیف و کوپن‌ها',
                'args' => [
                    'page' => 'gfcb-credits',
                    'benefit' => 'coupons',
                ],
            ],
            'notifications' => [
                'label' => 'اطلاع‌رسانی',
                'args' => [
                    'page' => 'gfcb-credits',
                    'benefit' => 'notifications',
                ],
            ],
            'refund-policy' => [
                'label' => 'سیاست لغو و بازپرداخت',
                'args' => [
                    'page' => 'gfcb-wallet',
                    'tab' => 'refund-policy',
                ],
            ],
            'settings' => [
                'label' => 'تنظیمات مالی',
                'args' => [
                    'page' => 'gfcb-wallet',
                    'tab' => 'finance-settings',
                ],
            ],
        ];

        $pending = GFCB_Wallet::withdrawal_count(
            [
                'status' => GFCB_Wallet::WITHDRAWAL_PENDING,
            ]
        );

        echo '<div class="wrap gfcb-admin-wrap" dir="rtl">';
        echo '<nav class="nav-tab-wrapper" aria-label="بخش‌های امور مالی">';

        foreach ( $tabs as $key => $tab ) {
            echo '<a class="nav-tab'
                . ( $current === $key ? ' nav-tab-active' : '' )
                . '" href="'
                . esc_url(
                    add_query_arg(
                        $tab['args'],
                        admin_url( 'admin.php' )
                    )
                )
                . '"'
                . ( $current === $key ? ' aria-current="page"' : '' )
                . '>'
                . esc_html( $tab['label'] );

            if (
                $key === 'withdrawals'
                && $pending > 0
            ) {
                echo ' <span class="awaiting-mod">'
                    . esc_html(
                        number_format_i18n( $pending )
                    )
                    . '</span>';
            }

            echo '</a>';
        }

        echo '</nav></div>';
    }
}