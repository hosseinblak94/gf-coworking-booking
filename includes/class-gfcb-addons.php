<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Addons {

    private static ?array $all_cache = null;

    public const BASES = [ 'flat', 'per_person', 'per_person_unit' ];

    public static function get_all(): array {
        if ( self::$all_cache !== null ) {
            return self::$all_cache;
        }

        global $wpdb;
        self::$all_cache = $wpdb->get_results(
            "SELECT * FROM " . GFCB_DB::addons_table() . " ORDER BY sort_order ASC, id ASC"
        ) ?: [];

        return self::$all_cache;
    }

    public static function flush_all_cache(): void {
        self::$all_cache = null;
    }

    private static function strict_positive_int( $value, int $maximum ): ?int {
        if ( ! is_int( $value ) && ! is_string( $value ) ) {
            return null;
        }
        $text = (string) $value;
        if ( ! preg_match( '/^[1-9][0-9]{0,18}$/D', $text ) ) {
            return null;
        }
        $number = (int) $text;
        return (string) $number === $text && $number > 0 && $number <= $maximum
            ? $number : null;
    }

    public static function normalize_selected_quantities( array $raw ): array|WP_Error {
        $out = [];
        foreach ( $raw as $id => $quantity ) {
            $addon_id = self::strict_positive_int( $id, PHP_INT_MAX );
            $selected = self::strict_positive_int( $quantity, GFCB_MAX_QTY );
            if ( $addon_id === null || $selected === null ) {
                return new WP_Error( 'addon_selected_quantity_invalid', 'شناسه یا تعداد انتخابی افزودنی معتبر نیست.' );
            }
            $out[ $addon_id ] = $selected;
        }
        ksort( $out, SORT_NUMERIC );
        return $out;
    }

    public static function snapshot_inventory_quantity( array $item ): int|WP_Error {
        $id = self::strict_positive_int( $item['id'] ?? null, PHP_INT_MAX );
        $selected = $item['selected_quantity'] ?? null;
        $inventory = $item['inventory_quantity'] ?? null;
        $factor = $item['billing_multiplier'] ?? null;
        $billed = $item['quantity'] ?? null;
        $price = $item['unit_price'] ?? null;
        $line = $item['line_total'] ?? null;
        if (
            $id === null || ( $item['quantity_schema'] ?? null ) !== 1
            || ( $item['inventory_mode'] ?? '' ) !== 'global'
            || ! in_array( $item['basis'] ?? '', self::BASES, true )
            || ! in_array( $item['unit_type'] ?? '', [ 'unit', 'hour' ], true )
            || ! is_int( $selected ) || $selected < 1 || $selected > GFCB_MAX_QTY
            || ! is_int( $inventory ) || $inventory !== $selected
            || ( ! is_int( $factor ) && ! is_float( $factor ) )
            || ! is_finite( (float) $factor ) || $factor <= 0
            || ( ! is_int( $billed ) && ! is_float( $billed ) )
            || ! is_finite( (float) $billed ) || $billed <= 0
            || ( ! is_int( $price ) && ! is_float( $price ) )
            || ! is_finite( (float) $price ) || $price < 0
            || ( ! is_int( $line ) && ! is_float( $line ) )
            || ! is_finite( (float) $line ) || $line < 0
        ) {
            return new WP_Error( 'addon_quantity_snapshot_invalid', 'ساختار تعداد یا مبلغ افزودنی در سفارش معتبر نیست.' );
        }
        $expected = $selected * (float) $factor;
        $expected_line = $expected * (float) $price;
        if (
            ! is_finite( $expected ) || ! is_finite( $expected_line )
            || abs( (float) $billed - $expected ) > 0.0000001
            || abs( (float) $line - round( $expected_line, 2 ) ) > 0.0000001
            || ( $item['basis'] === 'flat' && (float) $factor !== 1.0 )
            || ( $item['basis'] === 'per_person' && floor( (float) $factor ) !== (float) $factor )
        ) {
            return new WP_Error( 'addon_quantity_billing_mismatch', 'تعداد انتخابی، ضریب و مبلغ صورتحساب افزودنی تطبیق ندارند.' );
        }
        return $inventory;
    }

    public static function selected_quantities_from_snapshot( array $items ): array|WP_Error {
        $map = [];
        $seen = [];
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $id = self::strict_positive_int( $item['id'] ?? null, PHP_INT_MAX );
            if ( ! array_key_exists( 'quantity_schema', $item ) ) {
                if ( $id !== null ) {
                    if ( isset( $map[ $id ] ) ) {
                        return new WP_Error( 'addon_quantity_duplicate', 'افزودنی با دو مدل تعداد تکرار شده است.' );
                    }
                    $seen[ $id ] = true;
                }
                continue;
            }
            $quantity = self::snapshot_inventory_quantity( $item );
            if ( is_wp_error( $quantity ) ) {
                return $quantity;
            }
            if ( isset( $seen[ $id ] ) ) {
                return new WP_Error( 'addon_quantity_duplicate', 'رکورد تعداد انتخابی افزودنی تکراری است.' );
            }
            $seen[ $id ] = true;
            $map[ $id ] = $quantity;
        }
        ksort( $map, SORT_NUMERIC );
        return $map;
    }

    public static function get( int $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . GFCB_DB::addons_table() . " WHERE id = %d", $id
        ) );
    }

    public static function get_for_calendar( int $calendar_id ): array {
        $out = [];

        foreach ( self::get_all() as $a ) {
            if ( (int) $a->is_active !== 1 ) {
                continue;
            }

            $cals = self::decode_calendar_ids( $a->calendar_ids );

            if ( empty( $cals ) || in_array( $calendar_id, $cals, true ) ) {
                $out[] = $a;
            }
        }

        return $out;
    }

    public static function decode_calendar_ids( $raw ): array {
        if ( is_array( $raw ) ) {
            $arr = $raw;
        } else {
            $arr = json_decode( (string) $raw, true );
        }

        if ( ! is_array( $arr ) ) {
            return [];
        }

        return array_values( array_unique( array_filter( array_map( 'absint', $arr ) ) ) );
    }

    public static function save( array $data, int $id = 0 ) {
        global $wpdb;
        $t = GFCB_DB::addons_table();

        $name = sanitize_text_field( $data['name'] ?? '' );

        if ( $name === '' ) {
            return new WP_Error( 'empty_name', 'نام افزودنی نمی‌تواند خالی باشد.' );
        }

        $basis = in_array( $data['pricing_basis'] ?? 'flat', self::BASES, true )
            ? $data['pricing_basis']
            : 'flat';

        $inventory = ( isset( $data['inventory'] ) && $data['inventory'] !== '' && $data['inventory'] !== null )
            ? max( 0, (int) $data['inventory'] )
            : null;

        $calendar_scope = sanitize_key(
            $data['calendar_scope'] ?? 'all'
        );

        if (
            ! in_array(
                $calendar_scope,
                [
                    'all',
                    'selected',
                ],
                true
            )
        ) {
            $calendar_scope = 'all';
        }

        $calendar_ids = self::decode_calendar_ids(
            $data['calendar_ids'] ?? []
        );

        if ( $calendar_scope === 'selected' ) {
            $valid_calendar_ids = [];

            foreach ( GFCB_DB::get_calendars() as $calendar ) {
                $calendar_id = absint(
                    $calendar->id ?? 0
                );

                if ( $calendar_id > 0 ) {
                    $valid_calendar_ids[] = $calendar_id;
                }
            }

            $calendar_ids = array_values(
                array_intersect(
                    $calendar_ids,
                    $valid_calendar_ids
                )
            );

            if ( empty( $calendar_ids ) ) {
                return new WP_Error(
                    'addon_calendar_required',
                    'حداقل یک تقویم معتبر برای افزودنی انتخاب کنید.'
                );
            }

        } else {
            /*
             * آرایه خالی یا NULL در دیتابیس یعنی همه تقویم‌های
             * فعلی و آینده.
             */
            $calendar_ids = [];
        }

        $row = [
            'name'          => $name,
            'description'   => sanitize_text_field( $data['description'] ?? '' ),
            'price'         => max( 0, (float) ( $data['price'] ?? 0 ) ),
            'pricing_basis' => $basis,
            'inventory'     => $inventory,
            'calendar_ids' => empty( $calendar_ids )
                ? null
                : wp_json_encode(
                    $calendar_ids
                ),
            'quantity_enabled' => ! empty( $data['quantity_enabled'] ) ? 1 : 0,
            'is_required'   => ! empty( $data['is_required'] ) ? 1 : 0,
            'icon'          => sanitize_text_field( $data['icon'] ?? '' ),
            'color'         => GFCB_DB::sanitize_color( $data['color'] ?? '', '' ) ?: null,
            'is_active'     => ! empty( $data['is_active'] ) ? 1 : 0,
            'sort_order'    => (int) ( $data['sort_order'] ?? 0 ),
        ];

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
                    'addon_update_failed',
                    'ذخیره تغییرات افزودنی ناموفق بود.',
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
                'addon_insert_failed',
                'ایجاد افزودنی ناموفق بود.',
                [
                    'database_error' => (string) $wpdb->last_error,
                ]
            );
        }

        $new_id = (int) $wpdb->insert_id;

        if ( $new_id <= 0 ) {
            return new WP_Error(
                'addon_insert_id_missing',
                'افزودنی ایجاد شد اما شناسه آن دریافت نشد.'
            );
        }

        self::flush_all_cache();

        return $new_id;
    }

    public static function delete( int $id ) {
        if ( $id <= 0 ) {
            return new WP_Error(
                'invalid_addon_id',
                'شناسه افزودنی نامعتبر است.'
            );
        }

        global $wpdb;

        $deleted = $wpdb->delete(
            GFCB_DB::addons_table(),
            [
                'id' => $id,
            ],
            [
                '%d',
            ]
        );

        if ( false === $deleted ) {
            return new WP_Error(
                'addon_delete_failed',
                'حذف افزودنی ناموفق بود.',
                [
                    'database_error' => (string) $wpdb->last_error,
                ]
            );
        }

        if ( 0 === $deleted ) {
            return new WP_Error(
                'addon_not_found',
                'افزودنی موردنظر یافت نشد یا قبلاً حذف شده است.'
            );
        }

        self::flush_all_cache();

        return true;
    }

    /**
     * محاسبه‌ی سرورِ افزودنی‌های انتخاب‌شده برای یک تقویم.
     * فقط افزودنی‌های فعال و مجازِ همان تقویم لحاظ می‌شوند.
     * قیمت هر آیتم بر اساس مبنا: flat / per_person / per_person_unit
     * خروجی: [ 'total'=>float, 'items'=>[ [id,name,basis,unit_price,line_total,is_free], ... ] ]
     */
    public static function compute_selected(
        array $addon_ids,
        int $calendar_id,
        int $users,
        float $units,
        string $unit_type = 'unit',
        array $addon_quantities = []
    ): array|WP_Error {
        $addon_quantities = self::normalize_selected_quantities( $addon_quantities );
        if ( is_wp_error( $addon_quantities ) ) {
            return $addon_quantities;
        }
        $users = max( 1, $users );
        $units = max( 0.0, $units );

        if ( $units <= 0 ) {
            if ( $addon_quantities !== [] ) {
                return new WP_Error( 'addon_quantity_units', 'تعداد انتخابی بدون واحد رزرو معتبر نیست.' );
            }
            return [
                'total' => 0.0,
                'items' => [],
            ];
        }

        $unit_type = $unit_type === 'hour'
            ? 'hour'
            : 'unit';

        $ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'absint',
                        $addon_ids
                    )
                )
            )
        );

        $allowed = [];

        foreach (
            self::get_for_calendar( $calendar_id )
            as $addon
        ) {
            $allowed[ (int) $addon->id ] = $addon;
        }

        foreach ( $addon_quantities as $addon_id => $selected ) {
            if (
                ! isset( $allowed[ $addon_id ] )
                || ( (int) $allowed[ $addon_id ]->is_required !== 1 && ! in_array( $addon_id, $ids, true ) )
            ) {
                return new WP_Error( 'addon_quantity_selection', 'تعداد برای افزودنی انتخاب‌نشده، غیرفعال یا نامجاز ارسال شده است.' );
            }
        }
        $total = 0.0;
        $items = [];

        foreach ( $allowed as $addon_id => $addon ) {
            $picked = (
                (int) $addon->is_required === 1
                || in_array(
                    $addon_id,
                    $ids,
                    true
                )
            );

            if ( ! $picked ) {
                continue;
            }

            $price = max(
                0.0,
                (float) $addon->price
            );

            if (
                $addon->pricing_basis
                === 'per_person'
            ) {
                $quantity = (float) $users;

            } elseif (
                $addon->pricing_basis
                === 'per_person_unit'
            ) {
                $quantity = $users * $units;

            } else {
                $quantity = 1.0;
            }

            $quantity_enabled = (int) ( $addon->quantity_enabled ?? 1 ) === 1;
            $selected = $addon_quantities[ $addon_id ]
                ?? ( $quantity_enabled ? null : 1 );

            if ( ! $quantity_enabled && $selected !== 1 ) {
                return new WP_Error(
                    'addon_quantity_not_allowed',
                    'تعداد انتخابی «' . $addon->name . '» باید یک باشد؛ صفحه رزرو را تازه کنید.'
                );
            }

            $factor = $quantity;
            if ( $selected !== null ) {
                if (
                    ! in_array( (string) $addon->pricing_basis, self::BASES, true )
                    || ! is_finite( (float) $factor ) || $factor <= 0
                    || ! is_finite( $price )
                ) {
                    return new WP_Error( 'addon_quantity_pricing', 'مبنای قیمت یا ضریب افزودنی معتبر نیست.' );
                }
                $quantity = $selected * $factor;
            }
            $line = $price * $quantity;
            if ( $selected !== null ) {
                $line = round( $line, 2 );
            }
            $total += $line;
            if ( ! is_finite( $line ) || ! is_finite( $total ) ) {
                return new WP_Error( 'addon_quantity_total', 'مبلغ افزودنی معتبر نیست.' );
            }
            $item = [
                'id'         => $addon_id,
                'name'       => $addon->name,
                'basis'      => $addon->pricing_basis,
                'unit_price' => $price,
                'quantity'   => $quantity,
                'unit_type'  => $unit_type,
                'line_total' => $line,
                'is_free'    => $price <= 0,
            ];
            if ( $selected !== null ) {
                $item['quantity_schema'] = 1;
                $item['selected_quantity'] = $selected;
                $item['billing_multiplier'] = $factor;
                $item['inventory_quantity'] = $selected;
                $item['inventory_mode'] = 'global';
            }
            $items[] = $item;
        }

        return [
            'total' => $total,
            'items' => $items,
        ];
    }

    /**
     * تعداد مصرف‌شده‌ی confirmed یک افزودنی (سراسری).
     */
    public static function confirmed_count( int $addon_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(qty),0) FROM " . GFCB_DB::addon_bookings_table() .
            " WHERE addon_id=%d AND status='confirmed'",
            $addon_id
        ) );
    }

    /**
     * موجودی در دسترسِ یک افزودنی: null یعنی بی‌نهایت.
     */
    public static function available( object $addon ): ?int {
        if ( $addon->inventory === null ) {
            return null; // بی‌نهایت
        }
        return max( 0, (int) $addon->inventory - self::confirmed_count( (int) $addon->id ) );
    }

    public static function basis_label( string $basis ): string {
        switch ( $basis ) {
            case 'per_person':      return 'بر اساس تعداد افراد';
            case 'per_person_unit': return 'بر اساس تعداد افراد × واحدهای رزرو';
            default:                return 'مقدار ثابت';
        }
    }
}