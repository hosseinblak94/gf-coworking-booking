<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * هسته‌ی اطلاع‌رسانی سفارش.
 *
 * معماری:
 *  - event_defs(): منبع واحد رویدادها و متن‌های پیش‌فرض (ایمیل + پیامک).
 *  - Hookهای gfcb_order_* از GFCB_Order فقط رویداد را در صف ثبت می‌کنند.
 *  - ارسال واقعی فقط توسط GFCB_Notification_Queue انجام می‌شود.
 *
 * پیامک همیشه با الگو/پترن ارسال می‌شود (sms_pattern_id + sms_pattern_vars).
 */
class GFCB_Notify {

    const DEFAULT_REMINDER_HOUR = 12;
    const OPTION = 'gfcb_notify_settings';

    /* ============================================================
       تعریف واحد رویدادها + پیش‌فرض‌ها
       ============================================================ */

    /** برچسب فارسی رویدادها. */
    public static function event_labels(): array {
        return [
            'success'          => 'رزرو موفق',
            'failed'           => 'رزرو ناموفق / انصراف',
            'refund_needed'    => 'موفق ولی نیازمند بازگشت وجه',
            'refund_done'      => 'بازپرداخت انجام شد',
            'request_reviewed' => 'نتیجه‌ی درخواست لغو/تغییر',
            'reminder'         => 'یادآوری رزرو',
        ];
    }
    
    /**
     * برچسب رویدادهای فعال سفارش.
     */
    public static function workflow_event_labels(): array {
        return [
            'payment_success'         => 'پرداخت موفق',
            'payment_failed'          => 'پرداخت ناموفق',
            'refund_needed'           => 'نیازمند بازپرداخت',
            'approval_pending'        => 'پرداخت شده، در انتظار تأیید',
            'approval_approved'       => 'سفارش تأیید شد',
            'approval_rejected'       => 'سفارش تأیید نشد',
            'reservation_reminder'    => 'یادآوری رزرو',
            'reservation_rescheduled' => 'زمان رزرو تغییر کرد',
            'reservation_cancelled'   => 'رزرو لغو شد',
            'customer_request_created'=> 'درخواست مشتری ثبت شد',
            'customer_request_reviewed'=> 'درخواست مشتری بررسی شد',
            'reschedule_adjustment_settled'
                => 'اختلاف مبلغ تغییر رزرو تسویه شد',
        ];
    }
    
    /**
     * گروه‌بندی رویدادهای Workflow برای رابط تنظیمات.
     */
    public static function workflow_event_groups(
        string $mode = ''
    ): array {
        if ( $mode !== '' ) {
            $mode = GFCB_Order_Status::sanitize_mode(
                $mode
            );
        }

        if ( $mode === GFCB_Order_Status::MODE_AUTO ) {
            $payment_events = [
                'payment_success',
                'payment_failed',
                'refund_needed',
            ];
        } elseif ( $mode === GFCB_Order_Status::MODE_MANUAL ) {
            $payment_events = [
                'approval_pending',
                'approval_approved',
                'approval_rejected',
                'payment_failed',
                'refund_needed',
            ];
        } else {
            $payment_events = [
                'payment_success',
                'approval_pending',
                'approval_approved',
                'approval_rejected',
                'payment_failed',
                'refund_needed',
            ];
        }

        return [
            'order_payment' => [
                'label' => 'پرداخت و تأیید سفارش',
                'events' => $payment_events,
            ],
            'reservation' => [
                'label' => 'رویدادهای مشترک رزرو',
                'events' => [
                    'reservation_reminder',
                    'reservation_cancelled',
                    'reservation_rescheduled',
                    'reschedule_adjustment_settled',
                ],
            ],
        ];
    }

    /**
     * eventهای Workflow که معادل معنایی مستقیم در سیستم قدیمی دارند.
     */
    private static function workflow_legacy_event_map(): array {
        return [
            'approval_approved'        => 'success',
            'payment_failed'           => 'failed',
            'customer_request_reviewed'=> 'request_reviewed',
            'reservation_reminder'     => 'reminder',
        ];
    }

    /**
     * منبع واحد تمام قالب‌های قدیمی و Workflow جدید.
     */
    public static function event_defs(): array {
        return array_merge(
            self::workflow_event_defs(),
            self::legacy_event_defs()
        );
    }

