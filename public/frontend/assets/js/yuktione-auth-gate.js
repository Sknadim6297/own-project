/**
 * Global YuktiOne login-required dialog (shared across tools, experts, booking).
 * Exposes window.YuktioneAuthGate.show({ title, message, returnUrl, registerUrl }).
 */
(function () {
    'use strict';

    var body = document.body;
    if (!body) {
        return;
    }

    var loginUrl = body.dataset.loginUrl || '/login';
    var registerUrl = body.dataset.registerUrl || '/register';
    var dialog = null;
    var titleEl = null;
    var descriptionEl = null;
    var signInEl = null;
    var registerEl = null;
    var pendingReturnUrl = null;

    function isAuthenticated() {
        return body.dataset.userAuthenticated === '1';
    }

    function ensureDialog() {
        if (dialog || !window.HTMLDialogElement) {
            return dialog;
        }

        dialog = document.createElement('dialog');
        dialog.className = 'yk-auth-gate';
        dialog.setAttribute('aria-labelledby', 'yk-auth-gate-title');
        dialog.setAttribute('aria-describedby', 'yk-auth-gate-description');
        dialog.innerHTML =
            '<div class="yk-auth-gate__content">' +
                '<button class="yk-auth-gate__close" type="button" aria-label="Close sign-in prompt">&times;</button>' +
                '<span class="yk-auth-gate__icon" aria-hidden="true">' +
                    '<svg viewBox="0 0 24 24"><path d="M12 3 5 6v5c0 4.7 2.9 8.3 7 10 4.1-1.7 7-5.3 7-10V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>' +
                '</span>' +
                '<h2 id="yk-auth-gate-title">Keep your progress in sync</h2>' +
                '<p id="yk-auth-gate-description">Sign in to continue. We will bring you back to this page.</p>' +
                '<div class="yk-auth-gate__actions">' +
                    '<a href="#" data-auth-gate-sign-in>Login</a>' +
                    '<a href="#" class="yk-auth-gate__secondary" data-auth-gate-register>Create Account</a>' +
                '</div>' +
                '<button type="button" class="yk-auth-gate__dismiss" data-auth-gate-back>Close</button>' +
            '</div>';
        document.body.appendChild(dialog);

        titleEl = dialog.querySelector('#yk-auth-gate-title');
        descriptionEl = dialog.querySelector('#yk-auth-gate-description');
        signInEl = dialog.querySelector('[data-auth-gate-sign-in]');
        registerEl = dialog.querySelector('[data-auth-gate-register]');

        dialog.querySelector('[data-auth-gate-back]').addEventListener('click', closePrompt);
        dialog.querySelector('.yk-auth-gate__close').addEventListener('click', closePrompt);
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                closePrompt();
            }
        });
        dialog.addEventListener('cancel', function (event) {
            event.preventDefault();
            closePrompt();
        });

        // Prefer native <a href> navigation (keeps return_to) so assistive / automation
        // clicks still leave the page. Only force-assign if href is missing.
        signInEl.addEventListener('click', function (event) {
            pendingReturnUrl = pendingReturnUrl || window.location.href;
            var href = buildAuthUrl(loginUrl, pendingReturnUrl);
            signInEl.setAttribute('href', href);
            if (!signInEl.getAttribute('href')) {
                event.preventDefault();
                window.location.assign(href);
            }
        });
        registerEl.addEventListener('click', function (event) {
            pendingReturnUrl = pendingReturnUrl || window.location.href;
            var base = registerUrl || loginUrl;
            var href = buildAuthUrl(base, pendingReturnUrl);
            registerEl.setAttribute('href', href);
            if (!registerEl.getAttribute('href')) {
                event.preventDefault();
                window.location.assign(href);
            }
        });

        return dialog;
    }

    function closePrompt() {
        if (dialog && dialog.open) {
            dialog.close();
        }
        document.documentElement.classList.remove('yk-auth-gate-open');
    }

    function buildAuthUrl(base, returnUrl) {
        var destination = new URL(base, window.location.href);
        if (returnUrl) {
            destination.searchParams.set('return_to', returnUrl);
        }
        return destination.toString();
    }

    function goToAuth(base) {
        var target = pendingReturnUrl || window.location.href;
        window.location.assign(buildAuthUrl(base, target));
    }

    function show(options) {
        options = options || {};
        if (isAuthenticated()) {
            return false;
        }
        if (!ensureDialog()) {
            window.location.assign(buildAuthUrl(loginUrl, options.returnUrl || window.location.href));
            return true;
        }

        pendingReturnUrl = options.returnUrl || window.location.href;
        if (titleEl) {
            titleEl.textContent = options.title || 'Sign in to continue';
        }
        if (descriptionEl) {
            descriptionEl.textContent = options.message
                || 'Sign in to continue. We will bring you back to this page when you are done.';
        }
        if (signInEl) {
            signInEl.setAttribute('href', buildAuthUrl(loginUrl, pendingReturnUrl));
        }
        if (registerEl) {
            var reg = options.registerUrl || registerUrl;
            if (reg) {
                registerEl.hidden = false;
                registerEl.setAttribute('href', buildAuthUrl(reg, pendingReturnUrl));
            } else {
                registerEl.hidden = true;
            }
        }

        document.documentElement.classList.add('yk-auth-gate-open');
        if (!dialog.open) {
            dialog.showModal();
        }
        var closeBtn = dialog.querySelector('.yk-auth-gate__close');
        if (closeBtn) {
            closeBtn.focus();
        }
        return true;
    }

    function isToolAction(control) {
        var toolContext = control.closest(
            '[data-tool-app], [data-yk-tools-ds], [data-yk-pfm], [data-yk-ps], [data-yk-goal], [data-yk-bmi], [data-yk-cit], [data-yk-gratitude], [data-yk-journal], [data-yk-mood], [data-yk-nutrition], [data-yk-weight-journey], [data-yk-water], [data-yk-tarot], #ykMedApp, main[class*="yk-"]'
        );
        return Boolean(toolContext) || window.location.pathname.indexOf('/tools/') === 0;
    }

    function protectedAction(control) {
        if (!control || !isToolAction(control)) {
            return false;
        }

        if (control.matches('[data-yk-require-auth], [data-require-auth]')) {
            return true;
        }

        if (control.matches('a[href]')) {
            try {
                var linkPath = new URL(control.href, window.location.href).pathname;
                if (/\/history(?:\/|$)/i.test(linkPath)) {
                    return true;
                }
            } catch (error) {
                return false;
            }
        }

        var label = [
            control.textContent,
            control.getAttribute('aria-label'),
            control.getAttribute('title'),
            control.value
        ].filter(Boolean).join(' ');

        if (/\b(save|history|saved plans|past sessions|my entries)\b/i.test(label)) {
            return true;
        }

        var form = control.closest('form');
        if (form && form.method.toLowerCase() !== 'get') {
            try {
                var actionPath = new URL(form.action, window.location.href).pathname;
                return /^\/tools\/.*\/(?:save|sessions|entries|measurements)(?:\/|$)/i.test(actionPath);
            } catch (error) {
                return false;
            }
        }

        return false;
    }

    function stopAction(event) {
        if (isAuthenticated()) {
            return;
        }
        var control = event.target.closest(
            'a, button, input[type="submit"], input[type="image"], [role="button"], [data-yk-require-auth], [data-require-auth]'
        );
        if (!control) {
            return;
        }

        var explicit = control.closest('[data-yk-require-auth], [data-require-auth]') || control.matches('[data-yk-require-auth], [data-require-auth]');
        if (!explicit && !protectedAction(control)) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        var message = control.getAttribute('data-yk-auth-message')
            || (control.closest('[data-yk-auth-message]') && control.closest('[data-yk-auth-message]').getAttribute('data-yk-auth-message'))
            || null;
        show({
            title: control.getAttribute('data-yk-auth-title') || 'Sign in to continue',
            message: message || 'Sign in to save your work and continue from this page.',
            returnUrl: window.location.href,
        });
    }

    window.YuktioneAuthGate = {
        show: show,
        close: closePrompt,
        isAuthenticated: isAuthenticated,
        loginUrl: function (returnUrl) {
            return buildAuthUrl(loginUrl, returnUrl || window.location.href);
        },
        registerUrl: function (returnUrl) {
            return buildAuthUrl(registerUrl, returnUrl || window.location.href);
        },
    };

    if (!isAuthenticated()) {
        document.addEventListener('click', stopAction, true);
        document.addEventListener('submit', function (event) {
            var submitter = event.submitter;
            var control = submitter || event.target.querySelector('button[type="submit"], input[type="submit"]');
            if (!control) {
                return;
            }
            if (control.matches('[data-yk-require-auth], [data-require-auth]') || protectedAction(control)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                show({
                    title: 'Sign in to continue',
                    message: 'Sign in to save your work and continue from this page.',
                    returnUrl: window.location.href,
                });
            }
        }, true);
    }
})();
