(function () {
    'use strict';

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
            return;
        }

        callback();
    }

    function normalizeDigits(value) {
        var source = String(value || '');
        var fa = '۰۱۲۳۴۵۶۷۸۹';
        var ar = '٠١٢٣٤٥٦٧٨٩';

        return source.replace(/[۰-۹٠-٩]/g, function (digit) {
            var faIndex = fa.indexOf(digit);

            if (faIndex >= 0) {
                return String(faIndex);
            }

            var arIndex = ar.indexOf(digit);

            return arIndex >= 0 ? String(arIndex) : digit;
        });
    }

    function normalizeMobile(value) {
        var mobile = normalizeDigits(value)
            .trim()
            .replace(/[\s().-]+/g, '');

        var match = mobile.match(/^(?:\+98|0098|98)(0?9[0-9]{9})$/);

        if (match) mobile = match[1];
        if (/^9[0-9]{9}$/.test(mobile)) mobile = '0' + mobile;

        return /^09[0-9]{9}$/.test(mobile) ? mobile : '';
    }

    function post(action, data) {
        var config = window.gfcbAccountAuth || {};
        var body = new URLSearchParams();

        body.set('action', action);
        body.set('nonce', config.nonce || '');

        Object.keys(data || {}).forEach(function (key) {
            body.set(key, data[key] == null ? '' : String(data[key]));
        });

        var viewId = new URLSearchParams(
            window.location.search
        ).get('gfcb_view') || '';

        if (/^[1-9][0-9]*$/.test(viewId)) {
            body.set('gfcb_view', viewId);
        }

        var redirectTo = new URLSearchParams(
            window.location.search
        ).get('redirect_to') || '';

        if (redirectTo) {
            body.set('redirect_to', redirectTo);
        }

        function send(retried) {
            body.set('nonce', config.nonce || '');

            return fetch(config.ajaxUrl || '', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: body.toString()
            }).then(function (response) {
                return response.json().catch(function () {
                    throw new Error(
                        config.invalidResponseMessage
                        || 'پاسخ نامعتبر از سرور دریافت شد.'
                    );
                });
            }).then(function (response) {
                if (
                    !retried
                    && response
                    && response.success === false
                    && response.data
                    && response.data.code === 'invalid_nonce'
                    && typeof response.data.nonce === 'string'
                    && response.data.nonce !== ''
                ) {
                    config.nonce = response.data.nonce;
                    window.gfcbAccountAuth = config;
                    return send(true);
                }

                return response;
            });
        }

        return send(false);
    }

    function responseMessage(response, fallback) {
        if (
            response
            && response.data
            && typeof response.data.message === 'string'
            && response.data.message !== ''
        ) {
            return response.data.message;
        }

        return fallback;
    }

    function initAuth(root) {
        if (!root || root.dataset.gfcbAuthReady === '1') {
            return;
        }

        root.dataset.gfcbAuthReady = '1';

        var config = window.gfcbAccountAuth || {};
        var tabButtons = root.querySelectorAll('[data-gfcb-auth-tab]');
        var panels = root.querySelectorAll('[data-gfcb-auth-panel]');
        var messageBox = root.querySelector('[data-gfcb-auth-message]');

        var mobileForm = root.querySelector('[data-gfcb-mobile-form]');
        var verifyForm = root.querySelector('[data-gfcb-verify-form]');
        var passwordForm = root.querySelector('[data-gfcb-password-form]');

        var registrationForm = root.querySelector(
            '[data-gfcb-registration-form]'
        );

        var registrationVerifyForm = root.querySelector(
            '[data-gfcb-registration-verify-form]'
        );

        var mobileInput = root.querySelector('[data-gfcb-mobile-input]');
        var codeInput = root.querySelector('[data-gfcb-code-input]');
        var tokenInput = root.querySelector('[data-gfcb-token-input]');
        var maskedOutput = root.querySelector('[data-gfcb-masked-output]');
        var resendButton = root.querySelector('[data-gfcb-resend]');

        var countdownOutput = root.querySelector('[data-gfcb-countdown]');

        var registrationTokenInput = root.querySelector(
            '[data-gfcb-registration-token]'
        );

        var registrationCodeInput = root.querySelector(
            '[data-gfcb-registration-code]'
        );

        var registrationMaskedOutput = root.querySelector(
            '[data-gfcb-registration-masked]'
        );

        var registrationResendButton = root.querySelector(
            '[data-gfcb-registration-resend]'
        );

        var registrationEditButton = root.querySelector(
            '[data-gfcb-registration-edit]'
        );

        var registrationCountdownOutput = root.querySelector(
            '[data-gfcb-registration-countdown]'
        );

        var openPasswordResetButton = root.querySelector(
            '[data-gfcb-open-password-reset]'
        );

        var closePasswordResetButton = root.querySelector(
            '[data-gfcb-close-password-reset]'
        );

        var passwordResetRequestForm = root.querySelector(
            '[data-gfcb-password-reset-request]'
        );

        var passwordResetCompleteForm = root.querySelector(
            '[data-gfcb-password-reset-complete]'
        );

        var passwordResetIdentifierInput = root.querySelector(
            '[data-gfcb-password-reset-identifier]'
        );

        var passwordResetTokenInput = root.querySelector(
            '[data-gfcb-password-reset-token]'
        );

        var passwordResetCodeInput = root.querySelector(
            '[data-gfcb-password-reset-code]'
        );

        var passwordResetPasswordInput = root.querySelector(
            '[data-gfcb-password-reset-password]'
        );

        var passwordResetConfirmInput = root.querySelector(
            '[data-gfcb-password-reset-confirm]'
        );

        var passwordResetMaskedOutput = root.querySelector(
            '[data-gfcb-password-reset-masked]'
        );

        var passwordResetResendButton = root.querySelector(
            '[data-gfcb-password-reset-resend]'
        );

        var passwordResetCountdownOutput = root.querySelector(
            '[data-gfcb-password-reset-countdown]'
        );

        var passwordResetEditButton = root.querySelector(
            '[data-gfcb-password-reset-edit]'
        );

        var passwordResetEmailResult = root.querySelector(
            '[data-gfcb-password-reset-email-result]'
        );

        var passwordResetBackLoginButton = root.querySelector(
            '[data-gfcb-password-reset-back-login]'
        );

        var resendTimer = null;
        var registrationResendTimer = null;
        var passwordResetResendTimer = null;
        var currentMobile = '';
        var currentPasswordResetIdentifier = '';
        var authFlow = 'identify';

        function setMessage(message, type) {
            if (!messageBox) {
                return;
            }

            messageBox.textContent = message || '';
            messageBox.className = 'gfcb-account-auth-message';

            if (!message) {
                messageBox.hidden = true;
                return;
            }

            messageBox.hidden = false;
            messageBox.classList.add(
                'is-' + (
                    ['success', 'error', 'info'].indexOf(type) >= 0
                        ? type
                        : 'info'
                )
            );
        }

        function setBusy(button, busy) {
            if (!button) {
                return;
            }

            if (busy) {
                button.disabled = true;
                button.classList.add('is-loading');
                button.setAttribute('aria-busy', 'true');
                return;
            }

            button.disabled = false;
            button.classList.remove('is-loading');
            button.removeAttribute('aria-busy');
        }

        function activateTab(name) {
            tabButtons.forEach(function (button) {
                var active = button.dataset.gfcbAuthTab === name;

                button.hidden = button.dataset.gfcbAuthTab === 'otp'
                    ? (!currentMobile || config.otpLoginEnabled === false)
                    : config.passwordLoginEnabled === false;

                button.classList.toggle('is-active', active);
                button.setAttribute(
                    'aria-selected',
                    active ? 'true' : 'false'
                );
            });

            panels.forEach(function (panel) {
                panel.hidden = panel.dataset.gfcbAuthPanel !== name;
            });

            var methods = root.querySelector(
                '[data-gfcb-login-methods]'
            );

            var back = root.querySelector(
                '[data-gfcb-start-over]'
            );

            var title = root.querySelector(
                '[data-gfcb-auth-title]'
            );

            var description = root.querySelector(
                '[data-gfcb-auth-description]'
            );

            if (methods) {
                methods.hidden = authFlow !== 'login'
                    || name === 'password-reset'
                    || !currentMobile;
            }

            if (back) {
                back.hidden = authFlow === 'identify';
            }

            if (title) {
                title.textContent = authFlow === 'identify'
                    ? 'ورود یا ثبت‌نام'
                    : (
                        name === 'register'
                            ? 'ایجاد حساب کاربری'
                            : (
                                name === 'password-reset'
                                    ? 'بازیابی رمز عبور'
                                    : 'ورود به حساب'
                            )
                    );
            }

            if (description) {
                if (name === 'password-reset') {
                    description.textContent =
                        'برای بازیابی رمز، شماره همراه یا ایمیل حساب خود را وارد کنید.';

                } else if (authFlow === 'identify') {
                    description.textContent =
                        'شماره همراه یا ایمیل حساب خود را وارد کنید.';

                } else if (name === 'register') {
                    description.textContent =
                        'مشخصات خود را کامل کنید؛ ایجاد حساب با تأیید شماره همراه انجام می‌شود.';

                } else if (!currentMobile) {
                    description.textContent =
                        'برای ورود با ایمیل، رمز عبور حساب را وارد کنید.';

                } else {
                    description.textContent =
                        'با کد پیامکی یا رمز عبور وارد شوید.';
                }
            }

            setMessage('', 'info');
        }

        function showMobileStep() {
            if (mobileForm) {
                mobileForm.hidden = false;
            }

            if (verifyForm) {
                verifyForm.hidden = true;
            }

            if (codeInput) {
                codeInput.value = '';
            }

            if (tokenInput) {
                tokenInput.value = '';
            }

            if (resendTimer) {
                window.clearInterval(resendTimer);
                resendTimer = null;
            }

            if (mobileInput) {
                window.setTimeout(function () {
                    mobileInput.focus();
                }, 50);
            }
        }

        function showVerifyStep(data) {
            if (mobileForm) {
                mobileForm.hidden = true;
            }

            if (verifyForm) {
                verifyForm.hidden = false;
            }

            if (tokenInput) {
                tokenInput.value = data.token || '';
            }

            if (maskedOutput) {
                maskedOutput.textContent = data.masked || currentMobile;
            }

            startCountdown(
                parseInt(data.resend_after || 60, 10)
            );

            if (codeInput) {
                window.setTimeout(function () {
                    codeInput.focus();
                }, 50);
            }
        }

        function startCountdown(seconds) {
            var remaining = Math.max(
                0,
                parseInt(seconds || 0, 10)
            );

            if (resendTimer) {
                window.clearInterval(resendTimer);
            }

            function renderCountdown() {
                if (countdownOutput) {
                    countdownOutput.textContent = remaining > 0
                        ? String(remaining)
                        : '';
                }

                if (resendButton) {
                    resendButton.disabled = remaining > 0;
                }

                if (remaining <= 0) {
                    if (resendTimer) {
                        window.clearInterval(resendTimer);
                        resendTimer = null;
                    }

                    return;
                }

                remaining -= 1;
            }

            renderCountdown();

            resendTimer = window.setInterval(
                renderCountdown,
                1000
            );
        }

        function registrationData() {
            if (!registrationForm) {
                return {};
            }

            var formData = new FormData(registrationForm);
            var data = {};

            [
                'first_name',
                'last_name',
                'mobile',
                'email',
                'password',
                'password_confirm'
            ].forEach(function (key) {
                data[key] = formData.get(key) || '';
            });

            data.mobile = normalizeMobile(
                String(data.mobile).trim()
            );

            data.email = String(data.email).trim();

            return data;
        }

        function validateRegistration(data) {
            if (
                !data.first_name
                || !data.last_name
                || !data.mobile
                || !data.email
                || !data.password
                || !data.password_confirm
            ) {
                return (
                    config.registrationRequiredMessage
                    || 'تمام اطلاعات ثبت‌نام را کامل وارد کنید.'
                );
            }

            if (!/^09\d{9}$/.test(data.mobile)) {
                return (
                    config.invalidMobileMessage
                    || 'شماره همراه معتبر نیست.'
                );
            }

            if (
                !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email)
            ) {
                return 'نشانی ایمیل معتبر نیست.';
            }

            if (String(data.password).length < 8) {
                return (
                    config.registrationPasswordMessage
                    || 'رمز عبور باید حداقل ۸ کاراکتر باشد.'
                );
            }

            if (data.password !== data.password_confirm) {
                return (
                    config.registrationPasswordMismatchMessage
                    || 'رمز عبور و تکرار آن یکسان نیستند.'
                );
            }

            return '';
        }

        function showRegistrationEntry() {
            if (registrationForm) {
                registrationForm.hidden = false;
            }

            if (registrationVerifyForm) {
                registrationVerifyForm.hidden = true;
            }

            if (registrationCodeInput) {
                registrationCodeInput.value = '';
            }

            if (registrationTokenInput) {
                registrationTokenInput.value = '';
            }

            if (registrationResendTimer) {
                window.clearInterval(registrationResendTimer);
                registrationResendTimer = null;
            }
        }

        function resetIdentity() {
            authFlow = 'identify';
            currentMobile = '';
            currentPasswordResetIdentifier = '';

            showMobileStep();
            showRegistrationEntry();

            [
                passwordForm,
                registrationForm,
                passwordResetRequestForm,
                passwordResetCompleteForm
            ].forEach(function (form) {
                if (form) {
                    form.reset();
                }
            });

            if (passwordResetResendTimer) {
                window.clearInterval(passwordResetResendTimer);
                passwordResetResendTimer = null;
            }

            if (mobileInput) {
                mobileInput.readOnly = false;
            }

            var label = mobileForm
                && mobileForm.querySelector(
                    '.gfcb-account-button-text'
                );

            if (label) {
                label.textContent = 'ورود / ثبت‌نام';
            }

            activateTab('otp');
        }

        function identifyMobile(button) {
            var rawIdentifier = mobileInput
                ? mobileInput.value.trim()
                : '';

            if (rawIdentifier.indexOf('@') >= 0) {
                if (
                    !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(rawIdentifier)
                    || rawIdentifier.length > 190
                ) {
                    setMessage('ایمیل معتبر وارد کنید.', 'error');
                    return;
                }

                if (
                    config.passwordLoginEnabled === false
                    || !passwordForm
                ) {
                    setMessage(
                        'ورود با ایمیل به رمز عبور نیاز دارد؛ این روش اکنون غیرفعال است.',
                        'error'
                    );
                    return;
                }

                var emailIdentifier = passwordForm.querySelector(
                    '[name="identifier"]'
                );

                if (!emailIdentifier) {
                    return;
                }

                currentMobile = '';
                authFlow = 'login';

                emailIdentifier.value = rawIdentifier;
                emailIdentifier.readOnly = true;

                if (mobileInput) {
                    mobileInput.readOnly = true;
                }

                activateTab('password');

                var passwordInput = passwordForm.querySelector(
                    '[name="password"]'
                );

                if (passwordInput) {
                    passwordInput.focus();
                }

                return;
            }

            var mobile = normalizeMobile(rawIdentifier);

            if (!mobile) {
                setMessage(
                    'شماره همراه را وارد کنید.',
                    'error'
                );

                return;
            }

            setBusy(button, true);
            setMessage('', 'info');

            post(
                'gfcb_account_identify',
                {
                    mobile: mobile
                }
            ).then(function (response) {
                if (!response || !response.success) {
                    throw new Error(
                        responseMessage(
                            response,
                            'بررسی شماره همراه انجام نشد.'
                        )
                    );
                }

                var data = response.data || {};

                if (data.redirect) {
                    window.location.assign(data.redirect);
                    return;
                }

                if (
                    !/^09\d{9}$/.test(data.mobile || '')
                    || ['login', 'register'].indexOf(data.route) < 0
                ) {
                    throw new Error(
                        'پاسخ بررسی شماره معتبر نیست.'
                    );
                }

                if (
                    data.route === 'register'
                    && !registrationForm
                ) {
                    throw new Error(
                        'ایجاد حساب جدید در حال حاضر در دسترس نیست.'
                    );
                }

                currentMobile = data.mobile;
                authFlow = data.route;

                if (mobileInput) {
                    mobileInput.value = currentMobile;
                    mobileInput.readOnly = true;
                }

                var identifier = passwordForm
                    && passwordForm.querySelector(
                        '[name="identifier"]'
                    );

                if (identifier) {
                    identifier.value = currentMobile;
                    identifier.readOnly = true;
                }

                var registeredMobile = registrationForm
                    && registrationForm.querySelector(
                        '[name="mobile"]'
                    );

                if (registeredMobile) {
                    registeredMobile.value = currentMobile;
                    registeredMobile.readOnly = true;
                }

                var label = mobileForm
                    && mobileForm.querySelector(
                        '.gfcb-account-button-text'
                    );

                if (label) {
                    label.textContent = 'دریافت کد ورود';
                }

                if (authFlow === 'register') {
                    showRegistrationEntry();
                    activateTab('register');
                } else {
                    showMobileStep();

                    activateTab(
                        config.otpLoginEnabled === false
                            ? 'password'
                            : 'otp'
                    );
                }
            }).catch(function (error) {
                setMessage(
                    error.message
                    || 'بررسی شماره همراه انجام نشد.',
                    'error'
                );
            }).finally(function () {
                setBusy(button, false);
            });
        }

        function showRegistrationVerify(data) {
            if (registrationForm) {
                registrationForm.hidden = true;
            }

            if (registrationVerifyForm) {
                registrationVerifyForm.hidden = false;
            }

            if (registrationTokenInput) {
                registrationTokenInput.value = data.token || '';
            }

            if (registrationMaskedOutput) {
                registrationMaskedOutput.textContent = data.masked || '';
            }

            startRegistrationCountdown(
                parseInt(data.resend_after || 60, 10)
            );

            if (registrationCodeInput) {
                window.setTimeout(function () {
                    registrationCodeInput.focus();
                }, 50);
            }
        }

        function startRegistrationCountdown(seconds) {
            var remaining = Math.max(
                0,
                parseInt(seconds || 0, 10)
            );

            if (registrationResendTimer) {
                window.clearInterval(registrationResendTimer);
            }

            function render() {
                if (registrationCountdownOutput) {
                    registrationCountdownOutput.textContent = remaining > 0
                        ? String(remaining)
                        : '';
                }

                if (registrationResendButton) {
                    registrationResendButton.disabled = remaining > 0;
                }

                if (remaining <= 0) {
                    if (registrationResendTimer) {
                        window.clearInterval(registrationResendTimer);
                        registrationResendTimer = null;
                    }

                    return;
                }

                remaining -= 1;
            }

            render();

            registrationResendTimer = window.setInterval(
                render,
                1000
            );
        }

        function sendRegistrationCode(button) {
            var data = registrationData();
            var validationError = validateRegistration(data);

            if (validationError) {
                setMessage(validationError, 'error');
                return;
            }

            setBusy(button, true);
            setMessage('', 'info');

            post(
                'gfcb_account_send_registration_code',
                data
            ).then(function (response) {
                if (!response || !response.success) {
                    var retryAfter = (
                        response
                        && response.data
                        && response.data.retry_after
                    )
                        ? parseInt(response.data.retry_after, 10)
                        : 0;

                    if (retryAfter > 0) {
                        startRegistrationCountdown(retryAfter);
                    }

                    throw new Error(
                        responseMessage(
                            response,
                            config.registrationSendErrorMessage
                            || 'ارسال کد ثبت‌نام انجام نشد.'
                        )
                    );
                }

                setMessage(
                    responseMessage(
                        response,
                        'کد ثبت‌نام ارسال شد.'
                    ),
                    'success'
                );

                showRegistrationVerify(
                    response.data || {}
                );
            }).catch(function (error) {
                setMessage(
                    error.message
                    || config.registrationSendErrorMessage
                    || 'ارسال کد ثبت‌نام انجام نشد.',
                    'error'
                );
            }).finally(function () {
                setBusy(button, false);
            });
        }
        
        function showPasswordResetRequest() {
            activateTab('password-reset');

            var loginIdentifierInput = passwordForm
                ? passwordForm.querySelector('[name="identifier"]')
                : null;

            var loginIdentifier = loginIdentifierInput
                ? loginIdentifierInput.value.trim()
                : '';

            if (
                passwordResetIdentifierInput
                && !passwordResetIdentifierInput.value.trim()
            ) {
                passwordResetIdentifierInput.value =
                    loginIdentifier || currentMobile;
            }

            if (passwordResetRequestForm) {
                passwordResetRequestForm.hidden = false;
            }

            if (passwordResetCompleteForm) {
                passwordResetCompleteForm.hidden = true;
            }

            if (passwordResetEmailResult) {
                passwordResetEmailResult.hidden = true;
            }

            if (passwordResetTokenInput) {
                passwordResetTokenInput.value = '';
            }

            if (passwordResetCodeInput) {
                passwordResetCodeInput.value = '';
            }

            if (passwordResetPasswordInput) {
                passwordResetPasswordInput.value = '';
            }

            if (passwordResetConfirmInput) {
                passwordResetConfirmInput.value = '';
            }

            if (passwordResetResendTimer) {
                window.clearInterval(passwordResetResendTimer);
                passwordResetResendTimer = null;
            }

            window.setTimeout(function () {
                if (passwordResetIdentifierInput) {
                    passwordResetIdentifierInput.focus();
                }
            }, 50);
        }

        function showPasswordResetComplete(data) {
            if (passwordResetRequestForm) {
                passwordResetRequestForm.hidden = true;
            }

            if (passwordResetCompleteForm) {
                passwordResetCompleteForm.hidden = false;
            }

            if (passwordResetEmailResult) {
                passwordResetEmailResult.hidden = true;
            }

            if (passwordResetTokenInput) {
                passwordResetTokenInput.value = data.token || '';
            }

            if (passwordResetMaskedOutput) {
                passwordResetMaskedOutput.textContent = data.masked || '';
            }

            startPasswordResetCountdown(
                parseInt(data.resend_after || 60, 10)
            );

            window.setTimeout(function () {
                if (passwordResetCodeInput) {
                    passwordResetCodeInput.focus();
                }
            }, 50);
        }

        function showPasswordResetEmailResult() {
            if (passwordResetRequestForm) {
                passwordResetRequestForm.hidden = true;
            }

            if (passwordResetCompleteForm) {
                passwordResetCompleteForm.hidden = true;
            }

            if (passwordResetEmailResult) {
                passwordResetEmailResult.hidden = false;
            }
        }

        function startPasswordResetCountdown(seconds) {
            var remaining = Math.max(
                0,
                parseInt(seconds || 0, 10)
            );

            if (passwordResetResendTimer) {
                window.clearInterval(passwordResetResendTimer);
            }

            function render() {
                if (passwordResetCountdownOutput) {
                    passwordResetCountdownOutput.textContent = remaining > 0
                        ? String(remaining)
                        : '';
                }

                if (passwordResetResendButton) {
                    passwordResetResendButton.disabled = remaining > 0;
                }

                if (remaining <= 0) {
                    if (passwordResetResendTimer) {
                        window.clearInterval(passwordResetResendTimer);
                        passwordResetResendTimer = null;
                    }

                    return;
                }

                remaining -= 1;
            }

            render();

            passwordResetResendTimer = window.setInterval(
                render,
                1000
            );
        }

        function sendPasswordReset(button) {
            currentPasswordResetIdentifier = normalizeDigits(
                passwordResetIdentifierInput
                    ? passwordResetIdentifierInput.value.trim()
                    : currentPasswordResetIdentifier
            );

            if (!currentPasswordResetIdentifier) {
                setMessage(
                    config.passwordResetIdentifierMessage
                    || 'شماره همراه یا ایمیل را وارد کنید.',
                    'error'
                );

                return;
            }

            setBusy(button, true);
            setMessage('', 'info');

            post(
                'gfcb_account_send_password_reset',
                {
                    identifier: currentPasswordResetIdentifier
                }
            ).then(function (response) {
                if (!response || !response.success) {
                    var retryAfter = (
                        response
                        && response.data
                        && response.data.retry_after
                    )
                        ? parseInt(response.data.retry_after, 10)
                        : 0;

                    if (retryAfter > 0) {
                        startPasswordResetCountdown(retryAfter);
                    }

                    throw new Error(
                        responseMessage(
                            response,
                            config.passwordResetSendErrorMessage
                            || 'شروع بازیابی رمز انجام نشد.'
                        )
                    );
                }

                setMessage(
                    responseMessage(
                        response,
                        'راهنمای بازیابی ارسال شد.'
                    ),
                    'success'
                );

                if (
                    response.data
                    && response.data.mode === 'email'
                ) {
                    showPasswordResetEmailResult();
                    return;
                }

                showPasswordResetComplete(
                    response.data || {}
                );
            }).catch(function (error) {
                setMessage(
                    error.message
                    || config.passwordResetSendErrorMessage
                    || 'شروع بازیابی رمز انجام نشد.',
                    'error'
                );
            }).finally(function () {
                setBusy(button, false);
            });
        }

        function sendCode(button) {
            currentMobile = normalizeMobile(
                mobileInput ? mobileInput.value.trim() : currentMobile
            );

            if (!/^09\d{9}$/.test(currentMobile)) {
                setMessage(
                    config.invalidMobileMessage
                    || 'شماره همراه معتبر نیست.',
                    'error'
                );

                if (mobileInput) {
                    mobileInput.focus();
                }

                return;
            }

            setBusy(button, true);
            setMessage('', 'info');

            post(
                'gfcb_account_send_login_code',
                {
                    mobile: currentMobile
                }
            ).then(function (response) {
                if (!response || !response.success) {
                    var retryAfter = (
                        response
                        && response.data
                        && response.data.retry_after
                    )
                        ? parseInt(response.data.retry_after, 10)
                        : 0;

                    if (retryAfter > 0) {
                        startCountdown(retryAfter);
                    }

                    throw new Error(
                        responseMessage(
                            response,
                            config.sendErrorMessage
                            || 'ارسال کد انجام نشد.'
                        )
                    );
                }

                setMessage(
                    responseMessage(
                        response,
                        'کد ورود ارسال شد.'
                    ),
                    'success'
                );

                showVerifyStep(
                    response.data || {}
                );
            }).catch(function (error) {
                setMessage(
                    error.message
                    || config.sendErrorMessage
                    || 'ارسال کد انجام نشد.',
                    'error'
                );
            }).finally(function () {
                setBusy(button, false);
            });
        }

        tabButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                if (
                    authFlow !== 'login'
                    || root.querySelector('.is-loading')
                ) {
                    return;
                }

                activateTab(
                    button.dataset.gfcbAuthTab
                );
            });
        });

        if (mobileForm) {
            mobileForm.addEventListener('submit', function (event) {
                event.preventDefault();

                if (root.querySelector('.is-loading')) {
                    return;
                }

                var button = mobileForm.querySelector(
                    'button[type="submit"]'
                );

                if (authFlow === 'identify') {
                    identifyMobile(button);
                } else if (authFlow === 'login') {
                    sendCode(button);
                }
            });
        }

        if (verifyForm) {
            verifyForm.addEventListener('submit', function (event) {
                event.preventDefault();

                var button = verifyForm.querySelector(
                    'button[type="submit"]'
                );

                var code = normalizeDigits(
                    codeInput ? codeInput.value.trim() : ''
                );

                if (!/^\d{6}$/.test(code)) {
                    setMessage(
                        config.invalidCodeMessage
                        || 'کد شش‌رقمی را کامل وارد کنید.',
                        'error'
                    );

                    if (codeInput) {
                        codeInput.focus();
                    }

                    return;
                }

                setBusy(button, true);
                setMessage('', 'info');

                post(
                    'gfcb_account_verify_login_code',
                    {
                        token: tokenInput ? tokenInput.value : '',
                        code: code
                    }
                ).then(function (response) {
                    if (!response || !response.success) {
                        throw new Error(
                            responseMessage(
                                response,
                                config.verifyErrorMessage
                                || 'کد واردشده معتبر نیست.'
                            )
                        );
                    }

                    setMessage(
                        responseMessage(
                            response,
                            'ورود با موفقیت انجام شد.'
                        ),
                        'success'
                    );

                    window.location.assign(
                        response.data && response.data.redirect
                            ? response.data.redirect
                            : (
                                config.accountUrl
                                || window.location.href
                            )
                    );
                }).catch(function (error) {
                    setMessage(
                        error.message
                        || config.verifyErrorMessage
                        || 'کد واردشده معتبر نیست.',
                        'error'
                    );

                    if (codeInput) {
                        codeInput.select();
                    }
                }).finally(function () {
                    setBusy(button, false);
                });
            });
        }

        if (resendButton) {
            resendButton.addEventListener('click', function () {
                if (resendButton.disabled) {
                    return;
                }

                sendCode(resendButton);
            });
        }

        root.querySelectorAll(
            '[data-gfcb-start-over], [data-gfcb-change-mobile]'
        ).forEach(function (button) {
            button.addEventListener('click', function () {
                if (!root.querySelector('.is-loading')) {
                    resetIdentity();
                }
            });
        });

        if (passwordForm) {
            passwordForm.addEventListener('submit', function (event) {
                event.preventDefault();

                var button = passwordForm.querySelector(
                    'button[type="submit"]'
                );

                var identifierInput = passwordForm.querySelector(
                    '[name="identifier"]'
                );

                var passwordInput = passwordForm.querySelector(
                    '[name="password"]'
                );

                var rememberInput = passwordForm.querySelector(
                    '[name="remember"]'
                );

                var identifier = identifierInput
                    ? identifierInput.value.trim()
                    : '';

                var password = passwordInput
                    ? passwordInput.value
                    : '';

                if (!identifier || !password) {
                    setMessage(
                        config.requiredLoginMessage
                        || 'شماره همراه یا ایمیل و رمز عبور را وارد کنید.',
                        'error'
                    );

                    return;
                }

                setBusy(button, true);
                setMessage('', 'info');

                post(
                    'gfcb_account_password_login',
                    {
                        identifier: identifier,
                        password: password,
                        remember: (
                            rememberInput
                            && rememberInput.checked
                        ) ? '1' : ''
                    }
                ).then(function (response) {
                    if (!response || !response.success) {
                        throw new Error(
                            responseMessage(
                                response,
                                config.passwordErrorMessage
                                || 'اطلاعات ورود صحیح نیست.'
                            )
                        );
                    }

                    setMessage(
                        responseMessage(
                            response,
                            'ورود با موفقیت انجام شد.'
                        ),
                        'success'
                    );

                    window.location.assign(
                        response.data && response.data.redirect
                            ? response.data.redirect
                            : (
                                config.accountUrl
                                || window.location.href
                            )
                    );
                }).catch(function (error) {
                    setMessage(
                        error.message
                        || config.passwordErrorMessage
                        || 'اطلاعات ورود صحیح نیست.',
                        'error'
                    );
                }).finally(function () {
                    setBusy(button, false);
                });
            });
        }

        if (registrationForm) {
            registrationForm.addEventListener('submit', function (event) {
                event.preventDefault();

                sendRegistrationCode(
                    registrationForm.querySelector(
                        'button[type="submit"]'
                    )
                );
            });
        }

        if (registrationVerifyForm) {
            registrationVerifyForm.addEventListener(
                'submit',
                function (event) {
                    event.preventDefault();

                    var button = registrationVerifyForm.querySelector(
                        'button[type="submit"]'
                    );

                    var code = normalizeDigits(
                        registrationCodeInput
                            ? registrationCodeInput.value.trim()
                            : ''
                    );

                    if (!/^\d{6}$/.test(code)) {
                        setMessage(
                            config.invalidCodeMessage
                            || 'کد شش‌رقمی را کامل وارد کنید.',
                            'error'
                        );

                        return;
                    }

                    var data = registrationData();

                    data.token = registrationTokenInput
                        ? registrationTokenInput.value
                        : '';

                    data.code = code;

                    setBusy(button, true);
                    setMessage('', 'info');

                    post(
                        'gfcb_account_complete_registration',
                        data
                    ).then(function (response) {
                        if (!response || !response.success) {
                            throw new Error(
                                responseMessage(
                                    response,
                                    config.registrationVerifyErrorMessage
                                    || 'تکمیل ثبت‌نام انجام نشد.'
                                )
                            );
                        }

                        setMessage(
                            responseMessage(
                                response,
                                'حساب کاربری ایجاد شد.'
                            ),
                            'success'
                        );

                        window.location.assign(
                            response.data && response.data.redirect
                                ? response.data.redirect
                                : (
                                    config.accountUrl
                                    || window.location.href
                                )
                        );
                    }).catch(function (error) {
                        setMessage(
                            error.message
                            || config.registrationVerifyErrorMessage
                            || 'تکمیل ثبت‌نام انجام نشد.',
                            'error'
                        );
                    }).finally(function () {
                        setBusy(button, false);
                    });
                }
            );
        }

        if (registrationResendButton) {
            registrationResendButton.addEventListener(
                'click',
                function () {
                    if (registrationResendButton.disabled) {
                        return;
                    }

                    sendRegistrationCode(
                        registrationResendButton
                    );
                }
            );
        }

        if (registrationEditButton) {
            registrationEditButton.addEventListener(
                'click',
                function () {
                    showRegistrationEntry();
                    setMessage('', 'info');
                }
            );
        }
        
        if (openPasswordResetButton) {
            openPasswordResetButton.addEventListener(
                'click',
                function () {
                    showPasswordResetRequest();
                    setMessage('', 'info');
                }
            );
        }

        if (closePasswordResetButton) {
            closePasswordResetButton.addEventListener(
                'click',
                function () {
                    activateTab('password');
                    setMessage('', 'info');
                }
            );
        }

        if (passwordResetBackLoginButton) {
            passwordResetBackLoginButton.addEventListener(
                'click',
                function () {
                    activateTab('password');
                    setMessage('', 'info');
                }
            );
        }

        if (passwordResetRequestForm) {
            passwordResetRequestForm.addEventListener(
                'submit',
                function (event) {
                    event.preventDefault();

                    sendPasswordReset(
                        passwordResetRequestForm.querySelector(
                            'button[type="submit"]'
                        )
                    );
                }
            );
        }

        if (passwordResetCompleteForm) {
            passwordResetCompleteForm.addEventListener(
                'submit',
                function (event) {
                    event.preventDefault();

                    var button = passwordResetCompleteForm.querySelector(
                        'button[type="submit"]'
                    );

                    var code = normalizeDigits(
                        passwordResetCodeInput
                            ? passwordResetCodeInput.value.trim()
                            : ''
                    );

                    var password = passwordResetPasswordInput
                        ? passwordResetPasswordInput.value
                        : '';

                    var confirmation = passwordResetConfirmInput
                        ? passwordResetConfirmInput.value
                        : '';

                    if (!/^\d{6}$/.test(code)) {
                        setMessage(
                            config.invalidCodeMessage
                            || 'کد شش‌رقمی را کامل وارد کنید.',
                            'error'
                        );

                        return;
                    }

                    if (password.length < 8) {
                        setMessage(
                            config.passwordResetPasswordMessage
                            || 'رمز جدید باید حداقل ۸ کاراکتر باشد.',
                            'error'
                        );

                        return;
                    }

                    if (password !== confirmation) {
                        setMessage(
                            config.passwordResetMismatchMessage
                            || 'رمز جدید و تکرار آن یکسان نیستند.',
                            'error'
                        );

                        return;
                    }

                    setBusy(button, true);
                    setMessage('', 'info');

                    post(
                        'gfcb_account_complete_password_reset',
                        {
                            token: passwordResetTokenInput
                                ? passwordResetTokenInput.value
                                : '',
                            code: code,
                            password: password,
                            password_confirm: confirmation
                        }
                    ).then(function (response) {
                        if (!response || !response.success) {
                            throw new Error(
                                responseMessage(
                                    response,
                                    config.passwordResetCompleteErrorMessage
                                    || 'تغییر رمز عبور انجام نشد.'
                                )
                            );
                        }

                        setMessage(
                            responseMessage(
                                response,
                                'رمز عبور با موفقیت تغییر کرد.'
                            ),
                            'success'
                        );

                        window.location.assign(
                            response.data && response.data.redirect
                                ? response.data.redirect
                                : (
                                    config.accountUrl
                                    || window.location.href
                                )
                        );
                    }).catch(function (error) {
                        setMessage(
                            error.message
                            || config.passwordResetCompleteErrorMessage
                            || 'تغییر رمز عبور انجام نشد.',
                            'error'
                        );
                    }).finally(function () {
                        setBusy(button, false);
                    });
                }
            );
        }

        if (passwordResetResendButton) {
            passwordResetResendButton.addEventListener(
                'click',
                function () {
                    if (passwordResetResendButton.disabled) {
                        return;
                    }

                    sendPasswordReset(
                        passwordResetResendButton
                    );
                }
            );
        }

        if (passwordResetEditButton) {
            passwordResetEditButton.addEventListener(
                'click',
                function () {
                    showPasswordResetRequest();
                    setMessage('', 'info');
                }
            );
        }

        resetIdentity();
    }

    ready(function () {
        document
            .querySelectorAll('[data-gfcb-account-auth]')
            .forEach(initAuth);
    });
}());