<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class GFCB_DB {

    /** per-request cache برای تقویم‌ها */
    private static array $calendar_cache = [];

    /** per-request cache برای ردیف‌های روز (کلید: calendar_id:from:to) */
    private static array $days_cache = [];

    /** per-request cache برای لیست همه‌ی تقویم‌ها */
    private static ?array $calendars_cache = null;

    /** per-request cache برای map مصرفِ confirmed روزانه/دوره‌ای بر اساس پله */
    private static array $usage_tier_cache = [];

    /** per-request cache برای map مصرفِ confirmed ساعتی بر اساس پله */
    private static array $slot_usage_tier_cache = [];

    public static function calendars_table() { global $wpdb; return $wpdb->prefix . 'gfcb_calendars'; }
    public static function days_table()      { global $wpdb; return $wpdb->prefix . 'gfcb_calendar_days'; }
    public static function bookings_table()  { global $wpdb; return $wpdb->prefix . 'gfcb_bookings'; }
    public static function coupons_table()   { global $wpdb; return $wpdb->prefix . 'gfcb_coupons'; }
    public static function coupon_usages_table() { global $wpdb; return $wpdb->prefix . 'gfcb_coupon_usages'; }

    public static function coupon_first_order_schema_ready(): bool {
        static $ready = false;
        if ( $ready ) {
            return true;
        }
        global $wpdb;
        foreach ( [
            self::coupons_table() => [ 'first_order_scope' ],
            self::coupon_usages_table() => [ 'first_order_scope', 'first_order_calendar_id' ],
        ] as $table => $needed ) {
            $columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
            if ( $wpdb->last_error !== '' || ! is_array( $columns ) || array_diff( $needed, $columns ) !== [] ) {
                return false;
            }
        }
        $ready = true;
        return true;
    }
    public static function addons_table()    { global $wpdb; return $wpdb->prefix . 'gfcb_addons'; }
    public static function addon_bookings_table() { global $wpdb; return $wpdb->prefix . 'gfcb_addon_bookings'; }
    public static function reservations_table() { global $wpdb; return $wpdb->prefix . 'gfcb_reservations'; }
    public static function transactions_table() { global $wpdb; return $wpdb->prefix . 'gfcb_transactions'; }
    public static function notification_queue_table() { global $wpdb; return $wpdb->prefix . 'gfcb_notification_queue'; }
    public static function reschedule_adjustments_table() { global $wpdb; return $wpdb->prefix . 'gfcb_reschedule_adjustments'; }
    public static function logs_table() { global $wpdb; return $wpdb->prefix . 'gfcb_logs'; }
    public static function user_identities_table() { global $wpdb; return $wpdb->prefix . 'gfcb_user_identities'; }
    public static function auth_challenges_table() { global $wpdb; return $wpdb->prefix . 'gfcb_auth_challenges'; }
    public static function order_requests_table() { global $wpdb; return $wpdb->prefix . 'gfcb_order_requests'; }
    public static function order_request_messages_table() { global $wpdb; return $wpdb->prefix . 'gfcb_order_request_messages'; }
    public static function ticket_categories_table() { global $wpdb; return $wpdb->prefix . 'gfcb_ticket_categories'; }
    public static function tickets_table() { global $wpdb; return $wpdb->prefix . 'gfcb_tickets'; }
    public static function ticket_messages_table() { global $wpdb; return $wpdb->prefix . 'gfcb_ticket_messages'; }
    public static function ticket_attachments_table() { global $wpdb; return $wpdb->prefix . 'gfcb_ticket_attachments'; }
    public static function wallet_accounts_table() { global $wpdb; return $wpdb->prefix . 'gfcb_wallet_accounts'; }
    public static function wallet_transactions_table() { global $wpdb; return $wpdb->prefix . 'gfcb_wallet_transactions'; }
    public static function wallet_withdrawals_table() { global $wpdb; return $wpdb->prefix . 'gfcb_wallet_withdrawals'; }
    public static function wallet_topups_table() { global $wpdb; return $wpdb->prefix . 'gfcb_wallet_topups'; }
    public static function user_credits_table() { global $wpdb; return $wpdb->prefix . 'gfcb_user_credits'; }
    public static function user_credit_ledger_table() { global $wpdb; return $wpdb->prefix . 'gfcb_user_credit_ledger'; }
    public static function reservation_credits_table() { global $wpdb; return $wpdb->prefix . 'gfcb_reservation_credits'; }
    public static function user_notifications_table() { global $wpdb; return $wpdb->prefix . 'gfcb_user_notifications'; }

    public static function install() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();

        $c  = self::calendars_table();
        $d  = self::days_table();
        $b  = self::bookings_table();
        $cp = self::coupons_table();


        dbDelta( "CREATE TABLE {$c} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL DEFAULT '',
            type VARCHAR(20) NOT NULL DEFAULT 'daily',
            default_price DECIMAL(15,2) NOT NULL DEFAULT 0,
            default_inventory INT(11) NOT NULL DEFAULT 1,
            open_hour INT(11) NOT NULL DEFAULT 8,
            close_hour INT(11) NOT NULL DEFAULT 18,
            slot_minutes INT(11) NOT NULL DEFAULT 60,
            selection_mode VARCHAR(20) NOT NULL DEFAULT 'scattered',
            discount_rules LONGTEXT NULL,
            user_tiers LONGTEXT NULL,
            price_mode VARCHAR(20) NOT NULL DEFAULT 'tiered',
            tier_inventory_mode VARCHAR(20) NOT NULL DEFAULT 'shared',
            booking_until DATE NULL,
            booking_until_time VARCHAR(8) NULL,
            weekly_offdays VARCHAR(40) NULL,
            special_label VARCHAR(191) NULL,
            special_color VARCHAR(20) NULL,
            show_inventory TINYINT(1) NOT NULL DEFAULT 0,
            enable_coupon TINYINT(1) NOT NULL DEFAULT 1,
            form_fields LONGTEXT NULL,
            form_position VARCHAR(10) NOT NULL DEFAULT 'after',
            extra_settings LONGTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY type (type)
        ) {$charset};" );

        dbDelta( "CREATE TABLE {$d} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            calendar_id BIGINT(20) UNSIGNED NOT NULL,
            gdate DATE NOT NULL,
            price DECIMAL(15,2) NULL,
            price_json LONGTEXT NULL,
            slot_prices LONGTEXT NULL,
            inventory INT(11) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            note VARCHAR(255) NULL,
            label_color VARCHAR(20) NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY cal_date (calendar_id, gdate),
            KEY calendar_id (calendar_id)
        ) {$charset};" );

        dbDelta( "CREATE TABLE {$b} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            calendar_id BIGINT(20) UNSIGNED NOT NULL,
            gdate DATE NOT NULL,
            slot_start TIME NULL,
            qty INT(11) NOT NULL DEFAULT 1,
            tier_min INT(11) NULL,
            tier_max INT(11) NULL,
            tier_index INT(11) NULL,
            entry_id BIGINT(20) UNSIGNED NOT NULL,
            transaction_id VARCHAR(191) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'confirmed',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY cal_date_slot_status (calendar_id, gdate, slot_start, status),
            KEY cal_date_slot_status_tier (calendar_id, gdate, slot_start, status, tier_index),
            KEY entry_id (entry_id),
            KEY status (status)
        ) {$charset};" );

        dbDelta( "CREATE TABLE {$cp} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(64) NOT NULL,
            type VARCHAR(10) NOT NULL DEFAULT 'percent',
            amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            min_total DECIMAL(15,2) NOT NULL DEFAULT 0,
            usage_limit INT(11) NOT NULL DEFAULT 0,
            used_count INT(11) NOT NULL DEFAULT 0,
            held_count INT(11) NOT NULL DEFAULT 0,
            per_user_limit INT(11) NOT NULL DEFAULT 0,
            scope_type VARCHAR(20) NOT NULL DEFAULT 'public',
            allowed_user_ids LONGTEXT NULL,
            stackable TINYINT(1) NOT NULL DEFAULT 0,
            calendar_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            first_order_scope VARCHAR(20) NOT NULL DEFAULT 'none',
            expires_at DATE NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY code (code),
            KEY is_active (is_active),
            KEY scope_type (scope_type)
        ) {$charset};" );

        $coupon_usages = self::coupon_usages_table();

        dbDelta( "CREATE TABLE {$coupon_usages} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            coupon_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            reservation_id BIGINT(20) UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'held',
            first_order_scope VARCHAR(20) NOT NULL DEFAULT 'none',
            first_order_calendar_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            idempotency_key VARCHAR(191) NOT NULL,
            held_at DATETIME NOT NULL,
            committed_at DATETIME NULL,
            released_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY reservation_id (reservation_id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY coupon_id (coupon_id),
            KEY user_id (user_id),
            KEY coupon_user_status (coupon_id, user_id, status),
            KEY status (status)
        ) {$charset};" );

        $ad = self::addons_table();

        dbDelta( "CREATE TABLE {$ad} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            description VARCHAR(255) NULL,
            price DECIMAL(15,2) NOT NULL DEFAULT 0,
            pricing_basis VARCHAR(20) NOT NULL DEFAULT 'flat',
            quantity_enabled TINYINT(1) NOT NULL DEFAULT 1,
            inventory INT(11) NULL,
            calendar_ids LONGTEXT NULL,
            is_required TINYINT(1) NOT NULL DEFAULT 0,
            icon VARCHAR(64) NULL,
            color VARCHAR(20) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY is_active (is_active)
        ) {$charset};" );

        $abk = self::addon_bookings_table();

        dbDelta( "CREATE TABLE {$abk} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            addon_id BIGINT(20) UNSIGNED NOT NULL,
            entry_id BIGINT(20) UNSIGNED NOT NULL,
            qty INT(11) NOT NULL DEFAULT 1,
            status VARCHAR(20) NOT NULL DEFAULT 'confirmed',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY addon_status (addon_id, status),
            KEY entry_id (entry_id)
        ) {$charset};" );

        // === نسل مستقل ۴.۰: «رزرو» به‌عنوان موجودیت درجه‌یک ===
        $rsv = self::reservations_table();

        dbDelta( "CREATE TABLE {$rsv} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            calendar_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            approval_mode VARCHAR(20) NOT NULL DEFAULT 'auto',
            decision_note TEXT NULL,
            paid_at DATETIME NULL,
            decided_at DATETIME NULL,
            decided_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            refunded_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            refunded_at DATETIME NULL,
            customer_data LONGTEXT NULL,
            items LONGTEXT NULL,
            addon_items LONGTEXT NULL,
            users_count INT(11) NOT NULL DEFAULT 1,
            tier_index INT(11) NULL,
            coupon_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
            discount_total DECIMAL(15,2) NOT NULL DEFAULT 0,
            credit_discount_total DECIMAL(15,2) NOT NULL DEFAULT 0,
            addons_total DECIMAL(15,2) NOT NULL DEFAULT 0,
            tax_total DECIMAL(15,2) NOT NULL DEFAULT 0,
            amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            wallet_paid_total DECIMAL(15,2) NOT NULL DEFAULT 0,
            gateway_payable_total DECIMAL(15,2) NOT NULL DEFAULT 0,
            wallet_hold_transaction_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            currency VARCHAR(10) NOT NULL DEFAULT 'IRT',
            customer_email VARCHAR(191) NULL,
            customer_mobile VARCHAR(32) NULL,
            booking_number VARCHAR(64) NULL,
            tracking_code VARCHAR(64) NULL,
            admin_note TEXT NULL,
            pinned_contexts VARCHAR(500) NOT NULL DEFAULT '',
            trashed_at DATETIME NULL,
            trashed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            first_reservation_date DATE NULL,
            remind_at DATETIME NULL,
            reminder_cycle BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
            reminder_sent TINYINT(1) NOT NULL DEFAULT 0,
            reminder_queued_at DATETIME NULL,
            reminder_completed_at DATETIME NULL,
            reminder_failed_at DATETIME NULL,
            reminder_claimed_at DATETIME NULL,
            reminder_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            reminder_last_error VARCHAR(255) NULL,
            is_starred TINYINT(1) NOT NULL DEFAULT 0,
            admin_viewed_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY calendar_status (calendar_id, status),
            KEY user_id (user_id),
            KEY status (status),
            KEY reminder_queue (reminder_sent, reminder_attempts, remind_at),
            KEY customer_email (customer_email),
            KEY booking_number (booking_number),
            KEY tracking_code (tracking_code),
            KEY created_at (created_at)
        ) {$charset};" );

        $txn = self::transactions_table();

        dbDelta( "CREATE TABLE {$txn} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            reservation_id BIGINT(20) UNSIGNED NOT NULL,
            gateway VARCHAR(40) NOT NULL DEFAULT 'zarinpal',
            authority VARCHAR(191) NULL,
            ref_id VARCHAR(191) NULL,
            card_pan VARCHAR(40) NULL,
            fee DECIMAL(15,2) NOT NULL DEFAULT 0,
            amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            currency VARCHAR(10) NOT NULL DEFAULT 'IRT',
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            gateway_status VARCHAR(20) NULL,
            error_code VARCHAR(40) NULL,
            error_message VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            verified_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY authority (authority),
            KEY reservation_id (reservation_id),
            KEY ref_id (ref_id),
            KEY status (status)
        ) {$charset};" );



        $notification_queue = self::notification_queue_table();

        dbDelta( "CREATE TABLE {$notification_queue} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            reservation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            event_type VARCHAR(64) NOT NULL,
            audience VARCHAR(32) NOT NULL,
            channel VARCHAR(20) NOT NULL,
            recipient VARCHAR(191) NOT NULL,
            subject TEXT NULL,
            message LONGTEXT NOT NULL,
            payload LONGTEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            reminder_sync_pending TINYINT(1) NOT NULL DEFAULT 0,
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 5,
            available_at DATETIME NOT NULL,
            claimed_at DATETIME NULL,
            sent_at DATETIME NULL,
            last_error TEXT NULL,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY queue_status (status, available_at),
            KEY queue_claim (status, claimed_at),
            KEY reminder_sync (event_type, reminder_sync_pending, id),
            KEY reservation_id (reservation_id),
            KEY reservation_event (reservation_id, event_type),
            KEY channel (channel),
            KEY created_at (created_at)
        ) {$charset};" );



        $reschedule_adjustments = self::reschedule_adjustments_table();

        dbDelta( "CREATE TABLE {$reschedule_adjustments} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            reservation_id BIGINT(20) UNSIGNED NOT NULL,
            old_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            new_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            difference_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            currency VARCHAR(10) NOT NULL DEFAULT 'IRT',
            adjustment_type VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            method VARCHAR(40) NULL,
            reference VARCHAR(191) NULL,
            note TEXT NULL,
            old_items LONGTEXT NULL,
            new_items LONGTEXT NULL,
            created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            settled_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            settled_at DATETIME NULL,
            cancelled_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            cancelled_at DATETIME NULL,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY reservation_id (reservation_id),
            KEY reservation_status (reservation_id, status),
            KEY adjustment_type (adjustment_type),
            KEY status (status),
            KEY settled_at (settled_at),
            KEY created_at (created_at)
        ) {$charset};" );

        $log = self::logs_table();

        dbDelta( "CREATE TABLE {$log} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            level VARCHAR(20) NOT NULL DEFAULT 'info',
            channel VARCHAR(40) NOT NULL DEFAULT 'general',
            message TEXT NULL,
            context LONGTEXT NULL,
            reservation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            ip VARCHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY level (level),
            KEY channel (channel),
            KEY reservation_id (reservation_id),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * نگاشت هویت‌های تأییدشده به کاربران استاندارد وردپرس.
         *
         * این جدول جایگزین wp_users یا wp_usermeta نیست. هدف آن ایجاد
         * محدودیت یکتای دیتابیسی برای هویت‌هایی مانند شماره همراه است
         * تا درخواست‌های هم‌زمان نتوانند یک شماره را به دو حساب متصل کنند.
         */
        $user_identities = self::user_identities_table();

        dbDelta( "CREATE TABLE {$user_identities} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            identity_type VARCHAR(20) NOT NULL,
            identity_value VARCHAR(191) NOT NULL,
            identity_hash CHAR(64) NOT NULL,
            is_primary TINYINT(1) NOT NULL DEFAULT 1,
            is_verified TINYINT(1) NOT NULL DEFAULT 0,
            verified_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY identity_unique (identity_type, identity_hash),
            UNIQUE KEY user_identity_type (user_id, identity_type),
            KEY user_id (user_id),
            KEY identity_type (identity_type),
            KEY verified_identity (identity_type, is_verified),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * Challengeهای امنیتی احراز هویت.
         *
         * کد خام، Token خام و IP خام در این جدول ذخیره نمی‌شوند.
         * کد OTP با سازوکار Hash رمز عبور وردپرس و Token و مشخصات
         * درخواست به‌صورت SHA-256 ذخیره خواهند شد.
         */
        $auth_challenges = self::auth_challenges_table();

        dbDelta( "CREATE TABLE {$auth_challenges} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            challenge_token_hash CHAR(64) NOT NULL,
            purpose VARCHAR(32) NOT NULL,
            destination_type VARCHAR(20) NOT NULL,
            destination_hash CHAR(64) NOT NULL,
            destination_masked VARCHAR(191) NOT NULL DEFAULT '',
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            code_hash VARCHAR(255) NOT NULL,
            operation_key_hash CHAR(64) NULL,
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 5,
            send_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            last_sent_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            resend_available_at DATETIME NOT NULL,
            verified_at DATETIME NULL,
            consumed_at DATETIME NULL,
            request_ip_hash CHAR(64) NULL,
            user_agent_hash CHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY challenge_token_hash (challenge_token_hash),
            KEY destination_lookup (purpose, destination_type, destination_hash),
            KEY user_purpose (user_id, purpose),
            KEY active_challenge (purpose, destination_hash, consumed_at, expires_at),
            KEY expires_at (expires_at),
            KEY verified_at (verified_at),
            KEY consumed_at (consumed_at),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * درخواست‌های مرتبط با سفارش مانند لغو و تغییر رزرو.
         */
        $order_requests = self::order_requests_table();

        dbDelta( "CREATE TABLE {$order_requests} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            request_number VARCHAR(64) NOT NULL,
            reservation_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            request_type VARCHAR(32) NOT NULL,
            subject VARCHAR(191) NOT NULL DEFAULT '',
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            priority VARCHAR(20) NOT NULL DEFAULT 'normal',
            last_message_at DATETIME NOT NULL,
            reviewed_at DATETIME NULL,
            reviewed_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            closed_at DATETIME NULL,
            row_version INT UNSIGNED NOT NULL DEFAULT 1,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY request_number (request_number),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY reservation_id (reservation_id),
            KEY user_id (user_id),
            KEY user_status (user_id, status),
            KEY reservation_status (reservation_id, status),
            KEY request_type (request_type),
            KEY last_message_at (last_message_at),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * پیام‌های هر درخواست سفارش.
         */
        $order_request_messages = self::order_request_messages_table();

        dbDelta( "CREATE TABLE {$order_request_messages} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT(20) UNSIGNED NOT NULL,
            author_type VARCHAR(20) NOT NULL,
            author_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            message LONGTEXT NOT NULL,
            is_internal TINYINT(1) NOT NULL DEFAULT 0,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY request_id (request_id),
            KEY request_created (request_id, created_at),
            KEY author (author_type, author_id),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * دسته‌بندی‌های سیستم تیکتینگ.
         */
        $ticket_categories = self::ticket_categories_table();

        dbDelta( "CREATE TABLE {$ticket_categories} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            slug VARCHAR(64) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY active_sort (is_active, sort_order)
        ) {$charset};" );

        /*
         * پرونده اصلی تیکت.
         */
        $tickets = self::tickets_table();

        dbDelta( "CREATE TABLE {$tickets} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_number VARCHAR(64) NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            reservation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            refund_quote LONGTEXT NULL,
            category_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            subject VARCHAR(191) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'open',
            priority VARCHAR(20) NOT NULL DEFAULT 'normal',
            assigned_to BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            last_message_at DATETIME NOT NULL,
            closed_at DATETIME NULL,
            row_version INT UNSIGNED NOT NULL DEFAULT 1,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY ticket_number (ticket_number),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY user_id (user_id),
            KEY reservation_id (reservation_id),
            KEY category_id (category_id),
            KEY status (status),
            KEY user_status (user_id, status),
            KEY assigned_status (assigned_to, status),
            KEY last_message_at (last_message_at),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * پیام‌های تیکت.
         */
        $ticket_messages = self::ticket_messages_table();

        dbDelta( "CREATE TABLE {$ticket_messages} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_id BIGINT(20) UNSIGNED NOT NULL,
            author_type VARCHAR(20) NOT NULL,
            author_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            message LONGTEXT NOT NULL,
            is_internal TINYINT(1) NOT NULL DEFAULT 0,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY ticket_id (ticket_id),
            KEY ticket_created (ticket_id, created_at),
            KEY author (author_type, author_id),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * Metadata پیوست‌های خصوصی تیکت.
         *
         * storage_key مسیر داخلی و غیرعمومی فایل است و نباید URL
         * مستقیم فایل باشد.
         */
        $ticket_attachments = self::ticket_attachments_table();

        dbDelta( "CREATE TABLE {$ticket_attachments} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_id BIGINT(20) UNSIGNED NOT NULL,
            message_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            storage_key VARCHAR(191) NOT NULL,
            original_name VARCHAR(191) NOT NULL,
            mime_type VARCHAR(100) NOT NULL,
            file_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY storage_key (storage_key),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY ticket_id (ticket_id),
            KEY message_id (message_id),
            KEY user_id (user_id),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * دسته‌بندی‌های پیش‌فرض فقط در نصب خالی ایجاد می‌شوند.
         */
        $ticket_category_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$ticket_categories}"
        );

        /*
         * حساب کیف پول کاربر.
         *
         * موجودی قابل برداشت و غیرقابل برداشت جدا نگهداری می‌شوند.
         * موجودی Hold برای پرداخت سفارش و برداشت وجه استفاده می‌شود.
         */
        $wallet_accounts = self::wallet_accounts_table();

        dbDelta( "CREATE TABLE {$wallet_accounts} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            currency VARCHAR(10) NOT NULL DEFAULT 'IRT',
            available_withdrawable DECIMAL(18,2) NOT NULL DEFAULT 0,
            available_nonwithdrawable DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_withdrawable DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_nonwithdrawable DECIMAL(18,2) NOT NULL DEFAULT 0,
            row_version INT UNSIGNED NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_currency (user_id, currency),
            KEY user_id (user_id),
            KEY updated_at (updated_at)
        ) {$charset};" );

        /*
         * دفتر تراکنش‌های کیف پول.
         *
         * هر تغییر موجودی باید یک رکورد متناظر در این جدول داشته باشد.
         */
        $wallet_transactions = self::wallet_transactions_table();

        dbDelta( "CREATE TABLE {$wallet_transactions} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            wallet_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            reservation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            refund_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            withdrawal_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            related_transaction_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            transaction_type VARCHAR(40) NOT NULL,
            direction VARCHAR(10) NOT NULL,
            fund_type VARCHAR(20) NOT NULL,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            withdrawable_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            nonwithdrawable_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'completed',
            available_withdrawable_before DECIMAL(18,2) NOT NULL DEFAULT 0,
            available_withdrawable_after DECIMAL(18,2) NOT NULL DEFAULT 0,
            available_nonwithdrawable_before DECIMAL(18,2) NOT NULL DEFAULT 0,
            available_nonwithdrawable_after DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_withdrawable_before DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_withdrawable_after DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_nonwithdrawable_before DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_nonwithdrawable_after DECIMAL(18,2) NOT NULL DEFAULT 0,
            reference VARCHAR(191) NULL,
            description TEXT NULL,
            idempotency_key VARCHAR(191) NOT NULL,
            created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY wallet_id (wallet_id),
            KEY user_id (user_id),
            KEY reservation_id (reservation_id),
            KEY refund_id (refund_id),
            KEY withdrawal_id (withdrawal_id),
            KEY related_transaction_id (related_transaction_id),
            KEY transaction_type (transaction_type),
            KEY status (status),
            KEY user_created (user_id, created_at),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * درخواست‌های برداشت کیف پول.
         */
        $wallet_withdrawals = self::wallet_withdrawals_table();

        dbDelta( "CREATE TABLE {$wallet_withdrawals} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            withdrawal_number VARCHAR(64) NOT NULL,
            wallet_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            fee_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            net_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            destination_data LONGTEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            user_note TEXT NULL,
            admin_note TEXT NULL,
            reference VARCHAR(191) NULL,
            row_version INT UNSIGNED NOT NULL DEFAULT 1,
            idempotency_key VARCHAR(191) NOT NULL,
            requested_at DATETIME NOT NULL,
            reviewed_at DATETIME NULL,
            reviewed_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            paid_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY withdrawal_number (withdrawal_number),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY wallet_id (wallet_id),
            KEY user_id (user_id),
            KEY status (status),
            KEY user_status (user_id, status),
            KEY requested_at (requested_at)
        ) {$charset};" );

        /*
         * Payment Intentهای شارژ کیف پول.
         */
        $wallet_topups = self::wallet_topups_table();

        dbDelta( "CREATE TABLE {$wallet_topups} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            topup_number VARCHAR(64) NOT NULL,
            wallet_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            gateway VARCHAR(40) NOT NULL DEFAULT '',
            authority VARCHAR(191) NULL,
            ref_id VARCHAR(191) NULL,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            currency VARCHAR(10) NOT NULL DEFAULT 'IRT',
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            gateway_status VARCHAR(100) NULL,
            source_url VARCHAR(500) NULL,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            verified_at DATETIME NULL,
            failed_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY topup_number (topup_number),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY wallet_id (wallet_id),
            KEY user_id (user_id),
            KEY gateway_authority (gateway, authority),
            KEY status (status),
            KEY user_created (user_id, created_at)
        ) {$charset};" );

        /*
         * Grantهای اعتبار اختصاصی کاربر.
         */
        $user_credits = self::user_credits_table();

        dbDelta( "CREATE TABLE {$user_credits} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            calendar_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(191) NOT NULL DEFAULT '',
            credit_type VARCHAR(32) NOT NULL,
            unit_type VARCHAR(20) NOT NULL,
            granted_quantity DECIMAL(18,2) NOT NULL DEFAULT 0,
            used_quantity DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_quantity DECIMAL(18,2) NOT NULL DEFAULT 0,
            granted_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            used_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            held_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            max_uses INT UNSIGNED NOT NULL DEFAULT 0,
            used_count INT UNSIGNED NOT NULL DEFAULT 0,
            held_count INT UNSIGNED NOT NULL DEFAULT 0,
            starts_at DATETIME NULL,
            expires_at DATETIME NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            restrictions LONGTEXT NULL,
            row_version INT UNSIGNED NOT NULL DEFAULT 1,
            created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY calendar_id (calendar_id),
            KEY user_status (user_id, status),
            KEY user_calendar (user_id, calendar_id),
            KEY credit_type (credit_type),
            KEY starts_at (starts_at),
            KEY expires_at (expires_at)
        ) {$charset};" );

        /*
         * دفتر تغییرات اعتبار.
         */
        $user_credit_ledger = self::user_credit_ledger_table();

        dbDelta( "CREATE TABLE {$user_credit_ledger} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            credit_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            reservation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            event_type VARCHAR(32) NOT NULL,
            quantity DECIMAL(18,2) NOT NULL DEFAULT 0,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'completed',
            idempotency_key VARCHAR(191) NOT NULL,
            metadata LONGTEXT NULL,
            created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY credit_id (credit_id),
            KEY user_id (user_id),
            KEY reservation_id (reservation_id),
            KEY event_type (event_type),
            KEY credit_created (credit_id, created_at),
            KEY created_at (created_at)
        ) {$charset};" );

        /*
         * اتصال اعتبار مصرف‌شده یا Hold‌شده به رزرو.
         */
        $reservation_credits = self::reservation_credits_table();

        dbDelta( "CREATE TABLE {$reservation_credits} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            reservation_id BIGINT(20) UNSIGNED NOT NULL,
            credit_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            hold_ledger_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            commit_ledger_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            release_ledger_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            refund_ledger_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            quantity DECIMAL(18,2) NOT NULL DEFAULT 0,
            discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            refunded_quantity DECIMAL(18,2) NOT NULL DEFAULT 0,
            refunded_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            refund_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'held',
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY reservation_id (reservation_id),
            KEY credit_id (credit_id),
            KEY user_id (user_id),
            KEY reservation_status (reservation_id, status),
            KEY credit_status (credit_id, status)
        ) {$charset};" );

        /*
         * اعلان‌های داخلی پنل کاربران.
         */
        $user_notifications = self::user_notifications_table();

        dbDelta( "CREATE TABLE {$user_notifications} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            notification_type VARCHAR(40) NOT NULL DEFAULT 'system',
            title VARCHAR(191) NOT NULL,
            message TEXT NOT NULL,
            action_url VARCHAR(500) NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            read_at DATETIME NULL,
            idempotency_key VARCHAR(191) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idempotency_key (idempotency_key),
            KEY user_id (user_id),
            KEY user_read (user_id, is_read),
            KEY notification_type (notification_type),
            KEY created_at (created_at)
        ) {$charset};" );

        // تضمین ستون‌های تکمیلی که در تعریف dbDelta بالا نیستند
        // (مثل is_pinned/is_starred/admin_note/…). باید قبل از ثبت نسخه اجرا شود.
        self::ensure_columns();

        // حذف یک‌باره‌ی ستون‌ها، جدول‌ها و تنظیمات مدل قدیمی سفارش.
        self::drop_legacy_schema();

        if ( ! self::coupon_first_order_schema_ready() ) {
            return;
        }
        update_option( 'gfcb_db_version', GFCB_VERSION );
    }
    
    
    /**
     * تضمین وجود ستون‌های حیاتی جدول تقویم‌ها (مستقل از dbDelta).
     * اگر ستونی نبود، مستقیماً با ALTER TABLE اضافه می‌شود.
     * این جلوی باگ «تقویم ذخیره نمی‌شود» را می‌گیرد وقتی dbDelta ستون‌ها را اضافه نکرده.
     */
    public static function ensure_columns(): void {
        global $wpdb;

        $table = self::calendars_table();

        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return;
        }

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
        if ( ! is_array( $cols ) ) { return; }

        $needed = [
            'enable_coupon'  => "ADD COLUMN enable_coupon TINYINT(1) NOT NULL DEFAULT 1",
            'form_fields'    => "ADD COLUMN form_fields LONGTEXT NULL",
            'form_position'  => "ADD COLUMN form_position VARCHAR(10) NOT NULL DEFAULT 'after'",
            'extra_settings' => "ADD COLUMN extra_settings LONGTEXT NULL",
            'is_active'      => "ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1",
        ];

        $add = [];
        foreach ( $needed as $col => $sql ) {
            if ( ! in_array( $col, $cols, true ) ) {
                $add[] = $sql;
            }
        }

        if ( ! empty( $add ) ) {
            $wpdb->query( "ALTER TABLE {$table} " . implode( ', ', $add ) );
            self::flush_calendars_cache();
        }

        /*
         * تضمین ستون‌های Coupon اختصاصی.
         */
        $coupons_table = self::coupons_table();

        if (
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $coupons_table
                )
            ) === $coupons_table
        ) {
            $coupon_columns = $wpdb->get_col(
                "SHOW COLUMNS FROM {$coupons_table}"
            );

            if ( is_array( $coupon_columns ) ) {
                $coupon_additions = [];

                if ( ! in_array( 'held_count', $coupon_columns, true ) ) {
                    $coupon_additions[] = "ADD COLUMN held_count INT(11) NOT NULL DEFAULT 0 AFTER used_count";
                }

                if ( ! in_array( 'per_user_limit', $coupon_columns, true ) ) {
                    $coupon_additions[] = "ADD COLUMN per_user_limit INT(11) NOT NULL DEFAULT 0 AFTER held_count";
                }

                if ( ! in_array( 'scope_type', $coupon_columns, true ) ) {
                    $coupon_additions[] = "ADD COLUMN scope_type VARCHAR(20) NOT NULL DEFAULT 'public' AFTER per_user_limit";
                }

                if ( ! in_array( 'allowed_user_ids', $coupon_columns, true ) ) {
                    $coupon_additions[] = "ADD COLUMN allowed_user_ids LONGTEXT NULL AFTER scope_type";
                }

                if ( ! in_array( 'first_order_scope', $coupon_columns, true ) ) {
                    $coupon_additions[] = "ADD COLUMN first_order_scope VARCHAR(20) NOT NULL DEFAULT 'none' AFTER calendar_id";
                }

                if ( ! empty( $coupon_additions ) ) {
                    $wpdb->query(
                        "ALTER TABLE {$coupons_table} "
                        . implode(
                            ', ',
                            $coupon_additions
                        )
                    );
                }
            }
        }

        $usages_table = self::coupon_usages_table();
        $usage_columns = $wpdb->get_col( "SHOW COLUMNS FROM {$usages_table}" );
        if ( is_array( $usage_columns ) && $wpdb->last_error === '' ) {
            $usage_additions = [];
            if ( ! in_array( 'first_order_scope', $usage_columns, true ) ) {
                $usage_additions[] = "ADD COLUMN first_order_scope VARCHAR(20) NOT NULL DEFAULT 'none'";
            }
            if ( ! in_array( 'first_order_calendar_id', $usage_columns, true ) ) {
                $usage_additions[] = "ADD COLUMN first_order_calendar_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0";
            }
            if ( $usage_additions !== [] ) {
                $wpdb->query( "ALTER TABLE {$usages_table} " . implode( ', ', $usage_additions ) );
            }
        }

        /*
         * تضمین شمارنده Hold اعتبارها.
         */
        $user_credits_table = self::user_credits_table();

        if (
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $user_credits_table
                )
            ) === $user_credits_table
        ) {
            $user_credit_columns = $wpdb->get_col(
                "SHOW COLUMNS FROM {$user_credits_table}"
            );

            if (
                is_array( $user_credit_columns )
                && ! in_array(
                    'held_count',
                    $user_credit_columns,
                    true
                )
            ) {
                $wpdb->query(
                    "ALTER TABLE {$user_credits_table}
                     ADD COLUMN held_count INT UNSIGNED NOT NULL DEFAULT 0
                     AFTER used_count"
                );
            }
        }

        /*
         * تضمین ستون‌های بازگشت اعتبار رزرو.
         */
        $reservation_credits_table = self::reservation_credits_table();

        if (
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $reservation_credits_table
                )
            ) === $reservation_credits_table
        ) {
            $reservation_credit_columns = $wpdb->get_col(
                "SHOW COLUMNS FROM {$reservation_credits_table}"
            );

            if ( is_array( $reservation_credit_columns ) ) {
                $reservation_credit_additions = [];

                if (
                    ! in_array(
                        'refund_ledger_id',
                        $reservation_credit_columns,
                        true
                    )
                ) {
                    $reservation_credit_additions[] = "ADD COLUMN refund_ledger_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER release_ledger_id";
                }

                if (
                    ! in_array(
                        'refunded_quantity',
                        $reservation_credit_columns,
                        true
                    )
                ) {
                    $reservation_credit_additions[] = "ADD COLUMN refunded_quantity DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER discount_amount";
                }

                if (
                    ! in_array(
                        'refunded_amount',
                        $reservation_credit_columns,
                        true
                    )
                ) {
                    $reservation_credit_additions[] = "ADD COLUMN refunded_amount DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER refunded_quantity";
                }

                if (
                    ! in_array(
                        'refund_percent',
                        $reservation_credit_columns,
                        true
                    )
                ) {
                    $reservation_credit_additions[] = "ADD COLUMN refund_percent DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER refunded_amount";
                }

                if ( ! empty( $reservation_credit_additions ) ) {
                    $wpdb->query(
                        "ALTER TABLE {$reservation_credits_table} "
                        . implode(
                            ', ',
                            $reservation_credit_additions
                        )
                    );
                }
            }
        }



        // فاز C: تضمین ستون‌های کد در جدول رزروها (مستقل از نسخه).
        $rtable = self::reservations_table();
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rtable ) ) === $rtable ) {
            $rcols = $wpdb->get_col( "SHOW COLUMNS FROM {$rtable}" );
            if ( is_array( $rcols ) ) {
                $radd = [];

                if ( ! in_array( 'approval_mode', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN approval_mode VARCHAR(20) NOT NULL DEFAULT 'auto'";
                }


                if ( ! in_array( 'credit_discount_total', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN credit_discount_total DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER discount_total";
                }

                if ( ! in_array( 'wallet_paid_total', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN wallet_paid_total DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER amount";
                }

                if ( ! in_array( 'gateway_payable_total', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN gateway_payable_total DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER wallet_paid_total";
                }

                if ( ! in_array( 'wallet_hold_transaction_id', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN wallet_hold_transaction_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER gateway_payable_total";
                }

                if ( ! in_array( 'booking_number', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN booking_number VARCHAR(64) NULL";
                }
                if ( ! in_array( 'tracking_code', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN tracking_code VARCHAR(64) NULL";
                }
                if ( ! in_array( 'admin_note', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN admin_note TEXT NULL";
                }
                if ( ! in_array( 'first_reservation_date', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN first_reservation_date DATE NULL";
                }
                if ( ! in_array( 'reminder_sent', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN reminder_sent TINYINT(1) NOT NULL DEFAULT 0";
                }

                if ( ! in_array( 'reminder_queued_at', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN reminder_queued_at DATETIME NULL";
                }

                if ( ! in_array( 'reminder_completed_at', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN reminder_completed_at DATETIME NULL";
                }

                if ( ! in_array( 'reminder_failed_at', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN reminder_failed_at DATETIME NULL";
                }

                if ( ! in_array( 'reminder_claimed_at', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN reminder_claimed_at DATETIME NULL";
                }

                if ( ! in_array( 'reminder_attempts', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN reminder_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0";
                }

                if ( ! in_array( 'reminder_last_error', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN reminder_last_error VARCHAR(255) NULL";
                }

                if ( ! in_array( 'pinned_contexts', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN pinned_contexts VARCHAR(500) NOT NULL DEFAULT ''";
                }

                if ( ! in_array( 'trashed_at', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN trashed_at DATETIME NULL";
                }

                if ( ! in_array( 'trashed_by', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN trashed_by BIGINT UNSIGNED NOT NULL DEFAULT 0";
                }

                if ( ! in_array( 'is_starred', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN is_starred TINYINT(1) NOT NULL DEFAULT 0";
                }
                if ( ! in_array( 'admin_viewed_at', $rcols, true ) ) {
                    $radd[] = "ADD COLUMN admin_viewed_at DATETIME NULL";
                }

                if ( ! empty( $radd ) ) {
                   $wpdb->query( "ALTER TABLE {$rtable} " . implode( ', ', $radd ) );
                }
            }
        }
    }

    

    /**
     * حذف یک‌باره‌ی بقایای مدل قدیمی سفارش (Workflow چندمحوری).
     *
     * - ستون‌های قدیمی جدول سفارش‌ها
     * - جدول‌های gfcb_refunds و gfcb_reservation_events
     * - تنظیم سراسری شیوه تأیید
     *
     * فقط پس از موفقیت کامل علامت اجرا ذخیره می‌شود تا در صورت خطا
     * در اجرای بعدی install دوباره تلاش شود.
     */
    private static function drop_legacy_schema(): void {
        global $wpdb;

        if ( get_option( 'gfcb_legacy_schema_dropped' ) ) {
            return;
        }

        $legacy_columns = [
            'workflow_version',
            'row_version',
            'order_status',
            'archived_at',
            'archived_by',
            'archive_reason',
            'archive_previous_order_status',
            'payment_status',
            'approval_status',
            'inventory_status',
            'refund_status',
            'refund_needed',
            'refund_flagged_at',
            'refund_resolved_at',
            'approval_deadline_minutes',
            'approval_due_at',
            'approval_overdue_queued_at',
            'approval_overdue_claimed_at',
            'approval_overdue_attempts',
            'approval_overdue_last_error',
            'approval_require_reason',
            'approval_notify_customer',
            'approval_reviewed_at',
            'approval_reviewed_by',
            'approval_note',
            'rejection_reason',
        ];

        $table = self::reservations_table();

        $columns = $wpdb->get_col(
            "SHOW COLUMNS FROM {$table}"
        );

        if ( ! is_array( $columns ) ) {
            return;
        }

        $drops = [];

        foreach ( $legacy_columns as $column ) {
            if ( in_array( $column, $columns, true ) ) {
                $drops[] = 'DROP COLUMN `' . $column . '`';
            }
        }

        if (
            ! empty( $drops )
            && false === $wpdb->query(
                "ALTER TABLE {$table} " . implode( ', ', $drops )
            )
        ) {
            return;
        }

        foreach ( [ 'gfcb_refunds', 'gfcb_reservation_events' ] as $legacy_table ) {
            if (
                false === $wpdb->query(
                    'DROP TABLE IF EXISTS `' . $wpdb->prefix . $legacy_table . '`'
                )
            ) {
                return;
            }
        }

        delete_option( 'gfcb_approval_settings' );

        update_option( 'gfcb_legacy_schema_dropped', 1, false );
    }

    public static function get_calendars() {
        if ( self::$calendars_cache !== null ) {
            return self::$calendars_cache;
        }

        global $wpdb;

        self::$calendars_cache = $wpdb->get_results( "SELECT * FROM " . self::calendars_table() . " ORDER BY id DESC" );

        return self::$calendars_cache;
    }

    /** باطل‌سازی کش لیست تقویم‌ها (پس از درج/ویرایش/حذف). */
    public static function flush_calendars_cache(): void {
        self::$calendars_cache = null;
    }

    public static function assert_innodb_tables( array $tables ): true|WP_Error {
        global $wpdb;
        $tables = array_values( array_unique( $tables ) );
        if ( $tables === [] ) {
            return new WP_Error( 'reschedule_tables_empty', 'فهرست جداول تراکنش معتبر نیست.' );
        }
        $placeholders = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SHOW TABLE STATUS WHERE Name IN ({$placeholders})", $tables )
        );
        if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
            return new WP_Error( 'reschedule_engine_read', 'بررسی موتور جداول ناموفق بود؛ تغییر زمان انجام نشد.' );
        }
        $engines = [];
        foreach ( $rows as $row ) {
            $engines[ (string) $row->Name ] = (string) $row->Engine;
        }
        foreach ( $tables as $table ) {
            if ( strcasecmp( $engines[ $table ] ?? '', 'InnoDB' ) !== 0 ) {
                return new WP_Error( 'reschedule_engine_required', 'تغییر زمان امن به جداول InnoDB نیاز دارد؛ هیچ تبدیلی خودکار انجام نشد.' );
            }
        }
        return true;
    }

    public static function flush_pricing_cache( int $calendar_id ): void {
        unset( self::$calendar_cache[ $calendar_id ] );
        self::flush_days_cache( $calendar_id );
        self::flush_calendars_cache();
    }

    /** فقط داخل تراکنش فعال، پس از قفل سفارش و پیش از خواندن معمولی قیمت. */
    public static function lock_reschedule_pricing( object $reservation ): array {
        global $wpdb;
        $reservation_id = (int) $reservation->id;
        $calendar_id = (int) $reservation->calendar_id;
        if ( $reservation_id <= 0 || $calendar_id <= 0 ) {
            throw new RuntimeException( 'زمینه قفل قیمت‌گذاری معتبر نیست.' );
        }
        $read = static function ( string $sql ) use ( $wpdb ): array {
            $rows = $wpdb->get_results( $sql );
            if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
                throw new RuntimeException( 'قفل منابع قیمت‌گذاری مقصد ناموفق بود.' );
            }
            return $rows;
        };
        $calendars = $read( $wpdb->prepare(
            'SELECT * FROM ' . self::calendars_table() . ' WHERE id = %d FOR UPDATE',
            $calendar_id
        ) );
        if ( count( $calendars ) !== 1 ) {
            throw new RuntimeException( 'تقویم هنگام قفل قیمت‌گذاری یافت نشد.' );
        }
        $read( $wpdb->prepare(
            'SELECT id FROM ' . self::days_table() . ' WHERE calendar_id = %d ORDER BY gdate, id FOR UPDATE',
            $calendar_id
        ) );
        $read( 'SELECT id FROM ' . self::addons_table() . ' ORDER BY id FOR UPDATE' );
        $coupon_id = (int) ( $reservation->coupon_id ?? 0 );
        if ( $coupon_id > 0 ) {
            $coupons = $read( $wpdb->prepare(
                'SELECT id FROM ' . self::coupons_table() . ' WHERE id = %d FOR UPDATE',
                $coupon_id
            ) );
            if ( count( $coupons ) !== 1 ) {
                throw new RuntimeException( 'کوپن سفارش هنگام قفل قیمت‌گذاری یافت نشد.' );
            }
        }
        $read( $wpdb->prepare(
            'SELECT id FROM ' . self::coupon_usages_table() . ' WHERE reservation_id = %d ORDER BY id FOR UPDATE',
            $reservation_id
        ) );
        $links = $read( $wpdb->prepare(
            'SELECT * FROM ' . self::reservation_credits_table() . ' WHERE reservation_id = %d ORDER BY id FOR UPDATE',
            $reservation_id
        ) );
        $credit_ids = [];
        foreach ( $links as $link ) {
            if ( in_array( (string) $link->status, [ 'committed', 'partial_refund' ], true ) ) {
                $id = (int) $link->credit_id;
                if ( $id <= 0 ) {
                    throw new RuntimeException( 'شناسه اعتبار متصل به سفارش معتبر نیست.' );
                }
                $credit_ids[] = $id;
            }
        }
        $credit_ids = array_values( array_unique( $credit_ids ) );
        sort( $credit_ids, SORT_NUMERIC );
        if ( $credit_ids !== [] ) {
            $placeholders = implode( ',', array_fill( 0, count( $credit_ids ), '%d' ) );
            $credits = $read( $wpdb->prepare(
                'SELECT id FROM ' . self::user_credits_table() . " WHERE id IN ({$placeholders}) ORDER BY id FOR UPDATE",
                $credit_ids
            ) );
            if ( count( $credits ) !== count( $credit_ids ) ) {
                throw new RuntimeException( 'یکی از منابع اعتبار سفارش یافت نشد.' );
            }
        }
        $options = $read( $wpdb->prepare(
            "SELECT option_name, option_value FROM {$wpdb->options}
             WHERE option_name IN (%s, %s) ORDER BY option_name FOR UPDATE",
            'gfcb_tax_enabled',
            'gfcb_tax_percent'
        ) );
        $tax = [ 'enabled' => false, 'percent' => 0.0 ];
        foreach ( $options as $option ) {
            $value = maybe_unserialize( $option->option_value );
            if ( $option->option_name === 'gfcb_tax_enabled' ) {
                if ( ! is_scalar( $value ) && $value !== null ) {
                    throw new RuntimeException( 'وضعیت مالیات معتبر نیست.' );
                }
                $tax['enabled'] = (bool) $value;
            } else {
                if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < 0 ) {
                    throw new RuntimeException( 'درصد مالیات معتبر نیست.' );
                }
                $tax['percent'] = (float) $value;
            }
        }
        self::flush_pricing_cache( $calendar_id );
        self::$calendar_cache[ $calendar_id ] = $calendars[0];
        return [ 'calendar' => $calendars[0], 'tax' => $tax ];
    }

    public static function get_calendar( $id ) {
        $id = (int) $id;

        if ( isset( self::$calendar_cache[ $id ] ) ) {
            return self::$calendar_cache[ $id ];
        }

        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::calendars_table() . " WHERE id = %d",
            $id
        ) );

        self::$calendar_cache[ $id ] = $row;

        return $row;
    }
    
    
    
    
    
    public static function has_active_bookings_or_holds( int $calendar_id ): bool {
        global $wpdb;

        $bookings = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM " . self::bookings_table() . " WHERE calendar_id = %d AND status = 'confirmed'",
            $calendar_id
        ) );

        return $bookings > 0;
    }

    public static function tiers_signature( $tiers ): string {
        $tiers = self::sanitize_user_tiers( $tiers );

        $normalized = [];

        foreach ( $tiers as $t ) {
            $normalized[] = [
                'min'       => (int) ( $t['min'] ?? 0 ),
                'max'       => (int) ( $t['max'] ?? 0 ),
                'price'     => (float) ( $t['price'] ?? 0 ),
                'inventory' => array_key_exists( 'inventory', $t ) ? (int) $t['inventory'] : null,
            ];
        }

        return md5( wp_json_encode( $normalized ) );
    }
    
    
    

    /**
     * خواندن تنظیمات اضافی یک تقویم (تأییدیه‌ها، اطلاع‌رسانی، زمان‌بندی).
     * خروجی همیشه آرایه است.
     */
    public static function get_extra_settings( int $calendar_id ): array {
        $cal = self::get_calendar( $calendar_id );
        if ( ! $cal || empty( $cal->extra_settings ) ) {
            return [];
        }
        $decoded = json_decode( (string) $cal->extra_settings, true );
        return is_array( $decoded ) ? $decoded : [];
    }

    /**
     * ذخیره‌ی تنظیمات اضافی یک تقویم (ادغام با مقادیر موجود).
     */
    public static function save_extra_settings(
        int $calendar_id,
        array $settings
    ): bool {
        if ( $calendar_id <= 0 ) {
            return false;
        }

        global $wpdb;

        $saved = false;

        for (
            $attempt = 0;
            $attempt < 3;
            $attempt++
        ) {
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT extra_settings
                     FROM '
                        . self::calendars_table()
                        . ' WHERE id = %d
                            LIMIT 1',
                    $calendar_id
                )
            );

            if ( ! is_object( $row ) ) {
                return false;
            }

            $raw = (string) (
                $row->extra_settings ?? ''
            );

            $current = $raw === ''
                ? []
                : json_decode(
                    $raw,
                    true
                );

            if ( ! is_array( $current ) ) {
                return false;
            }

            $encoded = wp_json_encode(
                array_merge(
                    $current,
                    $settings
                )
            );

            if ( ! is_string( $encoded ) ) {
                return false;
            }

            if ( $encoded === $raw ) {
                $saved = true;
                break;
            }

            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE "
                        . self::calendars_table()
                        . "
                     SET extra_settings = %s
                     WHERE id = %d
                       AND CAST(
                           COALESCE(extra_settings, '')
                           AS BINARY
                       ) = CAST(%s AS BINARY)",
                    $encoded,
                    $calendar_id,
                    $raw
                )
            );

            if ( false === $updated ) {
                return false;
            }

            if ( (int) $updated === 1 ) {
                $saved = true;
                break;
            }
        }

        if ( ! $saved ) {
            return false;
        }

        unset(
            self::$calendar_cache[ $calendar_id ]
        );

        self::flush_calendars_cache();

        return true;
    }

    public static function save_calendar( $data, $id = 0 ) {
        global $wpdb;

        $type = in_array( $data['type'] ?? 'daily', [ 'daily', 'hourly', 'weekly', 'monthly' ], true )
            ? $data['type']
            : 'daily';

        // قفل نوع رزرو پس از ساخت: در حالت ویرایش، نوع همیشه از دیتابیس خوانده می‌شود
        // و مقدار ارسالی از فرم نادیده گرفته می‌شود تا داده‌های رزرو قبلی سازگار بمانند.
        if ( $id ) {
            $existing = self::get_calendar( $id );
            if ( $existing && in_array( $existing->type, [ 'daily', 'hourly', 'weekly', 'monthly' ], true ) ) {
                $type = $existing->type;
            }
        }

        $mode = in_array( $data['selection_mode'] ?? 'scattered', [ 'scattered', 'contiguous' ], true )
            ? $data['selection_mode']
            : 'scattered';

        $slot = in_array( (int) ( $data['slot_minutes'] ?? 60 ), [ 30, 60 ], true )
            ? (int) $data['slot_minutes']
            : 60;

        $open  = max( 0, min( 23, (int) ( $data['open_hour'] ?? 8 ) ) );
        $close = max( 1, min( 24, (int) ( $data['close_hour'] ?? 18 ) ) );
        if ( $close <= $open ) {
            $close = min( 24, $open + 1 );
        }

        $tiers = self::sanitize_user_tiers( $data['user_tiers'] ?? [] );

        $row = [
            'name'                => sanitize_text_field( $data['name'] ?? '' ),
            'type'                => $type,
            'default_price'       => (float) ( $data['default_price'] ?? 0 ),
            'default_inventory'   => max( 1, (int) ( $data['default_inventory'] ?? 1 ) ),
            'open_hour'           => $open,
            'close_hour'          => $close,
            'slot_minutes'        => $slot,
            'selection_mode'      => $mode,
            'discount_rules'      => wp_json_encode( $data['discount_rules'] ?? [] ),
            'user_tiers'          => wp_json_encode( $tiers ),
            'price_mode'          => in_array( $data['price_mode'] ?? 'tiered', [ 'fixed', 'tiered' ], true )
                ? $data['price_mode']
                : 'tiered',
            'tier_inventory_mode' => in_array( $data['tier_inventory_mode'] ?? 'shared', [ 'shared', 'per_tier' ], true )
                ? $data['tier_inventory_mode']
                : 'shared',
            'booking_until'       => self::sanitize_booking_until( $data['booking_until'] ?? '' ),
            'booking_until_time'  => self::sanitize_booking_until_time( $data['booking_until_time'] ?? '' ),
            'weekly_offdays'      => self::sanitize_offdays( $data['weekly_offdays'] ?? '' ),
            'special_label'       => self::sanitize_special_label( $data['special_label'] ?? '' ),
            'special_color'       => self::sanitize_color( $data['special_color'] ?? '', '#f59e0b' ),
            'show_inventory'      => ! empty( $data['show_inventory'] ) ? 1 : 0,
            'enable_coupon'       => ! empty( $data['enable_coupon'] ) ? 1 : 0,
            'form_fields'         => wp_json_encode( self::sanitize_form_fields( $data['form_fields'] ?? [] ) ),
            'form_position'       => in_array( ( $data['form_position'] ?? 'after' ), [ 'before', 'after', 'both' ], true ) ? $data['form_position'] : 'after',
        ];

        // زیرفاز B3: قفل حالت قیمت‌گذاری و حالت موجودی پله پس از ساخت.
        // در حالت ویرایش، این دو از دیتابیس خوانده می‌شوند و مقدار فرم نادیده گرفته می‌شود
        // تا با tier_index رزروهای قبلی سازگار بمانند.
        if ( $id && isset( $existing ) && $existing ) {
            if ( in_array( $existing->price_mode ?? '', [ 'fixed', 'tiered' ], true ) ) {
                $row['price_mode'] = $existing->price_mode;
            }
            if ( in_array( $existing->tier_inventory_mode ?? '', [ 'shared', 'per_tier' ], true ) ) {
                $row['tier_inventory_mode'] = $existing->tier_inventory_mode;
            }
        }

        if ( $id ) {
            if ( $type === 'hourly' ) {
                $saved = GFCB_Hourly_Time::save_calendar_row(
                    (int) $id,
                    $row,
                    ! empty(
                        $data['legacy_slot_minutes_confirmed']
                    )
                );
            } else {
                $saved = false !== $wpdb->update(
                    self::calendars_table(),
                    $row,
                    [
                        'id' => $id,
                    ]
                );
            }

            if ( ! $saved ) {
                return 0;
            }

            unset( self::$calendar_cache[ (int) $id ] );
            self::flush_calendars_cache();

            return (int) $id;
        }

        $inserted = $wpdb->insert(
            self::calendars_table(),
            $row
        );

        if ( false === $inserted ) {
            return 0;
        }

        $new_id = (int) $wpdb->insert_id;

        if ( $new_id <= 0 ) {
            return 0;
        }

        self::flush_calendars_cache();

        return $new_id;
    }

    public static function sanitize_user_tiers( $raw ): array {
        if ( is_string( $raw ) ) {
            $raw = trim( $raw );
            if ( $raw === '' ) {
                return [];
            }

            $decoded = json_decode( $raw, true );
            $raw = is_array( $decoded ) ? $decoded : [];
        }

        if ( ! is_array( $raw ) ) {
            return [];
        }

        $clean = [];

        foreach ( $raw as $t ) {
            if ( ! is_array( $t ) ) {
                continue;
            }

            $min   = absint( $t['min'] ?? 0 );
            $max   = absint( $t['max'] ?? 0 );
            $price = (float) ( $t['price'] ?? 0 );

            // موجودی اختصاصی پله (زیرحالت per_tier). خالی یعنی استفاده از موجودی پیش‌فرض.
            $inv = ( isset( $t['inventory'] ) && $t['inventory'] !== '' && $t['inventory'] !== null )
                ? max( 0, (int) $t['inventory'] )
                : null;

            if ( $min >= 1 && $max >= $min && $price >= 0 ) {
                $row = [
                    'min'   => $min,
                    'max'   => $max,
                    'price' => $price,
                ];

                if ( $inv !== null ) {
                    $row['inventory'] = $inv;
                }

                $clean[] = $row;
            }
        }

        usort( $clean, fn( $a, $b ) => $a['min'] <=> $b['min'] );

        return $clean;
    }

    /**
     * نرمال‌سازی آرایه‌ی قیمت/موجودی پله‌ای اختصاصی یک واحد (price_json).
     * خروجی:
     * [
     *   [ 'min'=>int, 'max'=>int, 'price'=>float, 'inventory'=>int? ],
     *   ...
     * ]
     */
public static function sanitize_price_json( $raw ): array {
    if ( is_string( $raw ) ) {
        $decoded = json_decode( wp_unslash( $raw ), true );
        $raw = is_array( $decoded ) ? $decoded : [];
    }

    if ( ! is_array( $raw ) ) {
        return [];
    }

    $clean = [];

    foreach ( $raw as $t ) {
        if ( ! is_array( $t ) ) {
            continue;
        }

        $min = absint( $t['min'] ?? 0 );
        $max = absint( $t['max'] ?? 0 );

        $has_price = array_key_exists( 'price', $t ) && $t['price'] !== '' && $t['price'] !== null;
        $has_inv   = array_key_exists( 'inventory', $t ) && $t['inventory'] !== '' && $t['inventory'] !== null;

        if ( $min < 1 || $max < $min || ( ! $has_price && ! $has_inv ) ) {
            continue;
        }

        $row = [
            'min' => $min,
            'max' => $max,
        ];

        if ( array_key_exists( 'index', $t ) ) {
            $row['index'] = absint( $t['index'] );
        }

        if ( $has_price ) {
            $row['price'] = max( 0, (float) $t['price'] );
        }

        if ( $has_inv ) {
            $row['inventory'] = max( 0, absint( $t['inventory'] ) );
        }

        $clean[] = $row;
    }

    usort( $clean, fn( $a, $b ) => $a['min'] <=> $b['min'] );

    return $clean;
}

    /**
     * نرمال‌سازی نقشه‌ی قیمت اسلات‌های ساعتی.
     *
     * ساختار پشتیبانی‌شده:
     * [
     *   '08:00:00' => 50000,
     *   '09:00:00' => [
     *      [ 'min'=>1, 'max'=>2, 'price'=>100000, 'inventory'=>2 ],
     *   ],
     * ]
     */
    public static function sanitize_slot_prices( $raw ): array {
        if ( is_string( $raw ) ) {
            $raw = trim( $raw );
            if ( $raw === '' ) {
                return [];
            }

            $decoded = json_decode( wp_unslash( $raw ), true );
            $raw = is_array( $decoded ) ? $decoded : [];
        }

        if ( ! is_array( $raw ) ) {
            return [];
        }

        $clean = [];

        foreach ( $raw as $slot => $value ) {
            $slot = sanitize_text_field( (string) $slot );

            // کلید ویژه: لیست ساعت‌های غیرفعال‌شده‌ی این روز.
            if ( $slot === '_off' ) {
                $offs = is_array( $value ) ? $value : [];
                $valid_offs = [];
                foreach ( $offs as $ss ) {
                    $ss = sanitize_text_field( (string) $ss );
                    if ( preg_match( '/^\d{2}:\d{2}:\d{2}$/', $ss ) ) {
                        $valid_offs[] = $ss;
                    }
                }
                $valid_offs = array_values( array_unique( $valid_offs ) );
                if ( ! empty( $valid_offs ) ) {
                    $clean['_off'] = $valid_offs;
                }
                continue;
            }

            if ( ! preg_match( '/^\d{2}:\d{2}:\d{2}$/', $slot ) ) {
                continue;
            }

            if ( is_array( $value ) ) {
                // تشخیص: آبجکت fixed {price, inventory} یا لیست پله‌ای (tiered)
                $is_list = ( array_keys( $value ) === range( 0, count( $value ) - 1 ) );

                if ( ! $is_list && ( array_key_exists( 'price', $value ) || array_key_exists( 'inventory', $value ) ) ) {
                    $obj = [];
                    if ( array_key_exists( 'price', $value ) && $value['price'] !== '' && $value['price'] !== null ) {
                        $obj['price'] = max( 0, (float) $value['price'] );
                    }
                    if ( array_key_exists( 'inventory', $value ) && $value['inventory'] !== '' && $value['inventory'] !== null ) {
                        $obj['inventory'] = max( 0, (int) $value['inventory'] );
                    }
                    if ( ! empty( $obj ) ) {
                        $clean[ $slot ] = $obj;
                    }
                    continue;
                }

                $tiers = self::sanitize_price_json( $value );
                if ( ! empty( $tiers ) ) {
                    $clean[ $slot ] = $tiers;
                }
                continue;
            }

            if ( $value === '' || $value === null ) {
                continue;
            }

            // سازگاری قدیمی: عدد ساده = فقط قیمت
            $clean[ $slot ] = max( 0, (float) $value );
        }

        return $clean;
    }

    /**
     * آیا این ساعت خاص در slot_prices._off غیرفعال شده است؟
     */
    public static function slot_is_disabled( ?object $row, string $slot ): bool {
        if ( ! $row || ! isset( $row->slot_prices ) || $row->slot_prices === null ) {
            return false;
        }
        $map = json_decode( (string) $row->slot_prices, true );
        if ( ! is_array( $map ) || empty( $map['_off'] ) || ! is_array( $map['_off'] ) ) {
            return false;
        }
        return in_array( $slot, $map['_off'], true );
    }

    /**
     * اعتبارسنجی تاریخ پایان بازه‌ی رزرو (میلادی YYYY-MM-DD).
     * خالی یا نامعتبر → null (یعنی بدون محدودیت).
     */
    public static function sanitize_booking_until( $raw ): ?string {
        $raw = trim( (string) $raw );

        if ( $raw === '' ) {
            return null;
        }

        return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : null;
    }
    
    /**
     * اعتبارسنجی ساعت پایان رزرو برای تقویم ساعتی.
     * ورودی/خروجی: HH:MM:SS یا HH:MM
     */
    public static function sanitize_booking_until_time( $raw ): ?string {
        $raw = trim( (string) $raw );

        if ( $raw === '' ) {
            return null;
        }

        if ( preg_match( '/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $raw, $m ) ) {
            $h = max( 0, min( 23, (int) $m[1] ) );
            $i = max( 0, min( 59, (int) $m[2] ) );
            $s = isset( $m[3] ) ? max( 0, min( 59, (int) $m[3] ) ) : 0;
            return sprintf( '%02d:%02d:%02d', $h, $i, $s );
        }

        return null;
    }

    /**
     * نرمال‌سازی روزهای تعطیل هفته.
     * ورودی: آرایه یا رشته‌ی CSV از اندیس ستون‌ها (۰=شنبه ... ۶=جمعه).
     * خروجی: رشته‌ی CSV یکتا و مرتب مثل '5,6'.
     */
    public static function sanitize_offdays( $raw ): string {
        if ( is_string( $raw ) ) {
            $raw = $raw === '' ? [] : explode( ',', $raw );
        }

        if ( ! is_array( $raw ) ) {
            return '';
        }

        $out = [];

        foreach ( $raw as $d ) {
            $d = (int) $d;
            if ( $d >= 0 && $d <= 6 ) {
                $out[ $d ] = $d;
            }
        }

        ksort( $out );

        return implode( ',', $out );
    }

    /**
     * نرمال‌سازی متن برچسب روز ویژه (حداکثر ۵۰ کاراکتر).
     * خالی → مقدار پیش‌فرض «ویژه».
     */
    public static function sanitize_special_label( $raw ): string {
        $label = sanitize_text_field( (string) $raw );
        $label = trim( mb_substr( $label, 0, 50 ) );

        return $label === '' ? 'ویژه' : $label;
    }

    /**
     * نرمال‌سازی رنگ HEX (مثل #f59e0b یا #fff).
     * نامعتبر/خالی → مقدار پیش‌فرض داده‌شده (یا '' اگر پیش‌فرض خالی باشد).
     */
    public static function sanitize_color( $raw, string $fallback = '' ): string {
        $c = trim( (string) $raw );

        if ( $c === '' ) {
            return $fallback;
        }

        return preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $c ) ? $c : $fallback;
    }
    
    public static function sanitize_form_fields( $raw ): array {
        if ( is_string( $raw ) ) {
            $decoded = json_decode( $raw, true );
            $raw = is_array( $decoded ) ? $decoded : [];
        }
        if ( ! is_array( $raw ) ) { return []; }

        $allowed_types = [
            'text', 'textarea', 'email', 'tel', 'phone_verified', 'national', 'birthdate',
            'number', 'select', 'radio', 'checkbox', 'gender', 'paragraph', 'consent', 'file', 'address',
            'calendar', 'page_break',
        ];
        $option_types = [ 'select', 'radio', 'checkbox' ];
        $out = [];
        $calendar_used = false;
        $used_keys = [];
        $reserved_keys = [];

        // شناسه‌ی یکتای فیلد (مثل Gravity): بزرگ‌ترین شناسه‌ی موجود را پیدا می‌کنیم
        // و به فیلدهای بدون شناسه، شناسه‌ی جدید (max+1) می‌دهیم. شناسه‌ها هرگز
        // بازاستفاده نمی‌شوند تا placeholderهای پیام‌ها معتبر بمانند.
        $max_id = 0;

        foreach ( $raw as $f ) {
            if ( ! is_array( $f ) ) {
                continue;
            }

            if ( ! empty( $f['field_id'] ) ) {
                $max_id = max(
                    $max_id,
                    (int) $f['field_id']
                );
            }

            $existing_key = sanitize_key(
                is_string( $f['key'] ?? null )
                    ? $f['key']
                    : ''
            );

            if (
                preg_match(
                    '/[a-z0-9]/',
                    $existing_key
                ) === 1
            ) {
                $reserved_keys[ $existing_key ] = true;
            }
        }
        $next_id = function () use ( &$max_id ) {
            return ++$max_id;
        };

        foreach ( $raw as $f ) {
            if ( ! is_array( $f ) ) { continue; }
            $type = in_array( $f['type'] ?? 'text', $allowed_types, true ) ? $f['type'] : 'text';

            $fid = ! empty( $f['field_id'] ) ? (int) $f['field_id'] : $next_id();

            // فیلد تقویم فقط یک‌بار مجاز است.
            if ( $type === 'calendar' ) {
                if ( $calendar_used ) { continue; }
                $calendar_used = true;
                $out[] = [ 'type' => 'calendar', 'key' => 'calendar', 'field_id' => $fid ];
                continue;
            }

            // فیلد شکستن صفحه: فقط نشانگر است.
            if ( $type === 'page_break' ) {
                $out[] = [ 'type' => 'page_break', 'key' => 'page_break_' . substr( md5( uniqid( '', true ) ), 0, 6 ), 'field_id' => $fid ];
                continue;
            }

            $key = sanitize_key( $f['key'] ?? '' );

            if (
                $key === ''
                && $type === 'paragraph'
            ) {
                $key = 'para_' . $fid;
            }

            if (
                preg_match( '/[a-z0-9]/', $key ) !== 1
                || isset( $used_keys[ $key ] )
            ) {
                $base_key = 'field_' . $fid;
                $key = $base_key;
                $suffix = 2;

                while (
                    isset( $used_keys[ $key ] )
                    || isset( $reserved_keys[ $key ] )
                ) {
                    $key = $base_key . '_' . $suffix;
                    $suffix++;
                }
            }

            $used_keys[ $key ] = true;

            $item = [
                'field_id' => $fid,
                'key'      => $key,
                'type'     => $type,
                'label'    => sanitize_text_field( $f['label'] ?? '' ),
                'required' => ! empty( $f['required'] ) ? 1 : 0,
                'width'    => in_array( ( $f['width'] ?? 'full' ), [ 'full', 'half', 'third', 'two_thirds' ], true ) ? $f['width'] : 'full',
                'width_mobile' => in_array( ( $f['width_mobile'] ?? 'full' ), [ 'full', 'half', 'third', 'two_thirds' ], true ) ? $f['width_mobile'] : 'full',
                'input_size' => in_array( ( $f['input_size'] ?? 'large' ), [ 'small', 'medium', 'large' ], true ) ? $f['input_size'] : 'large',
            ];

            if ( ! empty( $f['placeholder'] ) ) {
                $item['placeholder'] = sanitize_text_field( $f['placeholder'] );
            }
            if ( ! empty( $f['desc'] ) ) {
                $item['desc'] = sanitize_textarea_field( $f['desc'] );
            }
            if ( ! empty( $f['system'] ) && in_array( $f['system'], [ 'email', 'mobile' ], true ) ) {
                $item['system'] = $f['system'];
            }

            // فیلد تأیید تلفن: همیشه اجباری و نگاشت موبایل سیستمی.
            if ( $type === 'phone_verified' ) {
                $item['required'] = 1;
                $item['system']   = 'mobile';
            }

            // فیلد پذیرش قوانین: همیشه اجباری.
            if ( $type === 'consent' ) {
                $item['required'] = 1;
            }

            // فیلد آدرس: تنظیم نمایش کد پستی (پیش‌فرض: نمایش).
            if ( $type === 'address' ) {
                $item['show_postcode'] = isset( $f['show_postcode'] ) ? ( ! empty( $f['show_postcode'] ) ? 1 : 0 ) : 1;
            }

            if ( isset( $f['default_value'] ) && $f['default_value'] !== '' ) {
                $item['default_value'] = sanitize_text_field( $f['default_value'] );
            }
            if ( ! empty( $f['css_class'] ) ) {
                $item['css_class'] = sanitize_html_class( $f['css_class'] );
            }
            if ( ! empty( $f['maxlength'] ) ) {
                $item['maxlength'] = max( 0, (int) $f['maxlength'] );
            }
            if ( ! empty( $f['readonly'] ) ) {
                $item['readonly'] = 1;
            }
            if ( ! empty( $f['hide_label'] ) ) {
                $item['hide_label'] = 1;
            }
            if ( ! empty( $f['remember'] ) ) {
                $item['remember'] = 1;
            }

            // منطق شرطی: نمایش/مخفی این فیلد بر اساس مقدار یک فیلد دیگر.
            if ( ! empty( $f['conditional_logic'] ) && is_array( $f['conditional_logic'] ) ) {
                $cl = $f['conditional_logic'];
                $ctrl_field = (int) ( $cl['field'] ?? 0 );
                if ( ! empty( $cl['enabled'] ) && $ctrl_field > 0 ) {
                    $item['conditional_logic'] = [
                        'enabled'  => 1,
                        'action'   => in_array( ( $cl['action'] ?? 'show' ), [ 'show', 'hide' ], true ) ? $cl['action'] : 'show',
                        'field'    => $ctrl_field,
                        'operator' => in_array( ( $cl['operator'] ?? 'is' ), [ 'is', 'isnot' ], true ) ? $cl['operator'] : 'is',
                        'value'    => sanitize_text_field( (string) ( $cl['value'] ?? '' ) ),
                    ];
                }
            }

            if ( in_array( $type, $option_types, true ) ) {
                $item['options'] = self::sanitize_field_options( $f['options'] ?? [] );
            }

            if ( $type === 'number' && isset( $f['price'] ) ) {
                $item['price'] = max( 0, (float) $f['price'] );
            }

            $out[] = $item;
        }

        return $out;
    }

    /** نرمال‌سازی گزینه‌های یک فیلد به [ ['label'=>..,'price'=>..], ... ]. */
    public static function sanitize_field_options( $raw ): array {
        if ( is_string( $raw ) ) {
            $raw = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
        }
        if ( ! is_array( $raw ) ) { return []; }

        $out = [];
        foreach ( $raw as $opt ) {
            if ( is_array( $opt ) ) {
                $label = sanitize_text_field( $opt['label'] ?? '' );
                $price = max( 0, (float) ( $opt['price'] ?? 0 ) );
            } else {
                $parts = explode( '|', (string) $opt );
                $label = sanitize_text_field( trim( $parts[0] ?? '' ) );
                $price = isset( $parts[1] ) ? max( 0, (float) preg_replace( '/[^0-9.]/', '', $parts[1] ) ) : 0;
            }
            if ( $label !== '' ) { $out[] = [ 'label' => $label, 'price' => $price ]; }
        }
        return $out;
    }

    /**
     * حذف تقویم و داده‌های روزهای آن در یک transaction.
     *
     * @return true|WP_Error
     */
    public static function delete_calendar( int $id ) {
        if ( $id <= 0 ) {
            return new WP_Error(
                'invalid_calendar_id',
                'شناسه تقویم نامعتبر است.'
            );
        }

        global $wpdb;

        $calendar = self::get_calendar( $id );

        if ( ! $calendar ) {
            return new WP_Error(
                'calendar_not_found',
                'تقویم موردنظر یافت نشد یا قبلاً حذف شده است.'
            );
        }

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return new WP_Error(
                'calendar_delete_transaction_failed',
                'شروع عملیات حذف تقویم ناموفق بود.'
            );
        }

        $days_deleted = $wpdb->delete(
            self::days_table(),
            [
                'calendar_id' => $id,
            ],
            [
                '%d',
            ]
        );

        if ( false === $days_deleted ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'calendar_days_delete_failed',
                'حذف اطلاعات روزهای تقویم ناموفق بود.'
            );
        }

        $calendar_deleted = $wpdb->delete(
            self::calendars_table(),
            [
                'id' => $id,
            ],
            [
                '%d',
            ]
        );

        if ( false === $calendar_deleted ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'calendar_delete_failed',
                'حذف تقویم ناموفق بود.'
            );
        }

        if ( 0 === $calendar_deleted ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'calendar_not_deleted',
                'تقویم موردنظر حذف نشد.'
            );
        }

        $committed = $wpdb->query( 'COMMIT' );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );

            return new WP_Error(
                'calendar_delete_commit_failed',
                'نهایی‌کردن حذف تقویم ناموفق بود.'
            );
        }

        unset( self::$calendar_cache[ $id ] );

        self::flush_days_cache( $id );
        self::flush_calendars_cache();

        return true;
    }

    /**
     * فعال/غیرفعال کردن یک تقویم (زیرفاز B1).
     * غیرفعال یعنی شورت‌کد فرانت آن را نمایش نمی‌دهد؛ داده‌ها حفظ می‌شوند.
     */
    public static function set_calendar_active(
        int $id,
        bool $active
    ): bool {
        if ( $id <= 0 ) {
            return false;
        }

        global $wpdb;

        $updated = $wpdb->update(
            self::calendars_table(),
            [
                'is_active' => $active ? 1 : 0,
            ],
            [
                'id' => $id,
            ],
            [
                '%d',
            ],
            [
                '%d',
            ]
        );

        if ( false === $updated ) {
            return false;
        }

        unset( self::$calendar_cache[ $id ] );
        self::flush_calendars_cache();

        return true;
    }

     /**
     * ساخت رونوشت کامل از یک تقویم.
     *
     * تنظیمات تقویم و تمام ردیف‌های روز یا دوره در یک transaction
     * کپی می‌شوند. رزروها و تراکنش‌های مالی کپی نمی‌شوند.
     *
     * @return int شناسه تقویم جدید یا صفر در صورت خطا
     */
    public static function duplicate_calendar( int $id ): int {
        if ( $id <= 0 ) {
            return 0;
        }

        global $wpdb;

        $source_calendar = self::get_calendar( $id );

        if ( ! $source_calendar ) {
            return 0;
        }

        $transaction_started = $wpdb->query(
            'START TRANSACTION'
        );

        if ( false === $transaction_started ) {
            return 0;
        }

        /*
         * ستون‌هایی که نباید به تقویم جدید منتقل شوند.
         * created_at توسط مقدار پیش‌فرض دیتابیس ساخته می‌شود.
         */
        $skipped_columns = [
            'id',
            'created_at',
        ];

        $calendar_row = [];

        foreach ( get_object_vars( $source_calendar ) as $column => $value ) {
            if ( in_array( $column, $skipped_columns, true ) ) {
                continue;
            }

            $calendar_row[ $column ] = $value;
        }

        $source_name = trim(
            (string) ( $source_calendar->name ?? '' )
        );

        if ( $source_name === '' ) {
            $source_name = 'تقویم #' . $id;
        }

        $calendar_row['name']      = $source_name . ' (رونوشت)';
        $calendar_row['is_active'] = 0;

        $calendar_inserted = $wpdb->insert(
            self::calendars_table(),
            $calendar_row
        );

        if ( false === $calendar_inserted ) {
            $wpdb->query( 'ROLLBACK' );
            return 0;
        }

        $new_calendar_id = (int) $wpdb->insert_id;

        if ( $new_calendar_id <= 0 ) {
            $wpdb->query( 'ROLLBACK' );
            return 0;
        }

        $source_days = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . self::days_table() . '
                 WHERE calendar_id = %d
                 ORDER BY id ASC',
                $id
            )
        );

        if (
            null === $source_days
            && $wpdb->last_error !== ''
        ) {
            $wpdb->query( 'ROLLBACK' );
            return 0;
        }

        foreach ( (array) $source_days as $source_day ) {
            $day_row = [];

            foreach ( get_object_vars( $source_day ) as $column => $value ) {
                if ( $column === 'id' ) {
                    continue;
                }

                $day_row[ $column ] = $value;
            }

            $day_row['calendar_id'] = $new_calendar_id;

            $day_inserted = $wpdb->insert(
                self::days_table(),
                $day_row
            );

            if ( false === $day_inserted ) {
                $wpdb->query( 'ROLLBACK' );
                return 0;
            }
        }

        $committed = $wpdb->query( 'COMMIT' );

        if ( false === $committed ) {
            $wpdb->query( 'ROLLBACK' );
            return 0;
        }

        self::flush_calendars_cache();
        self::flush_days_cache( $new_calendar_id );

        return $new_calendar_id;
    }

    public static function get_days( $calendar_id, $from = null, $to = null ) {
        global $wpdb;

        $t = self::days_table();

        $ck = (int) $calendar_id . ':' . (string) $from . ':' . (string) $to;
        if ( isset( self::$days_cache[ $ck ] ) ) {
            return self::$days_cache[ $ck ];
        }

        if ( $from && $to ) {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM {$t} WHERE calendar_id = %d AND gdate BETWEEN %s AND %s",
                $calendar_id,
                $from,
                $to
            ) );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM {$t} WHERE calendar_id = %d",
                $calendar_id
            ) );
        }

        $map = [];

        foreach ( $rows as $r ) {
            $map[ $r->gdate ] = $r;
        }

        self::$days_cache[ $ck ] = $map;

        return $map;
    }

    /**
     * باطل‌سازی کش per-request روزها برای یک تقویم (پس از هر نوشتن).
     */
    public static function flush_days_cache( int $calendar_id = 0 ): void {
        if ( $calendar_id === 0 ) {
            self::$days_cache = [];
        } else {
            foreach ( array_keys( self::$days_cache ) as $k ) {
                if ( strpos( $k, $calendar_id . ':' ) === 0 ) {
                    unset( self::$days_cache[ $k ] );
                }
            }
        }
        self::$usage_tier_cache = [];
        self::$slot_usage_tier_cache = [];
    }

    /**
     * map مصرفِ confirmed روزانه/دوره‌ای بر اساس (gdate, tier_index) در یک بازه، با یک کوئری.
     * ساختار خروجی: [ gdate ][ tier_key ] = sum(qty)  که tier_key یا int اندیس پله است یا 'null'.
     * per-request کش می‌شود.
     */
    public static function usage_tier_map( int $cal, string $from, string $to ): array {
        global $wpdb;

        $ck = $cal . ':' . $from . ':' . $to;
        if ( isset( self::$usage_tier_cache[ $ck ] ) ) {
            return self::$usage_tier_cache[ $ck ];
        }

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT gdate, tier_index, COALESCE(SUM(qty),0) AS s FROM " . self::bookings_table() .
            " WHERE calendar_id=%d AND status='confirmed' AND slot_start IS NULL AND gdate BETWEEN %s AND %s" .
            " GROUP BY gdate, tier_index",
            $cal,
            $from,
            $to
        ) );

        $map = [];
        foreach ( $rows as $r ) {
            $tk = ( $r->tier_index === null ) ? 'null' : (int) $r->tier_index;
            $map[ $r->gdate ][ $tk ] = (int) $r->s;
        }

        self::$usage_tier_cache[ $ck ] = $map;

        return $map;
    }

    /**
     * map مصرفِ confirmed دوره‌ای برای مجموعه‌ای از anchorها (هفتگی/ماهانه)، با یک کوئری.
     * از همان usage_tier_map با محاسبه‌ی بازه‌ی min/max استفاده می‌کند.
     */
    public static function usage_tier_map_for_anchors( int $cal, array $anchors ): array {
        $anchors = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $anchors ) ) ) );
        if ( empty( $anchors ) ) {
            return [];
        }
        return self::usage_tier_map( $cal, min( $anchors ), max( $anchors ) );
    }

    /**
     * map مصرفِ confirmed ساعتی بر اساس (gdate, slot_start, tier_index) در یک بازه، با یک کوئری.
     * ساختار: [ "gdate slot_start" ][ tier_key ] = sum(qty)
     */
    public static function slot_usage_tier_map(
        int $cal,
        string $from,
        string $to
    ): array {
        $ck = $cal . ':' . $from . ':' . $to;

        if (
            isset(
                self::$slot_usage_tier_cache[ $ck ]
            )
        ) {
            return self::$slot_usage_tier_cache[ $ck ];
        }

        $map = GFCB_Hourly_Time::usage_map(
            $cal,
            $from,
            $to
        );

        self::$slot_usage_tier_cache[ $ck ] = $map;

        return $map;
    }

    /**
     * درج/به‌روزرسانی یک ردیف روز/دوره.
     *
     * $fields می‌تواند شامل:
     * price, price_json, slot_prices, inventory, is_active, note, label_color
     *
     * price_json و slot_prices فقط وقتی کلیدشان صریحاً پاس داده شود لمس می‌شوند.
     */
    public static function upsert_day( $calendar_id, $gdate, $fields ) {
        global $wpdb;

        $t = self::days_table();

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT id FROM {$t} WHERE calendar_id = %d AND gdate = %s",
            $calendar_id,
            $gdate
        ) );

        $row = [
            'calendar_id' => $calendar_id,
            'gdate'       => $gdate,
            'price'       => array_key_exists( 'price', $fields ) && $fields['price'] !== ''
                ? (float) $fields['price']
                : null,
            'inventory'   => array_key_exists( 'inventory', $fields ) && $fields['inventory'] !== ''
                ? (int) $fields['inventory']
                : null,
            'is_active'   => isset( $fields['is_active'] ) ? (int) (bool) $fields['is_active'] : 1,
            'note'        => isset( $fields['note'] ) ? sanitize_text_field( $fields['note'] ) : null,
        ];

        if ( array_key_exists( 'price_json', $fields ) ) {
            $clean_pj = self::sanitize_price_json( $fields['price_json'] );
            $row['price_json'] = empty( $clean_pj ) ? null : wp_json_encode( $clean_pj );
        }

        if ( array_key_exists( 'slot_prices', $fields ) ) {
            $clean_sp = self::sanitize_slot_prices( $fields['slot_prices'] );
            $row['slot_prices'] = empty( $clean_sp ) ? null : wp_json_encode( $clean_sp );
        }

        if ( array_key_exists( 'label_color', $fields ) ) {
            $lc = self::sanitize_color( $fields['label_color'], '' );
            $row['label_color'] = $lc === '' ? null : $lc;
        }

        if ( $existing ) {
            $updated = $wpdb->update(
                $t,
                $row,
                [
                    'id' => (int) $existing->id,
                ]
            );

            if ( false === $updated ) {
                return 0;
            }

            self::flush_days_cache(
                (int) $calendar_id
            );

            return (int) $existing->id;
        }

        $inserted = $wpdb->insert(
            $t,
            $row
        );

        if ( false === $inserted ) {
            return 0;
        }

        $new_id = (int) $wpdb->insert_id;

        if ( $new_id <= 0 ) {
            return 0;
        }

        self::flush_days_cache(
            (int) $calendar_id
        );

        return $new_id;
    }

    /**
     * override دوره‌ها از جدول days.
     */
    public static function get_period_overrides( int $cal, array $anchors ): array {
        global $wpdb;

        $out = [];

        $anchors = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $anchors ) ) ) );

        if ( empty( $anchors ) ) {
            return $out;
        }

        $ph = implode( ',', array_fill( 0, count( $anchors ), '%s' ) );

        $sql = "SELECT gdate, price, price_json, slot_prices, inventory, is_active, note, label_color FROM " . self::days_table() .
            " WHERE calendar_id=%d AND gdate IN ($ph)";

        $rows = $wpdb->get_results( $wpdb->prepare(
            $sql,
            array_merge( [ $cal ], $anchors )
        ) );

        foreach ( $rows as $r ) {
            $out[ $r->gdate ] = $r;
        }

        return $out;
    }
}