<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Service مرکزی کیف پول و دفتر مالی.
 */
class GFCB_Wallet {

    public const CURRENCY_IRT = 'IRT';

    public const FUND_WITHDRAWABLE     = 'withdrawable';
    public const FUND_NON_WITHDRAWABLE = 'nonwithdrawable';
    public const FUND_MIXED            = 'mixed';

    public const TYPE_CHARGE          = 'charge';
    public const TYPE_ORDER_HOLD      = 'order_hold';
    public const TYPE_ORDER_PAYMENT   = 'order_payment';
    public const TYPE_ORDER_RELEASE   = 'order_release';
    public const TYPE_ORDER_REFUND    = 'order_refund';
    public const TYPE_ADMIN_CREDIT    = 'admin_credit';
    public const TYPE_ADMIN_DEBIT     = 'admin_debit';
    public const TYPE_BONUS           = 'bonus';
    public const TYPE_WITHDRAWAL_HOLD = 'withdrawal_hold';
    public const TYPE_WITHDRAWAL_PAID = 'withdrawal_paid';
    public const TYPE_WITHDRAWAL_BACK = 'withdrawal_release';
    public const TYPE_RESCHEDULE_PAYMENT = 'reschedule_payment';
    public const TYPE_RESCHEDULE_REFUND  = 'reschedule_refund';

    public const STATUS_HELD      = 'held';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_RELEASED  = 'released';
    public const STATUS_FAILED    = 'failed';

    public const WITHDRAWAL_PENDING    = 'pending';
    public const WITHDRAWAL_APPROVED   = 'approved';
    public const WITHDRAWAL_PROCESSING = 'processing';
    public const WITHDRAWAL_PAID       = 'paid';
    public const WITHDRAWAL_REJECTED   = 'rejected';
    public const WITHDRAWAL_CANCELLED  = 'cancelled';

    public static function withdrawal_statuses(): array {
        return [
            self::WITHDRAWAL_PENDING,
            self::WITHDRAWAL_APPROVED,
            self::WITHDRAWAL_PROCESSING,
            self::WITHDRAWAL_PAID,
            self::WITHDRAWAL_REJECTED,
            self::WITHDRAWAL_CANCELLED,
        ];
    }

    public static function withdrawal_targets(
        string $status
    ): array {
        $targets = [
            self::WITHDRAWAL_PAID,
            self::WITHDRAWAL_REJECTED,
        ];

        return in_array(
            sanitize_key( $status ),
            [
                self::WITHDRAWAL_PENDING,
                self::WITHDRAWAL_APPROVED,
                self::WITHDRAWAL_PROCESSING,
            ],
            true
        )
            ? $targets
            : [];
    }

    public static function withdrawal_amounts_valid(
        object $withdrawal
    ): bool {
        foreach (
            [ 'amount', 'fee_amount', 'net_amount' ]
            as $key
        ) {
            if (
                ! is_numeric( $withdrawal->$key ?? null )
                || ! is_finite( (float) $withdrawal->$key )
                || (float) $withdrawal->$key < 0
            ) {
                return false;
            }
        }

        return (float) $withdrawal->amount > 0
            && (float) $withdrawal->net_amount > 0
            && abs(
                (float) $withdrawal->amount
                - (float) $withdrawal->fee_amount
                - (float) $withdrawal->net_amount
            ) <= 0.00001;
    }

    public static function withdrawal_status_labels(): array {
        return [
            self::WITHDRAWAL_PENDING => __(
                'در انتظار بررسی',
                'gfcb'
            ),
            self::WITHDRAWAL_APPROVED => __(
                'تأیید اولیه',
                'gfcb'
            ),
            self::WITHDRAWAL_PROCESSING => __(
                'در حال پرداخت',
                'gfcb'
            ),
            self::WITHDRAWAL_PAID => __(
                'پرداخت‌شده',
                'gfcb'
            ),
            self::WITHDRAWAL_REJECTED => __(
                'ردشده',
                'gfcb'
            ),
            self::WITHDRAWAL_CANCELLED => __(
                'لغوشده',
                'gfcb'
            ),
        ];
    }

