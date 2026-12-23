(function () {
    'use strict';

    var root = document.querySelector('[data-ykg-planner]');
    if (!root) {
        return;
    }

    var accountForm = byId('ykg-account-form');
    var accountRoot = document.querySelector('[data-account-save-url]');
    var isAuthenticated = document.body.dataset.userAuthenticated === '1';
    var year = parseInt(root.getAttribute('data-goal-year'), 10) || new Date().getFullYear();
    var historyKey = 'yk_goal_history';
    var palette = ['#b0185e', '#8f96a1', '#d9709d', '#5b6270', '#e7a83a', '#b9bec7', '#7a1240'];
    var icons = {
        home: '<path d="M3 11l9-7 9 7v9H3z"/><path d="M9 20v-6h6v6"/>',
        edu: '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>',
        car: '<path d="M3 16v-4l2-5h14l2 5v4z"/><circle cx="7.5" cy="16.5" r="1.8"/><circle cx="16.5" cy="16.5" r="1.8"/>',
        wed: '<circle cx="9" cy="14" r="5"/><circle cx="15" cy="14" r="5"/><path d="M10 5l2-2 2 2"/>',
        trip: '<path d="M21 3L3 10l7 3 3 7z"/><path d="M10 13l11-10"/>',
        child: '<circle cx="12" cy="13" r="7"/><path d="M9.5 15.5c1.5 1.2 3.5 1.2 5 0M12 6c0-2 2-2 2-2"/>',
        own: '<path d="M5 21V4"/><path d="M5 4h12l-2 4 2 4H5"/>'
    };
    var goals = [
        { key: 'home', name: 'Home', cost: 5000000, years: 10, inflation: 6, returns: 10 },
        { key: 'edu', name: 'Education', cost: 2500000, years: 12, inflation: 6, returns: 11 },
        { key: 'car', name: 'Car', cost: 1000000, years: 4, inflation: 6, returns: 8 },
        { key: 'wed', name: 'Wedding', cost: 2000000, years: 8, inflation: 6, returns: 10 },
        { key: 'trip', name: 'Travel', cost: 300000, years: 2, inflation: 6, returns: 7 },
        { key: 'child', name: 'Child', cost: 1500000, years: 15, inflation: 6, returns: 11 },
        { key: 'own', name: 'Other', cost: 500000, years: 5, inflation: 6, returns: 10 }
    ];
    var controls = {
        cost: root.querySelector('#ykg-cost'),
        years: root.querySelector('#ykg-years'),
        saved: root.querySelector('#ykg-saved'),
        returns: root.querySelector('#ykg-return'),
        inflation: root.querySelector('#ykg-inflation')
    };
    var selectedGoal = goals[1];
    var resultData = null;
    var shownAmount = 0;
    var animationFrame = 0;
    var deletePrompt = null;
    var goalTypeForKey = {
        home: 'home',
        edu: 'education',
        car: 'car',
        wed: 'marriage',
        trip: 'vacation',
        child: 'child',
        own: 'custom'
    };
    var keyForGoalType = {
        home: 'home',
        education: 'edu',
        car: 'car',
        marriage: 'wed',
        vacation: 'trip',
        child: 'child',
        custom: 'own'
    };
    var costLogMin = Math.log10(50000);
    var costLogMax = 8;

    function byId(id) {
        return root.querySelector('#' + id);
    }

    function roundedCost(value) {
        var unit = value < 100000 ? 5000 : value < 1000000 ? 10000 : value < 10000000 ? 50000 : value < 50000000 ? 100000 : 500000;
        return Math.round(value / unit) * unit;
    }

    function costFromPosition(position) {
        return roundedCost(Math.pow(10, costLogMin + (position / 1000) * (costLogMax - costLogMin)));
    }

    function costPosition(value) {
        var position = Math.round(((Math.log10(Math.max(50000, Math.min(100000000, value))) - costLogMin) / (costLogMax - costLogMin)) * 1000);
        return Math.max(0, Math.min(1000, position));
    }

    function savingsFromPosition(position) {
        return position <= 0 ? 0 : roundedCost(Math.pow(10, 4 + (position / 1000) * 4));
    }

    function savingsPosition(value) {
        if (value <= 0) {
            return 0;
        }
        var position = Math.round(((Math.log10(Math.max(10000, Math.min(100000000, value))) - 4) / 4) * 1000);
        return Math.max(1, Math.min(1000, position));
    }

    function inr(value) {
        return '\u20B9' + Math.round(value).toLocaleString('en-IN');
    }

    function compactRupees(value) {
        value = Math.round(value);
        if (value >= 10000000) {
            return '\u20B9' + (Math.round((value / 10000000) * 100) / 100) + ' Cr';
        }
        if (value >= 100000) {
            return '\u20B9' + (Math.round((value / 100000) * 10) / 10) + 'L';
        }
        if (value >= 1000) {
            return '\u20B9' + Math.round(value / 1000) + 'K';
        }
        return '\u20B9' + value;
    }

    function monthlySip(gap, months, returns) {
        if (gap <= 0) {
            return 0;
        }
        if (months < 1) {
            return gap;
        }
        var monthlyRate = returns / 1200;
        return gap * monthlyRate / (Math.pow(1 + monthlyRate, months) - 1);
    }

    function calculate(cost, years, saved, inflation, returns, lateBy) {
        var futureCost = cost * Math.pow(1 + inflation / 100, years);
        var futureSavings = saved * Math.pow(1 + returns / 100, years);
        var gap = Math.max(0, futureCost - futureSavings);
        var months = (years - (lateBy || 0)) * 12;
        var monthly = monthlySip(gap, months, returns);
        var invested = monthly * months;
        return {
            cost: cost,
            years: years,
            saved: saved,
            inflation: inflation,
            returns: returns,
            futureCost: futureCost,
            futureSavings: futureSavings,
            gap: gap,
            monthly: monthly,
            months: months,
            invested: invested,
            growth: Math.max(0, gap - invested)
        };
    }

    function values() {
        return {
            cost: costFromPosition(Number(controls.cost.value)),
            years: Number(controls.years.value),
            saved: savingsFromPosition(Number(controls.saved.value)),
            inflation: Number(controls.inflation.value),
            returns: Number(controls.returns.value)
        };
    }

    function paintRange(element) {
        var min = Number(element.min);
        var max = Number(element.max);
        var percentage = ((Number(element.value) - min) / (max - min)) * 100;
        element.style.setProperty('--ykg-progress', Math.max(0, Math.min(100, percentage)) + '%');
    }

    function showToast(message, type, title) {
        var notifications = window.YuktioneToast;
        var notify = notifications && notifications[type || 'success'];
        if (typeof notify !== 'function') {
            console.error('YuktioneToast is unavailable; financial goal feedback could not be shown.');
            return;
        }
        notify(message, title ? { title: title } : undefined);
    }

    function renderGoals() {
        byId('ykg-goals').innerHTML = goals.map(function (goal) {
            return '<button class="ykg-goal-choice" type="button" data-goal-key="' + goal.key + '" aria-pressed="' + (goal === selectedGoal) + '">' +
                '<svg viewBox="0 0 24 24" aria-hidden="true">' + icons[goal.key] + '</svg>' + goal.name + '</button>';
        }).join('');
    }

    function refreshLiveValues() {
        Object.keys(controls).forEach(function (key) {
            paintRange(controls[key]);
        });
        var value = values();
        var plan = calculate(value.cost, value.years, value.saved, value.inflation, value.returns);
        var total = Math.max(plan.futureCost, 1);
        var savedPart = Math.min(plan.futureSavings, plan.futureCost);
        var investedPart = plan.invested;
        var growthPart = plan.growth;

        byId('ykg-cost-value').textContent = compactRupees(value.cost);
        byId('ykg-years-value').textContent = value.years + ' yr \u00B7 ' + (year + value.years);
        byId('ykg-saved-value').textContent = value.saved ? compactRupees(value.saved) : '\u20B90';
        byId('ykg-return-value').textContent = value.returns + '%';
        byId('ykg-inflation-value').textContent = value.inflation + '%';
        byId('ykg-live-sip').textContent = plan.gap > 0 ? inr(plan.monthly) + ' /mo' : 'Covered';
        byId('ykg-bar-saved').style.width = (savedPart / total * 100) + '%';
        byId('ykg-bar-invested').style.width = (investedPart / total * 100) + '%';
        byId('ykg-bar-growth').style.width = (growthPart / total * 100) + '%';
        byId('ykg-total-saved').textContent = compactRupees(savedPart);
        byId('ykg-total-invested').textContent = compactRupees(investedPart);
        byId('ykg-total-growth').textContent = compactRupees(growthPart);
    }

    function selectGoal(goal, resetSaved) {
        selectedGoal = goal;
        controls.cost.value = String(costPosition(goal.cost));
        controls.years.value = String(goal.years);
        controls.inflation.value = String(goal.inflation);
        controls.returns.value = String(goal.returns);
        if (resetSaved) {
            controls.saved.value = '0';
        }
        renderGoals();
        refreshLiveValues();
    }

    function currentValues() {
        var value = values();
        return calculate(value.cost, value.years, value.saved, value.inflation, value.returns);
    }

    function showSlide(number) {
        ['ykg-inputs', 'ykg-result', 'ykg-history'].forEach(function (id, index) {
            byId(id).classList.toggle('is-active', index + 1 === number);
        });
        byId('ykg-share-sheet').classList.remove('is-open');
        if (number === 2) {
            shownAmount = 0;
            renderResult();
        } else if (number === 3) {
            renderHistory();
        }
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function animateAmount(target) {
        window.cancelAnimationFrame(animationFrame);
        var startAmount = shownAmount;
        var started = performance.now();
        var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        function frame(now) {
            var progress = reduceMotion ? 1 : Math.min(1, (now - started) / 600);
            var eased = startAmount + (target - startAmount) * (1 - Math.pow(1 - progress, 3));
            shownAmount = eased;
            byId('ykg-result-sip').innerHTML = inr(eased) + ' <small>/ month</small>';
            if (progress < 1) {
                animationFrame = window.requestAnimationFrame(frame);
            }
        }

        animationFrame = window.requestAnimationFrame(frame);
    }

    function chartStep(value) {
        var power = Math.pow(10, Math.floor(Math.log10(value)));
        var fraction = value / power;
        return (fraction < 1.5 ? 1 : fraction < 3 ? 2 : fraction < 7 ? 5 : 10) * power;
    }

    function drawChart() {
        var svg = byId('ykg-chart');
        var width = svg.clientWidth;
        var height = svg.clientHeight;
        if (!resultData || !width) {
            return;
        }

        var plan = resultData;
        var months = plan.years * 12;
        var monthlyRate = plan.returns / 1200;
        var left = width < 520 ? 40 : 52;
        var right = 14;
        var topPad = 22;
        var bottom = 24;
        var valueAt = function (month) {
            var growth = Math.pow(1 + plan.returns / 100, month / 12);
            var monthlyGrowth = month > 0 && plan.monthly ? plan.monthly * (Math.pow(1 + monthlyRate, month) - 1) / monthlyRate : 0;
            return plan.saved * growth + monthlyGrowth;
        };
        var investedAt = function (month) {
            return plan.saved + plan.monthly * month;
        };
        var goalAt = function (month) {
            return plan.cost * Math.pow(1 + plan.inflation / 100, month / 12);
        };
        var maximum = Math.max(plan.futureCost, valueAt(months), 1) * 1.08;
        var x = function (month) {
            return left + ((width - left - right) * month / months);
        };
        var y = function (value) {
            return topPad + ((height - topPad - bottom) * (1 - value / maximum));
        };
        var points = [];
        var interval = Math.max(1, Math.floor(months / 120));
        for (var month = 0; month <= months; month += interval) {
            points.push(month);
        }
        if (points[points.length - 1] !== months) {
            points.push(months);
        }
        var areaPath = function (getValue) {
            return 'M' + x(0) + ',' + y(0) + points.map(function (point) {
                return 'L' + x(point).toFixed(1) + ',' + y(getValue(point)).toFixed(1);
            }).join('') + 'L' + x(months) + ',' + y(0) + 'Z';
        };
        var linePath = function (getValue) {
            return points.map(function (point, index) {
                return (index ? 'L' : 'M') + x(point).toFixed(1) + ',' + y(getValue(point)).toFixed(1);
            }).join('');
        };
        var increment = chartStep(maximum / 4);
        var grid = '';
        for (var tick = increment; tick < maximum; tick += increment) {
            grid += '<line x1="' + left + '" x2="' + (width - right) + '" y1="' + y(tick) + '" y2="' + y(tick) + '" stroke="#e3e5ea"/>' +
                '<text x="' + (left - 8) + '" y="' + (y(tick) + 4) + '" text-anchor="end">' + compactRupees(tick) + '</text>';
        }
        var yearInterval = Math.max(1, Math.ceil(plan.years / (width < 520 ? 4 : 7)));
        for (var yearTick = 0; yearTick <= plan.years; yearTick += yearInterval) {
            grid += '<text x="' + x(yearTick * 12) + '" y="' + (height - 6) + '" text-anchor="' + (yearTick === 0 ? 'start' : 'middle') + '">' +
                (yearTick === 0 ? 'Now' : year + yearTick) + '</text>';
        }
        svg.innerHTML = '<defs><linearGradient id="ykg-gradient" x1="0" y1="0" x2="0" y2="1">' +
            '<stop offset="0" stop-color="#b0185e" stop-opacity=".35"/><stop offset="1" stop-color="#b0185e" stop-opacity=".03"/>' +
            '</linearGradient></defs>' + grid +
            '<path d="' + areaPath(valueAt) + '" fill="url(#ykg-gradient)"/>' +
            '<path d="' + areaPath(investedAt) + '" fill="#c3c8d0" opacity=".75"/>' +
            '<path d="' + linePath(goalAt) + '" fill="none" stroke="#8f96a1" stroke-width="2" stroke-dasharray="6 5"/>' +
            '<path d="' + linePath(valueAt) + '" fill="none" stroke="#b0185e" stroke-width="3" stroke-linejoin="round"/>' +
            '<line x1="' + left + '" x2="' + (width - right) + '" y1="' + y(0) + '" y2="' + y(0) + '" stroke="#c3c8d0"/>' +
            '<circle cx="' + x(months) + '" cy="' + y(plan.futureCost) + '" r="6" fill="#b0185e" stroke="#fff" stroke-width="3"/>' +
            '<text x="' + (x(months) - 10) + '" y="' + (y(plan.futureCost) - 10) + '" text-anchor="end" style="font-weight:700;fill:#1f2228;paint-order:stroke;stroke:#fff;stroke-width:4px">' +
            compactRupees(plan.futureCost) + ' in ' + (year + plan.years) + '</text>';
    }

    function renderRing(plan, covered) {
        var total = Math.max(plan.futureCost, 1);
        var circumference = 2 * Math.PI * 48;
        var parts = [
            { color: '#8f96a1', label: 'Your savings', amount: Math.min(plan.futureSavings, plan.futureCost) },
            { color: '#c3c8d0', label: 'Monthly SIP', amount: covered ? 0 : plan.invested },
            { color: '#b0185e', label: 'Growth', amount: covered ? 0 : plan.growth }
        ];
        var offset = 0;
        var circles = '<circle cx="60" cy="60" r="48" fill="none" stroke="#e8eaee" stroke-width="16"/>';
        parts.forEach(function (part) {
            var length = (part.amount / total) * circumference;
            if (length > 0.5) {
                circles += '<circle cx="60" cy="60" r="48" fill="none" stroke="' + part.color + '" stroke-width="16" stroke-dasharray="' +
                    length + ' ' + circumference + '" stroke-dashoffset="' + (-offset) + '" transform="rotate(-90 60 60)"/>';
            }
            offset += length;
        });
        byId('ykg-ring').innerHTML = circles +
            '<text class="ykg-ring-total" x="60" y="60" text-anchor="middle">' + compactRupees(plan.futureCost) + '</text>' +
            '<text class="ykg-ring-date" x="60" y="76" text-anchor="middle">in ' + (year + plan.years) + '</text>';
        byId('ykg-breakdown').innerHTML = parts.map(function (part) {
            return '<div class="ykg-breakdown-row"><i style="background:' + part.color + '"></i><span>' + part.label + '</span><b>' +
                Math.round(part.amount / total * 100) + '%</b></div>';
        }).join('');
    }

    function renderBars(plan, covered) {
        if (covered) {
            byId('ykg-bars').innerHTML = '<p class="ykg-covered">Your savings already cover it.</p>';
            return;
        }
        var rows = [{ label: 'Start now', amount: plan.monthly, current: true }];
        if (plan.years > 1) {
            rows.push({
                label: 'Start 1 yr late',
                amount: calculate(plan.cost, plan.years, plan.saved, plan.inflation, plan.returns, 1).monthly,
                current: false
            });
        }
        var maximum = Math.max.apply(null, rows.map(function (row) { return row.amount; }).concat([1]));
        byId('ykg-bars').innerHTML = rows.map(function (row) {
            return '<div class="ykg-bar-row' + (row.current ? ' is-current' : '') + '"><span>' + row.label +
                '</span><div class="ykg-bar-track"><span style="width:' + (row.amount / maximum * 100) + '%"></span></div><b>' +
                compactRupees(row.amount) + '</b></div>';
        }).join('');
    }

    function shareText() {
        return 'My ' + selectedGoal.name + ' goal: ' + compactRupees(resultData.cost) + ' today, needed in ' + resultData.years +
            ' years (' + (year + resultData.years) + ') = ' + compactRupees(resultData.futureCost) +
            '. Monthly SIP: ' + inr(resultData.monthly) + ' at ' + resultData.returns + '% return, ' +
            resultData.inflation + '% price rise. Planned with YuktiOne Goal Calculator.';
    }

    function renderResult() {
        var value = values();
        resultData = calculate(value.cost, value.years, value.saved, value.inflation, value.returns);
        var covered = resultData.gap <= 0;
        byId('ykg-result-label').textContent = covered ? 'Already covered, invest' : 'Invest every month for ' + value.years + ' yr';
        animateAmount(resultData.monthly);
        byId('ykg-tags').innerHTML = '<span class="ykg-tag">' + selectedGoal.name + '</span><span class="ykg-tag">' +
            compactRupees(resultData.futureCost) + ' in ' + (year + value.years) + '</span><span class="ykg-tag">' +
            value.returns + '% return</span><span class="ykg-tag">' + value.inflation + '% price rise</span>';
        drawChart();
        renderRing(resultData, covered);
        renderBars(resultData, covered);
        var text = encodeURIComponent(shareText());
        byId('ykg-whatsapp').href = 'https://wa.me/?text=' + text;
        byId('ykg-email').href = 'mailto:?subject=' + encodeURIComponent('My goal plan') + '&body=' + text;
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[character];
        });
    }

    function readHistory() {
        try {
            var raw = window.localStorage.getItem(historyKey);
            var parsed = raw ? JSON.parse(raw) : [];
            if (!Array.isArray(parsed)) {
                return { ok: false, plans: [] };
            }
            var plans = parsed.filter(function (plan) {
                if (!plan || typeof plan !== 'object' || !goals.some(function (goal) { return goal.key === plan.k; })) {
                    return false;
                }
                return Number.isFinite(Number(plan.t)) && Number(plan.t) > 0 &&
                    Number.isFinite(Number(plan.c)) && Number(plan.c) >= 50000 && Number(plan.c) <= 100000000 &&
                    Number.isFinite(Number(plan.y)) && Number(plan.y) >= 1 && Number(plan.y) <= 30 &&
                    Number.isFinite(Number(plan.s)) && Number(plan.s) >= 0 && Number(plan.s) <= 100000000 &&
                    Number.isFinite(Number(plan.i)) && Number(plan.i) >= 2 && Number(plan.i) <= 14 &&
                    Number.isFinite(Number(plan.R)) && Number(plan.R) >= 4 && Number(plan.R) <= 16;
            }).map(function (plan) {
                var goal = goals.find(function (item) { return item.key === plan.k; });
                var savedPlan = calculate(Number(plan.c), Number(plan.y), Number(plan.s), Number(plan.i), Number(plan.R));
                return {
                    t: Number(plan.t),
                    k: goal.key,
                    n: goal.name,
                    c: Number(plan.c),
                    y: Number(plan.y),
                    s: Number(plan.s),
                    i: Number(plan.i),
                    R: Number(plan.R),
                    p: savedPlan.monthly
                };
            });
            return { ok: true, plans: plans };
        } catch (error) {
            return { ok: false, plans: [] };
        }
    }

    function writeHistory(plans) {
        try {
            window.localStorage.setItem(historyKey, JSON.stringify(plans));
            return true;
        } catch (error) {
            return false;
        }
    }

    function historyIcon(key, color) {
        return '<span class="ykg-history-icon" style="background:' + color + '"><svg viewBox="0 0 24 24" aria-hidden="true">' +
            icons[key] + '</svg></span>';
    }

    function renderHistory() {
        var loaded = readHistory();
        var summary = byId('ykg-history-summary');
        var list = byId('ykg-history-list');
        if (!loaded.ok) {
            summary.innerHTML = '';
            list.innerHTML = '<div class="ykg-empty" role="alert">Saved plans could not be read from this device.</div>';
            return;
        }
        var plans = loaded.plans;
        if (!plans.length) {
            summary.innerHTML = '';
            list.innerHTML = '<div class="ykg-empty"><svg viewBox="0 0 64 64" aria-hidden="true"><rect x="10" y="14" width="44" height="40" rx="6"/><path d="M10 24h44M22 8v10M42 8v10M22 36h20M22 44h12"/></svg><div>No saved plans yet.<br>Make a plan and tap Save.</div></div>';
            return;
        }

        var totalMonthly = plans.reduce(function (sum, plan) { return sum + plan.p; }, 0);
        summary.innerHTML = '<div class="ykg-summary"><div><div class="ykg-summary-label">Saved plans</div><div class="ykg-summary-value">' +
            plans.length + '</div></div><div><div class="ykg-summary-label" style="text-align:right">Total monthly SIP</div><div class="ykg-summary-value is-highlight">' +
            inr(totalMonthly) + '</div></div><div class="ykg-stack">' + plans.map(function (plan, index) {
                var percentage = plan.p / Math.max(totalMonthly, 1) * 100;
                return '<i style="width:' + percentage + '%;background:' + palette[index % palette.length] + '" title="' + escapeHtml(plan.n) + '"></i>';
            }).join('') + '</div></div>';

        list.innerHTML = plans.map(function (plan, index) {
            var projection = calculate(plan.c, plan.y, plan.s, plan.i, plan.R);
            var date = new Date(plan.t).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
            var actions;
            if (deletePrompt === plan.t) {
                actions = '<span class="ykg-confirm-label">Delete this plan?</span><button type="button" data-keep>Keep</button>' +
                    '<button type="button" class="is-confirm" data-confirm-delete="' + plan.t + '">Delete</button>';
            } else {
                actions = '<button type="button" class="is-delete" data-delete="' + plan.t + '">Delete</button>' +
                    '<button type="button" data-open-plan="' + plan.t + '">Open</button>';
            }
            return '<article class="ykg-history-item">' + historyIcon(plan.k, palette[index % palette.length]) +
                '<b class="ykg-history-name">' + escapeHtml(plan.n) + '</b><div class="ykg-history-amount">' + inr(plan.p) +
                '<small> /mo</small></div><div class="ykg-history-meta">' + compactRupees(plan.c) + ' today \u2192 ' +
                compactRupees(projection.futureCost) + ' in ' + (new Date(plan.t).getFullYear() + plan.y) + ' \u00B7 ' +
                plan.R + '% return \u00B7 saved ' + date + '</div><div class="ykg-history-actions">' + actions + '</div></article>';
        }).join('');
    }

    function persistCurrentPlan() {
        var loaded = readHistory();
        if (!loaded.ok) {
            showToast('Saved plans could not be read on this device', 'error');
            return;
        }
        var value = values();
        var plan = calculate(value.cost, value.years, value.saved, value.inflation, value.returns);
        var plans = loaded.plans;
        plans.unshift({
            t: Date.now(),
            k: selectedGoal.key,
            n: selectedGoal.name,
            c: value.cost,
            y: value.years,
            s: value.saved,
            i: value.inflation,
            R: value.returns,
            p: plan.monthly
        });
        if (!writeHistory(plans.slice(0, 50))) {
            showToast('Could not save on this device', 'error');
            return;
        }
        showToast('Your financial goal plan has been saved on this device.', 'success', 'Plan saved');
    }

    function setFormValues() {
        var form = byId('ykg-account-form');
        if (!form) {
            return;
        }
        var value = values();
        var type = goalTypeForKey[selectedGoal.key];
        form.querySelectorAll('input[name="goal_type"]').forEach(function (radio) {
            radio.checked = radio.value === type;
        });
        form.querySelector('[name="goal_name"]').value = selectedGoal.name;
        form.querySelector('[name="current_cost"]').value = String(value.cost);
        form.querySelector('[name="years"]').value = String(value.years);
        form.querySelector('[name="existing_savings"]').value = String(value.saved);
        form.querySelector('[name="inflation_percent"]').value = String(value.inflation);
        form.querySelector('[name="expected_return_percent"]').value = String(value.returns);
    }

    function restoreFromForm() {
        var form = byId('ykg-account-form');
        if (!form) {
            return false;
        }
        var cost = Number(form.querySelector('[name="current_cost"]').value);
        var years = Number(form.querySelector('[name="years"]').value);
        if (!Number.isFinite(cost) || cost <= 0 || !Number.isFinite(years) || years <= 0) {
            return false;
        }
        var selectedType = form.querySelector('input[name="goal_type"]:checked');
        var key = selectedType ? keyForGoalType[selectedType.value] : null;
        var goal = goals.find(function (item) { return item.key === key; }) || goals[6];
        selectedGoal = goal;
        controls.cost.value = String(costPosition(cost));
        controls.years.value = String(Math.max(1, Math.min(30, Math.round(years))));
        controls.saved.value = String(savingsPosition(Number(form.querySelector('[name="existing_savings"]').value) || 0));
        controls.inflation.value = String(Math.max(2, Math.min(14, Number(form.querySelector('[name="inflation_percent"]').value) || goal.inflation)));
        controls.returns.value = String(Math.max(4, Math.min(16, Number(form.querySelector('[name="expected_return_percent"]').value) || goal.returns)));
        renderGoals();
        refreshLiveValues();
        return true;
    }

    function loadPlan(timestamp) {
        var loaded = readHistory();
        var plan = loaded.ok && loaded.plans.find(function (item) { return item.t === Number(timestamp); });
        if (!plan) {
            showToast('This saved plan is no longer available', 'error');
            renderHistory();
            return;
        }
        selectedGoal = goals.find(function (item) { return item.key === plan.k; }) || goals[6];
        controls.cost.value = String(costPosition(plan.c));
        controls.years.value = String(plan.y);
        controls.saved.value = String(savingsPosition(plan.s));
        controls.inflation.value = String(plan.i);
        controls.returns.value = String(plan.R);
        renderGoals();
        refreshLiveValues();
        showSlide(2);
    }

    function newPlan() {
        deletePrompt = null;
        selectGoal(goals[1], true);
        showSlide(1);
    }

    root.addEventListener('input', function (event) {
        if (event.target && event.target.matches('input[type="range"]')) {
            refreshLiveValues();
        }
    });

    root.addEventListener('click', function (event) {
        var target = event.target;
        var goalButton = target.closest('[data-goal-key]');
        if (goalButton) {
            var goal = goals.find(function (item) { return item.key === goalButton.getAttribute('data-goal-key'); });
            if (goal) {
                selectGoal(goal, false);
            }
        }
        if (target.closest('[data-ykg-history]')) {
            if (isAuthenticated) {
                window.location.assign(accountRoot.getAttribute('data-account-history-url'));
            } else {
                showSlide(3);
            }
        }
        if (target.closest('#ykg-see-plan')) {
            showSlide(2);
        }
        if (target.closest('#ykg-edit')) {
            showSlide(1);
        }
        if (target.closest('#ykg-save')) {
            if (isAuthenticated && accountForm) {
                setFormValues();
                accountForm.action = accountRoot.getAttribute('data-account-save-url');
                accountForm.requestSubmit();
            } else {
                persistCurrentPlan();
            }
        }
        if (target.closest('#ykg-new') || target.closest('#ykg-new-plan')) {
            newPlan();
        }
        if (target.closest('#ykg-history-back')) {
            showSlide(resultData ? 2 : 1);
        }
        if (target.closest('#ykg-share')) {
            byId('ykg-share-sheet').classList.toggle('is-open');
        }
        if (target.closest('#ykg-copy')) {
            if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
                showToast('Copy is not available in this browser', 'error');
            } else {
                navigator.clipboard.writeText(shareText()).then(function () {
                    showToast('The plan details have been copied to your clipboard.', 'success', 'Copied');
                }).catch(function () {
                    showToast('Copy is not allowed here', 'error');
                });
            }
        }
        if (target.closest('[data-delete]')) {
            deletePrompt = Number(target.closest('[data-delete]').getAttribute('data-delete'));
            renderHistory();
        }
        if (target.closest('[data-keep]')) {
            deletePrompt = null;
            renderHistory();
        }
        if (target.closest('[data-confirm-delete]')) {
            var timestamp = Number(target.closest('[data-confirm-delete]').getAttribute('data-confirm-delete'));
            var loaded = readHistory();
            if (!loaded.ok || !writeHistory(loaded.plans.filter(function (plan) { return plan.t !== timestamp; }))) {
                showToast('Could not delete this plan from the device', 'error');
                return;
            }
            deletePrompt = null;
            renderHistory();
            showToast('The financial goal plan has been deleted from this device.', 'success', 'Plan deleted');
        }
        if (target.closest('[data-open-plan]')) {
            loadPlan(target.closest('[data-open-plan]').getAttribute('data-open-plan'));
        }
    });

    if (accountForm) {
        accountForm.addEventListener('submit', setFormValues);
        if (isAuthenticated) {
            var accountSaveAction = root.querySelector('.ykg-account-save');
            if (accountSaveAction) {
                accountSaveAction.hidden = true;
            }
        }
    }

    if (!restoreFromForm()) {
        selectGoal(goals[1], true);
    }

    var chart = byId('ykg-chart');
    if ('ResizeObserver' in window) {
        new ResizeObserver(drawChart).observe(chart);
    } else {
        window.addEventListener('resize', drawChart);
    }
})();
