@extends('layouts.layout')

@section('title', 'Water Intake Tracker | YuktiOne')
@section('meta_description', 'Set a daily water goal, log intake, and review history on one page.')
@section('body_class', 'yk-water-body')

@section('content')
@php
    $ringPct = (int) ($dash['visual_percent'] ?? min(100, max(0, (int) ($dash['percent'] ?? 0))));
    $radius = 54;
    $circ = 2 * M_PI * $radius;
    $offset = $circ * (1 - ($ringPct / 100));
    $reached = ($dash['goal_status'] ?? '') === 'goal_reached';
    $statusLabels = [
        'no_goal' => 'No goal set',
        'no_intake' => 'No intake recorded',
        'in_progress' => 'In progress',
        'goal_reached' => 'Daily goal reached',
        'goal_not_recorded' => 'Goal for this date was not recorded',
    ];
    $goalStatusLabel = $statusLabels[$dash['goal_status'] ?? 'no_goal'] ?? 'No goal set';
    $settings = $dash['settings'] ?? null;
@endphp
<main class="yk-water yk-tools-ds" data-yk-tools-ds data-yk-water data-wi-date="{{ $dash['date'] }}" data-wi-tz="{{ $timezone }}" @if ($isToday) data-wi-is-today="1" @endif>
    <div class="yk-water__wrap yk-water__wrap--wide">
        @include('frontend.sections.partials.tool-back-to-tools')
        <section class="yk-water__card" aria-labelledby="water-dash-heading">
            <p class="yk-water__badge">Water Intake · {{ $timezone }}</p>
            <h1 id="water-dash-heading">Water Intake Tracker</h1>
            <p class="yk-water__lead">Daily goal, then log water, then history and summary—personal tracking only, not medical advice.</p>

            @if ($status)
                <p class="yk-water__ok" role="status">{{ $status }}</p>
            @endif
            @if ($errors->any())
                <p class="yk-water__error" role="alert" id="wi-page-error">{{ $errors->first() }}</p>
            @endif

            {{-- 1. Daily Water Goal --}}
            <div id="wi-goal" class="yk-water__panel @if ($isFirstTimer) yk-water__panel--priority @endif">
                <h2 class="yk-water__section-title">Daily water goal</h2>
                <p class="yk-water__note">Your personal daily target in millilitres. Convenience presets only—not a medical recommendation.</p>

                @if ($dash['has_goal'] && ! $errors->has('daily_goal_ml') && ! old('daily_goal_ml'))
                    <div class="yk-water__goal-current" aria-label="Current daily goal">
                        <strong>{{ $dash['goal_label'] }}</strong>
                        <span>Current goal · {{ strtoupper($dash['display_unit']) }}</span>
                    </div>
                    <details class="yk-water__details" @if ($errors->has('daily_goal_ml')) open @endif>
                        <summary>Edit goal</summary>
                        @include('frontend.sections.water-intake.partials.goal-form', [
                            'settings' => $settings,
                            'goalMin' => $goalMin,
                            'goalMax' => $goalMax,
                            'goalPresets' => $goalPresets,
                            'submitLabel' => 'Save goal',
                        ])
                    </details>
                @else
                    @include('frontend.sections.water-intake.partials.goal-form', [
                        'settings' => $settings,
                        'goalMin' => $goalMin,
                        'goalMax' => $goalMax,
                        'goalPresets' => $goalPresets,
                        'submitLabel' => 'Save goal',
                    ])
                @endif
            </div>

            {{-- 2. Log Water Intake --}}
            <div id="wi-log" class="yk-water__panel">
                <h2 class="yk-water__section-title">Log water intake</h2>
                @if (! $dash['has_goal'])
                    <div class="yk-water__empty" role="status">Save a daily goal above to enable water logging.</div>
                @else
                    <p class="yk-water__note">
                        {{ $isToday ? 'Today' : $dash['date'] }}
                        · {{ $dash['total_label'] }} of {{ $dash['goal_label'] }}
                        · {{ $reached ? 'Remaining 0 ml' : 'Remaining '.$dash['remaining_label'] }}
                    </p>

                    <div
                        class="yk-water__progress {{ $reached ? 'is-reached' : '' }}"
                        role="img"
                        aria-label="{{ $dash['total_label'] }} of {{ $dash['goal_label'] }}, {{ $dash['percent'] }} percent"
                    >
                        <svg viewBox="0 0 140 140" aria-hidden="true">
                            <circle class="yk-water__ring-track" cx="70" cy="70" r="{{ $radius }}" fill="none" stroke-width="12"></circle>
                            <circle
                                class="yk-water__ring-fill"
                                cx="70" cy="70" r="{{ $radius }}"
                                fill="none"
                                stroke-width="12"
                                stroke-linecap="round"
                                stroke-dasharray="{{ number_format($circ, 4, '.', '') }}"
                                stroke-dashoffset="{{ number_format($offset, 4, '.', '') }}"
                                transform="rotate(-90 70 70)"
                            ></circle>
                        </svg>
                        <div class="yk-water__progress-center">
                            <strong>{{ $dash['percent'] }}%</strong>
                            <span>{{ $dash['total_label'] }}</span>
                            <span class="yk-water__progress-goal">of {{ $dash['goal_label'] }}</span>
                        </div>
                    </div>
                    @if ($reached)
                        <p class="yk-water__note yk-water__note--tight" role="status">Daily goal reached.</p>
                    @endif

                    <h3 class="yk-water__subhead">Quick add</h3>
                    <div class="yk-water__quick" data-water-quick>
                        @foreach ($dash['quick_adds'] as $preset)
                            <form method="post" action="{{ route('tools.water-intake.store') }}" data-water-submit-once>
                                @csrf
                                <input type="hidden" name="amount_ml" value="{{ $preset['ml'] }}">
                                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <button type="submit" class="yk-water__quick-card">
                                    <span class="yk-water__quick-emoji" aria-hidden="true"><x-yk-icon :name="$preset['icon'] ?? 'droplet'" class="yk-icon--md" :decorative="true" /></span>
                                    <span class="yk-water__quick-label">{{ $preset['label'] }}</span>
                                    <span class="yk-water__quick-amt">+{{ number_format($preset['ml']) }} ml</span>
                                </button>
                            </form>
                        @endforeach
                    </div>

                    <details class="yk-water__manual" @if ($errors->has('amount_ml')) open @endif>
                        <summary>Custom amount</summary>
                        <form method="post" action="{{ route('tools.water-intake.store') }}" class="yk-water__manual-form" data-water-submit-once>
                            @csrf
                            <div class="yk-water__manual-row">
                                <div class="yk-water__field">
                                    <label for="custom-ml">Amount (ml)</label>
                                    <input id="custom-ml" type="number" name="amount_ml" min="1" max="5000" step="1" inputmode="numeric" required placeholder="e.g. 200" value="{{ old('amount_ml') }}">
                                </div>
                            </div>
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <button class="yk-water__btn" type="submit">Add water</button>
                        </form>
                    </details>
                @endif
            </div>

            {{-- 3. History --}}
            <div id="wi-history" class="yk-water__panel">
                <div class="yk-water__logs-head">
                    <h2 class="yk-water__section-title">{{ $isToday ? "Today's intake history" : 'Intake history' }}</h2>
                    <div class="yk-water__day-nav" aria-label="Select day">
                        <a class="yk-water__text-link" href="{{ route('tools.water-intake', ['date' => $prevDate]) }}#wi-history">Previous day</a>
                        @unless ($isToday)
                            <a class="yk-water__text-link" href="{{ route('tools.water-intake', ['date' => $nextDate]) }}#wi-history">Next day</a>
                            <a class="yk-water__text-link" href="{{ route('tools.water-intake') }}#wi-history">Today</a>
                        @endunless
                    </div>
                </div>
                <p class="yk-water__note yk-water__note--tight">{{ $dash['date'] }} · Asia/Kolkata</p>

                @if ($entries->isEmpty())
                    <div class="yk-water__empty" role="status">
                        @if ($isToday)
                            No entries yet today. Use quick add or a custom amount above.
                        @else
                            No entries logged for this day. Empty means no saved logs—not proof that nothing was drunk.
                        @endif
                    </div>
                @else
                    <ul class="yk-water__list yk-water__list--manage">
                        @foreach ($entries->sortByDesc(fn ($e) => [$e->consumed_at->timestamp, $e->id]) as $entry)
                            @php $local = $entry->consumed_at->timezone($timezone); @endphp
                            <li>
                                <div>
                                    <strong>{{ number_format($entry->amount_ml) }} ml</strong>
                                    <div class="yk-water__meta">{{ $local->format('g:i A') }}</div>
                                </div>
                                <div class="yk-water__entry-actions">
                                    <details>
                                        <summary>Edit</summary>
                                        <form method="post" action="{{ route('tools.water-intake.entries.update', $entry) }}" class="yk-water__edit-form" data-water-submit-once>
                                            @csrf
                                            @method('PUT')
                                            <label class="visually-hidden" for="edit-{{ $entry->id }}">Amount ml</label>
                                            <input id="edit-{{ $entry->id }}" type="number" name="amount_ml" min="1" max="5000" value="{{ $entry->amount_ml }}" required>
                                            <label class="visually-hidden" for="edit-time-{{ $entry->id }}">Time</label>
                                            <input id="edit-time-{{ $entry->id }}" type="datetime-local" name="consumed_at" value="{{ $local->format('Y-m-d\TH:i') }}">
                                            <button class="yk-water__btn" type="submit">Save</button>
                                        </form>
                                    </details>
                                    <form method="post" action="{{ route('tools.water-intake.entries.destroy', $entry) }}" onsubmit="return confirm('Delete this entry?');" data-water-submit-once>
                                        @csrf
                                        @method('DELETE')
                                        <button class="yk-water__btn-secondary" type="submit">Delete</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($dash['has_goal'] && count($week) > 0)
                    <div id="wi-week" class="yk-water__week-block">
                        <h3 class="yk-water__subhead">Previous days (7-day view)</h3>
                        <p class="yk-water__note yk-water__note--tight">Bars use each day’s recorded goal. Days before the first saved goal are not given an assumed target. Days without logs stay empty.</p>
                        <div class="yk-water__bars" role="img" aria-label="Seven day water intake">
                            @foreach ($week as $day)
                                @php
                                    $h = $weekMax > 0 ? max(4, (int) round(($day['total_ml'] / $weekMax) * 140)) : 4;
                                    if (! $day['has_entries']) {
                                        $h = 4;
                                    }
                                @endphp
                                <a
                                    class="yk-water__bar {{ $day['is_today'] ? 'is-today' : '' }} {{ $day['has_entries'] ? '' : 'is-empty' }}"
                                    href="{{ route('tools.water-intake', ['date' => $day['date']]) }}#wi-history"
                                    title="{{ $day['date'] }}: {{ number_format($day['total_ml']) }} ml / {{ $day['goal_ml'] === null ? 'goal not recorded' : 'goal '.number_format($day['goal_ml']).' ml' }}"
                                >
                                    <span class="yk-water__bar-fill" style="height: {{ $h }}px"></span>
                                    <small>{{ $day['label'] }}</small>
                                    <small>{{ $day['has_entries'] ? number_format($day['total_ml']) : '—' }}</small>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- 4. Daily Summary --}}
            <div id="wi-summary" class="yk-water__panel">
                <h2 class="yk-water__section-title">Daily summary</h2>
                @if (! $dash['has_goal'])
                    <div class="yk-water__empty" role="status">Set a daily goal to see summary metrics.</div>
                @else
                    <div class="yk-water__stats yk-water__stats--summary" aria-label="Daily summary">
                        <div>
                            <strong>{{ $dash['date'] }}</strong>
                            <span>Date</span>
                        </div>
                        <div>
                            <strong>{{ $dash['goal_label'] }}</strong>
                            <span>Daily goal</span>
                        </div>
                        <div>
                            <strong>{{ $dash['total_label'] }}</strong>
                            <span>Consumed</span>
                        </div>
                        <div>
                            <strong>{{ $dash['remaining_label'] }}</strong>
                            <span>Remaining</span>
                        </div>
                        <div>
                            <strong>{{ $dash['percent'] }}%</strong>
                            <span>Progress</span>
                        </div>
                        <div>
                            <strong>{{ (int) $dash['entry_count'] }}</strong>
                            <span>Entries</span>
                        </div>
                        <div>
                            <strong>{{ $goalStatusLabel }}</strong>
                            <span>Status</span>
                        </div>
                    </div>
                    @if ($reached && $dash['percent'] > 100)
                        <p class="yk-water__note">Actual progress {{ $dash['percent'] }}%. Visual ring is capped at 100%. Extra logged water is kept in history.</p>
                    @endif
                @endif
            </div>
        </section>
    </div>
</main>
@endsection
