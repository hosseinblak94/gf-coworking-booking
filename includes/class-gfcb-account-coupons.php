<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * نمایش Couponهای اختصاصی کاربر.
 */
class GFCB_Account_Coupons {

    public static function render(
        int $user_id
    ): string {
        $user_id = absint(
            $user_id
        );

        if ( $user_id <= 0 ) {
            return self::notice(
                'ابتدا وارد حساب کاربری شوید.',
                'error'
            );
        }

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::module_enabled(
                'coupons'
            )
        ) {
            return self::notice(
                'ماژول Couponهای اختصاصی غیرفعال است.',
                'info'
            );
        }

        $show_all = ! empty(
            $_GET['gfcb_coupon_all']
        );

        $coupons = GFCB_Coupons::for_user(
            $user_id,
            ! $show_all
        );

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'تخفیف‌های اختصاصی', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'Couponهای من', 'gfcb' ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'کدهای تخفیفی که به‌طور اختصاصی برای حساب شما صادر شده‌اند.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>

            <div class="gfcb-account-credit-filter">
                <a
                    class="<?php echo ! $show_all ? 'is-active' : ''; ?>"
                    href="<?php echo esc_url( GFCB_Account_Shortcode::account_url( 'coupons' ) ); ?>"
                >
                    <?php echo esc_html__( 'قابل استفاده', 'gfcb' ); ?>
                </a>

                <a
                    class="<?php echo $show_all ? 'is-active' : ''; ?>"
                    href="<?php
                    echo esc_url(
                        GFCB_Account_Shortcode::account_url(
                            'coupons',
                            [
                                'gfcb_coupon_all' => 1,
                            ]
                        )
                    );
                    ?>"
                >
                    <?php echo esc_html__( 'همه', 'gfcb' ); ?>
                </a>
            </div>
        </div>

        <?php if ( empty( $coupons ) ) : ?>
            <section class="gfcb-account-panel">
                <div class="gfcb-account-empty">
                    <span class="dashicons dashicons-tickets-alt"></span>

                    <p>
                        <?php
                        echo esc_html__(
                            'Coupon اختصاصی فعالی برای حساب شما وجود ندارد.',
                            'gfcb'
                        );
                        ?>
                    </p>
                </div>
            </section>
        <?php else : ?>
            <div class="gfcb-account-coupon-grid">
                <?php foreach ( $coupons as $coupon ) : ?>
                    <?php
                    $calendar = (int) $coupon->calendar_id > 0
                        ? GFCB_DB::get_calendar(
                            (int) $coupon->calendar_id
                        )
                        : null;

                    $expired = (
                        ! empty( $coupon->expires_at )
                        && (string) $coupon->expires_at
                            < current_time( 'Y-m-d' )
                    );

                    $global_exhausted = (
                        (int) $coupon->usage_limit > 0
                        && (
                            (int) $coupon->used_count
                            + (int) $coupon->held_count
                        ) >= (int) $coupon->usage_limit
                    );

                    $user_exhausted = (
                        (int) $coupon->per_user_limit > 0
                        && (int) $coupon->user_active_count
                            >= (int) $coupon->per_user_limit
                    );

                    $usable = (
                        (int) $coupon->is_active === 1
                        && ! $expired
                        && ! $global_exhausted
                        && ! $user_exhausted
                    );
                    ?>
                    <article class="gfcb-account-coupon-card <?php echo $usable ? 'is-active' : 'is-disabled'; ?>">
                        <div class="gfcb-account-coupon-card-head">
                            <span class="dashicons dashicons-tickets-alt"></span>

                            <div>
                                <small>
                                    <?php
                                    echo esc_html(
                                        $coupon->type === 'fixed'
                                            ? __( 'تخفیف مبلغ ثابت', 'gfcb' )
                                            : __( 'تخفیف درصدی', 'gfcb' )
                                    );
                                    ?>
                                </small>

                                <strong dir="ltr">
                                    <?php echo esc_html( (string) $coupon->code ); ?>
                                </strong>
                            </div>

                            <em>
                                <?php
                                echo esc_html(
                                    $usable
                                        ? __( 'قابل استفاده', 'gfcb' )
                                        : __( 'غیرفعال', 'gfcb' )
                                );
                                ?>
                            </em>
                        </div>

                        <div class="gfcb-account-coupon-value">
                            <?php if ( $coupon->type === 'fixed' ) : ?>
                                <strong>
                                    <?php echo esc_html( number_format_i18n( (float) $coupon->amount ) ); ?>
                                </strong>
                                <span><?php echo esc_html__( 'تومان تخفیف', 'gfcb' ); ?></span>
                            <?php else : ?>
                                <strong>
                                    <?php echo esc_html( number_format_i18n( (float) $coupon->amount ) ); ?>٪
                                </strong>
                                <span><?php echo esc_html__( 'تخفیف', 'gfcb' ); ?></span>
                            <?php endif; ?>
                        </div>

                        <dl class="gfcb-account-coupon-meta">
                            <div>
                                <dt><?php echo esc_html__( 'تقویم', 'gfcb' ); ?></dt>
                                <dd>
                                    <?php
                                    echo esc_html(
                                        $calendar
                                            ? (string) $calendar->name
                                            : __( 'همه تقویم‌ها', 'gfcb' )
                                    );
                                    ?>
                                </dd>
                            </div>

                            <div>
                                <dt><?php echo esc_html__( 'حداقل سفارش', 'gfcb' ); ?></dt>
                                <dd>
                                    <?php
                                    echo (float) $coupon->min_total > 0
                                        ? esc_html(
                                            number_format_i18n(
                                                (float) $coupon->min_total
                                            ) . ' تومان'
                                        )
                                        : esc_html__( 'بدون محدودیت', 'gfcb' );
                                    ?>
                                </dd>
                            </div>

                            <div>
                                <dt><?php echo esc_html__( 'مصرف شما', 'gfcb' ); ?></dt>
                                <dd>
                                    <?php
                                    echo esc_html(
                                        number_format_i18n(
                                            (int) $coupon->user_used_count
                                        )
                                    );

                                    if ( (int) $coupon->per_user_limit > 0 ) {
                                        echo ' / '
                                            . esc_html(
                                                number_format_i18n(
                                                    (int) $coupon->per_user_limit
                                                )
                                            );
                                    }
                                    ?>
                                </dd>
                            </div>

                            <div>
                                <dt><?php echo esc_html__( 'انقضا', 'gfcb' ); ?></dt>
                                <dd>
                                    <?php
                                    echo ! empty( $coupon->expires_at )
                                        ? esc_html(
                                            self::date_label(
                                                (string) $coupon->expires_at
                                            )
                                        )
                                        : esc_html__( 'بدون انقضا', 'gfcb' );
                                    ?>
                                </dd>
                            </div>
                        </dl>

                        <div class="gfcb-account-coupon-code">
                            <code dir="ltr"><?php echo esc_html( (string) $coupon->code ); ?></code>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php

        return (string) ob_get_clean();
    }

    private static function date_label(
        string $value
    ): string {
        return class_exists(
            'GFCB_Account_Date'
        )
            ? GFCB_Account_Date::date(
                $value
            )
            : $value;
    }

    private static function notice(
        string $message,
        string $type
    ): string {
        return sprintf(
            '<div class="gfcb-account-notice is-%1$s">%2$s</div>',
            esc_attr( $type ),
            esc_html( $message )
        );
    }
}