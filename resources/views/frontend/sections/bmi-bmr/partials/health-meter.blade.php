@php
    $bmiExact = (float) ($bmiExact ?? 0);
    $bmiDisplay = (float) ($bmiDisplay ?? $bmiExact);
    $isAdult = (bool) ($isAdult ?? true);
    $category = $category ?? null;
    $marker = max(0, min(100, (($bmiExact - 15) / 25) * 100));
@endphp

<section class="yk-bmi__meter" aria-labelledby="bmi-meter-heading">
    <h2 id="bmi-meter-heading">BMI health meter</h2>
    @if ($isAdult && $category)
        <p class="yk-bmi__lead">BMI <strong>{{ number_format($bmiDisplay, 1) }} kg/m²</strong> · {{ $category['label'] }}</p>
        <div class="yk-bmi__scale" aria-label="Adult BMI category scale">
            <div class="yk-bmi__scale-track">
                <span></span><span></span><span></span><span></span>
                <i class="yk-bmi__scale-marker" style="left: {{ $marker }}%" aria-hidden="true"></i>
            </div>
            <div class="yk-bmi__scale-labels">
                <span>&lt;18.5</span>
                <span>18.5–25</span>
                <span>25–30</span>
                <span>≥30</span>
            </div>
        </div>
        <p class="yk-bmi__note">The meter reflects BMI category only, not overall health status.</p>
    @else
        <p class="yk-bmi__note">BMI is {{ number_format($bmiDisplay, 1) }} kg/m². Adult category meter is not applied for this record.</p>
    @endif
</section>
