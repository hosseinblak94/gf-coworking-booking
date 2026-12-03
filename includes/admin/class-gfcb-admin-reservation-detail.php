<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GFCB_Admin_Reservation_Detail {

    const PAGE_SLUG = 'gfcb';

    public static function render(
        int $reservation_id
    ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die(
                'شما اجازه مشاهده این سفارش را ندارید.',
                'خطای دسترسی',
                [
                    'response'  => 403,
                    'back_link' => true,
                ]
            );
        }

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            echo '<div class="wrap"><h1>سفارش یافت نشد</h1></div>';
            return;
        }

        if ( empty( $reservation->admin_viewed_at ) ) {
            $viewed_at = current_time(
                'mysql'
            );

            GFCB_Reservation::update(
                $reservation_id,
                [
                    'admin_viewed_at' => $viewed_at,
                ]
            );

            $reservation->admin_viewed_at = $viewed_at;
        }

        $calendar = GFCB_DB::get_calendar(
            (int) $reservation->calendar_id
        );

        $customer_data = is_array(
            $reservation->customer_data
        )
            ? $reservation->customer_data
            : [];

        /*
         * منبع معتبر درخواست‌های جدید، جدول مستقل درخواست‌ها است.
         * customer_data فقط Snapshot اطلاعات تاریخی سفارش باقی می‌ماند.
         */
        $request = [];

        if ( class_exists( 'GFCB_Order_Requests' ) ) {
            $order_requests = GFCB_Order_Requests::query(
                [
                    'reservation_id' => $reservation_id,
                    'limit'          => 1,
                    'offset'         => 0,
                ]
            );

            $current_request = $order_requests[0] ?? null;

            if ( $current_request ) {
                $request_messages = GFCB_Order_Requests::messages(
                    (int) $current_request->id,
                    false
                );

                $latest_customer_message = '';
                $latest_admin_message    = '';

                foreach ( $request_messages as $request_message ) {
                    if (
                        (string) $request_message->author_type
                        === 'customer'
                    ) {
                        $latest_customer_message = (string) $request_message->message;
                    } elseif (
                        (string) $request_message->author_type
                        === 'admin'
                    ) {
                        $latest_admin_message = (string) $request_message->message;
                    }
                }

                $request = [
                    'id'             => (int) $current_request->id,
                    'request_number' => (string) $current_request->request_number,
                    'type'           => (string) $current_request->request_type,
                    'status'         => (string) $current_request->status,
                    'note'           => $latest_customer_message,
                    'admin_reply'    => $latest_admin_message,
                    'created_at'     => (string) $current_request->created_at,
                    'reviewed_at'    => (string) (
                        $current_request->reviewed_at ?? ''
                    ),
                    'row_version'    => (int) $current_request->row_version,
                ];
            }
        }

        $transaction = self::latest_transaction(
            $reservation_id
        );

        echo '<div class="wrap gfcb-detail-page">';

        if (
            ( $_GET['gfcb_cancel_done'] ?? '' ) === '1'
            && (string) $reservation->status
                === GFCB_Order_Status::CANCELLED
        ) {
            $message = 'سفارش لغو شد.';

            if (
                ! empty( $reservation->paid_at )
                || (float) $reservation->refunded_amount > 0
            ) {
                $message .= ' '
                    . GFCB_Notify::render_tokens(
                        '{refund_summary}',
                        $reservation
                    );
            }

            echo '<div class="notice notice-success"><p>'
                . esc_html( $message )
                . '</p></div>';

            if (
                ( $_GET['gfcb_cancel_audit_failed'] ?? '' )
                === '1'
            ) {
                echo '<div class="notice notice-warning"><p>لغو انجام شده است، اما ثبت یا بازیابی یادداشت پیگیری کامل نشد. تیکت مرتبط و لاگ را بررسی کنید؛ عملیات مالی را دوباره اجرا نکنید.</p></div>';
            }
        }

        self::render_header(
            $reservation,
            $calendar
        );

        echo '<div class="gfcb-detail-layout">';
        echo '<main class="gfcb-detail-content">';

        self::render_summary(
            $reservation,
            $calendar,
            $customer_data
        );

        self::render_important_alerts(
            $reservation,
            $request
        );

        echo '<div class="gfcb-detail-sheet">';

        self::render_units(
            $reservation,
            $calendar
        );

        self::render_customer_fields(
            $reservation,
            $customer_data
        );

        self::render_payment(
            $reservation,
            $transaction
        );

        self::render_addons(
            $reservation
        );

        self::render_notifications(
            $reservation
        );

        self::render_admin_note(
            $reservation
        );

        if (
            empty( $reservation->trashed_at )
            && (
                GFCB_Order_Status::holds_inventory(
                    (string) $reservation->status
                )
                || GFCB_Order_Status::is_payable(
                    (string) $reservation->status
                )
            )
        ) {
            self::render_cancel_form(
                $reservation
            );
        }

        echo '</div>';
        echo '</main>';

        echo '<aside class="gfcb-detail-sidebar">';

        self::render_sidebar_financial(
            $reservation,
            $transaction
        );

        self::render_sidebar_reschedule_adjustments(
            $reservation
        );

        if (
            class_exists(
                'GFCB_Admin_Reschedule_Preview'
            )
        ) {
            GFCB_Admin_Reschedule_Preview::render(
                $reservation,
                $calendar
            );
        }

        self::render_actions(
            $reservation
        );

        self::render_sidebar_history(
            (int) $reservation->id
        );

        echo '</aside>';
        echo '</div>';
        echo '</div>';
    }

    private static function render_header(
        object $reservation,
        ?object $calendar
    ): void {
        $booking_number = (string) (
            $reservation->booking_number
            ?: '#' . $reservation->id
        );

        $calendar_name = (string) (
            $calendar->name
            ?? 'تقویم #' . $reservation->calendar_id
        );

        $calendar_type_key = sanitize_key(
            (string) (
                $calendar->type
                ?? 'unknown'
            )
        );

        $calendar_type = self::calendar_type_label(
            $calendar_type_key
        );

        $back_url = add_query_arg(
            [
                'page' => self::PAGE_SLUG,
            ],
            admin_url( 'admin.php' )
        );

        $export_url = wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'gfcb_export_reservations',
                    'rid'    => (int) $reservation->id,
                ],
                admin_url( 'admin-post.php' )
            ),
            'gfcb_export_reservations'
        );

        $receipt_nonce = wp_create_nonce(
            'gfcb_admin_receipt'
        );

        $status = (string) $reservation->status;

        $status_tone = GFCB_Order_Status::tone(
            $status
        );

        echo '<header class="gfcb-detail-toolbar">';

        echo '<div class="gfcb-detail-toolbar-main">';

        echo '<a class="gfcb-detail-back" href="'
            . esc_url( $back_url )
            . '" aria-label="بازگشت به سفارش‌ها">';

        echo '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>';
        echo '</a>';

        echo '<div class="gfcb-detail-title">';
        echo '<span class="gfcb-detail-kicker">جزئیات سفارش</span>';
        echo '<div class="gfcb-detail-title-line">';

        echo '<h1>سفارش #'
            . esc_html(
                (string) $reservation->id
            )
            . '</h1>';

        echo '<span class="gfcb-detail-status gfcb-detail-status-'
            . esc_attr( $status_tone )
            . '">';

        echo esc_html(
            GFCB_Order_Status::label(
                $status
            )
        );

        echo '</span>';
        echo '</div>';

        echo '<div class="gfcb-detail-meta">';

        echo '<span><b>شماره رزرو:</b> <span dir="ltr">'
            . esc_html( $booking_number )
            . '</span></span>';

        self::render_copy_button(
            $booking_number,
            'کپی شماره رزرو'
        );

        echo '<span class="gfcb-detail-meta-separator" aria-hidden="true"></span>';

        echo '<span class="gfcb-detail-calendar">';
        echo '<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>';
        echo '<b>تقویم:</b>';
        echo '<strong>' . esc_html( $calendar_name ) . '</strong>';
        echo '</span>';

        echo '<span class="gfcb-detail-type gfcb-detail-type-'
            . esc_attr( $calendar_type_key )
            . '">'
            . esc_html( $calendar_type )
            . '</span>';

        if ( ! empty( $reservation->created_at ) ) {
            echo '<span class="gfcb-detail-meta-separator" aria-hidden="true"></span>';

            echo '<span class="gfcb-detail-created-at">';
            echo '<span class="dashicons dashicons-clock" aria-hidden="true"></span>';
            echo '<b>ثبت سفارش:</b>';
            echo '<span>'
                . esc_html(
                    self::format_datetime(
                        (string) $reservation->created_at
                    )
                )
                . '</span>';
            echo '</span>';
        }

        echo '</div>';
        echo '</div>';
        echo '</div>';

        echo '<div class="gfcb-detail-toolbar-actions">';

        echo '<button type="button" class="gfcb-detail-button gfcb-detail-button-print gfcb-print-receipt-btn"'
            . ' data-reservation-id="'
            . esc_attr( (int) $reservation->id )
            . '" data-nonce="'
            . esc_attr( $receipt_nonce )
            . '">';

        echo '<span class="dashicons dashicons-printer" aria-hidden="true"></span>';
        echo '<span>چاپ رسید</span>';
        echo '</button>';

        echo '<a class="gfcb-detail-button gfcb-detail-button-primary" href="'
            . esc_url( $export_url )
            . '">';

        echo '<span class="dashicons dashicons-download" aria-hidden="true"></span>';
        echo '<span>خروجی CSV</span>';
        echo '</a>';

        echo '</div>';
        echo '</header>';
    }

    private static function render_summary(
        object $reservation,
        ?object $calendar,
        array $customer_data
    ): void {
        $customer_name = trim(
            (string) (
                $customer_data['first_name']
                ?? ''
            )
            . ' '
            . (string) (
                $customer_data['last_name']
                ?? ''
            )
        );

        if ( $customer_name === '' ) {
            $customer_name = 'بدون نام';
        }

        $items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        $unit_count = 0;

        foreach (
            [
                'dates',
                'slots',
                'anchors',
            ]
            as $items_key
        ) {
            if (
                ! empty( $items[ $items_key ] )
                && is_array( $items[ $items_key ] )
            ) {
                $unit_count = count(
                    $items[ $items_key ]
                );

                break;
            }
        }

        if ( (float) $reservation->refunded_amount > 0 ) {
            $payment_label = 'بازگشت به کیف پول';
        } elseif ( ! empty( $reservation->paid_at ) ) {
            $payment_label = 'پرداخت‌شده';
        } elseif (
            (string) $reservation->status
            === GFCB_Order_Status::FAILED
        ) {
            $payment_label = 'پرداخت ناموفق';
        } else {
            $payment_label = 'پرداخت نشده';
        }

        $summary_items = [
            [
                'label' => 'مشتری',
                'value' => $customer_name,
                'class' => '',
            ],
            [
                'label' => 'مبلغ سفارش',
                'value' => number_format_i18n(
                    (float) $reservation->amount
                ) . ' ' . (
                    $reservation->currency === 'IRR'
                        ? 'ریال'
                        : 'تومان'
                ),
                'class' => 'gfcb-detail-summary-amount',
            ],
            [
                'label' => 'تقویم',
                'value' => (string) (
                    $calendar->name
                    ?? 'تقویم #' . $reservation->calendar_id
                ),
                'class' => '',
            ],
            [
                'label' => 'واحد رزرو',
                'value' => $unit_count > 0
                    ? number_format_i18n(
                        $unit_count
                    ) . ' واحد'
                    : 'ثبت نشده',
                'class' => '',
            ],
            [
                'label' => 'وضعیت پرداخت',
                'value' => $payment_label,
                'class' => 'gfcb-detail-summary-payment',
            ],
        ];

        echo '<section class="gfcb-detail-summary" aria-label="خلاصه سفارش">';

        foreach ( $summary_items as $summary_item ) {
            echo '<div class="gfcb-detail-summary-item '
                . esc_attr(
                    $summary_item['class']
                )
                . '">';

            echo '<span>'
                . esc_html(
                    $summary_item['label']
                )
                . '</span>';

            echo '<b>'
                . esc_html(
                    $summary_item['value']
                )
                . '</b>';

            echo '</div>';
        }

        echo '</section>';
    }

    private static function render_important_alerts(
        object $reservation,
        array $request
    ): void {
        if ( ! empty( $request ) ) {
            self::render_customer_request(
                $reservation,
                $request
            );
        }

        $status = (string) $reservation->status;

        if ( $status === GFCB_Order_Status::AWAITING_REVIEW ) {
            echo '<section class="gfcb-order-alert gfcb-order-alert-warning">';
            echo '<strong>این سفارش پرداخت شده و منتظر تأیید یا رد شماست.</strong>';
            echo '<span>با رد سفارش، موجودی آزاد و کل مبلغ به کیف پول مشتری بازمی‌گردد.</span>';
            echo '</section>';
        }

        if ( (float) $reservation->refunded_amount > 0 ) {
            echo '<section class="gfcb-order-alert gfcb-order-alert-danger">';
            echo '<strong>'
                . esc_html(
                    number_format_i18n(
                        (float) $reservation->refunded_amount
                    )
                    . ' '
                    . ( $reservation->currency === 'IRR' ? 'ریال' : 'تومان' )
                    . ' به کیف پول مشتری بازگشت.'
                )
                . '</strong>';

            if ( ! empty( $reservation->decision_note ) ) {
                echo '<span>'
                    . esc_html(
                        (string) $reservation->decision_note
                    )
                    . '</span>';
            }

            echo '</section>';
        }
    }

    private static function cancellation_policy(
        object $reservation
    ): array {
        return [
            'title' => 'سیاست جاری لغو تقویم این سفارش',

            'text' => GFCB_Refund_Policy::description(
                (int) $reservation->calendar_id
            ),
        ];
    }

    private static function render_customer_request(
        object $reservation,
        array $request
    ): void {
        $request_type = sanitize_key(
            (string) (
                $request['type'] ?? ''
            )
        );

        $request_status = sanitize_key(
            (string) (
                $request['status'] ?? 'pending'
            )
        );

        $title = $request_type === 'cancel'
            ? 'درخواست لغو مشتری'
            : (
                $request_type === 'change'
                    ? 'درخواست ویرایش مشتری'
                    : 'درخواست مشتری'
            );

        $status_labels = [
            GFCB_Order_Requests::STATUS_PENDING   => 'در انتظار بررسی',
            GFCB_Order_Requests::STATUS_IN_REVIEW => 'در حال بررسی',
            GFCB_Order_Requests::STATUS_ANSWERED  => 'پاسخ داده‌شده',
            GFCB_Order_Requests::STATUS_APPROVED  => 'تأییدشده',
            GFCB_Order_Requests::STATUS_REJECTED  => 'ردشده',
            GFCB_Order_Requests::STATUS_CLOSED    => 'بسته‌شده',
            GFCB_Order_Requests::STATUS_CANCELLED => 'لغوشده',
        ];

        echo '<section class="gfcb-order-request gfcb-order-request-'
            . esc_attr( $request_status )
            . '">';

        echo '<div class="gfcb-order-request-head">';
        echo '<div>';
        echo '<h2>' . esc_html( $title ) . '</h2>';

        if ( ! empty( $request['created_at'] ) ) {
            echo '<span>ثبت‌شده در '
                . esc_html(
                    self::format_datetime(
                        (string) $request['created_at']
                    )
                )
                . '</span>';
        }

        if ( ! empty( $request['request_number'] ) ) {
            echo '<span>شماره درخواست: '
                . esc_html(
                    (string) $request['request_number']
                )
                . '</span>';
        }

        echo '</div>';

        echo '<span class="gfcb-order-request-status">'
            . esc_html(
                $status_labels[ $request_status ]
                ?? $request_status
            )
            . '</span>';

        echo '</div>';

        if ( $request_type === 'cancel' ) {
            $policy = self::cancellation_policy(
                $reservation
            );

            if ( $policy['text'] !== '' ) {
                echo '<div class="gfcb-order-cancellation-policy">';

                echo '<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>';

                echo '<div>';

                echo '<strong>'
                    . esc_html(
                        $policy['title']
                    )
                    . '</strong>';

                echo '<p>'
                    . nl2br(
                        esc_html(
                            $policy['text']
                        )
                    )
                    . '</p>';

                echo '</div>';
                echo '</div>';
            }
        }

        if ( ! empty( $request['note'] ) ) {
            echo '<div class="gfcb-order-request-message">';
            echo '<b>پیام مشتری</b>';
            echo '<p>'
                . nl2br(
                    esc_html(
                        (string) $request['note']
                    )
                )
                . '</p>';
            echo '</div>';
        }

        if ( ! empty( $request['admin_reply'] ) ) {
            echo '<div class="gfcb-order-request-reply">';
            echo '<b>آخرین پاسخ مدیر</b>';
            echo '<p>'
                . nl2br(
                    esc_html(
                        (string) $request['admin_reply']
                    )
                )
                . '</p>';
            echo '</div>';
        }

        if ( ! empty( $request['id'] ) ) {
            $request_admin_url = add_query_arg(
                [
                    'page' => 'gfcb-order-requests',
                    'view' => (int) $request['id'],
                ],
                admin_url( 'admin.php' )
            );

            echo '<div class="gfcb-order-request-actions">';

            echo '<a class="button button-primary" href="'
                . esc_url( $request_admin_url )
                . '">';

            echo '<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>';
            echo 'مشاهده و بررسی درخواست';
            echo '</a>';

            echo '</div>';
        }

        echo '</section>';
    }


    private static function render_units(
        object $reservation,
        ?object $calendar
    ): void {
        $items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        echo '<section class="gfcb-order-card">';
        echo '<div class="gfcb-order-card-head">';
        echo '<h2>واحدهای رزروشده</h2>';

        echo '<span class="gfcb-order-card-chip">'
            . esc_html(
                self::calendar_type_label(
                    (string) (
                        $calendar->type ?? ''
                    )
                )
            )
            . '</span>';

        echo '</div>';

        echo '<div class="gfcb-order-units">';

        if (
            ! empty( $items['dates'] )
            && is_array( $items['dates'] )
        ) {
            foreach ( $items['dates'] as $date ) {
                self::render_unit(
                    self::format_date(
                        (string) $date
                    ),
                    'روز'
                );
            }

        } elseif (
            ! empty( $items['slots'] )
            && is_array( $items['slots'] )
        ) {
            foreach ( $items['slots'] as $slot ) {
                if ( ! is_array( $slot ) ) {
                    continue;
                }

                self::render_unit(
                    substr(
                        (string) (
                            $slot['slot'] ?? ''
                        ),
                        0,
                        5
                    ),
                    self::format_date(
                        (string) (
                            $slot['gdate'] ?? ''
                        )
                    )
                );
            }

        } elseif (
            ! empty( $items['anchors'] )
            && is_array( $items['anchors'] )
        ) {
            foreach ( $items['anchors'] as $anchor ) {
                self::render_unit(
                    self::format_date(
                        (string) $anchor
                    ),
                    (
                        (string) (
                            $calendar->type ?? ''
                        ) === 'monthly'
                    )
                        ? 'ماه'
                        : 'هفته'
                );
            }

        } else {
            echo '<div class="gfcb-order-empty">واحدی ثبت نشده است.</div>';
        }

        echo '</div>';
        echo '</section>';
    }

    private static function render_unit(
        string $main,
        string $sub
    ): void {
        echo '<div class="gfcb-order-unit">';
        echo '<b>' . esc_html( $main ) . '</b>';
        echo '<span>' . esc_html( $sub ) . '</span>';
        echo '</div>';
    }

    private static function render_customer_fields(
        object $reservation,
        array $customer_data
    ): void {
        $schema = is_array(
            $customer_data['_field_schema'] ?? null
        )
            ? $customer_data['_field_schema']
            : [];

        $rendered_keys = [];

        echo '<section class="gfcb-order-card gfcb-order-customer-card">';

        echo '<div class="gfcb-order-card-head">';
        echo '<div>';
        echo '<span class="gfcb-order-card-eyebrow">مشخصات ثبت‌شده</span>';
        echo '<h2>اطلاعات مشتری</h2>';
        echo '</div>';
        echo '</div>';

        echo '<div class="gfcb-order-customer-grid">';

        $first_name = trim(
            (string) (
                $customer_data['first_name']
                ?? ''
            )
        );

        $last_name = trim(
            (string) (
                $customer_data['last_name']
                ?? ''
            )
        );

        $customer_name = trim(
            $first_name . ' ' . $last_name
        );

        if ( $customer_name !== '' ) {
            self::render_customer_row(
                'نام و نام خانوادگی',
                $customer_name,
                'text'
            );
        }
        


        $rendered_keys['first_name'] = true;
        $rendered_keys['last_name']  = true;

        self::render_customer_row(
            'ایمیل مشتری',
            (string) (
                $reservation->customer_email
                ?: '—'
            ),
            'email'
        );

        self::render_customer_row(
            'موبایل مشتری',
            (string) (
                $reservation->customer_mobile
                ?: '—'
            ),
            'tel'
        );

        /*
         * email و mobile ممکن است داخل customer_data نیز باشند؛
         * دوباره نمایش داده نمی‌شوند.
         */
        foreach (
            [
                'email',
                'customer_email',
                'mobile',
                'customer_mobile',
            ]
            as $system_key
        ) {
            $rendered_keys[ $system_key ] = true;
        }

        foreach ( $schema as $key => $field ) {
            $key = sanitize_key(
                (string) $key
            );

            $system = sanitize_key(
                (string) (
                    $field['system']
                    ?? ''
                )
            );

            if (
                $key === ''
                || isset( $rendered_keys[ $key ] )
                || ! array_key_exists(
                    $key,
                    $customer_data
                )
            ) {
                continue;
            }

            /*
             * فیلدهای سیستمی قبلاً در ابتدای کارت نمایش داده شده‌اند.
             */
            if (
                in_array(
                    $system,
                    [
                        'email',
                        'mobile',
                        'first_name',
                        'last_name',
                    ],
                    true
                )
            ) {
                $rendered_keys[ $key ] = true;
                continue;
            }

            $value = $customer_data[ $key ];
            

            if (
                $value === ''
                || $value === null
                || $value === []
            ) {
                continue;
            }

            self::render_customer_row(
                sanitize_text_field(
                    (string) (
                        $field['label']
                        ?? self::fallback_field_label( $key )
                    )
                ),
                $value,
                sanitize_key(
                    (string) (
                        $field['type']
                        ?? 'text'
                    )
                )
            );

            $rendered_keys[ $key ] = true;
        }

        /*
         * فیلدهایی که Schema ندارند نیز نمایش داده می‌شوند.
         * این بخش باعث می‌شود هیچ فیلد مشتری از قلم نیفتد.
         */
        foreach ( $customer_data as $key => $value ) {
            $key = (string) $key;

            if (
                $key === ''
                || str_starts_with( $key, '_' )
                || isset( $rendered_keys[ $key ] )
                || $value === ''
                || $value === null
                || $value === []
            ) {
                continue;
            }


            self::render_customer_row(
                self::fallback_field_label(
                    $key
                ),
                $value,
                'text'
            );

            $rendered_keys[ $key ] = true;
        }

        echo '</div>';

        self::render_field_prices(
            $customer_data
        );

        echo '</section>';
    }
    

    
    private static function fallback_field_label(
        string $key
    ): string {
        $known_labels = [
            'first_name'    => 'نام',
            'last_name'     => 'نام خانوادگی',
            'national_code' => 'کد ملی',
            'birthdate'     => 'تاریخ تولد',
            'province'      => 'استان',
            'city'          => 'شهر',
            'address'       => 'نشانی',
            'postcode'      => 'کد پستی',
            'company'       => 'نام شرکت',
            'job_title'     => 'عنوان شغلی',
        ];

        if ( isset( $known_labels[ $key ] ) ) {
            return $known_labels[ $key ];
        }

        return trim(
            str_replace(
                [
                    '_',
                    '-',
                ],
                ' ',
                $key
            )
        );
    }

    private static function render_customer_row(
        string $label,
        $value,
        string $type
    ): void {
        $copy_value = self::customer_copy_value(
            $value,
            $type
        );

        echo '<div class="gfcb-order-customer-field">';

        echo '<div class="gfcb-order-field-head">';
        echo '<span>' . esc_html( $label ) . '</span>';

        if (
            $copy_value !== ''
            && $copy_value !== '—'
        ) {
            self::render_copy_button(
                $copy_value,
                'کپی ' . $label
            );
        }

        echo '</div>';

        echo '<div class="gfcb-order-customer-value">';

        if (
            $type === 'address'
            && is_array( $value )
        ) {
            $parts = [];

            foreach (
                [
                    'province' => 'استان',
                    'city'     => 'شهر',
                    'address'  => 'نشانی',
                    'postcode' => 'کد پستی',
                ]
                as $key => $part_label
            ) {
                if ( empty( $value[ $key ] ) ) {
                    continue;
                }

                $parts[] = '<b>'
                    . esc_html( $part_label )
                    . ':</b> '
                    . esc_html(
                        (string) $value[ $key ]
                    );
            }

            echo implode( '<br>', $parts );

        } elseif (
            $type === 'file'
            && class_exists( 'GFCB_Upload' )
        ) {
            echo GFCB_Upload::customer_files_html(
                $value,
                'button'
            );

        } elseif ( is_array( $value ) ) {
            $items = [];

            foreach ( $value as $item ) {
                if (
                    is_scalar( $item )
                    && (string) $item !== ''
                ) {
                    $items[] = (string) $item;
                }
            }

            echo esc_html(
                implode(
                    '، ',
                    $items
                )
            );

        } elseif (
            $type === 'email'
            && is_email( (string) $value )
        ) {
            echo '<a dir="ltr" href="mailto:'
                . esc_attr( (string) $value )
                . '">'
                . esc_html( (string) $value )
                . '</a>';

        } elseif (
            in_array(
                $type,
                [
                    'tel',
                    'phone_verified',
                ],
                true
            )
        ) {
            echo '<a dir="ltr" href="tel:'
                . esc_attr(
                    preg_replace(
                        '/\D+/',
                        '',
                        (string) $value
                    )
                )
                . '">'
                . esc_html( (string) $value )
                . '</a>';

        } else {
            echo nl2br(
                esc_html(
                    (string) $value
                )
            );
        }

        echo '</div>';
        echo '</div>';
    }

    private static function customer_copy_value(
        $value,
        string $type
    ): string {
        if (
            $type === 'file'
            && class_exists( 'GFCB_Upload' )
        ) {
            return implode(
                "\n",
                GFCB_Upload::customer_file_urls( $value )
            );
        }

        if (
            $type === 'address'
            && is_array( $value )
        ) {
            $parts = [];

            foreach (
                [
                    'province' => 'استان',
                    'city'     => 'شهر',
                    'address'  => 'نشانی',
                    'postcode' => 'کد پستی',
                ]
                as $key => $part_label
            ) {
                if (
                    ! array_key_exists( $key, $value )
                    || $value[ $key ] === ''
                    || $value[ $key ] === null
                ) {
                    continue;
                }

                $parts[] = $part_label
                    . ': '
                    . sanitize_text_field(
                        (string) $value[ $key ]
                    );
            }

            return implode(
                '، ',
                $parts
            );
        }

        if ( is_array( $value ) ) {
            $items = [];

            array_walk_recursive(
                $value,
                static function ( $item ) use ( &$items ): void {
                    if (
                        is_scalar( $item )
                        && (string) $item !== ''
                    ) {
                        $items[] = sanitize_text_field(
                            (string) $item
                        );
                    }
                }
            );

            return implode(
                '، ',
                array_values(
                    array_unique( $items )
                )
            );
        }

        if ( is_scalar( $value ) ) {
            return sanitize_textarea_field(
                (string) $value
            );
        }

        return '';
    }

    private static function render_field_prices(
        array $customer_data
    ): void {
        $prices = is_array(
            $customer_data['_field_prices'] ?? null
        )
            ? $customer_data['_field_prices']
            : [];

        if ( empty( $prices ) ) {
            return;
        }

        echo '<div class="gfcb-order-field-prices">';
        echo '<h3>گزینه‌های دارای هزینه</h3>';

        foreach ( $prices as $price_item ) {
            if ( ! is_array( $price_item ) ) {
                continue;
            }

            echo '<div>';
            echo '<span>'
                . esc_html(
                    (string) (
                        $price_item['label'] ?? ''
                    )
                )
                . '</span>';

            echo '<b>'
                . esc_html(
                    number_format_i18n(
                        (float) (
                            $price_item['price'] ?? 0
                        )
                    )
                )
                . ' تومان</b>';
            echo '</div>';
        }

        echo '</div>';
    }

    private static function render_payment(
        object $reservation,
        ?object $transaction
    ): void {
        echo '<section class="gfcb-order-card gfcb-order-payment-card">';

        echo '<div class="gfcb-order-card-head">';
        echo '<div>';
        echo '<span class="gfcb-order-card-eyebrow">تراکنش و شناسه‌ها</span>';
        echo '<h2>اطلاعات پرداخت</h2>';
        echo '</div>';
        echo '</div>';

        echo '<div class="gfcb-order-info-grid">';

        self::render_info_row(
            'مبلغ سفارش',
            number_format_i18n(
                (float) $reservation->amount
            ) . ' ' . (
                $reservation->currency === 'IRR'
                    ? 'ریال'
                    : 'تومان'
            ),
            false,
            true
        );

        self::render_info_row(
            'شماره رزرو',
            (string) (
                $reservation->booking_number
                ?: '#' . $reservation->id
            ),
            true,
            true
        );

        self::render_info_row(
            'کد پیگیری سفارش',
            (string) (
                $reservation->tracking_code
                ?: '—'
            ),
            true,
            true
        );

        if ( $transaction ) {
            self::render_info_row(
                'درگاه',
                (string) (
                    $transaction->gateway
                    ?: '—'
                ),
                true,
                false
            );

            self::render_info_row(
                'وضعیت تراکنش',
                self::transaction_status_label(
                    (string) (
                        $transaction->status
                        ?: ''
                    )
                ),
                false,
                false
            );

            self::render_info_row(
                'کد رهگیری بانک',
                (string) (
                    $transaction->ref_id
                    ?: '—'
                ),
                true,
                true
            );

            self::render_info_row(
                'Authority / Token',
                (string) (
                    $transaction->authority
                    ?: '—'
                ),
                true,
                false
            );

            self::render_info_row(
                'شماره کارت',
                (string) (
                    $transaction->card_pan
                    ?: '—'
                ),
                true,
                true
            );

            self::render_info_row(
                'زمان تأیید',
                ! empty( $transaction->verified_at )
                    ? self::format_datetime(
                        (string) $transaction->verified_at
                    )
                    : '—',
                false,
                false
            );
        } else {
            echo '<div class="gfcb-order-empty gfcb-order-info-empty">';
            echo 'هنوز تراکنشی برای این سفارش ثبت نشده است.';
            echo '</div>';
        }

        echo '</div>';
        echo '</section>';
    }

    private static function transaction_status_label(
        string $status
    ): string {
        $status = sanitize_key(
            $status
        );

        $labels = [
            'pending'   => 'در انتظار پرداخت',
            'processing'=> 'در حال پردازش',
            'paid'      => 'پرداخت‌شده',
            'verified'  => 'تأییدشده',
            'failed'    => 'ناموفق',
            'cancelled' => 'لغوشده',
            'refunded'  => 'بازپرداخت‌شده',
        ];

        return $labels[ $status ]
            ?? (
                $status !== ''
                    ? $status
                    : 'نامشخص'
            );
    }

    private static function render_info_row(
        string $label,
        string $value,
        bool $ltr = false,
        bool $copyable = false
    ): void {
        echo '<div class="gfcb-order-info-row">';

        echo '<div class="gfcb-order-field-head">';
        echo '<span>' . esc_html( $label ) . '</span>';

        if (
            $copyable
            && $value !== ''
            && $value !== '—'
        ) {
            self::render_copy_button(
                $value,
                'کپی ' . $label
            );
        }

        echo '</div>';

        echo '<b'
            . ( $ltr ? ' dir="ltr"' : '' )
            . '>'
            . esc_html( $value )
            . '</b>';

        echo '</div>';
    }

    private static function render_addons(
        object $reservation
    ): void {
        $addons = is_array(
            $reservation->addon_items
        )
            ? $reservation->addon_items
            : [];

        if ( empty( $addons ) ) {
            return;
        }

        $items = is_array(
            $reservation->items
        )
            ? $reservation->items
            : [];

        $units_count = 0;

        foreach (
            [
                'dates',
                'slots',
                'anchors',
            ]
            as $items_key
        ) {
            if (
                ! empty( $items[ $items_key ] )
                && is_array( $items[ $items_key ] )
            ) {
                $units_count = count(
                    $items[ $items_key ]
                );

                break;
            }
        }

        $units_count = max(
            1,
            $units_count
        );

        $users_count = max(
            1,
            (int) (
                $reservation->users_count
                ?? 1
            )
        );

        echo '<section class="gfcb-order-card gfcb-order-addons-card">';

        echo '<div class="gfcb-order-card-head">';
        echo '<div>';
        echo '<span class="gfcb-order-card-eyebrow">خدمات و امکانات انتخاب‌شده</span>';
        echo '<h2>افزودنی‌ها</h2>';
        echo '</div>';

        echo '<span class="gfcb-order-card-chip">'
            . esc_html(
                number_format_i18n(
                    count( $addons )
                )
            )
            . ' مورد</span>';

        echo '</div>';

        echo '<div class="gfcb-order-addons-table">';

        echo '<div class="gfcb-order-addons-head">';
        echo '<span>افزودنی</span>';
        echo '<span>مبنای قیمت</span>';
        echo '<span>تعداد</span>';
        echo '<span>قیمت واحد</span>';
        echo '<span>مبلغ کل</span>';
        echo '</div>';

        foreach ( $addons as $addon ) {
            if ( ! is_array( $addon ) ) {
                continue;
            }

            $basis = sanitize_key(
                (string) (
                    $addon['basis']
                    ?? 'flat'
                )
            );

            if (
                isset( $addon['quantity'] )
                && is_numeric(
                    $addon['quantity']
                )
            ) {
                $quantity = max(
                    0.0,
                    (float) $addon['quantity']
                );

            } elseif (
                $basis === 'per_person'
            ) {
                $quantity = $users_count;

            } elseif (
                $basis === 'per_person_unit'
            ) {
                $quantity = $users_count
                    * $units_count;

            } else {
                $quantity = 1;
            }

            $unit_price = (float) (
                $addon['unit_price']
                ?? $addon['price']
                ?? 0
            );

            $line_total = (float) (
                $addon['line_total']
                ?? $unit_price * $quantity
            );

            $basis_label = class_exists( 'GFCB_Addons' )
                ? GFCB_Addons::basis_label(
                    $basis
                )
                : (
                    $basis === 'per_person'
                        ? 'براساس تعداد افراد'
                        : (
                            $basis === 'per_person_unit'
                                ? 'تعداد افراد × واحد'
                                : 'قیمت ثابت'
                        )
                );

            if (
                $basis === 'per_person_unit'
                && (
                    $addon['unit_type'] ?? ''
                ) === 'hour'
            ) {
                $basis_label = 'تعداد افراد × ساعت';
            }

            echo '<div class="gfcb-order-addon-row">';

            echo '<span class="gfcb-order-addon-name">'
                . esc_html(
                    (string) (
                        $addon['name']
                        ?? 'افزودنی'
                    )
                )
                . '</span>';

            echo '<span>'
                . esc_html( $basis_label )
                . '</span>';

            echo '<span>'
                . esc_html(
                    number_format_i18n(
                        $quantity,
                        $quantity == floor( $quantity )
                            ? 0
                            : 1
                    )
                )
                . '</span>';

            echo '<span>'
                . esc_html(
                    number_format_i18n(
                        $unit_price
                    )
                )
                . ' تومان</span>';

            echo '<strong>'
                . esc_html(
                    number_format_i18n(
                        $line_total
                    )
                )
                . ' تومان</strong>';

            echo '</div>';
        }

        echo '<div class="gfcb-order-addons-total">';
        echo '<span>جمع افزودنی‌ها</span>';

        echo '<strong>'
            . esc_html(
                number_format_i18n(
                    (float) (
                        $reservation->addons_total
                        ?? 0
                    )
                )
            )
            . ' تومان</strong>';

        echo '</div>';

        echo '</div>';
        echo '</section>';
    }

    private static function render_notifications(
        object $reservation
    ): void {
        $reservation_id = (int) $reservation->id;

        $notifications = class_exists(
            'GFCB_Notification_Queue'
        )
            ? GFCB_Notification_Queue::get_for_reservation(
                $reservation_id,
                100
            )
            : [];

        echo '<section class="gfcb-order-card gfcb-order-notifications-card">';

        echo '<div class="gfcb-order-card-head">';
        echo '<div>';
        echo '<span class="gfcb-order-card-eyebrow">پیام‌ها و یادآوری‌های سفارش</span>';
        echo '<h2>اطلاع‌رسانی</h2>';
        echo '</div>';

        echo '<span class="gfcb-order-card-chip">'
            . esc_html(
                number_format_i18n(
                    count( $notifications )
                )
            )
            . ' پیام</span>';

        echo '</div>';

        self::render_reminder_status(
            $reservation
        );

        self::render_manual_notification_form(
            $reservation
        );

        echo '<div class="gfcb-notification-history">';

        if ( empty( $notifications ) ) {
            echo '<div class="gfcb-order-empty">';
            echo 'هنوز پیام یا ایمیلی برای این سفارش ثبت نشده است.';
            echo '</div>';

        } else {
            foreach ( $notifications as $notification ) {
                self::render_notification_item(
                    $notification
                );
            }
        }

        echo '</div>';
        echo '</section>';
    }

    private static function render_manual_notification_form(
        object $reservation
    ): void {
        $sms = GFCB_SMS::settings();
        $gateway = is_string( $sms['active_gateway'] ?? null )
            ? $sms['active_gateway']
            : '';

        echo '<details class="gfcb-manual-notification">';
        echo '<summary>';
        echo '<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>';
        echo 'ارسال پیام جدید به مشتری';
        echo '</summary>';

        echo '<form method="post" data-gfcb-manual-notice action="'
            . esc_url( admin_url( 'admin-post.php' ) )
            . '">';

        wp_nonce_field(
            'gfcb_reservation_action',
            'gfcb_rsv_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_reservation_action">';
        echo '<input type="hidden" name="do" value="send_manual_notification">';
        echo '<input type="hidden" name="rid" value="'
            . esc_attr( (int) $reservation->id )
            . '">';
        echo '<input type="hidden" name="notification_sms_gateway" value="'
            . esc_attr( $gateway )
            . '">';

        echo '<div class="gfcb-manual-notification-grid">';
        echo '<label><span>کانال ارسال</span>';
        echo '<select name="notification_channel" required>';
        echo '<option value="sms">پیامک الگویی</option>';
        echo '<option value="email">ایمیل</option>';
        echo '</select></label>';

        echo '<label data-manual-channel="sms"><span>شماره همراه مشخصات کاربری</span>';
        echo '<input type="text" name="notification_mobile" data-manual-required dir="ltr" readonly value="'
            . esc_attr(
                GFCB_User_Identity::notification_contact(
                    (int) $reservation->user_id,
                    'sms'
                )
            )
            . '">';
        echo '</label>';

        echo '<label data-manual-channel="email"><span>ایمیل مشخصات کاربری</span>';
        echo '<input type="email" name="notification_email" data-manual-required dir="ltr" readonly value="'
            . esc_attr(
                GFCB_User_Identity::notification_contact(
                    (int) $reservation->user_id,
                    'email'
                )
            )
            . '">';
        echo '</label>';

        echo '<label data-manual-channel="email"><span>موضوع ایمیل</span>';
        echo '<input type="text" name="notification_subject" value="اطلاع‌رسانی سفارش">';
        echo '</label>';

        echo '<label data-manual-channel="sms"><span>شناسه الگو در درگاه فعال</span>';
        echo '<input type="text" name="notification_pattern_id" data-manual-required maxlength="191" dir="ltr">';
        echo '</label>';

        echo '<label data-manual-channel="sms"><span>مقادیر نهایی متغیرها به‌ترتیب، با جداکننده ;</span>';
        echo '<input type="text" name="notification_pattern_vars" data-manual-required maxlength="4000" dir="ltr">';
        echo '</label>';
        echo '</div>';

        echo '<label class="gfcb-manual-notification-message" data-manual-channel="email">';
        echo '<span>متن ایمیل</span>';
        echo '<textarea name="notification_message" data-manual-required rows="4" placeholder="متن ایمیل برای مشتری"></textarea>';
        echo '</label>';

        echo '<div class="gfcb-manual-notification-help">';
        echo 'پیامک فقط الگویی است؛ متن آن در پنل سرویس پیامکی تعریف می‌شود. مقادیر نهایی را وارد کنید، نه نام متغیرها. برای جای خالی از - استفاده کنید. کاوه‌نگار در این افزونه حداکثر سه مقدار می‌پذیرد. پیام در صف ثبت می‌شود؛ ثبت در صف به معنی ارسال موفق نیست. تغییر درگاه فعال، ارسال پیامک ثبت‌شده برای درگاه دیگر را متوقف می‌کند.';
        echo '</div>';

        echo '<button type="submit" class="button button-primary">';
        echo 'ثبت و ارسال پیام';
        echo '</button>';
        echo '</form></details>';
    }

    private static function render_reminder_status(
        object $reservation
    ): void {
        $remind_at = trim(
            (string) (
                $reservation->remind_at
                ?? ''
            )
        );

        if ( $remind_at === '' ) {
            return;
        }

        $status = 'scheduled';
        $label  = 'برنامه‌ریزی‌شده';

        if ( ! empty( $reservation->reminder_completed_at ) ) {
            $status = 'sent';
            $label  = 'ارسال‌شده';

        } elseif ( ! empty( $reservation->reminder_failed_at ) ) {
            $status = 'failed';
            $label  = 'ناموفق';

        } elseif ( ! empty( $reservation->reminder_claimed_at ) ) {
            $status = 'processing';
            $label  = 'در حال ارسال';

        } elseif ( ! empty( $reservation->reminder_queued_at ) ) {
            $status = 'queued';
            $label  = 'در صف';
        }

        echo '<div class="gfcb-reminder-status gfcb-reminder-status-'
            . esc_attr( $status )
            . '">';

        echo '<div class="gfcb-reminder-status-icon">';
        echo '<span class="dashicons dashicons-clock" aria-hidden="true"></span>';
        echo '</div>';

        echo '<div class="gfcb-reminder-status-content">';
        echo '<span>یادآوری رزرو</span>';
        echo '<b>' . esc_html( $label ) . '</b>';

        echo '<small>';
        echo 'زمان برنامه‌ریزی: '
            . esc_html(
                self::format_datetime(
                    $remind_at
                )
            );
        echo '</small>';

        if (
            $status === 'scheduled'
            || $status === 'queued'
        ) {
            $reminder_timestamp = strtotime(
                $remind_at
            );

            $current_timestamp = current_time(
                'timestamp'
            );

            if (
                $reminder_timestamp
                && $reminder_timestamp > $current_timestamp
            ) {
                echo '<small class="gfcb-reminder-countdown">';
                echo 'زمان باقی‌مانده: '
                    . esc_html(
                        human_time_diff(
                            $current_timestamp,
                            $reminder_timestamp
                        )
                    );
                echo '</small>';
            }
        }

        if (
            ! empty( $reservation->reminder_attempts )
        ) {
            echo '<small>';
            echo 'تعداد تلاش: '
                . esc_html(
                    number_format_i18n(
                        (int) $reservation->reminder_attempts
                    )
                );
            echo '</small>';
        }

        if (
            ! empty( $reservation->reminder_last_error )
        ) {
            echo '<small class="gfcb-reminder-error">'
                . esc_html(
                    (string) $reservation->reminder_last_error
                )
                . '</small>';
        }

        echo '</div>';
        echo '</div>';
    }

    private static function render_notification_item(
        object $notification
    ): void {
        $channel = sanitize_key(
            (string) (
                $notification->channel
                ?? ''
            )
        );

        $status = sanitize_key(
            (string) (
                $notification->status
                ?? ''
            )
        );

        $audience = sanitize_key(
            (string) (
                $notification->audience
                ?? ''
            )
        );

        $recipient_type = $audience
            === GFCB_Notification_Queue::AUDIENCE_CUSTOMER
                ? 'customer'
                : 'admin';

        $display_message = self::notification_display_message(
            $notification
        );

        $status_labels = [
            'pending'    => 'در صف',
            'processing' => 'در حال ارسال',
            'sent'       => 'ارسال‌شده',
            'failed'     => 'ناموفق',
            'cancelled'  => 'لغوشده',
        ];

        $event_labels = [
            'reservation_reminder'      => 'یادآوری رزرو',
            'admin_manual_message'       => 'پیام دستی مدیر',
            'order_created'              => 'ثبت سفارش',
            'payment_success'            => 'پرداخت موفق',
            'payment_failed'             => 'پرداخت ناموفق',
            'approval_pending'           => 'در انتظار تأیید',
            'approval_approved'          => 'تأیید سفارش',
            'approval_rejected'          => 'رد سفارش',
            'reservation_cancelled'      => 'لغو سفارش',
            'customer_request_created'   => 'ثبت درخواست مشتری',
            'customer_request_reviewed'  => 'بررسی درخواست مشتری',
            'refund_required'            => 'نیازمند بازپرداخت',
            'refund_completed'           => 'تکمیل بازپرداخت',
            'refund_failed'              => 'خطای بازپرداخت',
        ];

        $recipient = (string) (
            $notification->recipient
            ?? ''
        );

        if ( $channel === 'sms' ) {
            $recipient = self::mask_mobile(
                $recipient
            );
        }

        echo '<article class="gfcb-notification-item gfcb-notification-item-'
            . esc_attr( $status )
            . ' gfcb-notification-recipient-'
            . esc_attr( $recipient_type )
            . '">';

        echo '<div class="gfcb-notification-icon">';

        echo '<span class="dashicons '
            . (
                $channel === 'email'
                    ? 'dashicons-email-alt'
                    : 'dashicons-smartphone'
            )
            . '" aria-hidden="true"></span>';

        echo '</div>';

        echo '<div class="gfcb-notification-content">';

        echo '<div class="gfcb-notification-head">';

        echo '<b>'
            . esc_html(
                $event_labels[
                    sanitize_key(
                        (string) (
                            $notification->event_type
                            ?? ''
                        )
                    )
                ]
                ?? 'اطلاع‌رسانی سفارش'
            )
            . '</b>';

        echo '<div class="gfcb-notification-badges">';

        echo '<span class="gfcb-notification-audience gfcb-notification-audience-'
            . esc_attr( $recipient_type )
            . '">';

        echo $recipient_type === 'customer'
            ? 'مخاطب: مشتری'
            : 'مخاطب: مدیر';

        echo '</span>';

        echo '<span class="gfcb-notification-status">'
            . esc_html(
                $status_labels[ $status ]
                ?? $status
            )
            . '</span>';

        echo '</div>';

        echo '</div>';

        echo '<div class="gfcb-notification-meta">';

        echo '<span>'
            . (
                $channel === 'email'
                    ? 'ایمیل'
                    : 'پیامک'
            )
            . '</span>';

        echo '<span dir="ltr">'
            . esc_html( $recipient )
            . '</span>';

        echo '<span>';
        echo 'تلاش '
            . esc_html(
                number_format_i18n(
                    (int) (
                        $notification->attempts
                        ?? 0
                    )
                )
            )
            . ' از '
            . esc_html(
                number_format_i18n(
                    (int) (
                        $notification->max_attempts
                        ?? 0
                    )
                )
            );
        echo '</span>';

        echo '</div>';

        if ( ! empty( $notification->subject ) ) {
            echo '<strong class="gfcb-notification-subject">'
                . esc_html(
                    (string) $notification->subject
                )
                . '</strong>';
        }

        echo '<p>'
            . nl2br(
                esc_html(
                    $display_message
                )
            )
            . '</p>';

        $display_date = (string) (
            $notification->sent_at
            ?: $notification->updated_at
            ?: $notification->created_at
            ?: ''
        );

        if ( $display_date !== '' ) {
            echo '<time>'
                . esc_html(
                    self::format_datetime(
                        $display_date
                    )
                )
                . '</time>';
        }

        if ( ! empty( $notification->last_error ) ) {
            echo '<div class="gfcb-notification-error">';
            echo '<b>خطای آخر:</b> ';
            echo esc_html(
                (string) $notification->last_error
            );
            echo '</div>';
        }

        echo '</div>';
        echo '</article>';
    }

    private static function notification_display_message(
        object $notification
    ): string {
        if (
            class_exists(
                'GFCB_Notification_Queue'
            )
            && method_exists(
                'GFCB_Notification_Queue',
                'display_message'
            )
        ) {
            return GFCB_Notification_Queue::display_message(
                $notification
            );
        }

        return (string) (
            $notification->message
            ?? ''
        );
    }

    private static function mask_mobile(
        string $mobile
    ): string {
        $mobile = trim(
            $mobile
        );

        $length = strlen(
            $mobile
        );

        if ( $length <= 7 ) {
            return $mobile;
        }

        return substr(
            $mobile,
            0,
            4
        )
            . str_repeat(
                '•',
                max(
                    3,
                    $length - 7
                )
            )
            . substr(
                $mobile,
                -3
            );
    }

    private static function render_admin_note(
        object $reservation
    ): void {
        echo '<section class="gfcb-order-card">';
        echo '<div class="gfcb-order-card-head">';
        echo '<h2>یادداشت داخلی مدیر</h2>';
        echo '</div>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_reservation_action',
            'gfcb_rsv_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_reservation_action">';
        echo '<input type="hidden" name="do" value="save_note">';
        echo '<input type="hidden" name="rid" value="'
            . esc_attr( (int) $reservation->id )
            . '">';

        echo '<textarea name="admin_note" rows="4" placeholder="یادداشت داخلی؛ به مشتری نمایش داده نمی‌شود">'
            . esc_textarea(
                (string) (
                    $reservation->admin_note
                    ?? ''
                )
            )
            . '</textarea>';

        echo '<p>';
        echo '<button type="submit" class="button button-primary">ذخیره یادداشت</button>';
        echo '</p>';
        echo '</form>';
        echo '</section>';
    }

    private static function render_sidebar_financial(
        object $reservation,
        ?object $transaction
    ): void {
        $financial = GFCB_Order_Financials::breakdown(
            $reservation
        );

        echo '<section class="gfcb-sidebar-card gfcb-sidebar-financial">';

        echo '<div class="gfcb-sidebar-card-head">';
        echo '<span class="dashicons dashicons-chart-pie" aria-hidden="true"></span>';
        echo '<h2>خلاصه مالی</h2>';
        echo '</div>';

        foreach ( $financial['cost_rows'] as $row ) {
            self::render_sidebar_financial_row(
                (string) $row['label'],
                (float) $row['amount'],
                (string) $financial['currency_label'],
                (string) (
                    $row['kind'] ?? ''
                )
            );
        }

        echo '<div class="gfcb-sidebar-financial-total">';
        echo '<span>مبلغ نهایی سفارش</span>';
        echo '<strong>'
            . esc_html(
                number_format_i18n(
                    (float) $financial['amount']
                )
            )
            . ' '
            . esc_html(
                (string) $financial['currency_label']
            )
            . '</strong>';
        echo '</div>';

        if ( ! empty( $financial['payment_rows'] ) ) {
            echo '<div class="gfcb-sidebar-card-head gfcb-sidebar-financial-subhead">';
            echo '<span class="dashicons dashicons-money-alt" aria-hidden="true"></span>';
            echo '<h3>نحوه پرداخت</h3>';
            echo '</div>';

            foreach ( $financial['payment_rows'] as $row ) {
                self::render_sidebar_financial_row(
                    (string) $row['label'],
                    (float) $row['amount'],
                    (string) $financial['currency_label'],
                    'payment'
                );
            }
        }

        if ( is_array( $financial['refund_row'] ) ) {
            self::render_sidebar_financial_row(
                (string) $financial['refund_row']['label'],
                (float) $financial['refund_row']['amount'],
                (string) $financial['currency_label'],
                'refund'
            );
        }

        if ( $transaction ) {
            echo '<div class="gfcb-sidebar-transaction">';

            echo '<span>آخرین تراکنش</span>';

            echo '<b>'
                . esc_html(
                    self::transaction_status_label(
                        (string) (
                            $transaction->status
                            ?? ''
                        )
                    )
                )
                . '</b>';

            if ( ! empty( $transaction->ref_id ) ) {
                echo '<small dir="ltr">'
                    . esc_html(
                        (string) $transaction->ref_id
                    )
                    . '</small>';
            }

            echo '</div>';
        }

        echo '</section>';
    }

    private static function render_sidebar_reschedule_adjustments(
        object $reservation
    ): void {
        if (
            ! class_exists(
                'GFCB_Reschedule_Adjustments'
            )
        ) {
            return;
        }

        $adjustments = GFCB_Reschedule_Adjustments::get_for_reservation(
            (int) $reservation->id
        );

        if ( empty( $adjustments ) ) {
            return;
        }

        $currency = $reservation->currency === 'IRR'
            ? 'ریال'
            : 'تومان';

        $type_labels = GFCB_Reschedule_Adjustments::type_labels();
        $status_labels = GFCB_Reschedule_Adjustments::status_labels();
        $method_labels = GFCB_Reschedule_Adjustments::method_labels();

        echo '<section class="gfcb-sidebar-card gfcb-sidebar-adjustments">';

        echo '<div class="gfcb-sidebar-card-head">';
        echo '<span class="dashicons dashicons-money-alt" aria-hidden="true"></span>';
        echo '<h2>اختلاف‌های مالی تغییر رزرو</h2>';
        echo '</div>';

        foreach (
            array_slice(
                $adjustments,
                0,
                5
            )
            as $adjustment
        ) {
            $type = sanitize_key(
                (string) (
                    $adjustment->adjustment_type
                    ?? ''
                )
            );

            $status = sanitize_key(
                (string) (
                    $adjustment->status
                    ?? ''
                )
            );

            $method = sanitize_key(
                (string) (
                    $adjustment->method
                    ?? ''
                )
            );

            echo '<div class="gfcb-sidebar-transaction">';

            echo '<span>نوع تسویه</span>';
            echo '<b>'
                . esc_html(
                    $type_labels[ $type ]
                    ?? $type
                )
                . '</b>';

            echo '<span>مبلغ اختلاف</span>';
            echo '<b>'
                . esc_html(
                    number_format_i18n(
                        (float) (
                            $adjustment->difference_amount
                            ?? 0
                        )
                    )
                )
                . ' '
                . esc_html( $currency )
                . '</b>';
                
            echo '<span>مبلغ قبلی سفارش</span>';
            echo '<b>'
                . esc_html(
                    number_format_i18n(
                        (float) (
                            $adjustment->old_amount
                            ?? 0
                        )
                    )
                )
                . ' '
                . esc_html( $currency )
                . '</b>';

            echo '<span>مبلغ جدید سفارش</span>';
            echo '<b>'
                . esc_html(
                    number_format_i18n(
                        (float) (
                            $adjustment->new_amount
                            ?? 0
                        )
                    )
                )
                . ' '
                . esc_html( $currency )
                . '</b>';

            echo '<span>وضعیت</span>';
            echo '<b>'
                . esc_html(
                    $status_labels[ $status ]
                    ?? $status
                )
                . '</b>';

            if ( $method !== '' ) {
                echo '<span>روش تسویه</span>';
                echo '<b>'
                    . esc_html(
                        $method_labels[ $method ]
                        ?? $method
                    )
                    . '</b>';
            }

            if (
                ! empty(
                    $adjustment->reference
                )
            ) {
                echo '<span>کد پیگیری</span>';
                echo '<b dir="ltr">'
                    . esc_html(
                        (string) $adjustment->reference
                    )
                    . '</b>';
            }

            if (
                ! empty(
                    $adjustment->settled_at
                )
            ) {
                echo '<small>';
                echo 'تسویه در '
                    . esc_html(
                        self::format_datetime(
                            (string) $adjustment->settled_at
                        )
                    );
                echo '</small>';
            }

            echo '</div>';
        }

        echo '</section>';
    }

    private static function render_sidebar_financial_row(
        string $label,
        float $amount,
        string $currency,
        string $class = ''
    ): void {
        echo '<div class="gfcb-sidebar-financial-row'
            . (
                $class !== ''
                    ? ' gfcb-sidebar-financial-row-' . esc_attr( $class )
                    : ''
            )
            . '">';

        echo '<span>'
            . esc_html( $label )
            . '</span>';

        echo '<b>'
            . (
                $amount < 0
                    ? '−'
                    : ''
            )
            . esc_html(
                number_format_i18n(
                    abs( $amount )
                )
            )
            . ' '
            . esc_html( $currency )
            . '</b>';

        echo '</div>';
    }

    private static function render_actions(
        object $reservation
    ): void {
        $reservation_id = (int) $reservation->id;
        $status         = (string) $reservation->status;

        echo '<section class="gfcb-order-actions">';
        echo '<h2>اقدامات سفارش</h2>';

        self::render_star_form(
            $reservation
        );

        if ( ! empty( $reservation->trashed_at ) ) {
            self::render_lifecycle_link(
                $reservation_id,
                'restore_trash',
                'بازیابی از سطل زباله',
                false
            );

            self::render_lifecycle_link(
                $reservation_id,
                'delete_permanently',
                'حذف دائمی',
                true
            );

            echo '</section>';
            return;
        }

        if ( $status === GFCB_Order_Status::AWAITING_REVIEW ) {
            self::render_manual_approval_form(
                $reservation
            );
        }

        if (
            GFCB_Order_Status::holds_inventory( $status )
            || GFCB_Order_Status::is_payable( $status )
        ) {
            echo '<a class="button gfcb-order-action-wide" href="#gfcb-order-cancel">پیش‌نمایش و لغو سفارش</a>';
        }

        echo '<div class="gfcb-order-actions-separator"></div>';

        self::render_lifecycle_link(
            $reservation_id,
            'trash',
            'انتقال به سطل زباله',
            true
        );

        echo '</section>';
    }

    /**
     * تاریخچه ساده سفارش از روی زمان‌های ثبت‌شده روی خود سفارش.
     */
    private static function render_sidebar_history(
        int $reservation_id
    ): void {
        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return;
        }

        $status = (string) $reservation->status;

        $decision_labels = [
            GFCB_Order_Status::CONFIRMED => 'تأیید سفارش',
            GFCB_Order_Status::REJECTED  => 'رد سفارش',
            GFCB_Order_Status::CANCELLED => 'لغو سفارش',
            GFCB_Order_Status::EXPIRED   => 'انقضای مهلت پرداخت',
        ];

        $events = [
            [ 'ایجاد سفارش', (string) $reservation->created_at, '' ],
            [ 'پرداخت موفق', (string) ( $reservation->paid_at ?? '' ), '' ],
        ];

        if ( isset( $decision_labels[ $status ] ) ) {
            $events[] = [
                $decision_labels[ $status ],
                (string) ( $reservation->decided_at ?? '' ),
                (string) ( $reservation->decision_note ?? '' ),
            ];
        }

        if ( (float) $reservation->refunded_amount > 0 ) {
            $events[] = [
                'بازگشت وجه به کیف پول',
                (string) ( $reservation->refunded_at ?? '' ),
                '',
            ];
        }

        echo '<section class="gfcb-sidebar-card gfcb-sidebar-history">';

        echo '<div class="gfcb-sidebar-card-head">';
        echo '<span class="dashicons dashicons-backup" aria-hidden="true"></span>';
        echo '<h2>تاریخچه سفارش</h2>';
        echo '</div>';

        echo '<div class="gfcb-sidebar-timeline">';

        foreach ( $events as $event ) {
            [ $label, $datetime, $note ] = $event;

            if ( $datetime === '' ) {
                continue;
            }

            echo '<div class="gfcb-sidebar-event">';
            echo '<span class="gfcb-sidebar-event-dot" aria-hidden="true"></span>';
            echo '<div class="gfcb-sidebar-event-content">';
            echo '<b>' . esc_html( $label ) . '</b>';

            if ( $note !== '' ) {
                echo '<p>'
                    . esc_html(
                        wp_trim_words( $note, 12, '…' )
                    )
                    . '</p>';
            }

            echo '<time>'
                . esc_html(
                    self::format_datetime( $datetime )
                )
                . '</time>';

            echo '</div>';
            echo '</div>';
        }

        echo '</div>';
        echo '</section>';
    }

    private static function render_star_form(
        object $reservation
    ): void {
        $is_starred = ! empty(
            $reservation->is_starred
        );

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_reservation_action',
            'gfcb_rsv_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_reservation_action">';
        echo '<input type="hidden" name="do" value="toggle_star">';
        echo '<input type="hidden" name="rid" value="'
            . esc_attr( (int) $reservation->id )
            . '">';

        echo '<button type="submit" class="button gfcb-order-action-wide">';
        echo $is_starred
            ? '★ برداشتن ستاره'
            : '☆ ستاره‌دار کردن';
        echo '</button>';
        echo '</form>';
    }


    private static function render_cancel_form(
        object $reservation
    ): void {
        $raw_ticket = $_GET['gfcb_cancel_ticket'] ?? '0';

        if (
            ! is_string( $raw_ticket )
            || ! preg_match(
                '/^(?:0|[1-9][0-9]{0,18})$/D',
                $raw_ticket
            )
        ) {
            echo '<div class="notice notice-error inline"><p>شناسه پرونده لغو معتبر نیست؛ از لینک معتبر سفارش استفاده کنید.</p></div>';
            return;
        }

        $requested_ticket_id = absint(
            $raw_ticket
        );

        if ( ! class_exists( 'GFCB_Admin_Tickets' ) ) {
            require_once GFCB_PATH
                . 'includes/admin/class-gfcb-admin-tickets.php';
        }

        echo '<details id="gfcb-order-cancel" class="gfcb-order-card gfcb-order-action-details"'
            . ( $requested_ticket_id > 0 ? ' open' : '' )
            . '>';

        echo '<summary>پیش‌نمایش و اجرای لغو سفارش</summary>';

        GFCB_Admin_Tickets::render_order_cancellation(
            $reservation,
            $requested_ticket_id
        );

        echo '</details>';
    }


    private static function render_manual_approval_form(
        object $reservation
    ): void {
        echo '<details class="gfcb-order-action-details" open>';
        echo '<summary>بررسی سفارش</summary>';

        echo '<form method="post" action="'
            . esc_url(
                admin_url( 'admin-post.php' )
            )
            . '">';

        wp_nonce_field(
            'gfcb_reservation_action',
            'gfcb_rsv_nonce'
        );

        echo '<input type="hidden" name="action" value="gfcb_reservation_action">';
        echo '<input type="hidden" name="rid" value="'
            . esc_attr( (int) $reservation->id )
            . '">';

        echo '<p class="gfcb-panel-hint">با رد سفارش، موجودی آزاد و کل مبلغ به کیف پول مشتری بازمی‌گردد.</p>';

        echo '<textarea name="approval_note" rows="2" placeholder="توضیح مدیر"></textarea>';

        echo '<textarea name="rejection_reason" rows="2" placeholder="دلیل رد سفارش"></textarea>';

        echo '<div class="gfcb-order-action-buttons">';

        echo '<button type="submit" name="do" value="approve_manual" class="button button-primary">';
        echo 'تأیید';
        echo '</button>';

        echo '<button type="submit" name="do" value="reject_manual" class="button gfcb-button-danger">';
        echo 'رد سفارش';
        echo '</button>';

        echo '</div>';
        echo '</form>';
        echo '</details>';
    }


    private static function render_lifecycle_link(
        int $reservation_id,
        string $action,
        string $label,
        bool $danger
    ): void {
        $url = wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'gfcb_reservation_action',
                    'rid'    => $reservation_id,
                    'do'     => $action,
                ],
                admin_url( 'admin-post.php' )
            ),
            'gfcb_reservation_action',
            'gfcb_rsv_nonce'
        );

        echo '<a class="button gfcb-order-action-wide'
            . ( $danger ? ' gfcb-button-danger' : '' )
            . '" href="'
            . esc_url( $url )
            . '" data-confirm="'
            . esc_attr(
                $danger
                    ? 'این عملیات انجام شود؟'
                    : ''
            )
            . '">'
            . esc_html( $label )
            . '</a>';
    }
    
    private static function render_copy_button(
        string $value,
        string $label = 'کپی'
    ): void {
        echo '<button type="button" class="gfcb-order-copy" data-copy-text="'
            . esc_attr( $value )
            . '" aria-label="'
            . esc_attr( $label )
            . '" title="'
            . esc_attr( $label )
            . '">';

        echo '<span aria-hidden="true">⧉</span>';
        echo '</button>';
    }

    private static function latest_transaction(
        int $reservation_id
    ): ?object {
        global $wpdb;

        $transaction = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::transactions_table() . '
                 WHERE reservation_id = %d
                 ORDER BY id DESC
                 LIMIT 1',
                $reservation_id
            )
        );

        return $transaction
            ?: null;
    }

    private static function calendar_type_label(
        string $type
    ): string {
        $labels = [
            'daily'   => 'روزانه',
            'hourly'  => 'ساعتی',
            'weekly'  => 'هفتگی',
            'monthly' => 'ماهانه',
        ];

        return $labels[ $type ]
            ?? 'نامشخص';
    }

    private static function format_date(
        string $gregorian_date
    ): string {
        if (
            ! preg_match(
                '/^(\d{4})-(\d{2})-(\d{2})$/',
                $gregorian_date,
                $matches
            )
        ) {
            return $gregorian_date;
        }

        [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali(
            (int) $matches[1],
            (int) $matches[2],
            (int) $matches[3]
        );

        return sprintf(
            '%04d/%02d/%02d',
            $jy,
            $jm,
            $jd
        );
    }

    private static function format_datetime(
        string $mysql_datetime
    ): string {
        $mysql_datetime = trim(
            $mysql_datetime
        );

        if ( $mysql_datetime === '' ) {
            return '—';
        }

        $timezone = wp_timezone();

        $datetime = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $mysql_datetime,
            $timezone
        );

        if ( ! $datetime ) {
            return $mysql_datetime;
        }

        [ $jy, $jm, $jd ] = GFCB_Jalali::gregorian_to_jalali(
            (int) $datetime->format( 'Y' ),
            (int) $datetime->format( 'm' ),
            (int) $datetime->format( 'd' )
        );

        return sprintf(
            '%04d/%02d/%02d - %s',
            $jy,
            $jm,
            $jd,
            $datetime->format( 'H:i' )
        );
    }
}