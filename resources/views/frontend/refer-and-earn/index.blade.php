@extends('customer.layout.layout')

@section('title', 'Refer & Earn | YuktiOne')
@section('main-padding', '')
@section('customer-header-position', 'relative')

@push('styles')
    @include('frontend.refer-and-earn.partials.sharing-styles')
@endpush

@section('content')
    <div class="refer-earn" data-refer-earn @include('frontend.refer-and-earn.partials.share-data')>
        <div class="re-wrap">
            <section aria-labelledby="refer-earn-title">
                @if ($beforeLaunch)
                    <div class="re-soon">🎁 Rewards start soon. Invite friends now, and your credit is added when we launch.</div>
                @endif

                <div class="re-top">
                    <div>
                        <h1 id="refer-earn-title">Refer &amp; Earn</h1>
                        <p>Invite friends to YuktiOne. You both save.</p>
                    </div>
                </div>

                <div>
                    <div class="re-card re-hero">
                        <div>
                            <h2>Give {{ $friendDiscount }}, get {{ $inviterReward }}</h2>
                            <p>Your friend gets <b>{{ $friendDiscount }}</b> off their first purchase. You get <b>{{ $inviterReward }}</b> when they buy. Use it on any session, tool or programme.</p>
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
                                <div><i>🎉</i><b>You get {{ $inviterReward }}</b><span>Added to your credit</span></div>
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
            </section>
        </div>

        @include('frontend.refer-and-earn.partials.modals')
        <div class="re-toast" role="status" data-refer-earn-status></div>
    </div>
@endsection

@push('scripts')
    @vite('resources/js/refer-and-earn.js')
@endpush
