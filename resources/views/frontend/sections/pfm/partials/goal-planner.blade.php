<div class="ykg-wrap" data-account-save-url="{{ route($tool['route'].'.save-result') }}" data-account-history-url="{{ route($tool['route'].'.history') }}">
    <div class="ykg-card">
        <section class="ykg-slide is-active" id="ykg-inputs">
            <div class="ykg-heading">
                <h2>Plan a goal</h2>
                <button class="ykg-link" type="button" data-ykg-history>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    History
                </button>
            </div>
            <p class="ykg-lead">Pick a goal and move the sliders to see how much to invest every month.</p>
            <div class="ykg-goals" id="ykg-goals" role="group" aria-label="Choose a financial goal"></div>

            <div class="ykg-panel">
                <div class="ykg-panel-title"><span>1</span><div><b>Your goal</b><small>What it costs, when you need it, and what you have</small></div></div>
                <div class="ykg-grid">
                    <div class="ykg-field">
                        <div class="ykg-field-head"><label for="ykg-cost">Cost today</label><output id="ykg-cost-value"></output></div>
                        <small>At today's price</small>
                        <input type="range" id="ykg-cost" min="0" max="1000" aria-label="Goal cost today">
                    </div>
                    <div class="ykg-field">
                        <div class="ykg-field-head"><label for="ykg-years">Needed in</label><output id="ykg-years-value"></output></div>
                        <small>Years from now</small>
                        <input type="range" id="ykg-years" min="1" max="30" step="1" aria-label="Years until goal">
                    </div>
                </div>
                <div class="ykg-field ykg-field-last">
                    <div class="ykg-field-head"><label for="ykg-saved">Already saved</label><output id="ykg-saved-value"></output></div>
                    <small>Money kept aside for this goal</small>
                    <input type="range" id="ykg-saved" min="0" max="1000" aria-label="Savings already set aside">
                </div>
            </div>

            <div class="ykg-panel">
                <div class="ykg-panel-title"><span>2</span><div><b>Assumptions</b><small>Change these if you expect different rates</small></div></div>
                <div class="ykg-grid">
                    <div class="ykg-field ykg-field-last">
                        <div class="ykg-field-head"><label for="ykg-return">Expected return</label><output id="ykg-return-value"></output></div>
                        <small>Yearly growth on investments</small>
                        <input type="range" id="ykg-return" min="4" max="16" step="0.5" aria-label="Expected yearly return">
                    </div>
                    <div class="ykg-field ykg-field-last">
                        <div class="ykg-field-head"><label for="ykg-inflation">Price rise</label><output id="ykg-inflation-value"></output></div>
                        <small>How fast the cost goes up</small>
                        <input type="range" id="ykg-inflation" min="2" max="14" step="0.5" aria-label="Expected yearly price rise">
                    </div>
                </div>
            </div>

            <div class="ykg-live">
                <div><span>Monthly SIP</span><strong id="ykg-live-sip"></strong></div>
                <div class="ykg-live-breakdown">
                    <div class="ykg-live-bar" aria-hidden="true"><i id="ykg-bar-saved"></i><i id="ykg-bar-invested"></i><i id="ykg-bar-growth"></i></div>
                    <div class="ykg-legend">
                        <span><i class="ykg-dot ykg-dot-saved"></i>Saved <b id="ykg-total-saved"></b></span>
                        <span><i class="ykg-dot ykg-dot-invested"></i>You put in <b id="ykg-total-invested"></b></span>
                        <span><i class="ykg-dot ykg-dot-growth"></i>Growth <b id="ykg-total-growth"></b></span>
                    </div>
                </div>
            </div>
            <button class="ykg-primary" type="button" id="ykg-see-plan">See full plan</button>
        </section>

        <section class="ykg-slide" id="ykg-result" aria-live="polite">
            <div class="ykg-heading">
                <h2>Your plan</h2>
                <button class="ykg-link" type="button" id="ykg-share">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4m-6.8 7 6.8 4"/></svg>
                    Share
                </button>
            </div>
            <div class="ykg-result-top">
                <div><span class="ykg-label" id="ykg-result-label"></span><strong class="ykg-big" id="ykg-result-sip"></strong></div>
                <div class="ykg-tags" id="ykg-tags"></div>
            </div>
            <div class="ykg-share-sheet" id="ykg-share-sheet">
                <button type="button" id="ykg-copy">Copy text</button>
                <a id="ykg-whatsapp" target="_blank" rel="noopener">WhatsApp</a>
                <a id="ykg-email" target="_blank" rel="noopener">Email</a>
            </div>
            <div class="ykg-chart"><svg id="ykg-chart" role="img" aria-label="Chart showing your money growing toward the goal cost"></svg></div>
            <div class="ykg-chart-legend">
                <span><i class="ykg-dot ykg-dot-growth"></i>Your money</span>
                <span><i class="ykg-dot ykg-dot-invested"></i>You put in</span>
                <span><i class="ykg-outline-dot"></i>Goal cost</span>
            </div>
            <div class="ykg-result-grid">
                <section class="ykg-box">
                    <h3>Where the money comes from</h3>
                    <div class="ykg-ring-layout"><svg viewBox="0 0 120 120" id="ykg-ring" aria-label="Investment breakdown"></svg><div class="ykg-breakdown" id="ykg-breakdown"></div></div>
                </section>
                <section class="ykg-box">
                    <h3>Monthly amount if you…</h3>
                    <div class="ykg-bars" id="ykg-bars"></div>
                </section>
            </div>
            <div class="ykg-advice">
                <p>Need help planning your goals?<span>Book a session with our AMFI-registered mutual fund distributor.</span></p>
                <a href="https://yuktione.in/" target="_blank" rel="noopener">Book a session</a>
            </div>
            <p class="ykg-note">Estimate only, not financial advice. Returns are not guaranteed.</p>
            <div class="ykg-actions">
                <button class="ykg-action-primary" type="button" id="ykg-save">Save</button>
                <button type="button" id="ykg-edit">Edit</button>
                <button type="button" data-ykg-history>View history</button>
                <button type="button" id="ykg-new">New</button>
            </div>
            @auth('user')
                <div class="ykg-account-save">
                    <button type="submit" form="ykg-account-form">Continue to account results</button>
                    <span>Save this plan from the result screen to keep it in your account.</span>
                </div>
            @endauth
        </section>

        <section class="ykg-slide" id="ykg-history">
            <div class="ykg-heading">
                <button class="ykg-link" type="button" id="ykg-history-back">← Back</button>
                <h2>Saved plans</h2>
            </div>
            <div id="ykg-history-summary"></div>
            <div class="ykg-history-list" id="ykg-history-list"></div>
            <button class="ykg-new-plan" type="button" id="ykg-new-plan">+ Plan a new goal</button>
            <p class="ykg-note">Saved on this device. Plans saved to your account are available from your account history.</p>
            @auth('user')
                <a class="ykg-account-history" href="{{ route($tool['route'].'.history') }}">View account history</a>
            @endauth
        </section>
    </div>
</div>
