<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Account_Email {
    public static function init(): void {
        add_action( 'gfcb_account_registered', [ __CLASS__, 'on_registered' ] );
        add_action( 'admin_post_gfcb_account_email_send', [ __CLASS__, 'handle_send' ] );
        add_action( 'admin_post_gfcb_account_email_confirm', [ __CLASS__, 'handle_confirm' ] );
        add_action( 'admin_post_nopriv_gfcb_account_email_confirm', [ __CLASS__, 'handle_confirm' ] );
        add_action( 'profile_update', [ __CLASS__, 'email_updated' ], 10, 2 );
    }

    private static function current_email( int $user_id ): string {
        global $wpdb;

        return GFCB_User_Identity::normalize_email(
            (string) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT user_email FROM {$wpdb->users} WHERE ID = %d",
                    $user_id
                )
            )
        );
    }

    private static function operation_key( int $user_id, string $email ): string {
        return 'account-email|' . $user_id . '|' . $email;
    }

    public static function is_verified( int $user_id ): bool {
        $email = self::current_email( $user_id );

        $identity = GFCB_User_Identity::get_for_user(
            $user_id,
            GFCB_User_Identity::TYPE_EMAIL
        );

        return $email !== ''
            && $identity
            && (int) $identity->is_verified === 1
            && hash_equals(
                GFCB_User_Identity::identity_hash(
                    GFCB_User_Identity::TYPE_EMAIL,
                    $email
                ),
                (string) $identity->identity_hash
            );
    }

    public static function email_updated( int $user_id, object $old_user_data ): void {
        $old_email = GFCB_User_Identity::normalize_email(
            (string) ( $old_user_data->user_email ?? '' )
        );

        if ( $old_email === self::current_email( $user_id ) ) {
            return;
        }

        self::remove_stale_identity( $user_id );
    }

    private static function remove_stale_identity( int $user_id ): void {
        global $wpdb;

        $identity = GFCB_User_Identity::get_for_user(
            $user_id,
            GFCB_User_Identity::TYPE_EMAIL
        );

        if ( ! $identity ) {
            return;
        }

        $current = self::current_email( $user_id );

        if (
            $current !== ''
            && hash_equals(
                GFCB_User_Identity::identity_hash(
                    GFCB_User_Identity::TYPE_EMAIL,
                    $current
                ),
                (string) $identity->identity_hash
            )
        ) {
            return;
        }

        $deleted = $wpdb->delete(
            GFCB_DB::user_identities_table(),
            [
                'id' => (int) $identity->id,
                'user_id' => $user_id,
                'identity_type' => GFCB_User_Identity::TYPE_EMAIL,
                'identity_hash' => (string) $identity->identity_hash,
            ],
            [ '%d', '%d', '%s', '%s' ]
        );

        if ( $deleted === false ) {
            self::log_failure(
                $user_id,
                'email_identity_cleanup_failed'
            );
        }
    }

    public static function on_registered( int $user_id ): void {
        try {
            $result = self::send( $user_id );

            if ( is_wp_error( $result ) ) {
                self::log_failure(
                    $user_id,
                    $result->get_error_code(),
                    is_array( $result->get_error_data() )
                        ? $result->get_error_data()
                        : []
                );
            }
        } catch ( Throwable $error ) {
            self::log_failure(
                $user_id,
                'email_registration_send_exception'
            );
        }
    }

    private static function send( int $user_id ) {
        if ( self::is_verified( $user_id ) ) {
            return true;
        }

        $email = self::current_email( $user_id );

        if ( $email === '' ) {
            return new WP_Error(
                'email_missing',
                'نشانی ایمیل حساب معتبر نیست.'
            );
        }

        $challenge = GFCB_Auth_Challenge::create(
            GFCB_Auth_Challenge::PURPOSE_EMAIL_VERIFY,
            GFCB_User_Identity::TYPE_EMAIL,
            $email,
            [
                'user_id' => $user_id,
                'operation_key' => self::operation_key( $user_id, $email ),
                'ttl' => 1800,
                'resend_after' => 60,
                'max_attempts' => 5,
            ]
        );

        if ( is_wp_error( $challenge ) ) {
            return $challenge;
        }

        if ( $email !== self::current_email( $user_id ) ) {
            GFCB_Auth_Challenge::invalidate(
                (string) $challenge['token']
            );

            return new WP_Error(
                'email_changed',
                'نشانی ایمیل حساب تغییر کرده است.'
            );
        }

        $url = add_query_arg(
            [
                'action' => 'gfcb_account_email_confirm',
                'uid' => $user_id,
                'token' => (string) $challenge['token'],
                'code' => (string) $challenge['code'],
            ],
            admin_url( 'admin-post.php' )
        );

        $site_name = wp_specialchars_decode(
            get_bloginfo( 'name' ),
            ENT_QUOTES
        );

        $subject = 'تأیید نشانی ایمیل — ' . $site_name;

        $message = "سلام،\n\nبرای تأیید نشانی ایمیل حساب خود در «"
            . $site_name
            . "» پیوند زیر را باز کنید:\n\n"
            . $url
            . "\n\nاین پیوند تا ۳۰ دقیقه معتبر است و فقط یک بار قابل استفاده است."
            . "\nتأیید ایمیل اختیاری است و مانع ورود یا استفاده از حساب نمی‌شود."
            . "\nاگر این درخواست متعلق به شما نیست، این پیام را نادیده بگیرید.";

        $diagnostic = [
            'stage' => 'template',
        ];

        $sent = false;

        $capture_failure = static function ( $error ) use ( &$diagnostic ): void {
            if ( ! is_wp_error( $error ) ) {
                return;
            }

            $diagnostic['transport_error_codes'] = implode(
                ',',
                array_map(
                    'sanitize_key',
                    $error->get_error_codes()
                )
            );

            $data = $error->get_error_data();

            if (
                is_array( $data )
                && isset( $data['phpmailer_exception_code'] )
                && is_scalar( $data['phpmailer_exception_code'] )
            ) {
                $diagnostic['transport_exception_code'] = absint(
                    $data['phpmailer_exception_code']
                );
            }
        };

        try {
            $body = GFCB_Email_Template::render(
                $message,
                [ 'subject' => $subject ]
            );

            $headers = GFCB_Email_Template::headers();

            $diagnostic['stage'] = 'transport';

            add_action(
                'wp_mail_failed',
                $capture_failure,
                10,
                1
            );

            $sent = wp_mail(
                $email,
                $subject,
                $body,
                $headers
            );
        } catch ( Throwable $error ) {
            $diagnostic['exception_class'] = get_class(
                $error
            );

            $sent = false;
        } finally {
            remove_action(
                'wp_mail_failed',
                $capture_failure,
                10
            );
        }

        if ( ! $sent ) {
            GFCB_Auth_Challenge::invalidate(
                (string) $challenge['token']
            );

            return new WP_Error(
                $diagnostic['stage'] === 'template'
                    ? 'email_template_failed'
                    : 'email_send_failed',
                'درخواست ارسال ایمیل تأیید پذیرفته نشد.',
                $diagnostic
            );
        }

        GFCB_Logger::info(
            'email',
            'درخواست ارسال ایمیل تأیید توسط لایه ارسال پذیرفته شد؛ تحویل به صندوق گیرنده تأیید نشده است.',
            [
                'user_id' => $user_id,
                'status' => 'accepted',
            ]
        );

        return true;
    }

    public static function handle_send(): void {
        $user_id = get_current_user_id();

        if (
            $user_id <= 0
            || strtoupper(
                (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
            ) !== 'POST'
        ) {
            wp_die(
                'درخواست ارسال معتبر نیست.',
                'درخواست نامعتبر',
                [ 'response' => 403 ]
            );
        }

        check_admin_referer(
            'gfcb_account_email_send_' . $user_id,
            'gfcb_email_nonce'
        );

        try {
            $result = self::send( $user_id );
        } catch ( Throwable $error ) {
            $result = new WP_Error(
                'email_send_exception',
                'ارسال انجام نشد.'
            );
        }

        if ( is_wp_error( $result ) ) {
            self::log_failure(
                $user_id,
                $result->get_error_code(),
                is_array( $result->get_error_data() )
                    ? $result->get_error_data()
                    : []
            );
        }

        wp_safe_redirect(
            GFCB_Account_Shortcode::account_url(
                'profile',
                [
                    'gfcb_email_notice' => is_wp_error( $result )
                        ? 'failed'
                        : 'sent',
                    'gfcb_email_error' => is_wp_error( $result )
                        ? sanitize_key( $result->get_error_code() )
                        : '',
                ]
            )
        );

        exit;
    }

    private static function input( array $source, string $key ): string {
        $value = $source[ $key ] ?? '';

        return is_string( $value )
            ? trim( wp_unslash( $value ) )
            : '';
    }

    public static function handle_confirm(): void {
        nocache_headers();

        header( 'Referrer-Policy: no-referrer' );
        header( 'X-Robots-Tag: noindex, nofollow' );

        $method = strtoupper(
            (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
        );

        if ( ! in_array( $method, [ 'GET', 'POST' ], true ) ) {
            self::page(
                'روش درخواست معتبر نیست.',
                405
            );

            return;
        }

        $source = $method === 'POST'
            ? $_POST
            : $_GET;

        $uid = self::input( $source, 'uid' );
        $token = self::input( $source, 'token' );
        $code = self::input( $source, 'code' );

        if (
            ! preg_match( '/^[1-9][0-9]{0,18}$/D', $uid )
            || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $token )
            || ! preg_match( '/^[0-9]{6}$/D', $code )
        ) {
            self::page(
                'پیوند تأیید معتبر نیست. از صفحه مشخصات، پیوند جدید دریافت کنید.',
                400
            );

            return;
        }

        $user_id = (int) $uid;

        if ( $method === 'POST' ) {
            check_admin_referer(
                'gfcb_account_email_confirm_' . $user_id,
                'gfcb_email_nonce'
            );
        }

        $email = self::current_email( $user_id );

        if ( $email === '' ) {
            self::page(
                'پیوند تأیید معتبر نیست یا نشانی ایمیل حساب تغییر کرده است.',
                400
            );

            return;
        }

        $operation_key = self::operation_key(
            $user_id,
            $email
        );

        $verified = GFCB_Auth_Challenge::verify(
            $token,
            $code,
            GFCB_Auth_Challenge::PURPOSE_EMAIL_VERIFY,
            $operation_key
        );

        if (
            is_wp_error( $verified )
            || (int) $verified->user_id !== $user_id
            || (string) $verified->destination_type
                !== GFCB_User_Identity::TYPE_EMAIL
            || ! hash_equals(
                GFCB_User_Identity::identity_hash(
                    GFCB_User_Identity::TYPE_EMAIL,
                    $email
                ),
                (string) $verified->destination_hash
            )
        ) {
            self::page(
                'پیوند نامعتبر، منقضی یا قبلاً استفاده‌شده است. پیوند جدید دریافت کنید.',
                400
            );

            return;
        }

        $consumed = GFCB_Auth_Challenge::consume(
            $token,
            GFCB_Auth_Challenge::PURPOSE_EMAIL_VERIFY,
            $operation_key,
            $user_id
        );

        if (
            is_wp_error( $consumed )
            || $email !== self::current_email( $user_id )
        ) {
            self::page(
                'تأیید انجام نشد. از صفحه مشخصات پیوند جدید دریافت کنید.',
                409
            );

            return;
        }

        $identity = GFCB_User_Identity::replace_verified_email(
            $user_id,
            $email
        );

        if ( is_wp_error( $identity ) ) {
            self::log_failure(
                $user_id,
                $identity->get_error_code()
            );

            self::page(
                'ثبت تأیید ایمیل انجام نشد. پیوند جدید دریافت کنید.',
                409
            );

            return;
        }

        if ( $email !== self::current_email( $user_id ) ) {
            self::remove_stale_identity( $user_id );

            self::page(
                'نشانی ایمیل حساب تغییر کرده است. نشانی جدید را تأیید کنید.',
                409
            );

            return;
        }

        update_user_meta(
            $user_id,
            'gfcb_email_verified_notice',
            GFCB_User_Identity::identity_hash(
                GFCB_User_Identity::TYPE_EMAIL,
                $email
            )
        );

        wp_safe_redirect(
            GFCB_Account_Shortcode::account_url( 'profile' )
        );

        exit;
    }

    private static function page(
        string $message,
        int $status = 200
    ): void {
        $html = '<p>'
            . esc_html( $message )
            . '</p><p><a href="'
            . esc_url(
                GFCB_Account_Shortcode::account_url( 'profile' )
            )
            . '">بازگشت به مشخصات حساب</a></p>';

        wp_die(
            $html,
            'تأیید نشانی ایمیل',
            [ 'response' => $status ]
        );
    }

    public static function render_status( int $user_id ): string {
        if (
            $user_id !== get_current_user_id()
            || $user_id <= 0
        ) {
            return '';
        }

        $verified = self::is_verified( $user_id );

        if ( $verified ) {
            $hash = GFCB_User_Identity::identity_hash(
                GFCB_User_Identity::TYPE_EMAIL,
                self::current_email( $user_id )
            );

            if (
                delete_user_meta(
                    $user_id,
                    'gfcb_email_verified_notice',
                    $hash
                )
            ) {
                return '<div class="gfcb-account-notice is-success" role="status">نشانی ایمیل شما تأیید شده است.</div>';
            }

            return '';
        }

        $html = '<section class="gfcb-account-panel" aria-label="وضعیت تأیید ایمیل">';
        $html .= '<h2>تأیید نشانی ایمیل</h2>';

        $html .= '<div class="gfcb-account-notice is-warning" role="status">ایمیل شما تأیید نشده است. تأیید ایمیل اختیاری است و مانع استفاده از حساب نمی‌شود.</div>';

        $notice = self::input(
            $_GET,
            'gfcb_email_notice'
        );

        if ( $notice === 'sent' ) {
            $html .= '<p role="status">درخواست ارسال ایمیل تأیید ثبت شد. صندوق ورودی و پوشه هرزنامه را بررسی کنید.</p>';
        } elseif ( $notice === 'failed' ) {
            $error_code = self::input(
                $_GET,
                'gfcb_email_error'
            );

            $messages = [
                'gfcb_challenge_resend_too_soon'
                    => 'هنوز فاصله مجاز ارسال مجدد نگذشته است. کمی بعد دوباره تلاش کنید.',
                'gfcb_challenge_destination_rate_limit'
                    => 'تعداد درخواست‌های این ایمیل زیاد است. کمی بعد دوباره تلاش کنید.',
                'gfcb_challenge_ip_rate_limit'
                    => 'تعداد درخواست‌ها از این اتصال زیاد است. کمی بعد دوباره تلاش کنید.',
                'gfcb_challenge_database_error'
                    => 'ساخت درخواست تأیید در پایگاه داده انجام نشد. مدیر سایت باید گزارش ایمیل را بررسی کند.',
                'gfcb_challenge_invalid_purpose'
                    => 'فایل‌های احراز هویت هماهنگ نیستند. مدیر سایت باید نصب کامل تغییرات را بررسی کند.',
                'email_template_failed'
                    => 'آماده‌سازی قالب ایمیل ناموفق بود. مدیر سایت باید گزارش ایمیل را بررسی کند.',
                'email_send_failed'
                    => 'لایه ارسال ایمیل درخواست را نپذیرفت. مدیر سایت باید گزارش ایمیل و تنظیمات ارسال را بررسی کند.',
                'email_missing'
                    => 'نشانی ایمیل حساب معتبر نیست.',
                'email_changed'
                    => 'نشانی ایمیل حساب تغییر کرده است. صفحه را تازه کنید.',
            ];

            $message = $messages[ $error_code ]
                ?? 'ارسال ایمیل انجام نشد. مدیر سایت باید گزارش ایمیل را بررسی کند.';

            $html .= '<p role="status">'
                . esc_html( $message )
                . '</p>';
        }

        if ( self::current_email( $user_id ) === '' ) {
            return $html
                . '<p>نشانی ایمیل معتبری برای حساب ثبت نشده است.</p>'
                . '</section>';
        }

        $html .= '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        $html .= '<input type="hidden" name="action" value="gfcb_account_email_send">';

        $html .= wp_nonce_field(
            'gfcb_account_email_send_' . $user_id,
            'gfcb_email_nonce',
            false,
            false
        );

        $html .= '<button type="submit" class="gfcb-account-button gfcb-account-button-primary">ارسال ایمیل تأیید</button>';
        $html .= '</form></section>';

        return $html;
    }

    private static function log_failure(
        int $user_id,
        string $code,
        array $diagnostic = []
    ): void {
        $context = [
            'user_id' => $user_id,
            'error_code' => sanitize_key( $code ),
        ];

        foreach (
            [ 'stage', 'transport_error_codes', 'exception_class' ]
            as $key
        ) {
            if (
                isset( $diagnostic[ $key ] )
                && is_string( $diagnostic[ $key ] )
            ) {
                $context[ $key ] = sanitize_text_field(
                    $diagnostic[ $key ]
                );
            }
        }

        if (
            isset( $diagnostic['transport_exception_code'] )
            && is_scalar( $diagnostic['transport_exception_code'] )
        ) {
            $context['transport_exception_code'] = absint(
                $diagnostic['transport_exception_code']
            );
        }

        GFCB_Logger::warning(
            'email',
            'عملیات تأیید ایمیل حساب کامل نشد.',
            $context
        );
    }
}