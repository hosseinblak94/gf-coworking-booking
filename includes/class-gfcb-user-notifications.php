<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * اعلان‌های داخلی پنل حساب کاربران.
 */
class GFCB_User_Notifications {

    public static function init(): void {
        add_action(
            'template_redirect',
            [ __CLASS__, 'redirect_legacy_request_link' ],
            5
        );

        add_action(
            'gfcb_ticket_message_created',
            [ __CLASS__, 'ticket_message_created' ],
            20,
            3
        );

        add_action(
            'gfcb_reservation_request_reviewed',
            [ __CLASS__, 'order_request_reviewed' ],
            20,
            5
        );

        add_action(
            'gfcb_order_rejected',
            [ __CLASS__, 'order_refunded' ],
            20,
            3
        );

        add_action(
            'gfcb_order_cancelled',
            [ __CLASS__, 'order_refunded' ],
            20,
            3
        );

        add_action(
            'gfcb_order_late_payment_refunded',
            [ __CLASS__, 'order_refunded' ],
            20,
            3
        );

        add_action(
            'gfcb_wallet_withdrawal_status_changed',
            [ __CLASS__, 'withdrawal_status_changed' ],
            20,
            3
        );
    }

    /**
     * @return object|WP_Error
     */
    public static function create(
        int $user_id,
        string $type,
        string $title,
        string $message,
        string $action_url,
        string $idempotency_key
    ) {
        global $wpdb;

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::module_enabled(
                'notifications'
            )
        ) {
            return new WP_Error(
                'gfcb_notifications_disabled',
                __( 'ماژول اعلان‌ها غیرفعال است.', 'gfcb' )
            );
        }

