<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Service مرکزی سیستم تیکتینگ.
 */
class GFCB_Tickets {

    public const STATUS_OPEN            = 'open';
    public const STATUS_WAITING_SUPPORT = 'waiting_support';
    public const STATUS_WAITING_USER    = 'waiting_user';
    public const STATUS_ANSWERED        = 'answered';
    public const STATUS_CLOSED          = 'closed';

    public const PRIORITY_LOW    = 'low';
    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_HIGH   = 'high';
    public const PRIORITY_URGENT = 'urgent';

    public static function allowed_statuses(): array {
        return [
            self::STATUS_OPEN,
            self::STATUS_WAITING_SUPPORT,
            self::STATUS_WAITING_USER,
            self::STATUS_ANSWERED,
            self::STATUS_CLOSED,
        ];
    }

    public static function status_labels(): array {
        return [
            self::STATUS_OPEN            => __( 'باز', 'gfcb' ),
            self::STATUS_WAITING_SUPPORT => __( 'در انتظار پاسخ پشتیبانی', 'gfcb' ),
            self::STATUS_WAITING_USER    => __( 'در انتظار پاسخ کاربر', 'gfcb' ),
            self::STATUS_ANSWERED        => __( 'پاسخ داده‌شده', 'gfcb' ),
            self::STATUS_CLOSED          => __( 'بسته‌شده', 'gfcb' ),
        ];
    }

    public static function priority_labels(): array {
        return [
            self::PRIORITY_LOW    => __( 'کم', 'gfcb' ),
            self::PRIORITY_NORMAL => __( 'عادی', 'gfcb' ),
            self::PRIORITY_HIGH   => __( 'زیاد', 'gfcb' ),
            self::PRIORITY_URGENT => __( 'فوری', 'gfcb' ),
        ];
    }

    private static function admin_seen_prefix(
        string $source
    ): string {
        global $wpdb;

        return '_gfcb_support_seen_v1_'
            . $wpdb->prefix
            . $source
            . '_';
    }

    public static function mark_admin_seen(
        string $source,
        int $case_id,
        array $messages
    ): bool {
        $user_id = get_current_user_id();

        if (
            ! self::can_manage()
            || $user_id <= 0
            || $case_id <= 0
            || ! in_array( $source, [ 'ticket', 'request' ], true )
        ) {
            return false;
        }

        $foreign_key = $source === 'ticket'
            ? 'ticket_id'
            : 'request_id';

        $seen = 0;

        foreach ( $messages as $message ) {
            if (
                ! is_object( $message )
                || (string) ( $message->author_type ?? '' ) !== 'customer'
                || (int) ( $message->is_internal ?? 1 ) !== 0
                || (int) ( $message->$foreign_key ?? 0 ) !== $case_id
            ) {
                continue;
            }

            $seen = max(
                $seen,
                absint( $message->id ?? 0 )
            );
        }

        if ( $seen === 0 ) {
            return true;
        }

        $key = self::admin_seen_prefix( $source ) . $case_id;

        for ( $attempt = 0; $attempt < 3; $attempt++ ) {
            wp_cache_delete( $user_id, 'user_meta' );

            $values = get_user_meta(
                $user_id,
                $key,
                false
            );

            if ( ! is_array( $values ) ) {
                return false;
            }

            $previous = 0;
            $previous_value = '';

            foreach ( $values as $value ) {
                if (
                    ! is_scalar( $value )
                    || ! preg_match(
                        '/^[1-9][0-9]*$/D',
                        (string) $value
                    )
                ) {
                    return false;
                }

                $number = (int) $value;

                if ( $number >= $previous ) {
                    $previous = $number;
                    $previous_value = (string) $value;
                }
            }

            if ( $previous >= $seen ) {
                return true;
            }

            if ( $values === [] ) {
                if (
                    add_user_meta(
                        $user_id,
                        $key,
                        (string) $seen,
                        true
                    ) !== false
                ) {
                    return true;
                }
            } elseif (
                update_user_meta(
                    $user_id,
                    $key,
                    (string) $seen,
                    $previous_value
                ) !== false
            ) {
                return true;
            }
        }

        return false;
    }

