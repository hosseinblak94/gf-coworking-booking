<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * صفحه مدیریت درخواست‌های مرتبط با سفارش.
 */
class GFCB_Admin_Order_Requests {

    private const PAGE_SLUG = 'gfcb-order-requests';

    public static function init(): void {
        add_action(
            'admin_post_gfcb_order_request_review',
            [ __CLASS__, 'handle_review' ]
        );
    }

    /**
     * تعداد درخواست‌های نیازمند رسیدگی.
     */
    public static function pending_count(): int {
        if ( ! class_exists( 'GFCB_Order_Requests' ) ) {
            return 0;
        }

        return GFCB_Order_Requests::count(
            [
                'status' => GFCB_Order_Requests::STATUS_PENDING,
            ]
        );
    }

    /**
     * صفحه اصلی مدیریت درخواست‌ها.
     */
    public static function render(): void {
        self::require_access();

        $request_id = absint(
            $_GET['view'] ?? 0
        );

        echo '<div class="wrap gfcb-admin-wrap gfcb-support-page" data-case="request" dir="rtl">';
        GFCB_Support_Notifications::tabs();

        self::render_notice();

        if ( $request_id > 0 ) {
            self::render_single(
                $request_id
            );
        } else {
            self::render_list();
        }

        echo '</div>';
    }

    /**
     * فهرست درخواست‌ها.
     */
    private static function render_list(): void {
        require_once GFCB_PATH
            . 'includes/admin/class-gfcb-admin-tickets.php';

        GFCB_Admin_Tickets::render_list(
            'request'
        );
    }

