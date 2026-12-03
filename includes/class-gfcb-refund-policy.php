<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * محاسبه سیاست لغو و بازپرداخت هر تقویم.
 */
class GFCB_Refund_Policy {

    public static function description(
        int $calendar_id
    ): string {
        return self::describe_settings(
            self::settings( $calendar_id )
        );
    }

    public static function describe_settings(
        array $settings
    ): string {
        $settings = self::normalize_settings(
            $settings
        );

        if ( ! empty( $settings['_refund_invalid'] ) ) {
            return 'قواعد سیاست لغو این تقویم معتبر نیستند؛ پیش از ثبت درخواست لغو، بررسی پشتیبانی لازم است.';
        }

        if ( empty( $settings['refund_policy_enabled'] ) ) {
            return 'برای این تقویم جریمه لغو اعمال نمی‌شود و مبلغ نقدی سفارش پرداخت‌شده به‌طور کامل قابل بازپرداخت است. بازگشت اعتبار اختصاصی تابع قواعد همان اعتبار است و به پول نقد تبدیل نمی‌شود.';
        }

        $result = static function ( float $percent ): string {
            if ( $percent <= 0 ) {
                return 'مبلغی بازگشت نخواهد شد';
            }

            return number_format_i18n(
                $percent,
                floor( $percent ) === $percent ? 0 : 2
            ) . '٪ از مبلغ نقدی سفارش قابل بازپرداخت است';
        };

        if (
            (int) $settings['refund_policy_version'] === 2
        ) {
            $rules = $settings['refund_rules'];

            if ( $rules === [] ) {
                return 'برای درخواست لغو این تقویم، مبلغی بازگشت نخواهد شد. مبنا، زمان ثبت نهایی تیکت در سرور است.';
            }

            $parts = [];
            $previous_days = null;

            foreach ( $rules as $rule ) {
                $days = (int) $rule['days'];

                if ( $previous_days === null ) {
                    $range = $days === 0
                        ? 'در تمام بازه پیش از شروع رزرو، '
                        : 'اگر حداقل '
                            . number_format_i18n( $days )
                            . ' روز کامل تا شروع رزرو باقی مانده باشد، ';
                } else {
                    $range = $days === 0
                        ? 'پیش از شروع رزرو و با مهلت کمتر از '
                            . number_format_i18n( $previous_days )
                            . ' روز کامل، '
                        : 'از '
                            . number_format_i18n( $days )
                            . ' روز کامل تا کمتر از '
                            . number_format_i18n( $previous_days )
                            . ' روز کامل پیش از شروع رزرو، ';
                }

                $parts[] = $range
                    . $result(
                        (float) $rule['percent']
                    )
                    . '.';

                $previous_days = $days;
            }

            if ( $previous_days > 0 ) {
                $parts[] = 'با باقی‌ماندن کمتر از '
                    . number_format_i18n( $previous_days )
                    . ' روز کامل تا شروع رزرو، مبلغی بازگشت نخواهد شد.';
            }

            $parts[] = 'از لحظه شروع رزرو نیز مبلغی بازگشت نخواهد شد.';
            $parts[] = 'مبنا، زمان ثبت نهایی تیکت در سرور است. وجه نقدی قابل بازپرداخت به کیف پول برمی‌گردد و اعتبار اختصاصی جداگانه و طبق قواعد همان اعتبار تعیین تکلیف می‌شود.';

            return implode(
                ' ',
                $parts
            );
        }

        if ( (int) $settings['refund_cutoff_days'] === 0 ) {
            $text = 'برای درخواست ثبت‌شده پیش از شروع رزرو، '
                . $result(
                    (float) $settings['refund_before_percent']
                )
                . '.';
        } else {
            $text = 'اگر هنگام ثبت درخواست حداقل '
                . number_format_i18n(
                    (int) $settings['refund_cutoff_days']
                )
                . ' روز کامل تا شروع رزرو باقی مانده باشد، '
                . $result(
                    (float) $settings['refund_before_percent']
                )
                . '. با مهلت کمتر و پیش از شروع رزرو، '
                . $result(
                    (float) $settings['refund_after_percent']
                )
                . '.';
        }

        return $text
            . ' برای درخواست ثبت‌شده از لحظه شروع رزرو، '
            . $result(
                (float) $settings['refund_after_start_percent']
            )
            . '. مبنای زمانی درخواست لغو، ثبت نهایی تیکت در سرور است. وجه نقدی قابل بازپرداخت به کیف پول برمی‌گردد؛ اعتبار اختصاصی جداگانه و طبق قواعد همان اعتبار تعیین تکلیف می‌شود.';
    }

