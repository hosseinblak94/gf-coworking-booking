(function($){
    'use strict';

    function copyText(text){
        text = String(text || '');

        if (!text) {
            return Promise.reject();
        }

        if (
            navigator.clipboard
            && navigator.clipboard.writeText
        ) {
            return navigator.clipboard.writeText(text);
        }

        return new Promise(function(resolve, reject){
            var input = document.createElement('textarea');

            input.value = text;
            input.setAttribute('readonly', 'readonly');
            input.style.position = 'fixed';
            input.style.opacity = '0';

            document.body.appendChild(input);
            input.select();

            try {
                document.execCommand('copy');
                document.body.removeChild(input);
                resolve();
            } catch (error) {
                document.body.removeChild(input);
                reject(error);
            }
        });
    }

    $(document).on(
        'click',
        '.gfcb-order-copy',
        function(){
            var $button = $(this);

            copyText(
                $button.attr('data-copy-text') || ''
            ).then(function(){
                var oldTitle = $button.attr('title') || 'کپی';

                $button
                    .addClass('is-copied')
                    .attr('title', 'کپی شد')
                    .find('span')
                    .text('✓');

                window.setTimeout(function(){
                    $button
                        .removeClass('is-copied')
                        .attr('title', oldTitle)
                        .find('span')
                        .text('⧉');
                }, 1200);
            });
        }
    );

    $(document).on(
        'click',
        '[data-confirm]',
        function(e){
            var message = String(
                $(this).attr('data-confirm') || ''
            );

            if (
                message
                && !window.confirm(message)
            ) {
                e.preventDefault();
            }
        }
    );

    $(document).on(
        'click',
        '.gfcb-print-receipt-btn',
        function(e){
            e.preventDefault();

            var $button = $(this);

            var reservationId = String(
                $button.attr('data-reservation-id') || ''
            );

            var nonce = String(
                $button.attr('data-nonce') || ''
            );

            if (
                !reservationId
                || !nonce
            ) {
                window.alert(
                    'اطلاعات لازم برای چاپ رسید کامل نیست.'
                );

                return;
            }

            var printWindow = window.open(
                '',
                '_blank',
                'width=820,height=1000'
            );

            if (!printWindow) {
                window.alert(
                    'مرورگر پنجره چاپ را مسدود کرده است.'
                );

                return;
            }

            printWindow.document.open();
            printWindow.document.write(
                '<!doctype html>'
                + '<html lang="fa" dir="rtl">'
                + '<head><meta charset="utf-8">'
                + '<title>در حال دریافت رسید</title></head>'
                + '<body style="font-family:tahoma,Arial,sans-serif;direction:rtl;padding:32px;text-align:center;">'
                + 'در حال دریافت اطلاعات رسید...'
                + '</body></html>'
            );
            printWindow.document.close();

            $button
                .prop('disabled', true)
                .addClass('is-loading');

            $.post(
                GFCB_DETAIL.ajaxUrl,
                {
                    action: 'gfcb_get_reservation_receipt',
                    reservation_id: reservationId,
                    nonce: nonce
                }
            )
            .done(function(response){
                if (
                    !response
                    || !response.success
                    || !response.data
                    || !response.data.html
                ) {
                    throw new Error(
                        response
                        && response.data
                        && response.data.message
                            ? response.data.message
                            : 'دریافت رسید ناموفق بود.'
                    );
                }

                var receiptHtml = response.data.html;

                var documentHtml = '<!doctype html>'
                    + '<html lang="fa" dir="rtl">'
                    + '<head>'
                    + '<meta charset="utf-8">'
                    + '<title>رسید رزرو</title>'
                    + '<style>'
                    + 'body{font-family:tahoma,Arial,sans-serif;direction:rtl;margin:0;padding:28px;color:#172033;background:#fff;}'
                    + '.gfcb-print-receipt{max-width:760px;margin:auto;}'
                    + '.gfcb-pr-head{display:flex;justify-content:space-between;border-bottom:2px solid #e5e7eb;padding-bottom:14px;margin-bottom:16px;}'
                    + '.gfcb-pr-grid,.gfcb-adm-customer-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;}'
                    + '.gfcb-pr-card,.gfcb-adm-customer-field,.gfcb-adm-unit-chip{padding:12px;border:1px solid #e5e7eb;border-radius:10px;}'
                    + '.gfcb-adm-unit-grid{display:flex;flex-wrap:wrap;gap:8px;}'
                    + '.gfcb-pr-alert{margin:14px 0;padding:12px;border:1px solid #fde68a;background:#fffbeb;border-radius:10px;}'
                    + '.gfcb-pr-qr{text-align:center;margin-top:18px;}'
                    + '.gfcb-pr-qr-box{display:inline-flex;padding:10px;border:1px solid #e5e7eb;border-radius:12px;}'
                    + '@media(max-width:600px){.gfcb-pr-grid,.gfcb-adm-customer-grid{grid-template-columns:1fr;}}'
                    + '</style>'
                    + '</head>'
                    + '<body>'
                    + receiptHtml
                    + '</body>'
                    + '</html>';

                printWindow.document.open();
                printWindow.document.write(documentHtml);
                printWindow.document.close();

                function runPrint(){
                    window.setTimeout(function(){
                        printWindow.focus();
                        printWindow.print();
                    }, 300);
                }

                var qrWrap = printWindow.document.querySelector(
                    '.gfcb-pr-qr'
                );

                if (!qrWrap) {
                    runPrint();
                    return;
                }

                var qrText = qrWrap.getAttribute(
                    'data-qr'
                ) || '';

                var qrBox = qrWrap.querySelector(
                    '.gfcb-pr-qr-box'
                );

                if (
                    !qrText
                    || !qrBox
                    || !GFCB_DETAIL.qrScript
                ) {
                    runPrint();
                    return;
                }

                var script = printWindow.document.createElement(
                    'script'
                );

                script.src = GFCB_DETAIL.qrScript;

                script.onload = function(){
                    try {
                        if (printWindow.QRCode) {
                            new printWindow.QRCode(
                                qrBox,
                                {
                                    text: qrText,
                                    width: 160,
                                    height: 160
                                }
                            );
                        }
                    } catch (error) {}

                    runPrint();
                };

                script.onerror = runPrint;

                printWindow.document.head.appendChild(
                    script
                );
            })
            .fail(function(xhr){
                printWindow.close();

                var message = 'خطا در دریافت رسید.';

                if (
                    xhr
                    && xhr.responseJSON
                    && xhr.responseJSON.data
                    && xhr.responseJSON.data.message
                ) {
                    message = xhr.responseJSON.data.message;
                }

                window.alert(message);
            })
            .always(function(){
                $button
                    .prop('disabled', false)
                    .removeClass('is-loading');
            });
        }
    );
    

    function jalaliDisplayDate(gregorianDate){
        gregorianDate = String(
            gregorianDate || ''
        ).trim();

        if (
            !/^\d{4}-\d{2}-\d{2}$/.test(
                gregorianDate
            )
        ) {
            return gregorianDate;
        }

        if (
            typeof Intl === 'undefined'
            || typeof Intl.DateTimeFormat === 'undefined'
        ) {
            return gregorianDate;
        }

        var date = new Date(
            gregorianDate + 'T12:00:00'
        );

        if (
            Number.isNaN(
                date.getTime()
            )
        ) {
            return gregorianDate;
        }

        try {
            return new Intl.DateTimeFormat(
                'fa-IR-u-ca-persian',
                {
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit'
                }
            ).format(date);

        } catch (error) {
            return gregorianDate;
        }
    }

    function faDigits(value){
        return String(
            value || ''
        ).replace(
            /\d/g,
            function(digit){
                return '۰۱۲۳۴۵۶۷۸۹'[
                    Number(digit)
                ];
            }
        );
    }

    function displayRescheduleLines(
        lines,
        calendarType
    ){
        return lines.map(function(line){
            line = String(
                line || ''
            ).trim();

            if (!line) {
                return '';
            }

            if (calendarType === 'hourly') {
                var match = line.match(
                    /^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})/
                );

                if (match) {
                    return jalaliDisplayDate(
                        match[1]
                    )
                        + ' — '
                        + faDigits(
                            match[2]
                        );
                }
            }

            if (
                /^\d{4}-\d{2}-\d{2}$/.test(
                    line
                )
            ) {
                return jalaliDisplayDate(
                    line
                );
            }

            return faDigits(
                line
            );
        }).filter(function(line){
            return line !== '';
        });
    }

    
        function selectedLinesFromRescheduleWidget($form){
        var $picker = $form.find(
            '.gfcb-reschedule-calendar-picker'
        );

        var calendarType = String(
            $picker.attr('data-calendar-type') || ''
        );

        var $widget = $picker.find(
            '.gfcb-widget'
        ).first();

        if (!$widget.length) {
            return [];
        }

        var raw = String(
            $widget.find('.gfcb-input').val() || ''
        );

        var data = {};

        try {
            data = raw ? JSON.parse(raw) : {};
        } catch (error) {
            data = {};
        }

        var lines = [];

        if (calendarType === 'hourly') {
            var slots = Array.isArray(data.slots)
                ? data.slots
                : [];

            slots.forEach(function(slot){
                if (
                    slot
                    && slot.gdate
                    && slot.slot
                ) {
                    lines.push(
                        String(slot.gdate)
                        + ' '
                        + String(slot.slot).substring(0, 5)
                    );
                }
            });

        } else if (
            calendarType === 'weekly'
            || calendarType === 'monthly'
        ) {
            var anchors = Array.isArray(data.anchors)
                ? data.anchors
                : [];

            anchors.forEach(function(anchor){
                if (anchor) {
                    lines.push(
                        String(anchor)
                    );
                }
            });

        } else {
            var dates = Array.isArray(data.dates)
                ? data.dates
                : [];

            dates.forEach(function(date){
                if (date) {
                    lines.push(
                        String(date)
                    );
                }
            });
        }

        return lines;
    }

    function applyRescheduleSelection($form){
        var lines = selectedLinesFromRescheduleWidget(
            $form
        );

        if (!lines.length) {
            window.alert(
                'لطفاً زمان یا واحد جدید را از تقویم انتخاب کنید.'
            );

            return false;
        }

        $form
            .find('.gfcb-reschedule-target-units')
            .val(
                lines.join('\n')
            );

        var $picker = $form.find(
            '.gfcb-reschedule-calendar-picker'
        );

        var calendarType = String(
            $picker.attr('data-calendar-type')
            || ''
        );

        var displayLines = displayRescheduleLines(
            lines,
            calendarType
        );

        $form
            .find('.gfcb-reschedule-selected-text')
            .text(
                displayLines.join('\n')
            );

        $form
            .find('.gfcb-reschedule-selected-title')
            .text(
                'انتخاب جدید برای بررسی:'
            );

        return true;
    }

    $(document).on(
        'click',
        '.gfcb-reschedule-open-modal',
        function(){
            var $card = $(this).closest(
                '.gfcb-reschedule-preview-card'
            );

            $card
                .find('.gfcb-reschedule-modal')
                .prop('hidden', false);

            $('body').addClass(
                'gfcb-reschedule-modal-open'
            );
        }
    );

    $(document).on(
        'click',
        '.gfcb-reschedule-close-modal, .gfcb-reschedule-modal-backdrop',
        function(){
            var $modal = $(this).closest(
                '.gfcb-reschedule-modal'
            );

            $modal.prop('hidden', true);

            if (
                !$('.gfcb-reschedule-modal:not([hidden])').length
            ) {
                $('body').removeClass(
                    'gfcb-reschedule-modal-open'
                );
            }
        }
    );

    $(document).on(
        'click',
        '.gfcb-reschedule-use-selection',
        function(){
            var $form = $(this).closest(
                '.gfcb-reschedule-form'
            );

            if (
                !applyRescheduleSelection(
                    $form
                )
            ) {
                return;
            }

            $(this)
                .closest('.gfcb-reschedule-modal')
                .prop('hidden', true);

            $('body').removeClass(
                'gfcb-reschedule-modal-open'
            );
        }
    );

    $(document).on(
        'submit',
        '.gfcb-reschedule-form',
        function(event){
            if (
                !applyRescheduleSelection(
                    $(this)
                )
            ) {
                event.preventDefault();
            }
        }
    );

    $(document).on(
        'click',
        '.gfcb-reschedule-calendar-picker .gfcb-pay-btn',
        function(event){
            event.preventDefault();
            event.stopImmediatePropagation();

            window.alert(
                'این تقویم فقط برای انتخاب زمان جدید است. برای بررسی، از دکمه «بررسی موجودی و قیمت» استفاده کنید.'
            );

            return false;
        }
    );

    $(document).on(
        'keydown',
        function(event){
            if (event.key !== 'Escape') {
                return;
            }

            $('.gfcb-reschedule-modal:not([hidden])')
                .prop('hidden', true);

            $('body').removeClass(
                'gfcb-reschedule-modal-open'
            );
        }
    );
    function refreshManualNotice($form) {
        var channel = $form.find('[name="notification_channel"]').val();
        $form.find('[data-manual-channel]').each(function(){
            var $group = $(this);
            var active = $group.attr('data-manual-channel') === channel;
            $group.prop('hidden', !active).toggle(active);
            $group.find('input, textarea, select').prop('disabled', !active);
            $group.find('[data-manual-required]').prop('required', active);
        });
    }

    $(document).on(
        'change',
        '[data-gfcb-manual-notice] [name="notification_channel"]',
        function(){
            refreshManualNotice($(this).closest('form'));
        }
    );

    $(function(){
        $('[data-gfcb-manual-notice]').each(function(){
            refreshManualNotice($(this));
        });
    });
})(jQuery);