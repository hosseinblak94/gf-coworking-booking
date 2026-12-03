<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * پیش‌نمایش و اعمال تغییر زمان رزرو.
 *
 * تغییر موجودی و تسویه کیف پول از سرویس‌های مرکزی انجام می‌شوند.
 */
class GFCB_Admin_Reschedule_Preview {

    const ACTION        = 'gfcb_reschedule_preview';
    const COMMIT_ACTION = 'gfcb_reschedule_commit';
    const TRANSIENT_TTL = 15 * MINUTE_IN_SECONDS;

    private static function ticket_context(
        object $reservation,
        int $requested_ticket_id
    ): array|WP_Error {
        $ticket = GFCB_Tickets::resolve_order_request(
            $reservation,
            'order_change',
            $requested_ticket_id
        );

        if ( is_wp_error( $ticket ) ) {
            return $ticket;
        }

        return [
            'ticket_id' => (int) ( $ticket->id ?? 0 ),
            'ticket_version' => (int) ( $ticket->row_version ?? 0 ),
        ];
    }

    private static function money_number(
        float $amount
    ): string {
        if ( ! is_finite( $amount ) ) {
            return 'نامعتبر';
        }

        $amount = round( $amount, 2 );

        return number_format_i18n(
            $amount,
            floor( $amount ) === $amount ? 0 : 2
        );
    }

    private static function target_pricing_hash(
        object $reservation,
        string $calendar_type,
        array $pricing
    ): string|WP_Error {
        $values = [];

        foreach (
            [
                'items', 'price_mode', 'qty', 'users',
                'days_count', 'slots_count', 'periods_count',
                'slot_minutes', 'duration_minutes', 'hours_count',
                'subtotal', 'pre_tax_total',
                'time_discount_amount', 'time_discount_items',
                'time_discount_revision', 'time_discount_active',
                'discount_percent', 'discount_amount',
                'coupon_code', 'coupon_valid', 'coupon_amount',
                'addon_items', 'addons_total',
                'fields_total', 'fields_tax_amount',
                'tax_enabled', 'tax_percent', 'tax_amount',
                'credit_discount', '_credit_reschedule',
                'total', 'amount',
            ]
            as $key
        ) {
            $values[ $key ] = $pricing[ $key ] ?? null;
        }

        $json = wp_json_encode(
            [
                'schema' => 1,
                'purpose' => 'gfcb_reschedule_pricing',
                'reservation_id' => (int) $reservation->id,
                'calendar_id' => (int) $reservation->calendar_id,
                'calendar_type' => $calendar_type,
                'user_id' => (int) $reservation->user_id,
                'users_count' => (int) $reservation->users_count,
                'tier_index' => $reservation->tier_index,
                'coupon_id' => (int) $reservation->coupon_id,
                'currency' => (string) $reservation->currency,
                'pricing' => $values,
            ]
        );

        if ( ! is_string( $json ) ) {
            return new WP_Error(
                'reschedule_pricing_hash_failed',
                'ساخت اثرانگشت قیمت مقصد ناموفق بود.'
            );
        }

        return hash( 'sha256', $json );
    }

    public static function init(): void {
        add_action(
            'admin_post_' . self::ACTION,
            [
                __CLASS__,
                'handle',
            ]
        );

        add_action(
            'admin_post_' . self::COMMIT_ACTION,
            [
                __CLASS__,
                'handle_commit',
            ]
        );
    }