    public static function reservation_snapshot(
        object $reservation
    ): string {
        $items = $reservation->items ?? [];

        if ( is_string( $items ) ) {
            $items = $items === ''
                ? []
                : json_decode(
                    $items,
                    true
                );
        }

        if ( ! is_array( $items ) ) {
            return '';
        }

        $money = [];

        foreach (
            [
                'amount',
                'wallet_paid_total',
                'credit_discount_total',
            ]
            as $key
        ) {
            $value = $reservation->$key ?? 0;

            if (
                ! is_numeric( $value )
                || ! is_finite( (float) $value )
                || (float) $value < 0
            ) {
                return '';
            }

            $money[ $key ] = number_format(
                (float) $value,
                2,
                '.',
                ''
            );
        }

        $encoded = wp_json_encode(
            [
                'id' => (int) $reservation->id,

                'user_id' => (int) $reservation->user_id,

                'calendar_id' => (int) $reservation->calendar_id,

                'status' => (string) $reservation->status,

                'currency' => (string) $reservation->currency,

                'money' => $money,

                'wallet_hold_transaction_id' => (int) (
                    $reservation->wallet_hold_transaction_id
                    ?? 0
                ),

                'first_reservation_date' => (string) (
                    $reservation->first_reservation_date
                    ?? ''
                ),

                'updated_at' => (string) (
                    $reservation->updated_at
                    ?? ''
                ),

                'items' => $items,
            ]
        );

        return is_string( $encoded )
            ? hash( 'sha256', $encoded )
            : '';
    }

    public static function defaults(): array {
        return [
            'refund_policy_enabled'       => 1,
            'refund_cutoff_days'          => 7,
            'refund_before_percent'       => 80,
            'refund_after_percent'        => 0,
            'refund_after_start_percent'  => 0,
        ];
    }

    public static function validate_rules(
        $raw
    ): array|WP_Error {
        if (
            ! is_array( $raw )
            || count( $raw ) > 366
        ) {
            return new WP_Error(
                'refund_rules_invalid',
                'ساختار پله‌های بازپرداخت معتبر نیست.'
            );
        }

        $rules = [];
        $seen = [];

        foreach ( $raw as $row ) {
            if (
                ! is_array( $row )
                || ! is_scalar( $row['days'] ?? null )
                || is_bool( $row['days'] )
                || ! is_scalar( $row['percent'] ?? null )
                || is_bool( $row['percent'] )
            ) {
                return new WP_Error(
                    'refund_rule_incomplete',
                    'روز و درصد همه پله‌ها باید وارد شوند.'
                );
            }

            $days = GFCB_User_Identity::normalize_digits(
                trim( (string) $row['days'] )
            );

            $percent = str_replace(
                '٫',
                '.',
                GFCB_User_Identity::normalize_digits(
                    trim( (string) $row['percent'] )
                )
            );

            if (
                ! preg_match(
                    '/^[0-9]{1,3}$/D',
                    $days
                )
                || ! preg_match(
                    '/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D',
                    $percent
                )
                || (int) $days > 365
                || (float) $percent > 100
            ) {
                return new WP_Error(
                    'refund_rule_range',
                    'روز باید عدد صحیح بین صفر و ۳۶۵ و درصد بین صفر و ۱۰۰ با حداکثر دو رقم اعشار باشد.'
                );
            }

            $days = (int) $days;

            if ( isset( $seen[ $days ] ) ) {
                return new WP_Error(
                    'refund_rule_duplicate',
                    'برای یک مهلت روز، بیش از یک پله تعریف نکنید.'
                );
            }

            $seen[ $days ] = true;

            $rules[] = [
                'days' => $days,
                'percent' => round(
                    (float) $percent,
                    2
                ),
            ];
        }

        usort(
            $rules,
            static fn(
                array $a,
                array $b
            ): int => $b['days'] <=> $a['days']
        );

        return $rules;
    }

