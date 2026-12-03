<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * تنظیمات و قواعد پایه شیوه تأیید سفارش‌ها.
 *
 * در این مرحله این کلاس فقط مسئول تنظیمات است و هنوز
 * به چرخه پرداخت یا موجودی متصل نشده است.
 */
class GFCB_Approval {

    const OPTION = 'gfcb_approval_settings';

    const MODE_AUTO   = 'auto';
    const MODE_MANUAL = 'manual';
    const MODE_INHERIT = 'inherit';

    const DEADLINE_NOTIFY_ONLY = 'notify_only';

    /**
     * ثبت handlerهای مربوط به تنظیمات Approval.
     */
    public static function init(): void {
        add_action(
            'admin_post_gfcb_save_approval_settings',
            [
                __CLASS__,
                'handle_save_settings',
            ]
        );
    }

    /**
     * تنظیمات پیش‌فرض شیوه تأیید.
     */
    public static function defaults(): array {
        return [
            'default_mode'             => self::MODE_AUTO,
            'manual_deadline_minutes'  => 1440,
            'deadline_action'          => self::DEADLINE_NOTIFY_ONLY,
            'require_rejection_reason' => 1,
            'notify_customer_pending'  => 1,
        ];
    }

    /**
     * خواندن تنظیمات ذخیره‌شده همراه با اعمال پیش‌فرض‌ها.
     */
    public static function settings(): array {
        $saved = get_option(
            self::OPTION,
            []
        );

        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        $settings = array_merge(
            self::defaults(),
            $saved
        );

        $settings['default_mode'] = self::sanitize_mode(
            (string) $settings['default_mode'],
            false
        );

        $settings['manual_deadline_minutes'] = self::sanitize_deadline(
            $settings['manual_deadline_minutes']
        );

        $settings['deadline_action'] = self::DEADLINE_NOTIFY_ONLY;

        $settings['require_rejection_reason'] = ! empty(
            $settings['require_rejection_reason']
        ) ? 1 : 0;

        $settings['notify_customer_pending'] = ! empty(
            $settings['notify_customer_pending']
        ) ? 1 : 0;

        return $settings;
    }

    /**
     * حالت پیش‌فرض سراسری.
     */
    public static function default_mode(): string {
        $settings = self::settings();

        return $settings['default_mode'];
    }

    /**
     * تعیین حالت نهایی برای یک تقویم.
     *
     * ترتیب اولویت:
     * 1. تنظیم اختصاصی تقویم
     * 2. تنظیم سراسری
     * 3. auto
     */
    public static function resolve_mode(
        ?int $calendar_id = null
    ): string {
        if (
            $calendar_id
            && class_exists( 'GFCB_DB' )
        ) {
            $extra = GFCB_DB::get_extra_settings(
                $calendar_id
            );

            $calendar_mode = self::sanitize_mode(
                (string) ( $extra['approval_mode'] ?? self::MODE_INHERIT ),
                true
            );

            if ( $calendar_mode !== self::MODE_INHERIT ) {
                return $calendar_mode;
            }
        }

        return self::default_mode();
    }

    /**
     * آماده‌سازی snapshot تنظیمات تأیید برای سفارش جدید.
     *
     * در فاز اتصال workflow، خروجی این متد هنگام ایجاد سفارش
     * روی خود رزرو ذخیره خواهد شد.
     */
    public static function snapshot(
        int $calendar_id
    ): array {
        $settings = self::settings();

        return [
            'approval_mode'             => self::resolve_mode( $calendar_id ),
            'manual_deadline_minutes'   => (int) $settings['manual_deadline_minutes'],
            'require_rejection_reason'  => (int) $settings['require_rejection_reason'],
            'notify_customer_pending'   => (int) $settings['notify_customer_pending'],
        ];
    }

    /**
     * پاک‌سازی مقدار mode.
     */
    public static function sanitize_mode(
        string $mode,
        bool $allow_inherit = false
    ): string {
        $allowed = [
            self::MODE_AUTO,
            self::MODE_MANUAL,
        ];

        if ( $allow_inherit ) {
            $allowed[] = self::MODE_INHERIT;
        }

        return in_array(
            $mode,
            $allowed,
            true
        )
            ? $mode
            : ( $allow_inherit
                ? self::MODE_INHERIT
                : self::MODE_AUTO
            );
    }