        $user_id = absint( $user_id );
        $type = sanitize_key( $type );
        $title = sanitize_text_field( $title );
        $message = sanitize_textarea_field( $message );
        $action_url = esc_url_raw( $action_url );
        $idempotency_key = substr(
            sanitize_text_field(
                $idempotency_key
            ),
            0,
            191
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
            || $title === ''
            || $message === ''
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_notification_invalid_data',
                __( 'اطلاعات اعلان معتبر نیست.', 'gfcb' )
            );
        }

        $table = GFCB_DB::user_notifications_table();

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE idempotency_key = %s
                 LIMIT 1",
                $idempotency_key
            )
        );

        if ( $existing ) {
            return $existing;
        }

        $inserted = $wpdb->insert(
            $table,
            [
                'user_id'          => $user_id,
                'notification_type'=> $type !== ''
                    ? $type
                    : 'system',
                'title'            => $title,
                'message'          => $message,
                'action_url'       => $action_url !== ''
                    ? $action_url
                    : null,
                'is_read'          => 0,
                'read_at'          => null,
                'idempotency_key'  => $idempotency_key,
                'created_at'       => current_time( 'mysql' ),
            ],
            [
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
                '%s',
            ]
        );

        if ( $inserted !== 1 ) {
            return new WP_Error(
                'gfcb_notification_insert_failed',
                __( 'ثبت اعلان انجام نشد.', 'gfcb' )
            );
        }

        return self::get(
            (int) $wpdb->insert_id
        );
    }

    public static function get(
        int $notification_id
    ): ?object {
        global $wpdb;

        if ( $notification_id <= 0 ) {
            return null;
        }

        $notification = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::user_notifications_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $notification_id
            )
        );

        return is_object( $notification )
            ? $notification
            : null;
    }

    public static function query(
        int $user_id,
        int $limit = 20,
        int $offset = 0
    ): array {
        global $wpdb;

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::user_notifications_table() . '
                 WHERE user_id = %d
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d',
                absint( $user_id ),
                min( 100, max( 1, $limit ) ),
                max( 0, $offset )
            )
        );
    }

    public static function count(
        int $user_id,
        bool $unread_only = false
    ): int {
        global $wpdb;

        $sql = 'SELECT COUNT(*)
                FROM ' . GFCB_DB::user_notifications_table() . '
                WHERE user_id = %d';

        $params = [
            absint( $user_id ),
        ];

        if ( $unread_only ) {
            $sql .= ' AND is_read = 0';
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    public static function mark_read(
        int $notification_id,
        int $user_id
    ): bool {
        global $wpdb;

        $updated = $wpdb->update(
            GFCB_DB::user_notifications_table(),
            [
                'is_read' => 1,
                'read_at' => current_time( 'mysql' ),
            ],
            [
                'id'      => absint( $notification_id ),
                'user_id' => absint( $user_id ),
            ],
            [
                '%d',
                '%s',
            ],
            [
                '%d',
                '%d',
            ]
        );

        return $updated !== false;
    }

    public static function mark_all_read(
        int $user_id
    ): bool {
        global $wpdb;

        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . GFCB_DB::user_notifications_table() . '
                 SET is_read = 1,
                     read_at = %s
                 WHERE user_id = %d
                   AND is_read = 0',
                current_time( 'mysql' ),
                absint( $user_id )
            )
        );

        return $updated !== false;
    }

    public static function ticket_message_created(
        int $ticket_id,
        int $message_id,
        string $author_type
    ): void {
        if ( $author_type !== 'admin' ) {
            return;
        }

        $ticket = GFCB_Tickets::get(
            $ticket_id
        );

        $message = GFCB_Tickets::get_message(
            $message_id
        );

        if (
            ! $ticket
            || ! $message
            || (int) $message->is_internal === 1
        ) {
            return;
        }

        self::create(
            (int) $ticket->user_id,
            'ticket_reply',
            'پاسخ جدید به تیکت',
            'پشتیبانی به تیکت «'
                . (string) $ticket->subject
                . '» پاسخ داده است.',
            GFCB_Account_Shortcode::account_url(
                'tickets',
                [
                    'gfcb_ticket_view' => $ticket_id,
                ]
            ),
            'ticket-reply-notification-'
                . $message_id
        );
    }

    public static function redirect_legacy_request_link(): void {
        if (
            ! is_user_logged_in()
            || strtoupper(
                (string) (
                    $_SERVER['REQUEST_METHOD'] ?? ''
                )
            ) !== 'GET'
        ) {
            return;
        }

        $page_id = GFCB_Account_Shortcode::page_id();

        if (
            $page_id <= 0
            || ! is_page( $page_id )
        ) {
            return;
        }

        $raw = $_GET['gfcb_request_view'] ?? null;

        if (
            ! is_string( $raw )
            || ! preg_match(
                '/^[1-9][0-9]*$/',
                $raw
            )
        ) {
            return;
        }

        $request = GFCB_Order_Requests::get(
            absint( $raw )
        );

        if (
            ! $request
            || (int) $request->user_id
                !== get_current_user_id()
        ) {
            return;
        }

        $reservation = GFCB_Reservation::get(
            (int) $request->reservation_id
        );

        if (
            ! $reservation
            || (int) $reservation->user_id
                !== get_current_user_id()
        ) {
            return;
        }

        nocache_headers();

        wp_safe_redirect(
            GFCB_Account_Shortcode::account_url(
                'reservations',
                [
                    'gfcb_view' => (int) $reservation->id,
                ]
            ),
            303
        );

        exit;
    }

    public static function order_request_reviewed(
        int $reservation_id,
        string $status,
        string $reply,
        int $request_id = 0,
        int $review_version = 0
    ): void {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if (
            ! $reservation
            || (int) $reservation->user_id <= 0
        ) {
            return;
        }

        $request = $request_id > 0
            ? GFCB_Order_Requests::get( $request_id )
            : null;

        if (
            ! $request
            || (int) $request->reservation_id !== $reservation_id
            || (int) $request->user_id !== (int) $reservation->user_id
        ) {
            return;
        }

        $event_version = $review_version > 0
            ? $review_version
            : (int) $request->row_version;

        $labels = GFCB_Order_Requests::status_labels();

        self::create(
            (int) $reservation->user_id,
            'order_request',
            'نتیجه درخواست سفارش',
            'وضعیت درخواست شما به «'
                . (
                    $labels[ $status ]
                    ?? $status
                )
                . '» تغییر کرد.'
                . (
                    trim( $reply ) !== ''
                        ? ' پاسخ مدیر: ' . trim( $reply )
                        : ''
                ),
            GFCB_Account_Shortcode::account_url(
                'reservations',
                [
                    'gfcb_view' => $reservation_id,
                ]
            ),
            'order-request-review-notification-'
                . (int) $request->id
                . '-'
                . sanitize_key( $status )
                . '-v'
                . $event_version
        );
    }

    /**
     * اعلان واریز بازگشت وجه سفارش به کیف پول.
     *
     * برای رد یا لغو بدون بازپرداخت اعلانی ثبت نمی‌شود.
     */
    public static function order_refunded(
        int $reservation_id,
        string $reason = '',
        float $refunded = 0.0
    ): void {
        if ( $refunded <= 0 ) {
            return;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if (
            ! $reservation
            || (int) $reservation->user_id <= 0
        ) {
            return;
        }

        $booking_number = (string) (
            $reservation->booking_number
            ?: '#' . $reservation_id
        );

        self::create(
            (int) $reservation->user_id,
            'wallet_refund',
            'بازگشت وجه به کیف پول',
            'مبلغ '
                . number_format_i18n( $refunded )
                . ' تومان بابت سفارش '
                . $booking_number
                . ' به کیف پول شما بازگشت.',
            GFCB_Account_Shortcode::account_url(
                'wallet'
            ),
            'wallet-refund-notification-order-'
                . $reservation_id
                . (
                    current_filter()
                        === 'gfcb_order_late_payment_refunded'
                            ? '-' . hash( 'sha256', $reason )
                            : ''
                )
        );
    }

    public static function withdrawal_status_changed(
        int $withdrawal_id,
        string $status,
        array $snapshot = []
    ): void {
        $failure_code = 'withdrawal_notice_exception';

        try {
            $withdrawal = GFCB_Wallet::get_withdrawal(
                $withdrawal_id
            );

            if (
                ! $withdrawal
                || ! in_array(
                    $status,
                    GFCB_Wallet::withdrawal_statuses(),
                    true
                )
            ) {
                return;
            }

            if ( $snapshot === [] ) {
                if (
                    (string) $withdrawal->status !== $status
                ) {
                    return;
                }

                $snapshot = [
                    'id' => (int) $withdrawal->id,
                    'user_id' => (int) $withdrawal->user_id,
                    'wallet_id' => (int) $withdrawal->wallet_id,
                    'status' => $status,
                    'row_version' => (int) $withdrawal->row_version,
                ];
            }

            foreach (
                [ 'id', 'user_id', 'wallet_id', 'row_version' ]
                as $key
            ) {
                $value = $snapshot[ $key ] ?? null;

                if (
                    ! is_scalar( $value )
                    || is_bool( $value )
                    || ! ctype_digit( (string) $value )
                ) {
                    return;
                }
            }

            $version = (int) $snapshot['row_version'];

            if (
                ! is_string( $snapshot['status'] ?? null )
                || (int) $snapshot['id'] !== $withdrawal_id
                || (int) $snapshot['user_id']
                    !== (int) $withdrawal->user_id
                || (int) $snapshot['wallet_id']
                    !== (int) $withdrawal->wallet_id
                || $snapshot['status'] !== $status
                || $version <= 0
                || $version > (int) $withdrawal->row_version
                || (
                    $version === (int) $withdrawal->row_version
                    && (string) $withdrawal->status !== $status
                )
            ) {
                return;
            }

            $labels = GFCB_Wallet::withdrawal_status_labels();

            $notice = self::create(
                (int) $withdrawal->user_id,
                'wallet_withdrawal',
                'تغییر وضعیت برداشت',
                'وضعیت درخواست برداشت '
                    . (string) $withdrawal->withdrawal_number
                    . ' به «'
                    . ( $labels[ $status ] ?? $status )
                    . '» تغییر کرد.',
                GFCB_Account_Shortcode::account_url(
                    'wallet'
                ),
                'withdrawal-status-notification-'
                    . $withdrawal_id
                    . '-'
                    . sanitize_key( $status )
                    . '-v'
                    . $version
            );

            if ( is_wp_error( $notice ) ) {
                $failure_code = $notice->get_error_code();

                throw new RuntimeException(
                    'withdrawal_notice_create_failed'
                );
            }
        } catch ( Throwable $error ) {
            try {
                if ( class_exists( 'GFCB_Logger' ) ) {
                    GFCB_Logger::warning(
                        'payment',
                        'ثبت اعلان داخل پنل کاربر نیازمند بررسی است.',
                        [
                            'withdrawal_id' => $withdrawal_id,
                            'error_code' => sanitize_key(
                                $failure_code
                            ),
                            'exception_class' => get_class(
                                $error
                            ),
                        ]
                    );
                }
            } catch ( Throwable $ignored ) {}
        }
    }
}