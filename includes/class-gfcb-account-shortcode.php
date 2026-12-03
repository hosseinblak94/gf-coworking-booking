<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * پنل یکپارچه حساب کاربری.
 *
 * Shortcode:
 * [gfcb_account]
 */
class GFCB_Account_Shortcode {

    private const PAGE_OPTION = 'gfcb_account_page';

    private static function is_auth_request(): bool {
        return isset( $_GET['gfcb_auth'] )
            && is_string( $_GET['gfcb_auth'] )
            && $_GET['gfcb_auth'] === '1';
    }

    public static function auth_url(
        string $redirect = ''
    ): string {
        $args = [
            'gfcb_auth' => '1',
        ];

        $view = $_GET['gfcb_view'] ?? '';

        if (
            is_string( $view )
            && preg_match( '/^[1-9][0-9]{0,18}$/D', $view )
        ) {
            $args['gfcb_view'] = $view;
        }

        $redirect = self::login_destination(
            '',
            $redirect !== '' ? $redirect : null
        );

        if ( $redirect !== '' ) {
            $args['redirect_to'] = $redirect;
        }

        return add_query_arg(
            $args,
            home_url( '/' )
        );
    }

    public static function login_destination(
        string $fallback,
        $requested = null
    ): string {
        if ( $requested === null ) {
            $raw = $_POST['redirect_to']
                ?? $_GET['redirect_to']
                ?? '';

            $requested = is_string( $raw )
                ? wp_unslash( $raw )
                : '';
        }

        if (
            ! is_string( $requested )
            || trim( $requested ) === ''
        ) {
            return $fallback;
        }

        $location = wp_validate_redirect(
            trim( $requested ),
            ''
        );

        $parts = wp_parse_url( $location );

        if (
            $location === ''
            || ! is_array( $parts )
        ) {
            return $fallback;
        }

        if ( empty( $parts['host'] ) ) {
            if (
                ! str_starts_with( $location, '/' )
                || str_starts_with( $location, '//' )
            ) {
                return $fallback;
            }

            $home = wp_parse_url(
                home_url( '/' )
            );

            if (
                ! is_array( $home )
                || empty( $home['scheme'] )
                || empty( $home['host'] )
            ) {
                return $fallback;
            }

            $location = $home['scheme']
                . '://'
                . $home['host']
                . (
                    isset( $home['port'] )
                        ? ':' . $home['port']
                        : ''
                )
                . $location;

            $parts = wp_parse_url( $location );
        }

        if (
            ! is_array( $parts )
            || isset( $parts['user'] )
            || isset( $parts['pass'] )
        ) {
            return $fallback;
        }

        $origin = static function (
            array $value
        ): string {
            $scheme = strtolower(
                (string) ( $value['scheme'] ?? '' )
            );

            $host = strtolower(
                (string) ( $value['host'] ?? '' )
            );

            $port = (int) (
                $value['port']
                ?? ( $scheme === 'https' ? 443 : 80 )
            );

            return $scheme
                . '://'
                . $host
                . ':'
                . $port;
        };

        $allowed = [];

        foreach (
            [
                home_url( '/' ),
                site_url( '/' ),
                admin_url( '/' ),
            ]
            as $url
        ) {
            $value = wp_parse_url( $url );

            if ( is_array( $value ) ) {
                $allowed[] = $origin( $value );
            }
        }

        if (
            ! in_array(
                $origin( $parts ),
                $allowed,
                true
            )
        ) {
            return $fallback;
        }

        $query = [];

        parse_str(
            (string) ( $parts['query'] ?? '' ),
            $query
        );

        if (
            ! empty( $query['gfcb_auth'] )
            || basename(
                rtrim(
                    (string) ( $parts['path'] ?? '' ),
                    '/'
                )
            ) === 'wp-login.php'
        ) {
            return $fallback;
        }

        return $location;
    }

    public static function default_login_url(
        string $login_url,
        string $redirect,
        bool $force_reauth
    ): string {
        global $pagenow;

        if (
            $pagenow === 'wp-login.php'
            || (
                $force_reauth
                && is_user_logged_in()
            )
            || (
                function_exists( 'wp_is_recovery_mode' )
                && wp_is_recovery_mode()
            )
        ) {
            return $login_url;
        }

        return self::auth_url( $redirect );
    }

    public static function maybe_auth_redirect(): void {
        if ( is_admin() || wp_doing_ajax() ) {
            return;
        }

        if ( self::is_auth_request() ) {
            $action = $_GET['action'] ?? '';

            if (
                (
                    is_string( $action )
                    && $action !== ''
                    && $action !== 'login'
                )
                || isset( $_GET['interim-login'] )
                || (
                    ! empty( $_GET['reauth'] )
                    && is_user_logged_in()
                )
            ) {
                $args = [];

                foreach ( $_GET as $key => $value ) {
                    if (
                        $key !== 'gfcb_auth'
                        && is_string( $value )
                    ) {
                        $args[ $key ] = wp_unslash(
                            $value
                        );
                    }
                }

                if ( isset( $args['redirect_to'] ) ) {
                    $args['redirect_to'] = self::login_destination(
                        self::account_url(),
                        $args['redirect_to']
                    );
                }

                nocache_headers();
                header( 'Referrer-Policy: no-referrer' );

                wp_safe_redirect(
                    add_query_arg(
                        $args,
                        site_url(
                            'wp-login.php',
                            'login'
                        )
                    )
                );

                exit;
            }

            if ( ! defined( 'DONOTCACHEPAGE' ) ) {
                define( 'DONOTCACHEPAGE', true );
            }

            nocache_headers();

            if ( is_user_logged_in() ) {
                $view = $_GET['gfcb_view'] ?? '';

                $target = (
                    is_string( $view )
                    && preg_match( '/^[1-9][0-9]{0,18}$/D', $view )
                )
                    ? self::account_url(
                        'reservations',
                        [
                            'gfcb_view' => $view,
                        ]
                    )
                    : self::account_url();

                wp_safe_redirect(
                    self::login_destination( $target )
                );
                exit;
            }

            return;
        }

        if (
            is_user_logged_in()
            || ! empty( $_GET['gfcb_result'] )
            || ! empty( $_GET['gfcb_track'] )
        ) {
            return;
        }

        $post = get_post();
        $page_id = self::page_id();

        if (
            (
                $page_id > 0
                && is_page( $page_id )
            )
            || (
                $post instanceof WP_Post
                && has_shortcode(
                    (string) $post->post_content,
                    'gfcb_account'
                )
            )
        ) {
            $target = self::account_url(
                self::requested_section()
            );

            $view = $_GET['gfcb_view'] ?? '';

            if (
                is_string( $view )
                && preg_match(
                    '/^[1-9][0-9]{0,18}$/D',
                    $view
                )
            ) {
                $target = self::account_url(
                    'reservations',
                    [
                        'gfcb_view' => $view,
                    ]
                );
            }

            nocache_headers();

            wp_safe_redirect(
                self::auth_url( $target )
            );

            exit;
        }
    }

    public static function auth_template(
        string $template
    ): string {
        if (
            ! self::is_auth_request()
            || is_user_logged_in()
        ) {
            return $template;
        }

        $auth_template = GFCB_PATH
            . 'templates/account-auth.php';

        if ( ! is_readable( $auth_template ) ) {
            wp_die(
                'فایل صفحه ورود افزونه موجود یا قابل خواندن نیست. نصب تغییرات کامل نشده است.',
                'صفحه ورود در دسترس نیست',
                [
                    'response' => 500,
                ]
            );
        }

        status_header( 200 );
        nocache_headers();

        header( 'Referrer-Policy: no-referrer' );
        header( 'X-Frame-Options: SAMEORIGIN' );
        header( 'X-Robots-Tag: noindex, nofollow' );

        wp_enqueue_style(
            'gfcb-front',
            GFCB_URL . 'assets/css/gfcb-front.css',
            [],
            GFCB_VERSION
        );

        wp_add_inline_style(
            'gfcb-front',
            GFCB_Theme::css_vars()
        );

        self::enqueue_assets();

        return $auth_template;
    }

    /**
     * بخش‌های فعال پنل در این مرحله.
     *
     * بخش‌های کیف پول، تیکت، اعتبار و اعلان‌ها پس از ایجاد زیرساخت
     * واقعی خودشان به این فهرست اضافه خواهند شد.
     *
     * @return string[]
     */
    private static function allowed_sections(): array {
        return [
            'dashboard',
            'profile',
            'reservations',
            'requests',
            'tickets',
            'wallet',
            'credits',
            'coupons',
            'notifications',
            'security',
        ];
    }


