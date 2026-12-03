@extends('layouts.layout')

@section('title', 'Saved BMI/BMR result | YuktiOne')
@section('meta_description', 'A saved BMI and BMR calculation.')
@section('body_class', 'yk-bmi-body')

@section('content')
@php
    $when = optional($calculation->calculated_at)->timezone($timezone)?->format('d M Y, g:i A');
    $updated = optional($calculation->updated_at)->timezone($timezone)?->format('d M Y, g:i A');
    $activity = \App\Support\BmiBmr\BmiBmrCatalog::ACTIVITIES[$calculation->activity] ?? null;
    $blurbs = \App\Support\BmiBmr\BmiBmrCatalog::RESULT_BLURBS;
    $stored = is_array($result['stored_inputs'] ?? null) ? $result['stored_inputs'] : [];
    $display = is_array($stored['display_inputs'] ?? null) ? $stored['display_inputs'] : [];
    $heightLabel = ($display['height_unit'] ?? null) === 'ft_in'
        ? trim(($display['height_ft'] ?? '').' ft '.($display['height_in'] ?? '').' in')
        : number_format((float) $calculation->height_cm, 1).' cm';
    $weightLabel = ($display['weight_unit'] ?? null) === 'lb'
        ? number_format((float) ($display['weight_lb'] ?? 0), 1).' lb'
        : number_format((float) $calculation->weight_kg, 1).' kg';
@endphp
<main class="yk-bmi yk-tools-ds" data-yk-tools-ds data-yk-bmi>
    <div class="yk-bmi__wrap yk-bmi__wrap--wide">
        <section class="yk-bmi__card yk-bmi__card--results" aria-labelledby="bmi-show-heading">
            <p class="yk-bmi__badge">Saved result</p>
            <h1 id="bmi-show-heading">Saved calculation</h1>
            <p class="yk-bmi__lead">Calculated {{ $when }} · Updated {{ $updated }} · {{ $calculation->formula_version }}</p>
            @if (session('status'))
                <p class="yk-bmi__status" role="status">{{ session('status') }}</p>
            @endif

            <div class="yk-bmi__result-grid">
                <article class="yk-bmi__result-card">
                    <p class="yk-bmi__result-kicker">BMI</p>
                    <p class="yk-bmi__result-value">{{ number_format((float) $calculation->bmi_display, 1) }} <small>kg/m²</small></p>
                    @if ($calculation->bmi_category_label)
                        <p class="yk-bmi__result-tag">{{ $calculation->bmi_category_label }}</p>
                    @endif
                    <p class="yk-bmi__result-blurb">{{ $blurbs['bmi'] }}</p>
                </article>
                <article class="yk-bmi__result-card">
                    <p class="yk-bmi__result-kicker">BMR</p>
                    <p class="yk-bmi__result-value">
                        @if ($calculation->bmr_kcal)
                            {{ number_format($calculation->bmr_kcal) }} <small>kcal/day</small>
                        @else
                            —
                        @endif
                    </p>
                    <p class="yk-bmi__result-blurb">{{ $blurbs['bmr'] }}</p>
                </article>
                <article class="yk-bmi__result-card">
                    <p class="yk-bmi__result-kicker">TDEE</p>
                    <p class="yk-bmi__result-value">
                        @if ($calculation->tdee_kcal)
                            {{ number_format($calculation->tdee_kcal) }} <small>kcal/day</small>
                        @else
                            —
                        @endif
                    </p>
                    @if ($activity)
                        <p class="yk-bmi__result-tag">
                            <span aria-hidden="true"><x-yk-icon :name="$activity['icon'] ?? 'activity'" class="yk-icon--md" :decorative="true" /></span>
                            {{ $activity['label'] }} ×{{ $calculation->activity_factor }}
                        </p>
                    @endif
                    <p class="yk-bmi__result-blurb">{{ $blurbs['tdee'] }}</p>
                </article>
            </div>

            @include('frontend.sections.bmi-bmr.partials.health-meter', [
                'bmiExact' => (float) ($calculation->bmi_exact ?? $calculation->bmi_display),
                'bmiDisplay' => (float) $calculation->bmi_display,
                'isAdult' => ! ($result['flags']['minor'] ?? false),
                'category' => $calculation->bmi_category_label ? ['label' => $calculation->bmi_category_label] : null,
            ])

            @include('frontend.sections.bmi-bmr.partials.stored-inputs', [
                'sexValue' => $calculation->sex,
                'age' => $calculation->age,
                'heightLabel' => $heightLabel,
                'weightLabel' => $weightLabel,
                'activityKey' => $calculation->activity,
                'calculatedAtLabel' => $when,
            ])

            @if ($calculation->excluded_population)
                <p class="yk-bmi__note">Flagged outside adult equation use for BMR/TDEE estimates.</p>
            @endif

            @include('frontend.sections.bmi-bmr.partials.connect-experts')

            <div class="yk-bmi__actions">
                <a class="yk-bmi__btn-secondary" href="{{ route('tools.bmi-bmr.history') }}">Back to history</a>
                <a class="yk-bmi__btn-secondary" href="{{ route('tools.bmi-bmr.history.edit', $calculation) }}">Edit inputs</a>
                <a class="yk-bmi__btn" href="{{ route('tools.bmi-bmr') }}">New calculation</a>
                <form method="post" action="{{ route('tools.bmi-bmr.history.destroy', $calculation) }}" onsubmit="return confirm('Delete this saved calculation?');">
                    @csrf
                    @method('DELETE')
                    <button class="yk-bmi__btn-secondary" type="submit">Delete</button>
                </form>
            </div>
        </section>
    </div>
</main>
@endsection