    /**
     * محدودکردن مهلت بررسی مدیر.
     *
     * حداقل: 15 دقیقه
     * حداکثر: 30 روز
     */
    private static function sanitize_deadline(
        $minutes
    ): int {
        $minutes = absint( $minutes );

        if ( $minutes < 15 ) {
            return 15;
        }

        return min(
            $minutes,
            43200
        );
    }

    /**
     * رندر تب تنظیمات شیوه تأیید.
     */
    public static function render_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die(
                'دسترسی مجاز نیست.',
                'خطای دسترسی',
                [
                    'response' => 403,
                ]
            );
        }

        $settings = self::settings();

        $saved = ! empty( $_GET['gfcb_saved'] );
        ?>
        <div class="gfcb-panel gfcb-approval-settings">
            <div class="gfcb-panel-head">
                <div class="gfcb-panel-head-icon">✓</div>

                <div class="gfcb-panel-head-text">
                    <h2>شیوه تأیید سفارش‌ها</h2>

                    <p>
                        تعیین کنید سفارش‌ها پس از پرداخت موفق به‌صورت خودکار
                        تأیید شوند یا برای بررسی مدیر در انتظار بمانند.
                    </p>
                </div>
            </div>

            <?php if ( $saved ) : ?>
                <div class="notice notice-success is-dismissible inline">
                    <p>تنظیمات شیوه تأیید سفارش‌ها ذخیره شد.</p>
                </div>
            <?php endif; ?>

            <form
                method="post"
                action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
            >
                <?php
                wp_nonce_field(
                    'gfcb_save_approval_settings',
                    'gfcb_approval_nonce'
                );
                ?>

                <input
                    type="hidden"
                    name="action"
                    value="gfcb_save_approval_settings"
                >

                <div class="gfcb-panel-card">
                    <h3 class="gfcb-panel-section-title">
                        شیوه پیش‌فرض تأیید
                    </h3>

                    <p class="description">
                        این تنظیم روی سفارش‌های جدید اعمال می‌شود. در مراحل بعد
                        امکان انتخاب حالت اختصاصی برای هر تقویم نیز اضافه خواهد شد.
                    </p>

                    <fieldset>
                        <p>
                            <label>
                                <input
                                    type="radio"
                                    name="default_mode"
                                    value="<?php echo esc_attr( self::MODE_AUTO ); ?>"
                                    <?php checked(
                                        $settings['default_mode'],
                                        self::MODE_AUTO
                                    ); ?>
                                >

                                <strong>ثبت و تأیید خودکار</strong>
                            </label>
                        </p>

                        <p class="description">
                            پس از پرداخت موفق و ثبت موفق موجودی با منطق فعلی افزونه،
                            سفارش به‌صورت خودکار تأیید می‌شود.
                        </p>

                        <p>
                            <label>
                                <input
                                    type="radio"
                                    name="default_mode"
                                    value="<?php echo esc_attr( self::MODE_MANUAL ); ?>"
                                    <?php checked(
                                        $settings['default_mode'],
                                        self::MODE_MANUAL
                                    ); ?>
                                >

                                <strong>تأیید سفارش توسط مدیر</strong>
                            </label>
                        </p>

                        <p class="description">
                            پس از پرداخت موفق، موجودی با همان منطق فعلی افزونه ثبت
                            می‌شود؛ اما سفارش تا بررسی مدیر در انتظار تأیید باقی می‌ماند.
                        </p>
                    </fieldset>
                </div>

                <div class="gfcb-panel-card">
                    <h3 class="gfcb-panel-section-title">
                        تنظیمات حالت تأیید مدیر
                    </h3>

                    <table
                        class="form-table gfcb-panel-form-table"
                        role="presentation"
                    >
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <label for="gfcb-manual-deadline">
                                        مهلت بررسی مدیر
                                    </label>
                                </th>

                                <td>
                                    <input
                                        type="number"
                                        id="gfcb-manual-deadline"
                                        name="manual_deadline_minutes"
                                        min="15"
                                        max="43200"
                                        step="15"
                                        value="<?php echo esc_attr(
                                            (int) $settings['manual_deadline_minutes']
                                        ); ?>"
                                    >

                                    <span>دقیقه</span>

                                    <p class="description">
                                        این مقدار فعلاً برای زیرساخت SLA ذخیره می‌شود.
                                        در این مرحله سفارش به‌صورت خودکار تأیید یا رد
                                        نخواهد شد.
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    رفتار پایان مهلت
                                </th>

                                <td>
                                    <label>
                                        <input
                                            type="radio"
                                            checked
                                            disabled
                                        >

                                        فقط هشدار به مدیر
                                    </label>

                                    <input
                                        type="hidden"
                                        name="deadline_action"
                                        value="<?php echo esc_attr(
                                            self::DEADLINE_NOTIFY_ONLY
                                        ); ?>"
                                    >

                                    <p class="description">
                                        پایان مهلت هیچ تصمیم خودکاری برای سفارش ایجاد
                                        نمی‌کند و فقط برای مدیر هشدار ثبت خواهد شد.
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    دلیل رد سفارش
                                </th>

                                <td>
                                    <label>
                                        <input
                                            type="checkbox"
                                            name="require_rejection_reason"
                                            value="1"
                                            <?php checked(
                                                ! empty(
                                                    $settings['require_rejection_reason']
                                                )
                                            ); ?>
                                        >

                                        ثبت دلیل هنگام رد سفارش الزامی باشد
                                    </label>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    اطلاع مشتری
                                </th>

                                <td>
                                    <label>
                                        <input
                                            type="checkbox"
                                            name="notify_customer_pending"
                                            value="1"
                                            <?php checked(
                                                ! empty(
                                                    $settings['notify_customer_pending']
                                                )
                                            ); ?>
                                        >

                                        پس از پرداخت موفق و ورود به انتظار تأیید،
                                        مشتری مطلع شود
                                    </label>

                                    <p class="description">
                                        ارسال واقعی پیام در فاز بازطراحی سیستم
                                        اطلاع‌رسانی فعال خواهد شد.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="gfcb-panel-actions">
                    <?php
                    submit_button(
                        'ذخیره تنظیمات',
                        'primary',
                        'submit',
                        false,
                        [
                            'class' => 'gfcb-btn-primary',
                        ]
                    );
                    ?>
                </div>
            </form>
        </div>
        <?php
    }

    /**
     * ذخیره تنظیمات سراسری Approval.
     */
    public static function handle_save_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die(
                'دسترسی مجاز نیست.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }

        check_admin_referer(
            'gfcb_save_approval_settings',
            'gfcb_approval_nonce'
        );

        $settings = [
            'default_mode' => self::sanitize_mode(
                sanitize_key(
                    wp_unslash(
                        $_POST['default_mode'] ?? self::MODE_AUTO
                    )
                ),
                false
            ),

            'manual_deadline_minutes' => self::sanitize_deadline(
                $_POST['manual_deadline_minutes'] ?? 1440
            ),

            'deadline_action' => self::DEADLINE_NOTIFY_ONLY,

            'require_rejection_reason' => ! empty(
                $_POST['require_rejection_reason']
            ) ? 1 : 0,

            'notify_customer_pending' => ! empty(
                $_POST['notify_customer_pending']
            ) ? 1 : 0,
        ];

        $updated = update_option(
            self::OPTION,
            $settings,
            false
        );

        /*
         * update_option در صورت یکسان‌بودن مقدار قبلی false برمی‌گرداند.
         * بنابراین false در اینجا الزاماً به معنی خطای ذخیره نیست.
         */
        $stored = get_option(
            self::OPTION,
            []
        );

        if (
            ! is_array( $stored )
            || array_diff_assoc( $settings, $stored )
        ) {
            wp_die(
                'ذخیره تنظیمات شیوه تأیید ناموفق بود.',
                'خطای ذخیره تنظیمات',
                [
                    'response'  => 500,
                    'back_link' => true,
                ]
            );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'       => 'gfcb-config',
                    'tab'        => 'approval',
                    'gfcb_saved' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );

        exit;
    }
}