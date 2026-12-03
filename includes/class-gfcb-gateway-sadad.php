<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * درگاه سداد (بانک ملی) — REST/JSON با امضای 3DES.
 * مستندات: https://sadad.shaparak.ir (VPG API v0) — مبلغ به ریال.
 */
class GFCB_Gateway_Sadad implements GFCB_Gateway {

    const REQUEST_URL = 'https://sadad.shaparak.ir/VPG/api/v0/Request/PaymentRequest';
    const VERIFY_URL  = 'https://sadad.shaparak.ir/VPG/api/v0/Advice/Verify';
    const PURCHASE    = 'https://sadad.shaparak.ir/VPG/Purchase';

    public function id(): string { return 'sadad'; }
    public function title(): string { return 'سداد (بانک ملی)'; }

    private function opts(): array {
        $o = get_option( 'gfcb_gateway_settings', [] );
        return [
            'merchant' => trim( (string) ( $o['sadad_merchant_id'] ?? '' ) ),
            'terminal' => trim( (string) ( $o['sadad_terminal_id'] ?? '' ) ),
            'key'      => trim( (string) ( $o['sadad_key'] ?? '' ) ),
        ];
    }

    private function to_rial( float $amount ): int {
        return (int) round( $amount * 10 );
    }

    /** امضای داده با 3DES/ECB و کلید Base64 (روش رسمی سداد). */
    private function sign( string $data, string $key_b64 ): string {
        $key = base64_decode( $key_b64 );
        $cipher = openssl_encrypt( $data, 'DES-EDE3', $key, OPENSSL_RAW_DATA );
        return base64_encode( $cipher );
    }

    public function request( int $reservation_id, float $amount, array $args = [] ): array {
        $c = $this->opts();
        if ( $c['merchant'] === '' || $c['terminal'] === '' || $c['key'] === '' ) {
            return [ 'ok' => false, 'error' => 'اطلاعات درگاه سداد (مرچنت/ترمینال/کلید) کامل نیست.' ];
        }

        $rial     = $this->to_rial( $amount );
        $order_id = $reservation_id;
        $sign     = $this->sign( $c['terminal'] . ';' . $order_id . ';' . $rial, $c['key'] );

        $payload = [
            'MerchantId'    => $c['merchant'],
            'TerminalId'    => $c['terminal'],
            'Amount'        => $rial,
            'OrderId'       => $order_id,
            'LocalDateTime' => date( 'm/d/Y g:i:s a' ),
            'ReturnUrl'     => $args['callback_url'] ?? '',
            'SignData'      => $sign,
        ];

        $res = GFCB_Http::post_json( self::REQUEST_URL, $payload );
        if ( ! $res['ok'] ) {
            return [ 'ok' => false, 'error' => $res['error'] ];
        }

        $body = $res['body'];
        $code = isset( $body['ResCode'] ) ? (int) $body['ResCode'] : -1;

        if ( $code === 0 && ! empty( $body['Token'] ) ) {
            $token = sanitize_text_field( (string) $body['Token'] );
            return [
                'ok'           => true,
                'authority'    => $token,
                'redirect_url' => self::PURCHASE . '?Token=' . rawurlencode( $token ),
            ];
        }

        $desc = isset( $body['Description'] ) ? (string) $body['Description'] : '';
        return [
            'ok'    => false,
            'error' => 'خطای سداد (کد ' . $code . ')' . ( $desc ? ': ' . $desc : '' ),
        ];
    }

    public function verify( array $callback, float $amount ): array {
        $token    = sanitize_text_field( $callback['token'] ?? ( $callback['Token'] ?? '' ) );
        $res_code = isset( $callback['ResCode'] ) ? (int) $callback['ResCode']
                  : ( isset( $callback['rescode'] ) ? (int) $callback['rescode'] : -1 );

        if ( $token === '' ) {
            return [ 'ok' => false, 'error' => 'Token در بازگشت از درگاه سداد یافت نشد.' ];
        }

        if ( $res_code !== 0 ) {
            return [ 'ok' => false, 'status' => 'cancelled', 'error' => 'پرداخت توسط کاربر لغو یا ناموفق بود.' ];
        }

        $c    = $this->opts();
        $sign = $this->sign( $token, $c['key'] );

        $res = GFCB_Http::post_json( self::VERIFY_URL, [ 'Token' => $token, 'SignData' => $sign ] );
        if ( ! $res['ok'] ) {
            return [ 'ok' => false, 'error' => $res['error'] ];
        }

        $body  = $res['body'];
        $vcode = isset( $body['ResCode'] ) ? (int) $body['ResCode'] : -1;

        if ( $vcode === 0 ) {
            return [
                'ok'       => true,
                'ref_id'   => (string) ( $body['RetrivalRefNo'] ?? ( $body['SystemTraceNo'] ?? $token ) ),
                'card_pan' => sanitize_text_field( (string) ( $body['CardHolderInfo'] ?? '' ) ),
                'fee'      => 0,
                'status'   => 'verified',
            ];
        }

        $desc = isset( $body['Description'] ) ? (string) $body['Description'] : '';
        return [
            'ok'         => false,
            'status'     => 'failed',
            'error_code' => (string) $vcode,
            'error'      => 'تأیید ناموفق سداد (کد ' . $vcode . ')' . ( $desc ? ': ' . $desc : '' ),
        ];
    }
}