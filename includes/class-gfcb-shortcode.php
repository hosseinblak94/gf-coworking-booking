<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Shortcode {

    public static function init(): void {
        add_shortcode( 'gfcb_booking', [ __CLASS__, 'render' ] );
        add_action( 'template_redirect', [ __CLASS__, 'maybe_preview' ] );
    }

    public static function maybe_preview(): void {
        if ( empty( $_GET['gfcb_preview'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی مجاز نیست.' );
        }

        $calendar_id = absint( $_GET['gfcb_preview'] );
        $cal = $calendar_id ? GFCB_DB::get_calendar( $calendar_id ) : null;

        if ( ! $cal ) {
            wp_die( 'تقویم یافت نشد.' );
        }

        self::enqueue_assets();

        $nonce = wp_create_nonce( 'gfcb_front' );
        $body  = GFCB_Renderer::render( $cal );

        $inactive = ( isset( $cal->is_active ) && (int) $cal->is_active === 0 );

        nocache_headers();
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>پیش‌نمایش تقویم: <?php echo esc_html( $cal->name ?: ( '#' . $cal->id ) ); ?></title>
    <?php wp_head(); ?>
    <style>
        body{background:#f1f5f9;margin:0;padding:0;font-family:inherit;}
        .gfcb-preview-bar{background:#16233d;color:#fff;padding:12px 18px;font-size:14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;direction:rtl;}
        .gfcb-preview-bar b{font-weight:800;}
        .gfcb-preview-bar .gfcb-preview-close{background:#334155;color:#fff;text-decoration:none;padding:6px 14px;border-radius:8px;font-size:13px;}
        .gfcb-preview-inactive{background:#c47f17;color:#fff;font-size:12px;padding:3px 10px;border-radius:999px;}
        .gfcb-preview-wrap{padding:32px 16px;}
    </style>
</head>
<body>
    <div class="gfcb-preview-bar">
        <span><b>حالت پیش‌نمایش</b> — این صفحه فقط برای مدیر قابل مشاهده است. <?php if ( $inactive ) : ?><span class="gfcb-preview-inactive">این تقویم غیرفعال است</span><?php endif; ?></span>
        <a class="gfcb-preview-close" href="<?php echo esc_url( admin_url( 'admin.php?page=gfcb-settings&tab=calendars&view=edit&cal=' . (int) $cal->id ) ); ?>">بازگشت به ویرایش تقویم</a>
    </div>
    <div class="gfcb-preview-wrap">
        <form class="gfcb-booking-form" method="post" onsubmit="return false;" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-ajax="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>">
            <?php echo $body; ?>
        </form>
    </div>
    <?php wp_footer(); ?>
</body>
</html>
        <?php
        exit;
    }

    public static function render( $atts ): string {
        if ( function_exists( 'gfcb_mark_booking_page_uncacheable' ) ) {
            gfcb_mark_booking_page_uncacheable();
        }

        $atts = shortcode_atts( [ 'id' => 0 ], $atts, 'gfcb_booking' );
        $calendar_id = absint( $atts['id'] );

        if ( ! $calendar_id ) {
            return '<div class="gfcb-error">شناسه‌ی تقویم مشخص نشده است. مثال: [gfcb_booking id="1"]</div>';
        }

        $cal = GFCB_DB::get_calendar( $calendar_id );

        if ( ! $cal ) {
            return '<div class="gfcb-error">تقویم رزرو یافت نشد.</div>';
        }

        // مسیر A: اگر از درگاه بازگشته‌ایم و رزرو به همین تقویم تعلق دارد،
        // نتیجه پرداخت را در همان صفحه رزرو نمایش بده.
        if ( ! empty( $_GET['gfcb_result'] ) && ! empty( $_GET['rid'] ) && class_exists( 'GFCB_Result_Shortcode' ) ) {
            $rid  = absint( $_GET['rid'] );
            $rsvX = $rid ? GFCB_Reservation::get( $rid ) : null;
            if ( $rsvX && (int) $rsvX->calendar_id === $calendar_id ) {
                self::enqueue_assets();
                return GFCB_Result_Shortcode::render( [] );
            }
        }

        $cal = GFCB_Pricing::booking_calendar(
            $calendar_id
        );

        if ( is_wp_error( $cal ) ) {
            return '<div class="gfcb-schedule-closed">'
                . nl2br(
                    esc_html(
                        $cal->get_error_message()
                    )
                )
                . '</div>';
        }

        self::enqueue_assets();

        $nonce = wp_create_nonce( 'gfcb_front' );
        $body  = GFCB_Renderer::render( $cal );

        return '<form class="gfcb-booking-form" method="post" onsubmit="return false;" '
             . 'data-nonce="' . esc_attr( $nonce ) . '" '
             . 'data-ajax="' . esc_attr( admin_url( 'admin-ajax.php' ) ) . '">'
             . $body
             . '</form>';
    }

    /**
     * بررسی محدودیت‌های زمان‌بندی یک تقویم.
     * خروجی: [ 'open' => bool, 'message' => string ]
     */
    public static function schedule_gate( int $calendar_id ): array {
        if ( ! class_exists( 'GFCB_DB' ) ) {
            return [ 'open' => true, 'message' => '' ];
        }
        $extra = GFCB_DB::get_extra_settings( $calendar_id );
        $sc    = is_array( $extra['schedule'] ?? null ) ? $extra['schedule'] : [];

        if ( empty( $sc ) ) {
            return [ 'open' => true, 'message' => '' ];
        }

        $today = current_time( 'Y-m-d' );

        // قبل از تاریخ شروع.
        if ( ! empty( $sc['open_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sc['open_from'] ) && $today < $sc['open_from'] ) {
            return [ 'open' => false, 'message' => $sc['notyet_message'] ?? 'ثبت رزرو هنوز آغاز نشده است.' ];
        }

        // بعد از تاریخ پایان.
        if ( ! empty( $sc['open_until'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sc['open_until'] ) && $today > $sc['open_until'] ) {
            return [ 'open' => false, 'message' => $sc['closed_message'] ?? 'مهلت ثبت رزرو به پایان رسیده است.' ];
        }

        // سقف کل رزروهای قطعی.
        $max = (int) ( $sc['max_total'] ?? 0 );
        if ( $max > 0 ) {
            global $wpdb;
            $r = GFCB_DB::reservations_table();
            $count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$r} WHERE calendar_id = %d AND status IN (%s, %s)",
                $calendar_id,
                GFCB_Order_Status::CONFIRMED,
                GFCB_Order_Status::AWAITING_REVIEW
            ) );
            if ( $count >= $max ) {
                return [ 'open' => false, 'message' => $sc['full_message'] ?? 'ظرفیت کل این تقویم تکمیل شده است.' ];
            }
        }

        return [ 'open' => true, 'message' => '' ];
    }

    private static function enqueue_assets(): void {
        $ver = GFCB_VERSION;
        $min = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';

        $css_rel = 'assets/css/gfcb-front' . $min . '.css';

        if ( $min !== '' && ! file_exists( GFCB_PATH . $css_rel ) ) {
            $css_rel = 'assets/css/gfcb-front.css';
        }

        wp_enqueue_style( 'gfcb-front', GFCB_URL . $css_rel, [], $ver );

        /*
         * فقط هسته enqueue می‌شود. widget مربوط به نوع تقویم
         * توسط GFCB_Renderer::render() بر اساس $cal->type بارگذاری
         * می‌شود و نباید هر سه نوع با هم ارسال شوند.
         */
        if ( function_exists( 'gfcb_register_front_scripts' ) ) {
            gfcb_register_front_scripts();
            wp_enqueue_script( 'gfcb-core' );
        }
    }
}