    public static function editor_rules(
        array $settings
    ): array {
        $settings = self::normalize_settings(
            $settings
        );

        if (
            (int) $settings['refund_policy_version'] === 2
        ) {
            return $settings['refund_rules'];
        }

        if ( ! empty( $settings['_refund_invalid'] ) ) {
            return [];
        }

        $days = (int) $settings['refund_cutoff_days'];
        $before = (float) $settings['refund_before_percent'];
        $after = (float) $settings['refund_after_percent'];

        if ( $days === 0 ) {
            return $before > 0
                ? [
                    [
                        'days' => 0,
                        'percent' => $before,
                    ],
                ]
                : [];
        }

        if ( $before === $after ) {
            return $before > 0
                ? [
                    [
                        'days' => 0,
                        'percent' => $before,
                    ],
                ]
                : [];
        }

        $rules = [
            [
                'days' => $days,
                'percent' => $before,
            ],
        ];

        if ( $after > 0 ) {
            $rules[] = [
                'days' => 0,
                'percent' => $after,
            ];
        }

        return $rules;
    }

    public static function request_datetime(
        int $timestamp
    ): string {
        return ( new DateTimeImmutable( '@' . $timestamp ) )
            ->setTimezone( wp_timezone() )
            ->format( 'Y-m-d H:i:s' );
    }

    public static function request_basis(
        object $reservation
    ): string {
        $copy = clone $reservation;

        $copy->updated_at = '';

        $status = (string) (
            $copy->status ?? ''
        );

        $copy->status = GFCB_Order_Status::holds_inventory( $status )
            ? 'paid'
            : (
                GFCB_Order_Status::is_payable( $status )
                    ? 'unpaid'
                    : $status
            );

        return self::reservation_snapshot(
            $copy
        );
    }

    public static function make_ticket_quote(
        object $reservation,
        array $settings,
        string $calendar_type,
        int $timestamp
    ): array|WP_Error {
        $reservation = clone $reservation;

        if ( is_string( $reservation->items ?? null ) ) {
            $reservation->items = json_decode(
                $reservation->items,
                true
            );
        }

        if (
            ! is_array( $reservation->items ?? null )
            || (int) ( $reservation->id ?? 0 ) <= 0
            || (int) ( $reservation->user_id ?? 0 ) <= 0
            || (int) ( $reservation->calendar_id ?? 0 ) <= 0
        ) {
            return new WP_Error(
                'refund_quote_invalid_order',
                'اطلاعات سفارش برای ثبت درخواست لغو معتبر نیست.'
            );
        }

        $status = (string) (
            $reservation->status ?? ''
        );

        $paid = GFCB_Order_Status::holds_inventory(
            $status
        );

        $basis = self::request_basis(
            $reservation
        );

        if (
            $timestamp <= 0
            || $basis === ''
            || (
                ! $paid
                && ! GFCB_Order_Status::is_payable( $status )
            )
            || (string) ( $reservation->currency ?? '' )
                !== GFCB_Wallet::CURRENCY_IRT
        ) {
            return new WP_Error(
                'refund_quote_invalid_order',
                'اطلاعات سفارش برای ثبت درخواست لغو معتبر نیست.'
            );
        }

        $settings = self::normalize_settings(
            $settings
        );

        if ( ! empty( $settings['_refund_invalid'] ) ) {
            return new WP_Error(
                'refund_quote_policy_invalid',
                'قواعد سیاست لغو این تقویم معتبر نیستند؛ بررسی پشتیبانی لازم است.'
            );
        }

        $policy = $paid
            ? self::evaluate(
                $reservation,
                $settings,
                $timestamp,
                $calendar_type
            )
            : [
                'valid' => true,
                'enabled' => ! empty(
                    $settings['refund_policy_enabled']
                ),
                'percent' => 0.0,
                'amount' => 0.0,
                'days_before' => null,
                'policy_stage' => 'not_paid',
                'settings' => $settings,
                'start_at' => null,
                'start_timestamp' => null,
            ];

        if ( empty( $policy['valid'] ) ) {
            return new WP_Error(
                'refund_quote_date_invalid',
                'زمان شروع سفارش برای محاسبه بازپرداخت معتبر نیست.'
            );
        }

        return [
            'schema' => 1,
            'reservation_id' => (int) $reservation->id,
            'user_id' => (int) $reservation->user_id,
            'calendar_id' => (int) $reservation->calendar_id,
            'request_timestamp' => $timestamp,
            'reservation_basis' => $basis,
            'cash_base' => (float) $reservation->amount,
            'credit_discount_base' => (float) (
                $reservation->credit_discount_total ?? 0
            ),
            'paid' => $paid,
            'description' => self::describe_settings(
                $settings
            ),
            'policy' => $policy,
        ];
    }

