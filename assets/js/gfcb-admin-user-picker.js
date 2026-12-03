(function ($) {
    'use strict';

    function initialize($root) {
        var config = window.GFCB_ADMIN || {};
        var $value = $root.find('.gfcb-user-picker-value');
        var $search = $root.find('.gfcb-user-picker-search');

        if (!$search.length) return;

        var selected = new Map();
        var limit = Number($root.attr('data-limit')) || 100;
        var page = 1;
        var pages = 1;
        var visible = [];
        var xhr = null;
        var sequence = 0;
        var timer = null;
        var seed = [];

        try {
            seed = JSON.parse(
                $root.attr('data-selected') || '[]'
            );
        } catch (error) {
            seed = [];
        }

        seed.forEach(function (user) {
            if (
                Number.isInteger(Number(user.id)) &&
                Number(user.id) > 0
            ) {
                selected.set(
                    Number(user.id),
                    String(user.text)
                );
            }
        });

        function message(text) {
            $root
                .find('.gfcb-user-picker-message')
                .text(text);
        }

        function sync() {
            $value.val(
                Array.from(selected.keys())
                    .sort(function (a, b) {
                        return a - b;
                    })
                    .join(',')
            ).trigger('change');

            $root
                .find('.gfcb-user-picker-count')
                .text(selected.size);

            var $list = $root
                .find('.gfcb-user-picker-selected')
                .empty();

            selected.forEach(function (text, id) {
                var $item = $('<li>').append(
                    document.createTextNode(text + ' ')
                );

                $('<button>', {
                    type: 'button',
                    'class': 'button-link-delete',
                    text: 'حذف'
                }).on('click', function () {
                    selected.delete(id);
                    sync();
                }).appendTo($item);

                $list.append($item);
            });

            $root
                .find('.gfcb-user-picker-results input')
                .each(function () {
                    $(this).prop(
                        'checked',
                        selected.has(Number(this.value))
                    );
                });
        }

        function add(user) {
            var id = Number(user.id);

            if (
                !selected.has(id) &&
                selected.size >= limit
            ) {
                message(
                    'سقف انتخاب ' + limit + ' کاربر است.'
                );
                return false;
            }

            selected.set(
                id,
                String(user.text)
            );

            return true;
        }

        function load(targetPage) {
            var request = ++sequence;

            if (xhr) xhr.abort();

            visible = [];

            $root
                .find('.gfcb-user-picker-results')
                .empty();

            $root.find(
                '.gfcb-user-picker-prev, ' +
                '.gfcb-user-picker-next, ' +
                '.gfcb-user-picker-select-page'
            ).prop('disabled', true);

            message('در حال دریافت کاربران');

            xhr = $.post(config.ajaxUrl, {
                action: 'gfcb_admin_search_users',
                nonce: config.nonce,
                q: $search.val(),
                user_page: targetPage
            }).done(function (response) {
                if (request !== sequence) return;

                if (
                    !response ||
                    !response.success ||
                    !response.data
                ) {
                    message(
                        response &&
                        response.data &&
                        response.data.message
                            ? response.data.message
                            : 'دریافت کاربران ناموفق بود.'
                    );
                    return;
                }

                var data = response.data;

                page = Number(data.page) || 1;
                pages = Number(data.pages) || 1;

                if (page > pages) {
                    load(pages);
                    return;
                }

                visible = Array.isArray(data.users)
                    ? data.users
                    : [];

                var $results = $root
                    .find('.gfcb-user-picker-results')
                    .empty();

                visible.forEach(function (user) {
                    var $input = $('<input>', {
                        type: 'checkbox',
                        value: user.id
                    }).data(
                        'user',
                        user
                    ).prop(
                        'checked',
                        selected.has(Number(user.id))
                    );

                    var $label = $('<label>')
                        .append($input)
                        .append(
                            document.createTextNode(
                                ' ' + String(user.text)
                            )
                        );

                    $results.append(
                        $('<li>').append($label)
                    );
                });

                $root
                    .find('.gfcb-user-picker-page')
                    .text(
                        'صفحه ' + page + ' از ' + pages
                    );

                $root
                    .find('.gfcb-user-picker-prev')
                    .prop('disabled', page <= 1);

                $root
                    .find('.gfcb-user-picker-next')
                    .prop('disabled', page >= pages);

                $root
                    .find('.gfcb-user-picker-select-page')
                    .prop('disabled', !visible.length);

                message(
                    visible.length
                        ? 'نتایج: ' + Number(data.total)
                        : 'کاربری پیدا نشد.'
                );
            }).fail(function (response, status) {
                if (
                    request !== sequence ||
                    status === 'abort'
                ) {
                    return;
                }

                message(
                    response.responseJSON &&
                    response.responseJSON.data
                        ? response.responseJSON.data.message
                        : 'ارتباط با سرور ناموفق بود.'
                );
            });
        }

        $root
            .find('.gfcb-user-picker-results')
            .on('change', 'input', function () {
                var user = $(this).data('user');

                if (this.checked) {
                    if (!add(user)) {
                        this.checked = false;
                    }
                } else {
                    selected.delete(
                        Number(user.id)
                    );
                }

                sync();
            });

        $root
            .find('.gfcb-user-picker-select-page')
            .on('click', function () {
                visible.forEach(add);
                sync();
            });

        $root
            .find('.gfcb-user-picker-clear')
            .on('click', function () {
                selected.clear();
                sync();
                message('انتخاب‌ها پاک شد.');
            });

        $root
            .find('.gfcb-user-picker-prev')
            .on('click', function () {
                if (page > 1) {
                    load(page - 1);
                }
            });

        $root
            .find('.gfcb-user-picker-next')
            .on('click', function () {
                if (page < pages) {
                    load(page + 1);
                }
            });

        $search.on('input', function () {
            clearTimeout(timer);
            sequence++;

            if (xhr) xhr.abort();

            timer = setTimeout(function () {
                load(1);
            }, 300);
        }).on('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                clearTimeout(timer);
                load(1);
            }
        });

        sync();

        var $scope = $root
            .closest('.gfcb-coupon-form')
            .find('.gfcb-cp-scope');

        if ($scope.length) {
            var updateScope = function () {
                var enabled = $scope.val() === 'users';

                $root
                    .closest('.gfcb-coupon-user-scope')
                    .prop('hidden', !enabled);

                if (enabled) {
                    load(1);
                } else {
                    clearTimeout(timer);
                    sequence++;

                    if (xhr) xhr.abort();
                }
            };

            $scope.on(
                'change.gfcbUserPicker',
                updateScope
            );

            updateScope();
        } else {
            load(1);
        }
    }

    function initializeCreditScope($form) {
        var $type = $form.find('[name="credit_type"]');
        var $scope = $form.find('[name="calendar_scope"]');
        var $list = $form.find('.gfcb-credit-calendar-list');
        var $quantity = $form.find('[name="quantity"]');
        var $message = $form.find('.gfcb-credit-scope-message');

        function update() {
            var mode = $type
                .find('option:selected')
                .attr('data-calendar-type');

            var selected = $scope.val() === 'selected';

            $list.prop('hidden', !selected);

            $list
                .find('.gfcb-credit-calendar-option')
                .each(function () {
                    var $item = $(this);

                    var compatible = $item.attr(
                        'data-calendar-type'
                    ) === mode;

                    var $input = $item.find('input');

                    $item.prop(
                        'hidden',
                        !compatible
                    );

                    $input.prop(
                        'disabled',
                        !selected || !compatible
                    );

                    if (!compatible) {
                        $input.prop(
                            'checked',
                            false
                        );
                    }
                });

            var hourly = mode === 'hourly';

            $quantity.attr({
                min: hourly ? '0.5' : '1',
                step: hourly ? '0.5' : '1'
            });

            $form
                .find('.gfcb-credit-quantity-hint')
                .text(
                    hourly
                        ? 'مقدار برحسب ساعت و مضرب نیم‌ساعت است؛ مثلاً 5.5.'
                        : 'مقدار، تعداد روز کامل است؛ مثلاً 2.'
                );

            $message.text('');
        }

        $type.on(
            'change.gfcbCreditScope',
            update
        );

        $scope.on(
            'change.gfcbCreditScope',
            update
        );

        $list.on(
            'change.gfcbCreditScope',
            'input',
            function () {
                $message.text('');
            }
        );

        $form.on(
            'submit.gfcbCreditScope',
            function (event) {
                if (
                    $scope.val() === 'selected'
                    && !$list.find(
                        'input:enabled:checked'
                    ).length
                ) {
                    event.preventDefault();

                    $message.text(
                        'حداقل یک تقویم سازگار انتخاب کنید.'
                    );

                    $list
                        .find('input:enabled')
                        .first()
                        .trigger('focus');
                }
            }
        );

        update();
    }

    $(function () {
        $('.gfcb-user-picker').each(function () {
            initialize($(this));
        });

        $('.gfcb-credit-grant-form').each(function () {
            initializeCreditScope($(this));
        });
    });
}(jQuery));