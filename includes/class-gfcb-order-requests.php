<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت درخواست‌های مرتبط با سفارش.
 *
 * این کلاس وضعیت خود سفارش را تغییر نمی‌دهد. لغو و بازگشت وجه
 * فقط از مسیر GFCB_Order انجام می‌شود.
 */
class GFCB_Order_Requests {

    public const TYPE_CANCEL = 'cancel';
    public const TYPE_CHANGE = 'change';
    public const TYPE_OTHER  = 'other';

    public const STATUS_PENDING   = 'pending';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_ANSWERED  = 'answered';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_CLOSED    = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @return string[]
     */
    public static function allowed_types(): array {
        return [
            self::TYPE_CANCEL,
            self::TYPE_CHANGE,
            self::TYPE_OTHER,
        ];
    }

    /**
     * @return string[]
     */
    public static function allowed_statuses(): array {
        return [
            self::STATUS_PENDING,
            self::STATUS_IN_REVIEW,
            self::STATUS_ANSWERED,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_CLOSED,
            self::STATUS_CANCELLED,
        ];
    }

    public static function type_labels(): array {
        return [
            self::TYPE_CANCEL => __( 'درخواست لغو', 'gfcb' ),
            self::TYPE_CHANGE => __( 'درخواست تغییر رزرو', 'gfcb' ),
            self::TYPE_OTHER  => __( 'سایر درخواست‌ها', 'gfcb' ),
        ];
    }

    public static function status_labels(): array {
        return [
            self::STATUS_PENDING   => __( 'در انتظار بررسی', 'gfcb' ),
            self::STATUS_IN_REVIEW => __( 'در حال بررسی', 'gfcb' ),
            self::STATUS_ANSWERED  => __( 'پاسخ داده‌شده', 'gfcb' ),
            self::STATUS_APPROVED  => __( 'تأییدشده', 'gfcb' ),
            self::STATUS_REJECTED  => __( 'ردشده', 'gfcb' ),
            self::STATUS_CLOSED    => __( 'بسته‌شده', 'gfcb' ),
            self::STATUS_CANCELLED => __( 'لغوشده', 'gfcb' ),
        ];
    }

