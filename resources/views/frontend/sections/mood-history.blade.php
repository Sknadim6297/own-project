@extends('layouts.layout')

@section('title', 'Mood history | YuktiOne')
@section('meta_description', 'A private record of the moments you checked in.')
@section('body_class', 'yk-mood-body')

@section('content')
<main class="yk-mood yk-history yk-tools-ds yk-mood--home yk-mood--log" data-yk-tools-ds data-yk-mood>
    <div class="yk-mood__decor" aria-hidden="true">
        <span class="yk-mood__glow yk-mood__glow--top"></span>
        <span class="yk-mood__glow yk-mood__glow--right"></span>
        <span class="yk-mood__glow yk-mood__glow--left"></span>
        <span class="yk-mood__glow yk-mood__glow--bottom-left"></span>
</div>
    <div class="yk-mood__wrap yk-mood__wrap--home">
        <a class="yk-mood__back" href="{{ route('tools.psychology') }}">
            <span aria-hidden="true">←</span> Psychology tools
        </a>

        <div class="yk-mood__pills yk-history__pills">
            <span class="yk-mood__pill yk-mood__pill--accent">Private to you</span>
            <span class="yk-mood__pill">Psychology &amp; Wellness
            </span>
        </div>

        <div class="yk-mood__layout yk-history__layout">
            <div class="yk-history__main">
                @include('frontend.sections.partials.emotion-face-defs')

                <section class="yk-mood__panel yk-mood__panel--select yk-history__panel" aria-labelledby="mood-history-heading">
                    <div class="yk-mood__heading">
                        <span class="yk-mood__heading-icon" aria-hidden="true">
                            <svg viewBox="0 0 40 40" focusable="false"><rect x="6" y="8.5" width="28" height="25" rx="5"/><path d="M6 16h28M13.5 5.5v6M26.5 5.5v6"/><circle cx="14" cy="23" r="1.8"/><circle cx="20" cy="23" r="1.8"/><circle cx="26" cy="23" r="1.8"/><circle cx="14" cy="28.4" r="1.8"/></svg>
                        </span>
                        <div>
                            <h1 id="mood-history-heading"><x-yuktione.two-tone text="Mood history" /></h1>
                            <p class="yk-mood__lead">A private record of the moments you checked in.</p>
                            @if ($total > 0)
                                <p class="yk-mood__hint">Newest first · {{ $total }} {{ \Illuminate\Support\Str::plural('check-in', $total) }} saved</p>
                            @endif
                        </div>
                    </div>

                    @if ($calendar)
                        <div class="yk-cal" id="mood-calendar">
                            <div class="yk-cal__main">
                                <div class="yk-cal__head">
                                    <h2 class="yk-cal__title">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 9.8h17M8 3v4M16 3v4"/><circle cx="8.5" cy="14" r="1"/><circle cx="12" cy="14" r="1"/><circle cx="15.5" cy="14" r="1"/></svg>
                                        Your Mood Calendar
                                    </h2>
                                    <form class="yk-cal__nav" method="get" action="{{ route('tools.psychology.mood.history') }}#mood-calendar">
                                        @if ($calendar['prev'])
                                            <a class="yk-cal__step" href="{{ route('tools.psychology.mood.history', ['month' => $calendar['prev']['value']]) }}#mood-calendar" aria-label="Previous month, {{ $calendar['prev']['label'] }}">
                                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m14.5 6.5-5.5 5.5 5.5 5.5"/></svg>
                                            </a>
                                        @else
                                            <span class="yk-cal__step is-disabled" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m14.5 6.5-5.5 5.5 5.5 5.5"/></svg></span>
                                        @endif
                                        <span class="yk-cal__select">
                                            <select name="month" aria-label="Choose month and year" onchange="this.form.submit()">
                                                @foreach ($calendar['options'] as $option)
                                                    <option value="{{ $option['value'] }}" @selected($option['value'] === $calendar['value'])>{{ $option['label'] }}</option>
                                                @endforeach
                                            </select>
                                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m7 10 5 5 5-5"/></svg>
                                        </span>
                                        <noscript><button class="yk-cal__go" type="submit">Go</button></noscript>
                                        @if ($calendar['next'])
                                            <a class="yk-cal__step" href="{{ route('tools.psychology.mood.history', ['month' => $calendar['next']['value']]) }}#mood-calendar" aria-label="Next month, {{ $calendar['next']['label'] }}">
                                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9.5 6.5 5.5 5.5-5.5 5.5"/></svg>
                                            </a>
                                        @else
                                            <span class="yk-cal__step is-disabled" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m9.5 6.5 5.5 5.5-5.5 5.5"/></svg></span>
                                        @endif
                                    </form>
                                </div>

                                <div class="yk-cal__grid" role="group" aria-label="{{ $calendar['label'] }} check-ins">
                                    @foreach ($calendar['weekdays'] as $weekday)
                                        <span class="yk-cal__weekday" aria-hidden="true">{{ $weekday }}</span>
                                    @endforeach
                                    @foreach ($calendar['weeks'] as $week)
                                        @foreach ($week as $cell)
                                            @if (!$cell['inMonth'])
                                                <span class="yk-cal__day is-outside" aria-hidden="true"><span class="yk-cal__num">{{ $cell['day'] }}</span></span>
                                            @else
                                                <a href="{{ route('tools.psychology.mood.history', ['date' => $cell['date']]) }}#mood-calendar"
                                                   class="yk-cal__day{{ $cell['mood'] ? ' is-mood-' . $cell['mood'] : '' }}{{ $cell['today'] ? ' is-today' : '' }}{{ $cell['selected'] ? ' is-selected' : '' }}"
                                                   aria-label="{{ $cell['label'] }}{{ $cell['today'] ? ', today' : '' }}, {{ $cell['count'] ? $cell['moodLabel'] . ', ' . $cell['count'] . ' ' . \Illuminate\Support\Str::plural('check-in', $cell['count']) : 'no check-in' }}"
                                                   @if ($cell['selected']) aria-current="date" @endif>
                                                    <span class="yk-cal__num">{{ $cell['day'] }}</span>
                                                    @if ($cell['mood'])
                                                        <span class="yk-cal__face" aria-hidden="true">@include('frontend.sections.partials.mood-face', ['mood' => $cell['mood']])</span>
                                                    @endif
                                                    @if ($cell['count'] > 1)
                                                        <span class="yk-cal__count" aria-hidden="true">{{ $cell['count'] }}</span>
                                                    @endif
                                                </a>
                                            @endif
                                        @endforeach
                                    @endforeach
                                </div>
                            </div>

                            <div class="yk-cal__legend">
                                <h3>Mood Legend</h3>
                                <ul>
                                    @foreach ($calendar['legend'] as $mood)
                                        <li><span class="yk-cal__legend-face" aria-hidden="true">@include('frontend.sections.partials.mood-face', ['mood' => $mood['key']])</span>{{ $mood['label'] }}</li>
                                    @endforeach
                                    <li><span class="yk-cal__legend-face is-empty" aria-hidden="true">–</span>No check-in</li>
                                </ul>
                            </div>
                        </div>
                    @endif

                    @if ($total > 0)
                        <div class="yk-history__entries-head">
                            @if ($selectedDate)
                                <h2>Mood entries for {{ $selectedDate['label'] }}</h2>
                                <span class="yk-history__entries-meta">
                                    {{ count($dayItems) }} {{ \Illuminate\Support\Str::plural('check-in', count($dayItems)) }}
                                    <a href="{{ route('tools.psychology.mood.history') }}">View all entries</a>
                                </span>
                            @else
                                <h2>All entries</h2>
                                <span class="yk-history__entries-meta">{{ $total }} {{ \Illuminate\Support\Str::plural('check-in', $total) }}</span>
                            @endif
                        </div>
                    @endif

                    @if ($total === 0)
                        <div class="yk-history__empty">
                            <img src="{{ asset('frontend/assets/img/' . rawurlencode('Cozy Lavender Portrait with Mug and Plant.png')) }}" alt="" width="1278" height="1230" decoding="async">
                            <h2>No check-ins yet</h2>
                            <p>When you finish a check-in, it will appear here.</p>
                            <a class="yk-mood__continue" href="{{ route('tools.psychology.mood') }}">Start a check-in <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4.5 12h14.5M13.6 6.4 19.2 12l-5.6 5.6"/></svg></a>
                        </div>
                    @elseif ($selectedDate && $dayItems === [])
                        <div class="yk-history__day-empty">
                            <p>No check-ins saved on this date.</p>
                            <a href="{{ route('tools.psychology.mood.history') }}">View all entries</a>
                        </div>
                    @else
                        <ol class="yk-history__list">
                            @foreach ($selectedDate ? $dayItems : $items as $item)
                                <li class="yk-history__card is-mood-{{ $item['moodKey'] }}">
                                    <span class="yk-history__face" aria-hidden="true">@include('frontend.sections.partials.mood-face', ['mood' => $item['moodKey']])</span>
                                    <div class="yk-history__body">
                                        <div class="yk-history__top">
                                            <h2>{{ $item['mood'] }}</h2>
                                            <time datetime="{{ $item['datetime'] }}">
                                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.6V12l3 2"/></svg>
                                                {{ $item['when'] }}
                                            </time>
                                        </div>
                                        @if ($item['emotions'] === [])
                                            <p class="yk-history__muted">No emotions selected.</p>
                                        @else
                                            <ul class="yk-history__chips">
                                                @foreach ($item['emotions'] as $emotion)
                                                    <li class="yk-history__chip is-{{ $emotion['tone'] }}">
                                                        <span class="yk-history__chip-face" aria-hidden="true">@include('frontend.sections.partials.emotion-face', ['key' => $emotion['key']])</span>
                                                        {{ $emotion['label'] }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                        @if (filled($item['reflection']))
                                            <p class="yk-history__note">{{ $item['reflection'] }}</p>
                                        @else
                                            <p class="yk-history__muted">No reflection added.</p>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>

                        @if ($entries)
                            <div class="yk-pagination-wrap">
                                {{ $entries->withQueryString()->links('pagination.yuktione', ['ariaLabel' => 'Mood history pages']) }}
                            </div>
                        @endif
                    @endif
                </section>

                <nav class="yk-complete__links" aria-label="More tools">
                    <a class="yk-complete__explore" href="{{ route('tools.psychology') }}">Psychology Home <span aria-hidden="true">→</span></a>
                    @include('frontend.sections.partials.tool-back-to-tools', ['class' => 'yk-complete__back'])
                </nav>
            </div>

            <aside class="yk-mood__aside" aria-label="Your check-ins at a glance">
                @if ($stats)
                    <section class="yk-mood__side-card yk-history__stats">
                        <header class="yk-mood__side-head">
                            <span class="yk-mood__side-icon" aria-hidden="true">
                                <svg viewBox="0 0 28 28"><rect x="5" y="14" width="4.4" height="8.5" rx="1.2"/><rect x="11.8" y="9.5" width="4.4" height="13" rx="1.2"/><rect x="18.6" y="5.5" width="4.4" height="17" rx="1.2"/></svg>
                            </span>
                            <div>
                                <h2><x-yuktione.two-tone text="At a glance" /></h2>
                                <p class="yk-mood__side-lead">Based on all your saved check-ins.</p>
                            </div>
                        </header>

                        <dl class="yk-history__numbers">
                            <div>
                                <dt>Total</dt>
                                <dd>{{ $stats['total'] }}</dd>
                            </div>
                            <div>
                                <dt>Last 7 days</dt>
                                <dd>{{ $stats['week'] }}</dd>
                            </div>
                        </dl>

                        @if ($stats['top'])
                            <div class="yk-history__top-mood">
                                <span class="yk-history__top-face" aria-hidden="true">@include('frontend.sections.partials.mood-face', ['mood' => $stats['top']['key']])</span>
                                <span>
                                    <small>Most frequent mood</small>
                                    <strong>{{ $stats['top']['label'] }}</strong>
                                </span>
                                <span class="yk-history__top-count">{{ $stats['top']['count'] }}×</span>
                            </div>
                        @endif

                        @if ($stats['mix'] !== [])
                            <div class="yk-history__mix">
                                <p class="yk-history__mix-title">Mood mix</p>
                                <div class="yk-history__mix-bar" role="img" aria-label="Mood mix: @foreach ($stats['mix'] as $part){{ $part['label'] }} {{ $part['count'] }}{{ $loop->last ? '' : ', ' }}@endforeach">
                                    @foreach ($stats['mix'] as $part)
                                        <span class="is-mood-{{ $part['key'] }}" style="flex-grow: {{ $part['count'] }}"></span>
                                    @endforeach
                                </div>
                                <ul class="yk-history__legend">
                                    @foreach ($stats['mix'] as $part)
                                        <li class="is-mood-{{ $part['key'] }}"><span aria-hidden="true"></span>{{ $part['label'] }} <b>{{ $part['count'] }}</b></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>
                @endif

                <section class="yk-mood__side-card yk-history__cta">
                    <span class="yk-mood__side-icon" aria-hidden="true">
                        <svg viewBox="0 0 28 28"><path d="M14 23.4s-8.6-5.1-8.6-11.4a4.6 4.6 0 0 1 8.6-2.4 4.6 4.6 0 0 1 8.6 2.4c0 6.3-8.6 11.4-8.6 11.4Z"/></svg>
                    </span>
                    <h2><x-yuktione.two-tone text="How are you feeling today?" /></h2>
                    <p class="yk-mood__side-lead">Pick a mood, name your emotions and add a note if you like.</p>
                    <a class="yk-mood__continue" href="{{ route('tools.psychology.mood') }}">New check-in <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4.5 12h14.5M13.6 6.4 19.2 12l-5.6 5.6"/></svg></a>
                </section>
            </aside>
        </div>
    </div>
</main>
@endsection