    /**
     * جزئیات درخواست.
     */
    private static function render_single(
        int $request_id
    ): void {
        $request = GFCB_Order_Requests::get(
            $request_id
        );

        if ( ! $request ) {
            echo '<div class="notice notice-error"><p>';
            echo 'درخواست موردنظر یافت نشد.';
            echo '</p></div>';
            return;
        }

        $reservation = GFCB_Reservation::get(
            (int) $request->reservation_id
        );

        $user = get_userdata(
            (int) $request->user_id
        );

        $messages = GFCB_Order_Requests::messages(
            $request_id,
            true
        );

        $type_labels   = GFCB_Order_Requests::type_labels();
        $status_labels = GFCB_Order_Requests::status_labels();

        $request_type = sanitize_key(
            (string) $request->request_type
        );

        $request_status = sanitize_key(
            (string) $request->status
        );

        $booking_number = $reservation
            ? trim(
                (string) (
                    $reservation->booking_number
                    ?? $reservation->tracking_code
                    ?? ''
                )
            )
            : '';

        if ( $booking_number === '' ) {
            $booking_number = '#'
                . (int) $request->reservation_id;
        }

        $customer_name = $user
            ? trim(
                (string) $user->display_name
            )
            : '';

        if ( $customer_name === '' ) {
            $customer_name = 'کاربر #'
                . (int) $request->user_id;
        }

        $list_url = add_query_arg(
            [
                'page' => 'gfcb-tickets',
                'support_type' => 'request',
            ],
            admin_url( 'admin.php' )
        );

        $reservation_url = add_query_arg(
            [
                'page' => 'gfcb',
                'view' => (int) $request->reservation_id,
            ],
            admin_url( 'admin.php' )
        );

        echo '<div class="gfcb-panel-page-head">';
        echo '<div>';
        echo '<a href="'
            . esc_url( $list_url )
            . '">← بازگشت به درخواست‌ها</a>';
        echo '<h1>';
        echo esc_html(
            $type_labels[ $request_type ]
            ?? 'درخواست سفارش'
        );
        echo '</h1>';
        echo '<p>درخواست '
            . esc_html( (string) $request->request_number )
            . ' برای سفارش '
            . esc_html( $booking_number )
            . '</p>';
        echo '</div>';

        echo self::status_badge(
            $request_status,
            $status_labels[ $request_status ]
            ?? $request_status
        );

        echo '</div>';

        echo '<div class="gfcb-admin-two-col">';

        echo '<div class="gfcb-panel-card">';

        echo '<div class="gfcb-adm-res-summary-grid">';

        self::render_summary_item(
            'مشتری',
            $customer_name
        );

        self::render_summary_item(
            'شماره سفارش',
            $booking_number,
            $reservation_url
        );

        self::render_summary_item(
            'نوع درخواست',
            $type_labels[ $request_type ]
            ?? $request_type
        );

        self::render_summary_item(
            'تاریخ ثبت',
            self::format_datetime(
                (string) $request->created_at
            )
        );

        echo '</div>';

        echo '<h2>تاریخچه پیام‌ها</h2>';

        if ( empty( $messages ) ) {
            echo '<p>پیامی برای این درخواست ثبت نشده است.</p>';
        } else {
            echo '<div class="gfcb-request-admin-thread">';

            foreach ( $messages as $message ) {
                $author_type = sanitize_key(
                    (string) $message->author_type
                );

                $author_label = $author_type === 'customer'
                    ? 'مشتری'
                    : (
                        $author_type === 'admin'
                            ? 'مدیر'
                            : 'سیستم'
                    );

                echo '<div class="gfcb-request-admin-message is-'
                    . esc_attr( $author_type )
                    . (
                        (int) $message->is_internal === 1
                            ? ' is-internal'
                            : ''
                    )
                    . '">';

                echo '<div><strong>'
                    . esc_html( $author_label )
                    . '</strong><time>'
                    . esc_html(
                        self::format_datetime(
                            (string) $message->created_at
                        )
                    )
                    . '</time></div>';

                echo '<p>'
                    . nl2br(
                        esc_html(
                            (string) $message->message
                        )
                    )
                    . '</p>';

                if ( (int) $message->is_internal === 1 ) {
                    echo '<small>یادداشت داخلی مدیریت</small>';
                }

                echo '</div>';
            }

            echo '</div>';
        }

        if (
            ! GFCB_Tickets::mark_admin_seen(
                'request',
                $request_id,
                $messages
            )
        ) {
            echo '<div class="notice notice-warning inline"><p>ثبت مشاهده این درخواست انجام نشد؛ ممکن است برچسب خوانده‌نشده باقی بماند.</p></div>';
        }

        echo '</div>';

        echo '<aside class="gfcb-panel-card">';

        echo '<h2>بررسی درخواست</h2>';

        if (
            $request_type === 'cancel'
            && $reservation
            && (int) $reservation->user_id
                === (int) $request->user_id
        ) {
            echo '<details class="gfcb-support-order-tools">';
            echo '<summary>راهنمای قانون فعلی تقویم</summary>';

            echo '<div class="notice notice-info inline"><p>'
                . esc_html(
                    GFCB_Refund_Policy::description(
                        (int) $reservation->calendar_id
                    )
                )
                . '</p></div>';

            echo '<p class="description">این راهنما قانون فعلی تقویم است و سیاست تاریخی این پرونده قدیمی را بازسازی نمی‌کند. نتیجه بررسی پرونده نیز به‌تنهایی سفارش یا وجه را تغییر نمی‌دهد.</p>';

            echo '</details>';
        }

        if (
            $reservation
            && (int) $reservation->user_id === (int) $request->user_id
            && current_user_can( 'manage_options' )
            && GFCB_Order_Status::holds_inventory(
                (string) $reservation->status
            )
        ) {
            echo '<p><a class="button button-primary" href="'
                . esc_url(
                    $reservation_url
                    . '#gfcb-reschedule-'
                    . (int) $reservation->id
                )
                . '">تغییر زمان در جزئیات سفارش</a></p>';
        }

        echo '<div class="notice notice-info inline"><p>';
        echo 'تغییر وضعیت این پرونده به‌تنهایی وضعیت سفارش را تغییر نمی‌دهد. ';
        echo 'لغو، تغییر رزرو و بازپرداخت باید از عملیات Workflow سفارش انجام شوند.';
        echo '</p></div>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_order_request_review_'
                . $request_id,
            'gfcb_order_request_review_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_order_request_review">';
        echo '<input type="hidden" name="request_id" value="'
            . esc_attr( $request_id )
            . '">';
        echo '<input type="hidden" name="row_version" value="'
            . esc_attr( (int) $request->row_version )
            . '">';

        echo '<table class="form-table gfcb-panel-form-table"><tbody>';

        echo '<tr><th><label for="gfcb-request-status">وضعیت</label></th><td>';

        echo '<select id="gfcb-request-status" name="status" required>';

        $review_statuses = [
            GFCB_Order_Requests::STATUS_IN_REVIEW,
            GFCB_Order_Requests::STATUS_APPROVED,
            GFCB_Order_Requests::STATUS_REJECTED,
            GFCB_Order_Requests::STATUS_CLOSED,
        ];

        foreach ( $review_statuses as $status_key ) {
            echo '<option value="'
                . esc_attr( $status_key )
                . '" '
                . selected(
                    $request_status,
                    $status_key,
                    false
                )
                . '>'
                . esc_html(
                    $status_labels[ $status_key ]
                    ?? $status_key
                )
                . '</option>';
        }

        echo '</select>';
        echo '</td></tr>';

        echo '<tr><th><label for="gfcb-request-reply">پاسخ مدیر</label></th><td>';
        echo '<textarea id="gfcb-request-reply" name="reply" rows="6" class="large-text" maxlength="10000"></textarea>';
        echo '<p class="description">این پاسخ برای مشتری در پنل حساب نمایش داده می‌شود.</p>';
        echo '</td></tr>';

        echo '</tbody></table>';

        submit_button(
            'ثبت نتیجه بررسی'
        );

        echo '</form>';

        echo '</aside>';

        echo '</div>';
    }

