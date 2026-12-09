(function () {
    'use strict';

    var root = document.getElementById('yk-debt-emi');
    if (!root || root.getAttribute('data-ready') === '1') return;
    root.setAttribute('data-ready', '1');

    var icons = {
        home: '<path d="M3 11l9-7 9 7v9H3z"/><path d="M9 20v-6h6v6"/>',
        car: '<path d="M3 16v-4l2-5h14l2 5v4z"/><circle cx="7.5" cy="16.5" r="1.8"/><circle cx="16.5" cy="16.5" r="1.8"/>',
        per: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
        edu: '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>',
        biz: '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V4h6v3M3 12h18"/>',
        own: '<circle cx="12" cy="12" r="9"/><path d="M8 12h8M12 8v8"/>'
    };
    var types = [
        { k: 'home', n: 'Home', c: 7500000, d: 20, r: 8.5, y: 20 },
        { k: 'car', n: 'Car', c: 1000000, d: 20, r: 9, y: 5 },
        { k: 'per', n: 'Personal', c: 500000, d: 0, r: 12, y: 3 },
        { k: 'edu', n: 'Education', c: 1500000, d: 0, r: 10, y: 7 },
        { k: 'biz', n: 'Business', c: 2500000, d: 0, r: 13, y: 5 },
        { k: 'own', n: 'Other', c: 500000, d: 0, r: 10, y: 5 }
    ];
    var key = 'yk_emi_history';
    var els = {
        price: root.querySelector('#price'),
        down: root.querySelector('#down'),
        rate: root.querySelector('#rate'),
        yrs: root.querySelector('#yrs'),
        extra: root.querySelector('#extra')
    };
    var selectedType = types[0];
    var plan = null;
    var askingToDelete = null;
    var toastTimer = null;

    function byId(id) { return root.querySelector('#' + id); }
    function nice(value) {
        var step = value < 100000 ? 1000 : value < 1000000 ? 10000 : value < 10000000 ? 50000 : value < 50000000 ? 100000 : 500000;
        return Math.round(value / step) * step;
    }
    function priceOf(value) { return nice(Math.pow(10, 4 + (value / 1000) * 4)); }
    function pricePosition(value) { return Math.round((Math.log10(value) - 4) / 4 * 1000); }
    function extraOf(value) { return value <= 0 ? 0 : nice(Math.pow(10, 3 + (value / 1000) * 2.7)); }
    function extraPosition(value) { return value <= 0 ? 0 : Math.max(1, Math.round((Math.log10(Math.max(value, 1000)) - 3) / 2.7 * 1000)); }
    function inr(value) { return '₹' + Math.round(value).toLocaleString('en-IN'); }
    function compact(value) {
        value = Math.round(value);
        if (value >= 1e7) return '₹' + (+(value / 1e7).toFixed(2)) + ' Cr';
        if (value >= 1e5) return '₹' + (+(value / 1e5).toFixed(1)) + 'L';
        if (value >= 1e3) return '₹' + (+(value / 1e3).toFixed(1)) + 'K';
        return '₹' + value;
    }
    function duration(months) {
        var years = Math.floor(months / 12);
        var remaining = months % 12;
        return (years ? years + ' yr' : '') + (years && remaining ? ' ' : '') + (remaining ? remaining + ' mo' : '') || '0 mo';
    }
    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (char) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char];
        });
    }
    function paint(range) {
        range.style.setProperty('--p', ((range.value - range.min) / (range.max - range.min) * 100) + '%');
    }
    function values() {
        var cost = priceOf(Number(els.price.value));
        var downPercent = Number(els.down.value);
        var downPayment = Math.round(cost * downPercent / 100);
        return {
            cost: cost, downPercent: downPercent, down: downPayment,
            principal: Math.max(0, cost - downPayment), rate: Number(els.rate.value),
            years: Number(els.yrs.value), extra: extraOf(Number(els.extra.value))
        };
    }
    function emiOf(principal, annualRate, months) {
        if (principal <= 0) return 0;
        var monthlyRate = annualRate / 1200;
        return monthlyRate ? principal * monthlyRate * Math.pow(1 + monthlyRate, months) / (Math.pow(1 + monthlyRate, months) - 1) : principal / months;
    }
    function amortize(principal, annualRate, emi, extra) {
        var rate = annualRate / 1200;
        var balance = principal;
        var interest = 0;
        var month = 0;
        var balances = [principal];
        while (balance > 0.5 && month < 600) {
            var interestForMonth = balance * rate;
            interest += interestForMonth;
            balance = Math.max(0, balance + interestForMonth - Math.min(balance + interestForMonth, emi + extra));
            balances.push(balance);
            month += 1;
        }
        return { months: month, interest: interest, balances: balances };
    }
    function calculate(input) {
        var months = input.years * 12;
        var emi = emiOf(input.principal, input.rate, months);
        var standard = amortize(input.principal, input.rate, emi, 0);
        var extra = input.extra || Math.max(1000, Math.round(emi * 0.1 / 500) * 500);
        var accelerated = amortize(input.principal, input.rate, emi, extra);
        return Object.assign({}, input, { months: months, emi: emi, standard: standard, accelerated: accelerated, suggestedExtra: extra, hasExtra: !!input.extra });
    }
    function showToast(message) {
        var toast = byId('toast');
        toast.textContent = message;
        toast.classList.add('on');
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () { toast.classList.remove('on'); }, 2500);
    }
    function renderTypes() {
        byId('types').innerHTML = types.map(function (item) {
            return '<button class="g" type="button" data-kind="' + item.k + '" aria-pressed="' + (item === selectedType) + '"><svg viewBox="0 0 24 24" aria-hidden="true">' + icons[item.k] + '</svg>' + item.n + '</button>';
        }).join('');
    }
    function selectType(item) {
        selectedType = item;
        els.price.value = pricePosition(item.c);
        els.down.value = item.d;
        els.rate.value = item.r;
        els.yrs.value = item.y;
        els.extra.value = 0;
        renderTypes();
        refresh();
    }
    function refresh() {
        Object.keys(els).forEach(function (name) { paint(els[name]); });
        var input = values();
        var emi = emiOf(input.principal, input.rate, input.years * 12);
        var interest = input.principal > 0 ? amortize(input.principal, input.rate, emi, input.extra).interest : 0;
        var total = Math.max(input.principal + interest, 1);
        byId('priceV').textContent = compact(input.cost);
        byId('downV').innerHTML = compact(input.down) + ' <small>' + input.downPercent + '%</small>';
        byId('loanV').textContent = compact(input.principal);
        byId('spD').textContent = compact(input.down);
        byId('sbD').style.width = input.downPercent + '%';
        byId('sbL').style.width = (100 - input.downPercent) + '%';
        byId('liveE').textContent = input.principal > 0 ? inr(emi) + ' /mo' : 'No EMI';
        byId('lbP').style.width = (input.principal / total * 100) + '%';
        byId('lbI').style.width = (interest / total * 100) + '%';
        byId('lkP').textContent = compact(input.principal);
        byId('lkI').textContent = compact(interest);
        byId('rateV').textContent = input.rate + '%';
        byId('yrsV').textContent = input.years + (input.years > 1 ? ' yrs' : ' yr');
        byId('extraV').textContent = input.extra ? compact(input.extra) : 'None';
    }
    function chart() {
        if (!plan || plan.principal <= 0) return;
        var width = 800;
        var height = 220;
        var left = 60;
        var right = width - 18;
        var top = 18;
        var bottom = height - 24;
        var max = plan.principal * 1.08;
        function pointPath(balances) {
            var stride = Math.max(1, Math.floor(balances.length / 120));
            return balances.map(function (balance, index) {
                if (index % stride && index !== balances.length - 1) return '';
                var x = left + (right - left) * index / plan.standard.months;
                var y = top + (bottom - top) * (1 - balance / max);
                return (index ? 'L' : 'M') + x.toFixed(1) + ',' + y.toFixed(1);
            }).join('');
        }
        function areaPath(balances) {
            return pointPath(balances) + 'L' + right + ',' + bottom + 'L' + left + ',' + bottom + 'Z';
        }
        var months = plan.hasExtra ? plan.accelerated.months : plan.standard.months;
        var displayBalances = plan.hasExtra ? plan.accelerated.balances : plan.standard.balances;
        var svg = '<defs><linearGradient id="yk-emi-gradient" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--mag)" stop-opacity=".3"/><stop offset="1" stop-color="var(--mag)" stop-opacity=".03"/></linearGradient></defs>';
        for (var index = 1; index <= 4; index += 1) {
            var y = top + (bottom - top) * index / 5;
            svg += '<line x1="' + left + '" x2="' + right + '" y1="' + y + '" y2="' + y + '" stroke="var(--line)"/>';
            svg += '<text x="' + (left - 8) + '" y="' + (y + 4) + '" text-anchor="end">' + compact(max * (1 - index / 5)) + '</text>';
        }
        var yearStep = Math.max(1, Math.ceil(plan.years / 7));
        for (var year = yearStep; year < plan.years; year += yearStep) {
            var yearX = left + (right - left) * year * 12 / plan.standard.months;
            svg += '<text x="' + yearX + '" y="' + (height - 5) + '" text-anchor="middle">' + (new Date().getFullYear() + year) + '</text>';
        }
        if (plan.hasExtra) svg += '<path d="' + pointPath(plan.standard.balances) + '" fill="none" stroke="var(--sil3)" stroke-width="2" stroke-dasharray="6 5"/>';
        svg += '<path d="' + areaPath(displayBalances) + '" fill="url(#yk-emi-gradient)"/>';
        svg += '<path d="' + pointPath(displayBalances) + '" fill="none" stroke="var(--mag)" stroke-width="3"/>';
        svg += '<line x1="' + left + '" x2="' + right + '" y1="' + bottom + '" y2="' + bottom + '" stroke="var(--sil)"/>';
        svg += '<text x="' + left + '" y="' + (height - 5) + '">Now</text><text x="' + right + '" y="' + (height - 5) + '" text-anchor="end">' + (new Date().getFullYear() + Math.ceil(months / 12)) + '</text>';
        svg += '<text x="' + right + '" y="' + (bottom - 12) + '" text-anchor="end" style="font-weight:700;fill:var(--ink)">Debt-free in ' + duration(months) + '</text>';
        byId('chart').setAttribute('viewBox', '0 0 ' + width + ' ' + height);
        byId('chart').innerHTML = svg;
        byId('keys').innerHTML = plan.hasExtra
            ? '<span><i style="background:var(--mag)"></i>Balance with extra ' + compact(plan.suggestedExtra) + '/mo</span><span><i style="background:none;border:2px dashed var(--sil3)"></i>Balance with EMI only</span>'
            : '<span><i style="background:var(--mag)"></i>Amount left to repay</span>';
    }
    function ring() {
        var borrowed = plan.principal;
        var interest = plan.hasExtra ? plan.accelerated.interest : plan.standard.interest;
        var total = Math.max(borrowed + interest, 1);
        var circumference = 2 * Math.PI * 48;
        var borrowedLength = borrowed / total * circumference;
        var interestLength = interest / total * circumference;
        byId('ring').innerHTML = '<circle cx="60" cy="60" r="48" fill="none" stroke="var(--sil2)" stroke-width="16"/>' +
            '<circle cx="60" cy="60" r="48" fill="none" stroke="var(--sil3)" stroke-width="16" stroke-dasharray="' + borrowedLength + ' ' + circumference + '" transform="rotate(-90 60 60)"/>' +
            '<circle cx="60" cy="60" r="48" fill="none" stroke="var(--mag)" stroke-width="16" stroke-dasharray="' + interestLength + ' ' + circumference + '" stroke-dashoffset="' + -borrowedLength + '" transform="rotate(-90 60 60)"/>' +
            '<text class="c1" x="60" y="60" text-anchor="middle">' + compact(total) + '</text><text class="c2" x="60" y="76" text-anchor="middle">total paid</text>';
        byId('lg').innerHTML = '<div><i style="background:var(--sil3)"></i><span>Amount borrowed</span><b>' + compact(borrowed) + '</b></div><div><i style="background:var(--mag)"></i><span>Interest</span><b>' + compact(interest) + '</b></div>';
    }
    function bars() {
        var baseInterest = plan.standard.interest;
        var fasterInterest = plan.accelerated.interest;
        var max = Math.max(baseInterest, 1);
        byId('bh').textContent = plan.hasExtra ? 'Interest you pay' : 'If you pay a little extra';
        byId('bars').innerHTML = '<div class="br"><span>EMI only</span><div class="t"><span style="width:' + (baseInterest / max * 100) + '%"></span></div><b>' + compact(baseInterest) + '</b></div>' +
            '<div class="br now"><span>+ ' + compact(plan.suggestedExtra) + '/month</span><div class="t"><span style="width:' + (fasterInterest / max * 100) + '%"></span></div><b>' + compact(fasterInterest) + '</b></div>';
        var saved = baseInterest - fasterInterest;
        var monthsSaved = plan.standard.months - plan.accelerated.months;
        byId('saveT').textContent = saved > 0 ? 'Save ' + compact(saved) + ' interest and finish ' + duration(monthsSaved) + ' early' : '';
    }
    function shareText() {
        return 'My ' + selectedType.n + ' EMI plan: borrow ' + compact(plan.principal) + ' at ' + plan.rate + '% for ' + plan.years + ' years. EMI ' + inr(plan.emi) + '/month, total interest ' + compact(plan.standard.interest) + '.' +
            (plan.hasExtra ? ' Paying ' + compact(plan.extra) + ' extra a month saves ' + compact(plan.standard.interest - plan.accelerated.interest) + '.' : '') +
            ' Planned with YuktiOne EMI Calculator.';
    }
    function showSlide(number) {
        ['s1', 's2', 's3'].forEach(function (id, index) { byId(id).classList.toggle('on', index + 1 === number); });
        byId('sheet').classList.remove('on');
        if (number === 2) renderPlan();
        if (number === 3) renderHistory();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function renderPlan() {
        var input = values();
        plan = calculate(input);
        var noLoan = plan.principal <= 0;
        byId('body').hidden = noLoan;
        byId('none').hidden = !noLoan;
        byId('lab').textContent = noLoan ? 'Nothing to borrow' : 'EMI for ' + input.years + (input.years > 1 ? ' years' : ' year');
        byId('big').innerHTML = inr(plan.emi) + ' <small>/ month</small>';
        byId('tags').innerHTML = '<span class="tag">' + selectedType.n + ' · borrow ' + compact(plan.principal) + '</span><span class="tag">' + input.rate + '% a year</span>' +
            (input.extra ? '<span class="tag">+' + compact(input.extra) + '/mo extra</span>' : '');
        if (!noLoan) { chart(); ring(); bars(); }
        var encoded = encodeURIComponent(shareText());
        byId('wa').href = 'https://wa.me/?text=' + encoded;
        byId('mail').href = 'mailto:?subject=' + encodeURIComponent('My EMI plan') + '&body=' + encoded;
    }
    function loadHistory() {
        try {
            var plans = JSON.parse(localStorage.getItem(key) || '[]');
            return Array.isArray(plans) ? plans : [];
        } catch (error) {
            showToast('Saved plans could not be loaded on this device');
            return [];
        }
    }
    function saveHistory(plans) {
        try {
            localStorage.setItem(key, JSON.stringify(plans));
            return true;
        } catch (error) {
            return false;
        }
    }
    function renderHistory() {
        var saved = loadHistory();
        var palette = ['#b0185e', '#8f96a1', '#d9709d', '#5b6270', '#e7a83a', '#b9bec7', '#7a1240'];
        if (!saved.length) {
            byId('sum').innerHTML = '';
            byId('hl').innerHTML = '<div class="empty">No saved plans yet.<br>Work out an EMI and tap Save.</div>';
            return;
        }
        var totalEmi = saved.reduce(function (sum, item) { return sum + item.emi; }, 0);
        byId('sum').innerHTML = '<div class="sum"><div><div class="k">Saved plans</div><div class="n">' + saved.length + '</div></div><div><div class="k" style="text-align:right">Total monthly EMI</div><div class="n m">' + inr(totalEmi) + '</div></div><div class="stack">' +
            saved.map(function (item, index) { return '<i style="width:' + (item.emi / Math.max(totalEmi, 1) * 100) + '%;background:' + palette[index % palette.length] + '"></i>'; }).join('') + '</div></div>';
        byId('hl').innerHTML = saved.map(function (item, index) {
            var date = new Date(item.time).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
            var acts = askingToDelete === String(item.time)
                ? '<span class="ask">Delete this plan?</span><button type="button" data-cancel-delete>Keep</button><button type="button" class="yes" data-confirm-delete="' + item.time + '">Delete</button>'
                : '<button type="button" data-delete="' + item.time + '">Delete</button><button type="button" class="op" data-open="' + item.time + '">Open</button>';
            return '<div class="hi"><div class="ic" style="background:' + palette[index % palette.length] + '"><svg viewBox="0 0 24 24" aria-hidden="true">' + icons[item.kind] + '</svg></div>' +
                '<b>' + escapeHtml(item.name) + ' · ' + compact(item.cost) + '</b><div class="amt">' + inr(item.emi) + '<small> /mo</small></div>' +
                '<div class="meta">Borrow ' + compact(item.principal) + ' at ' + item.rate + '% for ' + item.years + ' yr · saved ' + date + '</div><div class="act">' + acts + '</div></div>';
        }).join('');
    }
    function restore(item) {
        selectedType = types.find(function (type) { return type.k === item.kind; }) || types[5];
        renderTypes();
        els.price.value = pricePosition(item.cost);
        els.down.value = item.downPercent;
        els.rate.value = item.rate;
        els.yrs.value = item.years;
        els.extra.value = extraPosition(item.extra);
        refresh();
        showSlide(2);
    }

    renderTypes();
    selectType(types[0]);
    var restoredPurchase = Number(root.dataset.purchase);
    if (restoredPurchase > 0) {
        els.price.value = Math.max(0, Math.min(1000, pricePosition(Math.max(restoredPurchase, 10000))));
        var restoredDown = Number(root.dataset.downPayment);
        els.down.value = Math.max(0, Math.min(100, Math.round(restoredDown / restoredPurchase * 20) * 5));
        if (root.dataset.rate !== '') els.rate.value = root.dataset.rate;
        if (root.dataset.tenure !== '') els.yrs.value = root.dataset.tenure;
        if (Number(root.dataset.extra) > 0) els.extra.value = extraPosition(Number(root.dataset.extra));
        refresh();
    }
    Object.keys(els).forEach(function (name) { els[name].addEventListener('input', refresh); });
    root.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (!button) return;
        if (button.dataset.kind) selectType(types.find(function (item) { return item.k === button.dataset.kind; }));
        if (button.hasAttribute('data-hist')) {
            if (root.dataset.authenticated === '1') {
                window.location.assign(root.dataset.historyUrl);
            } else {
                showSlide(3);
            }
        }
        if (button.id === 'see') showSlide(2);
        if (button.id === 'edit2') showSlide(1);
        if (button.id === 'new' || button.id === 'new2') { selectType(types[0]); showSlide(1); }
        if (button.id === 'hback') showSlide(plan ? 2 : 1);
        if (button.id === 'share') byId('sheet').classList.toggle('on');
        if (button.id === 'save' && plan) {
            var input = values();
            if (root.dataset.authenticated === '1') {
                var form = byId('yk-debt-emi-save-form');
                var fields = {
                    principal: input.cost,
                    down_payment: input.down,
                    annual_rate_percent: input.rate,
                    tenure_years: input.years,
                    extra_payment: input.extra
                };
                Object.keys(fields).forEach(function (name) {
                    form.elements[name].value = String(fields[name]);
                });
                form.action = root.dataset.saveUrl;
                form.requestSubmit();
                return;
            }

            var history = loadHistory();
            history.unshift({ time: Date.now(), kind: selectedType.k, name: selectedType.n, cost: input.cost, downPercent: input.downPercent, principal: input.principal, rate: input.rate, years: input.years, extra: input.extra, emi: plan.emi });
            showToast(saveHistory(history.slice(0, 50)) ? 'Plan saved on this device' : 'Could not save on this device');
        }
        if (button.id === 'copy' && navigator.clipboard) {
            navigator.clipboard.writeText(shareText()).then(function () { showToast('Copied'); }).catch(function () { showToast('Copy not allowed here'); });
        }
        if (button.dataset.open) {
            var saved = loadHistory().find(function (item) { return String(item.time) === button.dataset.open; });
            if (saved) restore(saved);
        }
        if (button.dataset.delete) { askingToDelete = button.dataset.delete; renderHistory(); }
        if (button.hasAttribute('data-cancel-delete')) { askingToDelete = null; renderHistory(); }
        if (button.dataset.confirmDelete) {
            saveHistory(loadHistory().filter(function (item) { return String(item.time) !== button.dataset.confirmDelete; }));
            askingToDelete = null;
            renderHistory();
            showToast('Plan deleted');
        }
    });
})();
