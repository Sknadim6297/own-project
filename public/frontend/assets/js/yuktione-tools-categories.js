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

    function boot() {
        document.querySelectorAll('[data-tools-cat]').forEach(initToolsCategoryPopup);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
