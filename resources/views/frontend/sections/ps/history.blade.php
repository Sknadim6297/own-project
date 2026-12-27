@extends('layouts.layout')

@section('title', $tool['name'].' History | YuktiOne')
@section('meta_description', 'Private history of saved '.$tool['name'].' results.')
@section('body_class', 'yk-ps-body')

@section('content')
@php
    $isMindfulness = $toolKey === 'daily-mindfulness-calm';
@endphp
<main class="yk-ps yk-tools-ds{{ $isMindfulness ? ' yk-tool-shell yk-ps--mindfulness-calm' : '' }}" data-yk-tools-ds data-yk-ps @if ($isMindfulness) data-yk-tool-shell="1" @endif>
    <div class="yk-ps__wrap">
        @if ($isMindfulness)
            @include('frontend.sections.partials.tool-compact-header', [
                'title' => $tool['name'],
                'titleId' => 'ps-history-heading',
                'eyebrow' => 'Private history',
                'icon' => 'leaf',
                'lead' => 'Only you can see these saved practices on your YuktiOne account.',
                'crumbs' => [],
                'showBack' => true,
                'showHeroIcon' => false,
                'twoTone' => true,
            ])
            <div class="yk-tool-shell__sheet">
        @else
            @include('frontend.sections.partials.tool-back-to-tools')
            <nav class="yk-ps__crumb" aria-label="Breadcrumb"><a href="{{ route('tools.ps') }}">{{ $tool['category_label'] }}</a> <span aria-hidden="true">/</span> <span aria-current="page">{{ $tool['name'] }} history</span></nav>

            <header class="yk-ps__head yk-ps__head--history" aria-labelledby="ps-history-heading">
                <span class="yk-ps__tool-icon yk-ps__tool-icon--{{ $tool['category'] }} yk-ps__tool-icon--lg">@include('frontend.sections.ps.partials.icon', ['name' => 'history', 'size' => 28])</span>
                <div class="yk-ps__head-copy">
                    <p class="yk-ps__badge">@include('frontend.sections.ps.partials.icon', ['name' => 'lock', 'size' => 14]) Private history</p>
                    <h1 id="ps-history-heading">{{ $tool['name'] }} history</h1>
                    <p class="yk-ps__lead">Only you can see these saved results on your YuktiOne account.</p>
                </div>
                <a class="yk-ps__btn yk-ps__head-cta" href="{{ route($tool['route']) }}">@include('frontend.sections.ps.partials.icon', ['name' => 'plus', 'size' => 16]) New result</a>
            </header>
        @endif

        <section class="yk-ps__panel" aria-label="{{ $isMindfulness ? 'Saved practices' : 'Saved results' }}">
            @if ($isMindfulness)
                <div class="yk-ps__history-cta">
                    <a class="yk-ps__btn" href="{{ route($tool['route']) }}">New practice</a>
                </div>
            @endif
            @if (session('status'))
                <p class="yk-ps__status" role="status">@include('frontend.sections.ps.partials.icon', ['name' => 'sparkle', 'size' => 18]) <span>{{ session('status') }}</span></p>
            @endif
            @if ($errors->any())
                <p class="yk-ps__error" role="alert">@include('frontend.sections.ps.partials.icon', ['name' => 'alert', 'size' => 18]) <span>{{ $errors->first() }}</span></p>
            @endif

            @if ($items->isEmpty())
                <div class="yk-ps__empty" role="status">
                    <span class="yk-ps__empty-icon">@include('frontend.sections.ps.partials.icon', ['name' => $tool['glyph'] ?? 'sparkle', 'size' => 30])</span>
                    <p class="yk-ps__empty-title">No saved results yet</p>
                    <p>Complete {{ $tool['name'] }}, then save a result or draft to see it here.</p>
                    <a class="yk-ps__btn" href="{{ route($tool['route']) }}">Start now @include('frontend.sections.ps.partials.icon', ['name' => 'arrow', 'size' => 16])</a>
                </div>
            @else
                @if ($toolKey === 'parenting-stress-check' && ! empty($stressCalendar))
                    <section class="yk-ps__stress-cal" aria-label="Stress check calendar summary">
                        <header class="yk-ps__stress-cal-head">
                            <span class="yk-ps__stress-cal-icon" aria-hidden="true">
                                <svg viewBox="0 0 40 40" focusable="false"><rect x="6" y="8.5" width="28" height="25" rx="5"/><path d="M6 16h28M13.5 5.5v6M26.5 5.5v6"/><circle cx="14" cy="23" r="1.8"/><circle cx="20" cy="23" r="1.8"/><circle cx="26" cy="23" r="1.8"/><circle cx="14" cy="28.4" r="1.8"/></svg>
                            </span>
                            <div>
                                <h2>At a glance</h2>
                                <p>Saved checks on the calendar — same private record as Mood history.</p>
                            </div>
                        </header>
                        <dl class="yk-ps__stress-cal-stats">
                            <div><dt>Total</dt><dd>{{ $stressCalendar['total'] }}</dd></div>
                            <div><dt>Last 7 days</dt><dd>{{ $stressCalendar['week'] }}</dd></div>
                        </dl>
                        @foreach ($stressCalendar['months'] as $month)
                            <div class="yk-ps__stress-cal-month">
                                <h3>{{ $month['label'] }}</h3>
                                <div class="yk-ps__stress-cal-grid" role="grid" aria-label="{{ $month['label'] }}">
                                    @foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $dow)
                                        <span class="yk-ps__stress-cal-dow">{{ $dow }}</span>
                                    @endforeach
                                    @foreach ($month['cells'] as $cell)
                                        @if ($cell === null)
                                            <span class="yk-ps__stress-cal-day is-empty" aria-hidden="true"></span>
                                        @else
                                            <span class="yk-ps__stress-cal-day @if ($cell['level']) is-level-{{ $cell['level'] }} @endif @if ($cell['count'] > 0) is-marked @endif" title="{{ $cell['title'] }}">
                                                <b>{{ $cell['day'] }}</b>
                                                @if ($cell['count'] > 0)<i aria-hidden="true"></i>@endif
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        <ul class="yk-ps__stress-cal-legend" aria-label="Level colours">
                            <li class="is-level-low"><span></span>Low</li>
                            <li class="is-level-moderate"><span></span>Moderate</li>
                            <li class="is-level-high"><span></span>High</li>
                        </ul>
                    </section>
                @endif

                <ul class="yk-ps__history">
                    @foreach ($items as $item)
                        @if ($toolKey === 'parenting-stress-check')
                            @php
                                $outputs = is_array($item->outputs) ? $item->outputs : [];
                                $level = (string) ($outputs['level'] ?? '');
                                $levelKey = strtolower($level) ?: 'unknown';
                                $score = $outputs['score'] ?? null;
                                $careAreas = [];
                                foreach (($outputs['pressure_areas'] ?? []) as $area) {
                                    $label = trim((string) ($area['label'] ?? $area['area'] ?? ''));
                                    if ($label !== '') {
                                        $careAreas[] = $label;
                                    }
                                }
                                if ($careAreas === []) {
                                    foreach (($outputs['attention_areas'] ?? []) as $area) {
                                        $label = trim((string) ($area['area'] ?? ''));
                                        if ($label !== '') {
                                            $careAreas[] = $label;
                                        }
                                    }
                                }
                                $careAreas = array_values(array_unique($careAreas));
                            @endphp
                            <li class="yk-ps__history-card yk-ps__history-card--stress is-level-{{ $levelKey }}">
                                <div class="yk-ps__history-main">
                                    <div class="yk-ps__history-top">
                                        <div class="yk-ps__history-level-wrap">
                                            <span class="yk-ps__pill yk-ps__pill--{{ $levelKey }} @if ($levelKey === 'moderate') yk-ps__pill--emphasize @endif">{{ $level !== '' ? $level : 'Saved' }}</span>
                                            @if ($score !== null)
                                                <span class="yk-ps__history-score">{{ (int) $score }}/100</span>
                                            @endif
                                            @if ($item->is_draft)<span class="yk-ps__chip yk-ps__chip--draft">Draft</span>@endif
                                        </div>
                                        <time class="yk-ps__history-date" datetime="{{ optional($item->updated_at)->toIso8601String() }}">{{ optional($item->updated_at)->timezone($timezone)->format('d M Y, h:i A') }}</time>
                                    </div>
                                    <p class="yk-ps__history-summary">{{ \Illuminate\Support\Str::limit($item->summary, 140) }}</p>
                                    <div class="yk-ps__history-care">
                                        <p class="yk-ps__history-care-label">Areas needing more care</p>
                                        @if ($careAreas === [])
                                            <p class="yk-ps__history-care-empty">No standout pressure cluster on this check.</p>
                                        @else
                                            <ul class="yk-ps__history-care-list">
                                                @foreach ($careAreas as $care)
                                                    <li>{{ $care }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                </div>
                                <div class="yk-ps__actions yk-ps__actions--row">
                                    <a class="yk-ps__btn yk-ps__btn--sm" href="{{ route($tool['route'].'.history.show', $item) }}">View</a>
                                    <a class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost" href="{{ route($tool['route'].'.continue', $item) }}">Edit &amp; recalculate</a>
                                    <form method="post" action="{{ route($tool['route'].'.history.destroy', $item) }}" onsubmit="return confirm('Delete this saved result?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost yk-ps__btn--danger" aria-label="Delete saved result">@include('frontend.sections.ps.partials.icon', ['name' => 'trash', 'size' => 15]) Delete</button>
                                    </form>
                                </div>
                            </li>
                        @else
                            <li class="yk-ps__history-card">
                                <div class="yk-ps__history-main">
                                    <p class="yk-ps__history-title">{{ $item->title }} @if ($item->is_draft)<span class="yk-ps__chip yk-ps__chip--draft">Draft</span>@endif</p>
                                    <p class="yk-ps__history-summary">{{ \Illuminate\Support\Str::limit($item->summary, 120) }}</p>
                                    <p class="yk-ps__meta">@include('frontend.sections.ps.partials.icon', ['name' => 'clock', 'size' => 14]) Saved {{ optional($item->updated_at)->timezone($timezone)->format('d M Y, h:i A') }}</p>
                                </div>
                                <div class="yk-ps__actions yk-ps__actions--row">
                                    <a class="yk-ps__btn yk-ps__btn--sm" href="{{ route($tool['route'].'.history.show', $item) }}">View</a>
                                    <a class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost" href="{{ route($tool['route'].'.continue', $item) }}">Edit &amp; recalculate</a>
                                    <form method="post" action="{{ route($tool['route'].'.history.destroy', $item) }}" onsubmit="return confirm('Delete this saved result?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost yk-ps__btn--danger" aria-label="Delete saved result">@include('frontend.sections.ps.partials.icon', ['name' => 'trash', 'size' => 15]) Delete</button>
                                    </form>
                                </div>
                            </li>
                        @endif
                    @endforeach
                </ul>
                <div class="yk-pagination-wrap">
                    {{ $items->withQueryString()->links('pagination.yuktione', ['ariaLabel' => 'Saved results']) }}
                </div>
            @endif
        </section>
        @if ($isMindfulness)
            </div>
        @endif
    </div>
</main>
@endsection
