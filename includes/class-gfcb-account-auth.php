<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Controller احراز هویت پنل حساب کاربری.
 */
class GFCB_Account_Auth {

    private const NONCE_ACTION = 'gfcb_account_auth';

    private const PASSWORD_WINDOW_SECONDS = 900;
    private const PASSWORD_MAX_ATTEMPTS    = 10;

    public static function init(): void {
        add_action(
            'wp_ajax_nopriv_gfcb_account_send_login_code',
            [ __CLASS__, 'ajax_send_login_code' ]
        );

        add_action(
            'wp_ajax_nopriv_gfcb_account_verify_login_code',
            [ __CLASS__, 'ajax_verify_login_code' ]
        );

        add_action(
            'wp_ajax_nopriv_gfcb_account_password_login',
            [ __CLASS__, 'ajax_password_login' ]
        );

        add_action(
            'wp_ajax_nopriv_gfcb_account_identify',
            [ __CLASS__, 'ajax_identify' ]
        );

        add_action(
            'wp_ajax_gfcb_account_identify',
            [ __CLASS__, 'ajax_identify' ]
        );
    }

    /**
     * Nonce مورد استفاده رابط حساب.
     */
    public static function ajax_identify(): void {
        self::verify_ajax_request();

        if ( is_user_logged_in() ) {
            wp_send_json_success(
                [
                    'redirect' => self::account_url(),
                ]
            );
        }

        $ip = (string) (
            $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        );

        $key = 'gfcb_identify_'
            . hash( 'sha256', $ip );

        $attempts = (int) get_transient( $key );

        if ( $attempts >= 20 ) {
            wp_send_json_error(
                [
                    'message' => 'تعداد بررسی شماره زیاد است. کمی بعد دوباره تلاش کنید.',
                ],
                429
            );
        }

        set_transient(
            $key,
            $attempts + 1,
            600
        );

        $raw = $_POST['mobile'] ?? '';

        $mobile = is_string( $raw )
            ? GFCB_User_Identity::normalize_mobile(
                wp_unslash( $raw )
            )
            : '';

        if ( $mobile === '' ) {
            wp_send_json_error(
                [
                    'message' => 'شماره همراه معتبر نیست.',
                ],
                422
            );
        }

        global $wpdb;

        $identity = GFCB_User_Identity::find(
            GFCB_User_Identity::TYPE_MOBILE,
            $mobile,
            false
        );

        if ( $wpdb->last_error !== '' ) {
            wp_send_json_error(
                [
                    'message' => 'بررسی حساب انجام نشد. دوباره تلاش کنید.',
                ],
                500
            );
        }

        if ( $identity ) {
            wp_send_json_success(
                [
                    'route' => 'login',
                    'mobile' => $mobile,
                ]
            );
        }

        if (
            ! GFCB_Account_Settings::registration_enabled()
        ) {
            wp_send_json_error(
                [
                    'message' => 'ایجاد حساب جدید در حال حاضر غیرفعال است.',
                ],
                403
            );
        }

        wp_send_json_success(
            [
                'route' => 'register',
                'mobile' => $mobile,
            ]
        );
    }

    public static function nonce(): string {
        return wp_create_nonce(
            self::NONCE_ACTION
        );
    }

