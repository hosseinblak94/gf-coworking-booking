<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * صفحه و عملیات مدیریت لاگ‌های افزونه.
 */
class GFCB_Admin_Logs {

    const SLUG = 'gfcb';

    public static function init(): void {
        add_action(
            'admin_post_gfcb_save_log_settings',
            [
                __CLASS__,
                'handle_save',
            ]
        );

        add_action(
            'admin_post_gfcb_retry_notification',
            [
                __CLASS__,
                'handle_retry_notification',
            ]
        );
        
        add_action(
            'admin_post_gfcb_manage_pending_notification',
            [
                __CLASS__,
                'handle_pending_notification',
            ]
        );

        add_action(
            'admin_post_gfcb_delete_notification',
            [
                __CLASS__,
                'handle_delete_notification',
            ]
        );

        add_action(
            'admin_post_gfcb_bulk_delete_notifications',
            [
                __CLASS__,
                'handle_bulk_delete_notifications',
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
            'شما اجازه مدیریت لاگ‌ها را ندارید.',
            'خطای دسترسی',
            [
                'response'  => 403,
                'back_link' => true,
            ]
        );
    }

    public static function render(): void {
        self::require_manage_options();

        $tab = sanitize_key(
            wp_unslash(
                $_GET['tab']
                ?? 'system'
            )
        );

        if (
            ! in_array(
                $tab,
                [
                    'system',
                    'sms',
                    'email',
                ],
                true
            )
        ) {
            $tab = 'system';
        }

        if (
            $tab === 'sms'
            || $tab === 'email'
        ) {
            self::render_notification_tab(
                $tab
            );

            return;
        }

        if ( ! class_exists( 'GFCB_Logger' ) ) {
            echo '<div class="wrap"><h1>لاگ‌ها</h1><p>Logger در دسترس نیست.</p></div>';
            return;
        }

        $level = isset( $_GET['level'] )
            ? sanitize_key(
                wp_unslash(
                    $_GET['level']
                )
            )
            : '';

        $channel = isset( $_GET['channel'] )
            ? sanitize_key(
                wp_unslash(
                    $_GET['channel']
                )
            )
            : '';

        $search = isset( $_GET['s'] )
            ? sanitize_text_field(
                wp_unslash(
                    $_GET['s']
                )
            )
            : '';

        $paged = max(
            1,
            absint(
                $_GET['paged'] ?? 1
            )
        );

        $per = 50;

        $args = [
            'level'   => $level,
            'channel' => $channel,
            'search'  => $search,
            'limit'   => $per,
            'offset'  => ( $paged - 1 ) * $per,
        ];

        $rows = GFCB_Logger::query(
            $args
        );

        $total = GFCB_Logger::count(
            $args
        );

        $pages = max(
            1,
            (int) ceil(
                $total / $per
            )
        );

        echo '<div class="wrap gfcb-admin-wrap"><div class="gfcb-panel gfcb-logs-panel">';

        echo '<div class="gfcb-panel-head">';
        echo '<div class="gfcb-panel-head-icon">🧾</div>';
        echo '<div class="gfcb-panel-head-text">';
        echo '<h2>لاگ‌ها و اطلاع‌رسانی‌ها</h2>';
        echo '<p>لاگ‌های سیستمی، پیامک‌ها و ایمیل‌های مرتبط با سفارش‌ها را مشاهده کنید.</p>';
        echo '</div>';
        echo '</div>';

        self::render_tabs(
            'system'
        );

        $log_options = get_option(
            'gfcb_log_settings',
            []
        );

        $retention = isset( $log_options['retention_days'] )
            ? absint( $log_options['retention_days'] )
            : 30;

        if ( $retention < 1 ) {
            $retention = 30;
        }

        if ( isset( $_GET['gfcb_log_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>تنظیمات لاگ ذخیره شد.</p></div>';
        }

        if ( isset( $_GET['gfcb_log_purged'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>همه لاگ‌ها پاک شدند.</p></div>';
        }

        if ( isset( $_GET['gfcb_log_cleaned'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>لاگ‌های قدیمی پاک شدند.</p></div>';
        }

        echo '<div class="gfcb-panel-card gfcb-log-settings">';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gfcb-res-filter">';

        wp_nonce_field(
            'gfcb_save_log_settings',
            'gfcb_log_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_save_log_settings">';
        echo '<label>مدت نگهداری لاگ (روز):</label>';
        echo '<input type="number" name="retention_days" min="1" max="365" value="' . esc_attr( $retention ) . '" style="width:90px;">';
        echo '<button type="submit" name="do" value="save" class="gfcb-btn-primary">ذخیره</button>';
        echo '<button type="submit" name="do" value="cleanup" class="gfcb-btn-sm" onclick="return confirm(\'لاگ‌های قدیمی‌تر از مدت نگهداری همین حالا پاک شوند؟\');">پاک‌سازی لاگ‌های قدیمی</button>';
        echo '<button type="submit" name="do" value="purge" class="gfcb-btn-sm" onclick="return confirm(\'همه لاگ‌ها همین حالا پاک شوند؟ این کار برگشت‌ناپذیر است.\');">پاک‌سازی همه لاگ‌ها</button>';
        echo '<span class="gfcb-panel-hint">لاگ‌های قدیمی‌تر از این مدت به‌صورت خودکار روزانه پاک می‌شوند.</span>';
        echo '</form>';
        echo '</div>';

        echo '<div class="gfcb-panel-card gfcb-log-filter">';
        echo '<form method="get" class="gfcb-res-filter">';
        echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG . '-logs' ) . '">';

        echo '<select name="level">';
        echo '<option value="">همه سطح‌ها</option>';

        foreach (
            [
                'info'    => 'اطلاعات',
                'warning' => 'هشدار',
                'error'   => 'خطا',
            ]
            as $level_key => $level_label
        ) {
            echo '<option value="'
                . esc_attr( $level_key )
                . '"'
                . selected(
                    $level,
                    $level_key,
                    false
                )
                . '>'
                . esc_html( $level_label )
                . '</option>';
        }

        echo '</select>';

        echo '<select name="channel">';
        echo '<option value="">همه کانال‌ها</option>';

        foreach (
            self::channel_labels()
            as $channel_key => $channel_label
        ) {
            echo '<option value="'
                . esc_attr( $channel_key )
                . '"'
                . selected(
                    $channel,
                    $channel_key,
                    false
                )
                . '>'
                . esc_html( $channel_label )
                . '</option>';
        }

        echo '</select>';

        echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="جست‌وجو در پیام/متن لاگ">';
        echo '<button type="submit" class="gfcb-btn-primary">فیلتر</button>';
        echo '</form>';
        echo '</div>';

        echo '<div class="gfcb-panel-card">';
        echo '<div class="gfcb-panel-hint" style="margin-bottom:10px;">مجموع لاگ‌ها: <b>' . esc_html( number_format_i18n( $total ) ) . '</b></div>';
        echo '<table class="gfcb-table gfcb-log-table">';
        echo '<thead><tr>';
        echo '<th style="width:70px;">#</th>';
        echo '<th style="width:90px;">سطح</th>';
        echo '<th style="width:110px;">کانال</th>';
        echo '<th>پیام</th>';
        echo '<th style="width:110px;">رزرو</th>';
        echo '<th style="width:160px;">تاریخ</th>';
        echo '</tr></thead><tbody>';

        if ( empty( $rows ) ) {
            echo '<tr><td colspan="6">لاگی یافت نشد.</td></tr>';
        } else {
            foreach ( $rows as $row ) {
                echo '<tr>';
                echo '<td>' . esc_html( (string) (int) $row->id ) . '</td>';
                echo '<td>' . self::level_badge( (string) $row->level ) . '</td>';
                echo '<td>' . esc_html( self::channel_label( (string) $row->channel ) ) . '</td>';
                echo '<td>';
                echo '<div>' . esc_html( $row->message ) . '</div>';

                if ( ! empty( $row->context ) ) {
                    echo '<details class="gfcb-log-details"><summary>جزئیات</summary>';
                    echo '<pre>' . esc_html( $row->context ) . '</pre>';
                    echo '</details>';
                }

                echo '</td>';

                echo '<td>'
                    . (
                        (int) $row->reservation_id > 0
                            ? '#' . esc_html( (string) (int) $row->reservation_id )
                            : '—'
                    )
                    . '</td>';

                echo '<td>'
                    . esc_html(
                        self::format_datetime(
                            (string) $row->created_at
                        )
                    )
                    . '</td>';

                echo '</tr>';
            }
        }

        echo '</tbody></table></div>';

        if ( $pages > 1 ) {
            echo '<div class="tablenav"><div class="tablenav-pages" style="margin-top:12px;">';

            for ( $page_number = 1; $page_number <= $pages; $page_number++ ) {
                $url = add_query_arg(
                    [
                        'page'    => self::SLUG . '-logs',
                        'paged'   => $page_number,
                        'level'   => $level,
                        'channel' => $channel,
                        's'       => $search,
                    ],
                    admin_url( 'admin.php' )
                );

                $style = $page_number === $paged
                    ? ' style="font-weight:bold;"'
                    : '';

                echo '<a class="gfcb-btn-sm"'
                    . $style
                    . ' href="'
                    . esc_url( $url )
                    . '">'
                    . esc_html( (string) $page_number )
                    . '</a> ';
            }

            echo '</div></div>';
        }

        echo '</div></div>';
    }

    private static function render_tabs(
        string $active_tab
    ): void {
        $tabs = [
            'system' => [
                'label' => 'لاگ‌های سیستمی',
                'icon'  => 'dashicons-list-view',
            ],
            'sms' => [
                'label' => 'پیامک‌های ارسال‌شده',
                'icon'  => 'dashicons-smartphone',
            ],
            'email' => [
                'label' => 'ایمیل‌های ارسال‌شده',
                'icon'  => 'dashicons-email-alt',
            ],
        ];

        echo '<nav class="nav-tab-wrapper gfcb-log-tabs">';

        foreach ( $tabs as $tab_key => $tab ) {
            $url = add_query_arg(
                [
                    'page' => self::SLUG . '-logs',
                    'tab'  => $tab_key,
                ],
                admin_url( 'admin.php' )
            );

            echo '<a class="nav-tab'
                . (
                    $active_tab === $tab_key
                        ? ' nav-tab-active'
                        : ''
                )
                . '" href="'
                . esc_url( $url )
                . '">';

            echo '<span class="dashicons '
                . esc_attr( $tab['icon'] )
                . '" aria-hidden="true"></span>';

            echo esc_html(
                $tab['label']
            );

            echo '</a>';
        }

        echo '</nav>';
    }

    private static function render_notification_tab(
        string $channel
    ): void {
        if (
            ! class_exists(
                'GFCB_Notification_Queue'
            )
        ) {
            echo '<div class="wrap"><h1>اطلاع‌رسانی‌ها</h1><p>Notification Queue در دسترس نیست.</p></div>';
            return;
        }

        $channel = $channel === 'email'
            ? 'email'
            : 'sms';

        $status = sanitize_key(
            wp_unslash(
                $_GET['status']
                ?? ''
            )
        );

        if (
            $status !== ''
            && ! in_array(
                $status,
                GFCB_Notification_Queue::allowed_statuses(),
                true
            )
        ) {
            $status = '';
        }

        $search = sanitize_text_field(
            wp_unslash(
                $_GET['s']
                ?? ''
            )
        );

        $reservation_id = absint(
            $_GET['reservation_id']
            ?? 0
        );

        $paged = max(
            1,
            absint(
                $_GET['paged']
                ?? 1
            )
        );

        $per_page = 50;

        $query_args = [
            'channel'        => $channel,
            'status'         => $status,
            'search'         => $search,
            'reservation_id' => $reservation_id,
            'limit'          => $per_page,
            'offset'         => (
                $paged - 1
            ) * $per_page,
        ];

        $rows = GFCB_Notification_Queue::query(
            $query_args
        );

        $total = GFCB_Notification_Queue::count(
            $query_args
        );

        $pages = max(
            1,
            (int) ceil(
                $total / $per_page
            )
        );

        $title = $channel === 'sms'
            ? 'پیامک‌های ارسال‌شده'
            : 'ایمیل‌های ارسال‌شده';

        $description = $channel === 'sms'
            ? 'پیامک‌های ارسال‌شده، در صف و زمان‌بندی‌شده سفارش‌ها.'
            : 'ایمیل‌های ارسال‌شده، در صف و زمان‌بندی‌شده سفارش‌ها.';

        echo '<div class="wrap gfcb-admin-wrap">';
        echo '<div class="gfcb-panel gfcb-logs-panel">';

        echo '<div class="gfcb-panel-head">';
        echo '<div class="gfcb-panel-head-icon">';
        echo $channel === 'sms'
            ? '📱'
            : '✉️';
        echo '</div>';

        echo '<div class="gfcb-panel-head-text">';
        echo '<h2>' . esc_html( $title ) . '</h2>';
        echo '<p>' . esc_html( $description ) . '</p>';
        echo '</div>';
        echo '</div>';

        self::render_tabs(
            $channel
        );
        
        if (
            isset(
                $_GET['gfcb_retry_queued']
            )
        ) {
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p>اطلاع‌رسانی ناموفق دوباره در صف ارسال قرار گرفت.</p>';
            echo '</div>';
        }
        
        if (
            isset(
                $_GET['gfcb_notification_released']
            )
        ) {
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p>زمان اجرای اطلاع‌رسانی به زمان فعلی تغییر کرد و پیام در اولین اجرای صف پردازش می‌شود.</p>';
            echo '</div>';
        }

        if (
            isset(
                $_GET['gfcb_notification_cancelled']
            )
        ) {
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p>اطلاع‌رسانی زمان‌بندی‌شده لغو شد.</p>';
            echo '</div>';
        }

        if (
            isset(
                $_GET['gfcb_notification_deleted']
            )
        ) {
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p>رکورد پیامک/ایمیل با موفقیت حذف شد.</p>';
            echo '</div>';
        }

        if (
            isset(
                $_GET['gfcb_notifications_bulk_deleted']
            )
        ) {
            $deleted_count = absint(
                $_GET['gfcb_notifications_bulk_deleted']
            );

            echo '<div class="notice notice-success is-dismissible">';
            echo '<p>'
                . esc_html(
                    number_format_i18n(
                        $deleted_count
                    )
                )
                . ' رکورد پیامک/ایمیل با موفقیت حذف شد.</p>';
            echo '</div>';
        }

        if (
            isset(
                $_GET['gfcb_notification_bulk_none']
            )
        ) {
            echo '<div class="notice notice-warning is-dismissible">';
            echo '<p>هیچ رکوردی برای حذف انتخاب نشده بود.</p>';
            echo '</div>';
        }

        self::render_notification_summary(
            $channel
        );

        echo '<div class="gfcb-panel-card gfcb-log-filter">';

        echo '<form method="get" class="gfcb-res-filter">';

        echo '<input type="hidden" name="page" value="'
            . esc_attr(
                self::SLUG . '-logs'
            )
            . '">';

        echo '<input type="hidden" name="tab" value="'
            . esc_attr( $channel )
            . '">';

        echo '<select name="status">';
        echo '<option value="">همه وضعیت‌ها</option>';

        foreach (
            self::notification_status_labels()
            as $status_key => $status_label
        ) {
            echo '<option value="'
                . esc_attr( $status_key )
                . '"'
                . selected(
                    $status,
                    $status_key,
                    false
                )
                . '>'
                . esc_html( $status_label )
                . '</option>';
        }

        echo '</select>';

        echo '<input type="number" min="1" name="reservation_id" value="'
            . (
                $reservation_id > 0
                    ? esc_attr( $reservation_id )
                    : ''
            )
            . '" placeholder="شناسه سفارش">';

        echo '<input type="search" name="s" value="'
            . esc_attr( $search )
            . '" placeholder="گیرنده، موضوع یا متن پیام">';

        echo '<button type="submit" class="gfcb-btn-primary">';
        echo 'فیلتر';
        echo '</button>';

        echo '</form>';
        echo '</div>';

        echo '<div class="gfcb-panel-card">';

        echo '<div class="gfcb-notification-table-toolbar">';

        echo '<div class="gfcb-panel-hint">';
        echo 'تعداد رکوردها: <b>'
            . esc_html(
                number_format_i18n(
                    $total
                )
            )
            . '</b>';
        echo '<br><small>یادآوری‌های ناموفق پس از تکمیل همگام‌سازی قابل حذف‌اند؛ یادآوری‌های در صف را می‌توانید لغو کنید و سوابق موفق یا در حال پردازش حذف نمی‌شوند.</small>';
        echo '</div>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url(
                    'admin-post.php'
                )
            )
            . '" id="gfcb-notification-bulk-delete-form">';

        wp_nonce_field(
            'gfcb_bulk_delete_notifications',
            'gfcb_bulk_delete_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_bulk_delete_notifications">';

        echo '<input type="hidden" name="channel" value="'
            . esc_attr( $channel )
            . '">';

        echo '<button type="submit" class="gfcb-btn-sm gfcb-button-danger" onclick="return confirm(\'رکوردهای پیامک/ایمیل انتخاب‌شده برای همیشه حذف شوند؟\');">';

        echo '<span class="dashicons dashicons-trash" aria-hidden="true"></span>';
        echo 'حذف انتخاب‌شده‌ها';

        echo '</button>';
        echo '</form>';

        echo '</div>';

        echo '<div class="gfcb-table-wrap">';
        echo '<table class="gfcb-table gfcb-notification-log-table">';

        echo '<thead><tr>';

        echo '<th class="gfcb-notification-select-column">';

        echo '<input type="checkbox" aria-label="انتخاب همه پیام‌های قابل حذف" onclick="var checked=this.checked;document.querySelectorAll(\'.gfcb-notification-select\').forEach(function(item){item.checked=checked;});">';

        echo '</th>';

        echo '<th>#</th>';
        echo '<th>وضعیت</th>';
        echo '<th>نوع پیام</th>';
        echo '<th>مخاطب</th>';
        echo '<th>گیرنده</th>';

        if ( $channel === 'email' ) {
            echo '<th>موضوع</th>';
        }

        echo '<th>پیام</th>';
        echo '<th>سفارش</th>';
        echo '<th>تلاش</th>';
        echo '<th>زمان اجرا / برنامه‌ریزی</th>';
        echo '<th>زمان ارسال</th>';
        echo '<th>عملیات</th>';
        echo '</tr></thead>';

        echo '<tbody>';

        if ( empty( $rows ) ) {
            $colspan = $channel === 'email'
                ? 13
                : 12;

            echo '<tr><td colspan="'
                . esc_attr( $colspan )
                . '">رکوردی یافت نشد.</td></tr>';

        } else {
            foreach ( $rows as $row ) {
                self::render_notification_row(
                    $row,
                    $channel
                );
            }
        }

        echo '</tbody>';
        echo '</table>';
        echo '</div>';
        echo '</div>';

        if ( $pages > 1 ) {
            echo '<div class="tablenav">';
            echo '<div class="tablenav-pages" style="margin-top:12px;">';

            for (
                $page_number = 1;
                $page_number <= $pages;
                $page_number++
            ) {
                $url = add_query_arg(
                    [
                        'page'           => self::SLUG . '-logs',
                        'tab'            => $channel,
                        'paged'          => $page_number,
                        'status'         => $status,
                        's'              => $search,
                        'reservation_id' => $reservation_id,
                    ],
                    admin_url( 'admin.php' )
                );

                echo '<a class="gfcb-btn-sm'
                    . (
                        $page_number === $paged
                            ? ' is-active'
                            : ''
                    )
                    . '" href="'
                    . esc_url( $url )
                    . '">'
                    . esc_html(
                        (string) $page_number
                    )
                    . '</a> ';
            }

            echo '</div>';
            echo '</div>';
        }

        echo '</div>';
        echo '</div>';
    }
    
    private static function render_notification_summary(
        string $channel
    ): void {
        $cards = [
            'sent' => [
                'label' => 'ارسال‌شده',
                'class' => 'success',
            ],
            'pending' => [
                'label' => 'در صف یا زمان‌بندی‌شده',
                'class' => 'warning',
            ],
            'processing' => [
                'label' => 'در حال ارسال',
                'class' => 'info',
            ],
            'failed' => [
                'label' => 'ناموفق',
                'class' => 'danger',
            ],
        ];

        echo '<div class="gfcb-notification-log-summary">';

        foreach ( $cards as $status => $card ) {
            $count = GFCB_Notification_Queue::count(
                [
                    'channel' => $channel,
                    'status'  => $status,
                ]
            );

            echo '<div class="gfcb-notification-log-stat is-'
                . esc_attr( $card['class'] )
                . '">';

            echo '<span>'
                . esc_html( $card['label'] )
                . '</span>';

            echo '<b>'
                . esc_html(
                    number_format_i18n(
                        $count
                    )
                )
                . '</b>';

            echo '</div>';
        }

        echo '</div>';
    }
    
    private static function render_pending_action_form(
        object $row,
        string $channel,
        string $operation,
        string $label,
        bool $danger = false
    ): void {
        $queue_id = (int) (
            $row->id
            ?? 0
        );

        if ( $queue_id <= 0 ) {
            return;
        }

        echo '<form method="post" action="'
            . esc_url(
                admin_url(
                    'admin-post.php'
                )
            )
            . '" class="gfcb-notification-retry-form">';

        wp_nonce_field(
            'gfcb_manage_pending_notification_'
                . $queue_id,
            'gfcb_notification_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_manage_pending_notification">';

        echo '<input type="hidden" name="queue_id" value="'
            . esc_attr( $queue_id )
            . '">';

        echo '<input type="hidden" name="channel" value="'
            . esc_attr( $channel )
            . '">';

        echo '<input type="hidden" name="notification_operation" value="'
            . esc_attr( $operation )
            . '">';

        echo '<button type="submit" class="gfcb-btn-sm'
            . (
                $danger
                    ? ' gfcb-button-danger'
                    : ''
            )
            . '" onclick="return confirm(\''
            . esc_js(
                $danger
                    ? 'این اطلاع‌رسانی لغو شود؟'
                    : 'زمان اجرای این اطلاع‌رسانی به زمان فعلی تغییر کند؟'
            )
            . '\');">';

        echo esc_html( $label );
        echo '</button>';
        echo '</form>';
    }
    
    private static function render_notification_row(
        object $row,
        string $channel
    ): void {
        $reservation_id = (int) (
            $row->reservation_id
            ?? 0
        );

        $reservation = $reservation_id > 0
            ? GFCB_Reservation::get(
                $reservation_id
            )
            : null;

        $booking_number = $reservation
            ? (string) (
                $reservation->booking_number
                ?: '#' . $reservation_id
            )
            : (
                $reservation_id > 0
                    ? '#' . $reservation_id
                    : '—'
            );

        $status = sanitize_key(
            (string) (
                $row->status
                ?? ''
            )
        );

        $is_reminder = (string) ( $row->event_type ?? '' )
            === 'reservation_reminder';

        $reminder_sync_pending = ! empty(
            $row->reminder_sync_pending
        );

        $can_delete = (
            ! $is_reminder
            || (
                $status === GFCB_Notification_Queue::STATUS_FAILED
                && ! $reminder_sync_pending
            )
        )
            && $status !== GFCB_Notification_Queue::STATUS_PROCESSING
            && empty( $row->claimed_at );

        $available_at = (string) (
            $row->available_at
            ?? ''
        );

        $display_message = GFCB_Notification_Queue::display_message(
            $row
        );

        $available_datetime = self::parse_datetime(
            $available_at
        );

        if (
            $status === 'pending'
            && $available_datetime
            && $available_datetime->getTimestamp()
                > current_time( 'timestamp' )
        ) {
            $display_status = 'scheduled';

        } else {
            $display_status = $status;
        }

        echo '<tr>';

        echo '<td class="gfcb-notification-select-column">';

        if ( $can_delete ) {
            echo '<input'
                . ' type="checkbox"'
                . ' class="gfcb-notification-select"'
                . ' name="queue_ids[]"'
                . ' value="'
                . esc_attr(
                    (int) $row->id
                )
                . '"'
                . ' form="gfcb-notification-bulk-delete-form"'
                . ' aria-label="انتخاب اطلاع‌رسانی شماره '
                . esc_attr(
                    (int) $row->id
                )
                . '"'
                . '>';
        } else {
            echo '—';
        }

        echo '</td>';

        echo '<td>'
            . esc_html(
                (string) (
                    (int) $row->id
                )
            )
            . '</td>';

        echo '<td>'
            . self::notification_status_badge(
                $display_status
            )
            . '</td>';

        echo '<td>'
            . esc_html(
                self::notification_event_label(
                    (string) (
                        $row->event_type
                        ?? ''
                    )
                )
            )
            . '</td>';

        echo '<td>'
            . esc_html(
                self::notification_audience_label(
                    (string) (
                        $row->audience
                        ?? ''
                    )
                )
            )
            . '</td>';

        echo '<td dir="ltr">'
            . esc_html(
                (string) (
                    $row->recipient
                    ?? ''
                )
            )
            . '</td>';

        if ( $channel === 'email' ) {
            echo '<td>'
                . esc_html(
                    (string) (
                        $row->subject
                        ?? '—'
                    )
                )
                . '</td>';
        }

        echo '<td>';

        echo '<div class="gfcb-notification-log-message">'
            . nl2br(
                esc_html(
                    $display_message
                )
            )
            . '</div>';
            
        if (
            $channel === 'sms'
            && is_array(
                $row->payload
                ?? null
            )
            && ! empty(
                $row->payload['pattern_vars']
            )
        ) {
            $pattern_vars = $row->payload['pattern_vars'];

            if ( is_array( $pattern_vars ) ) {
                $pattern_vars = implode(
                    ';',
                    array_map(
                        'strval',
                        $pattern_vars
                    )
                );
            }

            echo '<details class="gfcb-log-details">';
            echo '<summary>متغیرهای الگو</summary>';

            echo '<pre>'
                . esc_html(
                    (string) $pattern_vars
                )
                . '</pre>';

            echo '</details>';
        }

        if ( ! empty( $row->last_error ) ) {
            echo '<details class="gfcb-log-details">';
            echo '<summary>خطای آخر</summary>';
            echo '<pre>'
                . esc_html(
                    (string) $row->last_error
                )
                . '</pre>';
            echo '</details>';
        }

        echo '</td>';

        echo '<td>';

        if ( $reservation_id > 0 ) {
            $reservation_url = add_query_arg(
                [
                    'page' => self::SLUG,
                    'view' => $reservation_id,
                ],
                admin_url( 'admin.php' )
            );

            echo '<a href="'
                . esc_url( $reservation_url )
                . '">';

            echo esc_html(
                $booking_number
            );

            echo '</a>';

            echo '<small style="display:block;color:#64748b;">#'
                . esc_html(
                    (string) $reservation_id
                )
                . '</small>';

        } else {
            echo '—';
        }

        echo '</td>';

        echo '<td>';

        echo esc_html(
            number_format_i18n(
                (int) (
                    $row->attempts
                    ?? 0
                )
            )
        );

        echo ' / ';

        echo esc_html(
            number_format_i18n(
                (int) (
                    $row->max_attempts
                    ?? 0
                )
            )
        );

        echo '</td>';

        $formatted_available_at = self::format_datetime(
            $available_at
        );

        if (
            $formatted_available_at === '—'
            && ! empty( $row->created_at )
        ) {
            $formatted_available_at = self::format_datetime(
                (string) $row->created_at
            );
        }

        echo '<td>'
            . esc_html(
                $formatted_available_at
            )
            . '</td>';

        echo '<td>'
            . esc_html(
                ! empty( $row->sent_at )
                    ? self::format_datetime(
                        (string) $row->sent_at
                    )
                    : '—'
            )
            . '</td>';

        echo '<td>';

        echo '<div class="gfcb-notification-log-actions">';

        $has_primary_action = false;

        if ( $status === 'failed' ) {
            $has_primary_action = true;

            echo '<form method="post" action="'
                . esc_url(
                    admin_url(
                        'admin-post.php'
                    )
                )
                . '" class="gfcb-notification-retry-form">';

            wp_nonce_field(
                'gfcb_retry_notification_'
                    . (int) $row->id,
                'gfcb_retry_nonce'
            );

            echo '<input type="hidden" name="action" value="gfcb_retry_notification">';

            echo '<input type="hidden" name="queue_id" value="'
                . esc_attr(
                    (int) $row->id
                )
                . '">';

            echo '<input type="hidden" name="channel" value="'
                . esc_attr( $channel )
                . '">';

            echo '<button type="submit" class="gfcb-btn-sm" onclick="return confirm(\'این اطلاع‌رسانی دوباره در صف ارسال قرار گیرد؟\');">';

            echo '<span class="dashicons dashicons-update" aria-hidden="true"></span>';
            echo 'ارسال مجدد';

            echo '</button>';
            echo '</form>';

        } elseif ( $status === 'pending' ) {
            $has_primary_action = true;

            if ( $display_status === 'scheduled' ) {
                self::render_pending_action_form(
                    $row,
                    $channel,
                    'release_now',
                    'انتقال به ابتدای صف'
                );
            }

            self::render_pending_action_form(
                $row,
                $channel,
                'cancel',
                'لغو',
                true
            );
        }

        if ( $can_delete ) {
            echo '<form method="post" action="'
                . esc_url(
                    admin_url(
                        'admin-post.php'
                    )
                )
                . '" class="gfcb-notification-retry-form">';

            wp_nonce_field(
                'gfcb_delete_notification_'
                    . (int) $row->id,
                'gfcb_delete_nonce'
            );

            echo '<input type="hidden" name="action" value="gfcb_delete_notification">';

            echo '<input type="hidden" name="queue_id" value="'
                . esc_attr(
                    (int) $row->id
                )
                . '">';

            echo '<input type="hidden" name="channel" value="'
                . esc_attr( $channel )
                . '">';

            echo '<button type="submit" class="gfcb-btn-sm gfcb-button-danger" onclick="return confirm(\'این رکورد پیامک/ایمیل برای همیشه از لاگ حذف شود؟\');">';

            echo '<span class="dashicons dashicons-trash" aria-hidden="true"></span>';
            echo 'حذف';

            echo '</button>';
            echo '</form>';

            if ( ! $has_primary_action ) {
                echo '<span class="screen-reader-text">فقط حذف در دسترس است.</span>';
            }
        } elseif ( $is_reminder ) {
            $reminder_delete_title = $reminder_sync_pending
                ? 'وضعیت این یادآوری هنوز در حال همگام‌سازی است.'
                : 'فقط یادآوری ناموفق پس از تکمیل همگام‌سازی قابل حذف است.';

            $reminder_delete_label = $reminder_sync_pending
                ? 'همگام‌سازی یادآوری؛ فعلاً غیرقابل حذف'
                : 'سابقه یادآوری؛ حذف فقط در وضعیت ناموفق';

            echo '<span class="gfcb-notification-log-badge is-neutral" title="'
                . esc_attr( $reminder_delete_title )
                . '">'
                . esc_html( $reminder_delete_label )
                . '</span>';
        } elseif ( ! $has_primary_action ) {
            echo '<span class="screen-reader-text">حذف هنگام پردازش در دسترس نیست.</span>';
        }

        echo '</div>';
        echo '</td>';
    }
    
    private static function notification_status_labels(): array {
        return [
            'pending'    => 'در صف',
            'processing' => 'در حال ارسال',
            'sent'       => 'ارسال‌شده',
            'failed'     => 'ناموفق',
            'cancelled'  => 'لغوشده',
        ];
    }

    private static function notification_status_badge(
        string $status
    ): string {
        $labels = array_merge(
            self::notification_status_labels(),
            [
                'scheduled' => 'برنامه‌ریزی‌شده',
            ]
        );

        $classes = [
            'pending'    => 'warning',
            'scheduled'  => 'info',
            'processing' => 'info',
            'sent'       => 'success',
            'failed'     => 'danger',
            'cancelled'  => 'neutral',
        ];

        return '<span class="gfcb-notification-log-badge is-'
            . esc_attr(
                $classes[ $status ]
                ?? 'neutral'
            )
            . '">'
            . esc_html(
                $labels[ $status ]
                ?? $status
            )
            . '</span>';
    }

    private static function notification_event_label(
        string $event_type
    ): string {
        $labels = [
            'order_created'             => 'ایجاد سفارش',
            'payment_success'           => 'پرداخت موفق',
            'payment_failed'            => 'پرداخت ناموفق',
            'approval_pending'          => 'در انتظار تأیید',
            'approval_approved'         => 'تأیید سفارش',
            'approval_rejected'         => 'رد سفارش',
            'approval_overdue'          => 'تأخیر در بررسی',
            'refund_required'           => 'نیازمند بازپرداخت',
            'refund_completed'          => 'تکمیل بازپرداخت',
            'refund_failed'             => 'خطای بازپرداخت',
            'reservation_reminder'      => 'یادآوری رزرو',
            'reservation_rescheduled'   => 'تغییر زمان رزرو',
            'reservation_cancelled'     => 'لغو سفارش',
            'customer_request_created'  => 'درخواست مشتری',
            'customer_request_reviewed' => 'بررسی درخواست مشتری',
            'admin_manual_message'      => 'پیام دستی مدیر',
            'credit_granted'            => 'اعطای اعتبار',
            'coupon_assigned'           => 'تخصیص کوپن',
        ];

        $event_type = sanitize_key(
            $event_type
        );

        $labels = array_merge(
            $labels,
            GFCB_Support_Notifications::events()
        );

        return $labels[ $event_type ]
            ?? (
                $event_type !== ''
                    ? str_replace(
                        '_',
                        ' ',
                        $event_type
                    )
                    : 'اطلاع‌رسانی'
            );
    }

    private static function notification_audience_label(
        string $audience
    ): string {
        $labels = [
            'customer'       => 'مشتری',
            'calendar_admin' => 'مدیر تقویم',
            'global_admin'   => 'مدیر کل',
        ];

        $audience = sanitize_key(
            $audience
        );

        return $labels[ $audience ]
            ?? $audience;
    }
    
    public static function handle_pending_notification(): void {
        self::require_manage_options();

        $queue_id = absint(
            $_POST['queue_id']
            ?? 0
        );

        check_admin_referer(
            'gfcb_manage_pending_notification_'
                . $queue_id,
            'gfcb_notification_nonce'
        );

        if (
            ! class_exists(
                'GFCB_Notification_Queue'
            )
        ) {
            wp_die(
                'سرویس صف اطلاع‌رسانی در دسترس نیست.',
                'خطای سرویس',
                [
                    'response'  => 500,
                    'back_link' => true,
                ]
            );
        }

        $operation = sanitize_key(
            wp_unslash(
                $_POST['notification_operation']
                ?? ''
            )
        );

        $channel = sanitize_key(
            wp_unslash(
                $_POST['channel']
                ?? ''
            )
        );

        if (
            ! in_array(
                $channel,
                [
                    'sms',
                    'email',
                ],
                true
            )
        ) {
            $channel = 'sms';
        }

        if ( $operation === 'release_now' ) {
            $result = GFCB_Notification_Queue::release_pending_now(
                $queue_id,
                get_current_user_id()
            );

            $success_flag = 'gfcb_notification_released';

        } elseif ( $operation === 'cancel' ) {
            $result = GFCB_Notification_Queue::cancel_pending(
                $queue_id,
                get_current_user_id()
            );

            $success_flag = 'gfcb_notification_cancelled';

        } else {
            wp_die(
                'عملیات اطلاع‌رسانی معتبر نیست.',
                'عملیات نامعتبر',
                [
                    'response'  => 400,
                    'back_link' => true,
                ]
            );
        }

        if ( is_wp_error( $result ) ) {
            wp_die(
                esc_html(
                    $result->get_error_message()
                ),
                'خطا در مدیریت اطلاع‌رسانی',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'        => self::SLUG . '-logs',
                    'tab'         => $channel,
                    $success_flag => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }
    
    public static function handle_retry_notification(): void {
        self::require_manage_options();

        $queue_id = absint(
            $_POST['queue_id']
            ?? 0
        );

        check_admin_referer(
            'gfcb_retry_notification_'
                . $queue_id,
            'gfcb_retry_nonce'
        );

        if (
            ! class_exists(
                'GFCB_Notification_Queue'
            )
            || ! method_exists(
                'GFCB_Notification_Queue',
                'retry_failed'
            )
        ) {
            wp_die(
                'سرویس ارسال مجدد اطلاع‌رسانی در دسترس نیست.',
                'خطای سرویس',
                [
                    'response'  => 500,
                    'back_link' => true,
                ]
            );
        }

        $channel = sanitize_key(
            wp_unslash(
                $_POST['channel']
                ?? ''
            )
        );

        if (
            ! in_array(
                $channel,
                [
                    'sms',
                    'email',
                ],
                true
            )
        ) {
            $channel = 'sms';
        }

        $result = GFCB_Notification_Queue::retry_failed(
            $queue_id,
            get_current_user_id()
        );

        if ( is_wp_error( $result ) ) {
            wp_die(
                esc_html(
                    $result->get_error_message()
                ),
                'خطا در ارسال مجدد',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'              => self::SLUG . '-logs',
                    'tab'               => $channel,
                    'gfcb_retry_queued' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    /**
     * حذف یک رکورد پیامک یا ایمیل از صف اطلاع‌رسانی.
     */
    public static function handle_delete_notification(): void {
        self::require_manage_options();

        $queue_id = absint(
            $_POST['queue_id']
            ?? 0
        );

        check_admin_referer(
            'gfcb_delete_notification_'
                . $queue_id,
            'gfcb_delete_nonce'
        );

        if (
            ! class_exists(
                'GFCB_Notification_Queue'
            )
            || ! method_exists(
                'GFCB_Notification_Queue',
                'delete'
            )
        ) {
            wp_die(
                'سرویس حذف اطلاع‌رسانی در دسترس نیست.',
                'خطای سرویس',
                [
                    'response'  => 500,
                    'back_link' => true,
                ]
            );
        }

        if ( $queue_id <= 0 ) {
            wp_die(
                'شناسه اطلاع‌رسانی معتبر نیست.',
                'درخواست نامعتبر',
                [
                    'response'  => 400,
                    'back_link' => true,
                ]
            );
        }

        $channel = sanitize_key(
            wp_unslash(
                $_POST['channel']
                ?? ''
            )
        );

        if (
            ! in_array(
                $channel,
                [
                    GFCB_Notification_Queue::CHANNEL_SMS,
                    GFCB_Notification_Queue::CHANNEL_EMAIL,
                ],
                true
            )
        ) {
            wp_die(
                'کانال اطلاع‌رسانی معتبر نیست.',
                'درخواست نامعتبر',
                [
                    'response'  => 400,
                    'back_link' => true,
                ]
            );
        }

        $result = GFCB_Notification_Queue::delete(
            $queue_id,
            get_current_user_id()
        );

        if ( is_wp_error( $result ) ) {
            wp_die(
                esc_html(
                    $result->get_error_message()
                ),
                'خطا در حذف اطلاع‌رسانی',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'                      => self::SLUG . '-logs',
                    'tab'                       => $channel,
                    'gfcb_notification_deleted' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function handle_bulk_delete_notifications(): void {
        self::require_manage_options();

        check_admin_referer(
            'gfcb_bulk_delete_notifications',
            'gfcb_bulk_delete_nonce'
        );

        $channel = sanitize_key(
            wp_unslash(
                $_POST['channel']
                ?? ''
            )
        );

        if (
            ! in_array(
                $channel,
                [
                    'sms',
                    'email',
                ],
                true
            )
        ) {
            $channel = 'sms';
        }

        $queue_ids = isset(
            $_POST['queue_ids']
        ) && is_array(
            $_POST['queue_ids']
        )
            ? array_map(
                'absint',
                wp_unslash(
                    $_POST['queue_ids']
                )
            )
            : [];

        $queue_ids = array_values(
            array_unique(
                array_filter(
                    $queue_ids
                )
            )
        );

        if ( empty( $queue_ids ) ) {
            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'                       => self::SLUG . '-logs',
                        'tab'                        => $channel,
                        'gfcb_notification_bulk_none'=> 1,
                    ],
                    admin_url( 'admin.php' )
                )
            );

            exit;
        }

        if (
            ! class_exists(
                'GFCB_Notification_Queue'
            )
            || ! method_exists(
                'GFCB_Notification_Queue',
                'delete_many'
            )
        ) {
            wp_die(
                'سرویس حذف گروهی اطلاع‌رسانی در دسترس نیست.',
                'خطای سرویس',
                [
                    'response'  => 500,
                    'back_link' => true,
                ]
            );
        }

        $result = GFCB_Notification_Queue::delete_many(
            $queue_ids,
            get_current_user_id()
        );

        if ( is_wp_error( $result ) ) {
            wp_die(
                esc_html(
                    $result->get_error_message()
                ),
                'خطا در حذف گروهی اطلاع‌رسانی',
                [
                    'response'  => 409,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'                           => self::SLUG . '-logs',
                    'tab'                            => $channel,
                    'gfcb_notifications_bulk_deleted'=> (int) (
                        $result['deleted']
                        ?? 0
                    ),
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    public static function handle_save(): void {
        self::require_manage_options();

        check_admin_referer(
            'gfcb_save_log_settings',
            'gfcb_log_nonce'
        );

        $days = absint(
            $_POST['retention_days'] ?? 30
        );

        $days = max(
            1,
            min(
                365,
                $days ?: 30
            )
        );

        update_option(
            'gfcb_log_settings',
            [
                'retention_days' => $days,
            ]
        );

        $operation = sanitize_key(
            $_POST['do'] ?? 'save'
        );

        $redirect_flag = 'gfcb_log_saved';

        if (
            $operation === 'purge'
            && class_exists( 'GFCB_Logger' )
            && method_exists(
                'GFCB_Logger',
                'clear_all'
            )
        ) {
            GFCB_Logger::clear_all();
            $redirect_flag = 'gfcb_log_purged';

        } elseif (
            $operation === 'cleanup'
            && class_exists( 'GFCB_Logger' )
            && method_exists(
                'GFCB_Logger',
                'cleanup'
            )
        ) {
            GFCB_Logger::cleanup(
                $days
            );

            $redirect_flag = 'gfcb_log_cleaned';
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'         => self::SLUG . '-logs',
                    $redirect_flag => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    private static function level_badge(
        string $level
    ): string {
        $colors = [
            'debug'   => '#6b7280',
            'info'    => '#3b82f6',
            'warning' => '#f59e0b',
            'error'   => '#ef4444',
        ];

        $color = $colors[ $level ]
            ?? '#6b7280';

        return '<span style="display:inline-block;padding:2px 9px;border-radius:999px;background:'
            . esc_attr( $color )
            . ';color:#fff;font-size:12px;">'
            . esc_html( $level )
            . '</span>';
    }

    private static function channel_labels(): array {
        return [
            'payment' => 'تراکنش',
            'email'   => 'ایمیل',
            'sms'     => 'پیامک',
        ];
    }

    private static function channel_label(
        string $channel
    ): string {
        $labels = self::channel_labels();

        return $labels[ $channel ]
            ?? $channel;
    }
    
    private static function parse_datetime(
        string $mysql
    ): ?DateTimeImmutable {
        $mysql = trim(
            $mysql
        );

        if (
            $mysql === ''
            || $mysql === '0000-00-00 00:00:00'
            || $mysql === '0000-00-00'
        ) {
            return null;
        }

        if (
            ! preg_match(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                $mysql
            )
        ) {
            return null;
        }

        $datetime = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $mysql,
            wp_timezone()
        );

        if ( ! $datetime ) {
            return null;
        }

        $errors = DateTimeImmutable::getLastErrors();

        if (
            is_array( $errors )
            && (
                ! empty( $errors['warning_count'] )
                || ! empty( $errors['error_count'] )
            )
        ) {
            return null;
        }

        /*
         * createFromFormat ممکن است تاریخ نامعتبر را Normalize کند؛
         * برای مثال روز ۳۲ را وارد ماه بعد کند. تطابق مجدد جلوی آن را
         * می‌گیرد.
         */
        if (
            $datetime->format(
                'Y-m-d H:i:s'
            ) !== $mysql
        ) {
            return null;
        }

        return $datetime;
    }

    private static function format_datetime(
        string $mysql
    ): string {
        $datetime = self::parse_datetime(
            $mysql
        );

        if ( ! $datetime ) {
            return '—';
        }

        if ( ! class_exists( 'GFCB_Jalali' ) ) {
            return $datetime->format(
                'Y-m-d H:i'
            );
        }

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            (int) $datetime->format( 'Y' ),
            (int) $datetime->format( 'm' ),
            (int) $datetime->format( 'd' )
        );

        return sprintf(
            '%04d/%02d/%02d %s',
            $jy,
            $jm,
            $jd,
            $datetime->format( 'H:i' )
        );
    }
}