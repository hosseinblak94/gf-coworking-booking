<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

interface GFCB_SMS_Gateway {

    public function id(): string;

    public function title(): string;

    /**
     * ارسال پیامک عادی.
     *
     * خروجی استاندارد:
     * [
     *   'ok' => bool,
     *   'id' => string,
     *   'error' => string,
     *   'raw' => mixed,
     * ]
     */
    public function send( string $to, string $message, array $args = [] ): array;

    /**
     * ارسال پیامک بر اساس الگو/پترن.
     *
     * $pattern_id در ملی‌پیامک همان bodyId است.
     * $pattern_text مقدار متغیرهاست، معمولاً با ; جدا می‌شود.
     *
     * مثال:
     *   pattern_id: 12345
     *   pattern_text: "124;850000;ABC123"
     */
    public function send_pattern( string $to, string $pattern_id, string $pattern_text, array $args = [] ): array;
}