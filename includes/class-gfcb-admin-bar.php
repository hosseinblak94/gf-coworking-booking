<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * اعلان‌های عملیاتی نوار مدیریت سفارش‌ها.
 */
class GFCB_Admin_Bar {

    const ADMIN_SLUG = 'gfcb';

    const AJAX_ACTION = 'gfcb_adminbar_counts';

    const NONCE_ACTION = 'gfcb_adminbar_counts';

    private static function withdrawal_alert_url(): string {
        return add_query_arg(
            [
                'page' => self::ADMIN_SLUG . '-wallet',
                'tab' => 'withdrawals',
            ],
            admin_url( 'admin.php' )
        );
    }

    public static function init(): void {
        add_action(
            'admin_bar_menu',
            [
                __CLASS__,
                'render',
            ],
            90
        );

        add_action(
            'wp_ajax_' . self::AJAX_ACTION,
            [
                __CLASS__,
                'ajax_counts',
            ]
        );

        add_action(
            'admin_enqueue_scripts',
            [
                __CLASS__,
                'enqueue_assets',
            ]
        );
    }

    public static function new_reservation_count(
        string $status = '',
        string $flag = '',
        int $calendar_id = 0,
        string $search = ''
    ): int {
        global $wpdb;

        $table = GFCB_DB::reservations_table();

        $where = [
            'admin_viewed_at IS NULL',
            'trashed_at IS NULL',
        ];

        $params = [];

        if ( $status !== '' ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        if ( $calendar_id > 0 ) {
            $where[]  = 'calendar_id = %d';
            $params[] = $calendar_id;
        }

        if ( $flag === 'starred' ) {
            $where[] = 'is_starred = 1';
        }

        if ( $search !== '' ) {
            $search_clause = GFCB_Reservation::search_clause(
                $search
            );

            if ( $search_clause['sql'] !== '' ) {
                $where[] = $search_clause['sql'];

                $params = array_merge(
                    $params,
                    $search_clause['params']
                );
            }
        }

        $sql = '
            SELECT COUNT(*)
            FROM ' . $table . '
            WHERE ' . implode( ' AND ', $where );

        if ( ! empty( $params ) ) {
            $sql = $wpdb->prepare(
                $sql,
                $params
            );
        }

        $count = $wpdb->get_var(
            $sql
        );

        if (
            null === $count
            && $wpdb->last_error !== ''
        ) {
            return 0;
        }

        return (int) $count;
    }

    private static function support_counts(): array {
        global $wpdb;

        $condition = "reservation_id > 0 AND (
            COALESCE(refund_quote, '') <> ''
            OR subject LIKE '[درخواست لغو]%%'
            OR subject LIKE '[درخواست تغییر]%%'
        )";

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT COUNT(*) AS total,
                    SUM(
                        CASE WHEN ' . $condition . '
                        THEN 1 ELSE 0 END
                    ) AS requests
                 FROM ' . GFCB_DB::tickets_table() . '
                 WHERE status IN (%s, %s)',
                GFCB_Tickets::STATUS_OPEN,
                GFCB_Tickets::STATUS_WAITING_SUPPORT
            )
        );

        return [
            'support' => max(
                0,
                (int) ( $row->total ?? 0 )
                    - (int) ( $row->requests ?? 0 )
            ),

            'requests' => (int) ( $row->requests ?? 0 )
                + GFCB_Order_Requests::count(
                    [
                        'status' => GFCB_Order_Requests::STATUS_PENDING,
                    ]
                ),
        ];
    }

    public static function notification_counts(): array {
        $new_count = self::new_reservation_count();

        $pending_approval_count = GFCB_Reservation::count(
            [
                'group_filter' => 'awaiting_review',
            ]
        );

        $support_counts = self::support_counts();

        $request_count = $support_counts['requests'];
        $support_count = $support_counts['support'];

        $failed_notification_count = class_exists(
            'GFCB_Notification_Queue'
        )
            ? GFCB_Notification_Queue::count(
                [
                    'status' => GFCB_Notification_Queue::STATUS_FAILED,
                ]
            )
            : 0;

        $withdrawal_count = 0;

        if (
            current_user_can( 'manage_options' )
            && class_exists( 'GFCB_Wallet' )
        ) {
            foreach (
                [
                    GFCB_Wallet::WITHDRAWAL_PENDING,
                    GFCB_Wallet::WITHDRAWAL_APPROVED,
                    GFCB_Wallet::WITHDRAWAL_PROCESSING,
                ]
                as $status
            ) {
                $withdrawal_count += max(
                    0,
                    GFCB_Wallet::withdrawal_count(
                        [
                            'status' => $status,
                        ]
                    )
                );
            }
        }

        $total = (
            (int) $new_count
            + (int) $pending_approval_count
            + (int) $request_count
            + (int) $support_count
            + (int) $failed_notification_count
            + $withdrawal_count
        );

        return [
            'total'                => max( 0, (int) $total ),
            'new'                  => max( 0, (int) $new_count ),
            'pending_approval'     => max( 0, (int) $pending_approval_count ),
            'requests'             => max( 0, (int) $request_count ),
            'support'              => max( 0, (int) $support_count ),
            'withdrawals'          => max( 0, (int) $withdrawal_count ),
            'failed_notifications' => max( 0, (int) $failed_notification_count ),
        ];
    }

    private static function admin_bar_url(
        array $args = []
    ): string {
        return add_query_arg(
            array_merge(
                [
                    'page' => self::ADMIN_SLUG,
                ],
                $args
            ),
            admin_url( 'admin.php' )
        );
    }

    public static function render(
        WP_Admin_Bar $admin_bar
    ): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            return;
        }

        $counts = self::notification_counts();


        $admin_bar->add_node(
            [
                'id'    => 'gfcb-adminbar-alerts',
                'title' => '<span class="gfcb-adminbar-alert-icon" aria-hidden="true"></span>'
                    . '<span class="gfcb-adminbar-alert-title">رزرویشن</span>'
                    . '<span class="gfcb-adminbar-alert-count">'
                    . (int) $counts['total']
                    . '</span>',
                'href'  => self::admin_bar_url(),
                'meta'  => [
                    'class' => 'gfcb-adminbar-alerts'
                        . (
                            $counts['total'] <= 0
                                ? ' is-empty'
                                : ''
                        ),

                    'data-total'  => (string) $counts['total'],
                    'data-loaded' => '1',
                ],
            ]
        );

        $items = [
            'new' => [
                'label' => 'سفارش‌های جدید',
                'count' => $counts['new'],
                'href'  => self::admin_bar_url(
                    [
                        'new' => 1,
                    ]
                ),
            ],

            'pending_approval' => [
                'label' => 'در انتظار تأیید',
                'count' => $counts['pending_approval'],
                'href'  => self::admin_bar_url(
                    [
                        'group' => 'awaiting_review',
                    ]
                ),
            ],

            'requests' => [
                'label' => 'درخواست‌های سفارش',
                'count' => $counts['requests'],
                'href' => add_query_arg(
                    [
                        'page' => 'gfcb-tickets',
                        'support_type' => 'request',
                    ],
                    admin_url( 'admin.php' )
                ),
            ],

            'support' => [
                'label' => 'تیکت‌های پشتیبانی',
                'count' => $counts['support'],
                'href' => add_query_arg(
                    [
                        'page' => 'gfcb-tickets',
                        'support_type' => 'ticket',
                    ],
                    admin_url( 'admin.php' )
                ),
            ],


            'withdrawals' => [
                'label' => 'درخواست‌های برداشت باز',
                'count' => $counts['withdrawals'],
                'href' => self::withdrawal_alert_url(),
            ],

            'failed_notifications' => [
                'label' => 'خطای پیامک / ایمیل',
                'count' => $counts['failed_notifications'],
                'href'  => add_query_arg(
                    [
                        'page'   => self::ADMIN_SLUG . '-logs',
                        'tab'    => 'sms',
                        'status' => 'failed',
                    ],
                    admin_url( 'admin.php' )
                ),
            ],
        ];

        foreach ( $items as $key => $item ) {
            $item_count = max(
                0,
                (int) $item['count']
            );

            $admin_bar->add_node(
                [
                    'id'     => 'gfcb-adminbar-alerts-' . $key,
                    'parent' => 'gfcb-adminbar-alerts',

                    'title' => '<span class="gfcb-adminbar-sub-label">'
                        . esc_html( $item['label'] )
                        . '</span>'
                        . '<span class="gfcb-adminbar-sub-count">'
                        . $item_count
                        . '</span>',

                    'href' => $item['href'],

                    'meta' => [
                        'class' => 'gfcb-adminbar-alert-sub '
                            . 'gfcb-adminbar-alert-sub-'
                            . $key
                            . (
                                $item_count <= 0
                                    ? ' is-empty'
                                    : ''
                            ),
                    ],
                ]
            );
        }
    }

    public static function ajax_counts(): void {
        if (
            ! current_user_can(
                'manage_options'
            )
        ) {
            wp_send_json_error(
                [
                    'message' => 'دسترسی مجاز نیست.',
                ],
                403
            );
        }

        check_ajax_referer(
            self::NONCE_ACTION,
            'nonce'
        );

        wp_send_json_success(
            [
                'counts' => self::notification_counts(),
                'urls'   => [
                    'root'                 => self::admin_bar_url(),
                    'new'                  => self::admin_bar_url(
                        [
                            'new' => 1,
                        ]
                    ),
                    'pending_approval'     => self::admin_bar_url(
                        [
                            'group' => 'awaiting_review',
                        ]
                    ),
                    'requests' => add_query_arg(
                        [
                            'page' => 'gfcb-tickets',
                            'support_type' => 'request',
                        ],
                        admin_url( 'admin.php' )
                    ),

                    'support' => add_query_arg(
                        [
                            'page' => 'gfcb-tickets',
                            'support_type' => 'ticket',
                        ],
                        admin_url( 'admin.php' )
                    ),
                    'withdrawals' => self::withdrawal_alert_url(),
                    'failed_notifications' => add_query_arg(
                        [
                            'page'   => self::ADMIN_SLUG . '-logs',
                            'tab'    => 'sms',
                            'status' => 'failed',
                        ],
                        admin_url( 'admin.php' )
                    ),
                ],
            ]
        );
    }

    public static function enqueue_assets(): void {
        if (
            ! is_admin_bar_showing()
            || ! current_user_can(
                'manage_options'
            )
        ) {
            return;
        }

        wp_enqueue_script(
            'jquery'
        );

        wp_add_inline_script(
            'jquery',
            self::adminbar_script(),
            'after'
        );

        wp_add_inline_style(
            'admin-bar',
            self::adminbar_css()
        );
    }

    private static function adminbar_script(): string {
        $data = [
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'action'       => self::AJAX_ACTION,
            'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
            'interval'     => 60000,
            'notifyTitle'  => 'اعلان جدید رزرویشن',
            'notifyBody'   => 'اعلان‌های مهم رزرو به‌روزرسانی شد.',
            'soundEnabled' => true,
        ];

        return 'window.GFCB_ADMINBAR_ALERTS='
            . wp_json_encode( $data )
            . ';
(function($){
    "use strict";

    var cfg = window.GFCB_ADMINBAR_ALERTS || {};
    var lastCounts = null;
    var polling = false;
    var audioReady = false;
    var notificationReady = false;

    function node(){
        return $("#wp-admin-bar-gfcb-adminbar-alerts");
    }

    function countNode(){
        return $("#wp-admin-bar-gfcb-adminbar-alerts .gfcb-adminbar-alert-count").first();
    }

    function playSound(){
        if (!cfg.soundEnabled || !audioReady) {
            return;
        }

        try {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) {
                return;
            }

            var ctx = new Ctx();
            var osc = ctx.createOscillator();
            var gain = ctx.createGain();

            osc.type = "sine";
            osc.frequency.value = 880;
            gain.gain.value = 0.045;

            osc.connect(gain);
            gain.connect(ctx.destination);

            osc.start();

            window.setTimeout(function(){
                osc.stop();
                ctx.close();
            }, 140);
        } catch(e) {}
    }

    function desktopNotify(total){
        if (!notificationReady || !("Notification" in window)) {
            return;
        }

        if (Notification.permission !== "granted") {
            return;
        }

        try {
            new Notification(cfg.notifyTitle || "رزرویشن", {
                body: (cfg.notifyBody || "اعلان جدید دارید") + " (" + total + ")",
                tag: "gfcb-adminbar-alerts",
                renotify: true
            });
        } catch(e) {}
    }

    function requestDesktopPermission(){
        if (!("Notification" in window)) {
            return;
        }

        if (Notification.permission === "default") {
            Notification.requestPermission(function(permission){
                notificationReady = permission === "granted";
            });
            return;
        }

        notificationReady = Notification.permission === "granted";
    }

    function setSubCount(key, count, url, label){
        var id = "#wp-admin-bar-gfcb-adminbar-alerts-" + key;
        var item = $(id);
        var link = item.children("a.ab-item").first();

        count = Math.max(
            0,
            Number(count || 0)
        );

        item.toggleClass(
            "is-empty",
            count <= 0
        );

        if (!link.length) {
            return;
        }

        link.attr(
            "href",
            url || "#"
        );

        link.html(
            "<span class=\"gfcb-adminbar-sub-label\">"
                + label
                + "</span>"
                + "<span class=\"gfcb-adminbar-sub-count\">"
                + count
                + "</span>"
        );
    }

    function updateSidebarBadge(newCount){
        var topMenuLink = $("#toplevel_page_gfcb > a.menu-top").first();
        var submenuLink = $("#toplevel_page_gfcb .wp-submenu a[href=\"admin.php?page=gfcb\"]").first();

        newCount = Math.max(
            0,
            Number(newCount || 0)
        );

        function syncBadge(link){
            if (!link.length) {
                return;
            }

            var badges = link.find(
                ".gfcb-live-menu-badge, .awaiting-mod"
            );

            if (newCount <= 0) {
                badges.remove();
                return;
            }

            var badge = badges.first();

            if (!badge.length) {
                badge = $(
                    "<span class=\"awaiting-mod gfcb-live-menu-badge\">"
                        + "<span class=\"pending-count\"></span>"
                        + "</span>"
                );

                link.append(
                    badge
                );

            } else {
                badge.addClass(
                    "gfcb-live-menu-badge"
                );
            }

            badges.not(
                badge
            ).remove();

            var pendingCount = badge.find(
                ".pending-count"
            ).first();

            if (!pendingCount.length) {
                pendingCount = $(
                    "<span class=\"pending-count\"></span>"
                );

                badge.empty().append(
                    pendingCount
                );
            }

            pendingCount.text(
                String(newCount)
            );

            badge
                .removeClass(function(index, className){
                    var matches = String(
                        className || ""
                    ).match(
                        /(^|\s)count-\S+/g
                    );

                    return matches
                        ? matches.join(" ")
                        : "";
                })
                .addClass(
                    "count-" + newCount
                );
        }

        syncBadge(
            topMenuLink
        );

        syncBadge(
            submenuLink
        );
    }

    function applyCounts(payload){
        if (!payload || !payload.counts) {
            return;
        }

        var counts = payload.counts;
        var urls = payload.urls || {};
        var total = Number(counts.total || 0);

        node().toggleClass(
            "is-empty",
            total <= 0
        );

        node().attr(
            "data-total",
            String(total)
        );

        countNode().text(
            String(total)
        );

        updateSidebarBadge(
            Number(counts.new || 0)
        );

        setSubCount("new", Number(counts.new || 0), urls.new, "سفارش‌های جدید");
        setSubCount("pending_approval", Number(counts.pending_approval || 0), urls.pending_approval, "در انتظار تأیید");
        setSubCount("requests", Number(counts.requests || 0), urls.requests, "درخواست‌های سفارش");
        setSubCount("support", Number(counts.support || 0), urls.support, "تیکت‌های پشتیبانی");
        setSubCount("withdrawals", Number(counts.withdrawals || 0), urls.withdrawals, "درخواست‌های برداشت باز");
        setSubCount("failed_notifications", Number(counts.failed_notifications || 0), urls.failed_notifications, "خطای پیامک / ایمیل");

        var increased = lastCounts && [
            "new",
            "pending_approval",
            "requests",
            "support",
            "withdrawals",
            "failed_notifications"
        ].some(function(key){
            return Number(counts[key] || 0)
                > Number(lastCounts[key] || 0);
        });

        if (increased) {
            playSound();
            desktopNotify(total);
        }

        lastCounts = $.extend({}, counts);
    }

    function poll(){
        if (polling || document.hidden) return;

        polling = true;

        $.post(cfg.ajaxUrl, {
            action: cfg.action,
            nonce: cfg.nonce
        }).done(function(res){
            if (res && res.success && res.data) {
                applyCounts(res.data);
            }
        }).always(function(){
            polling = false;
        });
    }

    $(document).on("visibilitychange", function(){
        if (!document.hidden) poll();
    });

    $(document).on("click", "#wp-admin-bar-gfcb-adminbar-alerts > a", function(){
        audioReady = true;
        requestDesktopPermission();
    });

    $(document).one("click keydown", function(){
        audioReady = true;
    });

    $(function(){
        lastCounts = {};

        [
            "new",
            "pending_approval",
            "requests",
            "support",
            "withdrawals",
            "failed_notifications"
        ].forEach(function(key){
            lastCounts[key] = Number(
                $(
                    "#wp-admin-bar-gfcb-adminbar-alerts-"
                    + key
                    + " .gfcb-adminbar-sub-count"
                ).first().text() || 0
            );
        });

        var initialNewCount = Number(
            $("#toplevel_page_gfcb > a.menu-top .pending-count")
                .first()
                .text()
            || 0
        );

        updateSidebarBadge(
            initialNewCount
        );

        window.setInterval(
            poll,
            Number(cfg.interval || 60000)
        );
    });

})(jQuery);';
    }

    private static function adminbar_css(): string {
        return '
#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts {
    direction: rtl;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts.is-empty {
    display: none !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts > .ab-item {
    display: inline-flex !important;
    align-items: center !important;
    gap: 5px !important;
    height: 32px !important;
    padding: 0 8px !important;
    color: #fff !important;
    background: linear-gradient(135deg, #4338ca, #c026d3) !important;
    border-inline-start: 1px solid rgba(255,255,255,.10);
    border-inline-end: 1px solid rgba(255,255,255,.10);
    font-weight: 800 !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts.hover > .ab-item,
#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts:hover > .ab-item {
    color: #fff !important;
    background: linear-gradient(135deg, #3730a3, #db2777) !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts .gfcb-adminbar-alert-icon {
    display: inline-block;
    flex: 0 0 auto;
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: #fb7185;
    box-shadow: 0 0 8px rgba(251, 113, 133, .85);
    animation: gfcbAdminbarPulse 1.5s ease-in-out infinite;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts .gfcb-adminbar-alert-title {
    display: inline-flex;
    align-items: center;
    color: #fff;
    font-size: 12px;
    font-weight: 900;
    line-height: 1;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts .gfcb-adminbar-alert-count {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    margin: 0;
    padding: 0 5px;
    border-radius: 999px;
    box-sizing: border-box;
    color: #fff !important;
    background: #ef4444 !important;
    box-shadow: 0 3px 9px rgba(239,68,68,.34);
    font-size: 10px;
    font-weight: 900;
    line-height: 18px;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-default {
    width: 225px !important;
    min-width: 225px !important;
    padding: 6px !important;
    background: #0f172a !important;
    border: 1px solid rgba(148, 163, 184, .20);
    border-radius: 0 0 10px 10px;
    box-shadow: 0 14px 32px rgba(15,23,42,.30);
    overflow: hidden;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-default > li {
    margin: 0 0 4px !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-default > li:last-child {
    margin-bottom: 0 !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-default > li.is-empty {
    display: none !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-default .ab-item {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 8px !important;
    width: auto !important;
    min-width: 0 !important;
    height: auto !important;
    min-height: 30px !important;
    padding: 5px 8px !important;
    box-sizing: border-box;
    color: #e5e7eb !important;
    background: #1e293b !important;
    border: 1px solid rgba(148, 163, 184, .14) !important;
    border-radius: 7px !important;
    font-size: 11px !important;
    font-weight: 800 !important;
    line-height: 1.4 !important;
    transition:
        background .15s ease,
        border-color .15s ease;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-default .ab-item:hover,
#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-default .ab-item:focus {
    color: #fff !important;
    background: #4f46e5 !important;
    border-color: rgba(199, 210, 254, .42) !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts .gfcb-adminbar-sub-label {
    display: block;
    min-width: 0;
    overflow: hidden;
    color: inherit;
    text-overflow: ellipsis;
    white-space: nowrap;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts .gfcb-adminbar-sub-count {
    display: inline-flex !important;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    min-width: 19px;
    height: 19px;
    margin: 0;
    padding: 0 5px;
    border-radius: 999px;
    box-sizing: border-box;
    color: #fff !important;
    background: #ef4444 !important;
    box-shadow: 0 3px 9px rgba(239,68,68,.25);
    font-size: 10px;
    font-weight: 900;
    line-height: 19px;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-new .gfcb-adminbar-sub-count {
    background: #ef4444 !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-pending_approval .gfcb-adminbar-sub-count {
    background: #f59e0b !important;
}

#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-requests .gfcb-adminbar-sub-count {
    background: #8b5cf6 !important;
}


#wpadminbar #wp-admin-bar-gfcb-adminbar-alerts-failed_notifications .gfcb-adminbar-sub-count {
    background: #dc2626 !important;
}

@keyframes gfcbAdminbarPulse {
    0%,
    100% {
        opacity: .55;
        transform: scale(.86);
    }

    50% {
        opacity: 1;
        transform: scale(1.12);
    }
}

#adminmenu #toplevel_page_gfcb > a {
    background: linear-gradient(135deg, #4f46e5, #7c3aed) !important;
    color: #fff !important;
    font-weight: 800;
}

#adminmenu #toplevel_page_gfcb > a .wp-menu-image::before {
    color: #fff !important;
}

#adminmenu #toplevel_page_gfcb.wp-has-current-submenu > a,
#adminmenu #toplevel_page_gfcb.current > a,
#adminmenu #toplevel_page_gfcb.opensub > a,
#adminmenu #toplevel_page_gfcb > a:hover {
    color: #fff !important;
    background: linear-gradient(135deg, #4338ca, #6d28d9) !important;
}

#adminmenu #toplevel_page_gfcb .gfcb-live-menu-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    margin-inline-start: 5px;
    padding: 0 5px;
    border-radius: 999px;
    box-sizing: border-box;
    color: #fff !important;
    background: #ef4444 !important;
    box-shadow: 0 0 0 2px rgba(255,255,255,.15);
    font-size: 10px;
    font-weight: 900;
    line-height: 18px;
}
';
    }
}