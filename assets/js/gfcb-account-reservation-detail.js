(function () {
    'use strict';

    var initialized = new WeakSet();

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

    function copied(button) {
        button.classList.add('is-copied');
        button.setAttribute('title', 'کپی شد');

        window.setTimeout(function () {
            button.classList.remove('is-copied');
            button.setAttribute(
                'title',
                button.getAttribute('aria-label') || 'کپی'
            );
        }, 1400);
    }

    function fallbackCopy(value) {
        var active = document.activeElement;
        var input = document.createElement('textarea');

        input.value = value;
        input.setAttribute('readonly', 'readonly');
        input.style.position = 'fixed';
        input.style.opacity = '0';

        document.body.appendChild(input);
        input.select();

        try {
            if (!document.execCommand('copy')) {
                throw new Error('copy_failed');
            }
        } finally {
            input.remove();

            if (
                active
                && active.isConnected
                && typeof active.focus === 'function'
            ) {
                active.focus();
            }
        }
    }

    async function copyValue(button) {
        var value = button.getAttribute('data-copy') || '';

        if (!value) {
            return;
        }

        try {
            if (
                navigator.clipboard
                && navigator.clipboard.writeText
            ) {
                try {
                    await navigator.clipboard.writeText(value);
                } catch (error) {
                    fallbackCopy(value);
                }
            } else {
                fallbackCopy(value);
            }

            copied(button);
        } catch (error) {
            toast('کپی اطلاعات انجام نشد.');
        }
    }

    function initReminder(root) {
        var bar = root.querySelector(
            '.gfcb-my-reminder-bar[data-reservation-periods]'
        );

        if (!bar) return;

        var periods;

        try {
            periods = JSON.parse(
                bar.getAttribute('data-reservation-periods') || '[]'
            );
        } catch (error) {
            return;
        }

        var label = bar.querySelector('.gfcb-my-reminder-countdown');
        var heading = bar.querySelector('.gfcb-my-reminder-content > strong');
        var date = bar.querySelector('.gfcb-my-reminder-start');
        var summary = bar.querySelector('.gfcb-my-reminder-summary');
        var serverNow = Number(bar.getAttribute('data-server-now'));
        var tick = performance.now();

        if (
            !label
            || !heading
            || !date
            || !summary
            || !Array.isArray(periods)
            || !periods.length
            || !Number.isFinite(serverNow)
            || serverNow <= 0
        ) return;

        if (!periods.every(function (period) {
            return period
                && Number.isFinite(period.start)
                && Number.isFinite(period.end)
                && period.end > period.start;
        })) return;

        periods.sort(function (a, b) {
            return a.start - b.start;
        });

        function fa(value) {
            return String(value).replace(/\d/g, function (digit) {
                return '۰۱۲۳۴۵۶۷۸۹'[Number(digit)];
            });
        }

        function update() {
            if (!bar.isConnected) return false;

            var now = serverNow
                + Math.floor((performance.now() - tick) / 1000);

            var active = periods.filter(function (period) {
                return period.start <= now && now < period.end;
            });

            var future = periods.filter(function (period) {
                return period.start > now;
            });

            var past = periods.length - active.length - future.length;

            var current = active[0]
                || future[0]
                || periods[periods.length - 1];

            var finished = !active.length && !future.length;

            bar.classList.remove('is-past', 'is-active', 'is-upcoming');

            bar.classList.add(
                finished
                    ? 'is-past'
                    : (active.length ? 'is-active' : 'is-upcoming')
            );

            heading.textContent = finished
                ? 'رزرو پایان‌یافته'
                : (active.length ? 'در حال استفاده' : 'رزرو پیش رو');

            date.textContent = current.main + ' — ' + current.sub;

            summary.textContent = fa(
                periods.length + ' واحد؛ '
                + past + ' پایان‌یافته، '
                + active.length + ' جاری، '
                + future.length + ' پیش رو'
            );

            if (finished) {
                label.textContent = 'تمام واحدها پایان یافته‌اند';
                return false;
            }

            var seconds = (
                active.length ? current.end : current.start
            ) - now;

            var days = Math.floor(seconds / 86400);
            var hours = Math.floor((seconds % 86400) / 3600);
            var minutes = Math.floor((seconds % 3600) / 60);
            var parts = [];

            if (days) parts.push(days + ' روز');
            if (hours) parts.push(hours + ' ساعت');
            if (!days && minutes) parts.push(minutes + ' دقیقه');

            label.textContent = fa(
                parts.length ? parts.join(' و ') : 'کمتر از یک دقیقه'
            ) + (
                active.length
                    ? ' تا پایان واحد جاری'
                    : ' تا شروع واحد بعدی'
            );

            return true;
        }

        if (update()) {
            var timer = window.setInterval(function () {
                if (!update()) {
                    window.clearInterval(timer);
                }
            }, 1000);
        }
    }

    async function repay(root, button) {
        if (
            button.disabled
            || root.dataset.gfcbRepayBusy === '1'
        ) {
            return;
        }

        var rid = button.getAttribute('data-rid') || '';
        var track = button.getAttribute('data-track') || '';
        var ajaxUrl = root.getAttribute('data-gfcb-ajax') || '';
        var nonce = root.getAttribute('data-gfcb-nonce') || '';

        if (
            !/^[1-9][0-9]*$/.test(rid)
            || !ajaxUrl
            || !nonce
        ) {
            toast('اطلاعات پرداخت در دسترس نیست. صفحه را تازه کنید.');
            return;
        }

        var buttons = Array.from(
            root.querySelectorAll('.gfcb-repay-btn')
        );

        var snapshots = buttons.map(function (item) {
            return {
                element: item,
                html: item.innerHTML,
                disabled: item.disabled
            };
        });

        root.dataset.gfcbRepayBusy = '1';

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

            if (track) {
                body.append('tracking_code', track);
            }

            var response = await fetch(ajaxUrl, {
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
                var message = (
                    result
                    && result.data
                    && typeof result.data.message === 'string'
                )
                    ? result.data.message
                    : 'خطا در شروع پرداخت. دوباره تلاش کنید.';

                throw new Error(message);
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
                error instanceof Error
                    ? error.message
                    : 'خطا در ارتباط با سرور.'
            );

        } finally {
            if (!redirecting) {
                delete root.dataset.gfcbRepayBusy;

                snapshots.forEach(function (snapshot) {
                    snapshot.element.disabled = snapshot.disabled;
                    snapshot.element.innerHTML = snapshot.html;
                    snapshot.element.removeAttribute('aria-busy');
                });
            }
        }
    }

    function initRoot(root) {
        if (initialized.has(root)) {
            return;
        }

        initialized.add(root);

        root.addEventListener('click', function (event) {
            var target = event.target;

            if (
                !target
                || typeof target.closest !== 'function'
            ) {
                return;
            }

            var button = target.closest(
                '.gfcb-my-copy-button, .gfcb-repay-btn'
            );

            if (
                !button
                || !root.contains(button)
            ) {
                return;
            }

            event.preventDefault();

            if (
                button.classList.contains(
                    'gfcb-my-copy-button'
                )
            ) {
                copyValue(button);
            } else {
                repay(root, button);
            }
        });

        initReminder(root);
    }

    function boot() {
        document
            .querySelectorAll(
                '.gfcb-my-single[data-gfcb-detail]'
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