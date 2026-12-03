<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * نمایش اعتبارهای اختصاصی در پنل مشتری.
 */
class GFCB_Account_Credits {

    public static function render(
        int $user_id,
        string $tab = 'credits'
    ): string {
        $user_id = absint( $user_id );

        if (
            $user_id <= 0
            || $user_id !== get_current_user_id()
        ) {
            return self::notice(
                __( 'دسترسی به این حساب مجاز نیست.', 'gfcb' ),
                'error'
            );
        }

        $tabs = [];

        if (
            ! class_exists( 'GFCB_Account_Settings' )
            || GFCB_Account_Settings::module_enabled(
                'credits'
            )
        ) {
            $tabs['credits'] = __(
                'اعتبارهای من',
                'gfcb'
            );
        }

        if (
            class_exists( 'GFCB_Account_Coupons' )
            && (
                ! class_exists( 'GFCB_Account_Settings' )
                || GFCB_Account_Settings::module_enabled(
                    'coupons'
                )
            )
        ) {
            $tabs['coupons'] = __(
                'کوپن‌های من',
                'gfcb'
            );
        }

        if ( empty( $tabs ) ) {
            return self::notice(
                __(
                    'بخش اعتبار و کوپن در حال حاضر غیرفعال است.',
                    'gfcb'
                ),
                'info'
            );
        }

        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = isset( $tabs['credits'] )
                ? 'credits'
                : 'coupons';
        }

        $navigation = '<nav class="gfcb-account-credit-filter" aria-label="اعتبار و کوپن">';

        foreach ( $tabs as $key => $label ) {
            $url = GFCB_Account_Shortcode::account_url(
                'credits',
                [
                    'gfcb_benefit' => $key,
                ]
            );

            $navigation .= '<a class="'
                . ( $tab === $key ? 'is-active' : '' )
                . '" href="'
                . esc_url( $url )
                . '"'
                . ( $tab === $key ? ' aria-current="page"' : '' )
                . '>'
                . esc_html( $label )
                . '</a>';
        }

        $navigation .= '</nav>';

        if ( $tab === 'coupons' ) {
            return $navigation
                . GFCB_Account_Coupons::render(
                    $user_id
                );
        }

        $raw_view = $_GET['gfcb_credit_view'] ?? 0;

        $credit_id = is_scalar( $raw_view )
            ? absint( $raw_view )
            : 0;

        $content = $credit_id > 0
            ? self::render_single(
                $credit_id,
                $user_id
            )
            : self::render_list(
                $user_id
            );

