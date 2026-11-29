@php
    $pairs = $valuePairs ?? [];
    $pairGroups = [0 => array_slice($pairs, 0, 8), 1 => array_slice($pairs, 8, 8)];
@endphp
@foreach ($pairGroups as $stepIndex => $group)
    <div @class(['yk-ps__step', 'is-active' => $stepIndex === 0]) data-ps-step="{{ $stepIndex }}">
        @foreach ($group as $pair)
            <fieldset class="yk-ps__question" data-ps-required-group>
                <legend><span class="yk-ps__qnum">{{ $pair['q'] }}</span><span>{{ $pair['prompt'] }}</span></legend>
                <div class="yk-ps__choice-grid yk-ps__choice-grid--2 yk-ps__choice-grid--versus">
                    <label class="yk-ps__choice">
                        <input type="radio" name="q{{ $pair['q'] }}" value="{{ $pair['a'] }}" @checked(($old['q'.$pair['q']] ?? '') === $pair['a']) required>
                        <span>{{ $pair['a'] }}</span>
                        <b class="yk-ps__tick" aria-hidden="true">@include('frontend.sections.ps.partials.icon', ['name' => 'check', 'size' => 12])</b>
                    </label>
                    <label class="yk-ps__choice">
                        <input type="radio" name="q{{ $pair['q'] }}" value="{{ $pair['b'] }}" @checked(($old['q'.$pair['q']] ?? '') === $pair['b']) required>
                        <span>{{ $pair['b'] }}</span>
                        <b class="yk-ps__tick" aria-hidden="true">@include('frontend.sections.ps.partials.icon', ['name' => 'check', 'size' => 12])</b>
                    </label>
                </div>
            </fieldset>
        @endforeach
        @if ($stepIndex === 1)
            <div class="yk-ps__field">
                <label class="yk-ps__label" for="want_more">What do you want more of right now? <small>(optional)</small></label>
                <textarea class="yk-ps__input yk-ps__textarea" id="want_more" name="want_more" rows="3" maxlength="500">{{ $old['want_more'] ?? '' }}</textarea>
            </div>
        @endif
    </div>
@endforeach
