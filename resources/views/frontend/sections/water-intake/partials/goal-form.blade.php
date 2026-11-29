@php
    $currentGoal = old('daily_goal_ml', $settings->daily_goal_ml ?? \App\Support\WaterIntake\WaterIntakeCatalog::DEFAULT_GOAL_ML);
    $currentUnit = old('display_unit', $settings->display_unit ?? 'ml');
@endphp
<form method="post" action="{{ route('tools.water-intake.goal.update') }}" class="yk-water__goal-form" data-water-submit-once data-wi-goal-form>
    @csrf
    <fieldset class="yk-water__field">
        <legend>Goal shortcuts</legend>
        <div class="yk-water__goal-presets" role="group" aria-label="Daily goal presets">
            @foreach ($goalPresets as $presetMl)
                <button type="button" class="yk-water__preset" data-wi-goal-preset="{{ $presetMl }}">{{ number_format($presetMl) }} ml</button>
            @endforeach
        </div>
        <p class="yk-water__note yk-water__note--tight">Shortcuts only—not medical advice. Choose Custom below for any amount in range.</p>
    </fieldset>
    <div class="yk-water__log-grid">
        <div class="yk-water__field">
            <label for="goal-ml">Daily goal (ml)</label>
            <input id="goal-ml" type="number" name="daily_goal_ml" min="{{ $goalMin }}" max="{{ $goalMax }}" step="1" value="{{ $currentGoal }}" required inputmode="numeric">
            <p class="yk-water__note yk-water__note--tight">Allowed range: {{ number_format($goalMin) }}–{{ number_format($goalMax) }} ml.</p>
        </div>
        <div class="yk-water__field">
            <label for="display-unit">Display unit</label>
            <select id="display-unit" name="display_unit">
                <option value="ml" @selected($currentUnit === 'ml')>Millilitres (ml)</option>
                <option value="L" @selected($currentUnit === 'L')>Litres (L)</option>
            </select>
        </div>
    </div>
    <div class="yk-water__actions">
        <button class="yk-water__btn" type="submit">{{ $submitLabel ?? 'Save goal' }}</button>
    </div>
</form>
