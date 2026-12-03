<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Logger {

    public static function debug( string $channel, string $message, array $context = [] ): void {
        self::log( 'debug', $channel, $message, $context );
    }

    public static function info( string $channel, string $message, array $context = [] ): void {
        self::log( 'info', $channel, $message, $context );
    }

    public static function warning( string $channel, string $message, array $context = [] ): void {
        self::log( 'warning', $channel, $message, $context );
    }

    public static function error( string $channel, string $message, array $context = [] ): void {
        self::log( 'error', $channel, $message, $context );
    }

    public static function log( string $level, string $channel, string $message, array $context = [] ): void {
        if ( ! class_exists( 'GFCB_DB' ) || ! method_exists( 'GFCB_DB', 'logs_table' ) ) {
            return;
        }

        // فقط لاگ پرداخت، ایمیل و پیامک ذخیره می‌شود؛ بقیه کانال‌ها نادیده گرفته می‌شوند.
        $channel_key = sanitize_key( $channel ?: 'general' );
        $stored_channels = apply_filters( 'gfcb_stored_log_channels', [ 'payment', 'email', 'sms' ] );
        if ( ! in_array( $channel_key, $stored_channels, true ) ) {
            return;
        }

        $allowed_levels = [ 'debug', 'info', 'warning', 'error' ];
        if ( ! in_array( $level, $allowed_levels, true ) ) {
            $level = 'info';
        }

        $reservation_id = absint( $context['reservation_id'] ?? 0 );

        global $wpdb;

        $wpdb->insert( GFCB_DB::logs_table(), [
            'level'          => $level,
            'channel'        => $channel_key,
            'message'        => sanitize_textarea_field( $message ),
            'context'        => wp_json_encode( self::sanitize_context( $context ), JSON_UNESCAPED_UNICODE ),
            'reservation_id' => $reservation_id,
            'user_id'        => get_current_user_id(),
            'ip'             => self::ip(),
            'created_at'     => current_time( 'mysql' ),
        ] );
    }

    public static function query( array $args = [] ): array {
        global $wpdb;

        $where  = [ '1=1' ];
        $params = [];

        if ( ! empty( $args['level'] ) ) {
            $where[]  = 'level = %s';
            $params[] = sanitize_key( $args['level'] );
        }

        if ( ! empty( $args['channel'] ) ) {
            $where[]  = 'channel = %s';
            $params[] = sanitize_key( $args['channel'] );
        }

        if ( ! empty( $args['reservation_id'] ) ) {
            $where[]  = 'reservation_id = %d';
            $params[] = absint( $args['reservation_id'] );
        }

        if ( ! empty( $args['search'] ) ) {
            $like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $where[]  = '(message LIKE %s OR context LIKE %s)';
            $params[] = $like;
            $params[] = $like;
        }

        $limit  = isset( $args['limit'] ) ? max( 1, min( 500, absint( $args['limit'] ) ) ) : 100;
        $offset = isset( $args['offset'] ) ? max( 0, absint( $args['offset'] ) ) : 0;

        $sql = "SELECT * FROM " . GFCB_DB::logs_table()
             . " WHERE " . implode( ' AND ', $where )
             . " ORDER BY id DESC LIMIT %d OFFSET %d";

        $params[] = $limit;
        $params[] = $offset;

        return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) ?: [];
    }

    public static function count( array $args = [] ): int {
        global $wpdb;

        $where  = [ '1=1' ];
        $params = [];

        if ( ! empty( $args['level'] ) ) {
            $where[]  = 'level = %s';
            $params[] = sanitize_key( $args['level'] );
        }

        if ( ! empty( $args['channel'] ) ) {
            $where[]  = 'channel = %s';
            $params[] = sanitize_key( $args['channel'] );
        }

        if ( ! empty( $args['reservation_id'] ) ) {
            $where[]  = 'reservation_id = %d';
            $params[] = absint( $args['reservation_id'] );
        }

        if ( ! empty( $args['search'] ) ) {
            $like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $where[]  = '(message LIKE %s OR context LIKE %s)';
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT COUNT(*) FROM " . GFCB_DB::logs_table() . " WHERE " . implode( ' AND ', $where );

        return $params
            ? (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) )
            : (int) $wpdb->get_var( $sql );
    }

    public static function cleanup( int $days = 30 ): void {
        global $wpdb;

        $days = max( 1, min( 365, $days ) );
        $date = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp', true ) - ( $days * DAY_IN_SECONDS ) );

        $wpdb->query( $wpdb->prepare(
            "DELETE FROM " . GFCB_DB::logs_table() . " WHERE created_at < %s",
            $date
        ) );
    }

    public static function clear_all(): void {
        global $wpdb;
        $wpdb->query( "TRUNCATE TABLE " . GFCB_DB::logs_table() );
    }

    private static function sanitize_context( array $context ): array {
        $out = [];

        foreach ( $context as $k => $v ) {
            $key = sanitize_key( (string) $k );

            if ( $key === '' ) {
                continue;
            }

            // اطلاعات حساس ذخیره نشود.
            if (
                in_array(
                    $key,
                    [
                        'password',
                        'melipayamak_password',
                        'merchant_id',
                        'token',
                        'secret',
                    ],
                    true
                )
            ) {
                $out[ $key ] = '[redacted]';
                continue;
            }

            if (
                is_scalar( $v )
                || $v === null
            ) {
                $out[ $key ] = sanitize_text_field(
                    (string) $v
                );
            } else {
                $out[ $key ] = $v;
            }
        }

        return $out;
    }

    private static function ip(): string {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';

        return sanitize_text_field( (string) $ip );
    }
}