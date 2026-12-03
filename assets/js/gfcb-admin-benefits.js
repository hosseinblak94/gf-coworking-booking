(function ($) {
    'use strict';

    function boot($root) {
        var $tabs = $root.find('[data-notice-tab]');
        var $panels = $root.find('[data-notice-panel]');

        function choose(key, focus) {
            var $target = $tabs.filter(function () {
                return $(this).attr('data-notice-tab') === key;
            });

            if (!$target.length) return;

            $tabs.each(function () {
                var selected = $(this).attr(
                    'data-notice-tab'
                ) === key;

                $(this).attr({
                    'aria-selected': selected ? 'true' : 'false',
                    tabindex: selected ? '0' : '-1'
                });

                if (selected && focus) {
                    this.focus();
                }
            });

            $panels.each(function () {
                $(this).prop(
                    'hidden',
                    $(this).attr('data-notice-panel') !== key
                );
            });

            $root.find(
                '[name="gfcb_active_notice"]'
            ).val(key);
        }

        function refresh() {
            if ($root.is('[data-wallet-notices]')) {
                return;
            }

            $panels.each(function () {
                var $panel = $(this);
                var channels = [];

                $panel.find(
                    '[data-notice-channel]'
                ).each(function () {
                    var $card = $(this);
                    var $input = $card.find(
                        '[data-notice-enable]'
                    );

                    var enabled = $input.is(':checked');

                    $card.toggleClass(
                        'is-enabled',
                        enabled
                    );

                    $card.find(
                        '[data-notice-fields]'
                    ).prop('hidden', !enabled);

                    if (enabled) {
                        channels.push(
                            (
                                $card.attr(
                                    'data-notice-channel'
                                ) === 'email'
                                || (
                                    $input.attr('name') || ''
                                ).indexOf('_email_') >= 0
                            )
                                ? 'ایمیل'
                                : 'پیامک'
                        );
                    }
                });

                var key = $panel.attr(
                    'data-notice-panel'
                );

                $tabs.filter(function () {
                    return $(this).attr(
                        'data-notice-tab'
                    ) === key;
                }).toggleClass(
                    'is-enabled',
                    channels.length > 0
                ).find(
                    '[data-notice-state]'
                ).text(
                    channels.length
                        ? channels.length + ' کانال فعال'
                        : 'خاموش'
                );
            });
        }

        $tabs.on('click', function () {
            choose(
                $(this).attr('data-notice-tab'),
                false
            );
        });

        $tabs.on('keydown', function (event) {
            var index = $tabs.index(this);
            var next = index;
            var vertical = $(this).closest('[role="tablist"]')
                .attr('aria-orientation') === 'vertical';

            if (
                (vertical && event.key === 'ArrowDown')
                || (!vertical && event.key === 'ArrowLeft')
            ) {
                next = (index + 1) % $tabs.length;
            } else if (
                (vertical && event.key === 'ArrowUp')
                || (!vertical && event.key === 'ArrowRight')
            ) {
                next = (
                    index + $tabs.length - 1
                ) % $tabs.length;
            } else if (event.key === 'Home') {
                next = 0;
            } else if (event.key === 'End') {
                next = $tabs.length - 1;
            } else {
                return;
            }

            event.preventDefault();

            choose(
                $tabs.eq(next).attr('data-notice-tab'),
                true
            );
        });

        $root.on(
            'input change',
            'input:not([type="hidden"]), textarea, select',
            function () {
                if ($root.is('[data-wallet-notices]')) {
                    return;
                }

                $root.find(
                    '.gfcb-notice-dirty'
                ).prop('hidden', false);

                refresh();
            }
        );

        refresh();

        choose(
            $root.attr('data-active')
                || $tabs.first().attr('data-notice-tab'),
            false
        );
    }

    function bootWallet($root) {

        function refreshWallet() {
            $root.find(
                '[data-notice-panel]'
            ).each(function () {
                var $panel = $(this);

                var counts = {
                    customer: 0,
                    global_admin: 0
                };

                $panel.find(
                    '[data-wallet-audience-panel]'
                ).each(function () {
                    var $audience = $(this);

                    var key = $audience.attr(
                        'data-wallet-audience-panel'
                    );

                    var count = 0;

                    $audience.find(
                        '[data-notice-channel]'
                    ).each(function () {
                        var $card = $(this);

                        var enabled = $card.find(
                            '[data-notice-enable]'
                        ).is(':checked');

                        $card.toggleClass(
                            'is-enabled',
                            enabled
                        );

                        $card.find(
                            '[data-notice-fields]'
                        ).prop(
                            'hidden',
                            !enabled
                        );

                        if (enabled) {
                            count++;
                        }

                    });

                    counts[key] = count;


                });

                var eventKey = $panel.attr(
                    'data-notice-panel'
                );

                var total = counts.customer
                    + counts.global_admin;


                $root.find(
                    '[data-notice-tab]'
                ).filter(function () {
                    return $(this).attr(
                        'data-notice-tab'
                    ) === eventKey;
                }).toggleClass(
                    'is-enabled',
                    total > 0
                ).find(
                    '[data-notice-state]'
                ).text(
                    total
                        ? total + ' کانال فعال'
                        : 'خاموش'
                );
            });
        }


        $root.on(
            'input change',
            'input:not([type="hidden"]), textarea, select',
            function () {
                $root.find(
                    '.gfcb-notice-dirty'
                ).prop(
                    'hidden',
                    false
                );

                refreshWallet();
            }
        );


        refreshWallet();
    }

    $(function () {
        $('[data-gfcb-notice-group]').each(function () {
            var $root = $(this);

            boot($root);

            if (
                $root.is(
                    '[data-wallet-notices]'
                )
            ) {
                bootWallet($root);
            }
        });

        $('[data-gfcb-notice-group]').filter('form')
            .add($('[data-gfcb-notice-group]').find('form')).on(
            'submit',
            function (event) {
                var $current = $(this).closest(
                    '[data-gfcb-notice-group]'
                );

                var otherDirty = $('[data-gfcb-notice-group]')
                    .not($current)
                    .find('.gfcb-notice-dirty')
                    .filter(function () {
                        return !this.hidden;
                    }).length > 0;

                if (
                    otherDirty
                    && !window.confirm(
                        'این دکمه فقط بخش خودش را ذخیره می‌کند. در بخش دیگر تغییرات ذخیره‌نشده دارید و با خروج از صفحه از دست می‌روند. ادامه می‌دهید؟'
                    )
                ) {
                    event.preventDefault();
                }
            }
        );
    });
}(jQuery));