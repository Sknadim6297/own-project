@include('customer.booking.partials.booking-result.payment-button-overrides')
@once
@push('styles')
<style>
    .ykb{container-type:inline-size;max-width:1120px;margin:0 auto;padding:8px 0 48px;color:var(--yk-heading);font-family:var(--font-sans)}
    .ykb *,.ykb *::before,.ykb *::after{box-sizing:border-box}
    .ykb-card{min-width:0;background:var(--yk-surface);border:1px solid #EFE7EC;border-radius:var(--radius-panel);box-shadow:var(--shadow-card);padding:24px}
    .ykb-card__title{display:flex;align-items:center;gap:10px;margin:0 0 18px;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--yk-body)}
    .ykb-card__title i{color:var(--yk-primary)}

    .ykb-hero{display:grid;justify-items:center;text-align:center;padding:36px 24px 30px;margin-bottom:20px}
    .ykb-icon{width:112px;height:112px;margin-bottom:18px}
    .ykb-icon svg{display:block;width:100%;height:100%;overflow:visible}
    .ykb-icon circle,.ykb-icon path{transform-box:fill-box;transform-origin:center}
    .ykb-hero h1{margin:0;font-size:clamp(1.625rem,1.3rem + 1.3vw,2.125rem);font-weight:700;line-height:1.2;letter-spacing:-.01em;color:var(--yk-heading)}
    .ykb-hero__lead{margin:8px 0 0;max-width:520px;color:var(--yk-body);font-size:16px;line-height:1.55}
    .ykb-chips{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;margin-top:18px}
    .ykb-chip{display:inline-flex;align-items:center;gap:8px;min-height:36px;padding:6px 14px;border:1px solid var(--color-brand-200,#F0D4E2);border-radius:999px;background:var(--yk-primary-light);color:var(--yk-primary);font-size:14px;font-weight:700}
    .ykb-chip--success{border-color:#CDEBDD;background:var(--color-success-surface);color:var(--yk-success)}

    .ykb-grid{display:grid;gap:20px;align-items:start}

    .ykb-expert{display:flex;gap:18px;align-items:center}
    .ykb-photo{flex:none;width:84px;height:84px;border-radius:20px;overflow:hidden;background:var(--yk-primary-light);display:grid;place-items:center;color:var(--yk-primary);font-size:26px;font-weight:700}
    .ykb-photo img{width:100%;height:100%;object-fit:cover;display:block}
    .ykb-expert__name{margin:0;font-size:20px;font-weight:700;line-height:1.3;color:var(--yk-heading);overflow-wrap:anywhere}
    .ykb-expert__service{margin:4px 0 0;color:var(--yk-primary);font-size:14px;font-weight:600}
    .ykb-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:14px 12px;margin:20px 0 0;padding:18px 0 0;border-top:1px solid var(--color-divider)}
    .ykb-facts dt{font-size:12px;font-weight:600;color:var(--yk-body);text-transform:uppercase;letter-spacing:.05em}
    .ykb-facts dd{margin:4px 0 0;font-size:15px;font-weight:600;color:var(--yk-heading);overflow-wrap:anywhere}

    .ykb-slots{display:grid;gap:12px;margin:20px 0 0;padding:0;list-style:none}
    .ykb-slot{display:grid;gap:12px;padding:16px;border:1px solid #EFE7EC;border-radius:var(--radius-card);background:var(--yk-background)}
    .ykb-slot__label{font-size:12px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--yk-primary)}
    .ykb-slot__row{display:flex;gap:12px;align-items:flex-start;min-width:0}
    .ykb-slot__icon{flex:none;width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--yk-surface);border:1px solid #EFE7EC;color:var(--yk-primary)}
    .ykb-slot__row strong{display:block;font-size:15px;font-weight:600;color:var(--yk-heading)}
    .ykb-slot__row div span{display:block;margin-top:2px;font-size:13px;color:var(--yk-body)}

    .ykb-rows{margin:0;display:grid;gap:12px}
    .ykb-row{display:flex;justify-content:space-between;gap:16px;font-size:15px}
    .ykb-row dt{color:var(--yk-body)}
    .ykb-row dd{margin:0;font-weight:600;color:var(--yk-heading);font-variant-numeric:tabular-nums;white-space:nowrap}
    .ykb-total{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:8px 16px;margin-top:18px;padding-top:18px;border-top:1px dashed var(--color-brand-200,#F0D4E2)}
    .ykb-total span{flex:1 1 9rem;font-size:15px;font-weight:600;color:var(--yk-heading)}
    .ykb-total small{display:block;font-size:12px;font-weight:500;color:var(--yk-body)}
    .ykb-total strong{font-size:clamp(1.625rem,1.4rem + 1vw,2rem);font-weight:700;line-height:1;color:var(--yk-primary);font-variant-numeric:tabular-nums;letter-spacing:-.01em;white-space:nowrap}
    .ykb-status{display:flex;gap:10px;align-items:flex-start;margin:18px 0 0;padding:12px 14px;border-radius:var(--radius-control);font-size:13px;line-height:1.45}
    .ykb-status i{margin-top:2px}
    .ykb-status strong{display:block;font-size:14px}
    .ykb-status--mock{border:1px solid #F1E1C4;background:var(--color-warning-surface);color:#7A5520}
    .ykb-status--mock i{color:var(--color-warning)}
    .ykb-status--mock strong{color:#5E4116}

    .ykb-actions{display:grid;gap:10px}
    .ykb-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;padding:12px 18px;border-radius:999px;font:600 15px/1.2 var(--font-sans);text-decoration:none;cursor:pointer;transition:background-color .15s ease,border-color .15s ease,color .15s ease}
    .ykb-btn:focus-visible,.ykb-link:focus-visible,.ykb-tx summary:focus-visible{outline:3px solid rgb(138 15 77 / .35);outline-offset:2px}
    .ykb-btn--primary{border:1px solid var(--yk-primary);background:var(--yk-primary);color:#fff;box-shadow:0 10px 22px -14px rgb(138 15 77 / .8)}
    .ykb-btn--primary:hover{background:#6E0B3C;border-color:#6E0B3C;color:#fff}
    .ykb-btn--outline{border:1px solid var(--yk-primary);background:#fff;color:var(--yk-primary)}
    .ykb-btn--outline:hover{background:var(--yk-primary-light);color:var(--yk-primary)}
    .ykb-support{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;margin:4px auto 0;padding:8px 14px;border-radius:999px;font-size:14px;font-weight:600;text-decoration:none}
    .ykb-support:hover{background:var(--yk-primary-light)}
    .ykb-support:focus-visible{outline:3px solid rgb(138 15 77 / .35);outline-offset:2px}
    .ykb-btn--primary:active,.ykb-btn--primary:focus-visible{color:#FFFFFF}
    button.ykb-btn--primary:disabled,button.ykb-btn--primary[aria-busy="true"]{color:#FFFFFF}

    .ykb-steps{display:grid;gap:12px;margin:0 0 20px;padding:0;list-style:none}
    .ykb-steps li{display:flex;gap:12px;align-items:flex-start;font-size:14px;line-height:1.5;color:var(--yk-body)}
    .ykb-steps i{flex:none;display:grid;place-items:center;width:32px;height:32px;border-radius:10px;background:var(--yk-primary-light);color:var(--yk-primary);font-size:14px}
    .ykb-steps strong{display:block;font-size:14px;color:var(--yk-heading)}

    .ykb-tx{border:1px solid #EFE7EC;border-radius:var(--radius-card);background:var(--yk-surface)}
    .ykb-tx summary{display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:48px;padding:12px 16px;font-size:14px;font-weight:600;color:var(--yk-heading);cursor:pointer;list-style:none;border-radius:var(--radius-card)}
    .ykb-tx summary::-webkit-details-marker{display:none}
    .ykb-tx summary .fa-chevron-down{font-size:12px;color:var(--yk-body);transition:transform .15s ease}
    .ykb-tx[open] summary .fa-chevron-down{transform:rotate(180deg)}
    .ykb-tx dl{margin:0;padding:0 16px 16px;display:grid;gap:10px}
    .ykb-tx dt{font-size:12px;color:var(--yk-body)}
    .ykb-tx dd{margin:2px 0 0;font-size:14px;font-weight:500;line-height:1.4;color:var(--yk-heading);overflow-wrap:anywhere}
    .ykb-tx dd.ykb-tx-code{font:500 13px/1.4 ui-monospace,SFMono-Regular,Consolas,monospace}

    .ykb-hero h1,.ykb-hero__lead,.ykb-chips{animation:ykb-rise .45s .35s cubic-bezier(.2,.8,.2,1) both}
    .ykb-grid{animation:ykb-rise .4s .25s cubic-bezier(.2,.8,.2,1) both}
    @keyframes ykb-pop{from{opacity:0;transform:scale(.6)}}
    @keyframes ykb-disc{from{opacity:0;transform:scale(.4)}}
    @keyframes ykb-draw{from{stroke-dashoffset:100}}
    @keyframes ykb-ripple{from{opacity:.45;transform:scale(1)}to{opacity:0;transform:scale(1.45)}}
    @keyframes ykb-rise{from{opacity:0;transform:translateY(10px)}}

    @container (min-width:560px){
        .ykb-photo{width:96px;height:96px}
    }
    @container (min-width:880px){
        .ykb-grid{grid-template-columns:minmax(0,1fr) minmax(320px,380px);grid-template-areas:"appointment payment" "next payment" "transaction payment";grid-template-rows:auto auto 1fr;gap:24px}
        .ykb-appointment{grid-area:appointment}
        .ykb-payment{grid-area:payment}
        .ykb-next{grid-area:next}
        .ykb-tx{grid-area:transaction}
    }
    @media (max-width:420px){
        .ykb-card{padding:18px}
        .ykb-hero{padding:28px 18px 24px}
        .ykb-icon{width:96px;height:96px}
        .ykb-expert{align-items:flex-start;gap:14px}
        .ykb-photo{width:68px;height:68px;border-radius:16px;font-size:22px}
        .ykb-expert__name{font-size:18px}
    }
    @media (prefers-reduced-motion:reduce){
        .ykb *{animation:none!important;transition:none!important}
    }
</style>
@endpush
@endonce
