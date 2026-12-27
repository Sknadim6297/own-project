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
    <h2 id="bmi-inputs-heading" class="yk-bmi__section-title">Stored inputs</h2>
    <div class="yk-bmi__metrics yk-bmi__metrics--inputs">
        <div class="yk-bmi__metric yk-bmi__metric--neutral"><span>Gender</span><strong>{{ $sexLabels[$sexValue] ?? ucfirst($sexValue ?: 'Unknown') }}</strong></div>
        <div class="yk-bmi__metric yk-bmi__metric--neutral"><span>Age</span><strong>{{ $age > 0 ? $age.' years' : '—' }}</strong></div>
        <div class="yk-bmi__metric yk-bmi__metric--neutral"><span>Weight</span><strong>{{ $weightLabel ?? '—' }}</strong></div>
        <div class="yk-bmi__metric yk-bmi__metric--neutral"><span>Height</span><strong>{{ $heightLabel ?? '—' }}</strong></div>
        <div class="yk-bmi__metric yk-bmi__metric--neutral"><span>Activity level</span><strong>{{ $activityLabel }}</strong></div>
        @if (! empty($calculatedAtLabel))
            <div class="yk-bmi__metric yk-bmi__metric--neutral"><span>Calculated at</span><strong>{{ $calculatedAtLabel }}</strong></div>
        @endif
    </div>
</section>