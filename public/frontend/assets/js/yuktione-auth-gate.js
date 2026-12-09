(function () {
    'use strict';

    var body = document.body;
    if (!body || body.dataset.userAuthenticated === '1') {
        return;
    }

    var loginUrl = body.dataset.loginUrl;
    if (!loginUrl || !window.HTMLDialogElement) {
        return;
    }

    var dialog = document.createElement('dialog');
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
            '<p id="yk-auth-gate-description">Sign in to save your work and view your private history across your devices.</p>' +
            '<div class="yk-auth-gate__actions">' +
                '<a href="#" data-auth-gate-sign-in>Sign in</a>' +
                '<button type="button" data-auth-gate-back>Back</button>' +
            '</div>' +
        '</div>';
    document.body.appendChild(dialog);

    function isToolAction(control) {
        var toolContext = control.closest('[data-tool-app], [data-yk-tools-ds], [data-yk-pfm], [data-yk-ps], [data-yk-goal], [data-yk-bmi], [data-yk-cit], [data-yk-gratitude], [data-yk-journal], [data-yk-mood], [data-yk-nutrition], [data-yk-weight-journey], [data-yk-water], [data-yk-tarot], #ykMedApp, main[class*="yk-"]');
        return Boolean(toolContext) || window.location.pathname.indexOf('/tools/') === 0;
    }

    function protectedAction(control) {
        if (!control || !isToolAction(control)) {
            return false;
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

    function openPrompt() {
        if (!dialog.open) {
            dialog.showModal();
        }
    }

    function stopAction(event) {
        var control = event.target.closest('a, button, input[type="submit"], input[type="image"], [role="button"]');
        if (!protectedAction(control)) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        openPrompt();
    }

    document.addEventListener('click', stopAction, true);
    document.addEventListener('submit', function (event) {
        var submitter = event.submitter;
        if (!protectedAction(submitter || event.target.querySelector('button[type="submit"], input[type="submit"]'))) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        openPrompt();
    }, true);

    dialog.querySelector('[data-auth-gate-back]').addEventListener('click', function () {
        dialog.close();
    });
    dialog.querySelector('.yk-auth-gate__close').addEventListener('click', function () {
        dialog.close();
    });
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    dialog.querySelector('[data-auth-gate-sign-in]').addEventListener('click', function (event) {
        event.preventDefault();
        var destination = new URL(loginUrl, window.location.href);
        destination.searchParams.set('return_to', window.location.href);
        window.location.assign(destination.toString());
    });
})();
