<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت اعتبارها و سهمیه‌های اختصاصی کاربران.
 */
class GFCB_User_Credits {

    public const TYPE_PERCENT_DISCOUNT = 'percent_discount';
    public const TYPE_FIXED_DISCOUNT   = 'fixed_discount';
    public const TYPE_FREE_AMOUNT      = 'free_amount';
    public const TYPE_FREE_DURATION    = 'free_duration';
    public const TYPE_FREE_BOOKING     = 'free_booking';
    public const TYPE_FREE_DAYS        = 'free_days';

    public const UNIT_MINUTE  = 'minute';
    public const UNIT_DAY     = 'day';
    public const UNIT_AMOUNT  = 'amount';
    public const UNIT_USE     = 'use';
    public const UNIT_PERCENT = 'percent';

    public const STATUS_ACTIVE   = 'active';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_EXPIRED  = 'expired';

    public const LINK_HELD               = 'held';
    public const LINK_COMMITTED          = 'committed';
    public const LINK_RELEASED           = 'released';
    public const LINK_PARTIAL_REFUND     = 'partial_refund';
    public const LINK_REFUNDED           = 'refunded';

    public const EVENT_GRANT    = 'grant';
    public const EVENT_HOLD     = 'hold';
    public const EVENT_COMMIT   = 'commit';
    public const EVENT_RELEASE             = 'release';
    public const EVENT_REFUND              = 'refund';
    public const EVENT_RESCHEDULE_INCREASE = 'reschedule_increase';
    public const EVENT_RESCHEDULE_RELEASE  = 'reschedule_release';
    public const EVENT_INCREASE            = 'increase';
    public const EVENT_DECREASE            = 'decrease';
    public const EVENT_DISABLE  = 'disable';
    public const EVENT_EXPIRE   = 'expire';

    public static function allowed_types(): array {
        return [
            self::TYPE_PERCENT_DISCOUNT,
            self::TYPE_FIXED_DISCOUNT,
            self::TYPE_FREE_AMOUNT,
            self::TYPE_FREE_DURATION,
            self::TYPE_FREE_BOOKING,
            self::TYPE_FREE_DAYS,
        ];
    }

    public static function type_labels(): array {
        return [
            self::TYPE_PERCENT_DISCOUNT => __( 'تخفیف درصدی', 'gfcb' ),
            self::TYPE_FIXED_DISCOUNT   => __( 'تخفیف مبلغ ثابت', 'gfcb' ),
            self::TYPE_FREE_AMOUNT      => __( 'اعتبار مبلغ رایگان', 'gfcb' ),
            self::TYPE_FREE_DURATION    => __( 'اعتبار ساعتی رایگان', 'gfcb' ),
            self::TYPE_FREE_BOOKING     => __( 'رزرو رایگان', 'gfcb' ),
            self::TYPE_FREE_DAYS        => __( 'اعتبار روزانه رایگان', 'gfcb' ),
        ];
    }

    /**
     * ساخت Grant توسط مدیر.
     *
     * @return object|WP_Error
     */
    public static function create_grant(
        int $user_id,
        int $calendar_id,
        string $credit_type,
        string $title,
        float $quantity,
        float $amount,
        int $max_uses,
        ?string $starts_at,
        ?string $expires_at,
        array $restrictions,
        int $admin_id,
        string $idempotency_key
    ) {
        global $wpdb;

        if (
            ! current_user_can( 'manage_options' )
            && ! current_user_can( 'gfcb_manage_reservations' )
        ) {
            return new WP_Error(
                'gfcb_credit_access_denied',
                __( 'دسترسی مدیریت اعتبارها را ندارید.', 'gfcb' )
            );
        }

        $user_id = absint( $user_id );
        $calendar_id = absint( $calendar_id );
        $credit_type = sanitize_key( $credit_type );
        $title = sanitize_text_field( $title );
        $quantity = self::number( $quantity );
        $amount = self::number( $amount );
        $max_uses = absint( $max_uses );
        $admin_id = absint( $admin_id );
        $idempotency_key = self::key(
            $idempotency_key
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_credit_invalid_user',
                __( 'کاربر معتبر نیست.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                $credit_type,
                self::allowed_types(),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_credit_invalid_type',
                __( 'نوع اعتبار معتبر نیست.', 'gfcb' )
            );
        }

        $unit_type = self::unit_for_type(
            $credit_type
        );

        if (
            in_array(
                $unit_type,
                [ self::UNIT_MINUTE, self::UNIT_DAY ],
                true
            )
        ) {
            $step = $unit_type === self::UNIT_DAY
                ? 1
                : 30;

            if (
                ! is_finite( $quantity )
                || $quantity <= 0
                || abs(
                    $quantity / $step
                    - round( $quantity / $step )
                ) > 0.000001
            ) {
                return new WP_Error(
                    'credit_duration_quantity',
                    'اعتبار ساعتی باید مضرب ۳۰ دقیقه و اعتبار روزانه باید تعداد روز صحیح و مثبت باشد.'
                );
            }
        }

        if (
            $unit_type === self::UNIT_AMOUNT
            && $amount <= 0
        ) {
            return new WP_Error(
                'gfcb_credit_amount_required',
                __( 'مبلغ اعتبار باید بیشتر از صفر باشد.', 'gfcb' )
            );
        }

        if (
            in_array(
                $unit_type,
                [
                    self::UNIT_USE,
                    self::UNIT_PERCENT,
                ],
                true
            )
            && $quantity <= 0
        ) {
            return new WP_Error(
                'gfcb_credit_value_required',
                __( 'مقدار اعتبار باید بیشتر از صفر باشد.', 'gfcb' )
            );
        }

        if ( $idempotency_key === '' ) {
            return new WP_Error(
                'gfcb_credit_idempotency_required',
                __( 'شناسه یکتای ایجاد اعتبار الزامی است.', 'gfcb' )
            );
        }

        $scope = self::validate_calendar_scope(
            $calendar_id,
            $credit_type,
            $restrictions
        );

        if ( is_wp_error( $scope ) ) {
            return $scope;
        }

        $restrictions = array_merge(
            $restrictions,
            $scope
        );

        $restrictions_json = wp_json_encode(
            self::sanitize_restrictions(
                $restrictions
            ),
            JSON_UNESCAPED_UNICODE
        );

        if ( ! is_string( $restrictions_json ) ) {
            return new WP_Error(
                'gfcb_credit_restrictions_invalid',
                __( 'محدودیت‌های اعتبار معتبر نیستند.', 'gfcb' )
            );
        }

        $credits_table = GFCB_DB::user_credits_table();
        $ledger_table  = GFCB_DB::user_credit_ledger_table();
        $now = current_time( 'mysql' );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $existing_ledger = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$ledger_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $existing_ledger ) {
                $existing_credit = self::get(
                    (int) $existing_ledger->credit_id
                );

                $wpdb->query( 'COMMIT' );

                return $existing_credit;
            }

            $inserted = $wpdb->insert(
                $credits_table,
                [
                    'user_id'         => $user_id,
                    'calendar_id'     => $calendar_id,
                    'title'           => $title,
                    'credit_type'     => $credit_type,
                    'unit_type'       => $unit_type,
                    'granted_quantity'=> $quantity,
                    'used_quantity'   => 0,
                    'held_quantity'   => 0,
                    'granted_amount'  => $amount,
                    'used_amount'     => 0,
                    'held_amount'     => 0,
                    'max_uses'        => $max_uses,
                    'used_count'      => 0,
                    'held_count'      => 0,
                    'starts_at'       => self::datetime_or_null( $starts_at ),
                    'expires_at'      => self::datetime_or_null( $expires_at ),
                    'status'          => self::STATUS_ACTIVE,
                    'restrictions'    => $restrictions_json,
                    'row_version'     => 1,
                    'created_by'      => $admin_id,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'credit_grant_insert_failed'
                );
            }

            $credit_id = (int) $wpdb->insert_id;