        return $navigation . $content;
    }

    private static function render_list(
        int $user_id
    ): string {
        $show_all = ! empty(
            $_GET['gfcb_credit_all']
        );

        $credits = GFCB_User_Credits::for_user(
            $user_id,
            ! $show_all
        );

        $type_labels = GFCB_User_Credits::type_labels();

        $active_url = GFCB_Account_Shortcode::account_url(
            'credits'
        );

        $all_url = GFCB_Account_Shortcode::account_url(
            'credits',
            [
                'gfcb_credit_all' => 1,
            ]
        );

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'مزایا و اعتبارها', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'اعتبارهای من', 'gfcb' ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'سهمیه‌های رایگان، اعتبارهای مبلغی و تخفیف‌های اختصاصی خود را مشاهده کنید.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>

            <div class="gfcb-account-credit-filter">
                <a
                    class="<?php echo ! $show_all ? 'is-active' : ''; ?>"
                    href="<?php echo esc_url( $active_url ); ?>"
                >
                    <?php echo esc_html__( 'فعال', 'gfcb' ); ?>
                </a>

                <a
                    class="<?php echo $show_all ? 'is-active' : ''; ?>"
                    href="<?php echo esc_url( $all_url ); ?>"
                >
                    <?php echo esc_html__( 'همه', 'gfcb' ); ?>
                </a>
            </div>
        </div>

        <?php if ( empty( $credits ) ) : ?>
            <section class="gfcb-account-panel">
                <div class="gfcb-account-empty">
                    <span class="dashicons dashicons-awards"></span>
                    <p>
                        <?php
                        echo esc_html__(
                            'در حال حاضر اعتبار اختصاصی برای حساب شما وجود ندارد.',
                            'gfcb'
                        );
                        ?>
                    </p>
                </div>
            </section>
        <?php else : ?>
            <div class="gfcb-account-credit-grid">
                <?php foreach ( $credits as $credit ) : ?>
                    <?php
                    $available = GFCB_User_Credits::available(
                        $credit
                    );

                    $unit_type = (string) $credit->unit_type;

                    $is_amount = (
                        $unit_type
                        === GFCB_User_Credits::UNIT_AMOUNT
                    );

                    $granted = $is_amount
                        ? (float) $credit->granted_amount
                        : (float) $credit->granted_quantity;

                    $used = $is_amount
                        ? (float) $credit->used_amount
                        : (float) $credit->used_quantity;

                    $held = $is_amount
                        ? (float) $credit->held_amount
                        : (float) $credit->held_quantity;

                    $remaining = $is_amount
                        ? (float) $available['amount']
                        : (float) $available['quantity'];

                    $progress = $granted > 0
                        ? min(
                            100,
                            max(
                                0,
                                (
                                    (
                                        $used + $held
                                    ) / $granted
                                ) * 100
                            )
                        )
                        : 0;

                    $calendar_label = GFCB_User_Credits::calendar_scope_label(
                        $credit
                    );

                    $view_url = GFCB_Account_Shortcode::account_url(
                        'credits',
                        [
                            'gfcb_credit_view' => (int) $credit->id,
                        ]
                    );

                    $status = sanitize_key(
                        (string) $credit->status
                    );
                    ?>
                    <article class="gfcb-account-credit-card is-<?php echo esc_attr( $status ); ?>">
                        <div class="gfcb-account-credit-card-head">
                            <span class="gfcb-account-credit-icon">
                                <span class="dashicons dashicons-awards"></span>
                            </span>

                            <div>
                                <strong>
                                    <?php echo esc_html( (string) $credit->title ); ?>
                                </strong>

                                <small>
                                    <?php
                                    echo esc_html(
                                        $type_labels[ (string) $credit->credit_type ]
                                        ?? (string) $credit->credit_type
                                    );
                                    ?>
                                </small>
                            </div>

                            <span class="gfcb-account-credit-status">
                                <?php echo esc_html( self::status_label( $status ) ); ?>
                            </span>
                        </div>

                        <div class="gfcb-account-credit-calendar">
                            <span class="dashicons dashicons-calendar-alt"></span>
                            <?php
                            echo esc_html(
                                $calendar_label
                            );
                            ?>
                        </div>

                        <div class="gfcb-account-credit-values">
                            <div>
                                <span><?php echo esc_html__( 'کل اعتبار', 'gfcb' ); ?></span>
                                <strong><?php echo esc_html( self::format_value( $granted, $unit_type ) ); ?></strong>
                            </div>

                            <div>
                                <span><?php echo esc_html__( 'مصرف‌شده', 'gfcb' ); ?></span>
                                <strong><?php echo esc_html( self::format_value( $used, $unit_type ) ); ?></strong>
                            </div>

                            <div>
                                <span><?php echo esc_html__( 'رزروشده', 'gfcb' ); ?></span>
                                <strong><?php echo esc_html( self::format_value( $held, $unit_type ) ); ?></strong>
                            </div>

                            <div>
                                <span><?php echo esc_html__( 'مانده', 'gfcb' ); ?></span>
                                <strong><?php echo esc_html( self::format_value( $remaining, $unit_type ) ); ?></strong>
                            </div>
                        </div>

                        <div
                            class="gfcb-account-credit-progress"
                            role="progressbar"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="<?php echo esc_attr( round( $progress ) ); ?>"
                        >
                            <span style="width:<?php echo esc_attr( $progress ); ?>%"></span>
                        </div>

                        <div class="gfcb-account-credit-card-foot">
                            <span>
                                <?php
                                echo esc_html(
                                    self::expiry_label(
                                        $credit->expires_at ?? null
                                    )
                                );
                                ?>
                            </span>

                            <a href="<?php echo esc_url( $view_url ); ?>">
                                <?php echo esc_html__( 'جزئیات', 'gfcb' ); ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php

        return (string) ob_get_clean();
    }

    private static function render_single(
        int $credit_id,
        int $user_id
    ): string {
        $credit = GFCB_User_Credits::get(
            $credit_id
        );

        if (
            ! $credit
            || (int) $credit->user_id !== $user_id
        ) {
            return self::notice(
                __( 'اعتبار موردنظر یافت نشد.', 'gfcb' ),
                'error'
            );
        }

        $available = GFCB_User_Credits::available(
            $credit
        );

        $ledger = GFCB_User_Credits::ledger(
            $credit_id
        );

        $links = GFCB_User_Credits::reservation_links(
            $credit_id,
            $user_id
        );

        $unit_type = (string) $credit->unit_type;

        $is_amount = (
            $unit_type
            === GFCB_User_Credits::UNIT_AMOUNT
        );

        $granted = $is_amount
            ? (float) $credit->granted_amount
            : (float) $credit->granted_quantity;

        $used = $is_amount
            ? (float) $credit->used_amount
            : (float) $credit->used_quantity;

        $held = $is_amount
            ? (float) $credit->held_amount
            : (float) $credit->held_quantity;

        $remaining = $is_amount
            ? (float) $available['amount']
            : (float) $available['quantity'];

        $calendar_label = GFCB_User_Credits::calendar_scope_label(
            $credit
        );

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <a
                    class="gfcb-account-back-link"
                    href="<?php echo esc_url( GFCB_Account_Shortcode::account_url( 'credits' ) ); ?>"
                >
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                    <?php echo esc_html__( 'بازگشت به اعتبارها', 'gfcb' ); ?>
                </a>

                <h1><?php echo esc_html( (string) $credit->title ); ?></h1>

                <p>
                    <?php
                    echo esc_html(
                        $calendar_label
                    );
                    ?>
                </p>
            </div>

            <span class="gfcb-account-credit-status">
                <?php echo esc_html( self::status_label( (string) $credit->status ) ); ?>
            </span>
        </div>

        <div class="gfcb-wallet-balance-grid">
            <?php
            echo self::summary_card(
                __( 'کل اعتبار', 'gfcb' ),
                self::format_value( $granted, $unit_type ),
                'total'
            );

            echo self::summary_card(
                __( 'مصرف‌شده', 'gfcb' ),
                self::format_value( $used, $unit_type ),
                'used'
            );

            echo self::summary_card(
                __( 'رزروشده', 'gfcb' ),
                self::format_value( $held, $unit_type ),
                'held'
            );

            echo self::summary_card(
                __( 'مانده', 'gfcb' ),
                self::format_value( $remaining, $unit_type ),
                'remaining'
            );
            ?>
        </div>

        <div class="gfcb-wallet-layout">
            <section class="gfcb-account-panel">
                <div class="gfcb-account-panel-head">
                    <div>
                        <h2><?php echo esc_html__( 'رزروهای استفاده‌کننده', 'gfcb' ); ?></h2>
                    </div>
                </div>

                <?php echo self::render_reservation_links( $links, $unit_type ); ?>
            </section>

            <section class="gfcb-account-panel">
                <div class="gfcb-account-panel-head">
                    <div>
                        <h2><?php echo esc_html__( 'مشخصات اعتبار', 'gfcb' ); ?></h2>
                    </div>
                </div>

                <dl class="gfcb-account-credit-definition">
                    <div>
                        <dt><?php echo esc_html__( 'شروع', 'gfcb' ); ?></dt>
                        <dd><?php echo esc_html( self::date_label( $credit->starts_at ?? null ) ); ?></dd>
                    </div>

                    <div>
                        <dt><?php echo esc_html__( 'انقضا', 'gfcb' ); ?></dt>
                        <dd><?php echo esc_html( self::date_label( $credit->expires_at ?? null ) ); ?></dd>
                    </div>

                    <div>
                        <dt><?php echo esc_html__( 'تعداد استفاده', 'gfcb' ); ?></dt>
                        <dd>
                            <?php
                            echo esc_html(
                                number_format_i18n(
                                    (int) $credit->used_count
                                )
                            );
                            ?>
                        </dd>
                    </div>

                    <div>
                        <dt><?php echo esc_html__( 'حداکثر استفاده', 'gfcb' ); ?></dt>
                        <dd>
                            <?php
                            echo (int) $credit->max_uses > 0
                                ? esc_html( number_format_i18n( (int) $credit->max_uses ) )
                                : esc_html__( 'بدون محدودیت', 'gfcb' );
                            ?>
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        <section class="gfcb-account-panel">
            <div class="gfcb-account-panel-head">
                <div>
                    <h2><?php echo esc_html__( 'تاریخچه اعتبار', 'gfcb' ); ?></h2>
                </div>
            </div>

            <?php echo self::render_ledger( $ledger, $unit_type ); ?>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    private static function render_reservation_links(
        array $links,
        string $unit
    ): string {
        if ( empty( $links ) ) {
            return '<div class="gfcb-account-empty"><p>'
                . esc_html__(
                    'هنوز رزروی از این اعتبار استفاده نکرده است.',
                    'gfcb'
                )
                . '</p></div>';
        }

        ob_start();
        ?>
        <div class="gfcb-account-credit-reservations">
            <?php foreach ( $links as $link ) : ?>
                <?php
                $reservation = GFCB_Reservation::get(
                    (int) $link->reservation_id
                );

                if ( ! $reservation ) {
                    continue;
                }

                $booking_number = trim(
                    (string) (
                        $reservation->booking_number
                        ?? $reservation->tracking_code
                        ?? ''
                    )
                );

                if ( $booking_number === '' ) {
                    $booking_number = '#'
                        . (int) $reservation->id;
                }
                ?>
                <a
                    href="<?php
                    echo esc_url(
                        GFCB_Account_Shortcode::account_url(
                            'reservations',
                            [
                                'gfcb_view' => (int) $reservation->id,
                            ]
                        )
                    );
                    ?>"
                >
                    <span>
                        <strong><?php echo esc_html( $booking_number ); ?></strong>
                        <small><?php echo esc_html( self::status_label( (string) $link->status ) ); ?></small>
                    </span>

                    <span>
                        <?php
                        echo esc_html(
                            self::format_value(
                                (float) $link->quantity,
                                $unit
                            )
                        );
                        ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private static function render_ledger(
        array $ledger,
        string $unit
    ): string {
        if ( empty( $ledger ) ) {
            return '<div class="gfcb-account-empty"><p>'
                . esc_html__(
                    'تاریخچه‌ای برای این اعتبار وجود ندارد.',
                    'gfcb'
                )
                . '</p></div>';
        }

        ob_start();
        ?>
        <div class="gfcb-wallet-transaction-list">
            <?php foreach ( $ledger as $entry ) : ?>
                <article class="gfcb-wallet-transaction">
                    <span class="gfcb-wallet-transaction-icon">
                        <span class="dashicons dashicons-awards"></span>
                    </span>

                    <span class="gfcb-wallet-transaction-copy">
                        <strong>
                            <?php echo esc_html( self::event_label( (string) $entry->event_type ) ); ?>
                        </strong>

                        <small>
                            <?php echo esc_html( self::datetime( (string) $entry->created_at ) ); ?>
                        </small>
                    </span>

                    <span class="gfcb-wallet-transaction-amount">
                        <?php
                        $value = $unit === GFCB_User_Credits::UNIT_AMOUNT
                            ? (float) $entry->amount
                            : (float) $entry->quantity;

                        echo esc_html(
                            self::format_value(
                                $value,
                                $unit
                            )
                        );
                        ?>
                    </span>
                </article>
            <?php endforeach; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private static function summary_card(
        string $label,
        string $value,
        string $kind = 'total'
    ): string {
        $variants = [
            'total' => [
                'wallet',
                'is-info',
                'اعتبار تخصیص‌یافته',
            ],
            'used' => [
                'yes-alt',
                'is-info',
                'مصرف نهایی ثبت‌شده',
            ],
            'held' => [
                'clock',
                'is-warning',
                'اعتبار نگه‌داشته‌شده برای رزروها',
            ],
            'remaining' => [
                'money-alt',
                'is-success',
                'مانده پس از کسر مصرف و رزرو',
            ],
        ];

        [ $icon, $tone, $hint ] = $variants[ $kind ]
            ?? $variants['total'];

        return sprintf(
            '<article class="gfcb-wallet-balance-card gfcb-account-credit-stat %3$s">'
                . '<span class="dashicons dashicons-%4$s" aria-hidden="true"></span>'
                . '<div><small>%1$s</small><strong>%2$s</strong><em>%5$s</em></div>'
                . '</article>',
            esc_html( $label ),
            esc_html( $value ),
            esc_attr( $tone ),
            esc_attr( $icon ),
            esc_html( $hint )
        );
    }

    private static function format_value(
        float $value,
        string $unit
    ): string {
        return GFCB_User_Credits::format_quantity(
            $value,
            $unit
        );
    }

    private static function status_label(
        string $status
    ): string {
        $labels = [
            GFCB_User_Credits::STATUS_ACTIVE   => 'فعال',
            GFCB_User_Credits::STATUS_DISABLED => 'غیرفعال',
            GFCB_User_Credits::STATUS_EXPIRED  => 'منقضی‌شده',
            GFCB_User_Credits::LINK_HELD           => 'رزروشده',
            GFCB_User_Credits::LINK_COMMITTED      => 'مصرف‌شده',
            GFCB_User_Credits::LINK_RELEASED       => 'آزادشده',
            GFCB_User_Credits::LINK_PARTIAL_REFUND => 'بخشی بازگشته',
            GFCB_User_Credits::LINK_REFUNDED       => 'بازگشته',
        ];

        return $labels[ $status ]
            ?? $status;
    }

    private static function event_label(
        string $event
    ): string {
        $labels = [
            GFCB_User_Credits::EVENT_GRANT    => 'اعطای اعتبار',
            GFCB_User_Credits::EVENT_HOLD     => 'رزرو اعتبار',
            GFCB_User_Credits::EVENT_COMMIT   => 'مصرف نهایی',
            GFCB_User_Credits::EVENT_RELEASE  => 'آزادسازی',
            GFCB_User_Credits::EVENT_REFUND => 'بازگشت اعتبار',
            GFCB_User_Credits::EVENT_RESCHEDULE_INCREASE => 'افزایش مصرف در تغییر زمان',
            GFCB_User_Credits::EVENT_RESCHEDULE_RELEASE => 'آزادسازی در تغییر زمان',
            GFCB_User_Credits::EVENT_INCREASE => 'افزایش اعتبار',
            GFCB_User_Credits::EVENT_DECREASE => 'کاهش اعتبار',
            GFCB_User_Credits::EVENT_DISABLE  => 'غیرفعال‌سازی',
            GFCB_User_Credits::EVENT_EXPIRE   => 'انقضا',
        ];

        return $labels[ $event ]
            ?? $event;
    }

    private static function expiry_label(
        $expires_at
    ): string {
        if ( empty( $expires_at ) ) {
            return __(
                'بدون تاریخ انقضا',
                'gfcb'
            );
        }

        return sprintf(
            __(
                'انقضا: %s',
                'gfcb'
            ),
            self::date_label(
                $expires_at
            )
        );
    }

    private static function date_label(
        $value
    ): string {
        if ( empty( $value ) ) {
            return __(
                'بدون محدودیت',
                'gfcb'
            );
        }

        return class_exists(
            'GFCB_Account_Date'
        )
            ? GFCB_Account_Date::date(
                (string) $value
            )
            : (string) $value;
    }

    private static function datetime(
        string $value
    ): string {
        return class_exists(
            'GFCB_Account_Date'
        )
            ? GFCB_Account_Date::datetime(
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