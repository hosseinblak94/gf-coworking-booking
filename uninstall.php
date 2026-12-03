<?php
/**
 * حذف کامل داده‌های افزونه هنگام حذف (uninstall) از وردپرس.
 * فقط زمانی اجرا می‌شود که کاربر افزونه را از پنل «حذف» کند.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

/**
 * حذف بازگشتی پوشه اختصاصی آپلود افزونه.
 */
function gfcb_uninstall_remove_directory(
    string $directory,
    string $allowed_parent
): void {
    $directory = wp_normalize_path(
        untrailingslashit( $directory )
    );

    $allowed_parent = wp_normalize_path(
        untrailingslashit( $allowed_parent )
    );

    if (
        $directory === ''
        || $allowed_parent === ''
        || $directory === $allowed_parent
        || strpos(
            $directory . '/',
            trailingslashit( $allowed_parent )
        ) !== 0
        || ! file_exists( $directory )
    ) {
        return;
    }

    if ( is_link( $directory ) ) {
        unlink( $directory );
        return;
    }

    if ( ! is_dir( $directory ) ) {
        wp_delete_file( $directory );
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        ),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ( $iterator as $item ) {
        $item_path = wp_normalize_path(
            $item->getPathname()
        );

        if (
            strpos(
                $item_path . '/',
                trailingslashit( $directory )
            ) !== 0
        ) {
            continue;
        }

        if (
            $item->isLink()
            || $item->isFile()
        ) {
            wp_delete_file(
                $item_path
            );
            continue;
        }

        if ( $item->isDir() ) {
            rmdir( $item_path );
        }
    }

    rmdir( $directory );
}


/*
 * شناسه صفحه‌ها باید قبل از حذف optionهای افزونه خوانده شوند.
 */
$gfcb_my_reservations_page_id = (int) get_option(
    'gfcb_my_reservations_page',
    0
);

$gfcb_account_page_id = (int) get_option(
    'gfcb_account_page',
    0
);

// ۱) حذف جداول اختصاصی افزونه.
$tables = [
    $wpdb->prefix . 'gfcb_calendars',
    $wpdb->prefix . 'gfcb_calendar_days',
    $wpdb->prefix . 'gfcb_bookings',
    $wpdb->prefix . 'gfcb_coupon_usages',
    $wpdb->prefix . 'gfcb_coupons',
    $wpdb->prefix . 'gfcb_addons',
    $wpdb->prefix . 'gfcb_addon_bookings',
    $wpdb->prefix . 'gfcb_reservations',
    $wpdb->prefix . 'gfcb_transactions',
    $wpdb->prefix . 'gfcb_reservation_events',
    $wpdb->prefix . 'gfcb_notification_queue',
    $wpdb->prefix . 'gfcb_refunds',
    $wpdb->prefix . 'gfcb_reschedule_adjustments',
    $wpdb->prefix . 'gfcb_user_identities',
    $wpdb->prefix . 'gfcb_auth_challenges',
    $wpdb->prefix . 'gfcb_user_notifications',
    $wpdb->prefix . 'gfcb_reservation_credits',
    $wpdb->prefix . 'gfcb_user_credit_ledger',
    $wpdb->prefix . 'gfcb_user_credits',
    $wpdb->prefix . 'gfcb_wallet_transactions',
    $wpdb->prefix . 'gfcb_wallet_topups',
    $wpdb->prefix . 'gfcb_wallet_withdrawals',
    $wpdb->prefix . 'gfcb_wallet_accounts',
    $wpdb->prefix . 'gfcb_ticket_attachments',
    $wpdb->prefix . 'gfcb_ticket_messages',
    $wpdb->prefix . 'gfcb_tickets',
    $wpdb->prefix . 'gfcb_ticket_categories',
    $wpdb->prefix . 'gfcb_order_request_messages',
    $wpdb->prefix . 'gfcb_order_requests',
    $wpdb->prefix . 'gfcb_logs',
];
foreach ( $tables as $t ) {
    $wpdb->query( "DROP TABLE IF EXISTS `{$t}`" );
}

// ۱-۲) حذف کرون‌های افزونه.
foreach (
    [
        'gfcb_reconcile_pending',
        'gfcb_process_notification_queue',
        'gfcb_reservation_reminders',
    ]
    as $gfcb_hook
) {
    $gfcb_ts = wp_next_scheduled( $gfcb_hook );

    while ( $gfcb_ts ) {
        wp_unschedule_event( $gfcb_ts, $gfcb_hook );
        $gfcb_ts = wp_next_scheduled( $gfcb_hook );
    }
}

// ۱-۳) حذف capabilityهای اختصاصی از همه‌ی نقش‌ها.
$gfcb_caps = [
    'gfcb_view_reservations',
    'gfcb_approve_reservations',
    'gfcb_reject_reservations',
    'gfcb_manage_refunds',
    'gfcb_manage_calendars',
    'gfcb_manage_notifications',
    'gfcb_view_reports',
    'gfcb_export_reservations',
    'gfcb_delete_reservations',
    'gfcb_manage_reservations',
];

foreach ( wp_roles()->roles as $gfcb_role_key => $gfcb_role_data ) {
    $gfcb_role = get_role( $gfcb_role_key );

    if ( ! $gfcb_role ) {
        continue;
    }

    foreach ( $gfcb_caps as $gfcb_cap ) {
        $gfcb_role->remove_cap( $gfcb_cap );
    }
}

// ۲) حذف همه‌ی optionهای افزونه (که با gfcb_ شروع می‌شوند).
$opts = $wpdb->get_col(
    "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'gfcb\\_%'"
);
foreach ( (array) $opts as $opt ) {
    delete_option( $opt );
}

$gfcb_seen_meta_ids = $wpdb->get_col(
    $wpdb->prepare(
        "SELECT umeta_id
         FROM {$wpdb->usermeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $wpdb->esc_like(
            '_gfcb_support_seen_v1_'
                . $wpdb->prefix
                . 'ticket_'
        ) . '%',
        $wpdb->esc_like(
            '_gfcb_support_seen_v1_'
                . $wpdb->prefix
                . 'request_'
        ) . '%'
    )
);

foreach ( (array) $gfcb_seen_meta_ids as $gfcb_seen_meta_id ) {
    delete_metadata_by_mid(
        'user',
        (int) $gfcb_seen_meta_id
    );
}

// ۳) حذف صفحه‌های خودکار افزونه در صورت وجود.
if ( $gfcb_my_reservations_page_id > 0 ) {
    wp_delete_post(
        $gfcb_my_reservations_page_id,
        true
    );
}

if ( $gfcb_account_page_id > 0 ) {
    wp_delete_post(
        $gfcb_account_page_id,
        true
    );
}

// ۴) پاک‌سازی transientهای افزونه.
$wpdb->query(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_gfcb\\_%' OR option_name LIKE '\\_transient\\_timeout\\_gfcb\\_%'"
);

// ۵) حذف فایل‌های آپلودشده توسط افزونه.
$gfcb_uploads = wp_upload_dir();

if (
    empty( $gfcb_uploads['error'] )
    && ! empty( $gfcb_uploads['basedir'] )
) {
    $gfcb_uploads_base_dir = wp_normalize_path(
        (string) $gfcb_uploads['basedir']
    );

    $gfcb_uploads_directory = trailingslashit(
        $gfcb_uploads_base_dir
    ) . 'gfcb-uploads';

    gfcb_uninstall_remove_directory(
        $gfcb_uploads_directory,
        $gfcb_uploads_base_dir
    );
}