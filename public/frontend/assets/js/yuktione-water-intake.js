/**
 * Water Intake Tracker — duplicate-submit guard, goal presets, midnight date check.
 * Totals remain server-authoritative.
 */
(function () {
    'use strict';

    function guardForms() {
        document.querySelectorAll('[data-water-submit-once]').forEach(function (form) {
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

    function bindGoalPresets() {
        document.querySelectorAll('[data-wi-goal-preset]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var form = btn.closest('form') || document.querySelector('[data-wi-goal-form]');
                if (!form) return;
                var input = form.querySelector('#goal-ml, input[name="daily_goal_ml"]');
                if (!input) return;
                input.value = btn.getAttribute('data-wi-goal-preset');
                form.querySelectorAll('[data-wi-goal-preset]').forEach(function (el) {
                    el.classList.toggle('is-active', el === btn);
                });
                input.focus();
            });
        });
    }

    function localDateString(tz) {
        try {
            var parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: tz || 'Asia/Kolkata',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit'
            }).formatToParts(new Date());
            var map = {};
            parts.forEach(function (p) { map[p.type] = p.value; });
            return map.year + '-' + map.month + '-' + map.day;
        } catch (e) {
            var d = new Date();
            var m = d.getMonth() + 1;
            var day = d.getDate();
            return d.getFullYear() + '-' + (m < 10 ? '0' + m : m) + '-' + (day < 10 ? '0' + day : day);
        }
    }

    function watchMidnightRollover() {
        var root = document.querySelector('[data-yk-water][data-wi-date]');
        if (!root || root.getAttribute('data-wi-is-today') !== '1') return;
        var pageDate = root.getAttribute('data-wi-date');
        var tz = root.getAttribute('data-wi-tz') || 'Asia/Kolkata';
        function check() {
            var today = localDateString(tz);
            if (pageDate && today !== pageDate && !root.getAttribute('data-wi-rollover-notified')) {
                root.setAttribute('data-wi-rollover-notified', '1');
                var note = document.createElement('p');
                note.className = 'yk-water__ok';
                note.setAttribute('role', 'status');
                note.textContent = 'A new local day has started. Refresh to see today’s intake (previous days stay in history).';
                var card = root.querySelector('.yk-water__card');
                if (card) {
                    card.insertBefore(note, card.children[2] || card.firstChild);
                }
            }
        }
        check();
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') check();
        });
        setInterval(check, 60000);
    }

    function boot() {
        guardForms();
        bindGoalPresets();
        watchMidnightRollover();
        var root = document.querySelector('[data-yk-water]');
        if (root) root.classList.add('is-ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
