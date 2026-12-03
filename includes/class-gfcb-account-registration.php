<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ثبت‌نام حساب کاربری با تأیید شماره همراه.
 */
class GFCB_Account_Registration {

    private const NONCE_ACTION = 'gfcb_account_auth';

    public static function init(): void {
        add_action(
            'wp_ajax_nopriv_gfcb_account_send_registration_code',
            [ __CLASS__, 'ajax_send_registration_code' ]
        );

        add_action(
            'wp_ajax_nopriv_gfcb_account_complete_registration',
            [ __CLASS__, 'ajax_complete_registration' ]
        );
    }

    public static function create_managed_user( array $registration ) {
        if (
            ! current_user_can( 'manage_options' )
            || ! current_user_can( 'create_users' )
        ) {
            return new WP_Error(
                'gfcb_managed_user_access',
                'اجازه ایجاد مشتری را ندارید.'
            );
        }

        foreach (
            [ 'first_name', 'last_name', 'mobile', 'email', 'password' ]
            as $key
        ) {
            if ( ! is_string( $registration[ $key ] ?? null ) ) {
                return new WP_Error(
                    'gfcb_managed_user_structure',
                    'اطلاعات ایجاد مشتری معتبر نیست.'
                );
            }
        }

        $registration['password_confirm'] = $registration['password'];

        $validated = self::validate_registration_data(
            wp_slash( $registration )
        );

        if ( is_wp_error( $validated ) ) {
            return $validated;
        }

        $available = self::validate_availability( $validated );

        if ( is_wp_error( $available ) ) {
            return $available;
        }

        return self::create_user( $validated );
    }

