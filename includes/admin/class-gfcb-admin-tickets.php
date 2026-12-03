<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت تیکت‌های پشتیبانی.
 */
class GFCB_Admin_Tickets {

    public static function render_order_cancellation(
        object $reservation,
        int $requested_ticket_id = 0
    ): void {
        $raw_view = $_GET['view'] ?? '';

        if (
            ! current_user_can( 'manage_options' )
            || ( $_GET['page'] ?? '' ) !== 'gfcb'
            || ! is_string( $raw_view )
            || ! preg_match(
                '/^[1-9][0-9]{0,18}$/D',
                $raw_view
            )
            || absint( $raw_view ) !== (int) $reservation->id
        ) {
            echo '<p class="description">عملیات لغو فقط در جزئیات همان سفارش و برای مدیر مجاز در دسترس است.</p>';
            return;
        }

        $current = GFCB_Reservation::get(
            (int) $reservation->id
        );

        if ( ! $current ) {
            echo '<p class="description">سفارش برای ساخت پیش‌نمایش یافت نشد.</p>';
            return;
        }

        $ticket = GFCB_Tickets::resolve_order_request(
            $current,
            'order_cancel',
            $requested_ticket_id
        );

        if ( is_wp_error( $ticket ) ) {
            echo '<div class="notice notice-error inline"><p>'
                . esc_html( $ticket->get_error_message() )
                . '</p></div>';
            return;
        }

        self::render_reservation_tools(
            $ticket,
            $current
        );
    }



    private const PAGE_SLUG = 'gfcb-tickets';
    private const PAGE_SIZE = 20;

    public static function init(): void {
        add_action(
            'admin_post_gfcb_ticket_manage',
            [ __CLASS__, 'handle_manage' ]
        );

        add_action(
            'admin_post_gfcb_ticket_cancel_reservation',
            [ __CLASS__, 'handle_cancel_reservation' ]
        );
    }

    public static function pending_count(): int {
        if ( ! class_exists( 'GFCB_Tickets' ) ) {
            return 0;
        }

        return GFCB_Tickets::count(
            [
                'status' => GFCB_Tickets::STATUS_OPEN,
            ]
        ) + GFCB_Tickets::count(
            [
                'status' => GFCB_Tickets::STATUS_WAITING_SUPPORT,
            ]
        );
    }

    public static function render(): void {
        self::require_access();

        $ticket_id = absint(
            $_GET['view'] ?? 0
        );

        $case_ticket = $ticket_id > 0
            ? GFCB_Tickets::get( $ticket_id )
            : null;

        $raw_kind = $_GET['support_type'] ?? '';

        $request_case = $case_ticket
            ? GFCB_Tickets::request_context(
                $case_ticket
            ) !== 'support'
            : (
                is_string( $raw_kind )
                && sanitize_key(
                    wp_unslash( $raw_kind )
                ) === 'request'
            );

        echo '<div class="wrap gfcb-admin-wrap gfcb-support-page" data-case="'
            . ( $request_case ? 'request' : 'ticket' )
            . '" dir="rtl">';

        self::render_notice();

        $tab = (
            isset( $_GET['tab'] )
            && is_string( $_GET['tab'] )
        )
            ? sanitize_key(
                wp_unslash( $_GET['tab'] )
            )
            : 'cases';

        GFCB_Support_Notifications::tabs(
            $tab === 'notifications'
                ? 'notifications'
                : 'cases'
        );

        if ( $tab === 'notifications' ) {
            GFCB_Support_Notifications::render_settings();

            echo '</div>';
            return;
        }

        if ( $ticket_id > 0 ) {
            self::render_single(
                $ticket_id
            );
        } else {
            self::render_list(
                'all'
            );
        }

        echo '</div>';
    }

    public static function render_list(
        string $default_kind = 'ticket'
    ): void {
        self::require_access();
        global $wpdb;

        $read = static function ( string $key ): string {
            $value = $_GET[ $key ] ?? '';

            return is_string( $value )
                ? sanitize_text_field( wp_unslash( $value ) )
                : '';
        };

        $kind_labels = [
            'ticket' => 'تیکت‌های پشتیبانی',
            'request' => 'درخواست‌های لغو و تغییر رزرو',
            'all' => 'آرشیو همه پرونده‌ها',
        ];

        $kind = sanitize_key(
            $read( 'support_type' )
        );

        if ( ! isset( $kind_labels[ $kind ] ) ) {
            $kind = isset(
                $kind_labels[ $default_kind ]
            )
                ? $default_kind
                : 'ticket';
        }

        $ticket_labels = GFCB_Tickets::status_labels();
        $request_labels = GFCB_Order_Requests::status_labels();
        $status_options = [ '' => 'همه وضعیت‌ها' ];

        foreach (
            [
                'ticket' => $ticket_labels,
                'request' => $request_labels,
            ]
            as $source => $labels
        ) {


            if (
                $kind === 'ticket'
                && $source === 'request'
            ) {
                continue;
            }

            $prefix = $kind === 'request'
                ? (
                    $source === 'ticket'
                        ? 'درخواست جدید'
                        : 'پرونده قدیمی'
                )
                : $kind_labels[ $source ];

            foreach ( $labels as $key => $label ) {
                $status_options[ $source . ':' . $key ] =
                    $prefix . ' — ' . $label;
            }
        }

        $status = $read( 'status' );

        $legacy_source = $read( 'page' ) === 'gfcb-order-requests'
            ? 'request'
            : 'ticket';

        if ( ! isset( $status_options[ $status ] ) ) {
            $legacy_status = $legacy_source . ':' . $status;

            $status = isset( $status_options[ $legacy_status ] )
                ? $legacy_status
                : '';
        }

        $search = $read( 's' );

        $tickets_table = GFCB_DB::tickets_table();
        $requests_table = GFCB_DB::order_requests_table();
        $reservations_table = GFCB_DB::reservations_table();
        $categories_table = GFCB_DB::ticket_categories_table();

        $union = "SELECT 'ticket' AS source, id,
                         ticket_number AS record_number,
                         subject, user_id, reservation_id, category_id,
                         CASE
                             WHEN reservation_id > 0
                              AND COALESCE(refund_quote, '') <> ''
                             THEN 'cancel'
                             ELSE ''
                         END AS request_type,
                         priority, status,
                         last_message_at
                  FROM {$tickets_table}
                  UNION ALL
                  SELECT 'request' AS source, id,
                         request_number AS record_number,
                         subject, user_id, reservation_id,
                         0 AS category_id,
                         request_type, priority, status,
                         last_message_at
                  FROM {$requests_table}";

        $from = "FROM ({$union}) AS s
                 LEFT JOIN {$wpdb->users} AS u
                    ON u.ID = s.user_id
                 LEFT JOIN {$reservations_table} AS r
                    ON r.id = s.reservation_id
                 LEFT JOIN {$categories_table} AS c
                    ON s.source = 'ticket'
                    AND c.id = s.category_id";

        $conditions = [ '1 = 1' ];
        $parameters = [];
        $status_source = '';
        $status_key = '';

        if ( $status !== '' ) {
            [ $status_source, $status_key ] = explode(
                ':',
                $status,
                2
            );
        }

        $request_ticket = "(s.source = 'ticket'
            AND s.reservation_id > 0
            AND (
                s.request_type IN ('cancel', 'change')
                OR s.subject LIKE '[درخواست لغو]%%'
                OR s.subject LIKE '[درخواست تغییر]%%'
            )
        )";

