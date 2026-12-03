<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * تغییر رمز عبور در پنل حساب کاربری.
 */
class GFCB_Account_Security {

    private const NONCE_ACTION = 'gfcb_account_security';

    public static function init(): void {
        /*
         * تغییر موبایل و ایمیل از پنل Security حذف شده است.
         * تغییر رمز از Endpoint موجود gfcb_change_password انجام می‌شود.
         */
    }

    public static function nonce(): string {
        return wp_create_nonce(
            self::NONCE_ACTION
        );
    }

    public static function render(
        int $user_id
    ): string {
        $user_id = absint(
            $user_id
        );

        $user = get_userdata(
            $user_id
        );

        if ( ! $user ) {
            return '<div class="gfcb-account-notice is-error">'
                . esc_html__(
                    'حساب کاربری یافت نشد.',
                    'gfcb'
                )
                . '</div>';
        }

        ob_start();
        ?>
        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'امنیت حساب', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'تغییر رمز عبور', 'gfcb' ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'برای حفظ امنیت حساب، رمز فعلی و رمز جدید را وارد کنید.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>
        </div>

        <div
            class="gfcb-account-security gfcb-account-security-password-only"
            data-gfcb-account-security
        >
            <div
                class="gfcb-account-auth-message"
                data-gfcb-security-message
                role="status"
                aria-live="polite"
                hidden
            ></div>

            <section class="gfcb-account-panel gfcb-account-password-panel">
                <div class="gfcb-account-panel-head">
                    <div>
                        <h2><?php echo esc_html__( 'رمز عبور حساب', 'gfcb' ); ?></h2>

                        <p>
                            <?php
                            echo esc_html__(
                                'پس از تغییر رمز، نشست‌های قبلی حساب باطل می‌شوند.',
                                'gfcb'
                            );
                            ?>
                        </p>
                    </div>

                    <span class="dashicons dashicons-lock"></span>
                </div>

                <form
                    class="gfcb-account-security-form"
                    data-gfcb-security-password-form
                    novalidate
                >
                    <label class="gfcb-account-field">
                        <span><?php echo esc_html__( 'رمز عبور فعلی', 'gfcb' ); ?></span>

                        <input
                            type="password"
                            name="current_pass"
                            autocomplete="current-password"
                            dir="ltr"
                            required
                        >
                    </label>

                    <label class="gfcb-account-field">
                        <span><?php echo esc_html__( 'رمز عبور جدید', 'gfcb' ); ?></span>

                        <input
                            type="password"
                            name="new_pass"
                            autocomplete="new-password"
                            minlength="8"
                            dir="ltr"
                            required
                        >
                    </label>

                    <label class="gfcb-account-field">
                        <span><?php echo esc_html__( 'تکرار رمز عبور جدید', 'gfcb' ); ?></span>

                        <input
                            type="password"
                            name="new_pass_confirm"
                            autocomplete="new-password"
                            minlength="8"
                            dir="ltr"
                            required
                        >
                    </label>

                    <div class="gfcb-account-form-actions">
                        <button
                            type="submit"
                            class="gfcb-account-button gfcb-account-button-primary"
                        >
                            <span class="gfcb-account-button-text">
                                <?php echo esc_html__( 'تغییر رمز عبور', 'gfcb' ); ?>
                            </span>

                            <span
                                class="gfcb-account-button-spinner"
                                aria-hidden="true"
                            ></span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
        <?php

        return (string) ob_get_clean();
    }

}