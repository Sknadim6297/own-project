@once
@push('styles')
<style>
    /* Payment result CTAs: outrank [data-yuktione-booking] default link colour on <a>. */
    #main-content a.ykb-btn--primary,
    #main-content button.ykb-btn--primary,
    #main-content a.ykpp-btn--primary,
    #main-content a.ykb-btn--primary:hover,
    #main-content button.ykb-btn--primary:hover,
    #main-content a.ykpp-btn--primary:hover,
    #main-content a.ykb-btn--primary:active,
    #main-content button.ykb-btn--primary:active,
    #main-content a.ykpp-btn--primary:active,
    #main-content a.ykb-btn--primary:focus,
    #main-content button.ykb-btn--primary:focus,
    #main-content a.ykpp-btn--primary:focus,
    #main-content a.ykb-btn--primary:focus-visible,
    #main-content button.ykb-btn--primary:focus-visible,
    #main-content a.ykpp-btn--primary:focus-visible {
        color: #FFFFFF;
    }
    #main-content button.ykb-btn--primary:disabled,
    #main-content button.ykb-btn--primary[aria-busy="true"] {
        color: #FFFFFF;
        opacity: 0.7;
    }
    #main-content a.ykb-btn--outline,
    #main-content a.ykb-btn--outline:hover,
    #main-content a.ykb-btn--outline:active,
    #main-content a.ykb-btn--outline:focus,
    #main-content a.ykb-btn--outline:focus-visible,
    #main-content a.ykpp-btn:not(.ykpp-btn--primary),
    #main-content a.ykpp-btn:not(.ykpp-btn--primary):hover,
    #main-content a.ykpp-btn:not(.ykpp-btn--primary):active,
    #main-content a.ykpp-btn:not(.ykpp-btn--primary):focus,
    #main-content a.ykpp-btn:not(.ykpp-btn--primary):focus-visible {
        color: var(--yk-primary, #8A0F4D);
    }
    #main-content a.ykb-btn--outline,
    #main-content a.ykpp-btn:not(.ykpp-btn--primary) {
        background: #fff;
        border-color: var(--yk-primary, #8A0F4D);
    }
</style>
@endpush
@endonce