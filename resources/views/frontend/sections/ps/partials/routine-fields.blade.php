@php
    $presets = \App\Support\ParentingSpirituality\PsContent::routineAgePresets();
    $suggestions = \App\Support\ParentingSpirituality\PsContent::routineActivitySuggestions();
    $mode = old('planner_mode', $old['planner_mode'] ?? 'auto');
    $dayType = old('day_type', $old['day_type'] ?? 'school');
    $ageGroup = old('age_group', $old['age_group'] ?? '');
@endphp
<div class="yk-ps__step is-active" data-ps-step="0" data-ps-routine-root>
    <h2 class="yk-ps__step-title">How would you like to plan?</h2>
    <p class="yk-ps__hint">Choose a starting path. You can still edit every activity after the routine is generated.</p>

    <div class="yk-ps__mode-grid" role="radiogroup" aria-label="Planner mode" data-ps-required-group>
        <label class="yk-ps__mode-card">
            <input type="radio" name="planner_mode" value="auto" @checked($mode === 'auto') required>
            <span>
                <strong>Auto-generate routine</strong>
                <em>Answer a few basics. We build an editable day plan from age-appropriate templates.</em>
            </span>
        </label>
        <label class="yk-ps__mode-card">
            <input type="radio" name="planner_mode" value="manual" @checked($mode === 'manual')>
            <span>
                <strong>Create manually</strong>
                <em>Set times and minutes yourself. Quick-add suggestions help you avoid typing common activities.</em>
            </span>
        </label>
    </div>

    <div class="yk-ps__field-grid" style="margin-top: 1rem;">
        <div class="yk-ps__field yk-ps__field--wide">
            <span class="yk-ps__label">Age group presets</span>
            <div class="yk-ps__preset-row" data-ps-age-presets>
                @foreach ($presets as $key => $preset)
                    <button
                        type="button"
                        class="yk-ps__preset-btn {{ $ageGroup === $key ? 'is-active' : '' }}"
                        data-ps-age-preset="{{ $key }}"
                        data-min="{{ $preset['min'] }}"
                        data-max="{{ $preset['max'] }}"
                        data-study="{{ $preset['study'] }}"
                        data-play="{{ $preset['play'] }}"
                        data-screen="{{ $preset['screen'] }}"
                        data-family="{{ $preset['family'] }}"
                        data-wake="{{ $preset['wake'] }}"
                        data-bed="{{ $preset['bed'] }}"
                        data-school-start="{{ $preset['school_start'] }}"
                        data-school-end="{{ $preset['school_end'] }}"
                    >{{ $preset['label'] }}</button>
                @endforeach
            </div>
            <input type="hidden" name="age_group" id="age_group" value="{{ $ageGroup }}">
            <p class="yk-ps__hint">Selecting a group fills recommended times and activity minutes. Change anything afterwards.</p>
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="child_age">Child age</label>
            <div class="yk-ps__unit"><input class="yk-ps__input" type="number" id="child_age" name="child_age" min="3" max="18" inputmode="numeric" placeholder="e.g. 8" value="{{ $old['child_age'] ?? '' }}" required><span>years</span></div>
        </div>
        <div class="yk-ps__field yk-ps__field--wide">
            <span class="yk-ps__label">Day type</span>
            <div class="yk-ps__mode-grid yk-ps__mode-grid--compact" role="radiogroup" aria-label="Day type" data-ps-required-group>
                <label class="yk-ps__mode-card">
                    <input type="radio" name="day_type" value="school" @checked($dayType === 'school') data-ps-day-type required>
                    <span><strong>School day</strong><em>Includes school hours and commute.</em></span>
                </label>
                <label class="yk-ps__mode-card">
                    <input type="radio" name="day_type" value="holiday" @checked($dayType === 'holiday') data-ps-day-type>
                    <span><strong>Holiday / free day</strong><em>More play and creative time; school blocks skipped.</em></span>
                </label>
            </div>
        </div>
    </div>
</div>

