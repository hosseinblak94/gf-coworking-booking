<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_SMS_Melipayamak implements GFCB_SMS_Gateway {

    const SEND_URL    = 'https://rest.payamak-panel.com/api/SendSMS/SendSMS';
    const PATTERN_URL = 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber';

    public function id(): string {
        return 'melipayamak';
    }

    public function title(): string {
        return 'ملی‌پیامک';
    }

    private function settings(): array {
        $opts = get_option( 'gfcb_sms_settings', [] );
        return is_array( $opts ) ? $opts : [];
    }

    /** ترجمه‌ی کدهای خطای ملی‌پیامک به پیام فارسی. */
    private static function error_message( string $code, string $raw ): string {
        $map = [
            '0'  => 'نام کاربری یا رمز عبور اشتباه است.',
            '2'  => 'اعتبار کافی نیست.',
            '3'  => 'محدودیت در ارسال روزانه.',
            '4'  => 'محدودیت در حجم ارسال.',
            '5'  => 'شماره فرستنده معتبر نیست.',
            '6'  => 'سامانه در حال به‌روزرسانی است.',
            '7'  => 'متن پیامک حاوی کلمه فیلترشده است.',
            '9'  => 'ارسال از خطوط عمومی از طریق وب‌سرویس امکان‌پذیر نیست.',
            '10' => 'کاربر موردنظر فعال نیست.',
            '11' => 'ارسال نشد (خط ارسال یا شماره گیرنده را بررسی کنید).',
            '12' => 'مدارک کاربر کامل نیست.',
            '14' => 'متن حاوی لینک است (نیازمند تأیید).',
            '35' => 'شماره فرستنده (خط ارسال) معتبر نیست.',
            '-5' => 'داده‌های الگو نامعتبر است؛ معمولاً تعداد متغیرهای ارسالی با تعداد متغیرهای تعریف‌شده در الگو ({0},{1},…) برابر نیست. تعداد و ترتیب متغیرها را با الگوی پنل ملی‌پیامک تطبیق دهید.',
            '-6' => 'خطای داخلی سرویس ملی‌پیامک.',
            '-7' => 'متن الگو با متغیرهای ارسالی هم‌خوانی ندارد.',
            '-10'=> 'کاربر مسدود است یا الگو تأیید نشده است.',
        ];
        return $map[ $code ] ?? ( 'کد پاسخ: ' . ( $code !== '' ? $code : mb_substr( $raw, 0, 120 ) ) );
    }

    public function send( string $to, string $message, array $args = [] ): array {
        $s = $this->settings();

        $username = trim( (string) ( $s['melipayamak_username'] ?? '' ) );
        $password = trim( (string) ( $s['melipayamak_password'] ?? '' ) );
        $from     = trim( (string) ( $s['melipayamak_from'] ?? '' ) );

        $to = self::normalize_mobile( $to );

        if ( $username === '' || $password === '' || $from === '' ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'تنظیمات ملی‌پیامک کامل نیست (نام‌کاربری/رمز/خط ارسال).', 'raw' => null ];
        }
        if ( $to === '' ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'شماره گیرنده پیامک معتبر نیست.', 'raw' => null ];
        }

        $payload = [
            'username' => $username,
            'password' => $password,
            'to'       => $to,
            'from'     => $from,
            'text'     => $message,
            'isFlash'  => false,
        ];

        $res = wp_remote_post( self::SEND_URL, [
            'timeout' => 30,
            'headers' => [ 'Content-Type' => 'application/json', 'Accept' => 'application/json' ],
            'body'    => wp_json_encode( $payload ),
        ] );

        return self::interpret( $res, 'ارسال پیامک' );
    }

    public function send_pattern( string $to, string $pattern_id, string $pattern_text, array $args = [] ): array {
        $s = $this->settings();

        $username = trim( (string) ( $s['melipayamak_username'] ?? '' ) );
        $password = trim( (string) ( $s['melipayamak_password'] ?? '' ) );
        $to       = self::normalize_mobile( $to );

        $pattern_id   = trim( $pattern_id );
        $pattern_text = trim( $pattern_text );

        if ( $username === '' || $password === '' ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'نام کاربری یا رمز عبور ملی‌پیامک تنظیم نشده است.', 'raw' => null ];
        }
        if ( $to === '' ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'شماره گیرنده پیامک معتبر نیست.', 'raw' => null ];
        }
        if ( $pattern_id === '' ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'شناسه الگو/پترن ملی‌پیامک وارد نشده است.', 'raw' => null ];
        }
        if ( $pattern_text === '' ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'متغیرهای الگو/پترن خالی است.', 'raw' => null ];
        }

        // endpoint شماره‌ی خدماتی ملی‌پیامک (BaseServiceNumber) مقدار text را به‌صورت
        // یک رشته‌ی واحد می‌خواهد که متغیرها با ; از هم جدا شده‌اند (نه آرایه‌ی JSON).
        // ترتیب موقعیتی متغیرها ({0},{1},...) باید حفظ شود؛ متغیرهای خالی با - جایگزین
        // می‌شوند تا جای {0},{1} به‌هم نریزد و تعداد متغیرها با الگو بخواند.
        $parts = array_map( function ( $v ) {
            $v = trim( $v );
            // ; داخل مقدار متغیر، جداکننده‌ی ملی‌پیامک را خراب می‌کند؛ پاک‌سازی می‌شود.
            $v = str_replace( ';', '،', $v );
            return $v === '' ? '-' : $v;
        }, explode( ';', $pattern_text ) );

        if ( empty( $parts ) ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'متغیرهای الگو/پترن خالی است.', 'raw' => null ];
        }

        // ملی‌پیامک: text یک رشته با جداکننده‌ی ; است.
        $text = implode( ';', $parts );

        $payload = [
            'username' => $username,
            'password' => $password,
            'text'     => $text,
            'to'       => $to,
            'bodyId'   => (int) $pattern_id,
        ];

        $res = wp_remote_post( self::PATTERN_URL, [
            'timeout' => 30,
            'headers' => [ 'Content-Type' => 'application/json', 'Accept' => 'application/json' ],
            'body'    => wp_json_encode( $payload ),
        ] );

        return self::interpret( $res, 'ارسال پیامک الگو' );
    }

    /** تفسیر یکپارچه‌ی پاسخ ملی‌پیامک (RetStatus/Value یا recId عددی). */
    private static function interpret( $res, string $label ): array {
        if ( is_wp_error( $res ) ) {
            return [ 'ok' => false, 'id' => '', 'error' => 'خطای ارتباط با ملی‌پیامک: ' . $res->get_error_message(), 'raw' => null ];
        }

        $http = wp_remote_retrieve_response_code( $res );
        $raw  = wp_remote_retrieve_body( $res );
        $body = json_decode( $raw, true );

        if ( $http >= 200 && $http < 300 ) {
            $ret_status = is_array( $body ) ? (int) ( $body['RetStatus'] ?? -1 ) : -1;
            $value      = is_array( $body ) ? (string) ( $body['Value'] ?? '' ) : trim( (string) $raw, "\" \n\r\t" );

            // موفقیت واقعی: recId عددیِ بزرگ (بزرگ‌تر از محدوده‌ی کدهای خطا).
            if ( ( $ret_status === 1 || $ret_status === -1 ) && is_numeric( $value ) && (float) $value > 100 ) {
                return [ 'ok' => true, 'id' => $value, 'error' => '', 'raw' => is_array( $body ) ? $body : $raw ];
            }

            return [
                'ok'    => false,
                'id'    => '',
                'error' => $label . ' ناموفق بود: ' . self::error_message( $value, (string) $raw ),
                'raw'   => is_array( $body ) ? $body : $raw,
            ];
        }

        return [
            'ok'    => false,
            'id'    => '',
            'error' => $label . ' ناموفق بود (HTTP ' . (int) $http . '): ' . mb_substr( (string) $raw, 0, 160 ),
            'raw'   => is_array( $body ) ? $body : $raw,
        ];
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