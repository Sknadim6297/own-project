@extends('layouts.layout')

@section('title', $tool['name'].' History | YuktiOne')
@section('meta_description', 'Private history of saved '.$tool['name'].' calculations.')
@section('body_class', 'yk-pfm-body')

@section('content')
@php
    $isMoneyPlanner = $toolKey === 'monthly-money-planner';
    $isEmergency = $toolKey === 'emergency-fund-calculator';
    $isSavings = $toolKey === 'savings-investment-calculator';
@endphp
<main class="yk-pfm yk-tools-ds yk-tool-shell {{ $isEmergency ? 'yk-pfm--ef yk-pfm--ef-compact' : '' }}{{ $isMoneyPlanner ? ' yk-pfm--mmp-history' : '' }}{{ $isSavings ? ' yk-pfm--si yk-pfm--si-history' : '' }}" data-yk-tools-ds data-yk-pfm @if ($isEmergency || $isSavings) data-yk-tool-shell="1" @endif @if ($isMoneyPlanner) data-yk-pfm-history="monthly-money-planner" @endif>
    @if ($isMoneyPlanner)
        @include('frontend.sections.pfm.partials.money-planner-history', [
            'tool' => $tool,
            'toolKey' => $toolKey,
            'items' => $items,
            'timezone' => $timezone,
            'unsavedWork' => $unsavedWork ?? false,
        ])
    @else
        @unless ($isSavings)
            @unless ($isEmergency)
                @include('frontend.sections.pfm.partials.page-hero', [
                    'crumbs' => [['Money & Finance', route('tools.pfm')], [$tool['name'], route($tool['route'])], ['History', null]],
                    'eyebrow' => $isMoneyPlanner ? 'Calculation History' : 'Private history',
                    'heroIcon' => $isMoneyPlanner ? 'wallet' : 'history',
                    'title' => $isMoneyPlanner ? $tool['name'] : $tool['name'].' history',
                    'titleId' => 'pfm-history-heading',
                    'lead' => $isMoneyPlanner
                        ? 'View and manage your previously saved monthly financial plans.'
                        : 'Only you can see these saved calculations on your YuktiOne account.',
                ])
            @endunless
        @endunless

    <div class="yk-pfm__wrap yk-pfm__wrap--wide{{ $isEmergency || $isSavings ? '' : ' yk-pfm__sheet' }}{{ $isSavings ? ' yksi-wrap' : '' }}">
        @if ($isEmergency)
            @include('frontend.sections.partials.tool-compact-header', [
                'title' => $tool['name'],
                'titleId' => 'pfm-history-heading',
                'eyebrow' => 'Calculation history',
                'icon' => 'shield-check',
                'lead' => 'View and manage your previously saved emergency fund calculations.',
                'crumbs' => [],
                'showBack' => true,
                'showHeroIcon' => false,
                'twoTone' => true,
            ])
            <div class="yk-tool-shell__sheet">
        @endif
        @if ($isSavings)
            @include('frontend.sections.partials.tool-compact-header', [
                'title' => $tool['name'],
                'titleId' => 'pfm-history-heading',
                'eyebrow' => 'Saved results',
                'icon' => 'wallet',
                'lead' => 'View and manage your saved investment calculations. Only you can see these on your YuktiOne account.',
                'crumbs' => [],
                'showBack' => true,
                'showHeroIcon' => false,
                'twoTone' => true,
            ])
            <div class="yk-tool-shell__sheet">
        @endif
        <section class="yk-pfm__card{{ $isSavings ? '' : '' }}" aria-labelledby="pfm-history-heading">
            <div class="yk-pfm__history-header">
                <p class="yk-pfm__history-count">
                    @if ($items->isEmpty())
                        Nothing saved yet
                    @else
                        {{ $items->total() }} saved {{ $items->total() === 1 ? 'calculation' : 'calculations' }}
                    @endif
                </p>
                <div class="yk-pfm__history-header-actions">
                    @if ($isSavings)
                        <a class="yk-pfm__btn yk-pfm__btn--ghost" href="{{ route($tool['route']) }}">Back</a>
                    @endif
                    @if ($items->isNotEmpty() || ! $isSavings)
                        @include('frontend.sections.pfm.partials.new-calculation-action', [
                            'tool' => $tool,
                            'toolKey' => $toolKey,
                            'confirm' => (bool) ($unsavedWork ?? false),
                            'buttonClass' => 'yk-pfm__btn',
                            'label' => $isSavings ? 'Start again' : null,
                        ])
                    @endif
                </div>
            </div>

            @if (session('status'))
                <p class="yk-pfm__status" role="status" @if ($isSavings) data-yki-toast @endif>{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <p class="yk-pfm__error" role="alert">{{ $errors->first() }}</p>
            @endif

            @if ($items->isEmpty())
                <div class="yk-pfm__empty" role="status">
                    <p class="yk-pfm__empty-title">No saved calculations yet</p>
                    <p>
                        @if ($isMoneyPlanner)
                            Create your first monthly financial plan to start tracking your income, expenses and investments.
                        @elseif ($isSavings)
                            Complete a calculation on {{ $tool['name'] }}, then tap Save to store your plan here.
                        @else
                            Run {{ $tool['name'] }}, then save a result or draft to see it here.
                        @endif
                    </p>
                    @include('frontend.sections.pfm.partials.new-calculation-action', [
                        'tool' => $tool,
                        'toolKey' => $toolKey,
                        'confirm' => false,
                        'buttonClass' => 'yk-pfm__btn',
                        'label' => $isSavings ? 'Start again' : null,
                    ])
                </div>
            @else
                @if ($isSavings && $items->currentPage() === 1)
                    @include('frontend.sections.pfm.partials.savings-investment-history-latest', [
                        'latest' => $items->first(),
                        'tool' => $tool,
                        'timezone' => $timezone,
                    ])
                @endif
                <ul class="yk-pfm__history">
                    @foreach ($items as $item)
                        @include('frontend.sections.pfm.partials.history-card', [
                            'item' => $item,
                            'tool' => $tool,
                            'toolKey' => $toolKey,
                            'timezone' => $timezone,
                        ])
                    @endforeach
                </ul>
                @if ($items->hasPages())
                    <div class="yk-pagination-wrap">{{ $items->withQueryString()->links() }}</div>
                @endif
            @endif
        </section>
        @if ($isEmergency || $isSavings)
            </div>
        @endif
    </div>
    @endif
</main>
@endsection
