(function () {
    'use strict';

    var COLORS = {
        essential_expenses: '#3d434d',
        lifestyle_expenses: '#d9709d',
        emis: '#e7a83a',
        investments: '#8f96a1',
        free: '#2e9e6e'
    };

    function byId(id) {
        return document.getElementById(id);
    }

    function inr(value) {
        var amount = Math.round(Number(value) || 0);
        return '₹' + amount.toLocaleString('en-IN');
    }

    function logValue(position, low, high, allowZero) {
        if (allowZero && position <= 0) {
            return 0;
        }
        var value = Math.pow(10, low + (position / 1000) * (high - low));
        var step = value < 10000 ? 500 : (value < 100000 ? 1000 : (value < 1000000 ? 10000 : (value < 10000000 ? 50000 : (value < 50000000 ? 100000 : 500000))));
        return Math.round(value / step) * step;
    }

    function logPosition(value, low, high, allowZero) {
        if (allowZero && value <= 0) {
            return 0;
        }
        return Math.max(allowZero ? 1 : 0, Math.round((Math.log10(Math.max(value, Math.pow(10, low))) - low) / (high - low) * 1000));
    }

    function initPlanner(form) {
        var ranges = Array.prototype.slice.call(form.querySelectorAll('input[type="range"][data-amount]'));
        if (!ranges.length) {
            return;
        }

        var incomeInput = form.elements.namedItem('monthly_income');
        var fields = {
            monthly_income: incomeInput,
            essential_expenses: form.elements.namedItem('essential_expenses'),
            lifestyle_expenses: form.elements.namedItem('lifestyle_expenses'),
            emis: form.elements.namedItem('emis'),
            investments: form.elements.namedItem('investments')
        };
        var rangeFor = {};
        ranges.forEach(function (range) {
            rangeFor[range.getAttribute('data-amount')] = range;
            var value = Number(fields[range.getAttribute('data-amount')].value) || 0;
            range.value = String(range.getAttribute('data-kind') === 'income'
                ? logPosition(value, 4, 6.7, false)
                : logPosition(value, 3, 6.5, true));
        });

        function paint(range) {
            var progress = (Number(range.value) - Number(range.min)) / (Number(range.max) - Number(range.min)) * 100;
            range.style.setProperty('--mmp-progress', progress + '%');
        }

        function currentValues(updateFromRanges) {
            if (updateFromRanges) {
                ranges.forEach(function (range) {
                    var name = range.getAttribute('data-amount');
                    var value = range.getAttribute('data-kind') === 'income'
                        ? logValue(Number(range.value), 4, 6.7, false)
                        : logValue(Number(range.value), 3, 6.5, true);
                    fields[name].value = String(value);
                });
            }
            return {
                monthly_income: Number(fields.monthly_income.value) || 0,
                essential_expenses: Number(fields.essential_expenses.value) || 0,
                lifestyle_expenses: Number(fields.lifestyle_expenses.value) || 0,
                emis: Number(fields.emis.value) || 0,
                investments: Number(fields.investments.value) || 0
            };
        }

        function refresh(updateFromRanges) {
            var values = currentValues(updateFromRanges);
            ranges.forEach(paint);
            byId('mmp-income-value').textContent = inr(values.monthly_income);
            byId('mmp-essential_expenses-value').textContent = inr(values.essential_expenses);
            byId('mmp-lifestyle_expenses-value').textContent = inr(values.lifestyle_expenses);
            byId('mmp-emis-value').textContent = inr(values.emis);
            byId('mmp-investments-value').textContent = inr(values.investments);

            var totalOut = values.essential_expenses + values.lifestyle_expenses + values.emis + values.investments;
            var free = values.monthly_income - totalOut;
            var save = values.investments + Math.max(free, 0);
            var savingPercent = values.monthly_income ? Math.round(save / values.monthly_income * 100) : 0;
            var story = byId('mmp-story');
            var storyBox = byId('mmp-story-box');
            storyBox.classList.toggle('is-negative', free < 0);
            story.replaceChildren();

            if (free < 0) {
                story.appendChild(document.createTextNode('You are short by '));
                var shortfall = document.createElement('em');
                shortfall.textContent = inr(Math.abs(free));
                story.appendChild(shortfall);
                story.appendChild(document.createTextNode(' a month'));
            } else {
                story.appendChild(document.createTextNode('Left free each month: '));
                var freeCash = document.createElement('em');
                freeCash.textContent = inr(free);
                story.appendChild(freeCash);
                story.appendChild(document.createTextNode(' · you keep ' + savingPercent + '% of income'));
            }

            var base = Math.max(values.monthly_income, totalOut, 1);
            var mini = byId('mmp-mini');
            mini.replaceChildren();
            ['essential_expenses', 'lifestyle_expenses', 'emis', 'investments'].forEach(function (name) {
                var segment = document.createElement('i');
                segment.style.width = Math.max(0, values[name] / base * 100) + '%';
                segment.style.background = COLORS[name];
                mini.appendChild(segment);
            });
            if (free > 0) {
                var remainder = document.createElement('i');
                remainder.style.width = free / base * 100 + '%';
                remainder.style.background = COLORS.free;
                mini.appendChild(remainder);
            }
            Array.prototype.forEach.call(form.querySelectorAll('[data-income]'), function (chip) {
                chip.setAttribute('aria-pressed', Number(chip.getAttribute('data-income')) === values.monthly_income ? 'true' : 'false');
            });
        }

        ranges.forEach(function (range) {
            range.addEventListener('input', function () {
                refresh(true);
            });
        });
        var chips = byId('mmp-chips');
        if (chips) {
            chips.addEventListener('click', function (event) {
                var chip = event.target.closest('[data-income]');
                if (!chip) {
                    return;
                }
                rangeFor.monthly_income.value = String(logPosition(Number(chip.getAttribute('data-income')), 4, 6.7, false));
                refresh(true);
            });
        }
        refresh(false);
    }

    function initShare() {
        var toggle = document.querySelector('[data-mmp-share]');
        var panel = document.querySelector('[data-mmp-share-panel]');
        var shareRoot = document.querySelector('[data-share-text]');
        if (!toggle || !panel || !shareRoot) {
            return;
        }
        var text = shareRoot.getAttribute('data-share-text') || '';
        var encoded = encodeURIComponent(text);
        var whatsapp = panel.querySelector('[data-mmp-whatsapp]');
        var email = panel.querySelector('[data-mmp-email]');
        if (whatsapp) {
            whatsapp.href = 'https://wa.me/?text=' + encoded;
        }
        if (email) {
            email.href = 'mailto:?subject=' + encodeURIComponent('My monthly money plan') + '&body=' + encoded;
        }
        toggle.addEventListener('click', function () {
            var opening = panel.hidden;
            panel.hidden = !opening;
            toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
        });
        var copy = panel.querySelector('[data-mmp-copy]');
        if (copy) {
            copy.addEventListener('click', function () {
                if (!navigator.clipboard || !navigator.clipboard.writeText) {
                    copy.textContent = 'Copy is unavailable';
                    return;
                }
                navigator.clipboard.writeText(text).then(function () {
                    copy.textContent = 'Copied';
                }).catch(function () {
                    copy.textContent = 'Copy was blocked';
                });
            });
        }
    }

    function initSave() {
        var form = document.querySelector('form[data-mmp-save]');
        if (!form) {
            return;
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
            }

            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok) {
                        throw new Error(data.message || 'Unable to save your calculation.');
                    }
                    return data;
                });
            }).then(function (data) {
                var toast = window.YuktioneToast && window.YuktioneToast.success;
                if (typeof toast === 'function') {
                    toast(data.status, {
                        title: data.already_saved ? 'Already saved' : 'Calculation saved'
                    });
                }
            }).catch(function (error) {
                var toast = window.YuktioneToast && window.YuktioneToast.error;
                if (typeof toast === 'function') {
                    toast(error.message || 'Unable to save your calculation.', {
                        title: 'Unable to save'
                    });
                }
            }).then(function () {
                if (button) {
                    button.disabled = false;
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = document.querySelector('.yk-mmp form[data-pfm-form]');
        if (form) {
            initPlanner(form);
        }
        initShare();
        initSave();
    });
}());
