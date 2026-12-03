(function () {
    'use strict';

    function closest(element, selector) {
        return element && element.closest
            ? element.closest(selector)
            : null;
    }

    var activeQr = null;
    var qrFrame = 0;
    var qrPopupCount = 0;

    function closeQr(restoreFocus) {
        if (qrFrame) {
            window.cancelAnimationFrame(qrFrame);
            qrFrame = 0;
        }

        if (!activeQr) {
            return;
        }

        var previous = activeQr;
        activeQr = null;

        previous.popup.hidden = true;
        previous.popup.style.visibility = '';
        previous.button.setAttribute('aria-expanded', 'false');

        if (previous.anchor.isConnected) {
            previous.anchor.appendChild(previous.popup);
        } else {
            previous.popup.remove();
        }

        if (
            restoreFocus
            && previous.button.isConnected
        ) {
            try {
                previous.button.focus({
                    preventScroll: true
                });
            } catch (error) {}
        }
    }

    function positionQr() {
        qrFrame = 0;

        if (!activeQr) {
            return;
        }

        var button = activeQr.button;
        var rect = button.getBoundingClientRect();
        var width = document.documentElement.clientWidth;
        var height = window.innerHeight;

        if (
            !button.isConnected
            || !button.getClientRects().length
            || rect.bottom < 0
            || rect.top > height
            || rect.right < 0
            || rect.left > width
        ) {
            closeQr(false);
            return;
        }

        var size = activeQr.popup.getBoundingClientRect();

        var left = Math.max(
            12,
            Math.min(
                rect.right - size.width,
                width - size.width - 12
            )
        );

        var top = rect.bottom + 8;

        if (top + size.height > height - 12) {
            top = rect.top - size.height - 8;
        }

        top = Math.max(
            12,
            Math.min(
                top,
                height - size.height - 12
            )
        );

        activeQr.popup.style.left = Math.round(left) + 'px';
        activeQr.popup.style.top = Math.round(top) + 'px';
    }

    function scheduleQrPosition() {
        if (
            activeQr
            && !qrFrame
        ) {
            qrFrame = window.requestAnimationFrame(
                positionQr
            );
        }
    }

    function toggleQr(button, root) {
        if (
            activeQr
            && activeQr.button === button
        ) {
            closeQr(false);
            return;
        }

        closeQr(false);

        var anchor = button.parentNode;
        var popup = anchor.querySelector('.gfcb-qr-pop');

        if (!popup) {
            return;
        }

        buildQr(root);

        var theme = window.getComputedStyle(root);

        [
            '--gfcb-card',
            '--gfcb-line',
            '--gfcb-text',
            '--gfcb-text-soft'
        ].forEach(function (name) {
            var value = theme.getPropertyValue(name).trim();

            if (value) {
                popup.style.setProperty(name, value);
            } else {
                popup.style.removeProperty(name);
            }
        });

        popup.style.fontFamily = theme.fontFamily;

        if (!popup.id) {
            var id;

            do {
                id = 'gfcb-order-qr-' + String(++qrPopupCount);
            } while (document.getElementById(id));

            popup.id = id;
        }

        popup.setAttribute('dir', 'rtl');
        popup.setAttribute('role', 'region');
        popup.setAttribute('aria-label', 'کد QR پیگیری رزرو');

        button.setAttribute('aria-controls', popup.id);

        popup.style.visibility = 'hidden';

        activeQr = {
            button: button,
            popup: popup,
            anchor: anchor
        };

        document.body.appendChild(popup);

        popup.hidden = false;
        button.setAttribute('aria-expanded', 'true');

        positionQr();

        if (
            activeQr
            && activeQr.popup === popup
        ) {
            popup.style.visibility = 'visible';
        }
    }

    function buildQr(root) {
        if (!root) {
            return;
        }

        root
            .querySelectorAll(
                '.gfcb-my-qr-box[data-qr]'
            )
            .forEach(function (element) {
                if (element.dataset.qrDone === '1') {
                    return;
                }

                if (typeof window.QRCode === 'undefined') {
                    element.textContent = 'کتابخانه QR در دسترس نیست.';
                    return;
                }

                var value = element.getAttribute('data-qr') || '';

                if (!value) {
                    return;
                }

                element.textContent = '';

                try {
                    new window.QRCode(
                        element,
                        {
                            text: value,
                            width: 128,
                            height: 128,
                            correctLevel: window.QRCode.CorrectLevel.M
                        }
                    );

                    element.dataset.qrDone = '1';

                } catch (error) {
                    delete element.dataset.qrDone;

                    element.textContent = 'ساخت QR انجام نشد؛ صفحه را تازه کنید.';
                }
            });
    }

    function printReservation(root) {
        if (!root) {
            return;
        }

        function message(text) {
            var node = document.createElement('div');

            node.className = 'gfcb-toast is-error';
            node.setAttribute('role', 'alert');
            node.textContent = text;

            document.body.appendChild(node);

            window.requestAnimationFrame(function () {
                node.classList.add('is-show');
            });

            window.setTimeout(function () {
                node.remove();
            }, 4000);
        }

        var cards = [];

        [
            '.gfcb-my-summary-grid',
            '.gfcb-my-finance-detailed',
            '.gfcb-my-customer-grid',
            '.gfcb-my-items-modern',
            '.gfcb-my-addon-row'
        ].forEach(function (selector) {
            var element = root.querySelector(selector);

            var card = element
                ? element.closest('.gfcb-my-single-card')
                : null;

            if (
                card
                && root.contains(card)
                && cards.indexOf(card) === -1
            ) {
                cards.push(card);
            }
        });

        if (!cards.length) {
            message('اطلاعات لازم برای چاپ رسید در دسترس نیست.');
            return;
        }

        var popup = window.open(
            '',
            '_blank',
            'width=980,height=900'
        );

        if (!popup) {
            message('مرورگر پنجره چاپ را مسدود کرده است؛ اجازه بازشدن پنجره را فعال کنید.');
            return;
        }

        try {
            buildQr(root);

            var qrBox = root.querySelector(
                '.gfcb-my-qr-box[data-qr-done="1"]'
            );

            var qrSource = '';

            if (qrBox) {
                var canvas = qrBox.querySelector('canvas');

                if (canvas) {
                    try {
                        qrSource = canvas.toDataURL('image/png');
                    } catch (error) {}
                }

                if (!qrSource) {
                    var image = qrBox.querySelector('img');

                    qrSource = image
                        ? image.src
                        : '';
                }
            }

            popup.document.open();

            popup.document.write(
                '<!doctype html>'
                + '<html lang="fa" dir="rtl">'
                + '<head>'
                + '<meta charset="utf-8">'
                + '<title>رسید رزرو</title>'
                + '</head>'
                + '<body></body>'
                + '</html>'
            );

            popup.document.close();

            var doc = popup.document;
            var style = doc.createElement('style');

            style.textContent = `
                @page {
                    size: A4 portrait;
                    margin: 12mm;
                }

                * {
                    box-sizing: border-box;
                }

                body {
                    margin: 0;
                    padding: 24px;
                    direction: rtl;
                    background: #fff;
                    color: #172033;
                    font: 11px/1.7 Tahoma, Arial, sans-serif;
                }

                h1 {
                    margin: 0;
                    font-size: 20px;
                    line-height: 1.6;
                    overflow-wrap: anywhere;
                }

                h3 {
                    margin: 0;
                    font-size: 13px;
                    line-height: 1.7;
                }

                .receipt-head {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr) auto auto;
                    align-items: center;
                    gap: 14px;
                    margin-bottom: 12px;
                    padding: 12px 14px;
                    border: 1px solid #dfe4ed;
                    border-bottom: 3px solid #6366f1;
                    border-radius: 12px;
                    background: #f8fafc;
                    break-inside: avoid;
                }

                .receipt-head > div:first-child {
                    min-width: 0;
                }

                .receipt-head p {
                    margin: 5px 0 0;
                    color: #64748b;
                    font-size: 10px;
                    line-height: 1.8;
                    overflow-wrap: anywhere;
                }

                .receipt-head .receipt-meta {
                    color: #334155;
                    font-weight: bold;
                }

                .receipt-status {
                    align-self: start;
                    max-width: 160px;
                    padding: 5px 10px;
                    border-radius: 999px;
                    font-size: 10px;
                    line-height: 1.8;
                    text-align: center;
                    overflow-wrap: anywhere;
                }

                .receipt-grid {
                    display: grid;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    align-items: start;
                    gap: 12px;
                }

                .receipt-card {
                    min-width: 0;
                    padding: 12px;
                    border: 1px solid #dfe4ed;
                    border-radius: 10px;
                    background: #fff;
                }

                .receipt-card.wide {
                    grid-column: 1 / -1;
                }

                .gfcb-my-card-heading {
                    margin-bottom: 9px;
                    padding-bottom: 7px;
                    border-bottom: 1px solid #e5e7eb;
                    break-after: avoid;
                }

                .gfcb-my-card-heading span {
                    color: #64748b;
                    font-size: 9px;
                }

                .gfcb-my-summary-grid {
                    display: grid;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 7px;
                }

                .gfcb-my-customer-grid {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 7px;
                }

                .gfcb-my-summary-field,
                .gfcb-my-customer-field {
                    min-width: 0;
                    padding: 7px 9px;
                    border: 1px solid #e5e7eb;
                    border-radius: 7px;
                    background: #f8fafc;
                    break-inside: avoid;
                }

                .gfcb-my-summary-label,
                .gfcb-my-customer-field > span {
                    display: block;
                    color: #64748b;
                    font-size: 9px;
                    line-height: 1.7;
                }

                .gfcb-my-summary-field b,
                .gfcb-my-customer-field > div {
                    display: block;
                    margin-top: 3px;
                    min-width: 0;
                    font-size: 11px;
                    line-height: 1.8;
                    text-align: start;
                    overflow-wrap: anywhere;
                    unicode-bidi: isolate;
                }

                .gfcb-my-customer-field.is-ltr > div {
                    direction: ltr;
                    text-align: left;
                }

                .gfcb-my-customer-field a {
                    max-width: 100%;
                    color: inherit;
                    overflow-wrap: anywhere;
                }

                .gfcb-my-field-prices {
                    margin-top: 8px;
                    padding-top: 7px;
                    border-top: 1px solid #e5e7eb;
                }

                .gfcb-my-field-prices h4 {
                    margin: 0 0 4px;
                    font-size: 11px;
                }

                .gfcb-my-field-prices > div {
                    display: flex;
                    align-items: baseline;
                    justify-content: space-between;
                    gap: 12px;
                    padding: 4px 0;
                    break-inside: avoid;
                }

                .gfcb-my-finance {
                    border: 1px solid #e5e7eb;
                    border-radius: 10px;
                    overflow: hidden;
                }

                .gfcb-my-finance > div {
                    display: flex;
                    align-items: baseline;
                    justify-content: space-between;
                    gap: 12px;
                    padding: 7px 10px;
                    border-bottom: 1px solid #e5e7eb;
                    break-inside: avoid;
                }

                .gfcb-my-finance .is-total {
                    color: #fff;
                    background: #6366f1;
                    font-weight: bold;
                }

                .gfcb-my-finance .gfcb-my-finance-section-title {
                    color: #64748b;
                    background: #f8fafc;
                }

                .gfcb-my-payment-meta {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 8px;
                    margin-top: 12px;
                }

                .gfcb-my-payment-meta > div {
                    min-width: 0;
                    padding: 8px;
                    border: 1px solid #e5e7eb;
                    border-radius: 8px;
                }

                .gfcb-my-payment-meta span {
                    display: block;
                    color: #64748b;
                    font-size: 9px;
                }

                .gfcb-my-payment-meta b {
                    display: block;
                    margin-top: 5px;
                    font-size: 10px;
                    overflow-wrap: anywhere;
                }

                .gfcb-my-chip-list {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 10px;
                }

                .gfcb-my-unit-chip {
                    padding: 10px 14px;
                    border: 1px solid #dfe4ed;
                    border-radius: 9px;
                    break-inside: avoid;
                }

                .gfcb-my-unit-chip small {
                    display: block;
                    color: #64748b;
                }

                .gfcb-my-addons-table {
                    min-width: 0;
                    border: 1px solid #e5e7eb;
                    border-radius: 8px;
                }

                .gfcb-my-addons-head,
                .gfcb-my-addon-row {
                    display: grid;
                    grid-template-columns:
                        minmax(0, 1.5fr)
                        minmax(0, 0.9fr)
                        32px
                        minmax(0, 1fr)
                        minmax(0, 1fr);
                    gap: 6px;
                    align-items: center;
                    padding: 6px 8px;
                    font-size: 10px;
                    line-height: 1.7;
                }

                .gfcb-my-addons-head {
                    color: #64748b;
                    background: #f8fafc;
                    font-weight: bold;
                }

                .gfcb-my-addon-row {
                    border-top: 1px solid #e5e7eb;
                    break-inside: avoid;
                }

                .gfcb-my-addons-head > *,
                .gfcb-my-addon-row > * {
                    min-width: 0;
                    overflow-wrap: anywhere;
                }

                .gfcb-my-addons-total {
                    display: flex;
                    align-items: baseline;
                    justify-content: space-between;
                    gap: 12px;
                    padding: 7px 8px;
                    border-top: 1px solid #e5e7eb;
                    font-weight: bold;
                    break-inside: avoid;
                }

                .receipt-qr {
                    width: 124px;
                    margin: 0;
                    color: #64748b;
                    font-size: 9px;
                    line-height: 1.7;
                    text-align: center;
                    break-inside: avoid;
                }

                .receipt-qr img {
                    display: block;
                    width: 112px;
                    height: 112px;
                    margin: 0 auto 4px;
                    padding: 6px;
                    border: 1px solid #e5e7eb;
                    border-radius: 8px;
                    background: #fff;
                }

                a {
                    color: inherit;
                    text-decoration: none;
                }

                button,
                form,
                .gfcb-no-print {
                    display: none !important;
                }

                @media print {
                    body {
                        padding: 0;
                    }

                    * {
                        print-color-adjust: exact;
                        -webkit-print-color-adjust: exact;
                    }
                }
            `;

            doc.head.appendChild(style);

            var header = doc.createElement('header');
            header.className = 'receipt-head';

            var info = doc.createElement('div');
            var title = doc.createElement('h1');

            var heading = root.querySelector(
                '.gfcb-my-single-head h2'
            );

            title.textContent = heading
                ? heading.textContent.trim()
                : 'رسید رزرو';

            doc.title = title.textContent;
            info.appendChild(title);

            var bookingMeta = root.querySelector(
                '.gfcb-my-single-meta'
            );

            if (bookingMeta) {
                var meta = doc.createElement('p');

                meta.className = 'receipt-meta';
                meta.textContent = bookingMeta.textContent
                    .replace(/\s+/g, ' ')
                    .trim();

                info.appendChild(meta);
            }

            var timestamp = doc.createElement('p');

            timestamp.textContent = 'رسید رزرو — زمان چاپ: '
                + new Date().toLocaleString('fa-IR');

            info.appendChild(timestamp);
            header.appendChild(info);

            var badge = root.querySelector(
                '.gfcb-my-single-status .gfcb-my-status'
            );

            if (badge) {
                var state = doc.createElement('strong');
                var colors = window.getComputedStyle(badge);

                state.className = 'receipt-status';
                state.textContent = badge.textContent.trim();
                state.style.backgroundColor = colors.backgroundColor;
                state.style.color = colors.color;

                header.appendChild(state);
            }

            doc.body.appendChild(header);

            var main = doc.createElement('main');
            main.className = 'receipt-grid';

            cards.forEach(function (card) {
                var copy = doc.importNode(card, true);

                copy
                    .querySelectorAll(
                        'button,form,script,.gfcb-no-print,.gfcb-my-copy-placeholder,[hidden]'
                    )
                    .forEach(function (element) {
                        element.remove();
                    });

                copy.className = 'receipt-card'
                    + (
                        card.querySelector(
                            '.gfcb-my-customer-grid,.gfcb-my-items-modern,.gfcb-my-addons-table'
                        )
                            ? ' wide'
                            : ''
                    );

                main.appendChild(copy);
            });

            doc.body.appendChild(main);

            var qrPanel = doc.createElement('div');
            qrPanel.className = 'receipt-qr';

            if (qrSource) {
                var qrImage = doc.createElement('img');

                qrImage.src = qrSource;
                qrImage.alt = 'QR پیگیری رزرو';

                qrPanel.appendChild(qrImage);
            }

            var caption = doc.createElement('div');

            caption.textContent = qrSource
                ? 'اسکن برای پیگیری رزرو'
                : 'پیگیری از بخش رزروهای من';

            qrPanel.appendChild(caption);
            header.appendChild(qrPanel);

            var images = Array.from(doc.images).map(function (image) {
                return new Promise(function (resolve) {
                    if (image.complete) {
                        resolve();
                    } else {
                        image.addEventListener(
                            'load',
                            resolve,
                            { once: true }
                        );

                        image.addEventListener(
                            'error',
                            resolve,
                            { once: true }
                        );
                    }
                });
            });

            var ready = Promise.all(images)
                .then(function () {
                    return doc.fonts && doc.fonts.ready
                        ? doc.fonts.ready
                        : Promise.resolve();
                })
                .catch(function () {});

            var timer;

            var deadline = new Promise(function (resolve) {
                timer = window.setTimeout(resolve, 4000);
            });

            Promise.race([ready, deadline])
                .then(function () {
                    window.clearTimeout(timer);

                    if (popup.closed) {
                        return;
                    }

                    popup.focus();

                    window.setTimeout(function () {
                        if (popup.closed) {
                            return;
                        }

                        try {
                            popup.print();
                        } catch (error) {
                            message('مرورگر اجازه اجرای چاپ را نداد.');
                        }
                    }, 100);
                })
                .catch(function () {
                    message('آماده‌سازی پنجره چاپ کامل نشد.');
                });

        } catch (error) {
            if (!popup.closed) {
                popup.close();
            }

            message('ساخت رسید چاپی انجام نشد؛ صفحه را تازه و دوباره تلاش کنید.');
        }
    }

    document.addEventListener(
        'click',
        function (event) {
            var qrButton = closest(
                event.target,
                '.gfcb-qr-toggle'
            );

            if (qrButton) {
                event.preventDefault();

                var root = closest(
                    qrButton,
                    '.gfcb-my-single'
                );

                if (root) {
                    toggleQr(
                        qrButton,
                        root
                    );
                }

                return;
            }

            var printButton = closest(
                event.target,
                '.gfcb-my-print-btn'
            );

            if (printButton) {
                event.preventDefault();

                var printRoot = closest(
                    printButton,
                    '.gfcb-my-single'
                );

                if (printRoot) {
                    closeQr(false);

                    printReservation(
                        printRoot
                    );
                }

                return;
            }

            if (
                activeQr
                && !activeQr.popup.contains(event.target)
                && !activeQr.button.contains(event.target)
            ) {
                closeQr(false);
            }
        }
    );

    document.addEventListener(
        'keydown',
        function (event) {
            if (
                event.key === 'Escape'
                && activeQr
            ) {
                event.preventDefault();
                closeQr(true);
            }
        }
    );

    window.addEventListener(
        'scroll',
        scheduleQrPosition,
        true
    );

    window.addEventListener(
        'resize',
        scheduleQrPosition
    );

    function bootQr() {
        document
            .querySelectorAll(
                '.gfcb-my-single'
            )
            .forEach(buildQr);
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            bootQr,
            {
                once: true
            }
        );
    } else {
        bootQr();
    }
}());