<div class="yk-ps__step" data-ps-step="1">
    <h2 class="yk-ps__step-title">Wake, school and bedtime</h2>
    <div class="yk-ps__field-grid">
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="wake_time">Wake time</label>
            <input class="yk-ps__input" type="time" id="wake_time" name="wake_time" value="{{ $old['wake_time'] ?? '07:00' }}" required>
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="bed_time">Bedtime</label>
            <input class="yk-ps__input" type="time" id="bed_time" name="bed_time" value="{{ $old['bed_time'] ?? '21:00' }}" required>
        </div>
        <div class="yk-ps__field" data-ps-school-field>
            <label class="yk-ps__label" for="school_start">School / daycare start</label>
            <input class="yk-ps__input" type="time" id="school_start" name="school_start" value="{{ $old['school_start'] ?? '08:30' }}" data-ps-school-input>
        </div>
        <div class="yk-ps__field" data-ps-school-field>
            <label class="yk-ps__label" for="school_end">School / daycare end</label>
            <input class="yk-ps__input" type="time" id="school_end" name="school_end" value="{{ $old['school_end'] ?? '14:30' }}" data-ps-school-input>
        </div>
        <div class="yk-ps__field" data-ps-school-field>
            <label class="yk-ps__label" for="commute_minutes">Commute <small>(each way)</small></label>
            <div class="yk-ps__unit"><input class="yk-ps__input" type="number" id="commute_minutes" name="commute_minutes" min="0" max="180" inputmode="numeric" value="{{ $old['commute_minutes'] ?? 0 }}"><span>min</span></div>
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="lunch_time">Lunch time <small>(optional)</small></label>
            <input class="yk-ps__input" type="time" id="lunch_time" name="lunch_time" value="{{ $old['lunch_time'] ?? '13:00' }}">
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="tuition_start">Extra activity start <small>(optional)</small></label>
            <input class="yk-ps__input" type="time" id="tuition_start" name="tuition_start" value="{{ $old['tuition_start'] ?? '' }}">
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="tuition_minutes">Extra activity duration</label>
            <div class="yk-ps__unit"><input class="yk-ps__input" type="number" id="tuition_minutes" name="tuition_minutes" min="0" max="240" inputmode="numeric" value="{{ $old['tuition_minutes'] ?? 0 }}"><span>min</span></div>
        </div>
    </div>
</div>

<div class="yk-ps__step" data-ps-step="2">
    <h2 class="yk-ps__step-title">Activities and preferences</h2>
    <p class="yk-ps__hint" data-ps-mode-hint>In auto mode these minutes are pre-filled from the age group. Adjust freely before generating.</p>

    <div class="yk-ps__quick-add" aria-label="Quick-add activity ideas">
        <p class="yk-ps__label">Quick-add activities</p>
        <div class="yk-ps__chip-row" data-ps-activity-suggestions>
            @foreach ($suggestions as $name)
                @if (! in_array($name, ['Wake Up', 'Sleep', 'School Time'], true))
                    <button type="button" class="yk-ps__chip-btn" data-ps-suggest-activity="{{ $name }}">{{ $name }}</button>
                @endif
            @endforeach
        </div>
        <ul class="yk-ps__extra-list" data-ps-extra-list aria-live="polite"></ul>
        <input type="hidden" name="extra_activities" id="extra_activities" value="{{ is_array($old['extra_activities'] ?? null) ? e(json_encode($old['extra_activities'])) : e($old['extra_activities'] ?? '[]') }}" data-ps-extra-json>
        <p class="yk-ps__hint">Selected activities become real schedule blocks with a default duration after you generate. You can edit them on the results screen.</p>
    </div>

    <div class="yk-ps__field-grid">
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="study_minutes">Homework / study</label>
            <div class="yk-ps__unit"><input class="yk-ps__input" type="number" id="study_minutes" name="study_minutes" min="0" max="300" inputmode="numeric" value="{{ $old['study_minutes'] ?? 45 }}" data-ps-pref="study"><span>min</span></div>
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="play_minutes">Outdoor play</label>
            <div class="yk-ps__unit"><input class="yk-ps__input" type="number" id="play_minutes" name="play_minutes" min="0" max="300" inputmode="numeric" value="{{ $old['play_minutes'] ?? 45 }}" data-ps-pref="play"><span>min</span></div>
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="screen_minutes">Screen time</label>
            <div class="yk-ps__unit"><input class="yk-ps__input" type="number" id="screen_minutes" name="screen_minutes" min="0" max="300" inputmode="numeric" value="{{ $old['screen_minutes'] ?? 30 }}" data-ps-pref="screen"><span>min</span></div>
        </div>
        <div class="yk-ps__field">
            <label class="yk-ps__label" for="family_minutes">Family time</label>
            <div class="yk-ps__unit"><input class="yk-ps__input" type="number" id="family_minutes" name="family_minutes" min="0" max="300" inputmode="numeric" value="{{ $old['family_minutes'] ?? 30 }}" data-ps-pref="family"><span>min</span></div>
        </div>
        <div class="yk-ps__field yk-ps__field--wide">
            <label class="yk-ps__label" for="preferences">Notes &amp; custom activities <small>(optional)</small></label>
            <textarea class="yk-ps__input yk-ps__textarea" id="preferences" name="preferences" rows="3" maxlength="500" placeholder="e.g. Piano at 5pm, quieter evenings, no screens before homework…">{{ $old['preferences'] ?? '' }}</textarea>
            <p class="yk-ps__hint">Up to 500 characters. Generated routines are suggestions—not medical advice.</p>
        </div>
    </div>
</div>
