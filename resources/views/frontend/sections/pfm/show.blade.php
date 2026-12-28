@extends('layouts.layout')

@section('title', $tool['name'].' Saved Result | YuktiOne')
@section('meta_description', 'Private saved '.$tool['name'].' calculation.')
@section('body_class', 'yk-pfm-body')

@section('content')
@php
    $savedAt = optional($calculation->updated_at)->timezone($timezone)?->format('d M Y, h:i A');
    $statusLabel = $calculation->is_draft ? 'Saved draft' : 'Saved calculation';
@endphp
@php
    $isEmergency = $toolKey === 'emergency-fund-calculator';
    $isRetirement = $toolKey === 'retirement-calculator';
    $isSavings = $toolKey === 'savings-investment-calculator';
@endphp
<main class="yk-pfm yk-tools-ds yk-tool-shell {{ $isEmergency ? 'yk-pfm--ef yk-pfm--ef-compact' : '' }}{{ $isRetirement ? ' yk-pfm--rt' : '' }}{{ $isSavings ? ' yk-pfm--si' : '' }}" data-yk-tools-ds data-yk-pfm data-yk-tool-shell="1" @if ($isRetirement) data-yk-rt-saved="1" @endif @if ($isSavings) data-yk-si-saved="1" @endif>
    @unless ($isSavings)
        @unless ($isEmergency)
            @include('frontend.sections.pfm.partials.page-hero', [
                'crumbs' => [['Money & Finance', route('tools.pfm')], ['History', route($tool['route'].'.history')], ['Show Saved', null]],
                'eyebrow' => $statusLabel,
                'heroIcon' => ($isRetirement || $isSavings) ? 'wallet' : 'calculator',
                'title' => $tool['name'],
                'titleId' => 'pfm-show-heading',
                'lead' => $isRetirement
                    ? 'Saved retirement estimate based on the inputs and assumptions stored with this calculation.'
                    : ($isSavings
                        ? 'Saved investment estimate based on the inputs and assumptions stored with this calculation.'
                        : ($calculation->summary ?: ($result['summary'] ?? 'Your saved financial picture.'))),
                'meta' => $savedAt ? 'Saved '.$savedAt : null,
            ])
        @endunless
    @endunless

    <div class="yk-pfm__wrap yk-pfm__wrap--wide{{ $isEmergency || $isSavings ? '' : ' yk-pfm__sheet' }}{{ $isSavings ? ' yksi-wrap' : '' }}">
        @if ($isSavings)
            @include('frontend.sections.partials.tool-compact-header', [
                'title' => $tool['name'],
                'titleId' => 'pfm-results-heading',
                'eyebrow' => $calculation->is_draft ? 'Saved draft' : 'Saved result',
                'icon' => 'wallet',
                'lead' => $calculation->summary ?: ($result['summary'] ?? 'Saved investment estimate based on the inputs stored with this calculation.'),
                'crumbs' => [],
                'showBack' => true,
                'showHeroIcon' => false,
                'twoTone' => true,
                'historyUrl' => route($tool['route'].'.history'),
                'historyLabel' => 'View history',
            ])
            <div class="yk-tool-shell__sheet">
        @endif
        @if ($isEmergency)
            @include('frontend.sections.partials.tool-compact-header', [
                'title' => $tool['name'],
                'titleId' => 'pfm-show-heading',
                'eyebrow' => $statusLabel,
                'icon' => 'shield-check',
                'lead' => $calculation->summary ?: ($result['summary'] ?? 'Your saved emergency fund estimate.'),
                'crumbs' => [],
                'showBack' => true,
                'showHeroIcon' => false,
                'twoTone' => true,
                'historyUrl' => route($tool['route'].'.history'),
                'historyLabel' => 'View history',
            ])
            <div class="yk-tool-shell__sheet">
        @endif
        <section class="yk-pfm__card{{ $isSavings ? ' yksi-shell' : '' }}" aria-labelledby="{{ $isSavings ? 'pfm-results-heading' : 'pfm-show-heading' }}">
            @if (session('status'))
                <p class="yk-pfm__status" role="status" @if ($isSavings) data-yki-toast @endif>{{ session('status') }}</p>
            @endif

            @unless ($isSavings)
            <p class="yk-pfm__note yk-pfm__show-banner" role="status">
                Showing saved calculation #{{ $calculation->id }}
                @if ($savedAt)
                    · {{ $savedAt }}
                @endif
                · read-only
            </p>
            @endunless

            @if ($isSavings)
                @include('frontend.sections.pfm.partials.savings-result', [
                    'result' => $result,
                    'inputs' => $inputs,
                    'savedPage' => true,
                    'editUrl' => route($tool['route'].'.continue', $calculation),
                ])
            @else
                @unless ($isEmergency)
                    <h2 class="yk-pfm__section-title">Financial summary</h2>
                @endunless
                @include('frontend.sections.pfm.partials.result-metrics', ['toolKey' => $toolKey, 'result' => $result, 'inputs' => $inputs])

                @include('frontend.sections.pfm.partials.saved-money-summary', [
                    'toolKey' => $toolKey,
                    'inputs' => $inputs,
                    'result' => $result,
                ])

                @include('frontend.sections.pfm.partials.result-charts', [
                    'toolKey' => $toolKey,
                    'result' => $result,
                    'inputs' => $inputs,
                ])

                @include('frontend.sections.pfm.partials.saved-inputs', [
                    'toolKey' => $toolKey,
                    'inputs' => $inputs,
                ])

                @if ($isRetirement)
                    @include('frontend.sections.pfm.partials.retirement-sufficiency', [
                        'result' => $result,
                        'inputs' => $inputs,
                    ])
                    @include('frontend.sections.pfm.partials.retirement-conclusion', [
                        'result' => $result,
                        'inputs' => $inputs,
                    ])
                @else
                    @if (! $isEmergency && (filled($calculation->summary) || filled($result['summary'] ?? null) || filled($result['health_label'] ?? null)))
                        <section class="yk-pfm__saved-conclusion" aria-labelledby="pfm-saved-conclusion-heading">
                            <h2 id="pfm-saved-conclusion-heading" class="yk-pfm__section-title">Conclusion</h2>
                            @if (filled($result['health_label'] ?? null))
                                <p class="yk-pfm__conclusion-health">
                                    Money health:
                                    <strong>{{ $result['health_label'] }}</strong>
                                </p>
                            @endif
                            <p class="yk-pfm__lead">{{ $calculation->summary ?: ($result['summary'] ?? '') }}</p>
                        </section>
                    @endif

                    <p class="yk-pfm__note yk-pfm__disclaimer">These figures are educational estimates only and are not financial advice.</p>
                @endif
            @endif

            @unless ($isSavings)
            <div class="yk-pfm__actions {{ $isEmergency ? 'yk-ef__actions' : '' }}">
                <a class="yk-pfm__btn" href="{{ route($tool['route'].'.continue', $calculation) }}">
                    {{ in_array($toolKey, ['monthly-money-planner', 'emergency-fund-calculator'], true) ? 'Edit Calculation' : 'Edit & recalculate' }}
                </a>
                @include('frontend.sections.pfm.partials.new-calculation-action', [
                    'tool' => $tool,
                    'toolKey' => $toolKey,
                    'confirm' => (bool) ($unsavedWork ?? false),
                ])
                <a class="yk-pfm__btn yk-pfm__btn--ghost" href="{{ route($tool['route'].'.history') }}">View History</a>
                @unless ($isEmergency)
                <a class="yk-pfm__btn yk-pfm__btn--ghost" href="{{ route($tool['route']) }}">Back</a>
                @endunless
                <form method="post" action="{{ route($tool['route'].'.history.destroy', $calculation) }}" onsubmit="return confirm('Delete this saved calculation? This cannot be undone.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="yk-pfm__btn yk-pfm__btn--ghost">Delete</button>
                </form>
            </div>
            @endunless
        </section>
        @if ($isEmergency || $isSavings)
            </div>
        @endif
    </div>
</main>
@endsection