    /**
     * ارسال کد ورود.
     *
     * پاسخ عمومی برای حساب موجود و ناموجود یکسان نگه داشته می‌شود.
     */
    public static function ajax_send_login_code(): void {
        self::verify_ajax_request();

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::otp_login_enabled()
        ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'ورود پیامکی غیرفعال است.',
                        'gfcb'
                    ),
                ],
                403
            );
        }

        if ( is_user_logged_in() ) {
            wp_send_json_success(
                [
                    'message'  => __(
                        'شما هم‌اکنون وارد حساب کاربری هستید.',
                        'gfcb'
                    ),
                    'redirect' => self::account_url(),
                ]
            );
        }

        $mobile = GFCB_User_Identity::normalize_mobile(
            (string) wp_unslash(
                $_POST['mobile'] ?? ''
            )
        );

        if ( $mobile === '' ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'شماره همراه معتبر نیست.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        $identity = GFCB_User_Identity::find(
            GFCB_User_Identity::TYPE_MOBILE,
            $mobile,
            false
        );

        $user_id = $identity && get_userdata( (int) $identity->user_id )
            ? (int) $identity->user_id
            : 0;

        /*
         * پاسخ حساب ناموجود عمداً موفق است تا Endpoint برای تشخیص
         * وجود یا عدم وجود حساب قابل استفاده نباشد.
         */
        if ( $user_id <= 0 ) {
            self::fake_response_delay();

            wp_send_json_success(
                self::generic_send_response(
                    $mobile
                )
            );
        }

        $challenge_args = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::challenge_args()
            : [];

        $challenge_args['user_id'] = $user_id;

        $challenge = GFCB_Auth_Challenge::create(
            GFCB_Auth_Challenge::PURPOSE_LOGIN,
            GFCB_User_Identity::TYPE_MOBILE,
            $mobile,
            $challenge_args
        );

        if ( is_wp_error( $challenge ) ) {
            $retry_after = 0;
            $error_data  = $challenge->get_error_data();

            if (
                is_array( $error_data )
                && isset( $error_data['retry_after'] )
            ) {
                $retry_after = absint(
                    $error_data['retry_after']
                );
            }

            /*
             * خطای فاصله ارسال مجدد برای کاربر واقعی قابل نمایش است،
             * ولی هیچ اطلاعاتی درباره وجود حساب افشا نمی‌کند.
             */
            if (
                $challenge->get_error_code()
                === 'gfcb_challenge_resend_too_soon'
            ) {
                wp_send_json_error(
                    [
                        'message' => $challenge->get_error_message(),
                        'retry_after' => $retry_after,
                    ],
                    429
                );
            }

            self::fake_response_delay();

            wp_send_json_success(
                self::generic_send_response(
                    $mobile
                )
            );
        }

        $send_result = self::send_otp_sms(
            (string) $challenge['destination'],
            (string) $challenge['code']
        );

        if (
            is_wp_error( $send_result )
            || empty( $send_result['ok'] )
        ) {
            GFCB_Auth_Challenge::invalidate(
                (string) $challenge['token']
            );

            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::warning(
                    'auth',
                    'ارسال پیامک ورود حساب ناموفق بود.',
                    [
                        'purpose' => GFCB_Auth_Challenge::PURPOSE_LOGIN,
                        'gateway_error' => is_wp_error( $send_result )
                            ? $send_result->get_error_code()
                            : sanitize_key(
                                (string) (
                                    $send_result['error_code']
                                    ?? 'sms_send_failed'
                                )
                            ),
                    ]
                );
            }

            /*
             * پاسخ همچنان عمومی است تا تفاوت حساب موجود و ناموجود
             * از روی خطای سرویس پیامک مشخص نشود.
             */
            self::fake_response_delay();

            wp_send_json_success(
                self::generic_send_response(
                    $mobile
                )
            );
        }

        wp_send_json_success(
            [
                'message' => __(
                    'اگر حساب فعالی با این شماره وجود داشته باشد، کد ورود ارسال می‌شود.',
                    'gfcb'
                ),
                'token' => (string) $challenge['token'],
                'masked' => (string) $challenge['masked'],
                'expires_in' => absint(
                    $challenge['expires_in']
                ),
                'resend_after' => absint(
                    $challenge['resend_after']
                ),
            ]
        );
    }

    /**
     * بررسی کد ورود و ایجاد نشست وردپرس.
     */
    public static function ajax_verify_login_code(): void {
        self::verify_ajax_request();

        if ( is_user_logged_in() ) {
            wp_send_json_success(
                [
                    'message'  => __(
                        'ورود انجام شده است.',
                        'gfcb'
                    ),
                    'redirect' => self::account_url(),
                ]
            );
        }

        $token = sanitize_text_field(
            wp_unslash(
                $_POST['token'] ?? ''
            )
        );

        $code = GFCB_User_Identity::normalize_digits(
            sanitize_text_field(
                wp_unslash(
                    $_POST['code'] ?? ''
                )
            )
        );

        if (
            $token === ''
            || ! preg_match( '/^\d{6}$/', $code )
        ) {
            self::send_generic_login_error();
        }

        $verified = GFCB_Auth_Challenge::verify(
            $token,
            $code,
            GFCB_Auth_Challenge::PURPOSE_LOGIN
        );

        if ( is_wp_error( $verified ) ) {
            self::send_generic_login_error(
                $verified
            );
        }

        $user_id = absint(
            $verified->user_id ?? 0
        );

        if ( $user_id <= 0 ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            self::send_generic_login_error();
        }

        $user = get_userdata(
            $user_id
        );

        if ( ! $user ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            self::send_generic_login_error();
        }

        /*
         * مالکیت هویت دوباره بررسی می‌شود تا تغییرات بین زمان ارسال
         * و Verify باعث ورود به حساب اشتباه نشوند.
         */
        $mobile_identity = GFCB_User_Identity::get_for_user(
            $user_id,
            GFCB_User_Identity::TYPE_MOBILE
        );

        if (
            ! $mobile_identity
            || ! hash_equals(
                (string) $mobile_identity->identity_hash,
                (string) $verified->destination_hash
            )
        ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            self::send_generic_login_error();
        }

        $claimed = GFCB_User_Identity::claim_verified(
            $user_id,
            GFCB_User_Identity::TYPE_MOBILE,
            (string) $mobile_identity->identity_value
        );

        if ( is_wp_error( $claimed ) ) {
            self::send_generic_login_error( $claimed );
        }

        $consumed = GFCB_Auth_Challenge::consume(
            $token,
            GFCB_Auth_Challenge::PURPOSE_LOGIN,
            '',
            $user_id
        );

        if ( is_wp_error( $consumed ) ) {
            self::send_generic_login_error(
                $consumed
            );
        }

        wp_clear_auth_cookie();
        wp_set_current_user(
            $user_id
        );

        wp_set_auth_cookie(
            $user_id,
            true,
            is_ssl()
        );

        /**
         * هماهنگی با Hook استاندارد ورود وردپرس.
         */
        do_action(
            'wp_login',
            $user->user_login,
            $user
        );

        wp_send_json_success(
            [
                'message' => __(
                    'ورود با موفقیت انجام شد.',
                    'gfcb'
                ),
                'redirect' => self::account_url(),
            ]
        );
    }

    /**
     * ورود با رمز عبور استاندارد وردپرس.
     */
    public static function ajax_password_login(): void {
        self::verify_ajax_request();

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::password_login_enabled()
        ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'ورود با رمز عبور غیرفعال است.',
                        'gfcb'
                    ),
                ],
                403
            );
        }

        if ( is_user_logged_in() ) {
            wp_send_json_success(
                [
                    'message'  => __(
                        'شما هم‌اکنون وارد حساب هستید.',
                        'gfcb'
                    ),
                    'redirect' => self::account_url(),
                ]
            );
        }

        $identifier = trim(
            sanitize_text_field(
                wp_unslash(
                    $_POST['identifier'] ?? ''
                )
            )
        );

        $password = (string) wp_unslash(
            $_POST['password'] ?? ''
        );

        $remember = ! empty(
            $_POST['remember']
        );

        if (
            $identifier === ''
            || $password === ''
        ) {
            self::send_password_error();
        }

        $rate_limit = self::password_rate_limit(
            $identifier
        );

        if ( is_wp_error( $rate_limit ) ) {
            wp_send_json_error(
                [
                    'message' => $rate_limit->get_error_message(),
                ],
                429
            );
        }

        $user = self::resolve_password_user(
            $identifier
        );

        if ( ! $user ) {
            self::increment_password_attempt(
                $identifier
            );

            self::fake_response_delay();
            self::send_password_error();
        }

        $signed_in = wp_signon(
            [
                'user_login'    => $user->user_login,
                'user_password' => $password,
                'remember'      => $remember,
            ],
            is_ssl()
        );

        if ( is_wp_error( $signed_in ) ) {
            self::increment_password_attempt(
                $identifier
            );

            self::send_password_error();
        }

        self::clear_password_attempt(
            $identifier
        );

        wp_send_json_success(
            [
                'message' => __(
                    'ورود با موفقیت انجام شد.',
                    'gfcb'
                ),
                'redirect' => self::account_url(),
            ]
        );
    }

    /**
     * ارسال OTP از طریق Gateway فعلی افزونه.
     *
     * این Wrapper برای استفاده کنترل‌شده فرآیندهای ثبت‌نام،
     * بازیابی رمز و تغییر شماره همراه در دسترس است.
     *
     * @return array|WP_Error
     */
    public static function send_otp_sms(
        string $mobile,
        string $code
    ) {
        return GFCB_SMS::send_otp(
            $mobile,
            $code
        );
    }


    /**
     * پیدا کردن حساب برای ورود با رمز.
     *
     * شماره همراه فقط از جدول هویت تأییدشده خوانده می‌شود.
     */
    private static function resolve_password_user(
        string $identifier
    ): ?WP_User {
        $mobile = GFCB_User_Identity::normalize_mobile(
            $identifier
        );

        if ( $mobile !== '' ) {
            $identity = GFCB_User_Identity::find(
                GFCB_User_Identity::TYPE_MOBILE,
                $mobile,
                false
            );

            $user_id = $identity
                ? (int) $identity->user_id
                : 0;

            if ( $user_id <= 0 ) {
                return null;
            }

            $user = get_userdata(
                $user_id
            );

            return $user instanceof WP_User
                ? $user
                : null;
        }

        $email = GFCB_User_Identity::normalize_email(
            $identifier
        );

        if ( $email !== '' ) {
            $user = get_user_by(
                'email',
                $email
            );

            return $user instanceof WP_User
                ? $user
                : null;
        }

        /*
         * برای سازگاری با نام کاربری استاندارد وردپرس.
         */
        $login = sanitize_user(
            $identifier,
            true
        );

        if ( $login === '' ) {
            return null;
        }

        $user = get_user_by(
            'login',
            $login
        );

        return $user instanceof WP_User
            ? $user
            : null;
    }

    /**
     * Rate limit ورود با رمز.
     *
     * Hash شناسه و IP در کلید Transient استفاده می‌شوند و مقدار خام
     * شناسه در Option ذخیره نمی‌شود.
     *
     * @return true|WP_Error
     */
    private static function password_rate_limit(
        string $identifier
    ) {
        $key      = self::password_attempt_key( $identifier );
        $attempts = (int) get_transient( $key );

        if (
            $attempts
            >= self::PASSWORD_MAX_ATTEMPTS
        ) {
            return new WP_Error(
                'gfcb_account_password_rate_limit',
                __(
                    'تعداد تلاش‌های ورود زیاد است. کمی بعد دوباره تلاش کنید.',
                    'gfcb'
                )
            );
        }

        return true;
    }

    private static function increment_password_attempt(
        string $identifier
    ): void {
        $key      = self::password_attempt_key( $identifier );
        $attempts = (int) get_transient( $key );

        set_transient(
            $key,
            $attempts + 1,
            self::PASSWORD_WINDOW_SECONDS
        );
    }

    private static function clear_password_attempt(
        string $identifier
    ): void {
        delete_transient(
            self::password_attempt_key(
                $identifier
            )
        );
    }

    private static function password_attempt_key(
        string $identifier
    ): string {
        $ip = isset( $_SERVER['REMOTE_ADDR'] )
            ? sanitize_text_field(
                wp_unslash(
                    $_SERVER['REMOTE_ADDR']
                )
            )
            : '';

        $normalized_identifier = GFCB_User_Identity::normalize_mobile(
            $identifier
        );

        if ( $normalized_identifier === '' ) {
            $normalized_identifier = strtolower( trim( $identifier ) );
        }

        return 'gfcb_account_login_'
            . hash_hmac(
                'sha256',
                $normalized_identifier . '|' . $ip,
                wp_salt( 'auth' )
            );
    }

    /**
     * پاسخ عمومی ارسال کد برای حساب ناموجود یا خطای داخلی ارسال.
     */
    private static function generic_send_response(
        string $mobile
    ): array {
        try {
            $token = rtrim(
                strtr(
                    base64_encode(
                        random_bytes( 32 )
                    ),
                    '+/',
                    '-_'
                ),
                '='
            );
        } catch ( Throwable $exception ) {
            $token = wp_generate_password(
                43,
                false,
                false
            );
        }

        return [
            'message' => __(
                'اگر حساب فعالی با این شماره وجود داشته باشد، کد ورود ارسال می‌شود.',
                'gfcb'
            ),
            'token' => $token,
            'masked' => self::mask_mobile(
                $mobile
            ),
            'expires_in' => 300,
            'resend_after' => 60,
        ];
    }

    private static function mask_mobile(
        string $mobile
    ): string {
        if ( strlen( $mobile ) !== 11 ) {
            return '***';
        }

        return substr( $mobile, 0, 4 )
            . '***'
            . substr( $mobile, -4 );
    }

    /**
     * تأخیر کوچک و تصادفی برای کاهش تفاوت زمانی پاسخ حساب موجود
     * و ناموجود.
     */
    private static function fake_response_delay(): void {
        try {
            usleep(
                random_int(
                    120000,
                    280000
                )
            );
        } catch ( Throwable $exception ) {
            usleep( 180000 );
        }
    }

    public static function verify_ajax_request(): void {
        $nonce = $_POST['nonce'] ?? '';

        if (
            ! is_string( $nonce )
            || ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $nonce ) ),
                self::NONCE_ACTION
            )
        ) {
            nocache_headers();

            wp_send_json_error(
                [
                    'code' => 'invalid_nonce',
                    'nonce' => self::nonce(),
                    'message' => 'درخواست نامعتبر است. صفحه را تازه کنید.',
                ],
                403
            );
        }
    }

    /**
     * خطای عمومی OTP بدون افشای علت دقیق.
     */
    private static function send_generic_login_error(
        ?WP_Error $error = null
    ): void {
        $remaining_attempts = null;

        if ( $error ) {
            $data = $error->get_error_data();

            if (
                is_array( $data )
                && isset( $data['remaining_attempts'] )
            ) {
                $remaining_attempts = absint(
                    $data['remaining_attempts']
                );
            }
        }

        $response = [
            'message' => __(
                'کد واردشده نادرست یا منقضی شده است.',
                'gfcb'
            ),
        ];

        if ( $remaining_attempts !== null ) {
            $response['remaining_attempts'] = $remaining_attempts;
        }

        wp_send_json_error(
            $response,
            422
        );
    }

    /**
     * خطای عمومی ورود با رمز.
     */
    private static function send_password_error(): void {
        wp_send_json_error(
            [
                'message' => __(
                    'اطلاعات ورود صحیح نیست.',
                    'gfcb'
                ),
            ],
            422
        );
    }

    private static function account_url(): string {
        if (
            class_exists( 'GFCB_Account_Shortcode' )
            && method_exists(
                'GFCB_Account_Shortcode',
                'account_url'
            )
        ) {
            $raw_view = $_POST['gfcb_view'] ?? '';

            $view_id = is_scalar( $raw_view )
                ? absint( $raw_view )
                : 0;

            $fallback = $view_id > 0
                ? GFCB_Account_Shortcode::account_url(
                    'reservations',
                    [
                        'gfcb_view' => $view_id,
                    ]
                )
                : GFCB_Account_Shortcode::account_url();

            return GFCB_Account_Shortcode::login_destination(
                $fallback
            );
        }

        return home_url( '/my-account/' );
    }
}