    public static function ticket_quote(
        object $ticket,
        object $reservation,
        bool $require_current = true
    ): array|WP_Error {
        $raw = $ticket->refund_quote ?? '';

        if ( ! is_string( $raw ) || $raw === '' ) {
            return new WP_Error(
                'ticket_refund_quote_missing',
                'برای این تیکت سیاست زمان ثبت ذخیره نشده است؛ مبلغ تاریخی آن قابل محاسبه مطمئن نیست. بررسی دستی لازم است و سیاست امروز جایگزین آن نمی‌شود.'
            );
        }

        $quote = json_decode(
            $raw,
            true
        );

        $policy = is_array( $quote )
            ? ( $quote['policy'] ?? null )
            : null;

        if (
            ! is_array( $quote )
            || ( $quote['schema'] ?? null ) !== 1
            || ! is_array( $policy )
            || ( $policy['valid'] ?? false ) !== true
            || ! is_array( $policy['settings'] ?? null )
            || ! is_int( $quote['request_timestamp'] ?? null )
            || $quote['request_timestamp'] <= 0
            || ! is_bool( $quote['paid'] ?? null )
            || ! is_string( $quote['reservation_basis'] ?? null )
            || ! preg_match(
                '/^[a-f0-9]{64}$/D',
                $quote['reservation_basis']
            )
            || ! is_string( $quote['description'] ?? null )
            || ! is_int( $quote['reservation_id'] ?? null )
            || ! is_int( $quote['user_id'] ?? null )
            || ! is_int( $quote['calendar_id'] ?? null )
            || $quote['calendar_id'] <= 0
            || $quote['reservation_id']
                !== (int) $ticket->reservation_id
            || (int) $ticket->reservation_id
                !== (int) $reservation->id
            || $quote['user_id']
                !== (int) $ticket->user_id
            || (int) $ticket->user_id
                !== (int) $reservation->user_id
        ) {
            return new WP_Error(
                'ticket_refund_quote_invalid',
                'اطلاعات سیاست ثبت‌شده تیکت معتبر نیست؛ بررسی مدیریتی لازم است.'
            );
        }

        foreach (
            [
                $quote['cash_base'] ?? null,
                $quote['credit_discount_base'] ?? null,
                $policy['percent'] ?? null,
                $policy['amount'] ?? null,
            ]
            as $value
        ) {
            if (
                ! is_numeric( $value )
                || ! is_finite( (float) $value )
                || (float) $value < 0
            ) {
                return new WP_Error(
                    'ticket_refund_quote_amount_invalid',
                    'مقادیر مالی سیاست ثبت‌شده معتبر نیستند.'
                );
            }
        }

        $percent = (float) $policy['percent'];

        if (
            $percent > 100
            || (
                ! $quote['paid']
                && $percent != 0.0
            )
            || abs(
                round( (float) $policy['amount'], 2 )
                - round(
                    (float) $quote['cash_base']
                        * $percent
                        / 100,
                    2
                )
            ) > 0.00001
        ) {
            return new WP_Error(
                'ticket_refund_quote_total_mismatch',
                'مبلغ و درصد سیاست ثبت‌شده با هم سازگار نیستند.'
            );
        }

        if ( $require_current ) {
            $basis = self::request_basis(
                $reservation
            );

            if (
                $basis === ''
                || ! hash_equals(
                    $quote['reservation_basis'],
                    $basis
                )
            ) {
                return new WP_Error(
                    'ticket_refund_order_changed',
                    'مبلغ، زمان، واحدها یا وضعیت پرداخت سفارش پس از درخواست تغییر کرده است؛ این مورد نیازمند بررسی مجدد است و نباید خودکار بازپرداخت شود.'
                );
            }
        }

        return $quote;
    }

