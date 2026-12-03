<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * موجودیت مرکزی سفارش و اطلاعات رزرو.
 *
 * هر سفارش فقط یک وضعیت در ستون status دارد.
 * ثابت‌های وضعیت در GFCB_Order_Status تعریف می‌شوند.
 *
 * این کلاس مسئول ذخیره و بازیابی اطلاعات سفارش است.
 * عملیات پرداخت، تأیید، رد و لغو توسط GFCB_Order انجام می‌شوند.
 */
class GFCB_Reservation {

    /** ستون‌های JSON که باید هنگام خواندن decode و هنگام نوشتن encode شوند. */
    private static array $json_fields = [ 'customer_data', 'items', 'addon_items' ];
    
        /**
     * cache درون‌درخواستی بررسی سابقه مالی.
     */
    private static array $financial_history_cache = [];
    

    /**
     * ساخت یک رزرو جدید و بازگرداندن id آن (یا 0 در صورت خطا).
     */
    public static function create( array $data ): int {
        global $wpdb;

        $user_id = get_current_user_id();

        if (
            $user_id <= 0
            || absint( $data['user_id'] ?? 0 ) !== $user_id
        ) {
            return 0;
        }

        $now = current_time( 'mysql' );

        $calendar_id = absint(
            $data['calendar_id'] ?? 0
        );

        if ( $calendar_id <= 0 ) {
            return 0;
        }

        $calendar = GFCB_Pricing::booking_calendar(
            $calendar_id
        );

        if ( is_wp_error( $calendar ) ) {
            return 0;
        }

        $booking_number = GFCB_Codes::generate(
            'booking',
            'booking_number'
        );

        $tracking_code = GFCB_Codes::generate(
            'tracking',
            'tracking_code'
        );

        $customer_data_json = wp_json_encode(
            $data['customer_data'] ?? []
        );

        $reservation_items = is_array(
            $data['items'] ?? null
        )
            ? $data['items']
            : [];

        $selection_key = match ( (string) $calendar->type ) {
            'hourly' => 'slots',
            'weekly', 'monthly' => 'anchors',
            default => 'dates',
        };

        $selection = $reservation_items[ $selection_key ] ?? null;

        if ( ! is_array( $selection ) ) {
            return 0;
        }

        $selection = GFCB_Pricing::validate_booking_selection(
            $calendar,
            $selection
        );

        if ( is_wp_error( $selection ) ) {
            return 0;
        }

        $reservation_items[ $selection_key ] = $selection;

        $reservation_items = GFCB_Hourly_Time::snapshot_items(
            $reservation_items,
            $calendar
        );

        $items_json = wp_json_encode(
            $reservation_items
        );

        $addon_items_json = wp_json_encode(
            $data['addon_items'] ?? []
        );

        if (
            false === $customer_data_json
            || false === $items_json
            || false === $addon_items_json
        ) {
            return 0;
        }

        $row = [
            'calendar_id'     => $calendar_id,
            'booking_number'  => $booking_number,
            'tracking_code'   => $tracking_code,
            'user_id'         => $user_id,
            'status'          => GFCB_Order_Status::PENDING,
            'approval_mode'   => GFCB_Order::approval_mode( $calendar_id ),
            'customer_data'   => $customer_data_json,
            'items'           => $items_json,
            'addon_items'     => $addon_items_json,
            'users_count'     => max( 1, absint( $data['users_count'] ?? 1 ) ),
            'tier_index'      => isset( $data['tier_index'] ) && $data['tier_index'] !== null ? (int) $data['tier_index'] : null,
            'coupon_id'       => absint( $data['coupon_id'] ?? 0 ),
            'subtotal'        => (float) ( $data['subtotal'] ?? 0 ),
            'discount_total'  => (float) ( $data['discount_total'] ?? 0 ),
            'credit_discount_total' => (float) (
                $data['credit_discount_total'] ?? 0
            ),
            'addons_total'    => (float) ( $data['addons_total'] ?? 0 ),
            'tax_total'       => (float) ( $data['tax_total'] ?? 0 ),
            'amount'          => (float) ( $data['amount'] ?? 0 ),
            'wallet_paid_total' => (float) (
                $data['wallet_paid_total'] ?? 0
            ),
            'gateway_payable_total' => (float) (
                $data['gateway_payable_total']
                ?? $data['amount']
                ?? 0
            ),
            'wallet_hold_transaction_id' => absint(
                $data['wallet_hold_transaction_id'] ?? 0
            ),
            'currency'        => 'IRT',
            'customer_email'  => sanitize_email( $data['customer_email'] ?? '' ),
            'customer_mobile' => self::sanitize_mobile( $data['customer_mobile'] ?? '' ),
            'first_reservation_date' => ! empty( $data['first_reservation_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['first_reservation_date'] ) ? (string) $data['first_reservation_date'] : null,
            'remind_at'       => ! empty( $data['remind_at'] ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $data['remind_at'] ) ? (string) $data['remind_at'] : null,
            'reminder_cycle'  => 1,
            'reminder_sent'   => 0,
            'created_at'      => $now,
        ];

        $inserted = $wpdb->insert(
            GFCB_DB::reservations_table(),
            $row
        );

        if ( false === $inserted ) {
            return 0;
        }

        $reservation_id = (int) $wpdb->insert_id;


        /*
         * اطلاع‌رسانی فقط پس از درج موفق سفارش اجرا می‌شود.
         */
        do_action(
            'gfcb_reservation_created',
            $reservation_id
        );

        return $reservation_id;
    }

    /**
     * دریافت یک رزرو بر اساس id، با decode خودکار فیلدهای JSON.
     */
    public static function get( int $id ): ?object {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . GFCB_DB::reservations_table() . " WHERE id = %d",
            $id
        ) );

        if ( ! $row ) {
            return null;
        }

        return self::decode( $row );
    }

