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
        if (!input.hidden) input.dataset.wjTouched = '1';
        input.addEventListener('change', function () {
            input.dataset.wjTouched = '1';
            updateRecordedLabel(input);
        });
        input.addEventListener('input', function () {
            input.dataset.wjTouched = '1';
            updateRecordedLabel(input);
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

    function updateRecordedLabel(input) {
        var label = document.querySelector('[data-wj-recorded-label]');
        if (!label || !input.value) return;
        var selected = new Date(input.value);
        if (!isNaN(selected.getTime())) {
            label.textContent = 'Local time: ' + readableLocal(selected);
        }
    }

    function bindDateOptions() {
        var input = document.querySelector('[data-wj-recorded]');
        if (!input) return;
        document.querySelectorAll('[data-wj-date-select]').forEach(function (button) {
            button.addEventListener('click', function () {
                var selection = button.getAttribute('data-wj-date-select');
                var selectedDate = new Date();
                if (selection === 'yesterday') {
                    selectedDate.setDate(selectedDate.getDate() - 1);
                }
                if (selection !== 'pick') {
                    input.value = localDateTimeValue(selectedDate);
                    input.hidden = true;
                } else {
                    if (!input.value) input.value = localDateTimeValue(selectedDate);
                    input.hidden = false;
                }
                input.dataset.wjTouched = '1';
                updateRecordedLabel(input);
                document.querySelectorAll('[data-wj-date-select]').forEach(function (option) {
                    option.setAttribute('aria-pressed', option === button ? 'true' : 'false');
                });
                if (selection === 'pick') input.focus();
            });
        });
    }

    function bindWeightStepper() {
        document.querySelectorAll('[data-wj-step]').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.querySelector('[data-wj-log-form] input[name="weight"]');
                if (!input) return;
                var current = parseFloat(input.value);
                var step = parseFloat(button.getAttribute('data-wj-step'));
                input.value = (Math.max(0, (isFinite(current) ? current : 0) + step)).toFixed(1);
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });

        var form = document.querySelector('[data-wj-log-form]');
        if (!form) return;
        var input = form.querySelector('input[name="weight"]');
        var unitLabel = form.querySelector('[data-wj-unit-label]');
        var unitInput = form.querySelector('[data-wj-unit]');
        if (!input || !unitLabel || !unitInput) return;
        var currentUnit = unitInput.value;
        document.querySelectorAll('[data-wj-head-unit]').forEach(function (button) {
            button.addEventListener('click', function () {
                var nextUnit = button.getAttribute('data-wj-head-unit');
                var weight = parseFloat(input.value);
                if (isFinite(weight) && nextUnit !== currentUnit) {
                    input.value = (nextUnit === 'lb' ? weight * 2.20462 : weight / 2.20462).toFixed(1);
                }
                currentUnit = nextUnit;
                unitInput.value = currentUnit;
                unitLabel.textContent = currentUnit;
                document.querySelectorAll('[data-wj-head-unit]').forEach(function (option) {
                    option.setAttribute('aria-pressed', option === button ? 'true' : 'false');
                });
            });
        });
    }

    function bindGoalAnchor() {
        function openGoalWhenRequested() {
            if (window.location.hash === '#wj-goal') {
                var details = document.querySelector('#wj-goal .yk-wj__details');
                if (details) details.open = true;
            }
        }

        openGoalWhenRequested();
        window.addEventListener('hashchange', openGoalWhenRequested);
    }

    function boot() {
        guardForms();
        bindRecordedAt();
        bindDateOptions();
        bindWeightStepper();
        bindGoalAnchor();
        var root = document.querySelector('[data-yk-wj]');
        if (root) root.classList.add('is-ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