    public static function quote_summary(
        array $quote,
        bool $frozen = false
    ): string {
        $policy = $quote['policy'];

        $stamp = self::request_datetime(
            (int) $quote['request_timestamp']
        );

        $html = '<div class="gfcb-account-notice is-info gfcb-ticket-refund-summary"><strong>'
            . (
                $frozen
                    ? 'سیاست ثبت‌شده درخواست لغو'
                    : 'برآورد لغو سفارش'
            )
            . '</strong>';

        $html .= '<p>'
            . esc_html( $quote['description'] )
            . '</p>';

        $html .= '<p>'
            . (
                $frozen
                    ? 'زمان ثبت درخواست: '
                    : 'زمان محاسبه پیش‌نمایش: '
            )
            . esc_html(
                GFCB_Account_Date::datetime( $stamp )
            )
            . '</p>';

        $deadline = $policy['refund_deadline_timestamp']
            ?? null;

        if ( is_int( $deadline ) && $deadline > 0 ) {
            $html .= '<p><strong>آخرین مهلت سیاست لغو: '
                . esc_html(
                    GFCB_Account_Date::datetime(
                        self::request_datetime(
                            $deadline
                        )
                    )
                )
                . '</strong></p>';
        }

        $refund_amount = $policy['amount'] ?? null;

        if (
            ! is_numeric( $refund_amount )
            || ! is_finite( (float) $refund_amount )
            || (float) $refund_amount < 0
        ) {
            return '<div class="gfcb-account-notice is-error">مبلغ محاسبه لغو معتبر نیست؛ بررسی پشتیبانی لازم است.</div>';
        }

        $refund_amount = (float) $refund_amount;

        $html .= '<p class="gfcb-ticket-refund-amount">'
            . (
                $frozen
                    ? 'مبلغ بازپرداخت ثبت‌شده برای این درخواست: '
                    : 'برآورد بازپرداخت نقدی: '
            )
            . '<strong><bdi>'
            . esc_html(
                number_format_i18n(
                    $refund_amount,
                    floor( $refund_amount ) === $refund_amount
                        ? 0
                        : 2
                )
            )
            . ' تومان</bdi></strong></p>';

        if ( ! $quote['paid'] ) {
            $html .= '<p>برای این سفارش پرداخت قطعی ثبت نشده است؛ لغو آن بازپرداخت نقدی ندارد.</p>';
        } elseif ( (float) $policy['percent'] <= 0 ) {
            $html .= '<p><strong>امکان بازپرداخت سفارش بر اساس سیاست لغو تقویم وجود ندارد.</strong></p>';
        } elseif ( $refund_amount <= 0 ) {
            $html .= '<p>این سفارش سهم پرداخت نقدی ندارد؛ مبلغ نقدی برای بازگشت وجود ندارد.</p>';
        }

        if (
            (float) (
                $quote['credit_discount_base'] ?? 0
            ) > 0
        ) {
            $html .= '<p>اعتبار اختصاصی در مبلغ نقدی بالا منظور نشده است؛ تعیین تکلیف آن جداگانه و طبق نوع اعتبار انجام می‌شود و به وجه نقد تبدیل نمی‌شود.</p>';
        }

        $html .= '<p>'
            . (
                $frozen
                    ? 'این محاسبه در زمان ثبت تیکت ذخیره شده است؛ تأخیر رسیدگی یا تغییر بعدی سیاست تقویم آن را بازنویسی نمی‌کند. ثبت تیکت به‌تنهایی سفارش را لغو یا مبلغی واریز نمی‌کند.'
                    : 'این مبلغ پیش‌نمایش است؛ سیاست و زمان مبنا هنگام ثبت نهایی تیکت در سرور تثبیت می‌شوند.'
            )
            . '</p></div>';

        return $html;
    }

    public static function settings(
        int $calendar_id
    ): array {
        $extra = GFCB_DB::get_extra_settings(
            $calendar_id
        );

        return self::normalize_settings(
            is_array( $extra )
                ? $extra
                : []
        );
    }

    /**
     * محاسبه مبلغ Refund سفارش.
     */
    public static function calculate(
        object $reservation,
        ?int $timestamp = null
    ): array {
        $calendar_id = absint(
            $reservation->calendar_id ?? 0
        );

        $calendar = GFCB_DB::get_calendar(
            $calendar_id
        );

        return self::evaluate(
            $reservation,
            self::settings(
                $calendar_id
            ),
            $timestamp,
            $calendar
                ? (string) $calendar->type
                : ''
        );
    }

