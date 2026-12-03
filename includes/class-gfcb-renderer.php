<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Renderer {

    public static function render( object $cal ): string {
        $allowed_types = [
            'daily',
            'hourly',
            'weekly',
            'monthly',
        ];

        $type = in_array(
            $cal->type ?? 'daily',
            $allowed_types,
            true
        ) ? (string) $cal->type : 'daily';

        if (
            $type === 'weekly'
            || $type === 'monthly'
        ) {
            $calendar_step = self::render_period_step(
                $cal,
                $type
            );

            $mode = 'period';
        } elseif ( $type === 'hourly' ) {
            $calendar_step = self::render_hourly_step( $cal );
            $mode          = 'hourly';
        } else {
            $calendar_step = self::render_daily_step( $cal );
            $mode          = 'daily';
        }

        /*
         * enqueue در زمان render شورتکد انجام می‌شود.
         * چون scriptها در footer هستند، قبل از wp_footer ثبت خواهند شد.
         */
        if ( function_exists( 'gfcb_enqueue_front_widget' ) ) {
            gfcb_enqueue_front_widget( $mode );
        }

        $attrs   = self::root_attrs( $cal, $type );
        $confirm = self::confirm_step( $cal );

        // کلاس مخصوص نوع تقویم — لازم برای اعمال CSS چیدمان (به‌ویژه ساعتی و دوره‌ای).
        $mode_class = '';
        if ( $mode === 'hourly' ) {
            $mode_class = ' gfcb-widget-hourly';
        } elseif ( $mode === 'period' ) {
            $mode_class = ' gfcb-widget-period';
        }

        $all_fields = GFCB_Custom_Fields::get_for_calendar( (int) $cal->id );

        // سوییچ فعال‌سازی فیلدهای مشتری: خاموش = بدون هیچ فیلد و مرحله‌ی اطلاعات.
        $extra_ff       = GFCB_DB::get_extra_settings( (int) $cal->id );
        $fields_enabled = ! empty( $extra_ff['fields_enabled'] );
        if ( ! $fields_enabled ) {
            $all_fields = [];
        }

        $has_calendar_field = false;
        foreach ( $all_fields as $f ) {
            if ( ( $f['type'] ?? '' ) === 'calendar' ) { $has_calendar_field = true; break; }
        }

        if ( $has_calendar_field ) {
            [ $ordered, $steps ] = self::build_paged_layout( $cal, $all_fields, $calendar_step );
        } elseif ( ! $fields_enabled || empty( $all_fields ) ) {
            // فیلدها خاموش یا خالی: فقط انتخاب واحد + تأیید/پرداخت.
            $ordered = $calendar_step;
            $steps   = [ [ 'name' => 'calendar', 'label' => 'انتخاب زمان' ] ];
        } else {
            // فیلدها روشن ولی بدون شکست صفحه: اطلاعات بعد از تقویم.
            $info_step = self::render_info_step_html( GFCB_Custom_Fields::render_subset( (int) $cal->id, $all_fields ), 'info', 'مشخصات فردی', 'لطفاً اطلاعات خود را وارد کنید', true, true );
            $ordered   = $calendar_step . $info_step;
            $steps     = [ [ 'name' => 'calendar', 'label' => 'انتخاب زمان' ], [ 'name' => 'info', 'label' => 'مشخصات فردی' ] ];
        }

        $steps[] = [ 'name' => 'confirm', 'label' => 'تأیید و پرداخت' ];

        $stepbar = self::stepbar( $steps );

        ob_start();
        ?>
        <div class="gfcb-widget<?php echo esc_attr( $mode_class ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>" data-form-mode="pages" <?php echo $attrs; ?>>
            <?php echo $stepbar; ?>
            <?php echo $ordered; ?>
            <?php echo $confirm; ?>
            <?php echo self::footer( $cal ); ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function build_paged_layout(
        object $cal,
        array $all_fields,
        string $calendar_step
    ): array {
        $pages = [ [] ];

        foreach ( $all_fields as $field ) {
            if (
                ( $field['type'] ?? 'text' ) === 'page_break'
            ) {
                $pages[] = [];
            } else {
                $pages[ count( $pages ) - 1 ][] = $field;
            }
        }

        $html = '';
        $steps = [];
        $page_index = 0;

        foreach ( $pages as $page_fields ) {
            if ( empty( $page_fields ) ) {
                continue;
            }

            $page_index++;
            $name = 'page_' . $page_index;
            $has_calendar = false;

            foreach ( $page_fields as $field ) {
                if (
                    ( $field['type'] ?? '' ) === 'calendar'
                ) {
                    $has_calendar = true;
                    break;
                }
            }

            if ( ! $has_calendar ) {
                $fields_html = GFCB_Custom_Fields::render_subset(
                    (int) $cal->id,
                    $page_fields
                );

                $html .= self::render_info_step_html(
                    $fields_html,
                    $name,
                    'مشخصات',
                    'اطلاعات این مرحله را وارد کنید',
                    $page_index !== 1,
                    true
                );

                $steps[] = [
                    'name' => $name,
                    'label' => 'مشخصات',
                ];

                continue;
            }

            $before = [];
            $after = [];
            $seen_calendar = false;

            foreach ( $page_fields as $field ) {
                if (
                    ( $field['type'] ?? '' ) === 'calendar'
                ) {
                    $seen_calendar = true;
                    continue;
                }

                if ( $seen_calendar ) {
                    $after[] = $field;
                } else {
                    $before[] = $field;
                }
            }

            $before_html = GFCB_Custom_Fields::render_subset(
                (int) $cal->id,
                $before
            );

            $after_html = GFCB_Custom_Fields::render_subset(
                (int) $cal->id,
                $after
            );

            $calendar_html = $calendar_step;

            if ( $after_html !== '' ) {
                $calendar_html = str_replace(
                    '<div class="gfcb-step-nav">',
                    '<div class="gfcb-page-fields gfcb-page-after">'
                        . $after_html
                        . '</div><div class="gfcb-step-nav">',
                    $calendar_html
                );
            }

            $html .= str_replace(
                '<div class="gfcb-step gfcb-step-calendar active">',
                '<div class="gfcb-step gfcb-step-calendar active" data-step-name="'
                    . esc_attr( $name )
                    . '">'
                    . (
                        $before_html !== ''
                            ? '<div class="gfcb-page-fields gfcb-page-before">'
                                . $before_html
                                . '</div>'
                            : ''
                    ),
                $calendar_html
            );

            $steps[] = [
                'name' => $name,
                'label' => 'انتخاب زمان',
            ];
        }

        return [ $html, $steps ];
    }

    private static function root_attrs( object $cal, string $type ): string {
        [ $jy, $jm ] = GFCB_Jalali::today_jalali();
        $enable_coupon = ! isset( $cal->enable_coupon ) || (string) $cal->enable_coupon !== '0';

        $extra = '';
        if ( $type === 'weekly' || $type === 'monthly' ) {
            $extra = ' data-period-type="' . esc_attr( $type ) . '"';
        }

        if ( $type === 'daily' ) {
            $display_extra = GFCB_DB::get_extra_settings( (int) $cal->id );

            $show_prices = ! array_key_exists(
                'daily_show_prices',
                $display_extra
            ) || ! empty( $display_extra['daily_show_prices'] );

            $extra .= ' data-show-prices="'
                . ( $show_prices ? '1' : '0' )
                . '"';
        }

        return 'data-calendar-id="' . esc_attr( (int) $cal->id ) . '" '
             . 'data-jy="' . esc_attr( $jy ) . '" '
             . 'data-jm="' . esc_attr( $jm ) . '" '
             . 'data-coupon-enabled="' . ( $enable_coupon ? '1' : '0' ) . '" '
             . 'data-discount-rules="' . esc_attr( $cal->discount_rules ?? '' ) . '"'
             . $extra;
    }

    private static function stepbar( array $steps ): string {
        ob_start();
        echo '<div class="gfcb-stepbar">';
        $i = 1;
        foreach ( $steps as $s ) {
            $name  = is_array( $s ) ? ( $s['name'] ?? '' ) : $s;
            $label = is_array( $s ) ? ( $s['label'] ?? $name ) : $s;
            $active = $i === 1 ? ' active' : '';
            echo '<div class="gfcb-stepbar-item' . $active . '" data-step-index="' . $i . '" data-step-name="' . esc_attr( $name ) . '">';
            echo '<span class="gfcb-stepbar-num">' . $i . '</span>';
            echo '<span class="gfcb-stepbar-label">' . esc_html( $label ) . '</span>';
            echo '</div>';
            $i++;
        }
        echo '</div>';
        return ob_get_clean();
    }

    private static function render_info_step_html( string $fields_html, string $step_name, string $title, string $subtitle, bool $show_back, bool $show_next ): string {
        ob_start();
        ?>
        <div class="gfcb-step gfcb-step-info" data-step-name="<?php echo esc_attr( $step_name ); ?>">
            <div class="gfcb-head">
                <div class="gfcb-head-text">
                    <div class="gfcb-head-title"><?php echo esc_html( $title ); ?></div>
                    <div class="gfcb-head-sub"><?php echo esc_html( $subtitle ); ?></div>
                </div>
            </div>

            <?php echo $fields_html; ?>

            <div class="gfcb-msg gfcb-msg-info"></div>
            <div class="gfcb-step-nav">
                <button type="button" class="gfcb-info-back<?php echo $show_back ? '' : ' gfcb-hidden'; ?>">‹ بازگشت</button>
                <button type="button" class="gfcb-info-next">مرحله بعد ›</button>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function footer( object $cal ): string {
        return '<input type="hidden" class="gfcb-input" name="gfcb_booking_data" value="">'
             . '<input type="hidden" name="gfcb_calendar_id" value="' . esc_attr( (int) $cal->id ) . '">';
    }



    private static function front_note( object $cal ): string {
        $extra = GFCB_DB::get_extra_settings( (int) $cal->id );
        $note = trim( (string) ( $extra['front_note'] ?? '' ) );

        if ( $note === '' ) {
            return '';
        }

        return '<aside class="gfcb-calendar-note" aria-label="توضیحات تقویم">'
            . nl2br( esc_html( $note ) )
            . '</aside>';
    }

    private static function render_daily_step( object $cal ): string {
        ob_start();
        $title = esc_html( $cal->name ?? 'انتخاب تاریخ رزرو' );
        ?>
        <div class="gfcb-step gfcb-step-calendar active">
            <div class="gfcb-head"><div class="gfcb-head-text"><div class="gfcb-head-title"><?php echo $title; ?></div></div></div>
            <div class="gfcb-persons"><span class="gfcb-persons-label">تعداد افراد</span>
                <div class="gfcb-stepper"><button type="button" class="gfcb-minus">−</button><span class="gfcb-qty">۱</span><button type="button" class="gfcb-plus">+</button></div></div>
            <div class="gfcb-tier-select" style="display:none;"><label class="gfcb-tier-select-label">انتخاب پله</label><select class="gfcb-tier-picker"></select></div>
            <div class="gfcb-default-price">قیمت هر روز: <b class="gfcb-dp">—</b></div>
            <?php echo self::front_note( $cal ); ?>
            <div class="gfcb-discount-hint gfcb-hidden"></div>
            <div class="gfcb-navbar"><button type="button" class="gfcb-prev">‹</button><div class="gfcb-month">…</div><button type="button" class="gfcb-next">›</button></div>
            <div class="gfcb-weekdays"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>
            <div class="gfcb-grid"><div class="gfcb-loading">در حال بارگذاری…</div></div>
            <div class="gfcb-custom-prices" style="display:none;"></div>
            <div class="gfcb-progress" style="display:none;"></div>
            <div class="gfcb-msg"></div>
            <div class="gfcb-step-nav">
                <button type="button" class="gfcb-cal-back gfcb-hidden">‹ بازگشت</button>
                <button type="button" class="gfcb-next-step disabled">مرحله بعد ›</button>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function render_hourly_step( object $cal ): string {
        ob_start();
        $title = esc_html( $cal->name ?? 'انتخاب ساعت رزرو' );
        ?>
        <div class="gfcb-step gfcb-step-calendar active">
            <div class="gfcb-head"><div class="gfcb-head-text"><div class="gfcb-head-title"><?php echo $title; ?></div></div></div>
            <div class="gfcb-persons"><span class="gfcb-persons-label">تعداد افراد</span>
                <div class="gfcb-stepper"><button type="button" class="gfcb-minus">−</button><span class="gfcb-qty">۱</span><button type="button" class="gfcb-plus">+</button></div></div>
            <div class="gfcb-tier-select" style="display:none;"><label class="gfcb-tier-select-label">انتخاب پله</label><select class="gfcb-tier-picker"></select></div>
            <?php


            $hourly_unit_label = (
                (int) ( $cal->slot_minutes ?? 60 ) === 30
            )
                ? 'قیمت هر نیم ساعت:'
                : 'قیمت هر ساعت:';
            ?>

            <div class="gfcb-default-price">
                <?php echo esc_html( $hourly_unit_label ); ?>
                <b class="gfcb-dp">—</b>
            </div>

            <?php echo self::front_note( $cal ); ?>
            <div class="gfcb-discount-hint gfcb-hidden"></div>

            <div class="gfcb-hourly">
                <div class="gfcb-week-nav">
                    <button type="button" class="gfcb-prev-week" aria-label="هفته قبل">‹</button>
                    <div class="gfcb-week-chip"><span class="gfcb-week-label">…</span></div>
                    <button type="button" class="gfcb-next-week" aria-label="هفته بعد">›</button>
                </div>
                <div class="gfcb-cal gfcb-cal-vertical">
                    <div class="gfcb-day-strip"></div>
                    <div class="gfcb-hour-list"><div class="gfcb-slot-loading">در حال بارگذاری…</div></div>
                </div>
                <div class="gfcb-sel-summary" style="display:none;">
                    <div
                        class="gfcb-sel-count"
                        role="status"
                        aria-live="polite"
                        aria-atomic="true"
                    ></div>
                </div>
            </div>

            <div class="gfcb-custom-prices" style="display:none;"></div>

            <div class="gfcb-progress" style="display:none;"></div>
            <div class="gfcb-msg"></div>
            <div class="gfcb-step-nav">
                <button type="button" class="gfcb-cal-back gfcb-hidden">‹ بازگشت</button>
                <button type="button" class="gfcb-next-step disabled">مرحله بعد ›</button>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function render_period_step( object $cal, string $type ): string {
        ob_start();
        $title = esc_html( $cal->name ?? ( $type === 'weekly' ? 'انتخاب هفته رزرو' : 'انتخاب ماه رزرو' ) );
        ?>
        <div class="gfcb-step gfcb-step-calendar active">
            <div class="gfcb-head"><div class="gfcb-head-text"><div class="gfcb-head-title"><?php echo $title; ?></div></div></div>

            <!-- تعداد افراد: فقط در حالت قیمت ثابت استفاده می‌شود -->
            <div class="gfcb-persons gfcb-period-persons">
                <span class="gfcb-persons-label">تعداد افراد</span>
                <div class="gfcb-stepper">
                    <button type="button" class="gfcb-minus">−</button>
                    <span class="gfcb-qty">۱</span>
                    <button type="button" class="gfcb-plus">+</button>
                </div>
            </div>

            <!-- انتخابگر پله: فقط در حالت قیمت پله‌ای استفاده می‌شود -->
            <div class="gfcb-tier-select">
                <label class="gfcb-tier-select-label">انتخاب پله</label>
                <select class="gfcb-tier-picker"></select>
            </div>

            <div class="gfcb-default-price">
                <?php echo $type === 'weekly' ? 'قیمت هر هفته:' : 'قیمت هر ماه:'; ?>
                <b class="gfcb-dp">—</b>
            </div>

            <?php echo self::front_note( $cal ); ?>
            <div class="gfcb-discount-hint gfcb-hidden"></div>

            <div class="gfcb-navbar gfcb-period-nav" style="display:none;">
                <button type="button" class="gfcb-prev gfcb-period-prev">‹</button>
                <div class="gfcb-month gfcb-period-month">…</div>
                <button type="button" class="gfcb-next gfcb-period-next">›</button>
            </div>

            <div class="gfcb-period-list"><div class="gfcb-slot-loading">در حال بارگذاری…</div></div>

            <div class="gfcb-custom-prices" style="display:none;"></div>

            <div class="gfcb-tools">
                <button type="button" class="gfcb-clearall">پاک‌کردن انتخاب</button>
            </div>

            <div class="gfcb-progress" style="display:none;"></div>
            <div class="gfcb-msg"></div>
            <div class="gfcb-step-nav">
                <button type="button" class="gfcb-cal-back gfcb-hidden">‹ بازگشت</button>
                <button type="button" class="gfcb-next-step disabled">مرحله بعد ›</button>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function confirm_step( object $cal ): string {
        $enable_coupon = ! isset( $cal->enable_coupon )
            || (string) $cal->enable_coupon !== '0';

        $available_credits = [];
        $wallet_balance = 0.0;

        if (
            is_user_logged_in()
            && class_exists( 'GFCB_Wallet' )
        ) {
            $wallet_summary = GFCB_Wallet::balance(
                get_current_user_id()
            );

            $wallet_balance = max(
                0,
                (float) (
                    $wallet_summary['available'] ?? 0
                )
            );
        }

        if (
            is_user_logged_in()
            && class_exists( 'GFCB_Credit_Pricing' )
        ) {
            $available_credits = GFCB_Credit_Pricing::available_for_user(
                get_current_user_id(),
                (int) $cal->id
            );
        }

        ob_start();
        ?>
        <div class="gfcb-step gfcb-step-confirm">
            <div class="gfcb-head"><div class="gfcb-head-text"><div class="gfcb-head-title">تأیید سفارش</div></div></div>
            <?php if ( $enable_coupon ) : ?>
            <div class="gfcb-coupon"><label class="gfcb-coupon-label">کد تخفیف دارید؟</label>
                <div class="gfcb-coupon-box"><input type="text" class="gfcb-coupon-input" placeholder="کد تخفیف را وارد کنید" autocomplete="off"><button type="button" class="gfcb-coupon-apply">اعمال</button></div>
                <div class="gfcb-coupon-applied"><span>کد اعمال‌شده: <span class="code"></span></span><button type="button" class="gfcb-coupon-clear">حذف کد</button></div>
                <div class="gfcb-coupon-msg"></div></div>
            <?php endif; ?>

            <?php
            $has_credit = ! empty( $available_credits );
            $has_wallet = $wallet_balance > 0;
            ?>

            <?php if ( is_user_logged_in() && ( $has_credit || $has_wallet ) ) : ?>
                <?php
                $credit_select_id = wp_unique_id(
                    'gfcb-credit-' . (int) $cal->id . '-'
                );

                $credit_panel_id = $credit_select_id . '-panel';
                ?>

                <section
                    class="gfcb-funding-panel"
                    aria-label="منابع پرداخت"
                >
                    <div class="gfcb-funding-head">
                        <strong>منابع پرداخت</strong>
                    </div>

                    <div class="gfcb-funding-options">
                        <?php if ( $has_credit ) : ?>
                            <label class="gfcb-funding-option">
                                <input
                                    type="checkbox"
                                    class="gfcb-funding-switch gfcb-use-credit"
                                    role="switch"
                                    aria-controls="<?php echo esc_attr( $credit_panel_id ); ?>"
                                    aria-expanded="false"
                                >

                                <span>
                                    <strong>اعتبار اختصاصی</strong>

                                    <small class="gfcb-funding-caption">
                                        <?php
                                        echo esc_html(
                                            number_format_i18n(
                                                count( $available_credits )
                                            )
                                        );
                                        ?>
                                        اعتبار قابل استفاده
                                    </small>
                                </span>
                            </label>
                        <?php endif; ?>

                        <?php if ( $has_wallet ) : ?>
                            <label class="gfcb-funding-option gfcb-wallet-payment-option">
                                <input
                                    type="checkbox"
                                    class="gfcb-funding-switch gfcb-use-wallet"
                                    role="switch"
                                    value="1"
                                    data-wallet-balance="<?php echo esc_attr( number_format( $wallet_balance, 2, '.', '' ) ); ?>"
                                >

                                <span>
                                    <strong>کیف پول</strong>

                                    <small
                                        class="gfcb-funding-caption"
                                        title="<?php echo esc_attr( number_format_i18n( $wallet_balance ) . ' تومان' ); ?>"
                                    >
                                        <bdi dir="ltr"><?php
                                            echo esc_html(
                                                number_format_i18n(
                                                    $wallet_balance
                                                )
                                            );
                                        ?></bdi>
                                        تومان
                                    </small>
                                </span>
                            </label>
                        <?php endif; ?>
                    </div>

                    <?php if ( $has_credit ) : ?>
                        <div
                            class="gfcb-credit-message"
                            role="status"
                            aria-live="polite"
                        ></div>

                        <div
                            id="<?php echo esc_attr( $credit_panel_id ); ?>"
                            class="gfcb-credit-selector gfcb-hidden"
                            data-credit-count="<?php echo esc_attr( count( $available_credits ) ); ?>"
                        >
                            <?php if ( count( $available_credits ) > 1 ) : ?>
                                <label
                                    class="gfcb-credit-label"
                                    for="<?php echo esc_attr( $credit_select_id ); ?>"
                                >
                                    انتخاب اعتبار
                                </label>
                            <?php endif; ?>

                            <select
                                id="<?php echo esc_attr( $credit_select_id ); ?>"
                                class="gfcb-credit-select<?php echo count( $available_credits ) === 1 ? ' gfcb-hidden' : ''; ?>"
                            >
                                <?php foreach ( $available_credits as $credit ) : ?>
                                    <?php
                                    $available = GFCB_User_Credits::available(
                                        $credit
                                    );

                                    $unit_type = (string) $credit->unit_type;

                                    $remaining = $unit_type
                                        === GFCB_User_Credits::UNIT_AMOUNT
                                            ? (float) $available['amount']
                                            : (float) $available['quantity'];
                                    ?>

                                    <option value="<?php echo esc_attr( (int) $credit->id ); ?>">
                                        <?php
                                        echo esc_html(
                                            (string) $credit->title
                                            . ' — مانده '
                                            . GFCB_User_Credits::format_quantity(
                                                $remaining,
                                                $unit_type
                                            )
                                        );
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <div class="gfcb-credit-allocation gfcb-hidden"></div>
                        </div>
                    <?php endif; ?>

                    <p class="gfcb-funding-help">
                        فقط باقی‌مانده از درگاه پرداخت می‌شود.
                    </p>
                </section>
            <?php endif; ?>

            <div class="gfcb-addons-box" style="display:none;"></div>
            <div class="gfcb-summary">
                <div class="gfcb-preview-title">پیش‌نمایش سفارش شما</div>
                <div class="gfcb-preview-days"></div>
                <div class="gfcb-row"><span>جمع جزء</span><b class="gfcb-sub">۰</b></div>
                <div class="gfcb-row gfcb-disc-row gfcb-hidden"><span class="gfcb-disc-label">تخفیف</span><b class="gfcb-disc">۰</b></div>
                <div class="gfcb-row gfcb-coupon-row gfcb-hidden"><span class="gfcb-coupon-row-label">کد تخفیف</span><b class="gfcb-coupon-amt">۰</b></div>
                <div class="gfcb-row gfcb-credit-row gfcb-hidden"><span>اعتبار اختصاصی</span><b class="gfcb-credit-amt">۰</b></div>
                <div class="gfcb-row gfcb-fields-row gfcb-hidden"><span>هزینه‌ی گزینه‌ها</span><b class="gfcb-fields-amt">۰</b></div>
                <div class="gfcb-row gfcb-addon-row gfcb-hidden"><span>افزودنی‌ها</span><b class="gfcb-addon-amt">۰</b></div>
                <div class="gfcb-row gfcb-tax-row gfcb-hidden"><span class="gfcb-tax-row-label">مالیات</span><b class="gfcb-tax-amt">۰</b></div>
                <div class="gfcb-row gfcb-wallet-row gfcb-hidden"><span>پرداخت از کیف پول</span><b class="gfcb-wallet-amt">۰</b></div>
                <div class="gfcb-row gfcb-total-row">
                    <svg
                        class="gfcb-total-orbit"
                        aria-hidden="true"
                        focusable="false"
                    >
                        <rect
                            width="100%"
                            height="100%"
                            rx="12"
                            pathLength="100"
                        ></rect>
                    </svg>

                    <span>مبلغ نهایی</span>

                    <b
                        class="gfcb-total"
                        aria-live="polite"
                        aria-atomic="true"
                    >۰</b>
                </div>
            </div>

            <?php
            $policy_settings = get_option(
                'gfcb_contact_settings',
                []
            );

            $policy_settings = is_array(
                $policy_settings
            )
                ? $policy_settings
                : [];

            $show_policy = ! isset(
                $policy_settings['show_policy_booking']
            )
                || ! empty(
                    $policy_settings['show_policy_booking']
                );

            $policy_title = sanitize_text_field(
                $policy_settings['cancellation_policy_title']
                ?? 'شرایط لغو و بازپرداخت'
            );

            $policy_text = GFCB_Refund_Policy::description(
                (int) $cal->id
            );
            ?>

            <?php if ( $show_policy && $policy_text !== '' ) : ?>
                <div class="gfcb-booking-policy">
                    <span class="gfcb-booking-policy-icon" aria-hidden="true">!</span>

                    <div>
                        <strong><?php echo esc_html( $policy_title ); ?></strong>

                        <p>
                            <?php
                            echo nl2br(
                                esc_html(
                                    $policy_text
                                )
                            );
                            ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <div class="gfcb-msg gfcb-msg-2"></div>

            <div class="gfcb-step-nav"><button type="button" class="gfcb-back-step">‹ بازگشت</button>
                <button type="button" class="gfcb-pay-btn"><span class="gfcb-pay-label">پرداخت و ثبت رزرو</span></button></div>
        </div>
        <?php
        return ob_get_clean();
    }
}