<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * GFCB_Codes — تولید «شماره رزرو» و «کد رهگیری» یکتا در کل افزونه (فاز C).
 *
 * دو نوع کد مستقل با تنظیمات جداگانه:
 *   - booking : شماره رزرو (هنگام ساخت رزرو)
 *   - tracking: کد رهگیری پرداخت (هنگام نهایی‌شدن)
 */
class GFCB_Codes {

    const OPT_SETTINGS = 'gfcb_code_settings';
    const OPT_COUNTERS = 'gfcb_code_counters';

    private const ALNUM = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // بدون I/O برای خوانایی

    public static function default_settings(): array {
        return [
            'booking' => [
                'digits' => 6,
                'mode'   => 'numeric',
                'start'  => 1000,
                'prefix' => 'BK-',
                'suffix' => '',
                'random' => 1,
            ],
            'tracking' => [
                'digits' => 8,
                'mode'   => 'alnum',
                'start'  => 1,
                'prefix' => 'TRK-',
                'suffix' => '',
                'random' => 1,
            ],
        ];
    }

    public static function get_settings( string $type = '' ) {
        $all = get_option( self::OPT_SETTINGS, [] );
        if ( ! is_array( $all ) ) { $all = []; }
        $all = array_replace_recursive( self::default_settings(), $all );

        if ( $type !== '' ) {
            return $all[ $type ] ?? self::default_settings()[ $type ] ?? [];
        }
        return $all;
    }

    public static function save_settings( array $settings ): void {
        $clean = [];
        foreach ( [ 'booking', 'tracking' ] as $type ) {
            $s = $settings[ $type ] ?? [];
            $clean[ $type ] = [
                'digits' => max( 1, min( 20, (int) ( $s['digits'] ?? 5 ) ) ),
                'mode'   => in_array( ( $s['mode'] ?? 'numeric' ), [ 'numeric', 'alnum' ], true ) ? $s['mode'] : 'numeric',
                'start'  => max( 0, (int) ( $s['start'] ?? 1 ) ),
                'prefix' => sanitize_text_field( $s['prefix'] ?? '' ),
                'suffix' => sanitize_text_field( $s['suffix'] ?? '' ),
                'random' => ! empty( $s['random'] ) ? 1 : 0,
            ];
        }
        update_option( self::OPT_SETTINGS, $clean );
    }

    /**
     * ریست یکتایی: شمارنده‌ی یک نوع را به مقدار start برمی‌گرداند.
     */
    public static function reset_counter( string $type ): void {
        $counters = get_option( self::OPT_COUNTERS, [] );
        if ( ! is_array( $counters ) ) { $counters = []; }
        unset( $counters[ $type ] );
        update_option( self::OPT_COUNTERS, $counters );
    }

    private static function next_counter( string $type, int $start ): int {
        $counters = get_option( self::OPT_COUNTERS, [] );
        if ( ! is_array( $counters ) ) { $counters = []; }

        $current = isset( $counters[ $type ] ) ? (int) $counters[ $type ] : ( $start - 1 );
        if ( $current < $start - 1 ) { $current = $start - 1; }

        $next = $current + 1;
        $counters[ $type ] = $next;
        update_option( self::OPT_COUNTERS, $counters, false );

        return $next;
    }

    private static function format_counter( int $n, int $digits, string $mode ): string {
        if ( $mode === 'alnum' ) {
            $chars = self::ALNUM;
            $base  = strlen( $chars );
            $out   = '';
            $num   = $n;
            if ( $num <= 0 ) { $out = $chars[0]; }
            while ( $num > 0 ) {
                $out = $chars[ $num % $base ] . $out;
                $num = intdiv( $num, $base );
            }
            return str_pad( $out, $digits, '0', STR_PAD_LEFT );
        }
        return str_pad( (string) $n, $digits, '0', STR_PAD_LEFT );
    }

    /** تولید هسته‌ی تصادفی با طول و نوع کاراکتر مشخص. */
    private static function random_core( int $digits, string $mode ): string {
        $digits = max( 1, min( 20, $digits ) );
        if ( $mode === 'alnum' ) {
            $chars = self::ALNUM;
            $max   = strlen( $chars ) - 1;
            $out   = '';
            for ( $i = 0; $i < $digits; $i++ ) {
                $out .= $chars[ random_int( 0, $max ) ];
            }
            return $out;
        }
        // numeric: اولین رقم غیرصفر تا طول ثابت حفظ شود.
        $out = (string) random_int( 1, 9 );
        for ( $i = 1; $i < $digits; $i++ ) {
            $out .= (string) random_int( 0, 9 );
        }
        return $out;
    
    }

    /**
     * تولید یک کد یکتا برای نوع مشخص، با بررسی یکتایی در دیتابیس.
     * $column: نام ستون یکتا در جدول رزروها (booking_number یا tracking_code).
     */
    public static function generate( string $type, string $column ): string {
        global $wpdb;

        $s      = self::get_settings( $type );
        $digits = (int) $s['digits'];
        $mode   = (string) $s['mode'];
        $start  = (int) $s['start'];
        $prefix = (string) $s['prefix'];
        $suffix = (string) $s['suffix'];
        $random = ! empty( $s['random'] );

        $table = GFCB_DB::reservations_table();

        for ( $attempt = 0; $attempt < 25; $attempt++ ) {
            if ( $random ) {
                // بخش تصادفی (نه ترتیبی) با همان طول و نوع کاراکتر.
                $core = self::random_core( $digits, $mode );
            } else {
                $core = self::format_counter( self::next_counter( $type, $start ), $digits, $mode );
            }
            $code = $prefix . $core . $suffix;

            $exists = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE {$column} = %s",
                $code
            ) );

            if ( ! $exists ) {
                return $code;
            }
        }

        return $prefix . self::format_counter( self::next_counter( $type, $start ), $digits, $mode ) . $suffix . '-' . wp_generate_password( 4, false, false );
    }
}