<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * شورت‌کد صفحه‌ی نتیجه‌ی پرداخت: [gfcb_result]
 * کاربر پس از بازگشت از درگاه به این صفحه هدایت می‌شود.
 * نتیجه فقط از وضعیت سفارش (ستون status) خوانده می‌شود.
 */
class GFCB_Result_Shortcode {

    public static function init(): void {
        add_shortcode( 'gfcb_result', [ __CLASS__, 'render' ] );
    }

public static function render( $atts ): string {
    $has_result = ! empty( $_GET['gfcb_result'] );
    $rid        = isset( $_GET['rid'] )
        ? absint( $_GET['rid'] )
        : 0;

    $result_token = isset( $_GET['gfcb_result_token'] )
        ? sanitize_text_field( wp_unslash( $_GET['gfcb_result_token'] ) )
        : '';

    if ( ! $has_result ) {
        return '<div class="gfcb-result gfcb-result-neutral">نتیجه‌ی پرداختی برای نمایش وجود ندارد.</div>';
    }

    if ( $rid <= 0 ) {
        return '<div class="gfcb-result gfcb-result-notfound">اطلاعات این پرداخت در دسترس نیست.</div>';
    }

    $rsv = GFCB_Reservation::get( $rid );

    if ( ! $rsv ) {
        return '<div class="gfcb-result gfcb-result-notfound">رزرو موردنظر یافت نشد.</div>';
    }

    $can_view = false;

    if (
        class_exists( 'GFCB_Payment_Controller' )
        && GFCB_Payment_Controller::validate_result_token(
            $rid,
            $result_token
        )
    ) {
        $can_view = true;
    }

    if (
        ! $can_view
        && is_user_logged_in()
        && (int) $rsv->user_id === get_current_user_id()
    ) {
        $can_view = true;
    }

    if (
        ! $can_view
        && current_user_can(
            'manage_options'
        )
    ) {
        $can_view = true;
    }

    if ( ! $can_view ) {
        return '<div class="gfcb-result gfcb-result-notfound">لینک نتیجه پرداخت نامعتبر یا منقضی شده است.</div>';
    }

    if (
        GFCB_Order_Status::is_payable(
            (string) $rsv->status
        )
        && GFCB_Order::payment_deadline_passed( $rsv )
    ) {
        $closed = GFCB_Order::expire(
            (int) $rsv->id,
            'مهلت ۱۵ دقیقه‌ای پرداخت پایان یافت و سفارش لغو شد.'
        );

        if ( $closed === true ) {
            $fresh = GFCB_Reservation::get(
                (int) $rsv->id
            );

            if ( $fresh ) {
                $rsv = $fresh;
            }
        }
    }

    $state = self::resolve_result_state( $rsv );

        // متن‌های صفحه نتیجه همیشه از تنظیمات همین تقویم می‌آیند.
        $confirmation = GFCB_Confirmation::settings(
            (int) $rsv->calendar_id
        );

        $defaults = GFCB_Confirmation::defaults();

        $txt_auto_success = (string) (
            $confirmation['auto_success_text']
            ?? $defaults['auto_success_text']
            ?? 'پرداخت شما با موفقیت انجام شد و رزرو شما تأیید شد.'
        );

        $txt_manual_pending = (string) (
            $confirmation['manual_pending_text']
            ?? $defaults['manual_pending_text']
            ?? 'پرداخت شما با موفقیت انجام شد و سفارش در انتظار بررسی مدیر است.'
        );

        $txt_failed = (string) (
            $confirmation['failed_text']
            ?? $defaults['failed_text']
            ?? 'پرداخت سفارش انجام نشد.'
        );

        $txt_refund = (string) (
            $confirmation['refund_text']
            ?? $defaults['refund_text']
            ?? 'ظرفیت انتخابی در دسترس نبود و مبلغ پرداختی به کیف پول شما بازگشت.'
        );

        $btn_url = GFCB_Account_Shortcode::account_url(
            'reservations',
            [
                'gfcb_view' => (int) $rsv->id,
            ]
        );

        $marker = '@@GFCB_RESV_BTN@@';

        $txt_auto_success = str_replace(
            '{reservations_link}',
            $marker,
            $txt_auto_success
        );

        $txt_manual_pending = str_replace(
            '{reservations_link}',
            $marker,
            $txt_manual_pending
        );

        $txt_failed = str_replace(
            '{reservations_link}',
            $marker,
            $txt_failed
        );

        $txt_refund = str_replace(
            '{reservations_link}',
            $marker,
            $txt_refund
        );

        if (
            class_exists( 'GFCB_Notify' )
            && method_exists(
                'GFCB_Notify',
                'render_tokens'
            )
        ) {
            $txt_auto_success = GFCB_Notify::render_tokens(
                $txt_auto_success,
                $rsv
            );

            $txt_manual_pending = GFCB_Notify::render_tokens(
                $txt_manual_pending,
                $rsv
            );

            $txt_failed = GFCB_Notify::render_tokens(
                $txt_failed,
                $rsv
            );

            $txt_refund = GFCB_Notify::render_tokens(
                $txt_refund,
                $rsv
            );
        }
        $map = [
            'success_auto' => [
                'icon'  => '✓',
                'color' => 'var(--gfcb-success,#10b981)',
                'title' => 'پرداخت موفق و رزرو تأیید شد',
                'text'  => $txt_auto_success,
            ],

            'success_manual_pending' => [
                'icon'  => '…',
                'color' => 'var(--gfcb-warning,#f59e0b)',
                'title' => 'پرداخت شده، در انتظار تأیید',
                'text'  => $txt_manual_pending,
            ],

            'refunded' => [
                'icon'  => '!',
                'color' => 'var(--gfcb-danger,#ef4444)',
                'title' => 'مبلغ به کیف پول شما بازگشت',
                'text'  => $txt_refund,
            ],

            'failed' => [
                'icon' => '×',
                'color' => 'var(--gfcb-danger,#ef4444)',
                'title' => match ( (string) $rsv->status ) {
                    GFCB_Order_Status::REJECTED => 'سفارش تأیید نشد',
                    GFCB_Order_Status::CANCELLED,
                    GFCB_Order_Status::EXPIRED => 'سفارش لغو شد',
                    default => 'پرداخت ناموفق بود',
                },
                'text' => (string) $rsv->status === GFCB_Order_Status::FAILED
                    ? $txt_failed
                    : GFCB_Notify::render_tokens(
                        '{payment_failure_summary}'
                            . (
                                ! empty( $rsv->paid_at )
                                || (float) $rsv->refunded_amount > 0
                                    ? "\n{refund_summary}"
                                    : ''
                            ),
                        $rsv
                    ),
            ],

            'pending' => [
                'icon'  => '…',
                'color' => 'var(--gfcb-text-soft,#64748b)',
                'title' => 'وضعیت پرداخت در حال بررسی است',
                'text'  => 'نتیجه نهایی پرداخت هنوز ثبت نشده است. لطفاً چند لحظه بعد دوباره صفحه را بررسی کنید.',
            ],

            'notfound' => [
                'icon'  => '?',
                'color' => 'var(--gfcb-text-soft,#64748b)',
                'title' => 'رزرو یافت نشد',
                'text'  => 'اطلاعات این رزرو در دسترس نیست.',
            ],
        ];

        $info = $map[ $state ] ?? $map['notfound'];

        // نمایش شماره رزرو/کد پیگیری بر اساس تنظیم اختصاصی تقویم.
        $show_booking  = true;
        $show_tracking = true;
        if ( $rsv ) {
            $extra_c = GFCB_DB::get_extra_settings( (int) $rsv->calendar_id );
            $conf_c  = is_array( $extra_c['confirmation'] ?? null ) ? $extra_c['confirmation'] : [];
            if ( isset( $conf_c['has_booking_number'] ) ) { $show_booking  = ! empty( $conf_c['has_booking_number'] ); }
            if ( isset( $conf_c['has_tracking_code'] ) )  { $show_tracking = ! empty( $conf_c['has_tracking_code'] ); }
        }

        $booking_number = ( $show_booking && $rsv && ! empty( $rsv->booking_number ) ) ? (string) $rsv->booking_number : ( ( $show_booking && $rsv ) ? (string) $rsv->id : '' );
        $tracking_code  = ( $show_tracking && $rsv && ! empty( $rsv->tracking_code ) )  ? (string) $rsv->tracking_code  : '';

        ob_start();
        ?>
        <div class="gfcb-result gfcb-result-<?php echo esc_attr( $state ); ?>" style="max-width:520px;margin:24px auto;text-align:center;">
            <div class="gfcb-result-badge" style="width:72px;height:72px;line-height:72px;margin:0 auto 16px;border-radius:50%;font-size:36px;color:#fff;background:<?php echo esc_attr( $info['color'] ); ?>;">
                <?php echo esc_html( $info['icon'] ); ?>
            </div>
            <h2 class="gfcb-result-title" style="margin:0 0 8px;"><?php echo esc_html( $info['title'] ); ?></h2>
            <?php
            $__text = preg_replace(
                '/^[ \t]*(?:(?:مشاهده و پیگیری رزرو|مشاهده و پیگیری سفارش|مشاهده و پرداخت سفارش|مشاهده سفارش|مشاهده رزرو)[ \t]*[:：]?[ \t]*)?@@GFCB_RESV_BTN@@[ \t]*(?:\r\n|\r|\n|$)/mu',
                '',
                (string) $info['text']
            );

            $__text = trim(
                str_replace(
                    '@@GFCB_RESV_BTN@@',
                    '',
                    (string) $__text
                )
            );

            $__btn_label = GFCB_Order::can_retry_payment( $rsv )
                ? 'مشاهده جزئیات و پرداخت مجدد'
                : 'مشاهده جزئیات سفارش';
            ?>

            <p class="gfcb-result-text">
                <?php
                echo nl2br(
                    esc_html(
                        $__text
                    )
                );
                ?>
            </p>

            <?php if ( ! empty( $rsv ) ) : ?>
                <div class="gfcb-result-actions">
                    <a
                        class="gfcb-result-track-btn"
                        href="<?php echo esc_url( $btn_url ); ?>"
                    >
                        <span>
                            <?php echo esc_html( $__btn_label ); ?>
                        </span>

                        <span aria-hidden="true">←</span>
                    </a>

                    <a
                        class="gfcb-result-home"
                        href="<?php echo esc_url( home_url( '/' ) ); ?>"
                    >
                        بازگشت به صفحه اصلی
                    </a>
                </div>
            <?php endif; ?>

            <script>
            (function(){
                var wrap = document.currentScript.parentNode;
                wrap.querySelectorAll('.gfcb-copy-code').forEach(function(btn){
                    btn.addEventListener('click', function(){
                        var code = btn.getAttribute('data-code') || '';
                        if (navigator.clipboard && navigator.clipboard.writeText){
                            navigator.clipboard.writeText(code).then(function(){
                                var old = btn.textContent; btn.textContent = '✓';
                                setTimeout(function(){ btn.textContent = old; }, 1200);
                            });
                        } else {
                            window.prompt('برای کپی، Ctrl+C را بزنید:', code);
                        }
                    });
                });
            })();
            </script>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * تعیین نتیجه پرداخت از وضعیت سفارش.
     */
    private static function resolve_result_state(
        object $rsv
    ): string {
        switch ( (string) $rsv->status ) {
            case GFCB_Order_Status::CONFIRMED:
                return 'success_auto';

            case GFCB_Order_Status::AWAITING_REVIEW:
                return 'success_manual_pending';

            case GFCB_Order_Status::PENDING:
                return 'pending';

            case GFCB_Order_Status::REJECTED:
                return 'failed';
        }

        /*
         * سفارش بسته‌شده‌ای که مبلغش به کیف پول برگشته است؛
         * مثلاً ظرفیت پس از پرداخت در دسترس نبوده است.
         */
        if ( (float) $rsv->refunded_amount > 0 ) {
            return 'refunded';
        }

        return 'failed';
    }

}