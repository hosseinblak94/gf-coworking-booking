<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Coupons {

    /** per-request cache برای لیست کوپن‌ها */
    private static ?array $all_cache = null;

    public static function get_all(): array {
        if ( self::$all_cache !== null ) {
            return self::$all_cache;
        }

        global $wpdb;
        self::$all_cache = $wpdb->get_results( "SELECT * FROM " . GFCB_DB::coupons_table() . " ORDER BY id DESC" ) ?: [];

        return self::$all_cache;
    }

    /** باطل‌سازی کش لیست کوپن‌ها (پس از درج/ویرایش/حذف). */
    public static function flush_all_cache(): void {
        self::$all_cache = null;
    }

    public static function get_by_code( string $code ) {
        global $wpdb;
        $code = self::normalize( $code );
        if ( $code === '' ) return null;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . GFCB_DB::coupons_table() . " WHERE code = %s", $code
        ) );
    }

    public static function get( int $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . GFCB_DB::coupons_table() . " WHERE id = %d", $id
        ) );
    }

    public static function normalize( string $code ): string {
        return strtoupper( trim( sanitize_text_field( $code ) ) );
    }

    public static function save( array $data, int $id = 0 ) {
        global $wpdb;
        $t = GFCB_DB::coupons_table();
        if ( ! GFCB_DB::coupon_first_order_schema_ready() ) {
            return new WP_Error( 'coupon_schema_missing', 'ستون‌های جدید کوپن کامل نصب نشده‌اند.' );
        }
        $previous = $id > 0 ? self::get( $id ) : null;
        $first_order_scope = array_key_exists( 'first_order_scope', $data )
            ? $data['first_order_scope']
            : ( $id > 0 ? ( $previous->first_order_scope ?? null ) : 'none' );
        $raw_calendar = $data['calendar_id'] ?? 0;
        if (
            ! is_string( $first_order_scope )
            || ! in_array( $first_order_scope, [ 'none', 'global', 'calendar' ], true )
            || ( ! is_int( $raw_calendar ) && ! is_string( $raw_calendar ) )
            || ! preg_match( '/^(?:0|[1-9][0-9]{0,18})$/D', (string) $raw_calendar )
            || (string) (int) $raw_calendar !== (string) $raw_calendar
        ) {
            return new WP_Error( 'coupon_first_order_input', 'شرط اولین سفارش یا شناسه تقویم معتبر نیست.' );
        }
        $calendar_id = (int) $raw_calendar;
        if (
            ( $first_order_scope === 'calendar' && $calendar_id <= 0 )
            || ( $calendar_id > 0 && ! GFCB_DB::get_calendar( $calendar_id ) )
        ) {
            return new WP_Error( 'coupon_first_order_calendar', 'برای این شرط، تقویم معتبر و مشخص انتخاب کنید.' );
        }

        $type = in_array(
            $data['type'] ?? 'percent',
            [
                'percent',
                'fixed',
            ],
            true
        )
            ? $data['type']
            : 'percent';

        $scope_type = sanitize_key(
            (string) (
                $data['scope_type'] ?? 'public'
            )
        );

        if (
            ! in_array(
                $scope_type,
                [
                    'public',
                    'users',
                ],
                true
            )
        ) {
            $scope_type = 'public';
        }

        $allowed_user_ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'absint',
                        (array) (
                            $data['allowed_user_ids']
                            ?? []
                        )
                    )
                )
            )
        );

        if ( $scope_type === 'public' ) {
            $allowed_user_ids = [];
        }

        $allowed_user_ids_json = wp_json_encode(
            $allowed_user_ids
        );

        $row = [
            'code'        => self::normalize( $data['code'] ?? '' ),
            'type'        => $type,
            'amount'      => max( 0, (float) ( $data['amount'] ?? 0 ) ),
            'min_total'   => max( 0, (float) ( $data['min_total'] ?? 0 ) ),
            'usage_limit' => max( 0, (int) ( $data['usage_limit'] ?? 0 ) ),
            'per_user_limit' => max(
                0,
                (int) (
                    $data['per_user_limit'] ?? 0
                )
            ),
            'scope_type' => $scope_type,
            'allowed_user_ids' => is_string(
                $allowed_user_ids_json
            )
                ? $allowed_user_ids_json
                : '[]',
            'stackable'   => ! empty( $data['stackable'] ) ? 1 : 0,
            'calendar_id' => $calendar_id,
            'first_order_scope' => $first_order_scope,
            'expires_at'  => ! empty( $data['expires_at'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data['expires_at'] ) ? $data['expires_at'] : null,
            'is_active'   => ! empty( $data['is_active'] ) ? 1 : 0,
        ];

        if ( $type === 'percent' ) {
            $row['amount'] = min( 100, $row['amount'] );
        }

        if ( $row['code'] === '' ) {
            return new WP_Error( 'empty_code', 'کد تخفیف نمی‌تواند خالی باشد.' );
        }

        if ( $id ) {
            $updated = $wpdb->update(
                $t,
                $row,
                [
                    'id' => $id,
                ]
            );

            if ( false === $updated ) {
                return new WP_Error(
                    'coupon_update_failed',
                    'ذخیره تغییرات کد تخفیف ناموفق بود.',
                    [
                        'database_error' => (string) $wpdb->last_error,
                    ]
                );
            }

            self::flush_all_cache();

            return $id;
        }

        $inserted = $wpdb->insert(
            $t,
            $row
        );

        if ( false === $inserted ) {
            return new WP_Error(
                'coupon_insert_failed',
                'ایجاد کد تخفیف ناموفق بود.',
                [
                    'database_error' => (string) $wpdb->last_error,
                ]
            );
        }

        $new_id = (int) $wpdb->insert_id;

        if ( $new_id <= 0 ) {
            return new WP_Error(
                'coupon_insert_id_missing',
                'کد تخفیف ایجاد شد اما شناسه آن دریافت نشد.'
            );
        }

        self::flush_all_cache();

        return $new_id;
    }

    public static function delete( int $id ) {
        if ( $id <= 0 ) {
            return new WP_Error( 'invalid_coupon_id', 'شناسه کد تخفیف نامعتبر است.' );
        }
        global $wpdb;
        $engine = GFCB_DB::assert_innodb_tables( [
            GFCB_DB::coupons_table(), GFCB_DB::coupon_usages_table(), GFCB_DB::reservations_table(),
        ] );
        if ( is_wp_error( $engine ) ) {
            return $engine;
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'coupon_delete_begin', 'شروع حذف کوپن ناموفق بود.' );
        }
        try {
            $coupon = $wpdb->get_row( $wpdb->prepare(
                'SELECT id FROM ' . GFCB_DB::coupons_table() . ' WHERE id = %d FOR UPDATE', $id
            ) );
            if ( $wpdb->last_error !== '' || ! $coupon ) {
                throw new RuntimeException( 'کوپن یافت نشد یا خواندن آن ناموفق بود.' );
            }
            $usage = $wpdb->get_var( $wpdb->prepare(
                'SELECT id FROM ' . GFCB_DB::coupon_usages_table() . ' WHERE coupon_id = %d LIMIT 1 FOR UPDATE', $id
            ) );
            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'بررسی مصرف‌های کوپن ناموفق بود.' );
            }
            $reservation = $wpdb->get_var( $wpdb->prepare(
                'SELECT id FROM ' . GFCB_DB::reservations_table() . ' WHERE coupon_id = %d LIMIT 1', $id
            ) );
            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'بررسی سفارش‌های کوپن ناموفق بود.' );
            }
            if ( $usage !== null || $reservation !== null ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error( 'coupon_has_usage', 'این کوپن به سفارش یا سابقه مصرف متصل است؛ آن را غیرفعال کنید، نه حذف.' );
            }
            if ( $wpdb->delete( GFCB_DB::coupons_table(), [ 'id' => $id ], [ '%d' ] ) !== 1 ) {
                throw new RuntimeException( 'حذف کوپن کامل نشد.' );
            }
            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException( 'ثبت نهایی حذف کوپن ناموفق بود.' );
            }
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error( 'coupon_delete_failed', $error->getMessage() );
        }
        self::flush_all_cache();
        return true;
    }

    private static function first_order_check(
        object $coupon, int $user_id, int $calendar_id, int $exclude_reservation_id = 0
    ): true|WP_Error {
        global $wpdb;
        if ( ! GFCB_DB::coupon_first_order_schema_ready() ) {
            return new WP_Error( 'first_order_schema_missing', 'ساختار کوپن کامل نصب نشده است.' );
        }
        $scope = $coupon->first_order_scope ?? null;
        if ( ! is_string( $scope ) || ! in_array( $scope, [ 'none', 'global', 'calendar' ], true ) ) {
            return new WP_Error( 'first_order_scope_invalid', 'شرط اولین سفارش این کوپن معتبر نیست.' );
        }
        if ( $scope === 'none' ) {
            return true;
        }
        if ( $user_id <= 0 || ! get_userdata( $user_id ) || $exclude_reservation_id < 0 ) {
            return new WP_Error( 'first_order_login_required', 'برای این کوپن باید با حساب معتبر وارد شوید.' );
        }
        $scope_calendar = $scope === 'calendar' ? (int) $coupon->calendar_id : 0;
        if ( $scope === 'calendar' && ( $scope_calendar <= 0 || $scope_calendar !== $calendar_id ) ) {
            return new WP_Error( 'first_order_calendar_invalid', 'تقویم شرط اولین سفارش با رزرو تطبیق ندارد.' );
        }
        $history = "r.user_id = %d AND r.id <> %d AND (
            r.status IN (%s, %s, %s)
            OR COALESCE(CAST(r.paid_at AS CHAR), '') NOT IN ('', '0000-00-00 00:00:00')
        )";
        $params = [
            $user_id, $exclude_reservation_id,
            GFCB_Order_Status::CONFIRMED, GFCB_Order_Status::AWAITING_REVIEW, GFCB_Order_Status::REJECTED,
        ];
        if ( $scope === 'calendar' ) {
            $history .= ' AND r.calendar_id = %d';
            $params[] = $scope_calendar;
        }
        $params = array_merge( $params, [ $user_id, $exclude_reservation_id, $scope, $scope_calendar ] );
        $result = $wpdb->get_row( $wpdb->prepare(
            'SELECT EXISTS(SELECT 1 FROM ' . GFCB_DB::reservations_table() . " r WHERE {$history} LIMIT 1) AS prior_success,
             EXISTS(SELECT 1 FROM " . GFCB_DB::coupon_usages_table() . " u
                    WHERE u.user_id = %d AND u.reservation_id <> %d AND u.status = 'held'
                      AND (
                        u.first_order_scope NOT IN ('none', 'global', 'calendar')
                        OR (u.first_order_scope = 'calendar' AND u.first_order_calendar_id <= 0)
                        OR u.first_order_scope = 'global'
                        OR (u.first_order_scope = 'calendar' AND (%s = 'global' OR u.first_order_calendar_id = %d))
                      ) LIMIT 1) AS pending_right",
            $params
        ) );
        if (
            $wpdb->last_error !== '' || ! $result
            || ! in_array( (string) $result->prior_success, [ '0', '1' ], true )
            || ! in_array( (string) $result->pending_right, [ '0', '1' ], true )
        ) {
            return new WP_Error( 'first_order_history_failed', 'بررسی سابقه اولین سفارش کامل نشد.' );
        }
        if ( (int) $result->prior_success === 1 ) {
            return new WP_Error( 'first_order_history_exists', 'این کوپن فقط برای حساب بدون سابقه سفارش مشمول است.' );
        }
        if ( (int) $result->pending_right === 1 ) {
            return new WP_Error( 'first_order_right_held', 'حق استفاده اولین سفارش در سفارش دیگری رزرو است؛ ابتدا آن سفارش را تعیین تکلیف کنید.' );
        }
        return true;
    }

    /**
     * اعتبارسنجی کوپن برای یک مبلغ و تقویم مشخص.
     * خروجی: [ 'valid'=>bool, 'message'=>string, 'coupon'=>object|null ]
     */
    public static function validate(
        string $code,
        float $amount,
        int $calendar_id = 0,
        int $user_id = 0,
        int $reservation_id = 0
    ): array {
        global $wpdb;

        if ( ! GFCB_DB::coupon_first_order_schema_ready() ) {
            return [
                'valid' => false, 'message' => 'ساختار کوپن کامل نصب نشده است.',
                'coupon' => null, 'context_error' => $reservation_id !== 0,
            ];
        }

        $coupon = self::get_by_code(
            $code
        );
        if ( $wpdb->last_error !== '' ) {
            return [
                'valid' => false, 'message' => 'خواندن کوپن ناموفق بود؛ قیمت‌گذاری متوقف شد.',
                'coupon' => null, 'context_error' => true,
            ];
        }

        if ( ! $coupon ) {
            return [
                'valid'   => false,
                'message' => 'کد تخفیف نامعتبر است.',
                'coupon'  => null,
                'context_error' => $reservation_id !== 0,
            ];
        }

        $user_id = $user_id > 0
            ? $user_id
            : ( $reservation_id > 0 ? 0 : get_current_user_id() );

        $has_own_usage = false;

        if ( $reservation_id !== 0 ) {
            if (
                $reservation_id < 0
                || $user_id <= 0
                || $calendar_id <= 0
            ) {
                return [
                    'valid' => false,
                    'message' => 'زمینه مالک و سفارش برای بررسی کوپن معتبر نیست.',
                    'coupon' => null,
                    'context_error' => true,
                ];
            }

            $proof = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT r.user_id, r.calendar_id, r.coupon_id,
                            r.status, r.trashed_at,
                            u.id AS usage_id, u.status AS usage_status
                     FROM ' . GFCB_DB::reservations_table() . ' r
                     LEFT JOIN ' . GFCB_DB::coupon_usages_table() . ' u
                       ON u.reservation_id = r.id
                      AND u.coupon_id = %d
                      AND u.user_id = %d
                     WHERE r.id = %d
                     LIMIT 1',
                    (int) $coupon->id,
                    $user_id,
                    $reservation_id
                )
            );

            if (
                $wpdb->last_error !== ''
                || ! $proof
                || (int) $proof->user_id !== $user_id
                || (int) $proof->calendar_id !== $calendar_id
                || (int) $proof->coupon_id !== (int) $coupon->id
                || ! empty( $proof->trashed_at )
                || ! in_array(
                    (string) $proof->status,
                    [
                        GFCB_Order_Status::CONFIRMED,
                        GFCB_Order_Status::AWAITING_REVIEW,
                    ],
                    true
                )
                || (int) $proof->usage_id <= 0
                || (string) $proof->usage_status !== 'committed'
            ) {
                return [
                    'valid' => false,
                    'message' => 'مصرف ثبت‌شده کوپن با سفارش، تقویم یا مالک آن تطبیق ندارد.',
                    'coupon' => null,
                    'context_error' => true,
                ];
            }

            $has_own_usage = true;
        }

        if ( ! (int) $coupon->is_active ) {
            return [
                'valid'   => false,
                'message' => 'این کد تخفیف غیرفعال است.',
                'coupon'  => null,
            ];
        }

        if (
            $coupon->expires_at
            && $coupon->expires_at
                < current_time( 'Y-m-d' )
        ) {
            return [
                'valid'   => false,
                'message' => 'این کد تخفیف منقضی شده است.',
                'coupon'  => null,
            ];
        }

        if (
            ! $has_own_usage
            && (int) $coupon->usage_limit > 0
            && (
                (int) $coupon->used_count
                + (int) $coupon->held_count
            ) >= (int) $coupon->usage_limit
        ) {
            return [
                'valid'   => false,
                'message' => 'ظرفیت استفاده از این کد تخفیف تمام شده یا در رزرو دیگری Hold شده است.',
                'coupon'  => null,
            ];
        }

        if (
            (int) $coupon->calendar_id > 0
            && (int) $coupon->calendar_id
                !== $calendar_id
        ) {
            return [
                'valid'   => false,
                'message' => 'این کد برای این تقویم قابل استفاده نیست.',
                'coupon'  => null,
            ];
        }

        if (
            (float) $coupon->min_total > 0
            && $amount < (float) $coupon->min_total
        ) {
            return [
                'valid' => false,
                'message' => 'حداقل مبلغ سفارش برای این کد '
                    . number_format_i18n(
                        $coupon->min_total
                    )
                    . ' تومان است.',
                'coupon' => null,
            ];
        }


        if (
            (string) $coupon->scope_type
            === 'users'
        ) {
            if ( $user_id <= 0 ) {
                return [
                    'valid'   => false,
                    'message' => 'برای استفاده از این کد باید وارد حساب کاربری شوید.',
                    'coupon'  => null,
                ];
            }

            $allowed_user_ids = json_decode(
                (string) $coupon->allowed_user_ids,
                true
            );

            $allowed_user_ids = is_array(
                $allowed_user_ids
            )
                ? array_map(
                    'absint',
                    $allowed_user_ids
                )
                : [];

            if (
                ! in_array(
                    $user_id,
                    $allowed_user_ids,
                    true
                )
            ) {
                return [
                    'valid'   => false,
                    'message' => 'این کد تخفیف برای حساب شما صادر نشده است.',
                    'coupon'  => null,
                ];
            }
        }

        if (
            ! $has_own_usage
            && (int) $coupon->per_user_limit > 0
        ) {
            if ( $user_id <= 0 ) {
                return [
                    'valid'   => false,
                    'message' => 'برای استفاده از این کد باید وارد حساب کاربری شوید.',
                    'coupon'  => null,
                ];
            }

            $user_usage = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*)
                     FROM ' . GFCB_DB::coupon_usages_table() . '
                     WHERE coupon_id = %d
                       AND user_id = %d
                       AND status IN (%s, %s)',
                    (int) $coupon->id,
                    $user_id,
                    'held',
                    'committed'
                )
            );

            if ( $wpdb->last_error !== '' ) {
                return [
                    'valid' => false, 'message' => 'بررسی سقف مصرف کوپن ناموفق بود.',
                    'coupon' => null, 'context_error' => true,
                ];
            }

            if (
                $user_usage
                >= (int) $coupon->per_user_limit
            ) {
                return [
                    'valid'   => false,
                    'message' => 'سقف استفاده شما از این کد تخفیف به پایان رسیده است.',
                    'coupon'  => null,
                ];
            }
        }

        if ( ! $has_own_usage ) {
            $first = self::first_order_check( $coupon, $user_id, $calendar_id );
            if ( is_wp_error( $first ) ) {
                return [
                    'valid' => false, 'message' => $first->get_error_message(),
                    'coupon' => null, 'context_error' => $reservation_id !== 0,
                ];
            }
        }

        return [
            'valid'   => true,
            'message' => 'کد تخفیف اعمال شد.',
            'coupon'  => $coupon,
        ];
    }

    /**
     * Couponهای اختصاصی یک کاربر.
     */
    public static function for_user(
        int $user_id,
        bool $active_only = true
    ): array {
        $user_id = absint(
            $user_id
        );

        if ( $user_id <= 0 ) {
            return [];
        }

        $coupons = self::get_all();

        $result = [];

        foreach ( $coupons as $coupon ) {
            if (
                (string) (
                    $coupon->scope_type ?? 'public'
                ) !== 'users'
            ) {
                continue;
            }

            $allowed_user_ids = json_decode(
                (string) (
                    $coupon->allowed_user_ids
                    ?? '[]'
                ),
                true
            );

            $allowed_user_ids = is_array(
                $allowed_user_ids
            )
                ? array_map(
                    'absint',
                    $allowed_user_ids
                )
                : [];

            if (
                ! in_array(
                    $user_id,
                    $allowed_user_ids,
                    true
                )
            ) {
                continue;
            }

            if ( $active_only ) {
                if ( ! (int) $coupon->is_active ) {
                    continue;
                }

                if (
                    ! empty( $coupon->expires_at )
                    && (string) $coupon->expires_at
                        < current_time( 'Y-m-d' )
                ) {
                    continue;
                }

                if (
                    (int) $coupon->usage_limit > 0
                    && (
                        (int) $coupon->used_count
                        + (int) $coupon->held_count
                    ) >= (int) $coupon->usage_limit
                ) {
                    continue;
                }

                if (
                    (int) $coupon->per_user_limit > 0
                    && self::user_usage_count(
                        (int) $coupon->id,
                        $user_id,
                        true
                    ) >= (int) $coupon->per_user_limit
                ) {
                    continue;
                }
            }

            if ( $active_only ) {
                $first = self::first_order_check( $coupon, $user_id, (int) $coupon->calendar_id );
                if ( is_wp_error( $first ) ) {
                    continue;
                }
            }

            $coupon->user_used_count = self::user_usage_count(
                (int) $coupon->id,
                $user_id,
                false
            );

            $coupon->user_active_count = self::user_usage_count(
                (int) $coupon->id,
                $user_id,
                true
            );

            $result[] = $coupon;
        }

        return $result;
    }

    /**
     * تعداد مصرف Coupon توسط یک کاربر.
     *
     * در حالت active_only، رکوردهای Held و Committed محاسبه می‌شوند.
     * در حالت عادی فقط مصرف نهایی Committed محاسبه می‌شود.
     */
    public static function user_usage_count(
        int $coupon_id,
        int $user_id,
        bool $active_only = false
    ): int {
        global $wpdb;

        $coupon_id = absint(
            $coupon_id
        );

        $user_id = absint(
            $user_id
        );

        if (
            $coupon_id <= 0
            || $user_id <= 0
        ) {
            return 0;
        }

        if ( $active_only ) {
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*)
                     FROM ' . GFCB_DB::coupon_usages_table() . '
                     WHERE coupon_id = %d
                       AND user_id = %d
                       AND status IN (%s, %s)',
                    $coupon_id,
                    $user_id,
                    'held',
                    'committed'
                )
            );
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*)
                 FROM ' . GFCB_DB::coupon_usages_table() . '
                 WHERE coupon_id = %d
                   AND user_id = %d
                   AND status = %s',
                $coupon_id,
                $user_id,
                'committed'
            )
        );
    }


    /**
     * محاسبه مبلغ تخفیف کوپن روی یک مبلغ پایه.
     */
    public static function calc_discount( object $coupon, float $base ): float {
        if ( $coupon->type === 'fixed' ) {
            return min( $base, (float) $coupon->amount );
        }
        // percent
        return round( $base * min( 100, (float) $coupon->amount ) / 100, 2 );
    }

    /**
     * @return object|WP_Error
     */
    public static function hold(
        int $coupon_id,
        int $user_id,
        int $reservation_id,
        string $idempotency_key
    ) {
        global $wpdb;

        $coupon_id = absint( $coupon_id );
        $user_id = absint( $user_id );
        $reservation_id = absint(
            $reservation_id
        );

        $idempotency_key = substr(
            sanitize_text_field(
                $idempotency_key
            ),
            0,
            191
        );

        if (
            $coupon_id <= 0
            || $reservation_id <= 0
            || $idempotency_key === ''
        ) {
            return new WP_Error(
                'gfcb_coupon_hold_invalid',
                'اطلاعات Hold کد تخفیف معتبر نیست.'
            );
        }

        $coupons_table = GFCB_DB::coupons_table();
        $usages_table  = GFCB_DB::coupon_usages_table();

        if ( ! GFCB_DB::coupon_first_order_schema_ready() ) {
            return new WP_Error( 'first_order_schema_missing', 'ساختار کوپن کامل نصب نشده است.' );
        }
        $engine = GFCB_DB::assert_innodb_tables( [
            GFCB_DB::reservations_table(), GFCB_DB::coupons_table(),
            GFCB_DB::coupon_usages_table(), $wpdb->users,
        ] );
        if ( is_wp_error( $engine ) ) {
            return $engine;
        }
        if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) ) {
            return new WP_Error( 'coupon_hold_isolation', 'آماده‌سازی تراکنش Hold کوپن ناموفق بود.' );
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
            if ( (int) $order->coupon_id !== $coupon_id ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error( 'coupon_hold_order_mismatch', 'کوپن با سفارش قفل‌شده تطبیق ندارد.' );
            }
            if ( $user_id > 0 ) {
                $account = $wpdb->get_var( $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user_id
                ) );
                if ( $wpdb->last_error !== '' || (int) $account !== $user_id ) {
                    throw new RuntimeException( 'coupon_hold_user_lock_failed' );
                }
            }
            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$usages_table}
                     WHERE idempotency_key = %s
                     LIMIT 1
                     FOR UPDATE",
                    $idempotency_key
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'coupon_hold_existing_read_failed' );
            }
            if ( $existing ) {
                if (
                    (int) $existing->coupon_id !== $coupon_id
                    || (int) $existing->user_id !== $user_id
                    || (int) $existing->reservation_id !== $reservation_id
                    || (string) $existing->status !== 'held'
                ) {
                    throw new RuntimeException( 'coupon_hold_existing_context_invalid' );
                }
                if ( false === $wpdb->query( 'COMMIT' ) ) {
                    throw new RuntimeException( 'coupon_hold_existing_commit_failed' );
                }
                return $existing;
            }

            $coupon = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$coupons_table}
                     WHERE id = %d
                     LIMIT 1
                     FOR UPDATE",
                    $coupon_id
                )
            );

            if ( ! $coupon ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_coupon_hold_not_found',
                    'کد تخفیف یافت نشد.'
                );
            }

            if (
                ! (int) $coupon->is_active
                || (
                    $coupon->expires_at
                    && $coupon->expires_at
                        < current_time( 'Y-m-d' )
                )
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_coupon_hold_inactive',
                    'کد تخفیف فعال نیست.'
                );
            }

            if (
                (int) $coupon->usage_limit > 0
                && (
                    (int) $coupon->used_count
                    + (int) $coupon->held_count
                ) >= (int) $coupon->usage_limit
            ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'gfcb_coupon_hold_limit',
                    'ظرفیت استفاده از کد تخفیف به پایان رسیده است.'
                );
            }

            if (
                (string) $coupon->scope_type
                === 'users'
            ) {
                $allowed_user_ids = json_decode(
                    (string) $coupon->allowed_user_ids,
                    true
                );

                $allowed_user_ids = is_array(
                    $allowed_user_ids
                )
                    ? array_map(
                        'absint',
                        $allowed_user_ids
                    )
                    : [];

                if (
                    $user_id <= 0
                    || ! in_array(
                        $user_id,
                        $allowed_user_ids,
                        true
                    )
                ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_coupon_hold_user_denied',
                        'این کد تخفیف برای این کاربر صادر نشده است.'
                    );
                }
            }

            if (
                (int) $coupon->per_user_limit > 0
            ) {
                if ( $user_id <= 0 ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_coupon_hold_login_required',
                        'استفاده از این کد نیازمند ورود به حساب است.'
                    );
                }

                $user_usage = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(*)
                         FROM {$usages_table}
                         WHERE coupon_id = %d
                           AND user_id = %d
                           AND status IN (%s, %s)
                         FOR UPDATE",
                        $coupon_id,
                        $user_id,
                        'held',
                        'committed'
                    )
                );

                if ( $wpdb->last_error !== '' ) {
                    throw new RuntimeException( 'coupon_hold_user_count_failed' );
                }

                if (
                    $user_usage
                    >= (int) $coupon->per_user_limit
                ) {
                    $wpdb->query( 'ROLLBACK' );

                    return new WP_Error(
                        'gfcb_coupon_hold_user_limit',
                        'سقف استفاده کاربر از این کد به پایان رسیده است.'
                    );
                }
            }

            if ( (int) $coupon->calendar_id > 0 && (int) $coupon->calendar_id !== (int) $order->calendar_id ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error( 'coupon_hold_calendar_mismatch', 'تقویم فعلی کوپن با سفارش تطبیق ندارد.' );
            }
            $first = self::first_order_check( $coupon, $user_id, (int) $order->calendar_id, $reservation_id );
            if ( is_wp_error( $first ) ) {
                $wpdb->query( 'ROLLBACK' );
                return $first;
            }

            $now = current_time( 'mysql' );

            $coupon_updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$coupons_table}
                     SET held_count = held_count + 1
                     WHERE id = %d",
                    $coupon_id
                )
            );

            if ( $coupon_updated !== 1 ) {
                throw new RuntimeException(
                    'coupon_hold_count_failed'
                );
            }

            $inserted = $wpdb->insert(
                $usages_table,
                [
                    'coupon_id'       => $coupon_id,
                    'user_id'         => $user_id,
                    'reservation_id'  => $reservation_id,
                    'status'          => 'held',
                    'first_order_scope' => $coupon->first_order_scope,
                    'first_order_calendar_id' => $coupon->first_order_scope === 'calendar' ? (int) $order->calendar_id : 0,
                    'idempotency_key' => $idempotency_key,
                    'held_at'         => $now,
                    'committed_at'    => null,
                    'released_at'     => null,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]
            );

            if ( $inserted !== 1 ) {
                throw new RuntimeException(
                    'coupon_hold_insert_failed'
                );
            }

            $usage_id = (int) $wpdb->insert_id;

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException( 'coupon_hold_commit_failed' );
            }
        } catch ( Throwable $exception ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'gfcb_coupon_hold_failed',
                'Hold کد تخفیف انجام نشد.'
            );
        }

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$usages_table}
                 WHERE id = %d",
                $usage_id
            )
        );
    }

    public static function commit_for_reservation(
        int $reservation_id,
        bool $manage_transaction = true
    ): bool {
        return self::finish_for_reservation(
            $reservation_id,
            true,
            $manage_transaction
        );
    }

    public static function release_for_reservation(
        int $reservation_id,
        bool $manage_transaction = true
    ): bool {
        return self::finish_for_reservation(
            $reservation_id,
            false,
            $manage_transaction
        );
    }

    private static function finish_for_reservation(
        int $reservation_id,
        bool $commit,
        bool $manage_transaction = true
    ): bool {
        global $wpdb;

        $reservation_id = absint( $reservation_id );

        if ( $reservation_id <= 0 ) {
            return false;
        }

        $coupons_table = GFCB_DB::coupons_table();
        $usages_table  = GFCB_DB::coupon_usages_table();

        if (
            $manage_transaction
            && false === $wpdb->query( 'START TRANSACTION' )
        ) {
            return false;
        }

        try {
            $order = $wpdb->get_row( $wpdb->prepare(
                'SELECT id, user_id, calendar_id, coupon_id FROM ' . GFCB_DB::reservations_table()
                    . ' WHERE id = %d FOR UPDATE',
                $reservation_id
            ) );
            if ( $wpdb->last_error !== '' || ! $order ) {
                throw new RuntimeException( 'coupon_finish_order_missing' );
            }
            $usages = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM {$usages_table} WHERE reservation_id = %d ORDER BY id ASC LIMIT 2 FOR UPDATE",
                $reservation_id
            ) );
            if ( $wpdb->last_error !== '' || ! is_array( $usages ) ) {
                throw new RuntimeException( 'coupon_usage_read_failed' );
            }
            if ( count( $usages ) > 1 ) {
                throw new RuntimeException( 'coupon_finish_ambiguous_usage' );
            }
            $usage = $usages[0] ?? null;
            if ( $usage ) {
                $scope = $usage->first_order_scope ?? null;
                $scope_calendar = (string) ( $usage->first_order_calendar_id ?? '' );
                if (
                    (int) $usage->reservation_id !== $reservation_id
                    || (int) $usage->user_id !== (int) $order->user_id
                    || (int) $usage->coupon_id !== (int) $order->coupon_id
                    || (int) $usage->coupon_id <= 0
                    || ! in_array( (string) $usage->status, [ 'held', 'committed', 'released' ], true )
                    || ! is_string( $scope ) || ! in_array( $scope, [ 'none', 'global', 'calendar' ], true )
                    || ! preg_match( '/^(?:0|[1-9][0-9]{0,18})$/D', $scope_calendar )
                    || (string) (int) $scope_calendar !== $scope_calendar
                    || ( $scope !== 'none' && (int) $order->user_id <= 0 )
                    || ( $scope === 'calendar' && ( (int) $scope_calendar <= 0 || (int) $scope_calendar !== (int) $order->calendar_id ) )
                    || ( $scope !== 'calendar' && $scope_calendar !== '0' )
                ) {
                    throw new RuntimeException( 'coupon_finish_usage_context_invalid' );
                }
            }

            if ( ! $usage && $commit ) {
                throw new RuntimeException(
                    'coupon_usage_missing'
                );
            }

            if (
                $usage
                && $commit
                && ! in_array(
                    (string) $usage->status,
                    [ 'held', 'committed' ],
                    true
                )
            ) {
                throw new RuntimeException(
                    'coupon_usage_not_committable'
                );
            }

            if (
                $usage
                && (string) $usage->status === 'held'
            ) {
                $coupon = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM {$coupons_table}
                         WHERE id = %d
                         LIMIT 1 FOR UPDATE",
                        (int) $usage->coupon_id
                    )
                );

                if (
                    ! $coupon
                    || (int) $coupon->held_count < 1
                ) {
                    throw new RuntimeException(
                        'coupon_hold_count_invalid'
                    );
                }

                $used_delta = $commit ? 1 : 0;

                $coupon_updated = $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$coupons_table}
                         SET held_count = held_count - 1,
                             used_count = used_count + %d
                         WHERE id = %d
                           AND held_count >= 1",
                        $used_delta,
                        (int) $coupon->id
                    )
                );

                if ( $coupon_updated !== 1 ) {
                    throw new RuntimeException(
                        'coupon_finish_count_failed'
                    );
                }

                $now = current_time( 'mysql' );
                $time_field = $commit
                    ? 'committed_at'
                    : 'released_at';

                $usage_updated = $wpdb->update(
                    $usages_table,
                    [
                        'status'     => $commit
                            ? 'committed'
                            : 'released',
                        $time_field  => $now,
                        'updated_at' => $now,
                    ],
                    [
                        'id'     => (int) $usage->id,
                        'status' => 'held',
                    ]
                );

                if ( $usage_updated !== 1 ) {
                    throw new RuntimeException(
                        'coupon_finish_usage_failed'
                    );
                }
            }

            if (
                $manage_transaction
                && false === $wpdb->query( 'COMMIT' )
            ) {
                throw new RuntimeException(
                    'coupon_finish_commit_failed'
                );
            }
        } catch ( Throwable $exception ) {
            if ( $manage_transaction ) {
                $wpdb->query( 'ROLLBACK' );
            }

            return false;
        }

        self::flush_all_cache();

        return true;
    }

}