    /**
     * ارزیابی بدون خواندن جدول رزرو یا تقویم.
     *
     * $timestamp باید Unix timestamp واقعی باشد،
     * نه مقدار current_time('timestamp').
     */
    public static function evaluate(
        object $reservation,
        array $settings,
        ?int $timestamp = null,
        string $calendar_type = ''
    ): array {
        $settings = self::normalize_settings(
            $settings
        );

        if ( ! empty( $settings['_refund_invalid'] ) ) {
            return [
                'valid' => false,
                'enabled' => true,
                'percent' => 0.0,
                'amount' => 0.0,
                'days_before' => null,
                'policy_stage' => 'policy_invalid',
                'settings' => $settings,
                'start_at' => null,
                'start_timestamp' => null,
            ];
        }

        $order_amount = round(
            max(
                0,
                (float) (
                    $reservation->amount ?? 0
                )
            ),
            2
        );

        if (
            empty(
                $settings['refund_policy_enabled']
            )
        ) {
            return [
                'valid'           => true,
                'enabled'         => false,
                'percent'         => 100.0,
                'amount'          => $order_amount,
                'days_before'     => null,
                'policy_stage'    => 'disabled_full_refund',
                'settings'        => $settings,
                'start_at'        => null,
                'start_timestamp' => null,
            ];
        }

        $start = self::start_datetime(
            $reservation,
            $calendar_type
        );

        if ( ! $start ) {
            return [
                'valid'           => false,
                'enabled'         => true,
                'percent'         => 0.0,
                'amount'          => 0.0,
                'days_before'     => null,
                'policy_stage'    => 'date_unknown',
                'settings'        => $settings,
                'start_at'        => null,
                'start_timestamp' => null,
            ];
        }

        $timestamp = $timestamp ?? time();

        $seconds_before = $start->getTimestamp()
            - $timestamp;

        $days_before = (int) floor(
            $seconds_before / DAY_IN_SECONDS
        );

        if (
            (int) $settings['refund_policy_version'] === 2
        ) {
            $percent = 0.0;

            $stage = $seconds_before <= 0
                ? 'after_start'
                : 'after_cutoff';

            if ( $seconds_before > 0 ) {
                foreach (
                    $settings['refund_rules']
                    as $rule
                ) {
                    if (
                        $seconds_before
                        >= $rule['days'] * DAY_IN_SECONDS
                    ) {
                        $percent = (float) $rule['percent'];
                        $stage = 'tier';

                        break;
                    }
                }
            }
        } elseif ( $seconds_before <= 0 ) {
            $percent = $settings[
                'refund_after_start_percent'
            ];

            $stage = 'after_start';

        } elseif (
            $days_before
            >= $settings['refund_cutoff_days']
        ) {
            $percent = $settings[
                'refund_before_percent'
            ];

            $stage = 'before_cutoff';

        } else {
            $percent = $settings[
                'refund_after_percent'
            ];

            $stage = 'after_cutoff';
        }

        $refundable_days = [];

        if (
            (int) $settings['refund_policy_version'] === 2
        ) {
            foreach ( $settings['refund_rules'] as $rule ) {
                if ( (float) $rule['percent'] > 0 ) {
                    $refundable_days[] = (int) $rule['days'];
                }
            }
        }

        $deadline = $refundable_days === []
            ? null
            : $start->getTimestamp()
                - min( $refundable_days ) * DAY_IN_SECONDS;

        return [
            'valid' => true,
            'enabled' => true,
            'percent' => $percent,
            'amount' => round(
                $order_amount * $percent / 100,
                2
            ),
            'days_before' => $days_before,
            'policy_stage' => $stage,
            'settings' => $settings,
            'start_at' => $start->format(
                'Y-m-d H:i:s'
            ),
            'start_timestamp' => $start->getTimestamp(),
            'refund_deadline_timestamp' => $deadline,
        ];
    }

