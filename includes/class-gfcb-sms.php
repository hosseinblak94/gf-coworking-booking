<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * تنظیمات پیامک، کارخانه درگاه و ارسال مشترک کد تأیید.
 *
 * ارسال اعلان‌های صف‌شده در GFCB_Notification_Queue انجام می‌شود.
 * کدهای تأیید از send_otp و الگوی مشترک OTP ارسال می‌شوند.
 */
class GFCB_SMS {

    public static function settings(): array {
        $defaults = [
            'enabled'           => 0,
            'active_gateway'    => 'melipayamak',

            'send_customer'     => 1,
            'send_admin'        => 1,
            'admin_mobile'      => '',

            /*
             * حالت ارسال:
             * text    = پیامک عادی
             * pattern = پیامک الگو/پترن
             */
            'customer_mode'     => 'text',
            'admin_mode'        => 'text',
            'refund_mode'       => 'text',

            'customer_template' => "رزرو شما تایید شد.\nشماره رزرو: {reservation_id}\nمبلغ: {amount} {currency}\nکد پیگیری: {ref_id}",
            'admin_template'    => "رزرو جدید ثبت شد.\nشماره: {reservation_id}\nمشتری: {name}\nموبایل: {mobile}\nمبلغ: {amount} {currency}",
            'refund_template'   => "رزرو #{reservation_id} نیازمند بازپرداخت است.\nمشتری: {name}\nموبایل: {mobile}\nمبلغ: {amount} {currency}",

            /*
             * برای ملی‌پیامک، pattern_id همان bodyId است.
             * pattern_vars متغیرهای الگو است، مثلاً:
             * {reservation_id};{amount};{ref_id}
             */
            'customer_pattern_id'   => '',
            'customer_pattern_vars' => '{reservation_id};{amount};{ref_id}',

            'admin_pattern_id'      => '',
            'admin_pattern_vars'    => '{reservation_id};{name};{mobile};{amount}',

            'refund_pattern_id'     => '',
            'refund_pattern_vars'   => '{reservation_id};{name};{mobile};{amount}',

            'send_reminder'         => 0,
            'reminder_mode'         => 'text',
            'reminder_template'     => "یادآوری رزرو\nشماره رزرو: {reservation_id}\nتقویم: {calendar}\nمنتظر حضور شما هستیم.",
            'reminder_pattern_id'   => '',
            'reminder_pattern_vars' => '{reservation_id};{calendar}',

            'melipayamak_username' => '',
            'melipayamak_password' => '',
            'melipayamak_from'     => '',

            // الگوی مشترک کد تأیید تلفن (OTP)
            'otp_pattern_id'   => '',
            'otp_pattern_vars' => '{code}',
        ];

        $saved = get_option( 'gfcb_sms_settings', [] );

        return is_array( $saved ) ? array_merge( $defaults, $saved ) : $defaults;
    }

    public static function send_otp(
        string $mobile,
        string $code
    ): array {
        $mobile = GFCB_User_Identity::normalize_mobile( $mobile );
        $code = GFCB_User_Identity::normalize_digits( $code );

        if (
            $mobile === ''
            || ! preg_match( '/^[0-9]{5,6}$/D', $code )
        ) {
            return [
                'ok' => false,
                'error_code' => 'otp_input_invalid',
                'error' => 'شماره همراه یا کد تأیید معتبر نیست.',
            ];
        }

        $settings = self::settings();

        $pattern_id = trim(
            (string) ( $settings['otp_pattern_id'] ?? '' )
        );

        $pattern_template = trim(
            (string) ( $settings['otp_pattern_vars'] ?? '{code}' )
        );

        if (
            $pattern_id === ''
            || strpos( $pattern_template, '{code}' ) === false
        ) {
            return [
                'ok' => false,
                'error_code' => 'otp_pattern_missing',
                'error' => 'شناسه یا متغیرهای الگوی کد تأیید تنظیم نشده است.',
            ];
        }

        $gateway_id = (string) (
            $settings['active_gateway'] ?? 'melipayamak'
        );

        if (
            ! in_array(
                $gateway_id,
                [ 'melipayamak', 'kavenegar' ],
                true
            )
        ) {
            return [
                'ok' => false,
                'error_code' => 'otp_gateway_invalid',
                'error' => 'سرویس پیامک انتخاب‌شده معتبر نیست.',
            ];
        }

        try {
            $gateway = self::gateway( $gateway_id );

            if ( ! $gateway ) {
                return [
                    'ok' => false,
                    'error_code' => 'otp_gateway_unavailable',
                    'error' => 'سرویس پیامک در دسترس نیست.',
                ];
            }

            $result = $gateway->send_pattern(
                $mobile,
                $pattern_id,
                str_replace( '{code}', $code, $pattern_template )
            );
        } catch ( Throwable $error ) {
            return [
                'ok' => false,
                'error_code' => 'otp_gateway_exception',
                'error' => 'ارتباط با سرویس پیامک انجام نشد.',
            ];
        }

        if ( ! is_array( $result ) || empty( $result['ok'] ) ) {
            return [
                'ok' => false,
                'error_code' => 'otp_send_failed',
                'error' => 'ارسال کد تأیید از سرویس پیامک انجام نشد.',
            ];
        }

        return [
            'ok' => true,
            'id' => sanitize_text_field(
                (string) ( $result['id'] ?? '' )
            ),
        ];
    }

    public static function gateway( string $id = '' ): ?GFCB_SMS_Gateway {
        $s  = self::settings();
        $id = $id ?: ( $s['active_gateway'] ?? 'melipayamak' );

        switch ( $id ) {
            case 'kavenegar':
                return new GFCB_SMS_Kavenegar();
            case 'melipayamak':
            default:
                return new GFCB_SMS_Melipayamak();
        }
    }
}