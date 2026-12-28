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
<main class="yk-pfm yk-tools-ds yk-tool-shell {{ $isEmergency ? 'yk-pfm--ef yk-pfm--ef-compact' : '' }}{{ $isMoneyPlanner ? ' yk-pfm--mmp-history' : '' }}{{ $isSavings ? ' yk-pfm--si' : '' }}" data-yk-tools-ds data-yk-pfm @if ($isEmergency) data-yk-tool-shell="1" @endif @if ($isMoneyPlanner) data-yk-pfm-history="monthly-money-planner" @endif>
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
        <section class="yk-pfm__card{{ $isSavings ? ' yksi-shell' : '' }}" aria-labelledby="pfm-history-heading">
            @if ($isSavings)
                <div class="yksi-ref">
                    <div class="wrap">
                        <div class="card">
                            <section class="slide on" id="s3">
                                <div class="hd">
                                    <a class="link" href="{{ route($tool['route']) }}">&larr; Back</a>
                                    <h1 id="pfm-history-heading">Saved results</h1>
                                </div>
                                @if ($items->isNotEmpty())
                                    @php
                                        $latest = $items->first();
                                        $latestOutputs = is_array($latest->outputs) ? $latest->outputs : [];
                                        $historyMoney = static function ($amount): string {
                                            $amount = round((float) $amount);
                                            if ($amount >= 1e7) {
                                                return '₹'.rtrim(rtrim(number_format($amount / 1e7, 2, '.', ''), '0'), '.').' Cr';
                                            }
                                            if ($amount >= 1e5) {
                                                return '₹'.rtrim(rtrim(number_format($amount / 1e5, 1, '.', ''), '0'), '.').'L';
                                            }
                                            if ($amount >= 1e3) {
                                                return '₹'.rtrim(rtrim(number_format($amount / 1e3, 1, '.', ''), '0'), '.').'K';
                                            }

                                            return '₹'.number_format($amount, 0, '.', ',');
                                        };
                                    @endphp
                                    <div class="sum">
                                        <div><div class="k">Saved plans</div><div class="n">{{ $items->total() }}</div></div>
                                        <div><div class="k" style="text-align:right">Latest result</div><div class="n m">{{ $historyMoney($latestOutputs['corpus'] ?? 0) }}</div></div>
                                    </div>
                                @endif
                                @if (session('status'))
                                    <p class="yk-pfm__status" role="status" data-yki-toast>{{ session('status') }}</p>
                                @endif
                                @if ($errors->any())
                                    <p class="yk-pfm__error" role="alert">{{ $errors->first() }}</p>
                                @endif
                                @if ($items->isEmpty())
                                    <div class="empty">No saved plans yet.<br>Work one out and tap Save.</div>
                                @else
                                    <div class="hl">
                                        @foreach ($items as $index => $item)
                                            @php
                                                $historyInputs = is_array($item->inputs) ? $item->inputs : [];
                                                $historyOutputs = is_array($item->outputs) ? $item->outputs : [];
                                                $lump = (float) ($historyInputs['initial_amount'] ?? 0);
                                                $sip = (float) ($historyInputs['contribution_amount'] ?? $historyInputs['monthly_contribution'] ?? 0);
                                                $duration = (float) ($historyInputs['years'] ?? 0);
                                                $return = (float) ($historyInputs['expected_return_percent'] ?? 0);
                                                $titleParts = array_filter([
                                                    $lump > 0 ? $historyMoney($lump).' once' : '',
                                                    $sip > 0 ? $historyMoney($sip).'/mo' : '',
                                                ]);
                                                $savedDate = optional($item->created_at)->timezone($timezone)->format('j M');
                                                $historyColors = ['#b0185e', '#8f96a1', '#d9709d', '#5b6270', '#e7a83a', '#b9bec7', '#7a1240'];
                                            @endphp
                                            <div class="hi">
                                                <div class="ic" style="background:{{ $historyColors[$index % count($historyColors)] }}">{{ rtrim(rtrim(number_format($duration, 1), '0'), '.') }}y</div>
                                                <b>{{ implode(' + ', $titleParts) }}</b>
                                                <div class="amt">{{ $historyMoney($historyOutputs['corpus'] ?? 0) }}</div>
                                                <div class="meta">{{ rtrim(rtrim(number_format($duration, 2), '0'), '.') }} yr at {{ rtrim(rtrim(number_format($return, 2), '0'), '.') }}% · {{ $savedDate }}</div>
                                                <div class="act">
                                                    <form method="post" action="{{ route($tool['route'].'.history.destroy', $item) }}" onsubmit="return confirm('Delete this saved plan?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="del"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>Delete</button>
                                                    </form>
                                                    <a class="tb op" href="{{ route($tool['route'].'.history.show', $item) }}">Open<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    @if ($items->hasPages())
                                        <div class="yk-pagination-wrap">{{ $items->withQueryString()->links() }}</div>
                                    @endif
                                @endif
                                <a class="newb" href="{{ route($tool['route']) }}">+ Start again</a>
                                <p class="note">Saved to your YuktiOne account.</p>
                            </section>
                        </div>
                    </div>
                </div>
            @else
            <div class="yk-pfm__history-header">
                <p class="yk-pfm__history-count">
                    @if ($items->isEmpty())
                        Nothing saved yet
                    @else
                        {{ $items->total() }} saved {{ $items->total() === 1 ? 'calculation' : 'calculations' }}
                    @endif
                </p>
                @include('frontend.sections.pfm.partials.new-calculation-action', [
                    'tool' => $tool,
                    'toolKey' => $toolKey,
                    'confirm' => (bool) ($unsavedWork ?? false),
                    'buttonClass' => 'yk-pfm__btn',
                ])
            </div>

            @if (session('status'))
                <p class="yk-pfm__status" role="status">{{ session('status') }}</p>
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
                        @else
                            Run {{ $tool['name'] }}, then save a result or draft to see it here.
                        @endif
                    </p>
                    @include('frontend.sections.pfm.partials.new-calculation-action', [
                        'tool' => $tool,
                        'toolKey' => $toolKey,
                        'confirm' => false,
                        'buttonClass' => 'yk-pfm__btn',
                    ])
                </div>
            @else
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
            @endif
        </section>
        @if ($isEmergency)
            </div>
        @endif
    </div>
    @endif
</main>
@endsection