    public static function start_datetime(
        object $reservation,
        string $calendar_type = ''
    ): ?DateTimeImmutable {
        $items = is_array(
            $reservation->items ?? null
        )
            ? $reservation->items
            : [];

        $keys = array_values(
            array_intersect(
                [
                    'slots',
                    'dates',
                    'anchors',
                ],
                array_keys(
                    $items
                )
            )
        );

        $calendar_type = sanitize_key(
            $calendar_type
        );

        if ( count( $keys ) > 1 ) {
            return null;
        }

        if ( $calendar_type === '' ) {
            if ( count( $keys ) !== 1 ) {
                return null;
            }

            $key = $keys[0];

        } else {
            $types = [
                'hourly'  => 'slots',
                'daily'   => 'dates',
                'weekly'  => 'anchors',
                'monthly' => 'anchors',
            ];

            if (
                ! isset(
                    $types[ $calendar_type ]
                )
            ) {
                return null;
            }

            $key = $types[
                $calendar_type
            ];

            if (
                $keys !== []
                && $keys[0] !== $key
            ) {
                return null;
            }
        }

        $candidates = [];

        if (
            array_key_exists(
                $key,
                $items
            )
        ) {
            if (
                ! is_array(
                    $items[ $key ]
                )
                || $items[ $key ] === []
            ) {
                return null;
            }

            foreach (
                $items[ $key ]
                as $item
            ) {
                if ( $key === 'slots' ) {
                    if (
                        ! is_array(
                            $item
                        )
                        || ! is_string(
                            $item['gdate'] ?? null
                        )
                        || ! is_string(
                            $item['slot'] ?? null
                        )
                    ) {
                        return null;
                    }

                    $clock = trim(
                        $item['slot']
                    );

                    if (
                        ! preg_match(
                            '/^\d{2}:\d{2}(?::\d{2})?$/',
                            $clock
                        )
                    ) {
                        return null;
                    }

                    if (
                        strlen(
                            $clock
                        ) === 5
                    ) {
                        $clock .= ':00';
                    }

                    $candidates[] = trim(
                        $item['gdate']
                    ) . ' ' . $clock;

                } else {
                    if (
                        ! is_string(
                            $item
                        )
                    ) {
                        return null;
                    }

                    $candidates[] = trim(
                        $item
                    ) . ' 00:00:00';
                }
            }
        } else {
            if (
                $key === 'slots'
                || ! is_string(
                    $reservation->first_reservation_date
                    ?? null
                )
            ) {
                return null;
            }

            $candidates[] = trim(
                $reservation->first_reservation_date
            ) . ' 00:00:00';
        }

        $first = null;

        foreach (
            $candidates
            as $value
        ) {
            $date = self::parse_start(
                $value
            );

            if ( ! $date ) {
                return null;
            }

            if (
                $first === null
                || $date < $first
            ) {
                $first = $date;
            }
        }

        return $first;
    }

    private static function parse_start(
        string $value
    ): ?DateTimeImmutable {
        if (
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                $value
            )
        ) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $value,
            wp_timezone()
        );

        $errors = DateTimeImmutable::getLastErrors();

        if (
            ! $date
            || (
                is_array(
                    $errors
                )
                && (
                    $errors['warning_count'] > 0
                    || $errors['error_count'] > 0
                )
            )
            || $date->format(
                'Y-m-d H:i:s'
            ) !== $value
        ) {
            return null;
        }

        return $date;
    }

    private static function normalize_settings(
        array $settings
    ): array {
        $settings = wp_parse_args(
            $settings,
            self::defaults()
        );

        $normalized = [
            'refund_policy_enabled' => ! empty(
                $settings['refund_policy_enabled']
            )
                ? 1
                : 0,
            'refund_cutoff_days' => max(
                0,
                min(
                    365,
                    absint(
                        $settings['refund_cutoff_days']
                    )
                )
            ),
            'refund_before_percent' => self::percent(
                $settings['refund_before_percent']
            ),
            'refund_after_percent' => self::percent(
                $settings['refund_after_percent']
            ),
            'refund_after_start_percent' => self::percent(
                $settings['refund_after_start_percent']
            ),
        ];

        $version = $settings['refund_policy_version'] ?? 1;

        $version = (
            is_int( $version )
            || is_string( $version )
        )
            ? (string) $version
            : '';

        if ( $version === '1' ) {
            $normalized['refund_policy_version'] = 1;

            return $normalized;
        }

        if ( $version === '2' ) {
            $rules = self::validate_rules(
                $settings['refund_rules'] ?? null
            );

            if ( ! is_wp_error( $rules ) ) {
                $normalized['refund_policy_enabled'] = 1;
                $normalized['refund_policy_version'] = 2;
                $normalized['refund_rules'] = $rules;

                return $normalized;
            }
        }

        $normalized['refund_policy_version'] = 0;
        $normalized['_refund_invalid'] = true;

        return $normalized;
    }

    private static function percent(
        $value
    ): float {
        return round(
            max(
                0,
                min(
                    100,
                    (float) $value
                )
            ),
            2
        );
    }
}