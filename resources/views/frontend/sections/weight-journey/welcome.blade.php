@extends('layouts.layout')

@section('title', 'Weight Journey | YuktiOne')
@section('meta_description', 'Track weight privately with optional goals. Login required to save history.')
@section('body_class', 'yk-wj-body')

@section('content')
<main class="yk-wj yk-wj-dashboard yk-wj-welcome-page yk-tools-ds" data-yk-tools-ds data-yk-wj data-yk-tool-shell="1">
    <div class="yk-wj__wrap yk-wj__wrap--wide">
        <header class="yk-wj-home-head">
            <div class="yk-wj-home-brand">
                <span class="yk-wj-home-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="4"></rect><path d="M9 10a3 3 0 0 1 6 0M12 10l1.5-2"></path></svg>
                </span>
                <div>
                    <h1 id="wj-welcome-heading">Weight tracker</h1>
                    <p>Personal tracking, not judgement</p>
                </div>
            </div>
            <div class="yk-wj-guest-head-actions">
                <div class="yk-wj-unit-preview" aria-label="Weight unit preview">
                    <span aria-current="true">kg</span>
                    <span>lb</span>
                </div>
                <a class="yk-wj-home-history-link" href="{{ route('login') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
                    History
                </a>
            </div>
        </header>

        <p class="visually-hidden" data-yk-tool-page-lead>{{ \App\Support\Tools\ToolPageLeads::for('weight-journey') }}</p>

        <div class="yk-wj-dashboard-grid yk-wj-guest-grid">
            <div class="yk-wj-dashboard-main">
                <section class="yk-wj-hero yk-wj-hero--empty" aria-label="Start tracking your weight">
                    <div class="yk-wj-hero-copy">
                        <span class="yk-wj-hero-eyebrow">Welcome</span>
                        <strong class="yk-wj-hero-value yk-wj-hero-value--empty">Start with today’s weight</strong>
                    </div>
                </section>

                <section class="yk-wj-ref-card yk-wj-guest-log" aria-labelledby="wj-guest-log-heading">
                    <h2 id="wj-guest-log-heading">Log your weight</h2>
                    <div class="yk-wj-ref-log">
                        <div class="yk-wj-ref-weight">
                            <div class="yk-wj-ref-weight-entry" aria-label="Weight entry preview">
                                <button class="yk-wj-step" type="button" disabled aria-label="Sign in to adjust weight">−</button>
                                <div class="yk-wj-ref-weightbox">
                                    <span class="yk-wj-guest-weight-placeholder">—</span>
                                    <span>kg</span>
                                </div>
                                <button class="yk-wj-step" type="button" disabled aria-label="Sign in to adjust weight">+</button>
                            </div>
                            <p class="yk-wj-ref-hint">Sign in to enter and save your weight.</p>
                        </div>
                        <div class="yk-wj-ref-log-side">
                            <div class="yk-wj-when">
                                <span class="yk-wj-guest-when-label">When</span>
                                <div class="yk-wj-guest-date-options" aria-label="Date options preview">
                                    <span>Today</span>
                                    <span>Yesterday</span>
                                    <span>Pick date</span>
                                </div>
                            </div>
                            <a class="yk-wj__btn yk-wj-ref-save" href="{{ route('login') }}">Log in to save weight</a>
                        </div>
                    </div>
                </section>
            </div>

            <div class="yk-wj-dashboard-side">
                <section class="yk-wj-ref-card yk-wj-guest-progress" aria-labelledby="wj-guest-progress-heading">
                    <svg viewBox="0 0 120 90" aria-hidden="true">
                        <path d="M8 70 C30 66 40 40 60 46 S90 30 112 18" fill="none" stroke="#f0c4d8" stroke-width="4" stroke-linecap="round" stroke-dasharray="6 8"></path>
                        <circle cx="8" cy="70" r="7" fill="#a3175a"></circle>
                    </svg>
                    <h2 id="wj-guest-progress-heading">Your progress will show here</h2>
                    <p>Log a few days and you will see your trend, averages and where you are heading.</p>
                </section>

                <aside class="yk-wj-ref-cta">
                    <p>Want a plan that fits you?<span>Talk to a YuktiOne nutrition or fitness expert.</span></p>
                    <a href="https://yuktione.in/" target="_blank" rel="noopener">Book a session <span aria-hidden="true">→</span></a>
                </aside>
            </div>
        </div>
        <p class="yk-wj-ref-disclaimer">For personal tracking only, not medical advice. Sign in to save and sync your weight with your account.</p>
    </div>
</main>
@endsection
