@extends('layouts.layout')

@section('title', 'Weight Tracker | YuktiOne')
@section('meta_description', 'Log weight, track progress and optional goals on one page.')
@section('body_class', 'yk-wj-body')

@section('content')
@php
    $goal = $summary['goal'];
    $directionLabel = $goal
        ? (\App\Support\WeightJourney\WeightJourneyCatalog::DIRECTIONS[$goal->direction] ?? $goal->direction)
        : null;
    $svc = app(\App\Services\WeightJourneyService::class);
    $recordedDefault = old('recorded_at', $defaultRecordedAt);
    $readableNow = $nowLocal->format('d M Y, g:i A');
    $newest = $history->getCollection()->first();
    $daysSince = $newest ? $newest->recorded_at->timezone($timezone)->diffInDays($nowLocal) : null;
    $progressPercent = (int) ($summary['progress']['percent'] ?? 0);
    $entryUnit = old('unit', $unit);
@endphp
<main class="yk-wj yk-wj-dashboard yk-tools-ds" data-yk-tools-ds data-yk-wj data-wj-tz="{{ $timezone }}">
    <div class="yk-wj__wrap yk-wj__wrap--wide">
        <header class="yk-wj-home-head">
            <div class="yk-wj-home-brand">
                <span class="yk-wj-home-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="4"></rect><path d="M9 10a3 3 0 0 1 6 0M12 10l1.5-2"></path></svg>
                </span>
                <div>
                    <h1 id="wj-journey-heading">Weight tracker</h1>
                    <p>Personal tracking, not judgement</p>
                </div>
            </div>
            <div class="yk-wj-guest-head-actions">
                <div class="yk-wj-unit-switch" role="group" aria-label="Weight unit">
                    <button type="button" data-wj-head-unit="kg" @if ($entryUnit === 'kg') aria-pressed="true" @else aria-pressed="false" @endif>kg</button>
                    <button type="button" data-wj-head-unit="lb" @if ($entryUnit === 'lb') aria-pressed="true" @else aria-pressed="false" @endif>lb</button>
                </div>
                <a class="yk-wj-home-history-link" href="#wj-history">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
                    History
                </a>
            </div>
        </header>

        @if ($status)
            <p class="yk-wj__ok" role="status">{{ $status }}</p>
        @endif
        @if ($errors->any())
            <p class="yk-wj__error" role="alert" id="wj-page-error">{{ $errors->first() }}</p>
        @endif

        <div class="yk-wj-dashboard-grid">
            <div class="yk-wj-dashboard-main">
                <section class="yk-wj-hero @if (! $summary['latest_label']) yk-wj-hero--empty @endif" aria-label="Current weight">
                    @if ($summary['latest_label'])
                        <div class="yk-wj-hero-copy">
                            <span class="yk-wj-hero-eyebrow">Current weight · {{ $daysSince === 0 ? 'today' : ($daysSince === 1 ? 'yesterday' : $daysSince.' days ago') }}</span>
                            <strong class="yk-wj-hero-value">{{ $summary['latest_label'] }}</strong>
                            @if ($summary['net_label'])
                                <span class="yk-wj-hero-pill">{{ $summary['net_label'] }} since your first log</span>
                            @endif
                        </div>
                        @if ($goal && $summary['target_label'] && ($summary['progress']['meaningful'] ?? false))
                            <a class="yk-wj-goal-ring" href="#wj-goal" aria-label="Edit goal: {{ $summary['progress']['percent'] }} percent toward {{ $summary['target_label'] }}">
                                <svg viewBox="0 0 100 100" aria-hidden="true">
                                    <circle class="yk-wj-goal-ring-track" cx="50" cy="50" r="42"></circle>
                                    <circle class="yk-wj-goal-ring-progress" cx="50" cy="50" r="42" style="stroke-dashoffset: {{ 264 * (1 - min(100, $progressPercent) / 100) }}"></circle>
                                </svg>
                                <span class="yk-wj-goal-ring-copy">
                                    <strong>{{ $progressPercent }}%</strong>
                                    <small>toward goal</small>
                                    <small>Edit goal</small>
                                </span>
                            </a>
                        @else
                            <div class="yk-wj-hero-goal">
                                <span>{{ $goal ? $directionLabel : 'Want something to aim for?' }}</span>
                                <a href="#wj-goal">{{ $goal ? 'Review your goal' : 'Set a goal' }}</a>
                            </div>
                        @endif
                    @else
                        <div class="yk-wj-hero-copy">
                            <span class="yk-wj-hero-eyebrow">Welcome</span>
                            <strong class="yk-wj-hero-value yk-wj-hero-value--empty">Start with today’s weight</strong>
                        </div>
                    @endif
                </section>

                <section id="wj-log" class="yk-wj-ref-card yk-wj-log-card" aria-labelledby="wj-log-heading">
                    <h2 id="wj-log-heading">Log your weight</h2>
                    <form method="post" action="{{ route('tools.weight-journey.measurements.store') }}" class="yk-wj__log-form" data-wj-submit-once data-wj-log-form @if ($errors->has('weight')) aria-describedby="wj-page-error" @endif>
                        @csrf
                        <div class="yk-wj-ref-log">
                            <div class="yk-wj-ref-weight">
                                <div class="yk-wj-ref-weight-entry">
                                    <button class="yk-wj-step" type="button" data-wj-step="-0.1" aria-label="Decrease weight by 0.1">−</button>
                                    <label class="yk-wj-ref-weightbox" for="weight">
                                        <input id="weight" type="number" name="weight" step="0.1" min="0" inputmode="decimal" value="{{ old('weight', $summary['latest'] ? ($unit === 'lb' ? $svc->kgToLb((string) $summary['latest']) : $summary['latest']) : '') }}" required placeholder="70.0" autocomplete="off" @if ($errors->has('weight')) aria-invalid="true" @endif>
                                        <span data-wj-unit-label>{{ $entryUnit }}</span>
                                    </label>
                                    <button class="yk-wj-step" type="button" data-wj-step="0.1" aria-label="Increase weight by 0.1">+</button>
                                </div>
                                <p class="yk-wj-ref-hint">
                                    @if ($newest)
                                        Last: {{ $summary['latest_label'] }} on {{ $newest->recorded_at->timezone($timezone)->format('j M') }}
                                    @else
                                        Type your weight or use − and +.
                                    @endif
                                </p>
                            </div>
                            <div class="yk-wj-ref-log-side">
                                <div class="yk-wj-when">
                                    <span class="yk-wj-guest-when-label">When</span>
                                    <div class="yk-wj-guest-date-options" role="group" aria-label="When to record this weight">
                                        <button type="button" data-wj-date-select="today" @if (! old('recorded_at')) aria-pressed="true" @else aria-pressed="false" @endif>Today</button>
                                        <button type="button" data-wj-date-select="yesterday" aria-pressed="false">Yesterday</button>
                                        <button type="button" data-wj-date-select="pick" @if (old('recorded_at')) aria-pressed="true" @else aria-pressed="false" @endif>Pick date</button>
                                    </div>
                                    <input id="recorded" type="datetime-local" name="recorded_at" value="{{ $recordedDefault }}" data-wj-recorded required @if (! old('recorded_at')) hidden @endif>
                                    <p class="yk-wj__note yk-wj__note--tight" data-wj-recorded-label>Local time: {{ $readableNow }}</p>
                                </div>
                                <input type="hidden" name="unit" value="{{ $entryUnit }}" data-wj-unit>
                                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <button class="yk-wj__btn yk-wj-ref-save" type="submit">Save weight</button>
                            </div>
                        </div>
                    </form>
                </section>

                @if ($summary['latest_label'])
                    <section class="yk-wj-goal-strip" aria-label="Goal status">
                        <span class="yk-wj-goal-strip-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="5"></circle><circle cx="12" cy="12" r="1.5"></circle></svg>
                        </span>
                        <div>
                            <small>YOUR GOAL</small>
                            <strong>{{ $goal ? ($summary['target_label'] ? $directionLabel.' · '.$summary['target_label'] : $directionLabel) : 'No goal yet' }}</strong>
                            <span>
                                @if ($goal && ($summary['progress']['meaningful'] ?? false) && $summary['distance_label'])
                                    {{ $summary['distance_label'] }} from target
                                @elseif ($goal)
                                    Maintain / track goals do not use a percentage-complete indicator.
                                @else
                                    Set an optional target to see your progress after every entry.
                                @endif
                            </span>
                            @if ($goal && ($summary['progress']['meaningful'] ?? false))
                                <span class="yk-wj-goal-strip-bar" role="img" aria-label="{{ $progressPercent }} percent toward target"><i style="width: {{ $progressPercent }}%"></i></span>
                            @endif
                        </div>
                        <a href="#wj-goal">{{ $goal ? 'Edit goal' : 'Set a goal' }}</a>
                    </section>
                @endif

                <section id="wj-goal" class="yk-wj-ref-card yk-wj-goal-form-card" aria-labelledby="wj-goal-heading">
                    <details class="yk-wj__details" @if ($errors->has('starting_weight') || old('direction')) open @endif>
                        <summary class="yk-wj-goal-summary" id="wj-goal-heading">
                            <span>Weight goal</span>
                            <small>(optional)</small>
                            <strong>{{ $goal ? 'Edit goal' : 'Set a goal' }}</strong>
                        </summary>
                        <form method="post" action="{{ route('tools.weight-journey.goal.store') }}" class="yk-wj__goal-form" data-wj-submit-once>
                            @csrf
                            <fieldset class="yk-wj__field">
                                <legend>What would you like to do?</legend>
                                <div class="yk-wj__direction-grid" role="radiogroup" aria-label="Goal direction">
                                    @foreach ($directions as $key => $label)
                                        <label class="yk-wj__direction-card">
                                            <input type="radio" name="direction" value="{{ $key }}" @checked(old('direction', $goal->direction ?? 'track') === $key) required>
                                            <span>{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <fieldset class="yk-wj__field">
                                <legend>Unit</legend>
                                <div class="yk-wj__units" role="radiogroup" aria-label="Display unit">
                                    <label><input type="radio" name="display_unit" value="kg" @checked(old('display_unit', $goal->display_unit ?? $unit) === 'kg')> kg</label>
                                    <label><input type="radio" name="display_unit" value="lb" @checked(old('display_unit', $goal->display_unit ?? $unit) === 'lb')> lb</label>
                                </div>
                            </fieldset>
                            <div class="yk-wj__log-grid">
                                <div class="yk-wj__field">
                                    <label for="start-w">Starting weight</label>
                                    <input id="start-w" type="number" name="starting_weight" step="0.1" min="0" inputmode="decimal" value="{{ old('starting_weight', $goal ? ($unit === 'lb' ? $svc->kgToLb((string) $goal->starting_weight_kg) : $goal->starting_weight_kg) : ($summary['latest'] ? ($unit === 'lb' ? $svc->kgToLb((string) $summary['latest']) : $summary['latest']) : '')) }}" required>
                                </div>
                                <div class="yk-wj__field">
                                    <label for="target-w">Target weight</label>
                                    <input id="target-w" type="number" name="target_weight" step="0.1" min="0" inputmode="decimal" value="{{ old('target_weight', $goal && $goal->target_weight_kg ? ($unit === 'lb' ? $svc->kgToLb((string) $goal->target_weight_kg) : $goal->target_weight_kg) : '') }}">
                                    <p class="yk-wj__note yk-wj__note--tight">Required for lose/gain. Leave blank for track-only.</p>
                                </div>
                                <div class="yk-wj__field">
                                    <label for="target-d">Target date <span class="yk-wj__optional">(optional)</span></label>
                                    <input id="target-d" type="date" name="target_date" value="{{ old('target_date', optional($goal->target_date ?? null)?->format('Y-m-d')) }}">
                                </div>
                            </div>
                            <div class="yk-wj__actions">
                                <button class="yk-wj__btn" type="submit">Save goal</button>
                            </div>
                        </form>
                        @if ($goal)
                            <form method="post" action="{{ route('tools.weight-journey.goal.archive') }}" class="yk-wj-archive-form" onsubmit="return confirm('Archive the active goal?');" data-wj-submit-once>
                                @csrf
                                <button class="yk-wj__btn-secondary" type="submit">Archive active goal</button>
                            </form>
                        @endif
                    </details>
                </section>
            </div>

            <div class="yk-wj-dashboard-side">
                <section id="wj-summary" class="yk-wj-ref-insights" aria-label="Weight summary">
                    @if (empty($chart['points']))
                        <div id="wj-chart" class="yk-wj-ref-card yk-wj-guest-progress yk-wj-empty-progress" role="status">
                            <svg viewBox="0 0 120 90" aria-hidden="true">
                                <path d="M8 70 C30 66 40 40 60 46 S90 30 112 18" fill="none" stroke="#f0c4d8" stroke-width="4" stroke-linecap="round" stroke-dasharray="6 8"></path>
                                <circle cx="8" cy="70" r="7" fill="#a3175a"></circle>
                            </svg>
                            <h2>Your progress will show here</h2>
                            <p>Log a few days and you will see your trend, averages and where you are heading. No measurements in this period yet. Save your first weight to initialize this summary.</p>
                        </div>
                    @else
                        <div class="yk-wj-ref-stat">
                            <span>Starting</span>
                            <strong>{{ $summary['starting_label'] ?? '—' }}</strong>
                        </div>
                        <div class="yk-wj-ref-stat">
                            <span>Current</span>
                            <strong>{{ $summary['latest_label'] ?? '—' }}</strong>
                        </div>
                        <div class="yk-wj-ref-stat">
                            <span>Target</span>
                            <strong>{{ $summary['target_label'] ?? '—' }}</strong>
                        </div>
                        <div class="yk-wj-ref-stat">
                            <span>Net change</span>
                            <strong>{{ $summary['net_label'] ?? '—' }}</strong>
                        </div>
                    @endif
                </section>

                @if (! empty($chart['points']))
                    <section id="wj-chart" class="yk-wj-ref-card yk-wj-chart-card" aria-labelledby="wj-chart-heading">
                        <div class="yk-wj-ref-card-head">
                            <h2 id="wj-chart-heading">Your progress</h2>
                            <nav class="yk-wj__tabs" aria-label="Chart period">
                                @foreach ($periods as $key => $days)
                                    <a href="{{ route('tools.weight-journey', ['period' => $key]) }}#wj-chart" @class(['is-active' => $period === $key]) @if ($period === $key) aria-current="page" @endif>
                                        {{ ucfirst($key) }}
                                    </a>
                                @endforeach
                            </nav>
                        </div>
                        @include('frontend.sections.weight-journey.partials.chart', ['chart' => $chart])
                        @if ($latestChange)
                            <p class="yk-wj__change">Latest change vs previous log: <strong>{{ $latestChange['signed'] }}</strong></p>
                        @endif
                    </section>
                @endif

                <aside class="yk-wj-ref-cta">
                    <p>Want a plan that fits you?<span>Talk to a YuktiOne nutrition or fitness expert.</span></p>
                    <a href="https://yuktione.in/" target="_blank" rel="noopener">Book a session <span aria-hidden="true">→</span></a>
                </aside>
                <p class="yk-wj-ref-disclaimer">For personal tracking only, not medical advice. Your entries sync to your account.</p>
            </div>
        </div>

        <section id="wj-history" class="yk-wj-ref-card yk-wj-history-card" aria-labelledby="wj-history-heading">
            <div class="yk-wj-ref-card-head">
                <div>
                    <h2 id="wj-history-heading">Weight history</h2>
                    @if ($summary['starting_label'] && $summary['latest_label'])
                        <p class="yk-wj-ref-note">{{ $history->total() }} entries · total change <strong>{{ $summary['net_label'] }}</strong></p>
                    @endif
                </div>
            </div>
            @if ($history->isEmpty())
                <div class="yk-wj__empty" role="status">No measurements yet. Use the form above to save your first weight.</div>
            @else
                <ul class="yk-wj__list yk-wj__list--manage">
                    @foreach ($history as $index => $row)
                        @php
                            $local = $row->recorded_at->timezone($timezone);
                            $older = $history->get($index + 1);
                            $delta = $older
                                ? $svc->formatNetChange(
                                    bcsub((string) $row->weight_kg, (string) $older->weight_kg, 3),
                                    $unit
                                )
                                : null;
                        @endphp
                        <li>
                            <div class="yk-wj-history-entry">
                                <span class="yk-wj-history-date"><strong>{{ $local->format('d') }}</strong><small>{{ $local->format('D') }}</small></span>
                                <div>
                                    <strong class="yk-wj-history-weight">{{ $svc->formatWeight((string) $row->weight_kg, $unit) }}</strong>
                                    @if ($delta)
                                        <span class="yk-wj__delta">{{ $delta }}</span>
                                    @endif
                                    <div class="yk-wj__meta">{{ $local->format('d M Y, g:i A') }}</div>
                                </div>
                            </div>
                            <div class="yk-wj__entry-actions">
                                <details>
                                    <summary>Edit</summary>
                                    <form method="post" action="{{ route('tools.weight-journey.measurements.update', $row) }}" class="yk-wj__edit-form" data-wj-submit-once>
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="unit" value="{{ $unit }}">
                                        <label class="visually-hidden" for="edit-w-{{ $row->id }}">Weight</label>
                                        <input id="edit-w-{{ $row->id }}" type="number" name="weight" step="0.001" inputmode="decimal" value="{{ $unit === 'lb' ? $svc->kgToLb((string) $row->weight_kg) : $row->weight_kg }}" required>
                                        <label class="visually-hidden" for="edit-t-{{ $row->id }}">Time</label>
                                        <input id="edit-t-{{ $row->id }}" type="datetime-local" name="recorded_at" value="{{ $local->format('Y-m-d\TH:i') }}">
                                        <button class="yk-wj__btn" type="submit">Update</button>
                                    </form>
                                </details>
                                <form method="post" action="{{ route('tools.weight-journey.measurements.destroy', $row) }}" onsubmit="return confirm('Delete this measurement?');" data-wj-submit-once>
                                    @csrf
                                    @method('DELETE')
                                    <button class="yk-wj__btn-secondary" type="submit">Delete</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($history->hasPages())
                    <nav class="yk-wj__pages" aria-label="Measurement pages">
                        @if ($history->previousPageUrl())
                            <a class="yk-wj__btn-secondary" href="{{ $history->previousPageUrl() }}#wj-history">Newer</a>
                        @endif
                        <span>Page {{ $history->currentPage() }} of {{ $history->lastPage() }}</span>
                        @if ($history->nextPageUrl())
                            <a class="yk-wj__btn-secondary" href="{{ $history->nextPageUrl() }}#wj-history">Older</a>
                        @endif
                    </nav>
                @endif
            @endif
        </section>
    </div>
</main>
@endsection
