<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * رابط تیکتینگ در پنل حساب مشتری.
 */
class GFCB_Account_Tickets {

    private const PAGE_SIZE = 15;

    private static ?string $post_notice = null;

    public static function init(): void {
        add_action(
            'template_redirect',
            [ __CLASS__, 'handle_front_post' ],
            1
        );

        add_action(
            'wp_ajax_gfcb_ticket_order_preview',
            [ __CLASS__, 'ajax_order_preview' ]
        );
    }

    public static function handle_front_post(): void {
        if (
            is_admin()
            || wp_doing_ajax()
            || ! is_user_logged_in()
            || strtoupper(
                (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
            ) !== 'POST'
        ) {
            return;
        }

        $action = $_POST['gfcb_ticket_action'] ?? '';

        if (
            ! in_array(
                $action,
                [ 'create', 'reply' ],
                true
            )
        ) {
            return;
        }

        if (
            ! GFCB_Account_Settings::module_enabled(
                'tickets'
            )
        ) {
            self::$post_notice = self::notice(
                'بخش پشتیبانی غیرفعال است.',
                'error'
            );

            return;
        }

        self::$post_notice = $action === 'create'
            ? self::handle_create( get_current_user_id() )
            : self::handle_reply( get_current_user_id() );
    }

    public static function ajax_order_preview(): void {
        if (
            ! is_user_logged_in()
            || ! GFCB_Account_Settings::module_enabled(
                'tickets'
            )
        ) {
            wp_send_json_error(
                [ 'message' => 'دسترسی مجاز نیست.' ],
                403
            );
        }

        if (
            ! check_ajax_referer(
                'gfcb_ticket_preview',
                'nonce',
                false
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'نشست فرم منقضی شده است؛ صفحه را تازه کنید.',
                ],
                403
            );
        }

        $raw = $_POST['reservation_id'] ?? '';
        $context = $_POST['request_context'] ?? '';

        if (
            ! is_string( $raw )
            || ! preg_match(
                '/^[1-9][0-9]{0,18}$/D',
                $raw
            )
            || ! in_array(
                $context,
                [ 'support', 'order_cancel', 'order_change' ],
                true
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'سفارش یا نوع درخواست معتبر نیست.',
                ],
                400
            );
        }

        $reservation = GFCB_Reservation::get(
            absint( $raw )
        );

        if (
            ! $reservation
            || (int) $reservation->user_id
                !== get_current_user_id()
        ) {
            wp_send_json_error(
                [
                    'message' => 'سفارش موردنظر در دسترس نیست.',
                ],
                404
            );
        }

        $html = self::reservation_card(
            $reservation
        );

        if ( $context === 'order_cancel' ) {
            $calendar = GFCB_DB::get_calendar(
                (int) $reservation->calendar_id
            );

            $quote = $calendar
                ? GFCB_Refund_Policy::make_ticket_quote(
                    $reservation,
                    GFCB_Refund_Policy::settings(
                        (int) $reservation->calendar_id
                    ),
                    (string) $calendar->type,
                    time()
                )
                : new WP_Error(
                    'ticket_calendar_missing',
                    'سیاست تقویم سفارش در دسترس نیست.'
                );

            $html .= is_wp_error( $quote )
                ? self::notice(
                    $quote->get_error_message(),
                    'error'
                )
                : GFCB_Refund_Policy::quote_summary(
                    $quote
                );
        }

