<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * GFCB_OTP — تأیید شماره تلفن با کد یک‌بارمصرف (فاز ۵).
 *
 * دو endpoint:
 *   - gfcb_otp_send   : تولید و ارسال کد به شماره‌ی کاربر از طریق سرویس پیامک فعال.
 *   - gfcb_otp_verify : بررسی کد و صدور توکن تأیید.
 *
 * کد و token تأیید بر اساس شماره موبایل در transient ذخیره می‌شوند.
 * IP فقط برای محدودیت نرخ درخواست‌ها استفاده می‌شود.
 */
class GFCB_OTP {

    const CODE_TTL    = 120;   // انقضای کد: ۲ دقیقه
    const TOKEN_TTL   = 1800;  // انقضای توکن تأیید: ۳۰ دقیقه
    const MAX_ATTEMPT = 5;     // حداکثر تلاش تأیید برای هر کد

    public static function init(): void {
        add_action( 'wp_ajax_gfcb_otp_send',   [ __CLASS__, 'ajax_send' ] );
        add_action( 'wp_ajax_nopriv_gfcb_otp_send', [ __CLASS__, 'ajax_send' ] );
        add_action( 'wp_ajax_gfcb_otp_verify', [ __CLASS__, 'ajax_verify' ] );
        add_action( 'wp_ajax_nopriv_gfcb_otp_verify', [ __CLASS__, 'ajax_verify' ] );
    }

    /** نرمال‌سازی شماره‌ی موبایل ایران به فرمت 09xxxxxxxxx. */
    private static function normalize_mobile( string $raw ): string {
        return GFCB_User_Identity::normalize_mobile( $raw );
    }

    private static function rate_ok(
        string $bucket,
        string $identifier,
        int $max,
        int $window
    ): bool {
        $identifier = trim( $identifier );

        if ( $identifier === '' ) {
            return false;
        }

        $key = 'gfcb_otprl_'
            . sanitize_key( $bucket )
            . '_'
            . md5( $identifier );

        $attempts = (int) get_transient( $key );

        if ( $attempts >= $max ) {
            return false;
        }

        set_transient(
            $key,
            $attempts + 1,
            $window
        );

        return true;
    }

    private static function code_key( string $mobile ): string {
        return 'gfcb_otp_code_'
            . hash(
                'sha256',
                $mobile
            );
    }

    private static function token_key( string $mobile ): string {
        return 'gfcb_otp_token_'
            . hash(
                'sha256',
                $mobile
            );
    }

    /** ارسال کد. */
    public static function ajax_send(): void {
        check_ajax_referer( 'gfcb_front', 'nonce' );

        $mobile = self::normalize_mobile(
            (string) ( $_POST['mobile'] ?? '' )
        );

        if ( $mobile === '' ) {
            wp_send_json_error(
                [
                    'message' => 'شماره‌ی موبایل معتبر نیست.',
                ],
                400
            );
        }

        $ip = isset( $_SERVER['REMOTE_ADDR'] )
            ? sanitize_text_field(
                wp_unslash( $_SERVER['REMOTE_ADDR'] )
            )
            : 'unknown';

        $ip_rate_ok = self::rate_ok(
            'send_ip',
            $ip,
            6,
            300
        );

        $mobile_rate_ok = self::rate_ok(
            'send_mobile',
            $mobile,
            3,
            300
        );

        if (
            ! $ip_rate_ok
            || ! $mobile_rate_ok
        ) {
            wp_send_json_error(
                [
                    'message' => 'تعداد درخواست‌های ارسال کد زیاد است. کمی بعد دوباره تلاش کنید.',
                ],
                429
            );
        }

        $code = (string) wp_rand( 10000, 99999 );

        set_transient(
            self::code_key( $mobile ),
            [
                'code' => $code,
                'attempts' => 0,
            ],
            self::CODE_TTL
        );

        $res = GFCB_SMS::send_otp(
            $mobile,
            $code
        );

        if ( empty( $res['ok'] ) ) {
            delete_transient(
                self::code_key( $mobile )
            );

            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::warning(
                    'sms',
                    'ارسال کد تأیید پیامکی ناموفق بود.',
                    [
                        'mobile' => $mobile,
                        'error'  => sanitize_text_field(
                            (string) ( $res['error'] ?? '' )
                        ),
                    ]
                );
            }

            wp_send_json_error(
                [
                    'message' => 'ارسال کد ناموفق بود. لطفاً دوباره تلاش کنید.',
                ],
                502
            );
        }

