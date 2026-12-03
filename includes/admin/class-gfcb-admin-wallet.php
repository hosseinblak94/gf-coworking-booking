<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * مدیریت کیف پول‌ها و درخواست‌های برداشت.
 */
class GFCB_Admin_Wallet {

    private const PAGE_SLUG = 'gfcb-wallet';
    private const PAGE_SIZE = 20;

    public static function init(): void {
        add_action(
            'admin_post_gfcb_wallet_adjust',
            [ __CLASS__, 'handle_adjust' ]
        );

        add_action(
            'admin_post_gfcb_wallet_withdrawal_manage',
            [ __CLASS__, 'handle_withdrawal' ]
        );
    }

    public static function pending_withdrawals(): int {
        return class_exists( 'GFCB_Wallet' )
            ? GFCB_Wallet::withdrawal_count(
                [
                    'status' => GFCB_Wallet::WITHDRAWAL_PENDING,
                ]
            )
            : 0;
    }

    public static function render(): void {
        self::require_access();

        $raw = $_GET['tab'] ?? '';
        $tab = is_string( $raw )
            ? sanitize_key( wp_unslash( $raw ) )
            : '';

        $raw_user = $_GET['user_id'] ?? 0;
        $user_id = is_scalar( $raw_user )
            ? absint( $raw_user ) : 0;

        $raw_calendar = $_GET['refund_calendar_id'] ?? 0;
        $calendar_id = is_scalar( $raw_calendar )
            ? absint( $raw_calendar ) : 0;

        if ( $tab === '' ) {
            $tab = $user_id > 0
                ? 'accounts'
                : 'withdrawals';
        }

        if (
            $tab === 'finance-settings'
            && $calendar_id > 0
        ) {
            $tab = 'refund-policy';
        }

        $titles = [
            'withdrawals' => 'درخواست‌های برداشت کاربران',
            'accounts' => 'کیف پول کاربران',
            'refund-policy' => 'سیاست لغو و بازپرداخت تقویم‌ها',
            'finance-settings' => 'تنظیمات مالی',
        ];

        if ( ! isset( $titles[ $tab ] ) ) {
            $tab = 'withdrawals';
        }

        echo '<div class="wrap gfcb-admin-wrap" dir="rtl">';

        self::render_notice();

        echo '<div class="gfcb-panel-page-head"><div><h1>'
            . esc_html( $titles[ $tab ] )
            . '</h1>';

        echo '<p>بخش موردنظر را از تب‌های امور مالی انتخاب کنید.</p>';
        echo '</div></div>';

        if ( ! class_exists( 'GFCB_Admin_Finance_Nav' ) ) {
            echo '<div class="nav-tab-wrapper">';

            self::render_tab(
                'withdrawals',
                'درخواست‌های برداشت',
                $tab,
                self::pending_withdrawals()
            );

            self::render_tab(
                'accounts',
                'کیف پول کاربران',
                $tab
            );

            self::render_tab(
                'refund-policy',
                'سیاست لغو و بازپرداخت',
                $tab
            );

            self::render_tab(
                'finance-settings',
                'تنظیمات مالی',
                $tab
            );

            echo '</div>';
        }

        if ( $tab === 'finance-settings' ) {
            GFCB_Account_Settings::render_finance();
        } elseif ( $tab === 'refund-policy' ) {
            GFCB_Account_Settings::render_refund_policy_settings();
        } elseif ( $tab === 'withdrawals' ) {
            $raw_view = $_GET['view'] ?? 0;
            $view = is_scalar( $raw_view )
                ? absint( $raw_view ) : 0;

            if ( $view > 0 ) {
                self::render_withdrawal( $view );
            } else {
                self::render_withdrawals();
            }
        } elseif ( $user_id > 0 ) {
            self::render_account( $user_id );
        } else {
            self::render_accounts();
        }

        echo '</div>';
    }
    
    public static function render_withdrawals_page(): void {
        $_GET['tab'] = 'withdrawals';

        self::render();
    }

    private static function render_accounts(): void {
        global $wpdb;

        $search = sanitize_text_field(
            wp_unslash(
                $_GET['s'] ?? ''
            )
        );

        $page = max(
            1,
            absint(
                $_GET['paged'] ?? 1
            )
        );

        $offset = (
            $page - 1
        ) * self::PAGE_SIZE;

        $wallet_table = GFCB_DB::wallet_accounts_table();

        $where = '1=1';
        $params = [];

        if ( $search !== '' ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';

            $where .= " AND (
                u.user_login LIKE %s
                OR u.user_email LIKE %s
                OR u.display_name LIKE %s
            )";

            $params = [
                $like,
                $like,
                $like,
            ];
        }

        $count_sql = "SELECT COUNT(*)
                      FROM {$wallet_table} w
                      INNER JOIN {$wpdb->users} u
                          ON u.ID = w.user_id
                      WHERE {$where}";

        $total = empty( $params )
            ? (int) $wpdb->get_var( $count_sql )
            : (int) $wpdb->get_var(
                $wpdb->prepare(
                    $count_sql,
                    $params
                )
            );

        $query_params = array_merge(
            $params,
            [
                self::PAGE_SIZE,
                $offset,
            ]
        );

