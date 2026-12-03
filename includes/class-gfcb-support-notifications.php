<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_Support_Notifications {

    const OPTION = 'gfcb_support_notifications';

    public static function events(): array {
        return [
            'support_ticket_created' => 'تیکت پشتیبانی جدید',
            'support_ticket_customer_reply' => 'پیام مشتری در تیکت',
            'support_ticket_admin_reply' => 'پاسخ پشتیبانی به تیکت',
            'support_cancel_created' => 'درخواست لغو جدید',
            'support_change_created' => 'درخواست تغییر جدید',
            'support_request_customer_reply' => 'پیام مشتری در درخواست سفارش',
            'support_request_admin_reply' => 'پاسخ مدیر به درخواست سفارش',
            'support_request_reviewed' => 'نتیجه بررسی درخواست سفارش',
        ];
    }

    private static function event_groups(): array {
        return [
            'ticket_created' => [
                'label' => 'ایجاد تیکت جدید',
                'events' => [
                    'support_ticket_created',
                ],
            ],
            'ticket_reply' => [
                'label' => 'پاسخ تیکت',
                'events' => [
                    'support_ticket_customer_reply',
                    'support_ticket_admin_reply',
                ],
            ],
            'request_created' => [
                'label' => 'ایجاد درخواست لغو یا ویرایش رزرو',
                'events' => [
                    'support_cancel_created',
                    'support_change_created',
                ],
            ],
            'request_reply' => [
                'label' => 'پاسخ درخواست لغو یا ویرایش رزرو',
                'events' => [
                    'support_request_customer_reply',
                    'support_request_admin_reply',
                    'support_request_reviewed',
                ],
            ],
        ];
    }

    public static function init(): void {
        add_action(
            'gfcb_ticket_created',
            [ __CLASS__, 'ticket_created' ],
            20,
            1
        );

        add_action(
            'gfcb_ticket_message_created',
            [ __CLASS__, 'ticket_reply' ],
            30,
            4
        );

        add_action(
            'gfcb_reservation_request_created',
            [ __CLASS__, 'request_created' ],
            20,
            2
        );

        add_action(
            'gfcb_reservation_request_reviewed',
            [ __CLASS__, 'request_reviewed' ],
            30,
            5
        );

        add_action(
            'gfcb_order_request_message_created',
            [ __CLASS__, 'request_reply' ],
            20,
            3
        );

        add_action(
            'admin_post_gfcb_support_notify_save',
            [ __CLASS__, 'save' ]
        );
    }

    private static function kind( ?object $item ): string {
        if ( ! $item ) {
            return 'ticket';
        }

        return match (
            GFCB_Tickets::request_context( $item )
        ) {
            'order_cancel' => 'cancel',
            'order_change' => 'change',
            default => 'ticket',
        };
    }

    public static function tabs( string $active = 'cases' ): void {
        echo '<nav class="gfcb-support-tabs">';

        $tabs = [
            'cases' => 'پرونده‌ها',
        ];

        if ( current_user_can( 'manage_options' ) ) {
            $tabs['notifications'] = 'اطلاع‌رسانی';
        }

        foreach ( $tabs as $key => $label ) {
            $url = add_query_arg(
                [
                    'page' => 'gfcb-tickets',
                    'tab' => $key,
                ],
                admin_url( 'admin.php' )
            );

            echo '<a class="'
                . ( $active === $key ? 'is-active' : '' )
                . '" href="'
                . esc_url( $url )
                . '">'
                . esc_html( $label )
                . '</a>';
        }

        echo '</nav>';
    }

    private static function default_config(): array {
        return [
            'email_enabled' => 0,
            'sms_enabled' => 0,
            'email_subject' => '{title} — {number}',
            'email_body' => "{name}\n{title}\nشماره: {number}\nموضوع: {subject}\nوضعیت: {status}\n{url}",
            'sms_pattern_id' => '',
            'sms_pattern_vars' => '{number};{status}',
        ];
    }

    private static function global_revision(
        ?array $all = null
    ): string {
        if ( $all === null ) {
            $saved = get_option( self::OPTION, [] );
            $all = is_array( $saved ) ? $saved : [];
        }

        $meta = $all['_global'] ?? null;

        if (
            ! is_array( $meta )
            || ( $meta['schema'] ?? null ) !== 1
            || ! is_string( $meta['revision'] ?? null )
            || $meta['revision'] === ''
        ) {
            return '';
        }

        return $meta['revision'];
    }

    public static function global_settings_active(): bool {
        return self::global_revision() !== '';
    }

    private static function config(
        string $event,
        string $audience,
        int $calendar_id
    ): array {
        $all = get_option( self::OPTION, [] );
        $all = is_array( $all ) ? $all : [];
        $defaults = self::default_config();

        if ( self::global_revision( $all ) !== '' ) {
            if (
                ! isset( self::events()[ $event ] )
                || ! in_array(
                    $audience,
                    [ 'customer', 'global_admin' ],
                    true
                )
            ) {
                return $defaults;
            }

            $saved = $all[0]['rules'][ $event ][ $audience ]
                ?? [];

            return array_merge(
                $defaults,
                is_array( $saved ) ? $saved : []
            );
        }

        $scope = $audience === 'global_admin'
            ? 0
            : $calendar_id;

        $saved = $all[ $scope ]['rules'][ $event ][ $audience ]
            ?? null;

        if ( is_array( $saved ) ) {
            return array_merge( $defaults, $saved );
        }

        $legacy = in_array(
            $event,
            [
                'support_cancel_created',
                'support_change_created',
            ],
            true
        )
            ? 'customer_request_created'
            : (
                $event === 'support_request_reviewed'
                    ? 'customer_request_reviewed'
                    : ''
            );

        if ( $legacy === '' || $audience === 'global_admin' ) {
            return $defaults;
        }

        $cfg = GFCB_Notify::calendar_event_cfg(
            $calendar_id,
            $legacy
        )[ $audience ] ?? [];

        return array_merge(
            $defaults,
            is_array( $cfg ) ? $cfg : []
        );
    }

    private static function contact(
        string $audience,
        int $calendar_id,
        string $channel,
        string $event = ''
    ): string {
        if (
            ! in_array(
                $audience,
                [ 'calendar_admin', 'global_admin' ],
                true
            )
            || ! in_array(
                $channel,
                [ 'email', 'sms', 'mobile' ],
                true
            )
        ) {
            return '';
        }

        return implode(
            ', ',
            $channel === 'email'
                ? GFCB_Finance_Notifications::admin_email_recipients()
                : GFCB_Finance_Notifications::admin_mobile_recipients()
        );
    }

    private static function context(
        string $source,
        int $id
    ): ?array {
        $item = $source === 'ticket'
            ? GFCB_Tickets::get( $id )
            : (
                $source === 'request'
                    ? GFCB_Order_Requests::get( $id )
                    : null
            );

        if (
            ! $item
            || ! get_userdata( (int) $item->user_id )
        ) {
            return null;
        }

        $reservation = (int) $item->reservation_id > 0
            ? GFCB_Reservation::get(
                (int) $item->reservation_id
            )
            : null;

        if (
            (int) $item->reservation_id > 0
            && (
                ! $reservation
                || (int) $reservation->user_id
                    !== (int) $item->user_id
            )
        ) {
            return null;
        }

        return [
            'item' => $item,
            'reservation' => $reservation,
            'calendar_id' => $reservation
                ? (int) $reservation->calendar_id
                : 0,
        ];
    }

    private static function recipients(
        array $context,
        string $audience,
        string $channel,
        string $event
    ): array {
        $item = $context['item'];

        if ( $audience === 'customer' ) {
            $raw = GFCB_User_Identity::notification_contact(
                (int) $item->user_id,
                $channel
            );
        } else {
            if ( $audience === 'calendar_admin' ) {
                $global_config = self::config(
                    $event,
                    'global_admin',
                    $context['calendar_id']
                );

                if (
                    ! empty( $global_config[ $channel . '_enabled' ] )
                    || $context['calendar_id'] <= 0
                ) {
                    return [];
                }
            }

            $raw = self::contact(
                $audience,
                $context['calendar_id'],
                $channel,
                $event
            );
        }

        $out = [];

        foreach (
            preg_split( '/[,;\r\n]+/', $raw )
            as $value
        ) {
            $value = $channel === 'email'
                ? sanitize_email( trim( $value ) )
                : GFCB_User_Identity::normalize_mobile(
                    trim( $value )
                );

            if (
                $value !== ''
                && (
                    $channel !== 'email'
                    || is_email( $value )
                )
            ) {
                $out[] = $value;
            }
        }

        return array_values( array_unique( $out ) );
    }

    private static function emit(
        string $event,
        string $source,
        int $id,
        string $reference,
        int $message_id = 0,
        string $reply = '',
        string $status_override = ''
    ): void {
        $settings_revision = self::global_revision();
        $context = self::context( $source, $id );

        if (
            ! $context
            || ! isset( self::events()[ $event ] )
        ) {
            return;
        }

        $item = $context['item'];

        $message_record = $message_id > 0
            ? (
                $source === 'ticket'
                    ? GFCB_Tickets::get_message( $message_id )
                    : GFCB_Order_Requests::get_message( $message_id )
            )
            : null;

        if (
            $message_id > 0
            && (
                ! $message_record
                || (int) $message_record->is_internal === 1
                || (int) (
                    $source === 'ticket'
                        ? $message_record->ticket_id
                        : $message_record->request_id
                ) !== $id
            )
        ) {
            return;
        }

        $user = get_userdata( (int) $item->user_id );

        $number = (string) (
            $source === 'ticket'
                ? $item->ticket_number
                : $item->request_number
        );

        $labels = $source === 'ticket'
            ? GFCB_Tickets::status_labels()
            : GFCB_Order_Requests::status_labels();

        $status = $status_override !== ''
            ? $status_override
            : (string) $item->status;

        foreach (
            [
                'customer',
                'calendar_admin',
                'global_admin',
            ]
            as $audience
        ) {
            $cfg = self::config(
                $event,
                $audience,
                $context['calendar_id']
            );

            $url = $audience === 'customer'
                ? (
                    $source === 'ticket'
                        ? GFCB_Account_Shortcode::account_url(
                            'tickets',
                            [ 'gfcb_ticket_view' => $id ]
                        )
                        : GFCB_Account_Shortcode::account_url(
                            'reservations',
                            [
                                'gfcb_view' => (int) $item->reservation_id,
                            ]
                        )
                )
                : add_query_arg(
                    [
                        'page' => $source === 'ticket'
                            ? 'gfcb-tickets'
                            : 'gfcb-order-requests',
                        'view' => $id,
                    ],
                    admin_url( 'admin.php' )
                );

            $tokens = $context['reservation']
                ? GFCB_Notify::tokens(
                    $context['reservation']
                )
                : [];

            $tokens = array_merge(
                $tokens,
                [
                    '{name}' => (string) $user->display_name,
                    '{number}' => $number,
                    '{title}' => self::events()[ $event ],
                    '{subject}' => (string) $item->subject,
                    '{status}' => $labels[ $status ] ?? $status,
                    '{message}' => $message_record
                        ? (string) $message_record->message
                        : $reply,
                    '{url}' => $url,
                    '{reservations_link}' => $url,
                    '{request_admin_reply}' => (
                        $message_record
                        && $message_record->author_type === 'admin'
                    )
                        ? (string) $message_record->message
                        : $reply,
                ]
            );

            foreach ( [ 'email', 'sms' ] as $channel ) {
                if (
                    empty(
                        $cfg[ $channel . '_enabled' ]
                    )
                ) {
                    continue;
                }

                $payload = [
                    'source' => 'support',
                    'support_settings_revision' => $settings_revision,
                    'entity_source' => $source,
                    'entity_id' => $id,
                    'message_id' => $message_id,
                    'user_id' => (int) $item->user_id,
                ];

                $message = strtr(
                    (string) $cfg['email_body'],
                    $tokens
                );

                if ( $channel === 'sms' ) {
                    if (
                        trim(
                            (string) $cfg['sms_pattern_id']
                        ) === ''
                    ) {
                        self::log(
                            'شناسه الگوی پیامک تنظیم نشده است.',
                            $id
                        );
                        continue;
                    }

                    $safe = array_map(
                        static fn( $value ) => str_replace(
                            [ ';', "\r", "\n" ],
                            [ '،', ' ', ' ' ],
                            (string) $value
                        ),
                        $tokens
                    );

                    $payload['pattern_id'] = (string) $cfg[
                        'sms_pattern_id'
                    ];

                    $payload['pattern_vars'] = strtr(
                        (string) $cfg['sms_pattern_vars'],
                        $safe
                    );

                    $message = self::events()[ $event ]
                        . ': '
                        . $number;
                }

                foreach (
                    self::recipients(
                        $context,
                        $audience,
                        $channel,
                        $event
                    )
                    as $recipient
                ) {
                    $result = GFCB_Notification_Queue::enqueue(
                        $event,
                        $audience,
                        $channel,
                        $recipient,
                        $message,
                        [
                            'reservation_id' => (int) $item->reservation_id,

                            'subject' => strtr(
                                (string) $cfg['email_subject'],
                                $tokens
                            ),

                            'payload' => $payload,

                            'idempotency_key' => 'support-'
                                . hash(
                                    'sha256',
                                    implode(
                                        '|',
                                        [
                                            $source,
                                            $id,
                                            $event,
                                            $reference,
                                            $audience,
                                            $channel,
                                            $recipient,
                                        ]
                                    )
                                ),
                        ]
                    );

                    if ( is_wp_error( $result ) ) {
                        self::log(
                            $result->get_error_message(),
                            $id
                        );
                    }
                }
            }
        }

        try {
            GFCB_Notification_Queue::process();
        } catch ( Throwable $error ) {
            self::log(
                $error->getMessage(),
                $id
            );
        }
    }

    public static function validate_delivery(
        object $item
    ) {
        $payload = is_array(
            $item->payload ?? null
        )
            ? $item->payload
            : [];

        if (
            ( $payload['support_settings_revision'] ?? '' )
                !== self::global_revision()
        ) {
            return new WP_Error(
                'support_settings_revision_changed',
                'نسخه تنظیمات پشتیبانی تغییر کرده است؛ پیام قدیمی بدون بازنویسی یا تغییر گیرنده ارسال نمی‌شود.'
            );
        }

        $context = self::context(
            (string) (
                $payload['entity_source'] ?? ''
            ),
            absint(
                $payload['entity_id'] ?? 0
            )
        );

        if (
            ! $context
            || ! isset(
                self::events()[ $item->event_type ]
            )
            || (int) $context['item']->user_id
                !== (int) (
                    $payload['user_id'] ?? 0
                )
            || (int) $context['item']->reservation_id
                !== (int) $item->reservation_id
        ) {
            return new WP_Error(
                'support_delivery_invalid',
                'پرونده یا گیرنده اطلاع‌رسانی معتبر نیست.'
            );
        }

        if (
            (int) (
                $payload['message_id'] ?? 0
            ) > 0
        ) {
            $message = $payload['entity_source'] === 'ticket'
                ? GFCB_Tickets::get_message(
                    (int) $payload['message_id']
                )
                : GFCB_Order_Requests::get_message(
                    (int) $payload['message_id']
                );

            if (
                ! $message
                || (int) $message->is_internal === 1
                || (int) (
                    $payload['entity_source'] === 'ticket'
                        ? $message->ticket_id
                        : $message->request_id
                ) !== (int) $payload['entity_id']
            ) {
                return new WP_Error(
                    'support_private_message',
                    'یادداشت داخلی یا پیام نامعتبر ارسال نمی‌شود.'
                );
            }
        }

        $cfg = self::config(
            (string) $item->event_type,
            (string) $item->audience,
            $context['calendar_id']
        );

        if (
            empty(
                $cfg[
                    $item->channel . '_enabled'
                ]
            )
            || ! in_array(
                (string) $item->recipient,
                self::recipients(
                    $context,
                    (string) $item->audience,
                    (string) $item->channel,
                    (string) $item->event_type
                ),
                true
            )
            || (
                $item->channel === 'sms'
                && (string) (
                    $payload['pattern_id'] ?? ''
                ) !== (string) $cfg['sms_pattern_id']
            )
        ) {
            return new WP_Error(
                'support_delivery_changed',
                'کانال، گیرنده یا الگوی اطلاع‌رسانی تغییر کرده است.'
            );
        }

        return true;
    }

    public static function ticket_created(
        int $id
    ): void {
        $kind = self::kind(
            GFCB_Tickets::get( $id )
        );

        $messages = GFCB_Tickets::messages(
            $id,
            false
        );

        self::emit(
            $kind === 'ticket'
                ? 'support_ticket_created'
                : 'support_' . $kind . '_created',
            'ticket',
            $id,
            'created',
            (int) (
                $messages[0]->id ?? 0
            )
        );
    }

    public static function ticket_reply(
        int $id,
        int $message_id,
        string $author,
        string $status_override = ''
    ): void {
        if (
            ! in_array(
                $author,
                [ 'customer', 'admin' ],
                true
            )
        ) {
            return;
        }

        $kind = self::kind(
            GFCB_Tickets::get( $id )
        ) === 'ticket'
            ? 'ticket'
            : 'request';

        self::emit(
            'support_'
                . $kind
                . '_'
                . $author
                . '_reply',
            'ticket',
            $id,
            'message-' . $message_id,
            $message_id,
            '',
            $status_override
        );
    }

    public static function request_created(
        int $reservation_id,
        $data = []
    ): void {
        $id = is_array( $data )
            ? absint( $data['request_id'] ?? 0 )
            : 0;

        $request = GFCB_Order_Requests::get( $id );

        if (
            ! $request
            || (int) $request->reservation_id
                !== $reservation_id
        ) {
            return;
        }

        $messages = GFCB_Order_Requests::messages(
            $id,
            false
        );

        self::emit(
            'support_'
                . self::kind( $request )
                . '_created',
            'request',
            $id,
            'created',
            (int) (
                $messages[0]->id ?? 0
            )
        );
    }

    public static function request_reviewed(
        int $reservation_id,
        string $status,
        string $reply,
        int $id = 0,
        int $review_version = 0
    ): void {
        $request = GFCB_Order_Requests::get( $id );

        if (
            ! $request
            || (int) $request->reservation_id
                !== $reservation_id
        ) {
            return;
        }

        $event_version = $review_version > 0
            ? $review_version
            : (int) $request->row_version;

        self::emit(
            'support_request_reviewed',
            'request',
            $id,
            'version-'
                . $event_version
                . '-'
                . sanitize_key( $status )
                . '-'
                . hash( 'sha256', $reply ),
            0,
            $reply,
            $status
        );
    }

    public static function request_reply(
        int $id,
        int $message_id,
        string $author
    ): void {
        if (
            ! in_array(
                $author,
                [ 'customer', 'admin' ],
                true
            )
        ) {
            return;
        }

        self::emit(
            'support_request_'
                . $author
                . '_reply',
            'request',
            $id,
            'message-' . $message_id,
            $message_id
        );
    }

    public static function render_settings(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_die( 'دسترسی مجاز نیست.' );
        }

        $settings_revision = self::global_revision();

        echo '<h1>اطلاع‌رسانی همگانی پشتیبانی و درخواست‌ها</h1>';


        if ( $settings_revision === '' ) {
            echo '<div class="notice notice-warning inline"><p>تنظیمات همگانی هنوز منتشر نشده است. تا پیش از انتشار، ارسال‌های فعلی تغییر نمی‌کنند؛ کانال‌های این فرم در شروع خاموش‌اند.</p></div>';
        }

        if ( ! empty( $_GET['saved'] ) ) {
            echo '<div class="notice notice-success"><p>تنظیمات ذخیره شد.</p></div>';
        }

        $groups = self::event_groups();
        $raw_group = $_GET['support_notice'] ?? '';

        $active_group = is_string( $raw_group )
            && isset( $groups[ $raw_group ] )
                ? $raw_group
                : 'ticket_created';

        echo '<form method="post" action="'
            . esc_url(
                admin_url(
                    'admin-post.php'
                )
            )
            . '" class="gfcb-support-notify-form gfcb-notice-builder gfcb-cal-notify-form"'
            . ' data-gfcb-notice-group'
            . ' data-support-notices'
            . ' data-active="'
            . esc_attr( $active_group )
            . '">';

        echo '<input type="hidden" name="gfcb_active_notice" value="'
            . esc_attr( $active_group )
            . '">';

        wp_nonce_field(
            'gfcb_support_notify_save'
        );

        echo '<input type="hidden" name="action" value="gfcb_support_notify_save">';
        echo '<input type="hidden" name="gfcb_support_global_editor" value="1">';

        echo '<input type="hidden" name="gfcb_support_settings_revision" value="'
            . esc_attr( $settings_revision )
            . '">';

        $audiences = [
            'customer' => 'کاربر',
            'global_admin' => 'مدیرکل',
        ];

        $labels = self::events();

        echo '<header class="gfcb-notice-heading"><div>';
        echo '<h2>رویدادها و کانال‌های اطلاع‌رسانی</h2>';
        echo '<p>یک گروه را انتخاب کنید و کانال‌های کاربر و مدیرکل را تنظیم کنید. انتخاب تب، ارسال را فعال نمی‌کند.</p>';
        echo '</div><span class="gfcb-notice-dirty" hidden>تغییرات ذخیره نشده</span></header>';

        echo '<details class="gfcb-cal-notify-options">';
        echo '<summary>دامنه ارسال و تنظیمات مشترک</summary>';
        echo '<p>پس از انتشار، این تنظیمات برای همه تقویم‌ها و تیکت‌های بدون رزرو مشترک است. گیرندگان مدیرکل و اتصال پیامک از تنظیمات اصلی افزونه خوانده می‌شوند.</p>';
        echo '<a href="'
            . esc_url( admin_url( 'admin.php?page=gfcb-config&tab=notify' ) )
            . '">ویرایش گیرندگان و اتصال پیامک در تنظیمات اصلی</a>';
        echo '</details>';

        echo '<div class="gfcb-cal-notify-layout">';
        echo '<div class="gfcb-notice-tabs" role="tablist" aria-label="گروه اطلاع‌رسانی پشتیبانی" aria-orientation="vertical">';

        foreach ( $groups as $group => $definition ) {
            $first = $group === $active_group;

            echo '<button type="button" role="tab" data-notice-tab="'
                . esc_attr( $group )
                . '" id="gfcb-support-tab-'
                . esc_attr( $group )
                . '" aria-controls="gfcb-support-panel-'
                . esc_attr( $group )
                . '" aria-selected="'
                . ( $first ? 'true' : 'false' )
                . '" tabindex="'
                . ( $first ? '0' : '-1' )
                . '"><strong>'
                . esc_html( $definition['label'] )
                . '</strong><span data-notice-state>در حال بررسی</span></button>';
        }

        echo '</div><div class="gfcb-cal-notify-panels">';

        foreach ( $groups as $group => $definition ) {
            echo '<section class="gfcb-notice-panel" role="tabpanel" data-notice-panel="'
                . esc_attr( $group )
                . '" id="gfcb-support-panel-'
                . esc_attr( $group )
                . '" aria-labelledby="gfcb-support-tab-'
                . esc_attr( $group )
                . '"'
                . (
                    $group === $active_group
                        ? ''
                        : ' hidden'
                )
                . '>';

            echo '<h3>'
                . esc_html( $definition['label'] )
                . '</h3>';

            foreach ( $definition['events'] as $event ) {
                echo '<section class="gfcb-support-notify-variant">';

                if ( count( $definition['events'] ) > 1 ) {
                    echo '<h4>'
                        . esc_html( $labels[ $event ] )
                        . '</h4>';
                }

                foreach (
                    $audiences
                    as $audience => $caption
                ) {
                    $cfg = $settings_revision === ''
                        ? self::default_config()
                        : self::config(
                            $event,
                            $audience,
                            0
                        );

                    $name = 'rules['
                        . $event
                        . ']['
                        . $audience
                        . ']';

                    echo '<fieldset class="gfcb-cal-notify-recipient"><legend>'
                        . esc_html( $caption )
                        . '</legend>';

                    echo '<input type="hidden" name="'
                        . esc_attr( $name . '[present]' )
                        . '" value="1">';

                    echo '<div class="gfcb-notice-channels">';

                    foreach (
                        [
                            'email' => 'ایمیل',
                            'sms' => 'پیامک الگویی',
                        ]
                        as $channel => $text
                    ) {
                        echo '<section class="gfcb-notice-channel" data-notice-channel="'
                            . esc_attr( $channel )
                            . '"><header><h4>'
                            . esc_html( $text )
                            . '</h4><label class="gfcb-notice-switch">';

                        echo '<input type="checkbox" data-notice-enable name="'
                            . esc_attr(
                                $name
                                . '['
                                . $channel
                                . '_enabled]'
                            )
                            . '" value="1" '
                            . checked(
                                ! empty(
                                    $cfg[
                                        $channel . '_enabled'
                                    ]
                                ),
                                true,
                                false
                            )
                            . '> فعال</label></header>';

                        echo '<div class="gfcb-notice-fields" data-notice-fields>';

                        $fields = $channel === 'email'
                            ? [
                                'email_subject' => 'موضوع ایمیل',
                                'email_body' => 'متن ایمیل',
                            ]
                            : [
                                'sms_pattern_id' => 'شناسه الگو',
                                'sms_pattern_vars' => 'متغیرهای الگو، به‌ترتیب و با جداکننده ;',
                            ];

                        foreach (
                            $fields
                            as $key => $text
                        ) {
                            echo '<label class="gfcb-field"><span>'
                                . esc_html( $text )
                                . '</span>';

                            if ( $key === 'email_body' ) {
                                echo '<textarea rows="6" name="'
                                    . esc_attr(
                                        $name
                                        . '['
                                        . $key
                                        . ']'
                                    )
                                    . '">'
                                    . esc_textarea(
                                        (string) $cfg[ $key ]
                                    )
                                    . '</textarea>';
                            } else {
                                echo '<input type="text" name="'
                                    . esc_attr(
                                        $name
                                        . '['
                                        . $key
                                        . ']'
                                    )
                                    . '" value="'
                                    . esc_attr(
                                        (string) $cfg[ $key ]
                                    )
                                    . '"'
                                    . (
                                        $channel === 'sms'
                                            ? ' dir="ltr"'
                                            : ''
                                    )
                                    . '>';
                            }

                            echo '</label>';
                        }

                        echo '</div></section>';
                    }

                    echo '</div></fieldset>';
                }

                echo '</section>';
            }

            echo '</section>';
        }

        echo '</div></div>';

        echo '<details class="gfcb-notice-help">';
        echo '<summary>متغیرها و راهنمای ارسال</summary>';
        echo '<p>متغیرهای قابل استفاده: <code>{name}</code>، <code>{number}</code>، <code>{title}</code>، <code>{subject}</code>، <code>{status}</code>، <code>{message}</code> و <code>{url}</code>.</p>';
        echo '<p>هر رویداد داخل گروه، تنظیمات مستقلی دارد. یادداشت داخلی برای کاربر یا مدیرکل ارسال نمی‌شود.</p>';
        echo '<p>با ذخیره تنظیمات، پیام‌های پشتیبانیِ در صف با نسخه قبلی تنظیمات هنگام کنترل ارسال متوقف می‌شوند و خودکار دوباره ساخته نمی‌شوند.</p>';
        echo '<p>همه پیامک‌ها الگویی‌اند؛ متن الگو را در پنل سرویس پیامکی هماهنگ کنید و متغیرها را به‌ترتیب با <code>;</code> جدا کنید. فعال‌بودن کانال بدون شناسه الگو و گیرنده معتبر، تضمین ارسال نیست.</p>';
        echo '</details>';


        echo '<div class="gfcb-notice-actions">';
        echo '<span>همه گروه‌ها با هم منتشر می‌شوند؛ تغییر تب، ذخیره‌سازی نیست.</span>';
        submit_button(
            'انتشار تنظیمات همگانی پشتیبانی',
            'primary',
            'submit',
            false
        );
        echo '</div>';

        echo '<input type="hidden" name="gfcb_support_form_complete" value="1">';

        echo '</form>';
    }

    public static function save(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_die( 'دسترسی مجاز نیست.' );
        }

        check_admin_referer(
            'gfcb_support_notify_save'
        );

        if (
            ( $_POST['gfcb_support_form_complete'] ?? null ) !== '1'
            || ( $_POST['gfcb_support_global_editor'] ?? null ) !== '1'
        ) {
            wp_die(
                'فرم ناقص یا قدیمی است؛ هیچ تنظیمی ذخیره نشد.'
            );
        }

        $groups = self::event_groups();
        $raw_group = $_POST['gfcb_active_notice'] ?? '';

        $active_group = is_string( $raw_group )
            && isset( $groups[ $raw_group ] )
                ? $raw_group
                : 'ticket_created';

        $raw = (
            isset( $_POST['rules'] )
            && is_array( $_POST['rules'] )
        )
            ? wp_unslash( $_POST['rules'] )
            : [];

        $out = get_option( self::OPTION, [] );

        if (
            ! is_array( $out )
            || ! is_array( $out[0] ?? [] )
            || ! is_array( $out[0]['rules'] ?? [] )
        ) {
            wp_die(
                'ساختار تنظیمات قبلی معتبر نیست؛ برای جلوگیری از حذف داده، ذخیره انجام نشد.'
            );
        }

        $expected_revision = $_POST['gfcb_support_settings_revision']
            ?? null;

        if (
            ! is_string( $expected_revision )
            || ! hash_equals(
                self::global_revision( $out ),
                wp_unslash( $expected_revision )
            )
        ) {
            wp_die(
                'نسخه فرم با تنظیمات فعلی یکسان نیست؛ صفحه را تازه کنید و تغییرات را دوباره بررسی کنید.'
            );
        }

        $original = $out;
        $audiences = [ 'customer', 'global_admin' ];

        foreach (
            self::events()
            as $event => $label
        ) {
            foreach (
                $audiences
                as $audience
            ) {
                $row = $raw[ $event ][ $audience ]
                    ?? null;

                if (
                    ! is_array( $row )
                    || (
                        $row['present'] ?? ''
                    ) !== '1'
                ) {
                    wp_die(
                        'فرم ناقص ارسال شده است؛ هیچ تنظیمی ذخیره نشد.'
                    );
                }

                $cfg = [];

                foreach ( [ 'email', 'sms' ] as $channel ) {
                    $key = $channel . '_enabled';

                    if (
                        array_key_exists( $key, $row )
                        && $row[ $key ] !== '1'
                    ) {
                        wp_die(
                            'مقدار فعال‌بودن کانال معتبر نیست؛ تنظیمی ذخیره نشد.'
                        );
                    }

                    $cfg[ $key ] = array_key_exists( $key, $row )
                        ? 1
                        : 0;
                }

                foreach (
                    [
                        'email_subject',
                        'email_body',
                        'sms_pattern_id',
                        'sms_pattern_vars',
                    ]
                    as $key
                ) {
                    if (
                        ! is_string(
                            $row[ $key ] ?? null
                        )
                    ) {
                        wp_die(
                            'ساختار قالب معتبر نیست.'
                        );
                    }

                    $cfg[ $key ] = $key === 'email_body'
                        ? sanitize_textarea_field(
                            $row[ $key ]
                        )
                        : sanitize_text_field(
                            $row[ $key ]
                        );

                    if (
                        strlen( $cfg[ $key ] )
                        > (
                            $key === 'email_body'
                                ? 20000
                                : 2000
                        )
                    ) {
                        wp_die(
                            'طول قالب بیش از حد مجاز است.'
                        );
                    }
                }

                if (
                    $cfg['sms_enabled']
                    && trim(
                        $cfg['sms_pattern_id']
                    ) === ''
                ) {
                    wp_die(
                        'برای پیامک فعال، شناسه الگو الزامی است.'
                    );
                }

                if (
                    $cfg['email_enabled']
                    && (
                        trim(
                            $cfg['email_subject']
                        ) === ''
                        || trim(
                            $cfg['email_body']
                        ) === ''
                    )
                ) {
                    wp_die(
                        'موضوع و متن ایمیل فعال نباید خالی باشند.'
                    );
                }

                $out[0]['rules'][ $event ][ $audience ] = $cfg;
            }
        }



        foreach ( self::events() as $event => $label ) {
            $admin = $out[0]['rules'][ $event ]['global_admin'];

            if (
                $admin['email_enabled']
                && GFCB_Finance_Notifications::admin_email_recipients() === []
            ) {
                wp_die(
                    'برای ایمیل فعال مدیر، گیرنده معتبر را در تنظیمات اصلی افزونه ثبت کنید.'
                );
            }

            if (
                $admin['sms_enabled']
                && GFCB_Finance_Notifications::admin_mobile_recipients() === []
            ) {
                wp_die(
                    'برای پیامک فعال مدیر، شماره معتبر را در تنظیمات اصلی افزونه ثبت کنید.'
                );
            }
        }

        $meta = $original['_global'] ?? [];

        if ( ! is_array( $meta ) ) {
            wp_die(
                'ساختار نشانگر تنظیمات همگانی معتبر نیست؛ ذخیره انجام نشد.'
            );
        }

        if (
            ! array_key_exists(
                'legacy_scope_zero_rules',
                $meta
            )
        ) {
            $meta['legacy_scope_zero_rules'] =
                $original[0]['rules'] ?? [];
        }

        $meta['schema'] = 1;
        $meta['revision'] = wp_generate_uuid4();
        $meta['updated_at'] = current_time( 'mysql' );

        $out['_global'] = $meta;

        update_option(
            self::OPTION,
            $out,
            false
        );

        if (
            get_option(
                self::OPTION,
                []
            ) !== $out
        ) {
            wp_die(
                'بازخوانی تنظیمات ذخیره‌شده ناموفق بود.'
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'gfcb-tickets',
                    'tab' => 'notifications',
                    'saved' => 1,
                    'support_notice' => $active_group,
                ],
                admin_url(
                    'admin.php'
                )
            )
        );

        exit;
    }

    private static function log(
        string $message,
        int $id
    ): void {
        if (
            class_exists(
                'GFCB_Logger'
            )
        ) {
            GFCB_Logger::warning(
                'support',
                $message,
                [
                    'entity_id' => $id,
                ]
            );
        }
    }
}