    /**
     * قالب‌های پیش‌فرض eventهای Workflow جدید.
     */
    private static function workflow_event_defs(): array {
        $track = "\nمشاهده و پیگیری: {reservations_link}";

        $definition = static function (
            string $email_subject,
            string $email_body,
            string $sms_help,
            string $sms_vars
        ): array {
            return [
                'email_subject' => $email_subject,
                'email_body'    => $email_body,
                'sms_help'      => $sms_help,
                'sms_vars'      => $sms_vars,
            ];
        };


       return [
            'payment_success' => [
                'customer' => $definition(
                    'پرداخت موفق — {calendar}',
                    "سلام {name} عزیز،\n\nپرداخت سفارش شما با موفقیت انجام شد.\nشماره رزرو: {booking_number}\nمبلغ: {amount} {currency}\nکد پیگیری: {tracking_code}" . $track,
                    "پرداخت شما موفق بود.\nشماره رزرو: {0}\nکد پیگیری: {1}",
                    '{booking_number};{tracking_code}'
                ),

                'calendar_admin' => $definition(
                    'پرداخت موفق سفارش — {calendar}',
                    "پرداخت سفارش #{booking_number} در {calendar} موفق بود.\nنام مشتری: {name}\nموبایل: {mobile}\nمبلغ: {amount} {currency}",
                    "پرداخت موفق در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),


            ],

            'payment_failed' => [
                'customer' => $definition(
                    'نتیجه پرداخت سفارش — {calendar}',
                    "سلام {name} عزیز،\n\nپرداخت سفارش تکمیل نشد.\n{payment_failure_summary}\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}" . $track,
                    "پرداخت سفارش تکمیل نشد.\nنتیجه و امکان پرداخت را در حساب کاربری بررسی کنید.\nکد پیگیری: {0}",
                    '{tracking_code}'
                ),

                'calendar_admin' => $definition(
                    'پرداخت ناموفق — {calendar}',
                    "پرداخت سفارش #{booking_number} در {calendar} تکمیل نشد.\nوضعیت سفارش: {status}\n{payment_failure_summary}\nنام مشتری: {name}\nموبایل: {mobile}",
                    "تلاش پرداخت در {0} موفق نبود.\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),
            ],

            'approval_pending' => [
                'customer' => $definition(
                    'پرداخت شده، در انتظار تأیید — {calendar}',
                    "سلام {name} عزیز،\n\nپرداخت سفارش شما ثبت شد و سفارش در انتظار تأیید مدیر است.\nتأیید نهایی هنوز انجام نشده و نتیجه بررسی اطلاع‌رسانی می‌شود.\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}" . $track,
                    "پرداخت سفارش {0} ثبت شد.\nسفارش در انتظار تایید مدیر است.",
                    '{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'سفارش پرداخت‌شده نیازمند بررسی — {calendar}',
                    "پرداخت سفارش #{booking_number} ثبت شد و تأیید یا رد مدیر لازم است.\nنام مشتری: {name}\nموبایل: {mobile}\nمبلغ سفارش: {amount} {currency}",
                    "سفارش پرداخت‌شده در {0} نیازمند بررسی است.\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),
            ],

            'approval_approved' => [
                'customer' => $definition(
                    'سفارش شما تأیید شد — {calendar}',
                    "سلام {name} عزیز،\n\nسفارش شما بررسی و تأیید شد.\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}\nتوضیح مدیر: {rejection_reason}" . $track,
                    "سفارش شما تایید شد.\nشماره رزرو: {0}",
                    '{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'سفارش تأیید شد — {calendar}',
                    "سفارش #{booking_number} در {calendar} تأیید شد.\nنام مشتری: {name}\nبررسی در: {decided_at}",
                    "سفارش تایید شد در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

            ],

            'approval_rejected' => [
                'customer' => $definition(
                    'سفارش شما تأیید نشد — {calendar}',
                    "سلام {name} عزیز،\n\nسفارش شما پس از بررسی تأیید نشد.\nدلیل: {rejection_reason}\nمبلغ بازگشتی به کیف پول: {refunded_amount} {currency}.\nشماره رزرو: {booking_number}" . $track,
                    "سفارش شما تایید نشد.\nشماره رزرو: {0}",
                    '{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'سفارش رد شد — {calendar}',
                    "سفارش #{booking_number} در {calendar} رد شد.\nمبلغ بازگشتی به کیف پول: {refunded_amount} {currency}\nنام مشتری: {name}\nدلیل: {rejection_reason}",
                    "سفارش رد شد در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

            ],

            'reservation_reminder' => [
                'customer' => $definition(
                    'یادآوری رزرو شما — {calendar}',
                    "سلام {name} عزیز،\n\nاین پیام یادآوری رزرو شماست.\nوضعیت فعلی: {status}\nشماره رزرو: {booking_number}\nتقویم: {calendar}\nزمان رزرو: {reservation_units}\nکد پیگیری: {tracking_code}" . $track,
                    "یادآوری رزرو در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'یادآوری رزرو — {calendar}',
                    "رزرو #{booking_number} در {calendar} نزدیک است.\nنام مشتری: {name}\nموبایل: {mobile}",
                    "رزرو نزدیک در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

            ],
            
            'reservation_rescheduled' => [
                'customer' => $definition(
                    'زمان رزرو شما تغییر کرد — {calendar}',
                    "سلام {name} عزیز،\n\nتاریخ یا ساعت رزرو شما تغییر کرد.\nزمان جدید: {reservation_units}\n{adjustment_summary}\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}" . $track,
                    "زمان رزرو شما تغییر کرد.\nزمان جدید: {0}\nشماره رزرو: {1}",
                    '{reservation_units};{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'تغییر زمان رزرو — {calendar}',
                    "زمان سفارش #{booking_number} در {calendar} تغییر کرد.\nمشتری: {name}\nزمان جدید: {reservation_units}\n{adjustment_summary}\nموبایل: {mobile}",
                    "زمان رزرو در {0} تغییر کرد.\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

            ],

            'reservation_cancelled' => [
                'customer' => $definition(
                    'رزرو شما لغو شد — {calendar}',
                    "سلام {name} عزیز،\n\nرزرو شما لغو شد.\nشماره رزرو: {booking_number}\n{refund_summary}\nتوضیحات: {rejection_reason}" . $track,
                    "سفارش {0} لغو شد.\n{1}",
                    '{booking_number};{refund_summary}'
                ),

                'calendar_admin' => $definition(
                    'رزرو لغو شد — {calendar}',
                    "رزرو #{booking_number} در {calendar} لغو شد.\nنام مشتری: {name}\nموبایل: {mobile}\n{refund_summary}",
                    "رزرو لغو شد در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),
            ],

            'customer_request_created' => [
                'customer' => $definition(
                    'درخواست شما ثبت شد — {calendar}',
                    "سلام {name} عزیز،\n\nدرخواست لغو یا تغییر شما ثبت شد و در انتظار بررسی است.\nشماره رزرو: {booking_number}" . $track,
                    "درخواست شما ثبت شد.\nشماره رزرو: {0}",
                    '{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'درخواست جدید مشتری — {calendar}',
                    "مشتری برای سفارش #{booking_number} درخواست لغو یا تغییر ثبت کرده است.\nنام مشتری: {name}\nموبایل: {mobile}",
                    "درخواست جدید در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

            ],

            'customer_request_reviewed' => [
                'customer' => $definition(
                    'نتیجه درخواست شما — {calendar}',
                    "سلام {name} عزیز،\n\nدرخواست لغو یا تغییر سفارش شما بررسی شد.\nپاسخ مدیر: {request_admin_reply}\nشماره رزرو: {booking_number}" . $track,
                    "درخواست شما بررسی شد.\nشماره رزرو: {0}",
                    '{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'درخواست مشتری بررسی شد — {calendar}',
                    "درخواست مشتری برای سفارش #{booking_number} بررسی شد.\nنام مشتری: {name}",
                    "درخواست بررسی شد در {0}\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

            ],

            'reschedule_adjustment_settled' => [
                'customer' => $definition(
                    'تسویه اختلاف مبلغ تغییر رزرو — {calendar}',
                    "سلام {name} عزیز،\n\nاختلاف مبلغ تغییر زمان رزرو شما تسویه شد.\n{adjustment_summary}\nزمان جدید: {reservation_units}\nشماره رزرو: {booking_number}" . $track,
                    "اختلاف مبلغ تغییر رزرو تسویه شد.\nمبلغ: {0}\nشماره رزرو: {1}",
                    '{adjustment_amount};{booking_number}'
                ),

                'calendar_admin' => $definition(
                    'تسویه اختلاف تغییر رزرو — {calendar}',
                    "اختلاف مبلغ سفارش #{booking_number} تسویه شد.\n{adjustment_summary}\nمشتری: {name}",
                    "اختلاف مبلغ سفارش {0} تسویه شد.\nشماره رزرو: {1}",
                    '{calendar};{booking_number}'
                ),

            ],
        ];
    }

    /**
     * پیش‌فرض قالب‌ها برای هر رویداد و هر مخاطب.
     * ساختار: [ event => [ audience => [ email_subject, email_body, sms_help, sms_vars ] ] ]
     * audience: customer | calendar_admin | global_admin
     */
    private static function legacy_event_defs(): array {
        $track = "\nمشاهده و پیگیری: {reservations_link}";

        return [
            'success' => [
                'customer' => [
                    'email_subject' => 'تأیید رزرو شما — {calendar}',
                    'email_body'    => "سلام {name} عزیز،\n\nرزرو شما با موفقیت ثبت و تأیید شد.\n\nشماره رزرو: {booking_number}\nتقویم: {calendar}\nمبلغ: {amount} {currency}\nکد پیگیری: {tracking_code}" . $track . "\n\nبا تشکر.",
                    'sms_help'      => "رزرو شما تایید شد.\nشماره رزرو: {0}\nکد پیگیری: {1}",
                    'sms_vars'      => '{booking_number};{tracking_code}',
                ],
                'calendar_admin' => [
                    'email_subject' => 'رزرو موفق — {calendar}',
                    'email_body'    => "یک سفارش از {calendar} با موفقیت پرداخت شد.\n\nنام مشتری: {name}\nایمیل: {email}\nموبایل: {mobile}\nشماره رزرو: {booking_number}\nمبلغ: {amount} {currency}\nکد پیگیری: {tracking_code}",
                    'sms_help'      => "رزرو موفق در {0}\nشماره رزرو: {1}",
                    'sms_vars'      => '{calendar};{booking_number}',
                ],

            ],

            'failed' => [
                'customer' => [
                    'email_subject' => 'پرداخت ناموفق — {calendar}',
                    'email_body'    => "سلام {name} عزیز،\n\nپرداخت رزرو شما ناموفق بود یا لغو شد. در صورت تمایل می‌توانید دوباره تلاش کنید." . $track . "\n\nکد پیگیری: {tracking_code}",
                    'sms_help'      => "پرداخت رزرو شما ناموفق بود.\nکد پیگیری: {0}",
                    'sms_vars'      => '{tracking_code}',
                ],
                'calendar_admin' => [
                    'email_subject' => 'پرداخت ناموفق — {calendar}',
                    'email_body'    => "پرداخت رزرو #{booking_number} در {calendar} ناموفق بود.\nنام مشتری: {name}\nموبایل: {mobile}",
                    'sms_help'      => "پرداخت ناموفق در {0}\nشماره رزرو: {1}",
                    'sms_vars'      => '{calendar};{booking_number}',
                ],

            ],

            'refund_needed' => [
                'customer' => [
                    'email_subject' => 'رزرو نهایی نشد؛ بازگشت وجه ثبت شد — {calendar}',
                    'email_body' => "سلام {name} عزیز،\n\nرزرو نهایی نشد؛ علت می‌تواند نبود ظرفیت یا دریافت پرداخت پس از بسته‌شدن سفارش باشد.\nبازگشت وجه دریافتی به کیف پول ثبت شد و اعتبار اختصاصی، در صورت وجود، جداگانه تعیین تکلیف شد.\nمبلغ ثبت‌شده بازگشت نقدی: {refunded_amount} {currency}\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}" . $track,
                    'sms_help' => "رزرو نهایی نشد. بازگشت وجه یا اعتبار در حساب کاربری ثبت شد.\nکد پیگیری: {0}",
                    'sms_vars' => '{tracking_code}',
                ],
                'calendar_admin' => [
                    'email_subject' => 'بازپرداخت رزرو نهایی‌نشده — #{booking_number}',
                    'email_body' => "رزرو #{booking_number} در {calendar} نهایی نشد و بازگشت وجه دریافتی ثبت شد.\nنام مشتری: {name}\nموبایل: {mobile}\nمبلغ ثبت‌شده بازگشت نقدی: {refunded_amount} {currency}\nکد پیگیری: {tracking_code}",
                    'sms_help' => "بازگشت وجه رزرو نهایی‌نشده ثبت شد.\nتقویم: {0}\nشماره رزرو: {1}",
                    'sms_vars' => '{calendar};{booking_number}',
                ],
            ],

            'refund_done' => [
                'customer' => [
                    'email_subject' => 'بازگشت وجه رزرو شما — {calendar}',
                    'email_body'    => "سلام {name} عزیز،\n\nمبلغ {amount} {currency} بابت رزرو شما با موفقیت به شما بازگردانده شد.\n\nشماره رزرو: {booking_number}\nکد پیگیری: {tracking_code}" . $track . "\n\nبا تشکر.",
                    'sms_help'      => "مبلغ {0} برای شما برگشت داده شد.\nشماره رزرو: {1}",
                    'sms_vars'      => '{amount};{booking_number}',
                ],
                'calendar_admin' => [
                    'email_subject' => 'بازپرداخت انجام شد — رزرو #{booking_number}',
                    'email_body'    => "بازپرداخت رزرو #{booking_number} در {calendar} انجام شد.\nنام مشتری: {name}\nمبلغ: {amount} {currency}",
                    'sms_help'      => "بازپرداخت انجام شد در {0}\nشماره رزرو: {1}",
                    'sms_vars'      => '{calendar};{booking_number}',
                ],

            ],


            'request_reviewed' => [
                'customer' => [
                    'email_subject' => 'درخواست لغو/تغییر سفارش — {calendar}',
                    'email_body'    => "به درخواست شما جواب داده شد.\nمشاهده درخواست: {reservations_link}\n\nشماره رزرو: {booking_number}\nتقویم: {calendar}\nمبلغ: {amount} {currency}\nکد پیگیری: {tracking_code}\n\nبا تشکر.",
                    'sms_help'      => "به درخواست لغو/تغییر شما پاسخ داده شد.\nشماره رزرو: {0}\nکد پیگیری: {1}",
                    'sms_vars'      => '{booking_number};{tracking_code}',
                ],
                'calendar_admin' => [
                    'email_subject' => 'درخواست لغو/تغییر بررسی شد — رزرو #{booking_number}',
                    'email_body'    => "درخواست لغو/تغییر رزرو #{booking_number} در {calendar} بررسی شد.\nنام مشتری: {name}\nموبایل: {mobile}",
                    'sms_help'      => "درخواست لغو/تغییر بررسی شد در {0}\nشماره رزرو: {1}",
                    'sms_vars'      => '{calendar};{booking_number}',
                ],

            ],

            'reminder' => [
                'customer' => [
                    'email_subject' => 'یادآوری رزرو شما — {calendar}',
                    'email_body'    => "سلام {name} عزیز،\n\nاین پیام، یادآوری رزرو نزدیک شماست.\n\nشماره رزرو: {booking_number}\nتقویم: {calendar}\nکد پیگیری: {tracking_code}" . $track . "\n\nمنتظر حضور شما هستیم.",
                    'sms_help'      => "یادآوری رزرو شما در {0}\nشماره رزرو: {1}\nکد پیگیری: {2}",
                    'sms_vars'      => '{calendar};{booking_number};{tracking_code}',
                ],
            ],
        ];
    }

    

    /* ============================================================
       راه‌اندازی و رویدادها
       ============================================================ */
       
    public static function init(): void {
        add_action( 'gfcb_order_confirmed', [ __CLASS__, 'on_order_confirmed' ], 10, 2 );
        add_action( 'gfcb_order_awaiting_review', [ __CLASS__, 'on_order_awaiting_review' ], 10, 1 );
        add_action( 'gfcb_order_rejected', [ __CLASS__, 'on_order_rejected' ], 10, 1 );
        add_action( 'gfcb_order_cancelled', [ __CLASS__, 'on_order_cancelled' ], 10, 1 );

        add_action(
            'gfcb_order_late_payment_refunded',
            [ __CLASS__, 'on_late_payment_refunded' ],
            10,
            3
        );
        add_action( 'gfcb_order_failed', [ __CLASS__, 'on_order_failed' ], 10, 1 );

    }


    /**
     * تأیید خودکار پس از پرداخت یا تأیید مدیر در تقویم دستی.
     */
    public static function on_order_confirmed(
        int $reservation_id,
        bool $by_admin = false
    ): void {
        self::enqueue_workflow_event_logged(
            $reservation_id,
            $by_admin ? 'approval_approved' : 'payment_success',
            $by_admin ? 'approval-approved' : 'payment-success'
        );
    }

    /**
     * پرداخت موفق سفارش تقویم دستی؛ سفارش منتظر بررسی مدیر است.
     */
    public static function on_order_awaiting_review(
        int $reservation_id
    ): void {
        self::enqueue_workflow_event_logged(
            $reservation_id,
            'approval_pending',
            'approval-pending'
        );
    }

    public static function on_order_rejected(
        int $reservation_id
    ): void {
        self::enqueue_workflow_event_logged(
            $reservation_id,
            'approval_rejected',
            'approval-rejected'
        );
    }

    public static function on_order_cancelled(
        int $reservation_id
    ): void {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return;
        }

        if (
            empty( $reservation->paid_at )
            && (float) $reservation->refunded_amount <= 0
        ) {
            $event = 'payment_failed';
            $reference = 'payment-closed';
        } elseif ( (int) $reservation->decided_by === 0 ) {
            $event = 'refund_needed';
            $reference = 'capacity-refunded';
        } else {
            $event = 'reservation_cancelled';
            $reference = 'reservation-cancelled';
        }

        self::enqueue_workflow_event_logged(
            $reservation_id,
            $event,
            $reference
        );
    }

    public static function on_late_payment_refunded(
        int $reservation_id,
        string $reason,
        float $refunded
    ): void {
        if ( $refunded <= 0 ) {
            return;
        }

        self::enqueue_workflow_event_logged(
            $reservation_id,
            'refund_needed',
            'late-refund-' . hash( 'sha256', $reason )
        );
    }

    /**
     * سازگاری هوک قدیمی؛ اعلان از وضعیت فعلی سفارش تعیین می‌شود.
     */
    public static function on_order_failed(
        int $reservation_id
    ): void {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return;
        }

        if (
            (string) $reservation->status
            === GFCB_Order_Status::FAILED
        ) {
            self::enqueue_workflow_event_logged(
                $reservation_id,
                'payment_failed',
                'payment-failed'
            );

            return;
        }

        if (
            in_array(
                (string) $reservation->status,
                [
                    GFCB_Order_Status::CANCELLED,
                    GFCB_Order_Status::EXPIRED,
                ],
                true
            )
        ) {
            self::on_order_cancelled(
                $reservation_id
            );
        }
    }



    private static function enqueue_workflow_event_logged(
        int $reservation_id,
        string $event,
        string $reference
    ): void {
        $result = self::enqueue_workflow_event(
            $reservation_id,
            $event,
            $reference
        );

        if ( is_wp_error( $result ) ) {
            GFCB_Logger::error(
                'notify',
                'ثبت اطلاع‌رسانی سفارش در صف ناموفق بود.',
                [
                    'reservation_id' => $reservation_id,
                    'event'          => $event,
                    'error_code'     => $result->get_error_code(),
                ]
            );
        }
    }

    /**
     * تنظیمات اطلاع‌رسانی هر تقویم برای یک رویداد.
     * ذخیره در extra_settings['notify_v2'][$event] = [ 'customer'=>[...], 'calendar_admin'=>[...] ]
     */
    public static function calendar_event_cfg( int $calendar_id, string $event ): array {
        $extra = class_exists( 'GFCB_DB' )
            ? GFCB_DB::get_extra_settings( $calendar_id )
            : [];

        $notify_settings = is_array(
            $extra['notify_v2'] ?? null
        )
            ? $extra['notify_v2']
            : [];

        $has_direct_settings = array_key_exists(
            $event,
            $notify_settings
        );

        $saved = (
            $has_direct_settings
            && is_array( $notify_settings[ $event ] )
        )
            ? $notify_settings[ $event ]
            : [];

        /*
         * تا پیش از migration رابط تنظیمات، eventهای هم‌معنی
         * از تنظیمات event قدیمی استفاده می‌کنند.
         */
        if ( ! $has_direct_settings ) {
            $legacy_map   = self::workflow_legacy_event_map();
            $legacy_event = (string) (
                $legacy_map[ $event ] ?? ''
            );

            if (
                $legacy_event !== ''
                && is_array(
                    $notify_settings[ $legacy_event ] ?? null
                )
            ) {
                $saved = $notify_settings[ $legacy_event ];
            }
        }

        $defs = self::event_defs();
        $def  = $defs[ $event ] ?? [];

        $out = [];
        foreach ( [ 'customer', 'calendar_admin' ] as $aud ) {
            $s = is_array( $saved[ $aud ] ?? null ) ? $saved[ $aud ] : [];
            $d = $def[ $aud ] ?? [];
            $email_enabled = ! empty( $s['email_enabled'] ) ? 1 : 0;
            $sms_enabled   = ! empty( $s['sms_enabled'] ) ? 1 : 0;

            $out[ $aud ] = [
                'enabled'          => ( ! empty( $s['enabled'] ) || $email_enabled || $sms_enabled ) ? 1 : 0,
                'email_enabled'    => $email_enabled,
                'sms_enabled'      => $sms_enabled,
                'email_subject'    => ( $s['email_subject'] ?? '' ) !== '' ? $s['email_subject'] : ( $d['email_subject'] ?? '' ),
                'email_body'       => ( $s['email_body'] ?? '' ) !== '' ? $s['email_body'] : ( $d['email_body'] ?? '' ),
                'sms_pattern_id'   => (string) ( $s['sms_pattern_id'] ?? '' ),
                'sms_pattern_vars' => ( $s['sms_pattern_vars'] ?? '' ) !== '' ? $s['sms_pattern_vars'] : ( $d['sms_vars'] ?? '' ),
            ];
            if ( $event === 'payment_failed' ) {
                $out[ $aud ]['email_subject'] = str_replace(
                    'پرداخت ناموفق و لغو سفارش',
                    'نتیجه پرداخت سفارش',
                    (string) $out[ $aud ]['email_subject']
                );

                $out[ $aud ]['email_body'] = str_replace(
                    [
                        "پرداخت این سفارش تکمیل نشد یا مهلت پرداخت پایان یافت و سفارش لغو شد.\nبرای رزرو مجدد، سفارش تازه‌ای ثبت کنید.",
                        'این سفارش لغو شده است؛ برای رزرو جدید اقدام کنید.',
                        'در صورت تمایل می‌توانید دوباره برای پرداخت اقدام کنید.',
                        'در صورت تمایل می‌توانید دوباره تلاش کنید.',
                    ],
                    '{payment_failure_summary}',
                    (string) $out[ $aud ]['email_body']
                );

                if (
                    strpos(
                        (string) $out[ $aud ]['email_body'],
                        '{payment_failure_summary}'
                    ) === false
                ) {
                    $out[ $aud ]['email_body'] =
                        "{payment_failure_summary}\n\n"
                        . (string) $out[ $aud ]['email_body'];
                }
            }

            if ( $event === 'refund_needed' ) {
                $out[ $aud ]['email_body'] = str_replace(
                    [
                        'پرداخت شما موفق بود اما متأسفانه ظرفیت همان لحظه تکمیل شد.',
                        'مبلغ پرداختی طی ۷۲ ساعت بازگردانده می‌شود.',
                        'اما ظرفیت تکمیل شده بود و نیازمند بازگشت وجه است.',
                        'مبلغ: {amount} {currency}',
                    ],
                    [
                        'پرداخت دریافت شد، اما رزرو نهایی نشد.',
                        'بازگشت وجه دریافتی به کیف پول ثبت شد.',
                        'اما رزرو نهایی نشد و بازگشت وجه به کیف پول ثبت شد.',
                        'مبلغ ثبت‌شده بازگشت نقدی: {refunded_amount} {currency}',
                    ],
                    (string) $out[ $aud ]['email_body']
                );
            }

            $out[ $aud ]['email_body'] = str_replace(
                [
                    'سفارش #{booking_number}',
                    'رزرو #{booking_number}',
                ],
                [
                    'سفارش {booking_number}',
                    'رزرو {booking_number}',
                ],
                (string) $out[ $aud ]['email_body']
            );

            if (
                $event === 'reservation_reminder'
                && $aud === 'customer'
            ) {
                $out[ $aud ]['email_body'] = str_replace(
                    'این پیام یادآوری رزرو تأییدشده شماست.',
                    "این پیام یادآوری رزرو شماست.\nوضعیت فعلی: {status}",
                    (string) $out[ $aud ]['email_body']
                );

                if (
                    strpos(
                        (string) $out[ $aud ]['email_body'],
                        '{reservation_units}'
                    ) === false
                ) {
                    $out[ $aud ]['email_body'] .=
                        "\nزمان رزرو: {reservation_units}";
                }
            }

            if ( $aud === 'calendar_admin' ) {
                $contacts = self::settings();
                $out[ $aud ]['email'] = (string) $contacts['admin_email'];
                $out[ $aud ]['mobile'] = (string) $contacts['admin_mobile'];
            }
        }
        return $out;
    }

    

    /**
     * افزودن یک event جدید Workflow به صف اطلاع‌رسانی.
     *
     * این متد فقط queue می‌کند و هیچ ارسال مستقیمی ندارد.
     *
     * reference برای تفکیک occurrenceها استفاده می‌شود؛
     * برای مثال transaction_id یا refund_id.
     *
     * @return array|WP_Error
     */
    public static function enqueue_workflow_event(
        int $reservation_id,
        string $event,
        string $reference = '',
        array $token_overrides = []
    ) {
        if ( $reservation_id <= 0 ) {
            return new WP_Error(
                'invalid_notify_reservation_id',
                'شناسه سفارش برای اطلاع‌رسانی معتبر نیست.'
            );
        }

        $event = sanitize_key(
            $event
        );

        if (
            ! array_key_exists(
                $event,
                self::workflow_event_labels()
            )
        ) {
            return new WP_Error(
                'invalid_workflow_notification_event',
                'رویداد Workflow برای اطلاع‌رسانی معتبر نیست.'
            );
        }

        if (
            ! class_exists( 'GFCB_Notification_Queue' )
        ) {
            return new WP_Error(
                'notification_queue_unavailable',
                'صف اطلاع‌رسانی در دسترس نیست.'
            );
        }

        if (
            ! in_array(
                $event,
                GFCB_Notification_Queue::allowed_events(),
                true
            )
        ) {
            return new WP_Error(
                'notification_event_not_supported_by_queue',
                'رویداد موردنظر توسط صف اطلاع‌رسانی پشتیبانی نمی‌شود.'
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'notify_reservation_not_found',
                'سفارش مرتبط با اطلاع‌رسانی یافت نشد.'
            );
        }

        $reference = sanitize_text_field(
            $reference
        );

        if (
            $event === 'reservation_reminder'
            && $reference !== 'reminder-' . (string) $reservation->reminder_cycle
        ) {
            return new WP_Error(
                'stale_reminder_cycle',
                'چرخه یادآوری سفارش تغییر کرده است.'
            );
        }

        $tokens = self::tokens(
            $reservation
        );

        foreach (
            $token_overrides
            as $token_key => $token_value
        ) {
            if (
                ! is_string( $token_key )
                || ! preg_match(
                    '/^\{[a-z0-9_:.-]+\}$/i',
                    $token_key
                )
                || (
                    ! is_scalar( $token_value )
                    && $token_value !== null
                )
            ) {
                continue;
            }

            $tokens[ $token_key ] = $token_value !== null
                ? (string) $token_value
                : '';
        }

        $definitions = self::event_defs();
        $event_definitions = is_array(
            $definitions[ $event ] ?? null
        )
            ? $definitions[ $event ]
            : [];

        $result = [
            'event'          => $event,
            'reservation_id' => $reservation_id,
            'queued'         => [],
            'errors'         => [],
            'skipped'        => [],
        ];

        /*
         * مشتری و مدیر مالی تقویم.
         */
        $calendar_config = self::calendar_event_cfg(
            (int) $reservation->calendar_id,
            $event
        );

        $customer_config = is_array(
            $calendar_config['customer'] ?? null
        )
            ? $calendar_config['customer']
            : [];

        $customer_result = self::enqueue_workflow_audience(
            $reservation,
            $event,
            GFCB_Notification_Queue::AUDIENCE_CUSTOMER,
            $customer_config,
            [
                'email' => self::customer_email_for_notification(
                    $reservation
                ),

                'mobile' => self::customer_mobile_for_notification(
                    $reservation
                ),
            ],
            is_array(
                $event_definitions['customer'] ?? null
            )
                ? $event_definitions['customer']
                : [],
            $tokens,
            $reference
        );

        self::merge_enqueue_result(
            $result,
            $customer_result
        );

        $calendar_admin_config = is_array(
            $calendar_config['calendar_admin'] ?? null
        )
            ? $calendar_config['calendar_admin']
            : [];

        $calendar_admin_result = self::enqueue_workflow_audience(
            $reservation,
            $event,
            GFCB_Notification_Queue::AUDIENCE_CALENDAR_ADMIN,
            $calendar_admin_config,
            [
                'email' => (string) (
                    $calendar_admin_config['email'] ?? ''
                ),

                'mobile' => (string) (
                    $calendar_admin_config['mobile'] ?? ''
                ),
            ],
            is_array(
                $event_definitions['calendar_admin'] ?? null
            )
                ? $event_definitions['calendar_admin']
                : [],
            $tokens,
            $reference
        );

        self::merge_enqueue_result(
            $result,
            $calendar_admin_result
        );



        /*
         * ارسال سفارش باید فوری باشد، نه وابسته به اجرای بعدی WP-Cron.
         * Queue همچنان منبع حقیقت است؛ فقط بعد از enqueue، همان لحظه
         * یک batch پردازش می‌شود. Retryهای بعدی همچنان با cron انجام می‌شوند.
         */
        if (
            $event !== 'reservation_reminder'
            && ! empty( $result['queued'] )
            && class_exists( 'GFCB_Notification_Queue' )
            && method_exists(
                'GFCB_Notification_Queue',
                'process'
            )
        ) {
            GFCB_Notification_Queue::process();
        }

        return $result;

    }
    
    /**
     * queue کردن کانال‌های فعال یک مخاطب.
     */
    private static function enqueue_workflow_audience(
        object $reservation,
        string $event,
        string $audience,
        array $config,
        array $destinations,
        array $definition,
        array $tokens,
        string $reference
    ): array {
        $result = [
            'queued'  => [],
            'errors'  => [],
            'skipped' => [],
        ];

        if ( empty( $config['enabled'] ) ) {
            $result['skipped'][] = [
                'audience' => $audience,
                'reason'   => 'audience-disabled',
            ];

            return $result;
        }

        if (
            in_array(
                $audience,
                [ 'calendar_admin', 'global_admin' ],
                true
            )
        ) {
            $admin_order_url = self::reservations_url(
                $reservation,
                true
            );

            $tokens['{reservations_url}'] = $admin_order_url;
            $tokens['{reservations_link}'] = $admin_order_url;
        }

        /*
         * ایمیل.
         */
        if ( ! empty( $config['email_enabled'] ) ) {
            $email_recipients = self::split_recipients(
                (string) ( $destinations['email'] ?? '' )
            );

            $email_recipients = array_values(
                array_filter(
                    $email_recipients,
                    'is_email'
                )
            );

            if ( empty( $email_recipients ) ) {
                $result['errors'][] = [
                    'audience' => $audience,
                    'channel'  => GFCB_Notification_Queue::CHANNEL_EMAIL,
                    'error'    => 'no-valid-email',
                ];
                if ( class_exists( 'GFCB_Logger' ) ) {
                    GFCB_Logger::warning(
                        'email',
                        'ایمیل به صف اضافه نشد؛ گیرنده معتبر نیست.',
                        [
                            'reservation_id' => (int) $reservation->id,
                            'event'          => $event,
                            'audience'       => $audience,
                        ]
                    );
                }
            } else {
                $subject = trim(
                    self::render(
                        (string) (
                            $config['email_subject']
                            ?? $definition['email_subject']
                            ?? ''
                        ),
                        $tokens
                    )
                );

                $message = trim(
                    self::render(
                        (string) (
                            $config['email_body']
                            ?? $definition['email_body']
                            ?? ''
                        ),
                        $tokens
                    )
                );

                if ( $subject === '' ) {
                    $subject = 'اطلاع‌رسانی سفارش';
                }

                if ( $message === '' ) {
                    $result['errors'][] = [
                        'audience' => $audience,
                        'channel'  => GFCB_Notification_Queue::CHANNEL_EMAIL,
                        'error'    => 'empty-email-message',
                    ];
                } else {
                    foreach ( $email_recipients as $recipient ) {
                        $idempotency_key = GFCB_Notification_Queue::make_idempotency_key(
                            (int) $reservation->id,
                            $event,
                            $audience,
                            GFCB_Notification_Queue::CHANNEL_EMAIL,
                            $recipient,
                            $reference
                        );

                        $queue_result = GFCB_Notification_Queue::enqueue(
                            $event,
                            $audience,
                            GFCB_Notification_Queue::CHANNEL_EMAIL,
                            $recipient,
                            $message,
                            [
                                'reservation_id' => (int) $reservation->id,
                                'subject'        => $subject,
                                'idempotency_key'=> $idempotency_key,

                                'payload' => [
                                    'reference' => $reference,
                                ],
                            ]
                        );

                        if ( is_wp_error( $queue_result ) ) {
                            $result['errors'][] = [
                                'audience' => $audience,
                                'channel'  => GFCB_Notification_Queue::CHANNEL_EMAIL,
                                'error'    => $queue_result->get_error_message(),
                            ];
                        } else {
                            $result['queued'][] = [
                                'queue_id' => (int) $queue_result,
                                'audience' => $audience,
                                'channel'  => GFCB_Notification_Queue::CHANNEL_EMAIL,
                            ];
                        }
                    }
                }
            }
        } else {
            $result['skipped'][] = [
                'audience' => $audience,
                'channel'  => GFCB_Notification_Queue::CHANNEL_EMAIL,
                'reason'   => 'email-disabled',
            ];
        }

        /*
         * پیامک pattern.
         */
        if ( ! empty( $config['sms_enabled'] ) ) {
            $mobile_recipients = self::split_recipients(
                (string) ( $destinations['mobile'] ?? '' )
            );

            $pattern_id = trim(
                (string) (
                    $config['sms_pattern_id'] ?? ''
                )
            );

            $pattern_vars = self::render(
                (string) (
                    $config['sms_pattern_vars']
                    ?? $definition['sms_vars']
                    ?? ''
                ),
                $tokens
            );

            $sms_snapshot = trim(
                self::render(
                    (string) (
                        $definition['sms_help']
                        ?? self::workflow_event_labels()[ $event ]
                        ?? 'اطلاع‌رسانی سفارش'
                    ),
                    $tokens
                )
            );

            if ( $pattern_id === '' ) {
                $result['errors'][] = [
                    'audience' => $audience,
                    'channel'  => GFCB_Notification_Queue::CHANNEL_SMS,
                    'error'    => 'missing-pattern-id',
                ];
                if ( class_exists( 'GFCB_Logger' ) ) {
                    GFCB_Logger::warning(
                        'sms',
                        'پیامک به صف اضافه نشد؛ شناسه الگو تنظیم نشده است.',
                        [
                            'reservation_id' => (int) $reservation->id,
                            'event'          => $event,
                            'audience'       => $audience,
                        ]
                    );
                }
            } elseif ( empty( $mobile_recipients ) ) {
                $result['errors'][] = [
                    'audience' => $audience,
                    'channel'  => GFCB_Notification_Queue::CHANNEL_SMS,
                    'error'    => 'missing-mobile',
                ];
                if ( class_exists( 'GFCB_Logger' ) ) {
                    GFCB_Logger::warning(
                        'sms',
                        'پیامک به صف اضافه نشد؛ شماره موبایل گیرنده پیدا نشد.',
                        [
                            'reservation_id' => (int) $reservation->id,
                            'event'          => $event,
                            'audience'       => $audience,
                        ]
                    );
                }
            } else {
                foreach ( $mobile_recipients as $recipient ) {
                    $idempotency_key = GFCB_Notification_Queue::make_idempotency_key(
                        (int) $reservation->id,
                        $event,
                        $audience,
                        GFCB_Notification_Queue::CHANNEL_SMS,
                        $recipient,
                        $reference
                    );

                    $queue_result = GFCB_Notification_Queue::enqueue(
                        $event,
                        $audience,
                        GFCB_Notification_Queue::CHANNEL_SMS,
                        $recipient,
                        $sms_snapshot !== ''
                            ? $sms_snapshot
                            : 'اطلاع‌رسانی سفارش',
                        [
                            'reservation_id' => (int) $reservation->id,
                            'idempotency_key'=> $idempotency_key,

                            'payload' => [
                                'pattern_id'   => $pattern_id,
                                'pattern_vars' => $pattern_vars,
                                'reference'    => $reference,
                            ],
                        ]
                    );

                    if ( is_wp_error( $queue_result ) ) {
                        $result['errors'][] = [
                            'audience' => $audience,
                            'channel'  => GFCB_Notification_Queue::CHANNEL_SMS,
                            'error'    => $queue_result->get_error_message(),
                        ];
                    } else {
                        $result['queued'][] = [
                            'queue_id' => (int) $queue_result,
                            'audience' => $audience,
                            'channel'  => GFCB_Notification_Queue::CHANNEL_SMS,
                        ];
                    }
                }
            }
        } else {
            $result['skipped'][] = [
                'audience' => $audience,
                'channel'  => GFCB_Notification_Queue::CHANNEL_SMS,
                'reason'   => 'sms-disabled',
            ];
        }

        return $result;
    }
    
    private static function merge_enqueue_result(
        array &$target,
        array $source
    ): void {
        foreach (
            [
                'queued',
                'errors',
                'skipped',
            ] as $key
        ) {
            if (
                ! empty( $source[ $key ] )
                && is_array( $source[ $key ] )
            ) {
                $target[ $key ] = array_merge(
                    $target[ $key ],
                    $source[ $key ]
                );
            }
        }
    }



    /* ============================================================
       تنظیمات مدیرکل
       ============================================================ */

    public static function settings(): array {
        $contacts = self::default_settings();
        $saved = get_option( self::OPTION, [] );
        $saved = is_array( $saved ) ? $saved : [];

        foreach ( $contacts as $key => $default ) {
            if (
                array_key_exists( $key, $saved )
                && is_string( $saved[ $key ] )
            ) {
                $contacts[ $key ] = $saved[ $key ];
            }
        }

        return $contacts;
    }

    public static function default_settings(): array {
        return [
            'admin_email'  => '',
            'admin_mobile' => '',
        ];
    }

    /* ============================================================
       merge tags و رندر (منبع واحد)
       ============================================================ */

    public static function base_tags(): array {
        return [
            '{name}'           => 'نام کامل مشتری',
            '{first_name}'     => 'نام',
            '{last_name}'      => 'نام خانوادگی',
            '{email}'          => 'ایمیل',
            '{mobile}'         => 'موبایل',
            '{reservation_id}' => 'شناسه رزرو',
            '{booking_number}' => 'شماره رزرو',
            '{tracking_code}'  => 'کد پیگیری',
            '{ref_id}'         => 'کد مرجع پرداخت',
            '{calendar}'          => 'نام تقویم',
            '{reservation_units}'    => 'تاریخ‌ها و ساعت‌های رزرو',
            '{adjustment_summary}'   => 'خلاصه تسویه اختلاف مبلغ',
            '{adjustment_type}'      => 'نوع تسویه اختلاف مبلغ',
            '{adjustment_amount}'    => 'مبلغ اختلاف',
            '{adjustment_method}'    => 'روش تسویه اختلاف',
            '{adjustment_reference}' => 'کد پیگیری تسویه اختلاف',
            '{amount}'               => 'مبلغ',
            '{currency}'             => 'واحد پول',
            '{status}'               => 'وضعیت سفارش',
            '{decided_at}'           => 'زمان تصمیم مدیر',
            '{rejection_reason}'     => 'توضیح یا دلیل تصمیم مدیر',
            '{refunded_amount}'      => 'مبلغ بازگشتی به کیف پول',
            '{refund_summary}'       => 'نتیجه بازپرداخت سفارش',
            '{payment_failure_summary}' => 'راهنمای وضعیت پرداخت و امکان تلاش مجدد',
            '{request_admin_reply}'  => 'پاسخ مدیر به درخواست مشتری',
            '{reservations_link}'    => 'لینک پیگیری رزرو',
        ];
    }
    
    private static function reservation_units_token(
        object $reservation
    ): string {
        $items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        $calendar = class_exists( 'GFCB_DB' )
            ? GFCB_DB::get_calendar(
                (int) $reservation->calendar_id
            )
            : null;

        $calendar_type = sanitize_key(
            (string) (
                $calendar->type
                ?? ''
            )
        );

        $lines = [];

        if (
            $calendar_type === 'hourly'
            && ! empty( $items['slots'] )
            && is_array( $items['slots'] )
        ) {
            foreach ( $items['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                $gdate = sanitize_text_field(
                    (string) (
                        $slot['gdate']
                        ?? ''
                    )
                );

                $time = sanitize_text_field(
                    (string) (
                        $slot['slot']
                        ?? ''
                    )
                );

                if ( $gdate === '' || $time === '' ) {
                    continue;
                }

                $lines[] = self::jalali_date_label(
                    $gdate
                )
                    . ' ساعت '
                    . substr(
                        $time,
                        0,
                        5
                    );
            }

        } else {
            $source_key = (
                $calendar_type === 'weekly'
                || $calendar_type === 'monthly'
            )
                ? 'anchors'
                : 'dates';

            foreach (
                is_array(
                    $items[ $source_key ]
                    ?? null
                )
                    ? $items[ $source_key ]
                    : []
                as $date
            ) {
                $date = sanitize_text_field(
                    (string) $date
                );

                if ( $date !== '' ) {
                    $lines[] = self::jalali_date_label(
                        $date
                    );
                }
            }
        }

        return ! empty( $lines )
            ? implode(
                '، ',
                $lines
            )
            : 'ثبت نشده';
    }

    private static function jalali_date_label(
        string $gdate
    ): string {
        if (
            ! preg_match(
                '/^(\d{4})-(\d{2})-(\d{2})$/',
                $gdate,
                $matches
            )
            || ! class_exists(
                'GFCB_Jalali'
            )
        ) {
            return $gdate;
        }

        [
            $jy,
            $jm,
            $jd,
        ] = GFCB_Jalali::gregorian_to_jalali(
            (int) $matches[1],
            (int) $matches[2],
            (int) $matches[3]
        );

        return str_replace(
            [
                '0',
                '1',
                '2',
                '3',
                '4',
                '5',
                '6',
                '7',
                '8',
                '9',
            ],
            [
                '۰',
                '۱',
                '۲',
                '۳',
                '۴',
                '۵',
                '۶',
                '۷',
                '۸',
                '۹',
            ],
            sprintf(
                '%04d/%02d/%02d',
                $jy,
                $jm,
                $jd
            )
        );
    }

    private static function payment_failure_summary(
        object $reservation
    ): string {
        $status = (string) (
            $reservation->status ?? ''
        );

        if ( $status === GFCB_Order_Status::FAILED ) {
            if (
                GFCB_Order::can_retry_payment(
                    $reservation
                )
            ) {
                return 'پرداخت مجدد فقط از جزئیات سفارش، در صورت موجودی و تا پایان مهلت ۱۵ دقیقه‌ای از زمان ایجاد همین سفارش مجاز است. تلاش مجدد مهلت را تمدید نمی‌کند.';
            }

            if (
                GFCB_Order::payment_deadline_passed(
                    $reservation
                )
            ) {
                return 'مهلت ۱۵ دقیقه‌ای پرداخت پایان یافته و پرداخت مجدد مجاز نیست. وضعیت نهایی را در جزئیات سفارش بررسی کنید.';
            }

            return 'رسید یا وضعیت پرداخت نیازمند بررسی است؛ پرداخت مجدد تا تعیین تکلیف در دسترس نیست.';
        }

        if ( $status === GFCB_Order_Status::REJECTED ) {
            return 'سفارش پس از بررسی مدیر تأیید نشد و امکان پرداخت مجدد این سفارش وجود ندارد.';
        }

        if (
            in_array(
                $status,
                [
                    GFCB_Order_Status::CANCELLED,
                    GFCB_Order_Status::EXPIRED,
                ],
                true
            )
        ) {
            return 'این سفارش لغو شده است و امکان پرداخت مجدد ندارد. برای رزرو جدید، سفارش تازه‌ای ثبت کنید.';
        }

        if ( $status === GFCB_Order_Status::PENDING ) {
            return 'یک تلاش پرداخت برای این سفارش در جریان است یا نتیجه آن در حال بررسی است؛ پرداخت مجدد در این وضعیت در دسترس نیست.';
        }

        return 'وضعیت فعلی سفارش: '
            . GFCB_Order_Status::label( $status )
            . '. پرداخت مجدد در این وضعیت مجاز نیست.';
    }

    public static function tokens( object $rsv ): array {
        $cd = is_array( $rsv->customer_data ?? null )
            ? $rsv->customer_data
            : [];

        $user_id = absint(
            $rsv->user_id ?? 0
        );

        $user = $user_id > 0
            ? get_userdata( $user_id )
            : false;

        if ( $user ) {
            $first = sanitize_text_field(
                (string) get_user_meta(
                    $user_id,
                    'first_name',
                    true
                )
            );

            $last = sanitize_text_field(
                (string) get_user_meta(
                    $user_id,
                    'last_name',
                    true
                )
            );

            $name = trim(
                $first . ' ' . $last
            );

            if ( $name === '' ) {
                $name = sanitize_text_field(
                    (string) $user->display_name
                );
            }
        } else {
            $first = sanitize_text_field(
                is_string( $cd['first_name'] ?? null )
                    ? $cd['first_name']
                    : ''
            );

            $last = sanitize_text_field(
                is_string( $cd['last_name'] ?? null )
                    ? $cd['last_name']
                    : ''
            );

            $name = trim(
                $first . ' ' . $last
            );
        }

        if ( $name === '' ) {
            $name = 'مشتری';
        }

        $cal    = class_exists( 'GFCB_DB' ) ? GFCB_DB::get_calendar( (int) $rsv->calendar_id ) : null;
        $ref_id = self::latest_ref_id( (int) $rsv->id );
        $track_url = self::reservations_url( $rsv );

        $request = class_exists(
            'GFCB_Order_Requests'
        )
            ? GFCB_Order_Requests::view_for_reservation(
                (int) $rsv->id
            )
            : [];

        $financial = class_exists(
            'GFCB_Order_Financials'
        )
            ? GFCB_Order_Financials::breakdown(
                $rsv
            )
            : [];

        $tokens = [
            '{name}'              => $name,
            '{first_name}'        => $first,
            '{last_name}'         => $last,
            '{email}' => self::customer_email_for_notification(
                $rsv
            ),
            '{mobile}' => self::customer_mobile_for_notification(
                $rsv
            ),
            '{reservation_id}'    => (string) $rsv->id,
            '{booking_number}'    => (string) ( $rsv->booking_number ?: ( '#' . $rsv->id ) ),
            '{tracking_code}'     => (string) ( $rsv->tracking_code ?: $ref_id ),
            '{ref_id}'            => $ref_id,
            '{calendar}' => $cal->name
                ?? ( '#' . $rsv->calendar_id ),

            '{reservation_units}' => self::reservation_units_token(
                $rsv
            ),

            /*
             * این مقادیر در جریان Commit تغییر رزرو با Token Override
             * پر می‌شوند. مقدار پیش‌فرض خالی مانع باقی‌ماندن Tag خام
             * در ایمیل می‌شود.
             */
            '{adjustment_summary}'   => '',
            '{adjustment_type}'      => '',
            '{adjustment_amount}'    => '',
            '{adjustment_method}'    => '',
            '{adjustment_reference}' => '',

            '{amount}' => number_format(
                (float) $rsv->amount
            ),
            '{currency}' => $rsv->currency === 'IRR'
                ? 'ریال'
                : 'تومان',

            '{subtotal}' => number_format(
                (float) (
                    $financial['subtotal'] ?? 0
                )
            ),

            '{fields_total}' => number_format(
                (float) (
                    $financial['fields_total'] ?? 0
                )
            ),

            '{fields_tax_amount}' => number_format(
                (float) (
                    $financial['fields_tax_amount'] ?? 0
                )
            ),

            '{addons_total}' => number_format(
                (float) (
                    $financial['addons_total'] ?? 0
                )
            ),

            '{discount_total}' => number_format(
                (float) (
                    $financial['standard_discount'] ?? 0
                )
            ),

            '{credit_discount_total}' => number_format(
                (float) (
                    $financial['credit_discount_total'] ?? 0
                )
            ),

            '{tax_total}' => number_format(
                (float) (
                    $financial['tax_total'] ?? 0
                )
            ),

            '{wallet_paid_total}' => number_format(
                (float) (
                    $financial['wallet_paid_total'] ?? 0
                )
            ),

            '{gateway_payable_total}' => number_format(
                (float) (
                    $financial['gateway_payable_total'] ?? 0
                )
            ),

            '{refund_amount}' => number_format(
                (float) (
                    $financial['refund_amount'] ?? 0
                )
            ),

            '{financial_breakdown}' => class_exists(
                'GFCB_Order_Financials'
            )
                ? GFCB_Order_Financials::text_summary(
                    $rsv
                )
                : '',

            '{status}' => GFCB_Order_Status::label(
                (string) $rsv->status
            ),

            '{payment_failure_summary}' => self::payment_failure_summary(
                $rsv
            ),

            '{decided_at}' => (string) (
                $rsv->decided_at ?? ''
            ),

            '{rejection_reason}' => (string) (
                $rsv->decision_note ?? ''
            ),

            '{refunded_amount}' => number_format(
                (float) ( $rsv->refunded_amount ?? 0 )
            ),

            '{refund_summary}' => (float) (
                $rsv->refunded_amount ?? 0
            ) > 0
                ? 'مبلغ '
                    . number_format(
                        (float) $rsv->refunded_amount
                    )
                    . ' '
                    . (
                        (string) $rsv->currency === 'IRR'
                            ? 'ریال'
                            : 'تومان'
                    )
                    . ' به کیف پول شما بازگردانده شد.'
                : (
                    (float) ( $rsv->amount ?? 0 ) > 0
                        ? 'امکان بازپرداخت سفارش بر اساس سیاست لغو تقویم وجود ندارد.'
                        : 'مبلغ نقدی برای بازپرداخت وجود ندارد؛ اعتبار اختصاصی جداگانه تعیین تکلیف می‌شود.'
                ),

            '{request_admin_reply}' => (string) (
                $request['admin_reply'] ?? ''
            ),

            '{reservations_url}'  => $track_url,
            '{reservations_link}' => $track_url,
        ];

        if ( class_exists( 'GFCB_Custom_Fields' ) ) {
            foreach ( GFCB_Custom_Fields::get_for_calendar( (int) $rsv->calendar_id ) as $ff ) {
                $fid  = isset( $ff['field_id'] ) ? (int) $ff['field_id'] : 0;
                $fkey = $ff['key'] ?? '';
                if ( $fkey === '' ) { continue; }
                $raw_val = $cd[ $fkey ] ?? '';
                if ( is_array( $raw_val ) && ( isset( $raw_val['province'] ) || isset( $raw_val['address'] ) ) ) {
                    $ap = [];
                    if ( ! empty( $raw_val['province'] ) ) { $ap[] = $raw_val['province']; }
                    if ( ! empty( $raw_val['city'] ) )     { $ap[] = $raw_val['city']; }
                    if ( ! empty( $raw_val['address'] ) )  { $ap[] = $raw_val['address']; }
                    if ( ! empty( $raw_val['postcode'] ) ) { $ap[] = 'کدپستی ' . $raw_val['postcode']; }
                    $val_str = implode( '، ', $ap );
                } else {
                    $val_str = is_array( $raw_val ) ? implode( '، ', array_map( 'strval', $raw_val ) ) : (string) $raw_val;
                }
                if ( $fid > 0 ) { $tokens[ '{field_' . $fid . '}' ] = $val_str; }
                $tokens[ '{field:' . $fkey . '}' ] = $val_str;
            }
        }
        return $tokens;
    }

    public static function render_tokens( string $tpl, object $rsv ): string {
        return strtr( $tpl, self::tokens( $rsv ) );
    }

    private static function render( string $tpl, array $tokens ): string {
        return strtr( $tpl, $tokens );
    }

    private static function email_headers(): array {
        return GFCB_Email_Template::headers();
    }

    /**
     * سفارش حساب‌دار: شماره مشخصات مالک.
     * سوابق مهمان قدیمی: اطلاعات ثبت‌شده همان سفارش.
     */
    private static function customer_mobile_for_notification(
        object $reservation
    ): string {
        $user_id = absint(
            $reservation->user_id ?? 0
        );

        if ( $user_id > 0 ) {
            return GFCB_User_Identity::notification_contact(
                $user_id,
                'sms'
            );
        }

        $mobile = (string) ( $reservation->customer_mobile ?? '' );

        if ( trim( $mobile ) !== '' ) {
            return $mobile;
        }

        $customer_data = is_array( $reservation->customer_data ?? null )
            ? $reservation->customer_data
            : [];

        if ( empty( $customer_data ) ) {
            return '';
        }

        $extra = class_exists( 'GFCB_DB' )
            ? GFCB_DB::get_extra_settings( (int) $reservation->calendar_id )
            : [];

        $field_map = is_array( $extra['notify_field_map'] ?? null )
            ? $extra['notify_field_map']
            : [];

        $candidate_keys = [];

        if ( ! empty( $field_map['mobile'] ) ) {
            $candidate_keys[] = (string) $field_map['mobile'];
        }

        $candidate_keys = array_merge(
            $candidate_keys,
            [
                'mobile',
                'phone',
                'tel',
                'telephone',
                'customer_mobile',
                'billing_phone',
            ]
        );

        foreach ( array_unique( $candidate_keys ) as $key ) {
            if ( $key === '' || ! array_key_exists( $key, $customer_data ) ) {
                continue;
            }

            $value = $customer_data[ $key ];

            if ( is_array( $value ) ) {
                continue;
            }

            $value = trim( (string) $value );

            if ( $value !== '' ) {
                return $value;
            }
        }

        return '';
    }
    
    /**
     * سفارش حساب‌دار: ایمیل مشخصات مالک.
     * سوابق مهمان قدیمی: اطلاعات ثبت‌شده همان سفارش.
     */
    private static function customer_email_for_notification(
        object $reservation
    ): string {
        $user_id = absint(
            $reservation->user_id ?? 0
        );

        if ( $user_id > 0 ) {
            return GFCB_User_Identity::notification_contact(
                $user_id,
                'email'
            );
        }

        $email = sanitize_email(
            (string) ( $reservation->customer_email ?? '' )
        );

        if ( is_email( $email ) ) {
            return $email;
        }

        $customer_data = is_array( $reservation->customer_data ?? null )
            ? $reservation->customer_data
            : [];

        if ( empty( $customer_data ) ) {
            return '';
        }

        $extra = class_exists( 'GFCB_DB' )
            ? GFCB_DB::get_extra_settings( (int) $reservation->calendar_id )
            : [];

        $field_map = is_array( $extra['notify_field_map'] ?? null )
            ? $extra['notify_field_map']
            : [];

        $candidate_keys = [];

        if ( ! empty( $field_map['email'] ) ) {
            $candidate_keys[] = (string) $field_map['email'];
        }

        $candidate_keys = array_merge(
            $candidate_keys,
            [
                'email',
                'customer_email',
                'billing_email',
            ]
        );

        foreach ( array_unique( $candidate_keys ) as $key ) {
            if (
                $key === ''
                || ! array_key_exists( $key, $customer_data )
            ) {
                continue;
            }

            $value = $customer_data[ $key ];

            if ( is_array( $value ) ) {
                continue;
            }

            $value = sanitize_email(
                trim( (string) $value )
            );

            if ( is_email( $value ) ) {
                return $value;
            }
        }

        return '';
    }

    private static function latest_ref_id( int $rid ): string {
        global $wpdb;
        $ref = $wpdb->get_var( $wpdb->prepare(
            "SELECT ref_id FROM " . GFCB_DB::transactions_table()
            . " WHERE reservation_id = %d AND status = 'verified' ORDER BY id DESC LIMIT 1",
            $rid
        ) );
        return (string) ( $ref ?: '—' );
    }

    public static function reservations_url(
        object $rsv,
        bool $admin = false
    ): string {
        if (
            ! class_exists(
                'GFCB_Account_Shortcode'
            )
        ) {
            return home_url( '/' );
        }

        $reservation_id = absint(
            $rsv->id ?? 0
        );

        if ( $admin && $reservation_id > 0 ) {
            return add_query_arg(
                [
                    'page' => 'gfcb',
                    'view' => $reservation_id,
                ],
                admin_url( 'admin.php' )
            );
        }

        $tracking_code = sanitize_text_field(
            (string) (
                $rsv->tracking_code ?? ''
            )
        );

        $args = $reservation_id > 0
            ? [
                'gfcb_view' => $reservation_id,
            ]
            : [];

        if (
            (int) ( $rsv->user_id ?? 0 ) <= 0
            && $tracking_code !== ''
        ) {
            $args['gfcb_track'] = $tracking_code;
        }

        return GFCB_Account_Shortcode::account_url(
            'reservations',
            $args
        );
    }

    public static function split_recipients( string $raw ): array {
        $parts = preg_split( '/[,\n;]+/', $raw );
        $out   = [];
        foreach ( (array) $parts as $p ) {
            $p = trim( $p );
            if ( $p !== '' ) { $out[] = $p; }
        }
        return array_values( array_unique( $out ) );
    }

    /* ============================================================
       remind_at
       ============================================================ */

    public static function compute_remind_at(
        string $mode,
        array $items
    ): ?string {
        if (
            ! in_array(
                $mode,
                [ 'hourly', 'daily', 'weekly', 'monthly' ],
                true
            )
        ) {
            return null;
        }

        $items_key = $mode === 'hourly'
            ? 'slots'
            : (
                in_array( $mode, [ 'weekly', 'monthly' ], true )
                    ? 'anchors'
                    : 'dates'
            );

        $values = is_array( $items[ $items_key ] ?? null )
            ? $items[ $items_key ]
            : [];

        $timezone = wp_timezone();
        $first_start = null;

        foreach ( $values as $value ) {
            if ( $mode === 'hourly' ) {
                if (
                    ! is_array( $value )
                    || ! is_string( $value['gdate'] ?? null )
                    || ! is_string( $value['slot'] ?? null )
                ) {
                    continue;
                }

                $date = trim( $value['gdate'] );
                $clock = trim( $value['slot'] );

                if ( preg_match( '/^\d{2}:\d{2}$/D', $clock ) ) {
                    $clock .= ':00';
                }
            } else {
                if ( ! is_string( $value ) ) {
                    continue;
                }

                $date = trim( $value );
                $clock = '00:00:00';
            }

            if (
                ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date )
                || ! preg_match( '/^\d{2}:\d{2}:\d{2}$/D', $clock )
            ) {
                continue;
            }

            $raw_start = $date . ' ' . $clock;

            $start = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $raw_start,
                $timezone
            );

            if (
                ! $start
                || $start->format( 'Y-m-d H:i:s' ) !== $raw_start
            ) {
                continue;
            }

            if (
                $first_start === null
                || $start->getTimestamp() < $first_start->getTimestamp()
            ) {
                $first_start = $start;
            }
        }

        if ( $first_start === null ) {
            return null;
        }

        if ( $mode === 'hourly' ) {
            return $first_start
                ->setTimestamp(
                    $first_start->getTimestamp() - HOUR_IN_SECONDS
                )
                ->format( 'Y-m-d H:i:s' );
        }

        return $first_start
            ->modify( '-1 day' )
            ->setTime( self::reminder_hour(), 0, 0 )
            ->format( 'Y-m-d H:i:s' );
    }

    public static function reminder_hour(): int {
        return self::DEFAULT_REMINDER_HOUR;
    }

    /* ============================================================
       تست
       ============================================================ */

    public static function test_email(): array {
        $list = GFCB_Finance_Notifications::admin_email_recipients();
        if ( empty( $list ) ) { return [ 'ok' => false, 'message' => 'ایمیل مدیرکل معتبر نیست.' ]; }
        $ok = wp_mail(
            $list,
            'پیام آزمایشی — افزونه رزرو',
            GFCB_Email_Template::render(
                "این یک پیام آزمایشی از افزونه‌ی رزرو فضای کار است.\nاگر این ایمیل را دریافت کردید، تنظیمات ایمیل و قالب درست است.",
                [ 'subject' => 'پیام آزمایشی — افزونه رزرو' ]
            ),
            self::email_headers()
        );
        return [ 'ok' => (bool) $ok, 'message' => $ok ? ( 'ایمیل آزمایشی به ' . implode( '، ', $list ) . ' ارسال شد.' ) : 'ارسال ایمیل ناموفق بود.' ];
    }

    public static function test_sms(): array {
        $list = GFCB_Finance_Notifications::admin_mobile_recipients();
        if ( empty( $list ) ) { return [ 'ok' => false, 'message' => 'موبایل مدیرکل تنظیم نشده است.' ]; }
        if ( ! class_exists( 'GFCB_SMS' ) ) { return [ 'ok' => false, 'message' => 'ماژول پیامک در دسترس نیست.' ]; }
        $gateway = GFCB_SMS::gateway();
        if ( ! $gateway ) { return [ 'ok' => false, 'message' => 'درگاه پیامک در دسترس نیست.' ]; }
        $sent = 0; $err = '';
        foreach ( $list as $to ) {
            $res = $gateway->send( $to, 'پیام آزمایشی از افزونه رزرو فضای کار.', [ 'target' => 'test' ] );
            if ( ! empty( $res['ok'] ) ) { $sent++; }
            elseif ( $err === '' ) { $err = (string) ( $res['error'] ?? '' ); }
        }
        return [ 'ok' => $sent > 0, 'message' => $sent > 0 ? ( 'پیامک آزمایشی به ' . $sent . ' شماره ارسال شد.' ) : ( 'ارسال پیامک ناموفق بود. ' . $err ) ];
    }

    /* ============================================================
       سازگاری عقب‌رو (برای صفحه‌ی قدیمی تا زمان بازنویسی UI)
       ============================================================ */

    /** @deprecated فقط برای سازگاری؛ در UI جدید استفاده نشود. */
    public static function events(): array { return []; }
}