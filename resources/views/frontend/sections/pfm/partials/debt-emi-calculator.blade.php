@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@push('scripts')
    <script src="{{ asset('frontend/assets/js/yuktione-debt-emi-calculator.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-debt-emi-calculator.js')) }}" defer></script>
@endpush

<div
    class="yk-pfm__emi-tool"
    id="yk-debt-emi"
    data-authenticated="{{ auth('user')->check() ? '1' : '0' }}"
    data-save-url="{{ route($tool['route'].'.save-result') }}"
    data-history-url="{{ route($tool['route'].'.history') }}"
    data-purchase="{{ $old['principal'] ?? '' }}"
    data-down-payment="{{ $old['down_payment'] ?? '' }}"
    data-rate="{{ $old['annual_rate_percent'] ?? '' }}"
    data-tenure="{{ $old['tenure_years'] ?? '' }}"
    data-extra="{{ $old['extra_payment'] ?? '' }}"
>
    <form id="yk-debt-emi-save-form" action="{{ route($tool['route'].'.save-result') }}" method="post" hidden>
        @csrf
        <input type="hidden" name="principal">
        <input type="hidden" name="down_payment">
        <input type="hidden" name="annual_rate_percent">
        <input type="hidden" name="tenure_years">
        <input type="hidden" name="extra_payment">
    </form>
    <div class="wrap">
        <div class="card">
            @if ($errors->any())
                <p class="alert yk-pfm__error" role="alert">{{ $errors->first() }}</p>
            @endif
            <section class="slide on" id="s1">
                <div class="hd">
                    <a class="link" href="{{ $toolsCatalogBackUrl ?? \App\Support\Tools\ToolsCatalogReturn::backHref(request()) }}">← Back</a>
                    <h1>EMI calculator</h1>
                    <button class="link" type="button" data-hist>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        History
                    </button>
                </div>
                <p class="lead">Move the sliders to see your monthly EMI and how much of it goes to interest.</p>
                <div class="goals" id="types" role="group" aria-label="What are you buying"></div>
                <div class="panel">
                    <div class="pt"><span class="pn">1</span><div><b>What you're buying</b><small>Price and what you pay upfront</small></div></div>
                    <div class="two">
                        <div class="f">
                            <div class="fh"><label for="price">Price</label><span class="v" id="priceV"></span></div>
                            <div class="hint">Full price of what you buy</div>
                            <input type="range" id="price" min="0" max="1000" aria-label="Price">
                        </div>
                        <div class="f">
                            <div class="fh"><label for="down">Down payment</label><span class="v" id="downV"></span></div>
                            <div class="hint">What you pay upfront from savings</div>
                            <input type="range" id="down" min="0" max="100" step="5" aria-label="Down payment">
                        </div>
                    </div>
                    <div class="split">
                        <div class="sb"><i id="sbD"></i><i id="sbL"></i></div>
                        <div class="sl2"><span><i class="d1"></i>You pay now <b id="spD"></b></span><span><i class="d2"></i>You borrow <b id="loanV"></b></span></div>
                    </div>
                </div>
                <div class="panel">
                    <div class="pt"><span class="pn">2</span><div><b>How you'll repay</b><small>Rate, time and any extra payment</small></div></div>
                    <div class="two">
                        <div class="f">
                            <div class="fh"><label for="rate">Interest rate</label><span class="v" id="rateV"></span></div>
                            <div class="hint">Yearly rate</div>
                            <input type="range" id="rate" min="5" max="24" step="0.25" aria-label="Interest rate">
                        </div>
                        <div class="f">
                            <div class="fh"><label for="yrs">Tenure</label><span class="v" id="yrsV"></span></div>
                            <div class="hint">How long you'll pay</div>
                            <input type="range" id="yrs" min="1" max="30" aria-label="Tenure">
                        </div>
                    </div>
                    <div class="f last">
                        <div class="fh"><label for="extra">Extra each month <small>(optional)</small></label><span class="v" id="extraV"></span></div>
                        <div class="hint">Pay a little more to finish early and save interest</div>
                        <input type="range" id="extra" min="0" max="1000" aria-label="Extra each month">
                    </div>
                </div>
                <div class="live">
                    <div><span>Your EMI</span><b id="liveE"></b></div>
                    <div>
                        <div class="lbar"><i id="lbP"></i><i id="lbI"></i></div>
                        <div class="lk"><span><i class="d2"></i>Amount borrowed <b id="lkP"></b></span><span><i class="d3"></i>Interest <b id="lkI"></b></span></div>
                    </div>
                </div>
                <button class="btn" type="button" id="see">See full plan</button>
            </section>

            <section class="slide" id="s2" aria-live="polite">
                <div class="hd"><h1>Your EMI plan</h1><button class="link" type="button" id="share"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 10.5l6.8-4M8.6 13.5l6.8 4"/></svg>Share</button></div>
                <div class="top"><div><div class="lab" id="lab">EMI</div><div class="big num" id="big">₹0</div></div><div class="tags" id="tags"></div></div>
                <div class="sheet" id="sheet"><button type="button" id="copy">Copy text</button><a id="wa" target="_blank" rel="noopener">WhatsApp</a><a id="mail">Email</a></div>
                <div id="body">
                    <div class="fig"><svg id="chart" role="img" aria-label="Loan balance falling to zero"></svg></div>
                    <div class="keys" id="keys"></div>
                    <div class="row2">
                        <div class="box"><h2>What you pay in total</h2><div class="ring"><svg viewBox="0 0 120 120" id="ring" aria-hidden="true"></svg><div class="lg" id="lg"></div></div></div>
                        <div class="box"><h2 id="bh">Paying a little extra</h2><div class="bars" id="bars"></div><p class="save" id="saveT"></p></div>
                    </div>
                </div>
                <div class="none" id="none" hidden>Your down payment covers the full price. No EMI needed.</div>
                <div class="pro"><p>Balance your EMIs with your goals<span>Book a session to plan your investments and commitments together, so every rupee has a job.</span></p><a href="{{ route('professionals') }}">Book a session</a></div>
                <p class="note">Estimate only. Actual EMI may vary with fees and rate changes.</p>
                <div class="cta">
                    <button class="tb pri" type="button" id="save"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/></svg>Save</button>
                    <button class="tb" type="button" id="edit2"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>Edit</button>
                    <button class="tb" type="button" data-hist><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>View history</button>
                    <button class="tb" type="button" id="new"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>New</button>
                </div>
            </section>

            <section class="slide" id="s3">
                <div class="hd"><button class="link" type="button" id="hback">&larr; Back</button><h1>Saved plans</h1></div>
                <div id="sum"></div>
                <div class="hl" id="hl"></div>
                <button class="newb" type="button" id="new2">+ Work out a new EMI</button>
                <p class="note">Saved on this device.</p>
            </section>
        </div>
    </div>
    <div class="yk-emi-toast" id="toast" role="status" aria-live="polite"></div>
</div>