    /**
     * ثبت پاسخ و وضعیت بررسی.
     */
    public static function handle_review(): void {
        self::require_access();

        $request_id = absint(
            $_POST['request_id'] ?? 0
        );

        if ( $request_id <= 0 ) {
            wp_die(
                'شناسه درخواست معتبر نیست.',
                'درخواست نامعتبر',
                [
                    'response' => 400,
                ]
            );
        }

        check_admin_referer(
            'gfcb_order_request_review_'
                . $request_id,
            'gfcb_order_request_review_nonce'
        );

        $status = sanitize_key(
            (string) (
                $_POST['status'] ?? ''
            )
        );

        $reply = sanitize_textarea_field(
            wp_unslash(
                $_POST['reply'] ?? ''
            )
        );

        $row_version = absint(
            $_POST['row_version'] ?? 0
        );

        if ( $row_version <= 0 ) {
            wp_die(
                'نسخه درخواست ارسال نشده یا معتبر نیست؛ صفحه را تازه کنید.',
                'درخواست نامعتبر',
                [
                    'response' => 400,
                    'back_link' => true,
                ]
            );
        }

        $result = GFCB_Order_Requests::review(
            $request_id,
            $status,
            get_current_user_id(),
            $reply,
            $row_version
        );

        $redirect_args = [
            'page' => self::PAGE_SLUG,
            'view' => $request_id,
        ];

        if ( is_wp_error( $result ) ) {
            $redirect_args['gfcb_request_error'] = rawurlencode(
                $result->get_error_message()
            );
        } else {
            $redirect_args['gfcb_request_saved'] = 1;
        }

        wp_safe_redirect(
            add_query_arg(
                $redirect_args,
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    private static function render_notice(): void {
        if ( ! empty( $_GET['gfcb_request_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo 'نتیجه بررسی درخواست ذخیره شد.';
            echo '</p></div>';
        }

        if ( ! empty( $_GET['gfcb_request_error'] ) ) {
            echo '<div class="notice notice-error"><p>';
            echo esc_html(
                sanitize_text_field(
                    wp_unslash(
                        $_GET['gfcb_request_error']
                    )
                )
            );
            echo '</p></div>';
        }
    }

    private static function render_summary_item(
        string $label,
        string $value,
        string $url = ''
    ): void {
        echo '<div class="gfcb-adm-res-summary-item">';
        echo '<span>' . esc_html( $label ) . '</span>';

        if ( $url !== '' ) {
            echo '<a href="'
                . esc_url( $url )
                . '"><strong>'
                . esc_html( $value )
                . '</strong></a>';
        } else {
            echo '<strong>'
                . esc_html( $value )
                . '</strong>';
        }

        echo '</div>';
    }

    private static function status_badge(
        string $status,
        string $label
    ): string {
        $tone = 'warning';

        if (
            in_array(
                $status,
                [
                    GFCB_Order_Requests::STATUS_APPROVED,
                    GFCB_Order_Requests::STATUS_ANSWERED,
                    GFCB_Order_Requests::STATUS_CLOSED,
                ],
                true
            )
        ) {
            $tone = 'success';
        } elseif (
            in_array(
                $status,
                [
                    GFCB_Order_Requests::STATUS_REJECTED,
                    GFCB_Order_Requests::STATUS_CANCELLED,
                ],
                true
            )
        ) {
            $tone = 'danger';
        } elseif (
            $status
            === GFCB_Order_Requests::STATUS_IN_REVIEW
        ) {
            $tone = 'info';
        }

        return '<span class="gfcb-badge gfcb-badge-'
            . esc_attr( $tone )
            . '">'
            . esc_html( $label )
            . '</span>';
    }

    private static function format_datetime(
        string $datetime
    ): string {
        return GFCB_Account_Date::datetime(
            $datetime
        );
    }

    private static function require_access(): void {
        if (
            current_user_can( 'manage_options' )
            || current_user_can( 'gfcb_manage_reservations' )
        ) {
            return;
        }

        wp_die(
            'شما اجازه مدیریت درخواست‌های سفارش را ندارید.',
            'دسترسی غیرمجاز',
            [
                'response' => 403,
            ]
        );
    }
}