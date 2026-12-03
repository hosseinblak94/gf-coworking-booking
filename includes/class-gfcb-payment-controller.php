<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Payment_Controller {

    public static function init(): void {
        add_action( 'init', [ __CLASS__, 'maybe_handle_callback' ] );
    }

    /** فهرست درگاه‌های پشتیبانی‌شده: id => کلاس. */
    public static function registry(): array {
        return [
            'zarinpal' => 'GFCB_Gateway_Zarinpal',
            'zibal'    => 'GFCB_Gateway_Zibal',
            'sadad'    => 'GFCB_Gateway_Sadad',
            'parsian'  => 'GFCB_Gateway_Parsian',
        ];
    }

    public static function get_gateway( string $id = '' ): ?GFCB_Gateway {
        $opts = get_option( 'gfcb_gateway_settings', [] );
        $id   = $id ?: ( $opts['active_gateway'] ?? 'zarinpal' );

        $map   = self::registry();
        $class = $map[ $id ] ?? $map['zarinpal'];

        return class_exists( $class ) ? new $class() : new GFCB_Gateway_Zarinpal();
    }

public static function callback_url( int $reservation_id, string $gateway_id ): string {
    return add_query_arg( [
        'gfcb_callback' => $gateway_id,
        'rid'           => $reservation_id,
    ], home_url( '/' ) );
}

/**
 * بررسی شناسه درگاه callback بر اساس درگاه‌های ثبت‌شده.
 */
private static function is_registered_gateway( string $gateway_id ): bool {
    return isset( self::registry()[ $gateway_id ] );
}

/**
 * استخراج authority/token بر اساس قرارداد callback هر درگاه.
 */
private static function callback_authority( string $gateway_id, array $query ): string {
    $raw = '';

    switch ( $gateway_id ) {
        case 'zarinpal':
            $raw = $query['Authority'] ?? ( $query['authority'] ?? '' );
            break;

        case 'zibal':
            $raw = $query['trackId'] ?? ( $query['track_id'] ?? '' );
            break;

        case 'sadad':
            $raw = $query['token'] ?? ( $query['Token'] ?? '' );
            break;

        case 'parsian':
            $raw = $query['Token'] ?? ( $query['token'] ?? '' );
            break;
    }

    return sanitize_text_field( wp_unslash( (string) $raw ) );
}

/**
 * دریافت تراکنش دقیق متعلق به رزرو، درگاه و authority ارسالی.
 */
private static function find_transaction(
    int $reservation_id,
    string $gateway_id,
    string $authority
): ?object {
    if ( $reservation_id <= 0 || $authority === '' || ! self::is_registered_gateway( $gateway_id ) ) {
        return null;
    }

    global $wpdb;

    $transaction = $wpdb->get_row(
        $wpdb->prepare(
            'SELECT * FROM ' . GFCB_DB::transactions_table() . '
             WHERE reservation_id = %d
               AND gateway = %s
               AND authority = %s
             LIMIT 1',
            $reservation_id,
            $gateway_id,
            $authority
        )
    );

    return $transaction ?: null;
}

/**
 * ایجاد token موقت برای مشاهده امن صفحه نتیجه.
 *
 * token داخل URL قرار می‌گیرد اما فقط hash آن در transient ذخیره می‌شود.
 */
private static function create_result_token( int $reservation_id ): string {
    if ( $reservation_id <= 0 ) {
        return '';
    }

    try {
        $token = bin2hex( random_bytes( 32 ) );
    } catch ( Throwable $e ) {
        $token = wp_generate_password( 64, false, false );
    }

    $key = 'gfcb_result_' . hash( 'sha256', $token );

    set_transient(
        $key,
        [
            'reservation_id' => $reservation_id,
            'created_at'     => time(),
        ],
        30 * MINUTE_IN_SECONDS
    );

    return $token;
}

/**
 * اعتبارسنجی token صفحه نتیجه.
 */
public static function validate_result_token( int $reservation_id, string $token ): bool {
    if ( $reservation_id <= 0 || $token === '' ) {
        return false;
    }

    if ( ! preg_match( '/^[a-zA-Z0-9]{40,128}$/', $token ) ) {
        return false;
    }

    $key  = 'gfcb_result_' . hash( 'sha256', $token );
    $data = get_transient( $key );

    return is_array( $data )
        && isset( $data['reservation_id'] )
        && (int) $data['reservation_id'] === $reservation_id;
}

/**
 * ثبت خطای دیتابیس بدون افشای جزئیات آن به کاربر.
 */
    private static function log_database_error(
        string $operation,
        int $reservation_id,
        array $context = []
    ): void {
        global $wpdb;

        if ( ! class_exists( 'GFCB_Logger' ) ) {
            return;
        }

        $context['operation']      = $operation;
        $context['database_error'] = (string) $wpdb->last_error;

        GFCB_Logger::error(
            'payment',
            'ثبت اطلاعات پرداخت در دیتابیس ناموفق بود.',
            array_merge(
                [
                    'reservation_id' => $reservation_id,
                ],
                $context
        )
        );
    }
    


    public static function start( int $reservation_id ): array {
        $rsv = GFCB_Reservation::get( $reservation_id );

        if ( ! $rsv ) {
            return [ 'ok' => false, 'error' => 'رزرو یافت نشد.' ];
        }



        if ( (string) $rsv->status !== GFCB_Order_Status::PENDING ) {
            return [
                'ok' => false,
                'error' => 'این رزرو در وضعیت قابل پرداخت نیست.',
            ];
        }

        if ( GFCB_Order::payment_deadline_passed( $rsv ) ) {
            $closed = GFCB_Order::expire(
                $reservation_id,
                'مهلت ۱۵ دقیقه‌ای پرداخت پایان یافت و سفارش لغو شد.'
            );

            if (
                $closed === true
                || (
                    is_wp_error( $closed )
                    && $closed->get_error_code()
                        === 'order_verified_payment_requires_reconciliation'
                )
            ) {
                return [
                    'ok' => true,
                    'redirect_url' => self::result_url(
                        $reservation_id
                    ),
                ];
            }

            return [
                'ok' => false,
                'error' => is_wp_error( $closed )
                    ? $closed->get_error_message()
                    : 'تعیین تکلیف سفارش کامل نشد.',
            ];
        }

        if (
            ! is_user_logged_in()
            || (int) $rsv->user_id !== get_current_user_id()
            || (string) $rsv->currency !== 'IRT'
        ) {
            return [
                'ok' => false,
                'error' => 'شروع پرداخت فقط برای مالک واردشده و سفارش تومانی مجاز است.',
            ];
        }

        $calendar = GFCB_Pricing::booking_calendar(
            (int) $rsv->calendar_id
        );

        if ( is_wp_error( $calendar ) ) {
            return [
                'ok' => false,
                'error' => $calendar->get_error_message(),
            ];
        }

        $selection_key = match ( (string) $calendar->type ) {
            'hourly' => 'slots',
            'weekly', 'monthly' => 'anchors',
            default => 'dates',
        };

        $selection = is_array( $rsv->items )
            ? ( $rsv->items[ $selection_key ] ?? null )
            : null;

        if ( ! is_array( $selection ) ) {
            return [
                'ok' => false,
                'error' => 'ساختار واحدهای سفارش برای شروع پرداخت معتبر نیست.',
            ];
        }

        $selection = GFCB_Pricing::validate_booking_selection(
            $calendar,
            $selection
        );

        if ( is_wp_error( $selection ) ) {
            return [
                'ok' => false,
                'error' => $selection->get_error_message(),
            ];
        }

        $order_amount = (float) $rsv->amount;

        if (
            is_finite( $order_amount )
            && $order_amount >= 0
            && round( $order_amount, 2 ) === 0.0
        ) {
            $completed = GFCB_Credit_Checkout::complete_free_reservation(
                $reservation_id
            );

            if (
                is_wp_error( $completed )
                && ! GFCB_Order::payment_result_is_final(
                    $completed
                )
            ) {
                return [
                    'ok' => false,
                    'error' => $completed->get_error_message(),
                ];
            }

            return [
                'ok' => true,
                'redirect_url' => self::result_url(
                    $reservation_id
                ),
            ];
        }

        $gateway = self::get_gateway();

        $gateway_amount = isset(
            $rsv->gateway_payable_total
        )
            ? (float) $rsv->gateway_payable_total
            : (float) $rsv->amount;

        if ( $gateway_amount <= 0 ) {
            return [
                'ok'    => false,
                'error' => 'مبلغ قابل پرداخت درگاه صفر است.',
            ];
        }

        $result = $gateway->request( $reservation_id, $gateway_amount, [
            'callback_url' => self::callback_url( $reservation_id, $gateway->id() ),
            'description'  => 'رزرو فضای کار #' . $reservation_id,
            'mobile'       => (string) $rsv->customer_mobile,
            'email'        => (string) $rsv->customer_email,
        ] );

        if ( empty( $result['ok'] ) ) {
            return [ 'ok' => false, 'error' => $result['error'] ?? 'خطای ناشناخته در درخواست پرداخت.' ];
        }

$authority = sanitize_text_field( (string) ( $result['authority'] ?? '' ) );

if ( $authority === '' || empty( $result['redirect_url'] ) ) {
    if ( class_exists( 'GFCB_Logger' ) ) {
        GFCB_Logger::error( 'payment', 'پاسخ ناقص از درگاه پرداخت دریافت شد.', [
            'reservation_id' => $reservation_id,
            'gateway'        => $gateway->id(),
        ] );
    }

    return [
        'ok'    => false,
        'error' => 'پاسخ درگاه پرداخت ناقص بود. لطفاً دوباره تلاش کنید.',
    ];
}

global $wpdb;

$inserted = $wpdb->insert(
    GFCB_DB::transactions_table(),
    [
        'reservation_id' => $reservation_id,
        'gateway'        => $gateway->id(),
        'authority'      => $authority,
        'amount'         => $gateway_amount,
        'currency'       => (string) $rsv->currency,
        'status'         => 'pending',
        'created_at'     => current_time( 'mysql' ),
    ],
    [
        '%d',
        '%s',
        '%s',
        '%f',
        '%s',
        '%s',
        '%s',
    ]
);

if ( false === $inserted ) {
    self::log_database_error(
        'insert_transaction',
        $reservation_id,
        [
            'gateway'   => $gateway->id(),
            'authority' => $authority,
        ]
    );

    return [
        'ok'    => false,
        'error' => 'ثبت اطلاعات پرداخت ناموفق بود. هیچ مبلغی از این مسیر تأیید نشده است؛ لطفاً دوباره تلاش کنید.',
    ];
}

if ( class_exists( 'GFCB_Logger' ) ) {
    GFCB_Logger::info( 'payment', 'درخواست پرداخت ایجاد شد.', [
        'reservation_id' => $reservation_id,
        'transaction_id' => (int) $wpdb->insert_id,
        'gateway'        => $gateway->id(),
        'authority'      => $authority,
        'amount'         => $gateway_amount,
    ] );
}

return [
    'ok'           => true,
    'redirect_url' => esc_url_raw( (string) $result['redirect_url'] ),
];
    }

public static function maybe_handle_callback(): void {
    $callback = $_GET['gfcb_callback'] ?? ( $_POST['gfcb_callback'] ?? '' );
    $rid_raw  = $_GET['rid'] ?? ( $_POST['rid'] ?? 0 );

    if ( empty( $callback ) || empty( $rid_raw ) ) {
        return;
    }

    $gateway_id = sanitize_key( wp_unslash( (string) $callback ) );
    $rid        = absint( $rid_raw );

    if ( $rid <= 0 || ! self::is_registered_gateway( $gateway_id ) ) {
        self::redirect_result( 0 );
    }

    // برخی درگاه‌ها مانند سداد و پارسیان callback را با POST ارسال می‌کنند.
    $query = array_merge(
        wp_unslash( (array) $_GET ),
        wp_unslash( (array) $_POST )
    );

    self::handle_callback( $gateway_id, $rid, $query );
}

    public static function handle_callback( string $gateway_id, int $rid, array $query ): void {
        self::finalize( $rid, $gateway_id, $query, true );
    }

public static function finalize(
    int $rid,
    string $gateway_id,
    array $query,
    bool $do_redirect = true
): bool {
    $gateway_id = sanitize_key( $gateway_id );

    if ( $rid <= 0 || ! self::is_registered_gateway( $gateway_id ) ) {
        if ( $do_redirect ) {
            self::redirect_result( 0 );
        }

        return false;
    }

    $authority = self::callback_authority( $gateway_id, $query );

    if ( $authority === '' ) {
        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::warning( 'payment', 'بازگشت از درگاه بدون شناسه‌ی تراکنش بود.', [
                'reservation_id' => $rid,
                'gateway'        => $gateway_id,
            ] );
        }

        if ( $do_redirect ) {
            self::redirect_result( 0 );
        }

        return false;
    }

    $transaction = self::find_transaction(
        $rid,
        $gateway_id,
        $authority
    );

    if ( ! $transaction ) {
        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::warning( 'payment', 'بازگشت نامعتبر یا ناهماهنگ از درگاه رد شد.', [
                'reservation_id' => $rid,
                'gateway'        => $gateway_id,
                'authority'      => $authority,
            ] );
        }

        /*
         * مهم:
         * callback ناشناس نباید هیچ تغییری در رزرو یا تراکنش ایجاد کند.
         */
        if ( $do_redirect ) {
            self::redirect_result( 0 );
        }

        return false;
    }

    $rsv = GFCB_Reservation::get( (int) $transaction->reservation_id );

    if ( ! $rsv || (int) $rsv->id !== $rid ) {
        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::error( 'payment', 'سفارش مرتبط با این تراکنش پیدا نشد.', [
                'reservation_id' => $rid,
                'transaction_id' => (int) $transaction->id,
                'gateway'        => $gateway_id,
                'authority'      => $authority,
            ] );
        }

        if ( $do_redirect ) {
            self::redirect_result( 0 );
        }

        return false;
    }

    /*
     * مبلغ و ارز از transaction معتبر خوانده می‌شود.
     * اختلاف بین رزرو و transaction نشانه وضعیت غیرعادی است.
     */
    $expected_gateway_amount = isset(
        $rsv->gateway_payable_total
    )
        ? (float) $rsv->gateway_payable_total
        : (float) $rsv->amount;

    if (
        abs(
            (float) $transaction->amount
            - $expected_gateway_amount
        ) > 0.01
        || (string) $transaction->currency !== (string) $rsv->currency
    ) {
        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::error( 'payment', 'مبلغ یا واحد پول تراکنش با سفارش همخوانی ندارد.', [
                'reservation_id'    => $rid,
                'transaction_id'    => (int) $transaction->id,
                'gateway'           => $gateway_id,
                'authority'         => $authority,
                'transaction_amount'=> (float) $transaction->amount,
                'reservation_amount'=> (float) $rsv->amount,
                'expected_gateway_amount'=> $expected_gateway_amount,
                'wallet_paid_total'=> (float) (
                    $rsv->wallet_paid_total ?? 0
                ),
                'transaction_currency' => (string) $transaction->currency,
                'reservation_currency' => (string) $rsv->currency,
            ] );
        }

        if ( $do_redirect ) {
            self::redirect_result( 0 );
        }

        return false;
    }

    /*
     * رسید verified فقط از مسیر GFCB_Order به سفارش اعمال می‌شود.
     * اگر نهایی‌سازی قبلی کامل نشده باشد، همان رسید دوباره اعمال می‌شود.
     */
    if ( $transaction->status === 'verified' ) {
        $status = (string) $rsv->status;

        if ( GFCB_Order_Status::holds_inventory( $status ) ) {
            if ( $do_redirect ) {
                self::redirect_result( $rid );
            }

            return true;
        }

        if (
            GFCB_Order_Status::is_payable( $status )
            || (
                in_array(
                    $status,
                    [
                        GFCB_Order_Status::CANCELLED,
                        GFCB_Order_Status::EXPIRED,
                    ],
                    true
                )
                && empty( $rsv->paid_at )
            )
        ) {
            return self::finalize_verified(
                $rid,
                (int) $transaction->id,
                $gateway_id,
                $do_redirect
            );
        }

        if ( $do_redirect ) {
            self::redirect_result( $rid );
        }

        return false;
    }

    /*
     * وضعیت callback به‌تنهایی اثبات پرداخت نیست.
     * رسید دیررس نیز فقط پس از verify واقعی درگاه پذیرفته می‌شود.
     */
    if (
        ! in_array(
            (string) $transaction->status,
            [ 'pending', 'failed', 'cancelled', 'expired' ],
            true
        )
    ) {
        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::warning(
                'payment',
                'وضعیت تراکنش برای بررسی callback معتبر نیست.',
                [
                    'reservation_id' => $rid,
                    'transaction_id' => (int) $transaction->id,
                    'gateway' => $gateway_id,
                    'authority' => $authority,
                    'status' => (string) $transaction->status,
                ]
            );
        }

        if ( $do_redirect ) {
            self::redirect_result( $rid );
        }

        return false;
    }

    $gateway = self::get_gateway( $gateway_id );
    $result  = $gateway->verify(
        $query,
        (float) $transaction->amount
    );

    global $wpdb;

    if ( empty( $result['ok'] ) ) {
        $reported_status = (string) (
            $result['status'] ?? ''
        );

        $transaction_status = in_array(
            $reported_status,
            [ 'cancelled', 'failed' ],
            true
        )
            ? $reported_status
            : 'pending';

        $updated = $wpdb->update(
            GFCB_DB::transactions_table(),
            [
                'status' => $transaction_status,
                'gateway_status' => sanitize_text_field(
                    $reported_status
                ),
                'error_code' => sanitize_text_field(
                    (string) ( $result['error_code'] ?? '' )
                ),
                'error_message' => mb_substr(
                    sanitize_text_field(
                        (string) ( $result['error'] ?? '' )
                    ),
                    0,
                    255
                ),
            ],
            [
                'id' => (int) $transaction->id,
                'status' => (string) $transaction->status,
            ],
            [
                '%s',
                '%s',
                '%s',
                '%s',
            ],
            [
                '%d',
                '%s',
            ]
        );

        if ( $updated === 0 ) {
            $latest = self::find_transaction(
                $rid,
                $gateway_id,
                $authority
            );

            if (
                $latest
                && (string) $latest->status === 'verified'
            ) {
                return self::finalize_verified(
                    $rid,
                    (int) $latest->id,
                    $gateway_id,
                    $do_redirect
                );
            }

            if ( $do_redirect ) {
                self::redirect_result( $rid );
            }

            return false;
        }

        if ( false === $updated ) {
            self::log_database_error(
                'update_failed_transaction',
                $rid,
                [
                    'transaction_id' => (int) $transaction->id,
                    'gateway'        => $gateway_id,
                    'authority'      => $authority,
                ]
            );

            if ( $do_redirect ) {
                self::redirect_result( 0 );
            }

            return false;
        }

        /*
         * خطای ارتباطی، اثبات شکست پرداخت نیست.
         * سفارش نامشخص با پایان مهلت بسته می‌شود و رسید احتمالی
         * بعدی از مسیر پرداخت دیررس تعیین تکلیف خواهد شد.
         */
        $failure_result = $transaction_status === 'pending'
            ? true
            : GFCB_Order::fail_payment(
                $rid,
                $transaction_status === 'cancelled',
                (string) ( $result['error'] ?? '' )
            );

        if ( is_wp_error( $failure_result ) ) {
            GFCB_Logger::error(
                'payment',
                'ثبت پرداخت ناموفق روی سفارش انجام نشد.',
                [
                    'reservation_id' => $rid,
                    'transaction_id' => (int) $transaction->id,
                    'gateway'        => $gateway_id,
                    'error_code'     => $failure_result->get_error_code(),
                    'error'          => $failure_result->get_error_message(),
                ]
            );
        }

        GFCB_Logger::warning( 'payment', 'تأیید پرداخت در این تلاش کامل نشد؛ وضعیت تراکنش ثبت شد.', [
            'reservation_id' => $rid,
            'transaction_id' => (int) $transaction->id,
            'gateway'        => $gateway_id,
            'authority'      => $authority,
            'status'         => $transaction_status,
            'error'          => $result['error'] ?? '',
            'error_code'     => $result['error_code'] ?? '',
        ] );

        if ( $do_redirect ) {
            self::redirect_result( $rid );
        }

        return false;
    }

    $updated = $wpdb->query(
        $wpdb->prepare(
            "UPDATE " . GFCB_DB::transactions_table() . "
             SET status = %s,
                 gateway_status = %s,
                 ref_id = %s,
                 card_pan = %s,
                 fee = %f,
                 verified_at = %s,
                 error_code = '',
                 error_message = ''
             WHERE id = %d
               AND status IN (%s, %s, %s, %s)",
            'verified',
            sanitize_text_field(
                (string) ( $result['status'] ?? 'verified' )
            ),
            sanitize_text_field(
                (string) ( $result['ref_id'] ?? '' )
            ),
            sanitize_text_field(
                (string) ( $result['card_pan'] ?? '' )
            ),
            (float) ( $result['fee'] ?? 0 ),
            current_time( 'mysql' ),
            (int) $transaction->id,
            'pending',
            'failed',
            'cancelled',
            'expired'
        )
    );

    if ( false === $updated ) {
        self::log_database_error(
            'verify_transaction',
            $rid,
            [
                'transaction_id' => (int) $transaction->id,
                'gateway'        => $gateway_id,
                'authority'      => $authority,
            ]
        );

        if ( $do_redirect ) {
            self::redirect_result( 0 );
        }

        return false;
    }

    return self::finalize_verified(
        $rid,
        (int) $transaction->id,
        $gateway_id,
        $do_redirect
    );
}

