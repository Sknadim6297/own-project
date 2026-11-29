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
@endphp
<main class="yk-wj yk-tools-ds" data-yk-tools-ds data-yk-wj data-wj-tz="{{ $timezone }}">
    <div class="yk-wj__wrap yk-wj__wrap--wide">
        @include('frontend.sections.partials.tool-back-to-tools')

        {{-- A. Compact header --}}
        <section class="yk-wj__card" aria-labelledby="wj-journey-heading">
            <p class="yk-wj__badge">Weight Tracker · {{ $timezone }}</p>
            <h1 id="wj-journey-heading">Weight Tracker</h1>
            <p class="yk-wj__lead">Log your weight, review progress and optional goals in one place. Personal tracking only—not judgment.</p>

            @if ($status)
                <p class="yk-wj__ok" role="status">{{ $status }}</p>
            @endif
            @if ($errors->any())
                <p class="yk-wj__error" role="alert" id="wj-page-error">{{ $errors->first() }}</p>
            @endif

            {{-- B. Log your weight (first for first-timers) --}}
            <div id="wj-log" class="yk-wj__panel @if ($isFirstTimer) yk-wj__panel--priority @endif">
                <h2 class="yk-wj__section-title">{{ $isFirstTimer ? 'Log your first weight' : 'Log your weight' }}</h2>
                <p class="yk-wj__note">Date and time are filled automatically for {{ $timezone }}. You can adjust if needed.</p>

                <form method="post" action="{{ route('tools.weight-journey.measurements.store') }}" class="yk-wj__log-form" data-wj-submit-once data-wj-log-form @if ($errors->has('weight')) aria-describedby="wj-page-error" @endif>
                    @csrf
                    <div class="yk-wj__log-grid">
                        <fieldset class="yk-wj__field">
                            <legend>Unit</legend>
                            <div class="yk-wj__units" role="radiogroup" aria-label="Weight unit">
                                <label><input type="radio" name="unit" value="kg" @checked(old('unit', $unit) === 'kg')> kg</label>
                                <label><input type="radio" name="unit" value="lb" @checked(old('unit', $unit) === 'lb')> lb</label>
                            </div>
                        </fieldset>
                        <div class="yk-wj__field">
                            <label for="weight">Current weight</label>
                            <input id="weight" type="number" name="weight" step="0.001" min="0" inputmode="decimal" value="{{ old('weight') }}" required placeholder="e.g. 70.5" autocomplete="off" @if ($errors->has('weight')) aria-invalid="true" @endif>
                        </div>
                        <div class="yk-wj__field">
                            <label for="recorded">Date and time</label>
                            <input id="recorded" type="datetime-local" name="recorded_at" value="{{ $recordedDefault }}" data-wj-recorded required>
                            <p class="yk-wj__note yk-wj__note--tight" data-wj-recorded-label>Local time: {{ $readableNow }}</p>
                        </div>
                    </div>
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div class="yk-wj__actions" style="margin-top:0.35rem;">
                        <button class="yk-wj__btn" type="submit">Save weight</button>
                    </div>
                </form>
            </div>

            {{-- C. Summary --}}
            <div id="wj-summary" class="yk-wj__panel">
                <h2 class="yk-wj__section-title">Weight summary</h2>
                @if (! $summary['latest_label'] && ! $summary['starting_label'] && ! $summary['goal_starting_label'])
                    <div class="yk-wj__empty" role="status">Save your first weight to initialize this summary.</div>
                @else
                    <div class="yk-wj__stats yk-wj__stats--4" aria-label="Journey summary">
                        <div>
                            <strong>{{ $summary['starting_label'] ?? '—' }}</strong>
                            <span>Starting</span>
                        </div>
                        <div>
                            <strong>{{ $summary['latest_label'] ?? '—' }}</strong>
                            <span>Current</span>
                        </div>
                        <div>
                            <strong>{{ $summary['target_label'] ?? '—' }}</strong>
                            <span>Target</span>
                        </div>
                        <div>
                            <strong>{{ $summary['net_label'] ?? '—' }}</strong>
                            <span>Net change</span>
                        </div>
                    </div>
                    @if ($latestChange)
                        <p class="yk-wj__change">Latest change vs previous log: <strong>{{ $latestChange['signed'] }}</strong></p>
                    @endif
                @endif
            </div>

            {{-- D. Goal --}}
            <div id="wj-goal" class="yk-wj__panel">
                <h2 class="yk-wj__section-title">Weight goal <span class="yk-wj__optional">(optional)</span></h2>
                @if ($goal)
                    <div class="yk-wj__goal-panel">
                        <div class="yk-wj__goal-meta">
                            <span class="yk-wj__pill">{{ $directionLabel }}</span>
                            @if ($summary['distance_label'] !== null)
                                <span class="yk-wj__meta">From target {{ $summary['distance_label'] }}</span>
                            @endif
                        </div>
                        @if (($summary['progress']['meaningful'] ?? false) && isset($summary['progress']['percent']))
                            <div class="yk-wj__progress-bar" role="img" aria-label="{{ $summary['progress']['percent'] }} percent of directional distance toward target">
                                <span style="width: {{ $summary['progress']['percent'] }}%"></span>
                            </div>
                            <p class="yk-wj__note" style="margin:0.45rem 0 0;">{{ $summary['progress']['percent'] }}% of distance toward target (geometric only).</p>
                        @elseif (in_array($summary['progress']['reason'] ?? null, ['maintain', 'track'], true))
                            <p class="yk-wj__note" style="margin:0.35rem 0 0;">Maintain / track goals do not use a percentage-complete indicator.</p>
                        @endif
                    </div>
                @else
                    <p class="yk-wj__note">No active goal. Logging works without one.</p>
                @endif

                <details class="yk-wj__details" @if ($errors->has('starting_weight') || old('direction')) open @endif>
                    <summary>{{ $goal ? 'Edit goal' : 'Set a goal' }}</summary>
                    <form method="post" action="{{ route('tools.weight-journey.goal.store') }}" class="yk-wj__goal-form" data-wj-submit-once>
                        @csrf
                        <fieldset class="yk-wj__field">
                            <legend>Direction</legend>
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
                                <input id="start-w" type="number" name="starting_weight" step="0.001" min="0" inputmode="decimal" value="{{ old('starting_weight', $goal->starting_weight_kg ?? ($summary['latest'] ?? '')) }}" required>
                            </div>
                            <div class="yk-wj__field">
                                <label for="target-w">Target weight</label>
                                <input id="target-w" type="number" name="target_weight" step="0.001" min="0" inputmode="decimal" value="{{ old('target_weight', $goal->target_weight_kg ?? '') }}">
                                <p class="yk-wj__note yk-wj__note--tight">Required for lose/gain. Leave blank for track-only.</p>
                            </div>
                            <div class="yk-wj__field">
                                <label for="target-d">Target date (optional)</label>
                                <input id="target-d" type="date" name="target_date" value="{{ old('target_date', optional($goal->target_date ?? null)?->format('Y-m-d')) }}">
                            </div>
                        </div>
                        <div class="yk-wj__actions">
                            <button class="yk-wj__btn" type="submit">Save goal</button>
                        </div>
                    </form>
                    @if ($goal)
                        <form method="post" action="{{ route('tools.weight-journey.goal.archive') }}" style="margin-top:0.75rem;" onsubmit="return confirm('Archive the active goal?');" data-wj-submit-once>
                            @csrf
                            <button class="yk-wj__btn-secondary" type="submit">Archive active goal</button>
                        </form>
                    @endif
                </details>
            </div>

            {{-- E. Chart --}}
            <div id="wj-chart" class="yk-wj__panel">
                <div class="yk-wj__chart-head">
                    <h2 class="yk-wj__section-title">Progress chart</h2>
                </div>
                <nav class="yk-wj__tabs" aria-label="Chart period">
                    @foreach ($periods as $key => $days)
                        <a href="{{ route('tools.weight-journey', ['period' => $key]) }}#wj-chart" @class(['is-active' => $period === $key]) @if ($period === $key) aria-current="page" @endif>
                            {{ ucfirst($key) }}
                        </a>
                    @endforeach
                </nav>
                @include('frontend.sections.weight-journey.partials.chart', ['chart' => $chart])
            </div>

            {{-- F. History --}}
            <div id="wj-history" class="yk-wj__panel">
                <h2 class="yk-wj__section-title">Weight history</h2>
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
                                <div>
                                    <strong>{{ $svc->formatWeight((string) $row->weight_kg, $unit) }}</strong>
                                    @if ($delta)
                                        <span class="yk-wj__delta">{{ $delta }}</span>
                                    @endif
                                    <div class="yk-wj__meta">{{ $local->format('d M Y, g:i A') }}</div>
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
            </div>
        </section>
    </div>
</main>
@endsection
