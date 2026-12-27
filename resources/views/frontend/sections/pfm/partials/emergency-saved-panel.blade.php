@php
    /** @var \App\Models\PfmToolResult|null $latestSaved */
    $latestSaved = $latestSaved ?? null;
    $tool = $tool ?? [];
    $toolKey = $toolKey ?? 'emergency-fund-calculator';
    $needsFreshConfirm = (bool) ($needsFreshConfirm ?? false);
    $mode = $mode ?? 'saved';
@endphp
<div class="yk-ef__saved-panel" role="status">
    <p class="yk-ef__saved-panel-lead">
        @if ($mode === 'draft')
            You have a recent unsaved result.
        @else
            You have a saved calculation.
        @endif
    </p>
    <div class="yk-ef__saved-panel-actions">
        @if ($mode === 'draft')
            <a class="yk-pfm__chip-btn yk-pfm__chip-btn--primary" href="{{ route($tool['route'].'.results') }}">View results</a>
        @elseif ($latestSaved)
            <a class="yk-pfm__chip-btn yk-pfm__chip-btn--primary" href="{{ route($tool['route'].'.history.show', $latestSaved) }}">Show Saved</a>
        @endif
        <a class="yk-pfm__chip-btn" href="{{ route($tool['route'].'.history') }}">View History</a>
        @include('frontend.sections.pfm.partials.new-calculation-action', [
            'tool' => $tool,
            'toolKey' => $toolKey,
            'confirm' => $needsFreshConfirm,
            'buttonClass' => 'yk-pfm__chip-btn',
            'formClass' => 'yk-ef__saved-panel-form',
        ])
    </div>
</div>