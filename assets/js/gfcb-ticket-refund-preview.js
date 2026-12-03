(function () {
    'use strict';

    function normalizeSearch(value) {
        var text = String(value == null ? '' : value)
            .toLowerCase();

        if (
            window.GFCB
            && typeof window.GFCB.enNum === 'function'
        ) {
            text = window.GFCB.enNum(text);
        } else {
            text = text.replace(/[۰-۹٠-٩]/g, function (digit) {
                var code = digit.charCodeAt(0);

                return String(
                    code >= 1776
                        ? code - 1776
                        : code - 1632
                );
            });
        }

        return text
            .replace(/ي/g, 'ی')
            .replace(/ك/g, 'ک')
            .replace(/[\u200c\u200d\/,\u066c\u060c\-]/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function initialize() {
        document.querySelectorAll(
            '[data-gfcb-ticket-editor]'
        ).forEach(function (form) {
            var select = form.querySelector(
                '[name="reservation_id"]'
            );

            var root = form.querySelector(
                '[data-ticket-order-preview]'
            );

            var subjectField = form.querySelector(
                '[data-gfcb-ticket-subject]'
            );

            var contextHeading = form.querySelector(
                '[data-gfcb-ticket-context-heading]'
            );

            var subjectWasEdited = false;

            if (subjectField) {
                subjectField.addEventListener('input', function () {
                    subjectWasEdited = true;
                });
            }

            function updateContextFields() {
                var radio = form.querySelector(
                    '[name="request_context"]:checked'
                );

                var context = radio ? radio.value : 'support';

                var headings = {
                    support: 'ثبت تیکت جدید',
                    order_change: 'درخواست تغییر سفارش',
                    order_cancel: 'درخواست لغو سفارش'
                };

                var subjects = {
                    support: '',
                    order_change: 'تغییر تاریخ یا مشخصات سفارش',
                    order_cancel: 'لغو سفارش و بررسی بازپرداخت'
                };

                if (contextHeading) {
                    contextHeading.textContent =
                        headings[context] || headings.support;
                }

                if (subjectField && !subjectWasEdited) {
                    subjectField.value =
                        Object.prototype.hasOwnProperty.call(subjects, context)
                            ? subjects[context]
                            : '';
                }
            }

            if (!select || !root) {
                return;
            }

            var sequence = 0;

            var orderSearch = form.querySelector(
                '[data-ticket-order-search]'
            );

            var orderSearchStatus = form.querySelector(
                '[data-ticket-order-search-status]'
            );

            var orderOptions = Array.from(select.options).map(
                function (option) {
                    return {
                        element: option,
                        value: option.value,
                        search: normalizeSearch(option.textContent)
                    };
                }
            );

            function filterOrders() {
                if (!orderSearch || !orderSearchStatus) {
                    return;
                }

                var selectedValue = select.value;
                var query = normalizeSearch(orderSearch.value);
                var tokens = query
                    ? query.split(' ')
                    : [];

                var fragment = document.createDocumentFragment();
                var matched = 0;
                var retainedSelection = false;

                orderOptions.forEach(function (item) {
                    if (item.value === '') {
                        fragment.appendChild(item.element);
                        return;
                    }

                    var matches = tokens.every(function (token) {
                        return item.search.indexOf(token) !== -1;
                    });

                    if (matches) {
                        matched++;
                    }

                    if (
                        matches
                        || item.value === selectedValue
                    ) {
                        fragment.appendChild(item.element);
                    }

                    if (
                        !matches
                        && item.value === selectedValue
                    ) {
                        retainedSelection = true;
                    }
                });

                select.replaceChildren(fragment);
                select.value = selectedValue;

                var count = matched.toLocaleString('fa-IR');

                orderSearchStatus.textContent = query
                    ? (
                        matched
                            ? count + ' سفارش مطابق جستجو'
                            : 'سفارش مطابق جستجو پیدا نشد'
                    )
                    : count
                        + ' سفارش در فهرست فعلی؛ جستجو فقط همین فهرست را فیلتر می‌کند';

                if (retainedSelection) {
                    orderSearchStatus.textContent +=
                        '؛ سفارش انتخاب‌شده همچنان حفظ شده است';
                }

                orderSearchStatus.hidden = false;
            }

            if (
                orderSearch
                && orderSearchStatus
                && orderOptions.length > 1
            ) {
                orderSearch.hidden = false;

                orderSearch.addEventListener(
                    'input',
                    filterOrders
                );

                orderSearch.addEventListener(
                    'keydown',
                    function (event) {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            select.focus();
                        }
                    }
                );

                filterOrders();
            }

            function showText(text, error) {
                root.replaceChildren();

                var message = document.createElement('div');

                message.className = 'gfcb-account-notice is-'
                    + (error ? 'error' : 'info');

                message.textContent = text;
                root.appendChild(message);
                root.hidden = false;
            }

            function refresh() {
                var current = ++sequence;

                var radio = form.querySelector(
                    '[name="request_context"]:checked'
                );

                var context = radio ? radio.value : '';
                var needsOrder = context === 'order_cancel'
                    || context === 'order_change';

                select.required = needsOrder;

                if (select.options.length) {
                    select.options[0].textContent = needsOrder
                        ? 'سفارش را انتخاب کنید'
                        : 'بدون ارتباط با رزرو';
                }

                root.removeAttribute('aria-busy');

                if (!/^[1-9][0-9]*$/.test(select.value)) {
                    root.hidden = true;
                    root.replaceChildren();
                    return;
                }

                showText('در حال دریافت مشخصات سفارش…', false);
                root.setAttribute('aria-busy', 'true');

                var data = new URLSearchParams();

                data.set('action', 'gfcb_ticket_order_preview');
                data.set(
                    'nonce',
                    form.getAttribute('data-preview-nonce') || ''
                );
                data.set('reservation_id', select.value);
                data.set('request_context', context || 'support');

                fetch(
                    form.getAttribute('data-preview-url'),
                    {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                        },
                        body: data.toString()
                    }
                ).then(function (response) {
                    return response.json();
                }).then(function (response) {
                    if (current !== sequence) {
                        return;
                    }

                    if (
                        !response
                        || !response.success
                        || !response.data
                        || typeof response.data.html !== 'string'
                    ) {
                        throw new Error(
                            response
                            && response.data
                            && response.data.message
                                ? response.data.message
                                : 'دریافت سفارش انجام نشد؛ صفحه را تازه کنید.'
                        );
                    }

                    root.innerHTML = response.data.html;
                    root.hidden = false;
                }).catch(function (error) {
                    if (current === sequence) {
                        showText(
                            error.message
                            || 'دریافت مشخصات انجام نشد.',
                            true
                        );
                    }
                }).finally(function () {
                    if (current === sequence) {
                        root.removeAttribute('aria-busy');
                    }
                });
            }

            select.addEventListener('change', function () {
                filterOrders();
                refresh();
            });

            form.querySelectorAll(
                '[name="request_context"]'
            ).forEach(function (radio) {
                radio.addEventListener('change', function () {
                    updateContextFields();
                    refresh();
                });
            });

            refresh();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initialize
        );
    } else {
        initialize();
    }
}());