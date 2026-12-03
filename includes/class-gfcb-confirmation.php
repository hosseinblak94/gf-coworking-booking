<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * متن‌ها و تنظیمات تأییدیه‌ی هر تقویم.
 *
 * این کلاس سبک است و هم در پنل و هم در صفحه‌ی نتیجه‌ی پرداخت
 * استفاده می‌شود؛ بنابراین مستقل از فایل سنگین ویرایش تقویم است.
 */
class GFCB_Confirmation {

    /** پیش‌فرض‌های تأییدیه‌ها. */
    public static function defaults(): array {
        $auto_success_text = "پرداخت شما با موفقیت انجام شد و رزرو شما تأیید شد.\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}\nمشاهده و پیگیری رزرو: {reservations_link}";

        return [
            'has_booking_number' => 1,
            'has_tracking_code'  => 1,

            'auto_success_text' => $auto_success_text,

            'manual_pending_text' => "پرداخت شده، در انتظار تأیید مدیر.\nتأیید نهایی سفارش هنوز انجام نشده و نتیجه بررسی اطلاع‌رسانی خواهد شد.\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}\nمشاهده و پیگیری سفارش: {reservations_link}",

            'failed_text' => "پرداخت سفارش تکمیل نشد.\n{payment_failure_summary}\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}\nمشاهده و پیگیری سفارش: {reservations_link}",

            'refund_text' => "رزرو نهایی نشد و نتیجه بازگشت وجه در کیف پول ثبت شد.\nمبلغ ثبت‌شده بازگشت نقدی: {refunded_amount} {currency}\nمبالغ رزروشده و مصرف‌نشده، در صورت وجود، جداگانه آزاد می‌شوند.\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}\nمشاهده سفارش: {reservations_link}",

            /*
             * کلید قدیمی برای سازگاری موقت کدها و تنظیمات قبلی.
             */
            'success_text' => $auto_success_text,
        ];
    }

    /**
     * تنظیمات نهایی تأییدیه یک تقویم با سازگاری عقب‌رو.
     */
    public static function settings(
        int $calendar_id
    ): array {
        $defaults = self::defaults();

        $extra = $calendar_id > 0
            ? GFCB_DB::get_extra_settings( $calendar_id )
            : [];

        $saved = is_array(
            $extra['confirmation'] ?? null
        )
            ? $extra['confirmation']
            : [];

        /*
         * migration نرم: متن success قدیمی به auto منتقل می‌شود،
         * مگر اینکه auto_success_text قبلاً ذخیره شده باشد.
         */
        if (
            empty( $saved['auto_success_text'] )
            && ! empty( $saved['success_text'] )
        ) {
            $saved['auto_success_text'] = $saved['success_text'];
        }

        $settings = array_merge(
            $defaults,
            $saved
        );

        $settings['failed_text'] = str_replace(
            [
                "پرداخت این سفارش تکمیل نشد یا مهلت پرداخت پایان یافت و سفارش لغو شد.\nبرای رزرو مجدد، سفارش تازه‌ای ثبت کنید.",
                'این سفارش لغو شده است؛ برای رزرو جدید اقدام کنید.',
                'در صورت تمایل می‌توانید دوباره برای پرداخت اقدام کنید.',
                'در صورت تمایل می‌توانید دوباره تلاش کنید.',
            ],
            '{payment_failure_summary}',
            (string) $settings['failed_text']
        );

        $settings['failed_text'] = str_replace(
            'در صورت کسر وجه، مبلغ طبق ضوابط درگاه بازمی‌گردد.',
            '',
            (string) $settings['failed_text']
        );

        if (
            strpos(
                (string) $settings['failed_text'],
                '{payment_failure_summary}'
            ) === false
        ) {
            $settings['failed_text'] =
                "{payment_failure_summary}\n\n"
                . trim( (string) $settings['failed_text'] );
        }

        $settings['refund_text'] = str_replace(
            [
                'پرداخت شما موفق بود، اما ظرفیت انتخابی در دسترس نبود و ثبت نهایی سفارش انجام نشد.',
                'مبلغ کامل پرداختی به کیف پول شما بازگشت.',
            ],
            [
                'رزرو نهایی نشد و نتیجه بازگشت وجه ثبت شد.',
                'مبلغ ثبت‌شده بازگشت نقدی: {refunded_amount} {currency}',
            ],
            (string) $settings['refund_text']
        );

        /*
         * کلید قدیمی همیشه با متن auto همگام می‌ماند.
         */
        $settings['success_text'] = (string) (
            $settings['auto_success_text']
            ?? $defaults['auto_success_text']
        );

        return $settings;
    }
}