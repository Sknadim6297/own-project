@php
    $blocks = $result['blocks'] ?? [];
    $suggestions = $result['activity_suggestions'] ?? \App\Support\ParentingSpirituality\PsContent::routineActivitySuggestions();
    $durations = $result['default_durations'] ?? \App\Support\ParentingSpirituality\PsContent::routineDefaultDurations();
    $updateRoute = isset($tool['route']) ? route($tool['route'].'.update-schedule') : route('tools.ps.routine-planner.update-schedule');
    $wake = $inputs['wake_time'] ?? '07:00';
    $bed = $inputs['bed_time'] ?? '21:00';
    $schoolStart = $inputs['school_start'] ?? '';
    $schoolEnd = $inputs['school_end'] ?? '';
    $dayType = $result['day_type'] ?? ($inputs['day_type'] ?? 'school');
@endphp
<section class="yk-ps__editor" data-ps-routine-editor
    data-wake="{{ $wake }}"
    data-bed="{{ $bed }}"
    data-day-type="{{ $dayType }}"
    data-school-start="{{ $schoolStart }}"
    data-school-end="{{ $schoolEnd }}"
    data-durations='@json($durations)'
>
    <div class="yk-ps__editor-head">
        <h2 class="yk-ps__section-title">Edit daily schedule</h2>
        <p class="yk-ps__hint">Change names, times or duration. Add or remove activities, then apply to refresh the preview. Overlaps are blocked.</p>
    </div>

    <div class="yk-ps__quick-add yk-ps__quick-add--editor" aria-label="Quick-add activities">
        <p class="yk-ps__label">Quick-add activity</p>
        <div class="yk-ps__chip-row" data-ps-editor-suggestions>
            @foreach ($suggestions as $name)
                @if (! in_array($name, ['Wake Up', 'Sleep', 'School Time'], true))
                    <button type="button" class="yk-ps__chip-btn" data-ps-editor-add="{{ $name }}">{{ $name }}</button>
                @endif
            @endforeach
        </div>
        <div class="yk-ps__editor-custom">
            <input class="yk-ps__input" type="text" maxlength="80" placeholder="Custom activity name" data-ps-custom-name aria-label="Custom activity name">
            <input class="yk-ps__input yk-ps__input--short" type="number" min="5" max="300" value="30" data-ps-custom-duration aria-label="Duration in minutes">
            <button type="button" class="yk-ps__btn yk-ps__btn--sm" data-ps-custom-add>Add</button>
        </div>
    </div>

    <p class="yk-ps__error" role="alert" data-ps-editor-error hidden></p>

    <form method="post" action="{{ $updateRoute }}" data-ps-editor-form>
        @csrf
        <input type="hidden" name="blocks_json" value="" data-ps-blocks-json>
        <ol class="yk-ps__editor-list" data-ps-editor-list>
            @foreach ($blocks as $index => $block)
                <li class="yk-ps__editor-row" data-ps-editor-row data-id="{{ $block['id'] ?? ('b'.$index) }}">
                    <span class="yk-ps__editor-handle" title="Drag order" aria-hidden="true">⋮⋮</span>
                    <div class="yk-ps__editor-fields">
                        <label class="yk-ps__sr-only">Activity name</label>
                        <input class="yk-ps__input" type="text" maxlength="80" value="{{ $block['label'] }}" data-ps-field="label" required>
                        <label class="yk-ps__sr-only">Start</label>
                        <input class="yk-ps__input" type="time" value="{{ $block['start'] }}" data-ps-field="start" required>
                        <label class="yk-ps__sr-only">Duration (minutes)</label>
                        <input class="yk-ps__input yk-ps__input--short" type="number" min="0" max="720" value="{{ (int) ($block['duration'] ?? 0) }}" data-ps-field="duration" aria-label="Duration minutes">
                        <label class="yk-ps__sr-only">End</label>
                        <input class="yk-ps__input" type="time" value="{{ $block['end'] }}" data-ps-field="end" required>
                        <input type="hidden" value="{{ $block['type'] ?? 'flexible' }}" data-ps-field="type">
                        <em class="yk-ps__chip yk-ps__chip--{{ $block['type'] ?? 'flexible' }}">{{ $typeLabels[$block['type'] ?? ''] ?? ($block['type'] ?? 'flexible') }}</em>
                    </div>
                    <div class="yk-ps__editor-actions">
                        <button type="button" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost" data-ps-move-up aria-label="Move up">↑</button>
                        <button type="button" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost" data-ps-move-down aria-label="Move down">↓</button>
                        <button type="button" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost yk-ps__btn--danger" data-ps-remove aria-label="Remove activity">Remove</button>
                    </div>
                </li>
            @endforeach
        </ol>

        <div class="yk-ps__actions yk-ps__actions--editor">
            <button type="submit" class="yk-ps__btn" data-ps-apply-schedule>Apply schedule changes</button>
            <button type="button" class="yk-ps__btn yk-ps__btn--ghost" data-ps-sort-chrono>Sort by time</button>
        </div>
    </form>

    <h3 class="yk-ps__section-title">Live preview</h3>
    <ol class="yk-ps__timeline" data-ps-editor-preview>
        @foreach ($blocks as $block)
            <li class="yk-ps__tl-item yk-ps__tl-item--{{ $block['type'] }}">
                <span class="yk-ps__time">{{ $block['start'] }}@if ($block['end'] !== $block['start'])<small>– {{ $block['end'] }}</small>@endif</span>
                <span class="yk-ps__tl-dot" aria-hidden="true"></span>
                <span class="yk-ps__tl-body">
                    <strong>{{ $block['label'] }}</strong>
                    <em class="yk-ps__chip yk-ps__chip--{{ $block['type'] }}">{{ $typeLabels[$block['type']] ?? $block['type'] }}</em>
                </span>
            </li>
        @endforeach
    </ol>
</section>

<template id="ps-editor-row-template">
    <li class="yk-ps__editor-row" data-ps-editor-row data-id="">
        <span class="yk-ps__editor-handle" aria-hidden="true">⋮⋮</span>
        <div class="yk-ps__editor-fields">
            <input class="yk-ps__input" type="text" maxlength="80" value="" data-ps-field="label" required>
            <input class="yk-ps__input" type="time" value="07:00" data-ps-field="start" required>
            <input class="yk-ps__input yk-ps__input--short" type="number" min="0" max="720" value="30" data-ps-field="duration" aria-label="Duration minutes">
            <input class="yk-ps__input" type="time" value="07:30" data-ps-field="end" required>
            <input type="hidden" value="flexible" data-ps-field="type">
            <em class="yk-ps__chip yk-ps__chip--flexible">Flexible</em>
        </div>
        <div class="yk-ps__editor-actions">
            <button type="button" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost" data-ps-move-up aria-label="Move up">↑</button>
            <button type="button" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost" data-ps-move-down aria-label="Move down">↓</button>
            <button type="button" class="yk-ps__btn yk-ps__btn--sm yk-ps__btn--ghost yk-ps__btn--danger" data-ps-remove aria-label="Remove activity">Remove</button>
        </div>
    </li>
</template>
