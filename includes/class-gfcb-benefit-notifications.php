<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Benefit_Notifications {
    private const OPTION = 'gfcb_benefit_notifications';

    public static function init(): void {
        add_action(
            'admin_post_gfcb_save_benefit_notifications',
            [ __CLASS__, 'save' ]
        );
    }

    private static function defaults(): array {
        $data = [];

        foreach (
            [
                'credit' => 'اعتبار هدیه',
                'coupon' => 'کوپن اختصاصی',
            ]
            as $kind => $title
        ) {
            $data[ $kind . '_email_enabled' ] = 0;
            $data[ $kind . '_sms_enabled' ] = 0;
            $data[ $kind . '_subject' ] = $title . ' برای شما ثبت شد';
            $data[ $kind . '_body' ] = "{name} گرامی،\n{title} به حساب شما اختصاص یافت.\nمقدار: {value}\nکد: {code}\nانقضا: {expires}\nتقویم‌ها: {calendars}\nسقف استفاده شما: {limit}\nسقف کل کد: {total_limit}\nمشاهده: {url}";
            $data[ $kind . '_pattern' ] = '';
            $data[ $kind . '_vars' ] = $kind === 'credit'
                ? '{name};{value};{expires}'
                : '{name};{code};{expires}';
        }

        return $data;
    }

    public static function settings(): array {
        $settings = self::defaults();
        $saved = get_option( self::OPTION, [] );
        $saved = is_array( $saved ) ? $saved : [];

        foreach ( $settings as $key => $value ) {
            if (
                isset( $saved[ $key ] )
                && is_scalar( $saved[ $key ] )
            ) {
                $settings[ $key ] = $saved[ $key ];
            }
        }

        $settings['sms_gateway'] = self::active_gateway();

        $binding = $saved['sms_pattern_gateway']
            ?? $saved['sms_gateway']
            ?? '';

        $settings['sms_pattern_gateway'] =
            is_string( $binding )
            && in_array(
                $binding,
                [ 'melipayamak', 'kavenegar' ],
                true
            )
                ? $binding
                : '';

        return $settings;
    }

    private static function active_gateway(): string {
        $sms = GFCB_SMS::settings();
        $active = $sms['active_gateway'] ?? '';

        return is_string( $active )
            && in_array(
                $active,
                [ 'melipayamak', 'kavenegar' ],
                true
            )
                ? $active
                : '';
    }

    public static function render_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی مجاز نیست.' );
        }

        $s = self::settings();
        $raw = $_GET['notice_event'] ?? 'credit';

        $active = in_array(
            $raw,
            [ 'credit', 'coupon' ],
            true
        ) ? $raw : 'credit';

        $mismatch = $s['sms_pattern_gateway'] !== $s['sms_gateway'];

        if ( $mismatch ) {
            $s['credit_pattern'] = '';
            $s['coupon_pattern'] = '';
        }

        echo '<section class="gfcb-notice-builder gfcb-cal-notify-form" data-gfcb-notice-group data-active="'
            . esc_attr( $active )
            . '">';

        echo '<header class="gfcb-notice-heading">';
        echo '<div><span class="gfcb-eyebrow">بخش اول</span>';
        echo '<h2>اطلاع‌رسانی تخصیص اعتبار و کوپن</h2>';
        echo '<p>یک رویداد را انتخاب کنید و ایمیل و پیامک کاربر را جداگانه تنظیم کنید. انتخاب تب، ارسال را فعال نمی‌کند.</p></div>';
        echo '<span class="gfcb-notice-dirty" hidden>تغییرات ذخیره نشده</span>';
        echo '</header>';

        if (
            ( $_GET['gfcb_benefit_saved'] ?? '' ) === '1'
        ) {
            echo '<div class="notice notice-success inline"><p>';
            echo 'تنظیمات این بخش ذخیره شد.';
            echo '</p></div>';
        }

        if (
            $mismatch
            && (
                ! empty( $s['credit_sms_enabled'] )
                || ! empty( $s['coupon_sms_enabled'] )
            )
        ) {
            echo '<div class="notice notice-warning inline"><p>';
            echo 'درگاه اصلی با درگاه الگوهای قبلی یکسان نیست؛ الگوی درگاه فعلی را دوباره وارد و ذخیره کنید. پیامک جدید با الگوی درگاه قبلی صف نمی‌شود.';
            echo '</p></div>';
        }

        echo '<form method="post" action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field(
            'gfcb_save_benefit_notifications',
            'gfcb_benefit_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_benefit_notifications">';

        echo '<input type="hidden" name="gfcb_active_notice" value="'
            . esc_attr( $active )
            . '">';
        echo '<input type="hidden" name="gfcb_sms_gateway_snapshot" value="'
            . esc_attr( $s['sms_gateway'] )
            . '">';

        echo '<div class="gfcb-cal-notify-layout">';
        echo '<div class="gfcb-notice-tabs" role="tablist" aria-label="رویداد تخصیص" aria-orientation="vertical">';

        foreach (
            [
                'credit' => 'اعطای اعتبار',
                'coupon' => 'تخصیص کوپن',
            ]
            as $kind => $title
        ) {
            $enabled = ! empty( $s[ $kind . '_email_enabled' ] )
                || ! empty( $s[ $kind . '_sms_enabled' ] );

            echo '<button type="button" role="tab" id="gfcb-notice-tab-'
                . esc_attr( $kind )
                . '" aria-controls="gfcb-notice-panel-'
                . esc_attr( $kind )
                . '" aria-selected="'
                . ( $active === $kind ? 'true' : 'false' )
                . '" tabindex="'
                . ( $active === $kind ? '0' : '-1' )
                . '" data-notice-tab="'
                . esc_attr( $kind )
                . '" class="'
                . ( $enabled ? 'is-enabled' : '' )
                . '"><strong>'
                . esc_html( $title )
                . '</strong><span data-notice-state>'
                . ( $enabled ? 'فعال' : 'خاموش' )
                . '</span></button>';
        }

        echo '</div><div class="gfcb-cal-notify-panels">';

        self::render_event_panel(
            'credit',
            'اعطای اعتبار',
            $s,
            $active
        );

        self::render_event_panel(
            'coupon',
            'تخصیص کوپن',
            $s,
            $active
        );

        echo '</div></div>';

        echo '<details class="gfcb-notice-help">';
        echo '<summary>راهنمای متغیرها و ارسال</summary>';
        echo '<p><code>{name} {title} {value} {code} {expires} {calendars} {limit} {total_limit} {url}</code></p>';
        echo '<p>اتصال پیامک از تنظیمات اصلی افزونه خوانده می‌شود. متن الگو را در پنل سرویس پیامکی هماهنگ کنید و اینجا شناسه و ترتیب متغیرها را وارد کنید. کاوه‌نگار در این افزونه حداکثر سه متغیر می‌پذیرد. فعال‌بودن کانال به‌تنهایی تضمین ارسال نیست.</p>';
        echo '<p>ذخیره تنظیمات به معنی ارسال پیام نیست. پیام‌ها هنگام تخصیص وارد صف می‌شوند و ویرایش عادی کوپن اعلان تکراری ایجاد نمی‌کند.</p>';
        echo '</details>';

        echo '<input type="hidden" name="gfcb_benefit_editor_version" value="2">';
        echo '<input type="hidden" name="gfcb_benefit_form_complete" value="1">';

        echo '<footer class="gfcb-notice-actions">';
        echo '<span>هر دو رویداد با هم ذخیره می‌شوند؛ تغییر تب، ذخیره‌سازی نیست.</span>';
        echo '<button type="submit" class="button button-primary">';
        echo 'ذخیره اطلاع‌رسانی اعتبار و کوپن';
        echo '</button>';
        echo '</footer>';

        echo '</form></section>';

        GFCB_Account_Settings::render_finance_notifications();
    }

    private static function render_event_panel(
        string $kind,
        string $title,
        array $s,
        string $active
    ): void {
        echo '<section class="gfcb-notice-panel" role="tabpanel" id="gfcb-notice-panel-'
            . esc_attr( $kind )
            . '" aria-labelledby="gfcb-notice-tab-'
            . esc_attr( $kind )
            . '" data-notice-panel="'
            . esc_attr( $kind )
            . '"'
            . ( $active !== $kind ? ' hidden' : '' )
            . '>';

        echo '<h3>'
            . esc_html( $title )
            . '</h3><fieldset class="gfcb-cal-notify-recipient"><legend>کاربر</legend><div class="gfcb-notice-channels">';
        foreach (
            [
                'email' => 'ایمیل',
                'sms' => 'پیامک الگویی',
            ]
            as $channel => $label
        ) {
            $enabled = ! empty(
                $s[ $kind . '_' . $channel . '_enabled' ]
            );

            echo '<article class="gfcb-notice-channel'
                . ( $enabled ? ' is-enabled' : '' )
                . '" data-notice-channel="'
                . esc_attr( $channel )
                . '">';

            echo '<header><h4>'
                . esc_html( $label )
                . '</h4><label class="gfcb-notice-switch">';

            echo '<input type="checkbox" data-notice-enable name="'
                . esc_attr( $kind . '_' . $channel . '_enabled' )
                . '" value="1"'
                . checked( $enabled, true, false )
                . '> فعال</label></header>';

            echo '<div class="gfcb-notice-fields" data-notice-fields'
                . ( $enabled ? '' : ' hidden' )
                . '>';

            $fields = $channel === 'email'
                ? [
                    'subject' => 'موضوع ایمیل',
                    'body' => 'متن ایمیل',
                ]
                : [
                    'pattern' => 'شناسه الگوی درگاه اصلی',
                    'vars' => 'متغیرهای الگو با جداکننده ;',
                ];

            foreach ( $fields as $field => $field_label ) {
                $key = $kind . '_' . $field;

                echo '<label class="gfcb-field"><span>'
                    . esc_html( $field_label )
                    . '</span>';

                if ( $field === 'body' ) {
                    echo '<textarea rows="6" maxlength="4000" name="'
                        . esc_attr( $key )
                        . '">'
                        . esc_textarea( (string) $s[ $key ] )
                        . '</textarea>';
                } else {
                    echo '<input type="text" maxlength="'
                        . ( $field === 'vars' ? '1000' : '191' )
                        . '" name="'
                        . esc_attr( $key )
                        . '" value="'
                        . esc_attr( (string) $s[ $key ] )
                        . '"'
                        . ( $channel === 'sms' ? ' dir="ltr"' : '' )
                        . '>';
                }

                echo '</label>';
            }

            echo '</div></article>';
        }

        echo '</div></fieldset></section>';
    }

    public static function save(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'دسترسی مجاز نیست.' );
        }

        check_admin_referer(
            'gfcb_save_benefit_notifications',
            'gfcb_benefit_nonce'
        );

        if (
            ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST'
        ) {
            wp_die(
                'ذخیره فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [ 'response' => 405 ]
            );
        }

        if (
            ( $_POST['gfcb_benefit_editor_version'] ?? '' ) !== '2'
            || ( $_POST['gfcb_benefit_form_complete'] ?? '' ) !== '1'
        ) {
            wp_die(
                'فرم قدیمی یا ناقص است؛ صفحه اطلاع‌رسانی را تازه کنید. تغییری ذخیره نشد.',
                'فرم نامعتبر',
                [ 'response' => 409, 'back_link' => true ]
            );
        }

        $read = static function (
            string $key,
            bool $multiline = false
        ): string {
            $raw = $_POST[ $key ] ?? '';

            if ( ! is_string( $raw ) ) {
                return '';
            }

            $raw = wp_unslash( $raw );

            return $multiline
                ? sanitize_textarea_field( $raw )
                : sanitize_text_field( $raw );
        };

        $data = self::defaults();
        $gateway = self::active_gateway();

        $data['sms_gateway'] = $gateway;

        $needs_sms = (
            $_POST['credit_sms_enabled'] ?? ''
        ) === '1'
            || (
                $_POST['coupon_sms_enabled'] ?? ''
            ) === '1';

        $snapshot = $_POST['gfcb_sms_gateway_snapshot'] ?? '';

        if (
            $needs_sms
            && (
                $gateway === ''
                || ! is_string( $snapshot )
                || wp_unslash( $snapshot ) !== $gateway
            )
        ) {
            wp_die(
                'درگاه اصلی پیامک معتبر نیست یا پس از بازشدن فرم تغییر کرده است؛ صفحه را تازه کنید.'
            );
        }

        $allowed = [
            'name',
            'title',
            'value',
            'code',
            'expires',
            'calendars',
            'limit',
            'total_limit',
            'url',
        ];

        foreach ( [ 'credit', 'coupon' ] as $kind ) {
            foreach ( [ 'email', 'sms' ] as $channel ) {
                $key = $kind . '_' . $channel . '_enabled';

                $flag = $_POST[ $key ] ?? '0';

                if (
                    ! in_array(
                        $flag,
                        [ '0', '1' ],
                        true
                    )
                ) {
                    wp_die(
                        'گزینه فعال‌سازی معتبر نیست؛ تغییری ذخیره نشد.',
                        'فرم نامعتبر',
                        [ 'response' => 400 ]
                    );
                }



                $data[ $key ] = $flag === '1' ? 1 : 0;
            }

            foreach (
                [ 'subject', 'body', 'pattern', 'vars' ]
                as $field
            ) {
                $key = $kind . '_' . $field;

                if (
                    ! array_key_exists( $key, $_POST )
                    || ! is_string( $_POST[ $key ] )
                ) {
                    wp_die(
                        'فرم کامل دریافت نشده است؛ صفحه را تازه کنید. تغییری ذخیره نشد.',
                        'فرم ناقص',
                        [ 'response' => 400, 'back_link' => true ]
                    );
                }


                $data[ $key ] = $read(
                    $key,
                    $field === 'body' || $field === 'vars'
                );

                $limit = $field === 'body'
                    ? 4000
                    : (
                        $field === 'vars'
                            ? 1000
                            : 191
                    );

                $length = function_exists( 'mb_strlen' )
                    ? mb_strlen( $data[ $key ] )
                    : strlen( $data[ $key ] );

                if ( $length > $limit ) {
                    wp_die(
                        'طول یکی از فیلدها بیش از حد مجاز است.'
                    );
                }

                preg_match_all(
                    '/\{([a-zA-Z0-9_]+)\}/',
                    $data[ $key ],
                    $matches
                );

                foreach ( $matches[1] as $token ) {
                    if (
                        ! in_array(
                            $token,
                            $allowed,
                            true
                        )
                    ) {
                        wp_die(
                            'متغیر ناشناخته: '
                                . esc_html( $token )
                        );
                    }
                }
            }

            if (
                $data[ $kind . '_email_enabled' ]
                && (
                    $data[ $kind . '_subject' ] === ''
                    || $data[ $kind . '_body' ] === ''
                )
            ) {
                wp_die(
                    'موضوع و متن ایمیل فعال نباید خالی باشد.'
                );
            }

            if ( $data[ $kind . '_sms_enabled' ] ) {
                $pattern = $data[ $kind . '_pattern' ];

                if (
                    $pattern === ''
                    || $data[ $kind . '_vars' ] === ''
                ) {
                    wp_die(
                        'الگو و متغیرهای پیامک فعال الزامی است.'
                    );
                }

                if (
                    $data['sms_gateway'] === 'kavenegar'
                    && count(
                        explode(
                            ';',
                            $data[ $kind . '_vars' ]
                        )
                    ) > 3
                ) {
                    wp_die(
                        'درایور فعلی کاوه‌نگار حداکثر سه متغیر می‌فرستد؛ فهرست متغیرهای این الگو را اصلاح کنید.'
                    );
                }

                if (
                    $data['sms_gateway'] === 'melipayamak'
                    && (
                        ! preg_match(
                            '/^[1-9][0-9]*$/D',
                            $pattern
                        )
                        || (string) (int) $pattern !== $pattern
                    )
                ) {
                    wp_die(
                        'شناسه الگوی ملی‌پیامک باید عدد صحیح مثبت باشد.'
                    );
                }
            }
        }

        $data['sms_pattern_gateway'] = $gateway;

        unset(
            $data['sms_gateway']
        );

        update_option(
            self::OPTION,
            $data,
            false
        );

        if (
            get_option( self::OPTION, [] ) !== $data
        ) {
            wp_die( 'ذخیره تنظیمات انجام نشد.' );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-credits',
                    'benefit' => 'notifications',
                    'gfcb_benefit_saved' => 1,
                    'notice_event' => in_array(
                        $_POST['gfcb_active_notice'] ?? '',
                        [ 'credit', 'coupon' ],
                        true
                    )
                        ? $_POST['gfcb_active_notice']
                        : 'credit',
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    private static function recipient(
        int $user_id,
        string $channel
    ) {
        $user = get_userdata( $user_id );

        if (
            ! $user
            || ! is_user_member_of_blog(
                $user_id,
                get_current_blog_id()
            )
        ) {
            return new WP_Error(
                'benefit_user',
                'کاربر موجود یا عضو این سایت نیست.'
            );
        }

        if ( $channel === 'email' ) {
            $email = GFCB_User_Identity::normalize_email(
                (string) $user->user_email
            );

            return $email !== '' && is_email( $email )
                ? $email
                : new WP_Error(
                    'benefit_email',
                    'ایمیل معتبر برای کاربر ثبت نشده است.'
                );
        }

        $mobile = GFCB_User_Identity::notification_contact(
            $user_id,
            'sms'
        );

        return $mobile !== ''
            ? $mobile
            : new WP_Error(
                'benefit_mobile',
                'شماره همراه معتبر در مشخصات کاربری ثبت نشده است.'
            );
    }

    private static function coupon_users(
        object $coupon
    ): array {
        if (
            (string) $coupon->scope_type !== 'users'
            || (int) $coupon->is_active !== 1
            || (
                ! empty( $coupon->expires_at )
                && $coupon->expires_at < current_time( 'Y-m-d' )
            )
        ) {
            return [];
        }

        $raw = json_decode(
            (string) $coupon->allowed_user_ids,
            true
        );

        if ( ! is_array( $raw ) ) {
            return [];
        }

        $ids = [];

        foreach ( $raw as $id ) {
            if (
                (
                    ! is_int( $id )
                    && ! is_string( $id )
                )
                || ! ctype_digit( (string) $id )
                || (int) $id <= 0
            ) {
                return [];
            }

            $ids[ (int) $id ] = (int) $id;
        }

        return array_values( $ids );
    }

    private static function tokens(
        string $kind,
        object $entity,
        int $user_id
    ): array {
        $user = get_userdata( $user_id );
        $credit = $kind === 'credit';

        $calendar = ! $credit
            && (int) $entity->calendar_id > 0
                ? GFCB_DB::get_calendar(
                    (int) $entity->calendar_id
                )
                : null;

        $args = [
            'gfcb_benefit' => $credit
                ? 'credits'
                : 'coupons',
        ];

        if ( $credit ) {
            $args['gfcb_credit_view'] = (int) $entity->id;
        }

        return [
            '{name}' => sanitize_text_field(
                $user
                    ? (string) $user->display_name
                    : 'کاربر'
            ),
            '{title}' => $credit
                ? (string) $entity->title
                : 'کد تخفیف ' . $entity->code,
            '{value}' => $credit
                ? GFCB_User_Credits::format_quantity(
                    (float) (
                        $entity->unit_type
                            === GFCB_User_Credits::UNIT_AMOUNT
                                ? $entity->granted_amount
                                : $entity->granted_quantity
                    ),
                    (string) $entity->unit_type
                )
                : number_format_i18n(
                    (float) $entity->amount
                ) . (
                    $entity->type === 'fixed'
                        ? ' تومان تخفیف'
                        : ' درصد تخفیف'
                ),
            '{code}' => $credit
                ? '-'
                : (string) $entity->code,
            '{expires}' => empty( $entity->expires_at )
                ? 'بدون انقضا'
                : GFCB_Account_Date::date(
                    substr(
                        (string) $entity->expires_at,
                        0,
                        10
                    )
                ),
            '{calendars}' => $credit
                ? GFCB_User_Credits::calendar_scope_label(
                    $entity
                )
                : (
                    $calendar
                        ? (string) $calendar->name
                        : (
                            (int) $entity->calendar_id > 0
                                ? 'تقویم #'
                                    . (int) $entity->calendar_id
                                    . ' (در دسترس نیست)'
                                : 'همه تقویم‌ها'
                        )
                ),
            '{limit}' => $credit
                ? 'تا پایان مانده اعتبار'
                : (
                    (int) $entity->per_user_limit > 0
                        ? number_format_i18n(
                            (int) $entity->per_user_limit
                        ) . ' بار'
                        : 'بدون محدودیت هر کاربر'
                ),
            '{total_limit}' => $credit
                ? '-'
                : (
                    (int) $entity->usage_limit > 0
                        ? number_format_i18n(
                            (int) $entity->usage_limit
                        ) . ' بار برای کل کد'
                        : 'بدون محدودیت کل کد'
                ),
            '{url}' => GFCB_Account_Shortcode::account_url(
                'credits',
                $args
            ),
        ];
    }

    private static function enqueue(
        string $kind,
        object $entity,
        int $user_id
    ): array {
        $report = [
            'queued' => 0,
            'existing' => 0,
            'errors' => [],
        ];

        $s = self::settings();

        $event = $kind === 'credit'
            ? 'credit_granted'
            : 'coupon_assigned';

        foreach ( [ 'email', 'sms' ] as $channel ) {
            if (
                empty(
                    $s[ $kind . '_' . $channel . '_enabled' ]
                )
            ) {
                continue;
            }

            try {
                $key = 'benefit-'
                    . $event
                    . '-'
                    . (int) $entity->id
                    . '-'
                    . $user_id
                    . '-'
                    . $channel;

                $existing = GFCB_Notification_Queue::find_by_idempotency_key(
                    $key
                );

                if ( $existing > 0 ) {
                    $old = GFCB_Notification_Queue::get(
                        $existing
                    );

                    if (
                        $old
                        && in_array(
                            $old->status,
                            [ 'failed', 'cancelled' ],
                            true
                        )
                    ) {
                        throw new RuntimeException(
                            'پیام قبلی این تخصیص ناموفق یا لغو شده است؛ سوابق اطلاع‌رسانی را بررسی کنید.'
                        );
                    }

                    $report['existing']++;
                    continue;
                }

                $recipient = self::recipient(
                    $user_id,
                    $channel
                );

                if ( is_wp_error( $recipient ) ) {
                    throw new RuntimeException(
                        $recipient->get_error_message()
                    );
                }

                $tokens = self::tokens(
                    $kind,
                    $entity,
                    $user_id
                );

                $payload = [
                    'source' => 'benefit',
                    'kind' => $kind,
                    'user_id' => $user_id,
                    'entity_id' => (int) $entity->id,
                ];

                $subject = strtr(
                    (string) $s[ $kind . '_subject' ],
                    $tokens
                );

                $message = strtr(
                    (string) $s[ $kind . '_body' ],
                    $tokens
                );

                if ( $channel === 'sms' ) {
                    if (
                        ! in_array(
                            $s['sms_gateway'],
                            [ 'melipayamak', 'kavenegar' ],
                            true
                        )
                        || $s['sms_pattern_gateway']
                            !== $s['sms_gateway']
                        || trim(
                            (string) $s[ $kind . '_pattern' ]
                        ) === ''
                    ) {
                        throw new RuntimeException(
                            'درگاه اصلی یا الگوی وابسته به آن تنظیم نشده است؛ تنظیمات اطلاع‌رسانی را دوباره ذخیره کنید.'
                        );
                    }

                    $safe_tokens = array_map(
                        static function ( $value ): string {
                            $value = trim(
                                str_replace(
                                    [ ';', "\r", "\n" ],
                                    [ '،', ' ', ' ' ],
                                    (string) $value
                                )
                            );

                            return $value === ''
                                ? '-'
                                : $value;
                        },
                        $tokens
                    );

                    $payload['sms_gateway'] = $s['sms_gateway'];
                    $payload['pattern_id'] = (string) $s[ $kind . '_pattern' ];
                    $payload['pattern_vars'] = strtr(
                        (string) $s[ $kind . '_vars' ],
                        $safe_tokens
                    );

                    $message = $tokens['{title}']
                        . "\n"
                        . $payload['pattern_vars'];
                }

                $result = GFCB_Notification_Queue::enqueue(
                    $event,
                    'customer',
                    $channel,
                    $recipient,
                    $message,
                    [
                        'reservation_id' => 0,
                        'subject' => $subject,
                        'idempotency_key' => $key,
                        'payload' => $payload,
                    ]
                );

                if (
                    is_wp_error( $result )
                    || (int) $result <= 0
                ) {
                    throw new RuntimeException(
                        is_wp_error( $result )
                            ? $result->get_error_message()
                            : 'ثبت در صف ناموفق بود.'
                    );
                }

                $report['queued']++;
            } catch ( Throwable $error ) {
                $report['errors'][] = $channel
                    . ': '
                    . $error->getMessage();

                GFCB_Logger::warning(
                    $channel,
                    'اطلاع‌رسانی تخصیص ثبت نشد.',
                    [
                        'user_id' => $user_id,
                        'entity_id' => (int) $entity->id,
                        'kind' => $kind,
                        'channel' => $channel,
                        'error' => $error->getMessage(),
                    ]
                );
            }
        }

        return $report;
    }

    public static function credit_granted(
        int $credit_id
    ): array {
        $credit = GFCB_User_Credits::get(
            $credit_id
        );

        if (
            ! $credit
            || $credit->status
                !== GFCB_User_Credits::STATUS_ACTIVE
            || (
                ! empty( $credit->expires_at )
                && $credit->expires_at < current_time( 'mysql' )
            )
        ) {
            return [
                'queued' => 0,
                'existing' => 0,
                'errors' => [
                    'اعتبار فعال و قابل اطلاع‌رسانی یافت نشد.',
                ],
            ];
        }

        return self::enqueue(
            'credit',
            $credit,
            (int) $credit->user_id
        );
    }

    public static function coupon_assigned(
        int $coupon_id,
        ?object $previous
    ): array {
        $report = [
            'queued' => 0,
            'existing' => 0,
            'errors' => [],
        ];

        $coupon = GFCB_Coupons::get(
            $coupon_id
        );

        if ( ! $coupon ) {
            $report['errors'][] = 'کد تخفیف برای اطلاع‌رسانی یافت نشد.';
            return $report;
        }

        $old_ids = $previous
            ? self::coupon_users( $previous )
            : [];

        foreach (
            array_diff(
                self::coupon_users( $coupon ),
                $old_ids
            )
            as $user_id
        ) {
            $part = self::enqueue(
                'coupon',
                $coupon,
                $user_id
            );

            $report['queued'] += $part['queued'];
            $report['existing'] += $part['existing'];

            foreach ( $part['errors'] as $error ) {
                $report['errors'][] = 'کاربر #'
                    . $user_id
                    . ': '
                    . $error;
            }
        }

        return $report;
    }

    public static function validate_delivery(
        object $item
    ) {
        $p = is_array( $item->payload ?? null )
            ? $item->payload
            : [];

        $kind = $item->event_type === 'credit_granted'
            ? 'credit'
            : 'coupon';

        $user_id = (int) ( $p['user_id'] ?? 0 );
        $id = (int) ( $p['entity_id'] ?? 0 );
        $s = self::settings();
        $channel = (string) $item->channel;

        if (
            ( $p['source'] ?? '' ) !== 'benefit'
            || ( $p['kind'] ?? '' ) !== $kind
            || $item->audience !== 'customer'
            || $user_id <= 0
            || $id <= 0
            || ! in_array(
                $channel,
                [ 'email', 'sms' ],
                true
            )
            || empty(
                $s[ $kind . '_' . $channel . '_enabled' ]
            )
        ) {
            return new WP_Error(
                'benefit_delivery_disabled',
                'اطلاع‌رسانی تخصیص غیرفعال است یا اطلاعات آن معتبر نیست.'
            );
        }

        $entity = $kind === 'credit'
            ? GFCB_User_Credits::get( $id )
            : GFCB_Coupons::get( $id );

        $valid = $entity && (
            $kind === 'credit'
                ? (
                    (int) $entity->user_id === $user_id
                    && $entity->status
                        === GFCB_User_Credits::STATUS_ACTIVE
                    && (
                        empty( $entity->expires_at )
                        || $entity->expires_at >= current_time( 'mysql' )
                    )
                )
                : in_array(
                    $user_id,
                    self::coupon_users( $entity ),
                    true
                )
        );

        if ( ! $valid ) {
            return new WP_Error(
                'benefit_delivery_revoked',
                'اعتبار یا کوپن دیگر برای این کاربر فعال نیست.'
            );
        }

        $current = self::recipient(
            $user_id,
            $channel
        );

        $queued = $channel === 'email'
            ? GFCB_User_Identity::normalize_email(
                (string) $item->recipient
            )
            : GFCB_User_Identity::normalize_mobile(
                (string) $item->recipient
            );

        if (
            is_wp_error( $current )
            || $current !== $queued
        ) {
            return new WP_Error(
                'benefit_delivery_recipient',
                'گیرنده تغییر کرده یا دیگر معتبر نیست؛ ارسال لغو شد.'
            );
        }

        if (
            $channel === 'sms'
            && ( $p['sms_gateway'] ?? '' ) !== $s['sms_gateway']
        ) {
            return new WP_Error(
                'benefit_delivery_gateway',
                'درگاه اطلاع‌رسانی تخصیص تغییر کرده است؛ پیام قبلی ارسال نشد.'
            );
        }

        return true;
    }
}