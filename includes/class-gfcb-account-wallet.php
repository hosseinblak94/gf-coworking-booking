<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * رابط کیف پول در پنل حساب مشتری.
 */
class GFCB_Account_Wallet {

    private const PAGE_SIZE = 15;

    public static function render(
        int $user_id
    ): string {
        $user_id = absint( $user_id );

        if ( $user_id <= 0 ) {
            return self::notice(
                __( 'ابتدا وارد حساب کاربری شوید.', 'gfcb' ),
                'error'
            );
        }

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::module_enabled(
                'wallet'
            )
        ) {
            return self::notice(
                __( 'ماژول کیف پول در حال حاضر غیرفعال است.', 'gfcb' ),
                'info'
            );
        }

        $notice = self::handle_post(
            $user_id
        );

        $topup_status = sanitize_key(
            (string) (
                $_GET['gfcb_topup_status'] ?? ''
            )
        );

        $topup_message = sanitize_text_field(
            wp_unslash(
                $_GET['gfcb_topup_message'] ?? ''
            )
        );

        if (
            $topup_message !== ''
            && in_array(
                $topup_status,
                [
                    'success',
                    'error',
                ],
                true
            )
        ) {
            $notice .= self::notice(
                $topup_message,
                $topup_status
            );
        }

        return $notice
            . self::render_wallet(
                $user_id
            );
    }

    private static function handle_post(
        int $user_id
    ): string {
        if (
            ! isset( $_SERVER['REQUEST_METHOD'] )
            || strtoupper(
                sanitize_text_field(
                    wp_unslash(
                        $_SERVER['REQUEST_METHOD']
                    )
                )
            ) !== 'POST'
        ) {
            return '';
        }

        $action = sanitize_key(
            (string) (
                $_POST['gfcb_wallet_action'] ?? ''
            )
        );

        if ( $action === 'withdraw' ) {
            return self::handle_withdrawal_request(
                $user_id
            );
        }

        if ( $action === 'cancel_withdrawal' ) {
            return self::handle_withdrawal_cancel(
                $user_id
            );
        }

        return '';
    }

    /**
     * ثبت درخواست برداشت.
     */
    private static function handle_withdrawal_request(
        int $user_id
    ): string {
        if (
            ! isset( $_POST['gfcb_wallet_withdraw_nonce'] )
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['gfcb_wallet_withdraw_nonce']
                    )
                ),
                'gfcb_wallet_withdraw'
            )
        ) {
            return self::notice(
                __( 'درخواست نامعتبر است. صفحه را تازه کنید.', 'gfcb' ),
                'error'
            );
        }

        $amount = self::normalize_amount(
            $_POST['amount'] ?? 0
        );

        $limits = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::wallet_withdraw_limits()
            : [
                'minimum' => 10000,
                'maximum' => 50000000,
            ];

        if (
            $amount < (float) $limits['minimum']
            || $amount > (float) $limits['maximum']
        ) {
            return self::notice(
                sprintf(
                    __(
                        'مبلغ برداشت باید بین %1$s و %2$s تومان باشد.',
                        'gfcb'
                    ),
                    number_format_i18n(
                        (float) $limits['minimum']
                    ),
                    number_format_i18n(
                        (float) $limits['maximum']
                    )
                ),
                'error'
            );
        }

        $owner_name = sanitize_text_field(
            wp_unslash(
                $_POST['owner_name'] ?? ''
            )
        );

        $iban = sanitize_text_field(
            wp_unslash(
                $_POST['iban'] ?? ''
            )
        );

        $card_number = sanitize_text_field(
            wp_unslash(
                $_POST['card_number'] ?? ''
            )
        );

        $user_note = sanitize_textarea_field(
            wp_unslash(
                $_POST['user_note'] ?? ''
            )
        );

        if (
            ! function_exists(
                'wp_is_uuid'
            )
        ) {
            return self::notice(
                'اعتبارسنج شناسه درخواست در وردپرس در دسترس نیست؛ نسخه وردپرس را بررسی کنید.',
                'error'
            );
        }

        $request_id = self::withdrawal_form_request_id();

        if ( $request_id === '' ) {
            return self::notice(
                'شناسه فرم برداشت معتبر نیست؛ فرم تازه را ارسال کنید.',
                'error'
            );
        }

        $idempotency_key = hash(
            'sha256',
            'account-withdrawal|'
                . $user_id
                . '|'
                . $request_id
        );

        $withdrawal = GFCB_Wallet::request_withdrawal(
            $user_id,
            $amount,
            [
                'owner_name'  => $owner_name,
                'iban'        => $iban,
                'card_number' => $card_number,
            ],
            $user_note,
            $idempotency_key
        );

        if ( is_wp_error( $withdrawal ) ) {
            return self::notice(
                $withdrawal->get_error_message(),
                'error'
            );
        }

        if (
            ! is_object(
                $withdrawal
            )
            || (int) (
                $withdrawal->id ?? 0
            ) <= 0
            || (int) (
                $withdrawal->user_id ?? 0
            ) !== $user_id
        ) {
            return self::notice(
                'نتیجه ثبت برداشت قطعی نیست؛ پیش از درخواست جدید، فهرست برداشت‌ها و گردش کیف پول را بررسی کنید.',
                'error'
            );
        }

        self::withdrawal_form_request_id(
            true
        );

        return self::notice(
            sprintf(
                __(
                    'درخواست برداشت %s ثبت شده است.',
                    'gfcb'
                ),
                (string) $withdrawal->withdrawal_number
            ),
            'success'
        );
    }

    /**
     * لغو درخواست Pending توسط کاربر.
     */
    private static function handle_withdrawal_cancel(
        int $user_id
    ): string {
        $withdrawal_id = absint(
            $_POST['withdrawal_id'] ?? 0
        );

        if (
            $withdrawal_id <= 0
            || ! isset(
                $_POST['gfcb_wallet_cancel_nonce']
            )
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['gfcb_wallet_cancel_nonce']
                    )
                ),
                'gfcb_wallet_cancel_withdrawal_'
                    . $withdrawal_id
            )
        ) {
            return self::notice(
                __( 'درخواست لغو معتبر نیست.', 'gfcb' ),
                'error'
            );
        }

        $row_version = absint(
            $_POST['row_version'] ?? 0
        );

        $result = GFCB_Wallet::cancel_withdrawal_by_user(
            $withdrawal_id,
            $user_id,
            $row_version
        );

        if ( is_wp_error( $result ) ) {
            return self::notice(
                $result->get_error_message(),
                'error'
            );
        }

        return self::notice(
            __( 'درخواست برداشت لغو و مبلغ آن آزاد شد.', 'gfcb' ),
            'success'
        );
    }

    private static function render_wallet(
        int $user_id
    ): string {
        $balance = GFCB_Wallet::balance(
            $user_id
        );

        $transaction_page = max(
            1,
            absint(
                $_GET['gfcb_wallet_tx_page'] ?? 1
            )
        );

        $transaction_offset = (
            $transaction_page - 1
        ) * self::PAGE_SIZE;

        $transactions = GFCB_Wallet::transactions(
            $user_id,
            self::PAGE_SIZE,
            $transaction_offset
        );

        $transaction_total = GFCB_Wallet::transaction_count(
            $user_id
        );

        $transaction_pages = max(
            1,
            (int) ceil(
                $transaction_total / self::PAGE_SIZE
            )
        );

        $withdrawal_page = max(
            1,
            absint(
                $_GET['gfcb_wallet_wd_page'] ?? 1
            )
        );

        $withdrawal_offset = (
            $withdrawal_page - 1
        ) * self::PAGE_SIZE;

        $withdrawals = GFCB_Wallet::withdrawals(
            [
                'user_id' => $user_id,
                'limit'   => self::PAGE_SIZE,
                'offset'  => $withdrawal_offset,
            ]
        );

        $withdrawal_total = GFCB_Wallet::withdrawal_count(
            [
                'user_id' => $user_id,
            ]
        );

        $withdrawal_pages = max(
            1,
            (int) ceil(
                $withdrawal_total / self::PAGE_SIZE
            )
        );

        $topup_limits = class_exists(
            'GFCB_Account_Settings'
        )
            ? GFCB_Account_Settings::wallet_topup_limits()
            : [
                'minimum' => 10000,
                'maximum' => 50000000,
            ];

        ob_start();

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'امور مالی', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'کیف پول من', 'gfcb' ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'موجودی، تراکنش‌ها و درخواست‌های برداشت خود را مدیریت کنید.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>
        </div>

        <div class="gfcb-wallet-balance-grid">
            <?php
            echo self::balance_card(
                __( 'موجودی قابل استفاده', 'gfcb' ),
                (float) $balance['available'],
                'dashicons-money-alt',
                'primary'
            );

            echo self::balance_card(
                __( 'قابل برداشت', 'gfcb' ),
                (float) $balance['withdrawable'],
                'dashicons-bank',
                'success'
            );

            echo self::balance_card(
                __( 'اعتبار غیرقابل برداشت', 'gfcb' ),
                (float) $balance['nonwithdrawable'],
                'dashicons-awards',
                'info'
            );

            echo self::balance_card(
                __( 'موجودی مسدودشده', 'gfcb' ),
                (float) $balance['held'],
                'dashicons-lock',
                'warning'
            );
            ?>
        </div>

        <section class="gfcb-account-panel gfcb-wallet-topup-panel">
            <div class="gfcb-account-panel-head">
                <div>
                    <h2><?php echo esc_html__( 'شارژ کیف پول', 'gfcb' ); ?></h2>

                    <p>
                        <?php
                        echo esc_html__(
                            'مبلغ موردنظر را وارد کرده و از طریق درگاه پرداخت کنید.',
                            'gfcb'
                        );
                        ?>
                    </p>
                </div>
            </div>

            <form
                class="gfcb-wallet-topup-form"
                method="post"
                action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
            >
                <?php
                wp_nonce_field(
                    'gfcb_wallet_topup_start',
                    'gfcb_wallet_topup_nonce'
                );
                ?>

                <input
                    type="hidden"
                    name="action"
                    value="gfcb_wallet_topup_start"
                >

                <input
                    type="hidden"
                    name="gfcb_topup_request_id"
                    value="<?php echo esc_attr( wp_generate_uuid4() ); ?>"
                >

                <label class="gfcb-account-field">
                    <span><?php echo esc_html__( 'مبلغ شارژ به تومان', 'gfcb' ); ?></span>

                    <div class="gfcb-wallet-topup-input-wrap">
                        <span class="dashicons dashicons-money-alt"></span>

                        <input
                            type="number"
                            name="amount"
                            min="<?php echo esc_attr( (float) $topup_limits['minimum'] ); ?>"
                            max="<?php echo esc_attr( (float) $topup_limits['maximum'] ); ?>"
                            step="1000"
                            inputmode="numeric"
                            dir="ltr"
                            placeholder="مبلغ شارژ"
                            required
                        >

                        <em>تومان</em>
                    </div>

                    <small>
                        حداقل
                        <?php echo esc_html( number_format_i18n( (float) $topup_limits['minimum'] ) ); ?>
                        و حداکثر
                        <?php echo esc_html( number_format_i18n( (float) $topup_limits['maximum'] ) ); ?>
                        تومان
                    </small>
                </label>

                <div class="gfcb-account-form-actions">
                    <button
                        type="submit"
                        class="gfcb-account-button gfcb-account-button-primary"
                    >
                        <?php echo esc_html__( 'انتقال به درگاه پرداخت', 'gfcb' ); ?>
                    </button>
                </div>
            </form>
        </section>

        <div class="gfcb-wallet-layout">
            <section class="gfcb-account-panel">
                <div class="gfcb-account-panel-head">
                    <div>
                        <h2><?php echo esc_html__( 'درخواست برداشت', 'gfcb' ); ?></h2>
                        <p>
                            <?php
                            echo esc_html__(
                                'برداشت فقط از موجودی قابل برداشت انجام می‌شود.',
                                'gfcb'
                            );
                            ?>
                        </p>
                    </div>
                </div>

                <?php echo self::render_withdrawal_form( $balance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </section>

            <section class="gfcb-account-panel">
                <div class="gfcb-account-panel-head">
                    <div>
                        <h2><?php echo esc_html__( 'درخواست‌های برداشت', 'gfcb' ); ?></h2>
                        <p>
                            <?php
                            echo esc_html__(
                                'وضعیت درخواست‌های تسویه کیف پول.',
                                'gfcb'
                            );
                            ?>
                        </p>
                    </div>
                </div>

                <?php
                echo self::render_withdrawals(
                    $withdrawals,
                    $withdrawal_page,
                    $withdrawal_pages
                );
                ?>
            </section>
        </div>

        <section class="gfcb-account-panel gfcb-wallet-transactions-panel">
            <div class="gfcb-account-panel-head">
                <div>
                    <h2><?php echo esc_html__( 'تاریخچه تراکنش‌ها', 'gfcb' ); ?></h2>
                    <p>
                        <?php
                        echo esc_html__(
                            'تمام افزایش‌ها، پرداخت‌ها، Holdها و بازگشت‌های کیف پول.',
                            'gfcb'
                        );
                        ?>
                    </p>
                </div>
            </div>

            <?php
            echo self::render_transactions(
                $transactions,
                $transaction_page,
                $transaction_pages
            );
            ?>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    private static function render_withdrawal_form(
        array $balance
    ): string {
        ob_start();
        ?>
        <form
            class="gfcb-wallet-withdraw-form"
            method="post"
            action="<?php echo esc_url( GFCB_Account_Shortcode::account_url( 'wallet' ) ); ?>"
        >
            <?php
            $request_id = self::withdrawal_form_request_id();

            if ( $request_id === '' ) {
                $request_id = self::withdrawal_form_request_id(
                    true
                );
            }

            wp_nonce_field(
                'gfcb_wallet_withdraw',
                'gfcb_wallet_withdraw_nonce'
            );
            ?>

            <input
                type="hidden"
                name="gfcb_wallet_action"
                value="withdraw"
            >

            <input
                type="hidden"
                name="gfcb_withdraw_request_id"
                value="<?php echo esc_attr( $request_id ); ?>"
            >

            <label class="gfcb-account-field">
                <span><?php echo esc_html__( 'مبلغ برداشت به تومان', 'gfcb' ); ?></span>

                <input
                    type="number"
                    name="amount"
                    min="1"
                    max="<?php echo esc_attr( (float) $balance['withdrawable'] ); ?>"
                    step="1"
                    inputmode="numeric"
                    dir="ltr"
                    required
                >

                <small>
                    <?php
                    printf(
                        esc_html__(
                            'حداکثر مبلغ قابل برداشت: %s تومان',
                            'gfcb'
                        ),
                        esc_html(
                            self::format_money(
                                (float) $balance['withdrawable']
                            )
                        )
                    );
                    ?>
                </small>
            </label>

            <label class="gfcb-account-field">
                <span><?php echo esc_html__( 'نام صاحب حساب', 'gfcb' ); ?></span>

                <input
                    type="text"
                    name="owner_name"
                    maxlength="191"
                    autocomplete="name"
                    required
                >
            </label>

            <label class="gfcb-account-field">
                <span><?php echo esc_html__( 'شماره شبا', 'gfcb' ); ?></span>

                <input
                    type="text"
                    name="iban"
                    maxlength="26"
                    placeholder="IR000000000000000000000000"
                    dir="ltr"
                    required
                >
            </label>

            <label class="gfcb-account-field">
                <span><?php echo esc_html__( 'شماره کارت، اختیاری', 'gfcb' ); ?></span>

                <input
                    type="text"
                    name="card_number"
                    maxlength="16"
                    inputmode="numeric"
                    dir="ltr"
                >
            </label>

            <label class="gfcb-account-field">
                <span><?php echo esc_html__( 'توضیحات، اختیاری', 'gfcb' ); ?></span>

                <textarea
                    name="user_note"
                    rows="3"
                    maxlength="1000"
                ></textarea>
            </label>

            <div class="gfcb-account-form-actions">
                <button
                    type="submit"
                    class="gfcb-account-button gfcb-account-button-primary"
                    <?php disabled( (float) $balance['withdrawable'] <= 0 ); ?>
                >
                    <?php echo esc_html__( 'ثبت درخواست برداشت', 'gfcb' ); ?>
                </button>
            </div>
        </form>
        <?php

        return (string) ob_get_clean();
    }

    private static function render_withdrawals(
        array $withdrawals,
        int $page,
        int $total_pages
    ): string {
        if ( empty( $withdrawals ) ) {
            return '<div class="gfcb-account-empty">'
                . '<span class="dashicons dashicons-bank"></span>'
                . '<p>'
                . esc_html__(
                    'هنوز درخواست برداشتی ثبت نشده است.',
                    'gfcb'
                )
                . '</p></div>';
        }

        $status_labels = GFCB_Wallet::withdrawal_status_labels();

        ob_start();
        ?>
        <div class="gfcb-wallet-withdrawal-list">
            <?php foreach ( $withdrawals as $withdrawal ) : ?>
                <?php
                $status = sanitize_key(
                    (string) $withdrawal->status
                );

                $destination = json_decode(
                    (string) $withdrawal->destination_data,
                    true
                );

                $destination = is_array( $destination )
                    ? $destination
                    : [];
                ?>
                <article class="gfcb-wallet-withdrawal-item">
                    <div class="gfcb-wallet-withdrawal-head">
                        <div>
                            <strong>
                                <?php echo esc_html( (string) $withdrawal->withdrawal_number ); ?>
                            </strong>

                            <small>
                                <?php
                                echo esc_html(
                                    self::format_datetime(
                                        (string) $withdrawal->requested_at
                                    )
                                );
                                ?>
                            </small>
                        </div>

                        <span class="gfcb-wallet-status is-<?php echo esc_attr( $status ); ?>">
                            <?php
                            echo esc_html(
                                $status_labels[ $status ]
                                ?? $status
                            );
                            ?>
                        </span>
                    </div>

                    <div class="gfcb-wallet-withdrawal-meta">
                        <span>
                            <?php echo esc_html__( 'مبلغ:', 'gfcb' ); ?>
                            <strong>
                                <?php
                                echo esc_html(
                                    self::format_money(
                                        (float) $withdrawal->amount
                                    )
                                );
                                ?>
                                تومان
                            </strong>
                        </span>

                        <span>
                            <?php echo esc_html__( 'شبا:', 'gfcb' ); ?>
                            <strong dir="ltr">
                                <?php
                                echo esc_html(
                                    self::mask_iban(
                                        (string) (
                                            $destination['iban'] ?? ''
                                        )
                                    )
                                );
                                ?>
                            </strong>
                        </span>
                    </div>

                    <?php if ( $status === GFCB_Wallet::WITHDRAWAL_PENDING ) : ?>
                        <form
                            method="post"
                            action="<?php echo esc_url( GFCB_Account_Shortcode::account_url( 'wallet' ) ); ?>"
                            onsubmit="return confirm('این درخواست برداشت لغو شود؟');"
                        >
                            <?php
                            wp_nonce_field(
                                'gfcb_wallet_cancel_withdrawal_'
                                    . (int) $withdrawal->id,
                                'gfcb_wallet_cancel_nonce'
                            );
                            ?>

                            <input
                                type="hidden"
                                name="gfcb_wallet_action"
                                value="cancel_withdrawal"
                            >

                            <input
                                type="hidden"
                                name="withdrawal_id"
                                value="<?php echo esc_attr( (int) $withdrawal->id ); ?>"
                            >

                            <input
                                type="hidden"
                                name="row_version"
                                value="<?php echo esc_attr( (int) $withdrawal->row_version ); ?>"
                            >

                            <button
                                type="submit"
                                class="gfcb-account-danger-link"
                            >
                                <?php echo esc_html__( 'لغو درخواست', 'gfcb' ); ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <?php echo self::pagination( 'gfcb_wallet_wd_page', $page, $total_pages ); ?>
        <?php

        return (string) ob_get_clean();
    }

    private static function render_transactions(
        array $transactions,
        int $page,
        int $total_pages
    ): string {
        if ( empty( $transactions ) ) {
            return '<div class="gfcb-account-empty">'
                . '<span class="dashicons dashicons-list-view"></span>'
                . '<p>'
                . esc_html__(
                    'هنوز تراکنشی در کیف پول ثبت نشده است.',
                    'gfcb'
                )
                . '</p></div>';
        }

        ob_start();
        ?>
        <div class="gfcb-wallet-transaction-list">
            <?php foreach ( $transactions as $transaction ) : ?>
                <?php
                $direction = sanitize_key(
                    (string) $transaction->direction
                );

                $type = sanitize_key(
                    (string) $transaction->transaction_type
                );
                ?>
                <article class="gfcb-wallet-transaction is-<?php echo esc_attr( $direction ); ?>">
                    <span class="gfcb-wallet-transaction-icon">
                        <span class="dashicons <?php echo $direction === 'credit' ? 'dashicons-plus-alt2' : 'dashicons-minus'; ?>"></span>
                    </span>

                    <span class="gfcb-wallet-transaction-copy">
                        <strong>
                            <?php echo esc_html( self::transaction_label( $type ) ); ?>
                        </strong>

                        <small>
                            <?php
                            echo esc_html(
                                self::format_datetime(
                                    (string) $transaction->created_at
                                )
                            );
                            ?>
                        </small>

                        <?php if ( ! empty( $transaction->description ) ) : ?>
                            <small>
                                <?php echo esc_html( (string) $transaction->description ); ?>
                            </small>
                        <?php endif; ?>
                    </span>

                    <span class="gfcb-wallet-transaction-amount">
                        <?php echo $direction === 'credit' ? '+' : '-'; ?>
                        <?php echo esc_html( self::format_money( (float) $transaction->amount ) ); ?>
                        <small>تومان</small>
                    </span>
                </article>
            <?php endforeach; ?>
        </div>

        <?php echo self::pagination( 'gfcb_wallet_tx_page', $page, $total_pages ); ?>
        <?php

        return (string) ob_get_clean();
    }

    private static function balance_card(
        string $label,
        float $amount,
        string $icon,
        string $tone
    ): string {
        return sprintf(
            '<article class="gfcb-wallet-balance-card is-%1$s">'
                . '<span class="dashicons %2$s"></span>'
                . '<div><small>%3$s</small><strong>%4$s</strong><em>تومان</em></div>'
                . '</article>',
            esc_attr( $tone ),
            esc_attr( $icon ),
            esc_html( $label ),
            esc_html( self::format_money( $amount ) )
        );
    }

    private static function pagination(
        string $key,
        int $page,
        int $total_pages
    ): string {
        if ( $total_pages <= 1 ) {
            return '';
        }

        $html = '<nav class="gfcb-account-pagination">';

        for ( $number = 1; $number <= $total_pages; $number++ ) {
            $url = GFCB_Account_Shortcode::account_url(
                'wallet',
                [
                    $key => $number,
                ]
            );

            $html .= '<a class="'
                . ( $number === $page ? 'is-active' : '' )
                . '" href="'
                . esc_url( $url )
                . '">'
                . esc_html( number_format_i18n( $number ) )
                . '</a>';
        }

        return $html . '</nav>';
    }

    private static function transaction_label(
        string $type
    ): string {
        $labels = [
            GFCB_Wallet::TYPE_CHARGE          => 'شارژ کیف پول',
            GFCB_Wallet::TYPE_ORDER_HOLD      => 'رزرو مبلغ سفارش',
            GFCB_Wallet::TYPE_ORDER_PAYMENT   => 'پرداخت سفارش',
            GFCB_Wallet::TYPE_ORDER_RELEASE   => 'آزادسازی مبلغ سفارش',
            GFCB_Wallet::TYPE_ORDER_REFUND    => 'بازگشت وجه سفارش',
            GFCB_Wallet::TYPE_ADMIN_CREDIT    => 'افزایش موجودی توسط مدیر',
            GFCB_Wallet::TYPE_ADMIN_DEBIT     => 'کاهش موجودی توسط مدیر',
            GFCB_Wallet::TYPE_BONUS           => 'اعتبار هدیه',
            GFCB_Wallet::TYPE_WITHDRAWAL_HOLD => 'رزرو مبلغ برداشت',
            GFCB_Wallet::TYPE_WITHDRAWAL_PAID => 'پرداخت برداشت',
            GFCB_Wallet::TYPE_WITHDRAWAL_BACK => 'بازگشت مبلغ برداشت',
            GFCB_Wallet::TYPE_RESCHEDULE_PAYMENT => 'پرداخت اختلاف تغییر زمان',
            GFCB_Wallet::TYPE_RESCHEDULE_REFUND  => 'بازگشت اختلاف تغییر زمان',
        ];

        return $labels[ $type ]
            ?? $type;
    }

    private static function normalize_amount(
        $amount
    ): float {
        return GFCB_Wallet::parse_user_amount(
            $amount
        );
    }

    private static function withdrawal_form_request_id(
        bool $fresh = false
    ): string {
        static $request_id = null;

        if ( $fresh ) {
            $request_id = wp_generate_uuid4();
        }

        if ( $request_id !== null ) {
            return $request_id;
        }

        if (
            strtoupper(
                (string) (
                    $_SERVER['REQUEST_METHOD']
                    ?? ''
                )
            ) === 'POST'
        ) {
            $raw = $_POST[
                'gfcb_withdraw_request_id'
            ] ?? null;

            if ( ! is_string( $raw ) ) {
                $request_id = '';
            } else {
                $candidate = strtolower(
                    trim(
                        wp_unslash(
                            $raw
                        )
                    )
                );

                $request_id = (
                    function_exists(
                        'wp_is_uuid'
                    )
                    && wp_is_uuid(
                        $candidate,
                        4
                    )
                )
                    ? $candidate
                    : '';
            }
        } else {
            $request_id = wp_generate_uuid4();
        }

        return $request_id;
    }

    private static function format_money(
        float $amount
    ): string {
        return number_format_i18n(
            round( $amount )
        );
    }

    private static function format_datetime(
        string $datetime
    ): string {
        return class_exists(
            'GFCB_Account_Date'
        )
            ? GFCB_Account_Date::datetime(
                $datetime
            )
            : $datetime;
    }

    private static function mask_iban(
        string $iban
    ): string {
        if ( strlen( $iban ) < 10 ) {
            return '***';
        }

        return substr( $iban, 0, 6 )
            . str_repeat(
                '*',
                max(
                    4,
                    strlen( $iban ) - 10
                )
            )
            . substr( $iban, -4 );
    }

    private static function notice(
        string $message,
        string $type
    ): string {
        return sprintf(
            '<div class="gfcb-account-notice is-%1$s">%2$s</div>',
            esc_attr( $type ),
            esc_html( $message )
        );
    }
}