/**
 * اعمال رسید verified به سفارش و هدایت کاربر به صفحه نتیجه.
 *
 * کمبود ظرفیت پس از پرداخت، سفارش را لغو و مبلغ را به کیف پول
 * برمی‌گرداند؛ در این حالت صفحه نتیجه همان سفارش نمایش داده می‌شود.
 */
private static function finalize_verified(
    int $rid,
    int $transaction_id,
    string $gateway_id,
    bool $do_redirect
): bool {
    $result = GFCB_Order::pay_verified(
        $rid,
        $transaction_id
    );

    if ( is_wp_error( $result ) ) {
        $handled = GFCB_Order::payment_result_is_final(
            $result
        );

        $context = [
            'reservation_id' => $rid,
            'transaction_id' => $transaction_id,
            'gateway' => $gateway_id,
            'error_code' => $result->get_error_code(),
            'error' => $result->get_error_message(),
        ];

        if ( $handled ) {
            GFCB_Logger::info(
                'payment',
                'رسید پرداخت تعیین تکلیف شد؛ سفارش به تأیید نهایی نرسید.',
                $context
            );
        } else {
            GFCB_Logger::error(
                'payment',
                'نهایی‌سازی رسید تأییدشده کامل نشد.',
                $context
            );
        }

        if ( $do_redirect ) {
            self::redirect_result(
                $handled ? $rid : 0
            );
        }

        return false;
    }

    GFCB_Logger::info(
        'payment',
        'پرداخت تأیید و سفارش نهایی شد.',
        [
            'reservation_id' => $rid,
            'transaction_id' => $transaction_id,
            'gateway'        => $gateway_id,
        ]
    );

    if ( $do_redirect ) {
        self::redirect_result( $rid );
    }

    return true;
}

