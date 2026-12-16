@extends('customer.layout.layout')

@section('title', 'Refer & Earn | YuktiOne')
@section('main-padding', '')

@push('styles')
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&amp;family=DM+Sans:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link href="{{ asset('frontend/assets/css/refer-and-earn.css') }}?v={{ filemtime(public_path('frontend/assets/css/refer-and-earn.css')) }}" rel="stylesheet">
@endpush

@section('content')
    <div class="refer-earn" data-refer-earn>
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
                            {{-- No INR ledger yet. Never display YuktiPoints as rupees. --}}
                            <div class="re-num">₹0</div>
                            <div class="re-way">+ ₹0 on the way</div>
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
                            <button type="button" class="re-tlink" data-credit-history aria-controls="refer-earn-history" aria-expanded="false">View credit history ›</button>
                        </div>
                        <div>
                            @forelse ($friends as $friend)
                                @include('frontend.refer-and-earn.partials.friend')
                            @empty
                                <p class="re-empty">No friends have joined through your invite yet.</p>
                            @endforelse
                        </div>
                        <div class="re-hist" id="refer-earn-history" hidden>
                            <p class="re-empty">No credit transactions yet.</p>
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
    <script src="{{ asset('frontend/assets/js/refer-and-earn.js') }}?v={{ filemtime(public_path('frontend/assets/js/refer-and-earn.js')) }}" defer></script>
@endpush
