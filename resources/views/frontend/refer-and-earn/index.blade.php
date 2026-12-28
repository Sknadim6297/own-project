<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Refer &amp; Earn - YuktiOne</title>
    @include('frontend.refer-and-earn.partials.sharing-styles')
</head>
<body>
    <nav class="re-demo" aria-label="Refer &amp; Earn preview screens">
        <span>Preview:</span>
        <button type="button" data-refer-screen="1" aria-pressed="true">1 · Refer &amp; Earn page</button>
        <button type="button" data-refer-screen="2" aria-pressed="false">2 · Friend opens link</button>
        <button type="button" data-refer-screen="3" aria-pressed="false">3 · Using the credit</button>
        <button type="button" data-refer-screen="4" aria-pressed="false">4 · Admin settings</button>
        <button type="button" data-before-launch aria-pressed="{{ $beforeLaunch ? 'true' : 'false' }}">Before launch view</button>
    </nav>

    <div class="refer-earn" data-refer-earn @include('frontend.refer-and-earn.partials.share-data')>
        <div class="re-wrap">
            <section class="re-screen" id="re-s1" aria-labelledby="refer-earn-title">
                <div class="re-soon" data-soon @if (!$beforeLaunch) hidden @endif>🎁 Rewards start soon. Invite friends now, and your credit is added when we launch.</div>

                <div data-customer-body>
                <div class="re-top">
                    <div>
                        <h1 id="refer-earn-title">Refer &amp; Earn</h1>
                        <p>Invite friends to YuktiOne. You both save.</p>
                    </div>
                </div>

                <div>
                    <div class="re-card re-hero">
                        <div>
                            <h2>Give <span data-friend-reward>{{ $friendDiscount }}</span>, get <span data-inviter-reward>{{ $inviterReward }}</span></h2>
                            <p>Your friend gets <b data-friend-reward>{{ $friendDiscount }}</b> off their first purchase. You get <b data-inviter-reward>{{ $inviterReward }}</b> when they buy. Use it on any session, tool or programme.</p>
                            <div class="re-gift">
                                <div><b>📅</b>Sessions</div>
                                <div><b>🧰</b>Tools</div>
                                <div><b>🎓</b>Programmes</div>
                            </div>
                        </div>
                        <div class="re-bal">
                            <small>Your credit</small>
                            <div class="re-num">{{ $availableCredit }}</div>
                            <div class="re-way">+ {{ $pendingCredit }} on the way</div>
                            <button type="button" class="re-btn" disabled title="Credit redemption is not available yet">Use it now</button>
                        </div>
                    </div>

                    <div class="re-grid2">
                        @include('frontend.refer-and-earn.partials.sharing')

                        <div class="re-card">
                            <h3>How it works</h3>
                            <div class="re-steps">
                                <div><i>🔗</i><b>Share</b><span>Send your link to a friend</span></div>
                                <div><i>🛒</i><b>They buy</b><span>Their first session, tool or programme</span></div>
                                <div><i>🎉</i><b>You get <span data-inviter-reward>{{ $inviterReward }}</span></b><span>Added to your credit</span></div>
                            </div>
                        </div>
                    </div>

                    <div class="re-card re-friends">
                        <div class="re-fhead">
                            <h3>Your friends</h3>
                            <button type="button" class="re-tlink" data-credit-history aria-controls="refer-earn-history" aria-expanded="{{ $historyExpanded ? 'true' : 'false' }}">{{ $historyExpanded ? 'Hide history ‹' : 'View credit history ›' }}</button>
                        </div>
                        <div>
                            @forelse ($friends as $friend)
                                @include('frontend.refer-and-earn.partials.friend')
                            @empty
                                <p class="re-empty">No friends have joined through your invite yet.</p>
                            @endforelse
                        </div>
                        <div class="re-hist" id="refer-earn-history" @if (!$historyExpanded) hidden @endif>
                            @forelse ($creditHistory as $entry)
                                <div class="re-hr">
                                    <span>{{ $entry->created_at->format('j M') }} · {{ match ($entry->kind) {
                                        'grant' => 'Referral credit earned',
                                        'spend' => 'Credit used',
                                        'expire' => 'Credit expired',
                                        'restore' => 'Credit restored',
                                        'reversal' => 'Credit reversed',
                                    } }}</span>
                                    <b @class(['re-p' => $entry->isCredit(), 're-m' => !$entry->isCredit()])>{{ $entry->isCredit() ? '+' : '−' }}{{ $formatPaise($entry->amount_paise) }}</b>
                                </div>
                            @empty
                                <p class="re-empty">{{ $creditHistory->onFirstPage() ? 'No credit transactions yet.' : 'No credit transactions on this page.' }}</p>
                            @endforelse
                            @if ($creditHistory->hasPages())
                                <nav class="re-hr" aria-label="Credit history pages">
                                    @if ($creditHistory->previousPageUrl())<a class="re-tlink" href="{{ $creditHistory->previousPageUrl() }}">‹ Previous</a>@endif
                                    @if ($creditHistory->nextPageUrl())<a class="re-tlink" href="{{ $creditHistory->nextPageUrl() }}">Next ›</a>@endif
                                </nav>
                            @endif
                        </div>
                    </div>

                    <p class="re-fine">Credit can be used on sessions, tools and programmes. Valid for {{ $validityMonths }} months. <a href="{{ route('terms') }}">Terms</a></p>
                </div>
                </div>
                <div class="re-hidden-note" data-hidden-note hidden><b>Refer &amp; Earn is hidden</b>Admin has turned it off. Customers don't see this section or the menu link on their dashboard.</div>
            </section>

            <section class="re-screen" id="re-s2" hidden>
                <div class="re-card re-land">
                    <span class="re-tag">🎁 A gift from Chanchal</span>
                    <h2>Chanchal invited you to YuktiOne</h2>
                    <p>Talk to trusted experts for mind, career, money and more.</p>
                    <div class="re-coupon"><div class="re-num" data-friend-reward>{{ $friendDiscount }}</div><small>off your first session, tool or programme</small></div>
                    <div class="re-applied">✓ Code {{ $inviteCode }} applied</div>
                    <a class="re-btn" href="{{ route('register') }}">Join free and claim {{ $friendDiscount }}</a>
                    <div class="re-note re-manual"><b>Signing up without the link?</b><br>Enter the code your friend gave you:<div class="re-enter"><input placeholder="e.g. {{ $inviteCode }}" aria-label="Invite code"><button type="button" class="re-btn re-lite">Apply</button></div></div>
                    <div class="re-note">Already have an account? <a href="{{ route('login') }}">Log in</a></div>
                </div>
            </section>

            <section class="re-screen" id="re-s3" hidden>
                <div class="re-card re-book">
                    <h3>Confirm your booking</h3>
                    <div class="re-exp"><div class="re-av">M</div><div><b>Dr. Priya Mehta</b><div class="re-muted">Career Counselling · 45 min · Tue 9 Dec, 6:00 pm</div></div></div>
                    <div class="re-credit"><div><b>Use your credit</b><small>You have {{ $availableCredit }} credit</small></div><button type="button" class="re-sw" data-credit-toggle aria-pressed="true" aria-label="Use credit"></button></div>
                    <div class="re-row"><span>Session fee</span><span>₹999</span></div>
                    <div class="re-row re-disc" data-credit-discount><span>Credit used</span><span>− <span data-inviter-reward>{{ $inviterReward }}</span></span></div>
                    <div class="re-row re-tot"><span>You pay</span><span data-credit-pay>₹899</span></div>
                    <button type="button" class="re-btn re-pay">Pay and book</button>
                    <p class="re-fine">Up to {{ $inviterReward }} credit can be used per session.</p>
                </div>
            </section>

            <section class="re-screen" id="re-s4" hidden>
                <div class="re-card re-adm">
                    <h3>Refer &amp; Earn settings</h3>
                    <p class="re-sub">Admin only. Changes apply to new invites.</p>
                    <div class="re-master"><div><b>Show Refer &amp; Earn on customer dashboard</b><small>Off = hidden everywhere for customers</small></div><button type="button" class="re-sw" data-admin-show aria-pressed="true" aria-label="Show on dashboard"></button></div>
                    <div class="re-seclabel">Reward (same for sessions, tools and programmes)</div>
                    <div class="re-af"><div><b>Friend gets</b><small>Off their first purchase</small></div><div class="re-in"><span>₹</span><input type="number" data-admin-friend value="{{ (int) preg_replace('/\D/', '', $friendDiscount) }}"></div></div>
                    <div class="re-af"><div><b>Inviter gets</b><small>Added to their credit</small></div><div class="re-in"><span>₹</span><input type="number" data-admin-inviter value="{{ (int) preg_replace('/\D/', '', $inviterReward) }}"></div></div>
                    <div class="re-af"><div><b>Reward is given when</b><small>Protects against fake sign-ups</small></div><select><option>First purchase completed</option><option>First purchase paid</option></select></div>
                    <div class="re-seclabel">Other rules</div>
                    <div class="re-af"><div><b>Max credit used per payment</b></div><div class="re-in"><span>₹</span><input type="number" value="100"></div></div>
                    <div class="re-af"><div><b>Max rewards per person, per month</b></div><div class="re-in"><input type="number" value="10"><span>friends</span></div></div>
                    <div class="re-af"><div><b>Credit valid for</b></div><div class="re-in"><input type="number" value="{{ $validityMonths }}"><span>months</span></div></div>
                    <div class="re-prev" data-admin-preview>Customers will see: <b>“Give {{ $friendDiscount }}, get {{ $inviterReward }}”</b>, valid on sessions, tools and programmes.</div>
                    <div class="re-admin-actions"><button type="button" class="re-btn" data-admin-save>Save settings</button></div>
                </div>
            </section>
        </div>

        @include('frontend.refer-and-earn.partials.modals')
        <div class="re-toast" role="status" data-refer-earn-status></div>
    </div>
    <script src="{{ asset('frontend/assets/js/refer-and-earn.js') }}?v={{ filemtime(public_path('frontend/assets/js/refer-and-earn.js')) }}" defer></script>
</body>
</html>
