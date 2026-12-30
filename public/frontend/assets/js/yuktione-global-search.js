(() => {
    const header = document.querySelector('[data-public-header]');
    const form = header?.querySelector('[data-header-search]');
    const wrap = header?.querySelector('.yk-navbar__search-wrap');
    const panel = header?.querySelector('[data-search-panel]');
    const input = form?.querySelector('input[name="q"]');
    const toggle = header?.querySelector('[data-home-search-toggle]');
    const mobileToggle = header?.querySelector('[data-mobile-search]');
    const clearButton = form?.querySelector('[data-search-clear]');
    const status = form?.querySelector('[data-search-status]');

    if (!header || !form || !wrap || !panel || !input) {
        return;
    }

    const suggestUrl = form.dataset.suggestUrl;
    const catalogUrl = form.dataset.catalogUrl;
    const resultsUrl = form.dataset.resultsUrl;
    const scope = form.dataset.searchScope || 'guest';
    const storageKey = `yuktione.search.recent.${scope}`;
    const catalogKey = 'yuktione.search.catalog.' + form.dataset.programmesEnabled;
    const groupOrder = [
        ['tools', 'Tools'],
        ['categories', 'Categories'],
        ['services', 'Services'],
        ['experts', 'Experts'],
        ['programmes', 'Programmes'],
        ['articles', 'Articles'],
    ];
    const desktop = window.matchMedia('(min-width: 64rem)');
    let debounceTimer = 0;
    let abortController = null;
    let catalogController = null;
    let activeIndex = -1;
    let latestQuery = '';
    let catalog = readStoredCatalog();
    let catalogPromise = null;
    let popular = Array.isArray(catalog?.popular) ? catalog.popular : [];

    const escapeHtml = (value) => String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const highlight = (text, query) => {
        const safe = escapeHtml(text);
        const tokens = query.trim().split(/\s+/).filter((token) => token.length > 0)
            .map((token) => token.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
        if (!tokens.length) {
            return safe;
        }
        return safe.replace(new RegExp(`(${tokens.join('|')})`, 'ig'), '<mark>$1</mark>');
    };

    const readRecent = () => {
        try {
            const parsed = JSON.parse(localStorage.getItem(storageKey) || '[]');
            return Array.isArray(parsed) ? parsed.filter((item) => typeof item === 'string' && item.trim() !== '').slice(0, 8) : [];
        } catch (error) {
            return [];
        }
    };

    const writeRecent = (items) => {
        localStorage.setItem(storageKey, JSON.stringify(items.slice(0, 8)));
    };

    const remember = (query) => {
        const value = query.trim();
        if (!value) {
            return;
        }
        writeRecent([value, ...readRecent().filter((item) => item.toLowerCase() !== value.toLowerCase())]);
    };

    function readStoredCatalog() {
        try {
            const parsed = JSON.parse(sessionStorage.getItem(catalogKey) || 'null');
            return parsed && Array.isArray(parsed.items) ? parsed : null;
        } catch (error) {
            return null;
        }
    }

    const storeCatalog = (payload) => {
        catalog = payload;
        popular = Array.isArray(payload.popular) ? payload.popular : [];
        try {
            sessionStorage.setItem(catalogKey, JSON.stringify(payload));
        } catch (error) {
            // Ignore quota errors; in-memory catalog still works.
        }
    };

    const tokens = (query) => query.toLowerCase().split(/\s+/).filter((token) => token.length >= 1);

    const typoScore = (needle, candidate) => {
        if (!needle || !candidate || needle.length < 4 || candidate.length < 4) {
            return 0;
        }
        if (Math.abs(needle.length - candidate.length) > 2) {
            return 0;
        }
        const left = needle.slice(0, 255);
        const right = candidate.slice(0, 255);
        const rows = left.length + 1;
        const cols = right.length + 1;
        const matrix = Array.from({ length: rows }, () => new Array(cols).fill(0));
        for (let i = 0; i < rows; i += 1) {
            matrix[i][0] = i;
        }
        for (let j = 0; j < cols; j += 1) {
            matrix[0][j] = j;
        }
        for (let i = 1; i < rows; i += 1) {
            for (let j = 1; j < cols; j += 1) {
                const cost = left[i - 1] === right[j - 1] ? 0 : 1;
                matrix[i][j] = Math.min(
                    matrix[i - 1][j] + 1,
                    matrix[i][j - 1] + 1,
                    matrix[i - 1][j - 1] + cost
                );
            }
        }
        const distance = matrix[left.length][right.length];
        const length = Math.max(left.length, right.length);
        if (distance === 1 && length >= 4) {
            return 48;
        }
        if (distance === 2 && length >= 7) {
            return 32;
        }
        return 0;
    };

    const scoreItem = (query, fields) => {
        const needle = query.toLowerCase();
        const queryTokens = tokens(query);
        let primary = 0;
        let secondary = 0;

        fields.forEach((field, index) => {
            const haystack = String(field || '').toLowerCase().trim();
            if (!haystack) {
                return;
            }
            let score = 0;
            if (haystack === needle) {
                score = 100;
            } else if (haystack.startsWith(needle)) {
                score = 88;
            } else if (haystack.includes(needle)) {
                score = 76;
            } else if (queryTokens.length && queryTokens.every((token) => haystack.includes(token))) {
                score = 68;
            } else if (queryTokens.length <= 1) {
                const matched = queryTokens.filter((token) => haystack.includes(token)).length;
                if (matched > 0) {
                    score = 40 + (matched * 6);
                }
            }
            score = Math.max(score, typoScore(needle, haystack));
            haystack.split(/\s+/).forEach((word) => {
                const cleaned = word.replace(/^[.,;:!?()[\]"']+|[.,;:!?()[\]"']+$/g, '');
                score = Math.max(score, typoScore(needle, cleaned));
                if (queryTokens.length === 1) {
                    score = Math.max(score, typoScore(queryTokens[0], cleaned));
                }
            });
            if (index === 0) {
                primary = Math.max(primary, score);
            } else {
                secondary = Math.max(secondary, score);
            }
        });

        const combined = fields.map((field) => String(field || '')).join(' ').toLowerCase().trim();
        if (primary < 1 && combined && queryTokens.length && queryTokens.every((token) => combined.includes(token))) {
            secondary = Math.max(secondary, 58);
        }
        if (primary > 0) {
            return Math.min(120, primary + (secondary > 0 ? 4 : 0));
        }
        return secondary > 0 ? Math.min(70, Math.max(1, secondary - 18)) : 0;
    };

    const localSuggest = (query) => {
        const started = performance.now();
        const groups = [];
        let total = 0;
        groupOrder.forEach(([type, label]) => {
            const items = (catalog.items || [])
                .filter((item) => item.type === type)
                .map((item) => ({
                    ...item,
                    score: scoreItem(query, item.keywords && item.keywords.length ? item.keywords : [item.title, item.meta]),
                }))
                .filter((item) => item.score > 0)
                .sort((left, right) => right.score - left.score);
            total += items.length;
            if (items.length) {
                groups.push({ type, label, items: items.slice(0, 4) });
            }
        });
        const elapsed = performance.now() - started;
        if (status) {
            status.dataset.searchMs = String(Math.round(elapsed));
        }
        return { query, groups, popular, total, elapsed };
    };

    const setOpen = (open) => {
        header.classList.toggle('is-search-open', open);
        wrap.classList.toggle('is-open', open);
        panel.classList.toggle('is-open', open);
        panel.hidden = !open;
        form.classList.toggle('is-open', open);
        input.setAttribute('aria-expanded', String(open));
        toggle?.setAttribute('aria-expanded', String(open));
        toggle?.setAttribute('aria-label', open ? 'Close search' : 'Open search');
        mobileToggle?.setAttribute('aria-expanded', String(open));
        document.documentElement.classList.toggle('yk-search-open', open && !desktop.matches);
        if (open) {
            const focusInput = () => input.focus({ preventScroll: true });
            window.requestAnimationFrame(focusInput);
            window.setTimeout(focusInput, 30);
            if (!input.value.trim()) {
                renderIdle(popular);
                loadCatalog();
            }
        }
    };

    const suggestionNodes = () => [...panel.querySelectorAll('[data-search-item]')];

    const setActive = (index) => {
        const items = suggestionNodes();
        items.forEach((item) => item.classList.remove('is-active'));
        if (!items.length) {
            activeIndex = -1;
            return;
        }
        activeIndex = (index + items.length) % items.length;
        items[activeIndex].classList.add('is-active');
        items[activeIndex].scrollIntoView({ block: 'nearest' });
    };

    const renderIdle = (items = []) => {
        const recent = readRecent();
        const recentHtml = recent.length
            ? `<section class="yk-search-section"><div class="yk-search-section__head"><h2>Recent searches</h2><button type="button" data-clear-recent>Clear all</button></div><div class="yk-search-chips">${recent.map((item, index) => `<span class="yk-search-recent"><button type="button" data-recent-query="${escapeHtml(item)}">${escapeHtml(item)}</button><button type="button" aria-label="Remove ${escapeHtml(item)}" data-remove-recent="${index}">×</button></span>`).join('')}</div></section>`
            : '';
        const popularHtml = items.length
            ? `<section class="yk-search-section"><h2>Popular searches</h2><div class="yk-search-chips">${items.map((item) => `<button class="yk-search-chip" type="button" data-recent-query="${escapeHtml(item.query)}">${escapeHtml(item.label)}</button>`).join('')}</div></section>`
            : '';
        panel.querySelector('[data-search-body]').innerHTML = recentHtml + popularHtml || '<div class="yk-search-state"><h2>Search YuktiOne</h2><p>Try a tool, expert, category, or article.</p></div>';
        activeIndex = -1;
    };

    const mediaHtml = (item) => {
        const initial = escapeHtml((item.title || '?').slice(0, 1));
        if (!item.image) {
            return `<span aria-hidden="true">${initial}</span>`;
        }
        return `<img src="${escapeHtml(item.image)}" alt="" width="42" height="42" decoding="async" data-fallback="${initial}">`;
    };

    const renderGroups = (payload) => {
        const groups = Array.isArray(payload.groups) ? payload.groups : [];
        if (!groups.length) {
            panel.querySelector('[data-search-body]').innerHTML = `<div class="yk-search-state"><h2>No matching results</h2><p>Try another keyword or check the spelling.</p></div>`;
            activeIndex = -1;
            return;
        }

        const html = groups.map((group) => {
            const items = (group.items || []).map((item) => {
                return `<a class="yk-search-item" href="${escapeHtml(item.url)}" data-search-item role="option"><span class="yk-search-item__media">${mediaHtml(item)}</span><span><strong>${highlight(item.title || '', payload.query || '')}</strong><small>${escapeHtml(item.type_label || '')}${item.meta ? ' · ' + escapeHtml(item.meta) : ''}</small></span><span aria-hidden="true">›</span></a>`;
            }).join('');
            return `<section class="yk-search-section"><h2>${escapeHtml(group.label || '')}</h2>${items}</section>`;
        }).join('');

        const allUrl = `${resultsUrl}?q=${encodeURIComponent(payload.query || input.value.trim())}`;
        panel.querySelector('[data-search-body]').innerHTML = `${html}<a class="yk-search-all" href="${escapeHtml(allUrl)}">View all results</a>`;
        activeIndex = -1;
    };

    const renderState = (title, message, retry = false) => {
        panel.querySelector('[data-search-body]').innerHTML = `<div class="yk-search-state"><h2>${escapeHtml(title)}</h2><p>${escapeHtml(message)}</p>${retry ? '<button class="yk-search-retry" type="button" data-search-retry>Retry</button>' : ''}</div>`;
        activeIndex = -1;
    };

    const loadCatalog = () => {
        if (!catalogUrl) {
            return Promise.resolve(catalog);
        }
        if (catalogPromise) {
            return catalogPromise;
        }

        catalogController?.abort();
        catalogController = new AbortController();
        const headers = { Accept: 'application/json' };
        if (catalog?.version) {
            headers['If-None-Match'] = `"${catalog.version}"`;
        }

        catalogPromise = fetch(catalogUrl, {
            headers,
            signal: catalogController.signal,
        }).then(async (response) => {
            if (response.status === 304) {
                return catalog;
            }
            if (!response.ok) {
                throw new Error('Catalog failed');
            }
            const payload = await response.json();
            if (payload && Array.isArray(payload.items)) {
                const changed = !catalog || catalog.version !== payload.version;
                storeCatalog(payload);
                if (changed && input.value.trim() && panel.classList.contains('is-open')) {
                    renderGroups(localSuggest(input.value.trim().slice(0, 80)));
                } else if (!input.value.trim() && panel.classList.contains('is-open')) {
                    renderIdle(popular);
                }
            }
            return catalog;
        }).catch((error) => {
            if (error.name !== 'AbortError') {
                catalogPromise = null;
            }
            return catalog;
        });

        return catalogPromise;
    };

    const searchServer = async (query) => {
        if (!suggestUrl) {
            renderState('Search unavailable', 'Please try again.', true);
            return;
        }
        abortController?.abort();
        abortController = new AbortController();
        try {
            const response = await fetch(`${suggestUrl}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json' },
                signal: abortController.signal,
            });
            if (!response.ok) {
                throw new Error('Search failed');
            }
            const payload = await response.json();
            if (latestQuery !== query) {
                return;
            }
            renderGroups(payload);
        } catch (error) {
            if (error.name === 'AbortError' || latestQuery !== query) {
                return;
            }
            renderState('Search unavailable', 'Please try again.', true);
        }
    };

    const search = async (query) => {
        const value = query.trim().slice(0, 80);
        latestQuery = value;
        if (!value) {
            renderIdle(popular);
            loadCatalog();
            return;
        }

        if (catalog?.items) {
            renderGroups(localSuggest(value));
            return;
        }

        renderState('Searching', 'Looking through YuktiOne.');
        await loadCatalog();
        if (latestQuery !== value) {
            return;
        }
        if (catalog?.items) {
            renderGroups(localSuggest(value));
            return;
        }
        await searchServer(value);
    };

    const openResults = () => {
        const query = input.value.trim();
        if (!query) {
            input.focus();
            return;
        }
        remember(query);
        window.location.assign(`${resultsUrl}?q=${encodeURIComponent(query)}`);
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const active = panel.querySelector('.yk-search-item.is-active');
        if (active) {
            remember(input.value);
            window.location.assign(active.href);
            return;
        }
        openResults();
    });

    input.addEventListener('focus', () => setOpen(true));
    input.addEventListener('input', () => {
        clearButton.hidden = input.value.trim() === '';
        window.clearTimeout(debounceTimer);
        if (catalog?.items) {
            search(input.value);
            return;
        }
        debounceTimer = window.setTimeout(() => search(input.value), 120);
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setOpen(true);
            setActive(activeIndex + 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive(activeIndex - 1);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false);
            toggle?.focus();
        }
    });

    toggle?.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopImmediatePropagation();
        const open = !panel.classList.contains('is-open');
        setOpen(open);
        if (!open) {
            toggle.focus();
        }
    });

    mobileToggle?.addEventListener('click', () => setOpen(true));

    clearButton?.addEventListener('click', () => {
        input.value = '';
        clearButton.hidden = true;
        input.focus();
        renderIdle(popular);
        loadCatalog();
    });

    panel.addEventListener('error', (event) => {
        const image = event.target;
        if (!(image instanceof HTMLImageElement) || !image.dataset.fallback) {
            return;
        }
        const fallback = document.createElement('span');
        fallback.setAttribute('aria-hidden', 'true');
        fallback.textContent = image.dataset.fallback;
        image.replaceWith(fallback);
    }, true);

    panel.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        if (target.closest('[data-search-close], [data-search-back]')) {
            setOpen(false);
            (desktop.matches ? toggle : mobileToggle)?.focus();
            return;
        }
        if (target.closest('[data-clear-recent]')) {
            writeRecent([]);
            renderIdle(popular);
            return;
        }
        const remove = target.closest('[data-remove-recent]');
        if (remove) {
            const recent = readRecent();
            recent.splice(Number(remove.getAttribute('data-remove-recent')), 1);
            writeRecent(recent);
            renderIdle(popular);
            return;
        }
        const chip = target.closest('[data-recent-query]');
        if (chip) {
            input.value = chip.getAttribute('data-recent-query') || '';
            clearButton.hidden = input.value.trim() === '';
            search(input.value);
            return;
        }
        if (target.closest('[data-search-retry]')) {
            catalogPromise = null;
            search(input.value);
        }
        const item = target.closest('[data-search-item], .yk-search-all');
        if (item) {
            remember(input.value);
        }
    });

    document.addEventListener('click', (event) => {
        if (!panel.classList.contains('is-open')) {
            return;
        }
        if (event.target instanceof Node && (wrap.contains(event.target) || mobileToggle?.contains(event.target) || toggle?.contains(event.target))) {
            return;
        }
        setOpen(false);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && panel.classList.contains('is-open')) {
            setOpen(false);
        }
    });

    const startCatalog = () => {
        loadCatalog();
    };
    if ('requestIdleCallback' in window) {
        window.requestIdleCallback(startCatalog, { timeout: 1200 });
    } else {
        window.setTimeout(startCatalog, 0);
    }
})();
