<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ماشین وضعیت مرکزی سفارش‌ها.
 *
 * این کلاس فقط وضعیت‌های workflow جدید را تغییر می‌دهد و هیچ
 * محاسبه‌ای روی قیمت، آیتم‌ها، پله‌ها یا موجودی تقویم انجام نمی‌دهد.
 *
 * عملیات چندمنبعی مانند آزادسازی موجودی، کوپن و افزودنی در متدهای
 * تخصصی مراحل بعد و داخل transaction انجام خواهند شد.
 */
class GFCB_Order_Workflow {

    /**
     * وضعیت‌های قدیمی که برای سازگاری موقت ستون status مجاز هستند.
     */
    private static function allowed_legacy_statuses(): array {
        return [
            GFCB_Reservation::STATUS_PENDING,
            GFCB_Reservation::STATUS_PAID,
            GFCB_Reservation::STATUS_CONFIRMED,
            GFCB_Reservation::STATUS_CANCELLED,
            GFCB_Reservation::STATUS_REFUND_NEEDED,
        ];
    }

    /**
     * جدول انتقال‌های مجاز هر محور.
     */
    public static function transition_map(): array {
        return [
            'order_status' => [
                GFCB_Order_Status::ORDER_ACTIVE => [
                    GFCB_Order_Status::ORDER_COMPLETED,
                    GFCB_Order_Status::ORDER_CANCELLED,
                    GFCB_Order_Status::ORDER_EXPIRED,
                    GFCB_Order_Status::ORDER_ARCHIVED,
                ],

                GFCB_Order_Status::ORDER_COMPLETED => [
                    GFCB_Order_Status::ORDER_ARCHIVED,
                ],

                GFCB_Order_Status::ORDER_CANCELLED => [
                    GFCB_Order_Status::ORDER_ACTIVE,
                    GFCB_Order_Status::ORDER_ARCHIVED,
                ],

                GFCB_Order_Status::ORDER_EXPIRED => [
                    GFCB_Order_Status::ORDER_ARCHIVED,
                ],

                GFCB_Order_Status::ORDER_ARCHIVED => [
                    GFCB_Order_Status::ORDER_ACTIVE,
                    GFCB_Order_Status::ORDER_COMPLETED,
                    GFCB_Order_Status::ORDER_CANCELLED,
                    GFCB_Order_Status::ORDER_EXPIRED,
                ],
            ],

            'payment_status' => [
                GFCB_Order_Status::PAYMENT_UNPAID => [
                    GFCB_Order_Status::PAYMENT_PENDING,
                    GFCB_Order_Status::PAYMENT_CANCELLED,
                ],

                GFCB_Order_Status::PAYMENT_PENDING => [
                    GFCB_Order_Status::PAYMENT_PAID,
                    GFCB_Order_Status::PAYMENT_FAILED,
                    GFCB_Order_Status::PAYMENT_CANCELLED,
                ],

                /*
                 * پرداخت مجدد سفارش ناموفق یا لغوشده باید امکان
                 * بازگشت کنترل‌شده به pending را داشته باشد.
                 */
                GFCB_Order_Status::PAYMENT_FAILED => [
                    GFCB_Order_Status::PAYMENT_PENDING,
                    GFCB_Order_Status::PAYMENT_CANCELLED,
                ],

                GFCB_Order_Status::PAYMENT_CANCELLED => [
                    GFCB_Order_Status::PAYMENT_PENDING,
                ],

                GFCB_Order_Status::PAYMENT_PAID => [
                    GFCB_Order_Status::PAYMENT_REFUNDED,
                ],

                GFCB_Order_Status::PAYMENT_REFUNDED => [],
            ],

            'approval_status' => [
                GFCB_Order_Status::APPROVAL_NOT_REQUIRED => [
                    GFCB_Order_Status::APPROVAL_PENDING,
                    GFCB_Order_Status::APPROVAL_APPROVED,
                    GFCB_Order_Status::APPROVAL_REJECTED,
                ],

                GFCB_Order_Status::APPROVAL_PENDING => [
                    GFCB_Order_Status::APPROVAL_APPROVED,
                    GFCB_Order_Status::APPROVAL_REJECTED,
                ],

                /*
                 * بازگردانی رد اشتباه فقط پیش از تکمیل بازپرداخت
                 * در workflow تخصصی آینده کنترل خواهد شد.
                 */
                GFCB_Order_Status::APPROVAL_REJECTED => [
                    GFCB_Order_Status::APPROVAL_PENDING,
                ],

                GFCB_Order_Status::APPROVAL_APPROVED => [],
            ],

            'inventory_status' => [
                GFCB_Order_Status::INVENTORY_NONE => [
                    GFCB_Order_Status::INVENTORY_CONFIRMED,
                    GFCB_Order_Status::INVENTORY_FAILED,
                ],

                GFCB_Order_Status::INVENTORY_CONFIRMED => [
                    GFCB_Order_Status::INVENTORY_RELEASED,
                ],

                GFCB_Order_Status::INVENTORY_FAILED => [
                    GFCB_Order_Status::INVENTORY_RELEASED,
                ],

                GFCB_Order_Status::INVENTORY_RELEASED => [],
            ],

            'refund_status' => [
                GFCB_Order_Status::REFUND_NONE => [
                    GFCB_Order_Status::REFUND_REQUIRED,
                ],

                GFCB_Order_Status::REFUND_REQUIRED => [
                    GFCB_Order_Status::REFUND_PENDING,
                    GFCB_Order_Status::REFUND_PROCESSING,
                    GFCB_Order_Status::REFUND_COMPLETED,
                    GFCB_Order_Status::REFUND_FAILED,
                ],

                GFCB_Order_Status::REFUND_PENDING => [
                    GFCB_Order_Status::REFUND_PROCESSING,
                    GFCB_Order_Status::REFUND_COMPLETED,
                    GFCB_Order_Status::REFUND_FAILED,
                ],

                GFCB_Order_Status::REFUND_PROCESSING => [
                    GFCB_Order_Status::REFUND_COMPLETED,
                    GFCB_Order_Status::REFUND_FAILED,
                ],

                GFCB_Order_Status::REFUND_FAILED => [
                    GFCB_Order_Status::REFUND_PENDING,
                    GFCB_Order_Status::REFUND_PROCESSING,
                ],

                GFCB_Order_Status::REFUND_COMPLETED => [],
            ],
        ];
    }

    /**
     * کنترل مجاز بودن انتقال یک محور.
     *
     * انتقال به همان وضعیت idempotent محسوب می‌شود.
     */
    public static function can_transition(
        string $field,
        string $from,
        string $to
    ): bool {
        if ( $from === $to ) {
            return true;
        }

        if (
            ! GFCB_Order_Status::is_valid( $field, $from )
            || ! GFCB_Order_Status::is_valid( $field, $to )
        ) {
            return false;
        }

        $map = self::transition_map();

        return isset( $map[ $field ][ $from ] )
            && in_array(
                $to,
                $map[ $field ][ $from ],
                true
            );
    }