    /**
     * به‌روزرسانی فیلدهای دلخواه یک رزرو. فیلدهای JSON خودکار encode می‌شوند.
     */
    public static function update( int $id, array $fields ): bool {
        global $wpdb;

        if ( empty( $fields ) ) {
            return false;
        }

        foreach ( self::$json_fields as $jf ) {
            if ( array_key_exists( $jf, $fields ) && ! is_string( $fields[ $jf ] ) ) {
                $fields[ $jf ] = wp_json_encode( $fields[ $jf ] );
            }
        }

        $fields['updated_at'] = current_time( 'mysql' );

        $ok = $wpdb->update( GFCB_DB::reservations_table(), $fields, [ 'id' => $id ] );

        return $ok !== false;
    }
    
    /**
     * انتقال نرم سفارش به سطل زباله.
     *
     * وضعیت Workflow، پرداخت، موجودی و آرشیو تغییر نمی‌کند.
     */
    public static function move_to_trash(
        int $id,
        int $user_id = 0
    ) {
        if ( $id <= 0 ) {
            return new WP_Error(
                'invalid_reservation_id',
                'شناسه سفارش معتبر نیست.'
            );
        }

        $reservation = self::get( $id );

        if ( ! $reservation ) {
            return new WP_Error(
                'reservation_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if ( ! empty( $reservation->trashed_at ) ) {
            return true;
        }

        $updated = self::update(
            $id,
            [
                'trashed_at' => current_time( 'mysql' ),
                'trashed_by' => max( 0, $user_id ),
            ]
        );

        if ( ! $updated ) {
            return new WP_Error(
                'reservation_trash_failed',
                'انتقال سفارش به سطل زباله ناموفق بود.'
            );
        }

        return true;
    }

    /**
     * بازیابی سفارش از سطل زباله.
     */
    public static function restore_from_trash(
        int $id
    ) {
        if ( $id <= 0 ) {
            return new WP_Error(
                'invalid_reservation_id',
                'شناسه سفارش معتبر نیست.'
            );
        }

        $reservation = self::get( $id );

        if ( ! $reservation ) {
            return new WP_Error(
                'reservation_not_found',
                'سفارش موردنظر یافت نشد.'
            );
        }

        if ( empty( $reservation->trashed_at ) ) {
            return true;
        }

        $updated = self::update(
            $id,
            [
                'trashed_at' => null,
                'trashed_by' => 0,
            ]
        );

        if ( ! $updated ) {
            return new WP_Error(
                'reservation_trash_restore_failed',
                'بازیابی سفارش از سطل زباله ناموفق بود.'
            );
        }

        return true;
    }


    /**
     * بررسی اینکه رزرو دارای سابقه مالی یا موجودی ثبت‌شده است.
     *
     * در صورت خطای دیتابیس true برمی‌گرداند تا حذف مالی به‌شکل
     * fail-closed متوقف شود.
     */
    public static function has_financial_history(
        int $reservation_id,
        bool $fresh = false
    ): bool {
        global $wpdb;

        if ( $fresh ) {
            unset( self::$financial_history_cache[ $reservation_id ] );
        }

        if ( $reservation_id <= 0 ) {
            return false;
        }

        if (
            array_key_exists(
                $reservation_id,
                self::$financial_history_cache
            )
        ) {
            return self::$financial_history_cache[
                $reservation_id
            ];
        }

        $reservation = self::get(
            $reservation_id
        );

        if ( $wpdb->last_error !== '' ) {
            self::$financial_history_cache[ $reservation_id ] = true;
            return true;
        }

        if ( ! $reservation ) {
            self::$financial_history_cache[ $reservation_id ] = false;
            return false;
        }

        /*
         * تشخیص سریع از روی خود رزرو: سفارشی که پرداخت شده، موجودی
         * قطعی دارد یا مبلغی از آن بازگشته، سابقه مالی دارد.
         */
        $refunded = $reservation->refunded_amount ?? 0;
        $wallet_reference = $reservation->wallet_hold_transaction_id ?? 0;
        if (
            ! is_numeric( $refunded ) || ! is_finite( (float) $refunded ) || (float) $refunded < 0
            || ! is_numeric( $wallet_reference ) || ! is_finite( (float) $wallet_reference ) || (float) $wallet_reference < 0
            || GFCB_Order_Status::holds_inventory( (string) $reservation->status )
            || (string) $reservation->status === GFCB_Order_Status::REJECTED
            || ! empty( $reservation->paid_at )
            || (float) $refunded > 0 || (float) $wallet_reference > 0
        ) {
            self::$financial_history_cache[
                $reservation_id
            ] = true;

            return true;
        }

        /*
         * بررسی رکوردهای وابسته.
         *
         * وجود transaction ناموفق نیز سابقه مالی/درگاهی محسوب می‌شود.
         */
        $checks = [];
        $params = [];
        foreach ( self::financial_dependency_tables() as $table => $column ) {
            $checks[] = "EXISTS(SELECT 1 FROM {$table} WHERE {$column} = %d LIMIT 1)";
            $params[] = $reservation_id;
        }
        $has_history = $wpdb->get_var(
            $wpdb->prepare( 'SELECT (' . implode( ' OR ', $checks ) . ')', $params )
        );

        if ( $wpdb->last_error !== '' || $has_history === null ) {
            /*
             * fail-closed: در صورت تردید حذف ممنوع است.
             */
            self::$financial_history_cache[
                $reservation_id
            ] = true;

            return true;
        }

        $result = ! empty( $has_history );

        self::$financial_history_cache[
            $reservation_id
        ] = $result;

        return $result;
    }

    private static function financial_dependency_tables(): array {
        return [
            GFCB_DB::transactions_table() => 'reservation_id',
            GFCB_DB::bookings_table() => 'entry_id',
            GFCB_DB::addon_bookings_table() => 'entry_id',
            GFCB_DB::wallet_transactions_table() => 'reservation_id',
            GFCB_DB::reservation_credits_table() => 'reservation_id',
            GFCB_DB::user_credit_ledger_table() => 'reservation_id',
            GFCB_DB::coupon_usages_table() => 'reservation_id',
            GFCB_DB::reschedule_adjustments_table() => 'reservation_id',
        ];
    }

    /**
     * حذف فقط سفارش بسته‌شده و فاقد سابقه یا وابسته عملیاتی.
     * force فقط الزام حضور در سطل را برای پاک‌سازی داخلی کنار می‌گذارد؛
     * هیچ محافظ مالی، وضعیت یا وابستگی با force دور زده نمی‌شود.
     * لاگ‌ها، دفترهای مالی و رکوردهای صف در این مسیر حذف نمی‌شوند.
     * @return true|WP_Error
     */
    public static function delete_permanently(
        int $id,
        bool $force = false
    ) {
        global $wpdb;
        if ( $id <= 0 ) {
            return new WP_Error( 'invalid_reservation_id', 'شناسه رزرو نامعتبر است.' );
        }
        $financial = self::financial_dependency_tables();
        $dependencies = $financial + [
            GFCB_DB::notification_queue_table() => 'reservation_id',
            GFCB_DB::tickets_table() => 'reservation_id',
            GFCB_DB::order_requests_table() => 'reservation_id',
        ];
        $engine = GFCB_DB::assert_innodb_tables(
            array_merge( [ GFCB_DB::reservations_table() ], array_keys( $dependencies ) )
        );
        if ( is_wp_error( $engine ) ) {
            return $engine;
        }
        if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) ) {
            return new WP_Error( 'reservation_delete_isolation_failed', 'آماده‌سازی تراکنش مستقل حذف ناموفق بود.' );
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'reservation_delete_transaction_failed', 'شروع عملیات حذف رزرو ناموفق بود.' );
        }
        $deny = static function ( string $code, string $message ) use ( $wpdb, $id ): WP_Error {
            $wpdb->query( 'ROLLBACK' );
            unset( self::$financial_history_cache[ $id ] );
            return new WP_Error( $code, $message );
        };
        $locked = $wpdb->get_row( $wpdb->prepare(
            'SELECT * FROM ' . GFCB_DB::reservations_table() . ' WHERE id = %d FOR UPDATE', $id
        ) );
        if ( $wpdb->last_error !== '' || ! $locked ) {
            return $deny( 'reservation_delete_lock_failed', 'سفارش برای حذف یافت نشد یا قفل آن ناموفق بود.' );
        }
        if ( ! $force && empty( $locked->trashed_at ) ) {
            return $deny( 'permanent_delete_outside_trash', 'حذف مدیریتی فقط از سطل زباله مجاز است.' );
        }
        if ( ! in_array( (string) $locked->status, [ GFCB_Order_Status::CANCELLED, GFCB_Order_Status::EXPIRED ], true ) ) {
            return $deny( 'reservation_delete_state_forbidden', 'ابتدا سفارش پرداخت‌نشده را از مسیر لغو یا انقضای موجود ببندید؛ حذف، جای لغو نیست.' );
        }
        foreach ( self::$json_fields as $field ) {
            $value = $locked->$field ?? null;
            if ( $value !== null && $value !== '' ) {
                $decoded = is_string( $value ) ? json_decode( $value, true ) : $value;
                if ( ! is_array( $decoded ) ) {
                    return $deny( 'reservation_delete_json_invalid', 'ساختار اطلاعات سفارش نامعتبر است؛ حذف متوقف شد.' );
                }
            }
        }
        foreach ( $dependencies as $table => $column ) {
            $found = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$table} WHERE {$column} = %d LIMIT 1 FOR UPDATE", $id
            ) );
            if ( $wpdb->last_error !== '' ) {
                return $deny( 'reservation_delete_dependency_read_failed', 'بررسی وابسته‌های سفارش ناموفق بود؛ حذف متوقف شد.' );
            }
            if ( $found !== null ) {
                return $deny(
                    isset( $financial[ $table ] ) ? 'financial_reservation_delete_forbidden' : 'operational_reservation_delete_forbidden',
                    'این سفارش سابقه مالی، موجودی، صف یا پرونده مرتبط دارد؛ از آرشیو استفاده کنید.'
                );
            }
        }
        if ( self::has_financial_history( $id, true ) ) {
            return $deny( 'financial_reservation_delete_forbidden', 'وضعیت یا سابقه مالی سفارش اجازه حذف دائمی نمی‌دهد.' );
        }
        $reservation = self::decode( $locked );



        $reservation_deleted = $wpdb->delete(
            GFCB_DB::reservations_table(),
            [
                'id' => $id,
            ],
            [
                '%d',
            ]
        );

        if ( false === $reservation_deleted ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'reservation_delete_failed',
                'حذف رزرو ناموفق بود.'
            );
        }

        if ( 0 === $reservation_deleted ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'reservation_not_deleted',
                'رزرو موردنظر حذف نشد.'
            );
        }

        $committed = $wpdb->query( 'COMMIT' );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'reservation_delete_commit_failed',
                'نهایی‌کردن حذف رزرو ناموفق بود.'
            );
        }


        unset(
            self::$financial_history_cache[
                $id
            ]
        );

        if (
            class_exists( 'GFCB_Upload' )
            && is_array(
                $reservation->customer_data ?? null
            )
        ) {
            GFCB_Upload::delete_customer_files(
                $id,
                $reservation->customer_data
            );
        }

        return true;
    }

    /**
     * کلیدهای مجاز فیلتر وضعیت؛ همان مقادیر ستون status.
     */
    public static function state_filter_keys(): array {
        return array_keys(
            GFCB_Order_Status::labels()
        );
    }

    /**
     * شرط SQL امن برای فیلتر یک وضعیت.
     *
     * @return array{sql:string,params:array}
     */
    public static function state_filter_clause(
        string $state_filter
    ): array {
        $state_filter = sanitize_key(
            $state_filter
        );

        if ( ! GFCB_Order_Status::is_valid( $state_filter ) ) {
            return [
                'sql'    => '',
                'params' => [],
            ];
        }

        return [
            'sql'    => '( status = %s )',
            'params' => [
                $state_filter,
            ],
        ];
    }
    
    /**
     * کلیدهای مجاز نمای مدیریتی سفارش‌ها.
     */
    public static function admin_group_keys(): array {
        return [
            'all',
            'awaiting_review',
            'confirmed',
            'unpaid',
            'closed',
            'requests',
            'trash',
            'starred',
        ];
    }

    /**
     * شرط SQL مرکزی هر تب مدیریتی.
     *
     * تمام لیست‌ها، شمارنده‌ها و AJAX باید فقط از این متد استفاده کنند.
     *
     * @return array{sql:string,params:array}
     */
    public static function admin_group_clause(
        string $group
    ): array {
        $group = sanitize_key(
            $group
        );

        if (
            ! in_array(
                $group,
                self::admin_group_keys(),
                true
            )
        ) {
            $group = 'all';
        }

        switch ( $group ) {
            case 'awaiting_review':
            case 'confirmed':
                return [
                    'sql'    => '( trashed_at IS NULL AND status = %s )',
                    'params' => [
                        $group === 'confirmed'
                            ? GFCB_Order_Status::CONFIRMED
                            : GFCB_Order_Status::AWAITING_REVIEW,
                    ],
                ];

            case 'unpaid':
                return [
                    'sql'    => '( trashed_at IS NULL AND status IN (%s, %s) )',
                    'params' => [
                        GFCB_Order_Status::PENDING,
                        GFCB_Order_Status::FAILED,
                    ],
                ];

            case 'closed':
                return [
                    'sql'    => '( trashed_at IS NULL AND status IN (%s, %s, %s) )',
                    'params' => [
                        GFCB_Order_Status::REJECTED,
                        GFCB_Order_Status::CANCELLED,
                        GFCB_Order_Status::EXPIRED,
                    ],
                ];

            case 'requests':
                /*
                 * سفارش‌هایی که درخواست باز مشتری دارند.
                 */
                return [
                    'sql' => '(
                        trashed_at IS NULL
                        AND EXISTS(
                            SELECT 1
                            FROM ' . GFCB_DB::order_requests_table() . ' open_request
                            WHERE open_request.reservation_id = ' . GFCB_DB::reservations_table() . '.id
                              AND open_request.status IN (%s, %s)
                        )
                    )',
                    'params' => [
                        GFCB_Order_Requests::STATUS_PENDING,
                        GFCB_Order_Requests::STATUS_IN_REVIEW,
                    ],
                ];

            case 'trash':
                return [
                    'sql'    => '( trashed_at IS NOT NULL )',
                    'params' => [],
                ];

            case 'starred':
                return [
                    'sql'    => '( trashed_at IS NULL AND is_starred = 1 )',
                    'params' => [],
                ];

            case 'all':
            default:
                return [
                    'sql'    => '( trashed_at IS NULL )',
                    'params' => [],
                ];
        }
    }

    /**
     * شرط‌های مشترک فهرست و شمارش سفارش‌ها.
     *
     * group_filter بر state_filter مقدم است.
     *
     * @return array{where:array,params:array}
     */
    private static function filter_clauses(
        array $args
    ): array {
        $where  = [ '1=1' ];
        $params = [];

        $append = static function ( array $clause ) use ( &$where, &$params ): void {
            if ( $clause['sql'] === '' ) {
                return;
            }

            $where[] = $clause['sql'];
            $params  = array_merge( $params, $clause['params'] );
        };

        $group_filter = sanitize_key(
            (string) ( $args['group_filter'] ?? '' )
        );

        $state_filter = sanitize_key(
            (string) ( $args['state_filter'] ?? '' )
        );

        if ( in_array( $group_filter, self::admin_group_keys(), true ) ) {
            $append( self::admin_group_clause( $group_filter ) );
        } elseif ( $state_filter !== '' ) {
            $append( self::state_filter_clause( $state_filter ) );
        }

        if ( ! empty( $args['calendar_id'] ) ) {
            $where[]  = 'calendar_id = %d';
            $params[] = absint( $args['calendar_id'] );
        }

        if ( ! empty( $args['user_id'] ) ) {
            $where[]  = 'user_id = %d';
            $params[] = absint( $args['user_id'] );
        }

        if ( ! empty( $args['search'] ) ) {
            $append(
                self::search_clause(
                    (string) $args['search']
                )
            );
        }

        if ( ! empty( $args['date_from'] ) ) {
            $where[]  = 'created_at >= %s';
            $params[] = sanitize_text_field( $args['date_from'] );
        }

        if ( ! empty( $args['date_to'] ) ) {
            $where[]  = 'created_at <= %s';
            $params[] = sanitize_text_field( $args['date_to'] );
        }

        if ( ! empty( $args['starred_only'] ) ) {
            $where[] = 'is_starred = 1';
        }

        if ( ! empty( $args['new_only'] ) ) {
            $where[] = 'admin_viewed_at IS NULL';
        }

        return [
            'where'  => $where,
            'params' => $params,
        ];
    }
    
    /**
     * لیست رزروها با فیلترهای اختیاری (برای پنل ادمین/گزارش).
     * $args: group_filter, state_filter, calendar_id, user_id, search,
     *        date_from, date_to, starred_only, new_only, pin_context,
     *        limit, offset, orderby, order
     */
    public static function query( array $args = [] ): array {
        global $wpdb;

        $filters = self::filter_clauses( $args );
        $where   = $filters['where'];
        $params  = $filters['params'];

        // orderby امن (allow-list) برای جلوگیری از تزریق SQL
        $orderby_allow = [
            'id',
            'created_at',
            'amount',
            'status',
            'calendar_id',
            'booking_number',
            'customer_email',
        ];
        $orderby = in_array( $args['orderby'] ?? '', $orderby_allow, true ) ? $args['orderby'] : 'id';
        $order   = ( strtoupper( $args['order'] ?? 'DESC' ) === 'ASC' ) ? 'ASC' : 'DESC';

        $limit  = isset( $args['limit'] ) ? max( 1, absint( $args['limit'] ) ) : 50;
        $offset = isset( $args['offset'] ) ? max( 0, absint( $args['offset'] ) ) : 0;

        /*
         * سنجاق فقط در تب جاری اولویت دارد.
         *
         * pinned_contexts یک فهرست CSV از کلیدهای امن است؛ مثل:
         * all,state_archived,state_payment_failed
         */
        $pin_context = sanitize_key(
            (string) (
                $args['pin_context'] ?? ''
            )
        );

        $order_sql    = "{$orderby} {$order}";
        $order_params = [];

        if ( $pin_context !== '' ) {
            $order_sql = "FIND_IN_SET(%s, COALESCE(pinned_contexts, '')) DESC, "
                . $order_sql;

            $order_params[] = $pin_context;
        }

        $sql = "SELECT * FROM "
            . GFCB_DB::reservations_table()
            . " WHERE "
            . implode( ' AND ', $where )
            . " ORDER BY "
            . $order_sql
            . " LIMIT %d OFFSET %d";

        $params = array_merge(
            $params,
            $order_params,
            [
                $limit,
                $offset,
            ]
        );

        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

        return array_map( [ __CLASS__, 'decode' ], $rows ?: [] );
    }

    /**
     * شمارش نتایج یک کوئری (برای صفحه‌بندی پنل).
     */
    public static function count( array $args = [] ): int {
        global $wpdb;

        $filters = self::filter_clauses( $args );

        $sql = 'SELECT COUNT(*) FROM '
            . GFCB_DB::reservations_table()
            . ' WHERE '
            . implode( ' AND ', $filters['where'] );

        if ( $filters['params'] ) {
            return (int) $wpdb->get_var(
                $wpdb->prepare( $sql, $filters['params'] )
            );
        }

        return (int) $wpdb->get_var( $sql );
    }

    /**
     * decode یک ردیف خام: تبدیل فیلدهای JSON به آرایه.
     */
    private static function decode( object $row ): object {
        foreach ( self::$json_fields as $jf ) {
            if ( isset( $row->$jf ) && is_string( $row->$jf ) && $row->$jf !== '' ) {
                $decoded   = json_decode( $row->$jf, true );
                $row->$jf  = is_array( $decoded ) ? $decoded : [];
            } else {
                $row->$jf = [];
            }
        }

        return $row;
    }

    /**
     * ساخت شرط جستجوی سفارش‌ها بر اساس نوع ورودی.
     *
     * اگر ورودی شبیه موبایل باشد، فقط موبایل بررسی می‌شود تا
     * سفارش‌هایی که صرفاً ایمیل مشترک دارند وارد نتیجه نشوند.
     */
    public static function search_clause(
        string $search
    ): array {
        global $wpdb;

        $search = trim(
            sanitize_text_field(
                $search
            )
        );

        if ( $search === '' ) {
            return [
                'sql'    => '',
                'params' => [],
            ];
        }

        $normalized = self::normalize_search_text(
            $search
        );

        $mobile = self::sanitize_mobile(
            $normalized
        );

        if (
            $mobile !== ''
            && preg_match(
                '/^\+?[0-9]{7,15}$/',
                $mobile
            )
        ) {
            $mobile_without_plus = ltrim(
                $mobile,
                '+'
            );

            $mobile_like = '%'
                . $wpdb->esc_like(
                    $mobile_without_plus
                )
                . '%';

            return [
                'sql'    => 'customer_mobile LIKE %s',
                'params' => [
                    $mobile_like,
                ],
            ];
        }

        if (
            is_email(
                $normalized
            )
        ) {
            return [
                'sql'    => 'customer_email LIKE %s',
                'params' => [
                    '%'
                    . $wpdb->esc_like(
                        $normalized
                    )
                    . '%',
                ],
            ];
        }

        if (
            preg_match(
                '/^(BK|TRK)[A-Z0-9\-_]+$/i',
                $normalized
            )
        ) {
            $like = '%'
                . $wpdb->esc_like(
                    $normalized
                )
                . '%';

            return [
                'sql'    => '(
                    booking_number LIKE %s
                    OR tracking_code LIKE %s
                )',
                'params' => [
                    $like,
                    $like,
                ],
            ];
        }

        $like = '%'
            . $wpdb->esc_like(
                $normalized
            )
            . '%';

        return [
            'sql'    => '(
                customer_email LIKE %s
                OR customer_mobile LIKE %s
                OR booking_number LIKE %s
                OR tracking_code LIKE %s
            )',
            'params' => [
                $like,
                $like,
                $like,
                $like,
            ],
        ];
    }

    /**
     * نرمال‌سازی ورودی جستجو؛ ارقام فارسی/عربی به لاتین تبدیل می‌شوند.
     */
    private static function normalize_search_text(
        string $raw
    ): string {
        $raw = trim(
            $raw
        );

        $fa = [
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
        ];

        $en = [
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
        ];

        return str_replace(
            $fa,
            $en,
            $raw
        );
    }

    private static function sanitize_mobile( string $raw ): string {
        $raw = trim( $raw );
        // تبدیل ارقام فارسی/عربی به لاتین
        $fa = [ '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩' ];
        $en = [ '0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9' ];
        $raw = str_replace( $fa, $en, $raw );

        return preg_replace( '/[^0-9+]/', '', $raw );
    }
}