    public static function render(
        object $reservation,
        ?object $calendar
    ): void {
        if (
            ! current_user_can(
                'manage_options'
            )
            || ! $calendar
        ) {
            return;
        }
        
        if (
            ! GFCB_Order_Status::holds_inventory(
                (string) $reservation->status
            )
        ) {
            return;
        }

        $reservation_id = (int) $reservation->id;

        $raw_ticket_id = $_GET['gfcb_change_ticket'] ?? '0';

        if (
            ! is_string( $raw_ticket_id )
            || ! preg_match(
                '/^(?:0|[1-9][0-9]{0,18})$/D',
                $raw_ticket_id
            )
        ) {
            echo '<div class="notice notice-error inline"><p>شناسه پرونده تغییر معتبر نیست.</p></div>';
            return;
        }

        $ticket_context = self::ticket_context(
            $reservation,
            absint( $raw_ticket_id )
        );

        if ( is_wp_error( $ticket_context ) ) {
            echo '<div class="notice notice-error inline"><p>'
                . esc_html( $ticket_context->get_error_message() )
                . '</p></div>';

            if (
                ( $_GET['gfcb_reschedule_applied'] ?? '' )
                === '1'
            ) {
                echo '<p class="description">این پرونده برای عملیات جدید در دسترس نیست؛ نتیجه عملیات قبلی را در اطلاعات فعلی سفارش و دفتر کیف پول بررسی کنید و عملیات مالی را بی‌بررسی تکرار نکنید.</p>';
            }

            return;
        }

        $preview = get_transient(
            self::transient_key(
                $reservation_id
            )
        );

        $preview_stale = is_array( $preview )
            && (
                ( $preview['ticket_id'] ?? null )
                    !== $ticket_context['ticket_id']
                || ( $preview['ticket_version'] ?? null )
                    !== $ticket_context['ticket_version']
            );

        if ( $preview_stale ) {
            $preview = null;
        }

        $calendar_type = sanitize_key(
            (string) (
                $calendar->type
                ?? ''
            )
        );
        
        if ( function_exists( 'gfcb_enqueue_front_widget' ) ) {
            gfcb_enqueue_front_widget(
                in_array(
                    $calendar_type,
                    [
                        'weekly',
                        'monthly',
                    ],
                    true
                )
                    ? 'period'
                    : (
                        $calendar_type === 'hourly'
                            ? 'hourly'
                            : 'daily'
                    )
            );
        }

        echo '<section id="gfcb-reschedule-'
            . (int) $reservation_id
            . '" class="gfcb-sidebar-card gfcb-reschedule-preview-card">';

        echo '<div class="gfcb-sidebar-card-head">';
        echo '<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>';
        echo '<h2>تغییر زمان رزرو</h2>';
        echo '</div>';

        echo '<p class="gfcb-reschedule-preview-description">';
        echo 'ابتدا تاریخ یا ساعت جدید را بررسی کنید. پیش‌نمایش تغییری در سفارش یا کیف پول ایجاد نمی‌کند؛ اجرا فقط پس از تأیید نهایی انجام می‌شود.';
        echo '</p>';

        if ( $ticket_context['ticket_id'] > 0 ) {
            $ticket_url = add_query_arg(
                [
                    'page' => 'gfcb-tickets',
                    'view' => $ticket_context['ticket_id'],
                ],
                admin_url( 'admin.php' )
            );

            echo '<p class="description">پرونده تغییر مرتبط: <a href="'
                . esc_url( $ticket_url )
                . '">#'
                . esc_html( (string) $ticket_context['ticket_id'] )
                . '</a></p>';
        }

        if ( $preview_stale ) {
            echo '<div class="notice notice-warning inline"><p>پرونده مرتبط یا نسخه آن تغییر کرده است؛ موجودی و قیمت را دوباره بررسی کنید.</p></div>';
        }

        if (
            ( $_GET['gfcb_reschedule_applied'] ?? '' )
            === '1'
        ) {
            echo '<div class="notice notice-success inline"><p>تغییر زمان ثبت شد؛ نتیجه تسویه را در اطلاعات سفارش و دفتر کیف پول بررسی کنید.</p></div>';

            if (
                ( $_GET['gfcb_reschedule_audit_failed'] ?? '' )
                === '1'
            ) {
                echo '<div class="notice notice-warning inline"><p>تغییر زمان انجام شد، اما ثبت یادداشت پرونده کامل نشد. عملیات مالی را دوباره اجرا نکنید؛ تیکت و لاگ را بررسی کنید.</p></div>';
            }
        }

        if ( is_array( $preview ) ) {
            self::render_result(
                $preview,
                $reservation
            );
        }

        echo '<details class="gfcb-order-action-details">';

        echo '<summary>';
        echo 'بررسی تاریخ یا ساعت جدید';
        echo '</summary>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url(
                    'admin-post.php'
                )
            )
            . '" class="gfcb-reschedule-form">';

        wp_nonce_field(
            self::ACTION . '_'
                . $reservation_id,
            'gfcb_reschedule_nonce'
        );

        echo '<input type="hidden" name="action" value="'
            . esc_attr( self::ACTION )
            . '">';

        echo '<input type="hidden" name="reservation_id" value="'
            . esc_attr( $reservation_id )
            . '">';

        echo '<input type="hidden" name="calendar_type" value="'
            . esc_attr( $calendar_type )
            . '">';

        echo '<input type="hidden" name="reschedule_ticket_id" value="'
            . esc_attr( $ticket_context['ticket_id'] )
            . '">';

        echo '<input type="hidden" name="reschedule_ticket_version" value="'
            . esc_attr( $ticket_context['ticket_version'] )
            . '">';

        echo '<div class="gfcb-reschedule-calendar-picker" data-calendar-type="'
            . esc_attr( $calendar_type )
            . '">';

        echo '<div class="gfcb-reschedule-picker-head">';
        echo '<strong>انتخاب زمان جدید از روی تقویم</strong>';
        echo '<span>همان تقویم سفارش نمایش داده می‌شود و موجودی آنلاین قابل مشاهده است.</span>';
        echo '</div>';

        echo '<button type="button" class="button button-primary gfcb-reschedule-open-modal">';
        echo '<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>';
        echo 'انتخاب زمان جدید از تقویم';
        echo '</button>';
        $selected_text = self::current_units_text(
            $reservation,
            $calendar_type
        );

        if (
            is_array( $preview )
            && ! empty( $preview['new_items'] )
            && is_array( $preview['new_items'] )
        ) {
            $preview_selected_text = self::items_payload_text(
                $preview['new_items'],
                (string) (
                    $preview['calendar_type']
                    ?? $calendar_type
                )
            );

            if ( $preview_selected_text !== '' ) {
                $selected_text = $preview_selected_text;
            }
        }

        $selected_title = (
            is_array( $preview )
            && ! empty( $preview['new_items'] )
        )
            ? 'انتخاب جدید برای بررسی:'
            : 'واحدهای فعلی سفارش:';

        echo '<div class="gfcb-reschedule-selected-summary">';
        echo '<strong class="gfcb-reschedule-selected-title">'
            . esc_html( $selected_title )
            . '</strong>';
        echo '<pre class="gfcb-reschedule-selected-text">'
            . esc_html(
                $selected_text
            )
            . '</pre>';
        echo '</div>';

        echo '<div class="gfcb-reschedule-modal" hidden>';
        echo '<div class="gfcb-reschedule-modal-backdrop"></div>';

        echo '<div class="gfcb-reschedule-modal-dialog" role="dialog" aria-modal="true" aria-label="انتخاب زمان جدید رزرو">';

        echo '<div class="gfcb-reschedule-modal-head">';
        echo '<div>';
        echo '<strong>انتخاب زمان جدید رزرو</strong>';
        echo '<span>همان تقویم سفارش نمایش داده می‌شود؛ موجودی آنلاین قابل مشاهده است.</span>';
        echo '</div>';

        echo '<button type="button" class="button gfcb-reschedule-close-modal" aria-label="بستن">×</button>';
        echo '</div>';

        echo '<div class="gfcb-reschedule-widget-shell">';

        if ( class_exists( 'GFCB_Renderer' ) ) {
            echo GFCB_Renderer::render(
                $calendar
            );
        } else {
            echo '<div class="gfcb-order-empty">Renderer تقویم در دسترس نیست.</div>';
        }

        echo '</div>';

        echo '<div class="gfcb-reschedule-modal-foot">';
        echo '<button type="button" class="button gfcb-reschedule-close-modal">انصراف</button>';
        echo '<button type="button" class="button button-primary gfcb-reschedule-use-selection">استفاده از انتخاب‌ها</button>';
        echo '</div>';

        echo '</div>';
        echo '</div>';

        echo '<textarea name="target_units" class="gfcb-reschedule-target-units" hidden>'
            . esc_textarea(
                $selected_text
            )
            . '</textarea>';

        echo '</div>';

        echo '<p class="gfcb-reschedule-format-help">';
        echo 'واحدهای جدید را از تقویم بالا انتخاب کنید، سپس روی «بررسی موجودی و قیمت» بزنید.';
        echo '</p>';

        echo '<button type="submit" class="button button-primary gfcb-order-action-wide">';
        echo 'بررسی موجودی و قیمت';
        echo '</button>';

        echo '</form>';
        echo '</details>';
        echo '</section>';
    }

    public static function handle(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_die(
                'شما اجازه تغییر رزروها را ندارید.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }

        $reservation_id = absint(
            $_POST['reservation_id']
            ?? 0
        );

        check_admin_referer(
            self::ACTION . '_'
                . $reservation_id,
            'gfcb_reschedule_nonce'
        );

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            wp_die(
                'رزرو موردنظر یافت نشد.',
                'خطا',
                [
                    'response' => 404,
                    'back_link' => true,
                ]
            );
        }

        foreach (
            [ 'reschedule_ticket_id', 'reschedule_ticket_version' ]
            as $field
        ) {
            if (
                ! is_string( $_POST[ $field ] ?? null )
                || ! preg_match(
                    '/^(?:0|[1-9][0-9]{0,18})$/D',
                    $_POST[ $field ]
                )
            ) {
                wp_die(
                    'اطلاعات پرونده تغییر معتبر نیست؛ جزئیات سفارش را تازه کنید.',
                    'درخواست نامعتبر',
                    [ 'response' => 400, 'back_link' => true ]
                );
            }
        }

        $posted_ticket_id = absint(
            $_POST['reschedule_ticket_id']
        );
        $posted_ticket_version = absint(
            $_POST['reschedule_ticket_version']
        );

        $ticket_context = self::ticket_context(
            $reservation,
            $posted_ticket_id
        );

        if (
            is_wp_error( $ticket_context )
            || $ticket_context['ticket_id'] !== $posted_ticket_id
            || $ticket_context['ticket_version'] !== $posted_ticket_version
        ) {
            wp_die(
                esc_html(
                    is_wp_error( $ticket_context )
                        ? $ticket_context->get_error_message()
                        : 'پرونده مرتبط یا نسخه آن تغییر کرده است؛ صفحه را تازه کنید.'
                ),
                'پرونده تغییر نامعتبر',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        if ( ! $calendar ) {
            wp_die(
                'تقویم رزرو یافت نشد.',
                'خطا',
                [
                    'response'  => 404,
                    'back_link' => true,
                ]
            );
        }

        $calendar_type = sanitize_key(
            (string) (
                $calendar->type
                ?? ''
            )
        );

        $posted_type = sanitize_key(
            wp_unslash(
                $_POST['calendar_type']
                ?? ''
            )
        );

        if ( $posted_type !== $calendar_type ) {
            wp_die(
                'نوع تقویم با سفارش مطابقت ندارد.',
                'درخواست نامعتبر',
                [
                    'response'  => 400,
                    'back_link' => true,
                ]
            );
        }

        $target_raw = sanitize_textarea_field(
            wp_unslash(
                $_POST['target_units']
                ?? ''
            )
        );

        $normalized = self::normalize_target_units(
            $calendar_type,
            $target_raw
        );

        if ( is_wp_error( $normalized ) ) {
            self::store_result(
                $reservation_id,
                [
                    'allowed' => false,
                    'errors' => [
                        $normalized->get_error_message(),
                    ],
                ],
                $ticket_context
            );

            self::redirect(
                $reservation_id,
                $ticket_context['ticket_id']
            );
        }

        $state_error = self::validate_reservation_state(
            $reservation
        );

        if ( is_wp_error( $state_error ) ) {
            self::store_result(
                $reservation_id,
                [
                    'allowed' => false,
                    'errors' => [
                        $state_error->get_error_message(),
                    ],
                ],
                $ticket_context
            );

            self::redirect(
                $reservation_id,
                $ticket_context['ticket_id']
            );
        }

        $pricing = self::calculate_target_pricing(
            $reservation,
            $calendar_type,
            $normalized
        );

        $inventory = self::check_target_inventory(
            $reservation,
            $calendar,
            $calendar_type,
            $normalized
        );

        $errors = [];

        $pricing_hash = '';

        if ( is_wp_error( $pricing ) ) {
            $errors[] = $pricing->get_error_message();
        } else {
            $pricing_hash = self::target_pricing_hash(
                $reservation,
                $calendar_type,
                $pricing
            );

            if ( is_wp_error( $pricing_hash ) ) {
                $errors[] = $pricing_hash->get_error_message();
            }
        }

        if ( ! empty( $inventory['errors'] ) ) {
            $errors = array_merge(
                $errors,
                $inventory['errors']
            );
        }

        if ( ! empty( $errors ) ) {
            self::store_result(
                $reservation_id,
                [
                    'allowed' => false,
                    'errors' => array_values(
                        array_unique( $errors )
                    ),
                    'new_items' => self::build_items_payload(
                        $calendar_type,
                        $normalized
                    ),
                    'inventory_rows' => $inventory['rows'],
                ],
                $ticket_context
            );

            self::redirect(
                $reservation_id,
                $ticket_context['ticket_id']
            );
        }

        $new_amount = (float) (
            $pricing['amount']
            ?? 0
        );

        $old_amount = (float) (
            $reservation->amount
            ?? 0
        );

        $difference = round(
            $new_amount - $old_amount,
            2
        );

        if ( $difference > 0 ) {
            $difference_type = 'payable';

        } elseif ( $difference < 0 ) {
            $difference_type = 'refundable';

        } else {
            $difference_type = 'none';
        }

        $new_items = self::build_items_payload(
            $calendar_type,
            $normalized
        );

        $remind_at = class_exists( 'GFCB_Notify' )
            ? GFCB_Notify::compute_remind_at(
                $calendar_type,
                $new_items
            )
            : null;

        self::store_result(
            $reservation_id,
            [
                'allowed' => true,

                'updated_at' => (string) (
                    $reservation->updated_at
                    ?? ''
                ),

                'reservation_snapshot' => GFCB_Refund_Policy::reservation_snapshot(
                    $reservation
                ),
                'old_unit_count' => self::items_count(
                    is_array( $reservation->items )
                        ? $reservation->items
                        : [],
                    $calendar_type
                ),

                'new_unit_count' => self::items_count(
                    $new_items,
                    $calendar_type
                ),
                
                'items_changed' => ! self::items_are_same(
                    is_array( $reservation->items )
                        ? $reservation->items
                        : [],
                    $new_items,
                    $calendar_type
                ),

                'errors'        => [],
                'calendar_type' => $calendar_type,

                'old_items' => is_array(
                    $reservation->items
                )
                    ? $reservation->items
                    : [],

                'new_items'      => $new_items,
                'inventory_rows' => $inventory['rows'],
                'old_amount'     => $old_amount,
                'new_amount'     => $new_amount,
                'difference'     => $difference,

                'difference_type' => $difference_type,
                'remind_at'       => $remind_at,
                'pricing'         => $pricing,
                'pricing_hash'    => $pricing_hash,
            ],
            $ticket_context
        );

        self::redirect(
            $reservation_id,
            $ticket_context['ticket_id']
        );
    }

    public static function handle_commit(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_die(
                'شما اجازه تغییر رزروها را ندارید.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }

        $reservation_id = absint(
            $_POST['reservation_id']
            ?? 0
        );

        check_admin_referer(
            self::COMMIT_ACTION . '_'
                . $reservation_id,
            'gfcb_reschedule_commit_nonce'
        );

        $preview = get_transient(
            self::transient_key(
                $reservation_id
            )
        );

        $posted_token = $_POST['gfcb_reschedule_preview_token']
            ?? null;

        if (
            ! is_array( $preview )
            || empty( $preview['allowed'] )
            || empty( $preview['new_items'] )
            || ! is_array( $preview['new_items'] )
            || ! is_int( $preview['ticket_id'] ?? null )
            || ! is_int( $preview['ticket_version'] ?? null )
            || $preview['ticket_id'] < 0
            || $preview['ticket_version'] < 0
            || (
                ( $preview['ticket_id'] === 0 )
                !== ( $preview['ticket_version'] === 0 )
            )
            || ! is_string( $preview['pricing_hash'] ?? null )
            || preg_match( '/^[a-f0-9]{64}$/D', $preview['pricing_hash'] ) !== 1
            || ! is_string( $preview['preview_token'] ?? null )
            || $preview['preview_token'] === ''
            || ! is_string( $posted_token )
            || ! hash_equals(
                $preview['preview_token'],
                wp_unslash( $posted_token )
            )
            || ( $_POST['confirm_reschedule'] ?? null ) !== '1'
            || ! is_string( $_POST['adjustment_note'] ?? '' )
        ) {
            wp_die(
                'پیش‌نمایش معتبر و تأییدشده برای این درخواست وجود ندارد؛ موجودی و قیمت را دوباره بررسی کنید.',
                'پیش‌نمایش نامعتبر',
                [
                    'response' => 409,
                    'back_link' => true,
                ]
            );
        }

        $preview_token = $preview['preview_token'];

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            wp_die(
                'سفارش موردنظر یافت نشد.',
                'خطا',
                [
                    'response' => 404,
                    'back_link' => true,
                ]
            );
        }

        $ticket_context = self::ticket_context(
            $reservation,
            $preview['ticket_id']
        );

        if (
            is_wp_error( $ticket_context )
            || $ticket_context['ticket_id'] !== $preview['ticket_id']
            || $ticket_context['ticket_version'] !== $preview['ticket_version']
        ) {
            wp_die(
                esc_html(
                    is_wp_error( $ticket_context )
                        ? $ticket_context->get_error_message()
                        : 'پرونده تغییر پس از پیش‌نمایش تغییر کرده است؛ دوباره موجودی و قیمت را بررسی کنید.'
                ),
                'تغییر پرونده مرتبط',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $state_error = self::validate_reservation_state(
            $reservation
        );

        if ( is_wp_error( $state_error ) ) {
            wp_die(
                esc_html(
                    $state_error->get_error_message()
                ),
                'وضعیت نامعتبر سفارش',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        if (
            ! is_string( $preview['updated_at'] ?? null )
            || ! is_string(
                $preview['reservation_snapshot'] ?? null
            )
            || ! preg_match(
                '/^[a-f0-9]{64}$/D',
                $preview['reservation_snapshot']
            )
        ) {
            wp_die(
                'اطلاعات کنترل پیش‌نمایش معتبر نیست؛ دوباره موجودی و قیمت را بررسی کنید.',
                'پیش‌نمایش نامعتبر',
                [
                    'response' => 409,
                    'back_link' => true,
                ]
            );
        }

        $expected_updated_at = $preview['updated_at'];

        $current_snapshot = GFCB_Refund_Policy::reservation_snapshot(
            $reservation
        );

        if (
            $expected_updated_at !== (string) (
                $reservation->updated_at ?? ''
            )
            || ! hash_equals(
                $preview['reservation_snapshot'],
                $current_snapshot
            )
        ) {
            wp_die(
                'اطلاعات سفارش پس از پیش‌نمایش تغییر کرده است؛ دوباره موجودی و قیمت را بررسی کنید.',
                'تغییر هم‌زمان سفارش',
                [
                    'response' => 409,
                    'back_link' => true,
                ]
            );
        }

        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        if ( ! $calendar ) {
            wp_die(
                'تقویم سفارش یافت نشد.',
                'خطا',
                [
                    'response'  => 404,
                    'back_link' => true,
                ]
            );
        }

        $calendar_type = sanitize_key(
            (string) (
                $calendar->type
                ?? ''
            )
        );

        if (
            $calendar_type !== sanitize_key(
                (string) (
                    $preview['calendar_type']
                    ?? ''
                )
            )
        ) {
            wp_die(
                'نوع تقویم Preview با سفارش مطابقت ندارد.',
                'Preview نامعتبر',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        $normalized = self::normalized_from_items(
            $preview['new_items'],
            $calendar_type
        );

        if ( empty( $normalized ) ) {
            wp_die(
                'واحدهای مقصد Preview معتبر نیستند.',
                'Preview نامعتبر',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        /*
         * قیمت و موجودی دقیقاً در لحظه Commit دوباره محاسبه می‌شوند.
         */
        $pricing = self::calculate_target_pricing(
            $reservation,
            $calendar_type,
            $normalized
        );

        if ( is_wp_error( $pricing ) ) {
            wp_die(
                esc_html(
                    $pricing->get_error_message()
                ),
                'خطای قیمت‌گذاری',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        $credit_reschedule = $pricing['_credit_reschedule'];

        $current_pricing_hash = self::target_pricing_hash(
            $reservation,
            $calendar_type,
            $pricing
        );

        if (
            is_wp_error( $current_pricing_hash )
            || ! hash_equals(
                $preview['pricing_hash'],
                $current_pricing_hash
            )
        ) {
            delete_transient(
                self::transient_key( $reservation_id )
            );

            wp_die(
                'اجزای قیمت، تخفیف یا اعتبار مقصد نسبت به پیش‌نمایش تغییر کرده است؛ پیش‌نمایش جدید را بررسی و تأیید کنید.',
                'پیش‌نمایش مالی تغییر کرده',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $inventory = self::check_target_inventory(
            $reservation,
            $calendar,
            $calendar_type,
            $normalized
        );

        if ( ! empty( $inventory['errors'] ) ) {
            wp_die(
                esc_html(
                    implode(
                        ' ',
                        $inventory['errors']
                    )
                ),
                'موجودی مقصد کافی نیست',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        $new_items = self::build_items_payload(
            $calendar_type,
            $normalized
        );
        
        $old_items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        if (
            self::items_are_same(
                $old_items,
                $new_items,
                $calendar_type
            )
        ) {
            wp_die(
                'واحدهای مقصد با واحدهای فعلی سفارش یکسان هستند.',
                'بدون تغییر',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        $old_count = self::items_count(
            is_array( $reservation->items )
                ? $reservation->items
                : [],
            $calendar_type
        );

        $new_count = self::items_count(
            $new_items,
            $calendar_type
        );

        if (
            $old_count <= 0
            || $new_count <= 0
        ) {
            wp_die(
                'واحدهای فعلی یا مقصد سفارش معتبر نیستند.',
                'تغییر غیرمجاز',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        $old_amount = (float) (
            $reservation->amount
            ?? 0
        );

        $new_amount = round(
            max(
                0,
                (float) (
                    $pricing['amount']
                    ?? 0
                )
            ),
            2
        );
        
        if (
            ! isset(
                $preview['new_amount'],
                $preview['old_amount']
            )
            || ! is_numeric( $preview['new_amount'] )
            || ! is_numeric( $preview['old_amount'] )
            || ! is_finite( (float) $preview['new_amount'] )
            || ! is_finite( (float) $preview['old_amount'] )
            || round(
                (float) $preview['new_amount'],
                2
            ) !== round( $new_amount, 2 )
            || round(
                (float) $preview['old_amount'],
                2
            ) !== round( $old_amount, 2 )
        ) {
            delete_transient(
                self::transient_key( $reservation_id )
            );

            wp_die(
                'قیمت یا مابه‌التفاوت نسبت به پیش‌نمایش تغییر کرده است؛ دوباره موجودی و قیمت را بررسی و تأیید کنید.',
                'پیش‌نمایش تغییر کرده',
                [
                    'response' => 409,
                    'back_link' => true,
                ]
            );
        }

        $difference = round(
            $new_amount - $old_amount,
            2
        );

        $adjustment_data = [];

        if ( abs( $difference ) > 0.0 ) {
            $adjustment_type = $difference > 0
                ? GFCB_Reschedule_Adjustments::TYPE_PAYABLE
                : GFCB_Reschedule_Adjustments::TYPE_REFUNDABLE;

            $adjustment_data = [
                'old_amount' => round( $old_amount, 2 ),
                'new_amount' => round( $new_amount, 2 ),
                'currency' => (string) $reservation->currency,
                'adjustment_type' => $adjustment_type,
                'status' => GFCB_Reschedule_Adjustments::STATUS_PENDING,
                'method' => '',
                'reference' => '',
                'note' => sanitize_textarea_field(
                    wp_unslash(
                        $_POST['adjustment_note'] ?? ''
                    )
                ),
                'created_by' => get_current_user_id(),
                'idempotency_key' => 'reschedule-adjustment:'
                    . $reservation_id
                    . ':'
                    . $preview_token,
            ];
        }


        $remind_at = class_exists( 'GFCB_Notify' )
            ? GFCB_Notify::compute_remind_at(
                $calendar_type,
                $new_items
            )
            : null;

        $first_date = self::first_reservation_date(
            $new_items,
            $calendar_type
        );

        $discount_total = (float) (
            $pricing['discount_amount']
            ?? 0
        )
            + (float) (
                $pricing['time_discount_amount']
                ?? 0
            )
            + (float) (
                $pricing['coupon_amount']
                ?? 0
            )
            + (float) (
                $pricing['credit_discount']
                ?? 0
            );

        $reservation_changes = [
            '_reschedule_snapshot' => $preview['reservation_snapshot'],
            '_reschedule_ticket' => $ticket_context,
            'addon_items' => is_array(
                $pricing['addon_items']
                ?? null
            )
                ? $pricing['addon_items']
                : [],

            'subtotal' => (float) (
                $pricing['subtotal']
                ?? 0
            ),

            'discount_total' => $discount_total,
            '_time_discount_quote' => GFCB_Pricing::time_discount_snapshot( $pricing ),

            'addons_total' => (float) (
                $pricing['addons_total']
                ?? 0
            ),

            'tax_total' => (float) (
                $pricing['tax_amount']
                ?? 0
            ),

            'credit_discount_total' => (float) (
                $pricing['credit_discount']
                ?? 0
            ),

            'amount' => $new_amount,

            '_credit_reschedule' => is_array(
                $credit_reschedule
            )
                ? array_merge(
                    $credit_reschedule,
                    [
                        'reservation_id' => $reservation_id,
                        'created_by' => get_current_user_id(),
                        'idempotency_key' => 'credit-reschedule-'
                            . $reservation_id
                            . '-'
                            . $preview_token,
                    ]
                )
                : [],

            'first_reservation_date' => $first_date,
            'remind_at'              => $remind_at,
        ];

        $expected_pricing_hash = $preview['pricing_hash'];
        $result = GFCB_Inventory::replace_confirmed_units(
            $reservation_id,
            $new_items,
            $reservation_changes,
            $expected_updated_at,
            $adjustment_data,
            static function (
                object $locked_reservation,
                object $locked_calendar,
                array $locked_tax
            ) use ( $calendar_type, $normalized, $expected_pricing_hash ): true|WP_Error {
                if ( (string) $locked_calendar->type !== $calendar_type ) {
                    return new WP_Error( 'reschedule_calendar_changed', 'نوع تقویم پس از بررسی تغییر کرده است.' );
                }
                $pricing_reservation = clone $locked_reservation;
                foreach ( [ 'customer_data', 'addon_items' ] as $key ) {
                    $value = $pricing_reservation->$key ?? null;
                    if ( $value === null || $value === '' ) {
                        $value = [];
                    } elseif ( is_string( $value ) ) {
                        $value = json_decode( $value, true );
                    }
                    if ( ! is_array( $value ) ) {
                        return new WP_Error( 'reschedule_locked_json', 'اطلاعات قفل‌شده سفارش معتبر نیست.' );
                    }
                    $pricing_reservation->$key = $value;
                }
                return GFCB_Pricing::with_tax_settings(
                    $locked_tax,
                    static function () use ( $pricing_reservation, $calendar_type, $normalized, $expected_pricing_hash ): true|WP_Error {
                        $current = self::calculate_target_pricing(
                            $pricing_reservation,
                            $calendar_type,
                            $normalized
                        );
                        if ( is_wp_error( $current ) ) {
                            return $current;
                        }
                        $hash = self::target_pricing_hash( $pricing_reservation, $calendar_type, $current );
                        if ( is_wp_error( $hash ) ) {
                            return $hash;
                        }
                        if ( ! hash_equals( $expected_pricing_hash, $hash ) ) {
                            return new WP_Error(
                                'reschedule_locked_price_changed',
                                'قیمت یا تخصیص اعتبار هنگام تعهد تغییر کرده است؛ پیش‌نمایش جدید بگیرید.'
                            );
                        }
                        return true;
                    }
                );
            }
        );

        if ( is_wp_error( $result ) ) {
            wp_die(
                esc_html(
                    $result->get_error_message()
                ),
                'خطا در جابه‌جایی رزرو',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }
        


        $ticket_audit_error = '';

        if ( $ticket_context['ticket_id'] > 0 ) {
            try {
                $audit_text = 'تغییر زمان از جزئیات سفارش ثبت شد.'
                    . "\nشناسه سفارش: "
                    . $reservation_id
                    . "\nزمان جدید:\n"
                    . self::items_payload_text(
                        $new_items,
                        $calendar_type
                    )
                    . "\nمبلغ قبلی: "
                    . self::money_number( $old_amount )
                    . ' تومان'
                    . "\nمبلغ جدید: "
                    . self::money_number( $new_amount )
                    . ' تومان';

                if ( $difference > 0 ) {
                    $audit_text .= "\nبرداشت از کیف پول: "
                        . self::money_number( $difference )
                        . ' تومان';
                } elseif ( $difference < 0 ) {
                    $audit_text .= "\nواریز به کیف پول: "
                        . self::money_number(
                            abs( $difference )
                        )
                        . ' تومان';
                } else {
                    $audit_text .= "\nتغییر بدون اختلاف مبلغ انجام شد.";
                }

                $audit = GFCB_Tickets::add_message(
                    $ticket_context['ticket_id'],
                    'admin',
                    get_current_user_id(),
                    $audit_text,
                    true,
                    hash(
                        'sha256',
                        'ticket-order-reschedule|'
                            . $ticket_context['ticket_id']
                            . '|'
                            . $reservation_id
                            . '|'
                            . $preview_token
                    )
                );

                if ( is_wp_error( $audit ) ) {
                    $ticket_audit_error = $audit->get_error_message();
                } elseif ( ! is_object( $audit ) ) {
                    $ticket_audit_error = 'سند یادداشت داخلی دریافت نشد.';
                }
            } catch ( Throwable $exception ) {
                $ticket_audit_error = $exception->getMessage();
            }

            if ( $ticket_audit_error !== '' ) {
                GFCB_Logger::warning(
                    'ticket',
                    'تغییر زمان انجام شد، اما ثبت یادداشت پرونده کامل نشد.',
                    [
                        'reservation_id' => $reservation_id,
                        'ticket_id' => $ticket_context['ticket_id'],
                        'error' => $ticket_audit_error,
                    ]
                );
            }
        }

        $notification_token_overrides = [
            '{adjustment_summary}'   => '',
            '{adjustment_type}'      => '',
            '{adjustment_amount}'    => '',
            '{adjustment_method}'    => '',
            '{adjustment_reference}' => '',
        ];

        $adjustment_id = (int) (
            $result['adjustment_id']
            ?? 0
        );

        if (
            $adjustment_id > 0
            && class_exists(
                'GFCB_Reschedule_Adjustments'
            )
        ) {
            $adjustment = GFCB_Reschedule_Adjustments::get(
                $adjustment_id
            );

            if ( $adjustment ) {
                $adjustment_type = sanitize_key(
                    (string) (
                        $adjustment->adjustment_type
                        ?? ''
                    )
                );

                $adjustment_method = sanitize_key(
                    (string) (
                        $adjustment->method
                        ?? ''
                    )
                );

                $type_labels = GFCB_Reschedule_Adjustments::type_labels();
                $method_labels = GFCB_Reschedule_Adjustments::method_labels();

                $adjustment_type_label = (string) (
                    $type_labels[ $adjustment_type ]
                    ?? $adjustment_type
                );

                $adjustment_method_label = (string) (
                    $method_labels[ $adjustment_method ]
                    ?? $adjustment_method
                );

                $currency_label = (
                    (string) (
                        $adjustment->currency
                        ?? $reservation->currency
                        ?? 'IRT'
                    )
                ) === 'IRR'
                    ? 'ریال'
                    : 'تومان';

                $adjustment_amount_label = self::money_number(
                    (float) (
                        $adjustment->difference_amount
                        ?? 0
                    )
                )
                    . ' '
                    . $currency_label;

                $adjustment_reference = (string) (
                    $adjustment->reference
                    ?? ''
                );

                if (
                    $adjustment_type
                    === GFCB_Reschedule_Adjustments::TYPE_PAYABLE
                ) {
                    $adjustment_summary = 'مابه‌التفاوت برداشت‌شده از کیف پول: '
                        . $adjustment_amount_label;

                } else {
                    $adjustment_summary = 'مابه‌التفاوت بازگشتی به کیف پول: '
                        . $adjustment_amount_label;
                }

                if ( $adjustment_method_label !== '' ) {
                    $adjustment_summary .= "\nروش تسویه: "
                        . $adjustment_method_label;
                }

                if ( $adjustment_reference !== '' ) {
                    $adjustment_summary .= "\nکد پیگیری تسویه: "
                        . $adjustment_reference;
                }

                $notification_token_overrides = [
                    '{adjustment_summary}' => $adjustment_summary,

                    '{adjustment_type}' => $adjustment_type_label,

                    '{adjustment_amount}' => $adjustment_amount_label,

                    '{adjustment_method}' => $adjustment_method_label,

                    '{adjustment_reference}' => $adjustment_reference,
                ];
            }
        }

        if (
            class_exists( 'GFCB_Notify' )
            && method_exists(
                'GFCB_Notify',
                'enqueue_workflow_event'
            )
        ) {
            $notification_result = GFCB_Notify::enqueue_workflow_event(
                $reservation_id,
                'reservation_rescheduled',
                'reschedule-'
                    . $reservation_id
                    . '-'
                    . $preview_token,
                $notification_token_overrides
            );

            /*
             * خطای اطلاع‌رسانی نباید جابه‌جایی موفق رزرو را Rollback
             * یا به مدیر به‌عنوان شکست Commit نمایش دهد.
             */
            if (
                is_wp_error(
                    $notification_result
                )
                && class_exists(
                    'GFCB_Logger'
                )
            ) {
                GFCB_Logger::warning(
                    'notification',
                    'رزرو تغییر کرد، اما ثبت اطلاع‌رسانی تغییر زمان ناموفق بود.',
                    [
                        'reservation_id' => $reservation_id,
                        'error' => $notification_result->get_error_message(),
                    ]
                );
            }
        }
        
        if (
            $adjustment_id > 0
            && class_exists( 'GFCB_Notify' )
        ) {
            $adjustment_notification = GFCB_Notify::enqueue_workflow_event(
                $reservation_id,
                'reschedule_adjustment_settled',
                'adjustment-'
                    . $adjustment_id,
                $notification_token_overrides
            );

            if (
                is_wp_error(
                    $adjustment_notification
                )
                && class_exists(
                    'GFCB_Logger'
                )
            ) {
                GFCB_Logger::warning(
                    'notification',
                    'اختلاف مبلغ ثبت شد اما اطلاع‌رسانی مالی در صف قرار نگرفت.',
                    [
                        'reservation_id'
                            => $reservation_id,

                        'adjustment_id'
                            => $adjustment_id,

                        'error'
                            => $adjustment_notification->get_error_message(),
                    ]
                );
            }
        }

        delete_transient(
            self::transient_key(
                $reservation_id
            )
        );

        $redirect_args = [
            'page' => 'gfcb',
            'view' => $reservation_id,
            'gfcb_reschedule_applied' => 1,
        ];

        if ( $ticket_context['ticket_id'] > 0 ) {
            $redirect_args['gfcb_change_ticket'] =
                $ticket_context['ticket_id'];
        }

        if ( $ticket_audit_error !== '' ) {
            $redirect_args['gfcb_reschedule_audit_failed'] = 1;
        }

        wp_safe_redirect(
            add_query_arg(
                $redirect_args,
                admin_url( 'admin.php' )
            )
                . '#gfcb-reschedule-'
                . $reservation_id
        );

        exit;
    }

    private static function validate_reservation_state(
        object $reservation
    ) {
        if ( ! empty( $reservation->trashed_at ) ) {
            return new WP_Error(
                'reschedule_trashed',
                'سفارش موجود در سطل زباله قابل تغییر نیست.'
            );
        }

        /*
         * فقط سفارشی که موجودی قطعی دارد (تأییدشده یا در انتظار
         * تأیید مدیر) قابل تغییر زمان است.
         */
        if (
            ! GFCB_Order_Status::holds_inventory(
                (string) $reservation->status
            )
        ) {
            return new WP_Error(
                'reschedule_status_invalid',
                'تغییر زمان فقط برای سفارش پرداخت‌شده و فعال امکان‌پذیر است.'
            );
        }

        return true;
    }

    private static function normalize_target_units(
        string $calendar_type,
        string $raw
    ) {
        $lines = preg_split(
            '/\R+/u',
            $raw
        );

        $lines = array_values(
            array_filter(
                array_map(
                    'trim',
                    (array) $lines
                ),
                static function ( $line ): bool {
                    return $line !== '';
                }
            )
        );

        if ( empty( $lines ) ) {
            return new WP_Error(
                'empty_reschedule_units',
                'حداقل یک تاریخ یا ساعت وارد کنید.'
            );
        }

        $normalized = [];

        foreach ( $lines as $line_number => $line ) {
            $line = self::normalize_digits(
                $line
            );

            if ( $calendar_type === 'hourly' ) {
                if (
                    ! preg_match(
                        '/^(\d{4}[\/-]\d{1,2}[\/-]\d{1,2})\s+(\d{1,2}:\d{2})(?::(\d{2}))?$/',
                        $line,
                        $matches
                    )
                ) {
                    return new WP_Error(
                        'invalid_hourly_reschedule_unit',
                        sprintf(
                            'ساختار سطر %d معتبر نیست. نمونه صحیح: 2026-10-20 14:00',
                            $line_number + 1
                        )
                    );
                }

                $gdate = self::input_date_to_gregorian(
                    $matches[1]
                );

                if ( $gdate === '' ) {
                    return new WP_Error(
                        'invalid_hourly_reschedule_jalali_date',
                        sprintf(
                            'تاریخ شمسی سطر %d معتبر نیست.',
                            $line_number + 1
                        )
                    );
                }
                $slot  = $matches[2]
                    . ':'
                    . (
                        isset( $matches[3] )
                        && $matches[3] !== ''
                            ? $matches[3]
                            : '00'
                    );

                if (
                    ! self::valid_date( $gdate )
                    || ! self::valid_time( $slot )
                ) {
                    return new WP_Error(
                        'invalid_hourly_reschedule_value',
                        sprintf(
                            'تاریخ یا ساعت سطر %d معتبر نیست.',
                            $line_number + 1
                        )
                    );
                }

                $normalized[
                    $gdate . '|' . $slot
                ] = [
                    'gdate' => $gdate,
                    'slot'  => $slot,
                ];

            } else {
                $gdate = self::input_date_to_gregorian(
                    $line
                );

                if ( $gdate === '' ) {
                    return new WP_Error(
                        'invalid_reschedule_date',
                        sprintf(
                            'تاریخ سطر %d معتبر نیست. نمونه صحیح: 1405/07/28',
                            $line_number + 1
                        )
                    );
                }

                $normalized[ $gdate ] = $gdate;
            }
        }

        return array_values(
            $normalized
        );
    }

    private static function calculate_target_pricing(
        object $reservation,
        string $calendar_type,
        array $normalized
    ) {
        $calendar_id = (int) $reservation->calendar_id;
        $pricing_user_id = (int) ( $reservation->user_id ?? 0 );
        $pricing_reservation_id = (int) $reservation->id;

        $users = max(
            1,
            (int) (
                $reservation->users_count
                ?? 1
            )
        );

        $tier_index = (
            $reservation->tier_index !== null
            && $reservation->tier_index !== ''
        )
            ? (int) $reservation->tier_index
            : null;

        $addon_quantities = GFCB_Addons::selected_quantities_from_snapshot(
            is_array( $reservation->addon_items ) ? $reservation->addon_items : []
        );
        if ( is_wp_error( $addon_quantities ) ) {
            return $addon_quantities;
        }
        $addon_ids = [];

        foreach (
            is_array( $reservation->addon_items )
                ? $reservation->addon_items
                : []
            as $addon
        ) {
            if (
                is_array( $addon )
                && ! empty( $addon['id'] )
            ) {
                $addon_ids[] = absint(
                    $addon['id']
                );
            }
        }

        $addon_ids = array_values(
            array_unique(
                array_filter(
                    $addon_ids
                )
            )
        );

        $coupon_code = '';

        $coupon_id = (int) (
            $reservation->coupon_id
            ?? 0
        );

        if ( $coupon_id > 0 ) {
            if ( ! class_exists( 'GFCB_Coupons' ) ) {
                return new WP_Error(
                    'reschedule_coupon_service',
                    'سرویس کوپن برای بازقیمت‌گذاری سفارش در دسترس نیست.'
                );
            }

            $coupon = GFCB_Coupons::get( $coupon_id );

            if (
                ! $coupon
                || ! is_string( $coupon->code )
                || $coupon->code === ''
            ) {
                return new WP_Error(
                    'reschedule_coupon_missing',
                    'کوپن ثبت‌شده سفارش یافت نشد؛ بازقیمت‌گذاری بدون آن خودکار انجام نشد.'
                );
            }

            $coupon_code = (string) $coupon->code;
        }

        if ( $calendar_type === 'hourly' ) {
            $pricing = GFCB_Pricing::calculate_slots(
                $calendar_id,
                $normalized,
                $users,
                [],
                $coupon_code,
                $users,
                $tier_index,
                $addon_ids,
                false,
                $pricing_user_id,
                $pricing_reservation_id,
                $addon_quantities
            );

        } elseif (
            $calendar_type === 'weekly'
            || $calendar_type === 'monthly'
        ) {
            $pricing = GFCB_Pricing::calculate_period(
                $calendar_id,
                $normalized,
                $users,
                [],
                $coupon_code,
                $tier_index,
                $addon_ids,
                $pricing_user_id,
                $pricing_reservation_id,
                $addon_quantities
            );

        } else {
            $pricing = GFCB_Pricing::calculate(
                $calendar_id,
                $normalized,
                $users,
                [],
                $coupon_code,
                $users,
                $tier_index,
                $addon_ids,
                $pricing_user_id,
                $pricing_reservation_id,
                $addon_quantities
            );
        }

        if (
            is_array( $pricing )
            && ! empty( $pricing['pricing_error'] )
        ) {
            return new WP_Error(
                'reschedule_pricing_context',
                (string) $pricing['pricing_error']
            );
        }

        if (
            ! is_array( $pricing )
            || empty( $pricing['tier_valid'] )
            || ! isset( $pricing['total'] )
        ) {
            return new WP_Error(
                'reschedule_pricing_failed',
                'محاسبه قیمت مقصد ناموفق بود.'
            );
        }

        $expected_count = count(
            $normalized
        );

        if ( $calendar_type === 'hourly' ) {
            $actual_count = (int) (
                $pricing['slots_count']
                ?? 0
            );

        } elseif (
            $calendar_type === 'weekly'
            || $calendar_type === 'monthly'
        ) {
            $actual_count = (int) (
                $pricing['periods_count']
                ?? 0
            );

        } else {
            $actual_count = (int) (
                $pricing['days_count']
                ?? 0
            );
        }

        if ( $actual_count !== $expected_count ) {
            return new WP_Error(
                'reschedule_inactive_units',
                'یک یا چند واحد مقصد غیرفعال یا غیرقابل رزرو است.'
            );
        }

        if ( ! is_array( $reservation->customer_data ) ) {
            return new WP_Error(
                'reschedule_customer_data_invalid',
                'اطلاعات مالی فیلدهای سفارش معتبر نیست.'
            );
        }

        $fields_raw = $reservation->customer_data['_fields_total'] ?? 0;

        foreach (
            [ 'subtotal', 'pre_tax_total', 'addons_total', 'tax_amount', 'tax_percent', 'total' ]
            as $key
        ) {
            if (
                ! is_numeric( $pricing[ $key ] ?? null )
                || ! is_finite( (float) $pricing[ $key ] )
                || (float) $pricing[ $key ] < 0
            ) {
                return new WP_Error(
                    'reschedule_pricing_number_invalid',
                    'یکی از مبالغ قیمت‌گذاری مقصد معتبر نیست.'
                );
            }
        }

        if (
            ! is_numeric( $fields_raw )
            || ! is_finite( (float) $fields_raw )
            || (float) $fields_raw < 0
        ) {
            return new WP_Error(
                'reschedule_fields_total_invalid',
                'مبلغ ثبت‌شده فیلدهای سفارش معتبر نیست.'
            );
        }

        $fields_total = round( (float) $fields_raw, 2 );
        $fields_tax = ! empty( $pricing['tax_enabled'] )
            ? round( $fields_total * (float) $pricing['tax_percent'] / 100, 2 )
            : 0.0;

        $pricing['fields_total'] = $fields_total;
        $pricing['fields_tax_amount'] = $fields_tax;
        $pricing['tax_amount'] = round(
            (float) $pricing['tax_amount'] + $fields_tax,
            2
        );
        $pricing['total'] = round(
            (float) $pricing['total'] + $fields_total + $fields_tax,
            2
        );
        $pricing['amount'] = $pricing['total'];
        $pricing['credit_discount'] = 0.0;

        if ( ! class_exists( 'GFCB_Credit_Reschedule' ) ) {
            return new WP_Error(
                'reschedule_credit_service_missing',
                'سرویس بازقیمت‌گذاری اعتبار در دسترس نیست.'
            );
        }

        $credit = GFCB_Credit_Reschedule::quote(
            $reservation,
            $calendar_type,
            $pricing
        );

        if ( is_wp_error( $credit ) ) {
            return $credit;
        }

        if ( $credit !== null ) {
            if ( ! is_array( $credit ) ) {
                return new WP_Error(
                    'reschedule_credit_response_invalid',
                    'پاسخ بازقیمت‌گذاری اعتبار معتبر نیست.'
                );
            }

            foreach (
                [ 'new_discount_amount', 'tax_amount', 'total', 'old_quantity', 'new_quantity' ]
                as $key
            ) {
                if (
                    ! is_numeric( $credit[ $key ] ?? null )
                    || ! is_finite( (float) $credit[ $key ] )
                    || (float) $credit[ $key ] < 0
                ) {
                    return new WP_Error(
                        'reschedule_credit_number_invalid',
                        'یکی از مقادیر اعتبار مقصد معتبر نیست.'
                    );
                }
            }

            $pricing['credit_discount'] = round( (float) $credit['new_discount_amount'], 2 );
            $pricing['tax_amount'] = round( (float) $credit['tax_amount'], 2 );
            $pricing['total'] = round( (float) $credit['total'], 2 );
            $pricing['amount'] = $pricing['total'];
        }

        $pricing['_credit_reschedule'] = $credit;

        if (
            ! is_finite( (float) $pricing['amount'] )
            || ! is_finite( (float) $pricing['tax_amount'] )
            || (float) $pricing['amount'] < 0
            || (float) $pricing['tax_amount'] < 0
        ) {
            return new WP_Error(
                'reschedule_final_amount_invalid',
                'مبلغ نهایی مقصد معتبر نیست.'
            );
        }

        return $pricing;
    }

    private static function check_target_inventory(
        object $reservation,
        object $calendar,
        string $calendar_type,
        array $normalized
    ): array {
        $calendar_id = (int) $reservation->calendar_id;

        $users = max(
            1,
            (int) (
                $reservation->users_count
                ?? 1
            )
        );

        $tier_index = (
            $reservation->tier_index !== null
            && $reservation->tier_index !== ''
        )
            ? (int) $reservation->tier_index
            : null;

        $price_mode = GFCB_Pricing::get_price_mode(
            $calendar_id
        );

        $required_qty = $price_mode === 'tiered'
            ? 1
            : $users;

        $old_keys = self::current_unit_keys(
            $reservation,
            $calendar_type
        );

        $inventory_confirmed = GFCB_Order_Status::holds_inventory(
            (string) $reservation->status
        );

        $rows   = [];
        $errors = [];

        foreach ( $normalized as $unit ) {
            if ( $calendar_type === 'hourly' ) {
                $gdate = (string) $unit['gdate'];
                $slot  = (string) $unit['slot'];
                $key   = $gdate . '|' . $slot;

                $available = GFCB_Inventory::available_slot_qty(
                    $calendar_id,
                    $gdate,
                    $slot,
                    '',
                    $users,
                    $tier_index
                );

                $label = $gdate . ' ' . substr(
                    $slot,
                    0,
                    5
                );

            } else {
                $gdate = (string) $unit;
                $key   = $gdate;

                if (
                    $calendar_type === 'weekly'
                    || $calendar_type === 'monthly'
                ) {
                    $available = GFCB_Inventory::available_period_qty(
                        $calendar_id,
                        $gdate,
                        '',
                        $users,
                        $tier_index
                    );

                } else {
                    $available = GFCB_Inventory::available_qty(
                        $calendar_id,
                        $gdate,
                        '',
                        $users,
                        $tier_index
                    );
                }

                $label = $gdate;
            }

            /*
             * موجودی فعلی همین سفارش در Available محاسبه نشده است.
             * برای واحدی که از قبل متعلق به همین سفارش است، سهم فعلی
             * رزرو به موجودی قابل استفاده اضافه می‌شود.
             */
            if (
                $inventory_confirmed
                && isset( $old_keys[ $key ] )
            ) {
                $available += $required_qty;
            }

            $ok = $available >= $required_qty;

            $rows[] = [
                'label'     => $label,
                'available' => $available,
                'required'  => $required_qty,
                'ok'        => $ok,
            ];

            if ( ! $ok ) {
                $errors[] = sprintf(
                    'موجودی واحد %s کافی نیست.',
                    $label
                );
            }
        }

        return [
            'ok'     => empty( $errors ),
            'rows'   => $rows,
            'errors' => $errors,
        ];
    }

    private static function current_unit_keys(
        object $reservation,
        string $calendar_type
    ): array {
        $items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        $keys = [];

        if (
            $calendar_type === 'hourly'
            && ! empty( $items['slots'] )
            && is_array( $items['slots'] )
        ) {
            foreach ( $items['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                $gdate = sanitize_text_field(
                    (string) (
                        $slot['gdate']
                        ?? ''
                    )
                );

                $time = sanitize_text_field(
                    (string) (
                        $slot['slot']
                        ?? ''
                    )
                );

                if ( preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
                    $time .= ':00';
                }

                if (
                    self::valid_date( $gdate )
                    && self::valid_time( $time )
                ) {
                    $keys[
                        $gdate . '|' . $time
                    ] = true;
                }
            }

        } else {
            $source_key = (
                $calendar_type === 'weekly'
                || $calendar_type === 'monthly'
            )
                ? 'anchors'
                : 'dates';

            foreach (
                is_array( $items[ $source_key ] ?? null )
                    ? $items[ $source_key ]
                    : []
                as $date
            ) {
                $date = sanitize_text_field(
                    (string) $date
                );

                if ( self::valid_date( $date ) ) {
                    $keys[ $date ] = true;
                }
            }
        }

        return $keys;
    }

    private static function build_items_payload(
        string $calendar_type,
        array $normalized
    ): array {
        if ( $calendar_type === 'hourly' ) {
            return [
                'slots' => $normalized,
            ];
        }

        if (
            $calendar_type === 'weekly'
            || $calendar_type === 'monthly'
        ) {
            return [
                'anchors' => $normalized,
            ];
        }

        return [
            'dates' => $normalized,
        ];
    }
    
    private static function normalized_from_items(
        array $items,
        string $calendar_type
    ): array {
        if (
            $calendar_type === 'hourly'
            && ! empty( $items['slots'] )
            && is_array( $items['slots'] )
        ) {
            $normalized = [];

            foreach ( $items['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                $gdate = sanitize_text_field(
                    (string) (
                        $slot['gdate']
                        ?? ''
                    )
                );

                $time = sanitize_text_field(
                    (string) (
                        $slot['slot']
                        ?? ''
                    )
                );

                if (
                    $gdate !== ''
                    && $time !== ''
                ) {
                    $normalized[] = [
                        'gdate' => $gdate,
                        'slot'  => $time,
                    ];
                }
            }

            return $normalized;
        }

        $source_key = (
            $calendar_type === 'weekly'
            || $calendar_type === 'monthly'
        )
            ? 'anchors'
            : 'dates';

        return array_values(
            array_filter(
                array_map(
                    'sanitize_text_field',
                    is_array(
                        $items[ $source_key ]
                        ?? null
                    )
                        ? $items[ $source_key ]
                        : []
                )
            )
        );
    }

    private static function first_reservation_date(
        array $items,
        string $calendar_type
    ): ?string {
        $dates = [];

        if (
            $calendar_type === 'hourly'
            && ! empty( $items['slots'] )
            && is_array( $items['slots'] )
        ) {
            foreach ( $items['slots'] as $slot ) {
                if (
                    is_array( $slot )
                    && ! empty( $slot['gdate'] )
                ) {
                    $dates[] = (string) $slot['gdate'];
                }
            }

        } else {
            $source_key = (
                $calendar_type === 'weekly'
                || $calendar_type === 'monthly'
            )
                ? 'anchors'
                : 'dates';

            $dates = is_array(
                $items[ $source_key ]
                ?? null
            )
                ? array_map(
                    'strval',
                    $items[ $source_key ]
                )
                : [];
        }

        $dates = array_values(
            array_filter(
                $dates,
                static function ( $date ): bool {
                    return (bool) preg_match(
                        '/^\d{4}-\d{2}-\d{2}$/',
                        $date
                    );
                }
            )
        );

        if ( empty( $dates ) ) {
            return null;
        }

        sort(
            $dates,
            SORT_STRING
        );

        return $dates[0];
    }
    
    private static function items_count(
        array $items,
        string $calendar_type
    ): int {
        if ( $calendar_type === 'hourly' ) {
            return is_array(
                $items['slots']
                ?? null
            )
                ? count( $items['slots'] )
                : 0;
        }

        if (
            $calendar_type === 'weekly'
            || $calendar_type === 'monthly'
        ) {
            return is_array(
                $items['anchors']
                ?? null
            )
                ? count( $items['anchors'] )
                : 0;
        }

        return is_array(
            $items['dates']
            ?? null
        )
            ? count( $items['dates'] )
            : 0;
    }
    
    private static function canonical_items(
        array $items,
        string $calendar_type
    ): array {
        $normalized = self::normalized_from_items(
            $items,
            $calendar_type
        );

        $keys = [];

        if ( $calendar_type === 'hourly' ) {
            foreach ( $normalized as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                $gdate = sanitize_text_field(
                    (string) (
                        $slot['gdate']
                        ?? ''
                    )
                );

                $time = sanitize_text_field(
                    (string) (
                        $slot['slot']
                        ?? ''
                    )
                );

                if ( preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
                    $time .= ':00';
                }

                if ( $gdate !== '' && $time !== '' ) {
                    $keys[] = $gdate
                        . '|'
                        . $time;
                }
            }

        } else {
            foreach ( $normalized as $date ) {
                $date = sanitize_text_field(
                    (string) $date
                );

                if ( $date !== '' ) {
                    $keys[] = $date;
                }
            }
        }

        $keys = array_values(
            array_unique(
                $keys
            )
        );

        sort(
            $keys,
            SORT_STRING
        );

        return $keys;
    }

    private static function items_are_same(
        array $old_items,
        array $new_items,
        string $calendar_type
    ): bool {
        return self::canonical_items(
            $old_items,
            $calendar_type
        ) === self::canonical_items(
            $new_items,
            $calendar_type
        );
    }
    
    private static function items_payload_text(
        array $items,
        string $calendar_type
    ): string {
        $lines = [];

        if (
            $calendar_type === 'hourly'
            && ! empty( $items['slots'] )
            && is_array( $items['slots'] )
        ) {
            foreach ( $items['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                $gdate = (string) (
                    $slot['gdate']
                    ?? ''
                );

                $time = (string) (
                    $slot['slot']
                    ?? ''
                );

                if ( $gdate === '' || $time === '' ) {
                    continue;
                }

                $lines[] = self::gregorian_to_jalali_input(
                    $gdate
                )
                    . ' — '
                    . self::to_fa_digits(
                        substr(
                            $time,
                            0,
                            5
                        )
                    );
            }

        } else {
            $source_key = (
                $calendar_type === 'weekly'
                || $calendar_type === 'monthly'
            )
                ? 'anchors'
                : 'dates';

            foreach (
                is_array(
                    $items[ $source_key ]
                    ?? null
                )
                    ? $items[ $source_key ]
                    : []
                as $date
            ) {
                $lines[] = self::gregorian_to_jalali_input(
                    (string) $date
                );
            }
        }

        return implode(
            "\n",
            $lines
        );
    }





    private static function current_units_text(
        object $reservation,
        string $calendar_type
    ): string {
        $items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        $lines = [];

        if (
            $calendar_type === 'hourly'
            && ! empty( $items['slots'] )
            && is_array( $items['slots'] )
        ) {
            foreach ( $items['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                $gdate = (string) (
                    $slot['gdate']
                    ?? ''
                );

                $time = (string) (
                    $slot['slot']
                    ?? ''
                );

                if ( $gdate !== '' && $time !== '' ) {
                    $lines[] = self::gregorian_to_jalali_input(
                        $gdate
                    )
                        . ' '
                        . substr(
                            $time,
                            0,
                            5
                        );
                }
            }

        } else {
            $source_key = (
                $calendar_type === 'weekly'
                || $calendar_type === 'monthly'
            )
                ? 'anchors'
                : 'dates';

            foreach (
                is_array( $items[ $source_key ] ?? null )
                    ? $items[ $source_key ]
                    : []
                as $date
            ) {
                $lines[] = self::gregorian_to_jalali_input(
                    (string) $date
                );
            }
        }

        return implode(
            "\n",
            $lines
        );
    }

    private static function render_result(
        array $preview,
        object $reservation
    ): void {
        $allowed = ! empty(
            $preview['allowed']
        );

        $calendar_type = sanitize_key(
            (string) (
                $preview['calendar_type']
                ?? ''
            )
        );

        echo '<div class="gfcb-reschedule-result '
            . (
                $allowed
                    ? 'is-success'
                    : 'is-error'
            )
            . '">';

        echo '<strong>';
        echo $allowed
            ? 'نتیجه بررسی: قابل تغییر'
            : 'نتیجه بررسی: غیرقابل تغییر';
        echo '</strong>';
        if (
            ! empty( $preview['new_items'] )
            && is_array( $preview['new_items'] )
        ) {
            $new_items_text = self::items_payload_text(
                $preview['new_items'],
                $calendar_type
            );

            if ( $new_items_text !== '' ) {
                echo '<div class="gfcb-reschedule-result-units">';
                echo '<span>واحدهای جدید</span>';
                echo '<pre>'
                    . esc_html(
                        $new_items_text
                    )
                    . '</pre>';
                echo '</div>';
            }
        }

        if ( ! empty( $preview['errors'] ) ) {
            echo '<ul>';

            foreach (
                (array) $preview['errors']
                as $error
            ) {
                echo '<li>'
                    . esc_html(
                        (string) $error
                    )
                    . '</li>';
            }

            echo '</ul>';
        }

        if ( ! empty( $preview['inventory_rows'] ) ) {
            echo '<div class="gfcb-reschedule-inventory">';

            foreach (
                (array) $preview['inventory_rows']
                as $row
            ) {
                if ( ! is_array( $row ) ) {
                    continue;
                }

                echo '<div>';
                echo '<span>'
                    . esc_html(
                        self::display_unit_label(
                            (string) (
                                $row['label']
                                ?? ''
                            ),
                            $calendar_type
                        )
                    )
                    . '</span>';

                echo '<b class="'
                    . (
                        ! empty( $row['ok'] )
                            ? 'is-ok'
                            : 'is-full'
                    )
                    . '">';

                echo ! empty( $row['ok'] )
                    ? 'موجود'
                    : 'تکمیل ظرفیت';

                echo '</b>';
                echo '</div>';
            }

            echo '</div>';
        }

        if ( $allowed ) {
            $currency = $reservation->currency === 'IRR'
                ? 'ریال'
                : 'تومان';

            echo '<div class="gfcb-reschedule-prices">';

            self::render_price_row(
                'مبلغ فعلی',
                (float) (
                    $preview['old_amount']
                    ?? 0
                ),
                $currency
            );

            self::render_price_row(
                'مبلغ جدید',
                (float) (
                    $preview['new_amount']
                    ?? 0
                ),
                $currency
            );

            $detail_pricing = is_array( $preview['pricing'] ?? null )
                ? $preview['pricing']
                : [];

            foreach (
                [
                    [ 'subtotal', 'جمع جزء مقصد', 1 ],
                    [ 'time_discount_amount', 'تخفیف زمانی مقصد', -1 ],
                    [ 'discount_amount', 'تخفیف حجمی مقصد', -1 ],
                    [ 'coupon_amount', 'تخفیف کوپن مقصد', -1 ],
                    [ 'addons_total', 'افزودنی‌های مقصد', 1 ],
                    [ 'fields_total', 'فیلدهای قیمت‌دار سفارش', 1 ],
                    [ 'credit_discount', 'اعتبار اختصاصی مقصد', -1 ],
                    [ 'tax_amount', 'مالیات نهایی مقصد', 1 ],
                ]
                as $detail
            ) {
                $detail_amount = (float) ( $detail_pricing[ $detail[0] ] ?? 0 );
                if ( $detail_amount > 0 ) {
                    self::render_price_row(
                        $detail[1],
                        $detail_amount * $detail[2],
                        $currency
                    );
                }
            }

            $difference = (float) (
                $preview['difference']
                ?? 0
            );

            $difference_type = (string) (
                $preview['difference_type']
                ?? 'none'
            );

            $difference_label = $difference_type === 'payable'
                ? 'مابه‌التفاوت قابل پرداخت'
                : (
                    $difference_type === 'refundable'
                        ? 'مبلغ قابل بررسی برای بازپرداخت'
                        : 'اختلاف مبلغ'
                );

            self::render_price_row(
                $difference_label,
                abs( $difference ),
                $currency,
                $difference_type
            );

            echo '</div>';

            if ( ! empty( $preview['remind_at'] ) ) {
                echo '<div class="gfcb-reschedule-reminder">';
                echo '<span>Reminder جدید</span>';
                echo '<b>'
                    . esc_html(
                        self::format_jalali_datetime(
                            (string) $preview['remind_at']
                        )
                    )
                    . '</b>';
                echo '</div>';
            }

            echo '<p class="gfcb-reschedule-warning">';
            echo 'این نتیجه فقط پیش‌نمایش است و هنوز هیچ تغییری در رزرو، موجودی یا مبلغ ایجاد نشده است.';
            echo '</p>';

            $difference_type = (string) (
                $preview['difference_type']
                ?? ''
            );

            $old_unit_count = (int) (
                $preview['old_unit_count']
                ?? 0
            );

            $new_unit_count = (int) (
                $preview['new_unit_count']
                ?? 0
            );

            $items_changed = ! empty(
                $preview['items_changed']
            );

            $commit_allowed = (
                $items_changed
                && $old_unit_count > 0
                && $new_unit_count > 0
                && array_key_exists( 'updated_at', $preview )
                && is_string( $preview['pricing_hash'] ?? null )
                && preg_match( '/^[a-f0-9]{64}$/D', $preview['pricing_hash'] ) === 1
                && is_string( $preview['preview_token'] ?? null )
                && $preview['preview_token'] !== ''
                && is_string( $preview['reservation_snapshot'] ?? null )
                && preg_match(
                    '/^[a-f0-9]{64}$/D',
                    $preview['reservation_snapshot']
                ) === 1
                && in_array(
                    $difference_type,
                    [
                        'none',
                        'payable',
                        'refundable',
                    ],
                    true
                )
            );

            if ( $commit_allowed ) {
                self::render_commit_form(
                    $reservation,
                    $difference_type,
                    abs( $difference ),
                    $currency,
                    $preview['preview_token']
                );

            } else {
                echo '<div class="gfcb-reschedule-commit-blocked">';

                if ( ! $items_changed ) {
                    echo 'واحدهای انتخاب‌شده با واحدهای فعلی سفارش یکسان هستند.';

                } elseif (
                    $old_unit_count <= 0
                    || $new_unit_count <= 0
                ) {
                    echo 'واحدهای فعلی یا جدید سفارش معتبر نیستند.';

                } elseif (
                    ! array_key_exists(
                        'updated_at',
                        $preview
                    )
                ) {
                    echo 'نسخه سفارش برای اعمال تغییر معتبر نیست. دوباره موجودی و قیمت را بررسی کنید.';

                } else {
                    echo 'این تغییر در شرایط فعلی قابل اعمال نیست.';
                }

                echo '</div>';
            }
            
        }

        echo '</div>';
    }

    private static function render_commit_form(
        object $reservation,
        string $difference_type,
        float $difference_amount,
        string $currency,
        string $preview_token
    ): void {
        $has_adjustment = in_array(
            $difference_type,
            [ 'payable', 'refundable' ],
            true
        );

        $is_payable = $difference_type === 'payable';
        $difference_amount = round( $difference_amount, 2 );

        if (
            $has_adjustment
            && (
                ! is_finite( $difference_amount )
                || $difference_amount <= 0
            )
        ) {
            echo '<p class="gfcb-reschedule-warning">مبلغ اختلاف معتبر نیست؛ پیش‌نمایش را دوباره بگیرید.</p>';
            return;
        }

        if ( $has_adjustment && $is_payable ) {
            $balance = GFCB_Wallet::balance(
                (int) $reservation->user_id,
                GFCB_Wallet::CURRENCY_IRT
            );

            $available = round(
                (float) ( $balance['available'] ?? 0 ),
                2
            );

            if (
                ! is_finite( $available )
                || $available < $difference_amount
            ) {
                $shortage = is_finite( $available )
                    ? max( 0, $difference_amount - $available )
                    : $difference_amount;

                echo '<div class="gfcb-reschedule-commit-blocked">';
                echo '<strong>موجودی کیف پول مشتری برای این تغییر کافی نیست.</strong>';
                echo '<p>کسری موجودی: <b>'
                    . esc_html(
                        self::money_number( $shortage )
                        . ' '
                        . $currency
                    )
                    . '</b></p>';
                echo '<p>کاربر ابتدا از بخش کیف پول حساب خود موجودی را افزایش دهد؛ سپس موجودی و قیمت دوباره بررسی شود. تا قبل از تسویه، زمان فعلی سفارش تغییر نمی‌کند.</p>';
                echo '</div>';
                return;
            }
        }

        echo '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '" class="gfcb-reschedule-commit-form">';

        wp_nonce_field(
            self::COMMIT_ACTION . '_' . (int) $reservation->id,
            'gfcb_reschedule_commit_nonce'
        );

        echo '<input type="hidden" name="action" value="'
            . esc_attr( self::COMMIT_ACTION )
            . '">';
        echo '<input type="hidden" name="reservation_id" value="'
            . esc_attr( (int) $reservation->id )
            . '">';
        echo '<input type="hidden" name="gfcb_reschedule_preview_token" value="'
            . esc_attr( $preview_token )
            . '">';

        if ( $has_adjustment ) {
            echo '<div class="gfcb-reschedule-adjustment-confirm is-'
                . esc_attr( $difference_type )
                . '">';

            echo '<strong>'
                . (
                    $is_payable
                        ? 'برداشت مابه‌التفاوت از کیف پول'
                        : 'بازگشت مابه‌التفاوت به کیف پول'
                )
                . '</strong>';

            echo '<p>مبلغ: <b>'
                . esc_html(
                    self::money_number( $difference_amount )
                    . ' '
                    . $currency
                )
                . '</b></p>';

            echo '<p>'
                . (
                    $is_payable
                        ? 'با تأیید این فرم، مبلغ از کیف پول مشتری برداشت می‌شود.'
                        : 'با تأیید این فرم، مبلغ به کیف پول مشتری واریز می‌شود.'
                )
                . ' تغییر موجودی و تسویه در یک عملیات انجام می‌شوند.</p>';

            echo '<label class="gfcb-reschedule-adjustment-field">';
            echo '<span>توضیحات اختیاری</span>';
            echo '<textarea name="adjustment_note" rows="2" maxlength="2000" placeholder="توضیحات تغییر زمان و تسویه"></textarea>';
            echo '</label>';
            echo '</div>';
        }

        echo '<label class="gfcb-reschedule-adjustment-checkbox">';
        echo '<input type="checkbox" name="confirm_reschedule" value="1" required>';
        echo '<span>'
            . (
                $has_adjustment
                    ? 'تغییر زمان و تسویه نمایش‌داده‌شده از طریق کیف پول را تأیید می‌کنم.'
                    : 'تغییر زمان رزرو بدون اختلاف مبلغ را تأیید می‌کنم.'
            )
            . '</span>';
        echo '</label>';

        echo '<button type="submit" class="button button-primary gfcb-order-action-wide">';
        echo $has_adjustment
            ? 'تسویه کیف پول و اعمال تغییر زمان'
            : 'اعمال قطعی تغییر زمان';
        echo '</button>';
        echo '</form>';
    }

    private static function render_price_row(
        string $label,
        float $amount,
        string $currency,
        string $class = ''
    ): void {
        echo '<div class="gfcb-reschedule-price-row'
            . (
                $class !== ''
                    ? ' is-' . esc_attr( $class )
                    : ''
            )
            . '">';

        echo '<span>'
            . esc_html( $label )
            . '</span>';

        echo '<b>'
            . esc_html(
                self::money_number(
                    $amount
                )
            )
            . ' '
            . esc_html( $currency )
            . '</b>';

        echo '</div>';
    }
    
    private static function normalize_digits(
        string $value
    ): string {
        return str_replace(
            [
                '۰',
                '۱',
                '۲',
                '۳',
                '۴',
                '۵',
                '۶',
                '۷',
                '۸',
                '۹',
                '٠',
                '١',
                '٢',
                '٣',
                '٤',
                '٥',
                '٦',
                '٧',
                '٨',
                '٩',
            ],
            [
                '0',
                '1',
                '2',
                '3',
                '4',
                '5',
                '6',
                '7',
                '8',
                '9',
                '0',
                '1',
                '2',
                '3',
                '4',
                '5',
                '6',
                '7',
                '8',
                '9',
            ],
            $value
        );
    }

    private static function input_date_to_gregorian(
        string $date
    ): string {
        $date = self::normalize_digits(
            trim( $date )
        );

        if (
            ! preg_match(
                '/^(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})$/',
                $date,
                $matches
            )
        ) {
            return '';
        }

        $year  = (int) $matches[1];
        $month = (int) $matches[2];
        $day   = (int) $matches[3];

        /*
         * سال کمتر از 1700 به‌عنوان تاریخ شمسی در نظر گرفته می‌شود.
         */
        if ( $year < 1700 ) {
            if (
                ! class_exists(
                    'GFCB_Jalali'
                )
            ) {
                return '';
            }

            [
                $gy,
                $gm,
                $gd,
            ] = GFCB_Jalali::jalali_to_gregorian(
                $year,
                $month,
                $day
            );

            $gregorian = sprintf(
                '%04d-%02d-%02d',
                $gy,
                $gm,
                $gd
            );

            return self::valid_date(
                $gregorian
            )
                ? $gregorian
                : '';
        }

        $gregorian = sprintf(
            '%04d-%02d-%02d',
            $year,
            $month,
            $day
        );

        return self::valid_date(
            $gregorian
        )
            ? $gregorian
            : '';
    }

    private static function to_fa_digits(
        string $value
    ): string {
        return str_replace(
            [
                '0',
                '1',
                '2',
                '3',
                '4',
                '5',
                '6',
                '7',
                '8',
                '9',
            ],
            [
                '۰',
                '۱',
                '۲',
                '۳',
                '۴',
                '۵',
                '۶',
                '۷',
                '۸',
                '۹',
            ],
            $value
        );
    }

    private static function gregorian_to_jalali_input(
        string $gdate
    ): string {
        if (
            ! self::valid_date( $gdate )
            || ! class_exists(
                'GFCB_Jalali'
            )
        ) {
            return $gdate;
        }

        [
            $gy,
            $gm,
            $gd,
        ] = array_map(
            'intval',
            explode(
                '-',
                $gdate
            )
        );

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            $gy,
            $gm,
            $gd
        );

        return self::to_fa_digits(
            sprintf(
                '%04d/%02d/%02d',
                $jy,
                $jm,
                $jd
            )
        );
    }
    
    private static function format_jalali_datetime(
        string $mysql_datetime
    ): string {
        $mysql_datetime = trim(
            $mysql_datetime
        );

        if (
            $mysql_datetime === ''
            || $mysql_datetime === '0000-00-00 00:00:00'
        ) {
            return '—';
        }

        $datetime = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $mysql_datetime,
            wp_timezone()
        );

        if ( ! $datetime ) {
            return $mysql_datetime;
        }

        $jdate = self::gregorian_to_jalali_input(
            $datetime->format(
                'Y-m-d'
            )
        );

        return $jdate
            . ' — '
            . self::to_fa_digits(
                $datetime->format(
                    'H:i'
                )
            );
    }
    
    private static function display_unit_label(
        string $label,
        string $calendar_type
    ): string {
        $label = trim(
            $label
        );

        if ( $label === '' ) {
            return '—';
        }

        if ( $calendar_type === 'hourly' ) {
            if (
                preg_match(
                    '/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})(?::\d{2})?$/',
                    $label,
                    $matches
                )
            ) {
                return self::gregorian_to_jalali_input(
                    $matches[1]
                )
                    . ' — '
                    . self::to_fa_digits(
                        $matches[2]
                    );
            }

            return self::to_fa_digits(
                $label
            );
        }

        if (
            preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $label
            )
        ) {
            return self::gregorian_to_jalali_input(
                $label
            );
        }

        return self::to_fa_digits(
            $label
        );
    }

    private static function valid_date(
        string $date
    ): bool {
        $datetime = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date,
            wp_timezone()
        );

        return $datetime
            && $datetime->format(
                'Y-m-d'
            ) === $date;
    }

    private static function valid_time(
        string $time
    ): bool {
        $datetime = DateTimeImmutable::createFromFormat(
            '!H:i:s',
            $time,
            wp_timezone()
        );

        return $datetime
            && $datetime->format(
                'H:i:s'
            ) === $time;
    }



    private static function transient_key(
        int $reservation_id
    ): string {
        return 'gfcb_reschedule_preview_'
            . get_current_user_id()
            . '_'
            . $reservation_id;
    }

    private static function store_result(
        int $reservation_id,
        array $result,
        array $ticket_context
    ): void {
        $result['ticket_id'] = $ticket_context['ticket_id'];
        $result['ticket_version'] = $ticket_context['ticket_version'];
        $result['preview_token'] = wp_generate_uuid4();

        set_transient(
            self::transient_key(
                $reservation_id
            ),
            $result,
            self::TRANSIENT_TTL
        );
    }

    private static function redirect(
        int $reservation_id,
        int $ticket_id
    ): void {
        $args = [
            'page' => 'gfcb',
            'view' => $reservation_id,
            'gfcb_reschedule_preview' => 1,
        ];

        if ( $ticket_id > 0 ) {
            $args['gfcb_change_ticket'] = $ticket_id;
        }

        wp_safe_redirect(
            add_query_arg(
                $args,
                admin_url( 'admin.php' )
            )
                . '#gfcb-reschedule-'
                . $reservation_id
        );

        exit;
    }
}