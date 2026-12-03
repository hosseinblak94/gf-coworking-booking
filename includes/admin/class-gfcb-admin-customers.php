<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Admin_Customers {
    public const SLUG = 'gfcb-customers';
    private static array $pending = [];

    public static function init(): void {
        add_action( 'show_user_profile', [ __CLASS__, 'fields' ] );
        add_action( 'edit_user_profile', [ __CLASS__, 'fields' ] );
        add_action( 'user_new_form', [ __CLASS__, 'fields' ] );
        add_action( 'user_profile_update_errors', [ __CLASS__, 'validate_profile' ], 20, 3 );
        add_action( 'profile_update', [ __CLASS__, 'updated' ], 20, 1 );
        add_action( 'user_register', [ __CLASS__, 'created' ], 20, 1 );
        add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
        add_action( 'admin_post_gfcb_customer_save', [ __CLASS__, 'handle_save' ] );
        add_action( 'admin_post_gfcb_customer_delete', [ __CLASS__, 'handle_delete' ] );
    }

    private static function allowed(): bool {
        return current_user_can( 'manage_options' )
            && current_user_can( 'list_users' );
    }

    private static function input( array $source, string $key ): string {
        return is_string( $source[ $key ] ?? null )
            ? wp_unslash( $source[ $key ] )
            : '';
    }

    private static function url( array $args = [] ): string {
        return add_query_arg(
            array_merge( [ 'page' => self::SLUG ], $args ),
            admin_url( 'admin.php' )
        );
    }

    public static function seed_user_id(): int {
        if ( ! self::allowed() ) { return 0; }
        $raw = self::input( $_GET, 'user_id' );
        $id = preg_match( '/^[1-9][0-9]*$/D', $raw ) ? absint( $raw ) : 0;
        if ( ! $id || ! get_userdata( $id ) ) { return 0; }
        if ( is_multisite() && ! is_user_member_of_blog( $id, get_current_blog_id() ) ) {
            return 0;
        }
        return $id;
    }

    private static function link(
        string $url,
        string $label,
        string $variant = 'secondary'
    ): void {
        $variant = in_array(
            $variant,
            [ 'primary', 'secondary', 'danger' ],
            true
        ) ? $variant : 'secondary';

        echo '<a class="button gfcb-customer-button is-'
            . esc_attr( $variant )
            . '" href="' . esc_url( $url ) . '">'
            . esc_html( $label )
            . '</a> ';
    }

    private static function avatar( WP_User $user ): string {
        $name = trim(
            $user->display_name ?: $user->user_login
        );

        $initial = mb_substr( $name, 0, 1 );

        return '<span class="gfcb-customer-avatar" aria-hidden="true">'
            . esc_html( $initial !== '' ? $initial : '#' )
            . '</span>';
    }

    public static function assets( $hook ): void {
        if (
            ! self::allowed()
            || ! in_array( $hook, [ 'profile.php', 'user-edit.php', 'user-new.php' ], true )
        ) { return; }

        wp_enqueue_style(
            'gfcb-front',
            GFCB_URL . 'assets/css/gfcb-front.css',
            [],
            GFCB_VERSION
        );
        wp_enqueue_style(
            'gfcb-jalali-datepicker',
            GFCB_URL . 'assets/css/gfcb-jalali-datepicker.css',
            [],
            GFCB_VERSION
        );
        wp_enqueue_script(
            'gfcb-jalali-datepicker',
            GFCB_URL . 'assets/js/gfcb-jalali-datepicker.js',
            [ 'jquery' ],
            GFCB_VERSION,
            true
        );
    }

    public static function fields( $user ): void {
        if ( ! self::allowed() ) { return; }
        if ( is_string( $user ) && $user !== 'add-new-user' ) { return; }

        $id = $user instanceof WP_User ? (int) $user->ID : 0;

        if (
            $id
                ? ! current_user_can( 'edit_user', $id )
                : ! current_user_can( 'create_users' )
        ) { return; }

        $identity = $id
            ? GFCB_User_Identity::get_for_user(
                $id,
                GFCB_User_Identity::TYPE_MOBILE
            )
            : null;

        $values = [];

        foreach (
            [ 'gfcb_mobile', 'gfcb_national_id', 'gfcb_birthdate', 'gfcb_gender' ]
            as $key
        ) {
            $values[ $key ] = $id
                ? (string) get_user_meta( $id, $key, true )
                : '';
        }

        if ( $identity ) {
            $values['gfcb_mobile'] = (string) $identity->identity_value;
        }

        if (
            wp_verify_nonce(
                self::input( $_POST, 'gfcb_customer_nonce' ),
                'gfcb_customer_profile_' . $id
            )
        ) {
            foreach ( array_keys( $values ) as $key ) {
                if ( is_string( $_POST[ $key ] ?? null ) ) {
                    $values[ $key ] = self::input( $_POST, $key );
                }
            }
        }

        wp_nonce_field(
            'gfcb_customer_profile_' . $id,
            'gfcb_customer_nonce'
        );

        $birth_id = wp_unique_id( 'gfcb-customer-birth-' );

        echo '<div class="gfcb-customer-fields">';

        echo '<section class="gfcb-customer-section">';
        echo '<div class="gfcb-customer-section-head"><h4>مشخصات هویتی</h4><p>اطلاعات مشترک حساب کاربری و رزروها</p></div>';
        echo '<div class="gfcb-customer-grid">';

        foreach (
            [ 'gfcb_mobile' => 'شماره همراه ورود', 'gfcb_national_id' => 'کد ملی' ]
            as $key => $label
        ) {
            $is_mobile = $key === 'gfcb_mobile';

            echo '<label class="gfcb-customer-field" for="'
                . esc_attr( $key )
                . '"><span>'
                . esc_html( $label )
                . '</span>';

            echo '<input class="gfcb-customer-input" type="'
                . ( $is_mobile ? 'tel' : 'text' )
                . '" dir="ltr" inputmode="'
                . ( $is_mobile ? 'tel' : 'numeric' )
                . '" maxlength="'
                . ( $is_mobile ? '24' : '10' )
                . '" id="' . esc_attr( $key )
                . '" name="' . esc_attr( $key )
                . '" value="' . esc_attr( $values[ $key ] ) . '"'
                . ( $is_mobile && ! $id ? ' required' : '' )
                . '></label>';
        }

        echo '<div class="gfcb-customer-field"><label for="'
            . esc_attr( $birth_id )
            . '">تاریخ تولد</label>';

        echo GFCB_Custom_Fields::render_birthdate(
            'gfcb_birthdate',
            $values['gfcb_birthdate'],
            ' id="' . esc_attr( $birth_id ) . '"'
        );

        echo '</div>';

        echo '<label class="gfcb-customer-field" for="gfcb_gender"><span>جنسیت</span>';
        echo '<select class="gfcb-customer-input" name="gfcb_gender" id="gfcb_gender">';

        foreach (
            [ '' => 'انتخاب نشده', 'male' => 'مرد', 'female' => 'زن', 'other' => 'سایر' ]
            as $key => $label
        ) {
            echo '<option value="' . esc_attr( $key ) . '"'
                . selected( $values['gfcb_gender'], $key, false )
                . '>' . esc_html( $label ) . '</option>';
        }

        echo '</select></label></div>';

        echo '<div class="gfcb-customer-confirm">';
        echo '<label><input type="checkbox" name="gfcb_customer_mobile_confirm" value="1"'
            . ( $id ? '' : ' required' )
            . '><span>مالکیت شماره را بررسی کرده‌ام و آن را برای این حساب تأیید می‌کنم.</span></label>';

        echo '<p>برای افزودن یا تغییر شماره ورود لازم است. تغییر شماره، نشست‌های قبلی کاربر را می‌بندد؛ این تأیید مدیریتی است، نه پیامکی.</p>';
        echo '</div></section>';

        echo '<section class="gfcb-customer-section">';
        echo '<div class="gfcb-customer-section-head"><h4>نشانی مشتری</h4><p>اختیاری؛ برای تکمیل خودکار نشانی در سفارش‌های بعدی</p></div>';

        $raw_address = $id
            ? get_user_meta( $id, 'gfcb_address', true )
            : [];

        if (
            wp_verify_nonce(
                self::input( $_POST, 'gfcb_customer_nonce' ),
                'gfcb_customer_profile_' . $id
            )
        ) {
            $raw_address = wp_unslash(
                $_POST['gfcb_address'] ?? []
            );
        }

        echo GFCB_Custom_Fields::render_address(
            'gfcb_address',
            GFCB_Custom_Fields::address_value( $raw_address )
        );

        echo '</section>';

        if ( $id ) {
            $phone_verified = $identity
                && (int) $identity->is_verified === 1;

            $email_verified = GFCB_Account_Email::is_verified( $id );

            echo '<div class="gfcb-customer-verification" aria-label="وضعیت تأیید اطلاعات">';

            echo '<span class="gfcb-customer-chip '
                . ( $phone_verified ? 'is-success' : 'is-muted' )
                . '">'
                . esc_html(
                    $phone_verified
                        ? 'موبایل تأییدشده'
                        : 'موبایل تأییدنشده یا ثبت‌نشده'
                )
                . '</span>';

            echo '<span class="gfcb-customer-chip '
                . ( $email_verified ? 'is-success' : 'is-muted' )
                . '">'
                . esc_html(
                    $email_verified
                        ? 'ایمیل تأییدشده'
                        : 'ایمیل تأییدنشده؛ مانع ورود نیست'
                )
                . '</span></div>';
        }

        echo '</div>';
    }

    public static function validate_profile( $errors, $update, $user ): void {
        if ( ! isset( $_POST['gfcb_customer_nonce'] ) ) { return; }

        $id = $update ? absint( $user->ID ?? 0 ) : 0;

        if (
            ! self::allowed()
            || (
                $update
                    ? ! current_user_can( 'edit_user', $id )
                    : ! current_user_can( 'create_users' )
            )
        ) {
            $errors->add( 'gfcb_customer_access', 'اجازه مدیریت این حساب را ندارید.' );
            return;
        }

        if (
            ! wp_verify_nonce(
                self::input( $_POST, 'gfcb_customer_nonce' ),
                'gfcb_customer_profile_' . $id
            )
        ) {
            $errors->add( 'gfcb_customer_nonce', 'اعتبار فرم مشخصات مشتری تمام شده است.' );
            return;
        }

        foreach (
            [ 'gfcb_mobile', 'gfcb_national_id', 'gfcb_birthdate', 'gfcb_gender' ]
            as $key
        ) {
            if ( isset( $_POST[ $key ] ) && ! is_string( $_POST[ $key ] ) ) {
                $errors->add( 'gfcb_customer_structure', 'ساختار اطلاعات مشتری معتبر نیست.' );
                return;
            }
        }

        $raw = trim( self::input( $_POST, 'gfcb_mobile' ) );
        $mobile = GFCB_User_Identity::normalize_mobile( $raw );
        $identity = $id
            ? GFCB_User_Identity::get_for_user( $id, GFCB_User_Identity::TYPE_MOBILE )
            : null;

        if (
            ( $raw !== '' && $mobile === '' )
            || ( ! $update && $mobile === '' )
            || ( $identity && $mobile === '' )
        ) {
            $errors->add(
                'gfcb_customer_mobile',
                'شماره همراه معتبر وارد کنید؛ شماره ورود موجود نباید خالی شود.'
            );
        }

        $confirm = self::input( $_POST, 'gfcb_customer_mobile_confirm' ) === '1';
        $changed = $mobile !== ''
            && ( ! $identity || (string) $identity->identity_value !== $mobile );

        if ( $changed && ! $confirm ) {
            $errors->add(
                'gfcb_customer_mobile_confirm',
                'برای افزودن یا تغییر شماره، تأیید مالکیت توسط مدیر الزامی است.'
            );
        }

        if ( $mobile !== '' ) {
            global $wpdb;
            $owner = GFCB_User_Identity::find(
                GFCB_User_Identity::TYPE_MOBILE,
                $mobile,
                false
            );
            if ( $wpdb->last_error !== '' ) {
                $errors->add( 'gfcb_customer_identity_read', 'بررسی یکتایی شماره انجام نشد.' );
            } elseif ( $owner && (int) $owner->user_id !== $id ) {
                $errors->add( 'gfcb_customer_mobile_used', 'این شماره برای حساب دیگری ثبت شده است.' );
            }
        }

        $national = trim(
            GFCB_User_Identity::normalize_digits(
                self::input( $_POST, 'gfcb_national_id' )
            )
        );

        if (
            $national !== ''
            && (
                ! preg_match( '/^[0-9]{10}$/D', $national )
                || ! GFCB_Custom_Fields::valid_national_code( $national )
            )
        ) {
            $errors->add( 'gfcb_customer_national', 'کد ملی معتبر نیست.' );
        }

        $birth = GFCB_Custom_Fields::normalize_birthdate(
            self::input( $_POST, 'gfcb_birthdate' )
        );
        if ( is_wp_error( $birth ) ) {
            $errors->add( 'gfcb_customer_birth', $birth->get_error_message() );
        }

        $gender = self::input( $_POST, 'gfcb_gender' );
        if ( ! in_array( $gender, [ '', 'male', 'female', 'other' ], true ) ) {
            $errors->add( 'gfcb_customer_gender', 'جنسیت معتبر نیست.' );
        }

        foreach ( [ 'first_name', 'last_name' ] as $key ) {
            $value = sanitize_text_field( self::input( $_POST, $key ) );
            if ( ( ! $update && $value === '' ) || mb_strlen( $value ) > 100 ) {
                $errors->add(
                    'gfcb_customer_name_' . $key,
                    'نام و نام خانوادگی را درست وارد کنید.'
                );
            }
        }

        $password = self::input( $_POST, 'pass1' );
        if (
            ( ! $update || $password !== '' )
            && ( strlen( $password ) < 8 || strlen( $password ) > 4096 )
        ) {
            $errors->add(
                'gfcb_customer_password',
                'رمز عبور باید بین ۸ تا ۴۰۹۶ کاراکتر باشد.'
            );
        }

        $address = GFCB_Custom_Fields::validate_address(
            wp_unslash( $_POST['gfcb_address'] ?? [] )
        );

        if ( is_wp_error( $address ) ) {
            $errors->add(
                'gfcb_customer_address',
                $address->get_error_message()
            );
        }

        if ( $errors->has_errors() ) { return; }

        self::$pending[ $id ] = [
            'mobile' => $mobile,
            'confirm' => $confirm,
            'gfcb_national_id' => $national,
            'gfcb_birthdate' => $birth,
            'gfcb_gender' => $gender,
            'gfcb_address' => $address,
        ];
    }

    public static function created( int $id ): void {
        self::save_profile( $id, 0 );
    }

    public static function updated( int $id ): void {
        self::save_profile( $id, $id );
    }

    private static function save_profile( int $id, int $key ): void {
        if (
            ! self::allowed()
            || ! current_user_can( 'edit_user', $id )
            || ! isset( self::$pending[ $key ] )
        ) { return; }

        $data = self::$pending[ $key ];
        unset( self::$pending[ $key ] );

        if ( $data['mobile'] !== '' && $data['confirm'] ) {
            $result = GFCB_User_Identity::admin_replace_mobile(
                $id,
                $data['mobile']
            );

            if ( is_wp_error( $result ) ) {
                set_transient(
                    'gfcb_customer_notice_' . get_current_user_id(),
                    'اطلاعات اصلی کاربر ذخیره شد، اما ثبت شماره همراه کامل نشد: '
                        . $result->get_error_message(),
                    120
                );
                return;
            }
        }


        foreach (
            [ 'gfcb_national_id', 'gfcb_birthdate', 'gfcb_gender', 'gfcb_address' ]
            as $field
        ) {
            update_user_meta(
                $id,
                $field,
                $field === 'gfcb_address'
                    ? wp_slash( $data[ $field ] )
                    : $data[ $field ]
            );
        }
    }

    public static function notice(): void {
        if ( ! self::allowed() ) { return; }

        $key = 'gfcb_customer_notice_' . get_current_user_id();
        $message = get_transient( $key );

        if ( is_string( $message ) && $message !== '' ) {
            delete_transient( $key );
            echo '<div class="notice notice-error"><p>'
                . esc_html( $message ) . '</p></div>';
        }
    }

    private static function target_user( int $id ): WP_User {
        $user = get_userdata( $id );

        if (
            ! $user
            || ! current_user_can( 'edit_user', $id )
            || (
                is_multisite()
                && ! is_user_member_of_blog( $id, get_current_blog_id() )
            )
        ) {
            wp_die(
                'اجازه ویرایش این مشتری را ندارید.',
                '',
                [ 'response' => 403 ]
            );
        }

        return $user;
    }

    private static function flash_error(
        string $message,
        int $id = 0
    ): void {
        set_transient(
            'gfcb_customer_notice_' . get_current_user_id(),
            $message,
            120
        );

        $args = $id > 0
            ? [ 'customer_id' => $id, 'section' => 'profile' ]
            : [ 'mode' => 'new' ];

        wp_safe_redirect( self::url( $args ) );
        exit;
    }

    private static function can_delete_customer(
        WP_User $user,
        array $stats
    ): bool {
        $id = (int) $user->ID;

        if (
            is_multisite()
            || $id === get_current_user_id()
            || ! current_user_can( 'delete_user', $id )
            || user_can( $id, 'manage_options' )
            || is_super_admin( $id )
        ) {
            return false;
        }

        foreach ( $stats as $value ) {
            if ( (float) $value !== 0.0 ) {
                return false;
            }
        }

        return true;
    }

    public static function handle_save(): void {
        if (
            ! self::allowed()
            || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST'
        ) {
            wp_die(
                'درخواست مجاز نیست.',
                '',
                [ 'response' => 403 ]
            );
        }

        $raw_id = self::input( $_POST, 'customer_id' );

        if (
            ! preg_match( '/^(?:0|[1-9][0-9]{0,18})$/D', $raw_id )
            || (string) (int) $raw_id !== $raw_id
        ) {
            wp_die( 'شناسه مشتری معتبر نیست.' );
        }

        $id = (int) $raw_id;

        if ( $id > 0 ) {
            self::target_user( $id );
        } elseif ( ! current_user_can( 'create_users' ) ) {
            wp_die(
                'اجازه ایجاد مشتری را ندارید.',
                '',
                [ 'response' => 403 ]
            );
        }

        check_admin_referer(
            'gfcb_customer_save_' . $id,
            'gfcb_customer_save_nonce'
        );

        $errors = new WP_Error();

        foreach (
            [ 'first_name', 'last_name', 'email', 'pass1', 'pass2' ]
            as $key
        ) {
            if ( ! is_string( $_POST[ $key ] ?? null ) ) {
                $errors->add(
                    'structure',
                    'اطلاعات اصلی فرم کامل یا معتبر نیست.'
                );
            }
        }

        $first = sanitize_text_field(
            self::input( $_POST, 'first_name' )
        );
        $last = sanitize_text_field(
            self::input( $_POST, 'last_name' )
        );
        $email = GFCB_User_Identity::normalize_email(
            self::input( $_POST, 'email' )
        );
        $password = self::input( $_POST, 'pass1' );
        $confirm = self::input( $_POST, 'pass2' );

        if ( $first === '' || $last === '' ) {
            $errors->add(
                'name',
                'نام و نام خانوادگی را کامل وارد کنید.'
            );
        }

        if ( $email === '' ) {
            $errors->add( 'email', 'ایمیل معتبر وارد کنید.' );
        }

        $email_owner = $email !== '' ? email_exists( $email ) : 0;

        if ( $email_owner && (int) $email_owner !== $id ) {
            $errors->add(
                'email_used',
                'ایمیل برای حساب دیگری ثبت شده است.'
            );
        }

        if ( $password !== $confirm ) {
            $errors->add(
                'password_match',
                'رمز عبور و تکرار آن یکسان نیستند.'
            );
        }

        if ( ! is_string( $_POST['gfcb_customer_nonce'] ?? null ) ) {
            $errors->add(
                'profile_missing',
                'فیلدهای مشخصات مشتری کامل ارسال نشده‌اند.'
            );
        } else {
            self::validate_profile(
                $errors,
                $id > 0,
                (object) [ 'ID' => $id ]
            );
        }

        if (
            ! $errors->has_errors()
            && ! isset( self::$pending[ $id ] )
        ) {
            $errors->add(
                'profile_validation',
                'اعتبارسنجی مشخصات مشتری کامل نشد.'
            );
        }

        if ( $errors->has_errors() ) {
            self::flash_error(
                implode( ' ', $errors->get_error_messages() ),
                $id
            );
        }

        if ( $id > 0 ) {
            $data = [
                'ID' => $id,
                'first_name' => $first,
                'last_name' => $last,
                'display_name' => trim( $first . ' ' . $last ),
                'user_email' => $email,
            ];

            if ( $password !== '' ) {
                $data['user_pass'] = $password;
            }

            $result = wp_update_user( $data );

        } else {
            $result = GFCB_Account_Registration::create_managed_user(
                [
                    'first_name' => $first,
                    'last_name' => $last,
                    'mobile' => self::$pending[0]['mobile'],
                    'email' => $email,
                    'password' => $password,
                ]
            );
        }

        if ( is_wp_error( $result ) ) {
            self::flash_error( $result->get_error_message(), $id );
        }

        $saved_id = (int) $result;

        if ( $saved_id <= 0 ) {
            self::flash_error(
                'نتیجه ذخیره حساب معتبر نیست.',
                $id
            );
        }

        if ( $id > 0 && $password !== '' ) {
            WP_Session_Tokens::get_instance( $saved_id )->destroy_all();
            GFCB_Auth_Challenge::invalidate_user_challenges( $saved_id );
        }

        if (
            $id === 0
            && self::input( $_POST, 'notify_user' ) === '1'
        ) {
            wp_new_user_notification( $saved_id, null, 'user' );
        }

        $args = [
            'customer_id' => $saved_id,
            'section' => 'profile',
        ];

        if (
            ! get_transient(
                'gfcb_customer_notice_' . get_current_user_id()
            )
        ) {
            $args['saved'] = '1';
        }

        wp_safe_redirect( self::url( $args ) );
        exit;
    }

    public static function handle_delete(): void {
        if (
            ! self::allowed()
            || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST'
        ) {
            wp_die(
                'درخواست مجاز نیست.',
                '',
                [ 'response' => 403 ]
            );
        }

        $raw_id = self::input( $_POST, 'customer_id' );

        if (
            ! preg_match( '/^[1-9][0-9]{0,18}$/D', $raw_id )
            || (string) (int) $raw_id !== $raw_id
        ) {
            wp_die( 'شناسه مشتری معتبر نیست.' );
        }

        $id = (int) $raw_id;
        $user = self::target_user( $id );

        check_admin_referer(
            'gfcb_customer_delete_' . $id,
            'gfcb_customer_delete_nonce'
        );

        try {
            $stats = self::stats( [ $id ] )[ $id ];
        } catch ( Throwable ) {
            self::flash_error(
                'بررسی سوابق حساب انجام نشد؛ حساب حذف نشد.',
                $id
            );
        }

        if (
            self::input( $_POST, 'confirm_delete' ) !== '1'
            || ! self::can_delete_customer( $user, $stats )
        ) {
            self::flash_error(
                'حذف مجاز نیست؛ حساب دارای سابقه یا تعهد است، یا تأیید حذف انجام نشده است.',
                $id
            );
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';

        if ( ! wp_delete_user( $id, get_current_user_id() ) ) {
            self::flash_error( 'حذف حساب انجام نشد.', $id );
        }

        wp_safe_redirect( self::url( [ 'deleted' => '1' ] ) );
        exit;
    }

    private static function render_editor(
        ?WP_User $user = null,
        ?array $stats = null
    ): void {
        $id = $user ? (int) $user->ID : 0;

        if (
            $id
                ? ! current_user_can( 'edit_user', $id )
                : ! current_user_can( 'create_users' )
        ) {
            echo '<div class="gfcb-panel-card">اجازه ویرایش این حساب را ندارید.</div>';
            return;
        }

        echo '<section class="gfcb-panel-card gfcb-customer-editor" id="gfcb-customer-editor">';

        echo '<header class="gfcb-customer-editor-head"><div><h3>'
            . esc_html(
                $id ? 'ویرایش اطلاعات مشتری' : 'افزودن مشتری جدید'
            )
            . '</h3><p>اطلاعات اصلی، نشانی و دسترسی حساب مشتری</p></div>';

        if ( $id ) {
            echo '<span class="gfcb-customer-chip is-muted">شناسه #'
                . esc_html( (string) $id )
                . '</span>';
        }

        echo '</header>';

        echo '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        echo '<input type="hidden" name="action" value="gfcb_customer_save">';
        echo '<input type="hidden" name="customer_id" value="'
            . esc_attr( (string) $id )
            . '">';

        wp_nonce_field(
            'gfcb_customer_save_' . $id,
            'gfcb_customer_save_nonce'
        );

        echo '<section class="gfcb-customer-section">';
        echo '<div class="gfcb-customer-section-head"><h4>اطلاعات اصلی</h4><p>نام و ایمیل مشتری را وارد کنید.</p></div>';
        echo '<div class="gfcb-customer-grid">';

        foreach (
            [
                'first_name' => 'نام',
                'last_name' => 'نام خانوادگی',
                'email' => 'ایمیل',
            ]
            as $key => $label
        ) {
            $value = ! $user
                ? ''
                : (
                    $key === 'email'
                        ? $user->user_email
                        : (string) $user->$key
                );

            echo '<label class="gfcb-customer-field'
                . ( $key === 'email' ? ' is-wide' : '' )
                . '"><span>'
                . esc_html( $label )
                . '</span>';

            echo '<input class="gfcb-customer-input" type="'
                . ( $key === 'email' ? 'email' : 'text' )
                . '" name="' . esc_attr( $key )
                . '" value="' . esc_attr( $value ) . '"'
                . ( $key === 'email' ? ' dir="ltr" autocomplete="email"' : '' )
                . ' required></label>';
        }

        echo '</div></section>';

        self::fields( $user ?: 'add-new-user' );

        echo '<section class="gfcb-customer-section">';
        echo '<div class="gfcb-customer-section-head"><h4>امنیت حساب</h4><p>'
            . esc_html(
                $id
                    ? 'برای حفظ رمز فعلی، هر دو فیلد را خالی بگذارید.'
                    : 'رمز عبور باید حداقل ۸ کاراکتر باشد.'
            )
            . '</p></div>';

        echo '<div class="gfcb-customer-grid">';

        foreach (
            [ 'pass1' => 'رمز عبور', 'pass2' => 'تکرار رمز عبور' ]
            as $key => $label
        ) {
            echo '<label class="gfcb-customer-field"><span>'
                . esc_html( $label )
                . '</span><input class="gfcb-customer-input" type="password" name="'
                . esc_attr( $key )
                . '" autocomplete="new-password" minlength="8" maxlength="4096"'
                . ( $id ? '' : ' required' )
                . '></label>';
        }

        echo '</div></section>';

        if ( ! $id ) {
            echo '<label class="gfcb-customer-notify"><input type="checkbox" name="notify_user" value="1" checked><span>درخواست ارسال ایمیل راهنمای تعیین رمز به مشتری</span></label>';
        }

        echo '<footer class="gfcb-customer-form-footer">';
        echo '<p>تغییرات پس از ذخیره در حساب مشتری اعمال می‌شود.</p><div>';

        self::link( self::url(), 'بازگشت به مشتریان' );

        echo '<button type="submit" class="button button-primary">'
            . esc_html( $id ? 'ذخیره تغییرات' : 'ایجاد مشتری' )
            . '</button>';

        echo '</div></footer></form></section>';

        if ( $user ) {
            $stats = $stats ?? self::stats( [ $id ] )[ $id ];
        }

        if ( $user && self::can_delete_customer( $user, $stats ) ) {
            echo '<details class="gfcb-panel-card gfcb-customer-danger" id="gfcb-customer-danger">';
            echo '<summary>حذف حساب بدون سابقه</summary>';
            echo '<p>این عملیات برگشت‌پذیر نیست. فقط حساب بدون سابقه و تعهد افزونه حذف می‌شود؛ مطالب وردپرس آن، در صورت وجود، به مدیر جاری واگذار می‌شوند.</p>';

            echo '<form method="post" action="'
                . esc_url( admin_url( 'admin-post.php' ) )
                . '">';

            echo '<input type="hidden" name="action" value="gfcb_customer_delete">';
            echo '<input type="hidden" name="customer_id" value="'
                . esc_attr( (string) $id )
                . '">';

            wp_nonce_field(
                'gfcb_customer_delete_' . $id,
                'gfcb_customer_delete_nonce'
            );

            echo '<label class="gfcb-customer-notify"><input type="checkbox" name="confirm_delete" value="1" required><span>حذف این حساب بدون سابقه را تأیید می‌کنم.</span></label>';
            echo '<button class="button">حذف حساب</button>';
            echo '</form></details>';
        }
    }

    private static function mobile_map( array $ids ): array {
        global $wpdb;

        $ids = array_values(
            array_filter(
                wp_parse_id_list( $ids )
            )
        );

        if ( $ids === [] ) {
            return [];
        }

        $placeholders = implode(
            ',',
            array_fill( 0, count( $ids ), '%d' )
        );

        $params = array_merge(
            [ GFCB_User_Identity::TYPE_MOBILE ],
            $ids
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT user_id, identity_value, is_verified FROM '
                    . GFCB_DB::user_identities_table()
                    . " WHERE identity_type = %s
                        AND user_id IN ({$placeholders})",
                $params
            )
        );

        if ( $wpdb->last_error !== '' ) {
            throw new RuntimeException(
                'customer_mobile_identity_read_failed'
            );
        }

        $map = [];

        foreach ( (array) $rows as $row ) {
            $map[ (int) $row->user_id ] = $row;
        }

        return $map;
    }

    private static function stats( array $ids ): array {
        global $wpdb;

        $ids = array_values( array_filter( wp_parse_id_list( $ids ) ) );
        $out = [];

        foreach ( $ids as $id ) {
            $out[ $id ] = array_fill_keys(
                [
                    'orders', 'tickets', 'requests', 'credits',
                    'wallet_events', 'topups', 'withdrawals',
                    'coupon_events', 'available', 'held',
                ],
                0
            );
        }

        if ( $ids === [] ) { return $out; }

        $in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        $tables = [
            'orders' => GFCB_DB::reservations_table(),
            'requests' => GFCB_DB::order_requests_table(),
            'credits' => GFCB_DB::user_credits_table(),
            'wallet_events' => GFCB_DB::wallet_transactions_table(),
            'topups' => GFCB_DB::wallet_topups_table(),
            'withdrawals' => GFCB_DB::wallet_withdrawals_table(),
            'coupon_events' => GFCB_DB::coupon_usages_table(),
        ];

        foreach ( $tables as $field => $table ) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT user_id, COUNT(*) AS n
                     FROM {$table}
                     WHERE user_id IN ({$in})
                     GROUP BY user_id",
                    $ids
                )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'customer_stats_failed' );
            }

            foreach ( (array) $rows as $row ) {
                $out[ (int) $row->user_id ][ $field ] = (int) $row->n;
            }
        }

        $request = "(reservation_id > 0 AND (
            COALESCE(refund_quote, '') <> ''
            OR subject LIKE '[درخواست لغو]%%'
            OR subject LIKE '[درخواست تغییر]%%'
        ))";

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT user_id, SUM(' . $request . ') AS requests,
                 SUM(NOT ' . $request . ') AS tickets
                 FROM ' . GFCB_DB::tickets_table()
                    . " WHERE user_id IN ({$in}) GROUP BY user_id",
                $ids
            )
        );

        if ( $wpdb->last_error !== '' ) {
            throw new RuntimeException( 'customer_cases_failed' );
        }

        foreach ( (array) $rows as $row ) {
            $out[ (int) $row->user_id ]['tickets'] = (int) $row->tickets;
            $out[ (int) $row->user_id ]['requests'] += (int) $row->requests;
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT user_id,
                 available_withdrawable + available_nonwithdrawable AS available,
                 held_withdrawable + held_nonwithdrawable AS held
                 FROM ' . GFCB_DB::wallet_accounts_table()
                    . " WHERE currency = 'IRT' AND user_id IN ({$in})",
                $ids
            )
        );

        if ( $wpdb->last_error !== '' ) {
            throw new RuntimeException( 'customer_wallet_failed' );
        }

        foreach ( (array) $rows as $row ) {
            $out[ (int) $row->user_id ]['available'] = (float) $row->available;
            $out[ (int) $row->user_id ]['held'] = (float) $row->held;
        }

        return $out;
    }

    private static function actions( WP_User $user ): void {
        self::link(
            self::url(
                [
                    'customer_id' => (int) $user->ID,
                    'section' => 'profile',
                ]
            ),
            'مشاهده پرونده'
        );
    }

    private static function pagination(
        int $page,
        int $total,
        array $args = []
    ): void {
        if ( $total <= 1 ) { return; }

        $base = str_replace(
            '999999999',
            '%#%',
            esc_url(
                self::url(
                    array_merge( $args, [ 'paged' => 999999999 ] )
                )
            )
        );

        echo '<div class="tablenav"><div class="tablenav-pages">'
            . wp_kses_post(
                (string) paginate_links(
                    [
                        'base' => $base,
                        'format' => '',
                        'current' => $page,
                        'total' => $total,
                    ]
                )
            )
            . '</div></div>';
    }

    public static function render(): void {
        if ( ! self::allowed() ) {
            wp_die( 'اجازه مشاهده مشتریان را ندارید.' );
        }

        try {
            $id = absint( self::input( $_GET, 'customer_id' ) );

            echo '<div class="wrap gfcb-admin-wrap gfcb-customers-page" dir="rtl"><div class="gfcb-panel">';
            echo '<div class="gfcb-panel-head"><div class="gfcb-panel-head-icon"><span class="dashicons dashicons-groups"></span></div><div class="gfcb-panel-head-text"><h2>مشتریان</h2><p>جست‌وجوی مشتریان، مدیریت مشخصات و پیگیری سوابق رزرو و پشتیبانی.</p></div></div>';

            if ( self::input( $_GET, 'saved' ) === '1' ) {
                echo '<div class="notice notice-success inline"><p>اطلاعات مشتری ذخیره شد.</p></div>';
            }

            if ( self::input( $_GET, 'deleted' ) === '1' ) {
                echo '<div class="notice notice-success inline"><p>حساب بدون سابقه حذف شد.</p></div>';
            }

            if ( self::input( $_GET, 'mode' ) === 'new' ) {
                self::render_editor();
            } elseif ( $id ) {
                self::detail( $id );
            } else {
                self::listing();
            }

            echo '</div></div>';
        } catch ( Throwable $error ) {
            if ( class_exists( 'GFCB_Logger' ) ) {
                try {
                    GFCB_Logger::error(
                        'customers',
                        'خواندن صفحه مشتریان ناموفق بود.',
                        [
                            'error_class' => get_class( $error ),
                            'error_message' => $error->getMessage(),
                        ]
                    );
                } catch ( Throwable ) {
                }
            }

            wp_die(
                'خواندن اطلاعات مشتریان انجام نشد. گزارش خطاهای سرور و نصب جدول‌های افزونه را بررسی کنید.'
            );
        }
    }

    private static function listing(): void {
        $page = max( 1, absint( self::input( $_GET, 'paged' ) ) );
        $search = sanitize_text_field( self::input( $_GET, 's' ) );

        $args = [
            'number' => 25,
            'paged' => $page,
            'orderby' => 'ID',
            'order' => 'DESC',
            'count_total' => true,
            'blog_id' => is_multisite() ? get_current_blog_id() : 0,
        ];

        $mobile = GFCB_User_Identity::normalize_mobile( $search );

        if ( $mobile !== '' ) {
            $identity = GFCB_User_Identity::find(
                GFCB_User_Identity::TYPE_MOBILE,
                $mobile,
                false
            );

            if ( $identity ) {
                $args['include'] = [ (int) $identity->user_id ];
            } else {
                $args['meta_query'] = [ 'relation' => 'OR' ];

                foreach (
                    [ 'gfcb_mobile', 'billing_phone', 'mobile', 'phone' ]
                    as $key
                ) {
                    $args['meta_query'][] = [
                        'key' => $key,
                        'value' => [
                            $mobile,
                            substr( $mobile, 1 ),
                            '+98' . substr( $mobile, 1 ),
                            '98' . substr( $mobile, 1 ),
                            '0098' . substr( $mobile, 1 ),
                        ],
                        'compare' => 'IN',
                    ];
                }
            }
        } elseif ( $search !== '' ) {
            $args['search'] = '*' . $search . '*';
            $args['search_columns'] = [
                'user_login', 'user_email', 'display_name',
            ];
        }

        $query = new WP_User_Query( $args );
        $users = $query->get_results();

        $ids = array_map(
            static fn( WP_User $user ): int => (int) $user->ID,
            $users
        );

        update_meta_cache( 'user', $ids );
        $stats = self::stats( $ids );
        $mobile_map = self::mobile_map( $ids );

        echo '<div class="gfcb-customers-toolbar gfcb-panel-card">';

        echo '<form method="get" role="search"><input type="hidden" name="page" value="'
            . esc_attr( self::SLUG )
            . '"><input type="search" name="s" value="'
            . esc_attr( $search )
            . '" aria-label="جست‌وجوی مشتری" placeholder="جست‌وجو با نام، ایمیل یا شماره همراه"><button class="button button-primary">جست‌وجو</button>';

        if ( $search !== '' ) {
            self::link( self::url(), 'پاک کردن جست‌وجو' );
        }

        echo '</form><strong>'
            . esc_html( number_format_i18n( (int) $query->get_total() ) )
            . ' مشتری</strong>';

        if ( current_user_can( 'create_users' ) ) {
            self::link(
                self::url( [ 'mode' => 'new' ] ),
                'افزودن مشتری',
                'primary'
            );
        }

        echo '</div>';

        echo '<div class="gfcb-panel-card"><div class="gfcb-table-wrap"><table class="gfcb-table gfcb-customers-table"><thead><tr><th scope="col">مشتری</th><th scope="col">شماره همراه</th><th scope="col">رزروها</th><th scope="col">پشتیبانی</th><th scope="col">اعتبارها</th><th scope="col">کیف پول</th><th scope="col">پرونده</th></tr></thead><tbody>';

        foreach ( $users as $user ) {
            $id = (int) $user->ID;
            $m = $stats[ $id ];

            $profile_url = self::url(
                [
                    'customer_id' => $id,
                    'section' => 'profile',
                ]
            );

            echo '<tr><td data-label="مشتری"><div class="gfcb-customer-identity">'
                . self::avatar( $user )
                . '<div class="gfcb-customer-copy"><a href="'
                . esc_url( $profile_url )
                . '"><strong>'
                . esc_html( $user->display_name ?: $user->user_login )
                . '</strong></a><bdi>'
                . esc_html( $user->user_email )
                . '</bdi><small>شناسه '
                . esc_html( (string) $id )
                . '</small></div></div></td>';

            $mobile_identity = $mobile_map[ $id ] ?? null;

            $mobile_value = $mobile_identity
                ? (string) $mobile_identity->identity_value
                : (string) get_user_meta( $id, 'gfcb_mobile', true );

            $verified = $mobile_identity
                && (int) $mobile_identity->is_verified === 1;

            echo '<td data-label="شماره همراه"><bdi dir="ltr">'
                . esc_html(
                    $mobile_value !== ''
                        ? $mobile_value
                        : 'ثبت نشده'
                )
                . '</bdi><br><small>'
                . esc_html(
                    $verified
                        ? 'تأییدشده'
                        : 'تأیید نشده'
                )
                . '</small></td>';

            $counts = [
                'رزروها' => $m['orders'],
                'پشتیبانی' => $m['tickets'] + $m['requests'],
                'اعتبارها' => $m['credits'],
            ];

            foreach ( $counts as $label => $count ) {
                echo '<td data-label="'
                    . esc_attr( $label )
                    . '">'
                    . esc_html( number_format_i18n( $count ) )
                    . '</td>';
            }

            echo '<td data-label="کیف پول"><strong>'
                . esc_html( number_format_i18n( $m['available'] ) )
                . '</strong><small> تومان</small>';

            if ( (float) $m['held'] > 0 ) {
                echo '<br><small>رزروشده: '
                    . esc_html( number_format_i18n( $m['held'] ) )
                    . ' تومان</small>';
            }

            echo '</td><td class="gfcb-customer-actions" data-label="پرونده">';

            self::actions( $user );

            echo '</td></tr>';
        }

        if ( $users === [] ) {
            echo '<tr><td colspan="7"><div class="gfcb-customer-empty">مشتری‌ای با این مشخصات پیدا نشد.</div></td></tr>';
        }

        echo '</tbody></table></div></div>';

        self::pagination(
            $page,
            max( 1, (int) ceil( $query->get_total() / 25 ) ),
            [ 's' => $search ]
        );
    }

    private static function detail( int $id ): void {
        $user = get_userdata( $id );

        if (
            ! $user
            || (
                is_multisite()
                && ! is_user_member_of_blog( $id, get_current_blog_id() )
            )
        ) {
            wp_die( 'مشتری معتبر نیست.' );
        }

        $m = self::stats( [ $id ] )[ $id ];
        $section = sanitize_key( self::input( $_GET, 'section' ) );

        if (
            ! in_array(
                $section,
                [ 'profile', 'orders', 'cases', 'credits' ],
                true
            )
        ) {
            $section = 'profile';
        }

        $page = max( 1, absint( self::input( $_GET, 'paged' ) ) );
        $base = [ 'customer_id' => $id ];

        $mobile = GFCB_User_Identity::get_for_user(
            $id,
            GFCB_User_Identity::TYPE_MOBILE
        );

        $mobile_value = $mobile
            ? (string) $mobile->identity_value
            : (string) get_user_meta( $id, 'gfcb_mobile', true );

        echo '<div class="gfcb-panel-card gfcb-customer-hero"><div class="gfcb-customer-identity">'
            . self::avatar( $user )
            . '<div class="gfcb-customer-copy"><h3>'
            . esc_html( $user->display_name ?: $user->user_login )
            . '</h3><bdi>'
            . esc_html( $user->user_email )
            . '</bdi><small>شناسه '
            . esc_html( (string) $id )
            . '</small></div></div>';

        echo '<div class="gfcb-customer-contact"><bdi dir="ltr">'
            . esc_html(
                $mobile_value !== ''
                    ? $mobile_value
                    : 'شماره همراه ثبت نشده'
            )
            . '</bdi><span class="gfcb-customer-chip '
            . (
                $mobile && (int) $mobile->is_verified === 1
                    ? 'is-success'
                    : 'is-muted'
            )
            . '">وضعیت موبایل: '
            . esc_html(
                $mobile && (int) $mobile->is_verified === 1
                    ? 'تأییدشده'
                    : 'تأیید نشده'
            )
            . '</span></div><div class="gfcb-customer-actions">';

        self::link(
            self::url(),
            'بازگشت به مشتریان'
        );

        self::link(
            add_query_arg(
                [
                    'page' => 'gfcb-wallet',
                    'tab' => 'accounts',
                    'user_id' => $id,
                ],
                admin_url( 'admin.php' )
            ),
            'مدیریت کیف پول'
        );

        self::link(
            add_query_arg(
                [
                    'page' => 'gfcb-credits',
                    'user_id' => $id,
                ],
                admin_url( 'admin.php' )
            ),
            'اعطای اعتبار'
        );

        self::link(
            add_query_arg(
                [
                    'page' => 'gfcb-credits',
                    'benefit' => 'coupons',
                    'user_id' => $id,
                ],
                admin_url( 'admin.php' )
            ),
            'کوپن اختصاصی'
        );

        echo '</div></div><div class="gfcb-dash">';

        $summary = [
            'رزروها' => $m['orders'],
            'پرونده‌های پشتیبانی' => $m['tickets'] + $m['requests'],
            'اعتبارها' => $m['credits'],
            'مانده کیف پول / تومان' => $m['available'],
        ];

        foreach ( $summary as $label => $value ) {
            echo '<div class="gfcb-dash-card"><div class="gfcb-dash-num">'
                . esc_html( number_format_i18n( $value ) )
                . '</div><div>'
                . esc_html( $label )
                . '</div></div>';
        }

        echo '</div><nav class="gfcb-customer-actions gfcb-panel-card gfcb-customer-tabs" aria-label="بخش‌های پرونده مشتری">';

        foreach (
            [
                'profile' => 'مشخصات',
                'orders' => 'رزروها',
                'cases' => 'پشتیبانی',
                'credits' => 'اعتبارها',
            ]
            as $key => $label
        ) {
            echo '<a class="button'
                . ( $section === $key ? ' is-current' : '' )
                . '" href="'
                . esc_url(
                    self::url( $base + [ 'section' => $key ] )
                )
                . '"'
                . ( $section === $key ? ' aria-current="page"' : '' )
                . '>'
                . esc_html( $label )
                . '</a>';
        }

        echo '</nav>';

        if ( $section === 'profile' ) {
            self::render_editor( $user, $m );
            return;
        }

        echo '<div class="gfcb-panel-card"><div class="gfcb-table-wrap"><table class="gfcb-table"><thead><tr><th>عنوان / شماره</th><th>وضعیت / مانده</th><th>عملیات</th></tr></thead><tbody>';

        $limit = 20;
        $offset = ( $page - 1 ) * $limit;

        if ( $section === 'orders' ) {
            $rows = GFCB_Reservation::query(
                [ 'user_id' => $id, 'limit' => $limit, 'offset' => $offset ]
            );

            foreach ( $rows as $row ) {
                echo '<tr><td>'
                    . esc_html( (string) ( $row->booking_number ?: '#' . $row->id ) )
                    . '</td><td>'
                    . esc_html( GFCB_Order_Status::label( (string) $row->status ) )
                    . '</td><td>';

                self::link(
                    add_query_arg(
                        [ 'page' => 'gfcb', 'view' => (int) $row->id ],
                        admin_url( 'admin.php' )
                    ),
                    'مشاهده / ویرایش رزرو'
                );

                echo '</td></tr>';
            }

            $total = $m['orders'];

        } elseif ( $section === 'credits' ) {
            $rows = GFCB_User_Credits::query(
                [ 'user_id' => $id, 'limit' => $limit, 'offset' => $offset ]
            );

            foreach ( $rows as $row ) {
                $available = GFCB_User_Credits::available( $row );

                $value = (string) $row->unit_type === GFCB_User_Credits::UNIT_AMOUNT
                    ? (float) $available['amount']
                    : (float) $available['quantity'];

                echo '<tr><td>' . esc_html( (string) $row->title )
                    . '</td><td>'
                    . esc_html(
                        (string) $row->status . ' / '
                            . GFCB_User_Credits::format_quantity(
                                $value,
                                (string) $row->unit_type
                            )
                    )
                    . '</td><td>';

                self::link(
                    add_query_arg(
                        [ 'page' => 'gfcb-credits', 'view' => (int) $row->id ],
                        admin_url( 'admin.php' )
                    ),
                    'مشاهده / افزایش اعتبار'
                );

                echo '</td></tr>';
            }

            $total = $m['credits'];

        } else {
            global $wpdb;

            $sql = "SELECT 'ticket' AS source, id, subject, status, created_at,
                           reservation_id, refund_quote, '' AS request_type
                    FROM " . GFCB_DB::tickets_table()
                . " WHERE user_id = %d
                    UNION ALL
                    SELECT 'request' AS source, id, subject, status, created_at,
                           reservation_id, '' AS refund_quote, request_type
                    FROM " . GFCB_DB::order_requests_table()
                . ' WHERE user_id = %d
                    ORDER BY created_at DESC, id DESC
                    LIMIT %d OFFSET %d';

            $rows = $wpdb->get_results(
                $wpdb->prepare( $sql, $id, $id, $limit, $offset )
            );

            if ( $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'customer_cases_list_failed' );
            }

            foreach ( (array) $rows as $row ) {
                $case_context = GFCB_Tickets::request_context( $row );

                $case_subject = GFCB_Tickets::normalize_subject(
                    (string) $row->subject,
                    $case_context
                );

                $case_status_labels = $row->source === 'ticket'
                    ? GFCB_Tickets::status_labels()
                    : GFCB_Order_Requests::status_labels();

                echo '<tr><td>'
                    . esc_html(
                        $case_subject !== ''
                            ? $case_subject
                            : 'بدون عنوان'
                    )
                    . '</td><td>'
                    . esc_html(
                        $case_status_labels[ (string) $row->status ]
                            ?? (string) $row->status
                    )
                    . '</td><td>';

                self::link(
                    add_query_arg(
                        [
                            'page' => $row->source === 'ticket'
                                ? 'gfcb-tickets'
                                : 'gfcb-order-requests',
                            'view' => (int) $row->id,
                        ],
                        admin_url( 'admin.php' )
                    ),
                    'مشاهده پرونده'
                );

                echo '</td></tr>';
            }

            $total = $m['tickets'] + $m['requests'];
        }

        if ( empty( $rows ) ) {
            echo '<tr><td colspan="3">موردی ثبت نشده است.</td></tr>';
        }

        echo '</tbody></table></div></div>';

        self::pagination(
            $page,
            max( 1, (int) ceil( $total / $limit ) ),
            $base + [ 'section' => $section ]
        );
    }
}