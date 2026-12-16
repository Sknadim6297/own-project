(() => {
    const dashboard = document.querySelector('[data-refer-earn]');
    if (!dashboard) return;

    const toast = dashboard.querySelector('[data-refer-earn-status]');
    let toastTimer;

    function showToast(message) {
        clearTimeout(toastTimer);
        toast.textContent = message;
        toast.classList.add('re-on');
        toastTimer = setTimeout(() => toast.classList.remove('re-on'), 1400);
    }

    function copyOnLocalHttp(value) {
        const previousFocus = document.activeElement;
        const buffer = document.createElement('textarea');
        buffer.className = 're-copy-buffer';
        buffer.value = value;
        buffer.readOnly = true;
        buffer.tabIndex = -1;
        dashboard.append(buffer);

        try {
            buffer.select();
            return document.execCommand('copy');
        } catch {
            return false;
        } finally {
            buffer.remove();
            previousFocus?.focus();
        }
    }

    dashboard.querySelectorAll('[data-copy]').forEach(button => {
        button.addEventListener('click', async () => {
            const value = button.dataset.copy;
            let copied = false;

            if (navigator.clipboard?.writeText) {
                try {
                    await navigator.clipboard.writeText(value);
                    copied = true;
                } catch {
                    // The clipboard API can be unavailable or denied in local preview.
                }
            }

            if (!copied) copied = copyOnLocalHttp(value);
            showToast(copied ? button.dataset.copyFeedback : 'Couldn’t copy. Select and copy the text manually.');
        });
    });

    const historyButton = dashboard.querySelector('[data-credit-history]');
    const history = dashboard.querySelector('#refer-earn-history');

    historyButton.addEventListener('click', () => {
        history.hidden = !history.hidden;
        historyButton.setAttribute('aria-expanded', String(!history.hidden));
        historyButton.textContent = history.hidden ? 'View credit history ›' : 'Hide history ‹';
    });

    dashboard.querySelectorAll('[data-open-dialog]').forEach(button => {
        const dialog = dashboard.querySelector(`#${button.getAttribute('aria-controls')}`);
        button.addEventListener('click', () => dialog.showModal());
        dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => {
            if (event.target === dialog) dialog.close();
        });
    });
})();
