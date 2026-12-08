const form = document.querySelector('#forgotPasswordForm');

if (form) {
    const submitButton = document.querySelector('#forgotSubmit');
    const submitLabel = document.querySelector('#forgotSubmitLabel');
    const submitSpinner = document.querySelector('#forgotSubmitSpinner');
    const cooldownKey = form.dataset.cooldownKey;
    const sentKey = `${cooldownKey}:sent`;
    const cooldownDuration = 60_000;
    const initialLabel = submitLabel.textContent.trim();
    let cooldownUntil = 0;
    let requestInFlight = false;
    let hasRequested = form.dataset.resetStatus === 'sent';
    let cooldownTimer;

    try {
        const savedCooldown = Number(sessionStorage.getItem(cooldownKey));
        if (savedCooldown > Date.now()) {
            cooldownUntil = savedCooldown;
        }
        hasRequested ||= sessionStorage.getItem(sentKey) === '1';
    } catch {
        // Continue without a persisted cooldown when browser storage is unavailable.
    }

    if (form.dataset.resetStatus === 'sent') {
        hasRequested = true;
        cooldownUntil = Math.max(cooldownUntil, Date.now() + cooldownDuration);
        try {
            sessionStorage.setItem(cooldownKey, String(cooldownUntil));
            sessionStorage.setItem(sentKey, '1');
        } catch {
            // The in-page cooldown still applies without browser storage.
        }
    }

    const renderCooldown = () => {
        window.clearTimeout(cooldownTimer);
        const remaining = cooldownUntil - Date.now();

        if (remaining > 0) {
            submitButton.disabled = true;
            submitLabel.textContent = `Send again in ${Math.ceil(remaining / 1000)}s`;
            cooldownTimer = window.setTimeout(renderCooldown, Math.min(1000, remaining));
            return;
        }

        if (cooldownUntil) {
            cooldownUntil = 0;
            try {
                sessionStorage.removeItem(cooldownKey);
            } catch {
                // Ignore unavailable browser storage.
            }
        }

        submitButton.disabled = false;
        submitLabel.textContent = hasRequested ? 'Send Again' : initialLabel;
    };

    renderCooldown();

    form.addEventListener('submit', (event) => {
        if (requestInFlight || cooldownUntil > Date.now()) {
            event.preventDefault();
            return;
        }

        requestInFlight = true;
        submitButton.disabled = true;
        submitLabel.textContent = 'Sending…';
        submitSpinner?.classList.remove('hidden');
    });
}