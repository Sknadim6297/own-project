@extends('layouts.layout')

@section('title', $tool['name'].' Results | YuktiOne')
@section('meta_description', $tool['description'])
@section('body_class', 'yk-ps-body')

@section('content')
@php
    $isStressCheck = $toolKey === 'parenting-stress-check';
    $isMindfulness = $toolKey === 'daily-mindfulness-calm';
    $useCompactHeader = $isStressCheck || $isMindfulness;
    $mindfulnessComplete = $isMindfulness && in_array((string) ($result['completion_status'] ?? ''), ['completed', 'ended_early'], true);
@endphp
<main class="yk-ps yk-tools-ds yk-tool-shell{{ $isStressCheck ? ' yk-ps--stress-check' : '' }}{{ $isMindfulness ? ' yk-ps--mindfulness-calm' : '' }}" data-yk-tools-ds data-yk-ps data-yk-tool-shell="1">
    <div class="yk-ps__wrap">
        @if ($useCompactHeader)
            @include('frontend.sections.partials.tool-compact-header', [
                'title' => $tool['name'],
                'titleId' => 'ps-results-heading',
                'eyebrow' => $isMindfulness ? ($mindfulnessComplete ? 'Practice summary' : 'Guided practice') : 'Your result',
                'icon' => $isStressCheck ? 'heart-pulse' : 'leaf',
                'lead' => $isMindfulness
                    ? ($result['summary'] ?? 'Follow the steps at your own pace. Pause or stop anytime.')
                    : ($result['summary'] ?? ''),
                'crumbs' => [],
                'showBack' => true,
                'showHeroIcon' => false,
                'twoTone' => true,
                'historyUrl' => auth('user')->check() ? route($tool['route'].'.history') : null,
                'historyLabel' => 'View history',
            ])
            <div class="yk-tool-shell__sheet">
        @else
            @include('frontend.sections.partials.tool-back-to-tools')
            <nav class="yk-ps__crumb" aria-label="Breadcrumb"><a href="{{ route('tools.ps') }}">{{ $tool['category_label'] }}</a> <span aria-hidden="true">/</span> <span aria-current="page">{{ $tool['name'] }}</span></nav>

            <header class="yk-ps__head yk-ps__head--result" aria-labelledby="ps-results-heading">
                <span class="yk-ps__tool-icon yk-ps__tool-icon--{{ $tool['category'] }} yk-ps__tool-icon--lg">@include('frontend.sections.ps.partials.icon', ['name' => $tool['glyph'] ?? 'sparkle', 'size' => 30])</span>
                <div class="yk-ps__head-copy">
                    <p class="yk-ps__badge">@include('frontend.sections.ps.partials.icon', ['name' => 'sparkle', 'size' => 14]) Your result</p>
                    <h1 id="ps-results-heading">{{ $tool['name'] }}</h1>
                    <p class="yk-ps__lead">{{ $result['summary'] ?? '' }}</p>
                </div>
            </header>
        @endif

        <section class="yk-ps__panel yk-ps__panel--result" @if ($useCompactHeader) aria-label="{{ $isMindfulness ? ($mindfulnessComplete ? 'Practice summary' : 'Practice session') : 'Your result' }}" @else aria-label="Result details" @endif>
            @if (session('status'))
                <p class="yk-ps__status" role="status">@include('frontend.sections.ps.partials.icon', ['name' => 'sparkle', 'size' => 18]) <span>{{ session('status') }}</span></p>
            @endif
            @if ($errors->any())
                <p class="yk-ps__error" role="alert">@include('frontend.sections.ps.partials.icon', ['name' => 'alert', 'size' => 18]) <span>{{ $errors->first() }}</span></p>
            @endif

            @include('frontend.sections.ps.partials.result-body', [
                'toolKey' => $toolKey,
                'tool' => $tool,
                'result' => $result,
                'inputs' => $inputs ?? [],
                'editable' => $editable ?? ($toolKey === 'child-routine-planner'),
                'plansPostUrl' => $toolKey === 'purpose-values-finder' ? route($tool['route'].'.plans') : null,
            ])

            <div class="yk-ps__actions yk-ps__actions--result">
                @if ($authenticated)
                    <form method="post" action="{{ route($tool['route'].'.save') }}">
                        @csrf
                        <button type="submit" class="yk-ps__btn">
                            @unless ($isMindfulness)
                                @include('frontend.sections.ps.partials.icon', ['name' => 'save', 'size' => 16])
                            @endunless
                            {{ $isMindfulness ? 'Save practice' : 'Save result' }}
                        </button>
                    </form>
                    <form method="post" action="{{ route($tool['route'].'.save') }}">
                        @csrf
                        <input type="hidden" name="as_draft" value="1">
                        <button type="submit" class="yk-ps__btn yk-ps__btn--ghost">Save as draft</button>
                    </form>
                    <a class="yk-ps__btn yk-ps__btn--ghost" href="{{ route($tool['route'].'.history') }}">
                        @unless ($isMindfulness)
                            @include('frontend.sections.ps.partials.icon', ['name' => 'history', 'size' => 16])
                        @endunless
                        View history
                    </a>
                @else
                    <form method="post" action="{{ route($tool['route'].'.save') }}">
                        @csrf
                        <button type="submit" class="yk-ps__btn">@include('frontend.sections.ps.partials.icon', ['name' => 'lock', 'size' => 16]) Save result (sign in)</button>
                    </form>
                @endif
                @if ($isMindfulness)
                    <form method="post" action="{{ route($tool['route'].'.recalculate') }}">
                        @csrf
                        <button
                            type="submit"
                            class="yk-ps__btn yk-ps__btn--ghost"
                            @if (! $mindfulnessComplete) onclick="return confirm('Leave this practice and choose another? Your current session is not saved until you tap Save practice.');"
                            @endif
                        >Choose another practice</button>
                    </form>
                @else
                    <form method="post" action="{{ route($tool['route'].'.recalculate') }}" data-ps-regenerate-form>
                        @csrf
                        <button type="submit" class="yk-ps__btn yk-ps__btn--ghost" data-ps-regenerate>@include('frontend.sections.ps.partials.icon', ['name' => 'edit', 'size' => 16]) Regenerate from inputs</button>
                    </form>
                @endif
            </div>
        </section>

        @if ($useCompactHeader)
            </div>
        @endif

        <p class="yk-ps__note">@include('frontend.sections.ps.partials.icon', ['name' => 'info', 'size' => 16]) <span>{{ $disclaimer }}</span></p>
    </div>
</main>
@endsection
