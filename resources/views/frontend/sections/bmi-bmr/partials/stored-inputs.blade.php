@php
    $activityCatalog = \App\Support\BmiBmr\BmiBmrCatalog::ACTIVITIES;
    $sexLabels = [
        \App\Support\BmiBmr\BmiBmrCatalog::SEX_FEMALE => 'Female',
        \App\Support\BmiBmr\BmiBmrCatalog::SEX_MALE => 'Male',
        \App\Support\BmiBmr\BmiBmrCatalog::SEX_UNSPECIFIED => 'Prefer not to say (legacy unspecified)',
    ];
    $sexValue = (string) ($sexValue ?? '');
    $age = (int) ($age ?? 0);
    $activityKey = (string) ($activityKey ?? '');
    $activityLabel = $activityCatalog[$activityKey]['label'] ?? str_replace('-', ' ', $activityKey);
@endphp

<section class="yk-bmi__stored-inputs" aria-labelledby="bmi-inputs-heading">
    <h2 id="bmi-inputs-heading">Stored inputs</h2>
    <div class="yk-bmi__stats">
        <div><strong>{{ $sexLabels[$sexValue] ?? ucfirst($sexValue ?: 'Unknown') }}</strong><span>Gender / formula option</span></div>
        <div><strong>{{ $age > 0 ? $age.' years' : '—' }}</strong><span>Age</span></div>
        <div><strong>{{ $weightLabel ?? '—' }}</strong><span>Weight</span></div>
        <div><strong>{{ $heightLabel ?? '—' }}</strong><span>Height</span></div>
        <div><strong>{{ $activityLabel }}</strong><span>Activity level</span></div>
        @if (! empty($calculatedAtLabel))
            <div><strong>{{ $calculatedAtLabel }}</strong><span>Calculated at</span></div>
        @endif
    </div>
</section>