        wp_send_json_success(
            [ 'html' => $html ]
        );
    }

    private static function reservation_card(
        object $reservation
    ): string {
        if (
            (int) $reservation->user_id
            !== get_current_user_id()
        ) {
            return '';
        }

        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        $financial = GFCB_Order_Financials::breakdown(
            $reservation
        );

        $number = trim(
            (string) (
                $reservation->booking_number
                ?? $reservation->tracking_code
                ?? ''
            )
        );

        $number = $number !== ''
            ? $number
            : '#' . (int) $reservation->id;

        $money = static fn( $amount ): string =>
            number_format_i18n(
                (float) $amount,
                floor( (float) $amount ) === (float) $amount
                    ? 0
                    : 2
            )
            . ' '
            . $financial['currency_label'];

        $fields = [
            'شماره سفارش' => $number,
            'تقویم' => $calendar
                ? (string) $calendar->name
                : 'تقویم حذف‌شده',
            'وضعیت سفارش' => GFCB_Order_Status::label(
                (string) $reservation->status
            ),
            'تاریخ ثبت سفارش' => GFCB_Account_Date::date(
                (string) (
                    $reservation->created_at ?? ''
                )
            ),
            'اولین تاریخ رزرو' => GFCB_Account_Date::date(
                (string) (
                    $reservation->first_reservation_date ?? ''
                )
            ),
        ];

        foreach ( $financial['cost_rows'] as $row ) {
            $label = str_replace(
                'Coupon',
                'کوپن',
                (string) $row['label']
            );

            $fields[ $label ] = $money(
                $row['amount']
            );
        }

        $fields['مبلغ نهایی سفارش'] = $money(
            $financial['amount']
        );

        $fields['سهم ثبت‌شده کیف پول'] = $money(
            $financial['wallet_paid_total']
        );

        $fields['سهم تعیین‌شده درگاه'] = $money(
            $financial['gateway_payable_total']
        );

        $fields['بازگشت وجه ثبت‌شده به کیف پول'] = $money(
            $financial['refund_amount']
        );

        $html = '<section class="gfcb-ticket-order">';
        $html .= '<h2>مشخصات سفارش مرتبط</h2>';
        $html .= '<dl class="gfcb-ticket-order-grid">';

        foreach ( $fields as $label => $value ) {
            $row_class = match ( $label ) {
                'مبلغ نهایی سفارش' => 'is-total',
                'بازگشت وجه ثبت‌شده به کیف پول' => 'is-refund',
                default => '',
            };

            $html .= '<div class="'
                . esc_attr( $row_class )
                . '"><dt>'
                . esc_html( $label )
                . '</dt><dd><bdi>'
                . esc_html( (string) $value )
                . '</bdi></dd></div>';
        }

        $items = is_array( $reservation->items ?? null )
            ? $reservation->items
            : [];

        $units = [];

        foreach ( [ 'dates', 'anchors' ] as $key ) {
            foreach (
                is_array( $items[ $key ] ?? null )
                    ? $items[ $key ]
                    : []
                as $date
            ) {
                if ( is_string( $date ) ) {
                    $units[] = GFCB_Account_Date::date(
                        $date
                    );
                }
            }
        }

        foreach (
            is_array( $items['slots'] ?? null )
                ? $items['slots']
                : []
            as $slot
        ) {
            if (
                is_array( $slot )
                && is_string( $slot['gdate'] ?? null )
                && is_string( $slot['slot'] ?? null )
            ) {
                $units[] = GFCB_Account_Date::date(
                    $slot['gdate']
                ) . ' | ' . $slot['slot'];
            }
        }

        $html .= '</dl>';

        if ( $units !== [] ) {
            $html .= '<details class="gfcb-ticket-order-dates"'
                . ( count( $units ) <= 3 ? ' open' : '' )
                . '><summary>تاریخ و زمان‌های رزرو <span>'
                . esc_html(
                    number_format_i18n( count( $units ) )
                )
                . ' مورد</span></summary>';

            $html .= '<ul class="gfcb-ticket-order-units">';

            foreach ( $units as $unit ) {
                $html .= '<li><bdi>'
                    . esc_html( $unit )
                    . '</bdi></li>';
            }

            $html .= '</ul></details>';
        }

        return $html
            . '<p class="gfcb-ticket-order-note">مبلغ نهایی و سهم درگاه، به‌تنهایی تأیید وصول وجه نیستند. بازپرداخت نقدی تنها برای پرداخت قطعی معتبر بررسی می‌شود.</p>'
            . '</section>';
    }

    public static function render(
        int $user_id
    ): string {
        $user_id = absint( $user_id );

        if ( $user_id <= 0 ) {
            return self::notice(
                __( 'ابتدا وارد حساب کاربری شوید.', 'gfcb' ),
                'error'
            );
        }

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::module_enabled(
                'tickets'
            )
        ) {
            return self::notice(
                __( 'ماژول تیکت در حال حاضر غیرفعال است.', 'gfcb' ),
                'info'
            );
        }

        $notice = self::handle_post(
            $user_id
        );

        $ticket_id = absint(
            $_GET['gfcb_ticket_view'] ?? 0
        );

        if ( $ticket_id > 0 ) {
            return $notice
                . self::render_single(
                    $ticket_id,
                    $user_id
                );
        }

        if ( ! empty( $_GET['gfcb_ticket_new'] ) ) {
            return $notice
                . self::render_create_form(
                    $user_id
                );
        }

        return $notice
            . self::render_list(
                $user_id
            );
    }

    /**
     * پردازش فرم ایجاد یا پاسخ.
     */
    private static function handle_post(
        int $user_id
    ): string {
        if (
            ! isset( $_SERVER['REQUEST_METHOD'] )
            || strtoupper(
                sanitize_text_field(
                    wp_unslash(
                        $_SERVER['REQUEST_METHOD']
                    )
                )
            ) !== 'POST'
        ) {
            return '';
        }

        $action = sanitize_key(
            (string) (
                $_POST['gfcb_ticket_action'] ?? ''
            )
        );

        if (
            in_array(
                $action,
                [ 'create', 'reply' ],
                true
            )
        ) {
            return self::$post_notice
                ?? self::notice(
                    'درخواست پیش از نمایش صفحه پردازش نشد؛ صفحه را تازه و دوباره تلاش کنید.',
                    'error'
                );
        }

        return '';
    }

    private static function handle_create(
        int $user_id
    ): string {
        if (
            ( $_POST['gfcb_ticket_editor_version'] ?? '' )
            !== '2'
        ) {
            return self::notice(
                'فرم قدیمی است؛ صفحه را تازه کنید. درخواستی ثبت نشد.',
                'error'
            );
        }

        foreach (
            [
                'gfcb_ticket_create_nonce',
                'request_context',
                'subject',
                'message',
                'category_id',
                'reservation_id',
                'priority',
            ]
            as $key
        ) {
            if (
                ! is_string(
                    $_POST[ $key ] ?? ''
                )
            ) {
                return self::notice(
                    'ساختار داده ارسالی معتبر نیست.',
                    'error'
                );
            }
        }
        if (
            ! isset( $_POST['gfcb_ticket_create_nonce'] )
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['gfcb_ticket_create_nonce']
                    )
                ),
                'gfcb_ticket_create'
            )
        ) {
            return self::notice(
                __( 'درخواست نامعتبر است. صفحه را تازه کنید.', 'gfcb' ),
                'error'
            );
        }


        $category_id = absint(
            $_POST['category_id'] ?? 0
        );

        $reservation_id = absint(
            $_POST['reservation_id'] ?? 0
        );

        $request_context = sanitize_key(
            wp_unslash(
                $_POST['request_context'] ?? ''
            )
        );

        if (
            ! in_array(
                $request_context,
                [
                    'support',
                    'order_change',
                    'order_cancel',
                ],
                true
            )
        ) {
            return self::notice(
                'نوع پرونده را مشخص کنید: پشتیبانی، لغو رزرو یا تغییر زمان رزرو.',
                'error'
            );
        }

        $subject = sanitize_text_field(
            wp_unslash(
                $_POST['subject'] ?? ''
            )
        );

        $subject = GFCB_Tickets::normalize_subject(
            $subject,
            $request_context
        );

        $message = sanitize_textarea_field(
            wp_unslash(
                $_POST['message'] ?? ''
            )
        );

        $priority = sanitize_key(
            (string) (
                $_POST['priority']
                ?? GFCB_Tickets::PRIORITY_NORMAL
            )
        );

        $nonce_value = sanitize_text_field(
            wp_unslash(
                $_POST['gfcb_ticket_create_nonce']
            )
        );

        $idempotency_key = hash(
            'sha256',
            implode(
                '|',
                [
                    'account-ticket-create',
                    $user_id,
                    $category_id,
                    $reservation_id,
                    $request_context,
                    $nonce_value,
                    hash( 'sha256', $subject ),
                    hash( 'sha256', $message ),
                ]
            )
        );

        $ticket = GFCB_Tickets::create(
            $user_id,
            $category_id,
            $subject,
            $message,
            $reservation_id,
            $priority,
            $idempotency_key,
            $request_context
        );

        if ( is_wp_error( $ticket ) ) {
            return self::notice(
                $ticket->get_error_message(),
                'error'
            );
        }

        $ticket_url = GFCB_Account_Shortcode::account_url(
            'tickets',
            [
                'gfcb_ticket_view' => (int) $ticket->id,
            ]
        );

        wp_safe_redirect(
            $ticket_url,
            303
        );

        exit;
    }

    private static function handle_reply(
        int $user_id
    ): string {
        if (
            ! isset( $_POST['gfcb_ticket_reply_nonce'] )
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['gfcb_ticket_reply_nonce']
                    )
                ),
                'gfcb_ticket_reply'
            )
        ) {
            return self::notice(
                __( 'درخواست نامعتبر است. صفحه را تازه کنید.', 'gfcb' ),
                'error'
            );
        }

        $ticket_id = absint(
            $_POST['ticket_id'] ?? 0
        );

        $message = sanitize_textarea_field(
            wp_unslash(
                $_POST['message'] ?? ''
            )
        );

        if (
            $ticket_id <= 0
            || $message === ''
        ) {
            return self::notice(
                __( 'متن پاسخ را وارد کنید.', 'gfcb' ),
                'error'
            );
        }

        if (
            ! GFCB_Tickets::user_can_access(
                $ticket_id,
                $user_id
            )
        ) {
            return self::notice(
                __( 'شما به این تیکت دسترسی ندارید.', 'gfcb' ),
                'error'
            );
        }

        $nonce_value = sanitize_text_field(
            wp_unslash(
                $_POST['gfcb_ticket_reply_nonce']
            )
        );

        $idempotency_key = hash(
            'sha256',
            implode(
                '|',
                [
                    'account-ticket-reply',
                    $ticket_id,
                    $user_id,
                    $nonce_value,
                    hash( 'sha256', $message ),
                ]
            )
        );

        $result = GFCB_Tickets::add_message(
            $ticket_id,
            'customer',
            $user_id,
            $message,
            false,
            $idempotency_key
        );

        if ( is_wp_error( $result ) ) {
            return self::notice(
                $result->get_error_message(),
                'error'
            );
        }

        wp_safe_redirect(
            GFCB_Account_Shortcode::account_url(
                'tickets',
                [
                    'gfcb_ticket_view' => $ticket_id,
                ]
            ),
            303
        );

        exit;
    }

    /**
     * فهرست تیکت‌ها.
     */
    private static function render_list(
        int $user_id
    ): string {
        $page = max(
            1,
            absint(
                $_GET['gfcb_ticket_page'] ?? 1
            )
        );

        $offset = (
            $page - 1
        ) * self::PAGE_SIZE;

        $tickets = GFCB_Tickets::query(
            [
                'user_id' => $user_id,
                'limit'   => self::PAGE_SIZE,
                'offset'  => $offset,
            ]
        );

        $total = GFCB_Tickets::count(
            [
                'user_id' => $user_id,
            ]
        );

        $total_pages = max(
            1,
            (int) ceil(
                $total / self::PAGE_SIZE
            )
        );

        $status_labels   = GFCB_Tickets::status_labels();
        $priority_labels = GFCB_Tickets::priority_labels();

        $category_map = [];

        foreach ( GFCB_Tickets::categories( false ) as $category ) {
            $category_map[ (int) $category->id ] = (string) $category->name;
        }

        $new_url = GFCB_Account_Shortcode::account_url(
            'tickets',
            [
                'gfcb_ticket_new' => 1,
            ]
        );

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'پشتیبانی', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'تیکت‌های من', 'gfcb' ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'پرسش‌ها و مکاتبات پشتیبانی خود را مدیریت کنید.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>

            <a
                class="gfcb-account-button gfcb-account-button-primary"
                href="<?php echo esc_url( $new_url ); ?>"
            >
                <span class="dashicons dashicons-plus-alt2"></span>
                <?php echo esc_html__( 'تیکت جدید', 'gfcb' ); ?>
            </a>
        </div>

        <section class="gfcb-account-panel">
            <?php if ( empty( $tickets ) ) : ?>
                <div class="gfcb-account-empty">
                    <span class="dashicons dashicons-sos"></span>
                    <p>
                        <?php
                        echo esc_html__(
                            'هنوز تیکتی ثبت نکرده‌اید.',
                            'gfcb'
                        );
                        ?>
                    </p>

                    <a
                        class="gfcb-account-button gfcb-account-button-primary"
                        href="<?php echo esc_url( $new_url ); ?>"
                    >
                        <?php echo esc_html__( 'ثبت اولین تیکت', 'gfcb' ); ?>
                    </a>
                </div>
            <?php else : ?>
                <div class="gfcb-account-ticket-list">
                    <?php foreach ( $tickets as $ticket ) : ?>
                        <?php
                        $status = sanitize_key(
                            (string) $ticket->status
                        );

                        $priority = sanitize_key(
                            (string) $ticket->priority
                        );

                        $view_url = GFCB_Account_Shortcode::account_url(
                            'tickets',
                            [
                                'gfcb_ticket_view' => (int) $ticket->id,
                            ]
                        );
                        ?>
                        <a
                            class="gfcb-account-ticket-card"
                            href="<?php echo esc_url( $view_url ); ?>"
                        >
                            <span
                                class="gfcb-account-ticket-icon"
                                aria-hidden="true"
                            >
                                <span class="dashicons dashicons-sos"></span>
                            </span>

                            <span class="gfcb-account-ticket-copy">
                                <strong>
                                    <?php echo esc_html( (string) $ticket->subject ); ?>
                                </strong>

                                <small class="gfcb-account-ticket-meta">
                                    <span
                                        class="gfcb-account-ticket-number"
                                        dir="ltr"
                                    >
                                        <?php echo esc_html( (string) $ticket->ticket_number ); ?>
                                    </span>

                                    <span>
                                        <?php
                                        echo esc_html(
                                            $category_map[ (int) $ticket->category_id ]
                                            ?? __( 'بدون دسته‌بندی', 'gfcb' )
                                        );
                                        ?>
                                    </span>
                                </small>

                                <time dir="ltr">
                                    <?php
                                    echo esc_html(
                                        self::format_datetime(
                                            (string) $ticket->last_message_at
                                        )
                                    );
                                    ?>
                                </time>
                            </span>

                            <span class="gfcb-account-ticket-badges">
                                <span class="gfcb-account-ticket-status is-<?php echo esc_attr( $status ); ?>">
                                    <?php
                                    echo esc_html(
                                        $status_labels[ $status ]
                                        ?? $status
                                    );
                                    ?>
                                </span>

                                <span class="gfcb-account-ticket-priority is-<?php echo esc_attr( $priority ); ?>">
                                    <?php
                                    echo esc_html(
                                        $priority_labels[ $priority ]
                                        ?? $priority
                                    );
                                    ?>
                                </span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if ( $total_pages > 1 ) : ?>
                    <nav class="gfcb-account-pagination">
                        <?php for ( $number = 1; $number <= $total_pages; $number++ ) : ?>
                            <a
                                class="<?php echo $number === $page ? 'is-active' : ''; ?>"
                                href="<?php
                                echo esc_url(
                                    GFCB_Account_Shortcode::account_url(
                                        'tickets',
                                        [
                                            'gfcb_ticket_page' => $number,
                                        ]
                                    )
                                );
                                ?>"
                            >
                                <?php echo esc_html( number_format_i18n( $number ) ); ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * فرم ایجاد تیکت.
     */
    private static function render_create_form(
        int $user_id
    ): string {


        $reservations = GFCB_Reservation::query(
            [
                'user_id' => $user_id,
                'limit'   => 100,
                'offset'  => 0,
                'orderby' => 'id',
                'order'   => 'DESC',
            ]
        );

        $categories = GFCB_Tickets::categories();

        $is_create_post = (
            strtoupper(
                (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
            ) === 'POST'
            && ( $_POST['gfcb_ticket_action'] ?? '' ) === 'create'
        );

        $form_source = $is_create_post
            ? $_POST
            : $_GET;

        $raw_reservation_id = $form_source['reservation_id']
            ?? '';

        $selected_reservation_id = (
            is_string( $raw_reservation_id )
            && preg_match(
                '/^[1-9][0-9]{0,18}$/D',
                $raw_reservation_id
            )
        )
            ? absint( $raw_reservation_id )
            : 0;

        $raw_category_id = $form_source['category_id'] ?? '0';

        $selected_category_id = (
            is_string( $raw_category_id )
            && preg_match(
                '/^[0-9]{1,18}$/D',
                $raw_category_id
            )
        )
            ? absint( $raw_category_id )
            : 0;

        $raw_context = $form_source['request_context']
            ?? 'support';

        $request_context = is_string( $raw_context )
            ? sanitize_key(
                wp_unslash( $raw_context )
            )
            : '';

        if (
            ! in_array(
                $request_context,
                [
                    'support',
                    'order_change',
                    'order_cancel',
                ],
                true
            )
        ) {
            $request_context = 'support';
        }

        $selected_reservation = null;

        foreach ( $reservations as $reservation ) {
            if (
                (int) $reservation->id
                === $selected_reservation_id
            ) {
                $selected_reservation = $reservation;
                break;
            }
        }

        if (
            ! $selected_reservation
            && $selected_reservation_id > 0
        ) {
            $candidate = GFCB_Reservation::get(
                $selected_reservation_id
            );

            if (
                $candidate
                && (int) $candidate->user_id === $user_id
            ) {
                $selected_reservation = $candidate;
                $reservations[] = $candidate;
            }
        }

        if ( ! $selected_reservation ) {
            $selected_reservation_id = 0;
        }
        

        $context_title = $request_context === 'order_change'
            ? 'درخواست تغییر سفارش'
            : (
                $request_context === 'order_cancel'
                    ? 'درخواست لغو سفارش'
                    : 'ثبت تیکت جدید'
            );

        $context_subject = $request_context === 'order_change'
            ? 'تغییر تاریخ یا مشخصات سفارش'
            : (
                $request_context === 'order_cancel'
                    ? 'لغو سفارش و بررسی بازپرداخت'
                    : ''
            );

        $subject_value = $context_subject;
        $message_value = '';
        $priority_value = GFCB_Tickets::PRIORITY_NORMAL;

        if ( $is_create_post ) {
            $raw_subject = $_POST['subject'] ?? '';
            $raw_message = $_POST['message'] ?? '';
            $raw_priority = $_POST['priority'] ?? '';

            if ( is_string( $raw_subject ) ) {
                $subject_value = sanitize_text_field(
                    wp_unslash( $raw_subject )
                );
            }

            if ( is_string( $raw_message ) ) {
                $message_value = sanitize_textarea_field(
                    wp_unslash( $raw_message )
                );
            }

            if ( is_string( $raw_priority ) ) {
                $candidate_priority = sanitize_key(
                    wp_unslash( $raw_priority )
                );

                if (
                    array_key_exists(
                        $candidate_priority,
                        GFCB_Tickets::priority_labels()
                    )
                ) {
                    $priority_value = $candidate_priority;
                }
            }
        }

        $list_url = GFCB_Account_Shortcode::account_url(
            'tickets'
        );

        wp_enqueue_script(
            'gfcb-ticket-refund-preview',
            GFCB_URL . 'assets/js/gfcb-ticket-refund-preview.js',
            [],
            GFCB_VERSION,
            true
        );

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <a
                    class="gfcb-account-back-link"
                    href="<?php echo esc_url( $list_url ); ?>"
                >
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                    <?php echo esc_html__( 'بازگشت به تیکت‌ها', 'gfcb' ); ?>
                </a>

                <h1 data-gfcb-ticket-context-heading><?php echo esc_html( $context_title ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'سفارش مرتبط را بررسی کرده و توضیحات کامل درخواست خود را بنویسید.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>
        </div>

        <form
            class="gfcb-account-panel gfcb-account-ticket-form"
            data-gfcb-ticket-editor
            data-preview-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
            data-preview-nonce="<?php echo esc_attr( wp_create_nonce( 'gfcb_ticket_preview' ) ); ?>"
            method="post"
            action="<?php
            echo esc_url(
                GFCB_Account_Shortcode::account_url(
                    'tickets',
                    [
                        'gfcb_ticket_new' => 1,
                    ]
                )
            );
            ?>"
        >
            <?php
            wp_nonce_field(
                'gfcb_ticket_create',
                'gfcb_ticket_create_nonce'
            );
            ?>

            <input
                type="hidden"
                name="gfcb_ticket_action"
                value="create"
            >

            <input
                type="hidden"
                name="gfcb_ticket_editor_version"
                value="2"
            >

            <div
                class="gfcb-ticket-types"
                role="radiogroup"
                aria-label="نوع پرونده"
            >
                <?php
                foreach (
                    [
                        'support' => 'تیکت پشتیبانی',
                        'order_cancel' => 'درخواست لغو رزرو',
                        'order_change' => 'درخواست تغییر زمان رزرو',
                    ]
                    as $key => $label
                ) :
                ?>
                    <label>
                        <input
                            type="radio"
                            name="request_context"
                            value="<?php echo esc_attr( $key ); ?>"
                            <?php checked( $request_context, $key ); ?>
                            required
                        >
                        <span><?php echo esc_html( $label ); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="gfcb-account-form-grid">


                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'اولویت', 'gfcb' ); ?></span>

                    <select name="priority">
                        <?php foreach ( GFCB_Tickets::priority_labels() as $key => $label ) : ?>
                            <option
                                value="<?php echo esc_attr( $key ); ?>"
                                <?php selected( $key, $priority_value ); ?>
                            >
                                <?php echo esc_html( $label ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <?php if ( ! empty( $categories ) ) : ?>
                    <label class="gfcb-account-field">
                        <span><?php echo esc_html__( 'دسته‌بندی تیکت', 'gfcb' ); ?></span>
                        <select name="category_id">
                            <option value="0" <?php selected( $selected_category_id, 0 ); ?>>
                                <?php echo esc_html__( 'بدون دسته‌بندی', 'gfcb' ); ?>
                            </option>
                            <?php foreach ( $categories as $category ) : ?>
                                <option
                                    value="<?php echo esc_attr( (int) $category->id ); ?>"
                                    <?php selected( $selected_category_id, (int) $category->id ); ?>
                                >
                                    <?php echo esc_html( (string) $category->name ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>

                <div class="gfcb-account-field">
                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'رزرو مرتبط', 'gfcb' ); ?></span>

                    <select
                        name="reservation_id"
                        <?php if ( in_array( $request_context, [ 'order_cancel', 'order_change' ], true ) ) : ?>
                            required
                        <?php endif; ?>
                    >
                        <option value="">
                            <?php echo esc_html__( 'بدون ارتباط با رزرو', 'gfcb' ); ?>
                        </option>

                        <?php foreach ( $reservations as $reservation ) : ?>
                            <?php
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
                            <?php
                            $calendar = GFCB_DB::get_calendar(
                                (int) $reservation->calendar_id
                            );

                            $calendar_name = $calendar
                                ? (string) $calendar->name
                                : 'تقویم حذف‌شده';

                            $created_date = GFCB_Account_Date::date(
                                (string) (
                                    $reservation->created_at
                                    ?? ''
                                )
                            );

                            $reservation_amount = number_format_i18n(
                                (float) (
                                    $reservation->amount
                                    ?? 0
                                )
                            );

                            $option_label = implode(
                                ' | ',
                                array_filter(
                                    [
                                        $booking_number,
                                        $calendar_name,
                                        $created_date !== ''
                                            ? 'ثبت: ' . $created_date
                                            : '',
                                        $reservation_amount . ' تومان',
                                    ]
                                )
                            );
                            ?>

                            <option
                                value="<?php echo esc_attr( (int) $reservation->id ); ?>"
                                <?php selected( $selected_reservation_id, (int) $reservation->id ); ?>
                            >
                                <?php echo esc_html( $option_label ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                    <input
                        type="search"
                        data-ticket-order-search
                        aria-label="<?php echo esc_attr__( 'جستجو در فهرست رزروها', 'gfcb' ); ?>"
                        placeholder="<?php echo esc_attr__( 'شماره سفارش، تقویم یا تاریخ ثبت', 'gfcb' ); ?>"
                        autocomplete="off"
                        hidden
                    >

                    <small
                        data-ticket-order-search-status
                        role="status"
                        hidden
                    ></small>
                </div>

                <div
                    class="gfcb-account-field-full gfcb-ticket-live"
                    data-ticket-order-preview
                    aria-live="polite"
                    hidden
                ></div>

                <label class="gfcb-account-field gfcb-account-field-full">
                    <span><?php echo esc_html__( 'موضوع تیکت', 'gfcb' ); ?></span>

                    <input
                        type="text"
                        name="subject"
                        data-gfcb-ticket-subject
                        maxlength="191"
                        value="<?php echo esc_attr( $subject_value ); ?>"
                        required
                    >
                </label>

                <label class="gfcb-account-field gfcb-account-field-full">
                    <span><?php echo esc_html__( 'متن درخواست', 'gfcb' ); ?></span>

                    <textarea
                        name="message"
                        rows="5"
                        maxlength="20000"
                        required
                    ><?php echo esc_textarea( $message_value ); ?></textarea>
                </label>
            </div>

            <div class="gfcb-account-form-actions">
                <button
                    type="submit"
                    class="gfcb-account-button gfcb-account-button-primary"
                >
                    <?php echo esc_html__( 'ثبت تیکت', 'gfcb' ); ?>
                </button>
            </div>
        </form>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * جزئیات تیکت.
     */
    private static function render_single(
        int $ticket_id,
        int $user_id
    ): string {
        $ticket = GFCB_Tickets::get(
            $ticket_id
        );

        if (
            ! $ticket
            || (int) $ticket->user_id !== $user_id
        ) {
            return self::notice(
                __( 'تیکت موردنظر یافت نشد.', 'gfcb' ),
                'error'
            );
        }

        $messages = GFCB_Tickets::messages(
            $ticket_id,
            false
        );

        $category = GFCB_Tickets::get_category(
            (int) $ticket->category_id
        );

        $status = sanitize_key(
            (string) $ticket->status
        );

        $status_labels = GFCB_Tickets::status_labels();

        $case_context = GFCB_Tickets::request_context( $ticket );

        $case_label = match ( $case_context ) {
            'order_cancel' => __( 'درخواست لغو رزرو', 'gfcb' ),
            'order_change' => __( 'درخواست تغییر زمان رزرو', 'gfcb' ),
            default => __( 'تیکت پشتیبانی', 'gfcb' ),
        };

        $has_order = (int) $ticket->reservation_id > 0;
        $can_reply = $status !== GFCB_Tickets::STATUS_CLOSED;

        ob_start();
        ?>
        <div class="gfcb-account-page-head gfcb-ticket-detail-head">
            <div>
                <a
                    class="gfcb-account-back-link"
                    href="<?php echo esc_url( GFCB_Account_Shortcode::account_url( 'tickets' ) ); ?>"
                >
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                    <?php echo esc_html__( 'بازگشت به تیکت‌ها', 'gfcb' ); ?>
                </a>

                <h1><?php echo esc_html( (string) $ticket->subject ); ?></h1>

                <p class="gfcb-ticket-detail-meta">
                    <bdi><?php echo esc_html( (string) $ticket->ticket_number ); ?></bdi>
                    <span><?php echo esc_html( $case_label ); ?></span>

                    <?php if ( $category ) : ?>
                        <span>
                            <?php echo esc_html( (string) $category->name ); ?>
                        </span>
                    <?php endif; ?>
                </p>
            </div>

            <span class="gfcb-account-ticket-status is-<?php echo esc_attr( $status ); ?>">
                <?php
                echo esc_html(
                    $status_labels[ $status ]
                    ?? $status
                );
                ?>
            </span>
        </div>



        <div class="gfcb-ticket-customer-layout<?php echo $has_order ? ' has-order' : ''; ?>">
        <section class="gfcb-account-panel gfcb-ticket-conversation-panel">
            <header class="gfcb-ticket-conversation-head">
                <h2><?php echo esc_html__( 'گفت‌وگو با پشتیبانی', 'gfcb' ); ?></h2>
                <p><?php echo esc_html__( 'پیام‌های شما و پاسخ‌های پشتیبانی در این بخش نمایش داده می‌شوند.', 'gfcb' ); ?></p>
            </header>

            <div class="gfcb-account-ticket-thread">
                <?php foreach ( $messages as $message ) : ?>
                    <?php
                    $author_type = sanitize_key(
                        (string) $message->author_type
                    );

                    $message_class = match ( $author_type ) {
                        'customer' => 'is-customer',
                        'admin' => 'is-support',
                        default => 'is-system',
                    };

                    $author_label = match ( $author_type ) {
                        'customer' => __( 'شما', 'gfcb' ),
                        'admin' => __( 'پشتیبانی', 'gfcb' ),
                        default => __( 'سیستم', 'gfcb' ),
                    };
                    ?>
                    <article class="gfcb-account-ticket-message <?php echo esc_attr( $message_class ); ?>">
                        <div class="gfcb-account-ticket-message-head">
                            <strong>
                                <?php
                                echo esc_html( $author_label );
                                ?>
                            </strong>

                            <time>
                                <?php
                                echo esc_html(
                                    self::format_datetime(
                                        (string) $message->created_at
                                    )
                                );
                                ?>
                            </time>
                        </div>

                        <p>
                            <?php
                            echo nl2br(
                                esc_html(
                                    (string) $message->message
                                )
                            );
                            ?>
                        </p>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ( $can_reply ) : ?>
                <form
                    class="gfcb-account-ticket-reply"
                    method="post"
                    action="<?php
                    echo esc_url(
                        GFCB_Account_Shortcode::account_url(
                            'tickets',
                            [
                                'gfcb_ticket_view' => $ticket_id,
                            ]
                        )
                    );
                    ?>"
                >
                    <?php
                    wp_nonce_field(
                        'gfcb_ticket_reply',
                        'gfcb_ticket_reply_nonce'
                    );
                    ?>

                    <input
                        type="hidden"
                        name="gfcb_ticket_action"
                        value="reply"
                    >

                    <input
                        type="hidden"
                        name="ticket_id"
                        value="<?php echo esc_attr( $ticket_id ); ?>"
                    >

                    <label class="gfcb-account-field">
                        <span><?php echo esc_html__( 'پاسخ شما', 'gfcb' ); ?></span>

                        <textarea
                            name="message"
                            rows="5"
                            maxlength="20000"
                            required
                        ></textarea>
                    </label>

                    <div class="gfcb-account-form-actions">
                        <button
                            type="submit"
                            class="gfcb-account-button gfcb-account-button-primary"
                        >
                            <?php echo esc_html__( 'ارسال پاسخ', 'gfcb' ); ?>
                        </button>
                    </div>
                </form>
            <?php else : ?>
                <div class="gfcb-account-notice is-info">
                    <?php echo esc_html__( 'این تیکت بسته شده و امکان پاسخ جدید ندارد.', 'gfcb' ); ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ( $has_order ) : ?>
            <aside class="gfcb-ticket-customer-sidebar" aria-label="رزرو مرتبط و محاسبه لغو">
                <?php
                $related_order = GFCB_Reservation::get(
                    (int) $ticket->reservation_id
                );

                if (
                    $related_order
                    && (int) $related_order->user_id === $user_id
                ) {
                    echo self::reservation_card(
                        $related_order
                    );

                    if ( $case_context === 'order_cancel' ) {
                        $saved_quote = GFCB_Refund_Policy::ticket_quote(
                            $ticket,
                            $related_order,
                            false
                        );

                        echo is_wp_error( $saved_quote )
                            ? self::notice(
                                $saved_quote->get_error_message(),
                                'error'
                            )
                            : GFCB_Refund_Policy::quote_summary(
                                $saved_quote,
                                true
                            );
                    }
                } else {
                    echo self::notice(
                        'مشخصات سفارش مرتبط در دسترس نیست.',
                        'error'
                    );
                }
                ?>
            </aside>
        <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private static function format_datetime(
        string $datetime
    ): string {
        return class_exists(
            'GFCB_Account_Date'
        )
            ? GFCB_Account_Date::datetime(
                $datetime
            )
            : $datetime;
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