<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

interface GFCB_Gateway {
    public function id(): string;
    public function title(): string;
    public function request( int $reservation_id, float $amount, array $args = [] ): array;
    public function verify( array $callback, float $amount ): array;
}