    /**
     * ثبت درخواست جدید مشتری.
     *
     * @return object|WP_Error
     */
    public static function create(
        int $user_id,
        int $reservation_id,
        string $request_type,
        string $message,
        string $subject = '',
        string $idempotency_key = ''
    ) {
        global $wpdb;

        $user_id       = absint( $user_id );
        $reservation_id = absint( $reservation_id );
        $request_type  = sanitize_key( $request_type );
        $message       = self::sanitize_message( $message );
        $subject       = sanitize_text_field( $subject );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_request_invalid_user',
                __( 'حساب کاربری معتبر نیست.', 'gfcb' )
            );
        }

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'gfcb_request_invalid_reservation',
                __( 'سفارش معتبر نیست.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                $request_type,
                self::allowed_types(),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_request_invalid_type',
                __( 'نوع درخواست معتبر نیست.', 'gfcb' )
            );
        }

        if ( $message === '' ) {
            return new WP_Error(
                'gfcb_request_message_required',
                __( 'متن درخواست را وارد کنید.', 'gfcb' )
            );
        }

        if ( $subject === '' ) {
            $subject = self::type_labels()[ $request_type ];
        }

        if ( mb_strlen( $subject ) > 191 ) {
            $subject = mb_substr(
                $subject,
                0,
                191
            );
        }

        $idempotency_key = self::sanitize_idempotency_key(
            $idempotency_key
        );

        if ( $idempotency_key === '' ) {
            $idempotency_key = self::make_idempotency_key(
                'create',
                [
                    $user_id,
                    $reservation_id,
                    $request_type,
                    hash( 'sha256', $message ),
                ]
            );
        }

        $requests_table = GFCB_DB::order_requests_table();
        $messages_table = GFCB_DB::order_request_messages_table();
        $reservations_table = GFCB_DB::reservations_table();

        $now = current_time( 'mysql' );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$requests_table}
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

            $reservation = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT id,
                            user_id,
                            status,
                            trashed_at
                     FROM {$reservations_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $reservation_id
                )
            );

            if ( ! $reservation ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_reservation_not_found',
                    __( 'سفارش موردنظر یافت نشد.', 'gfcb' )
                );
            }

            if ( (int) $reservation->user_id !== $user_id ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_access_denied',
                    __( 'شما به این سفارش دسترسی ندارید.', 'gfcb' )
                );
            }

            if ( ! empty( $reservation->trashed_at ) ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_trashed_order',
                    __( 'برای سفارش حذف‌شده نمی‌توان درخواست جدید ثبت کرد.', 'gfcb' )
                );
            }

            /*
             * درخواست تغییر یا لغو فقط برای سفارشی ثبت می‌شود که
             * موجودی قطعی دارد (تأییدشده یا در انتظار تأیید مدیر).
             */
            if (
                ! GFCB_Order_Status::holds_inventory(
                    (string) $reservation->status
                )
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_order_closed',
                    __( 'برای این سفارش امکان ثبت درخواست جدید وجود ندارد.', 'gfcb' )
                );
            }

            /*
             * برای جلوگیری از ثبت چند درخواست هم‌موضوع و باز روی یک سفارش.
             */
            $open_request = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$requests_table}
                     WHERE reservation_id = %d
                       AND user_id = %d
                       AND request_type = %s
                       AND status IN (%s, %s, %s)
                     ORDER BY id DESC
                     LIMIT 1
                     FOR UPDATE",
                    $reservation_id,
                    $user_id,
                    $request_type,
                    self::STATUS_PENDING,
                    self::STATUS_IN_REVIEW,
                    self::STATUS_ANSWERED
                )
            );

            if ( $open_request ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_already_open',
                    __( 'یک درخواست باز از همین نوع برای این سفارش وجود دارد.', 'gfcb' ),
                    [
                        'request_id' => (int) $open_request->id,
                    ]
                );
            }

            $request_number = self::generate_request_number();

            $inserted = $wpdb->insert(
                $requests_table,
                [
                    'request_number' => $request_number,
                    'reservation_id' => $reservation_id,
                    'user_id'        => $user_id,
                    'request_type'   => $request_type,
                    'subject'        => $subject,
                    'status'         => self::STATUS_PENDING,
                    'priority'       => 'normal',
                    'last_message_at'=> $now,
                    'reviewed_at'    => null,
                    'reviewed_by'    => 0,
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
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'order_request_insert_failed'
                );
            }

            $request_id = (int) $wpdb->insert_id;

            $message_key = self::make_idempotency_key(
                'message',
                [
                    $request_id,
                    'customer',
                    $user_id,
                    hash( 'sha256', $message ),
                ]
            );

            $message_inserted = $wpdb->insert(
                $messages_table,
                [
                    'request_id'     => $request_id,
                    'author_type'    => 'customer',
                    'author_id'      => $user_id,
                    'message'        => $message,
                    'is_internal'    => 0,
                    'idempotency_key'=> $message_key,
                    'created_at'     => $now,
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
                    'order_request_initial_message_failed'
                );
            }

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'create',
                $reservation_id,
                $exception
            );

            return new WP_Error(
                'gfcb_request_database_error',
                __( 'ثبت درخواست انجام نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }

        $request = self::get(
            $request_id
        );

        if ( ! $request ) {
            return new WP_Error(
                'gfcb_request_not_found_after_create',
                __( 'درخواست ثبت شد اما بازیابی آن انجام نشد.', 'gfcb' )
            );
        }

        do_action(
            'gfcb_reservation_request_created',
            $reservation_id,
            [
                'request_id'     => $request_id,
                'request_number' => $request_number,
                'request_type'   => $request_type,
                'status'         => self::STATUS_PENDING,
                'message'        => $message,
            ]
        );

        return $request;
    }

    /**
     * افزودن پیام به درخواست.
     *
     * @return object|WP_Error
     */
    public static function add_message(
        int $request_id,
        string $author_type,
        int $author_id,
        string $message,
        bool $is_internal = false,
        string $idempotency_key = ''
    ) {
        global $wpdb;

        $request_id = absint( $request_id );
        $author_type = sanitize_key( $author_type );
        $author_id = absint( $author_id );
        $message = self::sanitize_message( $message );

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
                'gfcb_request_invalid_author',
                __( 'نویسنده پیام معتبر نیست.', 'gfcb' )
            );
        }

        if ( $message === '' ) {
            return new WP_Error(
                'gfcb_request_empty_message',
                __( 'متن پیام را وارد کنید.', 'gfcb' )
            );
        }

        $requests_table = GFCB_DB::order_requests_table();
        $messages_table = GFCB_DB::order_request_messages_table();
        $now = current_time( 'mysql' );

        $idempotency_key = self::sanitize_idempotency_key(
            $idempotency_key
        );

        if ( $idempotency_key === '' ) {
            $idempotency_key = self::make_idempotency_key(
                'reply',
                [
                    $request_id,
                    $author_type,
                    $author_id,
                    hash( 'sha256', $message ),
                ]
            );
        }

        $wpdb->query( 'START TRANSACTION' );

        try {
            $request = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$requests_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $request_id
                )
            );

            if ( ! $request ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_not_found',
                    __( 'درخواست یافت نشد.', 'gfcb' )
                );
            }

            if (
                in_array(
                    (string) $request->status,
                    [
                        self::STATUS_CLOSED,
                        self::STATUS_CANCELLED,
                    ],
                    true
                )
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_is_closed',
                    __( 'این درخواست بسته شده است.', 'gfcb' )
                );
            }

            if (
                $author_type === 'customer'
                && (
                    $author_id <= 0
                    || (int) $request->user_id !== $author_id
                )
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_message_access_denied',
                    __( 'شما به این درخواست دسترسی ندارید.', 'gfcb' )
                );
            }

            if (
                $author_type === 'admin'
                && ! self::can_manage_requests()
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_admin_access_denied',
                    __( 'دسترسی مدیریت درخواست‌ها را ندارید.', 'gfcb' )
                );
            }

            $existing_message = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$messages_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $existing_message ) {
                $wpdb->query( 'COMMIT' );
                return $existing_message;
            }

            $inserted = $wpdb->insert(
                $messages_table,
                [
                    'request_id'      => $request_id,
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
                    'order_request_message_insert_failed'
                );
            }

            $message_id = (int) $wpdb->insert_id;

            $new_status = $is_internal
                ? (string) $request->status
                : (
                    $author_type === 'admin'
                        ? self::STATUS_ANSWERED
                        : self::STATUS_PENDING
                );

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$requests_table}
                     SET status = %s,
                         last_message_at = %s,
                         updated_at = %s,
                         row_version = row_version + 1
                     WHERE id = %d
                       AND row_version = %d",
                    $new_status,
                    $now,
                    $now,
                    $request_id,
                    (int) $request->row_version
                )
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'order_request_message_version_conflict'
                );
            }

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'add_message',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_request_message_database_error',
                __( 'ثبت پیام انجام نشد. دوباره تلاش کنید.', 'gfcb' )
            );
        }

        do_action(
            'gfcb_order_request_message_created',
            $request_id,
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
     * این متد فقط وضعیت پرونده درخواست را تغییر می‌دهد و وضعیت سفارش
     * را مستقیماً تغییر نمی‌دهد.
     *
     * @return object|WP_Error
     */
    public static function review(
        int $request_id,
        string $status,
        int $admin_id,
        string $reply = '',
        int $expected_version = 0
    ) {
        global $wpdb;

        if ( ! self::can_manage_requests() ) {
            return new WP_Error(
                'gfcb_request_review_access_denied',
                __( 'دسترسی مدیریت درخواست‌ها را ندارید.', 'gfcb' )
            );
        }

        $request_id = absint( $request_id );
        $admin_id   = absint( $admin_id );
        $status     = sanitize_key( $status );
        $reply      = self::sanitize_message( $reply );

        if (
            ! in_array(
                $status,
                [
                    self::STATUS_IN_REVIEW,
                    self::STATUS_APPROVED,
                    self::STATUS_REJECTED,
                    self::STATUS_CLOSED,
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_request_review_invalid_status',
                __( 'وضعیت بررسی معتبر نیست.', 'gfcb' )
            );
        }

        $requests_table = GFCB_DB::order_requests_table();
        $messages_table = GFCB_DB::order_request_messages_table();
        $now = current_time( 'mysql' );

        if (
            false === $wpdb->query(
                'START TRANSACTION'
            )
        ) {
            return new WP_Error(
                'gfcb_request_review_begin_failed',
                'شروع عملیات بررسی درخواست ناموفق بود.'
            );
        }

        try {
            $request = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$requests_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $request_id
                )
            );

            if ( ! $request ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_review_not_found',
                    __( 'درخواست یافت نشد.', 'gfcb' )
                );
            }

            if (
                $expected_version > 0
                && (int) $request->row_version !== $expected_version
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_request_version_conflict',
                    __( 'درخواست توسط شخص دیگری تغییر کرده است. صفحه را تازه کنید.', 'gfcb' )
                );
            }

            $closed_at = in_array(
                $status,
                [
                    self::STATUS_APPROVED,
                    self::STATUS_REJECTED,
                    self::STATUS_CLOSED,
                ],
                true
            )
                ? $now
                : null;

            $review_version = (int) $request->row_version + 1;

            $updated = $wpdb->update(
                $requests_table,
                [
                    'status' => $status,
                    'reviewed_at' => $now,
                    'reviewed_by' => $admin_id,
                    'closed_at' => $closed_at,
                    'updated_at' => $now,

                    'last_message_at' => $reply !== ''
                        ? $now
                        : $request->last_message_at,

                    'row_version' => $review_version,
                ],
                [
                    'id' => $request_id,
                    'row_version' => (int) $request->row_version,
                ],
                [
                    '%s',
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
                    'order_request_review_version_conflict'
                );
            }

            if ( $reply !== '' ) {
                $message_key = self::make_idempotency_key(
                    'review-message',
                    [
                        $request_id,
                        $status,
                        (int) $request->row_version,
                    ]
                );

                $inserted = $wpdb->insert(
                    $messages_table,
                    [
                        'request_id'      => $request_id,
                        'author_type'     => 'admin',
                        'author_id'       => $admin_id,
                        'message'         => $reply,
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

                if ( $inserted !== 1 ) {
                    throw new RuntimeException(
                        'order_request_review_message_failed'
                    );
                }
            }

            if (
                false === $wpdb->query(
                    'COMMIT'
                )
            ) {
                throw new RuntimeException(
                    'order_request_review_commit_failed'
                );
            }

        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'review',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_request_review_database_error',
                __( 'بررسی درخواست انجام نشد.', 'gfcb' )
            );
        }

        $updated_request = self::get(
            $request_id
        );

        if ( ! $updated_request ) {
            return new WP_Error(
                'gfcb_request_review_read_failed',
                'نتیجه بررسی ذخیره شد، اما بازیابی پرونده ناموفق بود؛ صفحه را تازه کنید.'
            );
        }

        try {
            do_action(
                'gfcb_reservation_request_reviewed',
                (int) $request->reservation_id,
                $status,
                $reply,
                $request_id,
                $review_version
            );

        } catch ( Throwable $exception ) {
            self::log_error(
                'review_notification',
                (int) $request->reservation_id,
                $exception
            );
        }

        return $updated_request;
    }

    /**
     * دریافت یک درخواست.
     */
    public static function get(
        int $request_id
    ): ?object {
        global $wpdb;

        $request_id = absint( $request_id );

        if ( $request_id <= 0 ) {
            return null;
        }

        $request = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::order_requests_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $request_id
            )
        );

        return is_object( $request )
            ? $request
            : null;
    }

    /**
     * دریافت پیام.
     */
    public static function get_message(
        int $message_id
    ): ?object {
        global $wpdb;

        $message_id = absint( $message_id );

        if ( $message_id <= 0 ) {
            return null;
        }

        $message = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::order_request_messages_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $message_id
            )
        );

        return is_object( $message )
            ? $message
            : null;
    }

    /**
     * پیام‌های قابل مشاهده یک درخواست.
     */
    public static function messages(
        int $request_id,
        bool $include_internal = false
    ): array {
        global $wpdb;

        $request_id = absint( $request_id );

        if ( $request_id <= 0 ) {
            return [];
        }

        $sql = 'SELECT *
                FROM ' . GFCB_DB::order_request_messages_table() . '
                WHERE request_id = %d';

        if ( ! $include_internal ) {
            $sql .= ' AND is_internal = 0';
        }

        $sql .= ' ORDER BY id ASC';

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $request_id
            )
        );
    }

    /**
     * آخرین درخواست یک رزرو.
     */
    public static function latest_for_reservation(
        int $reservation_id
    ): ?object {
        $reservation_id = absint(
            $reservation_id
        );

        if ( $reservation_id <= 0 ) {
            return null;
        }

        $requests = self::query(
            [
                'reservation_id' => $reservation_id,
                'limit'          => 1,
                'offset'         => 0,
            ]
        );

        $request = $requests[0] ?? null;

        return is_object( $request )
            ? $request
            : null;
    }

    /**
     * View سازگار برای بخش‌هایی که به type، note و admin_reply نیاز دارند.
     */
    public static function view_for_reservation(
        int $reservation_id
    ): array {
        $request = self::latest_for_reservation(
            $reservation_id
        );

        if ( ! $request ) {
            return [];
        }

        $messages = self::messages(
            (int) $request->id,
            false
        );

        $latest_customer_message = '';
        $latest_admin_message    = '';

        foreach ( $messages as $message ) {
            $author_type = sanitize_key(
                (string) $message->author_type
            );

            if ( $author_type === 'customer' ) {
                $latest_customer_message = (string) $message->message;
            } elseif ( $author_type === 'admin' ) {
                $latest_admin_message = (string) $message->message;
            }
        }

        $status = sanitize_key(
            (string) $request->status
        );

        $open_statuses = [
            self::STATUS_PENDING,
            self::STATUS_IN_REVIEW,
            self::STATUS_ANSWERED,
        ];

        return [
            'id'             => (int) $request->id,
            'request_number' => (string) $request->request_number,
            'reservation_id' => (int) $request->reservation_id,
            'user_id'        => (int) $request->user_id,
            'type'           => sanitize_key(
                (string) $request->request_type
            ),
            'request_type'   => sanitize_key(
                (string) $request->request_type
            ),
            'status'         => $status,
            'priority'       => sanitize_key(
                (string) $request->priority
            ),
            'note'           => $latest_customer_message,
            'message'        => $latest_customer_message,
            'admin_reply'    => $latest_admin_message,
            'created_at'     => (string) $request->created_at,
            'reviewed_at'    => (string) (
                $request->reviewed_at ?? ''
            ),
            'row_version'    => (int) $request->row_version,
            'is_open'        => in_array(
                $status,
                $open_statuses,
                true
            ),
        ];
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

        $request_type = sanitize_key(
            (string) (
                $args['request_type'] ?? ''
            )
        );

        if (
            $request_type !== ''
            && in_array(
                $request_type,
                self::allowed_types(),
                true
            )
        ) {
            $where[]  = 'request_type = %s';
            $params[] = $request_type;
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
                FROM ' . GFCB_DB::order_requests_table()
            . ' WHERE '
            . implode( ' AND ', $where )
            . ' ORDER BY last_message_at DESC, id DESC'
            . ' LIMIT %d OFFSET %d';

        $params[] = $limit;
        $params[] = $offset;

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    /**
     * تعداد درخواست‌ها.
     */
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

        $sql = 'SELECT COUNT(*)
                FROM ' . GFCB_DB::order_requests_table()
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

    /**
     * بررسی مالکیت درخواست.
     */
    public static function user_can_access(
        int $request_id,
        int $user_id
    ): bool {
        $request = self::get(
            $request_id
        );

        return (
            $request
            && (int) $request->user_id === absint( $user_id )
        );
    }

    private static function can_manage_requests(): bool {
        return current_user_can( 'manage_options' )
            || current_user_can( 'gfcb_manage_reservations' );
    }

    private static function sanitize_message(
        string $message
    ): string {
        $message = sanitize_textarea_field(
            wp_unslash( $message )
        );

        if ( mb_strlen( $message ) > 10000 ) {
            $message = mb_substr(
                $message,
                0,
                10000
            );
        }

        return trim( $message );
    }

    private static function generate_request_number(): string {
        for ( $attempt = 0; $attempt < 5; $attempt++ ) {
            try {
                $random = strtoupper(
                    bin2hex(
                        random_bytes( 5 )
                    )
                );
            } catch ( Throwable $exception ) {
                $random = strtoupper(
                    wp_generate_password(
                        10,
                        false,
                        false
                    )
                );
            }

            $number = 'RQ-' . $random;

            global $wpdb;

            $exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*)
                     FROM ' . GFCB_DB::order_requests_table() . '
                     WHERE request_number = %s',
                    $number
                )
            );

            if ( $exists === 0 ) {
                return $number;
            }
        }

        return 'RQ-'
            . gmdate( 'YmdHis' )
            . '-'
            . wp_rand( 1000, 9999 );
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

    private static function sanitize_idempotency_key(
        string $key
    ): string {
        $key = trim(
            sanitize_text_field( $key )
        );

        if ( $key === '' ) {
            return '';
        }

        return substr(
            $key,
            0,
            191
        );
    }

    private static function log_error(
        string $operation,
        int $reservation_id,
        Throwable $exception
    ): void {
        global $wpdb;

        if ( ! class_exists( 'GFCB_Logger' ) ) {
            return;
        }

        GFCB_Logger::error(
            'order_request',
            'عملیات درخواست سفارش ناموفق بود.',
            [
                'operation'      => $operation,
                'reservation_id' => $reservation_id,
                'error'          => $exception->getMessage(),
                'db_error'       => (string) $wpdb->last_error,
            ]
        );
    }
}