<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * بازیابی رمز عبور حساب کاربری.
 */
class GFCB_Account_Password_Reset {

    private const NONCE_ACTION = 'gfcb_account_auth';

    public static function init(): void {
        add_action(
            'wp_ajax_nopriv_gfcb_account_send_password_reset',
            [ __CLASS__, 'ajax_send_password_reset' ]
        );

        add_action(
            'wp_ajax_nopriv_gfcb_account_complete_password_reset',
            [ __CLASS__, 'ajax_complete_password_reset' ]
        );
    }

    /**
     * شروع بازیابی رمز با موبایل یا ایمیل.
     */
    public static function ajax_send_password_reset(): void {
        self::verify_ajax_request();

        if ( is_user_logged_in() ) {
            wp_send_json_success(
                [
                    'message' => __(
                        'برای تغییر رمز از بخش اطلاعات حساب استفاده کنید.',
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

        if ( $identifier === '' ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'شماره همراه یا ایمیل را وارد کنید.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        $mobile = GFCB_User_Identity::normalize_mobile(
            $identifier
        );

        if ( $mobile !== '' ) {
            self::send_mobile_reset(
                $mobile
            );
        }

        $email = GFCB_User_Identity::normalize_email(
            $identifier
        );

        if ( $email !== '' ) {
            self::send_email_reset(
                $email
            );
        }

        /*
         * ورودی نامعتبر با پیام عمومی رد می‌شود؛ بدون اینکه مشخص شود
         * حسابی با آن مقدار وجود دارد یا نه.
         */
        wp_send_json_error(
            [
                'message' => __(
                    'شماره همراه یا ایمیل معتبر نیست.',
                    'gfcb'
                ),
            ],
            422
        );
    }

    /**
     * تکمیل بازیابی پیامکی.
     */
    public static function ajax_complete_password_reset(): void {
        self::verify_ajax_request();

        if ( is_user_logged_in() ) {
            wp_send_json_success(
                [
                    'message' => __(
                        'شما هم‌اکنون وارد حساب هستید.',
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

        $password = (string) wp_unslash(
            $_POST['password'] ?? ''
        );

        $password_confirm = (string) wp_unslash(
            $_POST['password_confirm'] ?? ''
        );

        if (
            $token === ''
            || ! preg_match( '/^\d{6}$/', $code )
        ) {
            self::send_reset_error();
        }

        if ( strlen( $password ) < 8 ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        if ( strlen( $password ) > 4096 ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'رمز عبور جدید بیش از حد طولانی است.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        if ( $password !== $password_confirm ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'رمز عبور و تکرار آن یکسان نیستند.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        $verified = GFCB_Auth_Challenge::verify(
            $token,
            $code,
            GFCB_Auth_Challenge::PURPOSE_PASSWORD_RESET
        );

        if ( is_wp_error( $verified ) ) {
            self::send_reset_error();
        }

        $user_id = absint(
            $verified->user_id ?? 0
        );

        if ( $user_id <= 0 ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            self::send_reset_error();
        }

        $user = get_userdata(
            $user_id
        );

        if ( ! $user ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            self::send_reset_error();
        }

        /*
         * مالکیت شماره همراه دوباره بررسی می‌شود.
         */
        $identity = GFCB_User_Identity::get_for_user(
            $user_id,
            GFCB_User_Identity::TYPE_MOBILE
        );

        if (
            ! $identity
            || ! hash_equals(
                (string) $identity->identity_hash,
                (string) $verified->destination_hash
            )
        ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            self::send_reset_error();
        }

        /*
         * ابتدا Challenge مصرف می‌شود تا یک کد نتواند چند بار رمز
         * حساب را تغییر دهد.
         */
        $claimed = GFCB_User_Identity::claim_verified(
            $user_id,
            GFCB_User_Identity::TYPE_MOBILE,
            (string) $identity->identity_value
        );

        if ( is_wp_error( $claimed ) ) {
            self::send_reset_error();
        }

        $consumed = GFCB_Auth_Challenge::consume(
            $token,
            GFCB_Auth_Challenge::PURPOSE_PASSWORD_RESET,
            '',
            $user_id
        );

        if ( is_wp_error( $consumed ) ) {
            self::send_reset_error();
        }

        /*
         * رمز فقط با API استاندارد وردپرس تغییر می‌کند.
         */
        wp_set_password(
            $password,
            $user_id
        );

        /*
         * تمام نشست‌های قبلی حساب باطل می‌شوند.
         */
        if ( class_exists( 'WP_Session_Tokens' ) ) {
            WP_Session_Tokens::get_instance(
                $user_id
            )->destroy_all();
        }

        if (
            class_exists( 'GFCB_Auth_Challenge' )
            && method_exists(
                'GFCB_Auth_Challenge',
                'invalidate_user_challenges'
            )
        ) {
            GFCB_Auth_Challenge::invalidate_user_challenges(
                $user_id
            );
        }

        clean_user_cache(
            $user_id
        );

        $user = get_userdata(
            $user_id
        );

        if ( ! $user ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'رمز تغییر کرد؛ برای ورود دوباره صفحه را تازه کنید.',
                        'gfcb'
                    ),
                ],
                500
            );
        }

        /*
         * یک نشست جدید و معتبر برای همین درخواست ایجاد می‌شود.
         */
        wp_clear_auth_cookie();
        wp_set_current_user(
            $user_id
        );

        wp_set_auth_cookie(
            $user_id,
            true,
            is_ssl()
        );

        do_action(
            'wp_login',
            $user->user_login,
            $user
        );

        do_action(
            'gfcb_account_password_reset',
            $user_id,
            'mobile'
        );

        wp_send_json_success(
            [
                'message' => __(
                    'رمز عبور با موفقیت تغییر کرد.',
                    'gfcb'
                ),
                'redirect' => self::account_url(),
            ]
        );
    }

    /**
     * بازیابی پیامکی.
     */
    private static function send_mobile_reset(
        string $mobile
    ): void {
        $identity = GFCB_User_Identity::find(
            GFCB_User_Identity::TYPE_MOBILE,
            $mobile,
            false
        );

        $user_id = $identity && get_userdata( (int) $identity->user_id )
            ? (int) $identity->user_id
            : 0;

        /*
         * برای شماره ناموجود پاسخ ظاهراً موفق و Token غیرواقعی
         * برگردانده می‌شود.
         */
        if ( $user_id <= 0 ) {
            self::fake_response_delay();

            wp_send_json_success(
                self::generic_mobile_response(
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
            GFCB_Auth_Challenge::PURPOSE_PASSWORD_RESET,
            GFCB_User_Identity::TYPE_MOBILE,
            $mobile,
            $challenge_args
        );

        if ( is_wp_error( $challenge ) ) {
            $error_data = $challenge->get_error_data();

            if (
                $challenge->get_error_code()
                === 'gfcb_challenge_resend_too_soon'
            ) {
                wp_send_json_error(
                    [
                        'message' => $challenge->get_error_message(),
                        'retry_after' => (
                            is_array( $error_data )
                            && isset( $error_data['retry_after'] )
                        )
                            ? absint(
                                $error_data['retry_after']
                            )
                            : 0,
                    ],
                    429
                );
            }

            self::fake_response_delay();

            wp_send_json_success(
                self::generic_mobile_response(
                    $mobile
                )
            );
        }

        $sent = GFCB_Account_Auth::send_otp_sms(
            (string) $challenge['destination'],
            (string) $challenge['code']
        );

        if (
            is_wp_error( $sent )
            || empty( $sent['ok'] )
        ) {
            GFCB_Auth_Challenge::invalidate(
                (string) $challenge['token']
            );

            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::warning(
                    'auth',
                    'ارسال کد بازیابی رمز ناموفق بود.',
                    [
                        'purpose' => GFCB_Auth_Challenge::PURPOSE_PASSWORD_RESET,
                        'error_code' => is_wp_error( $sent )
                            ? $sent->get_error_code()
                            : 'gateway_send_failed',
                    ]
                );
            }

            self::fake_response_delay();

            wp_send_json_success(
                self::generic_mobile_response(
                    $mobile
                )
            );
        }

        wp_send_json_success(
            [
                'message' => __(
                    'اگر حساب فعالی با این شماره وجود داشته باشد، کد بازیابی ارسال می‌شود.',
                    'gfcb'
                ),
                'mode' => 'sms',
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
     * بازیابی ایمیلی با سازوکار استاندارد WordPress.
     */
    private static function send_email_reset(
        string $email
    ): void {
        $user = get_user_by(
            'email',
            $email
        );

        if ( $user instanceof WP_User ) {
            $result = retrieve_password(
                $user->user_login
            );

            if (
                is_wp_error( $result )
                && class_exists( 'GFCB_Logger' )
            ) {
                GFCB_Logger::warning(
                    'auth',
                    'ارسال ایمیل بازیابی رمز ناموفق بود.',
                    [
                        'purpose' => GFCB_Auth_Challenge::PURPOSE_PASSWORD_RESET,
                        'error_code' => $result->get_error_code(),
                    ]
                );
            }
        } else {
            self::fake_response_delay();
        }

        /*
         * نتیجه ارسال ایمیل و وجود حساب افشا نمی‌شود.
         */
        wp_send_json_success(
            [
                'message' => __(
                    'اگر حساب فعالی با این ایمیل وجود داشته باشد، راهنمای بازیابی ارسال می‌شود.',
                    'gfcb'
                ),
                'mode' => 'email',
            ]
        );
    }

    /**
     * پاسخ غیرواقعی برای شماره ناموجود.
     */
    private static function generic_mobile_response(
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
                'اگر حساب فعالی با این شماره وجود داشته باشد، کد بازیابی ارسال می‌شود.',
                'gfcb'
            ),
            'mode' => 'sms',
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

    private static function verify_ajax_request(): void {
        GFCB_Account_Auth::verify_ajax_request();
    }

    private static function send_reset_error(): void {
        wp_send_json_error(
            [
                'message' => __(
                    'کد بازیابی نادرست یا منقضی شده است.',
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
            return GFCB_Account_Shortcode::login_destination(
                GFCB_Account_Shortcode::account_url()
            );
        }

        return home_url( '/my-account/' );
    }
}