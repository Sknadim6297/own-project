(() => {
    const root = document.querySelector('[data-yk-inflation-calculator]');
    if (root) {
        const amountRange = root.querySelector('#yk-inf-amount-range');
        const yearsRange = root.querySelector('#yk-inf-years-range');
        const rateRange = root.querySelector('#yk-inf-rate-range');
        const amountInput = root.querySelector('#pfm-amount');
        const yearsInput = root.querySelector('#pfm-inf-years');
        const rateInput = root.querySelector('#pfm-inf-rate');
        const amountOutput = root.querySelector('[data-yk-inf-amount-output]');
        const yearsOutput = root.querySelector('[data-yk-inf-years-output]');
        const rateOutput = root.querySelector('[data-yk-inf-rate-output]');
        const story = root.querySelector('[data-yk-inf-story]');
        const hook = root.querySelector('[data-yk-inf-hook]');
        const chipsRoot = root.querySelector('[data-yk-inf-chips]');
        const currentYear = Number(root.dataset.currentYear);
        const inr = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 });
        const examples = [
            ['Groceries', 15000],
            ['Rent', 30000],
            ['School fees', 100000],
            ['Car', 1000000],
            ['Wedding', 2000000],
            ['Home', 7500000],
        ];

        const format = (value) => `₹${inr.format(Math.round(value))}`;
        const compact = (value) => {
            if (value >= 10000000) return `₹${Number((value / 10000000).toFixed(2))} Cr`;
            if (value >= 100000) return `₹${Number((value / 100000).toFixed(2))}L`;
            if (value >= 1000) return `₹${Number((value / 1000).toFixed(1))}K`;
            return format(value);
        };
        const niceAmount = (value) => {
            const step = value < 10000 ? 500 : value < 100000 ? 1000 : value < 1000000 ? 10000 : value < 10000000 ? 50000 : value < 50000000 ? 100000 : 500000;
            return Math.round(value / step) * step;
        };
        const amountAt = (position) => {
            if (position <= 0) return 0;
            return niceAmount(10 ** (3 + (position / 1000) * 5));
        };
        const positionAt = (value) => {
            if (value <= 0) return 0;
            return Math.max(1, Math.min(1000, Math.round(((Math.log10(Math.max(value, 1000)) - 3) / 5) * 1000)));
        };
        const setTrack = (range) => {
            const progress = ((Number(range.value) - Number(range.min)) / (Number(range.max) - Number(range.min))) * 100;
            range.style.setProperty('--progress', `${progress}%`);
        };

        chipsRoot.innerHTML = examples.map(([label, amount]) => (
            `<button class="yk-inf__chip" type="button" data-amount="${amount}">${label} · ${compact(amount)}</button>`
        )).join('');

        const refresh = () => {
            const amount = amountAt(Number(amountRange.value));
            const years = Number(yearsRange.value);
            const rate = Number(rateRange.value);
            const future = amount * ((1 + rate / 100) ** years);
            const endYear = currentYear + years;

            amountInput.value = String(amount);
            yearsInput.value = String(years);
            rateInput.value = String(rate);
            amountOutput.textContent = format(amount);
            yearsOutput.textContent = `${years} ${years === 1 ? 'yr' : 'yrs'} · ${endYear}`;
            rateOutput.textContent = `${rate}%`;
            story.innerHTML = `${format(amount)} today → <em>${format(future)}</em> in ${endYear}`;
            hook.innerHTML = `<strong>₹100</strong> today will cost <strong>${format(100 * (1.06 ** 10))}</strong> in 10 years.`;

            [amountRange, yearsRange, rateRange].forEach(setTrack);
            chipsRoot.querySelectorAll('[data-amount]').forEach((chip) => {
                chip.setAttribute('aria-pressed', Number(chip.dataset.amount) === amount ? 'true' : 'false');
            });
        };

        const initialAmount = Number(root.dataset.amount);
        amountRange.value = String(positionAt(Number.isFinite(initialAmount) ? initialAmount : 50000));
        yearsRange.value = String(Math.max(1, Math.min(40, Number(root.dataset.years) || 5)));
        rateRange.value = String(Math.max(2, Math.min(15, Number(root.dataset.inflation) || 6)));
        [amountRange, yearsRange, rateRange].forEach((range) => range.addEventListener('input', refresh));
        chipsRoot.addEventListener('click', (event) => {
            const chip = event.target.closest('[data-amount]');
            if (!chip) return;
            amountRange.value = String(positionAt(Number(chip.dataset.amount)));
            refresh();
        });
        refresh();
    }

    const toggle = document.querySelector('[data-yk-inf-share-toggle]');
    const menu = document.querySelector('[data-yk-inf-share-menu]');
    if (toggle && menu) {
        toggle.addEventListener('click', () => {
            const opening = menu.hidden;
            menu.hidden = !opening;
            toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
        });
    }

    const copy = document.querySelector('[data-yk-inf-copy]');
    if (copy) {
        copy.addEventListener('click', async () => {
            const text = document.querySelector('.yk-inf__result-stats')
                ? `${document.querySelector('.yk-inf__hero-result > div:first-child > strong').textContent} — ${document.querySelector('.yk-inf__hero-result > div:first-child > small').textContent}. Worked out with YuktiOne Inflation Calculator.`
                : '';
            try {
                await navigator.clipboard.writeText(text);
                copy.textContent = 'Copied';
            } catch {
                copy.textContent = 'Copy not available';
            }
        });
    }
})();