    /**
     * جلوگیری از کش شدن صفحات پویا و حساس افزونه.
     *
     * شامل پنل حساب، فرم رزرو، نتیجه پرداخت و پیگیری رزرو است.
     */
    public static function maybe_disable_dynamic_page_cache(): void {
        if ( is_admin() ) {
            return;
        }

        /*
         * مسیرهای حساس که با پارامتر URL فعال می‌شوند.
         */
        $dynamic_query_args = [
            'gfcb_auth',
            'gfcb_result',
            'gfcb_result_token',
            'gfcb_track',
            'gfcb_preview',
        ];

        foreach ( $dynamic_query_args as $query_arg ) {
            if ( isset( $_GET[ $query_arg ] ) ) {
                self::disable_dynamic_page_cache(
                    'Dynamic query: ' . $query_arg
                );

                return;
            }
        }

        /*
         * صفحه اختصاصی حساب کاربری؛
         * تمام بخش‌های داشبورد، کیف پول، اعتبارها و کوپن‌ها
         * از همین صفحه استفاده می‌کنند.
         */
        $account_page_id = self::page_id();

        if (
            $account_page_id > 0
            && is_page( $account_page_id )
        ) {
            self::disable_dynamic_page_cache(
                'Account dashboard'
            );

            return;
        }

        /*
         * شناسایی صفحات دارای شورت‌کدهای پویا.
         */
        $post = get_queried_object();

        if ( ! $post instanceof WP_Post ) {
            return;
        }

        $dynamic_shortcodes = [
            'gfcb_account',
            'gfcb_booking',
            'gfcb_result',
            'gfcb_my_reservations',
        ];

        foreach ( $dynamic_shortcodes as $shortcode ) {
            if (
                has_shortcode(
                    (string) $post->post_content,
                    $shortcode
                )
            ) {
                self::disable_dynamic_page_cache(
                    'Dynamic shortcode: ' . $shortcode
                );

                return;
            }
        }
    }

    /**
     * اعمال دستور عدم کش برای وردپرس و LiteSpeed.
     */
    private static function disable_dynamic_page_cache(
        string $reason
    ): void {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }

        nocache_headers();

        /*
         * API رسمی LiteSpeed Cache.
         * در صورت فعال نبودن LiteSpeed، بدون اثر اجرا می‌شود.
         */
        do_action(
            'litespeed_control_set_nocache',
            'GF Coworking Booking: ' . $reason
        );
    }