    /**
     * نگهبان سازگاری Workflow.
     *
     * همه‌ی سفارش‌ها از لحظه‌ی ساخت با workflow_version=1 ثبت می‌شوند،
     * بنابراین دیگر هیچ تبدیل legacy انجام نمی‌شود. این متد فقط
     * تأیید می‌کند که سفارش روی Workflow V1 است و در غیر این صورت
     * عملیات را با خطا متوقف می‌کند تا داده‌ی ناسازگار بی‌سروصدا
     * پردازش نشود.
     *
     * امضای متد حفظ شده تا همه‌ی فراخوانی‌های موجود دست‌نخورده بمانند.
     *
     * @return true|WP_Error
     */
    public static function activate_legacy(
        int $reservation_id,
        array $args = []
    ) {
        global $wpdb;

        unset( $args );

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_activation_reservation_id',
                'شناسه سفارش برای بررسی workflow معتبر نیست.'
            );
        }

        $workflow_version = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT workflow_version
                 FROM ' . GFCB_DB::reservations_table() . '
                 WHERE id = %d',
                $reservation_id
            )
        );

        if ( null === $workflow_version ) {
            return new WP_Error(
                'activation_reservation_not_found',
                'سفارش موردنظر برای بررسی workflow یافت نشد.'
            );
        }

        if (
            (int) $workflow_version
            >= GFCB_Order_Status::WORKFLOW_V1
        ) {
            return true;
        }

        return new WP_Error(
            'legacy_workflow_not_supported',
            'این سفارش با نسخه‌ی قدیمی Workflow ثبت شده و پشتیبانی نمی‌شود.'
        );
    }

    /**
     * ثبت پرداخت موفق برای سفارش با تأیید خودکار.
     *
     * این متد موجودی را تغییر نمی‌دهد و فقط وضعیت پرداخت را ثبت می‌کند.
     *
     * @return true|WP_Error
     */
    public static function payment_verified_auto(
        int $reservation_id,
        int $transaction_id,
        string $gateway,
        string $reference = ''
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'auto_payment_reservation_not_found',
                'سفارش پرداخت‌شده یافت نشد.'
            );
        }

        $approval_mode = GFCB_Approval::sanitize_mode(
            (string) (
                $reservation->approval_mode
                ?? GFCB_Approval::MODE_AUTO
            ),
            false
        );

        if ( $approval_mode !== GFCB_Approval::MODE_AUTO ) {
            return new WP_Error(
                'auto_payment_mode_mismatch',
                'سفارش در حالت تأیید خودکار نیست.'
            );
        }

        $activated = self::activate_legacy(
            $reservation_id,
            [
                'actor_type' => GFCB_Reservation_Events::ACTOR_GATEWAY,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                    $reservation_id
                ),

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                ],
            ]
        );

        if ( is_wp_error( $activated ) ) {
            return $activated;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'auto_payment_activated_reservation_not_found',
                'سفارش پس از فعال‌سازی workflow یافت نشد.'
            );
        }

        return self::transition(
            $reservation_id,
            [
                'payment_status' => GFCB_Order_Status::PAYMENT_PAID,
            ],
            [
                'event_type' => GFCB_Reservation_Events::PAYMENT_VERIFIED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::PAYMENT_VERIFIED,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_GATEWAY,

                'expected_version' => (int) $reservation->row_version,

                'legacy_status' => GFCB_Reservation::STATUS_PAID,

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                    'reference'      => sanitize_text_field( $reference ),
                ],
            ]
        );
    }

    /**
     * ثبت پرداخت موفق برای سفارش با تأیید مدیر.
     *
     * این متد فقط وضعیت پرداخت را ثبت می‌کند و موجودی را تغییر نمی‌دهد.
     *
     * @return true|WP_Error
     */
    public static function payment_verified_manual(
        int $reservation_id,
        int $transaction_id,
        string $gateway,
        string $reference = ''
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'manual_payment_reservation_not_found',
                'سفارش پرداخت‌شده یافت نشد.'
            );
        }

        $approval_mode = GFCB_Approval::sanitize_mode(
            (string) (
                $reservation->approval_mode
                ?? GFCB_Approval::MODE_AUTO
            ),
            false
        );

        if ( $approval_mode !== GFCB_Approval::MODE_MANUAL ) {
            return new WP_Error(
                'manual_payment_mode_mismatch',
                'سفارش در حالت تأیید مدیر نیست.'
            );
        }

        $activated = self::activate_legacy(
            $reservation_id,
            [
                'actor_type' => GFCB_Reservation_Events::ACTOR_GATEWAY,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                    $reservation_id
                ),

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                    'approval_mode'  => GFCB_Approval::MODE_MANUAL,
                ],
            ]
        );

        if ( is_wp_error( $activated ) ) {
            return $activated;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'manual_payment_activated_reservation_not_found',
                'سفارش پس از فعال‌سازی workflow یافت نشد.'
            );
        }

        return self::transition(
            $reservation_id,
            [
                'payment_status' => GFCB_Order_Status::PAYMENT_PAID,
            ],
            [
                'event_type' => GFCB_Reservation_Events::PAYMENT_VERIFIED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::PAYMENT_VERIFIED,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_GATEWAY,

                'expected_version' => (int) $reservation->row_version,

                'legacy_status' => GFCB_Reservation::STATUS_PAID,

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                    'reference'      => sanitize_text_field( $reference ),
                    'approval_mode'  => GFCB_Approval::MODE_MANUAL,
                ],
            ]
        );
    }
    
    /**
     * ثبت پرداخت ناموفق یا انصراف از درگاه.
     *
     * order_status فعال باقی می‌ماند تا پرداخت مجدد ممکن باشد.
     *
     * @return true|WP_Error
     */
    public static function mark_payment_failed(
        int $reservation_id,
        int $transaction_id,
        bool $cancelled,
        string $gateway = '',
        string $error_message = ''
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'failed_payment_reservation_not_found',
                'سفارش مرتبط با پرداخت ناموفق یافت نشد.'
            );
        }

        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            /*
             * فعال‌سازی قبل از تغییر status legacy انجام می‌شود تا
             * order_status از pending به active تفسیر شود، نه cancelled.
             */
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_GATEWAY,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'context' => [
                        'transaction_id' => $transaction_id,
                        'gateway'        => sanitize_key( $gateway ),
                    ],
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'failed_payment_activated_reservation_not_found',
                    'سفارش پس از فعال‌سازی Workflow یافت نشد.'
                );
            }
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['order_status']
            !== GFCB_Order_Status::ORDER_ACTIVE
        ) {
            return new WP_Error(
                'failed_payment_order_not_active',
                'پرداخت ناموفق برای سفارش غیرفعال قابل ثبت نیست.'
            );
        }

        $target_payment_status = $cancelled
            ? GFCB_Order_Status::PAYMENT_CANCELLED
            : GFCB_Order_Status::PAYMENT_FAILED;

        if (
            $state['payment_status']
            === $target_payment_status
        ) {
            return true;
        }

        if (
            ! in_array(
                $state['payment_status'],
                [
                    GFCB_Order_Status::PAYMENT_UNPAID,
                    GFCB_Order_Status::PAYMENT_PENDING,
                ],
                true
            )
        ) {
            return new WP_Error(
                'failed_payment_source_status_invalid',
                'وضعیت فعلی پرداخت برای ثبت شکست معتبر نیست.'
            );
        }

        $event_type = $cancelled
            ? GFCB_Reservation_Events::PAYMENT_CANCELLED
            : GFCB_Reservation_Events::PAYMENT_FAILED;

        $legacy_status = $cancelled
            ? GFCB_Reservation::STATUS_CANCELLED
            : GFCB_Reservation::STATUS_PENDING;

        $error_message = sanitize_text_field(
            $error_message
        );

        return self::transition(
            $reservation_id,
            [
                'payment_status' => $target_payment_status,
            ],
            [
                'event_type' => $event_type,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    $event_type,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_GATEWAY,

                'expected_version' => (int) (
                    $reservation->row_version ?? 1
                ),

                'legacy_status' => $legacy_status,

                'note' => $error_message,

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                ],
            ]
        );
    }
    
    /**
     * بازگرداندن پرداخت failed/cancelled به pending.
     *
     * @return true|WP_Error
     */
    public static function restart_payment(
        int $reservation_id,
        string $actor_type,
        int $actor_id = 0
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'restart_payment_reservation_not_found',
                'سفارش موردنظر برای پرداخت مجدد یافت نشد.'
            );
        }

        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            return new WP_Error(
                'restart_payment_legacy_reservation',
                'این سفارش هنوز از Workflow پرداخت جدید استفاده نمی‌کند.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['order_status']
            !== GFCB_Order_Status::ORDER_ACTIVE
        ) {
            return new WP_Error(
                'restart_payment_order_not_active',
                'سفارش لغوشده، تکمیل‌شده یا آرشیوشده قابل پرداخت مجدد نیست.'
            );
        }

        if (
            $state['refund_status']
            !== GFCB_Order_Status::REFUND_NONE
        ) {
            return new WP_Error(
                'restart_payment_refund_exists',
                'سفارش دارای پرونده بازپرداخت قابل پرداخت مجدد نیست.'
            );
        }

        if (
            $state['payment_status']
            === GFCB_Order_Status::PAYMENT_PENDING
        ) {
            return true;
        }

        if (
            ! in_array(
                $state['payment_status'],
                [
                    GFCB_Order_Status::PAYMENT_UNPAID,
                    GFCB_Order_Status::PAYMENT_FAILED,
                    GFCB_Order_Status::PAYMENT_CANCELLED,
                ],
                true
            )
        ) {
            return new WP_Error(
                'restart_payment_status_invalid',
                'این سفارش در وضعیت قابل پرداخت مجدد نیست.'
            );
        }

        $actor_type = self::sanitize_actor_type(
            $actor_type
        );

        return self::transition(
            $reservation_id,
            [
                'payment_status' => GFCB_Order_Status::PAYMENT_PENDING,
            ],
            [
                'event_type' => GFCB_Reservation_Events::PAYMENT_STARTED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::PAYMENT_STARTED,
                    $reservation_id,
                    'restart-v' . (int) (
                        $reservation->row_version ?? 1
                    )
                ),

                'actor_type' => $actor_type,
                'actor_id'   => absint( $actor_id ),

                'expected_version' => (int) (
                    $reservation->row_version ?? 1
                ),

                'legacy_status' => GFCB_Reservation::STATUS_PENDING,

                'note' => 'پرداخت مجدد سفارش آغاز شد.',
            ]
        );
    }
    
    private static function latest_verified_transaction(
        int $reservation_id
    ): ?object {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::transactions_table() . '
                 WHERE reservation_id = %d
                   AND status = %s
                 ORDER BY id DESC
                 LIMIT 1',
                $reservation_id,
                'verified'
            )
        );

        return $row ?: null;
    }
    
    /**
     * ثبت پرداخت دستی توسط مدیر.
     *
     * یک transaction verified با gateway=admin_manual می‌سازد و
     * سپس سفارش را با Workflow به paid منتقل می‌کند.
     *
     * @return int|WP_Error شناسه تراکنش
     */
    public static function mark_paid_by_admin(
        int $reservation_id,
        int $admin_id,
        string $reference = '',
        string $note = ''
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_admin_paid_reservation_id',
                'شناسه سفارش برای ثبت پرداخت معتبر نیست.'
            );
        }

        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_admin_paid_user_id',
                'مدیر ثبت‌کننده پرداخت معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'admin_paid_reservation_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                    'actor_id'   => $admin_id,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'note' => 'فعال‌سازی Workflow پیش از ثبت پرداخت دستی',
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'admin_paid_activated_reservation_not_found',
                    'سفارش پس از فعال‌سازی Workflow یافت نشد.'
                );
            }
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['order_status']
            !== GFCB_Order_Status::ORDER_ACTIVE
        ) {
            return new WP_Error(
                'admin_paid_order_not_active',
                'فقط سفارش فعال قابل علامت‌گذاری به‌عنوان پرداخت‌شده است.'
            );
        }

        if (
            $state['refund_status']
            !== GFCB_Order_Status::REFUND_NONE
        ) {
            return new WP_Error(
                'admin_paid_refund_exists',
                'سفارش دارای پرونده بازپرداخت قابل پرداخت دستی نیست.'
            );
        }

        if (
            $state['payment_status']
            === GFCB_Order_Status::PAYMENT_PAID
        ) {
            $latest_transaction = self::latest_verified_transaction(
                $reservation_id
            );

            return $latest_transaction
                ? (int) $latest_transaction->id
                : 0;
        }

        if (
            $state['payment_status']
            === GFCB_Order_Status::PAYMENT_REFUNDED
        ) {
            return new WP_Error(
                'admin_paid_order_refunded',
                'سفارش بازپرداخت‌شده قابل پرداخت مجدد دستی نیست.'
            );
        }

        /*
         * Workflow انتقال مستقیم failed/cancelled/unpaid به paid را
         * نمی‌پذیرد. ابتدا وضعیت به pending برمی‌گردد و سپس تراکنش
         * دستی verified ثبت می‌شود.
         */
        if (
            in_array(
                $state['payment_status'],
                [
                    GFCB_Order_Status::PAYMENT_UNPAID,
                    GFCB_Order_Status::PAYMENT_FAILED,
                    GFCB_Order_Status::PAYMENT_CANCELLED,
                ],
                true
            )
        ) {
            $restart_result = self::restart_payment(
                $reservation_id,
                GFCB_Reservation_Events::ACTOR_ADMIN,
                $admin_id
            );

            if ( is_wp_error( $restart_result ) ) {
                return $restart_result;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'admin_paid_restart_reload_failed',
                    'خواندن مجدد سفارش پس از آماده‌سازی پرداخت دستی ناموفق بود.'
                );
            }

            $state = GFCB_Order_Status::state(
                $reservation
            );

            if (
                $state['payment_status']
                !== GFCB_Order_Status::PAYMENT_PENDING
            ) {
                return new WP_Error(
                    'admin_paid_restart_state_invalid',
                    'وضعیت سفارش برای ثبت پرداخت دستی آماده نشد.'
                );
            }
        }

        $reference = sanitize_text_field(
            $reference
        );

        if ( $reference === '' ) {
            $reference = 'ADMIN-'
                . $reservation_id
                . '-'
                . current_time( 'timestamp' );
        }

        $note = sanitize_textarea_field(
            $note
        );

        $authority = 'admin:'
            . $reservation_id
            . ':'
            . wp_generate_uuid4();

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return new WP_Error(
                'admin_paid_transaction_start_failed',
                'شروع عملیات ثبت پرداخت دستی ناموفق بود.'
            );
        }

        $inserted = $wpdb->insert(
            GFCB_DB::transactions_table(),
            [
                'reservation_id' => $reservation_id,
                'gateway'        => 'admin_manual',
                'authority'      => $authority,
                'ref_id'         => $reference,
                'card_pan'       => null,
                'fee'            => 0,
                'amount'         => (float) $reservation->amount,
                'currency'       => strtoupper(
                    (string) $reservation->currency
                ),
                'status'         => 'verified',
                'gateway_status' => 'admin_verified',
                'error_code'     => '',
                'error_message'  => '',
                'created_at'     => current_time( 'mysql' ),
                'verified_at'    => current_time( 'mysql' ),
            ],
            [
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%f',
                '%f',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            ]
        );

        if ( false === $inserted ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'admin_paid_transaction_insert_failed',
                'ثبت تراکنش پرداخت دستی ناموفق بود.',
                [
                    'database_error' => (string) $wpdb->last_error,
                ]
            );
        }

        $transaction_id = (int) $wpdb->insert_id;

        $approval_mode = GFCB_Approval::sanitize_mode(
            (string) (
                $reservation->approval_mode
                ?? GFCB_Approval::MODE_AUTO
            ),
            false
        );

        if (
            $approval_mode
            === GFCB_Approval::MODE_MANUAL
        ) {
            $payment_result = self::payment_verified_manual(
                $reservation_id,
                $transaction_id,
                'admin_manual',
                $reference
            );
        } else {
            $payment_result = self::payment_verified_auto(
                $reservation_id,
                $transaction_id,
                'admin_manual',
                $reference
            );
        }

        if ( is_wp_error( $payment_result ) ) {
            $wpdb->query( 'ROLLBACK' );

            return $payment_result;
        }

        $committed = $wpdb->query(
            'COMMIT'
        );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'admin_paid_commit_failed',
                'نهایی‌کردن ثبت پرداخت دستی ناموفق بود.'
            );
        }

        if ( $note !== '' && class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::info(
                'payment',
                 'پرداخت دستی توسط مدیر ثبت شد.',
                [
                    'reservation_id' => $reservation_id,
                    'transaction_id' => $transaction_id,
                    'admin_id'       => $admin_id,
                    'reference'      => $reference,
                    'note'           => $note,
                ]
            );
        }

        do_action(
            'gfcb_reservation_payment_success',
            $reservation_id,
            $transaction_id
        );

        return $transaction_id;
    }
    
    /**
     * ثبت موجودی و تأیید سفارش پرداخت‌شده توسط مدیر.
     *
     * @return true|WP_Error
     */
    public static function confirm_paid_by_admin(
        int $reservation_id,
        int $admin_id,
        string $approval_note = ''
    ) {
        if ( $reservation_id <= 0 || $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_admin_confirmation_data',
                'اطلاعات تأیید مدیریتی معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'admin_confirmation_reservation_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                    'actor_id'   => $admin_id,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'note' => 'فعال‌سازی Workflow پیش از تأیید مدیریتی',
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );
        }

        if ( ! $reservation ) {
            return new WP_Error(
                'admin_confirmation_activated_reservation_not_found',
                'سفارش پس از فعال‌سازی Workflow یافت نشد.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['approval_status']
                === GFCB_Order_Status::APPROVAL_APPROVED
            && $state['inventory_status']
                === GFCB_Order_Status::INVENTORY_CONFIRMED
        ) {
            return true;
        }

        if (
            $state['order_status']
                !== GFCB_Order_Status::ORDER_ACTIVE
            || $state['payment_status']
                !== GFCB_Order_Status::PAYMENT_PAID
            || $state['refund_status']
                !== GFCB_Order_Status::REFUND_NONE
        ) {
            return new WP_Error(
                'admin_confirmation_state_invalid',
                'سفارش در وضعیت قابل تأیید مدیریتی نیست.'
            );
        }

        $transaction = self::latest_verified_transaction(
            $reservation_id
        );

        $transaction_id = $transaction
            ? (int) $transaction->id
            : 0;

        $reference = $transaction
            ? (string) $transaction->ref_id
            : '';

        if (
            $state['inventory_status']
            === GFCB_Order_Status::INVENTORY_NONE
        ) {
            $inventory_confirmed = GFCB_Inventory::confirm_booking_by_reservation(
                $reservation_id,
                $reference !== ''
                    ? $reference
                    : 'admin-confirm'
            );

            if ( ! $inventory_confirmed ) {
                $refund_result = self::require_inventory_refund(
                    $reservation_id,
                    $transaction_id,
                    'admin_manual',
                    $reference
                );

                if ( ! is_wp_error( $refund_result ) ) {
                    do_action(
                        'gfcb_reservation_refund_needed',
                        $reservation_id
                    );
                }

                return new WP_Error(
                    'admin_confirmation_inventory_failed',
                    'ثبت موجودی سفارش ناموفق بود و سفارش به بازپرداخت منتقل شد.'
                );
            }
        } elseif (
            $state['inventory_status']
            !== GFCB_Order_Status::INVENTORY_CONFIRMED
        ) {
            return new WP_Error(
                'admin_confirmation_inventory_state_invalid',
                'وضعیت موجودی سفارش برای تأیید معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'admin_confirmation_reload_failed',
                'خواندن مجدد سفارش پس از ثبت موجودی ناموفق بود.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        $approval_mode = GFCB_Approval::sanitize_mode(
            (string) (
                $reservation->approval_mode
                ?? GFCB_Approval::MODE_AUTO
            ),
            false
        );

        if (
            $approval_mode
            === GFCB_Approval::MODE_MANUAL
        ) {
            if (
                $state['approval_status']
                === GFCB_Order_Status::APPROVAL_NOT_REQUIRED
            ) {
                $pending_result = self::mark_manual_pending(
                    $reservation_id,
                    $transaction_id,
                    'admin_manual',
                    $reference
                );

                if ( is_wp_error( $pending_result ) ) {
                    return $pending_result;
                }

                $reservation = GFCB_Reservation::get(
                    $reservation_id
                );

                if ( ! $reservation ) {
                    return new WP_Error(
                        'admin_confirmation_pending_reload_failed',
                        'خواندن سفارش پس از ثبت انتظار تأیید ناموفق بود.'
                    );
                }
            }

            return self::approve_manual(
                $reservation_id,
                $admin_id,
                $approval_note,
                (int) $reservation->row_version
            );
        }

        return self::confirm_auto(
            $reservation_id,
            $transaction_id,
            'admin_manual',
            $reference
        );
    }
    
    /**
     * منقضی‌کردن سفارش پرداخت‌نشده توسط Cron.
     *
     * این متد موجودی یا اطلاعات مالی را حذف نمی‌کند.
     *
     * @return true|WP_Error
     */
    public static function expire_by_cron(
        int $reservation_id,
        string $reference = '',
        string $reason = ''
    ) {
        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_expire_reservation_id',
                'شناسه سفارش برای انقضا معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'expire_reservation_not_found',
                'سفارش موردنظر برای انقضا یافت نشد.'
            );
        }

        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            /*
             * فعال‌سازی پیش از تغییر status legacy انجام می‌شود تا
             * وضعیت اولیه از pending به active تفسیر شود.
             */
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_CRON,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'note' => 'فعال‌سازی Workflow پیش از انقضای خودکار سفارش',

                    'context' => [
                        'reference' => sanitize_text_field(
                            $reference
                        ),
                    ],
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'expire_activated_reservation_not_found',
                    'سفارش پس از فعال‌سازی Workflow یافت نشد.'
                );
            }
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['order_status']
            === GFCB_Order_Status::ORDER_EXPIRED
        ) {
            return true;
        }

        if (
            $state['order_status']
            !== GFCB_Order_Status::ORDER_ACTIVE
        ) {
            return new WP_Error(
                'expire_order_status_invalid',
                'این سفارش در وضعیت قابل انقضا نیست.'
            );
        }

        if (
            $state['payment_status']
            === GFCB_Order_Status::PAYMENT_PAID
            || $state['payment_status']
                === GFCB_Order_Status::PAYMENT_REFUNDED
        ) {
            return new WP_Error(
                'expire_paid_order_forbidden',
                'سفارش پرداخت‌شده قابل انقضای خودکار نیست.'
            );
        }

        if (
            $state['refund_status']
            !== GFCB_Order_Status::REFUND_NONE
        ) {
            return new WP_Error(
                'expire_refund_order_forbidden',
                'سفارش دارای بازپرداخت قابل انقضای خودکار نیست.'
            );
        }

        if (
            $state['inventory_status']
            !== GFCB_Order_Status::INVENTORY_NONE
        ) {
            return new WP_Error(
                'expire_inventory_exists',
                'سفارش دارای موجودی ثبت‌شده قابل انقضای خودکار نیست.'
            );
        }

        $changes = [
            'order_status' => GFCB_Order_Status::ORDER_EXPIRED,
        ];

        if (
            in_array(
                $state['payment_status'],
                [
                    GFCB_Order_Status::PAYMENT_UNPAID,
                    GFCB_Order_Status::PAYMENT_PENDING,
                    GFCB_Order_Status::PAYMENT_FAILED,
                ],
                true
            )
        ) {
            $changes['payment_status']
                = GFCB_Order_Status::PAYMENT_CANCELLED;
        }

        /*
         * اگر payment_status از قبل cancelled باشد، فقط order_status
         * به expired منتقل می‌شود.
         */
        $reference = sanitize_text_field(
            $reference
        );

        if ( $reference === '' ) {
            $reference = 'cron-expire-v'
                . (int) (
                    $reservation->row_version ?? 1
                );
        }

        $reason = sanitize_textarea_field(
            $reason
        );

        if ( $reason === '' ) {
            $reason = 'مهلت پرداخت سفارش به پایان رسید.';
        }

        return self::transition(
            $reservation_id,
            $changes,
            [
                'event_type' => GFCB_Reservation_Events::RESERVATION_EXPIRED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::RESERVATION_EXPIRED,
                    $reservation_id,
                    $reference
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_CRON,

                'expected_version' => (int) (
                    $reservation->row_version ?? 1
                ),

                'legacy_status' => GFCB_Reservation::STATUS_CANCELLED,

                'metadata' => [
                    'approval_due_at' => null,
                ],

                'note' => $reason,

                'context' => [
                    'reference' => $reference,
                ],
            ]
        );
    }
    
    /**
     * ثبت موجودی و ورود سفارش پرداخت‌شده به انتظار تأیید مدیر.
     *
     * این متد موجودی را ثبت نمی‌کند. باید فقط پس از موفقیت
     * GFCB_Inventory::confirm_booking_by_reservation() اجرا شود.
     *
     * @return true|WP_Error
     */
    public static function mark_manual_pending(
        int $reservation_id,
        int $transaction_id,
        string $gateway,
        string $reference = ''
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'manual_pending_reservation_not_found',
                'سفارش برای انتظار تأیید یافت نشد.'
            );
        }

        $approval_mode = GFCB_Approval::sanitize_mode(
            (string) (
                $reservation->approval_mode
                ?? GFCB_Approval::MODE_AUTO
            ),
            false
        );

        if ( $approval_mode !== GFCB_Approval::MODE_MANUAL ) {
            return new WP_Error(
                'manual_pending_mode_mismatch',
                'سفارش در حالت تأیید مدیر نیست.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['payment_status']
            !== GFCB_Order_Status::PAYMENT_PAID
        ) {
            return new WP_Error(
                'manual_pending_payment_not_paid',
                'سفارش پیش از ورود به انتظار تأیید باید پرداخت‌شده باشد.'
            );
        }

        $inventory_result = self::transition(
            $reservation_id,
            [
                'inventory_status' => GFCB_Order_Status::INVENTORY_CONFIRMED,
            ],
            [
                'event_type' => GFCB_Reservation_Events::INVENTORY_CONFIRMED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::INVENTORY_CONFIRMED,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_SYSTEM,

                'expected_version' => (int) $reservation->row_version,

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                    'reference'      => sanitize_text_field( $reference ),
                    'approval_mode'  => GFCB_Approval::MODE_MANUAL,
                ],
            ]
        );

        if ( is_wp_error( $inventory_result ) ) {
            return $inventory_result;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'manual_pending_inventory_reservation_not_found',
                'سفارش پس از ثبت موجودی یافت نشد.'
            );
        }

        $deadline_minutes = max(
            15,
            min(
                43200,
                absint(
                    $reservation->approval_deadline_minutes
                    ?? 1440
                )
            )
        );

        $approval_due_at = wp_date(
            'Y-m-d H:i:s',
            current_time( 'timestamp' )
                + ( $deadline_minutes * MINUTE_IN_SECONDS ),
            wp_timezone()
        );

        return self::transition(
            $reservation_id,
            [
                'approval_status' => GFCB_Order_Status::APPROVAL_PENDING,
            ],
            [
                'event_type' => GFCB_Reservation_Events::APPROVAL_PENDING,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::APPROVAL_PENDING,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_SYSTEM,

                'expected_version' => (int) $reservation->row_version,

                /*
                 * ستون قدیمی در حالت paid باقی می‌ماند تا بخش‌های
                 * قدیمی افزونه رزرو را confirmed تلقی نکنند.
                 */
                'legacy_status' => GFCB_Reservation::STATUS_PAID,

                'metadata' => [
                    'approval_due_at' => $approval_due_at,
                ],

                'context' => [
                    'transaction_id'  => $transaction_id,
                    'gateway'         => sanitize_key( $gateway ),
                    'reference'       => sanitize_text_field( $reference ),
                    'deadline_minutes'=> $deadline_minutes,
                    'approval_due_at' => $approval_due_at,
                ],
            ]
        );
    }
    
    /**
     * تأیید نهایی سفارش دستی توسط مدیر.
     *
     * موجودی سفارش قبلاً هنگام پرداخت ثبت شده و در این متد
     * دوباره تغییر نمی‌کند.
     *
     * @return true|WP_Error
     */
    public static function approve_manual(
        int $reservation_id,
        int $admin_id,
        string $approval_note = '',
        ?int $expected_version = null
    ) {
        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_approval_admin',
                'مدیر تأییدکننده معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'manual_approval_reservation_not_found',
                'سفارش موردنظر برای تأیید یافت نشد.'
            );
        }

        $approval_mode = GFCB_Approval::sanitize_mode(
            (string) (
                $reservation->approval_mode
                ?? GFCB_Approval::MODE_AUTO
            ),
            false
        );

        if ( $approval_mode !== GFCB_Approval::MODE_MANUAL ) {
            return new WP_Error(
                'manual_approval_mode_mismatch',
                'این سفارش نیازمند تأیید دستی نیست.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['payment_status']
            !== GFCB_Order_Status::PAYMENT_PAID
        ) {
            return new WP_Error(
                'manual_approval_payment_not_paid',
                'سفارش پرداخت‌نشده قابل تأیید نیست.'
            );
        }

        if (
            $state['inventory_status']
            !== GFCB_Order_Status::INVENTORY_CONFIRMED
        ) {
            return new WP_Error(
                'manual_approval_inventory_not_confirmed',
                'موجودی سفارش پیش از تأیید مدیر ثبت نشده است.'
            );
        }

        if (
            $state['approval_status']
            === GFCB_Order_Status::APPROVAL_APPROVED
        ) {
            return true;
        }

        if (
            $state['approval_status']
            !== GFCB_Order_Status::APPROVAL_PENDING
        ) {
            return new WP_Error(
                'manual_approval_status_invalid',
                'سفارش در وضعیت قابل تأیید نیست.'
            );
        }

        $expected_version = $expected_version !== null
            ? absint( $expected_version )
            : (int) $reservation->row_version;

        return self::transition(
            $reservation_id,
            [
                'approval_status' => GFCB_Order_Status::APPROVAL_APPROVED,
            ],
            [
                'event_type' => GFCB_Reservation_Events::APPROVAL_APPROVED,

                /*
                 * برای هر سفارش فقط یک تأیید نهایی معتبر است.
                 */
                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::APPROVAL_APPROVED,
                    $reservation_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                'actor_id'   => $admin_id,

                'expected_version' => $expected_version,

                'legacy_status' => GFCB_Reservation::STATUS_CONFIRMED,

                'metadata' => [
                    'approval_reviewed_at' => current_time( 'mysql' ),
                    'approval_reviewed_by' => $admin_id,
                    'approval_note'        => sanitize_textarea_field(
                        $approval_note
                    ),
                    'rejection_reason'     => null,
                ],

                'note' => sanitize_textarea_field(
                    $approval_note
                ),

                'context' => [
                    'automatic' => 0,
                ],
            ]
        );
    }

    /**
     * رد سفارش پرداخت‌شده توسط مدیر.
     *
     * آزادسازی موجودی، افزودنی، کوپن، تغییر وضعیت و ساخت پرونده
     * بازپرداخت داخل یک transaction انجام می‌شود.
     *
     * @return true|WP_Error
     */
    public static function reject_manual(
        int $reservation_id,
        int $admin_id,
        string $rejection_reason,
        string $approval_note = '',
        ?int $expected_version = null
    ) {
        global $wpdb;

        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_rejection_admin',
                'مدیر ردکننده سفارش معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'manual_rejection_reservation_not_found',
                'سفارش موردنظر برای رد یافت نشد.'
            );
        }

        $approval_mode = GFCB_Approval::sanitize_mode(
            (string) (
                $reservation->approval_mode
                ?? GFCB_Approval::MODE_AUTO
            ),
            false
        );

        if ( $approval_mode !== GFCB_Approval::MODE_MANUAL ) {
            return new WP_Error(
                'manual_rejection_mode_mismatch',
                'این سفارش در حالت تأیید مدیر نیست.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        /*
         * فراخوانی تکراری پس از موفقیت عملیات باید بی‌اثر باشد.
         */
        if (
            $state['approval_status']
                === GFCB_Order_Status::APPROVAL_REJECTED
            && in_array(
                $state['refund_status'],
                [
                    GFCB_Order_Status::REFUND_REQUIRED,
                    GFCB_Order_Status::REFUND_PENDING,
                    GFCB_Order_Status::REFUND_PROCESSING,
                    GFCB_Order_Status::REFUND_COMPLETED,
                ],
                true
            )
        ) {
            return true;
        }

        if (
            $state['payment_status']
            !== GFCB_Order_Status::PAYMENT_PAID
        ) {
            return new WP_Error(
                'manual_rejection_payment_not_paid',
                'سفارش پرداخت‌نشده از این مسیر قابل رد نیست.'
            );
        }

        if (
            $state['approval_status']
            !== GFCB_Order_Status::APPROVAL_PENDING
        ) {
            return new WP_Error(
                'manual_rejection_status_invalid',
                'سفارش در وضعیت قابل رد نیست.'
            );
        }

        if (
            $state['inventory_status']
            !== GFCB_Order_Status::INVENTORY_CONFIRMED
        ) {
            return new WP_Error(
                'manual_rejection_inventory_not_confirmed',
                'موجودی قطعی سفارش برای آزادسازی یافت نشد.'
            );
        }

        $rejection_reason = sanitize_textarea_field(
            $rejection_reason
        );

        if (
            ! empty( $reservation->approval_require_reason )
            && $rejection_reason === ''
        ) {
            return new WP_Error(
                'manual_rejection_reason_required',
                'ثبت دلیل رد سفارش الزامی است.'
            );
        }

        $approval_note = sanitize_textarea_field(
            $approval_note
        );

        $expected_version = $expected_version !== null
            ? absint( $expected_version )
            : (int) $reservation->row_version;

        if ( $expected_version <= 0 ) {
            return new WP_Error(
                'manual_rejection_version_invalid',
                'نسخه سفارش برای رد معتبر نیست.'
            );
        }

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return new WP_Error(
                'manual_rejection_transaction_failed',
                'شروع عملیات رد سفارش ناموفق بود.'
            );
        }

        /*
         * قفل ردیف سفارش پیش از تغییر منابع.
         */
        $locked_row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, row_version, workflow_version,
                        approval_status, payment_status,
                        inventory_status, refund_status
                 FROM ' . GFCB_DB::reservations_table() . '
                 WHERE id = %d
                 FOR UPDATE',
                $reservation_id
            )
        );

        if ( ! $locked_row ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'manual_rejection_lock_failed',
                'قفل‌کردن سفارش برای رد ناموفق بود.'
            );
        }

        if (
            (int) $locked_row->row_version
            !== $expected_version
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'manual_rejection_concurrent_change',
                'این سفارش توسط مدیر یا فرایند دیگری تغییر کرده است. صفحه را تازه کنید.'
            );
        }

        if (
            (int) $locked_row->workflow_version
            < GFCB_Order_Status::WORKFLOW_V1
            || (string) $locked_row->approval_status
                !== GFCB_Order_Status::APPROVAL_PENDING
            || (string) $locked_row->payment_status
                !== GFCB_Order_Status::PAYMENT_PAID
            || (string) $locked_row->inventory_status
                !== GFCB_Order_Status::INVENTORY_CONFIRMED
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'manual_rejection_locked_state_invalid',
                'وضعیت سفارش پس از قفل‌شدن دیگر قابل رد نیست.'
            );
        }

        $released = GFCB_Inventory::release_confirmed_resources_for_refund(
            $reservation_id
        );

        if ( is_wp_error( $released ) ) {
            $wpdb->query( 'ROLLBACK' );

            return $released;
        }

        $transition_result = self::transition(
            $reservation_id,
            [
                'approval_status'  => GFCB_Order_Status::APPROVAL_REJECTED,
                'inventory_status' => GFCB_Order_Status::INVENTORY_RELEASED,
                'refund_status'    => GFCB_Order_Status::REFUND_REQUIRED,
            ],
            [
                'event_type' => GFCB_Reservation_Events::APPROVAL_REJECTED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::APPROVAL_REJECTED,
                    $reservation_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                'actor_id'   => $admin_id,

                'expected_version' => $expected_version,

                'legacy_status' => GFCB_Reservation::STATUS_REFUND_NEEDED,

                'metadata' => [
                    'approval_reviewed_at' => current_time( 'mysql' ),
                    'approval_reviewed_by' => $admin_id,
                    'approval_note'        => $approval_note,
                    'rejection_reason'     => $rejection_reason,
                    'approval_due_at'      => null,
                    'refund_needed'        => 1,
                    'refund_flagged_at'    => current_time( 'mysql' ),
                ],

                'note' => $rejection_reason,

                'context' => [
                    'automatic'                => 0,
                    'bookings_released'         => (int) $released['bookings_released'],
                    'addon_bookings_released'   => (int) $released['addon_bookings_released'],
                    'coupon_id'                 => (int) $released['coupon_id'],
                    'coupon_updated'            => (int) $released['coupon_updated'],
                ],
            ]
        );

        if ( is_wp_error( $transition_result ) ) {
            $wpdb->query( 'ROLLBACK' );

            return $transition_result;
        }

        $refund_result = GFCB_Refunds::require_refund(
            $reservation_id,
            GFCB_Refunds::REASON_APPROVAL_REJECTED,
            [
                'requested_by' => $admin_id,
                'reason_note'   => $rejection_reason,
            ]
        );

        if ( is_wp_error( $refund_result ) ) {
            $wpdb->query( 'ROLLBACK' );

            return $refund_result;
        }

        $committed = $wpdb->query(
            'COMMIT'
        );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'manual_rejection_commit_failed',
                'نهایی‌کردن عملیات رد سفارش ناموفق بود.'
            );
        }

        if (
            ! empty( $released['coupon_id'] )
            && class_exists( 'GFCB_Coupons' )
        ) {
            GFCB_Coupons::flush_all_cache();
        }

        do_action(
            'gfcb_reservation_rejected_by_admin',
            $reservation_id,
            $admin_id,
            $rejection_reason,
            (int) $refund_result
        );

        return true;
    }

    /**
     * لغو سفارش توسط مدیر.
     *
     * سفارش پرداخت‌شده به refund_required منتقل می‌شود.
     * سفارش پرداخت‌نشده بدون پرونده بازپرداخت لغو می‌شود.
     *
     * @return true|WP_Error
     */
    public static function cancel_by_admin(
        int $reservation_id,
        int $admin_id,
        string $reason = '',
        ?int $expected_version = null
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_cancel_reservation_id',
                'شناسه سفارش برای لغو معتبر نیست.'
            );
        }

        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_cancel_admin_id',
                'مدیر لغوکننده سفارش معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'cancel_reservation_not_found',
                'سفارش موردنظر برای لغو یافت نشد.'
            );
        }

        $reason = sanitize_textarea_field(
            $reason
        );

        if ( $reason === '' ) {
            $reason = 'لغو سفارش توسط مدیر';
        }

        /*
         * سفارش legacy پیش از لغو به مدل چندمحوری منتقل می‌شود.
         */
        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                    'actor_id'   => $admin_id,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'note' => 'فعال‌سازی Workflow پیش از لغو سفارش',
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'cancel_activated_reservation_not_found',
                    'سفارش پس از فعال‌سازی Workflow یافت نشد.'
                );
            }
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        /*
         * عملیات قبلاً کامل شده است.
         */
        if (
            $state['order_status']
                === GFCB_Order_Status::ORDER_CANCELLED
            && (
                $state['payment_status']
                    !== GFCB_Order_Status::PAYMENT_PAID
                || in_array(
                    $state['refund_status'],
                    [
                        GFCB_Order_Status::REFUND_REQUIRED,
                        GFCB_Order_Status::REFUND_PENDING,
                        GFCB_Order_Status::REFUND_PROCESSING,
                        GFCB_Order_Status::REFUND_COMPLETED,
                    ],
                    true
                )
            )
        ) {
            return true;
        }

        if (
            $state['order_status']
            !== GFCB_Order_Status::ORDER_ACTIVE
        ) {
            return new WP_Error(
                'cancel_order_status_invalid',
                'این سفارش در وضعیت قابل لغو نیست.'
            );
        }

        $expected_version = $expected_version !== null
            ? absint( $expected_version )
            : (int) ( $reservation->row_version ?? 1 );

        if ( $expected_version <= 0 ) {
            return new WP_Error(
                'cancel_expected_version_invalid',
                'نسخه سفارش برای لغو معتبر نیست.'
            );
        }

        $is_paid = (
            $state['payment_status']
            === GFCB_Order_Status::PAYMENT_PAID
        );

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return new WP_Error(
                'cancel_transaction_start_failed',
                'شروع عملیات لغو سفارش ناموفق بود.'
            );
        }

        $locked_row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT
                    id,
                    row_version,
                    workflow_version,
                    order_status,
                    payment_status,
                    approval_status,
                    inventory_status,
                    refund_status
                 FROM ' . GFCB_DB::reservations_table() . '
                 WHERE id = %d
                 FOR UPDATE',
                $reservation_id
            )
        );

        if ( ! $locked_row ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'cancel_reservation_lock_failed',
                'قفل‌کردن سفارش برای لغو ناموفق بود.'
            );
        }

        if (
            (int) $locked_row->row_version
            !== $expected_version
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'cancel_concurrent_change',
                'سفارش توسط مدیر یا فرایند دیگری تغییر کرده است. صفحه را تازه کنید.'
            );
        }

        if (
            (int) $locked_row->workflow_version
            < GFCB_Order_Status::WORKFLOW_V1
            || (string) $locked_row->order_status
                !== GFCB_Order_Status::ORDER_ACTIVE
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'cancel_locked_state_invalid',
                'وضعیت سفارش پس از قفل‌شدن دیگر قابل لغو نیست.'
            );
        }

        $released = [
            'bookings_released'       => 0,
            'addon_bookings_released' => 0,
            'coupon_id'               => 0,
            'coupon_updated'          => 0,
        ];

        /*
         * فقط اگر موجودی قطعی ثبت شده باشد منابع آزاد می‌شوند.
         */
        if (
            (string) $locked_row->inventory_status
            === GFCB_Order_Status::INVENTORY_CONFIRMED
        ) {
            $released = GFCB_Inventory::release_confirmed_resources_for_refund(
                $reservation_id
            );

            if ( is_wp_error( $released ) ) {
                $wpdb->query( 'ROLLBACK' );

                return $released;
            }
        }

        $changes = [
            'order_status' => GFCB_Order_Status::ORDER_CANCELLED,
        ];

        $metadata = [
            'approval_due_at' => null,
        ];

        $legacy_status = GFCB_Reservation::STATUS_CANCELLED;

        /*
         * سفارش پرداخت‌شده باید به بازپرداخت کامل منتقل شود.
         */
        if ( $is_paid ) {
            if (
                $state['inventory_status']
                === GFCB_Order_Status::INVENTORY_CONFIRMED
            ) {
                $changes['inventory_status']
                    = GFCB_Order_Status::INVENTORY_RELEASED;
            }

            if (
                $state['approval_status']
                === GFCB_Order_Status::APPROVAL_PENDING
            ) {
                $changes['approval_status']
                    = GFCB_Order_Status::APPROVAL_REJECTED;

                $metadata['approval_reviewed_at']
                    = current_time( 'mysql' );

                $metadata['approval_reviewed_by']
                    = $admin_id;

                $metadata['rejection_reason']
                    = $reason;
            }

            if (
                $state['refund_status']
                === GFCB_Order_Status::REFUND_NONE
            ) {
                $changes['refund_status']
                    = GFCB_Order_Status::REFUND_REQUIRED;
            }

            $metadata['refund_needed'] = 1;
            $metadata['refund_flagged_at']
                = current_time( 'mysql' );

            $legacy_status
                = GFCB_Reservation::STATUS_REFUND_NEEDED;
        } else {
            if (
                in_array(
                    $state['payment_status'],
                    [
                        GFCB_Order_Status::PAYMENT_UNPAID,
                        GFCB_Order_Status::PAYMENT_PENDING,
                        GFCB_Order_Status::PAYMENT_FAILED,
                    ],
                    true
                )
            ) {
                $changes['payment_status']
                    = GFCB_Order_Status::PAYMENT_CANCELLED;
            }
        }

        $transition_result = self::transition(
            $reservation_id,
            $changes,
            [
                'event_type' => GFCB_Reservation_Events::RESERVATION_CANCELLED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::RESERVATION_CANCELLED,
                    $reservation_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                'actor_id'   => $admin_id,

                'expected_version' => $expected_version,

                'legacy_status' => $legacy_status,
                'metadata'      => $metadata,
                'note'          => $reason,

                'context' => [
                    'paid'                    => $is_paid ? 1 : 0,
                    'bookings_released'       => (int) $released['bookings_released'],
                    'addon_bookings_released' => (int) $released['addon_bookings_released'],
                    'coupon_id'               => (int) $released['coupon_id'],
                    'coupon_updated'          => (int) $released['coupon_updated'],
                ],
            ]
        );

        if ( is_wp_error( $transition_result ) ) {
            $wpdb->query( 'ROLLBACK' );

            return $transition_result;
        }

        $refund_id = 0;

        if ( $is_paid ) {
            $refund_result = GFCB_Refunds::require_refund(
                $reservation_id,
                GFCB_Refunds::REASON_ADMIN_CANCELLED,
                [
                    'requested_by' => $admin_id,
                    'reason_note'   => $reason,
                ]
            );

            if ( is_wp_error( $refund_result ) ) {
                $wpdb->query( 'ROLLBACK' );

                return $refund_result;
            }

            $refund_id = (int) $refund_result;
        }

        $committed = $wpdb->query(
            'COMMIT'
        );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'cancel_commit_failed',
                'نهایی‌کردن عملیات لغو سفارش ناموفق بود.'
            );
        }

        if (
            ! empty( $released['coupon_id'] )
            && class_exists( 'GFCB_Coupons' )
        ) {
            GFCB_Coupons::flush_all_cache();
        }

        do_action(
            'gfcb_reservation_cancelled_workflow',
            $reservation_id,
            $admin_id,
            $reason,
            $refund_id
        );

        return true;
    }
    
    /**
     * آرشیو سفارش توسط مدیر بدون حذف سوابق وابسته.
     *
     * @return true|WP_Error
     */
    public static function archive_by_admin(
        int $reservation_id,
        int $admin_id,
        string $reason = '',
        ?int $expected_version = null
    ) {
        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_archive_reservation_id',
                'شناسه سفارش برای آرشیو معتبر نیست.'
            );
        }

        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_archive_admin_id',
                'مدیر آرشیوکننده سفارش معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'archive_reservation_not_found',
                'سفارش موردنظر برای آرشیو یافت نشد.'
            );
        }

        $was_legacy = (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        );

        if ( $was_legacy ) {
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                    'actor_id'   => $admin_id,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'note' => 'فعال‌سازی Workflow پیش از آرشیو سفارش',
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'archive_activated_reservation_not_found',
                    'سفارش پس از فعال‌سازی Workflow یافت نشد.'
                );
            }
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['order_status']
            === GFCB_Order_Status::ORDER_ARCHIVED
        ) {
            return true;
        }

        if (
            ! in_array(
                $state['order_status'],
                [
                    GFCB_Order_Status::ORDER_ACTIVE,
                    GFCB_Order_Status::ORDER_COMPLETED,
                    GFCB_Order_Status::ORDER_CANCELLED,
                    GFCB_Order_Status::ORDER_EXPIRED,
                ],
                true
            )
        ) {
            return new WP_Error(
                'archive_order_status_invalid',
                'این سفارش در وضعیت قابل آرشیو نیست.'
            );
        }

        if ( $was_legacy ) {
            $expected_version = (int) (
                $reservation->row_version ?? 1
            );
        } else {
            $expected_version = $expected_version !== null
                ? absint( $expected_version )
                : (int) ( $reservation->row_version ?? 1 );
        }

        if ( $expected_version <= 0 ) {
            return new WP_Error(
                'archive_expected_version_invalid',
                'نسخه سفارش برای آرشیو معتبر نیست.'
            );
        }

        $reason = sanitize_textarea_field(
            $reason
        );

        if ( $reason === '' ) {
            $reason = 'آرشیو سفارش توسط مدیر';
        }

        $result = self::transition(
            $reservation_id,
            [
                'order_status' => GFCB_Order_Status::ORDER_ARCHIVED,
            ],
            [
                'event_type' => GFCB_Reservation_Events::RESERVATION_ARCHIVED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::RESERVATION_ARCHIVED,
                    $reservation_id,
                    'v' . $expected_version
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                'actor_id'   => $admin_id,

                'expected_version' => $expected_version,

                'metadata' => [
                    'archived_at' => current_time( 'mysql' ),
                    'archived_by' => $admin_id,
                    'archive_reason' => $reason,

                    'archive_previous_order_status' => (
                        $state['order_status']
                    ),
                ],

                'note' => $reason,

                'context' => [
                    'financial_history' => GFCB_Reservation::has_financial_history(
                        $reservation_id
                    ) ? 1 : 0,
                ],
            ]
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        do_action(
            'gfcb_reservation_archived',
            $reservation_id,
            $admin_id,
            $reason
        );

        return true;
    }
    
    public static function reopen_cancelled_by_admin(
        int $reservation_id,
        int $admin_id,
        string $reason = '',
        ?int $expected_version = null
    ) {
        if (
            $reservation_id <= 0
            || $admin_id <= 0
        ) {
            return new WP_Error(
                'invalid_reopen_cancelled_data',
                'اطلاعات بازگشایی سفارش معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'reopen_cancelled_reservation_not_found',
                'سفارش لغوشده یافت نشد.'
            );
        }

        if (
            (int) (
                $reservation->workflow_version
                ?? 0
            ) < GFCB_Order_Status::WORKFLOW_V1
        ) {
            return new WP_Error(
                'reopen_cancelled_legacy_not_supported',
                'بازگشایی سفارش Legacy پشتیبانی نمی‌شود.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['order_status']
            !== GFCB_Order_Status::ORDER_CANCELLED
        ) {
            return new WP_Error(
                'reopen_order_not_cancelled',
                'فقط سفارش لغوشده قابل بازگشایی است.'
            );
        }

        if (
            $state['refund_status']
            !== GFCB_Order_Status::REFUND_NONE
            || ! empty(
                $reservation->refund_needed
            )
        ) {
            return new WP_Error(
                'reopen_cancelled_refund_exists',
                'سفارش دارای پرونده بازپرداخت است و قبل از بازگشایی باید وضعیت بازپرداخت تعیین تکلیف شود.'
            );
        }

        if (
            $state['payment_status']
            === GFCB_Order_Status::PAYMENT_REFUNDED
        ) {
            return new WP_Error(
                'reopen_cancelled_already_refunded',
                'سفارش بازپرداخت‌شده قابل بازگشایی مستقیم نیست.'
            );
        }

        if (
            $state['payment_status']
            === GFCB_Order_Status::PAYMENT_PAID
        ) {
            return new WP_Error(
                'reopen_cancelled_paid_not_supported',
                'بازگشایی سفارش لغوشده پرداخت‌شده نیازمند عملیات جداگانه بازیابی موجودی و لغو Refund است.'
            );
        }

        if (
            $state['inventory_status']
            === GFCB_Order_Status::INVENTORY_CONFIRMED
        ) {
            return new WP_Error(
                'reopen_cancelled_inventory_still_confirmed',
                'سفارش لغوشده هنوز موجودی Confirmed دارد و قابل بازگشایی نیست.'
            );
        }

        $allowed_payment_statuses = [
            GFCB_Order_Status::PAYMENT_UNPAID,
            GFCB_Order_Status::PAYMENT_PENDING,
            GFCB_Order_Status::PAYMENT_FAILED,
            GFCB_Order_Status::PAYMENT_CANCELLED,
        ];

        if (
            ! in_array(
                $state['payment_status'],
                $allowed_payment_statuses,
                true
            )
        ) {
            return new WP_Error(
                'reopen_cancelled_payment_status_invalid',
                'وضعیت پرداخت سفارش برای بازگشایی معتبر نیست.'
            );
        }

        $expected_version = $expected_version !== null
            ? absint( $expected_version )
            : (int) (
                $reservation->row_version
                ?? 1
            );

        $changes = [
            'order_status'
                => GFCB_Order_Status::ORDER_ACTIVE,
        ];

        if (
            $state['payment_status']
            !== GFCB_Order_Status::PAYMENT_PENDING
        ) {
            $changes['payment_status']
                = GFCB_Order_Status::PAYMENT_PENDING;
        }

        $reason = sanitize_textarea_field(
            $reason
        );

        if ( $reason === '' ) {
            $reason = 'بازگشایی سفارش لغوشده توسط مدیر';
        }

        $result = self::transition(
            $reservation_id,
            $changes,
            [
                'event_type'
                    => GFCB_Reservation_Events::RESERVATION_REOPENED,

                'idempotency_key'
                    => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::RESERVATION_REOPENED,
                        $reservation_id,
                        'v' . $expected_version
                    ),

                'actor_type'
                    => GFCB_Reservation_Events::ACTOR_ADMIN,

                'actor_id' => $admin_id,

                'expected_version' => $expected_version,

                'legacy_status'
                    => GFCB_Reservation::STATUS_PENDING,

                'metadata' => [
                    'approval_due_at' => null,
                    'refund_needed'   => 0,
                    'refund_flagged_at' => null,
                    'refund_resolved_at'=> null,
                ],

                'note' => $reason,

                'context' => [
                    'previous_payment_status'
                        => $state['payment_status'],

                    'new_payment_status'
                        => GFCB_Order_Status::PAYMENT_PENDING,
                ],
            ]
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        do_action(
            'gfcb_reservation_reopened_workflow',
            $reservation_id,
            $admin_id,
            $reason
        );

        return true;
    }
    
    /**
     * تشخیص وضعیت مناسب برای سفارش‌های قدیمی آرشیوشده که
     * archive_previous_order_status ندارند.
     */
    private static function infer_restore_order_status(
        object $reservation
    ): string {
        $previous_status = sanitize_key(
            (string) (
                $reservation->archive_previous_order_status
                ?? ''
            )
        );

        if (
            in_array(
                $previous_status,
                [
                    GFCB_Order_Status::ORDER_ACTIVE,
                    GFCB_Order_Status::ORDER_COMPLETED,
                    GFCB_Order_Status::ORDER_CANCELLED,
                    GFCB_Order_Status::ORDER_EXPIRED,
                ],
                true
            )
        ) {
            return $previous_status;
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['payment_status']
                === GFCB_Order_Status::PAYMENT_CANCELLED
        ) {
            return GFCB_Order_Status::ORDER_CANCELLED;
        }

        if (
            $state['payment_status']
                === GFCB_Order_Status::PAYMENT_REFUNDED
            || $state['refund_status']
                === GFCB_Order_Status::REFUND_COMPLETED
        ) {
            return GFCB_Order_Status::ORDER_COMPLETED;
        }

        if (
            ! empty( $reservation->first_reservation_date )
        ) {
            $reservation_timestamp = strtotime(
                (string) $reservation->first_reservation_date
                . ' 23:59:59'
            );

            if (
                $reservation_timestamp
                && $reservation_timestamp
                    < current_time( 'timestamp' )
            ) {
                return GFCB_Order_Status::ORDER_COMPLETED;
            }
        }

        return GFCB_Order_Status::ORDER_ACTIVE;
    }
    
    /**
     * بازیابی سفارش آرشیوشده.
     *
     * @return true|WP_Error
     */
    public static function restore_by_admin(
        int $reservation_id,
        int $admin_id,
        string $target_order_status = '',
        string $reason = '',
        ?int $expected_version = null
    ) {
        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_restore_reservation_id',
                'شناسه سفارش برای بازیابی معتبر نیست.'
            );
        }

        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_restore_admin_id',
                'مدیر بازیابی‌کننده سفارش معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'restore_reservation_not_found',
                'سفارش آرشیوشده یافت نشد.'
            );
        }

        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            return new WP_Error(
                'restore_legacy_reservation_not_supported',
                'سفارش موردنظر هنوز به Workflow جدید منتقل نشده است.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['order_status']
            !== GFCB_Order_Status::ORDER_ARCHIVED
        ) {
            return new WP_Error(
                'restore_order_not_archived',
                'این سفارش آرشیوشده نیست.'
            );
        }

        $target_order_status = sanitize_key(
            $target_order_status
        );

        if ( $target_order_status === '' ) {
            $target_order_status = self::infer_restore_order_status(
                $reservation
            );
        }

        if (
            ! in_array(
                $target_order_status,
                [
                    GFCB_Order_Status::ORDER_ACTIVE,
                    GFCB_Order_Status::ORDER_COMPLETED,
                    GFCB_Order_Status::ORDER_CANCELLED,
                    GFCB_Order_Status::ORDER_EXPIRED,
                ],
                true
            )
        ) {
            return new WP_Error(
                'invalid_restore_target_status',
                'وضعیت مقصد بازیابی معتبر نیست.'
            );
        }

        $expected_version = $expected_version !== null
            ? absint( $expected_version )
            : (int) ( $reservation->row_version ?? 1 );

        if ( $expected_version <= 0 ) {
            return new WP_Error(
                'restore_expected_version_invalid',
                'نسخه سفارش برای بازیابی معتبر نیست.'
            );
        }

        $reason = sanitize_textarea_field(
            $reason
        );

        if ( $reason === '' ) {
            $reason = 'بازیابی سفارش آرشیوشده توسط مدیر';
        }

        $result = self::transition(
            $reservation_id,
            [
                'order_status' => $target_order_status,
            ],
            [
                'event_type' => GFCB_Reservation_Events::RESERVATION_RESTORED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::RESERVATION_RESTORED,
                    $reservation_id,
                    'v' . $expected_version
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                'actor_id'   => $admin_id,

                'expected_version' => $expected_version,

                'metadata' => [
                    'archived_at'  => null,
                    'archived_by'  => 0,
                    'archive_reason'=> null,
                    'archive_previous_order_status'=> null,
                ],

                'note' => $reason,

                'context' => [
                    'restored_order_status'
                        => $target_order_status,
                ],
            ]
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        do_action(
            'gfcb_reservation_restored',
            $reservation_id,
            $admin_id,
            $target_order_status,
            $reason
        );

        return true;
    }

    /**
     * تکمیل بازپرداخت کامل سفارش توسط مدیر.
     *
     * رکورد refund و وضعیت سفارش در یک transaction تغییر می‌کنند.
     *
     * @return true|WP_Error
     */
    public static function complete_refund_by_admin(
        int $reservation_id,
        int $admin_id,
        array $args = []
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_complete_refund_reservation_id',
                'شناسه سفارش برای تکمیل بازپرداخت معتبر نیست.'
            );
        }

        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_complete_refund_admin_id',
                'مدیر ثبت‌کننده بازپرداخت معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'complete_refund_reservation_not_found',
                'سفارش موردنظر برای بازپرداخت یافت نشد.'
            );
        }

        /*
         * سفارش‌های legacy پیش از تسویه به Workflow جدید منتقل می‌شوند.
         */
        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                    'actor_id'   => $admin_id,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'note' => 'فعال‌سازی Workflow پیش از تکمیل بازپرداخت',
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'refund_activated_reservation_not_found',
                    'سفارش پس از فعال‌سازی Workflow یافت نشد.'
                );
            }
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        /*
         * عملیات قبلاً تکمیل شده است.
         */
        if (
            $state['payment_status']
                === GFCB_Order_Status::PAYMENT_REFUNDED
            && $state['refund_status']
                === GFCB_Order_Status::REFUND_COMPLETED
        ) {
            return true;
        }

        if (
            $state['payment_status']
            !== GFCB_Order_Status::PAYMENT_PAID
        ) {
            return new WP_Error(
                'complete_refund_payment_not_paid',
                'فقط سفارش پرداخت‌شده قابل ثبت به‌عنوان بازپرداخت‌شده است.'
            );
        }

        if (
            ! in_array(
                $state['refund_status'],
                [
                    GFCB_Order_Status::REFUND_REQUIRED,
                    GFCB_Order_Status::REFUND_PENDING,
                    GFCB_Order_Status::REFUND_PROCESSING,
                    GFCB_Order_Status::REFUND_FAILED,
                ],
                true
            )
        ) {
            return new WP_Error(
                'complete_refund_status_invalid',
                'این سفارش در وضعیت قابل تکمیل بازپرداخت نیست.'
            );
        }

        $method = sanitize_key(
            (string) (
                $args['method'] ?? 'manual'
            )
        );

        if ( $method === '' ) {
            $method = 'manual';
        }

        $reference = sanitize_text_field(
            (string) (
                $args['reference'] ?? ''
            )
        );

        $expected_version = isset( $args['expected_version'] )
            ? absint( $args['expected_version'] )
            : (int) ( $reservation->row_version ?? 1 );

        if ( $expected_version <= 0 ) {
            return new WP_Error(
                'complete_refund_version_invalid',
                'نسخه سفارش برای تکمیل بازپرداخت معتبر نیست.'
            );
        }

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return new WP_Error(
                'complete_refund_transaction_failed',
                'شروع عملیات تکمیل بازپرداخت ناموفق بود.'
            );
        }

        $locked_reservation = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT
                    id,
                    row_version,
                    workflow_version,
                    order_status,
                    payment_status,
                    refund_status
                 FROM ' . GFCB_DB::reservations_table() . '
                 WHERE id = %d
                 FOR UPDATE',
                $reservation_id
            )
        );

        if ( ! $locked_reservation ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'complete_refund_lock_failed',
                'قفل‌کردن سفارش برای بازپرداخت ناموفق بود.'
            );
        }

        if (
            (int) $locked_reservation->row_version
            !== $expected_version
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'complete_refund_concurrent_change',
                'سفارش توسط مدیر یا فرایند دیگری تغییر کرده است. صفحه را تازه کنید.'
            );
        }

        if (
            (string) $locked_reservation->payment_status
                !== GFCB_Order_Status::PAYMENT_PAID
            || ! in_array(
                (string) $locked_reservation->refund_status,
                [
                    GFCB_Order_Status::REFUND_REQUIRED,
                    GFCB_Order_Status::REFUND_PENDING,
                    GFCB_Order_Status::REFUND_PROCESSING,
                    GFCB_Order_Status::REFUND_FAILED,
                ],
                true
            )
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'complete_refund_locked_state_invalid',
                'وضعیت سفارش پس از قفل‌شدن دیگر قابل بازپرداخت نیست.'
            );
        }

        /*
         * ایجاد پرونده refund برای سفارش legacy یا داده ناقص.
         */
        $refund = GFCB_Refunds::get_by_reservation(
            $reservation_id
        );

        if ( ! $refund ) {
            $refund_result = GFCB_Refunds::require_refund(
                $reservation_id,
                GFCB_Refunds::REASON_OTHER,
                [
                    'requested_by' => $admin_id,
                    'reason_note'   => 'ایجاد خودکار پرونده هنگام ثبت تکمیل بازپرداخت',
                ]
            );

            if ( is_wp_error( $refund_result ) ) {
                $wpdb->query( 'ROLLBACK' );

                return $refund_result;
            }

            $refund = GFCB_Refunds::get(
                (int) $refund_result
            );
        }

        if ( ! $refund ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'complete_refund_record_not_found',
                'پرونده بازپرداخت یافت نشد.'
            );
        }

        $locked_refund = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, status
                 FROM ' . GFCB_DB::refunds_table() . '
                 WHERE id = %d
                 FOR UPDATE',
                (int) $refund->id
            )
        );

        if ( ! $locked_refund ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'complete_refund_record_lock_failed',
                'قفل‌کردن پرونده بازپرداخت ناموفق بود.'
            );
        }

        if (
            (string) $locked_refund->status
            === GFCB_Refunds::STATUS_COMPLETED
        ) {
            $wpdb->query( 'ROLLBACK' );

            return true;
        }

        $refund_completed = GFCB_Refunds::complete(
            (int) $refund->id,
            $admin_id,
            [
                'method'       => $method,
                'reference'    => $reference,
                'record_event' => false,
            ]
        );

        if ( ! $refund_completed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'complete_refund_record_update_failed',
                'تغییر وضعیت پرونده بازپرداخت ناموفق بود.'
            );
        }

        $changes = [
            'payment_status' => GFCB_Order_Status::PAYMENT_REFUNDED,
            'refund_status'  => GFCB_Order_Status::REFUND_COMPLETED,
        ];

        /*
         * سفارش ردشده یا refund ناشی از تکمیل ظرفیت هنوز active است.
         * بعد از بازپرداخت پرونده آن completed می‌شود.
         *
         * سفارش لغوشده، cancelled باقی می‌ماند.
         */
        if (
            (string) $locked_reservation->order_status
            === GFCB_Order_Status::ORDER_ACTIVE
        ) {
            $changes['order_status']
                = GFCB_Order_Status::ORDER_COMPLETED;
        }

        $resolved_at = current_time( 'mysql' );

        $transition_result = self::transition(
            $reservation_id,
            $changes,
            [
                'event_type' => GFCB_Reservation_Events::REFUND_COMPLETED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::REFUND_COMPLETED,
                    $reservation_id,
                    (string) $refund->id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                'actor_id'   => $admin_id,

                'expected_version' => $expected_version,

                /*
                 * status legacy مستقل برای refunded وجود ندارد.
                 * refund_resolved_at و refund_needed=0 وضعیت نهایی
                 * سفارش legacy را مشخص می‌کنند.
                 */
                'legacy_status' => GFCB_Reservation::STATUS_REFUND_NEEDED,

                'metadata' => [
                    'refund_needed'      => 0,
                    'refund_resolved_at' => $resolved_at,
                ],

                'context' => [
                    'refund_id' => (int) $refund->id,
                    'method'    => $method,
                    'reference' => $reference,
                ],
            ]
        );

        if ( is_wp_error( $transition_result ) ) {
            $wpdb->query( 'ROLLBACK' );

            return $transition_result;
        }

        $committed = $wpdb->query(
            'COMMIT'
        );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'complete_refund_commit_failed',
                'نهایی‌کردن عملیات بازپرداخت ناموفق بود.'
            );
        }

        do_action(
            'gfcb_reservation_refund_completed_workflow',
            $reservation_id,
            $admin_id,
            (int) $refund->id,
            $reference
        );

        return true;
    }
    
    /**
     * شروع یا شروع مجدد پردازش بازپرداخت.
     *
     * @return true|WP_Error
     */
    public static function start_refund_processing_by_admin(
        int $reservation_id,
        int $admin_id,
        ?int $expected_version = null
    ) {
        return self::change_refund_operational_status(
            $reservation_id,
            $admin_id,
            GFCB_Order_Status::REFUND_PROCESSING,
            '',
            $expected_version
        );
    }
    
    /**
     * ثبت شکست پردازش بازپرداخت.
     *
     * @return true|WP_Error
     */
    public static function fail_refund_by_admin(
        int $reservation_id,
        int $admin_id,
        string $error_message,
        ?int $expected_version = null
    ) {
        $error_message = sanitize_textarea_field(
            $error_message
        );

        if ( $error_message === '' ) {
            return new WP_Error(
                'refund_failure_reason_required',
                'ثبت دلیل شکست بازپرداخت الزامی است.'
            );
        }

        return self::change_refund_operational_status(
            $reservation_id,
            $admin_id,
            GFCB_Order_Status::REFUND_FAILED,
            $error_message,
            $expected_version
        );
    }
    
    /**
     * تغییر اتمیک وضعیت عملیاتی پرونده بازپرداخت.
     *
     * target_status فقط processing یا failed است.
     *
     * @return true|WP_Error
     */
    private static function change_refund_operational_status(
        int $reservation_id,
        int $admin_id,
        string $target_status,
        string $error_message = '',
        ?int $expected_version = null
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_refund_operation_reservation_id',
                'شناسه سفارش برای عملیات بازپرداخت معتبر نیست.'
            );
        }

        if ( $admin_id <= 0 ) {
            return new WP_Error(
                'invalid_refund_operation_admin_id',
                'مدیر انجام‌دهنده عملیات بازپرداخت معتبر نیست.'
            );
        }

        if (
            ! in_array(
                $target_status,
                [
                    GFCB_Order_Status::REFUND_PROCESSING,
                    GFCB_Order_Status::REFUND_FAILED,
                ],
                true
            )
        ) {
            return new WP_Error(
                'invalid_refund_operation_target',
                'وضعیت مقصد بازپرداخت معتبر نیست.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'refund_operation_reservation_not_found',
                'سفارش مرتبط با بازپرداخت یافت نشد.'
            );
        }

        $was_legacy = (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        );

        if ( $was_legacy ) {
            $activated = self::activate_legacy(
                $reservation_id,
                [
                    'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                    'actor_id'   => $admin_id,

                    'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                        GFCB_Reservation_Events::WORKFLOW_ACTIVATED,
                        $reservation_id
                    ),

                    'note' => 'فعال‌سازی Workflow پیش از عملیات بازپرداخت',
                ]
            );

            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            $reservation = GFCB_Reservation::get(
                $reservation_id
            );

            if ( ! $reservation ) {
                return new WP_Error(
                    'refund_operation_activated_reservation_not_found',
                    'سفارش پس از فعال‌سازی Workflow یافت نشد.'
                );
            }
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        if (
            $state['refund_status']
            === $target_status
        ) {
            return true;
        }

        $allowed_source_statuses = $target_status
            === GFCB_Order_Status::REFUND_PROCESSING
                ? [
                    GFCB_Order_Status::REFUND_REQUIRED,
                    GFCB_Order_Status::REFUND_PENDING,
                    GFCB_Order_Status::REFUND_FAILED,
                ]
                : [
                    GFCB_Order_Status::REFUND_REQUIRED,
                    GFCB_Order_Status::REFUND_PENDING,
                    GFCB_Order_Status::REFUND_PROCESSING,
                ];

        if (
            ! in_array(
                $state['refund_status'],
                $allowed_source_statuses,
                true
            )
        ) {
            return new WP_Error(
                'refund_operation_source_status_invalid',
                'پرونده بازپرداخت در وضعیت قابل تغییر نیست.'
            );
        }

        if (
            $state['payment_status']
            !== GFCB_Order_Status::PAYMENT_PAID
        ) {
            return new WP_Error(
                'refund_operation_payment_not_paid',
                'پرونده بازپرداخت سفارش پرداخت‌نشده قابل پردازش نیست.'
            );
        }

        /*
         * اگر سفارش legacy همین حالا فعال شده باشد، row_version
         * جدید باید مبنا باشد؛ نه نسخه‌ای که UI پیش از فعال‌سازی فرستاده است.
         */
        if ( $was_legacy ) {
            $expected_version = (int) (
                $reservation->row_version ?? 1
            );
        } else {
            $expected_version = $expected_version !== null
                ? absint( $expected_version )
                : (int) ( $reservation->row_version ?? 1 );
        }

        if ( $expected_version <= 0 ) {
            return new WP_Error(
                'refund_operation_version_invalid',
                'نسخه سفارش برای عملیات بازپرداخت معتبر نیست.'
            );
        }

        $refund = GFCB_Refunds::get_by_reservation(
            $reservation_id
        );

        if ( ! $refund ) {
            return new WP_Error(
                'refund_operation_record_not_found',
                'پرونده بازپرداخت سفارش یافت نشد.'
            );
        }

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return new WP_Error(
                'refund_operation_transaction_failed',
                'شروع عملیات بازپرداخت ناموفق بود.'
            );
        }

        $locked_reservation = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT
                    id,
                    row_version,
                    workflow_version,
                    payment_status,
                    refund_status
                 FROM ' . GFCB_DB::reservations_table() . '
                 WHERE id = %d
                 FOR UPDATE',
                $reservation_id
            )
        );

        if ( ! $locked_reservation ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'refund_operation_reservation_lock_failed',
                'قفل‌کردن سفارش برای عملیات بازپرداخت ناموفق بود.'
            );
        }

        if (
            (int) $locked_reservation->row_version
            !== $expected_version
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'refund_operation_concurrent_change',
                'سفارش توسط مدیر یا فرایند دیگری تغییر کرده است. صفحه را تازه کنید.'
            );
        }

        if (
            (string) $locked_reservation->payment_status
                !== GFCB_Order_Status::PAYMENT_PAID
            || ! in_array(
                (string) $locked_reservation->refund_status,
                $allowed_source_statuses,
                true
            )
        ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'refund_operation_locked_state_invalid',
                'وضعیت سفارش پس از قفل‌شدن دیگر قابل تغییر نیست.'
            );
        }

        $locked_refund = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, status
                 FROM ' . GFCB_DB::refunds_table() . '
                 WHERE id = %d
                   AND reservation_id = %d
                 FOR UPDATE',
                (int) $refund->id,
                $reservation_id
            )
        );

        if ( ! $locked_refund ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'refund_operation_record_lock_failed',
                'قفل‌کردن پرونده بازپرداخت ناموفق بود.'
            );
        }

        if (
            $target_status
            === GFCB_Order_Status::REFUND_PROCESSING
        ) {
            $refund_updated = GFCB_Refunds::mark_processing(
                (int) $refund->id
            );

            $event_type = GFCB_Reservation_Events::REFUND_PROCESSING;
        } else {
            $refund_updated = GFCB_Refunds::fail(
                (int) $refund->id,
                $error_message
            );

            $event_type = GFCB_Reservation_Events::REFUND_FAILED;
        }

        if ( ! $refund_updated ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'refund_operation_record_update_failed',
                'تغییر وضعیت پرونده بازپرداخت ناموفق بود.'
            );
        }

        /*
         * row_version در idempotency key باعث می‌شود هر retry
         * یک occurrence مستقل ولی کنترل‌شده داشته باشد.
         */
        $event_reference = (int) $refund->id
            . '-v'
            . $expected_version;

        $transition_result = self::transition(
            $reservation_id,
            [
                'refund_status' => $target_status,
            ],
            [
                'event_type' => $event_type,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    $event_type,
                    $reservation_id,
                    $event_reference
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_ADMIN,
                'actor_id'   => $admin_id,

                'expected_version' => $expected_version,

                'legacy_status' => GFCB_Reservation::STATUS_REFUND_NEEDED,

                'metadata' => [
                    'refund_needed' => 1,
                ],

                'note' => $target_status
                    === GFCB_Order_Status::REFUND_FAILED
                        ? $error_message
                        : 'پردازش بازپرداخت آغاز شد.',

                'context' => [
                    'refund_id'    => (int) $refund->id,
                    'target_status'=> $target_status,
                ],
            ]
        );

        if ( is_wp_error( $transition_result ) ) {
            $wpdb->query( 'ROLLBACK' );

            return $transition_result;
        }

        $committed = $wpdb->query(
            'COMMIT'
        );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'refund_operation_commit_failed',
                'نهایی‌کردن عملیات بازپرداخت ناموفق بود.'
            );
        }

        if (
            $target_status
            === GFCB_Order_Status::REFUND_FAILED
        ) {
            do_action(
                'gfcb_reservation_refund_failed_workflow',
                $reservation_id,
                $admin_id,
                (int) $refund->id,
                $event_reference
            );
        }

        return true;
    }

    /**
     * ثبت موجودی و تأیید نهایی سفارش خودکار.
     *
     * این متد بعد از موفقیت متد فعلی موجودی فراخوانی می‌شود.
     *
     * @return true|WP_Error
     */
    public static function confirm_auto(
        int $reservation_id,
        int $transaction_id,
        string $gateway,
        string $reference = ''
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'auto_confirm_reservation_not_found',
                'سفارش برای تأیید خودکار یافت نشد.'
            );
        }

        $inventory_result = self::transition(
            $reservation_id,
            [
                'inventory_status' => GFCB_Order_Status::INVENTORY_CONFIRMED,
            ],
            [
                'event_type' => GFCB_Reservation_Events::INVENTORY_CONFIRMED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::INVENTORY_CONFIRMED,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_SYSTEM,

                'expected_version' => (int) $reservation->row_version,

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                    'reference'      => sanitize_text_field( $reference ),
                ],
            ]
        );

        if ( is_wp_error( $inventory_result ) ) {
            return $inventory_result;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'auto_confirm_inventory_reservation_not_found',
                'سفارش پس از ثبت موجودی یافت نشد.'
            );
        }

        return self::transition(
            $reservation_id,
            [
                'approval_status' => GFCB_Order_Status::APPROVAL_APPROVED,
            ],
            [
                'event_type' => GFCB_Reservation_Events::APPROVAL_APPROVED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::APPROVAL_APPROVED,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_SYSTEM,

                'expected_version' => (int) $reservation->row_version,

                'legacy_status' => GFCB_Reservation::STATUS_CONFIRMED,

                'metadata' => [
                    'approval_reviewed_at' => current_time( 'mysql' ),
                    'approval_reviewed_by' => 0,
                ],

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                    'reference'      => sanitize_text_field( $reference ),
                    'automatic'      => 1,
                ],
            ]
        );
    }

    /**
     * ثبت نیاز به بازپرداخت پس از پرداخت موفق و شکست موجودی.
     *
     * @return true|WP_Error
     */
    public static function require_inventory_refund(
        int $reservation_id,
        int $transaction_id,
        string $gateway,
        string $reference = ''
    ) {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'auto_refund_reservation_not_found',
                'سفارش نیازمند بازپرداخت یافت نشد.'
            );
        }

        $state = GFCB_Order_Status::state(
            $reservation
        );

        $changes = [];

        if (
            $state['inventory_status']
            === GFCB_Order_Status::INVENTORY_NONE
        ) {
            $changes['inventory_status'] = GFCB_Order_Status::INVENTORY_FAILED;
        }

        if (
            $state['approval_status']
            === GFCB_Order_Status::APPROVAL_NOT_REQUIRED
        ) {
            $changes['approval_status'] = GFCB_Order_Status::APPROVAL_REJECTED;
        }

        if (
            $state['refund_status']
            === GFCB_Order_Status::REFUND_NONE
        ) {
            $changes['refund_status'] = GFCB_Order_Status::REFUND_REQUIRED;
        }

        $transition_result = self::transition(
            $reservation_id,
            $changes,
            [
                'event_type' => GFCB_Reservation_Events::REFUND_REQUIRED,

                'idempotency_key' => GFCB_Reservation_Events::make_idempotency_key(
                    GFCB_Reservation_Events::REFUND_REQUIRED,
                    $reservation_id,
                    (string) $transaction_id
                ),

                'actor_type' => GFCB_Reservation_Events::ACTOR_SYSTEM,

                'expected_version' => (int) $reservation->row_version,

                'legacy_status' => GFCB_Reservation::STATUS_REFUND_NEEDED,

                'metadata' => [
                    'refund_needed'     => 1,
                    'refund_flagged_at' => current_time( 'mysql' ),
                ],

                'context' => [
                    'transaction_id' => $transaction_id,
                    'gateway'        => sanitize_key( $gateway ),
                    'reference'      => sanitize_text_field( $reference ),
                    'reason'         => GFCB_Refunds::REASON_CAPACITY_FAILED,
                ],
            ]
        );

        if ( is_wp_error( $transition_result ) ) {
            return $transition_result;
        }

        $refund_result = GFCB_Refunds::require_refund(
            $reservation_id,
            GFCB_Refunds::REASON_CAPACITY_FAILED,
            [
                'transaction_id' => $transaction_id,
                'reason_note'    => 'پرداخت موفق بود اما ثبت موجودی به‌دلیل تکمیل ظرفیت انجام نشد.',
            ]
        );

        if ( is_wp_error( $refund_result ) ) {
            return $refund_result;
        }

        return true;
    }

    /**
     * اجرای یک transition اتمیک روی ردیف سفارش.
     *
     * args:
     *
     * event_type      رویداد تاریخچه
     * idempotency_key کلید یکتای عملیات
     * actor_type      system|admin|customer|cron|gateway
     * actor_id        شناسه عامل
     * note            توضیح رویداد
     * context         اطلاعات تکمیلی غیرحساس
     * expected_version نسخه مورد انتظار سفارش
     * legacy_status   مقدار ستون status برای سازگاری موقت
     *
     * @return true|WP_Error
     */
    public static function transition(
        int $reservation_id,
        array $changes,
        array $args
    ) {
        global $wpdb;

        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_workflow_reservation_id',
                'شناسه سفارش نامعتبر است.'
            );
        }

        if ( empty( $changes ) ) {
            return new WP_Error(
                'empty_workflow_transition',
                'هیچ تغییری برای سفارش مشخص نشده است.'
            );
        }

        $event_type = sanitize_key(
            (string) ( $args['event_type'] ?? '' )
        );

        if (
            $event_type === ''
            || ! in_array(
                $event_type,
                GFCB_Reservation_Events::allowed_event_types(),
                true
            )
        ) {
            return new WP_Error(
                'invalid_workflow_event',
                'رویداد workflow معتبر نیست.'
            );
        }

        $idempotency_key = sanitize_text_field(
            (string) ( $args['idempotency_key'] ?? '' )
        );

        if ( $idempotency_key === '' ) {
            return new WP_Error(
                'missing_workflow_idempotency_key',
                'کلید یکتای عملیات workflow ارسال نشده است.'
            );
        }

        /*
         * وجود event با همین کلید یعنی عملیات قبلاً انجام شده است.
         */
        if (
            class_exists( 'GFCB_Reservation_Events' )
            && GFCB_Reservation_Events::exists( $idempotency_key )
        ) {
            return true;
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'workflow_reservation_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if (
            (int) ( $reservation->workflow_version ?? 0 )
            < GFCB_Order_Status::WORKFLOW_V1
        ) {
            return new WP_Error(
                'legacy_workflow_reservation',
                'این سفارش هنوز به workflow جدید منتقل نشده است.'
            );
        }

        $expected_version = isset( $args['expected_version'] )
            ? absint( $args['expected_version'] )
            : (int) ( $reservation->row_version ?? 1 );

        if ( $expected_version <= 0 ) {
            return new WP_Error(
                'invalid_expected_row_version',
                'نسخه مورد انتظار سفارش معتبر نیست.'
            );
        }

        $before_state = GFCB_Order_Status::state(
            $reservation
        );

        $state_fields = [
            'order_status',
            'payment_status',
            'approval_status',
            'inventory_status',
            'refund_status',
        ];

        $clean_changes = [];

        foreach ( $changes as $field => $value ) {
            if (
                ! in_array(
                    $field,
                    $state_fields,
                    true
                )
            ) {
                return new WP_Error(
                    'invalid_workflow_field',
                    'فیلد وضعیت سفارش معتبر نیست.'
                );
            }

            $value = sanitize_key(
                (string) $value
            );

            $current_value = (string) (
                $before_state[ $field ] ?? ''
            );

            if (
                ! self::can_transition(
                    $field,
                    $current_value,
                    $value
                )
            ) {
                return new WP_Error(
                    'invalid_workflow_transition',
                    sprintf(
                        'انتقال %1$s از %2$s به %3$s مجاز نیست.',
                        $field,
                        $current_value,
                        $value
                    )
                );
            }

            if ( $current_value !== $value ) {
                $clean_changes[ $field ] = $value;
            }
        }

        $legacy_status = isset( $args['legacy_status'] )
            ? sanitize_key(
                (string) $args['legacy_status']
            )
            : '';

        if (
            $legacy_status !== ''
            && ! in_array(
                $legacy_status,
                self::allowed_legacy_statuses(),
                true
            )
        ) {
            return new WP_Error(
                'invalid_legacy_status',
                'وضعیت سازگاری سفارش معتبر نیست.'
            );
        }

        /*
         * اگر تمام stateها از قبل همان مقدار را دارند، عملیات از نظر
         * وضعیت idempotent است. بااین‌حال event فقط زمانی ثبت می‌شود
         * که کلید یکتا قبلاً وجود نداشته باشد.
         */
        if (
            empty( $clean_changes )
            && $legacy_status === ''
        ) {
            return new WP_Error(
                'workflow_no_state_change',
                'وضعیت سفارش تغییری نکرده است.'
            );
        }

        $set_parts = [];
        $values    = [];

        foreach ( $clean_changes as $field => $value ) {
            $set_parts[] = "{$field} = %s";
            $values[]    = $value;
        }

        if ( $legacy_status !== '' ) {
            $set_parts[] = 'status = %s';
            $values[]    = $legacy_status;
        }

        /*
         * metadata تأیید فقط از ورودی کنترل‌شده خوانده می‌شود.
         */
        $metadata = self::sanitize_metadata(
            $args['metadata'] ?? []
        );

        foreach ( $metadata as $field => $value ) {
            if ( $value === null ) {
                $set_parts[] = "{$field} = NULL";
                continue;
            }

            if (
                in_array(
                    $field,
                    [
                        'approval_reviewed_by',
                        'refund_needed',
                        'archived_by',
                    ],
                    true
                )
            ) {
                $set_parts[] = "{$field} = %d";
                $values[]    = absint( $value );
                continue;
            }

            $set_parts[] = "{$field} = %s";
            $values[]    = (string) $value;
        }

        $set_parts[] = 'row_version = row_version + 1';
        $set_parts[] = 'updated_at = %s';
        $values[]    = current_time( 'mysql' );

        $values[] = $reservation_id;
        $values[] = $expected_version;
        $values[] = GFCB_Order_Status::WORKFLOW_V1;

        $sql = 'UPDATE ' . GFCB_DB::reservations_table()
            . ' SET ' . implode( ', ', $set_parts )
            . ' WHERE id = %d'
            . ' AND row_version = %d'
            . ' AND workflow_version = %d';

        $updated = $wpdb->query(
            $wpdb->prepare(
                $sql,
                $values
            )
        );

        if ( false === $updated ) {
            return new WP_Error(
                'workflow_database_error',
                'تغییر وضعیت سفارش ناموفق بود.'
            );
        }

        if ( 0 === (int) $updated ) {
            return new WP_Error(
                'workflow_concurrent_change',
                'وضعیت سفارش توسط مدیر یا فرایند دیگری تغییر کرده است. صفحه را تازه کنید.'
            );
        }

        $updated_reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $updated_reservation ) {
            return new WP_Error(
                'workflow_updated_reservation_not_found',
                'سفارش تغییر کرد، اما خواندن وضعیت جدید آن ناموفق بود.'
            );
        }

        $after_state = GFCB_Order_Status::state(
            $updated_reservation
        );

        GFCB_Reservation_Events::record(
            $reservation_id,
            $event_type,
            [
                'actor_type' => self::sanitize_actor_type(
                    (string) (
                        $args['actor_type']
                        ?? GFCB_Reservation_Events::ACTOR_SYSTEM
                    )
                ),

                'actor_id' => absint(
                    $args['actor_id'] ?? 0
                ),

                'from_state' => $before_state,
                'to_state'   => $after_state,

                'note' => sanitize_textarea_field(
                    (string) ( $args['note'] ?? '' )
                ),

                'context' => is_array( $args['context'] ?? null )
                    ? $args['context']
                    : [],

                'idempotency_key' => $idempotency_key,
            ]
        );

        /*
         * وضعیت سفارش تغییر کرده است؛ نتیجه قبلی Consistency Scanner
         * دیگر معتبر نیست و باید در اجرای بعدی دوباره محاسبه شود.
         */
        if (
            class_exists( 'GFCB_Consistency' )
            && method_exists(
                'GFCB_Consistency',
                'clear_cache'
            )
        ) {
            GFCB_Consistency::clear_cache();
        }

        return true;
    }

    /**
     * metadataهای مجاز تغییر وضعیت تأیید.
     */
    private static function sanitize_metadata(
        $metadata
    ): array {
        if ( ! is_array( $metadata ) ) {
            return [];
        }

        $clean = [];

        if ( array_key_exists( 'approval_due_at', $metadata ) ) {
            $due_at = (string) $metadata['approval_due_at'];

            $clean['approval_due_at'] = preg_match(
                '/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}$/',
                $due_at
            )
                ? $due_at
                : null;
        }

        if ( array_key_exists( 'approval_reviewed_at', $metadata ) ) {
            $reviewed_at = (string) $metadata['approval_reviewed_at'];

            $clean['approval_reviewed_at'] = preg_match(
                '/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}$/',
                $reviewed_at
            )
                ? $reviewed_at
                : null;
        }

        if ( array_key_exists( 'approval_reviewed_by', $metadata ) ) {
            $clean['approval_reviewed_by'] = absint(
                $metadata['approval_reviewed_by']
            );
        }

        if ( array_key_exists( 'approval_note', $metadata ) ) {
            $clean['approval_note'] = $metadata['approval_note'] === null
                ? null
                : sanitize_textarea_field(
                    (string) $metadata['approval_note']
                );
        }

        if ( array_key_exists( 'rejection_reason', $metadata ) ) {
            $clean['rejection_reason'] = $metadata['rejection_reason'] === null
                ? null
                : sanitize_textarea_field(
                    (string) $metadata['rejection_reason']
                );
        }
        if ( array_key_exists( 'refund_needed', $metadata ) ) {
            $clean['refund_needed'] = ! empty(
                $metadata['refund_needed']
            ) ? 1 : 0;
        }

        if ( array_key_exists( 'refund_flagged_at', $metadata ) ) {
            $refund_flagged_at = (string) $metadata['refund_flagged_at'];

            $clean['refund_flagged_at'] = preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                $refund_flagged_at
            )
                ? $refund_flagged_at
                : null;
        }

        if ( array_key_exists( 'refund_resolved_at', $metadata ) ) {
            $refund_resolved_at = (string) $metadata['refund_resolved_at'];

            $clean['refund_resolved_at'] = preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                $refund_resolved_at
            )
                ? $refund_resolved_at
                : null;
        }

        if ( array_key_exists( 'archived_at', $metadata ) ) {
            $archived_at = (string) $metadata['archived_at'];

            $clean['archived_at'] = preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                $archived_at
            )
                ? $archived_at
                : null;
        }

        if ( array_key_exists( 'archived_by', $metadata ) ) {
            $clean['archived_by'] = absint(
                $metadata['archived_by']
            );
        }

        if ( array_key_exists( 'archive_reason', $metadata ) ) {
            $clean['archive_reason'] = $metadata['archive_reason'] === null
                ? null
                : sanitize_textarea_field(
                    (string) $metadata['archive_reason']
                );
        }
        
        if (
            array_key_exists(
                'archive_previous_order_status',
                $metadata
            )
        ) {
            if (
                $metadata['archive_previous_order_status']
                === null
            ) {
                $clean['archive_previous_order_status'] = null;
            } else {
                $previous_status = sanitize_key(
                    (string) $metadata['archive_previous_order_status']
                );

                $clean['archive_previous_order_status'] = in_array(
                    $previous_status,
                    [
                        GFCB_Order_Status::ORDER_ACTIVE,
                        GFCB_Order_Status::ORDER_COMPLETED,
                        GFCB_Order_Status::ORDER_CANCELLED,
                        GFCB_Order_Status::ORDER_EXPIRED,
                    ],
                    true
                )
                    ? $previous_status
                    : null;
            }
        }
        
        return $clean;
    }

    private static function sanitize_actor_type(
        string $actor_type
    ): string {
        $actor_type = sanitize_key(
            $actor_type
        );

        return in_array(
            $actor_type,
            GFCB_Reservation_Events::allowed_actor_types(),
            true
        )
            ? $actor_type
            : GFCB_Reservation_Events::ACTOR_SYSTEM;
    }

}