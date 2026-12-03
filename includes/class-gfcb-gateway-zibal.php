<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * درگاه زیبال — REST/JSON.
 * مستندات: https://docs.zibal.ir/IPG/API — مبلغ به ریال.
 */
class GFCB_Gateway_Zibal implements GFCB_Gateway {

    const REQUEST_URL = 'https://gateway.zibal.ir/v1/request';
    const VERIFY_URL  = 'https://gateway.zibal.ir/v1/verify';
    const STARTPAY    = 'https://gateway.zibal.ir/start/';

    public function id(): string { return 'zibal'; }
    public function title(): string { return 'زیبال'; }

    private function merchant(): string {
        $opts = get_option( 'gfcb_gateway_settings', [] );
        return isset( $opts['zibal_merchant'] ) ? trim( (string) $opts['zibal_merchant'] ) : '';
    }

    private function to_rial( float $amount ): int {
        return (int) round( $amount * 10 );
    }

    public function request( int $reservation_id, float $amount, array $args = [] ): array {
        $merchant = $this->merchant();
        if ( $merchant === '' ) {
            return [ 'ok' => false, 'error' => 'مرچنت زیبال تنظیم نشده است.' ];
        }

        $payload = [
            'merchant'    => $merchant,
            'amount'      => $this->to_rial( $amount ),
            'callbackUrl' => $args['callback_url'] ?? '',
            'description' => $args['description'] ?? ( 'رزرو #' . $reservation_id ),
            'orderId'     => (string) $reservation_id,
        ];

        $mobile = isset( $args['mobile'] ) ? trim( (string) $args['mobile'] ) : '';
        if ( $mobile !== '' ) {
            $payload['mobile'] = $mobile;
        }

        $res = GFCB_Http::post_json( self::REQUEST_URL, $payload );
        if ( ! $res['ok'] ) {
            return [ 'ok' => false, 'error' => $res['error'] ];
        }

        $body   = $res['body'];
        $result = isset( $body['result'] ) ? (int) $body['result'] : 0;

        if ( $result === 100 && ! empty( $body['trackId'] ) ) {
            $track = sanitize_text_field( (string) $body['trackId'] );
            return [
                'ok'           => true,
                'authority'    => $track,
                'redirect_url' => self::STARTPAY . $track,
            ];
        }

        $msg = isset( $body['message'] ) ? (string) $body['message'] : '';
        return [
            'ok'    => false,
            'error' => 'خطای زیبال (کد ' . $result . ')' . ( $msg ? ': ' . $msg : '' ),
        ];
    }

    public function verify( array $callback, float $amount ): array {
        $track   = sanitize_text_field( $callback['trackId'] ?? ( $callback['track_id'] ?? '' ) );
        $success = isset( $callback['success'] ) ? (string) $callback['success'] : '';

        if ( $track === '' ) {
            return [ 'ok' => false, 'error' => 'trackId در بازگشت از درگاه یافت نشد.' ];
        }

        if ( $success === '0' ) {
            return [ 'ok' => false, 'status' => 'cancelled', 'error' => 'پرداخت توسط کاربر لغو یا ناموفق بود.' ];
        }

        $payload = [
            'merchant' => $this->merchant(),
            'trackId'  => $track,
        ];

        $res = GFCB_Http::post_json( self::VERIFY_URL, $payload );
        if ( ! $res['ok'] ) {
            return [ 'ok' => false, 'error' => $res['error'] ];
        }

        $body   = $res['body'];
        $result = isset( $body['result'] ) ? (int) $body['result'] : 0;

        if ( $result === 100 || $result === 201 ) {
            return [
                'ok'               => true,
                'ref_id'           => (string) ( $body['refNumber'] ?? $track ),
                'card_pan'         => sanitize_text_field( (string) ( $body['cardNumber'] ?? '' ) ),
                'fee'              => 0,
                'status'           => 'verified',
                'already_verified' => ( $result === 201 ),
            ];
        }

        $msg = isset( $body['message'] ) ? (string) $body['message'] : '';
        return [
            'ok'         => false,
            'status'     => 'failed',
            'error_code' => (string) $result,
            'error'      => 'تأیید ناموفق زیبال (کد ' . $result . ')' . ( $msg ? ': ' . $msg : '' ),
        ];
    }
}