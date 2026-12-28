@include('customer.booking.partials.booking-result.payment-button-overrides')
@push('styles')
<style>
    .ykpp{width:min(calc(100% - 32px),420px);max-height:calc(100dvh - 32px);margin:auto;padding:0;border:0;border-radius:24px;background:#fff;color:#1F1F1F;box-shadow:0 30px 70px -28px rgb(90 9 50 / .45),0 2px 10px rgb(110 11 60 / .08);overflow:auto;font-family:"DM Sans",sans-serif}
    .ykpp::backdrop{background:rgb(42 10 28 / .42);backdrop-filter:blur(3px)}
    .ykpp[open]{animation:ykpp-in .28s cubic-bezier(.2,.8,.2,1)}
    .ykpp[open]::backdrop{animation:ykpp-fade .28s ease}
    html.ykpp-open{overflow:hidden;scrollbar-gutter:stable}
    .ykpp-card{display:grid;justify-items:center;gap:10px;padding:32px 24px 24px;text-align:center;outline:none}
    .ykpp-indicator{position:relative;width:104px;height:104px;margin-bottom:8px}
    .ykpp-indicator svg{position:absolute;inset:0;width:100%;height:100%}
    .ykpp-arc{transform-box:fill-box;transform-origin:center;animation:ykpp-spin 1.1s linear infinite}
    .ykpp-icon{inset:30px!important;width:44px!important;height:44px!important;color:#8A0F4D;display:none}
    .ykpp[data-tone="processing"] .ykpp-icon--processing,
    .ykpp[data-tone="pending"] .ykpp-icon--pending,
    .ykpp[data-tone="error"] .ykpp-icon--error{display:block}
    .ykpp[data-tone="pending"] .ykpp-arc{animation-duration:2.4s;stroke:#B47A1F}
    .ykpp[data-tone="pending"] .ykpp-bg{fill:#FBF1DF}
    .ykpp[data-tone="pending"] .ykpp-track{stroke:#F1E1C4}
    .ykpp[data-tone="pending"] .ykpp-icon{color:#B47A1F}
    .ykpp[data-tone="pending"][aria-busy="false"] .ykpp-arc{display:none}
    .ykpp[data-tone="error"] .ykpp-arc{display:none}
    .ykpp[data-tone="error"] .ykpp-track{stroke:#F3C9CF}
    .ykpp[data-tone="error"] .ykpp-icon{color:#C85B65}
    .ykpp-title{margin:0;font-size:20px;font-weight:700;line-height:1.3;color:#1F1F1F}
    .ykpp-message{margin:0;max-width:340px;font-size:15px;line-height:1.55;color:#6B6B7A}
    .ykpp-amount{display:grid;gap:2px;width:100%;margin:6px 0 2px;padding:12px 16px;border:1px solid #EFE7EC;border-radius:16px;background:#FFF8FB}
    .ykpp-amount span{font-size:12px;font-weight:600;letter-spacing:.05em;text-transform:uppercase;color:#6B6B7A}
    .ykpp-amount strong{font-size:26px;font-weight:700;line-height:1.2;color:#8A0F4D;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
    .ykpp-detail{margin:0;font-size:13px;font-weight:600;color:#1D8C65}
    .ykpp[data-tone="pending"] .ykpp-detail{color:#9A6A1F}
    .ykpp-warn{margin:0;font-size:13px;font-weight:600;color:#1F1F1F}
    .ykpp-dev{margin:4px 0 0;padding:6px 12px;border:1px solid #F1E1C4;border-radius:999px;background:#FBF3E7;color:#7A5520;font-size:12px;font-weight:600}
    .ykpp-actions{display:grid;gap:10px;width:100%;margin-top:8px}
    .ykpp-actions:empty{display:none}
    .ykpp-btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:12px 18px;border-radius:999px;border:1px solid #8A0F4D;background:#fff;color:#8A0F4D;font:600 15px/1.2 "DM Sans",sans-serif;text-decoration:none;cursor:pointer}
    .ykpp-btn--primary{background:#8A0F4D;color:#FFFFFF}
    .ykpp-btn--primary:hover{background:#6E0B3C;border-color:#6E0B3C;color:#FFFFFF}
    .ykpp-btn--primary:active,.ykpp-btn--primary:focus,.ykpp-btn--primary:focus-visible{color:#FFFFFF}
    .ykpp-btn:not(.ykpp-btn--primary):hover{background:#F8EAF1;color:#8A0F4D}
    .ykpp-btn:focus-visible{outline:3px solid rgb(138 15 77 / .35);outline-offset:2px}
    .ykpp-sr{position:absolute;width:1px;height:1px;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
    @keyframes ykpp-spin{to{transform:rotate(360deg)}}
    @keyframes ykpp-in{from{opacity:0;transform:translateY(8px) scale(.97)}to{opacity:1;transform:none}}
    @keyframes ykpp-fade{from{opacity:0}to{opacity:1}}
    @media (max-width:420px){.ykpp-card{padding:28px 18px 20px}.ykpp-title{font-size:18px}.ykpp-amount strong{font-size:23px}}
    @media (prefers-reduced-motion:reduce){.ykpp[open],.ykpp[open]::backdrop,.ykpp-arc{animation:none}}
</style>
@endpush

<dialog class="ykpp" id="ykpp" data-tone="processing" aria-labelledby="ykpp-title" aria-describedby="ykpp-message">
    <div class="ykpp-card" tabindex="-1">
        <div class="ykpp-indicator" aria-hidden="true">
            <svg viewBox="0 0 104 104">
                <defs>
                    <linearGradient id="ykpp-gradient" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#C3196B"/>
                        <stop offset="1" stop-color="#6E0B3C"/>
                    </linearGradient>
                </defs>
                <circle class="ykpp-bg" cx="52" cy="52" r="51" fill="#F8EAF1"/>
                <circle class="ykpp-track" cx="52" cy="52" r="42" fill="none" stroke="#F0D4E2" stroke-width="6"/>
                <circle class="ykpp-arc" cx="52" cy="52" r="42" fill="none" stroke="url(#ykpp-gradient)" stroke-width="6" stroke-linecap="round" stroke-dasharray="78 186"/>
            </svg>
            <svg class="ykpp-icon ykpp-icon--processing" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 2.8 4.5 5.6v5.6c0 4.7 3.1 8.6 7.5 10 4.4-1.4 7.5-5.3 7.5-10V5.6L12 2.8Z"/>
                <rect x="8.8" y="10.6" width="6.4" height="5.2" rx="1.2"/>
                <path d="M10.2 10.6V9.2a1.8 1.8 0 0 1 3.6 0v1.4"/>
            </svg>
            <svg class="ykpp-icon ykpp-icon--pending" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="8.5"/>
                <path d="M12 7.5V12l3 2"/>
            </svg>
            <svg class="ykpp-icon ykpp-icon--error" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="8.5"/>
                <path d="M12 7.8v5"/>
                <path d="M12 16.2h.01"/>
            </svg>
        </div>
        <h2 class="ykpp-title" id="ykpp-title"></h2>
        <p class="ykpp-message" id="ykpp-message"></p>
        <div class="ykpp-amount" hidden><span>Amount payable</span><strong></strong></div>
        <p class="ykpp-detail" hidden></p>
        <p class="ykpp-warn">Please do not refresh or close this page.</p>
        <p class="ykpp-dev" hidden>Test Payment — No Real Money Charged</p>
        <div class="ykpp-actions"></div>
        <p class="ykpp-sr" role="status" aria-live="polite"></p>
    </div>
</dialog>

@push('scripts')
<script>
window.YkPaymentProcessing = (function () {
    var dialog = document.getElementById('ykpp');
    if (!dialog) return null;
    var q = function (selector) { return dialog.querySelector(selector); };
    var amount = q('.ykpp-amount');

    dialog.addEventListener('cancel', function (event) { event.preventDefault(); });

    function show(state) {
        var tone = state.tone || 'processing';
        var actions = state.actions || [];
        dialog.dataset.tone = tone;
        q('.ykpp-title').textContent = state.title;
        q('.ykpp-message').textContent = state.message;
        amount.hidden = !state.amount;
        amount.querySelector('strong').textContent = state.amount || '';
        q('.ykpp-detail').hidden = !state.detail;
        q('.ykpp-detail').textContent = state.detail || '';
        q('.ykpp-warn').hidden = state.warn === false || tone === 'error';
        q('.ykpp-dev').hidden = !state.dev;
        q('.ykpp-actions').replaceChildren.apply(q('.ykpp-actions'), actions.map(function (action) {
            var el = document.createElement(action.href ? 'a' : 'button');
            el.className = 'ykpp-btn' + (action.primary ? ' ykpp-btn--primary' : '');
            el.textContent = action.label;
            if (action.href) el.href = action.href; else { el.type = 'button'; el.addEventListener('click', action.onClick); }
            return el;
        }));
        dialog.setAttribute('aria-busy', actions.length ? 'false' : 'true');
        q('[role="status"]').textContent = state.title + '. ' + state.message;
        document.documentElement.classList.add('ykpp-open');
        if (!dialog.open) dialog.showModal();
        (q('.ykpp-actions .ykpp-btn--primary') || q('.ykpp-actions .ykpp-btn') || q('.ykpp-card')).focus();
    }

    function close() {
        document.documentElement.classList.remove('ykpp-open');
        if (dialog.open) dialog.close();
    }

    return { show: show, close: close };
})();
</script>
@endpush
