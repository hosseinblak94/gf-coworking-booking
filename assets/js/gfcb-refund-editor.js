(function () {
    'use strict';

    function initialize() {
        document.querySelectorAll(
            '[data-gfcb-refund-editor]'
        ).forEach(function (form) {
            var rows = form.querySelector('[data-refund-rows]');
            var template = form.querySelector('[data-refund-template]');
            var add = form.querySelector('[data-refund-add]');
            var empty = form.querySelector('[data-refund-empty]');
            var count = form.querySelector('[name="refund_rule_count"]');

            if (!rows || !template || !add || !count) {
                return;
            }

            var next = Number(
                form.getAttribute('data-refund-next') || 0
            );

            function refresh() {
                var length = rows.querySelectorAll(
                    '[data-refund-row]'
                ).length;

                count.value = String(length);
                add.disabled = length >= 366;

                if (empty) {
                    empty.hidden = length > 0;
                }
            }

            add.addEventListener('click', function () {
                if (add.disabled) {
                    return;
                }

                var fragment = template.content.cloneNode(true);

                fragment.querySelectorAll('[name]').forEach(function (input) {
                    input.name = input.name.replace(
                        /__index__/g,
                        String(next)
                    );
                });

                next += 1;
                rows.appendChild(fragment);
                refresh();

                var last = rows.lastElementChild;
                var input = last && last.querySelector('input');

                if (input) {
                    input.focus();
                }
            });

            rows.addEventListener('click', function (event) {
                var button = event.target.closest('[data-refund-remove]');

                if (!button || !rows.contains(button)) {
                    return;
                }

                var row = button.closest('[data-refund-row]');

                if (row) {
                    row.remove();
                    refresh();
                }
            });

            refresh();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
}());