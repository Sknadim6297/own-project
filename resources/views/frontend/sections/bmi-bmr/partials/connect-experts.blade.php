@php
    $nutritionist = app(\App\Services\ExpertsDiscovery::class)->nutritionist();
    $fitnessTrainer = app(\App\Services\ExpertsDiscovery::class)->fitnessTrainer();
@endphp
<section class="yk-bmi__connect" aria-labelledby="bmi-connect-heading" data-bmi-connect>
    <h2 id="bmi-connect-heading" class="yk-bmi__section-title">Connect with an expert</h2>
    <p class="yk-bmi__connect-lead">Talk with a professional for personalised alignment. Educational estimates only.</p>
    <div class="yk-bmi__connect-tabs" role="tablist" aria-label="Expert type">
        <button type="button" class="yk-bmi__connect-tab is-active" role="tab" aria-selected="true" aria-controls="bmi-connect-nutrition" id="bmi-tab-nutrition" data-bmi-connect-tab="nutrition">Nutritionist</button>
        <button type="button" class="yk-bmi__connect-tab" role="tab" aria-selected="false" aria-controls="bmi-connect-fitness" id="bmi-tab-fitness" data-bmi-connect-tab="fitness">Fitness trainer</button>
    </div>
    <div class="yk-bmi__connect-panels">
        <div class="yk-bmi__connect-panel is-active" role="tabpanel" id="bmi-connect-nutrition" aria-labelledby="bmi-tab-nutrition" data-bmi-connect-panel="nutrition">
            <p>Get guidance on balanced eating patterns that fit your goals and lifestyle.</p>
            <a class="yk-bmi__btn" href="{{ $nutritionist['url'] }}">{{ $nutritionist['label'] }}</a>
        </div>
        <div class="yk-bmi__connect-panel" role="tabpanel" id="bmi-connect-fitness" aria-labelledby="bmi-tab-fitness" data-bmi-connect-panel="fitness" hidden>
            <p>Build sustainable movement habits with support from a fitness professional.</p>
            <a class="yk-bmi__btn" href="{{ $fitnessTrainer['url'] }}">{{ $fitnessTrainer['label'] }}</a>
        </div>
    </div>
</section>
<script src="{{ asset('frontend/assets/js/yuktione-bmi-bmr.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-bmi-bmr.js')) }}" defer></script>
