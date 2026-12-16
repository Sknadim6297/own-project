const qrFilename = 'yuktione-referral-qr.png';

function initializeReferralSharing(root) {
    const toast = root.querySelector('[data-refer-earn-status]');
    let toastTimer;

    function activeSurface() {
        const dialogs = root.querySelectorAll('dialog[open]');
        return dialogs[dialogs.length - 1] ?? root;
    }

    function showToast(message) {
        clearTimeout(toastTimer);
        activeSurface().append(toast);
        toast.textContent = message;
        toast.classList.add('re-on');
        toastTimer = setTimeout(() => toast.classList.remove('re-on'), 1400);
    }

    function copyWithSelection(value) {
        const previousFocus = document.activeElement;
        const buffer = document.createElement('textarea');
        buffer.className = 're-copy-buffer';
        buffer.value = value;
        buffer.readOnly = true;
        buffer.tabIndex = -1;
        activeSurface().append(buffer);

        try {
            buffer.focus({ preventScroll: true });
            buffer.select();
            return document.execCommand('copy');
        } catch {
            return false;
        } finally {
            buffer.remove();
            previousFocus?.focus({ preventScroll: true });
        }
    }

    async function copy(value, message) {
        if (!value) return;

        if (navigator.clipboard?.writeText) {
            try {
                await navigator.clipboard.writeText(value);
                showToast(message);
                return;
            } catch {
                // Local HTTP and browser clipboard policies can disable this API.
            }
        }

        showToast(copyWithSelection(value) ? message : 'Couldn’t copy. Select and copy the text manually.');
    }

    function downloadQr(image) {
        const objectUrl = URL.createObjectURL(image);
        const link = document.createElement('a');
        link.href = objectUrl;
        link.download = qrFilename;
        activeSurface().append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(objectUrl), 60_000);
    }

    function bindQr(dialog, payload) {
        const canvas = dialog.querySelector('[data-qr-canvas]');
        const status = dialog.querySelector('[data-qr-status]');
        const downloadButton = dialog.querySelector('[data-qr-download]');
        const shareButton = dialog.querySelector('[data-qr-share]');
        let image;
        let generating = false;

        downloadButton.addEventListener('click', () => {
            if (image) downloadQr(image);
        });
        shareButton.addEventListener('click', async () => {
            if (!image) return;

            try {
                const files = typeof File === 'function' ? [new File([image], qrFilename, { type: 'image/png' })] : [];
                if (files.length && navigator.share && navigator.canShare?.({ files })) {
                    await navigator.share({ title: payload.title, text: `${payload.text}\n\n${payload.url}`, files });
                    return;
                }
            } catch (error) {
                if (error.name === 'AbortError') return;
            }

            // File share is unavailable. Start the download and fall back to the link.
            const copying = copy(payload.url, 'Link copied');
            downloadQr(image);
            await copying;
        });

        return async () => {
            if (image || generating || !payload.url) return;
            generating = true;
            status.textContent = 'Generating QR code…';
            status.hidden = false;

            try {
                const { drawInviteQr } = await import('./refer-and-earn-qr.js');
                await document.fonts?.load('700 16px Outfit').catch(() => {});
                image = await drawInviteQr(canvas, payload.url);
                canvas.hidden = false;
                status.hidden = true;
                downloadButton.disabled = false;
                shareButton.disabled = false;
            } catch {
                status.textContent = 'Couldn’t generate the QR code. You can still share the invite link.';
            } finally {
                generating = false;
            }
        };
    }

    function bindSharing(context) {
        const { inviteTitle: title, inviteText: text, inviteUrl: url } = context.dataset;
        const payload = { title, text, url };
        const qrDialog = context.querySelector('#refer-earn-qr');
        const prepareQr = bindQr(qrDialog, payload);

        context.querySelectorAll('[data-copy]').forEach(button => {
            button.addEventListener('click', () => copy(button.dataset.copy, button.dataset.copyFeedback));
        });

        context.querySelector('[data-share-link]').addEventListener('click', async () => {
            if (navigator.share) {
                try {
                    await navigator.share(payload);
                    return;
                } catch (error) {
                    if (error.name === 'AbortError') return;
                }
            }

            await copy(url, 'Link copied');
        });

        context.querySelectorAll('dialog').forEach(dialog => {
            dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
            dialog.addEventListener('click', event => {
                if (event.target === dialog) dialog.close();
            });
        });

        context.querySelectorAll('[data-open-dialog]').forEach(button => {
            const dialog = context.querySelector(`#${button.getAttribute('aria-controls')}`);
            button.addEventListener('click', () => {
                dialog.showModal();
                if (dialog === qrDialog) prepareQr();
            });
        });
    }

    const historyButton = root.querySelector('[data-credit-history]');
    const history = root.querySelector('#refer-earn-history');
    historyButton?.addEventListener('click', () => {
        history.hidden = !history.hidden;
        historyButton.setAttribute('aria-expanded', String(!history.hidden));
        historyButton.textContent = history.hidden ? 'View credit history ›' : 'Hide history ‹';
    });

    if (root.hasAttribute('data-invite-url')) bindSharing(root);

    const launcher = root.querySelector('[data-load-sharing]');
    let sharingDialog;
    let loading = false;
    launcher?.addEventListener('click', async event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (loading) return;

        if (!sharingDialog) {
            loading = true;
            launcher.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(launcher.dataset.loadSharing, { credentials: 'same-origin', redirect: 'error' });
                if (!response.ok) throw new Error('Sharing preview is unavailable.');

                const template = document.createElement('template');
                template.innerHTML = await response.text();
                const context = template.content.querySelector('[data-invite-url]');
                if (!context) throw new Error('Sharing preview is unavailable.');

                bindSharing(context);
                root.querySelector('[data-sharing-panel]').replaceChildren(context);
                sharingDialog = context.querySelector('#refer-earn-sharing');
                sharingDialog.addEventListener('close', () => launcher.focus());
            } catch {
                showToast('Couldn’t open sharing. Check that you’re signed in and try again.');
                return;
            } finally {
                loading = false;
                launcher.removeAttribute('aria-busy');
            }
        }

        sharingDialog.showModal();
    });
}

document.querySelectorAll('[data-refer-earn]').forEach(initializeReferralSharing);
