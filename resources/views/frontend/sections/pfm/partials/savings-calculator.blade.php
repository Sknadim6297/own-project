<div class="yksi-ref" data-yk-si-calculator>
    <div class="wrap">
        <div class="card">
            <section class="slide on" id="s1">
                <div class="hd">
                    <a class="link" href="{{ $toolsCatalogBackUrl ?? \App\Support\Tools\ToolsCatalogReturn::backHref(request()) }}">← Back</a>
                    <h1>Savings &amp; investment calculator</h1>
                    <a class="link" href="{{ route($tool['route'].'.history') }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        History
                    </a>
                </div>
                <div class="hb">
                    <div><h2>Watch your money grow</h2><p data-yk-si-hook><b>₹5,000 a month</b> for 30 years → <b>₹1.76 Cr</b></p></div>
                    <svg class="hbart" viewBox="0 0 120 80" aria-hidden="true"><rect x="6" y="52" width="18" height="24" rx="5"/><rect x="34" y="40" width="18" height="36" rx="5"/><rect x="62" y="24" width="18" height="52" rx="5"/><rect x="90" y="6" width="18" height="70" rx="5"/></svg>
                </div>
                <section class="sec">
                    <div class="sh">
                        <span class="si"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="M12 8v8M9.5 10h4a1.5 1.5 0 0 1 0 3h-3a1.5 1.5 0 0 0 0 3h4"/></svg></span>
                        <div><small>Step 1 of 3</small><b>How much will you invest?</b><span>Once, monthly, or both</span></div>
                    </div>
                    <div class="sr">
                        <div class="f"><div class="fh"><label for="yksi-lump">Once</label><span class="v" data-yksi-value="lump"></span></div><input id="yksi-lump" type="range" min="0" max="1000" value="0" data-yksi-slider="lump" aria-label="One-time investment amount"></div>
                        <div class="f"><div class="fh"><label for="yksi-sip">Monthly</label><span class="v" data-yksi-value="sip"></span></div><input id="yksi-sip" type="range" min="0" max="1000" value="0" data-yksi-slider="sip" aria-label="Monthly investment amount"></div>
                    </div>
                </section>
                <section class="sec">
                    <div class="sh">
                        <span class="si"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                        <div><small>Step 2 of 3</small><b>For how many years?</b></div>
                    </div>
                    <div class="sr"><div class="f"><div class="fh"><label for="yksi-years">Years</label><span class="v" data-yksi-value="years"></span></div><input id="yksi-years" type="range" min="1" max="40" step="1" value="15" data-yksi-slider="years" aria-label="Investment duration in years"></div></div>
                </section>
                <section class="sec">
                    <div class="sh">
                        <span class="si"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg></span>
                        <div><small>Step 3 of 3</small><b>Expected growth</b><span>FD ~7%, equity funds ~12%</span></div>
                    </div>
                    <div class="sr"><div class="f"><div class="fh"><label for="yksi-return">Per year</label><span class="v" data-yksi-value="return"></span></div><input id="yksi-return" type="range" min="4" max="16" step="0.5" value="12" data-yksi-slider="return" aria-label="Expected annual growth rate"></div></div>
                </section>
                <div class="story">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22V12"/><path d="M12 12C12 7 8 4 3 4c0 5 4 8 9 8z"/><path d="M12 14c0-4 3-7 9-7 0 5-4 7-9 7z"/></svg>
                    <p data-yksi-story></p>
                </div>
                <button class="btn" type="submit" id="see" data-pfm-submit>See my result</button>
            </section>
        </div>
    </div>
    <div class="legacy-controls" hidden aria-hidden="true">
        @include('frontend.sections.pfm.partials.savings-fields', ['old' => $old ?? []])
    </div>
</div>
