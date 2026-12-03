<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * صفحه اعلان‌های پنل مشتری.
 */
class GFCB_Account_Notifications {

    private const PAGE_SIZE = 20;

    public static function render(
        int $user_id
    ): string {
        $user_id = absint( $user_id );

        if (
            class_exists( 'GFCB_Account_Settings' )
            && ! GFCB_Account_Settings::module_enabled(
                'notifications'
            )
        ) {
            return '<div class="gfcb-account-notice is-info">'
                . esc_html__(
                    'ماژول اعلان‌ها در حال حاضر غیرفعال است.',
                    'gfcb'
                )
                . '</div>';
        }

        $notice = self::handle_post(
            $user_id
        );

        $page = max(
            1,
            absint(
                $_GET['gfcb_notification_page'] ?? 1
            )
        );

        $offset = (
            $page - 1
        ) * self::PAGE_SIZE;

        $notifications = GFCB_User_Notifications::query(
            $user_id,
            self::PAGE_SIZE,
            $offset
        );

        $total = GFCB_User_Notifications::count(
            $user_id,
            false
        );

        $pages = max(
            1,
            (int) ceil(
                $total / self::PAGE_SIZE
            )
        );

        ob_start();
        ?>
        <?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

        <div class="gfcb-account-page-head">
            <div>
                <span class="gfcb-account-eyebrow">
                    <?php echo esc_html__( 'پیام‌های سیستم', 'gfcb' ); ?>
                </span>

                <h1><?php echo esc_html__( 'اعلان‌ها', 'gfcb' ); ?></h1>

                <p>
                    <?php
                    echo esc_html__(
                        'آخرین پاسخ‌ها و تغییرات مهم حساب خود را مشاهده کنید.',
                        'gfcb'
                    );
                    ?>
                </p>
            </div>

            <?php if ( GFCB_User_Notifications::count( $user_id, true ) > 0 ) : ?>
                <form
                    method="post"
                    action="<?php echo esc_url( GFCB_Account_Shortcode::account_url( 'notifications' ) ); ?>"
                >
                    <?php
                    wp_nonce_field(
                        'gfcb_notifications_mark_all',
                        'gfcb_notifications_nonce'
                    );
                    ?>

                    <input
                        type="hidden"
                        name="gfcb_notification_action"
                        value="mark_all"
                    >

                    <button
                        type="submit"
                        class="gfcb-account-button gfcb-account-button-secondary"
                    >
                        <?php echo esc_html__( 'خواندن همه', 'gfcb' ); ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <section class="gfcb-account-panel">
            <?php if ( empty( $notifications ) ) : ?>
                <div class="gfcb-account-empty">
                    <span class="dashicons dashicons-bell"></span>
                    <p><?php echo esc_html__( 'اعلانی وجود ندارد.', 'gfcb' ); ?></p>
                </div>
            <?php else : ?>
                <div class="gfcb-account-notification-list">
                    <?php foreach ( $notifications as $notification ) : ?>
                        <article class="gfcb-account-notification-item <?php echo (int) $notification->is_read === 0 ? 'is-unread' : ''; ?>">
                            <span class="gfcb-account-notification-icon">
                                <span class="dashicons dashicons-bell"></span>
                            </span>

                            <div class="gfcb-account-notification-copy">
                                <strong><?php echo esc_html( (string) $notification->title ); ?></strong>

                                <p><?php echo esc_html( (string) $notification->message ); ?></p>

                                <time>
                                    <?php
                                    echo esc_html(
                                        self::datetime(
                                            (string) $notification->created_at
                                        )
                                    );
                                    ?>
                                </time>
                            </div>

                            <div class="gfcb-account-notification-actions">
                                <?php if ( ! empty( $notification->action_url ) ) : ?>
                                    <a href="<?php echo esc_url( (string) $notification->action_url ); ?>">
                                        <?php echo esc_html__( 'مشاهده', 'gfcb' ); ?>
                                    </a>
                                <?php endif; ?>

                                <?php if ( (int) $notification->is_read === 0 ) : ?>
                                    <form method="post">
                                        <?php
                                        wp_nonce_field(
                                            'gfcb_notification_read_'
                                                . (int) $notification->id,
                                            'gfcb_notification_nonce'
                                        );
                                        ?>

                                        <input
                                            type="hidden"
                                            name="gfcb_notification_action"
                                            value="read"
                                        >

                                        <input
                                            type="hidden"
                                            name="notification_id"
                                            value="<?php echo esc_attr( (int) $notification->id ); ?>"
                                        >

                                        <button type="submit">
                                            <?php echo esc_html__( 'خوانده شد', 'gfcb' ); ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if ( $pages > 1 ) : ?>
                    <nav class="gfcb-account-pagination">
                        <?php for ( $number = 1; $number <= $pages; $number++ ) : ?>
                            <a
                                class="<?php echo $number === $page ? 'is-active' : ''; ?>"
                                href="<?php
                                echo esc_url(
                                    GFCB_Account_Shortcode::account_url(
                                        'notifications',
                                        [
                                            'gfcb_notification_page' => $number,
                                        ]
                                    )
                                );
                                ?>"
                            >
                                <?php echo esc_html( number_format_i18n( $number ) ); ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php

        return (string) ob_get_clean();
    }

    private static function handle_post(
        int $user_id
    ): string {
        $action = sanitize_key(
            (string) (
                $_POST['gfcb_notification_action'] ?? ''
            )
        );

        if ( $action === '' ) {
            return '';
        }

        if ( $action === 'mark_all' ) {
            if (
                ! isset( $_POST['gfcb_notifications_nonce'] )
                || ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['gfcb_notifications_nonce']
                        )
                    ),
                    'gfcb_notifications_mark_all'
                )
            ) {
                return self::notice(
                    'درخواست نامعتبر است.',
                    'error'
                );
            }

            GFCB_User_Notifications::mark_all_read(
                $user_id
            );

            return self::notice(
                'همه اعلان‌ها خوانده شدند.',
                'success'
            );
        }

        if ( $action === 'read' ) {
            $notification_id = absint(
                $_POST['notification_id'] ?? 0
            );

            if (
                $notification_id <= 0
                || ! isset(
                    $_POST['gfcb_notification_nonce']
                )
                || ! wp_verify_nonce(
                    sanitize_text_field(
                        wp_unslash(
                            $_POST['gfcb_notification_nonce']
                        )
                    ),
                    'gfcb_notification_read_'
                        . $notification_id
                )
            ) {
                return self::notice(
                    'درخواست نامعتبر است.',
                    'error'
                );
            }

            GFCB_User_Notifications::mark_read(
                $notification_id,
                $user_id
            );

            return self::notice(
                'اعلان خوانده شد.',
                'success'
            );
        }

        return '';
    }

    private static function datetime(
        string $value
    ): string {
        return class_exists(
            'GFCB_Account_Date'
        )
            ? GFCB_Account_Date::datetime(
                $value
            )
            : $value;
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