        if ( $kind === 'request' ) {
            $conditions[] = "(s.source = 'request' OR {$request_ticket})";

        } elseif ( $kind === 'ticket' ) {
            $conditions[] = "(s.source = 'ticket' AND NOT {$request_ticket})";
        }

        if ( $status_source !== '' ) {
            $conditions[] = 's.source = %s';
            $parameters[] = $status_source;

            $conditions[] = 's.status = %s';
            $parameters[] = $status_key;
        }


        if ( $search !== '' ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';

            $conditions[] = '(s.record_number LIKE %s
                OR s.subject LIKE %s
                OR u.display_name LIKE %s
                OR u.user_email LIKE %s
                OR r.booking_number LIKE %s
                OR r.tracking_code LIKE %s)';

            $parameters = array_merge(
                $parameters,
                array_fill( 0, 6, $like )
            );
        }

        $where = implode( ' AND ', $conditions );
        $count_sql = "SELECT COUNT(*) {$from} WHERE {$where}";

        if ( ! empty( $parameters ) ) {
            $count_sql = $wpdb->prepare(
                $count_sql,
                $parameters
            );
        }

        $total = $wpdb->get_var( $count_sql );

        if (
            $total === null
            || $wpdb->last_error !== ''
        ) {
            echo '<div class="notice notice-error"><p>';
            echo 'خواندن فهرست پشتیبانی ناموفق بود.';
            echo '</p></div>';
            return;
        }

        $total = (int) $total;

        $total_pages = max(
            1,
            (int) ceil( $total / self::PAGE_SIZE )
        );

        $page = min(
            $total_pages,
            max( 1, absint( $read( 'paged' ) ) )
        );

        $offset = ( $page - 1 ) * self::PAGE_SIZE;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT s.*, u.display_name,
                        r.booking_number, r.tracking_code,
                        c.name AS category_name
                 {$from}
                 WHERE {$where}
                 ORDER BY s.last_message_at DESC,
                          s.source ASC,
                          s.id DESC
                 LIMIT %d OFFSET %d",
                array_merge(
                    $parameters,
                    [ self::PAGE_SIZE, $offset ]
                )
            )
        );

        if (
            ! is_array( $rows )
            || $wpdb->last_error !== ''
        ) {
            echo '<div class="notice notice-error"><p>';
            echo 'خواندن پرونده‌های پشتیبانی ناموفق بود.';
            echo '</p></div>';
            return;
        }

        $list_args = [
            'page' => self::PAGE_SLUG,
            'support_type' => $kind,
            'status' => $status,
            's' => $search,
        ];

        $list_url = add_query_arg(
            $list_args,
            admin_url( 'admin.php' )
        );

        $priority_labels = GFCB_Tickets::priority_labels();
        $request_types = GFCB_Order_Requests::type_labels();

        echo '<div class="gfcb-panel-page-head"><div><h1>'
            . esc_html( $kind_labels[ $kind ] )
            . '</h1><p>تیکت‌های پشتیبانی و درخواست‌های سفارش در بخش‌های جداگانه بررسی می‌شوند.</p></div></div>';

        $descriptions = [
            'ticket' => 'پرسش‌ها و پیگیری پشتیبانی',
            'request' => 'لغو یا تغییر زمان رزرو',
            'all' => 'نمایش آرشیو مشترک',
        ];

        $unread_counts = GFCB_Tickets::admin_unread_counts();

        if ( is_wp_error( $unread_counts ) ) {
            echo '<div class="notice notice-warning inline"><p>'
                . esc_html(
                    $unread_counts->get_error_message()
                )
                . '</p></div>';

            $unread_counts = null;
        }

        echo '<nav class="gfcb-case-switcher" aria-label="نوع پرونده">';

        foreach ( $kind_labels as $key => $label ) {
            $url = add_query_arg(
                [
                    'page' => self::PAGE_SLUG,
                    'support_type' => $key,
                ],
                admin_url( 'admin.php' )
            );

            $unread = is_array( $unread_counts )
                ? (int) ( $unread_counts[ $key ] ?? 0 )
                : 0;

            $badge = '';

            if ( $unread > 0 ) {
                $badge = '<span class="gfcb-case-count" aria-label="'
                    . esc_attr(
                        sprintf(
                            '%s پرونده خوانده‌نشده',
                            number_format_i18n( $unread )
                        )
                    )
                    . '">'
                    . esc_html(
                        number_format_i18n( $unread )
                    )
                    . '</span>';
            }

            echo '<a class="gfcb-case-type'
                . (
                    $kind === $key
                        ? ' is-active'
                        : ''
                )
                . '" data-case="'
                . esc_attr( $key )
                . '" href="'
                . esc_url( $url )
                . '"'
                . (
                    $kind === $key
                        ? ' aria-current="page"'
                        : ''
                )
                . '><span class="gfcb-case-heading"><strong>'
                . esc_html( $label )
                . '</strong>'
                . $badge
                . '</span><small>'
                . esc_html( $descriptions[ $key ] )
                . '</small></a>';
        }

        echo '</nav>';

        echo '<div class="gfcb-panel-card">';

        echo '<form class="gfcb-support-filters" method="get" action="'
            . esc_url( admin_url( 'admin.php' ) )
            . '">';

        echo '<input type="hidden" name="page" value="'
            . esc_attr( self::PAGE_SLUG )
            . '">';

        echo '<input type="hidden" name="support_type" value="'
            . esc_attr( $kind )
            . '">';

        echo '<p><label>وضعیت <select name="status">';

        foreach ( $status_options as $key => $label ) {
            echo '<option value="'
                . esc_attr( $key )
                . '"'
                . selected( $status, $key, false )
                . '>'
                . esc_html( $label )
                . '</option>';
        }

        echo '</select></label> ';

        echo '<label>جست‌وجو ';
        echo '<input type="search" name="s" value="'
            . esc_attr( $search )
            . '" placeholder="شماره، موضوع، نام، ایمیل یا کد رزرو">';
        echo '</label> ';

        echo '<button type="submit" class="button button-primary">';
        echo 'اعمال فیلتر';
        echo '</button> ';

        echo '<a class="button" href="'
            . esc_url(
                add_query_arg(
                    [
                        'page' => self::PAGE_SLUG,
                        'support_type' => $kind,
                    ],
                    admin_url( 'admin.php' )
                )
            )
            . '">پاک‌کردن فیلترها</a></p>';

        echo '</form>';

        echo '<p>تعداد نتایج: <strong>'
            . esc_html( number_format_i18n( $total ) )
            . '</strong></p>';

        if ( empty( $rows ) ) {
            echo '<div class="gfcb-empty-state">';
            echo '<span class="dashicons dashicons-sos"></span>';
            echo '<p>پرونده‌ای با این فیلترها وجود ندارد.</p>';
            echo '</div></div>';
            return;
        }

        $columns = [
            'case' => 'پرونده',
            'subject' => 'موضوع',
            'customer' => 'مشتری',
            'order' => 'سفارش مرتبط',
            'status' => 'وضعیت و اولویت',
            'date' => 'آخرین پیام',
            'actions' => 'عملیات',
        ];

        echo '<div class="gfcb-table-wrap">';
        echo '<table class="gfcb-table gfcb-support-table">';
        echo '<thead><tr>';

        foreach ( $columns as $label ) {
            echo '<th scope="col">'
                . esc_html( $label )
                . '</th>';
        }

        echo '</tr></thead><tbody>';

        foreach ( $rows as $row ) {
            $legacy = $row->source === 'request';

            $context = GFCB_Tickets::request_context(
                $row
            );

            $request_case = $legacy
                || $context !== 'support';

            $type_label = match ( $context ) {
                'order_cancel' => 'درخواست لغو رزرو',
                'order_change' => 'درخواست تغییر زمان',
                default => $legacy
                    ? (
                        $request_types[ $row->request_type ]
                        ?? 'درخواست سفارش'
                    )
                    : 'تیکت پشتیبانی',
            };

            $labels = $legacy
                ? $request_labels
                : $ticket_labels;

            $customer = trim(
                (string) ( $row->display_name ?? '' )
            );

            if ( $customer === '' ) {
                $customer = 'کاربر #'
                    . (int) $row->user_id;
            }

            $category = $request_case
                ? $type_label
                : (string) ( $row->category_name ?? '' );

            if ( $category === '' ) {
                $category = 'بدون دسته‌بندی';
            }

            $subject = GFCB_Tickets::normalize_subject(
                (string) $row->subject,
                'support'
            );

            $view_url = add_query_arg(
                [
                    'page' => $legacy
                        ? 'gfcb-order-requests'
                        : self::PAGE_SLUG,
                    'view' => (int) $row->id,
                ],
                admin_url( 'admin.php' )
            );

            $booking = trim(
                (string) ( $row->booking_number ?? '' )
            );

            if ( $booking === '' ) {
                $booking = trim(
                    (string) ( $row->tracking_code ?? '' )
                );
            }

            if ( $booking === '' ) {
                $booking = '#'
                    . (int) $row->reservation_id;
            }

            $order = (int) $row->reservation_id > 0
                ? '<a href="'
                    . esc_url(
                        add_query_arg(
                            [
                                'page' => 'gfcb',
                                'view' => (int) $row->reservation_id,
                            ],
                            admin_url( 'admin.php' )
                        )
                    )
                    . '"><bdi>'
                    . esc_html( $booking )
                    . '</bdi></a>'
                : 'بدون سفارش مرتبط';

            $cells = [
                'case' => '<strong><bdi>'
                    . esc_html( (string) $row->record_number )
                    . '</bdi></strong><small class="gfcb-support-kind">'
                    . esc_html( $type_label )
                    . '</small>',

                'subject' => '<strong>'
                    . esc_html(
                        $subject !== '' ? $subject : 'بدون موضوع'
                    )
                    . '</strong><small>'
                    . esc_html( $category )
                    . '</small>',

                'customer' => esc_html( $customer )
                    . '<small>#'
                    . (int) $row->user_id
                    . '</small>',

                'order' => $order,

                'status' => self::status_badge(
                    (string) $row->status,
                    $labels[ $row->status ]
                        ?? (string) $row->status
                )
                    . '<small>اولویت: '
                    . esc_html(
                        $priority_labels[ $row->priority ]
                            ?? (string) $row->priority
                    )
                    . '</small>',

                'date' => esc_html(
                    self::format_datetime(
                        (string) $row->last_message_at
                    )
                ),

                'actions' => '<a class="button" href="'
                    . esc_url( $view_url )
                    . '">مشاهده و پاسخ</a>',
            ];

            echo '<tr class="gfcb-support-row" data-case="'
                . ( $request_case ? 'request' : 'ticket' )
                . '">';

            foreach ( $columns as $key => $label ) {
                echo '<td data-label="'
                    . esc_attr( $label )
                    . '"><div>'
                    . $cells[ $key ]
                    . '</div></td>';
            }

            echo '</tr>';
        }

        echo '</tbody></table></div>';

        if ( $total_pages > 1 ) {
            echo '<div class="tablenav">';
            echo '<div class="tablenav-pages">';

            echo paginate_links(
                [
                    'base' => $list_url . '&paged=%#%',
                    'format' => '',
                    'current' => $page,
                    'total' => $total_pages,
                    'add_args' => $list_args,
                    'prev_text' => 'قبلی',
                    'next_text' => 'بعدی',
                ]
            );

            echo '</div></div>';
        }

        echo '</div>';
    }

    private static function render_single(
        int $ticket_id
    ): void {
        $ticket = GFCB_Tickets::get(
            $ticket_id
        );

        if ( ! $ticket ) {
            echo '<div class="notice notice-error"><p>';
            echo 'تیکت موردنظر یافت نشد.';
            echo '</p></div>';
            return;
        }

        $user = get_userdata(
            (int) $ticket->user_id
        );

        $category = GFCB_Tickets::get_category(
            (int) $ticket->category_id
        );

        $reservation = (int) $ticket->reservation_id > 0
            ? GFCB_Reservation::get(
                (int) $ticket->reservation_id
            )
            : null;

        $messages = GFCB_Tickets::messages(
            $ticket_id,
            true
        );

        $status_labels = GFCB_Tickets::status_labels();

        $ticket_status = sanitize_key(
            (string) $ticket->status
        );

        $customer_name = $user
            ? trim(
                (string) $user->display_name
            )
            : '';

        if ( $customer_name === '' ) {
            $customer_name = 'کاربر #'
                . (int) $ticket->user_id;
        }

        $request_case = GFCB_Tickets::request_context(
            $ticket
        ) !== 'support';

        $list_url = add_query_arg(
            [
                'page' => self::PAGE_SLUG,
                'support_type' => $request_case
                    ? 'request'
                    : 'ticket',
            ],
            admin_url( 'admin.php' )
        );

        echo '<div class="gfcb-panel-page-head">';
        echo '<div>';
        echo '<a href="'
            . esc_url( $list_url )
            . '">← '
            . (
                $request_case
                    ? 'بازگشت به درخواست‌ها'
                    : 'بازگشت به تیکت‌ها'
            )
            . '</a>';
        echo '<h1>'
            . esc_html(
                (string) $ticket->subject
            )
            . '</h1>';
        echo '<p>تیکت '
            . esc_html(
                (string) $ticket->ticket_number
            )
            . '</p>';
        echo '</div>';

        echo self::status_badge(
            $ticket_status,
            $status_labels[ $ticket_status ]
            ?? $ticket_status
        );

        echo '</div>';

        echo '<div class="gfcb-admin-two-col gfcb-ticket-workspace">';

        echo '<main class="gfcb-panel-card gfcb-ticket-conversation">';

        echo '<div class="gfcb-adm-res-summary-grid">';

        self::render_summary_item(
            'مشتری',
            $customer_name
        );

        self::render_summary_item(
            'دسته‌بندی',
            $category
                ? (string) $category->name
                : 'بدون دسته‌بندی'
        );

        self::render_summary_item(
            'تاریخ ثبت',
            self::format_datetime(
                (string) $ticket->created_at
            )
        );

        if ( $reservation ) {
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

            $reservation_url = add_query_arg(
                [
                    'page' => 'gfcb',
                    'view' => (int) $reservation->id,
                ],
                admin_url( 'admin.php' )
            );

            self::render_summary_item(
                'رزرو مرتبط',
                $booking_number,
                $reservation_url
            );
        }

        echo '</div>';


        echo '<h2>گفت‌وگوی تیکت</h2>';

        echo '<div class="gfcb-request-admin-thread">';

        foreach ( $messages as $message ) {
            $author_type = sanitize_key(
                (string) $message->author_type
            );

            $author_label = $author_type === 'customer'
                ? 'مشتری'
                : (
                    $author_type === 'admin'
                        ? 'پشتیبانی'
                        : 'سیستم'
                );

            echo '<article class="gfcb-request-admin-message is-'
                . esc_attr( $author_type )
                . (
                    (int) $message->is_internal === 1
                        ? ' is-internal'
                        : ''
                )
                . '">';

            echo '<div>';
            echo '<strong>'
                . esc_html( $author_label )
                . '</strong>';
            echo '<time>'
                . esc_html(
                    self::format_datetime(
                        (string) $message->created_at
                    )
                )
                . '</time>';
            echo '</div>';

            echo '<p>'
                . nl2br(
                    esc_html(
                        (string) $message->message
                    )
                )
                . '</p>';

            if ( (int) $message->is_internal === 1 ) {
                echo '<small>یادداشت داخلی - برای مشتری نمایش داده نمی‌شود</small>';
            }

            echo '</article>';
        }

        echo '</div>';


        if (
            ! GFCB_Tickets::mark_admin_seen(
                'ticket',
                $ticket_id,
                $messages
            )
        ) {
            echo '<div class="notice notice-warning inline"><p>ثبت مشاهده این پرونده انجام نشد؛ ممکن است برچسب خوانده‌نشده باقی بماند.</p></div>';
        }

        echo '<section class="gfcb-ticket-reply">';
        echo '<h2>پاسخ و وضعیت پرونده</h2>';
        echo '<p class="description">این فرم پیام و وضعیت پرونده پشتیبانی را ذخیره می‌کند؛ لغو سفارش، تغییر زمان و بازپرداخت از بخش عملیات سفارش انجام می‌شوند.</p>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_ticket_manage_'
                . $ticket_id,
            'gfcb_ticket_manage_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_ticket_manage">';
        echo '<input type="hidden" name="ticket_id" value="'
            . esc_attr( $ticket_id )
            . '">';
        echo '<input type="hidden" name="row_version" value="'
            . esc_attr( (int) $ticket->row_version )
            . '">';

        echo '<label for="gfcb-ticket-status">وضعیت پرونده</label>';
        echo '<select id="gfcb-ticket-status" name="status" required>';

        foreach ( $status_labels as $status_key => $status_label ) {
            echo '<option value="'
                . esc_attr( $status_key )
                . '" '
                . selected(
                    $ticket_status,
                    $status_key,
                    false
                )
                . '>'
                . esc_html( $status_label )
                . '</option>';
        }

        echo '</select>';

        echo '<label for="gfcb-ticket-reply">پیام مدیر</label>';
        echo '<textarea id="gfcb-ticket-reply" name="reply" rows="7" class="large-text" maxlength="20000"></textarea>';
        echo '<p class="description">برای تغییر وضعیت بدون پیام، این قسمت را خالی بگذارید.</p>';

        echo '<label class="gfcb-ticket-internal">';
        echo '<input type="checkbox" name="is_internal" value="1"> ';
        echo 'یادداشت داخلی مدیریت باشد';
        echo '</label>';

        echo '<p class="description">یادداشت داخلی برای مشتری نمایش داده نمی‌شود.</p>';

        submit_button(
            'ذخیره پاسخ و وضعیت'
        );

        echo '</form>';
        echo '</section></main>';

        echo '<aside class="gfcb-ticket-sidebar">';

        if ( (int) $ticket->reservation_id > 0 ) {
            echo '<details class="gfcb-support-order-tools" open>';
            echo '<summary>مدیریت سفارش مرتبط</summary>';

            if (
                $reservation
                && (int) $reservation->user_id
                    === (int) $ticket->user_id
                && current_user_can( 'manage_options' )
            ) {
                $args = [
                    'page' => 'gfcb',
                    'view' => (int) $reservation->id,
                ];

                $fragment = '';

                if (
                    GFCB_Tickets::request_context( $ticket )
                    === 'order_cancel'
                ) {
                    $args['gfcb_cancel_ticket'] = (int) $ticket->id;
                    $fragment = '#gfcb-order-cancel';
                } elseif (
                    GFCB_Tickets::request_context( $ticket )
                    === 'order_change'
                ) {
                    $args['gfcb_change_ticket'] = (int) $ticket->id;
                    $fragment = '#gfcb-reschedule-'
                        . (int) $reservation->id;
                }

                $order_url = add_query_arg(
                    $args,
                    admin_url( 'admin.php' )
                ) . $fragment;

                echo '<p class="description">اجرای لغو و عملیات سفارش فقط از صفحه جزئیات سفارش انجام می‌شود.</p>';
                echo '<p><a class="button button-primary" href="'
                    . esc_url( $order_url )
                    . '">مشاهده جزئیات و مدیریت سفارش</a></p>';
            } else {
                echo '<p class="description">سفارش مرتبط در دسترس نیست یا اجازه انجام عملیات مالی را ندارید.</p>';
            }

            echo '</details>';
        } else {
            echo '<section class="gfcb-panel-card">';
            echo '<h2>رزرو مرتبط</h2>';
            echo '<p class="description">این پرونده به رزرو مشخصی متصل نیست.</p>';
            echo '</section>';
        }

        echo '</aside></div>';
    }

    public static function handle_manage(): void {
        self::require_access();

        $ticket_id = absint(
            $_POST['ticket_id'] ?? 0
        );

        if ( $ticket_id <= 0 ) {
            wp_die(
                'شناسه تیکت معتبر نیست.',
                'درخواست نامعتبر',
                [
                    'response' => 400,
                ]
            );
        }

        check_admin_referer(
            'gfcb_ticket_manage_'
                . $ticket_id,
            'gfcb_ticket_manage_nonce'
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

        $is_internal = ! empty(
            $_POST['is_internal']
        );

        $submitted_version = absint(
            $_POST['row_version'] ?? 0
        );

        $result = GFCB_Tickets::manage(
            $ticket_id,
            $status,
            get_current_user_id(),
            $submitted_version,
            $reply,
            $is_internal
        );

        if ( is_wp_error( $result ) ) {
            self::redirect_with_error(
                $ticket_id,
                $result->get_error_message()
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'              => self::PAGE_SLUG,
                    'view'              => $ticket_id,
                    'gfcb_ticket_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    private static function redirect_with_error(
        int $ticket_id,
        string $message
    ): void {
        wp_safe_redirect(
            add_query_arg(
                [
                    'page'              => self::PAGE_SLUG,
                    'view'              => $ticket_id,
                    'gfcb_ticket_error' => $message,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }
    private static function render_notice(): void {
        if ( ! empty( $_GET['gfcb_ticket_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo 'تغییرات تیکت ذخیره شد.';
            echo '</p></div>';
        }

        if (
            ! empty(
                $_GET['gfcb_ticket_order_cancelled']
            )
        ) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo 'لغو سفارش از طریق Workflow انجام شد و یادداشت داخلی ثبت شد. اگر پرونده بازپرداخت ایجاد شده است، تکمیل آن باید جداگانه از مدیریت سفارش انجام شود.';
            echo '</p></div>';
        }

        if ( ! empty( $_GET['gfcb_ticket_error'] ) ) {
            echo '<div class="notice notice-error"><p>';
            echo esc_html(
                sanitize_text_field(
                    wp_unslash(
                        $_GET['gfcb_ticket_error']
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
            $status === GFCB_Order_Requests::STATUS_APPROVED
        ) {
            $tone = 'success';
        } elseif (
            in_array(
                $status,
                [
                    GFCB_Tickets::STATUS_WAITING_SUPPORT,
                    GFCB_Order_Requests::STATUS_REJECTED,
                    GFCB_Order_Requests::STATUS_CANCELLED,
                ],
                true
            )
        ) {
            $tone = 'danger';
        } elseif (
            in_array(
                $status,
                [
                    GFCB_Tickets::STATUS_WAITING_USER,
                    GFCB_Tickets::STATUS_ANSWERED,
                    GFCB_Order_Requests::STATUS_IN_REVIEW,
                ],
                true
            )
        ) {
            $tone = 'info';
        } elseif (
            $status === GFCB_Tickets::STATUS_CLOSED
        ) {
            $tone = 'neutral';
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

    private static function cancellation_context(
        ?object $ticket,
        ?object $reservation
    ): array {
        $blocked = static function (
            string $reason
        ): array {
            return [
                'allowed' => false,
                'reason' => $reason,
            ];
        };

        if (
            ! $reservation
            || (int) $reservation->id <= 0
            || (int) $reservation->user_id <= 0
            || ! empty( $reservation->trashed_at )
            || (string) $reservation->currency
                !== GFCB_Wallet::CURRENCY_IRT
        ) {
            return $blocked(
                'سفارش، مالک یا واحد پول آن برای لغو معتبر نیست.'
            );
        }

        if (
            $ticket
            && (
                (int) $ticket->reservation_id
                    !== (int) $reservation->id
                || (int) $ticket->user_id
                    !== (int) $reservation->user_id
                || (int) $ticket->row_version <= 0
                || GFCB_Tickets::request_context( $ticket )
                    !== 'order_cancel'
                || (string) $ticket->status
                    === GFCB_Tickets::STATUS_CLOSED
            )
        ) {
            return $blocked(
                'پرونده لغو، مالکیت یا نسخه آن معتبر نیست؛ صفحه را تازه کنید.'
            );
        }

        $status = (string) $reservation->status;
        $paid = GFCB_Order_Status::holds_inventory(
            $status
        );

        if (
            ! $paid
            && ! GFCB_Order_Status::is_payable( $status )
        ) {
            return $blocked(
                'سفارش در وضعیت «'
                    . GFCB_Order_Status::label( $status )
                    . '» است و قابل لغو نیست.'
            );
        }

        if ( $paid && $ticket ) {
            $quote = GFCB_Refund_Policy::ticket_quote(
                $ticket,
                $reservation
            );

            if ( is_wp_error( $quote ) ) {
                return $blocked(
                    $quote->get_error_message()
                );
            }

            $policy = $quote['policy'];
            $policy['request_timestamp'] = $quote['request_timestamp'];
        } elseif ( $paid ) {
            $calendar = GFCB_DB::get_calendar(
                (int) $reservation->calendar_id
            );

            if ( ! $calendar ) {
                return $blocked(
                    'تقویم برای بررسی سیاست لغو در دسترس نیست.'
                );
            }

            $policy = GFCB_Refund_Policy::calculate(
                $reservation
            );
        } else {
            $policy = [
                'valid' => true,
                'percent' => 0,
                'amount' => 0,
                'days_before' => null,
                'policy_stage' => 'not_paid',
                'settings' => [],
            ];
        }

        if (
            empty( $policy['valid'] )
            || ! is_array( $policy['settings'] ?? null )
            || ! is_numeric( $policy['percent'] ?? null )
            || ! is_numeric( $policy['amount'] ?? null )
            || ! is_finite( (float) $policy['percent'] )
            || ! is_finite( (float) $policy['amount'] )
            || (float) $policy['percent'] < 0
            || (float) $policy['percent'] > 100
            || (float) $policy['amount'] < 0
        ) {
            return $blocked(
                'سیاست یا مبلغ پیش‌نمایش معتبر نیست؛ لغو اجرا نمی‌شود.'
            );
        }

        $snapshot = GFCB_Refund_Policy::reservation_snapshot(
            $reservation
        );

        if ( $snapshot === '' ) {
            return $blocked(
                'ساخت snapshot معتبر سفارش انجام نشد.'
            );
        }

        $execution_context = [
            'reservation_snapshot' => $snapshot,
            'settings' => $policy['settings'],
        ];

        if ( $ticket ) {
            $execution_context['ticket_id'] = (int) $ticket->id;
            $execution_context['ticket_version'] = (int) $ticket->row_version;
        }

        $payload = wp_json_encode(
            [
                'ticket_id' => (int) ( $ticket->id ?? 0 ),
                'ticket_version' => (int) ( $ticket->row_version ?? 0 ),
                'reservation_id' => (int) $reservation->id,
                'status' => $status,
                'updated_at' => (string) $reservation->updated_at,
                'reservation_snapshot' => $snapshot,
                'policy_settings' => $policy['settings'],
                'percent' => (float) $policy['percent'],
                'amount' => (float) $policy['amount'],
            ]
        );

        if ( ! is_string( $payload ) ) {
            return $blocked(
                'ساخت پیش‌نمایش معتبر انجام نشد؛ صفحه را تازه کنید.'
            );
        }

        return [
            'allowed' => true,
            'reason' => '',
            'policy' => $policy,
            'execution_context' => $execution_context,
            'fingerprint' => hash_hmac(
                'sha256',
                $payload,
                wp_salt( 'nonce' )
            ),
        ];
    }

    private static function render_reservation_tools(
        ?object $ticket,
        ?object $reservation
    ): void {
        if ( ! $reservation ) {
            return;
        }

        $context = self::cancellation_context(
            $ticket,
            $reservation
        );

        echo '<section class="gfcb-panel-card">';
        echo '<h2>پیش‌نمایش مالی لغو سفارش</h2>';

        if (
            $ticket
            && (
                (int) $ticket->reservation_id
                    !== (int) $reservation->id
                || (int) $ticket->user_id
                    !== (int) $reservation->user_id
            )
        ) {
            echo '<p>'
                . esc_html( $context['reason'] )
                . '</p></section>';
            return;
        }

        if ( $ticket ) {
            $ticket_url = add_query_arg(
                [
                    'page' => self::PAGE_SLUG,
                    'view' => (int) $ticket->id,
                ],
                admin_url( 'admin.php' )
            );

            echo '<p class="description">پرونده لغو مرتبط: <a href="'
                . esc_url( $ticket_url )
                . '">'
                . esc_html( (string) $ticket->ticket_number )
                . '</a></p>';
        }

        if (
            ! class_exists(
                'GFCB_Order_Financials'
            )
        ) {
            echo '<p>ماژول صورت‌حساب در دسترس نیست.</p></section>';
            return;
        }

        $financial = GFCB_Order_Financials::breakdown(
            $reservation
        );

        $currency = (string) $financial['currency_label'];

        $money = static function (
            $value
        ) use (
            $currency
        ): string {
            $amount = (float) $value;

            return number_format_i18n(
                $amount,
                floor( $amount ) === $amount ? 0 : 2
            ) . ' ' . $currency;
        };

        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        echo '<div class="gfcb-adm-res-summary-grid">';

        self::render_summary_item(
            'تقویم',
            $calendar
                ? (string) $calendar->name
                : 'تقویم حذف‌شده'
        );

        self::render_summary_item(
            'وضعیت رزرو',
            GFCB_Order_Status::label(
                (string) $reservation->status
            )
        );

        self::render_summary_item(
            'اولین تاریخ رزرو',
            GFCB_Account_Date::date(
                (string) (
                    $reservation->first_reservation_date
                    ?? ''
                )
            )
        );

        foreach (
            $financial['cost_rows']
            as $row
        ) {
            self::render_summary_item(
                (string) $row['label'],
                $money(
                    $row['amount']
                )
            );
        }

        self::render_summary_item(
            'مبلغ نهایی سفارش',
            $money(
                $financial['amount']
            )
        );

        self::render_summary_item(
            'پرداخت ثبت‌شده از کیف پول',
            $money(
                $financial['wallet_paid_total']
            )
        );

        self::render_summary_item(
            'سهم تعیین‌شده درگاه؛ نه تأیید وصول',
            $money(
                $financial['gateway_payable_total']
            )
        );

        self::render_summary_item(
            'بازگشت وجه ثبت‌شده به کیف پول',
            $money(
                $financial['refund_amount']
            )
        );

        echo '</div>';

        if (
            empty(
                $context['allowed']
            )
        ) {
            echo '<p class="description">'
                . esc_html(
                    $context['reason']
                )
                . '</p></section>';

            return;
        }

        $policy = $context['policy'];

        $stages = [
            'not_paid' => 'پرداخت قطعی ثبت نشده؛ مبلغ بازپرداخت این لغو صفر است',
            'disabled_full_refund' => 'سیاست غیرفعال؛ بازپرداخت کامل طبق منطق فعلی افزونه',
            'tier' => 'پله سیاست لغو تقویم',
            'before_cutoff' => 'پیش از مهلت لغو',
            'after_cutoff' => 'پس از مهلت لغو و پیش از شروع',
            'after_start' => 'پس از شروع رزرو',
        ];

        echo '<h3>'
            . (
                $ticket
                    ? 'محاسبه لغو براساس سیاست ثبت‌شده درخواست'
                    : 'محاسبه لغو براساس سیاست فعلی تقویم'
            )
            . '</h3>';

        if ( ! empty( $policy['request_timestamp'] ) ) {
            echo '<p class="description">زمان ثبت درخواست: '
                . esc_html(
                    GFCB_Account_Date::datetime(
                        GFCB_Refund_Policy::request_datetime(
                            (int) $policy['request_timestamp']
                        )
                    )
                )
                . '</p>';
        }
        echo '<div class="gfcb-adm-res-summary-grid">';

        self::render_summary_item(
            'مرحله سیاست',
            $stages[
                $policy['policy_stage']
            ] ?? 'نامشخص'
        );

        if (
            ! empty(
                $policy['start_at']
            )
        ) {
            self::render_summary_item(
                'شروع رزرو؛ مبنای سیاست',
                GFCB_Account_Date::datetime(
                    (string) $policy['start_at']
                )
            );
        }

        if (
            ( $policy['policy_stage'] ?? '' )
            === 'not_paid'
        ) {
            self::render_summary_item(
                'نتیجه لغو',
                'پرداخت قطعی ثبت نشده است؛ لغو این سفارش بازپرداخت نقدی ندارد.'
            );
        } elseif ( (float) $policy['percent'] > 0 ) {
            self::render_summary_item(
                'درصد بازپرداخت محاسبه‌شده',
                number_format_i18n(
                    (float) $policy['percent'],
                    2
                ) . '٪'
            );
        } else {
            self::render_summary_item(
                'نتیجه سیاست',
                'امکان بازپرداخت سفارش بر اساس سیاست لغو تقویم وجود ندارد.'
            );
        }

        self::render_summary_item(
            'مبلغ پیش‌نمایش بازپرداخت',
            $money(
                $policy['amount']
            )
        );

        echo '</div>';

        echo '<p class="description">';
        echo (
            $ticket
                ? 'مبنای زمانی و سیاست این درخواست هنگام ثبت تیکت ذخیره شده‌اند و تأخیر رسیدگی آن‌ها را تغییر نمی‌دهد. '
                : 'این پیش‌نمایش براساس سیاست فعلی تقویم است و هنگام اجرا دوباره بررسی می‌شود. '
        )
            . 'هنگام اجرا، مالکیت، وضعیت پرداخت، مبلغ و واحدهای سفارش دوباره کنترل می‌شوند. وجه نقدی قابل بازپرداخت به کیف پول برمی‌گردد. اعتبار اختصاصی جداگانه و طبق نوع اعتبار تعیین تکلیف می‌شود؛ اعتبار تعداد مصرف فقط در بازپرداخت کامل آزاد می‌شود و به پول نقد تبدیل نمی‌شود.';
        echo '</p>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url(
                    'admin-post.php'
                )
            )
            . '">';

        $ticket_id = (int) ( $ticket->id ?? 0 );

        wp_nonce_field(
            'gfcb_order_cancel_'
                . (int) $reservation->id
                . '_'
                . $ticket_id,
            'gfcb_order_cancel_nonce'
        );

        $hidden = [
            'action' => 'gfcb_ticket_cancel_reservation',
            'gfcb_cancel_origin' => 'order_detail',
            'ticket_id' => $ticket_id,
            'reservation_id' => (int) $reservation->id,
            'ticket_version' => (int) ( $ticket->row_version ?? 0 ),
            'preview_hash' => $context['fingerprint'],
        ];

        foreach (
            $hidden
            as $name => $value
        ) {
            echo '<input type="hidden" name="'
                . esc_attr(
                    $name
                )
                . '" value="'
                . esc_attr(
                    (string) $value
                )
                . '">';
        }

        echo '<p><label for="gfcb-ticket-cancel-reason">دلیل لغو سفارش</label></p>';

        echo '<textarea id="gfcb-ticket-cancel-reason" name="cancel_reason" class="large-text" rows="3" maxlength="2000" required></textarea>';

        echo '<p><label>';
        echo '<input type="checkbox" name="confirm_cancel" value="1" required> ';
        echo 'لغو سفارش با توجه به نتیجه بازپرداخت نمایش‌داده‌شده را تأیید می‌کنم.';
        echo '</label></p>';

        submit_button(
            'تأیید لغو سفارش',
            'secondary',
            'submit',
            false
        );

        echo '</form></section>';
    }

    public static function handle_cancel_reservation(): void {
        $fail = static function (
            string $message,
            int $response = 409
        ): void {
            wp_die(
                esc_html( $message ),
                'لغو سفارش',
                [
                    'response' => $response,
                    'back_link' => true,
                ]
            );
        };

        if ( ! current_user_can( 'manage_options' ) ) {
            $fail(
                'اجازه انجام عملیات مالی این سفارش را ندارید.',
                403
            );
        }

        if (
            strtoupper(
                (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
            ) !== 'POST'
        ) {
            $fail(
                'این عملیات فقط با POST مجاز است.',
                405
            );
        }

        foreach (
            [
                'reservation_id',
                'ticket_id',
                'ticket_version',
                'preview_hash',
                'cancel_reason',
                'confirm_cancel',
                'gfcb_cancel_origin',
                'gfcb_order_cancel_nonce',
            ]
            as $key
        ) {
            if ( ! is_string( $_POST[ $key ] ?? null ) ) {
                $fail(
                    'ساختار فرم لغو معتبر نیست؛ صفحه جزئیات سفارش را تازه کنید.',
                    400
                );
            }
        }

        if (
            $_POST['gfcb_cancel_origin'] !== 'order_detail'
            || ! preg_match(
                '/^[1-9][0-9]{0,18}$/D',
                $_POST['reservation_id']
            )
            || ! preg_match(
                '/^(?:0|[1-9][0-9]{0,18})$/D',
                $_POST['ticket_id']
            )
            || ! preg_match(
                '/^(?:0|[1-9][0-9]{0,18})$/D',
                $_POST['ticket_version']
            )
        ) {
            $fail(
                'فرم لغو باید از جزئیات همان سفارش ساخته شده باشد.',
                400
            );
        }

        $reservation_id = absint(
            $_POST['reservation_id']
        );
        $ticket_id = absint(
            $_POST['ticket_id']
        );
        $ticket_version = absint(
            $_POST['ticket_version']
        );

        check_admin_referer(
            'gfcb_order_cancel_'
                . $reservation_id
                . '_'
                . $ticket_id,
            'gfcb_order_cancel_nonce'
        );

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            $fail(
                'سفارش یافت نشد.',
                404
            );
        }

        $ticket = GFCB_Tickets::resolve_order_request(
            $reservation,
            'order_cancel',
            $ticket_id
        );

        if ( is_wp_error( $ticket ) ) {
            $fail(
                $ticket->get_error_message()
            );
        }

        if (
            (int) ( $ticket->id ?? 0 ) !== $ticket_id
            || (int) ( $ticket->row_version ?? 0 )
                !== $ticket_version
        ) {
            $fail(
                'پرونده لغو یا نسخه آن تغییر کرده است؛ جزئیات سفارش را تازه کنید.'
            );
        }

        $context = self::cancellation_context(
            $ticket,
            $reservation
        );

        if ( empty( $context['allowed'] ) ) {
            $fail(
                (string) $context['reason']
            );
        }

        $submitted_hash = sanitize_text_field(
            wp_unslash( $_POST['preview_hash'] )
        );

        if (
            ! preg_match(
                '/^[a-f0-9]{64}$/D',
                $submitted_hash
            )
            || ! hash_equals(
                $context['fingerprint'],
                $submitted_hash
            )
        ) {
            $fail(
                'سیاست، مبلغ یا وضعیت سفارش نسبت به پیش‌نمایش تغییر کرده است؛ صفحه را تازه کنید.'
            );
        }

        $reason = trim(
            sanitize_textarea_field(
                wp_unslash( $_POST['cancel_reason'] )
            )
        );

        if (
            $_POST['confirm_cancel'] !== '1'
            || $reason === ''
            || mb_strlen( $reason ) > 2000
        ) {
            $fail(
                'تأیید صریح و دلیل لغو معتبر الزامی است.'
            );
        }

        $note = 'لغو از جزئیات سفارش'
            . (
                $ticket
                    ? '؛ تیکت ' . (string) $ticket->ticket_number
                    : ''
            )
            . ': '
            . $reason;

        $result = GFCB_Order::cancel(
            $reservation_id,
            get_current_user_id(),
            $note,
            (float) $context['policy']['percent'],
            $context['execution_context']
        );

        if ( $result !== true ) {
            $fail(
                is_wp_error( $result )
                    ? $result->get_error_message()
                    : 'لغو سفارش کامل نشد.'
            );
        }

        $audit_failed = false;

        if ( $ticket ) {
            try {
                $cancelled = GFCB_Reservation::get(
                    $reservation_id
                );

                $summary = $cancelled
                    ? (
                        ! empty( $cancelled->paid_at )
                        || (float) $cancelled->refunded_amount > 0
                            ? GFCB_Notify::render_tokens(
                                '{refund_summary}',
                                $cancelled
                            )
                            : 'سفارش پرداخت‌نشده لغو شد؛ بازپرداخت نقدی ندارد.'
                    )
                    : 'لغو در هسته ثبت شد؛ نتیجه مالی را در جزئیات سفارش بررسی کنید.';

                $audit = GFCB_Tickets::add_message(
                    $ticket_id,
                    'admin',
                    get_current_user_id(),
                    $note . PHP_EOL . $summary,
                    true,
                    hash(
                        'sha256',
                        'ticket-order-cancel|'
                            . $ticket_id
                            . '|'
                            . $reservation_id
                            . '|'
                            . $ticket_version
                    )
                );

                $audit_failed = ! $cancelled
                    || is_wp_error( $audit )
                    || ! is_object( $audit );
            } catch ( Throwable $exception ) {
                $audit_failed = true;

                GFCB_Logger::warning(
                    'ticket',
                    'لغو انجام شد، اما ثبت یادداشت داخلی کامل نشد.',
                    [
                        'reservation_id' => $reservation_id,
                        'ticket_id' => $ticket_id,
                        'error' => $exception->getMessage(),
                    ]
                );
            }
        }

        $args = [
            'page' => 'gfcb',
            'view' => $reservation_id,
            'gfcb_cancel_done' => 1,
        ];

        if ( $audit_failed ) {
            $args['gfcb_cancel_audit_failed'] = 1;
        }

        wp_safe_redirect(
            add_query_arg(
                $args,
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    private static function require_access(): void {
        if (
            current_user_can( 'manage_options' )
            || current_user_can( 'gfcb_manage_reservations' )
        ) {
            return;
        }

        wp_die(
            'شما اجازه مدیریت تیکت‌ها را ندارید.',
            'دسترسی غیرمجاز',
            [
                'response' => 403,
            ]
        );
    }
}