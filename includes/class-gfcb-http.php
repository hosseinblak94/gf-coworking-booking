<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * ابزار مشترک ارتباط HTTP برای درگاه‌های پرداخت.
 */
class GFCB_Http {

    /** ارسال POST با بدنه‌ی JSON و دریافت پاسخ JSON. */
    public static function post_json( string $url, array $payload, array $headers = [] ): array {
        $headers = array_merge( [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
        ], $headers );

        $response = wp_remote_post( $url, [
            'timeout' => 30,
            'headers' => $headers,
            'body'    => wp_json_encode( $payload ),
        ] );

        if ( is_wp_error( $response ) ) {
            return [ 'ok' => false, 'error' => 'خطای ارتباط با درگاه: ' . $response->get_error_message() ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $body = json_decode( $raw, true );

        if ( ! is_array( $body ) ) {
            return [ 'ok' => false, 'error' => 'پاسخ نامعتبر از درگاه (HTTP ' . (int) $code . ').' ];
        }

        return [ 'ok' => true, 'body' => $body, 'http_code' => (int) $code ];
    }
}