public static function init(): void {
    /*
     * جلوگیری از کش صفحات پویا، قبل از اجرای قالب.
     */
    add_action(
        'wp',
        [ __CLASS__, 'maybe_disable_dynamic_page_cache' ],
        0
    );

    add_action(
        'template_redirect',
        [ __CLASS__, 'maybe_auth_redirect' ],
        0
    );

    add_filter(
        'template_include',
        [ __CLASS__, 'auth_template' ],
        99
    );

    add_filter(
        'login_url',
        [ __CLASS__, 'default_login_url' ],
        99,
        3
    );

    add_shortcode(
        'gfcb_account',
        [ __CLASS__, 'render' ]
    );

    add_filter(
        'no_texturize_shortcodes',
        [ __CLASS__, 'register_no_texturize_shortcode' ]
    );

    /*
     * برای سایت‌هایی که افزونه را با جایگزینی فایل ارتقا می‌دهند
     * و Activation Hook دوباره اجرا نمی‌شود.
     */
    add_action(
        'init',
        [ __CLASS__, 'ensure_page' ],
        8
    );


        /*
         * Assetها باید قبل از wp_head و در Hook استاندارد وردپرس
         * Enqueue شوند. Enqueue داخل اجرای Shortcode برای CSS دیر است.
         */
        add_action(
            'wp_enqueue_scripts',
            [ __CLASS__, 'enqueue_page_assets' ],
            30
        );
    }

    /**
     * جلوگیری از تغییر خروجی HTML پنل توسط Texturize وردپرس.
     */
    public static function register_no_texturize_shortcode(
        array $shortcodes
    ): array {
        if ( ! in_array( 'gfcb_account', $shortcodes, true ) ) {
            $shortcodes[] = 'gfcb_account';
        }

        return $shortcodes;
    }

    /**
     * ساخت صفحه حساب کاربری در صورت نبود صفحه معتبر.
     */
    public static function ensure_page(): int {
        $stored_page_id = absint(
            get_option(
                self::PAGE_OPTION,
                0
            )
        );

        if ( $stored_page_id > 0 ) {
            $stored_page = get_post(
                $stored_page_id
            );

            if (
                $stored_page instanceof WP_Post
                && $stored_page->post_type === 'page'
                && $stored_page->post_status !== 'trash'
            ) {
                return $stored_page_id;
            }
        }

        /*
         * ابتدا صفحه‌ای که قبلاً با Shortcode ساخته شده است پیدا می‌شود
         * تا نصب یا Retry باعث ایجاد چند صفحه یکسان نشود.
         */
        $existing_pages = get_posts(
            [
                'post_type'              => 'page',
                'post_status'            => [
                    'publish',
                    'draft',
                    'private',
                ],
                'posts_per_page'         => 20,
                'orderby'                => 'ID',
                'order'                  => 'ASC',
                's'                      => '[gfcb_account]',
                'no_found_rows'          => true,
                'suppress_filters'       => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]
        );

        foreach ( $existing_pages as $existing_page ) {
            if (
                $existing_page instanceof WP_Post
                && has_shortcode(
                    (string) $existing_page->post_content,
                    'gfcb_account'
                )
            ) {
                update_option(
                    self::PAGE_OPTION,
                    (int) $existing_page->ID,
                    false
                );

                return (int) $existing_page->ID;
            }
        }

        $page_id = wp_insert_post(
            [
                'post_title'   => __( 'حساب کاربری من', 'gfcb' ),
                'post_name'    => 'my-account',
                'post_content' => '[gfcb_account]',
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ],
            true
        );

        if ( is_wp_error( $page_id ) ) {
            if ( class_exists( 'GFCB_Logger' ) ) {
                GFCB_Logger::error(
                    'account',
                    'ساخت صفحه حساب کاربری ناموفق بود.',
                    [
                        'error' => $page_id->get_error_message(),
                    ]
                );
            }

            return 0;
        }

        $page_id = absint( $page_id );

        if ( $page_id > 0 ) {
            update_option(
                self::PAGE_OPTION,
                $page_id,
                false
            );
        }

        return $page_id;
    }

    /**
     * شناسه صفحه حساب کاربری.
     */
    public static function page_id(): int {
        return absint(
            get_option(
                self::PAGE_OPTION,
                0
            )
        );
    }

    /**
     * URL پایه حساب کاربری.
     */
    public static function account_url(
        string $section = 'dashboard',
        array $args = []
    ): string {
        $page_id = self::page_id();

        $base_url = $page_id > 0
            ? get_permalink( $page_id )
            : home_url( '/my-account/' );

        if (
            ! is_string( $base_url )
            || $base_url === ''
        ) {
            $base_url = home_url(
                '/my-account/'
            );
        }

        $section = sanitize_key(
            $section
        );

        if (
            $section === ''
            || ! in_array(
                $section,
                self::allowed_sections(),
                true
            )
        ) {
            $section = 'dashboard';
        }

        $pretty_permalinks = (
            (string) get_option(
                'permalink_structure',
                ''
            ) !== ''
        );

        if (
            $pretty_permalinks
            && $section !== 'dashboard'
        ) {
            $base_url = trailingslashit(
                trailingslashit(
                    $base_url
                ) . $section
            );
        } elseif (
            $section !== 'dashboard'
        ) {
            $args['gfcb_section'] = $section;
        }

        if ( ! empty( $args ) ) {
            $base_url = add_query_arg(
                $args,
                $base_url
            );
        }

        return $base_url;
    }

    /**
     * Section درخواستی پنل.
     */
    private static function requested_section(): string {
        $section = class_exists(
            'GFCB_Account_Router'
        )
            ? GFCB_Account_Router::current_section()
            : '';

        /*
         * Fallback برای لینک‌های Query-based قدیمی.
         */
        if ( $section === '' ) {
            $section = sanitize_key(
                (string) (
                    $_GET['gfcb_section']
                    ?? 'dashboard'
                )
            );
        }

        /*
         * مسیر قدیمی درخواست‌های سفارش برای سازگاری به بخش
         * یکپارچه پشتیبانی منتقل می‌شود.
         */
        if ( $section === 'requests' ) {
            return 'tickets';
        }

        if (
            $section === ''
            || ! in_array(
                $section,
                self::allowed_sections(),
                true
            )
        ) {
            return 'dashboard';
        }

        return $section;
    }

    /**
     * بارگذاری به‌موقع Assetهای پنل حساب.
     *
     * این متد روی wp_enqueue_scripts اجرا می‌شود تا CSS پیش از
     * wp_head ثبت و چاپ شود.
     */
    public static function enqueue_page_assets(): void {
        if ( wp_doing_ajax() ) {
            return;
        }

        $account_page_id = self::page_id();

        if (
            $account_page_id > 0
            && is_page( $account_page_id )
        ) {
            self::enqueue_assets();
            return;
        }

        /*
         * اگر مدیر Shortcode را در صفحه دیگری قرار داده باشد، آن صفحه
         * نیز باید Assetهای حساب را دریافت کند.
         */
        $post = get_post();

        if (
            $post instanceof WP_Post
            && has_shortcode(
                (string) $post->post_content,
                'gfcb_account'
            )
        ) {
            self::enqueue_assets();
        }
    }

    /**
     * بارگذاری Assetهای مستقل پنل.
     */
    private static function enqueue_assets(): void {
        if (
            ! defined( 'GFCB_PATH' )
            || ! defined( 'GFCB_URL' )
        ) {
            return;
        }

        $version = defined( 'GFCB_VERSION' )
            ? GFCB_VERSION
            : null;

        wp_enqueue_style( 'dashicons' );

        $css_relative_path = 'assets/css/gfcb-account.css';

        if ( file_exists( GFCB_PATH . $css_relative_path ) ) {
            wp_enqueue_style(
                'gfcb-account',
                GFCB_URL . $css_relative_path,
                [ 'gfcb-front', 'dashicons' ],
                $version
            );
        }

        /*
         * انتخابگر شمسی مشترک مدیریت و پنل مشتری.
         *
         * منطق Date Picker و CSS آن باید فقط در این دو فایل مشترک
         * نگهداری شوند و از فایل‌های admin.js و admin-form.css حذف شوند.
         */
        $jalali_style = 'assets/css/gfcb-jalali-datepicker.css';
        $jalali_script = 'assets/js/gfcb-jalali-datepicker.js';

        if (
            is_user_logged_in()
            && file_exists(
                GFCB_PATH . $jalali_style
            )
        ) {
            wp_enqueue_style(
                'gfcb-jalali-datepicker',
                GFCB_URL . $jalali_style,
                [
                    'gfcb-account',
                ],
                $version
            );
        }

        if (
            is_user_logged_in()
            && file_exists(
                GFCB_PATH . $jalali_script
            )
        ) {
            wp_enqueue_script(
                'gfcb-jalali-datepicker',
                GFCB_URL . $jalali_script,
                [
                    'jquery',
                ],
                $version,
                true
            );
        }

        if ( is_user_logged_in() ) {
            $security_script = 'assets/js/gfcb-account-security.js';

            if ( file_exists( GFCB_PATH . $security_script ) ) {
                wp_enqueue_script(
                    'gfcb-account-security',
                    GFCB_URL . $security_script,
                    [ 'jquery' ],
                    $version,
                    true
                );

                wp_localize_script(
                    'gfcb-account-security',
                    'gfcbAccountSecurity',
                    [
                        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                        'nonce' => class_exists( 'GFCB_Account_Security' )
                            ? GFCB_Account_Security::nonce()
                            : '',
                        'passwordNonce' => wp_create_nonce(
                            'gfcb_change_password'
                        ),
                    ]
                );
            }



            return;
        }

        $js_relative_path = 'assets/js/gfcb-account-auth.js';

        if ( ! file_exists( GFCB_PATH . $js_relative_path ) ) {
            return;
        }

        wp_enqueue_script(
            'gfcb-account-auth',
            GFCB_URL . $js_relative_path,
            [],
            $version,
            true
        );

        wp_localize_script(
            'gfcb-account-auth',
            'gfcbAccountAuth',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce' => class_exists( 'GFCB_Account_Auth' )
                    ? GFCB_Account_Auth::nonce()
                    : '',
                'accountUrl' => self::account_url(),
                'otpLoginEnabled' => class_exists(
                    'GFCB_Account_Settings'
                )
                    ? GFCB_Account_Settings::otp_login_enabled()
                    : true,
                'passwordLoginEnabled' => class_exists(
                    'GFCB_Account_Settings'
                )
                    ? GFCB_Account_Settings::password_login_enabled()
                    : true,
                'defaultLoginMethod' => class_exists(
                    'GFCB_Account_Settings'
                )
                    ? GFCB_Account_Settings::default_login_method()
                    : 'otp',
                'invalidResponseMessage' => __(
                    'پاسخ نامعتبر از سرور دریافت شد.',
                    'gfcb'
                ),
                'invalidMobileMessage' => __(
                    'شماره همراه معتبر نیست.',
                    'gfcb'
                ),
                'invalidCodeMessage' => __(
                    'کد شش‌رقمی را کامل وارد کنید.',
                    'gfcb'
                ),
                'sendErrorMessage' => __(
                    'ارسال کد انجام نشد. دوباره تلاش کنید.',
                    'gfcb'
                ),
                'verifyErrorMessage' => __(
                    'کد واردشده نادرست یا منقضی شده است.',
                    'gfcb'
                ),
                'requiredLoginMessage' => __(
                    'شماره همراه یا ایمیل و رمز عبور را وارد کنید.',
                    'gfcb'
                ),
                'passwordErrorMessage' => __(
                    'اطلاعات ورود صحیح نیست.',
                    'gfcb'
                ),
                'registrationRequiredMessage' => __(
                    'تمام اطلاعات ثبت‌نام را کامل وارد کنید.',
                    'gfcb'
                ),
                'registrationPasswordMessage' => __(
                    'رمز عبور باید حداقل ۸ کاراکتر باشد.',
                    'gfcb'
                ),
                'registrationPasswordMismatchMessage' => __(
                    'رمز عبور و تکرار آن یکسان نیستند.',
                    'gfcb'
                ),
                'registrationSendErrorMessage' => __(
                    'ارسال کد ثبت‌نام انجام نشد.',
                    'gfcb'
                ),
                'registrationVerifyErrorMessage' => __(
                    'تکمیل ثبت‌نام انجام نشد.',
                    'gfcb'
                ),
                'passwordResetIdentifierMessage' => __(
                    'شماره همراه یا ایمیل را وارد کنید.',
                    'gfcb'
                ),
                'passwordResetSendErrorMessage' => __(
                    'شروع بازیابی رمز انجام نشد.',
                    'gfcb'
                ),
                'passwordResetPasswordMessage' => __(
                    'رمز جدید باید حداقل ۸ کاراکتر باشد.',
                    'gfcb'
                ),
                'passwordResetMismatchMessage' => __(
                    'رمز جدید و تکرار آن یکسان نیستند.',
                    'gfcb'
                ),
                'passwordResetCompleteErrorMessage' => __(
                    'تغییر رمز عبور انجام نشد.',
                    'gfcb'
                ),
            ]
        );
    }

    /**
     * خروجی Shortcode.
     */
    public static function render( $atts = [] ): string {
        /*
         * نتیجه پرداخت باید قبل از فرم ورود یا پنل حساب نمایش داده شود.
         * کنترل دسترسی همچنان داخل شورت‌کد نتیجه انجام می‌شود.
         */
        if (
            ! empty( $_GET['gfcb_result'] )
            && class_exists( 'GFCB_Result_Shortcode' )
        ) {
            return GFCB_Result_Shortcode::render( [] );
        }

        /*
         * پیگیری مهمان نیز داخل صفحه حساب انجام می‌شود و دیگر نیازی
         * به صفحه قدیمی my-reservations نیست.
         */
        if (
            ! is_user_logged_in()
            && ! empty( $_GET['gfcb_track'] )
        ) {
            return do_shortcode(
                '[gfcb_my_reservations]'
            );
        }

        if ( ! is_user_logged_in() ) {
            if ( self::is_auth_request() ) {
                return self::render_guest();
            }

            return '<p><a class="gfcb-account-button gfcb-account-button-primary" href="'
                . esc_url( self::auth_url() )
                . '">ورود یا ایجاد حساب</a></p>';
        }
        

        $user_id = get_current_user_id();

        if ( $user_id <= 0 ) {
            return self::render_guest();
        }

        $notice = '';

        if (
            isset( $_SERVER['REQUEST_METHOD'] )
            && strtoupper(
                sanitize_text_field(
                    wp_unslash(
                        $_SERVER['REQUEST_METHOD']
                    )
                )
            ) === 'POST'
            && isset( $_POST['gfcb_account_profile_action'] )
        ) {
            $notice = self::handle_profile_save(
                $user_id
            );
        }

        $section = self::requested_section();

        if ( $section === 'profile' ) {
            $content = self::render_profile(
                $user_id
            );
        } elseif ( $section === 'reservations' ) {
            $content = self::render_reservations();
        } elseif (
            $section === 'tickets'
            && class_exists( 'GFCB_Account_Tickets' )
        ) {
            $content = GFCB_Account_Tickets::render(
                $user_id
            );
        } elseif (
            $section === 'wallet'
            && class_exists( 'GFCB_Account_Wallet' )
        ) {
            $content = GFCB_Account_Wallet::render(
                $user_id
            );
        } elseif (
            in_array(
                $section,
                [ 'credits', 'coupons' ],
                true
            )
            && class_exists( 'GFCB_Account_Credits' )
        ) {
            $raw_benefit = $_GET['gfcb_benefit']
                ?? 'credits';

            $benefit = $section === 'coupons'
                ? 'coupons'
                : (
                    is_string( $raw_benefit )
                        ? sanitize_key(
                            wp_unslash( $raw_benefit )
                        )
                        : 'credits'
                );

            $content = GFCB_Account_Credits::render(
                $user_id,
                $benefit
            );

            $section = 'credits';
        } elseif (
            $section === 'notifications'
            && class_exists( 'GFCB_Account_Notifications' )
        ) {
            $content = GFCB_Account_Notifications::render(
                $user_id
            );
        } elseif (
            $section === 'security'
            && class_exists( 'GFCB_Account_Security' )
        ) {
            $content = GFCB_Account_Security::render(
                $user_id
            );
        } else {
            $content = self::render_dashboard_compact(
                $user_id
            );
        }

        return self::render_shell(
            $user_id,
            $section,
            $notice . $content
        );
    }

    /**
     * نمایش حالت مهمان.
     *
     * در مرحله احراز هویت، فرم اختصاصی ورود و ثبت‌نام جایگزین
     * لینک‌های استاندارد وردپرس خواهد شد.
     */
    private static function render_guest(): string {
        $registration_enabled = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::registration_enabled()
            : (bool) get_option(
                'users_can_register'
            );

        ob_start();
        ?>
        <section
            class="gfcb-account-auth"
            dir="rtl"
            data-gfcb-account-auth
        >
            <div class="gfcb-account-auth-card">
                <?php
                $logo_id = absint(
                    get_theme_mod( 'custom_logo', 0 )
                );

                if ( $logo_id <= 0 ) {
                    $email_template = GFCB_Email_Template::settings();

                    $logo_id = absint(
                        $email_template['logo_id'] ?? 0
                    );
                }

                if ( $logo_id <= 0 ) {
                    $logo_id = absint(
                        get_option( 'site_icon', 0 )
                    );
                }

                $logo = $logo_id > 0
                    ? wp_get_attachment_image(
                        $logo_id,
                        'medium',
                        false,
                        [
                            'loading' => 'eager',
                        ]
                    )
                    : '';
                ?>

                <div class="gfcb-account-auth-icon" aria-hidden="true">
                    <?php if ( $logo !== '' ) : ?>
                        <?php echo $logo; ?>
                    <?php else : ?>
                        <span class="dashicons dashicons-lock"></span>
                    <?php endif; ?>
                </div>

                <a
                    class="gfcb-account-auth-site"
                    href="<?php echo esc_url( home_url( '/' ) ); ?>"
                >
                    <?php echo esc_html( get_bloginfo( 'name' ) ); ?>
                </a>

                <h2 data-gfcb-auth-title>ورود یا ثبت‌نام</h2>

                <p
                    class="gfcb-account-auth-description"
                    data-gfcb-auth-description
                >
                    شماره همراه یا ایمیل حساب خود را وارد کنید.
                </p>

                <button
                    type="button"
                    class="gfcb-account-auth-forgot"
                    data-gfcb-start-over
                    hidden
                >
                    تغییر شماره یا ایمیل
                </button>

                <div
                    class="gfcb-account-auth-message"
                    data-gfcb-auth-message
                    role="status"
                    aria-live="polite"
                    hidden
                ></div>

                <div
                    class="gfcb-account-auth-tabs"
                    data-gfcb-login-methods
                    role="tablist"
                    aria-label="روش ورود"
                    hidden
                >
                    <button
                        type="button"
                        class="gfcb-account-auth-tab is-active"
                        data-gfcb-auth-tab="otp"
                        role="tab"
                        aria-selected="true"
                    >
                        <span class="dashicons dashicons-smartphone"></span>
                        کد پیامکی
                    </button>

                    <button
                        type="button"
                        class="gfcb-account-auth-tab"
                        data-gfcb-auth-tab="password"
                        role="tab"
                        aria-selected="false"
                    >
                        <span class="dashicons dashicons-admin-network"></span>
                        رمز عبور
                    </button>
                </div>

                <div
                    class="gfcb-account-auth-panel"
                    data-gfcb-auth-panel="otp"
                    role="tabpanel"
                >
                    <form
                        class="gfcb-account-auth-form"
                        data-gfcb-mobile-form
                        novalidate
                    >
                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php echo esc_html__( 'شماره همراه یا ایمیل', 'gfcb' ); ?>
                            </span>

                            <input
                                type="text"
                                name="mobile"
                                data-gfcb-mobile-input
                                inputmode="text"
                                autocomplete="username"
                                autocapitalize="none"
                                spellcheck="false"
                                dir="ltr"
                                maxlength="190"
                                placeholder="09123456789 / name@example.com"
                                required
                            >
                        </label>

                        <button
                            type="submit"
                            class="gfcb-account-button gfcb-account-button-primary"
                        >
                            <span class="gfcb-account-button-text">
                                <?php echo esc_html__( 'ورود / ثبت‌نام', 'gfcb' ); ?>
                            </span>
                            <span class="gfcb-account-button-spinner" aria-hidden="true"></span>
                        </button>
                    </form>

                    <form
                        class="gfcb-account-auth-form"
                        data-gfcb-verify-form
                        novalidate
                        hidden
                    >
                        <input
                            type="hidden"
                            name="token"
                            data-gfcb-token-input
                            value=""
                        >

                        <div class="gfcb-account-auth-sent">
                            <?php echo esc_html__( 'کد ورود به شماره', 'gfcb' ); ?>
                            <strong data-gfcb-masked-output></strong>
                            <?php echo esc_html__( 'ارسال شد.', 'gfcb' ); ?>
                        </div>

                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php echo esc_html__( 'کد تأیید شش‌رقمی', 'gfcb' ); ?>
                            </span>

                            <input
                                type="text"
                                name="code"
                                data-gfcb-code-input
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                dir="ltr"
                                maxlength="6"
                                placeholder="------"
                                required
                            >
                        </label>

                        <button
                            type="submit"
                            class="gfcb-account-button gfcb-account-button-primary"
                        >
                            <span class="gfcb-account-button-text">
                                <?php echo esc_html__( 'تأیید و ورود', 'gfcb' ); ?>
                            </span>
                            <span class="gfcb-account-button-spinner" aria-hidden="true"></span>
                        </button>

                        <div class="gfcb-account-auth-secondary-actions">
                            <button
                                type="button"
                                class="gfcb-account-auth-link"
                                data-gfcb-resend
                                disabled
                            >
                                <?php echo esc_html__( 'ارسال دوباره کد', 'gfcb' ); ?>
                                <span data-gfcb-countdown></span>
                            </button>

                            <button
                                type="button"
                                class="gfcb-account-auth-link"
                                data-gfcb-change-mobile
                            >
                                <?php echo esc_html__( 'تغییر شماره همراه', 'gfcb' ); ?>
                            </button>
                        </div>
                    </form>
                </div>

                <div
                    class="gfcb-account-auth-panel"
                    data-gfcb-auth-panel="password"
                    role="tabpanel"
                    hidden
                >
                    <form
                        class="gfcb-account-auth-form"
                        data-gfcb-password-form
                        novalidate
                    >
                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php
                                echo esc_html__(
                                    'شماره همراه یا ایمیل حساب',
                                    'gfcb'
                                );
                                ?>
                            </span>

                            <input
                                type="text"
                                name="identifier"
                                autocomplete="username"
                                dir="ltr"
                                required
                            >
                        </label>

                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php echo esc_html__( 'رمز عبور', 'gfcb' ); ?>
                            </span>

                            <input
                                type="password"
                                name="password"
                                autocomplete="current-password"
                                dir="ltr"
                                required
                            >
                        </label>

                        <label class="gfcb-account-auth-remember">
                            <input
                                type="checkbox"
                                name="remember"
                                value="1"
                            >
                            <span>
                                <?php echo esc_html__( 'مرا به خاطر بسپار', 'gfcb' ); ?>
                            </span>
                        </label>

                        <button
                            type="submit"
                            class="gfcb-account-button gfcb-account-button-primary"
                        >
                            <span class="gfcb-account-button-text">
                                <?php echo esc_html__( 'ورود با رمز عبور', 'gfcb' ); ?>
                            </span>
                            <span class="gfcb-account-button-spinner" aria-hidden="true"></span>
                        </button>
                    </form>

                    <button
                        type="button"
                        class="gfcb-account-auth-forgot"
                        data-gfcb-open-password-reset
                    >
                        <?php echo esc_html__( 'رمز عبور را فراموش کرده‌اید؟', 'gfcb' ); ?>
                    </button>
                </div>

                <div
                    class="gfcb-account-auth-panel"
                    data-gfcb-auth-panel="password-reset"
                    role="tabpanel"
                    hidden
                >
                    <div class="gfcb-account-auth-panel-head">
                        <button
                            type="button"
                            class="gfcb-account-auth-back"
                            data-gfcb-close-password-reset
                            aria-label="<?php echo esc_attr__( 'بازگشت به ورود', 'gfcb' ); ?>"
                        >
                            <span class="dashicons dashicons-arrow-right-alt2"></span>
                        </button>

                        <div>
                            <strong>
                                <?php echo esc_html__( 'بازیابی رمز عبور', 'gfcb' ); ?>
                            </strong>
                            <small>
                                <?php
                                echo esc_html__(
                                    'شماره همراه یا ایمیل حساب را وارد کنید.',
                                    'gfcb'
                                );
                                ?>
                            </small>
                        </div>
                    </div>

                    <form
                        class="gfcb-account-auth-form"
                        data-gfcb-password-reset-request
                        novalidate
                    >
                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php echo esc_html__( 'شماره همراه یا ایمیل', 'gfcb' ); ?>
                            </span>

                            <input
                                type="text"
                                name="identifier"
                                data-gfcb-password-reset-identifier
                                autocomplete="username"
                                dir="ltr"
                                required
                            >
                        </label>

                        <button
                            type="submit"
                            class="gfcb-account-button gfcb-account-button-primary"
                        >
                            <span class="gfcb-account-button-text">
                                <?php echo esc_html__( 'ادامه بازیابی', 'gfcb' ); ?>
                            </span>
                            <span class="gfcb-account-button-spinner" aria-hidden="true"></span>
                        </button>
                    </form>

                    <form
                        class="gfcb-account-auth-form"
                        data-gfcb-password-reset-complete
                        novalidate
                        hidden
                    >
                        <input
                            type="hidden"
                            name="token"
                            data-gfcb-password-reset-token
                            value=""
                        >

                        <div class="gfcb-account-auth-sent">
                            <?php echo esc_html__( 'کد بازیابی به شماره', 'gfcb' ); ?>
                            <strong data-gfcb-password-reset-masked></strong>
                            <?php echo esc_html__( 'ارسال شد.', 'gfcb' ); ?>
                        </div>

                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php echo esc_html__( 'کد تأیید شش‌رقمی', 'gfcb' ); ?>
                            </span>

                            <input
                                type="text"
                                name="code"
                                data-gfcb-password-reset-code
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                maxlength="6"
                                placeholder="------"
                                dir="ltr"
                                required
                            >
                        </label>

                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php echo esc_html__( 'رمز عبور جدید', 'gfcb' ); ?>
                            </span>

                            <input
                                type="password"
                                name="password"
                                data-gfcb-password-reset-password
                                autocomplete="new-password"
                                minlength="8"
                                dir="ltr"
                                required
                            >
                        </label>

                        <label class="gfcb-account-auth-field">
                            <span>
                                <?php echo esc_html__( 'تکرار رمز عبور جدید', 'gfcb' ); ?>
                            </span>

                            <input
                                type="password"
                                name="password_confirm"
                                data-gfcb-password-reset-confirm
                                autocomplete="new-password"
                                minlength="8"
                                dir="ltr"
                                required
                            >
                        </label>

                        <button
                            type="submit"
                            class="gfcb-account-button gfcb-account-button-primary"
                        >
                            <span class="gfcb-account-button-text">
                                <?php echo esc_html__( 'تغییر رمز و ورود', 'gfcb' ); ?>
                            </span>
                            <span class="gfcb-account-button-spinner" aria-hidden="true"></span>
                        </button>

                        <div class="gfcb-account-auth-secondary-actions">
                            <button
                                type="button"
                                class="gfcb-account-auth-link"
                                data-gfcb-password-reset-resend
                                disabled
                            >
                                <?php echo esc_html__( 'ارسال دوباره کد', 'gfcb' ); ?>
                                <span data-gfcb-password-reset-countdown></span>
                            </button>

                            <button
                                type="button"
                                class="gfcb-account-auth-link"
                                data-gfcb-password-reset-edit
                            >
                                <?php echo esc_html__( 'تغییر شماره یا ایمیل', 'gfcb' ); ?>
                            </button>
                        </div>
                    </form>

                    <div
                        class="gfcb-account-auth-email-result"
                        data-gfcb-password-reset-email-result
                        hidden
                    >
                        <span class="dashicons dashicons-email-alt"></span>

                        <p>
                            <?php
                            echo esc_html__(
                                'اگر حساب فعالی با این ایمیل وجود داشته باشد، راهنمای بازیابی برای شما ارسال شده است.',
                                'gfcb'
                            );
                            ?>
                        </p>

                        <button
                            type="button"
                            class="gfcb-account-button gfcb-account-button-secondary"
                            data-gfcb-password-reset-back-login
                        >
                            <?php echo esc_html__( 'بازگشت به ورود', 'gfcb' ); ?>
                        </button>
                    </div>
                </div>

                <?php if ( $registration_enabled ) : ?>
                    <div
                        class="gfcb-account-auth-panel"
                        data-gfcb-auth-panel="register"
                        role="tabpanel"
                        hidden
                    >
                        <form
                            class="gfcb-account-auth-form"
                            data-gfcb-registration-form
                            novalidate
                        >
                            <div class="gfcb-account-register-grid">
                                <label class="gfcb-account-auth-field">
                                    <span>
                                        <?php echo esc_html__( 'نام', 'gfcb' ); ?>
                                    </span>

                                    <input
                                        type="text"
                                        name="first_name"
                                        autocomplete="given-name"
                                        maxlength="100"
                                        required
                                    >
                                </label>

                                <label class="gfcb-account-auth-field">
                                    <span>
                                        <?php echo esc_html__( 'نام خانوادگی', 'gfcb' ); ?>
                                    </span>

                                    <input
                                        type="text"
                                        name="last_name"
                                        autocomplete="family-name"
                                        maxlength="100"
                                        required
                                    >
                                </label>

                                <label class="gfcb-account-auth-field">
                                    <span>
                                        <?php echo esc_html__( 'شماره همراه', 'gfcb' ); ?>
                                    </span>

                                    <input
                                        type="tel"
                                        name="mobile"
                                        autocomplete="tel"
                                        inputmode="numeric"
                                        maxlength="11"
                                        placeholder="09123456789"
                                        dir="ltr"
                                        required
                                    >
                                </label>

                                <label class="gfcb-account-auth-field">
                                    <span>
                                        <?php echo esc_html__( 'ایمیل', 'gfcb' ); ?>
                                    </span>

                                    <input
                                        type="email"
                                        name="email"
                                        autocomplete="email"
                                        maxlength="190"
                                        dir="ltr"
                                        required
                                    >
                                </label>

                                <label class="gfcb-account-auth-field">
                                    <span>
                                        <?php echo esc_html__( 'رمز عبور', 'gfcb' ); ?>
                                    </span>

                                    <input
                                        type="password"
                                        name="password"
                                        autocomplete="new-password"
                                        minlength="8"
                                        dir="ltr"
                                        required
                                    >
                                </label>

                                <label class="gfcb-account-auth-field">
                                    <span>
                                        <?php echo esc_html__( 'تکرار رمز عبور', 'gfcb' ); ?>
                                    </span>

                                    <input
                                        type="password"
                                        name="password_confirm"
                                        autocomplete="new-password"
                                        minlength="8"
                                        dir="ltr"
                                        required
                                    >
                                </label>
                            </div>

                            <button
                                type="submit"
                                class="gfcb-account-button gfcb-account-button-primary"
                            >
                                <span class="gfcb-account-button-text">
                                    <?php echo esc_html__( 'ارسال کد ثبت‌نام', 'gfcb' ); ?>
                                </span>
                                <span class="gfcb-account-button-spinner" aria-hidden="true"></span>
                            </button>
                        </form>

                        <form
                            class="gfcb-account-auth-form"
                            data-gfcb-registration-verify-form
                            novalidate
                            hidden
                        >
                            <input
                                type="hidden"
                                name="token"
                                data-gfcb-registration-token
                                value=""
                            >

                            <div class="gfcb-account-auth-sent">
                                <?php echo esc_html__( 'کد ثبت‌نام به شماره', 'gfcb' ); ?>
                                <strong data-gfcb-registration-masked></strong>
                                <?php echo esc_html__( 'ارسال شد.', 'gfcb' ); ?>
                            </div>

                            <label class="gfcb-account-auth-field">
                                <span>
                                    <?php echo esc_html__( 'کد تأیید شش‌رقمی', 'gfcb' ); ?>
                                </span>

                                <input
                                    type="text"
                                    name="code"
                                    data-gfcb-registration-code
                                    inputmode="numeric"
                                    autocomplete="one-time-code"
                                    maxlength="6"
                                    placeholder="------"
                                    dir="ltr"
                                    required
                                >
                            </label>

                            <button
                                type="submit"
                                class="gfcb-account-button gfcb-account-button-primary"
                            >
                                <span class="gfcb-account-button-text">
                                    <?php echo esc_html__( 'تأیید و ایجاد حساب', 'gfcb' ); ?>
                                </span>
                                <span class="gfcb-account-button-spinner" aria-hidden="true"></span>
                            </button>

                            <div class="gfcb-account-auth-secondary-actions">
                                <button
                                    type="button"
                                    class="gfcb-account-auth-link"
                                    data-gfcb-registration-resend
                                    disabled
                                >
                                    <?php echo esc_html__( 'ارسال دوباره کد', 'gfcb' ); ?>
                                    <span data-gfcb-registration-countdown></span>
                                </button>

                                <button
                                    type="button"
                                    class="gfcb-account-auth-link"
                                    data-gfcb-registration-edit
                                >
                                    <?php echo esc_html__( 'ویرایش اطلاعات', 'gfcb' ); ?>
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * پوسته مشترک پنل.
     */
    private static function render_shell(
        int $user_id,
        string $section,
        string $content
    ): string {
        $user = get_userdata( $user_id );

        if ( ! $user ) {
            return self::render_guest();
        }

        $first_name = trim(
            (string) get_user_meta(
                $user_id,
                'first_name',
                true
            )
        );

        $last_name = trim(
            (string) get_user_meta(
                $user_id,
                'last_name',
                true
            )
        );

        $display_name = trim(
            $first_name
            . ' '
            . $last_name
        );

        if ( $display_name === '' ) {
            $display_name = trim(
                (string) $user->display_name
            );
        }

        if ( $display_name === '' ) {
            $display_name = (string) $user->user_login;
        }

        $avatar_initial_parts = [];

        if ( $first_name !== '' ) {
            $avatar_initial_parts[] = mb_substr(
                $first_name,
                0,
                1
            );
        }

        if ( $last_name !== '' ) {
            $avatar_initial_parts[] = mb_substr(
                $last_name,
                0,
                1
            );
        }

        $avatar_initials = implode(
            '‌',
            $avatar_initial_parts
        );

        if ( $avatar_initials === '' ) {
            $avatar_initials = mb_substr(
                $display_name,
                0,
                2
            );
        }

        $logout_url = wp_logout_url(
            self::account_url()
        );

        ob_start();
        ?>
        <section class="gfcb-account" dir="rtl">
            <aside class="gfcb-account-sidebar">
                <?php
                $notifications_enabled = class_exists(
                    'GFCB_User_Notifications'
                ) && (
                    ! class_exists(
                        'GFCB_Account_Settings'
                    )
                    || GFCB_Account_Settings::module_enabled(
                        'notifications'
                    )
                );

                $unread_notifications = $notifications_enabled
                    ? GFCB_User_Notifications::count(
                        $user_id,
                        true
                    )
                    : 0;

                $notification_label = $unread_notifications > 0
                    ? sprintf(
                        __( 'اعلان‌ها؛ %s خوانده‌نشده', 'gfcb' ),
                        number_format_i18n(
                            $unread_notifications
                        )
                    )
                    : __( 'اعلان‌ها', 'gfcb' );
                ?>

                <div class="gfcb-account-user">
                    <div
                        class="gfcb-account-avatar gfcb-account-avatar-initials"
                        aria-label="<?php echo esc_attr( $display_name ); ?>"
                    >
                        <span>
                            <?php echo esc_html( $avatar_initials ); ?>
                        </span>
                    </div>

                    <div class="gfcb-account-user-meta">
                        <strong>
                            <?php echo esc_html( $display_name ); ?>
                        </strong>

                        <span>
                            <?php echo esc_html( (string) $user->user_email ); ?>
                        </span>
                    </div>

                    <?php if ( $notifications_enabled ) : ?>
                        <a
                            class="gfcb-account-notification-bell<?php echo $section === 'notifications' ? ' is-active' : ''; ?>"
                            href="<?php echo esc_url( self::account_url( 'notifications' ) ); ?>"
                            aria-label="<?php echo esc_attr( $notification_label ); ?>"
                            title="<?php echo esc_attr( $notification_label ); ?>"
                            <?php if ( $section === 'notifications' ) : ?>
                                aria-current="page"
                            <?php endif; ?>
                        >
                            <span
                                class="dashicons dashicons-bell"
                                aria-hidden="true"
                            ></span>

                            <?php if ( $unread_notifications > 0 ) : ?>
                                <span
                                    class="gfcb-account-notification-badge"
                                    aria-hidden="true"
                                >
                                    <?php
                                    echo esc_html(
                                        $unread_notifications > 99
                                            ? '99+'
                                            : number_format_i18n(
                                                $unread_notifications
                                            )
                                    );
                                    ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                </div>

                <nav
                    class="gfcb-account-nav"
                    aria-label="<?php echo esc_attr__( 'منوی حساب کاربری', 'gfcb' ); ?>"
                >
                    <?php
                    echo self::render_nav_item(
                        'dashboard',
                        __( 'داشبورد', 'gfcb' ),
                        'dashicons-dashboard',
                        $section
                    );

                    echo self::render_nav_item(
                        'profile',
                        __( 'اطلاعات شخصی', 'gfcb' ),
                        'dashicons-admin-users',
                        $section
                    );

                    echo self::render_nav_item(
                        'security',
                        __( 'امنیت حساب', 'gfcb' ),
                        'dashicons-lock',
                        $section
                    );

                    echo self::render_nav_item(
                        'reservations',
                        __( 'رزروهای من', 'gfcb' ),
                        'dashicons-calendar-alt',
                        $section
                    );

                    echo self::render_nav_item(
                        'tickets',
                        __( 'پشتیبانی', 'gfcb' ),
                        'dashicons-sos',
                        $section
                    );
                    echo self::render_nav_item(
                        'wallet',
                        __( 'کیف پول', 'gfcb' ),
                        'dashicons-money-alt',
                        $section
                    );

                    echo self::render_nav_item(
                        'credits',
                        __( 'اعتبار و کوپن', 'gfcb' ),
                        'dashicons-awards',
                        $section
                    );

                    /*
                     * دسترسی اعلان‌ها و تعداد خوانده‌نشده‌ها
                     * در سربرگ کاربر، کنار آواتار نمایش داده می‌شود.
                     */

                    ?>

                    <a
                        class="gfcb-account-nav-item gfcb-account-nav-logout"
                        href="<?php echo esc_url( $logout_url ); ?>"
                    >
                        <span
                            class="dashicons dashicons-exit"
                            aria-hidden="true"
                        ></span>
                        <span><?php echo esc_html__( 'خروج از حساب', 'gfcb' ); ?></span>
                    </a>
                </nav>
            </aside>

            <main class="gfcb-account-content">
                <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </main>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * یک گزینه منوی پنل.
     */
    private static function render_nav_item(
        string $target,
        string $label,
        string $icon,
        string $current
    ): string {
        $classes = [
            'gfcb-account-nav-item',
        ];

        if ( $target === $current ) {
            $classes[] = 'is-active';
        }

        return sprintf(
            '<a class="%1$s" href="%2$s"%3$s>'
                . '<span class="dashicons %4$s" aria-hidden="true"></span>'
                . '<span>%5$s</span>'
                . '</a>',
            esc_attr( implode( ' ', $classes ) ),
            esc_url( self::account_url( $target ) ),
            $target === $current
                ? ' aria-current="page"'
                : '',
            esc_attr( $icon ),
            esc_html( $label )
        );
    }
    
    
    /**
     * Dashboard اصلی و فعال پنل مشتری.
     *
     * شامل نزدیک‌ترین رزرو، موجودی کیف پول، آخرین سفارش‌ها،
     * تیکت‌ها و درخواست‌های برداشت است.
     */
    private static function render_dashboard_compact(
        int $user_id
    ): string {
        $reservations = GFCB_Reservation::query(
            [
                'user_id' => $user_id,
                'limit'   => 10,
                'offset'  => 0,
                'orderby' => 'id',
                'order'   => 'DESC',
            ]
        );

        $tickets = class_exists( 'GFCB_Tickets' )
            ? GFCB_Tickets::query(
                [
                    'user_id' => $user_id,
                    'limit'   => 5,
                    'offset'  => 0,
                ]
            )
            : [];

        $wallet_balance = class_exists( 'GFCB_Wallet' )
            ? GFCB_Wallet::balance(
                $user_id
            )
            : [
                'available'    => 0,
                'withdrawable' => 0,
                'held'         => 0,
            ];

        $recent_withdrawals = class_exists( 'GFCB_Wallet' )
            ? GFCB_Wallet::withdrawals(
                [
                    'user_id' => $user_id,
                    'limit'   => 3,
                    'offset'  => 0,
                ]
            )
            : [];

        $today = current_time(
            'Y-m-d'
        );

        $nearest_reservation = null;

        foreach ( $reservations as $reservation ) {
            $first_date = (string) (
                $reservation->first_reservation_date
                ?? ''
            );

            if (
                $first_date === ''
                || $first_date < $today
                || ! GFCB_Order_Status::holds_inventory(
                    (string) $reservation->status
                )
            ) {
                continue;
            }

            if (
                ! $nearest_reservation
                || $first_date
                    < (string) $nearest_reservation->first_reservation_date
            ) {
                $nearest_reservation = $reservation;
            }
        }

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'حساب کاربری', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'داشبورد من', 'gfcb' ); ?></h1>

                <p>
                    <?php echo esc_html__( 'آخرین سفارش‌ها و درخواست‌های پشتیبانی شما.', 'gfcb' ); ?>
                </p>
            </div>
        </div>

        <?php if ( $nearest_reservation ) : ?>
            <?php
            $nearest_calendar = GFCB_DB::get_calendar(
                (int) $nearest_reservation->calendar_id
            );

            $nearest_url = self::account_url(
                'reservations',
                [
                    'gfcb_view' => (int) $nearest_reservation->id,
                ]
            );
            ?>

            <a
                class="gfcb-account-nearest-card"
                href="<?php echo esc_url( $nearest_url ); ?>"
            >
                <span class="dashicons dashicons-calendar-alt"></span>

                <div>
                    <small><?php echo esc_html__( 'نزدیک‌ترین رزرو', 'gfcb' ); ?></small>

                    <strong>
                        <?php
                        echo esc_html(
                            $nearest_calendar
                                ? (string) $nearest_calendar->name
                                : 'رزرو #' . (int) $nearest_reservation->id
                        );
                        ?>
                    </strong>

                    <time>
                        <?php
                        echo esc_html(
                            GFCB_Account_Date::date(
                                (string) $nearest_reservation->first_reservation_date
                            )
                        );
                        ?>
                    </time>
                </div>

                <em><?php echo esc_html__( 'مشاهده جزئیات', 'gfcb' ); ?></em>
            </a>
        <?php endif; ?>

        <a
            class="gfcb-dashboard-wallet-balance-card"
            href="<?php echo esc_url( self::account_url( 'wallet' ) ); ?>"
        >
            <span class="dashicons dashicons-money-alt"></span>

            <div>
                <small><?php echo esc_html__( 'موجودی قابل استفاده کیف پول', 'gfcb' ); ?></small>

                <strong>
                    <?php
                    echo esc_html(
                        number_format_i18n(
                            (float) (
                                $wallet_balance['available']
                                ?? 0
                            )
                        )
                    );
                    ?>
                    تومان
                </strong>
            </div>

            <em><?php echo esc_html__( 'مشاهده کیف پول', 'gfcb' ); ?></em>
        </a>

        <div class="gfcb-account-dashboard-simple">
            <section class="gfcb-account-panel">
                <div class="gfcb-account-panel-head">
                    <div>
                        <h2><?php echo esc_html__( 'آخرین سفارش‌ها', 'gfcb' ); ?></h2>
                        <p><?php echo esc_html__( 'رزروهای ثبت‌شده در حساب شما.', 'gfcb' ); ?></p>
                    </div>

                    <a href="<?php echo esc_url( self::account_url( 'reservations' ) ); ?>">
                        <?php echo esc_html__( 'مشاهده همه', 'gfcb' ); ?>
                    </a>
                </div>

                <?php echo self::render_recent_reservations( $reservations ); ?>
            </section>

            <section class="gfcb-account-panel gfcb-dashboard-support-panel">
                <div class="gfcb-dashboard-support-section">
                    <div class="gfcb-dashboard-support-section-head">
                        <span
                            class="dashicons dashicons-sos"
                            aria-hidden="true"
                        ></span>

                        <div>
                            <strong><?php echo esc_html__( 'تیکت‌های پشتیبانی', 'gfcb' ); ?></strong>
                            <small><?php echo esc_html__( 'آخرین مکالمه‌ها و پاسخ‌ها', 'gfcb' ); ?></small>
                        </div>

                        <a href="<?php echo esc_url( self::account_url( 'tickets' ) ); ?>">
                            <?php echo esc_html__( 'مشاهده همه تیکت‌ها', 'gfcb' ); ?>
                        </a>
                    </div>

                    <?php if ( empty( $tickets ) ) : ?>
                        <div class="gfcb-account-empty is-compact">
                            <span class="dashicons dashicons-sos"></span>
                            <p><?php echo esc_html__( 'هنوز تیکتی ثبت نشده است.', 'gfcb' ); ?></p>
                        </div>
                    <?php else : ?>
                        <div class="gfcb-account-dashboard-ticket-list">
                            <?php foreach ( $tickets as $ticket ) : ?>
                                <a
                                    href="<?php
                                    echo esc_url(
                                        self::account_url(
                                            'tickets',
                                            [
                                                'gfcb_ticket_view' => (int) $ticket->id,
                                            ]
                                        )
                                    );
                                    ?>"
                                >
                                    <span
                                        class="dashicons dashicons-sos"
                                        aria-hidden="true"
                                    ></span>

                                <strong title="<?php echo esc_attr( GFCB_Tickets::normalize_subject( (string) $ticket->subject, GFCB_Tickets::request_context( $ticket ) ) ); ?>">
                                    <?php echo esc_html( GFCB_Tickets::normalize_subject( (string) $ticket->subject, GFCB_Tickets::request_context( $ticket ) ) ); ?>
                                    </strong>

                                    <small
                                        dir="ltr"
                                        title="<?php echo esc_attr( (string) $ticket->ticket_number ); ?>"
                                    >
                                        <?php echo esc_html( (string) $ticket->ticket_number ); ?>
                                    </small>

                                    <time dir="ltr">
                                        <?php
                                        echo esc_html(
                                            GFCB_Account_Date::date(
                                                (string) $ticket->updated_at
                                            )
                                        );
                                        ?>
                                    </time>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="gfcb-dashboard-support-divider">
                    <span></span>
                    <strong><?php echo esc_html__( 'درخواست‌های برداشت', 'gfcb' ); ?></strong>
                    <span></span>
                </div>

                <div class="gfcb-dashboard-support-section">
                    <div class="gfcb-dashboard-support-section-head">
                        <span class="dashicons dashicons-bank"></span>

                        <div>
                            <strong><?php echo esc_html__( 'برداشت وجه', 'gfcb' ); ?></strong>
                            <small><?php echo esc_html__( 'آخرین درخواست‌های تسویه کیف پول', 'gfcb' ); ?></small>
                        </div>

                        <a href="<?php echo esc_url( self::account_url( 'wallet' ) ); ?>">
                            <?php echo esc_html__( 'مشاهده کیف پول', 'gfcb' ); ?>
                        </a>
                    </div>

                    <?php if ( empty( $recent_withdrawals ) ) : ?>
                        <div class="gfcb-account-empty is-compact">
                            <span class="dashicons dashicons-bank"></span>
                            <p><?php echo esc_html__( 'هنوز درخواست برداشتی ثبت نشده است.', 'gfcb' ); ?></p>
                        </div>
                    <?php else : ?>
                        <div class="gfcb-dashboard-withdrawals">
                            <?php foreach ( $recent_withdrawals as $withdrawal ) : ?>
                                <a href="<?php echo esc_url( self::account_url( 'wallet' ) ); ?>">
                                    <span dir="ltr">
                                        <?php echo esc_html( (string) $withdrawal->withdrawal_number ); ?>
                                    </span>

                                    <b>
                                        <?php echo esc_html( number_format_i18n( (float) $withdrawal->amount ) ); ?>
                                        تومان
                                    </b>

                                    <small>
                                        <?php
                                        $withdrawal_labels = GFCB_Wallet::withdrawal_status_labels();

                                        echo esc_html(
                                            $withdrawal_labels[
                                                (string) $withdrawal->status
                                            ]
                                            ?? (string) $withdrawal->status
                                        );
                                        ?>
                                    </small>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * آخرین رزروهای داشبورد.
     */
    private static function render_recent_reservations(
        array $reservations
    ): string {
        if ( empty( $reservations ) ) {
            return '<div class="gfcb-account-empty">'
                . '<span class="dashicons dashicons-calendar-alt"></span>'
                . '<p>'
                . esc_html__(
                    'هنوز رزروی در حساب شما ثبت نشده است.',
                    'gfcb'
                )
                . '</p>'
                . '</div>';
        }

        $reservations = array_slice(
            $reservations,
            0,
            5
        );

        ob_start();
        ?>
        <div class="gfcb-account-recent-list">
            <?php foreach ( $reservations as $reservation ) : ?>
                <?php
                $reservation_id = absint(
                    $reservation->id ?? 0
                );

                $booking_number = trim(
                    (string) (
                        $reservation->booking_number
                        ?? $reservation->tracking_code
                        ?? ''
                    )
                );

                if ( $booking_number === '' ) {
                    $booking_number = '#' . $reservation_id;
                }

                $date = (string) (
                    $reservation->first_reservation_date ?? ''
                );

                $state_colors = [
                    'success' => 'var(--gfcb-success,#16a34a)',
                    'warning' => 'var(--gfcb-warning,#f59e0b)',
                    'danger'  => 'var(--gfcb-danger,#ef4444)',
                    'neutral' => 'var(--gfcb-text-soft,#64748b)',
                ];

                $state = [
                    'label' => GFCB_Order_Status::label(
                        (string) $reservation->status
                    ),
                    'color' => $state_colors[
                        GFCB_Order_Status::tone(
                            (string) $reservation->status
                        )
                    ] ?? $state_colors['neutral'],
                ];
                ?>
                <a
                    class="gfcb-account-recent-item"
                    style="--gfcb-recent-state: <?php
                    echo esc_attr(
                        (string) (
                            $state['color']
                            ?? 'var(--gfcb-text-soft,#64748b)'
                        )
                    );
                    ?>;"
                    title="<?php
                    echo esc_attr(
                        (string) (
                            $state['description']
                            ?? $state['label']
                            ?? ''
                        )
                    );
                    ?>"
                    href="<?php
                    echo esc_url(
                        self::account_url(
                            'reservations',
                            [
                                'gfcb_view' => $reservation_id,
                            ]
                        )
                    );
                    ?>"
                >
                    <span class="gfcb-account-recent-icon">
                        <span class="dashicons dashicons-calendar-alt"></span>
                    </span>

                    <span class="gfcb-account-recent-copy">
                        <strong>
                            <?php echo esc_html( $booking_number ); ?>
                        </strong>

                        <small>
                            <?php
                            echo $date !== ''
                                ? esc_html(
                                    GFCB_Account_Date::date(
                                        $date
                                    )
                                )
                                : esc_html__(
                                    'تاریخ ثبت نشده',
                                    'gfcb'
                                );
                            ?>
                        </small>
                    </span>

                    <span class="gfcb-account-state">
                        <?php
                        echo esc_html(
                            (string) (
                                $state['label'] ?? ''
                            )
                        );
                        ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * ذخیره اطلاعات غیرحساس پروفایل.
     */
    private static function handle_profile_save(
        int $user_id
    ): string {
        if (
            ! isset( $_POST['gfcb_account_profile_nonce'] )
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['gfcb_account_profile_nonce']
                    )
                ),
                'gfcb_account_save_profile'
            )
        ) {
            return self::notice(
                __( 'درخواست نامعتبر است. صفحه را تازه کنید.', 'gfcb' ),
                'error'
            );
        }

        $first_name = sanitize_text_field(
            wp_unslash(
                $_POST['first_name'] ?? ''
            )
        );

        $last_name = sanitize_text_field(
            wp_unslash(
                $_POST['last_name'] ?? ''
            )
        );

        $raw_national_id = $_POST['gfcb_national_id'] ?? '';

        if ( ! is_string( $raw_national_id ) ) {
            return self::notice(
                'ساختار کد ملی معتبر نیست.',
                'error'
            );
        }

        $national_id = trim(
            GFCB_User_Identity::normalize_digits(
                wp_unslash( $raw_national_id )
            )
        );

        if (
            $national_id !== ''
            && ! GFCB_Custom_Fields::valid_national_code( $national_id )
        ) {
            return self::notice(
                'کد ملی معتبر نیست؛ ۱۰ رقم و رقم کنترل آن را بررسی کنید.',
                'error'
            );
        }

        $gender = sanitize_key(
            (string) wp_unslash(
                $_POST['gfcb_gender'] ?? ''
            )
        );

        if (
            $gender !== ''
            && ! in_array(
                $gender,
                [
                    'male',
                    'female',
                    'other',
                ],
                true
            )
        ) {
            $gender = '';
        }

        $birthdate = GFCB_Custom_Fields::normalize_birthdate(
            wp_unslash( $_POST['gfcb_birthdate'] ?? '' )
        );

        if ( is_wp_error( $birthdate ) ) {
            return self::notice(
                $birthdate->get_error_message(),
                'error'
            );
        }

        $address = GFCB_Custom_Fields::validate_address(
            wp_unslash( $_POST['gfcb_address'] ?? [] )
        );

        if ( is_wp_error( $address ) ) {
            return self::notice(
                $address->get_error_message(),
                'error'
            );
        }

        update_user_meta(
            $user_id,
            'first_name',
            $first_name
        );

        update_user_meta(
            $user_id,
            'last_name',
            $last_name
        );

        update_user_meta(
            $user_id,
            'gfcb_national_id',
            $national_id
        );

        update_user_meta(
            $user_id,
            'gfcb_gender',
            $gender
        );

        update_user_meta(
            $user_id,
            'gfcb_birthdate',
            $birthdate
        );

        update_user_meta(
            $user_id,
            'gfcb_address',
            wp_slash( $address )
        );

        $display_name = trim(
            $first_name . ' ' . $last_name
        );

        if ( $display_name !== '' ) {
            $updated_user = wp_update_user(
                [
                    'ID'           => $user_id,
                    'display_name' => $display_name,
                ]
            );

            if ( is_wp_error( $updated_user ) ) {
                return self::notice(
                    $updated_user->get_error_message(),
                    'error'
                );
            }
        }

        return self::notice(
            __( 'اطلاعات شخصی با موفقیت ذخیره شد.', 'gfcb' ),
            'success'
        );
    }

    /**
     * فرم اطلاعات شخصی.
     */
    private static function render_profile(
        int $user_id
    ): string {
        $user = get_userdata( $user_id );

        if ( ! $user ) {
            return self::notice(
                __( 'حساب کاربری یافت نشد.', 'gfcb' ),
                'error'
            );
        }

        $mobile_identity = GFCB_User_Identity::get_for_user(
            $user_id,
            GFCB_User_Identity::TYPE_MOBILE
        );

        $mobile = $mobile_identity
            ? (string) $mobile_identity->identity_value
            : GFCB_User_Identity::normalize_mobile(
                (string) get_user_meta(
                    $user_id,
                    'gfcb_mobile',
                    true
                )
            );

        $first_name = (string) get_user_meta(
            $user_id,
            'first_name',
            true
        );

        $last_name = (string) get_user_meta(
            $user_id,
            'last_name',
            true
        );

        $national_id = (string) get_user_meta(
            $user_id,
            'gfcb_national_id',
            true
        );

        $gender = (string) get_user_meta(
            $user_id,
            'gfcb_gender',
            true
        );

        $birthdate = (string) get_user_meta(
            $user_id,
            'gfcb_birthdate',
            true
        );

        $address = GFCB_Custom_Fields::address_value(
            get_user_meta( $user_id, 'gfcb_address', true )
        );

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'پروفایل', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'اطلاعات شخصی', 'gfcb' ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'مشخصات اصلی حساب کاربری خود را مدیریت کنید.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>
        </div>

        <?php
        echo GFCB_Account_Email::render_status( $user_id );
        ?>

        <form
            class="gfcb-account-panel gfcb-account-profile-form"
            method="post"
            action="<?php echo esc_url( self::account_url( 'profile' ) ); ?>"
        >
            <?php
            wp_nonce_field(
                'gfcb_account_save_profile',
                'gfcb_account_profile_nonce'
            );
            ?>

            <input
                type="hidden"
                name="gfcb_account_profile_action"
                value="save"
            >

            <div class="gfcb-account-form-grid">
                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'نام', 'gfcb' ); ?></span>
                    <input
                        type="text"
                        name="first_name"
                        value="<?php echo esc_attr( $first_name ); ?>"
                        maxlength="100"
                        autocomplete="given-name"
                    >
                </label>

                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'نام خانوادگی', 'gfcb' ); ?></span>
                    <input
                        type="text"
                        name="last_name"
                        value="<?php echo esc_attr( $last_name ); ?>"
                        maxlength="100"
                        autocomplete="family-name"
                    >
                </label>

                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'ایمیل حساب', 'gfcb' ); ?></span>
                    <input
                        type="email"
                        value="<?php echo esc_attr( (string) $user->user_email ); ?>"
                        dir="ltr"
                        readonly
                    >

                </label>

                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'شماره همراه', 'gfcb' ); ?></span>
                    <input
                        type="text"
                        value="<?php echo esc_attr( $mobile ); ?>"
                        dir="ltr"
                        readonly
                    >

                </label>

                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'کد ملی', 'gfcb' ); ?></span>
                    <input
                        type="text"
                        name="gfcb_national_id"
                        value="<?php echo esc_attr( $national_id ); ?>"
                        inputmode="numeric"
                        dir="ltr"
                        maxlength="10"
                    >
                </label>

                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'جنسیت', 'gfcb' ); ?></span>
                    <select name="gfcb_gender">
                        <option value="">
                            <?php echo esc_html__( 'انتخاب کنید', 'gfcb' ); ?>
                        </option>
                        <option value="male" <?php selected( $gender, 'male' ); ?>>
                            <?php echo esc_html__( 'مرد', 'gfcb' ); ?>
                        </option>
                        <option value="female" <?php selected( $gender, 'female' ); ?>>
                            <?php echo esc_html__( 'زن', 'gfcb' ); ?>
                        </option>
                        <option value="other" <?php selected( $gender, 'other' ); ?>>
                            <?php echo esc_html__( 'سایر', 'gfcb' ); ?>
                        </option>
                    </select>
                </label>

                
                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'تاریخ تولد', 'gfcb' ); ?></span>

                    <?php
                    echo GFCB_Custom_Fields::render_birthdate(
                        'gfcb_birthdate',
                        $birthdate,
                        ''
                    );
                    ?>
                </label>

                <div class="gfcb-account-field gfcb-account-field-full">
                    <span><?php echo esc_html__( 'نشانی', 'gfcb' ); ?></span>

                    <?php
                    echo GFCB_Custom_Fields::render_address(
                        'gfcb_address',
                        $address
                    );
                    ?>

                    <small>
                        این نشانی در فیلد نشانی سفارش‌های بعدی شما تکمیل می‌شود.
                    </small>
                </div>
            </div>

            <div class="gfcb-account-form-actions">
                <button
                    type="submit"
                    class="gfcb-account-button gfcb-account-button-primary"
                >
                    <?php echo esc_html__( 'ذخیره اطلاعات', 'gfcb' ); ?>
                </button>
            </div>
        </form>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * استفاده از صفحه فعلی رزروها داخل پوسته حساب جدید.
     */
    private static function render_reservations(): string {
        if (
            ! class_exists( 'GFCB_My_Reservations_Shortcode' )
            || ! method_exists(
                'GFCB_My_Reservations_Shortcode',
                'render'
            )
        ) {
            return self::notice(
                __( 'ماژول رزروها در دسترس نیست.', 'gfcb' ),
                'error'
            );
        }

        return GFCB_My_Reservations_Shortcode::render(
            []
        );
    }

    /**
     * پیام پنل.
     */
    private static function notice(
        string $message,
        string $type = 'success'
    ): string {
        $type = in_array(
            $type,
            [
                'success',
                'error',
                'warning',
                'info',
            ],
            true
        )
            ? $type
            : 'info';

        return sprintf(
            '<div class="gfcb-account-notice is-%1$s" role="status">%2$s</div>',
            esc_attr( $type ),
            esc_html( $message )
        );
    }
}