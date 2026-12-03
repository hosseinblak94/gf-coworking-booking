<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * درگاه پیامک کاوه‌نگار (نسل ۵.۷).
 * - send(): ارسال پیامک عادی از طریق sms/send.json
 * - send_pattern(): ارسال الگو (VerifyLookup) از طریق verify/lookup.json
 *   نگاشت: pattern_id = نام template کاوه‌نگار، pattern_text = توکن‌ها با ; جدا شده (حداکثر ۳ توکن).
 *
 * credentialها در gfcb_sms_settings:
 *   kavenegar_apikey  → API Key
 *   kavenegar_sender  → شماره خط ارسال (اختیاری برای send عادی)
 */
class GFCB_SMS_Kavenegar implements GFCB_SMS_Gateway {

    const BASE = 'https://api.kavenegar.com/v1/';

    public function id(): string { return 'kavenegar'; }

    public function title(): string { return 'کاوه‌نگار'; }

    private function settings(): array {
        $opts = get_option( 'gfcb_sms_settings', [] );
        return is_array( $opts ) ? $opts : [];
    }

    private function apikey(): string {
        return trim( (string) ( $this->settings()['kavenegar_apikey'] ?? '' ) );
    }

    public function send( string $to, string $message, array $args = [] ): array {
        $apikey = $this->apikey();
        $sender = trim( (string) ( $this->settings()['kavenegar_sender'] ?? '' ) );
        $to     = self::normalize_mobile( $to );

        if ( $apikey === '' ) {
            return self::err( 'کلید API کاوه‌نگار تنظیم نشده است.' );
        }
        if ( $to === '' ) {
            return self::err( 'شماره گیرنده پیامک معتبر نیست.' );
        }
        if ( trim( $message ) === '' ) {
            return self::err( 'متن پیامک خالی است.' );
        }

        $body = [ 'receptor' => $to, 'message' => $message ];
        if ( $sender !== '' ) { $body['sender'] = $sender; }

        return self::request( 'sms/send.json', $apikey, $body );
    }

    public function send_pattern(
        string $to,
        string $pattern_id,
        string $pattern_text,
        array $args = []
    ): array {
        $apikey = $this->apikey();
        $to = self::normalize_mobile( $to );

        $pattern_id = trim( $pattern_id );
        $pattern_text = trim( $pattern_text );

        if ( $apikey === '' ) {
            return self::err(
                'کلید API کاوه‌نگار تنظیم نشده است.'
            );
        }

        if ( $to === '' ) {
            return self::err(
                'شماره گیرنده پیامک معتبر نیست.'
            );
        }

        if ( $pattern_id === '' ) {
            return self::err(
                'نام الگوی کاوه‌نگار (template) وارد نشده است.'
            );
        }

        if ( $pattern_text === '' ) {
            return self::err(
                'توکن‌های الگوی کاوه‌نگار خالی است.'
            );
        }

        // این درایور فقط token، token2 و token3 را ارسال می‌کند.
        // رفتار موجود درایور: فاصله در مقدار با _ جایگزین می‌شود.
        $parts = explode(
            ';',
            $pattern_text
        );

        if ( count( $parts ) > 3 ) {
            return self::err(
                'درایور فعلی کاوه‌نگار حداکثر سه متغیر ارسال می‌کند؛ تنظیمات الگو را اصلاح کنید.'
            );
        }

        $tokens = array_map(
            function ( $t ) {
                return str_replace(
                    ' ',
                    '_',
                    trim( $t )
                );
            },
            $parts
        );

        $body = [
            'receptor' => $to,
            'template' => $pattern_id,
            'token' => $tokens[0] ?? '',
        ];

        if (
            isset( $tokens[1] )
            && $tokens[1] !== ''
        ) {
            $body['token2'] = $tokens[1];
        }

        if (
            isset( $tokens[2] )
            && $tokens[2] !== ''
        ) {
            $body['token3'] = $tokens[2];
        }

        return self::request(
            'verify/lookup.json',
            $apikey,
            $body
        );
    }

    /** درخواست POST به کاوه‌نگار و تفسیر پاسخ استاندارد. */
    private static function request( string $method, string $apikey, array $body ): array {
        $url = self::BASE . rawurlencode( $apikey ) . '/' . $method;

        $res = wp_remote_post( $url, [
            'timeout' => 30,
            'headers' => [ 'Content-Type' => 'application/x-www-form-urlencoded' ],
            'body'    => $body,
        ] );

        if ( is_wp_error( $res ) ) {
            return self::err( 'خطای ارتباط با کاوه‌نگار: ' . $res->get_error_message() );
        }

        $raw  = wp_remote_retrieve_body( $res );
        $data = json_decode( $raw, true );

        // پاسخ کاوه‌نگار: { return: { status, message }, entries: [ { messageid, status, ... } ] }
        $status  = isset( $data['return']['status'] ) ? (int) $data['return']['status'] : 0;
        $api_msg = (string) ( $data['return']['message'] ?? '' );

        if ( $status === 200 ) {
            $id = '';
            if ( ! empty( $data['entries'][0]['messageid'] ) ) {
                $id = (string) $data['entries'][0]['messageid'];
            }
            return [ 'ok' => true, 'id' => $id, 'error' => '', 'raw' => $data ?: $raw ];
        }

        $msg = $api_msg !== '' ? $api_msg : ( 'کد وضعیت کاوه‌نگار: ' . $status );
        return self::err( 'ارسال پیامک کاوه‌نگار ناموفق بود. ' . $msg, $data ?: $raw );
    }

    private static function err( string $msg, $raw = null ): array {
        return [ 'ok' => false, 'id' => '', 'error' => $msg, 'raw' => $raw ];
    }

    private static function normalize_mobile( string $raw ): string {
        $raw = trim( $raw );
        $fa = [ '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩' ];
        $en = [ '0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9' ];
        $raw = str_replace( $fa, $en, $raw );
        $raw = preg_replace( '/[^0-9+]/', '', $raw );
        if ( str_starts_with( $raw, '+98' ) ) {
            $raw = '0' . substr( $raw, 3 );
        } elseif ( str_starts_with( $raw, '98' ) && strlen( $raw ) === 12 ) {
            $raw = '0' . substr( $raw, 2 );
        }
        return preg_match( '/^09\d{9}$/', $raw ) ? $raw : '';
    }
}