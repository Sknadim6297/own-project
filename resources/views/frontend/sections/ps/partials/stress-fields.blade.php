@php
    $questions = $stressQuestions ?? \App\Support\ParentingSpirituality\PsContent::stressQuestions();
    $pressureAreas = \App\Support\ParentingSpirituality\PsContent::stressPressureAreas();
    $pressureCount = count($pressureAreas);
    $groups = [1 => array_slice($questions, 0, 4), 2 => array_slice($questions, 4, 4)];
@endphp
<div class="yk-ps__step is-active" data-ps-step="0">
    <div class="yk-ps__intro">
        <span class="yk-ps__intro-icon">@include('frontend.sections.ps.partials.icon', ['name' => 'heart-pulse', 'size' => 24])</span>
        <div>
            <h2>Before you begin</h2>
            <p>Eight short questions across <strong data-ps-pressure-count>{{ $pressureCount }}</strong> parenting pressure areas. Answer honestly—there is no right or wrong. Results are for self-reflection, not a medical or psychological diagnosis.</p>
        </div>
    </div>

    <div class="yk-ps__area-overview" aria-label="Pressure areas assessed">
        <p class="yk-ps__area-overview-title">{{ $pressureCount }} pressure areas in this check</p>
        <ul class="yk-ps__area-chips">
            @foreach ($pressureAreas as $area)
                <li>{{ $area }}</li>
            @endforeach
        </ul>
    </div>

    <p class="yk-ps__hint yk-ps__hint--scale">For each question, choose the option that best matches how often this feels true for you.</p>
</div>
@foreach ($groups as $stepIndex => $group)
    <div class="yk-ps__step" data-ps-step="{{ $stepIndex }}">
        @foreach ($group as $q)
            @php
                $labels = \App\Support\ParentingSpirituality\PsContent::stressLabelsForQuestion($q);
            @endphp
            <fieldset class="yk-ps__question" data-ps-required-group>
                <legend>
                    <span class="yk-ps__qnum">{{ $q['id'] }}</span>
                    <span>
                        <span class="yk-ps__qtext">{{ $q['question'] }}</span>
                        <span class="yk-ps__qarea">{{ $q['area'] }}</span>
                    </span>
                </legend>
                <div class="yk-ps__scale yk-ps__scale--labeled" role="radiogroup" aria-label="{{ $q['question'] }}">
                    @foreach ($labels as $value => $label)
                        <label class="yk-ps__scale-option yk-ps__scale-option--labeled">
                            <input
                                type="radio"
                                name="q{{ $q['id'] }}"
                                value="{{ $value }}"
                                @checked((string) ($old['q'.$q['id']] ?? '') === (string) $value)
                                required
                            >
                            <span>
                                <strong class="yk-ps__scale-label">{{ $label }}</strong>
                                <em class="yk-ps__scale-value" aria-hidden="true">{{ $value }}</em>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
    </div>
@endforeach