        wp_send_json_success( [ 'message' => 'کد تأیید ارسال شد.', 'ttl' => self::CODE_TTL ] );
    }

    /** تأیید کد و صدور توکن. */
    public static function ajax_verify(): void {
        check_ajax_referer(
            'gfcb_front',
            'nonce'
        );

        $mobile = self::normalize_mobile(
            (string) ( $_POST['mobile'] ?? '' )
        );

        $input = preg_replace(
            '/[^0-9]/',
            '',
            (string) ( $_POST['code'] ?? '' )
        );

        if (
            $mobile === ''
            || strlen( $input ) !== 5
        ) {
            wp_send_json_error(
                [
                    'message' => 'شماره یا کد نامعتبر است.',
                ],
                400
            );
        }

        $ip = isset( $_SERVER['REMOTE_ADDR'] )
            ? sanitize_text_field(
                wp_unslash( $_SERVER['REMOTE_ADDR'] )
            )
            : 'unknown';

        if (
            ! self::rate_ok(
                'verify_ip',
                $ip,
                30,
                300
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'تعداد تلاش‌ها زیاد است. کمی بعد دوباره تلاش کنید.',
                ],
                429
            );
        }

        $code_key = self::code_key(
            $mobile
        );

        $stored = get_transient(
            $code_key
        );

        if (
            ! is_array( $stored )
            || empty( $stored['code'] )
        ) {
            wp_send_json_error(
                [
                    'message' => 'کد منقضی شده است. دوباره درخواست کد بدهید.',
                ],
                410
            );
        }

        $attempts = (int) (
            $stored['attempts'] ?? 0
        );

        if ( $attempts >= self::MAX_ATTEMPT ) {
            delete_transient(
                $code_key
            );

            wp_send_json_error(
                [
                    'message' => 'تعداد تلاش‌های نادرست زیاد است. دوباره درخواست کد بدهید.',
                ],
                429
            );
        }

        if (
            ! hash_equals(
                (string) $stored['code'],
                $input
            )
        ) {
            $stored['attempts'] = $attempts + 1;

            set_transient(
                $code_key,
                $stored,
                self::CODE_TTL
            );

            wp_send_json_error(
                [
                    'message' => 'کد واردشده نادرست است.',
                ],
                400
            );
        }

        // موفق: کد را باطل و توکن تأیید صادر کن.
        delete_transient(
            $code_key
        );

        $token = wp_generate_password(
            32,
            false,
            false
        );

        set_transient(
            self::token_key( $mobile ),
            $token,
            self::TOKEN_TTL
        );

        wp_send_json_success(
            [
                'message' => 'شماره با موفقیت تأیید شد.',
                'token'   => $token,
            ]
        );
    }

    /**
     * بررسی سمت سرور: آیا این شماره با این توکن واقعاً تأیید شده است؟
     * در مرحله‌ی ثبت نهایی (submit) استفاده می‌شود.
     */
    public static function is_verified(
        string $mobile,
        string $token
    ): bool {
        $mobile = self::normalize_mobile(
            $mobile
        );

        $token = preg_replace(
            '/[^a-zA-Z0-9]/',
            '',
            $token
        );

        if (
            $mobile === ''
            || $token === ''
        ) {
            return false;
        }

        $stored = get_transient(
            self::token_key( $mobile )
        );

        return is_string( $stored )
            && $stored !== ''
            && hash_equals(
                $stored,
                $token
            );
    }

    /**
     * مصرف token پس از ثبت موفق سفارش.
     */
    public static function consume(
        string $mobile,
        string $token
    ): bool {
        if (
            ! self::is_verified(
                $mobile,
                $token
            )
        ) {
            return false;
        }

        $mobile = self::normalize_mobile(
            $mobile
        );

        delete_transient(
            self::token_key( $mobile )
        );

        return true;
    }

}