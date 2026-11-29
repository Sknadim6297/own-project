/**
 * Weight Tracker — duplicate-submit guard + fresh datetime for new entries.
 * Totals/charts remain server-authoritative.
 */
(function () {
    'use strict';

    function pad(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function localDateTimeValue(date) {
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
            + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
    }

    function readableLocal(date) {
        try {
            return new Intl.DateTimeFormat(undefined, {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit'
            }).format(date);
        } catch (e) {
            return date.toLocaleString();
        }
    }

    function refreshRecordedAt(force) {
        var input = document.querySelector('[data-wj-recorded]');
        if (!input) return;
        if (!force && input.dataset.wjTouched === '1') return;
        var now = new Date();
        input.value = localDateTimeValue(now);
        var label = document.querySelector('[data-wj-recorded-label]');
        if (label) {
            label.textContent = 'Local time: ' + readableLocal(now);
        }
    }

    function guardForms() {
        document.querySelectorAll('[data-wj-submit-once]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.getAttribute('data-submitting') === '1') {
                    event.preventDefault();
                    return;
                }
                form.setAttribute('data-submitting', '1');
                form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
                    btn.disabled = true;
                    btn.classList.add('is-busy');
                });
            });
        });
    }

    function bindRecordedAt() {
        var input = document.querySelector('[data-wj-recorded]');
        if (!input) return;
        input.addEventListener('change', function () {
            input.dataset.wjTouched = '1';
        });
        input.addEventListener('input', function () {
            input.dataset.wjTouched = '1';
        });
        // Fresh stamp when the log form is shown (first-timer and returning).
        if (!input.value) {
            refreshRecordedAt(true);
        }
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                refreshRecordedAt(false);
            }
        });
    }

    function boot() {
        guardForms();
        bindRecordedAt();
        var root = document.querySelector('[data-yk-wj]');
        if (root) root.classList.add('is-ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
