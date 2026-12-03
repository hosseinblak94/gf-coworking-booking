<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * درگاه زرین‌پال — REST/JSON API v4.
 * مستندات: https://docs.zarinpal.com/paymentGateway/
 * مبلغ ارسالی به ریال است.
 */
class GFCB_Gateway_Zarinpal implements GFCB_Gateway {

    const REQUEST_URL = 'https://api.zarinpal.com/pg/v4/payment/request.json';
    const VERIFY_URL  = 'https://api.zarinpal.com/pg/v4/payment/verify.json';
    const STARTPAY    = 'https://www.zarinpal.com/pg/StartPay/';

    public function id(): string { return 'zarinpal'; }
    public function title(): string { return 'زرین‌پال'; }

    private function merchant_id(): string {
        $opts = get_option( 'gfcb_gateway_settings', [] );
        return isset( $opts['zarinpal_merchant_id'] ) ? trim( (string) $opts['zarinpal_merchant_id'] ) : '';
    }

    /** ورودی همیشه تومان است؛ خروجی مورد استفاده در ارتباط با درگاه ریال است. */
    private function to_rial( float $amount ): int {
        return (int) round( $amount * 10 );
    }

    public function request( int $reservation_id, float $amount, array $args = [] ): array {
        $merchant = $this->merchant_id();

        if ( strlen( $merchant ) !== 36 ) {
            return [ 'ok' => false, 'error' => 'شناسه‌ی پذیرنده (merchant id) زرین‌پال تنظیم نشده یا نامعتبر است.' ];
        }

        $payload = [
            'merchant_id'  => $merchant,
            'amount'       => $this->to_rial( $amount ),
            'callback_url' => $args['callback_url'] ?? '',
            'description'  => $args['description'] ?? ( 'رزرو #' . $reservation_id ),
        ];

        // metadata اختیاری است؛ زرین‌پال مقدار خالی/نامعتبر را نمی‌پذیرد (خطای -9).
        $metadata = [];
        $mobile   = isset( $args['mobile'] ) ? trim( (string) $args['mobile'] ) : '';
        $email    = isset( $args['email'] ) ? trim( (string) $args['email'] ) : '';
        if ( $mobile !== '' && preg_match( '/^(0\d{10}|(\+?98)\d{10})$/', $mobile ) ) {
            $metadata['mobile'] = $mobile;
        }
        if ( $email !== '' && is_email( $email ) ) {
            $metadata['email'] = $email;
        }
        if ( ! empty( $metadata ) ) {
            $payload['metadata'] = $metadata;
        }

        $res = GFCB_Http::post_json( self::REQUEST_URL, $payload );
        if ( ! $res['ok'] ) {
            return [ 'ok' => false, 'error' => $res['error'] ];
        }

        $body = $res['body'];
        $data = $body['data'] ?? [];

        if ( isset( $data['code'] ) && (int) $data['code'] === 100 && ! empty( $data['authority'] ) ) {
            $authority = sanitize_text_field( $data['authority'] );
            return [
                'ok'           => true,
                'authority'    => $authority,
                'redirect_url' => self::STARTPAY . $authority,
            ];
        }

        $err  = $body['errors'] ?? [];
        $code = is_array( $err ) ? ( $err['code'] ?? ( $data['code'] ?? 0 ) ) : 0;
        $msg  = is_array( $err ) ? ( $err['message'] ?? '' ) : '';

        return [
            'ok'    => false,
            'error' => 'خطای زرین‌پال (کد ' . (int) $code . ')' . ( $msg ? ': ' . $msg : '' ),
        ];
    }

    public function verify( array $callback, float $amount ): array {
        $merchant  = $this->merchant_id();
        $authority = sanitize_text_field( $callback['Authority'] ?? ( $callback['authority'] ?? '' ) );
        $status    = sanitize_text_field( $callback['Status'] ?? ( $callback['status'] ?? '' ) );

        if ( $authority === '' ) {
            return [ 'ok' => false, 'error' => 'authority در بازگشت از درگاه یافت نشد.' ];
        }

        if ( strtoupper( $status ) !== 'OK' ) {
            return [ 'ok' => false, 'status' => 'cancelled', 'error' => 'پرداخت توسط کاربر لغو یا ناموفق بود.' ];
        }

        $payload = [
            'merchant_id' => $merchant,
            'amount'      => $this->to_rial( $amount ),
            'authority'   => $authority,
        ];

        $res = GFCB_Http::post_json( self::VERIFY_URL, $payload );
        if ( ! $res['ok'] ) {
            return [ 'ok' => false, 'error' => $res['error'] ];
        }

        $body = $res['body'];
        $data = $body['data'] ?? [];
        $code = isset( $data['code'] ) ? (int) $data['code'] : 0;

        if ( $code === 100 || $code === 101 ) {
            return [
                'ok'               => true,
                'ref_id'           => (string) ( $data['ref_id'] ?? '' ),
                'card_pan'         => sanitize_text_field( $data['card_pan'] ?? '' ),
                'fee'              => (float) ( $data['fee'] ?? 0 ),
                'status'           => 'verified',
                'already_verified' => ( $code === 101 ),
            ];
        }

        $err   = $body['errors'] ?? [];
        $ecode = is_array( $err ) ? ( $err['code'] ?? $code ) : $code;
        $emsg  = is_array( $err ) ? ( $err['message'] ?? '' ) : '';

        return [
            'ok'         => false,
            'status'     => 'failed',
            'error_code' => (string) $ecode,
            'error'      => 'تأیید ناموفق (کد ' . (int) $ecode . ')' . ( $emsg ? ': ' . $emsg : '' ),
        ];
    }
}