(function () {
    'use strict';

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
            return;
        }

        callback();
    }

    function init(root) {
        var config = window.gfcbAccountSecurity || {};
        var messageBox = root.querySelector('[data-gfcb-security-message]');
        var passwordForm = root.querySelector('[data-gfcb-security-password-form]');

        function message(text, type) {
            messageBox.textContent = text || '';
            messageBox.className = 'gfcb-account-auth-message';

            if (!text) {
                messageBox.hidden = true;
                return;
            }

            messageBox.hidden = false;
            messageBox.classList.add('is-' + (type || 'info'));
        }

        function busy(button, state) {
            if (!button) {
                return;
            }

            button.disabled = state;
            button.classList.toggle('is-loading', state);
        }

        function post(action, data) {
            var body = new URLSearchParams();

            body.set('action', action);
            body.set('nonce', config.nonce || '');

            Object.keys(data || {}).forEach(function (key) {
                body.set(key, data[key] == null ? '' : String(data[key]));
            });

            return fetch(config.ajaxUrl || '', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: body.toString()
            }).then(function (response) {
                return response.json();
            });
        }

        if (passwordForm) {
            passwordForm.addEventListener('submit', function (event) {
                event.preventDefault();

                var button = passwordForm.querySelector('button[type="submit"]');
                var currentPassword = passwordForm.querySelector('[name="current_pass"]').value;
                var newPassword = passwordForm.querySelector('[name="new_pass"]').value;
                var confirmation = passwordForm.querySelector('[name="new_pass_confirm"]').value;

                if (
                    !currentPassword
                    || !newPassword
                    || !confirmation
                ) {
                    message('تمام فیلدهای رمز عبور را وارد کنید.', 'error');
                    return;
                }

                if (newPassword.length < 8) {
                    message('رمز جدید باید حداقل ۸ کاراکتر باشد.', 'error');
                    return;
                }

                if (newPassword !== confirmation) {
                    message('رمز جدید و تکرار آن یکسان نیستند.', 'error');
                    return;
                }

                busy(button, true);
                message('', 'info');

                post('gfcb_change_password', {
                    nonce: config.passwordNonce || '',
                    current_pass: currentPassword,
                    new_pass: newPassword,
                    new_pass_confirm: confirmation
                }).then(function (response) {
                    if (!response || !response.success) {
                        throw new Error(
                            response && response.data && response.data.message
                                ? response.data.message
                                : 'تغییر رمز انجام نشد.'
                        );
                    }

                    passwordForm.reset();
                    message(response.data.message, 'success');
                }).catch(function (error) {
                    message(error.message || 'تغییر رمز انجام نشد.', 'error');
                }).finally(function () {
                    busy(button, false);
                });
            });
        }
    }

    ready(function () {
        document
            .querySelectorAll('[data-gfcb-account-security]')
            .forEach(init);
    });
}());