    public static function admin_unread_counts(): array|WP_Error {
        global $wpdb;

        $user_id = get_current_user_id();

        if ( ! self::can_manage() || $user_id <= 0 ) {
            return new WP_Error(
                'gfcb_support_unread_forbidden',
                'اجازه خواندن شمارنده پشتیبانی را ندارید.'
            );
        }

        $tickets = GFCB_DB::tickets_table();
        $ticket_messages = GFCB_DB::ticket_messages_table();
        $requests = GFCB_DB::order_requests_table();
        $request_messages = GFCB_DB::order_request_messages_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 'ticket' AS source, t.id,
                        t.reservation_id, t.subject,
                        CASE
                            WHEN COALESCE(t.refund_quote, '') <> ''
                            THEN '1' ELSE ''
                        END AS refund_quote
                 FROM {$tickets} AS t
                 INNER JOIN (
                     SELECT ticket_id, MAX(id) AS customer_message_id
                     FROM {$ticket_messages}
                     WHERE author_type = 'customer' AND is_internal = 0
                     GROUP BY ticket_id
                 ) AS m ON m.ticket_id = t.id
                 WHERE NOT EXISTS (
                     SELECT 1 FROM {$wpdb->usermeta} AS seen
                     WHERE seen.user_id = %d
                       AND seen.meta_key = CONCAT(%s, t.id)
                       AND seen.meta_value REGEXP '^[1-9][0-9]*$'
                       AND CAST(seen.meta_value AS UNSIGNED) >= m.customer_message_id
                 )
                 UNION ALL
                 SELECT 'request' AS source, r.id,
                        r.reservation_id, r.subject,
                        '' AS refund_quote
                 FROM {$requests} AS r
                 INNER JOIN (
                     SELECT request_id, MAX(id) AS customer_message_id
                     FROM {$request_messages}
                     WHERE author_type = 'customer' AND is_internal = 0
                     GROUP BY request_id
                 ) AS m ON m.request_id = r.id
                 WHERE NOT EXISTS (
                     SELECT 1 FROM {$wpdb->usermeta} AS seen
                     WHERE seen.user_id = %d
                       AND seen.meta_key = CONCAT(%s, r.id)
                       AND seen.meta_value REGEXP '^[1-9][0-9]*$'
                       AND CAST(seen.meta_value AS UNSIGNED) >= m.customer_message_id
                 )",
                $user_id,
                self::admin_seen_prefix( 'ticket' ),
                $user_id,
                self::admin_seen_prefix( 'request' )
            )
        );

        if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
            return new WP_Error(
                'gfcb_support_unread_query_failed',
                'خواندن شمارنده پرونده‌های خوانده‌نشده ناموفق بود.'
            );
        }

        $counts = [
            'ticket' => 0,
            'request' => 0,
            'all' => 0,
        ];

        foreach ( $rows as $row ) {
            $request_case = $row->source === 'request'
                || self::request_context( $row ) !== 'support';

            $kind = $request_case
                ? 'request'
                : 'ticket';

            $counts[ $kind ]++;
            $counts['all']++;
        }

        return $counts;
    }

    public static function normalize_subject(
        string $subject,
        string $context
    ): string {
        $subject = trim(
            sanitize_text_field( $subject )
        );

        $subject = preg_replace(
            '/^(?:(?:'
                . preg_quote( '[درخواست لغو]', '/' )
                . '|'
                . preg_quote( '[درخواست تغییر]', '/' )
                . ')\s*)+/u',
            '',
            $subject
        );

        $subject = trim(
            is_string( $subject ) ? $subject : ''
        );

        if ( $subject === '' ) {
            return '';
        }

        $prefix = match ( $context ) {
            'order_cancel' => '[درخواست لغو] ',
            'order_change' => '[درخواست تغییر] ',
            default => '',
        };

        return $prefix . $subject;
    }

    public static function request_context(
        object $ticket
    ): string {
        $legacy_type = (string) (
            $ticket->request_type ?? ''
        );

        if (
            in_array(
                $legacy_type,
                [ 'cancel', 'change' ],
                true
            )
        ) {
            return $legacy_type === 'cancel'
                ? 'order_cancel'
                : 'order_change';
        }
        if ( (int) ( $ticket->reservation_id ?? 0 ) <= 0 ) {
            return 'support';
        }

        if (
            (
                is_string( $ticket->refund_quote ?? null )
                && $ticket->refund_quote !== ''
            )
            || str_starts_with(
                (string) $ticket->subject,
                '[درخواست لغو]'
            )
        ) {
            return 'order_cancel';
        }

        return str_starts_with(
            (string) $ticket->subject,
            '[درخواست تغییر]'
        )
            ? 'order_change'
            : 'support';
    }

    public static function categories(
        bool $active_only = true
    ): array {
        global $wpdb;

        $sql = 'SELECT *
                FROM ' . GFCB_DB::ticket_categories_table();

        if ( $active_only ) {
            $sql .= ' WHERE is_active = 1';
        }

        $sql .= ' ORDER BY sort_order ASC, id ASC';

        return (array) $wpdb->get_results( $sql );
    }

    public static function get_category(
        int $category_id
    ): ?object {
        global $wpdb;

        if ( $category_id <= 0 ) {
            return null;
        }

        $category = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::ticket_categories_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $category_id
            )
        );

        return is_object( $category )
            ? $category
            : null;
    }

    /**
     * ایجاد تیکت و پیام اولیه در یک Transaction.
     *
     * @return object|WP_Error
     */
    public static function create(
        int $user_id,
        int $category_id,
        string $subject,
        string $message,
        int $reservation_id = 0,
        string $priority = self::PRIORITY_NORMAL,
        string $idempotency_key = '',
        string $request_context = 'support'
    ) {
        global $wpdb;

        $user_id       = absint( $user_id );
        $category_id   = absint( $category_id );
        $reservation_id = absint( $reservation_id );
        $subject       = sanitize_text_field( $subject );
        $message       = self::sanitize_message( $message );
        $priority      = sanitize_key( $priority );
        $request_context = sanitize_key( $request_context );

        $subject = self::normalize_subject(
            $subject,
            $request_context
        );

        if (
            ! in_array(
                $request_context,
                [ 'support', 'order_change', 'order_cancel' ],
                true
            )
            || (
                in_array(
                    $request_context,
                    [ 'order_cancel', 'order_change' ],
                    true
                )
                && $reservation_id <= 0
            )
        ) {
            return new WP_Error(
                'gfcb_ticket_context_invalid',
                'برای درخواست لغو یا تغییر زمان، سفارش مرتبط معتبر الزامی است.'
            );
        }

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_ticket_invalid_user',
                __( 'حساب کاربری معتبر نیست.', 'gfcb' )
            );
        }

        if ( $category_id > 0 ) {
            $category = self::get_category(
                $category_id
            );

            if (
                ! $category
                || (int) $category->is_active !== 1
            ) {
                return new WP_Error(
                    'gfcb_ticket_invalid_category',
                    __( 'دسته‌بندی تیکت معتبر نیست.', 'gfcb' )
                );
            }
        }

        if (
            $subject === ''
            || mb_strlen( $subject ) > 191
        ) {
            return new WP_Error(
                'gfcb_ticket_invalid_subject',
                __( 'موضوع تیکت را به‌درستی وارد کنید.', 'gfcb' )
            );
        }

        if ( $message === '' ) {
            return new WP_Error(
                'gfcb_ticket_message_required',
                __( 'متن تیکت را وارد کنید.', 'gfcb' )
            );
        }

        if (
            ! array_key_exists(
                $priority,
                self::priority_labels()
            )
        ) {
            $priority = self::PRIORITY_NORMAL;
        }

        if ( $reservation_id > 0 ) {
            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if (
                ! $reservation
                || (int) $reservation->user_id !== $user_id
            ) {
                return new WP_Error(
                    'gfcb_ticket_reservation_access_denied',
                    __( 'رزرو مرتبط با تیکت معتبر نیست.', 'gfcb' )
                );
            }
        }

        $idempotency_key = self::normalize_idempotency_key(
            $idempotency_key
        );

        if ( $idempotency_key === '' ) {
            $idempotency_key = self::make_idempotency_key(
                'create',
                [
                    $user_id,
                    $category_id,
                    $reservation_id,
                    hash( 'sha256', $subject ),
                    hash( 'sha256', $message ),
                ]
            );
        }

        $tickets_table  = GFCB_DB::tickets_table();
        $messages_table = GFCB_DB::ticket_messages_table();
        $now            = current_time( 'mysql' );

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error(
                'gfcb_ticket_begin_failed',
                'شروع ثبت تیکت انجام نشد.'
            );
        }

        $failure = null;

        try {
            if ( $request_context === 'order_change' ) {
                $locked_change_order = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT user_id, status
                         FROM ' . GFCB_DB::reservations_table() . '
                         WHERE id = %d
                         FOR UPDATE',
                        $reservation_id
                    )
                );

                if (
                    $wpdb->last_error !== ''
                    || ! is_object( $locked_change_order )
                    || (int) $locked_change_order->user_id !== $user_id
                    || ! GFCB_Order_Status::holds_inventory(
                        (string) $locked_change_order->status
                    )
                ) {
                    $failure = new WP_Error(
                        'ticket_change_order_unavailable',
                        'سفارش مرتبط در وضعیت فعلی قابل ثبت درخواست تغییر زمان نیست.'
                    );

                    throw new RuntimeException(
                        'ticket_change_order_unavailable'
                    );
                }

                $now = current_time( 'mysql' );
            }

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$tickets_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $existing ) {
                if (
                    false === $wpdb->query( 'COMMIT' )
                ) {
                    throw new RuntimeException(
                        'ticket_existing_commit_failed'
                    );
                }

                return $existing;
            }

            $refund_quote = null;

            if ( $request_context === 'order_cancel' ) {
                $locked_order = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT *
                         FROM ' . GFCB_DB::reservations_table() . '
                         WHERE id = %d
                         FOR UPDATE',
                        $reservation_id
                    )
                );

                if (
                    ! $locked_order
                    || $wpdb->last_error !== ''
                    || (int) $locked_order->user_id !== $user_id
                ) {
                    $failure = new WP_Error(
                        'ticket_cancel_order_unavailable',
                        'سفارش مرتبط برای ثبت درخواست لغو قابل بررسی نیست.'
                    );

                    throw new RuntimeException(
                        'ticket_cancel_order_unavailable'
                    );
                }

                $calendar = $wpdb->get_row(
                    $wpdb->prepare(
                        'SELECT type, extra_settings
                         FROM ' . GFCB_DB::calendars_table() . '
                         WHERE id = %d
                         FOR UPDATE',
                        (int) $locked_order->calendar_id
                    )
                );

                $settings = (
                    $calendar
                    && (string) $calendar->extra_settings !== ''
                )
                    ? json_decode(
                        (string) $calendar->extra_settings,
                        true
                    )
                    : [];

                if (
                    ! $calendar
                    || $wpdb->last_error !== ''
                    || ! is_array( $settings )
                ) {
                    $failure = new WP_Error(
                        'ticket_cancel_policy_unavailable',
                        'سیاست تقویم برای ثبت درخواست لغو قابل خواندن نیست.'
                    );

                    throw new RuntimeException(
                        'ticket_cancel_policy_unavailable'
                    );
                }

                $quote = GFCB_Refund_Policy::make_ticket_quote(
                    $locked_order,
                    $settings,
                    (string) $calendar->type,
                    time()
                );

                if ( is_wp_error( $quote ) ) {
                    $failure = $quote;

                    throw new RuntimeException(
                        'ticket_cancel_quote_failed'
                    );
                }

                $refund_quote = wp_json_encode(
                    $quote,
                    JSON_UNESCAPED_UNICODE
                );

                if ( ! is_string( $refund_quote ) ) {
                    throw new RuntimeException(
                        'ticket_cancel_quote_encode_failed'
                    );
                }

                $now = GFCB_Refund_Policy::request_datetime(
                    $quote['request_timestamp']
                );
            }

            $ticket_number = self::generate_ticket_number();

            $inserted = $wpdb->insert(
                $tickets_table,
                [
                    'ticket_number'  => $ticket_number,
                    'user_id'        => $user_id,
                    'reservation_id' => $reservation_id,
                    'refund_quote'   => $refund_quote,
                    'category_id'    => $category_id,
                    'subject'        => $subject,
                    'status'         => self::STATUS_WAITING_SUPPORT,
                    'priority'       => $priority,
                    'assigned_to'    => 0,
                    'last_message_at'=> $now,
                    'closed_at'      => null,
                    'row_version'    => 1,
                    'idempotency_key'=> $idempotency_key,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ],
                [
                    '%s',
                    '%d',
                    '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'ticket_insert_failed'
                );
            }

            $ticket_id = (int) $wpdb->insert_id;

            $message_key = self::make_idempotency_key(
                'initial-message',
                [
                    $ticket_id,
                    $user_id,
                    hash( 'sha256', $message ),
                ]
            );

            $message_inserted = $wpdb->insert(
                $messages_table,
                [
                    'ticket_id'       => $ticket_id,
                    'author_type'     => 'customer',
                    'author_id'       => $user_id,
                    'message'         => $message,
                    'is_internal'     => 0,
                    'idempotency_key' => $message_key,
                    'created_at'      => $now,
                ],
                [
                    '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                ]
            );

            if ( $message_inserted !== 1 ) {
                throw new RuntimeException(
                    'ticket_initial_message_failed'
                );
            }

            if (
                false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'ticket_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'create',
                $exception
            );

            return $failure ?? new WP_Error(
                'gfcb_ticket_database_error',
                __( 'ثبت تیکت انجام نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }

        $ticket = self::get(
            $ticket_id
        );

        if ( $ticket ) {
            do_action(
                'gfcb_ticket_created',
                $ticket_id,
                $user_id
            );
        }

        return $ticket;
    }

    /**
     * افزودن پیام مشتری یا مدیر.
     *
     * @return object|WP_Error
     */
    public static function add_message(
        int $ticket_id,
        string $author_type,
        int $author_id,
        string $message,
        bool $is_internal = false,
        string $idempotency_key = ''
    ) {
        global $wpdb;

        $ticket_id   = absint( $ticket_id );
        $author_type = sanitize_key( $author_type );
        $author_id   = absint( $author_id );
        $message     = self::sanitize_message( $message );

        if (
            ! in_array(
                $author_type,
                [
                    'customer',
                    'admin',
                    'system',
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_ticket_invalid_author',
                __( 'نویسنده پیام معتبر نیست.', 'gfcb' )
            );
        }

        if ( $message === '' ) {
            return new WP_Error(
                'gfcb_ticket_empty_message',
                __( 'متن پیام را وارد کنید.', 'gfcb' )
            );
        }

        $tickets_table  = GFCB_DB::tickets_table();
        $messages_table = GFCB_DB::ticket_messages_table();
        $now            = current_time( 'mysql' );

        $idempotency_key = self::normalize_idempotency_key(
            $idempotency_key
        );

        if ( $idempotency_key === '' ) {
            $idempotency_key = self::make_idempotency_key(
                'message',
                [
                    $ticket_id,
                    $author_type,
                    $author_id,
                    hash( 'sha256', $message ),
                ]
            );
        }

        $wpdb->query( 'START TRANSACTION' );

        try {
            $ticket = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$tickets_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $ticket_id
                )
            );

            if ( ! $ticket ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_ticket_not_found',
                    __( 'تیکت یافت نشد.', 'gfcb' )
                );
            }

            if (
                (string) $ticket->status === self::STATUS_CLOSED
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_ticket_closed',
                    __( 'این تیکت بسته شده است.', 'gfcb' )
                );
            }

            if (
                $author_type === 'customer'
                && (
                    $author_id <= 0
                    || (int) $ticket->user_id !== $author_id
                )
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_ticket_access_denied',
                    __( 'شما به این تیکت دسترسی ندارید.', 'gfcb' )
                );
            }

            if (
                $author_type === 'admin'
                && ! self::can_manage()
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_ticket_admin_access_denied',
                    __( 'دسترسی مدیریت تیکت‌ها را ندارید.', 'gfcb' )
                );
            }

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$messages_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $existing ) {
                $wpdb->query( 'COMMIT' );
                return $existing;
            }

            $inserted = $wpdb->insert(
                $messages_table,
                [
                    'ticket_id'       => $ticket_id,
                    'author_type'     => $author_type,
                    'author_id'       => $author_id,
                    'message'         => $message,
                    'is_internal'     => $is_internal ? 1 : 0,
                    'idempotency_key' => $idempotency_key,
                    'created_at'      => $now,
                ],
                [
                    '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'ticket_message_insert_failed'
                );
            }

            $message_id = (int) $wpdb->insert_id;

            /*
             * یادداشت داخلی مدیریت نباید وضعیت قابل مشاهده مشتری را
             * تغییر دهد. پاسخ عمومی مدیر تیکت را در انتظار کاربر قرار
             * می‌دهد و پیام مشتری آن را در انتظار پشتیبانی قرار می‌دهد.
             */
            if (
                $author_type === 'admin'
                && $is_internal
            ) {
                $new_status = (string) $ticket->status;
            } elseif ( $author_type === 'admin' ) {
                $new_status = self::STATUS_WAITING_USER;
            } else {
                $new_status = self::STATUS_WAITING_SUPPORT;
            }

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$tickets_table}
                     SET status = %s,
                         last_message_at = %s,
                         updated_at = %s,
                         row_version = row_version + 1
                     WHERE id = %d
                       AND row_version = %d",
                    $new_status,
                    $now,
                    $now,
                    $ticket_id,
                    (int) $ticket->row_version
                )
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'ticket_message_version_conflict'
                );
            }

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'add_message',
                $exception
            );

            return new WP_Error(
                'gfcb_ticket_message_database_error',
                __( 'ثبت پیام تیکت انجام نشد.', 'gfcb' )
            );
        }

        do_action(
            'gfcb_ticket_message_created',
            $ticket_id,
            $message_id,
            $author_type
        );

        return self::get_message(
            $message_id
        );
    }

    /**
     * تغییر وضعیت توسط مدیر.
     *
     * @return object|WP_Error
     */
    public static function manage(
        int $ticket_id,
        string $status,
        int $admin_id,
        int $expected_version,
        string $reply = '',
        bool $is_internal = false
    ) {
        global $wpdb;

        $ticket_id = absint( $ticket_id );
        $status = sanitize_key( $status );
        $reply = trim(
            sanitize_textarea_field( $reply )
        );

        if (
            ! self::can_manage()
            || $admin_id <= 0
            || $admin_id !== get_current_user_id()
        ) {
            return new WP_Error(
                'gfcb_ticket_manage_denied',
                'دسترسی مدیریت تیکت معتبر نیست.'
            );
        }

        if (
            $ticket_id <= 0
            || $expected_version <= 0
            || ! in_array(
                $status,
                self::allowed_statuses(),
                true
            )
            || mb_strlen( $reply ) > 20000
        ) {
            return new WP_Error(
                'gfcb_ticket_manage_invalid',
                'اطلاعات یا نسخه پرونده معتبر نیست؛ صفحه را تازه کنید.'
            );
        }

        $key = hash(
            'sha256',
            implode(
                '|',
                [
                    'ticket-manage',
                    $ticket_id,
                    $admin_id,
                    $expected_version,
                    $status,
                    $is_internal ? 'internal' : 'public',
                    hash( 'sha256', $reply ),
                ]
            )
        );

        $author_type = $reply !== ''
            ? 'admin'
            : 'system';

        $message_internal = $reply === ''
            || $is_internal;

        $labels = self::status_labels();

        $text = $reply !== ''
            ? $reply
            : 'وضعیت ثبت‌شده توسط مدیر: '
                . ( $labels[ $status ] ?? $status );

        $tickets_table = GFCB_DB::tickets_table();
        $messages_table = GFCB_DB::ticket_messages_table();
        $now = current_time( 'mysql' );
        $failure = null;

        if (
            false === $wpdb->query(
                'START TRANSACTION'
            )
        ) {
            return new WP_Error(
                'gfcb_ticket_manage_begin',
                'شروع عملیات پرونده ناموفق بود.'
            );
        }

        try {
            $ticket = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$tickets_table}
                     WHERE id = %d
                     FOR UPDATE",
                    $ticket_id
                )
            );

            if ( ! $ticket ) {
                throw new RuntimeException(
                    'ticket_manage_not_found'
                );
            }

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$messages_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $key
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException(
                    'ticket_manage_key_read_failed'
                );
            }

            if ( $existing ) {
                if (
                    (int) $existing->ticket_id !== $ticket_id
                    || (int) $existing->author_id !== $admin_id
                    || (string) $existing->author_type !== $author_type
                    || (int) $existing->is_internal !== (int) $message_internal
                ) {
                    throw new RuntimeException(
                        'ticket_manage_key_conflict'
                    );
                }

                $message_id = (int) $existing->id;

            } else {
                if (
                    (int) $ticket->row_version
                    !== $expected_version
                ) {
                    $failure = new WP_Error(
                        'gfcb_ticket_manage_stale',
                        'پرونده توسط شخص دیگری تغییر کرده است؛ صفحه را تازه کنید.'
                    );

                    throw new RuntimeException(
                        'ticket_manage_version_conflict'
                    );
                }

                if (
                    $reply !== ''
                    && (string) $ticket->status
                        === self::STATUS_CLOSED
                ) {
                    $failure = new WP_Error(
                        'gfcb_ticket_manage_closed',
                        'تیکت بسته است؛ برای ثبت پاسخ ابتدا آن را باز کنید.'
                    );

                    throw new RuntimeException(
                        'ticket_manage_closed'
                    );
                }

                $inserted = $wpdb->insert(
                    $messages_table,
                    [
                        'ticket_id' => $ticket_id,
                        'author_type' => $author_type,
                        'author_id' => $admin_id,
                        'message' => $text,
                        'is_internal' => $message_internal ? 1 : 0,
                        'idempotency_key' => $key,
                        'created_at' => $now,
                    ],
                    [
                        '%d',
                        '%s',
                        '%d',
                        '%s',
                        '%d',
                        '%s',
                        '%s',
                    ]
                );

                if ( $inserted !== 1 ) {
                    throw new RuntimeException(
                        'ticket_manage_message_failed'
                    );
                }

                $message_id = (int) $wpdb->insert_id;

                $updated = $wpdb->update(
                    $tickets_table,
                    [
                        'status' => $status,
                        'assigned_to' => $admin_id,

                        'closed_at' => $status === self::STATUS_CLOSED
                            ? $now
                            : null,

                        'last_message_at' => $reply !== ''
                            ? $now
                            : $ticket->last_message_at,

                        'updated_at' => $now,
                        'row_version' => $expected_version + 1,
                    ],
                    [
                        'id' => $ticket_id,
                        'row_version' => $expected_version,
                    ],
                    [
                        '%s',
                        '%d',
                        '%s',
                        '%s',
                        '%s',
                        '%d',
                    ],
                    [
                        '%d',
                        '%d',
                    ]
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'ticket_manage_update_failed'
                    );
                }
            }

            if (
                false === $wpdb->query(
                    'COMMIT'
                )
            ) {
                throw new RuntimeException(
                    'ticket_manage_commit_failed'
                );
            }

        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'manage',
                $error
            );

            return $failure ?? new WP_Error(
                'gfcb_ticket_manage_failed',
                'ثبت پاسخ و وضعیت پرونده کامل نشد؛ دوباره بررسی کنید.'
            );
        }

        /*
         * اطلاع‌رسانی بعد از نهایی‌شدن ذخیره انجام می‌شود.
         * شناسه پیام در تکرار همان عملیات ثابت می‌ماند.
         */
        try {
            do_action(
                'gfcb_ticket_message_created',
                $ticket_id,
                $message_id,
                $author_type,
                $status
            );

        } catch ( Throwable $error ) {
            self::log_error(
                'manage_notification',
                $error
            );
        }

        $result = self::get( $ticket_id );

        return $result ?: new WP_Error(
            'gfcb_ticket_manage_read_failed',
            'تغییرات ثبت شد، اما بازیابی پرونده انجام نشد؛ صفحه را تازه کنید.'
        );
    }

    /**
     * تغییر وضعیت بدون ثبت پاسخ.
     */
    public static function change_status(
        int $ticket_id,
        string $status,
        int $admin_id,
        int $expected_version = 0
    ) {
        global $wpdb;

        if ( ! self::can_manage() ) {
            return new WP_Error(
                'gfcb_ticket_manage_access_denied',
                __( 'دسترسی مدیریت تیکت‌ها را ندارید.', 'gfcb' )
            );
        }

        $ticket_id = absint( $ticket_id );
        $admin_id  = absint( $admin_id );
        $status    = sanitize_key( $status );

        if (
            ! in_array(
                $status,
                self::allowed_statuses(),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_ticket_invalid_status',
                __( 'وضعیت تیکت معتبر نیست.', 'gfcb' )
            );
        }

        $table = GFCB_DB::tickets_table();
        $now   = current_time( 'mysql' );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $ticket = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $ticket_id
                )
            );

            if ( ! $ticket ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_ticket_not_found',
                    __( 'تیکت یافت نشد.', 'gfcb' )
                );
            }

            if (
                $expected_version > 0
                && (int) $ticket->row_version !== $expected_version
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_ticket_version_conflict',
                    __( 'تیکت توسط شخص دیگری تغییر کرده است.', 'gfcb' )
                );
            }

            $closed_at = $status === self::STATUS_CLOSED
                ? $now
                : null;

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table}
                     SET status = %s,
                         assigned_to = %d,
                         closed_at = %s,
                         updated_at = %s,
                         row_version = row_version + 1
                     WHERE id = %d
                       AND row_version = %d",
                    $status,
                    $admin_id,
                    $closed_at,
                    $now,
                    $ticket_id,
                    (int) $ticket->row_version
                )
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'ticket_status_version_conflict'
                );
            }

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'change_status',
                $exception
            );

            return new WP_Error(
                'gfcb_ticket_status_database_error',
                __( 'تغییر وضعیت تیکت انجام نشد.', 'gfcb' )
            );
        }

        return self::get(
            $ticket_id
        );
    }

    /**
     * @return object|WP_Error|null
     */
    public static function resolve_order_request(
        object $reservation,
        string $request_context,
        int $requested_ticket_id = 0
    ) {
        $reservation_id = (int) (
            $reservation->id ?? 0
        );
        $user_id = (int) (
            $reservation->user_id ?? 0
        );

        if (
            $reservation_id <= 0
            || $user_id <= 0
            || $requested_ticket_id < 0
            || ! in_array(
                $request_context,
                [ 'order_cancel', 'order_change' ],
                true
            )
        ) {
            return new WP_Error(
                'order_request_lookup_invalid',
                'اطلاعات سفارش یا نوع پرونده معتبر نیست.'
            );
        }

        if ( $requested_ticket_id > 0 ) {
            $ticket = self::get(
                $requested_ticket_id
            );

            if ( ! $ticket ) {
                return new WP_Error(
                    'order_request_missing',
                    'پرونده انتخاب‌شده یافت نشد.'
                );
            }
        } else {
            global $wpdb;

            $cursor = 0;
            $ticket = null;

            do {
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT *
                         FROM ' . GFCB_DB::tickets_table() . '
                         WHERE reservation_id = %d
                           AND user_id = %d
                           AND status <> %s
                           AND id > %d
                         ORDER BY id ASC
                         LIMIT 100',
                        $reservation_id,
                        $user_id,
                        self::STATUS_CLOSED,
                        $cursor
                    )
                );

                if (
                    ! is_array( $rows )
                    || $wpdb->last_error !== ''
                ) {
                    return new WP_Error(
                        'order_request_lookup_failed',
                        'خواندن پرونده مرتبط کامل نشد؛ دوباره تلاش کنید.'
                    );
                }

                foreach ( $rows as $candidate ) {
                    $cursor = (int) $candidate->id;

                    if (
                        self::request_context( $candidate )
                        === $request_context
                    ) {
                        $ticket = $candidate;
                        break 2;
                    }
                }
            } while ( count( $rows ) === 100 );

            if ( $ticket === null ) {
                return null;
            }
        }

        if (
            (int) $ticket->reservation_id !== $reservation_id
            || (int) $ticket->user_id !== $user_id
            || (int) $ticket->row_version <= 0
            || self::request_context( $ticket ) !== $request_context
            || (string) $ticket->status === self::STATUS_CLOSED
        ) {
            return new WP_Error(
                'order_request_context_invalid',
                'پرونده انتخاب‌شده، پرونده بازِ همین نوع، سفارش و مالک آن نیست.'
            );
        }

        return $ticket;
    }

    public static function get(
        int $ticket_id
    ): ?object {
        global $wpdb;

        if ( $ticket_id <= 0 ) {
            return null;
        }

        $ticket = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::tickets_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $ticket_id
            )
        );

        if ( ! is_object( $ticket ) ) {
            return null;
        }

        $ticket->subject = self::normalize_subject(
            (string) $ticket->subject,
            self::request_context( $ticket )
        );

        return $ticket;
    }

    public static function get_message(
        int $message_id
    ): ?object {
        global $wpdb;

        if ( $message_id <= 0 ) {
            return null;
        }

        $message = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::ticket_messages_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $message_id
            )
        );

        return is_object( $message )
            ? $message
            : null;
    }

    public static function messages(
        int $ticket_id,
        bool $include_internal = false
    ): array {
        global $wpdb;

        if ( $ticket_id <= 0 ) {
            return [];
        }

        $sql = 'SELECT *
                FROM ' . GFCB_DB::ticket_messages_table() . '
                WHERE ticket_id = %d';

        if ( ! $include_internal ) {
            $sql .= ' AND is_internal = 0';
        }

        $sql .= ' ORDER BY id ASC';

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $ticket_id
            )
        );
    }

    public static function query(
        array $args = []
    ): array {
        global $wpdb;

        $where  = [ '1=1' ];
        $params = [];

        if ( ! empty( $args['user_id'] ) ) {
            $where[]  = 'user_id = %d';
            $params[] = absint( $args['user_id'] );
        }

        if ( ! empty( $args['reservation_id'] ) ) {
            $where[]  = 'reservation_id = %d';
            $params[] = absint( $args['reservation_id'] );
        }

        $status = sanitize_key(
            (string) (
                $args['status'] ?? ''
            )
        );

        if (
            $status !== ''
            && in_array(
                $status,
                self::allowed_statuses(),
                true
            )
        ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        $limit = min(
            100,
            max(
                1,
                absint(
                    $args['limit'] ?? 20
                )
            )
        );

        $offset = max(
            0,
            absint(
                $args['offset'] ?? 0
            )
        );

        $sql = 'SELECT *
                FROM ' . GFCB_DB::tickets_table()
            . ' WHERE '
            . implode( ' AND ', $where )
            . ' ORDER BY last_message_at DESC, id DESC'
            . ' LIMIT %d OFFSET %d';

        $params[] = $limit;
        $params[] = $offset;

        $tickets = (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );

        foreach ( $tickets as $ticket ) {
            $ticket->subject = self::normalize_subject(
                (string) $ticket->subject,
                self::request_context( $ticket )
            );
        }

        return $tickets;
    }

    public static function count(
        array $args = []
    ): int {
        global $wpdb;

        $where  = [ '1=1' ];
        $params = [];

        if ( ! empty( $args['user_id'] ) ) {
            $where[]  = 'user_id = %d';
            $params[] = absint( $args['user_id'] );
        }

        $status = sanitize_key(
            (string) (
                $args['status'] ?? ''
            )
        );

        if (
            $status !== ''
            && in_array(
                $status,
                self::allowed_statuses(),
                true
            )
        ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        $sql = 'SELECT COUNT(*)
                FROM ' . GFCB_DB::tickets_table()
            . ' WHERE '
            . implode( ' AND ', $where );

        if ( empty( $params ) ) {
            return (int) $wpdb->get_var( $sql );
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    public static function user_can_access(
        int $ticket_id,
        int $user_id
    ): bool {
        $ticket = self::get(
            $ticket_id
        );

        return (
            $ticket
            && (int) $ticket->user_id === absint( $user_id )
        );
    }

    private static function can_manage(): bool {
        return current_user_can( 'manage_options' )
            || current_user_can( 'gfcb_manage_reservations' );
    }

    private static function sanitize_message(
        string $message
    ): string {
        $message = sanitize_textarea_field(
            wp_unslash( $message )
        );

        if ( mb_strlen( $message ) > 20000 ) {
            $message = mb_substr(
                $message,
                0,
                20000
            );
        }

        return trim( $message );
    }

    private static function generate_ticket_number(): string {
        try {
            $random = strtoupper(
                bin2hex(
                    random_bytes( 5 )
                )
            );
        } catch ( Throwable $exception ) {
            $random = (string) wp_rand(
                1000000000,
                9999999999
            );
        }

        return 'TK-' . $random;
    }

    private static function make_idempotency_key(
        string $operation,
        array $parts
    ): string {
        return hash(
            'sha256',
            sanitize_key( $operation )
                . '|'
                . implode(
                    '|',
                    array_map(
                        'strval',
                        $parts
                    )
                )
        );
    }

    private static function normalize_idempotency_key(
        string $key
    ): string {
        $key = trim(
            sanitize_text_field( $key )
        );

        return $key === ''
            ? ''
            : substr( $key, 0, 191 );
    }

    private static function log_error(
        string $operation,
        Throwable $exception
    ): void {
        global $wpdb;

        if ( ! class_exists( 'GFCB_Logger' ) ) {
            return;
        }

        GFCB_Logger::error(
            'ticket',
            'عملیات تیکتینگ ناموفق بود.',
            [
                'operation' => $operation,
                'error'     => $exception->getMessage(),
                'db_error'  => (string) $wpdb->last_error,
            ]
        );
    }
}