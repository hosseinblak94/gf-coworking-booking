<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * درگاه پارسیان (PEC) — SOAP.
 * مستندات: https://pec.shaparak.ir — مبلغ به ریال. اعتبارنامه: LoginAccount (پین ترمینال).
 * توجه: نیازمند افزونه‌ی php-soap.
 */
class GFCB_Gateway_Parsian implements GFCB_Gateway {

    const SALE_WSDL    = 'https://pec.shaparak.ir/NewIPGServices/Sale/SaleService.asmx?wsdl';
    const CONFIRM_WSDL = 'https://pec.shaparak.ir/NewIPGServices/Confirm/ConfirmService.asmx?wsdl';
    const STARTPAY     = 'https://pec.shaparak.ir/NewIPG/?Token=';

    public function id(): string { return 'parsian'; }
    public function title(): string { return 'پارسیان (PEC)'; }

    private function pin(): string {
        $o = get_option( 'gfcb_gateway_settings', [] );
        return trim( (string) ( $o['parsian_pin'] ?? '' ) );
    }

    private function to_rial( float $amount ): int {
        return (int) round( $amount * 10 );
    }

    private function soap( string $wsdl ) {
        if ( ! class_exists( 'SoapClient' ) ) {
            return null;
        }
        try {
            return new SoapClient( $wsdl, [
                'encoding'           => 'UTF-8',
                'trace'              => 1,
                'exceptions'         => true,
                'connection_timeout' => 30,
            ] );
        } catch ( \Throwable $e ) {
            return null;
        }
    }

    public function request( int $reservation_id, float $amount, array $args = [] ): array {
        $pin = $this->pin();
        if ( $pin === '' ) {
            return [ 'ok' => false, 'error' => 'پین ترمینال پارسیان تنظیم نشده است.' ];
        }

        $client = $this->soap( self::SALE_WSDL );
        if ( ! $client ) {
            return [ 'ok' => false, 'error' => 'اتصال SOAP به درگاه پارسیان ممکن نشد (افزونه‌ی soap فعال است؟).' ];
        }

        $params = [ 'requestData' => [
            'LoginAccount'   => $pin,
            'Amount'         => $this->to_rial( $amount ),
            'OrderId'        => $reservation_id,
            'CallBackUrl'    => $args['callback_url'] ?? '',
            'AdditionalData' => $args['description'] ?? ( 'رزرو #' . $reservation_id ),
        ] ];

        try {
            $result = $client->SalePaymentRequest( $params );
        } catch ( \Throwable $e ) {
            return [ 'ok' => false, 'error' => 'خطای ارتباط با پارسیان: ' . $e->getMessage() ];
        }

        $out    = $result->SalePaymentRequestResult ?? null;
        $status = $out && isset( $out->Status ) ? (int) $out->Status : -1;
        $token  = $out && isset( $out->Token ) ? (string) $out->Token : '';

        if ( $status === 0 && $token !== '' ) {
            $token = sanitize_text_field( $token );
            return [
                'ok'           => true,
                'authority'    => $token,
                'redirect_url' => self::STARTPAY . rawurlencode( $token ),
            ];
        }

        $msg = $out && isset( $out->Message ) ? (string) $out->Message : '';
        return [
            'ok'    => false,
            'error' => 'خطای پارسیان (وضعیت ' . $status . ')' . ( $msg ? ': ' . $msg : '' ),
        ];
    }

    public function verify( array $callback, float $amount ): array {
        $token  = sanitize_text_field( $callback['Token'] ?? ( $callback['token'] ?? '' ) );
        $status = isset( $callback['status'] ) ? (int) $callback['status']
                : ( isset( $callback['Status'] ) ? (int) $callback['Status'] : -1 );

        if ( $token === '' ) {
            return [ 'ok' => false, 'error' => 'Token در بازگشت از درگاه پارسیان یافت نشد.' ];
        }

        if ( $status !== 0 ) {
            return [ 'ok' => false, 'status' => 'cancelled', 'error' => 'پرداخت توسط کاربر لغو یا ناموفق بود.' ];
        }

        $client = $this->soap( self::CONFIRM_WSDL );
        if ( ! $client ) {
            return [ 'ok' => false, 'error' => 'اتصال SOAP به سرویس تأیید پارسیان ممکن نشد.' ];
        }

        $params = [ 'requestData' => [
            'LoginAccount' => $this->pin(),
            'Token'        => $token,
        ] ];

        try {
            $result = $client->ConfirmPayment( $params );
        } catch ( \Throwable $e ) {
            return [ 'ok' => false, 'error' => 'خطای تأیید پارسیان: ' . $e->getMessage() ];
        }

        $out     = $result->ConfirmPaymentResult ?? null;
        $vstatus = $out && isset( $out->Status ) ? (int) $out->Status : -1;

        if ( $vstatus === 0 ) {
            return [
                'ok'       => true,
                'ref_id'   => (string) ( $out->RRN ?? $token ),
                'card_pan' => sanitize_text_field( (string) ( $out->CardNumberMasked ?? '' ) ),
                'fee'      => 0,
                'status'   => 'verified',
            ];
        }

        return [
            'ok'         => false,
            'status'     => 'failed',
            'error_code' => (string) $vstatus,
            'error'      => 'تأیید ناموفق پارسیان (وضعیت ' . $vstatus . ').',
        ];
    }
}