<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * بررسی سلامت بارگذاری اجزای اصلی Workflow.
 */
class GFCB_Health {

    public static function init(): void {
        add_action(
            'admin_notices',
            [
                __CLASS__,
                'admin_notice',
            ]
        );
    }

    /**
     * کلاس‌ها و متدهای ضروری.
     */
    public static function missing_components(): array {
        $required_classes = [
            'GFCB_Order_Status',
            'GFCB_Order_Workflow',
            'GFCB_Reservation_Events',
            'GFCB_Refunds',
            'GFCB_Notification_Queue',
            'GFCB_Approval',
            'GFCB_Consistency',
        ];

        $missing = [];

        foreach ( $required_classes as $class_name ) {
            if ( ! class_exists( $class_name ) ) {
                $missing[] = $class_name;
            }
        }

        $required_methods = [
            'GFCB_Order_Workflow' => [
                'payment_verified_auto',
                'payment_verified_manual',
                'mark_payment_failed',
                'restart_payment',
                'expire_by_cron',
                'mark_paid_by_admin',
                'confirm_paid_by_admin',
                'cancel_by_admin',
                'complete_refund_by_admin',
                'archive_by_admin',
                'restore_by_admin',
            ],

            'GFCB_Notification_Queue' => [
                'enqueue',
                'process',
            ],
        ];

        foreach (
            $required_methods
            as $class_name => $methods
        ) {
            if ( ! class_exists( $class_name ) ) {
                continue;
            }

            foreach ( $methods as $method_name ) {
                if (
                    ! method_exists(
                        $class_name,
                        $method_name
                    )
                ) {
                    $missing[] = $class_name
                        . '::'
                        . $method_name;
                }
            }
        }

        return array_values(
            array_unique(
                $missing
            )
        );
    }

    public static function is_healthy(): bool {
        return empty(
            self::missing_components()
        );
    }

    public static function admin_notice(): void {
        if (
            ! current_user_can( 'manage_options' )
        ) {
            return;
        }

        $missing = self::missing_components();

        if ( empty( $missing ) ) {
            return;
        }

        echo '<div class="notice notice-error">';
        echo '<p><strong>خطای سلامت افزونه رزرو فضای کار:</strong> اجزای ضروری Workflow کامل بارگذاری نشده‌اند.</p>';
        echo '<p><code>'
            . esc_html(
                implode(
                    ', ',
                    $missing
                )
            )
            . '</code></p>';
        echo '<p>تا رفع این خطا، عملیات مالی، تأیید، لغو و بازپرداخت ممکن است متوقف شوند.</p>';
        echo '</div>';
    }
}