        $sql = "SELECT w.*, u.display_name, u.user_email
                FROM {$wallet_table} w
                INNER JOIN {$wpdb->users} u
                    ON u.ID = w.user_id
                WHERE {$where}
                ORDER BY w.updated_at DESC
                LIMIT %d OFFSET %d";

        $accounts = (array) $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $query_params
            )
        );

        echo '<form method="get" class="gfcb-res-toolbar">';
        echo '<input type="hidden" name="page" value="'
            . esc_attr( self::PAGE_SLUG )
            . '">';
        echo '<input type="hidden" name="tab" value="accounts">';
        echo '<input type="search" name="s" value="'
            . esc_attr( $search )
            . '" placeholder="نام یا ایمیل کاربر">';
        echo '<button type="submit" class="button">جست‌وجو</button>';
        echo '</form>';

        echo '<div class="gfcb-panel-card">';

        if ( empty( $accounts ) ) {
            echo '<p>کیف پولی یافت نشد.</p>';
            echo '</div>';
            return;
        }

        echo '<div class="gfcb-table-wrap gfcb-admin-entity-table-wrap">';
        echo '<table class="gfcb-table gfcb-admin-entity-table">';
        echo '<thead><tr>';
        echo '<th>کاربر</th>';
        echo '<th>قابل برداشت</th>';
        echo '<th>غیرقابل برداشت</th>';
        echo '<th>مسدودشده</th>';
        echo '<th>آخرین تغییر</th>';
        echo '<th>عملیات</th>';
        echo '</tr></thead><tbody>';

        foreach ( $accounts as $account ) {
            $held = (float) $account->held_withdrawable
                + (float) $account->held_nonwithdrawable;

            $url = add_query_arg(
                [
                    'page'    => self::PAGE_SLUG,
                    'tab'     => 'accounts',
                    'user_id' => (int) $account->user_id,
                ],
                admin_url( 'admin.php' )
            );

            echo '<tr>';

            echo '<td><strong>'
                . esc_html(
                    (string) $account->display_name
                )
                . '</strong><br><small>'
                . esc_html(
                    (string) $account->user_email
                )
                . '</small></td>';

            echo '<td>'
                . esc_html(
                    self::money(
                        (float) $account->available_withdrawable
                    )
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    self::money(
                        (float) $account->available_nonwithdrawable
                    )
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    self::money( $held )
                )
                . '</td>';

            echo '<td>'
                . esc_html(
                    self::datetime(
                        (string) $account->updated_at
                    )
                )
                . '</td>';

            echo '<td><a class="button button-small" href="'
                . esc_url( $url )
                . '">مشاهده و اصلاح</a></td>';

            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div></div>';

        self::pagination(
            $page,
            (int) ceil(
                $total / self::PAGE_SIZE
            ),
            [
                'tab' => 'accounts',
                's'   => $search,
            ]
        );
    }

    private static function render_account(
        int $user_id
    ): void {
        $user = get_userdata(
            $user_id
        );

        if ( ! $user ) {
            echo '<div class="notice notice-error"><p>کاربر یافت نشد.</p></div>';
            return;
        }

        $balance = GFCB_Wallet::balance(
            $user_id
        );

        $transactions = GFCB_Wallet::transactions(
            $user_id,
            50,
            0
        );

        echo '<p><a href="'
            . esc_url(
                add_query_arg(
                    [
                        'page' => self::PAGE_SLUG,
                        'tab'  => 'accounts',
                    ],
                    admin_url( 'admin.php' )
                )
            )
            . '">← بازگشت به کیف پول‌ها</a></p>';

        echo '<div class="gfcb-panel-page-head">';
        echo '<div><h1>کیف پول '
            . esc_html( (string) $user->display_name )
            . '</h1><p>'
            . esc_html( (string) $user->user_email )
            . '</p></div>';
        echo '</div>';

        echo '<div class="gfcb-dash-grid">';

        self::balance_box(
            'موجودی قابل استفاده',
            (float) $balance['available']
        );

        self::balance_box(
            'قابل برداشت',
            (float) $balance['withdrawable']
        );

        self::balance_box(
            'اعتبار غیرقابل برداشت',
            (float) $balance['nonwithdrawable']
        );

        self::balance_box(
            'مسدودشده',
            (float) $balance['held']
        );

        echo '</div>';

        echo '<div class="gfcb-admin-two-col">';

        echo '<section class="gfcb-panel-card">';
        echo '<h2>اصلاح موجودی</h2>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_wallet_adjust_'
                . $user_id,
            'gfcb_wallet_adjust_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_wallet_adjust">';
        echo '<input type="hidden" name="user_id" value="'
            . esc_attr( $user_id )
            . '">';

        $raw_request_id = $_GET[
            'adjust_request_id'
        ] ?? '';

        $adjust_request_id = is_string(
            $raw_request_id
        )
            ? strtolower(
                trim(
                    wp_unslash(
                        $raw_request_id
                    )
                )
            )
            : '';

        if (
            ! function_exists( 'wp_is_uuid' )
            || ! wp_is_uuid(
                $adjust_request_id,
                4
            )
        ) {
            $adjust_request_id = wp_generate_uuid4();
        }

        echo '<input type="hidden" name="gfcb_wallet_adjust_request_id" value="'
            . esc_attr( $adjust_request_id )
            . '">';

        echo '<table class="form-table gfcb-panel-form-table"><tbody>';

        echo '<tr><th>نوع عملیات</th><td>';
        echo '<select name="direction">';
        echo '<option value="credit">افزایش موجودی</option>';
        echo '<option value="debit">کاهش موجودی</option>';
        echo '</select>';
        echo '</td></tr>';

        echo '<tr><th>نوع موجودی</th><td>';
        echo '<select name="fund_type">';
        echo '<option value="withdrawable">قابل برداشت</option>';
        echo '<option value="nonwithdrawable">غیرقابل برداشت</option>';
        echo '</select>';
        echo '</td></tr>';

        echo '<tr><th>مبلغ</th><td>';
        echo '<input type="number" name="amount" min="1" step="1" required>';
        echo '<p class="description">مبلغ به تومان وارد شود.</p>';
        echo '</td></tr>';

        echo '<tr><th>دلیل</th><td>';
        echo '<textarea name="reason" rows="4" class="large-text" required></textarea>';
        echo '</td></tr>';

        echo '</tbody></table>';

        submit_button(
            'ثبت اصلاح موجودی'
        );

        echo '</form>';
        echo '</section>';

        echo '<section class="gfcb-panel-card">';
        echo '<h2>آخرین تراکنش‌ها</h2>';

        if ( empty( $transactions ) ) {
            echo '<p>تراکنشی ثبت نشده است.</p>';
        } else {
            echo '<div class="gfcb-table-wrap">';
            echo '<table class="gfcb-table">';
            echo '<thead><tr>';
            echo '<th>نوع</th>';
            echo '<th>جهت</th>';
            echo '<th>مبلغ</th>';
            echo '<th>تاریخ</th>';
            echo '</tr></thead><tbody>';

            foreach ( $transactions as $transaction ) {
                echo '<tr>';
                echo '<td>'
                    . esc_html(
                        (string) $transaction->transaction_type
                    )
                    . '</td>';
                echo '<td>'
                    . (
                        (string) $transaction->direction
                        === 'credit'
                            ? 'افزایش'
                            : 'کاهش'
                    )
                    . '</td>';
                echo '<td>'
                    . esc_html(
                        self::money(
                            (float) $transaction->amount
                        )
                    )
                    . '</td>';
                echo '<td>'
                    . esc_html(
                        self::datetime(
                            (string) $transaction->created_at
                        )
                    )
                    . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table></div>';
        }

        echo '</section>';
        echo '</div>';
    }

    private static function render_withdrawals(): void {
        $raw_status = $_GET['status'] ?? '';

        $status = is_string( $raw_status )
            ? sanitize_key( wp_unslash( $raw_status ) )
            : '';

        $labels = GFCB_Wallet::withdrawal_status_labels();

        if (
            $status !== ''
            && ! isset( $labels[ $status ] )
        ) {
            $status = '';
        }

        $raw_page = $_GET['paged'] ?? 1;

        $page = is_scalar( $raw_page )
            ? max( 1, absint( $raw_page ) )
            : 1;

        $total = GFCB_Wallet::withdrawal_count(
            $status !== ''
                ? [ 'status' => $status ]
                : []
        );

        $pages = max(
            1,
            (int) ceil( $total / self::PAGE_SIZE )
        );

        $page = min( $page, $pages );

        $args = [
            'limit' => self::PAGE_SIZE,
            'offset' => ( $page - 1 ) * self::PAGE_SIZE,
        ];

        if ( $status !== '' ) {
            $args['status'] = $status;
        }

        global $wpdb;

        $withdrawals = GFCB_Wallet::withdrawals(
            $args
        );

        if ( $wpdb->last_error !== '' ) {
            echo '<div class="notice notice-error"><p>فهرست برداشت‌ها قابل خواندن نیست؛ صفحه را تازه کنید.</p></div>';
            return;
        }

        echo '<div class="gfcb-benefit-stats gfcb-withdrawal-stats">';

        self::withdrawal_tab(
            '',
            'همه',
            GFCB_Wallet::withdrawal_count(),
            $status
        );

        foreach ( $labels as $key => $label ) {
            if (
                in_array(
                    $key,
                    [
                        GFCB_Wallet::WITHDRAWAL_APPROVED,
                        GFCB_Wallet::WITHDRAWAL_PROCESSING,
                    ],
                    true
                )
            ) {
                continue;
            }

            self::withdrawal_tab(
                $key,
                $label,
                GFCB_Wallet::withdrawal_count(
                    [
                        'status' => $key,
                    ]
                ),
                $status
            );
        }

        echo '</div>';

        echo '<div class="gfcb-panel-card">';

        if ( empty( $withdrawals ) ) {
            echo '<p>درخواست برداشتی وجود ندارد.</p>';
            echo '</div>';
            return;
        }

        echo '<div class="gfcb-withdrawal-heading">';
        echo '<div><h2>فهرست درخواست‌ها</h2>';
        echo '<p class="description">برای بررسی مقصد پرداخت و ثبت رد یا پرداخت‌شده، جزئیات درخواست را باز کنید.</p></div>';
        echo '</div>';

        echo '<div class="gfcb-table-wrap">';
        echo '<table class="gfcb-table gfcb-withdrawal-list"><thead><tr>';

        foreach (
            [ 'درخواست', 'کاربر', 'مبلغ', 'وضعیت', 'زمان ثبت', 'بررسی' ]
            as $label
        ) {
            echo '<th scope="col">'
                . esc_html( $label )
                . '</th>';
        }

        echo '</tr></thead><tbody>';

        foreach ( $withdrawals as $withdrawal ) {
            $user = get_userdata(
                (int) $withdrawal->user_id
            );

            $url = add_query_arg(
                [
                    'page' => self::PAGE_SLUG,
                    'tab' => 'withdrawals',
                    'view' => (int) $withdrawal->id,
                ],
                admin_url( 'admin.php' )
            );

            $account_url = add_query_arg(
                [
                    'page' => self::PAGE_SLUG,
                    'tab' => 'accounts',
                    'user_id' => (int) $withdrawal->user_id,
                ],
                admin_url( 'admin.php' )
            );

            $customer = $user
                ? '<a href="'
                    . esc_url( $account_url )
                    . '">'
                    . esc_html( $user->display_name )
                    . '</a>'
                : 'کاربر حذف‌شده';

            $customer .= '<small>شناسه کاربر: '
                . (int) $withdrawal->user_id
                . '</small>';

            $amount = '<strong>'
                . esc_html(
                    self::money( (float) $withdrawal->amount )
                )
                . ' تومان</strong>';

            $amount .= GFCB_Wallet::withdrawal_amounts_valid( $withdrawal )
                ? '<small>خالص: '
                    . esc_html(
                        self::money( (float) $withdrawal->net_amount )
                    )
                    . ' تومان</small>'
                : '<small class="gfcb-withdrawal-error">اطلاعات مبلغ نیازمند بررسی است</small>';

            $cells = [
                'درخواست' => '<strong dir="ltr">'
                    . esc_html( $withdrawal->withdrawal_number )
                    . '</strong><small>#'
                    . (int) $withdrawal->id
                    . '</small>',
                'کاربر' => $customer,
                'مبلغ' => $amount,
                'وضعیت' => self::withdrawal_badge(
                    (string) $withdrawal->status
                ),
                'زمان ثبت' => esc_html(
                    self::datetime(
                        (string) $withdrawal->requested_at
                    )
                ),
                'بررسی' => '<a class="button" href="'
                    . esc_url( $url )
                    . '">جزئیات و بررسی</a>',
            ];

            echo '<tr>';

            foreach ( $cells as $label => $html ) {
                echo '<td data-label="'
                    . esc_attr( $label )
                    . '"><div>'
                    . $html
                    . '</div></td>';
            }

            echo '</tr>';
        }

        echo '</tbody></table></div></div>';

        echo '<nav class="gfcb-withdrawal-pagination" aria-label="صفحه‌بندی درخواست‌های برداشت">';

        $pagination_args = [
            'tab' => 'withdrawals',
        ];

        if ( $status !== '' ) {
            $pagination_args['status'] = $status;
        }

        self::pagination(
            $page,
            $pages,
            $pagination_args
        );

        echo '</nav>';
    }

    private static function render_withdrawal(
        int $withdrawal_id
    ): void {
        global $wpdb;

        $withdrawal = GFCB_Wallet::get_withdrawal(
            $withdrawal_id
        );

        if ( ! $withdrawal ) {
            echo '<div class="notice notice-error"><p>درخواست یافت نشد.</p></div>';
            return;
        }

        $transactions = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM '
                    . GFCB_DB::wallet_transactions_table()
                    . ' WHERE withdrawal_id = %d ORDER BY id ASC',
                $withdrawal_id
            )
        );

        $history_error = $wpdb->last_error !== '';
        $transactions = is_array( $transactions )
            ? $transactions
            : [];

        $user = get_userdata(
            (int) $withdrawal->user_id
        );

        $reviewer = (int) $withdrawal->reviewed_by > 0
            ? get_userdata( (int) $withdrawal->reviewed_by )
            : false;

        $destination = json_decode(
            (string) $withdrawal->destination_data,
            true
        );

        $destination = is_array( $destination )
            ? $destination
            : [];

        $current_status = (string) $withdrawal->status;

        $amounts_valid = GFCB_Wallet::withdrawal_amounts_valid(
            $withdrawal
        );

        $targets = array_values(
            array_intersect(
                [
                    GFCB_Wallet::WITHDRAWAL_PAID,
                    GFCB_Wallet::WITHDRAWAL_REJECTED,
                ],
                self::withdrawal_targets( $current_status )
            )
        );

        if ( ! $amounts_valid ) {
            $targets = array_values(
                array_intersect(
                    $targets,
                    [ GFCB_Wallet::WITHDRAWAL_REJECTED ]
                )
            );
        }

        $back = add_query_arg(
            [
                'page' => self::PAGE_SLUG,
                'tab' => 'withdrawals',
            ],
            admin_url( 'admin.php' )
        );

        $field = static function (
            string $label,
            string $value,
            bool $ltr = false
        ): void {
            echo '<div><dt>'
                . esc_html( $label )
                . '</dt><dd'
                . ( $ltr ? ' dir="ltr"' : '' )
                . '>'
                . esc_html(
                    $value !== '' ? $value : 'ثبت نشده'
                )
                . '</dd></div>';
        };

        echo '<div class="gfcb-withdrawal-detail">';
        echo '<p><a href="' . esc_url( $back ) . '">بازگشت به درخواست‌های برداشت</a></p>';

        echo '<div class="gfcb-withdrawal-heading"><div><h2 dir="ltr">'
            . esc_html( (string) $withdrawal->withdrawal_number )
            . '</h2><p>'
            . esc_html(
                $user
                    ? (string) $user->display_name
                    : 'کاربر حذف‌شده'
            )
            . ' | شناسه کاربر: '
            . (int) $withdrawal->user_id
            . '</p></div>'
            . self::withdrawal_badge( $current_status )
            . '</div>';

        if ( ! $amounts_valid ) {
            echo '<div class="notice notice-error inline"><p>جمع مبلغ خالص و کارمزد با مبلغ درخواست سازگار نیست یا داده مالی معتبر نیست. ثبت پرداخت تا بررسی اطلاعات مجاز نیست؛ مبلغی خودکار اصلاح نمی‌شود.</p></div>';
        }

        echo '<div class="gfcb-withdrawal-layout"><div>';

        echo '<section class="gfcb-panel-card"><h2>اطلاعات مبلغ و مقصد پرداخت</h2>';
        echo '<div class="gfcb-withdrawal-amounts">';

        foreach (
            [
                'مبلغ درخواست' => $withdrawal->amount,
                'کارمزد ثبت‌شده' => $withdrawal->fee_amount,
                'مبلغ خالص پرداخت' => $withdrawal->net_amount,
            ]
            as $label => $value
        ) {
            echo '<div><span>'
                . esc_html( $label )
                . '</span><strong>'
                . esc_html( self::money( (float) $value ) )
                . ' تومان</strong></div>';
        }

        echo '</div><dl class="gfcb-withdrawal-fields">';

        $field(
            'نام صاحب حساب مقصد',
            (string) ( $destination['owner_name'] ?? '' )
        );

        $field(
            'شماره شبا',
            (string) ( $destination['iban'] ?? '' ),
            true
        );

        $field(
            'شماره کارت؛ اختیاری',
            (string) ( $destination['card_number'] ?? '' ),
            true
        );

        $field(
            'ایمیل کاربر',
            $user ? (string) $user->user_email : '',
            true
        );

        $field(
            'شناسه کیف پول',
            (string) $withdrawal->wallet_id,
            true
        );

        $field(
            'کد پیگیری ثبت‌شده',
            (string) ( $withdrawal->reference ?? '' ),
            true
        );

        echo '</dl></section>';

        echo '<section class="gfcb-panel-card"><h2>زمان‌ها و آخرین بررسی</h2>';
        echo '<dl class="gfcb-withdrawal-fields">';

        foreach (
            [
                'زمان ثبت درخواست' => 'requested_at',
                'زمان آخرین تصمیم' => 'reviewed_at',
                'ثبت پرداخت در سامانه' => 'paid_at',
                'زمان رد یا لغو' => 'cancelled_at',
                'آخرین تغییر' => 'updated_at',
            ]
            as $label => $key
        ) {
            $field(
                $label,
                self::datetime(
                    (string) ( $withdrawal->$key ?? '' )
                )
            );
        }

        $field(
            'آخرین ثبت‌کننده تغییر وضعیت',
            $reviewer
                ? (string) $reviewer->display_name
                : (
                    (int) $withdrawal->reviewed_by > 0
                        ? '#' . (int) $withdrawal->reviewed_by
                        : ''
                )
        );

        echo '</dl></section>';

        echo '<section class="gfcb-panel-card"><h2>یادداشت‌ها</h2>';
        echo '<h3>توضیح کاربر</h3><p class="gfcb-withdrawal-note">'
            . esc_html(
                trim( (string) $withdrawal->user_note )
                    ?: 'یادداشتی ثبت نشده است.'
            )
            . '</p>';

        echo '<h3>آخرین توضیح مدیر</h3><p class="gfcb-withdrawal-note">'
            . esc_html(
                trim( (string) $withdrawal->admin_note )
                    ?: 'یادداشتی ثبت نشده است.'
            )
            . '</p></section>';

        echo '</div><aside class="gfcb-panel-card gfcb-withdrawal-actions">';
        echo '<h2>بررسی و ثبت تصمیم</h2>';

        if ( $history_error ) {
            echo '<p>گردش مالی درخواست قابل خواندن نیست؛ پیش از تصمیم، صفحه را تازه کنید.</p>';
        } elseif ( $targets === [] ) {
            echo '<p>این درخواست تعیین تکلیف شده یا انتقال مجازی برای وضعیت فعلی ندارد.</p>';
        } else {
            $actions = [

                GFCB_Wallet::WITHDRAWAL_PAID => [
                    'ثبت پرداخت انجام‌شده',
                    'پس از پرداخت واقعی و بررسی کد پیگیری انتخاب شود؛ انتقال بانکی خودکار انجام نمی‌شود.',
                ],
                GFCB_Wallet::WITHDRAWAL_REJECTED => [
                    'رد درخواست',
                    'آزادسازی مبلغ رزروشده فقط پس از کنترل گردش کیف پول انجام می‌شود.',
                ],
            ];

            echo '<form method="post" action="'
                . esc_url( admin_url( 'admin-post.php' ) )
                . '">';

            wp_nonce_field(
                'gfcb_wallet_withdrawal_' . $withdrawal_id,
                'gfcb_wallet_withdrawal_nonce'
            );

            foreach (
                [
                    'action' => 'gfcb_wallet_withdrawal_manage',
                    'withdrawal_id' => $withdrawal_id,
                    'row_version' => (int) $withdrawal->row_version,
                ]
                as $key => $value
            ) {
                echo '<input type="hidden" name="'
                    . esc_attr( $key )
                    . '" value="'
                    . esc_attr( (string) $value )
                    . '">';
            }

            echo '<div class="gfcb-withdrawal-choices">';

            foreach ( $targets as $target ) {
                echo '<label><input type="radio" name="status" value="'
                    . esc_attr( $target )
                    . '" required><span><strong>'
                    . esc_html( $actions[ $target ][0] )
                    . '</strong><small>'
                    . esc_html( $actions[ $target ][1] )
                    . '</small></span></label>';
            }

            echo '</div>';

            echo '<label class="gfcb-withdrawal-input">کد پیگیری پرداخت';
            echo '<input type="text" name="reference" maxlength="191" dir="ltr" autocomplete="off"></label>';
            echo '<p class="description">برای ثبت پرداخت انجام‌شده، کد پیگیری الزامی است.</p>';

            echo '<label class="gfcb-withdrawal-input">توضیح این تصمیم؛ الزامی';
            echo '<textarea name="admin_note" rows="4" maxlength="2000" required></textarea></label>';

            echo '<p><label class="gfcb-withdrawal-confirm">';
            echo '<input type="checkbox" name="confirm_withdrawal_action" value="1" required>';
            echo ' اطلاعات و اثر تصمیم انتخاب‌شده را بررسی کرده‌ام.';
            echo '</label></p>';

            submit_button(
                'ثبت تصمیم',
                'primary',
                'submit',
                false
            );

            echo '</form>';
        }

        echo '</aside></div>';

        echo '<section class="gfcb-panel-card"><h2>گردش مالی این درخواست</h2>';
        echo '<p class="description">رزرو مبلغ و ثبت تسویه، دو رویداد متفاوت‌اند؛ ردیف رزرو به معنی پرداخت بانکی نیست.</p>';

        if ( $history_error ) {
            echo '<p class="gfcb-withdrawal-error">خواندن گردش مالی ناموفق بود؛ این پیام به معنی خالی‌بودن گردش نیست.</p>';
        } elseif ( $transactions === [] ) {
            echo '<p>تراکنشی برای این درخواست ثبت نشده است.</p>';
        } else {
            $types = [
                GFCB_Wallet::TYPE_WITHDRAWAL_HOLD => 'رزرو مبلغ برداشت',
                GFCB_Wallet::TYPE_WITHDRAWAL_PAID => 'ثبت تسویه',
                GFCB_Wallet::TYPE_WITHDRAWAL_BACK => 'آزادسازی مبلغ برداشت',
            ];

            $states = [
                'held' => 'رزروشده',
                'completed' => 'تکمیل‌شده',
                'released' => 'آزادشده',
                'failed' => 'ناموفق',
            ];

            echo '<div class="gfcb-table-wrap"><table class="gfcb-table">';
            echo '<thead><tr><th>شناسه</th><th>رویداد</th><th>جهت</th><th>مبلغ</th><th>وضعیت</th><th>مرجع</th><th>زمان</th></tr></thead><tbody>';

            foreach ( $transactions as $transaction ) {
                $cells = [
                    '#' . (int) $transaction->id,
                    $types[ $transaction->transaction_type ]
                        ?? (string) $transaction->transaction_type,
                    $transaction->direction === 'credit'
                        ? 'ورودی'
                        : (
                            $transaction->direction === 'debit'
                                ? 'خروجی'
                                : (string) $transaction->direction
                        ),
                    self::money( (float) $transaction->amount )
                        . ' تومان',
                    $states[ $transaction->status ]
                        ?? (string) $transaction->status,
                    (string) ( $transaction->reference ?? '' ),
                    self::datetime(
                        (string) $transaction->created_at
                    ),
                ];

                echo '<tr>';

                foreach ( $cells as $cell ) {
                    echo '<td>'
                        . esc_html(
                            $cell !== '' ? $cell : '—'
                        )
                        . '</td>';
                }

                echo '</tr>';
            }

            echo '</tbody></table></div>';
        }

        echo '</section></div>';
    }

    public static function handle_adjust(): void {
        self::require_access();

        if (
            strtoupper(
                (string) (
                    $_SERVER['REQUEST_METHOD'] ?? ''
                )
            ) !== 'POST'
        ) {
            wp_die(
                'این عملیات فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [ 'response' => 405 ]
            );
        }

        $user_id = absint(
            $_POST['user_id'] ?? 0
        );

        check_admin_referer(
            'gfcb_wallet_adjust_' . $user_id,
            'gfcb_wallet_adjust_nonce'
        );

        $raw = $_POST[
            'gfcb_wallet_adjust_request_id'
        ] ?? null;

        $request_id = is_string( $raw )
            ? strtolower(
                trim(
                    wp_unslash( $raw )
                )
            )
            : '';

        $args = [
            'tab' => 'accounts',
            'user_id' => $user_id,
        ];

        if (
            ! function_exists( 'wp_is_uuid' )
            || ! wp_is_uuid(
                $request_id,
                4
            )
        ) {
            self::redirect_result(
                $args,
                new WP_Error(
                    'gfcb_wallet_adjust_request_id_invalid',
                    'شناسه فرم معتبر نیست؛ صفحه کیف پول کاربر را تازه و فرم جدید را ارسال کنید.'
                )
            );
        }

        $amount = self::normalize_amount(
            $_POST['amount'] ?? 0
        );

        $raw_direction = $_POST['direction'] ?? '';
        $raw_fund = $_POST['fund_type'] ?? '';

        $direction = is_string( $raw_direction )
            ? sanitize_key(
                wp_unslash( $raw_direction )
            )
            : '';

        $fund_type = is_string( $raw_fund )
            ? sanitize_key(
                wp_unslash( $raw_fund )
            )
            : '';

        $reason = sanitize_textarea_field(
            wp_unslash(
                $_POST['reason'] ?? ''
            )
        );

        $admin_id = get_current_user_id();

        $key = hash(
            'sha256',
            'admin-wallet-adjust|' . $request_id
        );

        $result = GFCB_Wallet::admin_adjust(
            $user_id,
            $amount,
            $direction,
            $fund_type,
            $reason,
            $admin_id,
            $key
        );

        $expected_type = $direction === 'credit'
            ? GFCB_Wallet::TYPE_ADMIN_CREDIT
            : GFCB_Wallet::TYPE_ADMIN_DEBIT;

        if (
            ! is_wp_error( $result )
            && (
                ! is_object( $result )
                || (int) (
                    $result->id ?? 0
                ) <= 0
                || (int) (
                    $result->user_id ?? 0
                ) !== $user_id
                || (string) (
                    $result->status ?? ''
                ) !== GFCB_Wallet::STATUS_COMPLETED
                || (string) (
                    $result->transaction_type ?? ''
                ) !== $expected_type
                || (string) (
                    $result->direction ?? ''
                ) !== $direction
                || (string) (
                    $result->fund_type ?? ''
                ) !== $fund_type
                || round(
                    (float) (
                        $result->amount ?? 0
                    ),
                    2
                ) !== $amount
            )
        ) {
            $result = new WP_Error(
                'gfcb_wallet_adjust_result_unknown',
                'نتیجه نهایی تأیید نشد؛ پیش از تکرار، گردش کیف پول و تراکنش ثبت‌شده را بررسی کنید.'
            );
        }

        if ( is_wp_error( $result ) ) {
            $args['adjust_request_id'] = $request_id;
        }

        self::redirect_result(
            $args,
            $result
        );
    }

    public static function handle_withdrawal(): void {
        self::require_access();

        if (
            strtoupper(
                (string) ( $_SERVER['REQUEST_METHOD'] ?? '' )
            ) !== 'POST'
        ) {
            wp_die(
                'این عملیات فقط با POST مجاز است.',
                'درخواست نامعتبر',
                [ 'response' => 405 ]
            );
        }

        foreach (
            [
                'withdrawal_id',
                'row_version',
                'status',
                'reference',
                'admin_note',
            ]
            as $key
        ) {
            if (
                ! is_string(
                    $_POST[ $key ] ?? ''
                )
            ) {
                wp_die(
                    'ساختار داده ارسالی معتبر نیست.',
                    'درخواست نامعتبر',
                    [ 'response' => 400 ]
                );
            }
        }

        $withdrawal_id = absint(
            $_POST['withdrawal_id'] ?? 0
        );

        check_admin_referer(
            'gfcb_wallet_withdrawal_'
                . $withdrawal_id,
            'gfcb_wallet_withdrawal_nonce'
        );

        if (
            ( $_POST['confirm_withdrawal_action'] ?? '' )
            !== '1'
        ) {
            self::redirect_result(
                [
                    'tab' => 'withdrawals',
                    'view' => $withdrawal_id,
                ],
                new WP_Error(
                    'withdrawal_confirmation_required',
                    'بررسی اطلاعات و تصمیم انتخاب‌شده را تأیید کنید.'
                )
            );
        }

        $target_status = sanitize_key(
            $_POST['status'] ?? ''
        );

        $result = GFCB_Wallet::manage_withdrawal(
            $withdrawal_id,
            $target_status,
            get_current_user_id(),
            absint(
                $_POST['row_version'] ?? 0
            ),
            sanitize_text_field(
                wp_unslash(
                    $_POST['reference'] ?? ''
                )
            ),
            sanitize_textarea_field(
                wp_unslash(
                    $_POST['admin_note'] ?? ''
                )
            )
        );

        if (
            ! is_wp_error( $result )
            && (
                ! is_object( $result )
                || (int) (
                    $result->id ?? 0
                ) !== $withdrawal_id
                || (string) (
                    $result->status ?? ''
                ) !== $target_status
                || (int) (
                    $result->row_version ?? 0
                ) !== (
                    absint(
                        $_POST['row_version'] ?? 0
                    ) + 1
                )
            )
        ) {
            $result = new WP_Error(
                'gfcb_wallet_withdrawal_result_unknown',
                'نتیجه نهایی مشخص نیست؛ وضعیت درخواست و گردش کیف پول را پیش از تکرار عملیات بررسی کنید.'
            );
        }

        if ( ! is_wp_error( $result ) ) {
            $snapshot = [
                'id' => $withdrawal_id,
                'user_id' => (int) $result->user_id,
                'wallet_id' => (int) $result->wallet_id,
                'withdrawal_number' => (string) $result->withdrawal_number,
                'amount' => (float) $result->amount,
                'status' => $target_status,
                'row_version' => absint(
                    $_POST['row_version'] ?? 0
                ) + 1,
            ];

            do_action(
                'gfcb_wallet_withdrawal_status_changed',
                $withdrawal_id,
                $target_status,
                $snapshot
            );
        }

        self::redirect_result(
            [
                'tab'  => 'withdrawals',
                'view' => $withdrawal_id,
            ],
            $result
        );
    }

    private static function redirect_result(
        array $args,
        $result
    ): void {
        $args['page'] = self::PAGE_SLUG;

        if ( is_wp_error( $result ) ) {
            $args['gfcb_wallet_error'] = $result->get_error_message();
        } else {
            $args['gfcb_wallet_saved'] = 1;
        }

        wp_safe_redirect(
            add_query_arg(
                $args,
                admin_url( 'admin.php' )
            )
        );

        exit;
    }

    private static function render_notice(): void {
        if ( ! empty( $_GET['gfcb_wallet_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo 'عملیات کیف پول با موفقیت انجام شد.';
            echo '</p></div>';
        }

        if ( ! empty( $_GET['gfcb_wallet_error'] ) ) {
            echo '<div class="notice notice-error"><p>';
            echo esc_html(
                sanitize_text_field(
                    wp_unslash(
                        $_GET['gfcb_wallet_error']
                    )
                )
            );
            echo '</p></div>';
        }
    }

    private static function render_tab(
        string $key,
        string $label,
        string $current,
        int $count = 0
    ): void {
        $url = add_query_arg(
            [
                'page' => self::PAGE_SLUG,
                'tab'  => $key,
            ],
            admin_url( 'admin.php' )
        );

        echo '<a class="nav-tab'
            . ( $key === $current ? ' nav-tab-active' : '' )
            . '" href="'
            . esc_url( $url )
            . '">';

        echo esc_html( $label );

        if ( $count > 0 ) {
            echo ' <span class="awaiting-mod">'
                . esc_html( number_format_i18n( $count ) )
                . '</span>';
        }

        echo '</a>';
    }

    private static function withdrawal_tab(
        string $key,
        string $label,
        int $count,
        string $current
    ): void {
        $args = [
            'page' => self::PAGE_SLUG,
            'tab'  => 'withdrawals',
        ];

        if ( $key !== '' ) {
            $args['status'] = $key;
        }

        echo '<a class="gfcb-res-status-tab'
            . ( $current === $key ? ' is-active' : '' )
            . '" href="'
            . esc_url(
                add_query_arg(
                    $args,
                    admin_url( 'admin.php' )
                )
            )
            . '">';

        echo esc_html( $label );
        echo ' <span class="gfcb-tab-count">'
            . esc_html( number_format_i18n( $count ) )
            . '</span>';
        echo '</a>';
    }

    private static function withdrawal_targets(
        string $status
    ): array {
        return GFCB_Wallet::withdrawal_targets(
            $status
        );
    }

    private static function balance_box(
        string $label,
        float $value
    ): void {
        echo '<div class="gfcb-dash-card">';
        echo '<span>' . esc_html( $label ) . '</span>';
        echo '<strong>'
            . esc_html(
                self::money( $value )
            )
            . '</strong>';
        echo '<small>تومان</small>';
        echo '</div>';
    }

    private static function pagination(
        int $page,
        int $pages,
        array $args
    ): void {
        if ( $pages <= 1 ) {
            return;
        }

        echo paginate_links(
            [
                'base' => add_query_arg(
                    array_merge(
                        [
                            'page'  => self::PAGE_SLUG,
                            'paged' => '%#%',
                        ],
                        $args
                    ),
                    admin_url( 'admin.php' )
                ),
                'format'  => '',
                'current' => $page,
                'total'   => $pages,
            ]
        );
    }

    private static function normalize_amount(
        $amount
    ): float {
        return GFCB_Wallet::parse_user_amount(
            $amount
        );
    }

    private static function withdrawal_badge(
        string $status
    ): string {
        $labels = GFCB_Wallet::withdrawal_status_labels();

        $tones = [
            'pending' => 'warning',
            'approved' => 'info',
            'processing' => 'info',
            'paid' => 'success',
            'rejected' => 'danger',
            'cancelled' => 'neutral',
        ];

        return '<span class="gfcb-withdrawal-badge is-'
            . esc_attr( $tones[ $status ] ?? 'neutral' )
            . '">'
            . esc_html( $labels[ $status ] ?? $status )
            . '</span>';
    }

    private static function money(
        float $amount
    ): string {
        return number_format_i18n(
            $amount,
            floor( $amount ) === $amount ? 0 : 2
        );
    }

    private static function datetime(
        string $value
    ): string {
        return GFCB_Account_Date::datetime(
            $value
        );
    }

    private static function require_access(): void {
        if (
            current_user_can( 'manage_options' )
            || current_user_can( 'gfcb_manage_refunds' )
        ) {
            return;
        }

        wp_die(
            'شما اجازه مدیریت کیف پول را ندارید.',
            'دسترسی غیرمجاز',
            [
                'response' => 403,
            ]
        );
    }
}