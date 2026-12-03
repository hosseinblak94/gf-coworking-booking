<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * بخش‌های مستقل تنظیمات عمومی افزونه.
 */
class GFCB_Admin_Config {

    const SLUG = 'gfcb';

    public static function init(): void {
        add_action(
            'admin_post_gfcb_save_contact',
            [
                __CLASS__,
                'handle_save_contact',
            ]
        );

        add_action(
            'admin_post_gfcb_save_email_template',
            [
                __CLASS__,
                'handle_save_email_template',
            ]
        );
    }

    private static function require_manage_options(): void {
        if (
            current_user_can(
                'manage_options'
            )
        ) {
            return;
        }

        wp_die(
            'شما اجازه مدیریت تنظیمات را ندارید.',
            'خطای دسترسی',
            [
                'response'  => 403,
                'back_link' => true,
            ]
        );
    }

    public static function render_contact(): void {
        self::require_manage_options();

        $settings = get_option(
            'gfcb_contact_settings',
            []
        );

        if ( ! is_array( $settings ) ) {
            $settings = [];
        }

        if ( isset( $_GET['gfcb_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>اطلاعات آدرس و تماس ذخیره شد.</p></div>';
        }

        echo '<div class="gfcb-panel">';
        echo '<div class="gfcb-panel-head">';
        echo '<div class="gfcb-panel-head-icon">📍</div>';
        echo '<div class="gfcb-panel-head-text">';
        echo '<h2>اطلاعات مجموعه</h2>';
        echo '<p>نام، نشانی، نقشه و شماره‌های تماس مجموعه را مدیریت کنید.</p>';
        echo '</div>';
        echo '</div>';

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

        wp_nonce_field(
            'gfcb_save_contact',
            'gfcb_contact_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_contact">';
        echo '<div class="gfcb-panel-card"><table class="form-table gfcb-panel-form-table"><tbody>';

        echo '<tr><th><label>نام مجموعه</label></th><td>';
        echo '<input type="text" class="regular-text" name="venue_name" value="' . esc_attr( $settings['venue_name'] ?? '' ) . '" placeholder="مجموعه کاری تراهاب">';
        echo '</td></tr>';

        echo '<tr><th><label>آدرس کامل</label></th><td>';
        echo '<textarea class="large-text" rows="2" name="address" placeholder="استان، شهر، خیابان، پلاک...">' . esc_textarea( $settings['address'] ?? '' ) . '</textarea>';
        echo '</td></tr>';

        echo '<tr><th><label>لینک نقشه نشان</label></th><td>';
        echo '<input type="url" class="large-text" name="neshan_url" dir="ltr" value="' . esc_attr( $settings['neshan_url'] ?? '' ) . '" placeholder="https://nshn.ir/... یا https://neshan.org/maps/...">';
        echo '<p class="description">در اپلیکیشن یا سایت نشان، محل مجموعه را باز کنید و لینک اشتراک‌گذاری را در این قسمت وارد کنید.</p>';
        echo '</td></tr>';

        echo '<tr><th><label>مختصات اختیاری</label></th><td>';
        echo '<input type="text" class="regular-text" name="lat" dir="ltr" value="' . esc_attr( $settings['lat'] ?? '' ) . '" placeholder="عرض جغرافیایی">';
        echo ' <input type="text" class="regular-text" name="lng" dir="ltr" value="' . esc_attr( $settings['lng'] ?? '' ) . '" placeholder="طول جغرافیایی">';
        echo '<p class="description">اگر لینک نشان ندارید، می‌توانید مختصات محل را وارد کنید.</p>';
        echo '</td></tr>';

        echo '<tr><th><label>شماره‌های تماس</label></th><td>';
        echo '<input type="text" class="large-text" name="phones" dir="ltr" value="'
            . esc_attr(
                $settings['phones']
                ?? ''
            )
            . '" placeholder="02112345678, 09120000000">';

        echo '<p class="description">شماره‌ها را با ویرگول جدا کنید. اولین شماره به‌عنوان تماس اصلی نمایش داده می‌شود.</p>';
        echo '</td></tr>';



        echo '</tbody></table></div>';

        echo '<div style="margin-top:10px;">';

        submit_button(
            'ذخیره اطلاعات',
            'primary',
            'submit',
            false,
            [
                'class' => 'gfcb-btn-primary',
            ]
        );

        echo '</div>';
        echo '</form>';
        echo '</div>';
    }

    public static function handle_save_contact(): void {
        self::require_manage_options();

        if (
            strtoupper(
                (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
            ) !== 'POST'
        ) {
            wp_die(
                'ذخیره فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [ 'response' => 405 ]
            );
        }

        check_admin_referer(
            'gfcb_save_contact',
            'gfcb_contact_nonce'
        );

        $mode = $_POST['contact_mode'] ?? 'venue';

        if ( ! in_array( $mode, [ 'venue', 'policy' ], true ) ) {
            wp_die(
                'بخش تنظیمات معتبر نیست.',
                'درخواست نامعتبر',
                [ 'response' => 400 ]
            );
        }

        $changes = [];

        if ( $mode === 'policy' ) {
            $raw = $_POST['cancellation_policy_title'] ?? '';

            if ( ! is_string( $raw ) ) {
                wp_die( 'عنوان معتبر نیست.', 'داده نامعتبر', [ 'response' => 400 ] );
            }

            $title = trim(
                sanitize_text_field( wp_unslash( $raw ) )
            );

            if ( $title === '' || mb_strlen( $title ) > 191 ) {
                wp_die(
                    'عنوان قانون را با حداکثر ۱۹۱ نویسه وارد کنید.',
                    'عنوان نامعتبر',
                    [ 'response' => 400, 'back_link' => true ]
                );
            }

            $changes['cancellation_policy_title'] = $title;

            foreach ( [ 'show_policy_booking', 'show_policy_tracking' ] as $key ) {
                $value = $_POST[ $key ] ?? '0';

                if ( ! in_array( $value, [ '0', '1' ], true ) ) {
                    wp_die( 'گزینه نمایش معتبر نیست.', 'داده نامعتبر', [ 'response' => 400 ] );
                }

                $changes[ $key ] = (int) $value;
            }
        } else {
            foreach (
                [
                    'venue_name' => 'text',
                    'address' => 'textarea',
                    'neshan_url' => 'url',
                    'lat' => 'text',
                    'lng' => 'text',
                    'phones' => 'text',
                ]
                as $key => $type
            ) {
                $raw = $_POST[ $key ] ?? '';

                if ( ! is_string( $raw ) ) {
                    wp_die( 'ساختار اطلاعات مجموعه معتبر نیست.', 'داده نامعتبر', [ 'response' => 400 ] );
                }

                $value = wp_unslash( $raw );

                $changes[ $key ] = $type === 'url'
                    ? esc_url_raw( $value )
                    : (
                        $type === 'textarea'
                            ? sanitize_textarea_field( $value )
                            : sanitize_text_field( $value )
                    );
            }
        }

        global $wpdb;

        $lock = 'gfcb-contact-' . md5(
            $wpdb->options . '|'
            . ( defined( 'DB_NAME' ) ? DB_NAME : '' )
        );

        $locked = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, %d)',
                $lock,
                3
            )
        );

        if ( (string) $locked !== '1' ) {
            wp_die(
                'قفل ذخیره دریافت نشد؛ دوباره تلاش کنید.',
                'خطای ذخیره',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $error = null;

        try {
            foreach ( [ 'gfcb_contact_settings', 'alloptions', 'notoptions' ] as $key ) {
                wp_cache_delete( $key, 'options' );
            }

            $saved = get_option( 'gfcb_contact_settings', [] );

            if ( ! is_array( $saved ) ) {
                $error = 'ساختار تنظیمات موجود معتبر نیست؛ تنظیمات بازنویسی نشد.';
            } else {
                $next = array_replace( $saved, $changes );

                update_option( 'gfcb_contact_settings', $next );

                if ( get_option( 'gfcb_contact_settings', [] ) !== $next ) {
                    $error = 'ذخیره تنظیمات تأیید نشد؛ صفحه را تازه و مقادیر ثبت‌شده را بررسی کنید.';
                }
            }
        } catch ( Throwable $exception ) {
            $error = 'ذخیره تنظیمات کامل نشد؛ صفحه را تازه و مقادیر ثبت‌شده را بررسی کنید.';
        } finally {
            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock
                )
            );
        }

        if ( $error !== null ) {
            wp_die(
                esc_html( $error ),
                'خطای ذخیره',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $args = $mode === 'policy'
            ? [
                'page' => 'gfcb-wallet',
                'tab' => 'refund-policy',
                'policy_display_saved' => 1,
            ]
            : [
                'page' => self::SLUG . '-config',
                'tab' => 'contact',
                'gfcb_saved' => 1,
            ];

        $raw_calendar = $_POST['refund_calendar_id'] ?? '';

        if (
            $mode === 'policy'
            && is_string( $raw_calendar )
            && preg_match( '/^[1-9][0-9]*$/D', $raw_calendar )
        ) {
            $args['refund_calendar_id'] = absint( $raw_calendar );
        }

        wp_safe_redirect(
            add_query_arg(
                $args,
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function render_email_template(): void {
        self::require_manage_options();

        if ( ! class_exists( 'GFCB_Email_Template' ) ) {
            echo '<div class="notice notice-error"><p>ماژول قالب ایمیل در دسترس نیست.</p></div>';
            return;
        }

        $settings = GFCB_Email_Template::settings();

        $logo_id = absint(
            $settings['logo_id'] ?? 0
        );

        $logo_url = $logo_id > 0
            ? wp_get_attachment_image_url(
                $logo_id,
                'medium'
            )
            : '';

        if ( isset( $_GET['gfcb_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>تنظیمات قالب ایمیل ذخیره شد.</p></div>';
        }

        echo '<div class="gfcb-panel">';
        echo '<div class="gfcb-panel-head">';
        echo '<div class="gfcb-panel-head-icon">✉️</div>';
        echo '<div class="gfcb-panel-head-text">';
        echo '<h2>قالب ایمیل</h2>';
        echo '<p>ظاهر ایمیل‌های ارسالی افزونه. رنگ‌ها از تب «ظاهر و رنگ‌ها» خوانده می‌شوند.</p>';
        echo '</div></div>';

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

        wp_nonce_field(
            'gfcb_save_email_template',
            'gfcb_email_template_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_email_template">';
        echo '<table class="form-table gfcb-panel-form-table" role="presentation"><tbody>';

        echo '<tr><th>ارسال با قالب HTML</th><td><label>';
        echo '<input type="checkbox" name="enabled" value="1" ' . checked( ! empty( $settings['enabled'] ), true, false ) . '> ';
        echo 'فعال باشد؛ در صورت خاموش‌بودن، ایمیل‌ها به‌صورت متن ساده ارسال می‌شوند.';
        echo '</label></td></tr>';

        echo '<tr><th><label>نام فرستنده</label></th><td>';
        echo '<input type="text" class="regular-text" name="from_name" value="' . esc_attr( $settings['from_name'] ?? '' ) . '">';
        echo '<p class="description">خالی بگذارید تا نام سایت استفاده شود.</p>';
        echo '</td></tr>';

        echo '<tr><th><label>ایمیل فرستنده</label></th><td>';
        echo '<input type="text" class="regular-text" name="from_email" value="' . esc_attr( $settings['from_email'] ?? '' ) . '" dir="ltr">';
        echo '<p class="description">خالی بگذارید تا ایمیل مدیر سایت استفاده شود.</p>';
        echo '</td></tr>';

        echo '<tr><th><label>ایمیل پاسخ</label></th><td>';
        echo '<input type="text" class="regular-text" name="reply_to" value="' . esc_attr( $settings['reply_to'] ?? '' ) . '" dir="ltr">';
        echo '</td></tr>';

        echo '<tr><th>لوگو</th><td>';
        echo '<div class="gfcb-et-logo-preview" style="margin-bottom:8px;">';

        if ( $logo_url ) {
            echo '<img src="' . esc_url( $logo_url ) . '" style="max-width:200px;height:auto;display:block;">';
        }

        echo '</div>';
        echo '<input type="hidden" class="gfcb-et-logo-id" name="logo_id" value="' . esc_attr( $logo_id ) . '">';
        echo '<button type="button" class="button gfcb-et-logo-pick">انتخاب از کتابخانه رسانه</button> ';
        echo '<button type="button" class="button gfcb-et-logo-clear">حذف لوگو</button>';
        echo '</td></tr>';

        echo '<tr><th><label>عرض لوگو</label></th><td>';
        echo '<input type="number" min="40" max="400" name="logo_width" value="' . esc_attr( (int) ( $settings['logo_width'] ?? 160 ) ) . '" dir="ltr">';
        echo '</td></tr>';

        echo '<tr><th><label>عنوان سربرگ</label></th><td>';
        echo '<input type="text" class="regular-text" name="header_title" value="' . esc_attr( $settings['header_title'] ?? '' ) . '">';
        echo '<p class="description">خالی بگذارید تا نام سایت نمایش داده شود.</p>';
        echo '</td></tr>';

        echo '<tr><th><label>متن پاورقی</label></th><td>';
        echo '<textarea class="large-text" rows="4" name="footer_text">' . esc_textarea( $settings['footer_text'] ?? '' ) . '</textarea>';
        echo '</td></tr>';

        echo '</tbody></table>';
        echo '<p><button type="submit" class="button button-primary">ذخیره تنظیمات</button></p>';
        echo '</form>';
        echo '</div>';

        ?>
        <script>
        (function($){
            $(document).on('click', '.gfcb-et-logo-pick', function(e){
                e.preventDefault();

                if (typeof wp === 'undefined' || !wp.media) {
                    return;
                }

                var frame = wp.media({
                    title: 'انتخاب لوگوی ایمیل',
                    button: {
                        text: 'انتخاب'
                    },
                    library: {
                        type: 'image'
                    },
                    multiple: false
                });

                frame.on('select', function(){
                    var attachment = frame.state().get('selection').first().toJSON();

                    $('.gfcb-et-logo-id').val(attachment.id);

                    var imageUrl = (
                        attachment.sizes
                        && attachment.sizes.medium
                    )
                        ? attachment.sizes.medium.url
                        : attachment.url;

                    $('.gfcb-et-logo-preview').html(
                        '<img src="'
                        + imageUrl
                        + '" style="max-width:200px;height:auto;display:block;">'
                    );
                });

                frame.open();
            });

            $(document).on('click', '.gfcb-et-logo-clear', function(e){
                e.preventDefault();

                $('.gfcb-et-logo-id').val(0);
                $('.gfcb-et-logo-preview').empty();
            });
        })(jQuery);
        </script>
        <?php
    }

    public static function handle_save_email_template(): void {
        self::require_manage_options();

        check_admin_referer(
            'gfcb_save_email_template',
            'gfcb_email_template_nonce'
        );

        $settings = [
            'enabled' => ! empty(
                $_POST['enabled']
            ) ? 1 : 0,

            'from_name' => sanitize_text_field(
                wp_unslash(
                    $_POST['from_name'] ?? ''
                )
            ),

            'from_email' => sanitize_email(
                wp_unslash(
                    $_POST['from_email'] ?? ''
                )
            ),

            'reply_to' => sanitize_email(
                wp_unslash(
                    $_POST['reply_to'] ?? ''
                )
            ),

            'logo_id' => absint(
                $_POST['logo_id'] ?? 0
            ),

            'logo_width' => max(
                40,
                min(
                    400,
                    absint(
                        $_POST['logo_width'] ?? 160
                    )
                )
            ),

            'header_title' => sanitize_text_field(
                wp_unslash(
                    $_POST['header_title'] ?? ''
                )
            ),

            'footer_text' => sanitize_textarea_field(
                wp_unslash(
                    $_POST['footer_text'] ?? ''
                )
            ),
        ];

        update_option(
            GFCB_Email_Template::OPTION,
            $settings,
            false
        );

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'       => self::SLUG . '-config',
                    'tab'        => 'email',
                    'gfcb_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }
}