            self::insert_ledger(
                [
                    'credit_id'       => $credit_id,
                    'user_id'         => $user_id,
                    'reservation_id'  => 0,
                    'event_type'      => self::EVENT_GRANT,
                    'quantity'        => $quantity,
                    'amount'          => $amount,
                    'status'          => 'completed',
                    'idempotency_key' => $idempotency_key,
                    'metadata'        => [
                        'calendar_id' => $calendar_id,
                        'credit_type' => $credit_type,
                    ],
                    'created_by'      => $admin_id,
                    'created_at'      => $now,
                ]
            );

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'create_grant',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_credit_create_failed',
                __( 'ایجاد اعتبار انجام نشد.', 'gfcb' )
            );
        }

        return self::get(
            $credit_id
        );
    }

    /**
     * Hold اتمیک اعتبار برای رزرو.
     *
     * @return object|WP_Error
     */
    public static function hold(
        int $credit_id,
        int $user_id,
        int $reservation_id,
        int $calendar_id,
        float $quantity,
        float $discount_amount,
        string $idempotency_key
    ) {
        global $wpdb;

        $credit_id = absint( $credit_id );
        $user_id = absint( $user_id );
        $reservation_id = absint( $reservation_id );
        $calendar_id = absint( $calendar_id );
        $quantity = self::number( $quantity );
        $discount_amount = self::number(
            $discount_amount
        );
        $idempotency_key = self::key(
            $idempotency_key
        );

        if (
            $credit_id <= 0
            || $user_id <= 0
            || $reservation_id <= 0
            || $calendar_id <= 0
            || ! is_finite( $quantity )
            || $quantity <= 0
            || ! is_finite( $discount_amount )
            || $discount_amount < 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_credit_hold_invalid_input',
                __( 'اطلاعات رزرو اعتبار معتبر نیست.', 'gfcb' )
            );
        }

        $credits_table = GFCB_DB::user_credits_table();
        $links_table   = GFCB_DB::reservation_credits_table();
        $now = current_time( 'mysql' );

        $engine = GFCB_DB::assert_innodb_tables( [
            GFCB_DB::reservations_table(), GFCB_DB::user_credits_table(),
            GFCB_DB::reservation_credits_table(), GFCB_DB::user_credit_ledger_table(),
        ] );
        if ( is_wp_error( $engine ) ) {
            return $engine;
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'order_hold_begin_failed', 'شروع تراکنش Hold ناموفق بود.' );
        }

        try {
            $order = GFCB_Order::lock_reservation_for_hold( $reservation_id, $user_id, $calendar_id );
            if ( is_wp_error( $order ) ) {
                $wpdb->query( 'ROLLBACK' );
                return $order;
            }
            if (
                ! is_numeric( $order->credit_discount_total )
                || ! is_finite( (float) $order->credit_discount_total )
                || round( (float) $order->credit_discount_total, 2 ) !== $discount_amount
            ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error( 'credit_hold_order_amount', 'مبلغ اعتبار با سفارش قفل‌شده تطبیق ندارد.' );
            }
            $existing_link = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$links_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'credit_hold_existing_read_failed' );
            }
            if ( $existing_link ) {
                if (
                    (int) $existing_link->credit_id !== $credit_id
                    || (int) $existing_link->user_id !== $user_id
                    || (int) $existing_link->reservation_id !== $reservation_id
                    || (string) $existing_link->status !== self::LINK_HELD
                    || ! is_numeric( $existing_link->quantity )
                    || ! is_finite( (float) $existing_link->quantity )
                    || round( (float) $existing_link->quantity, 2 ) !== $quantity
                    || ! is_numeric( $existing_link->discount_amount )
                    || ! is_finite( (float) $existing_link->discount_amount )
                    || round( (float) $existing_link->discount_amount, 2 ) !== $discount_amount
                ) {
                    throw new RuntimeException( 'credit_hold_existing_context_invalid' );
                }
                if ( false === $wpdb->query( 'COMMIT' ) ) {
                    throw new RuntimeException( 'credit_hold_existing_commit_failed' );
                }
                return $existing_link;
            }

            $credit = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$credits_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $credit_id
                )
            );

            if ( ! $credit ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_credit_not_found',
                    __( 'اعتبار یافت نشد.', 'gfcb' )
                );
            }

            $validation = self::validate_locked_credit(
                $credit,
                $user_id,
                $calendar_id,
                $quantity
            );

            if ( is_wp_error( $validation ) ) {
                $wpdb->query( 'ROLLBACK' );
                return $validation;
            }

            $hold_quantity = $credit->unit_type === self::UNIT_AMOUNT
                ? 0
                : $quantity;

            $hold_amount = $credit->unit_type === self::UNIT_AMOUNT
                ? $quantity
                : $discount_amount;

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$credits_table}
                     SET held_quantity = held_quantity + %f,
                         held_amount = held_amount + %f,
                         held_count = held_count + 1,
                         row_version = row_version + 1,
                         updated_at = %s
                     WHERE id = %d
                       AND row_version = %d",
                    $hold_quantity,
                    $hold_amount,
                    $now,
                    $credit_id,
                    (int) $credit->row_version
                )
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'credit_hold_version_conflict'
                );
            }

            $hold_ledger_id = self::insert_ledger(
                [
                    'credit_id'       => $credit_id,
                    'user_id'         => $user_id,
                    'reservation_id'  => $reservation_id,
                    'event_type'      => self::EVENT_HOLD,
                    'quantity'        => $hold_quantity,
                    'amount'          => $hold_amount,
                    'status'          => 'held',
                    'idempotency_key' => 'credit-hold-ledger-'
                        . $idempotency_key,
                    'metadata'        => [
                        'discount_amount' => $discount_amount,
                    ],
                    'created_at'      => $now,
                ]
            );

            $inserted = $wpdb->insert(
                $links_table,
                [
                    'reservation_id' => $reservation_id,
                    'credit_id'      => $credit_id,
                    'user_id'        => $user_id,
                    'hold_ledger_id' => $hold_ledger_id,
                    'commit_ledger_id'=> 0,
                    'release_ledger_id'=> 0,
                    'quantity'       => $quantity,
                    'discount_amount'=> $discount_amount,
                    'status'         => self::LINK_HELD,
                    'idempotency_key'=> $idempotency_key,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'reservation_credit_link_failed'
                );
            }

            $link_id = (int) $wpdb->insert_id;

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException( 'credit_hold_commit_failed' );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'hold',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_credit_hold_failed',
                __( 'رزرو اعتبار انجام نشد.', 'gfcb' )
            );
        }

        return self::get_reservation_credit(
            $link_id
        );
    }

    /**
     * Commit اعتبار پس از تأیید سفارش.
     *
     * @return object|WP_Error
     */
    public static function commit(
        int $reservation_credit_id,
        string $idempotency_key,
        bool $manage_transaction = true
    ) {
        return self::finish_hold(
            $reservation_credit_id,
            true,
            $idempotency_key,
            $manage_transaction
        );
    }

    /**
     * Release اعتبار در شکست، انقضا یا رد سفارش.
     *
     * @return object|WP_Error
     */
    public static function release(
        int $reservation_credit_id,
        string $idempotency_key,
        bool $manage_transaction = true
    ) {
        return self::finish_hold(
            $reservation_credit_id,
            false,
            $idempotency_key,
            $manage_transaction
        );
    }

    public static function get(
        int $credit_id
    ): ?object {
        global $wpdb;

        if ( $credit_id <= 0 ) {
            return null;
        }

        $credit = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::user_credits_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $credit_id
            )
        );

        return is_object( $credit )
            ? $credit
            : null;
    }

    public static function get_reservation_credit(
        int $link_id
    ): ?object {
        global $wpdb;

        if ( $link_id <= 0 ) {
            return null;
        }

        $link = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::reservation_credits_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $link_id
            )
        );

        return is_object( $link )
            ? $link
            : null;
    }

    public static function for_user(
        int $user_id,
        bool $active_only = false
    ): array {
        global $wpdb;

        $sql = 'SELECT *
                FROM ' . GFCB_DB::user_credits_table() . '
                WHERE user_id = %d';

        $params = [
            absint( $user_id ),
        ];

        if ( $active_only ) {
            $sql .= ' AND status = %s';
            $params[] = self::STATUS_ACTIVE;
        }

        $sql .= ' ORDER BY id DESC';

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    public static function available(
        object $credit
    ): array {
        $quantity = max(
            0,
            (float) $credit->granted_quantity
                - (float) $credit->used_quantity
                - (float) $credit->held_quantity
        );

        $amount = max(
            0,
            (float) $credit->granted_amount
                - (float) $credit->used_amount
                - (float) $credit->held_amount
        );

        return [
            'quantity' => self::number( $quantity ),
            'amount'   => self::number( $amount ),
        ];
    }

    /**
     * منقضی کردن Grantهای پایان‌یافته که Hold فعال ندارند.
     */
    public static function expire_due(
        int $limit = 100
    ): int {
        global $wpdb;

        $limit = min(
            500,
            max(
                1,
                $limit
            )
        );

        $credits_table = GFCB_DB::user_credits_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id
                 FROM {$credits_table}
                 WHERE status = %s
                   AND expires_at IS NOT NULL
                   AND expires_at < %s
                   AND held_count = 0
                 ORDER BY id ASC
                 LIMIT %d",
                self::STATUS_ACTIVE,
                current_time( 'mysql' ),
                $limit
            )
        );

        $expired_count = 0;

        foreach ( (array) $rows as $row ) {
            $credit_id = (int) $row->id;

            $wpdb->query(
                'START TRANSACTION'
            );

            try {
                $credit = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT *
                         FROM {$credits_table}
                         WHERE id = %d
                         LIMIT 1
                         FOR UPDATE",
                        $credit_id
                    )
                );

                if (
                    ! $credit
                    || (string) $credit->status
                        !== self::STATUS_ACTIVE
                    || (int) $credit->held_count > 0
                    || empty( $credit->expires_at )
                    || strtotime(
                        (string) $credit->expires_at
                    ) >= current_time( 'timestamp' )
                ) {
                    $wpdb->query(
                        'COMMIT'
                    );

                    continue;
                }

                $now = current_time(
                    'mysql'
                );

                $updated = $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$credits_table}
                         SET status = %s,
                             row_version = row_version + 1,
                             updated_at = %s
                         WHERE id = %d
                           AND row_version = %d",
                        self::STATUS_EXPIRED,
                        $now,
                        $credit_id,
                        (int) $credit->row_version
                    )
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'credit_expire_version_conflict'
                    );
                }

                self::insert_ledger(
                    [
                        'credit_id'       => $credit_id,
                        'user_id'         => (int) $credit->user_id,
                        'reservation_id'  => 0,
                        'event_type'      => self::EVENT_EXPIRE,
                        'quantity'        => 0,
                        'amount'          => 0,
                        'status'          => 'completed',
                        'idempotency_key' => 'credit-expire-'
                            . $credit_id,
                        'metadata'        => [
                            'expires_at' => (string) $credit->expires_at,
                        ],
                        'created_at' => $now,
                    ]
                );

                $wpdb->query(
                    'COMMIT'
                );

                $expired_count++;
            } catch ( Throwable $exception ) {
                $wpdb->query(
                    'ROLLBACK'
                );

                self::log_error(
                    'expire_due',
                    0,
                    $exception
                );
            }
        }

        return $expired_count;
    }

    /**
     * Query اعتبارها.
     */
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

        if ( ! empty( $args['calendar_id'] ) ) {
            $where[]  = 'calendar_id = %d';
            $params[] = absint( $args['calendar_id'] );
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
                [
                    self::STATUS_ACTIVE,
                    self::STATUS_DISABLED,
                    self::STATUS_EXPIRED,
                ],
                true
            )
        ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        $credit_type = sanitize_key(
            (string) (
                $args['credit_type'] ?? ''
            )
        );

        if (
            $credit_type !== ''
            && in_array(
                $credit_type,
                self::allowed_types(),
                true
            )
        ) {
            $where[]  = 'credit_type = %s';
            $params[] = $credit_type;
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

        $params[] = $limit;
        $params[] = $offset;

        $sql = 'SELECT *
                FROM ' . GFCB_DB::user_credits_table()
            . ' WHERE '
            . implode( ' AND ', $where )
            . ' ORDER BY id DESC'
            . ' LIMIT %d OFFSET %d';

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    /**
     * تعداد اعتبارها.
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

        if ( ! empty( $args['calendar_id'] ) ) {
            $where[]  = 'calendar_id = %d';
            $params[] = absint( $args['calendar_id'] );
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
                [
                    self::STATUS_ACTIVE,
                    self::STATUS_DISABLED,
                    self::STATUS_EXPIRED,
                ],
                true
            )
        ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        $sql = 'SELECT COUNT(*)
                FROM ' . GFCB_DB::user_credits_table()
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
     * تاریخچه Ledger یک اعتبار.
     */
    public static function ledger(
        int $credit_id,
        int $limit = 100
    ): array {
        global $wpdb;

        $credit_id = absint( $credit_id );
        $limit = min(
            200,
            max(
                1,
                $limit
            )
        );

        if ( $credit_id <= 0 ) {
            return [];
        }

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::user_credit_ledger_table() . '
                 WHERE credit_id = %d
                 ORDER BY id DESC
                 LIMIT %d',
                $credit_id,
                $limit
            )
        );
    }

    /**
     * رزروهای متصل به یک اعتبار.
     */
    public static function reservation_links(
        int $credit_id,
        int $user_id = 0,
        int $limit = 100
    ): array {
        global $wpdb;

        $credit_id = absint( $credit_id );
        $user_id   = absint( $user_id );
        $limit     = min(
            200,
            max(
                1,
                $limit
            )
        );

        if ( $credit_id <= 0 ) {
            return [];
        }

        $where = [
            'credit_id = %d',
        ];

        $params = [
            $credit_id,
        ];

        if ( $user_id > 0 ) {
            $where[]  = 'user_id = %d';
            $params[] = $user_id;
        }

        $params[] = $limit;

        $sql = 'SELECT *
                FROM ' . GFCB_DB::reservation_credits_table()
            . ' WHERE '
            . implode( ' AND ', $where )
            . ' ORDER BY id DESC'
            . ' LIMIT %d';

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    /**
     * اعتبارهای متصل به یک رزرو.
     */
    public static function links_for_reservation(
        int $reservation_id,
        string $status = ''
    ): array {
        global $wpdb;

        $reservation_id = absint(
            $reservation_id
        );

        $status = sanitize_key(
            $status
        );

        if ( $reservation_id <= 0 ) {
            return [];
        }

        $sql = 'SELECT *
                FROM ' . GFCB_DB::reservation_credits_table() . '
                WHERE reservation_id = %d';

        $params = [
            $reservation_id,
        ];

        if (
            $status !== ''
            && in_array(
                $status,
                [
                    self::LINK_HELD,
                    self::LINK_COMMITTED,
                    self::LINK_RELEASED,
                    self::LINK_PARTIAL_REFUND,
                    self::LINK_REFUNDED,
                ],
                true
            )
        ) {
            $sql .= ' AND status = %s';
            $params[] = $status;
        }

        $sql .= ' ORDER BY id ASC';

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params
            )
        );
    }

    /**
     * Commit تمام اعتبارهای Held یک رزرو.
     *
     * @return true|WP_Error
     */
    public static function commit_for_reservation(
        int $reservation_id,
        string $reason = '',
        bool $manage_transaction = true
    ) {
        return self::finish_reservation_holds(
            $reservation_id,
            true,
            $reason,
            $manage_transaction
        );
    }

    /**
     * Release تمام اعتبارهای Held یک رزرو.
     *
     * @return true|WP_Error
     */
    public static function release_for_reservation(
        int $reservation_id,
        string $reason = '',
        bool $manage_transaction = true
    ) {
        return self::finish_reservation_holds(
            $reservation_id,
            false,
            $reason,
            $manage_transaction
        );
    }

    /**
     * تعیین تکلیف تمام Holdهای اعتبار یک سفارش.
     *
     * در حالت مستقل، تمام رکوردها در یک تراکنش تغییر می‌کنند.
     *
     * با manage_transaction=false، فراخواننده باید تراکنش فعال
     * داشته باشد و در صورت WP_Error کل عملیات را Rollback کند.
     *
     * این متد اعتبار مصرف‌شده را بازپرداخت نمی‌کند؛
     * فقط رکوردهای LINK_HELD را تعیین تکلیف می‌کند.
     *
     * @return true|WP_Error
     */
    private static function finish_reservation_holds(
        int $reservation_id,
        bool $commit,
        string $reason,
        bool $manage_transaction
    ) {
        global $wpdb;

        $reservation_id = absint( $reservation_id );

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'gfcb_credit_reservation_invalid',
                'شناسه سفارش برای تعیین تکلیف اعتبار معتبر نیست.'
            );
        }

        if (
            $manage_transaction
            && false === $wpdb->query( 'START TRANSACTION' )
        ) {
            return new WP_Error(
                'gfcb_credit_reservation_begin_failed',
                'شروع عملیات اعتبارهای سفارش ناموفق بود.'
            );
        }

        $failure = null;

        try {
            $links = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id
                     FROM ' . GFCB_DB::reservation_credits_table() . '
                     WHERE reservation_id = %d
                       AND status = %s
                     ORDER BY id ASC
                     FOR UPDATE',
                    $reservation_id,
                    self::LINK_HELD
                )
            );

            if (
                ! is_array( $links )
                || $wpdb->last_error !== ''
            ) {
                throw new RuntimeException(
                    'credit_reservation_links_read_failed'
                );
            }

            foreach ( $links as $link ) {
                $key = (
                    $commit
                        ? 'credit-commit-reservation-'
                        : 'credit-release-reservation-'
                )
                    . $reservation_id
                    . '-link-'
                    . (int) $link->id;

                $result = self::finish_hold(
                    (int) $link->id,
                    $commit,
                    $key,
                    false
                );

                if ( is_wp_error( $result ) ) {
                    $failure = $result;

                    self::log_lifecycle_error(
                        $commit
                            ? 'commit_for_reservation'
                            : 'release_for_reservation',
                        $reservation_id,
                        (int) $link->id,
                        $result,
                        $reason
                    );

                    throw new RuntimeException(
                        'credit_reservation_finish_failed'
                    );
                }
            }

            if (
                $manage_transaction
                && false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'credit_reservation_commit_failed'
                );
            }

            return true;
        } catch ( Throwable $exception ) {
            if ( $manage_transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }

            self::log_error(
                'finish_reservation_holds',
                0,
                $exception
            );

            return $failure ?? new WP_Error(
                'gfcb_credit_reservation_finish_failed',
                'تعیین تکلیف اعتبارهای سفارش ناموفق بود.'
            );
        }
    }

    /**
     * بازگرداندن اعتبار Commit‌شده براساس درصد سیاست لغو.
     *
     * @return true|WP_Error
     */
    public static function refund_for_reservation(
        int $reservation_id,
        float $refund_percent,
        string $reason = '',
        bool $manage_transaction = true
    ) {
        global $wpdb;

        if (
            $reservation_id <= 0
            || ! is_finite( $refund_percent )
            || $refund_percent < 0
            || $refund_percent > 100
        ) {
            return new WP_Error(
                'gfcb_credit_refund_invalid',
                'شناسه سفارش یا درصد بازگشت اعتبار معتبر نیست.'
            );
        }

        $refund_percent = round( $refund_percent, 2 );

        if ( $refund_percent == 0.0 ) {
            return true;
        }

        if (
            $manage_transaction
            && false === $wpdb->query( 'START TRANSACTION' )
        ) {
            return new WP_Error(
                'gfcb_credit_refund_begin_failed',
                'شروع عملیات بازگشت اعتبار ناموفق بود.'
            );
        }

        try {
            $links_table = GFCB_DB::reservation_credits_table();
            $credits_table = GFCB_DB::user_credits_table();
            $ledger_table = GFCB_DB::user_credit_ledger_table();

            $links = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$links_table}
                     WHERE reservation_id = %d
                       AND status IN (%s, %s, %s)
                     ORDER BY id ASC
                     FOR UPDATE",
                    $reservation_id,
                    self::LINK_COMMITTED,
                    self::LINK_PARTIAL_REFUND,
                    self::LINK_REFUNDED
                )
            );

            if (
                ! is_array( $links )
                || $wpdb->last_error !== ''
            ) {
                throw new RuntimeException(
                    'credit_refund_links_read_failed'
                );
            }

            foreach ( $links as $link ) {
                $credit = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT *
                         FROM {$credits_table}
                         WHERE id = %d
                         FOR UPDATE",
                        (int) $link->credit_id
                    )
                );

                if (
                    ! $credit
                    || (int) $credit->user_id !== (int) $link->user_id
                ) {
                    throw new RuntimeException(
                        'credit_refund_owner_mismatch'
                    );
                }

                foreach (
                    [
                        'quantity',
                        'discount_amount',
                        'refunded_quantity',
                        'refunded_amount',
                        'refund_percent',
                    ]
                    as $field
                ) {
                    $value = (float) $link->$field;

                    if (
                        ! is_finite( $value )
                        || $value < 0
                    ) {
                        throw new RuntimeException(
                            'credit_refund_value_invalid'
                        );
                    }
                }

                $unit = (string) $credit->unit_type;

                $base_quantity = $unit === self::UNIT_AMOUNT
                    ? 0.0
                    : self::number( $link->quantity );

                $base_amount = $unit === self::UNIT_AMOUNT
                    ? self::number( $link->quantity )
                    : self::number( $link->discount_amount );

                $factor = $unit === self::UNIT_USE
                    ? ( $refund_percent == 100.0 ? 1.0 : 0.0 )
                    : $refund_percent / 100;

                $target_quantity = self::number(
                    $base_quantity * $factor
                );

                $target_amount = self::number(
                    $base_amount * $factor
                );

                $previous_quantity = self::number(
                    $link->refunded_quantity
                );

                $previous_amount = self::number(
                    $link->refunded_amount
                );

                if (
                    $previous_quantity > $base_quantity
                    || $previous_amount > $base_amount
                    || (float) $link->refund_percent > 100
                ) {
                    throw new RuntimeException(
                        'credit_refund_totals_inconsistent'
                    );
                }

                /*
                 * درخواست درصد کمتر، بازپرداخت قبلی را معکوس نمی‌کند.
                 */
                if (
                    $refund_percent
                    < (float) $link->refund_percent
                ) {
                    continue;
                }

                $quantity_delta = self::number(
                    $target_quantity - $previous_quantity
                );

                $amount_delta = self::number(
                    $target_amount - $previous_amount
                );

                $full = $refund_percent == 100.0;

                $count_delta = (
                    $full
                    && (string) $link->status !== self::LINK_REFUNDED
                ) ? 1 : 0;

                $key = 'credit-refund-reservation-'
                    . $reservation_id
                    . '-link-'
                    . (int) $link->id
                    . '-percent-'
                    . str_replace(
                        '.',
                        '-',
                        (string) $refund_percent
                    );

                $existing = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT *
                         FROM {$ledger_table}
                         WHERE idempotency_key = %s
                         FOR UPDATE",
                        $key
                    )
                );

                if ( $wpdb->last_error !== '' ) {
                    throw new RuntimeException(
                        'credit_refund_key_read_failed'
                    );
                }

                if ( $existing ) {
                    if (
                        (int) $existing->credit_id !== (int) $link->credit_id
                        || (int) $existing->user_id !== (int) $link->user_id
                        || (int) $existing->reservation_id !== $reservation_id
                        || (string) $existing->event_type !== self::EVENT_REFUND
                        || (string) $existing->status !== 'completed'
                        || $quantity_delta > 0
                        || $amount_delta > 0
                        || $count_delta > 0
                    ) {
                        throw new RuntimeException(
                            'credit_refund_idempotency_conflict'
                        );
                    }

                    continue;
                }

                if (
                    $quantity_delta == 0.0
                    && $amount_delta == 0.0
                    && $count_delta === 0
                ) {
                    continue;
                }

                if (
                    (float) $credit->used_quantity < $quantity_delta
                    || (float) $credit->used_amount < $amount_delta
                    || (int) $credit->used_count < $count_delta
                ) {
                    throw new RuntimeException(
                        'credit_refund_used_balance_inconsistent'
                    );
                }

                $now = current_time( 'mysql' );

                $updated = $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$credits_table}
                         SET used_quantity = used_quantity - %f,
                             used_amount = used_amount - %f,
                             used_count = used_count - %d,
                             row_version = row_version + 1,
                             updated_at = %s
                         WHERE id = %d
                           AND row_version = %d",
                        $quantity_delta,
                        $amount_delta,
                        $count_delta,
                        $now,
                        (int) $credit->id,
                        (int) $credit->row_version
                    )
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'credit_refund_grant_update_failed'
                    );
                }

                $ledger_id = self::insert_ledger(
                    [
                        'credit_id' => (int) $credit->id,
                        'user_id' => (int) $link->user_id,
                        'reservation_id' => $reservation_id,
                        'event_type' => self::EVENT_REFUND,
                        'quantity' => $quantity_delta,
                        'amount' => $amount_delta,
                        'status' => 'completed',
                        'idempotency_key' => $key,
                        'metadata' => [
                            'reservation_credit_id' => (int) $link->id,
                            'refund_percent' => $refund_percent,
                            'reason' => sanitize_textarea_field(
                                $reason
                            ),
                        ],
                        'created_at' => $now,
                    ]
                );

                $updated = $wpdb->update(
                    $links_table,
                    [
                        'refund_ledger_id' => $ledger_id,
                        'refunded_quantity' => $target_quantity,
                        'refunded_amount' => $target_amount,
                        'refund_percent' => $refund_percent,
                        'status' => $full
                            ? self::LINK_REFUNDED
                            : self::LINK_PARTIAL_REFUND,
                        'updated_at' => $now,
                    ],
                    [
                        'id' => (int) $link->id,
                        'status' => (string) $link->status,
                    ]
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'credit_refund_link_update_failed'
                    );
                }
            }

            if (
                $manage_transaction
                && false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'credit_refund_commit_failed'
                );
            }

            return true;
        } catch ( Throwable $exception ) {
            if ( $manage_transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }

            self::log_error(
                'refund_for_reservation',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_credit_refund_failed',
                'بازگشت اعتبار سفارش انجام نشد.'
            );
        }
    }

    /**
     * تغییر مقدار اعتبار Commit‌شده داخل Transaction فعال Reschedule.
     *
     * این متد Transaction جدید باز نمی‌کند.
     *
     * @return true|WP_Error
     */
    public static function apply_reschedule_in_transaction(
        array $data
    ) {
        global $wpdb;

        $link_id = absint(
            $data['link_id'] ?? 0
        );

        $reservation_id = absint(
            $data['reservation_id'] ?? 0
        );

        $new_quantity = self::number(
            $data['new_quantity'] ?? 0
        );

        $new_discount_amount = self::number(
            $data['new_discount_amount'] ?? 0
        );

        $idempotency_key = self::key(
            $data['idempotency_key'] ?? ''
        );

        if (
            $link_id <= 0
            || $reservation_id <= 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_credit_reschedule_invalid',
                __( 'اطلاعات تغییر اعتبار رزرو معتبر نیست.', 'gfcb' )
            );
        }

        $links_table   = GFCB_DB::reservation_credits_table();
        $credits_table = GFCB_DB::user_credits_table();
        $ledger_table  = GFCB_DB::user_credit_ledger_table();

        $existing_ledger = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$ledger_table}
                 WHERE idempotency_key = %s
                 LIMIT 1
                 FOR UPDATE",
                $idempotency_key
            )
        );

        if ( $existing_ledger ) {
            return true;
        }

        $link = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$links_table}
                 WHERE id = %d
                   AND reservation_id = %d
                 LIMIT 1
                 FOR UPDATE",
                $link_id,
                $reservation_id
            )
        );

        if ( ! $link ) {
            return new WP_Error(
                'gfcb_credit_reschedule_link_not_found',
                __( 'ارتباط اعتبار با رزرو یافت نشد.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                (string) $link->status,
                [
                    self::LINK_COMMITTED,
                    self::LINK_PARTIAL_REFUND,
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_credit_reschedule_link_status',
                __( 'اعتبار رزرو در وضعیت قابل تغییر نیست.', 'gfcb' )
            );
        }

        $credit = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$credits_table}
                 WHERE id = %d
                 LIMIT 1
                 FOR UPDATE",
                (int) $link->credit_id
            )
        );

        if ( ! $credit ) {
            return new WP_Error(
                'gfcb_credit_reschedule_grant_not_found',
                __( 'Grant اعتبار یافت نشد.', 'gfcb' )
            );
        }

        $unit_type = (string) $credit->unit_type;

        $old_quantity = self::number(
            (float) $link->quantity
                - (float) $link->refunded_quantity
        );

        if ( $unit_type === self::UNIT_AMOUNT ) {
            $old_amount = $old_quantity;
            $new_amount = $new_quantity;
            $quantity_delta = 0.0;
        } else {
            $old_amount = max(
                0,
                (float) $link->discount_amount
                    - (float) $link->refunded_amount
            );

            $new_amount = $new_discount_amount;

            $quantity_delta = round(
                $new_quantity - $old_quantity,
                2
            );
        }

        $amount_delta = round(
            $new_amount - $old_amount,
            2
        );

        if (
            abs( $quantity_delta ) < 0.005
            && abs( $amount_delta ) < 0.005
            && abs(
                (float) $link->discount_amount
                    - $new_discount_amount
            ) < 0.005
        ) {
            return true;
        }

        $resource_delta = $unit_type === self::UNIT_AMOUNT
            ? $amount_delta
            : $quantity_delta;

        if ( $resource_delta > 0 ) {
            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if (
                ! $reservation
                || ! self::calendar_allowed(
                    $credit,
                    (int) $reservation->calendar_id
                )
            ) {
                return new WP_Error(
                    'credit_reschedule_scope',
                    'افزایش مصرف اعتبار در این تقویم مجاز نیست.'
                );
            }

            $clock = current_datetime()->format(
                'Y-m-d H:i:s'
            );

            if (
                $credit->status !== self::STATUS_ACTIVE
                || (
                    ! empty( $credit->starts_at )
                    && $credit->starts_at > $clock
                )
                || (
                    ! empty( $credit->expires_at )
                    && $credit->expires_at < $clock
                )
            ) {
                return new WP_Error(
                    'credit_reschedule_expired',
                    'افزایش مصرف اعتبار غیرفعال یا منقضی مجاز نیست.'
                );
            }

            $available = self::available(
                $credit
            );

            $remaining = $unit_type === self::UNIT_AMOUNT
                ? (float) $available['amount']
                : (float) $available['quantity'];

            if (
                $resource_delta
                    > $remaining + 0.000001
            ) {
                return new WP_Error(
                    'credit_reschedule_insufficient',
                    'مانده اعتبار برای تغییر رزرو کافی نیست.'
                );
            }
        }

        $event_type = (
            $resource_delta > 0
            || (
                abs( $resource_delta ) < 0.005
                && $amount_delta > 0
            )
        )
            ? self::EVENT_RESCHEDULE_INCREASE
            : self::EVENT_RESCHEDULE_RELEASE;

        $new_used_quantity = round(
            (float) $credit->used_quantity
                + $quantity_delta,
            2
        );

        $new_used_amount = round(
            (float) $credit->used_amount
                + $amount_delta,
            2
        );

        if (
            $new_used_quantity < 0
            || $new_used_amount < 0
        ) {
            return new WP_Error(
                'gfcb_credit_reschedule_used_inconsistent',
                'مقدار مصرف‌شده اعتبار ناسازگار است.'
            );
        }

        $now = current_time( 'mysql' );

        $credit_updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$credits_table}
                 SET used_quantity = %f,
                     used_amount = %f,
                     row_version = row_version + 1,
                     updated_at = %s
                 WHERE id = %d
                   AND row_version = %d",
                $new_used_quantity,
                $new_used_amount,
                $now,
                (int) $credit->id,
                (int) $credit->row_version
            )
        );

        if ( $credit_updated !== 1 ) {
            return new WP_Error(
                'gfcb_credit_reschedule_version_conflict',
                __( 'اعتبار هم‌زمان تغییر کرده است.', 'gfcb' )
            );
        }

        $ledger_id = self::insert_ledger(
            [
                'credit_id'       => (int) $credit->id,
                'user_id'         => (int) $link->user_id,
                'reservation_id'  => $reservation_id,
                'event_type'      => $event_type,
                'quantity'        => abs( $quantity_delta ),
                'amount'          => abs( $amount_delta ),
                'status'          => 'completed',
                'idempotency_key' => $idempotency_key,
                'metadata'        => [
                    'reservation_credit_id' => $link_id,
                    'old_quantity' => $old_quantity,
                    'new_quantity' => $new_quantity,
                    'old_discount_amount' => (float) $link->discount_amount,
                    'new_discount_amount' => $new_discount_amount,
                ],
                'created_by' => absint(
                    $data['created_by'] ?? 0
                ),
                'created_at' => $now,
            ]
        );

        $link_updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$links_table}
                 SET quantity = %f,
                     discount_amount = %f,
                     refunded_quantity = 0,
                     refunded_amount = 0,
                     refund_percent = 0,
                     refund_ledger_id = 0,
                     status = %s,
                     updated_at = %s
                 WHERE id = %d",
                $new_quantity,
                $new_discount_amount,
                self::LINK_COMMITTED,
                $now,
                $link_id
            )
        );

        if ( $link_updated !== 1 ) {
            return new WP_Error(
                'gfcb_credit_reschedule_link_update_failed',
                __( 'به‌روزرسانی اعتبار رزرو انجام نشد.', 'gfcb' )
            );
        }

        return true;
    }

    /**
     * ثبت خطای چرخه عمر اعتبار.
     */
    private static function log_lifecycle_error(
        string $operation,
        int $reservation_id,
        int $link_id,
        WP_Error $error,
        string $reason
    ): void {
        if ( ! class_exists( 'GFCB_Logger' ) ) {
            return;
        }

        GFCB_Logger::error(
            'credit',
            'تعیین تکلیف اعتبار رزرو ناموفق بود.',
            [
                'operation'      => $operation,
                'reservation_id' => $reservation_id,
                'link_id'        => $link_id,
                'error_code'     => $error->get_error_code(),
                'error_message'  => $error->get_error_message(),
                'reason'         => sanitize_text_field(
                    $reason
                ),
            ]
        );
    }

    /**
     * افزایش یا کاهش سقف Grant توسط مدیر.
     *
     * @return object|WP_Error
     */
    public static function admin_adjust(
        int $credit_id,
        string $direction,
        float $value,
        string $reason,
        int $admin_id,
        int $expected_version,
        string $idempotency_key
    ) {
        global $wpdb;

        if (
            ! current_user_can( 'manage_options' )
            && ! current_user_can( 'gfcb_manage_reservations' )
        ) {
            return new WP_Error(
                'gfcb_credit_adjust_access_denied',
                __( 'دسترسی اصلاح اعتبارها را ندارید.', 'gfcb' )
            );
        }

        $credit_id = absint( $credit_id );
        $direction = sanitize_key( $direction );
        $value = self::number( $value );
        $reason = sanitize_textarea_field(
            $reason
        );
        $admin_id = absint( $admin_id );
        $expected_version = absint(
            $expected_version
        );
        $idempotency_key = self::key(
            $idempotency_key
        );

        if (
            $credit_id <= 0
            || $value <= 0
            || $reason === ''
            || $idempotency_key === ''
            || ! in_array(
                $direction,
                [
                    'increase',
                    'decrease',
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_credit_adjust_invalid_input',
                __( 'اطلاعات اصلاح اعتبار معتبر نیست.', 'gfcb' )
            );
        }

        $credits_table = GFCB_DB::user_credits_table();
        $ledger_table  = GFCB_DB::user_credit_ledger_table();
        $now = current_time( 'mysql' );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$ledger_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $existing ) {
                $credit = self::get(
                    (int) $existing->credit_id
                );

                $wpdb->query( 'COMMIT' );

                return $credit;
            }

            $credit = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$credits_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $credit_id
                )
            );

            if ( ! $credit ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_credit_adjust_not_found',
                    __( 'اعتبار یافت نشد.', 'gfcb' )
                );
            }

            if (
                $expected_version > 0
                && (int) $credit->row_version
                    !== $expected_version
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_credit_adjust_version_conflict',
                    __( 'اعتبار توسط مدیر دیگری تغییر کرده است.', 'gfcb' )
                );
            }

            $is_amount = (
                (string) $credit->unit_type
                === self::UNIT_AMOUNT
            );

            if (
                in_array(
                    (string) $credit->unit_type,
                    [ self::UNIT_MINUTE, self::UNIT_DAY ],
                    true
                )
            ) {
                $step = $credit->unit_type === self::UNIT_DAY
                    ? 1
                    : 30;

                if (
                    abs(
                        $value / $step
                            - round( $value / $step )
                    ) > 0.000001
                ) {
                    $wpdb->query(
                        'ROLLBACK'
                    );

                    return new WP_Error(
                        'credit_adjust_step',
                        'اصلاح اعتبار ساعتی باید مضرب ۳۰ دقیقه و روزانه باید تعداد روز صحیح باشد.'
                    );
                }
            }

            if ( $is_amount ) {
                $granted = (float) $credit->granted_amount;
                $protected = (float) $credit->used_amount
                    + (float) $credit->held_amount;
            } else {
                $granted = (float) $credit->granted_quantity;
                $protected = (float) $credit->used_quantity
                    + (float) $credit->held_quantity;
            }

            $new_granted = round(
                $direction === 'increase'
                    ? $granted + $value
                    : $granted - $value,
                2
            );

            if (
                ! is_finite( $new_granted )
                || $new_granted < 0
            ) {
                $wpdb->query(
                    'ROLLBACK'
                );

                return new WP_Error(
                    'gfcb_credit_adjust_invalid_balance',
                    'نتیجه اصلاح معتبر نیست؛ کاهش نباید بیشتر از سقف اعتبار باشد.'
                );
            }

            if ( $new_granted < $protected ) {
                $wpdb->query(
                    'ROLLBACK'
                );

                return new WP_Error(
                    'gfcb_credit_adjust_below_protected',
                    'نتیجه اصلاح نباید کمتر از مجموع مصرف‌شده و رزروشده باشد.'
                );
            }

            $field = $is_amount
                ? 'granted_amount'
                : 'granted_quantity';

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$credits_table}
                     SET {$field} = %f,
                         row_version = row_version + 1,
                         updated_at = %s
                     WHERE id = %d
                       AND row_version = %d",
                    $new_granted,
                    $now,
                    $credit_id,
                    (int) $credit->row_version
                )
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'credit_adjust_version_conflict'
                );
            }

            self::insert_ledger(
                [
                    'credit_id'       => $credit_id,
                    'user_id'         => (int) $credit->user_id,
                    'reservation_id'  => 0,
                    'event_type'      => $direction === 'increase'
                        ? self::EVENT_INCREASE
                        : self::EVENT_DECREASE,
                    'quantity'        => $is_amount ? 0 : $value,
                    'amount'          => $is_amount ? $value : 0,
                    'status'          => 'completed',
                    'idempotency_key' => $idempotency_key,
                    'metadata'        => [
                        'reason'     => $reason,
                        'old_value'  => $granted,
                        'new_value'  => $new_granted,
                    ],
                    'created_by'      => $admin_id,
                    'created_at'      => $now,
                ]
            );

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'admin_adjust',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_credit_adjust_failed',
                __( 'اصلاح اعتبار انجام نشد.', 'gfcb' )
            );
        }

        return self::get(
            $credit_id
        );
    }

    /**
     * فعال یا غیرفعال کردن Grant.
     *
     * @return object|WP_Error
     */
    public static function set_status(
        int $credit_id,
        string $status,
        string $reason,
        int $admin_id,
        int $expected_version,
        string $idempotency_key
    ) {
        global $wpdb;

        if (
            ! current_user_can( 'manage_options' )
            && ! current_user_can( 'gfcb_manage_reservations' )
        ) {
            return new WP_Error(
                'gfcb_credit_status_access_denied',
                __( 'دسترسی تغییر وضعیت اعتبار را ندارید.', 'gfcb' )
            );
        }

        $credit_id = absint( $credit_id );
        $status = sanitize_key( $status );
        $reason = sanitize_textarea_field(
            $reason
        );
        $admin_id = absint( $admin_id );
        $expected_version = absint(
            $expected_version
        );
        $idempotency_key = self::key(
            $idempotency_key
        );

        if (
            ! in_array(
                $status,
                [
                    self::STATUS_ACTIVE,
                    self::STATUS_DISABLED,
                ],
                true
            )
            || $reason === ''
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_credit_status_invalid_input',
                __( 'اطلاعات تغییر وضعیت اعتبار معتبر نیست.', 'gfcb' )
            );
        }

        $credits_table = GFCB_DB::user_credits_table();
        $ledger_table  = GFCB_DB::user_credit_ledger_table();
        $now = current_time( 'mysql' );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$ledger_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $existing ) {
                $credit = self::get(
                    (int) $existing->credit_id
                );

                $wpdb->query( 'COMMIT' );

                return $credit;
            }

            $credit = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$credits_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $credit_id
                )
            );

            if ( ! $credit ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_credit_status_not_found',
                    __( 'اعتبار یافت نشد.', 'gfcb' )
                );
            }

            if (
                $expected_version > 0
                && (int) $credit->row_version
                    !== $expected_version
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_credit_status_version_conflict',
                    __( 'اعتبار توسط مدیر دیگری تغییر کرده است.', 'gfcb' )
                );
            }

            if (
                $status === self::STATUS_ACTIVE
                && ! empty( $credit->expires_at )
                && strtotime(
                    (string) $credit->expires_at
                ) < current_time( 'timestamp' )
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_credit_cannot_activate_expired',
                    __( 'اعتبار منقضی‌شده قابل فعال‌سازی نیست.', 'gfcb' )
                );
            }

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$credits_table}
                     SET status = %s,
                         row_version = row_version + 1,
                         updated_at = %s
                     WHERE id = %d
                       AND row_version = %d",
                    $status,
                    $now,
                    $credit_id,
                    (int) $credit->row_version
                )
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'credit_status_version_conflict'
                );
            }

            self::insert_ledger(
                [
                    'credit_id'       => $credit_id,
                    'user_id'         => (int) $credit->user_id,
                    'reservation_id'  => 0,
                    'event_type'      => $status === self::STATUS_ACTIVE
                        ? self::EVENT_INCREASE
                        : self::EVENT_DISABLE,
                    'quantity'        => 0,
                    'amount'          => 0,
                    'status'          => 'completed',
                    'idempotency_key' => $idempotency_key,
                    'metadata'        => [
                        'reason'     => $reason,
                        'old_status' => (string) $credit->status,
                        'new_status' => $status,
                    ],
                    'created_by'      => $admin_id,
                    'created_at'      => $now,
                ]
            );

            $wpdb->query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'set_status',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_credit_status_failed',
                __( 'تغییر وضعیت اعتبار انجام نشد.', 'gfcb' )
            );
        }

        return self::get(
            $credit_id
        );
    }

    /**
     * Commit یا Release یک Hold.
     *
     * @return object|WP_Error
     */
    private static function finish_hold(
        int $link_id,
        bool $commit,
        string $idempotency_key,
        bool $manage_transaction = true
    ) {
        global $wpdb;

        $link_id = absint( $link_id );
        $idempotency_key = self::key(
            $idempotency_key
        );

        if (
            $link_id <= 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_credit_finish_invalid',
                'اطلاعات تعیین تکلیف اعتبار معتبر نیست.'
            );
        }

        if (
            $manage_transaction
            && false === $wpdb->query( 'START TRANSACTION' )
        ) {
            return new WP_Error(
                'gfcb_credit_finish_begin_failed',
                'شروع عملیات تعیین تکلیف اعتبار ناموفق بود.'
            );
        }

        try {
            $links_table = GFCB_DB::reservation_credits_table();
            $credits_table = GFCB_DB::user_credits_table();
            $ledger_table = GFCB_DB::user_credit_ledger_table();

            $link = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$links_table}
                     WHERE id = %d
                     FOR UPDATE",
                    $link_id
                )
            );

            if ( ! $link ) {
                throw new RuntimeException(
                    'credit_link_missing'
                );
            }

            $credit = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$credits_table}
                     WHERE id = %d
                     FOR UPDATE",
                    (int) $link->credit_id
                )
            );

            if (
                ! $credit
                || (int) $credit->user_id !== (int) $link->user_id
            ) {
                throw new RuntimeException(
                    'credit_link_owner_mismatch'
                );
            }

            foreach (
                [
                    'quantity',
                    'discount_amount',
                ]
                as $field
            ) {
                $value = (float) $link->$field;

                if (
                    ! is_finite( $value )
                    || $value < 0
                ) {
                    throw new RuntimeException(
                        'credit_link_amount_invalid'
                    );
                }
            }

            $quantity = $credit->unit_type === self::UNIT_AMOUNT
                ? 0.0
                : self::number( $link->quantity );

            $amount = $credit->unit_type === self::UNIT_AMOUNT
                ? self::number( $link->quantity )
                : self::number( $link->discount_amount );

            $event = $commit
                ? self::EVENT_COMMIT
                : self::EVENT_RELEASE;

            $target = $commit
                ? self::LINK_COMMITTED
                : self::LINK_RELEASED;

            $ledger_field = $commit
                ? 'commit_ledger_id'
                : 'release_ledger_id';

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$ledger_table}
                     WHERE idempotency_key = %s
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException(
                    'credit_finish_key_read_failed'
                );
            }

            if ( $existing ) {
                if (
                    (int) $existing->credit_id !== (int) $link->credit_id
                    || (int) $existing->user_id !== (int) $link->user_id
                    || (int) $existing->reservation_id !== (int) $link->reservation_id
                    || (string) $existing->event_type !== $event
                    || (string) $existing->status !== 'completed'
                    || self::number( $existing->quantity ) !== self::number( $quantity )
                    || self::number( $existing->amount ) !== $amount
                    || (string) $link->status !== $target
                    || (int) $link->$ledger_field !== (int) $existing->id
                ) {
                    throw new RuntimeException(
                        'credit_finish_idempotency_conflict'
                    );
                }
            } else {
                if (
                    (string) $link->status !== self::LINK_HELD
                    || (int) $credit->held_count < 1
                    || (float) $credit->held_quantity < $quantity
                    || (float) $credit->held_amount < $amount
                ) {
                    throw new RuntimeException(
                        'credit_hold_state_invalid'
                    );
                }

                $now = current_time( 'mysql' );

                $updated = $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$credits_table}
                         SET held_quantity = held_quantity - %f,
                             held_amount = held_amount - %f,
                             held_count = held_count - 1,
                             used_quantity = used_quantity + %f,
                             used_amount = used_amount + %f,
                             used_count = used_count + %d,
                             row_version = row_version + 1,
                             updated_at = %s
                         WHERE id = %d
                           AND row_version = %d
                           AND held_count >= 1",
                        $quantity,
                        $amount,
                        $commit ? $quantity : 0,
                        $commit ? $amount : 0,
                        $commit ? 1 : 0,
                        $now,
                        (int) $credit->id,
                        (int) $credit->row_version
                    )
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'credit_finish_update_failed'
                    );
                }

                $ledger_id = self::insert_ledger(
                    [
                        'credit_id'       => (int) $credit->id,
                        'user_id'         => (int) $link->user_id,
                        'reservation_id'  => (int) $link->reservation_id,
                        'event_type'      => $event,
                        'quantity'        => $quantity,
                        'amount'          => $amount,
                        'status'          => 'completed',
                        'idempotency_key' => $idempotency_key,
                        'metadata'        => [
                            'reservation_credit_id' => $link_id,
                        ],
                        'created_at'      => $now,
                    ]
                );

                $updated = $wpdb->update(
                    $links_table,
                    [
                        'status'      => $target,
                        $ledger_field => $ledger_id,
                        'updated_at'  => $now,
                    ],
                    [
                        'id'     => $link_id,
                        'status' => self::LINK_HELD,
                    ]
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'credit_finish_link_update_failed'
                    );
                }

                $link = self::get_reservation_credit(
                    $link_id
                );

                if ( ! $link ) {
                    throw new RuntimeException(
                        'credit_finish_link_read_failed'
                    );
                }
            }

            if (
                $manage_transaction
                && false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'credit_finish_commit_failed'
                );
            }

            return $link;
        } catch ( Throwable $exception ) {
            if ( $manage_transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }

            self::log_error(
                'finish_hold',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_credit_finish_failed',
                'تعیین تکلیف اعتبار انجام نشد.'
            );
        }
    }

    /**
     * اعتبارسنجی Grant قفل‌شده.
     *
     * @return true|WP_Error
     */
    private static function validate_locked_credit(
        object $credit,
        int $user_id,
        int $calendar_id,
        float $quantity
    ) {
        if (
            (int) $credit->user_id !== $user_id
        ) {
            return new WP_Error(
                'gfcb_credit_user_mismatch',
                __( 'این اعتبار متعلق به کاربر دیگری است.', 'gfcb' )
            );
        }

        if (
            (string) $credit->status
            !== self::STATUS_ACTIVE
        ) {
            return new WP_Error(
                'gfcb_credit_not_active',
                __( 'این اعتبار فعال نیست.', 'gfcb' )
            );
        }

        if (
            ! self::calendar_allowed(
                $credit,
                $calendar_id
            )
        ) {
            return new WP_Error(
                'gfcb_credit_calendar_mismatch',
                __( 'این اعتبار برای تقویم انتخاب‌شده قابل استفاده نیست.', 'gfcb' )
            );
        }

        $now = current_time( 'timestamp' );

        if (
            ! empty( $credit->starts_at )
            && strtotime( (string) $credit->starts_at )
                > $now
        ) {
            return new WP_Error(
                'gfcb_credit_not_started',
                __( 'زمان استفاده از این اعتبار هنوز آغاز نشده است.', 'gfcb' )
            );
        }

        if (
            ! empty( $credit->expires_at )
            && strtotime( (string) $credit->expires_at )
                < $now
        ) {
            return new WP_Error(
                'gfcb_credit_expired',
                __( 'این اعتبار منقضی شده است.', 'gfcb' )
            );
        }

        if (
            (int) $credit->max_uses > 0
            && (
                (int) $credit->used_count
                + (int) $credit->held_count
            ) >= (int) $credit->max_uses
        ) {
            return new WP_Error(
                'gfcb_credit_max_uses_reached',
                __( 'تعداد استفاده مجاز این اعتبار به پایان رسیده یا در رزرو دیگری Hold شده است.', 'gfcb' )
            );
        }

        $available = self::available(
            $credit
        );

        $remaining = $credit->unit_type
            === self::UNIT_AMOUNT
                ? $available['amount']
                : $available['quantity'];

        if ( $remaining < $quantity ) {
            return new WP_Error(
                'gfcb_credit_insufficient',
                __( 'مانده اعتبار برای این رزرو کافی نیست.', 'gfcb' )
            );
        }

        return true;
    }

    private static function unit_for_type(
        string $type
    ): string {
        $map = [
            self::TYPE_PERCENT_DISCOUNT => self::UNIT_PERCENT,
            self::TYPE_FIXED_DISCOUNT   => self::UNIT_AMOUNT,
            self::TYPE_FREE_AMOUNT      => self::UNIT_AMOUNT,
            self::TYPE_FREE_DURATION    => self::UNIT_MINUTE,
            self::TYPE_FREE_BOOKING     => self::UNIT_USE,
            self::TYPE_FREE_DAYS        => self::UNIT_DAY,
        ];

        return $map[ $type ]
            ?? self::UNIT_USE;
    }

    public static function format_quantity(
        float $value,
        string $unit
    ): string {
        $value = round(
            max( 0, $value ),
            2
        );

        $aliases = [
            'دقیقه' => self::UNIT_MINUTE,
            'روز' => self::UNIT_DAY,
            'تومان' => self::UNIT_AMOUNT,
            'بار' => self::UNIT_USE,
            'درصد' => self::UNIT_PERCENT,
        ];

        $unit = $aliases[ $unit ] ?? $unit;

        $decimals = abs(
            $value - round( $value )
        ) > 0.000001
            ? 2
            : 0;

        if (
            $unit === self::UNIT_MINUTE
            && $decimals === 0
        ) {
            $minutes = (int) $value;
            $hours = intdiv( $minutes, 60 );
            $rest = $minutes % 60;

            if ( $hours && $rest ) {
                return number_format_i18n( $hours )
                    . ' ساعت و '
                    . number_format_i18n( $rest )
                    . ' دقیقه';
            }

            return $hours
                ? number_format_i18n( $hours ) . ' ساعت'
                : number_format_i18n( $rest ) . ' دقیقه';
        }

        $labels = [
            self::UNIT_MINUTE => 'دقیقه',
            self::UNIT_DAY => 'روز',
            self::UNIT_AMOUNT => 'تومان',
            self::UNIT_USE => 'بار',
            self::UNIT_PERCENT => 'درصد',
        ];

        return number_format_i18n(
            $value,
            $decimals
        ) . ' ' . (
            $labels[ $unit ] ?? $unit
        );
    }

    private static function insert_ledger(
        array $data
    ): int {
        global $wpdb;

        $metadata = wp_json_encode(
            $data['metadata'] ?? [],
            JSON_UNESCAPED_UNICODE
        );

        $inserted = $wpdb->insert(
            GFCB_DB::user_credit_ledger_table(),
            [
                'credit_id'       => absint( $data['credit_id'] ?? 0 ),
                'user_id'         => absint( $data['user_id'] ?? 0 ),
                'reservation_id'  => absint( $data['reservation_id'] ?? 0 ),
                'event_type'      => sanitize_key( $data['event_type'] ?? '' ),
                'quantity'        => self::number( $data['quantity'] ?? 0 ),
                'amount'          => self::number( $data['amount'] ?? 0 ),
                'status'          => sanitize_key( $data['status'] ?? 'completed' ),
                'idempotency_key' => self::key( $data['idempotency_key'] ?? '' ),
                'metadata'        => is_string( $metadata ) ? $metadata : null,
                'created_by'      => absint( $data['created_by'] ?? 0 ),
                'created_at'      => (string) $data['created_at'],
            ]
        );

        if ( $inserted !== 1 ) {
            throw new RuntimeException(
                'credit_ledger_insert_failed'
            );
        }


        return (int) $wpdb->insert_id;
    }

    private static function sanitize_restrictions(
        array $restrictions
    ): array {
        $scope = self::read_calendar_scope(
            (object) [
                'restrictions' => $restrictions,
            ]
        );

        return [
            'calendar_scope' => $scope['calendar_scope']
                ?? 'invalid',
            'allowed_calendar_ids' => $scope['allowed_calendar_ids']
                ?? [],
            'allowed_weekdays' => array_values(
                array_map(
                    'absint',
                    (array) (
                        $restrictions['allowed_weekdays'] ?? []
                    )
                )
            ),
            'allowed_start_time' => sanitize_text_field(
                $restrictions['allowed_start_time'] ?? ''
            ),
            'allowed_end_time' => sanitize_text_field(
                $restrictions['allowed_end_time'] ?? ''
            ),
            'minimum_order_amount' => self::number(
                $restrictions['minimum_order_amount'] ?? 0
            ),
            'include_addons' => ! empty(
                $restrictions['include_addons']
            )
                ? 1
                : 0,
        ];
    }

    private static function read_calendar_scope(
        object $credit
    ): ?array {
        $raw = $credit->restrictions ?? '';

        if ( is_array( $raw ) ) {
            $data = $raw;
        } elseif ( is_string( $raw ) ) {
            $data = trim( $raw ) === ''
                ? []
                : json_decode( $raw, true );
        } else {
            return null;
        }

        if (
            ! is_array( $data )
            || (
                ! empty( $data )
                && array_is_list( $data )
            )
        ) {
            return null;
        }

        $scope = array_key_exists(
            'calendar_scope',
            $data
        )
            ? $data['calendar_scope']
            : 'all';

        if (
            ! in_array(
                $scope,
                [ 'all', 'selected' ],
                true
            )
        ) {
            return null;
        }

        if ( $scope === 'all' ) {
            return [
                'calendar_scope' => 'all',
                'allowed_calendar_ids' => [],
            ];
        }

        $raw_ids = $data['allowed_calendar_ids']
            ?? [];

        if (
            ! is_array( $raw_ids )
            || empty( $raw_ids )
        ) {
            return null;
        }

        $ids = [];

        foreach ( $raw_ids as $value ) {
            if (
                (
                    ! is_int( $value )
                    && ! is_string( $value )
                )
                || ! ctype_digit( (string) $value )
                || (int) $value <= 0
            ) {
                return null;
            }

            $ids[ (int) $value ] = (int) $value;
        }

        $ids = array_values( $ids );

        sort(
            $ids,
            SORT_NUMERIC
        );

        return [
            'calendar_scope' => 'selected',
            'allowed_calendar_ids' => $ids,
        ];
    }

    public static function validate_calendar_scope(
        int $calendar_id,
        string $credit_type,
        array $restrictions
    ) {
        $scope = self::read_calendar_scope(
            (object) [
                'restrictions' => $restrictions,
            ]
        );

        if ( $scope === null ) {
            return new WP_Error(
                'credit_scope_invalid',
                'دامنه اعتبار معتبر نیست؛ برای حالت منتخب حداقل یک تقویم انتخاب کنید.'
            );
        }

        $targets = $scope['calendar_scope'] === 'selected'
            ? $scope['allowed_calendar_ids']
            : (
                $calendar_id > 0
                    ? [ $calendar_id ]
                    : []
            );

        $required = $credit_type === self::TYPE_FREE_DURATION
            ? 'hourly'
            : (
                $credit_type === self::TYPE_FREE_DAYS
                    ? 'daily'
                    : ''
            );

        foreach ( $targets as $id ) {
            $calendar = GFCB_DB::get_calendar(
                $id
            );

            if (
                ! $calendar
                || (
                    $required !== ''
                    && $calendar->type !== $required
                )
                || (
                    $calendar_id > 0
                    && $id !== $calendar_id
                )
            ) {
                return new WP_Error(
                    'credit_scope_calendar',
                    'یکی از تقویم‌های انتخاب‌شده نامعتبر است یا با نوع اعتبار سازگار نیست.'
                );
            }
        }

        return $scope;
    }

    public static function calendar_allowed(
        object $credit,
        int $calendar_id
    ): bool {
        if ( $calendar_id <= 0 ) {
            return false;
        }

        $scope = self::read_calendar_scope(
            $credit
        );

        if ( $scope === null ) {
            return false;
        }

        $legacy = (int) (
            $credit->calendar_id ?? 0
        );

        if (
            $legacy > 0
            && $legacy !== $calendar_id
        ) {
            return false;
        }

        if (
            $scope['calendar_scope'] === 'selected'
            && ! in_array(
                $calendar_id,
                $scope['allowed_calendar_ids'],
                true
            )
        ) {
            return false;
        }

        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        if ( ! $calendar ) {
            return false;
        }

        $type = (string) (
            $credit->credit_type ?? ''
        );

        if (
            $type === self::TYPE_FREE_DURATION
            && $calendar->type !== 'hourly'
        ) {
            return false;
        }

        if (
            $type === self::TYPE_FREE_DAYS
            && $calendar->type !== 'daily'
        ) {
            return false;
        }

        return true;
    }

    public static function calendar_scope_label(
        object $credit
    ): string {
        $scope = self::read_calendar_scope(
            $credit
        );

        if ( $scope === null ) {
            return 'دامنه اعتبار نامعتبر است';
        }

        $legacy = (int) (
            $credit->calendar_id ?? 0
        );

        if (
            $legacy > 0
            && $scope['calendar_scope'] === 'selected'
            && ! in_array(
                $legacy,
                $scope['allowed_calendar_ids'],
                true
            )
        ) {
            return 'دامنه اعتبار نامعتبر است';
        }

        $ids = $legacy > 0
            ? [ $legacy ]
            : $scope['allowed_calendar_ids'];

        if ( empty( $ids ) ) {
            $type = (string) (
                $credit->credit_type ?? ''
            );

            if ( $type === self::TYPE_FREE_DURATION ) {
                return 'تمام تقویم‌های ساعتی';
            }

            if ( $type === self::TYPE_FREE_DAYS ) {
                return 'تمام تقویم‌های روزانه';
            }

            return 'همه تقویم‌ها';
        }

        $names = [];

        foreach ( $ids as $id ) {
            $calendar = GFCB_DB::get_calendar(
                $id
            );

            $names[] = $calendar
                ? (
                    $calendar->name
                    ?: 'تقویم #' . $id
                )
                : 'تقویم حذف‌شده #' . $id;
        }

        return implode(
            '، ',
            $names
        );
    }

    private static function datetime_or_null(
        ?string $value
    ): ?string {
        $value = trim(
            (string) $value
        );

        if ( $value === '' ) {
            return null;
        }

        $timestamp = strtotime(
            $value
        );

        if ( $timestamp === false ) {
            return null;
        }

        return wp_date(
            'Y-m-d H:i:s',
            $timestamp
        );
    }

    private static function key(
        string $value
    ): string {
        $value = trim(
            sanitize_text_field( $value )
        );

        return $value === ''
            ? ''
            : substr( $value, 0, 191 );
    }

    private static function number(
        $value
    ): float {
        return round(
            max(
                0,
                (float) $value
            ),
            2
        );
    }

    private static function log_error(
        string $operation,
        int $user_id,
        Throwable $exception
    ): void {
        global $wpdb;

        if ( ! class_exists( 'GFCB_Logger' ) ) {
            return;
        }

        GFCB_Logger::error(
            'credit',
            'عملیات اعتبار اختصاصی ناموفق بود.',
            [
                'operation' => $operation,
                'user_id'   => $user_id,
                'error'     => $exception->getMessage(),
                'db_error'  => (string) $wpdb->last_error,
            ]
        );
    }
}