@php
    $catalogue = $mindfulnessPracticesCatalogue ?? \App\Support\ParentingSpirituality\PsContent::mindfulnessCatalogue();
    $filters = \App\Support\ParentingSpirituality\PsContent::mindfulnessSelectionCategories();
    $durationLabels = \App\Support\ParentingSpirituality\PsContent::mindfulnessDurationLabels();
    $selectedId = (string) ($old['practice_id'] ?? '');
    $selectedDuration = (string) ($old['duration'] ?? '');
    $selectedPractice = collect($catalogue)->firstWhere('id', $selectedId);
@endphp
<div class="yk-ps__step is-active" data-ps-step="0">
    <div class="yk-ps__mf-intro">
        <p class="yk-ps__hint yk-ps__hint--block">Choose a short guided practice. Each instruction appears one sentence at a time. You can stop whenever you need to.</p>
        <div class="yk-ps__mf-filters" data-ps-mf-filters role="group" aria-label="Practice categories">
            <button type="button" class="yk-ps__chip-btn is-active" data-ps-mf-filter="all">All</button>
            @foreach ($filters as $key => $label)
                <button type="button" class="yk-ps__chip-btn" data-ps-mf-filter="{{ $key }}">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <fieldset class="yk-ps__question yk-ps__question--plain" data-ps-required-group>
        <legend class="yk-ps__sr-only"><span>Choose a practice</span></legend>
        <div class="yk-ps__mf-grid" data-ps-mf-grid>
            @foreach ($catalogue as $practice)
                <label class="yk-ps__mf-card" data-ps-mf-card data-category="{{ $practice['category'] }}">
                    <input
                        type="radio"
                        name="practice_id"
                        value="{{ $practice['id'] }}"
                        data-ps-mf-practice
                        data-durations='@json($practice['durations'])'
                        @checked($selectedId === $practice['id'])
                        required
                    >
                    <span class="yk-ps__mf-card-icon" aria-hidden="true">@include('frontend.sections.ps.partials.icon', ['name' => $practice['icon'] ?? 'leaf', 'size' => 22])</span>
                    <span class="yk-ps__mf-card-body">
                        <span class="yk-ps__mf-card-kicker">{{ $practice['category_label'] }}</span>
                        <strong class="yk-ps__mf-card-title">{{ $practice['name'] }}</strong>
                        <span class="yk-ps__mf-card-copy">{{ $practice['description'] }}</span>
                        <span class="yk-ps__mf-card-meta">
                            {{ implode(' · ', array_map(fn ($m) => $m.' min', $practice['durations'])) }}
                        </span>
                    </span>
                    <b class="yk-ps__tick" aria-hidden="true">@include('frontend.sections.ps.partials.icon', ['name' => 'check', 'size' => 12])</b>
                </label>
            @endforeach
        </div>
        <p class="yk-ps__empty" data-ps-mf-empty hidden>No practices in this category right now. Try another filter.</p>
    </fieldset>
</div>

<div class="yk-ps__step" data-ps-step="1">
    <fieldset class="yk-ps__question yk-ps__question--plain" data-ps-required-group>
        <legend><span>How long would you like to practise?</span></legend>
        <p class="yk-ps__hint" data-ps-mf-selected-name>
            @if ($selectedPractice)
                Selected: <strong>{{ $selectedPractice['name'] }}</strong>
            @else
                Select a practice first, then choose a duration.
            @endif
        </p>
        <div class="yk-ps__choice-grid yk-ps__choice-grid--3" data-ps-mf-durations>
            @foreach ($durationLabels as $mins => $hint)
                @php
                    $available = $selectedPractice ? in_array((int) $mins, $selectedPractice['durations'], true) : true;
                @endphp
                <label class="yk-ps__choice yk-ps__choice--stack" data-ps-mf-duration-option data-minutes="{{ $mins }}" @if (! $available) hidden @endif>
                    <input type="radio" name="duration" value="{{ $mins }}" @checked($selectedDuration === (string) $mins) @if ($available) required @else disabled @endif>
                    <span><strong>{{ $mins }}</strong> {{ $mins === 1 ? 'minute' : 'minutes' }}</span>
                    <small>{{ $hint }}</small>
                    <b class="yk-ps__tick" aria-hidden="true">@include('frontend.sections.ps.partials.icon', ['name' => 'check', 'size' => 12])</b>
                </label>
            @endforeach
        </div>
    </fieldset>
    <p class="yk-ps__hint yk-ps__hint--block">This practice is for general wellbeing and self-reflection. It is not a medical treatment. Stop anytime if you feel uncomfortable.</p>
</div>