    /**
     * دریافت یا ایجاد حساب کیف پول.
     */
    public static function get_account(
        int $user_id,
        string $currency = self::CURRENCY_IRT,
        bool $create = true
    ): ?object {
        global $wpdb;

        $user_id = absint( $user_id );
        $currency = self::normalize_currency(
            $currency
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return null;
        }

        $table = GFCB_DB::wallet_accounts_table();

        $account = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE user_id = %d
                   AND currency = %s
                 LIMIT 1",
                $user_id,
                $currency
            )
        );

        if (
            $account
            || ! $create
        ) {
            return is_object( $account )
                ? $account
                : null;
        }

        $now = current_time( 'mysql' );

        $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$table}
                (
                    user_id,
                    currency,
                    available_withdrawable,
                    available_nonwithdrawable,
                    held_withdrawable,
                    held_nonwithdrawable,
                    row_version,
                    created_at,
                    updated_at
                )
                VALUES
                (
                    %d,
                    %s,
                    0,
                    0,
                    0,
                    0,
                    1,
                    %s,
                    %s
                )",
                $user_id,
                $currency,
                $now,
                $now
            )
        );

        $account = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE user_id = %d
                   AND currency = %s
                 LIMIT 1",
                $user_id,
                $currency
            )
        );

        return is_object( $account )
            ? $account
            : null;
    }

    /**
     * خلاصه موجودی.
     */
    public static function balance(
        int $user_id,
        string $currency = self::CURRENCY_IRT
    ): array {
        $account = self::get_account(
            $user_id,
            $currency,
            true
        );

        if ( ! $account ) {
            return [
                'available'        => 0.0,
                'withdrawable'     => 0.0,
                'nonwithdrawable'  => 0.0,
                'held'             => 0.0,
                'held_withdrawable'=> 0.0,
                'held_nonwithdrawable' => 0.0,
            ];
        }

        $withdrawable = (float) $account->available_withdrawable;
        $nonwithdrawable = (float) $account->available_nonwithdrawable;
        $held_withdrawable = (float) $account->held_withdrawable;
        $held_nonwithdrawable = (float) $account->held_nonwithdrawable;

        return [
            'available' => self::money(
                $withdrawable + $nonwithdrawable
            ),
            'withdrawable' => self::money(
                $withdrawable
            ),
            'nonwithdrawable' => self::money(
                $nonwithdrawable
            ),
            'held' => self::money(
                $held_withdrawable
                    + $held_nonwithdrawable
            ),
            'held_withdrawable' => self::money(
                $held_withdrawable
            ),
            'held_nonwithdrawable' => self::money(
                $held_nonwithdrawable
            ),
        ];
    }

    /**
     * افزایش موجودی کیف پول.
     *
     * @return object|WP_Error
     */
    public static function credit(
        int $user_id,
        float $amount,
        string $fund_type,
        string $transaction_type,
        array $args = []
    ) {
        global $wpdb;

        $user_id = absint( $user_id );
        $amount  = self::money( $amount );
        $fund_type = sanitize_key(
            $fund_type
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_wallet_invalid_user',
                __( 'حساب کاربری معتبر نیست.', 'gfcb' )
            );
        }

        if (
            ! is_finite( $amount )
            || $amount <= 0
        ) {
            return new WP_Error(
                'gfcb_wallet_invalid_amount',
                __( 'مبلغ کیف پول باید بیشتر از صفر باشد.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                $fund_type,
                [
                    self::FUND_WITHDRAWABLE,
                    self::FUND_NON_WITHDRAWABLE,
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_invalid_fund_type',
                __( 'نوع موجودی کیف پول معتبر نیست.', 'gfcb' )
            );
        }

        $idempotency_key = self::idempotency_key(
            $args['idempotency_key'] ?? ''
        );

        if ( $idempotency_key === '' ) {
            return new WP_Error(
                'gfcb_wallet_idempotency_required',
                __( 'شناسه یکتای تراکنش کیف پول الزامی است.', 'gfcb' )
            );
        }

        $currency = self::normalize_currency(
            $args['currency'] ?? self::CURRENCY_IRT
        );

        $accounts_table = GFCB_DB::wallet_accounts_table();
        $transactions_table = GFCB_DB::wallet_transactions_table();
        $now = current_time( 'mysql' );

        $started = self::begin_wallet_transaction(
            [
                'wallet_accounts' => GFCB_DB::wallet_accounts_table(),
                'wallet_transactions' => GFCB_DB::wallet_transactions_table(),
            ]
        );

        if ( is_wp_error( $started ) ) {
            return $started;
        }

        try {
            $existing = self::locked_transaction_by_key(
                $idempotency_key
            );

            if ( $existing ) {
                $existing_account = self::locked_account_by_id(
                    (int) $existing->wallet_id
                );

                $matches = (
                    $existing_account
                    && (int) $existing_account->user_id === $user_id
                    && (string) $existing_account->currency === $currency
                    && (int) $existing->user_id === $user_id
                    && self::money( $existing->amount ) === $amount
                    && (string) $existing->direction === 'credit'
                    && (string) $existing->status === self::STATUS_COMPLETED
                    && (string) $existing->fund_type === $fund_type
                    && (string) $existing->transaction_type === sanitize_key(
                        $transaction_type
                    )
                    && (string) (
                        $existing->description ?? ''
                    ) === sanitize_textarea_field(
                        $args['description'] ?? ''
                    )
                    && (string) (
                        $existing->reference ?? ''
                    ) === sanitize_text_field(
                        $args['reference'] ?? ''
                    )
                    && (int) (
                        $existing->created_by ?? 0
                    ) === absint(
                        $args['created_by'] ?? 0
                    )
                );

                foreach (
                    [
                        'reservation_id',
                        'refund_id',
                        'withdrawal_id',
                        'related_transaction_id',
                    ]
                    as $field
                ) {
                    if (
                        (int) (
                            $existing->$field ?? 0
                        ) !== absint(
                            $args[ $field ] ?? 0
                        )
                    ) {
                        $matches = false;
                    }
                }

                if ( ! $matches ) {
                    $wpdb->query(
                        'ROLLBACK'
                    );

                    return new WP_Error(
                        'gfcb_wallet_credit_replay_conflict',
                        'شناسه تراکنش قبلاً با محتوای دیگری استفاده شده است؛ گردش حساب را بررسی کنید.'
                    );
                }

                self::commit_wallet_transaction();

                return $existing;
            }

            $account = self::locked_account(
                $user_id,
                $currency
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'wallet_account_not_available'
                );
            }

            if ( $currency === self::CURRENCY_IRT ) {
                self::assert_withdrawal_account(
                    $account,
                    $user_id
                );
            }

            $before = self::account_snapshot(
                $account
            );

            $after = $before;

            if (
                $fund_type
                === self::FUND_WITHDRAWABLE
            ) {
                $after['available_withdrawable'] = self::money(
                    $after['available_withdrawable']
                        + $amount
                );

                $withdrawable_amount = $amount;
                $nonwithdrawable_amount = 0.0;
            } else {
                $after['available_nonwithdrawable'] = self::money(
                    $after['available_nonwithdrawable']
                        + $amount
                );

                $withdrawable_amount = 0.0;
                $nonwithdrawable_amount = $amount;
            }

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            $transaction_id = self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => $user_id,
                    'reservation_id'  => absint( $args['reservation_id'] ?? 0 ),
                    'refund_id'       => absint( $args['refund_id'] ?? 0 ),
                    'withdrawal_id'   => absint( $args['withdrawal_id'] ?? 0 ),
                    'related_transaction_id' => absint(
                        $args['related_transaction_id'] ?? 0
                    ),
                    'transaction_type'=> sanitize_key( $transaction_type ),
                    'direction'       => 'credit',
                    'fund_type'       => $fund_type,
                    'amount'          => $amount,
                    'withdrawable_amount' => $withdrawable_amount,
                    'nonwithdrawable_amount' => $nonwithdrawable_amount,
                    'status'          => self::STATUS_COMPLETED,
                    'before'          => $before,
                    'after'           => $after,
                    'reference'       => sanitize_text_field(
                        $args['reference'] ?? ''
                    ),
                    'description'     => sanitize_textarea_field(
                        $args['description'] ?? ''
                    ),
                    'idempotency_key' => $idempotency_key,
                    'created_by'      => absint(
                        $args['created_by'] ?? 0
                    ),
                    'created_at'      => $now,
                ]
            );

            self::commit_wallet_transaction();
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'credit',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_credit_failed',
                __( 'نتیجه اصلاح موجودی قطعی نشد؛ قبل از تکرار، گردش کیف پول را بررسی کنید.', 'gfcb' )
            );
        }

        return self::get_transaction(
            $transaction_id
        );
    }

    /**
     * اصلاح موجودی آزاد توسط مدیر.
     *
     * موجودی Hold از این مسیر قابل ویرایش نیست.
     *
     * @return object|WP_Error
     */
    public static function admin_adjust(
        int $user_id,
        float $amount,
        string $direction,
        string $fund_type,
        string $reason,
        int $admin_id,
        string $idempotency_key
    ) {
        global $wpdb;

        if (
            ! current_user_can( 'manage_options' )
            && ! current_user_can( 'gfcb_manage_refunds' )
        ) {
            return new WP_Error(
                'gfcb_wallet_adjust_access_denied',
                __( 'دسترسی اصلاح کیف پول را ندارید.', 'gfcb' )
            );
        }

        $user_id = absint( $user_id );
        $admin_id = absint( $admin_id );
        $amount = self::money( $amount );
        $direction = sanitize_key( $direction );
        $fund_type = sanitize_key( $fund_type );
        $reason = sanitize_textarea_field(
            $reason
        );
        $idempotency_key = self::idempotency_key(
            $idempotency_key
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_wallet_adjust_invalid_user',
                __( 'کاربر معتبر نیست.', 'gfcb' )
            );
        }

        if (
            ! is_finite( $amount )
            || $amount <= 0
        ) {
            return new WP_Error(
                'gfcb_wallet_adjust_invalid_amount',
                __( 'مبلغ اصلاح باید بیشتر از صفر باشد.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                $direction,
                [
                    'credit',
                    'debit',
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_adjust_invalid_direction',
                __( 'نوع اصلاح موجودی معتبر نیست.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                $fund_type,
                [
                    self::FUND_WITHDRAWABLE,
                    self::FUND_NON_WITHDRAWABLE,
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_adjust_invalid_fund',
                __( 'نوع موجودی معتبر نیست.', 'gfcb' )
            );
        }

        if ( trim( $reason ) === '' ) {
            return new WP_Error(
                'gfcb_wallet_adjust_reason_required',
                __( 'ثبت دلیل اصلاح موجودی الزامی است.', 'gfcb' )
            );
        }

        if ( $idempotency_key === '' ) {
            return new WP_Error(
                'gfcb_wallet_adjust_idempotency_required',
                __( 'شناسه یکتای اصلاح موجودی الزامی است.', 'gfcb' )
            );
        }

        if ( $direction === 'credit' ) {
            return self::credit(
                $user_id,
                $amount,
                $fund_type,
                self::TYPE_ADMIN_CREDIT,
                [
                    'idempotency_key' => $idempotency_key,
                    'description'     => $reason,
                    'created_by'      => $admin_id,
                ]
            );
        }

        $now = current_time( 'mysql' );

        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'gfcb_wallet_adjust_begin_failed', 'شروع تراکنش اصلاح کیف پول ناموفق بود.' );
        }

        try {
            $existing = self::locked_transaction_by_key(
                $idempotency_key
            );

            if ( $existing ) {
                $existing_account = self::locked_account_by_id(
                    (int) $existing->wallet_id
                );

                if (
                    ! $existing_account
                    || (int) $existing_account->user_id !== $user_id
                    || (string) $existing_account->currency !== self::CURRENCY_IRT
                    || (int) $existing->user_id !== $user_id
                    || self::money( $existing->amount ) !== $amount
                    || (string) $existing->direction !== 'debit'
                    || (string) $existing->status !== self::STATUS_COMPLETED
                    || (string) $existing->fund_type !== $fund_type
                    || (string) $existing->transaction_type !== self::TYPE_ADMIN_DEBIT
                    || (string) (
                        $existing->description ?? ''
                    ) !== $reason
                    || (int) (
                        $existing->created_by ?? 0
                    ) !== $admin_id
                ) {
                    $wpdb->query(
                        'ROLLBACK'
                    );

                    return new WP_Error(
                        'gfcb_wallet_debit_replay_conflict',
                        'شناسه تراکنش قبلاً با محتوای دیگری استفاده شده است؛ گردش حساب را بررسی کنید.'
                    );
                }

                self::commit_wallet_transaction();

                return $existing;
            }

            $account = self::locked_account(
                $user_id,
                self::CURRENCY_IRT
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'admin_adjust_wallet_missing'
                );
            }

            self::assert_withdrawal_account(
                $account,
                $user_id
            );

            $before = self::account_snapshot(
                $account
            );

            $after = $before;

            if (
                $fund_type
                === self::FUND_WITHDRAWABLE
            ) {
                if (
                    $before['available_withdrawable']
                    < $amount
                ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_wallet_adjust_insufficient_withdrawable',
                        __( 'موجودی قابل برداشت برای این کاهش کافی نیست.', 'gfcb' )
                    );
                }

                $after['available_withdrawable'] = self::money(
                    $after['available_withdrawable']
                        - $amount
                );

                $withdrawable_amount = $amount;
                $nonwithdrawable_amount = 0.0;
            } else {
                if (
                    $before['available_nonwithdrawable']
                    < $amount
                ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_wallet_adjust_insufficient_nonwithdrawable',
                        __( 'اعتبار غیرقابل برداشت برای این کاهش کافی نیست.', 'gfcb' )
                    );
                }

                $after['available_nonwithdrawable'] = self::money(
                    $after['available_nonwithdrawable']
                        - $amount
                );

                $withdrawable_amount = 0.0;
                $nonwithdrawable_amount = $amount;
            }

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            $transaction_id = self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => $user_id,
                    'transaction_type'=> self::TYPE_ADMIN_DEBIT,
                    'direction'       => 'debit',
                    'fund_type'       => $fund_type,
                    'amount'          => $amount,
                    'withdrawable_amount' => $withdrawable_amount,
                    'nonwithdrawable_amount' => $nonwithdrawable_amount,
                    'status'          => self::STATUS_COMPLETED,
                    'before'          => $before,
                    'after'           => $after,
                    'description'     => $reason,
                    'idempotency_key' => $idempotency_key,
                    'created_by'      => $admin_id,
                    'created_at'      => $now,
                ]
            );

            self::commit_wallet_transaction();
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'admin_adjust',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_adjust_failed',
                __( 'نتیجه اصلاح موجودی قطعی نشد؛ قبل از تکرار، گردش کیف پول را بررسی کنید.', 'gfcb' )
            );
        }

        return self::get_transaction(
            $transaction_id
        );
    }

    /**
     * Hold مبلغ سفارش.
     *
     * موجودی غیرقابل برداشت ابتدا مصرف می‌شود.
     *
     * @return object|WP_Error
     */
    public static function hold_for_order(
        int $user_id,
        float $amount,
        int $reservation_id,
        string $idempotency_key
    ) {
        global $wpdb;

        $user_id = absint( $user_id );
        $amount  = self::money( $amount );
        $reservation_id = absint(
            $reservation_id
        );
        $idempotency_key = self::idempotency_key(
            $idempotency_key
        );

        if (
            $user_id <= 0
            || ! is_finite( $amount )
            || $amount <= 0
            || $reservation_id <= 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_wallet_hold_invalid_input',
                __( 'اطلاعات Hold کیف پول معتبر نیست.', 'gfcb' )
            );
        }

        $now = current_time( 'mysql' );

        $engine = GFCB_DB::assert_innodb_tables( [
            GFCB_DB::reservations_table(), GFCB_DB::wallet_accounts_table(), GFCB_DB::wallet_transactions_table(),
        ] );
        if ( is_wp_error( $engine ) ) {
            return $engine;
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'order_hold_begin_failed', 'شروع تراکنش Hold ناموفق بود.' );
        }

        try {
            $order = GFCB_Order::lock_reservation_for_hold( $reservation_id, $user_id );
            if ( is_wp_error( $order ) ) {
                $wpdb->query( 'ROLLBACK' );
                return $order;
            }
            if (
                (string) $order->currency !== self::CURRENCY_IRT
                || ! is_numeric( $order->wallet_paid_total )
                || ! is_finite( (float) $order->wallet_paid_total )
                || round( (float) $order->wallet_paid_total, 2 ) !== $amount
            ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error( 'wallet_hold_order_context', 'مبلغ یا ارز کیف پول با سفارش قفل‌شده تطبیق ندارد.' );
            }
            $existing = self::locked_transaction_by_key(
                $idempotency_key
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'wallet_hold_existing_read_failed' );
            }
            if ( $existing ) {
                $existing_account = self::locked_account_by_id( (int) $existing->wallet_id );
                if (
                    ! $existing_account
                    || (int) $existing_account->user_id !== $user_id
                    || (string) $existing_account->currency !== self::CURRENCY_IRT
                    || (int) $existing->user_id !== $user_id
                    || (int) $existing->reservation_id !== $reservation_id
                    || (string) $existing->transaction_type !== self::TYPE_ORDER_HOLD
                    || (string) $existing->direction !== 'debit'
                    || (string) $existing->status !== self::STATUS_HELD
                    || ! is_numeric( $existing->amount )
                    || ! is_finite( (float) $existing->amount )
                    || round( (float) $existing->amount, 2 ) !== $amount
                ) {
                    throw new RuntimeException( 'wallet_hold_existing_context_invalid' );
                }
                if ( false === $wpdb->query( 'COMMIT' ) ) {
                    throw new RuntimeException( 'wallet_hold_existing_commit_failed' );
                }
                return $existing;
            }

            $account = self::locked_account(
                $user_id,
                self::CURRENCY_IRT
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'wallet_account_not_found'
                );
            }

            $before = self::account_snapshot(
                $account
            );

            $available_total = self::money(
                $before['available_withdrawable']
                    + $before['available_nonwithdrawable']
            );

            if ( $available_total < $amount ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_wallet_insufficient_balance',
                    __( 'موجودی کیف پول کافی نیست.', 'gfcb' )
                );
            }

            $nonwithdrawable_amount = min(
                $amount,
                $before['available_nonwithdrawable']
            );

            $withdrawable_amount = self::money(
                $amount - $nonwithdrawable_amount
            );

            $after = $before;

            $after['available_nonwithdrawable'] = self::money(
                $after['available_nonwithdrawable']
                    - $nonwithdrawable_amount
            );

            $after['held_nonwithdrawable'] = self::money(
                $after['held_nonwithdrawable']
                    + $nonwithdrawable_amount
            );

            $after['available_withdrawable'] = self::money(
                $after['available_withdrawable']
                    - $withdrawable_amount
            );

            $after['held_withdrawable'] = self::money(
                $after['held_withdrawable']
                    + $withdrawable_amount
            );

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            $transaction_id = self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => $user_id,
                    'reservation_id'  => $reservation_id,
                    'transaction_type'=> self::TYPE_ORDER_HOLD,
                    'direction'       => 'debit',
                    'fund_type'       => (
                        $withdrawable_amount > 0
                        && $nonwithdrawable_amount > 0
                    )
                        ? self::FUND_MIXED
                        : (
                            $nonwithdrawable_amount > 0
                                ? self::FUND_NON_WITHDRAWABLE
                                : self::FUND_WITHDRAWABLE
                        ),
                    'amount'          => $amount,
                    'withdrawable_amount' => $withdrawable_amount,
                    'nonwithdrawable_amount' => $nonwithdrawable_amount,
                    'status'          => self::STATUS_HELD,
                    'before'          => $before,
                    'after'           => $after,
                    'idempotency_key' => $idempotency_key,
                    'created_at'      => $now,
                ]
            );

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException( 'wallet_hold_commit_failed' );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'hold_for_order',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_hold_failed',
                __( 'رزرو مبلغ کیف پول انجام نشد.', 'gfcb' )
            );
        }

        return self::get_transaction(
            $transaction_id
        );
    }

    /**
     * آزادسازی Hold ناموفق یا منقضی.
     *
     * @return object|WP_Error
     */
    public static function release_order_hold(
        int $hold_transaction_id,
        string $idempotency_key,
        string $description = '',
        bool $manage_transaction = true
    ) {
        return self::finish_order_hold(
            $hold_transaction_id,
            false,
            $idempotency_key,
            $description,
            $manage_transaction
        );
    }

    /**
     * نهایی‌سازی پرداخت کیف پول.
     *
     * @return object|WP_Error
     */
    public static function commit_order_hold(
        int $hold_transaction_id,
        string $idempotency_key,
        string $description = '',
        bool $manage_transaction = true
    ) {
        return self::finish_order_hold(
            $hold_transaction_id,
            true,
            $idempotency_key,
            $description,
            $manage_transaction
        );
    }

    /**
     * بازپرداخت سفارش به کیف پول داخل Transaction فعال فراخواننده.
     *
     * این متد تراکنش را شروع یا تمام نمی‌کند.
     * فراخواننده باید در صورت WP_Error تمام عملیات را Rollback کند.
     *
     * هر سفارش فقط یک بازپرداخت نهایی با کلید ثابت دارد.
     * سند بازپرداخت، تراکنش کیف پول مرتبط با reservation_id است.
     *
     * @return object|WP_Error
     */
    public static function refund_to_wallet_in_transaction(
        int $user_id,
        int $reservation_id,
        float $amount,
        string $idempotency_key,
        string $description = ''
    ) {
        global $wpdb;

        $user_id = absint( $user_id );
        $reservation_id = absint( $reservation_id );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_wallet_refund_user_invalid',
                'مالک معتبر برای بازپرداخت وجود ندارد.'
            );
        }

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'gfcb_wallet_refund_reference_invalid',
                'شناسه سفارش برای بازپرداخت معتبر نیست.'
            );
        }

        if (
            ! is_finite( $amount )
            || $amount <= 0
        ) {
            return new WP_Error(
                'gfcb_wallet_refund_amount_invalid',
                'مبلغ بازپرداخت باید عددی معتبر و بیشتر از صفر باشد.'
            );
        }

        $amount = self::money( $amount );

        if ( $amount <= 0 ) {
            return new WP_Error(
                'gfcb_wallet_refund_amount_invalid',
                'مبلغ بازپرداخت پس از گردکردن معتبر نیست.'
            );
        }

        $expected_key = 'order-refund-' . $reservation_id;

        if ( $idempotency_key !== $expected_key ) {
            return new WP_Error(
                'gfcb_wallet_refund_key_invalid',
                'شناسه یکتای بازپرداخت با سفارش مطابقت ندارد.'
            );
        }

        $description = sanitize_textarea_field( $description );

        try {
            $reservation = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT id, user_id, currency, amount
                     FROM ' . GFCB_DB::reservations_table() . '
                     WHERE id = %d
                     FOR UPDATE',
                    $reservation_id
                )
            );

            if (
                ! $reservation
                || (int) $reservation->user_id !== $user_id
                || (string) $reservation->currency !== self::CURRENCY_IRT
            ) {
                return new WP_Error(
                    'gfcb_wallet_refund_owner_mismatch',
                    'مالک یا واحد پول سفارش با مقصد بازپرداخت مطابقت ندارد.'
                );
            }

            if (
                $amount > self::money(
                    (float) $reservation->amount
                )
            ) {
                return new WP_Error(
                    'gfcb_wallet_refund_exceeds_order',
                    'مبلغ بازپرداخت از مبلغ سفارش بیشتر است.'
                );
            }

            $existing = self::locked_transaction_by_key(
                $expected_key
            );

            if ( $existing ) {
                $matches = (
                    (int) $existing->user_id === $user_id
                    && (int) $existing->reservation_id === $reservation_id
                    && (string) $existing->transaction_type === self::TYPE_ORDER_REFUND
                    && (string) $existing->direction === 'credit'
                    && (string) $existing->status === self::STATUS_COMPLETED
                    && (string) $existing->fund_type === self::FUND_WITHDRAWABLE
                    && self::money( (float) $existing->amount ) === $amount
                );

                if ( ! $matches ) {
                    return new WP_Error(
                        'gfcb_wallet_refund_idempotency_conflict',
                        'مشخصات بازپرداخت با تراکنش ثبت‌شده مطابقت ندارد.'
                    );
                }

                return $existing;
            }

            $account = self::locked_account(
                $user_id,
                self::CURRENCY_IRT
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'refund_wallet_account_not_available'
                );
            }

            $before = self::account_snapshot( $account );
            $after  = $before;

            $after['available_withdrawable'] = self::money(
                $after['available_withdrawable'] + $amount
            );

            $now = current_time( 'mysql' );

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            $transaction_id = self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => $user_id,
                    'reservation_id'  => $reservation_id,
                    'transaction_type'=> self::TYPE_ORDER_REFUND,
                    'direction'       => 'credit',
                    'fund_type'       => self::FUND_WITHDRAWABLE,
                    'amount'          => $amount,
                    'withdrawable_amount' => $amount,
                    'nonwithdrawable_amount' => 0,
                    'status'          => self::STATUS_COMPLETED,
                    'before'          => $before,
                    'after'           => $after,
                    'reference'       => 'ORDER-REFUND-' . $reservation_id,
                    'description'     => $description,
                    'idempotency_key' => $expected_key,
                    'created_at'      => $now,
                ]
            );

            $transaction = self::get_transaction(
                $transaction_id
            );

            if ( ! $transaction ) {
                throw new RuntimeException(
                    'refund_wallet_transaction_not_found'
                );
            }

            return $transaction;
        } catch ( Throwable $exception ) {
            self::log_error(
                'refund_to_wallet_in_transaction',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_refund_transaction_failed',
                'ثبت بازپرداخت در کیف پول انجام نشد.'
            );
        }
    }

    /**
     * افزایش موجودی داخل Transaction فعال فراخواننده.
     *
     * این متد START TRANSACTION یا COMMIT اجرا نمی‌کند.
     *
     * @return object|WP_Error
     */
    public static function credit_in_transaction(
        int $user_id,
        float $amount,
        string $fund_type,
        string $transaction_type,
        array $args
    ) {
        $user_id = absint( $user_id );
        $amount = self::money( $amount );
        $fund_type = sanitize_key(
            $fund_type
        );
        $transaction_type = sanitize_key(
            $transaction_type
        );
        $idempotency_key = self::idempotency_key(
            $args['idempotency_key'] ?? ''
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
            || $amount <= 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_wallet_transaction_credit_invalid',
                __( 'اطلاعات افزایش موجودی معتبر نیست.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                $fund_type,
                [
                    self::FUND_WITHDRAWABLE,
                    self::FUND_NON_WITHDRAWABLE,
                ],
                true
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_transaction_fund_invalid',
                __( 'نوع موجودی معتبر نیست.', 'gfcb' )
            );
        }

        try {
            $existing = self::locked_transaction_by_key(
                $idempotency_key
            );

            if ( $existing ) {
                return $existing;
            }

            $account = self::locked_account(
                $user_id,
                self::CURRENCY_IRT
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'wallet_credit_account_missing'
                );
            }

            $before = self::account_snapshot(
                $account
            );

            $after = $before;

            if (
                $fund_type
                === self::FUND_WITHDRAWABLE
            ) {
                $after['available_withdrawable'] = self::money(
                    $after['available_withdrawable']
                        + $amount
                );

                $withdrawable_amount = $amount;
                $nonwithdrawable_amount = 0.0;
            } else {
                $after['available_nonwithdrawable'] = self::money(
                    $after['available_nonwithdrawable']
                        + $amount
                );

                $withdrawable_amount = 0.0;
                $nonwithdrawable_amount = $amount;
            }

            $now = current_time( 'mysql' );

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            $transaction_id = self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => $user_id,
                    'reservation_id'  => absint(
                        $args['reservation_id'] ?? 0
                    ),
                    'refund_id'       => absint(
                        $args['refund_id'] ?? 0
                    ),
                    'withdrawal_id'   => absint(
                        $args['withdrawal_id'] ?? 0
                    ),
                    'related_transaction_id' => absint(
                        $args['related_transaction_id'] ?? 0
                    ),
                    'transaction_type'=> $transaction_type,
                    'direction'       => 'credit',
                    'fund_type'       => $fund_type,
                    'amount'          => $amount,
                    'withdrawable_amount' => $withdrawable_amount,
                    'nonwithdrawable_amount' => $nonwithdrawable_amount,
                    'status'          => self::STATUS_COMPLETED,
                    'before'          => $before,
                    'after'           => $after,
                    'reference'       => sanitize_text_field(
                        $args['reference'] ?? ''
                    ),
                    'description'     => sanitize_textarea_field(
                        $args['description'] ?? ''
                    ),
                    'idempotency_key' => $idempotency_key,
                    'created_by'      => absint(
                        $args['created_by'] ?? 0
                    ),
                    'created_at'      => $now,
                ]
            );
        } catch ( Throwable $exception ) {
            self::log_error(
                'credit_in_transaction',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_transaction_credit_failed',
                __( 'افزایش موجودی کیف پول انجام نشد.', 'gfcb' )
            );
        }

        return self::get_transaction(
            $transaction_id
        );
    }

    /**
     * کاهش موجودی آزاد داخل Transaction فعال فراخواننده.
     *
     * موجودی غیرقابل برداشت ابتدا مصرف می‌شود.
     *
     * @return object|WP_Error
     */
    public static function debit_in_transaction(
        int $user_id,
        float $amount,
        string $transaction_type,
        array $args
    ) {
        $user_id = absint( $user_id );
        $amount = self::money( $amount );
        $transaction_type = sanitize_key(
            $transaction_type
        );
        $idempotency_key = self::idempotency_key(
            $args['idempotency_key'] ?? ''
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
            || $amount <= 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_wallet_transaction_debit_invalid',
                __( 'اطلاعات برداشت از کیف پول معتبر نیست.', 'gfcb' )
            );
        }

        try {
            $existing = self::locked_transaction_by_key(
                $idempotency_key
            );

            if ( $existing ) {
                return $existing;
            }

            $account = self::locked_account(
                $user_id,
                self::CURRENCY_IRT
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'wallet_debit_account_missing'
                );
            }

            $before = self::account_snapshot(
                $account
            );

            $available_total = self::money(
                $before['available_withdrawable']
                    + $before['available_nonwithdrawable']
            );

            if ( $available_total < $amount ) {
                return new WP_Error(
                    'gfcb_wallet_debit_insufficient',
                    __( 'موجودی کیف پول برای پرداخت اختلاف کافی نیست.', 'gfcb' )
                );
            }

            /*
             * اعتبار غیرقابل برداشت ابتدا مصرف می‌شود.
             */
            $nonwithdrawable_amount = min(
                $amount,
                $before['available_nonwithdrawable']
            );

            $withdrawable_amount = self::money(
                $amount
                    - $nonwithdrawable_amount
            );

            $after = $before;

            $after['available_nonwithdrawable'] = self::money(
                $after['available_nonwithdrawable']
                    - $nonwithdrawable_amount
            );

            $after['available_withdrawable'] = self::money(
                $after['available_withdrawable']
                    - $withdrawable_amount
            );

            $now = current_time( 'mysql' );

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            $fund_type = (
                $withdrawable_amount > 0
                && $nonwithdrawable_amount > 0
            )
                ? self::FUND_MIXED
                : (
                    $nonwithdrawable_amount > 0
                        ? self::FUND_NON_WITHDRAWABLE
                        : self::FUND_WITHDRAWABLE
                );

            $transaction_id = self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => $user_id,
                    'reservation_id'  => absint(
                        $args['reservation_id'] ?? 0
                    ),
                    'related_transaction_id' => absint(
                        $args['related_transaction_id'] ?? 0
                    ),
                    'transaction_type'=> $transaction_type,
                    'direction'       => 'debit',
                    'fund_type'       => $fund_type,
                    'amount'          => $amount,
                    'withdrawable_amount' => $withdrawable_amount,
                    'nonwithdrawable_amount' => $nonwithdrawable_amount,
                    'status'          => self::STATUS_COMPLETED,
                    'before'          => $before,
                    'after'           => $after,
                    'reference'       => sanitize_text_field(
                        $args['reference'] ?? ''
                    ),
                    'description'     => sanitize_textarea_field(
                        $args['description'] ?? ''
                    ),
                    'idempotency_key' => $idempotency_key,
                    'created_by'      => absint(
                        $args['created_by'] ?? 0
                    ),
                    'created_at'      => $now,
                ]
            );
        } catch ( Throwable $exception ) {
            self::log_error(
                'debit_in_transaction',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_transaction_debit_failed',
                __( 'برداشت اختلاف از کیف پول انجام نشد.', 'gfcb' )
            );
        }

        return self::get_transaction(
            $transaction_id
        );
    }

    /**
     * ثبت درخواست برداشت و انتقال اتمیک موجودی قابل برداشت به Hold.
     *
     * @return object|WP_Error
     */
    public static function request_withdrawal(
        int $user_id,
        float $amount,
        array $destination,
        string $user_note,
        string $idempotency_key
    ) {
        global $wpdb;

        $user_id = absint( $user_id );
        $amount  = self::money( $amount );

        $idempotency_key = self::idempotency_key(
            $idempotency_key
        );

        if (
            $user_id <= 0
            || ! get_userdata( $user_id )
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_invalid_user',
                __( 'حساب کاربری معتبر نیست.', 'gfcb' )
            );
        }

        if (
            ! is_finite( $amount )
            || $amount <= 0
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_invalid_amount',
                __( 'مبلغ برداشت باید بیشتر از صفر باشد.', 'gfcb' )
            );
        }

        if ( $idempotency_key === '' ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_idempotency_required',
                __( 'شناسه یکتای درخواست برداشت الزامی است.', 'gfcb' )
            );
        }

        $destination_result = self::sanitize_withdrawal_destination(
            $destination
        );

        if ( is_wp_error( $destination_result ) ) {
            return $destination_result;
        }

        $destination = $destination_result;

        $withdrawals_table = GFCB_DB::wallet_withdrawals_table();
        $now = current_time( 'mysql' );

        $started = self::begin_withdrawal_transaction();

        if ( is_wp_error( $started ) ) {
            return $started;
        }

        try {
            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$withdrawals_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $existing ) {
                $existing_destination = json_decode(
                    (string) $existing->destination_data,
                    true
                );

                if (
                    (int) $existing->user_id !== $user_id
                    || self::money(
                        $existing->amount
                    ) !== $amount
                    || ! is_array(
                        $existing_destination
                    )
                    || $existing_destination != $destination
                    || (string) (
                        $existing->user_note ?? ''
                    ) !== sanitize_textarea_field(
                        $user_note
                    )
                ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_withdrawal_idempotency_conflict',
                        'شناسه درخواست قبلاً با اطلاعات دیگری استفاده شده است؛ فرم تازه را ارسال کنید.'
                    );
                }

                self::commit_withdrawal_transaction();
                return $existing;
            }

            $account = self::locked_account(
                $user_id,
                self::CURRENCY_IRT
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'withdrawal_wallet_not_found'
                );
            }

            self::assert_withdrawal_account(
                $account,
                $user_id
            );

            $before = self::account_snapshot(
                $account
            );

            if (
                $before['available_withdrawable']
                < $amount
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_wallet_withdrawal_insufficient_balance',
                    __( 'موجودی قابل برداشت کیف پول کافی نیست.', 'gfcb' )
                );
            }

            $after = $before;

            $after['available_withdrawable'] = self::money(
                $after['available_withdrawable']
                    - $amount
            );

            $after['held_withdrawable'] = self::money(
                $after['held_withdrawable']
                    + $amount
            );

            $withdrawal_number = self::generate_withdrawal_number();

            $destination_json = wp_json_encode(
                $destination,
                JSON_UNESCAPED_UNICODE
            );

            if ( ! is_string( $destination_json ) ) {
                throw new RuntimeException(
                    'withdrawal_destination_encode_failed'
                );
            }

            $inserted = $wpdb->insert(
                $withdrawals_table,
                [
                    'withdrawal_number' => $withdrawal_number,
                    'wallet_id'         => (int) $account->id,
                    'user_id'           => $user_id,
                    'amount'            => $amount,
                    'fee_amount'        => 0,
                    'net_amount'        => $amount,
                    'destination_data'  => $destination_json,
                    'status'            => self::WITHDRAWAL_PENDING,
                    'user_note'         => sanitize_textarea_field(
                        $user_note
                    ),
                    'admin_note'        => null,
                    'reference'         => null,
                    'row_version'       => 1,
                    'idempotency_key'   => $idempotency_key,
                    'requested_at'      => $now,
                    'reviewed_at'       => null,
                    'reviewed_by'       => 0,
                    'paid_at'           => null,
                    'cancelled_at'      => null,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ],
                [
                    '%s',
                    '%d',
                    '%d',
                    '%f',
                    '%f',
                    '%f',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'withdrawal_insert_failed'
                );
            }

            $withdrawal_id = (int) $wpdb->insert_id;

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => $user_id,
                    'withdrawal_id'   => $withdrawal_id,
                    'transaction_type'=> self::TYPE_WITHDRAWAL_HOLD,
                    'direction'       => 'debit',
                    'fund_type'       => self::FUND_WITHDRAWABLE,
                    'amount'          => $amount,
                    'withdrawable_amount' => $amount,
                    'nonwithdrawable_amount' => 0,
                    'status'          => self::STATUS_HELD,
                    'before'          => $before,
                    'after'           => $after,
                    'reference'       => $withdrawal_number,
                    'description'     => 'رزرو موجودی برای درخواست برداشت',
                    'idempotency_key' => 'withdrawal-hold-'
                        . $withdrawal_id,
                    'created_by'      => $user_id,
                    'created_at'      => $now,
                ]
            );

            self::commit_withdrawal_transaction();
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'request_withdrawal',
                $user_id,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_withdrawal_failed',
                __( 'نتیجه ثبت برداشت قطعی نشد؛ قبل از ارسال مجدد، فهرست درخواست‌ها و گردش کیف پول را بررسی کنید.', 'gfcb' )
            );
        }

        try {
            do_action(
                'gfcb_wallet_withdrawal_created',
                $withdrawal_id,
                $user_id
            );
        } catch ( Throwable $exception ) {
            self::log_error(
                'withdrawal_created_notification',
                $user_id,
                $exception
            );
        }

        return self::get_withdrawal(
            $withdrawal_id
        );
    }

    /**
     * لغو درخواست Pending توسط مالک.
     *
     * @return object|WP_Error
     */
    public static function cancel_withdrawal_by_user(
        int $withdrawal_id,
        int $user_id,
        int $expected_version
    ) {
        $withdrawal = self::get_withdrawal(
            $withdrawal_id
        );

        if (
            ! $withdrawal
            || (int) $withdrawal->user_id !== absint( $user_id )
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_access_denied',
                __( 'شما به این درخواست برداشت دسترسی ندارید.', 'gfcb' )
            );
        }

        if (
            (string) $withdrawal->status
            !== self::WITHDRAWAL_PENDING
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_cannot_cancel',
                __( 'این درخواست برداشت دیگر قابل لغو نیست.', 'gfcb' )
            );
        }

        return self::finish_withdrawal(
            $withdrawal_id,
            self::WITHDRAWAL_CANCELLED,
            absint( $user_id ),
            $expected_version,
            '',
            'لغو درخواست توسط کاربر'
        );
    }

    /**
     * تغییر وضعیت درخواست توسط مدیر.
     *
     * @return object|WP_Error
     */
    public static function manage_withdrawal(
        int $withdrawal_id,
        string $target_status,
        int $admin_id,
        int $expected_version,
        string $reference = '',
        string $admin_note = ''
    ) {
        if (
            ! current_user_can( 'manage_options' )
            && ! current_user_can( 'gfcb_manage_refunds' )
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_admin_access_denied',
                __( 'دسترسی مدیریت برداشت‌ها را ندارید.', 'gfcb' )
            );
        }

        $withdrawal_id = absint(
            $withdrawal_id
        );

        $target_status = sanitize_key(
            $target_status
        );

        $admin_id = absint(
            $admin_id
        );

        $reference = trim(
            sanitize_text_field(
                $reference
            )
        );

        $admin_note = trim(
            sanitize_textarea_field(
                $admin_note
            )
        );

        if (
            $withdrawal_id <= 0
            || $expected_version <= 0
            || $admin_id <= 0
            || $admin_id !== get_current_user_id()
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_request_invalid',
                __( 'شناسه درخواست، مدیر یا نسخه درخواست معتبر نیست. صفحه را تازه کنید.', 'gfcb' )
            );
        }

        $withdrawal = self::get_withdrawal(
            $withdrawal_id
        );

        if ( ! $withdrawal ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_not_found',
                __( 'درخواست برداشت یافت نشد.', 'gfcb' )
            );
        }

        if (
            (int) $withdrawal->row_version
            !== $expected_version
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_version_conflict',
                __( 'درخواست برداشت تغییر کرده است. صفحه را تازه کنید.', 'gfcb' )
            );
        }

        if (
            ! in_array(
                $target_status,
                self::withdrawal_targets(
                    (string) $withdrawal->status
                ),
                true
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_invalid_transition',
                __( 'انتقال وضعیت درخواست برداشت مجاز نیست.', 'gfcb' )
            );
        }

        if (
            $admin_note === ''
            || mb_strlen(
                $admin_note
            ) > 2000
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_note_required',
                __( 'توضیح مدیر الزامی است و نباید بیش از ۲۰۰۰ نویسه باشد.', 'gfcb' )
            );
        }

        if (
            mb_strlen(
                $reference
            ) > 191
            || (
                $target_status === self::WITHDRAWAL_PAID
                && $reference === ''
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_reference_required',
                __( 'برای تسویه، کد پیگیری معتبر الزامی است؛ حداکثر طول آن ۱۹۱ نویسه است.', 'gfcb' )
            );
        }

        return self::finish_withdrawal(
            $withdrawal_id,
            $target_status,
            $admin_id,
            $expected_version,
            $reference,
            $admin_note
        );
    }

    /**
     * دریافت درخواست برداشت.
     */
    public static function get_withdrawal(
        int $withdrawal_id
    ): ?object {
        global $wpdb;

        if ( $withdrawal_id <= 0 ) {
            return null;
        }

        $withdrawal = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::wallet_withdrawals_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $withdrawal_id
            )
        );

        return is_object( $withdrawal )
            ? $withdrawal
            : null;
    }

    /**
     * فهرست درخواست‌های برداشت.
     */
    public static function withdrawals(
        array $args = []
    ): array {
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
                self::withdrawal_statuses(),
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

        $params[] = $limit;
        $params[] = $offset;

        $sql = 'SELECT *
                FROM ' . GFCB_DB::wallet_withdrawals_table()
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

    public static function withdrawal_count(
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
                self::withdrawal_statuses(),
                true
            )
        ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        $sql = 'SELECT COUNT(*)
                FROM ' . GFCB_DB::wallet_withdrawals_table()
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
     * پرداخت یا آزادسازی Hold درخواست برداشت.
     *
     * @return object|WP_Error
     */
    private static function finish_withdrawal(
        int $withdrawal_id,
        string $target_status,
        int $actor_id,
        int $expected_version,
        string $reference,
        string $note
    ) {
        global $wpdb;

        $withdrawals_table = GFCB_DB::wallet_withdrawals_table();
        $now = current_time( 'mysql' );

        $started = self::begin_withdrawal_transaction();

        if ( is_wp_error( $started ) ) {
            return $started;
        }

        try {
            $withdrawal = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$withdrawals_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $withdrawal_id
                )
            );

            if ( ! $withdrawal ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_wallet_withdrawal_not_found',
                    __( 'درخواست برداشت یافت نشد.', 'gfcb' )
                );
            }

            if (
                $expected_version <= 0
                || (int) $withdrawal->row_version
                    !== $expected_version
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_wallet_withdrawal_version_conflict',
                    __( 'نسخه درخواست معتبر نیست یا درخواست تغییر کرده است. صفحه را تازه کنید.', 'gfcb' )
                );
            }

            if (
                $target_status
                === self::WITHDRAWAL_CANCELLED
            ) {
                $allowed = (
                    (string) $withdrawal->status
                        === self::WITHDRAWAL_PENDING
                    && $actor_id > 0
                    && $actor_id === get_current_user_id()
                    && (int) $withdrawal->user_id
                        === $actor_id
                );
            } else {
                $allowed = (
                    $actor_id > 0
                    && $actor_id === get_current_user_id()
                    && (
                        current_user_can(
                            'manage_options'
                        )
                        || current_user_can(
                            'gfcb_manage_refunds'
                        )
                    )
                    && in_array(
                        $target_status,
                        [
                            self::WITHDRAWAL_PAID,
                            self::WITHDRAWAL_REJECTED,
                        ],
                        true
                    )
                    && in_array(
                        $target_status,
                        self::withdrawal_targets(
                            (string) $withdrawal->status
                        ),
                        true
                    )
                );
            }

            if ( ! $allowed ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_wallet_withdrawal_locked_transition_denied',
                    __( 'وضعیت فعلی یا مجوز اجرا اجازه تعیین تکلیف این درخواست را نمی‌دهد.', 'gfcb' )
                );
            }

            if (
                $target_status === self::WITHDRAWAL_PAID
                && ! self::withdrawal_amounts_valid( $withdrawal )
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_withdrawal_amounts_invalid',
                    'مبلغ درخواست، کارمزد و مبلغ خالص با هم سازگار نیستند؛ ثبت پرداخت انجام نشد.'
                );
            }

            $account = self::locked_account_by_id(
                (int) $withdrawal->wallet_id
            );

            if ( ! $account ) {
                throw new RuntimeException(
                    'withdrawal_wallet_missing'
                );
            }

            self::assert_withdrawal_account(
                $account,
                (int) $withdrawal->user_id
            );

            $amount = self::money(
                (float) $withdrawal->amount
            );

            self::assert_withdrawal_hold(
                $withdrawal,
                $amount
            );

            $before = self::account_snapshot(
                $account
            );

            if (
                $before['held_withdrawable']
                < $amount
            ) {
                throw new RuntimeException(
                    'withdrawal_held_balance_inconsistent'
                );
            }

            $after = $before;

            $after['held_withdrawable'] = self::money(
                $after['held_withdrawable']
                    - $amount
            );

            $is_release = in_array(
                $target_status,
                [
                    self::WITHDRAWAL_REJECTED,
                    self::WITHDRAWAL_CANCELLED,
                ],
                true
            );

            if ( $is_release ) {
                $after['available_withdrawable'] = self::money(
                    $after['available_withdrawable']
                        + $amount
                );
            }

            self::update_account_locked(
                $account,
                $after,
                $now
            );

            $new_version = (int) $withdrawal->row_version + 1;

            $updated = $wpdb->update(
                $withdrawals_table,
                [
                    'status' => $target_status,
                    'admin_note' => sanitize_textarea_field(
                        $note
                    ),
                    'reference' => sanitize_text_field(
                        $reference
                    ),
                    'reviewed_at' => $actor_id > 0
                        ? $now
                        : $withdrawal->reviewed_at,
                    'reviewed_by' => $actor_id,
                    'paid_at' => $target_status === self::WITHDRAWAL_PAID
                        ? $now
                        : null,
                    'cancelled_at' => $is_release
                        ? $now
                        : null,
                    'row_version' => $new_version,
                    'updated_at' => $now,
                ],
                [
                    'id'          => $withdrawal_id,
                    'row_version' => (int) $withdrawal->row_version,
                ],
                [
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                ],
                [
                    '%d',
                    '%d',
                ]
            );

            if ( $updated !== 1 ) {
                throw new RuntimeException(
                    'withdrawal_finish_version_conflict'
                );
            }

            /*
             * تعیین تکلیف تراکنش اولیه Hold برداشت.
             */
            $hold_status = $is_release
                ? self::STATUS_RELEASED
                : self::STATUS_COMPLETED;

            $hold_updated = $wpdb->query(
                $wpdb->prepare(
                    'UPDATE '
                        . GFCB_DB::wallet_transactions_table()
                        . '
                     SET status = %s
                     WHERE withdrawal_id = %d
                       AND transaction_type = %s
                       AND status = %s',
                    $hold_status,
                    $withdrawal_id,
                    self::TYPE_WITHDRAWAL_HOLD,
                    self::STATUS_HELD
                )
            );

            if (
                $hold_updated === false
                || (int) $hold_updated !== 1
            ) {
                throw new RuntimeException(
                    'withdrawal_hold_status_update_failed'
                );
            }

            $ledger_type = $is_release
                ? self::TYPE_WITHDRAWAL_BACK
                : self::TYPE_WITHDRAWAL_PAID;

            $ledger_key = 'withdrawal-'
                . $withdrawal_id
                . '-'
                . $target_status
                . '-'
                . $new_version;

            self::insert_transaction(
                [
                    'wallet_id'       => (int) $account->id,
                    'user_id'         => (int) $withdrawal->user_id,
                    'withdrawal_id'   => $withdrawal_id,
                    'transaction_type'=> $ledger_type,
                    'direction'       => $is_release
                        ? 'credit'
                        : 'debit',
                    'fund_type'       => self::FUND_WITHDRAWABLE,
                    'amount'          => $amount,
                    'withdrawable_amount' => $amount,
                    'nonwithdrawable_amount' => 0,
                    'status'          => self::STATUS_COMPLETED,
                    'before'          => $before,
                    'after'           => $after,
                    'reference'       => sanitize_text_field(
                        $reference
                    ),
                    'description'     => sanitize_textarea_field(
                        $note
                    ),
                    'idempotency_key' => $ledger_key,
                    'created_by'      => $actor_id,
                    'created_at'      => $now,
                ]
            );

            self::commit_withdrawal_transaction();
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            self::log_error(
                'finish_withdrawal',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_withdrawal_finish_failed',
                __( 'نتیجه نهایی عملیات برداشت مشخص نشد؛ قبل از تکرار عملیات، وضعیت درخواست و گردش کیف پول را بررسی کنید.', 'gfcb' )
            );
        }

        return self::get_withdrawal(
            $withdrawal_id
        );
    }

    /**
     * اعتبارسنجی اطلاعات حساب مقصد.
     *
     * @return array|WP_Error
     */
    private static function sanitize_withdrawal_destination(
        array $destination
    ) {
        $owner_name = sanitize_text_field(
            $destination['owner_name'] ?? ''
        );

        $iban = strtoupper(
            preg_replace(
                '/\s+/',
                '',
                GFCB_User_Identity::normalize_digits(
                    (string) (
                        $destination['iban'] ?? ''
                    )
                )
            )
        );

        $card_number = preg_replace(
            '/\D+/',
            '',
            GFCB_User_Identity::normalize_digits(
                (string) (
                    $destination['card_number'] ?? ''
                )
            )
        );

        if ( $owner_name === '' ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_owner_required',
                __( 'نام صاحب حساب را وارد کنید.', 'gfcb' )
            );
        }

        if (
            ! is_string( $iban )
            || ! preg_match(
                '/^IR\d{24}$/',
                $iban
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_invalid_iban',
                __( 'شماره شبا معتبر نیست.', 'gfcb' )
            );
        }

        if (
            $card_number !== ''
            && ! preg_match(
                '/^\d{16}$/',
                $card_number
            )
        ) {
            return new WP_Error(
                'gfcb_wallet_withdrawal_invalid_card',
                __( 'شماره کارت معتبر نیست.', 'gfcb' )
            );
        }

        return [
            'owner_name'  => $owner_name,
            'iban'        => $iban,
            'card_number' => $card_number,
        ];
    }

    private static function generate_withdrawal_number(): string {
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

        return 'WD-' . $random;
    }

    /**
     * تاریخچه تراکنش‌های کاربر.
     */
    public static function transactions(
        int $user_id,
        int $limit = 20,
        int $offset = 0
    ): array {
        global $wpdb;

        $user_id = absint( $user_id );
        $limit   = min( 100, max( 1, $limit ) );
        $offset  = max( 0, $offset );

        if ( $user_id <= 0 ) {
            return [];
        }

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::wallet_transactions_table() . '
                 WHERE user_id = %d
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d',
                $user_id,
                $limit,
                $offset
            )
        );
    }

    public static function transaction_count(
        int $user_id
    ): int {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*)
                 FROM ' . GFCB_DB::wallet_transactions_table() . '
                 WHERE user_id = %d',
                absint( $user_id )
            )
        );
    }

    public static function get_transaction(
        int $transaction_id
    ): ?object {
        global $wpdb;

        if ( $transaction_id <= 0 ) {
            return null;
        }

        $transaction = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::wallet_transactions_table() . '
                 WHERE id = %d
                 LIMIT 1',
                $transaction_id
            )
        );

        return is_object( $transaction )
            ? $transaction
            : null;
    }

    /**
     * Commit یا Release یک Hold.
     *
     * @return object|WP_Error
     */
    private static function finish_order_hold(
        int $hold_transaction_id,
        bool $commit,
        string $idempotency_key,
        string $description,
        bool $manage_transaction = true
    ) {
        global $wpdb;

        $hold_transaction_id = absint(
            $hold_transaction_id
        );

        $idempotency_key = self::idempotency_key(
            $idempotency_key
        );

        if (
            $hold_transaction_id <= 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_wallet_finish_hold_invalid',
                'اطلاعات نهایی‌سازی Hold معتبر نیست.'
            );
        }

        if (
            $manage_transaction
            && false === $wpdb->query( 'START TRANSACTION' )
        ) {
            return new WP_Error(
                'gfcb_wallet_finish_hold_begin_failed',
                'شروع عملیات تعیین تکلیف کیف پول ناموفق بود.'
            );
        }

        try {
            $hold = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT *
                     FROM ' . GFCB_DB::wallet_transactions_table() . '
                     WHERE id = %d
                     FOR UPDATE',
                    $hold_transaction_id
                )
            );

            if (
                ! $hold
                || (string) $hold->transaction_type !== self::TYPE_ORDER_HOLD
                || (int) $hold->reservation_id <= 0
            ) {
                throw new RuntimeException(
                    'wallet_order_hold_invalid'
                );
            }

            $account = self::locked_account_by_id(
                (int) $hold->wallet_id
            );

            if (
                ! $account
                || (int) $account->user_id !== (int) $hold->user_id
                || (string) $account->currency !== self::CURRENCY_IRT
            ) {
                throw new RuntimeException(
                    'wallet_hold_account_mismatch'
                );
            }

            foreach (
                [
                    'amount',
                    'withdrawable_amount',
                    'nonwithdrawable_amount',
                ]
                as $field
            ) {
                $value = (float) $hold->$field;

                if (
                    ! is_finite( $value )
                    || $value < 0
                ) {
                    throw new RuntimeException(
                        'wallet_hold_amount_invalid'
                    );
                }
            }

            $amount = self::money(
                $hold->amount
            );

            $withdrawable = self::money(
                $hold->withdrawable_amount
            );

            $nonwithdrawable = self::money(
                $hold->nonwithdrawable_amount
            );

            if (
                $amount <= 0
                || $amount !== self::money(
                    $withdrawable + $nonwithdrawable
                )
            ) {
                throw new RuntimeException(
                    'wallet_hold_amount_mismatch'
                );
            }

            $type = $commit
                ? self::TYPE_ORDER_PAYMENT
                : self::TYPE_ORDER_RELEASE;

            $direction = $commit
                ? 'debit'
                : 'credit';

            $hold_status = $commit
                ? self::STATUS_COMPLETED
                : self::STATUS_RELEASED;

            $transaction = self::locked_transaction_by_key(
                $idempotency_key
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException(
                    'wallet_finish_key_read_failed'
                );
            }

            if ( $transaction ) {
                if (
                    (int) $transaction->related_transaction_id !== $hold_transaction_id
                    || (int) $transaction->wallet_id !== (int) $account->id
                    || (int) $transaction->user_id !== (int) $hold->user_id
                    || (int) $transaction->reservation_id !== (int) $hold->reservation_id
                    || (string) $transaction->transaction_type !== $type
                    || (string) $transaction->direction !== $direction
                    || (string) $transaction->status !== self::STATUS_COMPLETED
                    || (string) $transaction->fund_type !== (string) $hold->fund_type
                    || self::money( $transaction->amount ) !== $amount
                    || self::money( $transaction->withdrawable_amount ) !== $withdrawable
                    || self::money( $transaction->nonwithdrawable_amount ) !== $nonwithdrawable
                    || (string) $hold->status !== $hold_status
                ) {
                    throw new RuntimeException(
                        'wallet_finish_idempotency_conflict'
                    );
                }
            } else {
                if (
                    (string) $hold->status
                    !== self::STATUS_HELD
                ) {
                    throw new RuntimeException(
                        'wallet_hold_already_finished'
                    );
                }

                $before = self::account_snapshot(
                    $account
                );

                if (
                    $before['held_withdrawable'] < $withdrawable
                    || $before['held_nonwithdrawable'] < $nonwithdrawable
                ) {
                    throw new RuntimeException(
                        'wallet_held_balance_inconsistent'
                    );
                }

                $after = $before;

                $after['held_withdrawable'] = self::money(
                    $before['held_withdrawable'] - $withdrawable
                );

                $after['held_nonwithdrawable'] = self::money(
                    $before['held_nonwithdrawable'] - $nonwithdrawable
                );

                if ( ! $commit ) {
                    $after['available_withdrawable'] = self::money(
                        $before['available_withdrawable'] + $withdrawable
                    );

                    $after['available_nonwithdrawable'] = self::money(
                        $before['available_nonwithdrawable'] + $nonwithdrawable
                    );
                }

                $now = current_time( 'mysql' );

                self::update_account_locked(
                    $account,
                    $after,
                    $now
                );

                $updated = $wpdb->update(
                    GFCB_DB::wallet_transactions_table(),
                    [
                        'status' => $hold_status,
                    ],
                    [
                        'id'     => $hold_transaction_id,
                        'status' => self::STATUS_HELD,
                    ]
                );

                if ( $updated !== 1 ) {
                    throw new RuntimeException(
                        'wallet_hold_status_conflict'
                    );
                }

                $transaction_id = self::insert_transaction(
                    [
                        'wallet_id'       => (int) $account->id,
                        'user_id'         => (int) $hold->user_id,
                        'reservation_id'  => (int) $hold->reservation_id,
                        'related_transaction_id' => $hold_transaction_id,
                        'transaction_type'=> $type,
                        'direction'       => $direction,
                        'fund_type'       => (string) $hold->fund_type,
                        'amount'          => $amount,
                        'withdrawable_amount' => $withdrawable,
                        'nonwithdrawable_amount' => $nonwithdrawable,
                        'status'          => self::STATUS_COMPLETED,
                        'before'          => $before,
                        'after'           => $after,
                        'description'     => sanitize_textarea_field(
                            $description
                        ),
                        'idempotency_key' => $idempotency_key,
                        'created_at'      => $now,
                    ]
                );

                $transaction = self::get_transaction(
                    $transaction_id
                );

                if ( ! $transaction ) {
                    throw new RuntimeException(
                        'wallet_finish_transaction_missing'
                    );
                }
            }

            if (
                $manage_transaction
                && false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'wallet_finish_commit_failed'
                );
            }

            return $transaction;
        } catch ( Throwable $exception ) {
            if ( $manage_transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }

            self::log_error(
                'finish_order_hold',
                0,
                $exception
            );

            return new WP_Error(
                'gfcb_wallet_finish_hold_failed',
                'تعیین تکلیف Hold کیف پول انجام نشد.'
            );
        }
    }

    private static function locked_account(
        int $user_id,
        string $currency
    ): ?object {
        global $wpdb;

        $table = GFCB_DB::wallet_accounts_table();
        $now   = current_time( 'mysql' );

        $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$table}
                (
                    user_id,
                    currency,
                    row_version,
                    created_at,
                    updated_at
                )
                VALUES (%d, %s, 1, %s, %s)",
                $user_id,
                $currency,
                $now,
                $now
            )
        );

        $account = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE user_id = %d
                   AND currency = %s
                 LIMIT 1
                 FOR UPDATE",
                $user_id,
                $currency
            )
        );

        return is_object( $account )
            ? $account
            : null;
    }

    private static function locked_account_by_id(
        int $wallet_id
    ): ?object {
        global $wpdb;

        $account = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::wallet_accounts_table() . '
                 WHERE id = %d
                 LIMIT 1
                 FOR UPDATE',
                $wallet_id
            )
        );

        return is_object( $account )
            ? $account
            : null;
    }

    private static function locked_transaction_by_key(
        string $idempotency_key
    ): ?object {
        global $wpdb;

        $transaction = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::wallet_transactions_table() . '
                 WHERE idempotency_key = %s
                 LIMIT 1
                 FOR UPDATE',
                $idempotency_key
            )
        );

        return is_object( $transaction )
            ? $transaction
            : null;
    }

    private static function update_account_locked(
        object $account,
        array $after,
        string $now
    ): void {
        global $wpdb;

        $updated = $wpdb->update(
            GFCB_DB::wallet_accounts_table(),
            [
                'available_withdrawable'    => $after['available_withdrawable'],
                'available_nonwithdrawable' => $after['available_nonwithdrawable'],
                'held_withdrawable'         => $after['held_withdrawable'],
                'held_nonwithdrawable'      => $after['held_nonwithdrawable'],
                'row_version'               => (int) $account->row_version + 1,
                'updated_at'                => $now,
            ],
            [
                'id'          => (int) $account->id,
                'row_version' => (int) $account->row_version,
            ],
            [
                '%f',
                '%f',
                '%f',
                '%f',
                '%d',
                '%s',
            ],
            [
                '%d',
                '%d',
            ]
        );

        if ( $updated !== 1 ) {
            throw new RuntimeException(
                'wallet_account_version_conflict'
            );
        }
    }

    private static function insert_transaction(
        array $data
    ): int {
        global $wpdb;

        $before = $data['before'];
        $after  = $data['after'];

        $inserted = $wpdb->insert(
            GFCB_DB::wallet_transactions_table(),
            [
                'wallet_id'       => absint( $data['wallet_id'] ?? 0 ),
                'user_id'         => absint( $data['user_id'] ?? 0 ),
                'reservation_id'  => absint( $data['reservation_id'] ?? 0 ),
                'refund_id'       => absint( $data['refund_id'] ?? 0 ),
                'withdrawal_id'   => absint( $data['withdrawal_id'] ?? 0 ),
                'related_transaction_id' => absint(
                    $data['related_transaction_id'] ?? 0
                ),
                'transaction_type'=> sanitize_key(
                    $data['transaction_type'] ?? ''
                ),
                'direction'       => sanitize_key(
                    $data['direction'] ?? ''
                ),
                'fund_type'       => sanitize_key(
                    $data['fund_type'] ?? ''
                ),
                'amount'          => self::money(
                    $data['amount'] ?? 0
                ),
                'withdrawable_amount' => self::money(
                    $data['withdrawable_amount'] ?? 0
                ),
                'nonwithdrawable_amount' => self::money(
                    $data['nonwithdrawable_amount'] ?? 0
                ),
                'status' => sanitize_key(
                    $data['status'] ?? self::STATUS_COMPLETED
                ),
                'available_withdrawable_before' => $before['available_withdrawable'],
                'available_withdrawable_after'  => $after['available_withdrawable'],
                'available_nonwithdrawable_before' => $before['available_nonwithdrawable'],
                'available_nonwithdrawable_after'  => $after['available_nonwithdrawable'],
                'held_withdrawable_before' => $before['held_withdrawable'],
                'held_withdrawable_after'  => $after['held_withdrawable'],
                'held_nonwithdrawable_before' => $before['held_nonwithdrawable'],
                'held_nonwithdrawable_after'  => $after['held_nonwithdrawable'],
                'reference' => sanitize_text_field(
                    $data['reference'] ?? ''
                ),
                'description' => sanitize_textarea_field(
                    $data['description'] ?? ''
                ),
                'idempotency_key' => self::idempotency_key(
                    $data['idempotency_key'] ?? ''
                ),
                'created_by' => absint(
                    $data['created_by'] ?? 0
                ),
                'created_at' => (string) $data['created_at'],
            ]
        );

        if ( $inserted !== 1 ) {
            throw new RuntimeException(
                'wallet_transaction_insert_failed'
            );
        }



        return (int) $wpdb->insert_id;
    }

    private static function account_snapshot(
        object $account
    ): array {
        return [
            'available_withdrawable' => self::money(
                (float) $account->available_withdrawable
            ),
            'available_nonwithdrawable' => self::money(
                (float) $account->available_nonwithdrawable
            ),
            'held_withdrawable' => self::money(
                (float) $account->held_withdrawable
            ),
            'held_nonwithdrawable' => self::money(
                (float) $account->held_nonwithdrawable
            ),
        ];
    }

    private static function normalize_currency(
        string $currency
    ): string {
        $currency = strtoupper(
            sanitize_key( $currency )
        );

        return $currency === ''
            ? self::CURRENCY_IRT
            : substr( $currency, 0, 10 );
    }

    private static function idempotency_key(
        string $key
    ): string {
        $key = trim(
            sanitize_text_field( $key )
        );

        return $key === ''
            ? ''
            : substr( $key, 0, 191 );
    }

    /**
     * @return true|WP_Error
     */
    private static function begin_wallet_transaction(
        array $tables,
        string $error_prefix = 'gfcb_wallet'
    ) {
        global $wpdb;

        foreach (
            $tables
            as $name => $table
        ) {
            $status = $wpdb->get_row(
                $wpdb->prepare(
                    'SHOW TABLE STATUS LIKE %s',
                    $wpdb->esc_like(
                        $table
                    )
                )
            );

            if (
                ! is_object( $status )
                || empty( $status->Engine )
            ) {
                return new WP_Error(
                    $error_prefix . '_storage_check_failed',
                    'بررسی پشتیبانی تراکنش جداول مالی انجام نشد؛ عملیات متوقف شد.'
                );
            }

            if (
                strtoupper(
                    (string) $status->Engine
                ) !== 'INNODB'
            ) {
                return new WP_Error(
                    $error_prefix . '_storage_not_transactional',
                    sprintf(
                        'جدول مالی %s باید InnoDB باشد؛ هیچ تبدیل خودکاری انجام نشده است.',
                        $name
                    )
                );
            }
        }

        if (
            false === $wpdb->query(
                'START TRANSACTION'
            )
        ) {
            return new WP_Error(
                $error_prefix . '_transaction_start_failed',
                'شروع تراکنش مالی انجام نشد؛ عملیات متوقف شد.'
            );
        }

        return true;
    }

    private static function begin_withdrawal_transaction() {
        return self::begin_wallet_transaction(
            [
                'wallet_accounts' => GFCB_DB::wallet_accounts_table(),
                'wallet_transactions' => GFCB_DB::wallet_transactions_table(),
                'wallet_withdrawals' => GFCB_DB::wallet_withdrawals_table(),
            ],
            'gfcb_withdrawal'
        );
    }

    private static function commit_wallet_transaction(
        string $failure_code = 'wallet_commit_failed'
    ): void {
        global $wpdb;

        if (
            false === $wpdb->query(
                'COMMIT'
            )
        ) {
            throw new RuntimeException(
                $failure_code
            );
        }
    }

    private static function commit_withdrawal_transaction(): void {
        self::commit_wallet_transaction(
            'withdrawal_commit_failed'
        );
    }

    private static function assert_withdrawal_account(
        object $account,
        int $user_id
    ): void {
        if (
            $user_id <= 0
            || (int) (
                $account->id ?? 0
            ) <= 0
            || (int) (
                $account->user_id ?? 0
            ) !== $user_id
            || (int) (
                $account->row_version ?? 0
            ) <= 0
            || (string) (
                $account->currency ?? ''
            ) !== self::CURRENCY_IRT
        ) {
            throw new RuntimeException(
                'withdrawal_account_identity_mismatch'
            );
        }

        foreach (
            [
                'available_withdrawable',
                'available_nonwithdrawable',
                'held_withdrawable',
                'held_nonwithdrawable',
            ]
            as $field
        ) {
            if (
                ! isset(
                    $account->$field
                )
                || ! is_numeric(
                    $account->$field
                )
                || ! is_finite(
                    (float) $account->$field
                )
                || (float) $account->$field < 0
            ) {
                throw new RuntimeException(
                    'withdrawal_account_balance_invalid'
                );
            }
        }
    }

    private static function assert_withdrawal_hold(
        object $withdrawal,
        float $amount
    ): void {
        $withdrawal_id = (int) (
            $withdrawal->id ?? 0
        );

        if (
            $withdrawal_id <= 0
            || ! is_finite(
                $amount
            )
            || $amount <= 0
        ) {
            throw new RuntimeException(
                'withdrawal_hold_request_invalid'
            );
        }

        $hold = self::locked_transaction_by_key(
            'withdrawal-hold-' . $withdrawal_id
        );

        if (
            ! $hold
            || (int) (
                $hold->withdrawal_id ?? 0
            ) !== $withdrawal_id
            || (int) (
                $hold->wallet_id ?? 0
            ) !== (int) $withdrawal->wallet_id
            || (int) (
                $hold->user_id ?? 0
            ) !== (int) $withdrawal->user_id
            || (string) (
                $hold->transaction_type ?? ''
            ) !== self::TYPE_WITHDRAWAL_HOLD
            || (string) (
                $hold->status ?? ''
            ) !== self::STATUS_HELD
            || (string) (
                $hold->direction ?? ''
            ) !== 'debit'
            || (string) (
                $hold->fund_type ?? ''
            ) !== self::FUND_WITHDRAWABLE
        ) {
            throw new RuntimeException(
                'withdrawal_hold_identity_mismatch'
            );
        }

        foreach (
            [
                'amount' => $amount,
                'withdrawable_amount' => $amount,
                'nonwithdrawable_amount' => 0.0,
            ]
            as $field => $expected
        ) {
            if (
                ! isset(
                    $hold->$field
                )
                || ! is_numeric(
                    $hold->$field
                )
                || ! is_finite(
                    (float) $hold->$field
                )
                || abs(
                    (float) $hold->$field
                    - $expected
                ) > 0.00001
            ) {
                throw new RuntimeException(
                    'withdrawal_hold_amount_mismatch'
                );
            }
        }
    }

    public static function parse_user_amount(
        $value
    ): float {
        if (
            ! is_scalar( $value )
            || is_bool( $value )
        ) {
            return 0.0;
        }

        $value = GFCB_User_Identity::normalize_digits(
            trim(
                (string) $value
            )
        );

        $value = str_replace(
            '٫',
            '.',
            $value
        );

        if (
            ! preg_match(
                '/^(?:[0-9]+|[0-9]{1,3}(?:[,٬ ][0-9]{3})+)(?:\.[0-9]{1,2})?$/D',
                $value
            )
        ) {
            return 0.0;
        }

        $amount = (float) str_replace(
            [
                ',',
                '٬',
                ' ',
            ],
            '',
            $value
        );

        return (
            is_finite(
                $amount
            )
            && $amount > 0
        )
            ? round(
                $amount,
                2
            )
            : 0.0;
    }

    private static function money(
        $amount
    ): float {
        return round(
            max(
                0,
                (float) $amount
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
            'wallet',
            'عملیات کیف پول ناموفق بود.',
            [
                'operation' => $operation,
                'user_id'   => $user_id,
                'error'     => $exception->getMessage(),
                'db_error'  => (string) $wpdb->last_error,
            ]
        );
    }
}