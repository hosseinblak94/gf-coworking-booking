<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * شورت‌کد پنل رزروهای کاربر:
 * [gfcb_my_reservations]
 *
 * فقط برای کاربران لاگین‌کرده نمایش داده می‌شود.
 */
class GFCB_My_Reservations_Shortcode {

    public static function init(): void {
        add_shortcode( 'gfcb_my_reservations', [ __CLASS__, 'render' ] );
        // جلوگیری از دست‌کاری wpautop روی خروجی شورتکد (که <script> و ساختار پنل را می‌شکند).
        add_filter( 'no_texturize_shortcodes', function ( $list ) {
            $list[] = 'gfcb_my_reservations';

            return $list;
        } );

        add_action(
            'wp_ajax_gfcb_change_password',
            [ __CLASS__, 'ajax_change_password' ]
        );
    }

    /** تغییر رمز عبور از طریق AJAX (بدون رفرش). خروجی JSON. */
    public static function ajax_change_password(): void {
        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            wp_send_json_error( [ 'message' => 'ابتدا وارد حساب کاربری شوید.' ] );
        }
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'gfcb_change_password' ) ) {
            wp_send_json_error( [ 'message' => 'درخواست نامعتبر است. صفحه را تازه کنید.' ] );
        }

        $user = get_userdata( $user_id );
        if ( ! $user ) {
            wp_send_json_error( [ 'message' => 'کاربر یافت نشد.' ] );
        }

        $current = (string) wp_unslash( $_POST['current_pass'] ?? '' );
        $new     = (string) wp_unslash( $_POST['new_pass'] ?? '' );
        $confirm = (string) wp_unslash( $_POST['new_pass_confirm'] ?? '' );

        if ( $current === '' || $new === '' || $confirm === '' ) {
            wp_send_json_error( [ 'message' => 'همه‌ی فیلدهای رمز عبور را پر کنید.' ] );
        }
        if ( ! wp_check_password( $current, $user->user_pass, $user_id ) ) {
            wp_send_json_error( [ 'message' => 'رمز عبور فعلی نادرست است.' ] );
        }
        if ( $new !== $confirm ) {
            wp_send_json_error( [ 'message' => 'رمز جدید و تکرار آن یکسان نیستند.' ] );
        }
        if ( strlen( $new ) < 8 ) {
            wp_send_json_error( [ 'message' => 'رمز جدید باید حداقل ۸ کاراکتر باشد.' ] );
        }
        if ( $new === $current ) {
            wp_send_json_error( [ 'message' => 'رمز جدید نباید با رمز فعلی یکسان باشد.' ] );
        }

        wp_set_password(
            $new,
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

        /*
         * Challengeهای فعال قبل از تغییر رمز نیز دیگر معتبر نیستند.
         */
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

        $updated_user = get_userdata(
            $user_id
        );

        wp_clear_auth_cookie();
        wp_set_current_user(
            $user_id
        );

        wp_set_auth_cookie(
            $user_id,
            true,
            is_ssl()
        );

        if ( $updated_user instanceof WP_User ) {
            do_action(
                'wp_login',
                $updated_user->user_login,
                $updated_user
            );
        }

        if ( class_exists( 'GFCB_Logger' ) ) {
            GFCB_Logger::info(
                'auth',
                'رمز عبور حساب کاربری تغییر کرد.',
                [
                    'user_id' => $user_id,
                ]
            );
        }

        do_action(
            'gfcb_account_password_changed',
            $user_id
        );

        wp_send_json_success(
            [
                'message' => 'رمز عبور با موفقیت تغییر کرد.',
            ]
        );
    }

    /**
     * بارگذاری کتابخانه QR فقط هنگام اجرای شورتکد پیگیری رزرو.
     */
    public static function enqueue_qr_lib(): void {
        if (
            ! defined( 'GFCB_PATH' )
            || ! defined( 'GFCB_URL' )
        ) {
            return;
        }

        $version = defined( 'GFCB_VERSION' )
            ? GFCB_VERSION
            : null;

        $reservations_script = 'assets/js/gfcb-account-reservations.js';

        if (
            file_exists(
                GFCB_PATH . $reservations_script
            )
        ) {
            wp_register_script(
                'gfcb-account-reservations',
                GFCB_URL . $reservations_script,
                [],
                $version,
                true
            );
        }

        $detail_script_path = 'assets/js/gfcb-account-reservation-detail.js';

        if (
            file_exists(
                GFCB_PATH . $detail_script_path
            )
        ) {
            wp_register_script(
                'gfcb-account-reservation-detail',
                GFCB_URL . $detail_script_path,
                [],
                $version,
                true
            );
        }

        $relative_path = 'assets/js/qrcode.min.js';

        if ( ! file_exists( GFCB_PATH . $relative_path ) ) {
            return;
        }

        wp_enqueue_script(
            'gfcb-qrcode-lib',
            GFCB_URL . $relative_path,
            [],
            $version,
            true
        );

        $order_actions_path = 'assets/js/gfcb-account-order-actions.js';

        if (
            file_exists(
                GFCB_PATH . $order_actions_path
            )
        ) {
            wp_enqueue_script(
                'gfcb-account-order-actions',
                GFCB_URL . $order_actions_path,
                [
                    'gfcb-qrcode-lib',
                ],
                $version,
                true
            );
        }
    }

    public static function render( $atts ): string {
        /*
         * کتابخانه QR فقط زمانی بارگذاری می‌شود که شورتکد
         * [gfcb_my_reservations] واقعاً در صفحه اجرا شده باشد.
         */
        self::enqueue_qr_lib();

        // مسیر مهمان: جستجو با کد پیگیری (از URL یا فرم). نیازی به لاگین نیست.
        if ( ! is_user_logged_in() ) {
            $track = '';
            if ( ! empty( $_GET['gfcb_track'] ) ) {
                $track = sanitize_text_field( wp_unslash( $_GET['gfcb_track'] ) );
            } elseif ( ! empty( $_POST['gfcb_track'] ) ) {
                $track = sanitize_text_field( wp_unslash( $_POST['gfcb_track'] ) );
            }

            if ( $track === '' ) {
                return self::guest_search_form();
            }

            // rate-limit ساده برای جلوگیری از brute-force کد پیگیری.
            $ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'x';
            $key = 'gfcb_track_try_' . md5( $ip );
            $try = (int) get_transient( $key );
            if ( $try >= 15 ) {
                return '<div class="gfcb-my-empty">تعداد تلاش‌ها زیاد بود. لطفاً چند دقیقه بعد دوباره تلاش کنید.</div>' . self::guest_search_form();
            }
            set_transient( $key, $try + 1, 10 * MINUTE_IN_SECONDS );

            $found = GFCB_Reservation::query( [ 'search' => $track, 'limit' => 1 ] );
            $rows  = ( $found && (string) $found[0]->tracking_code === $track ) ? $found : [];

            if ( empty( $rows ) ) {
                return '<div class="gfcb-my-empty">رزروی با این کد پیگیری یافت نشد.</div>' . self::guest_search_form( $track );
            }

            if ( ! empty( $_GET['gfcb_view'] ) && absint( $_GET['gfcb_view'] ) === (int) $rows[0]->id ) {
                return self::guest_search_form( $track ) . self::render_single_reservation( $rows[0], true );
            }

            return self::guest_search_form( $track ) . self::render_list( $rows, true );
        }

        $user_id = get_current_user_id();

        /*
         * ثبت مستقیم Order Request متوقف شده است.
         * درخواست تغییر یا لغو فقط از طریق Ticket انجام می‌شود.
         */

        if ( ! empty( $_GET['gfcb_view'] ) ) {
            $view_id = absint( $_GET['gfcb_view'] );
            $view_r  = $view_id ? GFCB_Reservation::get( $view_id ) : null;

            if ( $view_r && (int) $view_r->user_id === $user_id ) {
                return '<div class="gfcb-my-reservations">'
                    . self::render_single_reservation( $view_r, false )
                    . '</div>';
            }
        }

        $rows = GFCB_Reservation::query( [
            'user_id' => $user_id,
            'limit'   => 100,
            'offset'  => 0,
            'orderby' => 'id',
            'order'   => 'DESC',
        ] );

        return '<div class="gfcb-my-reservations">'
             . '<h2 class="gfcb-my-title">رزروهای من</h2>'
             . self::render_list( $rows, false )
             . '</div>';
    }
    

    /** فرم جستجوی کد پیگیری برای کاربر مهمان (بدون لاگین). */
    private static function guest_search_form( string $value = '' ): string {
        $action = esc_url( get_permalink() );
        $val    = esc_attr( $value );
        $login  = esc_url( wp_login_url( get_permalink() ) );

        return '<div class="gfcb-my-guest">'
             . '<h2 class="gfcb-my-title">پیگیری رزرو</h2>'
             . '<p class="gfcb-my-guest-hint">کد پیگیری رزرو خود را وارد کنید، یا برای مشاهده‌ی همه‌ی رزروها وارد حساب کاربری شوید.</p>'
             . '<form class="gfcb-my-guest-form" method="get" action="' . $action . '">'
             . '<input type="text" name="gfcb_track" value="' . $val . '" placeholder="کد پیگیری" dir="ltr" class="gfcb-my-guest-input" required>'
             . '<button type="submit" class="gfcb-my-guest-btn">جست‌وجو</button>'
             . '</form>'
             . '<a class="gfcb-my-login-link" href="' . $login . '">ورود به حساب کاربری</a>'
             . '</div>';
    }
    



    /** رندر لیست رزروها با تب‌بندی، جستجو، مرتب‌سازی و کارت‌های مدرن. */
    private static function render_list( array $rows, bool $is_guest = false ): string {
        if ( empty( $rows ) ) {
            return '<div class="gfcb-my-empty"><div class="gfcb-my-empty-icon">📋</div><p>رزروی برای نمایش وجود ندارد.</p></div>';
        }

        wp_enqueue_script(
            'gfcb-account-reservation-list'
        );

        $counts = [
            'all'             => 0,
            'awaiting_review' => 0,
            'confirmed'       => 0,
            'refund'          => 0,
            'cancelled'       => 0,
            'requests'        => 0,
            'past'            => 0,
            'future'          => 0,

            /*
             * کلیدهای کارت‌های بالای صفحه.
             */
            'paid'            => 0,
            'pending'         => 0,
        ];


        $request_presence = [];

        foreach ( $rows as $r ) {
            $counts['all']++;

            $groups = self::reservation_groups(
                $r
            );

            foreach ( $groups as $group ) {
                if ( isset( $counts[ $group ] ) ) {
                    $counts[ $group ]++;
                }
            }

            if (
                in_array( 'unpaid', $groups, true )
                || in_array( 'awaiting_review', $groups, true )
            ) {
                $counts['pending']++;
            }

            $reservation_id = (int) $r->id;

            $request_presence[ $reservation_id ] = (
                class_exists( 'GFCB_Order_Requests' )
                && GFCB_Order_Requests::latest_for_reservation(
                    $reservation_id
                ) !== null
            ) || (
                class_exists( 'GFCB_Tickets' )
                && GFCB_Tickets::query(
                    [
                        'user_id'        => (int) $r->user_id,
                        'reservation_id' => $reservation_id,
                        'limit'          => 1,
                        'offset'         => 0,
                    ]
                ) !== []
            );

            if ( $request_presence[ $reservation_id ] ) {
                $counts['requests']++;
            }

            $time_state = self::reservation_time_state( $r );

            if ( $time_state['current'] ) {
                $time_group = $time_state['active'] > 0 || $time_state['future'] > 0
                    ? 'future'
                    : 'past';

                $counts[ $time_group ]++;
            }

            if ( GFCB_Order_Status::holds_inventory( (string) $r->status ) ) {
                $counts['paid']++;

            }
        }
        // نزدیک‌ترین رزرو پرداخت‌شده/تأییدشده در آینده.
        $next_reservation = null;
        $next_ts = 0;

        foreach ( $rows as $r ) {
            if ( (string) $r->status !== GFCB_Order_Status::CONFIRMED ) {
                continue;
            }

            $time_state = self::reservation_time_state( $r );

            if ( ! $time_state['current'] || $time_state['future'] === 0 ) {
                continue;
            }

            $future_periods = array_values(
                array_filter(
                    $time_state['periods'],
                    static fn( array $period ): bool => $period['start'] > time()
                )
            );

            if ( $future_periods === [] ) {
                continue;
            }

            $ts = $future_periods[0]['start'];

            if ( ! $next_ts || $ts < $next_ts ) {
                $next_ts = $ts;
                $next_reservation = $r;
            }
        }
        wp_enqueue_script(
            'gfcb-account-reservations'
        );

        $nonce = wp_create_nonce( 'gfcb_front' );
        $ajax  = admin_url( 'admin-ajax.php' );

        $directions_url = self::directions_url();
        $primary_phone  = self::primary_phone();
        $phones         = self::contact_phones();
        $contact        = self::contact_settings();

        ob_start();
        ?>
        <div
            class="gfcb-my-wrap gfcb-my-wrap-v3"
            data-guest="<?php echo $is_guest ? '1' : '0'; ?>"
            data-gfcb-reservations
            data-gfcb-ajax="<?php echo esc_url( $ajax ); ?>"
            data-gfcb-nonce="<?php echo esc_attr( $nonce ); ?>"
        >

            <?php if ( ! $is_guest ) : ?>
                <div class="gfcb-my-dashboard">
                    <div class="gfcb-my-dash-card">
                        <span class="gfcb-my-dash-num"><?php echo esc_html( self::fa_num( (string) $counts['all'] ) ); ?></span>
                        <span class="gfcb-my-dash-lbl">همه رزروها</span>
                    </div>
                    <div class="gfcb-my-dash-card is-paid">
                        <span class="gfcb-my-dash-num"><?php echo esc_html( self::fa_num( (string) $counts['paid'] ) ); ?></span>
                        <span class="gfcb-my-dash-lbl">پرداخت‌شده</span>
                    </div>
                    <div class="gfcb-my-dash-card is-pending">
                        <span class="gfcb-my-dash-num"><?php echo esc_html( self::fa_num( (string) $counts['pending'] ) ); ?></span>
                        <span class="gfcb-my-dash-lbl">در انتظار</span>
                    </div>
                    <div class="gfcb-my-dash-card is-refund">
                        <span class="gfcb-my-dash-num"><?php echo esc_html( self::fa_num( (string) $counts['refund'] ) ); ?></span>
                        <span class="gfcb-my-dash-lbl">بازگشت وجه</span>
                    </div>

                </div>
            <?php endif; ?>

            <?php if ( $directions_url || $primary_phone || ! empty( $contact['address'] ) ) : ?>
                <div class="gfcb-my-contact-strip">
                    <div class="gfcb-my-contact-main">
                        <?php if ( ! empty( $contact['venue_name'] ) ) : ?>
                            <div class="gfcb-my-contact-title">
                                <?php echo esc_html( $contact['venue_name'] ); ?>
                            </div>
                        <?php endif; ?>

                        <?php if ( ! empty( $contact['address'] ) ) : ?>
                            <div class="gfcb-my-contact-address">
                                <span aria-hidden="true">📍</span>
                                <span><?php echo esc_html( $contact['address'] ); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="gfcb-my-contact-actions">
                        <?php if ( $directions_url ) : ?>
                            <a
                                class="gfcb-my-mini-btn"
                                href="<?php echo esc_url( $directions_url ); ?>"
                                target="_blank"
                                rel="noopener"
                            >مسیریابی با نشان</a>
                        <?php endif; ?>

                        <?php foreach ( $phones as $phone ) : ?>
                            <a
                                class="gfcb-my-mini-btn"
                                href="tel:<?php echo esc_attr( preg_replace( '/\D+/', '', $phone ) ); ?>"
                                dir="ltr"
                            >تماس: <?php echo esc_html( self::fa_num( $phone ) ); ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ( ! $is_guest ) : ?>
                <div class="gfcb-my-toolbar">
                    <div class="gfcb-my-toolbar-tabs">
                        <div class="gfcb-my-toolbar-section-head">
                            <div>
                                <strong>فیلتر سفارش‌ها</strong>
                                <span>سفارش‌ها را براساس وضعیت مشاهده کنید.</span>
                            </div>

                            <span class="gfcb-my-visible-count" aria-live="polite">
                                <?php
                                echo esc_html(
                                    self::fa_num(
                                        (string) (
                                            $counts['all']
                                            ?? 0
                                        )
                                    )
                                );
                                ?>
                                سفارش
                            </span>
                        </div>

                        <div class="gfcb-my-tabs-wrap">
                            <div class="gfcb-my-tabs" role="tablist" aria-label="فیلتر وضعیت سفارش‌ها">
                                <?php
                                $tab_defs = [
                                    'all'             => 'همه',
                                    'awaiting_review' => 'در انتظار تأیید',
                                    'confirmed'       => 'تأییدشده',
                                    'cancelled'       => 'لغوشده / ردشده',
                                    'refund'          => 'بازگشت وجه',
                                    'requests'        => 'درخواست‌ها',
                                ];

                                foreach (
                                    $tab_defs
                                    as $tab_key => $tab_label
                                ) :
                                    $tab_count = (int) (
                                        $counts[ $tab_key ]
                                        ?? 0
                                    );
                                    ?>

                                    <?php if ( $tab_key === 'refund' ) : ?>
                                        <div
                                            class="gfcb-my-tab-pair"
                                            role="group"
                                            aria-label="پیگیری سفارش"
                                        >
                                    <?php endif; ?>

                                    <button
                                        type="button"
                                        class="gfcb-my-tab<?php echo $tab_key === 'all' ? ' is-active' : ''; ?>"
                                        data-filter="<?php echo esc_attr( $tab_key ); ?>"
                                        aria-pressed="<?php echo $tab_key === 'all' ? 'true' : 'false'; ?>"
                                    >
                                        <span class="gfcb-my-tab-label">
                                            <?php echo esc_html( $tab_label ); ?>
                                        </span>

                                        <span class="gfcb-my-tab-count">
                                            <?php
                                            echo esc_html(
                                                self::fa_num(
                                                    (string) $tab_count
                                                )
                                            );
                                            ?>
                                        </span>
                                    </button>

                                    <?php if ( $tab_key === 'requests' ) : ?>
                                        </div>
                                    <?php endif; ?>

                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="gfcb-my-tools">
                        <label class="gfcb-my-search-wrap">
                            <span class="dashicons dashicons-search" aria-hidden="true"></span>

                            <span class="screen-reader-text">
                                جستجو در سفارش‌ها
                            </span>

                            <input
                                type="search"
                                class="gfcb-my-search"
                                placeholder="نام تقویم، شماره رزرو یا کد پیگیری..."
                                autocomplete="off"
                            >
                        </label>

                        <label class="gfcb-my-sort-wrap">
                            <span class="gfcb-my-sort-label">
                                مرتب‌سازی
                            </span>

                            <select class="gfcb-my-sort" aria-label="مرتب‌سازی سفارش‌ها">
                                <option value="newest">جدیدترین سفارش</option>
                                <option value="oldest">قدیمی‌ترین سفارش</option>
                                <option value="amount_desc">بیشترین مبلغ</option>
                                <option value="amount_asc">کمترین مبلغ</option>
                            </select>
                        </label>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ( ! $is_guest && $next_reservation ) : ?>
                <?php
                $next_cal = GFCB_DB::get_calendar( (int) $next_reservation->calendar_id );
                $next_meta = self::calendar_meta( (int) $next_reservation->calendar_id );
                $next_countdown = self::countdown_label( $next_reservation );
                ?>
                <div class="gfcb-my-next-box">
                    <div class="gfcb-my-next-icon"><?php echo esc_html( self::calendar_icon( $next_meta['type'] ?? '' ) ); ?></div>
                    <div class="gfcb-my-next-main">
                        <div class="gfcb-my-next-title">نزدیک‌ترین رزرو فعال شما</div>
                        <div class="gfcb-my-next-sub">
                            <strong><?php echo esc_html( $next_cal->name ?? ( 'تقویم #' . $next_reservation->calendar_id ) ); ?></strong>
                            <?php if ( $next_countdown ) : ?>
                                <span><?php echo esc_html( $next_countdown ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="gfcb-my-next-actions">
                        <?php
                        if (
                            ! $is_guest
                            && class_exists(
                                'GFCB_Account_Shortcode'
                            )
                        ) {
                            $next_detail_url = GFCB_Account_Shortcode::account_url(
                                'reservations',
                                [
                                    'gfcb_view' => (int) $next_reservation->id,
                                ]
                            );
                        } elseif (
                            class_exists(
                                'GFCB_Account_Shortcode'
                            )
                        ) {
                            $next_detail_url = GFCB_Account_Shortcode::account_url(
                                'dashboard',
                                [
                                    'gfcb_track' => (string) $next_reservation->tracking_code,
                                    'gfcb_view'  => (int) $next_reservation->id,
                                ]
                            );
                        } else {
                            $next_detail_url = home_url( '/' );
                        }
                        ?>
                        <a class="gfcb-my-mini-btn" href="<?php echo esc_url( $next_detail_url ); ?>">مشاهده رزرو</a>
                    </div>
                </div>
            <?php endif; ?>
            <div class="gfcb-my-list">
                <?php foreach ( $rows as $r ) : ?>
                    <?php
                    $cal  = GFCB_DB::get_calendar( (int) $r->calendar_id );
                    $txn  = self::latest_transaction( (int) $r->id );
                    $meta = self::calendar_meta( (int) $r->calendar_id );
                    $first_dt = self::first_reservation_datetime( $r );

                    $time_state = self::reservation_time_state( $r );
                    $timeline_group = '';

                    if ( $time_state['current'] ) {
                        $timeline_group = $time_state['active'] > 0 || $time_state['future'] > 0
                            ? 'future'
                            : 'past';
                    }

                    $groups = self::reservation_groups(
                        $r
                    );

                    $group = $groups[0] ?? 'other';
                    $groups_attr = implode(
                        ' ',
                        $groups
                    );
                    $has_request = ! empty(
                        $request_presence[ (int) $r->id ]
                    );

                    $can_repay = GFCB_Order::can_retry_payment(
                        $r
                    );

                    $search_blob = implode( ' ', [
                        $cal->name ?? '',
                        $meta['type_label'] ?? '',
                        $r->booking_number ?? '',
                        $r->tracking_code ?? '',
                        $r->customer_email ?? '',
                        $r->customer_mobile ?? '',
                    ] );

                    $countdown = self::countdown_label( $r );
                    $ics_url   = self::calendar_ics_url( $r );
                    if (
                        ! $is_guest
                        && class_exists(
                            'GFCB_Account_Shortcode'
                        )
                    ) {
                        $detail_url = GFCB_Account_Shortcode::account_url(
                            'reservations',
                            [
                                'gfcb_view' => (int) $r->id,
                            ]
                        );
                    } elseif (
                        class_exists(
                            'GFCB_Account_Shortcode'
                        )
                    ) {
                        $detail_url = GFCB_Account_Shortcode::account_url(
                            'dashboard',
                            [
                                'gfcb_track' => (string) $r->tracking_code,
                                'gfcb_view'  => (int) $r->id,
                            ]
                        );
                    } else {
                        $detail_url = home_url( '/' );
                    }
                    ?>
                    <article
                        id="reservation-<?php echo esc_attr( (int) $r->id ); ?>"
                        class="gfcb-my-row gfcb-my-row-line gfcb-grp-<?php echo esc_attr( $group ); ?> <?php echo $timeline_group ? 'gfcb-time-' . esc_attr( $timeline_group ) : ''; ?>"
                        data-rid="<?php echo esc_attr( (int) $r->id ); ?>"
                        data-group="<?php echo esc_attr( $groups_attr ); ?>"
                        data-request="<?php echo $has_request ? '1' : '0'; ?>"
                        data-time="<?php echo esc_attr( $timeline_group ); ?>"
                        data-date="<?php echo esc_attr( (string) strtotime( (string) $r->created_at ) ); ?>"
                        data-amount="<?php echo esc_attr( (float) $r->amount ); ?>"
                        data-search="<?php echo esc_attr( mb_strtolower( $search_blob ) ); ?>"
                    >
                        <div class="gfcb-my-line-main">
                            <div class="gfcb-my-row-icon" aria-hidden="true">
                                <?php echo esc_html( self::calendar_icon( $meta['type'] ?? '' ) ); ?>
                            </div>

                            <div class="gfcb-my-line-title">
                                <a href="<?php echo esc_url( $detail_url ); ?>">
                                    <strong><?php echo esc_html( $cal->name ?? ( 'تقویم #' . $r->calendar_id ) ); ?></strong>
                                </a>

                                <span>
                                    <?php echo esc_html( $meta['type_label'] ); ?>
                                    —
                                    <?php echo esc_html( self::fa_num( $r->booking_number ?: ( '#' . $r->id ) ) ); ?>
                                </span>

                                <?php if ( $has_request ) : ?>
                                    <span>
                                        <?php echo esc_html__( 'دارای تیکت یا درخواست مرتبط', 'gfcb' ); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="gfcb-my-line-status">
                            <?php echo self::order_status_badge( $r ); ?>
                        </div>

                        <div class="gfcb-my-line-summary">
                            <b>
                                <?php echo esc_html( self::fa_num( number_format( (float) $r->amount ) ) ); ?>
                                <?php echo esc_html( self::currency_label( (string) $r->currency ) ); ?>
                            </b>

                            <span>
                                تاریخ رزرو:
                                <?php
                                echo esc_html(
                                    $first_dt !== ''
                                        ? self::fa_num(
                                            GFCB_Account_Date::date(
                                                $first_dt
                                            )
                                        )
                                        : '—'
                                );
                                ?>
                            </span>
                        </div>

                        <div class="gfcb-my-line-track">
                            <span>کد پیگیری</span>

                            <b dir="ltr">
                                <?php
                                echo esc_html(
                                    (string) (
                                        $r->tracking_code
                                        ?: '—'
                                    )
                                );
                                ?>
                            </b>
                        </div>

                        <div class="gfcb-my-line-actions">
                            <?php if ( $can_repay ) : ?>
                                <button
                                    type="button"
                                    class="gfcb-repay-btn"
                                    data-rid="<?php echo esc_attr( (int) $r->id ); ?>"
                                    data-track="<?php echo esc_attr( $is_guest ? (string) $r->tracking_code : '' ); ?>"
                                >
                                    پرداخت مجدد
                                </button>
                            <?php endif; ?>

                            <a
                                class="gfcb-my-detail-link"
                                href="<?php echo esc_url( $detail_url ); ?>"
                            >
                                مشاهده
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="gfcb-my-noresult" hidden>موردی مطابق فیلتر یا جستجو پیدا نشد.</div>

        </div>
        <?php
        return ob_get_clean();
    }

    private static function render_reservation_summary(
        object $reservation,
        ?object $transaction
    ): string {
        $customer_data = is_array(
            $reservation->customer_data
        )
            ? $reservation->customer_data
            : [];

        $customer_name = trim(
            (string) (
                $customer_data['first_name']
                ?? ''
            )
            . ' '
            . (string) (
                $customer_data['last_name']
                ?? ''
            )
        );

        if ( $customer_name === '' ) {
            $customer_name = 'ثبت نشده';
        }

        $booking_number = (string) (
            $reservation->booking_number
            ?: '#' . $reservation->id
        );

        $email = (string) (
            $reservation->customer_email
            ?: 'ثبت نشده'
        );

        $mobile = (string) (
            $reservation->customer_mobile
            ?: 'ثبت نشده'
        );

        $currency = self::currency_label(
            (string) $reservation->currency
        );

        $amount_raw = number_format(
            (float) $reservation->amount
        ) . ' ' . $currency;

        $amount_display = self::fa_num(
            number_format(
                (float) $reservation->amount
            )
        ) . ' ' . $currency;

        $tracking_code = (string) (
            $reservation->tracking_code
            ?: '—'
        );

        $bank_reference = $transaction
            ? (string) (
                $transaction->ref_id
                ?: '—'
            )
            : '—';

        $rows = [
            [
                'label'    => 'شماره رزرو',
                'display'  => self::fa_num(
                    $booking_number
                ),
                'copy'     => $booking_number,
                'ltr'      => true,
            ],
            [
                'label'    => 'نام و نام خانوادگی',
                'display'  => $customer_name,
                'copy'     => $customer_name,
                'ltr'      => false,
            ],
            [
                'label'    => 'ایمیل',
                'display'  => $email,
                'copy'     => $email !== 'ثبت نشده'
                    ? $email
                    : '',
                'ltr'      => true,
            ],
            [
                'label'    => 'شماره تلفن',
                'display'  => self::fa_num(
                    $mobile
                ),
                'copy'     => $mobile !== 'ثبت نشده'
                    ? $mobile
                    : '',
                'ltr'      => true,
            ],
            [
                'label'    => 'مبلغ سفارش',
                'display'  => $amount_display,
                'copy'     => $amount_raw,
                'ltr'      => false,
            ],
            [
                'label'    => 'کد پیگیری سفارش',
                'display'  => self::fa_num(
                    $tracking_code
                ),
                'copy'     => $tracking_code !== '—'
                    ? $tracking_code
                    : '',
                'ltr'      => true,
            ],
            [
                'label'    => 'کد رهگیری بانک',
                'display'  => self::fa_num(
                    $bank_reference
                ),
                'copy'     => $bank_reference !== '—'
                    ? $bank_reference
                    : '',
                'ltr'      => true,
            ],
            [
                'label'    => 'تاریخ ثبت',
                'display'  => self::format_datetime(
                    (string) $reservation->created_at
                ),
                'copy'     => '',
                'ltr'      => false,
            ],
        ];

        ob_start();
        ?>

        <div class="gfcb-my-summary-grid">
            <?php foreach ( $rows as $row ) : ?>
                <div class="gfcb-my-summary-field">
                    <span class="gfcb-my-summary-label">
                        <?php echo esc_html( $row['label'] ); ?>
                    </span>

                    <b<?php echo $row['ltr'] ? ' dir="ltr"' : ''; ?>>
                        <?php echo esc_html( $row['display'] ); ?>
                    </b>

                    <?php if ( $row['copy'] !== '' ) : ?>
                        <button
                            type="button"
                            class="gfcb-my-copy-button"
                            data-copy="<?php echo esc_attr( $row['copy'] ); ?>"
                            aria-label="<?php echo esc_attr( 'کپی ' . $row['label'] ); ?>"
                            title="<?php echo esc_attr( 'کپی ' . $row['label'] ); ?>"
                        >
                            <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                        </button>
                    <?php else : ?>
                        <span class="gfcb-my-copy-placeholder" aria-hidden="true"></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php

        return ob_get_clean();
    }

    private static function render_reservation_reminder_bar(
        object $reservation
    ): string {
        if (
            ! GFCB_Order_Status::holds_inventory(
                (string) $reservation->status
            )
        ) {
            return '';
        }

        $state = self::reservation_time_state( $reservation );
        $current = $state['current'];

        if ( ! $current ) {
            return '';
        }

        $active = $state['active'] > 0;
        $finished = ! $active && $state['future'] === 0;

        $bar_state = $finished
            ? 'is-past'
            : ( $active ? 'is-active' : 'is-upcoming' );

        $heading = $finished
            ? 'رزرو پایان‌یافته'
            : ( $active ? 'در حال استفاده' : 'رزرو پیش رو' );

        $target = $active
            ? $current['end']
            : $current['start'];

        $remaining_label = $finished
            ? 'تمام واحدها پایان یافته‌اند'
            : human_time_diff( time(), $target )
                . (
                    $active
                        ? ' تا پایان واحد جاری'
                        : ' تا شروع واحد بعدی'
                );

        $summary = sprintf(
            '%s واحد؛ %s پایان‌یافته، %s جاری، %s پیش رو',
            count( $state['periods'] ),
            $state['past'],
            $state['active'],
            $state['future']
        );

        ob_start();
        ?>
        <div
            class="gfcb-my-reminder-bar <?php echo esc_attr( $bar_state ); ?>"
            data-reservation-periods="<?php echo esc_attr( wp_json_encode( $state['periods'] ) ); ?>"
            data-server-now="<?php echo esc_attr( (string) time() ); ?>"
        >
            <span class="gfcb-my-reminder-icon" aria-hidden="true">
                <span class="dashicons dashicons-calendar-alt"></span>
            </span>

            <div class="gfcb-my-reminder-content">
                <strong><?php echo esc_html( $heading ); ?></strong>

                <span class="gfcb-my-reminder-start">
                    <?php
                    echo esc_html(
                        $current['main'] . ' — ' . $current['sub']
                    );
                    ?>
                </span>

                <small class="gfcb-my-reminder-summary">
                    <?php echo esc_html( self::fa_num( $summary ) ); ?>
                </small>
            </div>

            <span class="gfcb-my-reminder-countdown">
                <?php echo esc_html( self::fa_num( $remaining_label ) ); ?>
            </span>
        </div>
        <?php

        return ob_get_clean();
    }

    /** صفحه‌ی جزئیات جداگانه‌ی یک رزرو در پنل پیگیری. */
    private static function render_single_reservation( object $r, bool $is_guest = false ): string {
        wp_enqueue_script(
            'gfcb-account-reservation-detail'
        );

        $cal  = GFCB_DB::get_calendar( (int) $r->calendar_id );
        $txn  = self::latest_transaction( (int) $r->id );
        $meta = self::calendar_meta( (int) $r->calendar_id );

        $directions_url = self::directions_url();
        $primary_phone  = self::primary_phone();
        $contact        = self::contact_settings();
        $ics_url = self::calendar_ics_url( $r );

        $can_repay = GFCB_Order::can_retry_payment(
            $r
        );

        $workflow_details_html = self::render_workflow_details(
            $r
        );

        $workflow_timeline_html = self::render_workflow_timeline(
            $r
        );

        $back_url = GFCB_Account_Shortcode::account_url(
            'reservations'
        );

        if ( $is_guest ) {
            $back_url = GFCB_Account_Shortcode::account_url(
                'dashboard',
                ! empty( $r->tracking_code )
                    ? [
                        'gfcb_track' => (string) $r->tracking_code,
                    ]
                    : []
            );
        }

        ob_start();
        ?>
        <div
            class="gfcb-my-single gfcb-my-v3"
            dir="rtl"
            data-gfcb-detail
            data-gfcb-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
            data-gfcb-nonce="<?php echo esc_attr( wp_create_nonce( 'gfcb_front' ) ); ?>"
        >
            <div class="gfcb-my-single-head">
                <a class="gfcb-my-back-link" href="<?php echo esc_url( $back_url ); ?>">‹ بازگشت به رزروها</a>

                <div class="gfcb-my-single-title-row">
                    <div class="gfcb-my-cal-icon"><?php echo esc_html( self::calendar_icon( $meta['type'] ?? '' ) ); ?></div>
                    <div class="gfcb-my-single-headinfo">
                        <h2><?php echo esc_html( $cal->name ?? ( 'تقویم #' . $r->calendar_id ) ); ?></h2>
                        <div class="gfcb-my-single-meta">
                            <span><?php echo esc_html( $meta['type_label'] ); ?></span>
                            <span>شماره رزرو: <b dir="ltr"><?php echo esc_html( self::fa_num( $r->booking_number ?: ( '#' . $r->id ) ) ); ?></b></span>
                        </div>
                    </div>
                    <div class="gfcb-my-single-status">
                        <?php echo self::order_status_badge( $r ); ?>
                    </div>

                    <div class="gfcb-my-head-actions">
                        <?php if ( $can_repay ) : ?>
                            <button type="button" class="gfcb-head-btn gfcb-repay-btn" data-rid="<?php echo (int) $r->id; ?>" data-track="<?php echo esc_attr( $is_guest ? (string) $r->tracking_code : '' ); ?>"><span class="gfcb-head-btn-ico">💳</span>پرداخت مجدد</button>
                        <?php endif; ?>

                        <?php
                        $gcal_url = self::google_calendar_url( $r );
                        if (
                            $gcal_url
                            && $r->status === GFCB_Order_Status::CONFIRMED
                        ) :
                        ?>
                            <a class="gfcb-head-btn" href="<?php echo esc_url( $gcal_url ); ?>" target="_blank" rel="noopener"><span class="gfcb-head-btn-ico">📅</span>افزودن به تقویم گوگل</a>
                        <?php endif; ?>

                        <?php if ( ! empty( $r->paid_at ) ) : ?>
                            <button type="button" class="gfcb-head-btn gfcb-my-print-btn"><span class="gfcb-head-btn-ico">🖨️</span>چاپ</button>
                        <?php endif; ?>

                        <?php if ( ! empty( $r->tracking_code ) ) : ?>
                            <?php
                            $track_url = class_exists(
                                'GFCB_Account_Shortcode'
                            )
                                ? GFCB_Account_Shortcode::account_url(
                                    'dashboard',
                                    [
                                        'gfcb_track' => (string) $r->tracking_code,
                                        'gfcb_view'  => (int) $r->id,
                                    ]
                                )
                                : home_url( '/' );
                            ?>

                            <div class="gfcb-qr-wrap">
                                <button type="button" class="gfcb-head-btn gfcb-qr-toggle"><span class="gfcb-head-btn-ico">▦</span>کد QR</button>
                                <div class="gfcb-qr-pop" hidden>
                                    <div class="gfcb-my-qr-box" data-qr="<?php echo esc_attr( $track_url ); ?>"></div>
                                    <span class="gfcb-my-qr-cap">اسکن برای پیگیری رزرو</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ( $directions_url || $primary_phone || ! empty( $contact['address'] ) ) : ?>
                    <div class="gfcb-my-head-contactbar">
                        <div class="gfcb-my-head-contactbar-text">
                            <?php if ( ! empty( $contact['venue_name'] ) ) : ?>
                                <b class="gfcb-my-head-venue"><?php echo esc_html( $contact['venue_name'] ); ?></b>
                            <?php endif; ?>
                            <?php if ( ! empty( $contact['address'] ) ) : ?>
                                <span class="gfcb-my-head-addr">📍 <?php echo esc_html( $contact['address'] ); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="gfcb-my-head-contactbar-links">
                            <?php if ( $directions_url ) : ?>
                                <a class="gfcb-my-mini-btn" href="<?php echo esc_url( $directions_url ); ?>" target="_blank" rel="noopener">مسیریابی با نشان</a>
                            <?php endif; ?>
                            <?php foreach ( self::contact_phones() as $phone ) : ?>
                                <a class="gfcb-my-mini-btn" href="tel:<?php echo esc_attr( preg_replace( '/\D+/', '', $phone ) ); ?>" dir="ltr">تماس: <?php echo esc_html( self::fa_num( $phone ) ); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php
            echo self::render_reservation_reminder_bar(
                $r
            );
            ?>

            <div class="gfcb-my-single-layout">

                <!-- سطر اول: خلاصه رزرو و جزئیات مالی -->
                <div class="gfcb-my-single-row gfcb-my-single-row-2">
                    <section class="gfcb-my-single-card">
                        <div class="gfcb-my-card-heading">
                            <div>
                                <span>اطلاعات اصلی سفارش و مشتری</span>
                                <h3>خلاصه رزرو</h3>
                            </div>
                        </div>

                        <?php
                        echo self::render_reservation_summary(
                            $r,
                            $txn
                        );
                        ?>
                    </section>

                    <section class="gfcb-my-single-card">
                        <div class="gfcb-my-card-heading">
                            <div>
                                <span>صورت‌حساب سفارش</span>
                                <h3>جزئیات مالی</h3>
                            </div>

                            <?php if ( $txn ) : ?>
                                <span class="gfcb-my-transaction-status gfcb-my-transaction-status-<?php
                                echo esc_attr(
                                    sanitize_key(
                                        (string) (
                                            $txn->status
                                            ?? 'pending'
                                        )
                                    )
                                );
                                ?>">
                                    <?php
                                    echo esc_html(
                                        self::transaction_status_label(
                                            (string) (
                                                $txn->status
                                                ?? ''
                                            )
                                        )
                                    );
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php
                        echo self::render_financial_summary(
                            $r,
                            false
                        );
                        ?>

                        <?php if ( $txn ) : ?>
                            <div class="gfcb-my-payment-meta">
                                <div>
                                    <span>درگاه</span>
                                    <b dir="ltr">
                                        <?php
                                        echo esc_html(
                                            (string) (
                                                $txn->gateway
                                                ?: '—'
                                            )
                                        );
                                        ?>
                                    </b>
                                </div>

                                <div>
                                    <span>کد رهگیری بانک</span>
                                    <b dir="ltr">
                                        <?php
                                        echo esc_html(
                                            self::fa_num(
                                                (string) (
                                                    $txn->ref_id
                                                    ?: '—'
                                                )
                                            )
                                        );
                                        ?>
                                    </b>
                                </div>

                                <div>
                                    <span>زمان تأیید</span>
                                    <b>
                                        <?php
                                        echo ! empty( $txn->verified_at )
                                            ? esc_html(
                                                self::format_datetime(
                                                    (string) $txn->verified_at
                                                )
                                            )
                                            : '—';
                                        ?>
                                    </b>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <?php
                $adjustments_html = self::render_reschedule_adjustments(
                    $r
                );

                if ( $adjustments_html !== '' ) :
                ?>
                    <section class="gfcb-my-single-card gfcb-my-single-row">
                        <div class="gfcb-my-card-heading">
                            <div>
                                <span>تسویه‌های مربوط به تغییر تاریخ یا ساعت</span>
                                <h3>اختلاف مالی تغییر رزرو</h3>
                            </div>
                        </div>

                        <?php echo $adjustments_html; ?>
                    </section>
                <?php endif; ?>

                <?php
                $addons_html = self::render_addons_detail(
                    $r
                );
                ?>

                <!-- سطر دوم: اطلاعات مشتری و واحدهای رزرو -->
                <div class="gfcb-my-single-row gfcb-my-single-row-2 gfcb-my-customer-units-row">
                    <section class="gfcb-my-single-card">
                        <div class="gfcb-my-card-heading">
                            <div>
                                <span>اطلاعات ثبت‌شده هنگام ایجاد سفارش</span>
                                <h3>اطلاعات مشتری</h3>
                            </div>
                        </div>

                        <?php echo self::render_customer_info( $r ); ?>
                    </section>

                    <section class="gfcb-my-single-card">
                        <div class="gfcb-my-card-heading">
                            <div>
                                <span>واحدهای رزروشده</span>

                                <h3>
                                    <?php
                                    echo esc_html(
                                        $cal->name
                                        ?? (
                                            'تقویم #'
                                            . $r->calendar_id
                                        )
                                    );
                                    ?>
                                </h3>
                            </div>

                            <span class="gfcb-my-calendar-type-chip">
                                <?php echo esc_html( $meta['type_label'] ); ?>
                            </span>
                        </div>

                        <?php echo self::render_items( $r ); ?>
                    </section>
                </div>

                <!-- سطر ماقبل آخر: افزودنی‌ها، وضعیت و روند سفارش -->
                <?php if (
                    $workflow_details_html !== ''
                    || $workflow_timeline_html !== ''
                    || $addons_html !== ''
                ) : ?>
                    <div class="gfcb-my-single-row gfcb-my-order-lower-grid">
                        <div class="gfcb-my-order-lower-main">
                            <section class="gfcb-my-single-card gfcb-my-workflow-addons-card">
                                <div class="gfcb-my-card-heading">
                                    <div>
                                        <span>خدمات و امکانات انتخاب‌شده</span>
                                        <h3>افزودنی‌ها</h3>
                                    </div>
                                </div>

                                <?php if ( $addons_html !== '' ) : ?>
                                    <?php echo $addons_html; ?>
                                <?php else : ?>
                                    <div class="gfcb-my-empty">
                                        افزودنی‌ای برای این سفارش ثبت نشده است.
                                    </div>
                                <?php endif; ?>
                            </section>

                            <section class="gfcb-my-single-card gfcb-my-workflow-status-card">
                                <div class="gfcb-my-card-heading">
                                    <div>
                                        <span>وضعیت فعلی بخش‌های سفارش</span>
                                        <h3>وضعیت سفارش</h3>
                                    </div>
                                </div>

                                <?php if ( $workflow_details_html !== '' ) : ?>
                                    <?php echo $workflow_details_html; ?>
                                <?php else : ?>
                                    <div class="gfcb-my-empty">
                                        اطلاعات وضعیت سفارش در دسترس نیست.
                                    </div>
                                <?php endif; ?>
                            </section>
                        </div>

                        <section class="gfcb-my-single-card gfcb-my-workflow-timeline-card">
                            <div class="gfcb-my-card-heading">
                                <div>
                                    <span>رویدادها و درخواست‌های ثبت‌شده</span>
                                    <h3>روند سفارش</h3>
                                </div>
                            </div>

                            <?php if ( $workflow_timeline_html !== '' ) : ?>
                                <?php echo $workflow_timeline_html; ?>
                            <?php else : ?>
                                <div class="gfcb-my-empty">
                                    تاریخچه‌ای برای این سفارش ثبت نشده است.
                                </div>
                            <?php endif; ?>
                        </section>
                    </div>
                <?php endif; ?>


                <!-- آخرین سطر: درخواست و گفتگو -->
                <?php
                $request_html = self::render_request_box(
                    $r,
                    $is_guest
                );

                if ( $request_html !== '' ) :
                ?>
                    <section class="gfcb-my-single-card gfcb-my-single-row gfcb-my-request-section gfcb-no-print">
                        <div class="gfcb-my-card-heading">
                            <div>
                                <span>درخواست‌ها، پاسخ‌ها و گفتگوهای ثبت‌شده</span>
                                <h3>درخواست لغو یا تغییر</h3>
                            </div>
                        </div>

                        <?php echo $request_html; ?>
                    </section>
                <?php endif; ?>

            </div>

        </div>
        <?php
        return ob_get_clean();
    }


    private static function latest_transaction( int $reservation_id ): ?object {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . GFCB_DB::transactions_table() . "
             WHERE reservation_id = %d
             ORDER BY id DESC
             LIMIT 1",
            $reservation_id
        ) );

        return $row ?: null;
    }
    
    private static function render_addons_detail(
        object $reservation
    ): string {
        $addons = is_array(
            $reservation->addon_items
        )
            ? $reservation->addon_items
            : [];

        if ( empty( $addons ) ) {
            return '';
        }

        $items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        $units_count = 0;

        foreach (
            [
                'dates',
                'slots',
                'anchors',
            ]
            as $items_key
        ) {
            if (
                ! empty( $items[ $items_key ] )
                && is_array( $items[ $items_key ] )
            ) {
                $units_count = count(
                    $items[ $items_key ]
                );

                break;
            }
        }

        $units_count = max(
            1,
            $units_count
        );

        $users_count = max(
            1,
            (int) (
                $reservation->users_count
                ?? 1
            )
        );

        $currency = self::currency_label(
            (string) $reservation->currency
        );

        ob_start();
        ?>

        <div class="gfcb-my-addons-table">
            <div class="gfcb-my-addons-head">
                <span>افزودنی</span>
                <span>مبنای قیمت</span>
                <span>تعداد</span>
                <span>قیمت واحد</span>
                <span>مبلغ کل</span>
            </div>

            <?php foreach ( $addons as $addon ) : ?>
                <?php
                if ( ! is_array( $addon ) ) {
                    continue;
                }

                $basis = sanitize_key(
                    (string) (
                        $addon['basis']
                        ?? 'flat'
                    )
                );

                if (
                    isset( $addon['quantity'] )
                    && is_numeric(
                        $addon['quantity']
                    )
                ) {
                    $quantity = max(
                        0.0,
                        (float) $addon['quantity']
                    );

                } elseif (
                    $basis === 'per_person'
                ) {
                    $quantity = $users_count;

                } elseif (
                    $basis === 'per_person_unit'
                ) {
                    $quantity = $users_count
                        * $units_count;

                } else {
                    $quantity = 1;
                }

                $unit_price = (float) (
                    $addon['unit_price']
                    ?? $addon['price']
                    ?? 0
                );

                $line_total = (float) (
                    $addon['line_total']
                    ?? $unit_price * $quantity
                );

                $basis_label = class_exists( 'GFCB_Addons' )
                    ? GFCB_Addons::basis_label(
                        $basis
                    )
                    : (
                        $basis === 'per_person'
                            ? 'تعداد افراد'
                            : (
                                $basis === 'per_person_unit'
                                    ? 'افراد × واحد رزرو'
                                    : 'مبلغ ثابت'
                            )
                    );

                if (
                    $basis === 'per_person_unit'
                    && (
                        $addon['unit_type'] ?? ''
                    ) === 'hour'
                ) {
                    $basis_label = 'تعداد افراد × ساعت';
                }
                ?>

                <div class="gfcb-my-addon-row">
                    <strong>
                        <?php
                        echo esc_html(
                            (string) (
                                $addon['name']
                                ?? 'افزودنی'
                            )
                        );
                        ?>
                    </strong>

                    <span>
                        <?php echo esc_html( $basis_label ); ?>
                    </span>

                    <span>
                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    $quantity,
                                    $quantity == floor( $quantity )
                                        ? 0
                                        : 1
                                )
                            )
                        );
                        ?>
                    </span>

                    <span>
                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    $unit_price
                                )
                            )
                        );
                        ?>

                        <?php echo esc_html( $currency ); ?>
                    </span>

                    <b>
                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    $line_total
                                )
                            )
                        );
                        ?>

                        <?php echo esc_html( $currency ); ?>
                    </b>
                </div>
            <?php endforeach; ?>

            <div class="gfcb-my-addons-total">
                <span>جمع افزودنی‌ها</span>

                <strong>
                    <?php
                    echo esc_html(
                        self::fa_num(
                            number_format(
                                (float) (
                                    $reservation->addons_total
                                    ?? 0
                                )
                            )
                        )
                    );
                    ?>

                    <?php echo esc_html( $currency ); ?>
                </strong>
            </div>
        </div>

        <?php

        return ob_get_clean();
    }
    
    private static function render_customer_info(
        object $reservation
    ): string {
        $customer_data = is_array(
            $reservation->customer_data
        )
            ? $reservation->customer_data
            : [];

        $schema = is_array(
            $customer_data['_field_schema']
            ?? null
        )
            ? $customer_data['_field_schema']
            : [];

        $rows = [];
        $rendered_keys = [];

        $first_name = trim(
            (string) (
                $customer_data['first_name']
                ?? ''
            )
        );

        $last_name = trim(
            (string) (
                $customer_data['last_name']
                ?? ''
            )
        );

        $customer_name = trim(
            $first_name . ' ' . $last_name
        );

        if ( $customer_name !== '' ) {
            $rows[] = [
                'label' => 'نام و نام خانوادگی',
                'value' => esc_html( $customer_name ),
                'class' => '',
            ];
        }

        $email = trim(
            (string) (
                $reservation->customer_email
                ?? ''
            )
        );

        if ( $email !== '' ) {
            $rows[] = [
                'label' => 'ایمیل',
                'value' => '<a dir="ltr" href="mailto:'
                    . esc_attr( $email )
                    . '">'
                    . esc_html( $email )
                    . '</a>',
                'class' => 'is-ltr',
            ];
        }

        $mobile = trim(
            (string) (
                $reservation->customer_mobile
                ?? ''
            )
        );

        if ( $mobile !== '' ) {
            $rows[] = [
                'label' => 'شماره موبایل',
                'value' => '<a dir="ltr" href="tel:'
                    . esc_attr(
                        preg_replace(
                            '/\D+/',
                            '',
                            $mobile
                        )
                    )
                    . '">'
                    . esc_html(
                        self::fa_num(
                            $mobile
                        )
                    )
                    . '</a>',
                'class' => 'is-ltr',
            ];
        }

        foreach (
            [
                'first_name',
                'last_name',
                'email',
                'customer_email',
                'mobile',
                'customer_mobile',
            ]
            as $system_key
        ) {
            $rendered_keys[ $system_key ] = true;
        }

        foreach ( $schema as $key => $field ) {
            $key = sanitize_key(
                (string) $key
            );

            if (
                $key === ''
                || isset( $rendered_keys[ $key ] )
                || ! array_key_exists(
                    $key,
                    $customer_data
                )
            ) {
                continue;
            }

            $system = sanitize_key(
                (string) (
                    $field['system']
                    ?? ''
                )
            );

            if (
                in_array(
                    $system,
                    [
                        'first_name',
                        'last_name',
                        'email',
                        'mobile',
                    ],
                    true
                )
            ) {
                $rendered_keys[ $key ] = true;
                continue;
            }

            $value = $customer_data[ $key ];

            if (
                $value === ''
                || $value === null
                || $value === []
            ) {
                continue;
            }

            $rows[] = [
                'label' => sanitize_text_field(
                    (string) (
                        $field['label']
                        ?? self::customer_field_label(
                            $key
                        )
                    )
                ),

                'value' => self::customer_field_value(
                    $value,
                    sanitize_key(
                        (string) (
                            $field['type']
                            ?? 'text'
                        )
                    )
                ),

                'class' => '',
            ];

            $rendered_keys[ $key ] = true;
        }

        foreach ( $customer_data as $key => $value ) {
            $key = (string) $key;

            if (
                $key === ''
                || str_starts_with( $key, '_' )
                || isset( $rendered_keys[ $key ] )
                || $value === ''
                || $value === null
                || $value === []
            ) {
                continue;
            }

            $rows[] = [
                'label' => self::customer_field_label(
                    $key
                ),
                'value' => self::customer_field_value(
                    $value,
                    'text'
                ),
                'class' => '',
            ];

            $rendered_keys[ $key ] = true;
        }

        if ( empty( $rows ) ) {
            return '<div class="gfcb-my-empty">اطلاعات مشتری ثبت نشده است.</div>';
        }

        ob_start();
        ?>

        <div class="gfcb-my-customer-grid">
            <?php foreach ( $rows as $row ) : ?>
                <div class="gfcb-my-customer-field <?php echo esc_attr( $row['class'] ); ?>">
                    <span>
                        <?php echo esc_html( $row['label'] ); ?>
                    </span>

                    <div>
                        <?php echo wp_kses_post( $row['value'] ); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (
            ! empty( $customer_data['_field_prices'] )
            && is_array(
                $customer_data['_field_prices']
            )
        ) : ?>
            <div class="gfcb-my-field-prices">
                <h4>گزینه‌های دارای هزینه</h4>

                <?php foreach (
                    $customer_data['_field_prices']
                    as $price_item
                ) : ?>
                    <?php
                    if ( ! is_array( $price_item ) ) {
                        continue;
                    }
                    ?>

                    <div>
                        <span>
                            <?php
                            echo esc_html(
                                (string) (
                                    $price_item['label']
                                    ?? ''
                                )
                            );
                            ?>
                        </span>

                        <b>
                            <?php
                            echo esc_html(
                                self::fa_num(
                                    number_format(
                                        (float) (
                                            $price_item['price']
                                            ?? 0
                                        )
                                    )
                                )
                            );
                            ?>

                            تومان
                        </b>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php

        return ob_get_clean();
    }
    
    private static function customer_field_label(
        string $key
    ): string {
        $labels = [
            'first_name'       => 'نام',
            'last_name'        => 'نام خانوادگی',
            'name'             => 'نام',
            'email'            => 'ایمیل',
            'customer_email'   => 'ایمیل',
            'mobile'           => 'شماره موبایل',
            'customer_mobile'  => 'شماره موبایل',
            'phone'            => 'تلفن',
            'address'          => 'نشانی',
            'postcode'         => 'کد پستی',
            'province'         => 'استان',
            'city'             => 'شهر',
            'company'          => 'شرکت',
            'national_code'    => 'کد ملی',
            'description'      => 'توضیحات',
            'notes'            => 'توضیحات',
        ];

        $normalized_key = sanitize_key(
            $key
        );

        if ( isset( $labels[ $normalized_key ] ) ) {
            return $labels[ $normalized_key ];
        }

        return ucwords(
            str_replace(
                [
                    '_',
                    '-',
                ],
                ' ',
                $normalized_key
            )
        );
    }

    private static function customer_field_value(
        $value,
        string $type
    ): string {
        if (
            $type === 'address'
            && is_array( $value )
        ) {
            $parts = [];

            foreach (
                [
                    'province' => 'استان',
                    'city'     => 'شهر',
                    'address'  => 'نشانی',
                    'postcode' => 'کد پستی',
                ]
                as $key => $label
            ) {
                if (
                    ! array_key_exists( $key, $value )
                    || $value[ $key ] === ''
                    || $value[ $key ] === null
                ) {
                    continue;
                }

                $parts[] = '<b>'
                    . esc_html( $label )
                    . ':</b> '
                    . esc_html(
                        (string) $value[ $key ]
                    );
            }

            return implode(
                '<br>',
                $parts
            );
        }

        if (
            $type === 'file'
            && class_exists( 'GFCB_Upload' )
        ) {
            return GFCB_Upload::customer_files_html( $value );
        }

        if ( is_array( $value ) ) {
            $items = [];

            array_walk_recursive(
                $value,
                static function ( $item ) use ( &$items ): void {
                    if (
                        is_scalar( $item )
                        && (string) $item !== ''
                    ) {
                        $items[] = (string) $item;
                    }
                }
            );

            return esc_html(
                implode(
                    '، ',
                    array_values(
                        array_unique( $items )
                    )
                )
            );
        }

        if (
            $type === 'email'
            && is_email(
                (string) $value
            )
        ) {
            return '<a dir="ltr" href="mailto:'
                . esc_attr(
                    (string) $value
                )
                . '">'
                . esc_html(
                    (string) $value
                )
                . '</a>';
        }

        if (
            in_array(
                $type,
                [
                    'tel',
                    'phone',
                    'phone_verified',
                ],
                true
            )
        ) {
            return '<a dir="ltr" href="tel:'
                . esc_attr(
                    preg_replace(
                        '/\D+/',
                        '',
                        (string) $value
                    )
                )
                . '">'
                . esc_html(
                    self::fa_num(
                        (string) $value
                    )
                )
                . '</a>';
        }

        return nl2br(
            esc_html(
                (string) $value
            )
        );
    }

    private static function calendar_meta( int $calendar_id ): array {
        $cal = class_exists( 'GFCB_DB' ) ? GFCB_DB::get_calendar( $calendar_id ) : null;

        $type = $cal && ! empty( $cal->type ) ? (string) $cal->type : '';
        $name = $cal && ! empty( $cal->name ) ? (string) $cal->name : 'تقویم';

        $type_labels = [
            'daily'   => 'روزانه',
            'hourly'  => 'ساعتی',
            'weekly'  => 'هفتگی',
            'monthly' => 'ماهانه',
        ];

        return [
            'name'       => $name,
            'type'       => $type,
            'type_label' => $type_labels[ $type ] ?? ( $type ?: 'نامشخص' ),
        ];
    }
    
    private static function calendar_icon( string $type ): string {
        $map = [
            'daily'   => '📅',
            'hourly'  => '⏰',
            'weekly'  => '🗓️',
            'monthly' => '📆',
        ];
        return $map[ $type ] ?? '📌';
    }

    private static function cancellation_policy_box(
        int $calendar_id
    ): string {
        $settings = self::contact_settings();

        $settings['cancellation_policy_text'] =
            GFCB_Refund_Policy::description(
                $calendar_id
            );

        if (
            empty( $settings['show_policy_tracking'] )
            || empty( $settings['cancellation_policy_text'] )
        ) {
            return '';
        }

        ob_start();
        ?>
        <div class="gfcb-my-cancellation-policy">
            <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>

            <div>
                <strong>
                    <?php
                    echo esc_html(
                        (string) (
                            $settings['cancellation_policy_title']
                            ?? 'شرایط لغو و بازپرداخت'
                        )
                    );
                    ?>
                </strong>

                <p>
                    <?php
                    echo nl2br(
                        esc_html(
                            (string) $settings['cancellation_policy_text']
                        )
                    );
                    ?>
                </p>
            </div>
        </div>
        <?php

        return ob_get_clean();
    }

    private static function render_request_box(
        object $r,
        bool $is_guest = false
    ): string {
        if ( $is_guest || ! is_user_logged_in() ) {
            return '';
        }

        $req = [];
        $request_history = [];

        if ( class_exists( 'GFCB_Order_Requests' ) ) {
            $requests = GFCB_Order_Requests::query(
                [
                    'user_id'        => get_current_user_id(),
                    'reservation_id' => (int) $r->id,
                    'limit'          => 1,
                    'offset'         => 0,
                ]
            );

            $current_request = $requests[0] ?? null;

            if ( $current_request ) {
                $req = [
                    'id'          => (int) $current_request->id,
                    'type'        => (string) $current_request->request_type,
                    'status'      => (string) $current_request->status,
                    'created_at'  => (string) $current_request->created_at,
                    'reviewed_at' => (string) (
                        $current_request->reviewed_at ?? ''
                    ),
                ];

                $messages = GFCB_Order_Requests::messages(
                    (int) $current_request->id,
                    false
                );

                foreach ( $messages as $request_message ) {
                    if (
                        (string) $request_message->author_type
                        === 'customer'
                    ) {
                        $request_history[] = [
                            'note' => (string) $request_message->message,
                            'created_at' => (string) $request_message->created_at,
                        ];
                    } else {
                        $request_history[] = [
                            'admin_reply' => (string) $request_message->message,
                            'reviewed_at' => (string) $request_message->created_at,
                        ];
                    }
                }
            }
        }

        $labels = [
            'cancel' => 'درخواست لغو',
            'change' => 'درخواست تغییر',
        ];

        if ( ! empty( $req ) ) {
            ob_start();

            $request_type = sanitize_key(
                (string) (
                    $req['type']
                    ?? ''
                )
            );

            $type_label = $labels[ $request_type ]
                ?? 'درخواست';

            $req_status = sanitize_key(
                (string) (
                    $req['status']
                    ?? 'pending'
                )
            );

            $status_labels = [
                GFCB_Order_Requests::STATUS_PENDING   => 'در انتظار بررسی',
                GFCB_Order_Requests::STATUS_IN_REVIEW => 'در حال بررسی',
                GFCB_Order_Requests::STATUS_ANSWERED  => 'پاسخ داده‌شده',
                GFCB_Order_Requests::STATUS_APPROVED  => 'تأییدشده',
                GFCB_Order_Requests::STATUS_REJECTED  => 'ردشده',
                GFCB_Order_Requests::STATUS_CLOSED    => 'بسته‌شده',
                GFCB_Order_Requests::STATUS_CANCELLED => 'لغوشده',
            ];

            $status_label = $status_labels[ $req_status ]
                ?? $req_status;

            if (
                in_array(
                    $req_status,
                    [
                        GFCB_Order_Requests::STATUS_APPROVED,
                        GFCB_Order_Requests::STATUS_ANSWERED,
                        GFCB_Order_Requests::STATUS_CLOSED,
                    ],
                    true
                )
            ) {
                $status_class = 'approved';
            } elseif (
                in_array(
                    $req_status,
                    [
                        GFCB_Order_Requests::STATUS_REJECTED,
                        GFCB_Order_Requests::STATUS_CANCELLED,
                    ],
                    true
                )
            ) {
                $status_class = 'rejected';
            } else {
                $status_class = 'pending';
            }
            ?>

            <div class="gfcb-my-request-panel is-<?php echo esc_attr( $status_class ); ?>">
                <div class="gfcb-my-request-panel-head">
                    <div>
                        <span>وضعیت درخواست</span>

                        <h4>
                            <?php echo esc_html( $type_label ); ?>
                        </h4>
                    </div>

                    <strong>
                        <?php echo esc_html( $status_label ); ?>
                    </strong>
                </div>

                <?php if ( $request_type === 'cancel' ) : ?>
                    <?php echo self::cancellation_policy_box( (int) $r->calendar_id ); ?>
                <?php endif; ?>

                <div class="gfcb-my-request-current">
                    <div class="gfcb-my-request-current-meta">
                        <?php if ( ! empty( $req['created_at'] ) ) : ?>
                            <span>
                                ثبت:
                                <?php
                                echo esc_html(
                                    self::format_datetime(
                                        (string) $req['created_at']
                                    )
                                );
                                ?>
                            </span>
                        <?php endif; ?>

                        <?php if ( ! empty( $req['reviewed_at'] ) ) : ?>
                            <span>
                                بررسی:
                                <?php
                                echo esc_html(
                                    self::format_datetime(
                                        (string) $req['reviewed_at']
                                    )
                                );
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>

                </div>

                <?php if (
                    $req_status === 'pending'
                    && ! empty( $req['reopened_at'] )
                ) : ?>
                    <div class="gfcb-my-request-reopened">
                        <div class="gfcb-my-request-reopened-head">
                            <strong>درخواست دوباره برای بررسی باز شده است</strong>
                            <span>می‌توانید توضیح جدید خود را برای مدیر ارسال کنید.</span>
                        </div>

                        <form method="post" class="gfcb-my-request-followup-form">
                            <?php
                            wp_nonce_field(
                                'gfcb_reservation_request',
                                'gfcb_request_nonce'
                            );
                            ?>

                            <input type="hidden" name="gfcb_reservation_request" value="1">

                            <input type="hidden" name="reservation_id" value="<?php
                            echo esc_attr(
                                (int) $r->id
                            );
                            ?>">

                            <input type="hidden" name="request_type" value="<?php
                            echo esc_attr(
                                $request_type !== ''
                                    ? $request_type
                                    : 'change'
                            );
                            ?>">

                            <textarea
                                name="request_note"
                                rows="3"
                                required
                                placeholder="توضیح جدید خود را برای مدیر بنویسید..."
                            ></textarea>

                            <button type="submit">
                                ارسال توضیح جدید
                            </button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php
                $ticket_items = [];

                foreach ( $request_history as $history_item ) {
                    if ( ! is_array( $history_item ) ) {
                        continue;
                    }

                    if ( ! empty( $history_item['note'] ) ) {
                        $ticket_items[] = [
                            'actor' => 'customer',
                            'title' => 'پیام شما',
                            'text'  => (string) $history_item['note'],
                            'time'  => (string) (
                                $history_item['created_at']
                                ?? ''
                            ),
                        ];
                    }

                    if ( ! empty( $history_item['admin_reply'] ) ) {
                        $ticket_items[] = [
                            'actor' => 'admin',
                            'title' => 'پاسخ مدیر',
                            'text'  => (string) $history_item['admin_reply'],
                            'time'  => (string) (
                                $history_item['reviewed_at']
                                ?? $history_item['archived_at']
                                ?? ''
                            ),
                        ];
                    }
                }

                if ( ! empty( $req['note'] ) ) {
                    $ticket_items[] = [
                        'actor' => 'customer',
                        'title' => 'پیام شما',
                        'text'  => (string) $req['note'],
                        'time'  => (string) (
                            $req['created_at']
                            ?? ''
                        ),
                    ];
                }

                if ( ! empty( $req['admin_reply'] ) ) {
                    $ticket_items[] = [
                        'actor' => 'admin',
                        'title' => 'پاسخ مدیر',
                        'text'  => (string) $req['admin_reply'],
                        'time'  => (string) (
                            $req['reviewed_at']
                            ?? ''
                        ),
                    ];
                }
                ?>

                <?php if ( ! empty( $ticket_items ) ) : ?>
                    <div class="gfcb-my-ticket-thread">
                        <?php foreach ( $ticket_items as $ticket_item ) : ?>
                            <div class="gfcb-my-ticket-message gfcb-my-ticket-<?php echo esc_attr( $ticket_item['actor'] ); ?>">
                                <div class="gfcb-my-ticket-bubble">
                                    <span>
                                        <?php echo esc_html( $ticket_item['title'] ); ?>
                                    </span>

                                    <p>
                                        <?php
                                        echo nl2br(
                                            esc_html(
                                                $ticket_item['text']
                                            )
                                        );
                                        ?>
                                    </p>

                                    <?php if ( $ticket_item['time'] !== '' ) : ?>
                                        <time>
                                            <?php
                                            echo esc_html(
                                                self::format_datetime(
                                                    $ticket_item['time']
                                                )
                                            );
                                            ?>
                                        </time>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php
            return ob_get_clean();
        }

        $can_request = GFCB_Order_Status::holds_inventory(
            (string) $r->status
        );

        if ( ! $can_request ) {
            return '';
        }

        $change_ticket_url = GFCB_Account_Shortcode::account_url(
            'tickets',
            [
                'gfcb_ticket_new' => 1,
                'reservation_id'  => (int) $r->id,
                'request_context' => 'order_change',
            ]
        );

        $cancel_ticket_url = GFCB_Account_Shortcode::account_url(
            'tickets',
            [
                'gfcb_ticket_new' => 1,
                'reservation_id'  => (int) $r->id,
                'request_context' => 'order_cancel',
            ]
        );

        ob_start();

        ?>

        <div class="gfcb-my-support-actions">
            <div class="gfcb-my-support-actions-head">
                <strong>پشتیبانی این سفارش</strong>
                <span>برای تغییر یا لغو سفارش یک درخواست پشتیبانی ثبت کنید.</span>
            </div>

            <?php echo self::cancellation_policy_box( (int) $r->calendar_id ); ?>

            <div class="gfcb-my-support-action-buttons">
                <a
                    class="gfcb-my-support-action is-change"
                    href="<?php echo esc_url( $change_ticket_url ); ?>"
                >
                    <span class="dashicons dashicons-calendar-alt"></span>
                    درخواست تغییر سفارش
                </a>

                <a
                    class="gfcb-my-support-action is-cancel"
                    href="<?php echo esc_url( $cancel_ticket_url ); ?>"
                >
                    <span class="dashicons dashicons-dismiss"></span>
                    درخواست لغو سفارش
                </a>
            </div>
        </div>
        <?php

        return ob_get_clean();
    }

    private static function render_reschedule_adjustments(
        object $reservation
    ): string {
        if (
            ! class_exists(
                'GFCB_Reschedule_Adjustments'
            )
        ) {
            return '';
        }

        $adjustments = GFCB_Reschedule_Adjustments::get_for_reservation(
            (int) $reservation->id
        );

        if ( empty( $adjustments ) ) {
            return '';
        }

        $currency = self::currency_label(
            (string) $reservation->currency
        );

        $type_labels = GFCB_Reschedule_Adjustments::type_labels();
        $status_labels = GFCB_Reschedule_Adjustments::status_labels();
        $method_labels = GFCB_Reschedule_Adjustments::method_labels();

        ob_start();
        ?>

        <div class="gfcb-my-finance gfcb-my-adjustment-list">
            <?php foreach ( $adjustments as $adjustment ) : ?>
                <?php
                $type = sanitize_key(
                    (string) (
                        $adjustment->adjustment_type
                        ?? ''
                    )
                );

                $status = sanitize_key(
                    (string) (
                        $adjustment->status
                        ?? ''
                    )
                );

                $method = sanitize_key(
                    (string) (
                        $adjustment->method
                        ?? ''
                    )
                );
                ?>

                <div>
                    <span>نوع تسویه</span>

                    <b>
                        <?php
                        echo esc_html(
                            $type_labels[ $type ]
                            ?? $type
                        );
                        ?>
                    </b>
                </div>

                <div>
                    <span>مبلغ قبلی</span>

                    <b>
                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    (float) (
                                        $adjustment->old_amount
                                        ?? 0
                                    )
                                )
                            )
                        );
                        ?>

                        <?php echo esc_html( $currency ); ?>
                    </b>
                </div>

                <div>
                    <span>مبلغ جدید</span>

                    <b>
                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    (float) (
                                        $adjustment->new_amount
                                        ?? 0
                                    )
                                )
                            )
                        );
                        ?>

                        <?php echo esc_html( $currency ); ?>
                    </b>
                </div>

                <div>
                    <span>مبلغ اختلاف</span>

                    <b>
                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    (float) (
                                        $adjustment->difference_amount
                                        ?? 0
                                    )
                                )
                            )
                        );
                        ?>

                        <?php echo esc_html( $currency ); ?>
                    </b>
                </div>

                <div>
                    <span>وضعیت تسویه</span>

                    <b>
                        <?php
                        echo esc_html(
                            $status_labels[ $status ]
                            ?? $status
                        );
                        ?>
                    </b>
                </div>

                <?php if ( $method !== '' ) : ?>
                    <div>
                        <span>روش تسویه</span>

                        <b>
                            <?php
                            echo esc_html(
                                $method_labels[ $method ]
                                ?? $method
                            );
                            ?>
                        </b>
                    </div>
                <?php endif; ?>

                <?php if (
                    ! empty(
                        $adjustment->reference
                    )
                ) : ?>
                    <div>
                        <span>کد پیگیری تسویه</span>

                        <b dir="ltr">
                            <?php
                            echo esc_html(
                                self::fa_num(
                                    (string) $adjustment->reference
                                )
                            );
                            ?>
                        </b>
                    </div>
                <?php endif; ?>

                <?php if (
                    ! empty(
                        $adjustment->settled_at
                    )
                ) : ?>
                    <div>
                        <span>زمان تسویه</span>

                        <b>
                            <?php
                            echo esc_html(
                                self::format_datetime(
                                    (string) $adjustment->settled_at
                                )
                            );
                            ?>
                        </b>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <?php

        return ob_get_clean();
    }

    private static function render_items( object $r ): string {
        $periods = self::reservation_periods( $r );

        if ( $periods === [] ) {
            return '<div class="gfcb-my-empty">اطلاعات زمانی واحدهای رزرو در دسترس نیست.</div>';
        }

        ob_start();
        ?>
        <div class="gfcb-my-items gfcb-my-items-modern">
            <div
                class="gfcb-my-chip-list"
                role="list"
                aria-label="واحدهای رزروشده به ترتیب زمان"
            >
                <?php foreach ( $periods as $period ) : ?>
                    <span class="gfcb-my-unit-chip" role="listitem">
                        <b><?php echo esc_html( $period['main'] ); ?></b>
                        <small><?php echo esc_html( $period['sub'] ); ?></small>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php

        return ob_get_clean();
    }

    /**
     * جزئیات وضعیت سفارش: شیوه تأیید، زمان‌ها، توضیح مدیر و بازگشت وجه.
     */
    private static function render_workflow_details(
        object $reservation
    ): string {
        $status = (string) $reservation->status;

        $approval_mode_label = (string) $reservation->approval_mode
            === GFCB_Order_Status::MODE_MANUAL
                ? 'تأیید توسط مدیر'
                : 'تأیید خودکار';

        $note = (string) ( $reservation->decision_note ?? '' );

        $note_title = in_array(
            $status,
            [
                GFCB_Order_Status::REJECTED,
                GFCB_Order_Status::CANCELLED,
            ],
            true
        )
            ? ( $status === GFCB_Order_Status::REJECTED ? 'دلیل رد سفارش' : 'دلیل لغو سفارش' )
            : 'توضیح مدیر';

        $refunded_amount = (float) $reservation->refunded_amount;

        ob_start();
        ?>
        <div class="gfcb-my-workflow-grid">
            <div class="gfcb-my-workflow-item">
                <span>وضعیت سفارش</span>
                <b><?php echo esc_html( GFCB_Order_Status::label( $status ) ); ?></b>
            </div>

            <div class="gfcb-my-workflow-item">
                <span>شیوه تأیید</span>
                <b><?php echo esc_html( $approval_mode_label ); ?></b>
            </div>

            <?php if ( ! empty( $reservation->paid_at ) ) : ?>
                <div class="gfcb-my-workflow-item">
                    <span>زمان پرداخت</span>
                    <b><?php echo esc_html( self::format_datetime( (string) $reservation->paid_at ) ); ?></b>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $reservation->decided_at ) && $status !== GFCB_Order_Status::EXPIRED ) : ?>
                <div class="gfcb-my-workflow-item">
                    <span>زمان تصمیم</span>
                    <b><?php echo esc_html( self::format_datetime( (string) $reservation->decided_at ) ); ?></b>
                </div>
            <?php endif; ?>
        </div>

        <?php if ( $note !== '' && $status !== GFCB_Order_Status::FAILED ) : ?>
            <div class="gfcb-my-workflow-message<?php echo $note_title !== 'توضیح مدیر' ? ' is-danger' : ''; ?>">
                <strong><?php echo esc_html( $note_title ); ?></strong>
                <p><?php echo nl2br( esc_html( $note ) ); ?></p>
            </div>
        <?php endif; ?>

        <?php if ( $refunded_amount > 0 ) : ?>
            <div class="gfcb-my-refund-summary">
                <h4>بازگشت وجه به کیف پول</h4>

                <div class="gfcb-my-workflow-grid">
                    <div class="gfcb-my-workflow-item">
                        <span>مبلغ</span>
                        <b>
                            <?php echo esc_html( self::fa_num( number_format( $refunded_amount ) ) ); ?>
                            <?php echo esc_html( self::currency_label( (string) $reservation->currency ) ); ?>
                        </b>
                    </div>

                    <?php if ( ! empty( $reservation->refunded_at ) ) : ?>
                        <div class="gfcb-my-workflow-item">
                            <span>زمان واریز</span>
                            <b><?php echo esc_html( self::format_datetime( (string) $reservation->refunded_at ) ); ?></b>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php

        return ob_get_clean();
    }

    /**
     * تاریخچه سفارش برای مشتری از روی زمان‌های ثبت‌شده روی خود سفارش.
     */
    private static function render_workflow_timeline(
        object $reservation
    ): string {
        $status = (string) $reservation->status;

        $events = [
            [ '✓', 'سفارش ثبت شد', (string) $reservation->created_at ],
            [ '✓', 'پرداخت با موفقیت انجام شد', (string) ( $reservation->paid_at ?? '' ) ],
        ];

        $decisions = [
            GFCB_Order_Status::CONFIRMED => [ '✓', 'سفارش تأیید شد' ],
            GFCB_Order_Status::REJECTED  => [ '×', 'سفارش تأیید نشد' ],
            GFCB_Order_Status::CANCELLED => [ '×', 'سفارش لغو شد' ],
            GFCB_Order_Status::EXPIRED   => [ '⌛', 'مهلت پرداخت سفارش پایان یافت' ],
        ];

        if ( isset( $decisions[ $status ] ) ) {
            $events[] = [
                $decisions[ $status ][0],
                $decisions[ $status ][1],
                (string) ( $reservation->decided_at ?? '' ),
            ];
        }

        if ( $status === GFCB_Order_Status::AWAITING_REVIEW ) {
            $events[] = [ '…', 'سفارش در انتظار بررسی مدیر است', '' ];
        }

        if ( (float) $reservation->refunded_amount > 0 ) {
            $events[] = [ '↩', 'وجه به کیف پول شما بازگشت', (string) ( $reservation->refunded_at ?? '' ) ];
        }

        ob_start();
        ?>
        <div class="gfcb-my-order-timeline">
            <?php foreach ( $events as $event ) : ?>
                <?php
                [ $icon, $label, $datetime ] = $event;

                if (
                    $datetime === ''
                    && $icon !== '…'
                ) {
                    continue;
                }
                ?>
                <div class="gfcb-my-order-event">
                    <span class="gfcb-my-order-event-dot"><?php echo esc_html( $icon ); ?></span>

                    <div>
                        <b><?php echo esc_html( $label ); ?></b>

                        <?php if ( $datetime !== '' ) : ?>
                            <small><?php echo esc_html( self::format_datetime( $datetime ) ); ?></small>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php

        return ob_get_clean();
    }

    private static function transaction_status_label(
        string $status
    ): string {
        $status = sanitize_key(
            $status
        );

        $labels = [
            'pending'    => 'در انتظار پرداخت',
            'processing' => 'در حال پردازش',
            'paid'       => 'پرداخت‌شده',
            'verified'   => 'تأییدشده',
            'failed'     => 'ناموفق',
            'cancelled'  => 'لغوشده',
            'refunded'   => 'بازپرداخت‌شده',
        ];

        return $labels[ $status ]
            ?? (
                $status !== ''
                    ? $status
                    : 'نامشخص'
            );
    }

    /** نمایش جزئیات مالی رزرو برای کارت و رسید. */
    private static function render_financial_summary(
        object $r,
        bool $for_receipt = false
    ): string {
        $financial = class_exists(
            'GFCB_Order_Financials'
        )
            ? GFCB_Order_Financials::breakdown(
                $r
            )
            : [
                'cost_rows' => [],
                'payment_rows' => [],
                'refund_row' => null,
                'amount' => (float) (
                    $r->amount ?? 0
                ),
                'currency_label' => self::currency_label(
                    (string) $r->currency
                ),
            ];

        ob_start();
        ?>

        <div class="<?php
        echo $for_receipt
            ? 'gfcb-my-receipt-finance'
            : 'gfcb-my-finance gfcb-my-finance-detailed';
        ?>">
            <?php foreach ( $financial['cost_rows'] as $row ) : ?>
                <div class="<?php
                echo esc_attr(
                    (string) (
                        $row['kind'] ?? ''
                    )
                );
                ?>">
                    <span>
                        <?php echo esc_html( (string) $row['label'] ); ?>
                    </span>

                    <b>
                        <?php if ( (float) $row['amount'] < 0 ) : ?>
                            −
                        <?php endif; ?>

                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    abs(
                                        (float) $row['amount']
                                    )
                                )
                            )
                        );
                        ?>

                        <?php echo esc_html( $financial['currency_label'] ); ?>
                    </b>
                </div>
            <?php endforeach; ?>

            <div class="is-total">
                <span>مبلغ نهایی سفارش</span>

                <b>
                    <?php
                    echo esc_html(
                        self::fa_num(
                            number_format(
                                (float) $financial['amount']
                            )
                        )
                    );
                    ?>

                    <?php echo esc_html( $financial['currency_label'] ); ?>
                </b>
            </div>

            <?php if ( ! empty( $financial['payment_rows'] ) ) : ?>
                <div class="gfcb-my-finance-section-title">
                    نحوه پرداخت
                </div>

                <?php foreach ( $financial['payment_rows'] as $row ) : ?>
                    <div class="is-payment">
                        <span><?php echo esc_html( (string) $row['label'] ); ?></span>

                        <b>
                            <?php
                            echo esc_html(
                                self::fa_num(
                                    number_format(
                                        (float) $row['amount']
                                    )
                                )
                            );
                            ?>

                            <?php echo esc_html( $financial['currency_label'] ); ?>
                        </b>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ( is_array( $financial['refund_row'] ) ) : ?>
                <div class="is-refund">
                    <span>
                        <?php echo esc_html( (string) $financial['refund_row']['label'] ); ?>
                    </span>

                    <b>
                        <?php
                        echo esc_html(
                            self::fa_num(
                                number_format(
                                    (float) $financial['refund_row']['amount']
                                )
                            )
                        );
                        ?>

                        <?php echo esc_html( $financial['currency_label'] ); ?>
                    </b>
                </div>
            <?php endif; ?>
        </div>

        <?php

        return ob_get_clean();
    }
    
    /**
     * گروه‌های قابل فیلتر یک سفارش.
     *
     * وضعیت اصلی سفارش حفظ می‌شود. سفارش قابل پرداخت در گروه unpaid،
     * سفارش ردشده یا منقضی در گروه cancelled و سفارش دارای بازپرداخت
     * در گروه refund نیز قرار می‌گیرد.
     */
    private static function reservation_groups(
        object $reservation
    ): array {
        $status = (string) $reservation->status;
        $groups = [ $status ];

        if ( GFCB_Order_Status::is_payable( $status ) ) {
            $groups[] = 'unpaid';
        }

        if (
            in_array(
                $status,
                [
                    GFCB_Order_Status::EXPIRED,
                    GFCB_Order_Status::REJECTED,
                ],
                true
            )
        ) {
            $groups[] = 'cancelled';
        }

        if ( (float) $reservation->refunded_amount > 0 ) {
            $groups[] = 'refund';
        }

        return array_values(
            array_unique( $groups )
        );
    }

    /**
     * badge وضعیت سفارش در فرانت.
     */
    private static function order_status_badge(
        object $reservation
    ): string {
        $status = (string) $reservation->status;

        $colors = [
            'success' => 'var(--gfcb-success,#16a34a)',
            'warning' => 'var(--gfcb-warning,#f59e0b)',
            'danger'  => 'var(--gfcb-danger,#ef4444)',
            'neutral' => 'var(--gfcb-text-soft,#64748b)',
        ];

        return sprintf(
            '<span class="gfcb-my-status gfcb-my-status-%1$s" style="background:%2$s;">%3$s</span>',
            esc_attr( $status ),
            esc_attr(
                $colors[ GFCB_Order_Status::tone( $status ) ]
                ?? $colors['neutral']
            ),
            esc_html(
                GFCB_Order_Status::label( $status )
            )
        );
    }

    private static function currency_label( string $currency ): string {
        return $currency === 'IRR' ? 'ریال' : 'تومان';
    }

    private static function format_datetime( string $mysql ): string {
        if ( $mysql === '' ) {
            return '—';
        }

        $ts = strtotime( $mysql );
        if ( ! $ts ) {
            return $mysql;
        }

        [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali(
            (int) date( 'Y', $ts ),
            (int) date( 'm', $ts ),
            (int) date( 'd', $ts )
        );

        return $jy . '/' . $jm . '/' . $jd . ' ' . date( 'H:i', $ts );
    }

    private static function date_label( string $gdate ): string {
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $gdate ) ) {
            return $gdate;
        }

        [ $gy, $gm, $gd ] = array_map( 'intval', explode( '-', $gdate ) );
        [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali( $gy, $gm, $gd );

        return $jy . '/' . $jm . '/' . $jd;
    }

    private static function slot_label( string $slot ): string {
        if ( preg_match( '/^\d{2}:\d{2}:\d{2}$/', $slot ) ) {
            return substr( $slot, 0, 5 );
        }

        return $slot;
    }

    /** تنظیمات آدرس، تماس و نقشه‌ی مجموعه. */
    private static function contact_settings(): array {
        $c = get_option( 'gfcb_contact_settings', [] );
        if ( ! is_array( $c ) ) {
            $c = [];
        }

        return [
            'venue_name' => sanitize_text_field(
                $c['venue_name']
                ?? ''
            ),

            'address' => sanitize_textarea_field(
                $c['address']
                ?? ''
            ),

            'neshan_url' => esc_url_raw(
                $c['neshan_url']
                ?? ''
            ),

            'lat' => sanitize_text_field(
                $c['lat']
                ?? ''
            ),

            'lng' => sanitize_text_field(
                $c['lng']
                ?? ''
            ),

            'phones' => sanitize_text_field(
                $c['phones']
                ?? ''
            ),

            'cancellation_policy_title' => sanitize_text_field(
                $c['cancellation_policy_title']
                ?? 'شرایط لغو و بازپرداخت'
            ),



            'show_policy_booking' => ! isset(
                $c['show_policy_booking']
            )
                || ! empty(
                    $c['show_policy_booking']
                ),

            'show_policy_tracking' => ! isset(
                $c['show_policy_tracking']
            )
                || ! empty(
                    $c['show_policy_tracking']
                ),
        ];
    }

    /** لینک مسیریابی؛ اولویت با لینک نشان، سپس مختصات. */
    private static function directions_url(): string {
        $c = self::contact_settings();

        if ( ! empty( $c['neshan_url'] ) ) {
            return esc_url_raw( $c['neshan_url'] );
        }

        if ( $c['lat'] !== '' && $c['lng'] !== '' ) {
            return esc_url_raw( 'https://neshan.org/maps/@' . rawurlencode( $c['lat'] ) . ',' . rawurlencode( $c['lng'] ) . ',16z' );
        }

        return '';
    }

    /** اولین شماره تماس معتبر از تنظیمات. */
    private static function primary_phone(): string {
        $c = self::contact_settings();
        $raw = (string) ( $c['phones'] ?? '' );

        $parts = preg_split( '/[,\n;]+/', $raw );
        foreach ( (array) $parts as $p ) {
            $p = trim( $p );
            if ( $p !== '' ) {
                return $p;
            }
        }

        return '';
    }

    /** همه شماره‌های تماس. */
    private static function contact_phones(): array {
        $c = self::contact_settings();
        $raw = (string) ( $c['phones'] ?? '' );

        $parts = preg_split( '/[,\n;]+/', $raw );
        $out = [];

        foreach ( (array) $parts as $p ) {
            $p = trim( $p );
            if ( $p !== '' ) {
                $out[] = $p;
            }
        }

        return array_values( array_unique( $out ) );
    }

    /** بازه‌های نمایشی سفارش؛ بدون تغییر داده یا محاسبات مالی. */
    private static function reservation_periods( object $r ): array {
        $calendar = GFCB_DB::get_calendar( (int) $r->calendar_id );
        if ( ! $calendar ) {
            return [];
        }

        $type = (string) $calendar->type;
        $key = match ( $type ) {
            'daily' => 'dates',
            'hourly' => 'slots',
            'weekly', 'monthly' => 'anchors',
            default => '',
        };

        $items = is_array( $r->items ?? null ) ? $r->items : [];
        $values = $items[ $key ] ?? [];

        if ( $key === '' || ! is_array( $values ) || $values === [] ) {
            return [];
        }

        $periods = [];

        foreach ( $values as $value ) {
            $single = clone $r;
            $single->items = [ $key => [ $value ] ];

            $start = GFCB_Refund_Policy::start_datetime(
                $single,
                $type
            );

            if ( ! $start ) {
                return [];
            }

            $end = $start->modify( '+1 day' );
            $main = self::date_label( $start->format( 'Y-m-d' ) );
            $sub = 'روز کامل';

            if ( $type === 'hourly' ) {
                $minutes = GFCB_Hourly_Time::duration(
                    $items,
                    $calendar
                );

                $end = $start->modify( '+' . $minutes . ' minutes' );
                $main = $start->format( 'H:i' )
                    . ' تا '
                    . $end->format( 'H:i' );
                $sub = self::date_label( $start->format( 'Y-m-d' ) );

            } elseif ( $type === 'weekly' || $type === 'monthly' ) {
                if ( $type === 'weekly' ) {
                    $end = $start->modify( '+7 days' );

                } else {
                    [ $jy, $jm ] = GFCB_Jalali::gregorian_to_jalali(
                        (int) $start->format( 'Y' ),
                        (int) $start->format( 'm' ),
                        (int) $start->format( 'd' )
                    );

                    $next_month = GFCB_Jalali::month_anchor(
                        $jm === 12 ? $jy + 1 : $jy,
                        $jm === 12 ? 1 : $jm + 1
                    );

                    $end = new DateTimeImmutable(
                        $next_month . ' 00:00:00',
                        wp_timezone()
                    );
                }

                $main .= ' تا ' . self::date_label(
                    $end->modify( '-1 day' )->format( 'Y-m-d' )
                );

                $sub = $type === 'weekly' ? 'هفته' : 'ماه';
            }

            if ( $end <= $start ) {
                return [];
            }

            $periods[ $start->getTimestamp() ] = [
                'start' => $start->getTimestamp(),
                'end' => $end->getTimestamp(),
                'main' => self::fa_num( $main ),
                'sub' => self::fa_num( $sub ),
            ];
        }

        ksort( $periods, SORT_NUMERIC );

        return array_values( $periods );
    }

    /** گذشته، جاری و آینده بر اساس تمام واحدهای سفارش. */
    private static function reservation_time_state( object $r ): array {
        $periods = self::reservation_periods( $r );
        $active = [];
        $future = [];
        $past = 0;
        $now = time();

        foreach ( $periods as $period ) {
            if ( $period['end'] <= $now ) {
                $past++;

            } elseif ( $period['start'] <= $now ) {
                $active[] = $period;

            } else {
                $future[] = $period;
            }
        }

        $current = $active[0]
            ?? $future[0]
            ?? (
                $periods !== []
                    ? $periods[ count( $periods ) - 1 ]
                    : null
            );

        return [
            'periods' => $periods,
            'current' => $current,
            'active' => count( $active ),
            'future' => count( $future ),
            'past' => $past,
        ];
    }

    /** اولین زمان رزرو برای شمارش معکوس و افزودن به تقویم. */
    private static function first_reservation_datetime( object $r ): string {
        $items = is_array( $r->items ) ? $r->items : [];

        if ( ! empty( $items['slots'] ) && is_array( $items['slots'] ) ) {
            $candidates = [];
            foreach ( $items['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) { continue; }
                $g = (string) ( $slot['gdate'] ?? '' );
                $s = trim(
                    (string) (
                        $slot['slot']
                        ?? '00:00:00'
                    )
                );

                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $g ) ) {
                    if ( preg_match( '/^\d{2}:\d{2}$/', $s ) ) {
                        $s .= ':00';

                    } elseif ( ! preg_match( '/^\d{2}:\d{2}:\d{2}$/', $s ) ) {
                        $s = '00:00:00';
                    }

                    $candidates[] = $g . ' ' . $s;
                }
            }
            sort( $candidates );
            return $candidates[0] ?? '';
        }

        if ( ! empty( $items['dates'] ) && is_array( $items['dates'] ) ) {
            $dates = array_values( array_filter( array_map( 'strval', $items['dates'] ), function( $d ) {
                return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
            } ) );
            sort( $dates );
            return ! empty( $dates[0] ) ? ( $dates[0] . ' 00:00:00' ) : '';
        }

        if ( ! empty( $items['anchors'] ) && is_array( $items['anchors'] ) ) {
            $dates = array_values( array_filter( array_map( 'strval', $items['anchors'] ), function( $d ) {
                return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
            } ) );
            sort( $dates );
            return ! empty( $dates[0] ) ? ( $dates[0] . ' 00:00:00' ) : '';
        }

        return '';
    }

    /** متن شمارش معکوس تا شروع رزرو. */
    private static function countdown_label( object $r ): string {
        $state = self::reservation_time_state( $r );

        if ( ! $state['current'] ) {
            return '';
        }

        if ( $state['active'] > 0 ) {
            return 'در حال استفاده';
        }

        if ( $state['future'] === 0 ) {
            return 'پایان‌یافته';
        }

        return self::fa_num(
            human_time_diff(
                time(),
                $state['current']['start']
            )
        ) . ' تا واحد بعدی';
    }

    /** تبدیل ارقام لاتین به فارسی برای نمایش. */
    private static function fa_num( string $s ): string {
        return str_replace(
            [ '0','1','2','3','4','5','6','7','8','9' ],
            [ '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹' ],
            $s
        );
    }

    /** لینک افزودن رزرو به تقویم کاربر (ICS data URI). */
    private static function calendar_ics_url( object $r ): string {
        $ics = self::calendar_ics_raw( $r );
        return $ics === '' ? '' : ( 'data:text/calendar;charset=utf8,' . rawurlencode( $ics ) );
    }

    /** تولید متن خام ics (بدون data URI). خروجی خالی یعنی رزرو تاریخ معتبر ندارد. */
    /** لینک افزودن مستقیم رزرو به Google Calendar (باز شدن در تب جدید). */
    private static function google_calendar_url( object $r ): string {
        $dt = self::first_reservation_datetime( $r );
        if ( $dt === '' ) {
            return '';
        }

        $start = strtotime( $dt );
        if ( ! $start ) {
            return '';
        }

        $meta = self::calendar_meta( (int) $r->calendar_id );
        $end  = $meta['type'] === 'hourly' ? ( $start + HOUR_IN_SECONDS ) : ( $start + DAY_IN_SECONDS );

        $contact = self::contact_settings();
        $summary = 'رزرو ' . ( $meta['name'] ?? 'فضای کار' );
        $details = 'شماره رزرو: ' . ( $r->booking_number ?: ( '#' . $r->id ) )
                 . "\n" . 'کد پیگیری: ' . ( $r->tracking_code ?: '' );

        // فرمت زمان مورد نیاز گوگل: YYYYMMDDTHHMMSSZ (UTC).
        $dates = gmdate( 'Ymd\THis\Z', $start ) . '/' . gmdate( 'Ymd\THis\Z', $end );

        $args = [
            'action'  => 'TEMPLATE',
            'text'    => $summary,
            'dates'   => $dates,
            'details' => $details,
        ];
        if ( ! empty( $contact['address'] ) ) {
            $args['location'] = $contact['address'];
        }

        return 'https://calendar.google.com/calendar/render?' . http_build_query( $args );
    }

    private static function calendar_ics_raw( object $r ): string {
        $dt = self::first_reservation_datetime( $r );
        if ( $dt === '' ) {
            return '';
        }

        $start = strtotime( $dt );
        if ( ! $start ) {
            return '';
        }

        // پایان پیش‌فرض: یک ساعت بعد برای ساعتی، یک روز بعد برای بقیه.
        $meta = self::calendar_meta( (int) $r->calendar_id );
        $end = $meta['type'] === 'hourly' ? ( $start + HOUR_IN_SECONDS ) : ( $start + DAY_IN_SECONDS );

        $contact = self::contact_settings();
        $summary = 'رزرو ' . ( $meta['name'] ?? 'فضای کار' );
        $desc = 'شماره رزرو: ' . ( $r->booking_number ?: ( '#' . $r->id ) )
              . '\nکد پیگیری: ' . ( $r->tracking_code ?: '' );

        if ( ! empty( $contact['address'] ) ) {
            $desc .= '\nآدرس: ' . $contact['address'];
        }

        $ics = "BEGIN:VCALENDAR\r\n"
             . "VERSION:2.0\r\n"
             . "PRODID:-//GFCB//Reservation//FA\r\n"
             . "BEGIN:VEVENT\r\n"
             . "UID:gfcb-" . (int) $r->id . "@" . wp_parse_url( home_url(), PHP_URL_HOST ) . "\r\n"
             . "DTSTAMP:" . gmdate( 'Ymd\THis\Z' ) . "\r\n"
             . "DTSTART:" . gmdate( 'Ymd\THis\Z', $start ) . "\r\n"
             . "DTEND:" . gmdate( 'Ymd\THis\Z', $end ) . "\r\n"
             . "SUMMARY:" . self::ics_escape( $summary ) . "\r\n"
             . "DESCRIPTION:" . self::ics_escape( $desc ) . "\r\n";

        if ( ! empty( $contact['address'] ) ) {
            $ics .= "LOCATION:" . self::ics_escape( $contact['address'] ) . "\r\n";
        }

        $ics .= "END:VEVENT\r\nEND:VCALENDAR\r\n";

        return $ics;
    }

    private static function ics_escape( string $s ): string {
        $s = str_replace( [ "\\", "\r\n", "\r", "\n", ';', ',' ], [ '\\\\', '\n', '\n', '\n', '\;', '\,' ], $s );
        return $s;
    }
}