public static function result_url( int $rid ): string {
    $rid = absint( $rid );

    $opts = get_option( 'gfcb_gateway_settings', [] );
    $page_id = absint( $opts['result_page'] ?? 0 );

    $base = $page_id > 0
        ? get_permalink( $page_id )
        : '';

    /*
     * اولویت با صفحه نتیجه تنظیم‌شده است.
     * اگر تنظیم نشده باشد، نتیجه در صفحه حساب نمایش داده می‌شود.
     */
    if ( ! is_string( $base ) || $base === '' ) {
        $base = GFCB_Account_Shortcode::account_url();
    }

    $base = remove_query_arg(
        [
            'gfcb_callback',
            'gfcb_result',
            'gfcb_result_token',
            'rid',
            'gfcb_view',
            'gfcb_track',
            'gfcb_section',
            'Authority',
            'Status',
            'authority',
            'status',
            'trackId',
            'track_id',
            'success',
            'token',
            'Token',
            'ResCode',
            'rescode',
        ],
        $base
    );

    $args = [
        'gfcb_result' => '1',
    ];

    if ( $rid > 0 ) {
        $args['rid'] = $rid;
        $args['gfcb_result_token'] = self::create_result_token( $rid );


    }

    return add_query_arg( $args, $base );
}

private static function redirect_result( int $rid ): void {
    nocache_headers();

    wp_safe_redirect(
        self::result_url( $rid ),
        303
    );

    exit;
}
}