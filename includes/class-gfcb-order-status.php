<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ثابت‌ها و برچسب وضعیت سفارش.
 *
 * هر سفارش فقط یک وضعیت دارد:
 *
 *   pending         منتظر پرداخت
 *   awaiting_review پرداخت‌شده و منتظر بررسی مدیر (فقط تقویم دستی)
 *   confirmed       تأیید نهایی
 *   rejected        ردشده توسط مدیر (موجودی آزاد و مبلغ به کیف پول برگشته)
 *   cancelled       لغوشده
 *   failed          پرداخت ناموفق؛ امکان پرداخت مجدد
 *   expired         مهلت پرداخت تمام شده
 */
class GFCB_Order_Status {

    const PENDING         = 'pending';
    const AWAITING_REVIEW = 'awaiting_review';
    const CONFIRMED       = 'confirmed';
    const REJECTED        = 'rejected';
    const CANCELLED       = 'cancelled';
    const FAILED          = 'failed';
    const EXPIRED         = 'expired';

    const MODE_AUTO   = 'auto';
    const MODE_MANUAL = 'manual';

    public static function labels(): array {
        return [
            self::PENDING         => 'در انتظار پرداخت',
            self::AWAITING_REVIEW => 'در انتظار تأیید مدیر',
            self::CONFIRMED       => 'تأییدشده',
            self::REJECTED        => 'ردشده',
            self::CANCELLED       => 'لغوشده',
            self::FAILED          => 'پرداخت ناموفق',
            self::EXPIRED         => 'مهلت پرداخت پایان یافته',
        ];
    }

    public static function label( string $status ): string {
        $labels = self::labels();

        return $labels[ $status ] ?? $status;
    }

    /**
     * رنگ نمایشی: success | warning | danger | neutral
     */
    public static function tone( string $status ): string {
        switch ( $status ) {
            case self::CONFIRMED:
                return 'success';

            case self::PENDING:
            case self::AWAITING_REVIEW:
                return 'warning';

            case self::REJECTED:
            case self::FAILED:
                return 'danger';
        }

        return 'neutral';
    }

    public static function is_valid( string $status ): bool {
        return isset( self::labels()[ $status ] );
    }

    /**
     * سفارشی که هنوز پرداخت نشده و پرداخت آن ممکن است.
     */
    public static function is_payable( string $status ): bool {
        return in_array(
            $status,
            [ self::PENDING, self::FAILED ],
            true
        );
    }

    /**
     * سفارش پرداخت‌شده‌ای که موجودی قطعی دارد.
     */
    public static function holds_inventory( string $status ): bool {
        return in_array(
            $status,
            [ self::AWAITING_REVIEW, self::CONFIRMED ],
            true
        );
    }

    public static function mode_labels(): array {
        return [
            self::MODE_AUTO   => 'تأیید خودکار',
            self::MODE_MANUAL => 'تأیید دستی توسط مدیر',
        ];
    }

    public static function sanitize_mode( string $mode ): string {
        return $mode === self::MODE_MANUAL
            ? self::MODE_MANUAL
            : self::MODE_AUTO;
    }
}