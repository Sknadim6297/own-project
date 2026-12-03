(function () {
    'use strict';

    function initToolsCategoryPopup(root) {
        var openBtn = root.querySelector('[data-tools-cat-open]');
        var dialog = root.querySelector('[data-tools-cat-dialog]');
        var backdrop = root.querySelector('[data-tools-cat-backdrop]');
        var closeBtn = root.querySelector('[data-tools-cat-close]');
        if (!openBtn || !dialog || !backdrop) {
            return;
        }

        var lastFocus = null;

        function isOpen() {
            return !dialog.hasAttribute('hidden');
        }

        function setOpen(next) {
            if (next) {
                lastFocus = document.activeElement;
                dialog.removeAttribute('hidden');
                backdrop.removeAttribute('hidden');
                root.classList.add('is-open');
                openBtn.setAttribute('aria-expanded', 'true');
                document.documentElement.classList.add('yk-tools-cat-lock');
                var firstOption = dialog.querySelector('[data-tools-cat-option]');
                (closeBtn || firstOption || dialog).focus();
            } else {
                dialog.setAttribute('hidden', '');
                backdrop.setAttribute('hidden', '');
                root.classList.remove('is-open');
                openBtn.setAttribute('aria-expanded', 'false');
                document.documentElement.classList.remove('yk-tools-cat-lock');
                if (lastFocus && typeof lastFocus.focus === 'function') {
                    lastFocus.focus();
                }
            }
        }

        openBtn.addEventListener('click', function () {
            setOpen(!isOpen());
        });

        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                setOpen(false);
            });
        }

        backdrop.addEventListener('click', function () {
            setOpen(false);
        });

        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                setOpen(false);
            }
        });

        root.querySelectorAll('[data-tools-cat-option]').forEach(function (option) {
            option.addEventListener('click', function () {
                setOpen(false);
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && isOpen()) {
                event.preventDefault();
                setOpen(false);
            }
        });
    }

    function initCategoryRail(cats) {
        var catsScroll = cats.querySelector('[data-pro-cats-scroll]');
        if (!catsScroll) {
            return;
        }

        var prev = cats.querySelector('[data-pro-cats-prev]');
        var next = cats.querySelector('[data-pro-cats-next]');

        var syncCats = function () {
            var max = catsScroll.scrollWidth - catsScroll.clientWidth;
            var atStart = catsScroll.scrollLeft <= 2;
            var atEnd = catsScroll.scrollLeft >= max - 2;
            var overflowing = max > 4;
            cats.classList.toggle('has-overflow-start', overflowing && !atStart);
            cats.classList.toggle('has-overflow-end', overflowing && !atEnd);
            if (prev) {
                prev.disabled = !(overflowing && !atStart);
                prev.hidden = false;
            }
            if (next) {
                next.disabled = !(overflowing && !atEnd);
                next.hidden = false;
            }
        };

        var step = function () {
            return Math.max(160, Math.round(catsScroll.clientWidth * 0.7));
        };

        if (prev) {
            prev.addEventListener('click', function () {
                catsScroll.scrollBy({ left: -step(), behavior: 'smooth' });
            });
        }
        if (next) {
            next.addEventListener('click', function () {
                catsScroll.scrollBy({ left: step(), behavior: 'smooth' });
            });
        }

        catsScroll.addEventListener('scroll', syncCats, { passive: true });
        window.addEventListener('resize', syncCats);

        var active = catsScroll.querySelector('.is-active');
        if (active) {
            var left = active.offsetLeft - (catsScroll.clientWidth - active.offsetWidth) / 2;
            catsScroll.scrollTo({ left: Math.max(0, left), behavior: 'auto' });
        }
        syncCats();
    }

    function boot() {
        document.querySelectorAll('[data-tools-cat]').forEach(initToolsCategoryPopup);
        document.querySelectorAll('[data-pro-cats]').forEach(initCategoryRail);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