    /**
     * ارسال کد تأیید ثبت‌نام.
     */
    public static function ajax_send_registration_code(): void {
        self::verify_ajax_request();

        if ( is_user_logged_in() ) {
            wp_send_json_success(
                [
                    'message' => __(
                        'شما هم‌اکنون وارد حساب کاربری هستید.',
                        'gfcb'
                    ),
                    'redirect' => self::account_url(),
                ]
            );
        }

        $registration_enabled = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::registration_enabled()
            : (bool) get_option(
                'users_can_register'
            );

        if ( ! $registration_enabled ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'ثبت‌نام حساب جدید در حال حاضر غیرفعال است.',
                        'gfcb'
                    ),
                ],
                403
            );
        }

        $registration = self::validate_registration_data(
            $_POST
        );

        if ( is_wp_error( $registration ) ) {
            self::send_validation_error(
                $registration
            );
        }

        $availability = self::validate_availability(
            $registration
        );

        if ( is_wp_error( $availability ) ) {
            /*
             * نام فیلد تکراری در پاسخ عمومی افشا نمی‌شود.
             */
            wp_send_json_error(
                [
                    'message' => __(
                        'حسابی با اطلاعات واردشده وجود دارد. وارد حساب شوید یا از بازیابی رمز استفاده کنید.',
                        'gfcb'
                    ),
                    'code' => 'account_exists',
                ],
                409
            );
        }

        $operation_key = self::registration_operation_key(
            $registration
        );

        $challenge_args = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::challenge_args()
            : [];

        $challenge_args['operation_key'] = $operation_key;

        $challenge = GFCB_Auth_Challenge::create(
            GFCB_Auth_Challenge::PURPOSE_REGISTER,
            GFCB_User_Identity::TYPE_MOBILE,
            $registration['mobile'],
            $challenge_args
        );

        if ( is_wp_error( $challenge ) ) {
            $data = $challenge->get_error_data();

            wp_send_json_error(
                [
                    'message' => $challenge->get_error_message(),
                    'retry_after' => (
                        is_array( $data )
                        && isset( $data['retry_after'] )
                    )
                        ? absint( $data['retry_after'] )
                        : 0,
                ],
                429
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
                    'ارسال کد تأیید ثبت‌نام ناموفق بود.',
                    [
                        'purpose' => GFCB_Auth_Challenge::PURPOSE_REGISTER,
                        'error_code' => is_wp_error( $sent )
                            ? $sent->get_error_code()
                            : 'gateway_send_failed',
                    ]
                );
            }

            wp_send_json_error(
                [
                    'message' => __(
                        'ارسال کد تأیید انجام نشد. دوباره تلاش کنید.',
                        'gfcb'
                    ),
                ],
                503
            );
        }

        wp_send_json_success(
            [
                'message' => __(
                    'کد تأیید ثبت‌نام ارسال شد.',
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
     * تکمیل ثبت‌نام بعد از تأیید OTP.
     */
    public static function ajax_complete_registration(): void {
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

        $registration_enabled = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::registration_enabled()
            : (bool) get_option(
                'users_can_register'
            );

        if ( ! $registration_enabled ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'ثبت‌نام حساب جدید غیرفعال است.',
                        'gfcb'
                    ),
                ],
                403
            );
        }

        $registration = self::validate_registration_data(
            $_POST
        );

        if ( is_wp_error( $registration ) ) {
            self::send_validation_error(
                $registration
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
            wp_send_json_error(
                [
                    'message' => __(
                        'کد تأیید معتبر نیست.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        $operation_key = self::registration_operation_key(
            $registration
        );

        $verified = GFCB_Auth_Challenge::verify(
            $token,
            $code,
            GFCB_Auth_Challenge::PURPOSE_REGISTER,
            $operation_key
        );

        if ( is_wp_error( $verified ) ) {
            wp_send_json_error(
                [
                    'message' => __(
                        'کد واردشده نادرست یا منقضی شده است.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        $expected_mobile_hash = GFCB_User_Identity::identity_hash(
            GFCB_User_Identity::TYPE_MOBILE,
            $registration['mobile']
        );

        if (
            ! hash_equals(
                $expected_mobile_hash,
                (string) $verified->destination_hash
            )
        ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            wp_send_json_error(
                [
                    'message' => __(
                        'کد تأیید متعلق به این شماره همراه نیست.',
                        'gfcb'
                    ),
                ],
                422
            );
        }

        /*
         * پس از Verify، یکتایی دوباره بررسی می‌شود؛ زیرا ممکن است
         * بین ارسال کد و ثبت نهایی، حساب دیگری ایجاد شده باشد.
         */
        $availability = self::validate_availability(
            $registration
        );

        if ( is_wp_error( $availability ) ) {
            GFCB_Auth_Challenge::invalidate(
                $token
            );

            wp_send_json_error(
                [
                    'message' => __(
                        'حسابی با اطلاعات واردشده ایجاد شده است. وارد حساب شوید.',
                        'gfcb'
                    ),
                    'code' => 'account_exists',
                ],
                409
            );
        }

        $user_id = self::create_user(
            $registration
        );

        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error(
                [
                    'message' => $user_id->get_error_message(),
                ],
                422
            );
        }

        $user_id = absint( $user_id );

        $identity = GFCB_User_Identity::claim_verified(
            $user_id,
            GFCB_User_Identity::TYPE_MOBILE,
            $registration['mobile']
        );

        if ( is_wp_error( $identity ) ) {
            self::delete_created_user(
                $user_id
            );

            wp_send_json_error(
                [
                    'message' => __(
                        'اتصال شماره همراه به حساب انجام نشد. دوباره ثبت‌نام کنید.',
                        'gfcb'
                    ),
                ],
                500
            );
        }

        $consumed = GFCB_Auth_Challenge::consume(
            $token,
            GFCB_Auth_Challenge::PURPOSE_REGISTER,
            $operation_key
        );

        if ( is_wp_error( $consumed ) ) {
            GFCB_User_Identity::delete_for_user(
                $user_id,
                GFCB_User_Identity::TYPE_MOBILE
            );

            self::delete_created_user(
                $user_id
            );

            wp_send_json_error(
                [
                    'message' => __(
                        'تکمیل ثبت‌نام انجام نشد. دوباره تلاش کنید.',
                        'gfcb'
                    ),
                ],
                500
            );
        }

        $user = get_userdata(
            $user_id
        );

        if ( ! $user ) {
            GFCB_User_Identity::delete_for_user(
                $user_id,
                GFCB_User_Identity::TYPE_MOBILE
            );

            self::delete_created_user(
                $user_id
            );

            wp_send_json_error(
                [
                    'message' => __(
                        'حساب ایجادشده قابل بازیابی نیست.',
                        'gfcb'
                    ),
                ],
                500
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

        do_action(
            'wp_login',
            $user->user_login,
            $user
        );

        do_action(
            'gfcb_account_registered',
            $user_id
        );

        wp_send_json_success(
            [
                'message' => __(
                    'حساب کاربری با موفقیت ایجاد شد.',
                    'gfcb'
                ),
                'redirect' => self::account_url(),
            ]
        );
    }

    /**
     * اعتبارسنجی داده‌های فرم.
     *
     * @return array|WP_Error
     */
    private static function validate_registration_data(
        array $source
    ) {
        $first_name = sanitize_text_field(
            wp_unslash(
                $source['first_name'] ?? ''
            )
        );

        $last_name = sanitize_text_field(
            wp_unslash(
                $source['last_name'] ?? ''
            )
        );

        $mobile = GFCB_User_Identity::normalize_mobile(
            (string) wp_unslash(
                $source['mobile'] ?? ''
            )
        );

        $email = GFCB_User_Identity::normalize_email(
            (string) wp_unslash(
                $source['email'] ?? ''
            )
        );

        $password = (string) wp_unslash(
            $source['password'] ?? ''
        );

        $password_confirm = (string) wp_unslash(
            $source['password_confirm'] ?? ''
        );

        if (
            $first_name === ''
            || $last_name === ''
        ) {
            return new WP_Error(
                'gfcb_registration_name_required',
                __( 'نام و نام خانوادگی را کامل وارد کنید.', 'gfcb' )
            );
        }

        if (
            mb_strlen( $first_name ) > 100
            || mb_strlen( $last_name ) > 100
        ) {
            return new WP_Error(
                'gfcb_registration_name_too_long',
                __( 'نام یا نام خانوادگی بیش از حد طولانی است.', 'gfcb' )
            );
        }

        if ( $mobile === '' ) {
            return new WP_Error(
                'gfcb_registration_mobile_invalid',
                __( 'شماره همراه معتبر نیست.', 'gfcb' )
            );
        }

        if ( $email === '' ) {
            return new WP_Error(
                'gfcb_registration_email_invalid',
                __( 'نشانی ایمیل معتبر نیست.', 'gfcb' )
            );
        }

        if ( strlen( $password ) < 8 ) {
            return new WP_Error(
                'gfcb_registration_password_short',
                __( 'رمز عبور باید حداقل ۸ کاراکتر باشد.', 'gfcb' )
            );
        }

        if ( strlen( $password ) > 4096 ) {
            return new WP_Error(
                'gfcb_registration_password_long',
                __( 'رمز عبور بیش از حد طولانی است.', 'gfcb' )
            );
        }

        if ( $password !== $password_confirm ) {
            return new WP_Error(
                'gfcb_registration_password_mismatch',
                __( 'رمز عبور و تکرار آن یکسان نیستند.', 'gfcb' )
            );
        }

        return [
            'first_name' => $first_name,
            'last_name'  => $last_name,
            'mobile'     => $mobile,
            'email'      => $email,
            'password'   => $password,
        ];
    }

    /**
     * بررسی یکتایی ایمیل و موبایل.
     *
     * @return true|WP_Error
     */
    private static function validate_availability(
        array $registration
    ) {
        if (
            email_exists(
                $registration['email']
            )
        ) {
            return new WP_Error(
                'gfcb_registration_email_exists',
                __( 'ایمیل قبلاً استفاده شده است.', 'gfcb' )
            );
        }

        $mobile_identity = GFCB_User_Identity::find(
            GFCB_User_Identity::TYPE_MOBILE,
            $registration['mobile'],
            false
        );

        if ( $mobile_identity ) {
            return new WP_Error(
                'gfcb_registration_mobile_exists',
                __( 'شماره همراه قبلاً استفاده شده است.', 'gfcb' )
            );
        }

        return true;
    }

    /**
     * ایجاد کاربر با API استاندارد وردپرس.
     *
     * @return int|WP_Error
     */
    private static function create_user(
        array $registration
    ) {
        $user_login = self::generate_unique_login(
            $registration['mobile']
        );

        $display_name = trim(
            $registration['first_name']
                . ' '
                . $registration['last_name']
        );

        $user_id = wp_insert_user(
            [
                'user_login'   => $user_login,
                'user_pass'    => $registration['password'],
                'user_email'   => $registration['email'],
                'first_name'   => $registration['first_name'],
                'last_name'    => $registration['last_name'],
                'display_name' => $display_name,
                'role'         => get_option(
                    'default_role',
                    'subscriber'
                ),
            ]
        );

        if ( is_wp_error( $user_id ) ) {
            return new WP_Error(
                'gfcb_registration_user_create_failed',
                __(
                    'ایجاد حساب انجام نشد. اطلاعات را بررسی و دوباره تلاش کنید.',
                    'gfcb'
                )
            );
        }

        $user_id = absint( $user_id );

        update_user_meta(
            $user_id,
            'gfcb_mobile',
            $registration['mobile']
        );

        update_user_meta(
            $user_id,
            'billing_phone',
            $registration['mobile']
        );

        return $user_id;
    }

    /**
     * نام کاربری داخلی یکتا.
     */
    private static function generate_unique_login(
        string $mobile
    ): string {
        $base = 'gfcb_' . preg_replace(
            '/\D+/',
            '',
            $mobile
        );

        $candidate = $base;
        $counter   = 0;

        while ( username_exists( $candidate ) ) {
            $counter++;

            try {
                $suffix = bin2hex(
                    random_bytes( 3 )
                );
            } catch ( Throwable $exception ) {
                $suffix = (string) wp_rand(
                    100000,
                    999999
                );
            }

            $candidate = $base
                . '_'
                . $counter
                . '_'
                . $suffix;
        }

        return sanitize_user(
            $candidate,
            true
        );
    }

    /**
     * اتصال Challenge به اطلاعات غیرحساس فرم.
     *
     * رمز عبور وارد Hash عملیات نمی‌شود.
     */
    private static function registration_operation_key(
        array $registration
    ): string {
        $payload = implode(
            '|',
            [
                strtolower(
                    trim(
                        $registration['first_name']
                    )
                ),
                strtolower(
                    trim(
                        $registration['last_name']
                    )
                ),
                strtolower(
                    $registration['email']
                ),
                $registration['mobile'],
            ]
        );

        return hash_hmac(
            'sha256',
            $payload,
            wp_salt( 'auth' )
        );
    }

    /**
     * حذف حساب ناقص در مسیر جبران خطا.
     */
    private static function delete_created_user(
        int $user_id
    ): void {
        if ( $user_id <= 0 ) {
            return;
        }

        if ( ! function_exists( 'wp_delete_user' ) ) {
            require_once ABSPATH
                . 'wp-admin/includes/user.php';
        }

        if ( function_exists( 'wp_delete_user' ) ) {
            wp_delete_user(
                $user_id
            );
        }
    }

    private static function verify_ajax_request(): void {
        GFCB_Account_Auth::verify_ajax_request();
    }

    private static function send_validation_error(
        WP_Error $error
    ): void {
        wp_send_json_error(
            [
                'message' => $error->get_error_message(),
                'code'    => $error->get_error_code(),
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