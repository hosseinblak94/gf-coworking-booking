(function () {
    'use strict';

    var initialized = new WeakSet();
    var pending = new Set();

    function normalize(value) {
        return String(value || '')
            .toLowerCase()
            .replace(/[۰-۹٠-٩]/g, function (digit) {
                var code = digit.charCodeAt(0);

                return String(
                    code >= 1776
                        ? code - 1776
                        : code - 1632
                );
            })
            .replace(/ي/g, 'ی')
            .replace(/ك/g, 'ک')
            .trim();
    }

    function readStorage(key, fallback) {
        try {
            return window.localStorage.getItem(key) || fallback;
        } catch (error) {
            return fallback;
        }
    }

    function writeStorage(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (error) {
            return;
        }
    }

    function toast(message) {
        var element = document.createElement('div');

        element.className = 'gfcb-toast is-error';
        element.textContent = message;

        document.body.appendChild(element);

        window.requestAnimationFrame(function () {
            element.classList.add('is-show');
        });

        window.setTimeout(function () {
            element.classList.remove('is-show');

            window.setTimeout(function () {
                element.remove();
            }, 300);
        }, 4000);
    }

    async function repay(root, button) {
        var rid = button.getAttribute('data-rid') || '';

        if (
            button.disabled
            || pending.has(rid)
        ) {
            return;
        }

        var ajax = root.getAttribute('data-gfcb-ajax') || '';
        var nonce = root.getAttribute('data-gfcb-nonce') || '';

        if (
            !/^[1-9][0-9]*$/.test(rid)
            || !ajax
            || !nonce
        ) {
            toast('اطلاعات پرداخت در دسترس نیست. صفحه را تازه کنید.');
            return;
        }

        var buttons = Array.from(
            root.querySelectorAll('.gfcb-repay-btn')
        ).filter(function (item) {
            return item.getAttribute('data-rid') === rid;
        });

        var snapshots = buttons.map(function (item) {
            return {
                element: item,
                html: item.innerHTML,
                disabled: item.disabled,
                busy: item.getAttribute('aria-busy')
            };
        });

        pending.add(rid);

        buttons.forEach(function (item) {
            item.disabled = true;
            item.setAttribute('aria-busy', 'true');
            item.textContent = 'در حال اتصال';
        });

        var redirecting = false;

        try {
            var body = new URLSearchParams();

            body.append('action', 'gfcb_repay');
            body.append('nonce', nonce);
            body.append('rid', rid);

            var track = button.getAttribute('data-track') || '';

            if (track) {
                body.append('tracking_code', track);
            }

            var response = await fetch(ajax, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: body.toString()
            });

            var result = await response.json();

            if (
                !response.ok
                || !result
                || !result.success
                || !result.data
                || !result.data.redirect_url
            ) {
                throw new Error(
                    result
                    && result.data
                    && typeof result.data.message === 'string'
                        ? result.data.message
                        : 'خطا در شروع پرداخت. دوباره تلاش کنید.'
                );
            }

            var destination = new URL(
                result.data.redirect_url,
                window.location.href
            );

            if (
                destination.protocol !== 'https:'
                && destination.protocol !== 'http:'
            ) {
                throw new Error('آدرس پرداخت معتبر نیست.');
            }

            window.location.assign(destination.href);
            redirecting = true;

        } catch (error) {
            toast(
                error instanceof TypeError
                || error instanceof SyntaxError
                    ? 'پاسخ معتبر از سرور دریافت نشد. دوباره تلاش کنید.'
                    : error instanceof Error
                        ? error.message
                        : 'خطا در ارتباط با سرور.'
            );

        } finally {
            if (!redirecting) {
                pending.delete(rid);

                snapshots.forEach(function (snapshot) {
                    snapshot.element.disabled = snapshot.disabled;
                    snapshot.element.innerHTML = snapshot.html;

                    if (snapshot.busy === null) {
                        snapshot.element.removeAttribute('aria-busy');
                    } else {
                        snapshot.element.setAttribute(
                            'aria-busy',
                            snapshot.busy
                        );
                    }
                });
            }
        }
    }

    function initRoot(root) {
        if (initialized.has(root)) {
            return;
        }

        var wrap = root.querySelector('.gfcb-my-list');

        if (!wrap) {
            return;
        }

        initialized.add(root);

        var cards = Array.from(
            wrap.querySelectorAll('.gfcb-my-row-line')
        );

        var tabs = Array.from(
            root.querySelectorAll('.gfcb-my-tab')
        );

        var search = root.querySelector('.gfcb-my-search');
        var sort = root.querySelector('.gfcb-my-sort');
        var noResult = root.querySelector('.gfcb-my-noresult');
        var count = root.querySelector('.gfcb-my-visible-count');

        var filterKey = 'gfcb_my_reservations_filter';
        var sortKey = 'gfcb_my_reservations_sort';

        var filter = tabs.length
            ? readStorage(filterKey, 'all')
            : 'all';

        if (
            filter !== 'all'
            && !tabs.some(function (tab) {
                return tab.getAttribute('data-filter') === filter;
            })
        ) {
            filter = 'all';
        }

        function activate() {
            tabs.forEach(function (tab) {
                var active = tab.getAttribute('data-filter') === filter;

                tab.classList.toggle('is-active', active);
                tab.setAttribute(
                    'aria-pressed',
                    active ? 'true' : 'false'
                );
            });
        }

        function applyFilters() {
            var query = normalize(
                search ? search.value : ''
            );

            var shown = 0;

            cards.forEach(function (card) {
                var groups = (
                    card.getAttribute('data-group') || ''
                ).split(/\s+/);

                var matches = (
                    filter === 'all'
                    || groups.indexOf(filter) !== -1
                    || (
                        filter === 'requests'
                        && card.getAttribute('data-request') === '1'
                    )
                );

                var visible = (
                    matches
                    && (
                        !query
                        || normalize(
                            card.getAttribute('data-search')
                        ).indexOf(query) !== -1
                    )
                );

                card.classList.toggle('is-hidden', !visible);

                if (visible) {
                    shown++;
                }
            });

            if (noResult) {
                noResult.hidden = shown > 0;
            }

            if (count) {
                count.textContent = String(shown)
                    .replace(/[0-9]/g, function (digit) {
                        return '۰۱۲۳۴۵۶۷۸۹'[Number(digit)];
                    }) + ' سفارش';
            }
        }

        function number(card, attribute) {
            var value = Number(
                card.getAttribute(attribute) || 0
            );

            return Number.isFinite(value)
                ? value
                : 0;
        }

        function applySort() {
            var mode = sort
                ? sort.value
                : 'newest';

            var sorted = cards.slice().sort(function (left, right) {
                var difference;

                if (
                    mode === 'amount_asc'
                    || mode === 'amount_desc'
                ) {
                    difference = (
                        number(left, 'data-amount')
                        - number(right, 'data-amount')
                    );

                    if (mode === 'amount_desc') {
                        difference = -difference;
                    }
                } else {
                    difference = (
                        number(left, 'data-date')
                        - number(right, 'data-date')
                    );

                    if (mode !== 'oldest') {
                        difference = -difference;
                    }
                }

                return difference || (
                    number(right, 'data-rid')
                    - number(left, 'data-rid')
                );
            });

            sorted.forEach(function (card) {
                wrap.appendChild(card);
            });
        }

        root.addEventListener('click', function (event) {
            var target = event.target;

            if (
                !target
                || typeof target.closest !== 'function'
            ) {
                return;
            }

            var tab = target.closest('.gfcb-my-tab');

            if (
                tab
                && root.contains(tab)
            ) {
                event.preventDefault();

                filter = tab.getAttribute('data-filter') || 'all';

                writeStorage(filterKey, filter);
                activate();
                applyFilters();

                return;
            }

            var payment = target.closest('.gfcb-repay-btn');

            if (
                payment
                && root.contains(payment)
            ) {
                event.preventDefault();
                repay(root, payment);
            }
        });

        if (search) {
            search.addEventListener('input', applyFilters);
        }

        if (sort) {
            var saved = readStorage(sortKey, 'newest');

            sort.value = Array.from(sort.options).some(function (option) {
                return option.value === saved;
            })
                ? saved
                : 'newest';

            sort.addEventListener('change', function () {
                writeStorage(sortKey, sort.value);
                applySort();
                applyFilters();
            });
        }

        activate();
        applySort();
        applyFilters();

        if (
            /^#reservation-[1-9][0-9]*$/.test(
                window.location.hash
            )
        ) {
            var card = document.getElementById(
                window.location.hash.slice(1)
            );

            if (
                card
                && cards.indexOf(card) !== -1
            ) {
                if (card.classList.contains('is-hidden')) {
                    filter = 'all';

                    if (search) {
                        search.value = '';
                    }

                    activate();
                    applyFilters();
                }

                window.setTimeout(function () {
                    var reduced = (
                        window.matchMedia
                        && window.matchMedia(
                            '(prefers-reduced-motion: reduce)'
                        ).matches
                    );

                    card.scrollIntoView({
                        behavior: reduced ? 'auto' : 'smooth',
                        block: 'center'
                    });
                }, 250);
            }
        }
    }

    function boot() {
        document
            .querySelectorAll(
                '.gfcb-my-wrap[data-gfcb-reservations]'
            )
            .forEach(initRoot);
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            boot,
            {
                once: true
            }
        );
    } else {
        boot();
    }
}());