(function () {
    var root = document.querySelector('[data-category-programmes]');
    if (!root) return;

    var searchInput = root.querySelector('[data-programme-search]');
    var filters = Array.prototype.slice.call(root.querySelectorAll('[data-programme-mode]'));
    var sortSelect = root.querySelector('[data-programme-sort]');
    var grid = root.querySelector('[data-programme-grid]');
    var cards = Array.prototype.slice.call(root.querySelectorAll('[data-programme-card]'));
    var countNode = root.querySelector('[data-programme-count]');
    var emptyNode = root.querySelector('[data-programme-filter-empty]');
    var mode = 'all';

    function syncUrl() {
        if (!window.history || !window.history.replaceState) return;
        var url = new URL(window.location.href);
        if ((url.searchParams.get('tab') || 'experts') !== 'programmes') return;
        url.searchParams.set('tab', 'programmes');
        var query = (searchInput && searchInput.value ? searchInput.value.trim() : '');
        if (query) url.searchParams.set('pq', query); else url.searchParams.delete('pq');
        if (mode && mode !== 'all') url.searchParams.set('pmode', mode); else url.searchParams.delete('pmode');
        var sort = sortSelect ? sortSelect.value : 'upcoming';
        if (sort && sort !== 'upcoming') url.searchParams.set('psort', sort); else url.searchParams.delete('psort');
        window.history.replaceState(window.history.state || {}, '', url.toString());
    }

    function sortCards(list, sort) {
        return list.slice().sort(function (a, b) {
            var aDate = Number(a.getAttribute('data-date') || 0);
            var bDate = Number(b.getAttribute('data-date') || 0);
            var aStatus = a.getAttribute('data-status') || '';
            var bStatus = b.getAttribute('data-status') || '';
            if (sort === 'latest') return bDate - aDate;
            if (sort === 'earliest') return aDate - bDate;
            var rank = function (status, date) {
                if (status === 'upcoming') return [0, date];
                if (status === 'past') return [1, -date];
                return [2, 0];
            };
            var aRank = rank(aStatus, aDate);
            var bRank = rank(bStatus, bDate);
            return aRank[0] - bRank[0] || aRank[1] - bRank[1];
        });
    }

    function apply() {
        var query = (searchInput && searchInput.value ? searchInput.value.trim().toLowerCase() : '');
        var sort = sortSelect ? sortSelect.value : 'upcoming';
        var visible = [];

        cards.forEach(function (card) {
            var haystack = card.getAttribute('data-search') || '';
            var cardMode = card.getAttribute('data-mode') || '';
            var matchesQuery = !query || haystack.indexOf(query) !== -1;
            var matchesMode = mode === 'all' || cardMode === mode;
            var show = matchesQuery && matchesMode;
            var item = card.closest('li') || card;
            item.hidden = !show;
            if (show) visible.push(card);
        });

        if (grid) {
            sortCards(visible, sort).forEach(function (card) {
                var item = card.closest('li') || card;
                grid.appendChild(item);
            });
        }

        if (countNode) {
            countNode.textContent = String(visible.length);
        }
        if (emptyNode) emptyNode.hidden = visible.length > 0;
        if (grid) grid.hidden = visible.length === 0;
        syncUrl();
    }

    filters.forEach(function (button) {
        button.addEventListener('click', function () {
            mode = button.getAttribute('data-programme-mode') || 'all';
            filters.forEach(function (filter) {
                var active = filter === button;
                filter.classList.toggle('is-active', active);
                filter.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            apply();
        });
    });

    if (searchInput) searchInput.addEventListener('input', apply);
    if (sortSelect) sortSelect.addEventListener('change', apply);

    root.querySelectorAll('[data-programme-card-image]').forEach(function (image) {
        image.addEventListener('error', function () {
            image.hidden = true;
            var fallback = image.parentElement && image.parentElement.querySelector('.yk-prog-card__fallback');
            if (fallback) fallback.hidden = false;
        });
    });

    var params = new URLSearchParams(window.location.search);
    if (searchInput && params.get('pq')) searchInput.value = params.get('pq');
    if (params.get('pmode') === 'online' || params.get('pmode') === 'offline') {
        mode = params.get('pmode');
        filters.forEach(function (filter) {
            var active = filter.getAttribute('data-programme-mode') === mode;
            filter.classList.toggle('is-active', active);
            filter.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }
    if (sortSelect && ['upcoming', 'latest', 'earliest'].indexOf(params.get('psort')) !== -1) {
        sortSelect.value = params.get('psort');
    }
    if (cards.length) apply();
})();
