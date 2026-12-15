@extends('layouts.layout')

@section('title', 'Calorie & Nutrition Tracker | YuktiOne')
@section('meta_description', 'Track daily calories and nutrition with YuktiOne’s Calorie & Nutrition Tracker.')
@section('body_class', 'yk-cal-page')

@php
    $authenticated = (bool) ($authenticated ?? false);
    $catalogueCount = (int) ($catalogueCount ?? 0);
    $cataloguePreview = (bool) ($cataloguePreview ?? false);
    $nutritionistUrl = route('professionals', ['service' => 'nutrition']);
    $loginUrl = route('login', ['role' => 'customer']);
    $profile = $profile ?? null;
    $calcConstants = $calcConstants ?? \App\Services\Nutrition\NutritionCalculator::clientConstants();
@endphp

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
@endpush

@section('content')
<div
    class="yk-cal"
    id="ykCalApp"
    data-authenticated="{{ $authenticated ? '1' : '0' }}"
    data-catalogue-count="{{ $catalogueCount }}"
    data-catalogue-preview="{{ $cataloguePreview ? '1' : '0' }}"
    data-login-url="{{ $loginUrl }}"
    data-nutritionist-url="{{ $nutritionistUrl }}"
    data-dashboard-url="{{ route('tools.nutrition') }}"
    data-search-url="{{ route('tools.nutrition.search') }}"
    data-goals-url="{{ route('tools.nutrition.goals') }}"
    data-goals-update-url="{{ route('tools.nutrition.goals.update') }}"
    data-profile-pending-url="{{ route('tools.nutrition.profile.pending') }}"
    data-insights-url="{{ route('tools.nutrition.insights') }}"
    data-api-search-url="{{ route('tools.nutrition.api.search') }}"
    data-api-ideas-url="{{ route('tools.nutrition.api.ideas') }}"
    data-api-frequent-url="{{ route('tools.nutrition.api.frequent') }}"
    data-api-brands-url="{{ route('tools.nutrition.api.brands') }}"
    data-api-food-url="{{ url('tools/nutrition/api/foods') }}"
    data-api-portion-url="{{ route('tools.nutrition.api.portion') }}"
    data-api-packs-url="{{ route('tools.nutrition.api.packs.index') }}"
    data-api-add-food-url="{{ route('tools.nutrition.api.add-food') }}"
    data-api-day-url="{{ route('tools.nutrition.api.day') }}"
    data-api-history-url="{{ route('tools.nutrition.api.history') }}"
    data-api-save-day-url="{{ route('tools.nutrition.api.save-day') }}"
    data-api-clear-day-url="{{ route('tools.nutrition.api.clear-day') }}"
    data-api-delete-day-url="{{ route('tools.nutrition.api.delete-day') }}"
    data-tracking-today="{{ $trackingToday ?? now('Asia/Kolkata')->toDateString() }}"
    data-screen="{{ $screen ?? '' }}"
    data-profile='@json($profile)'
    data-calc='@json($calcConstants)'
>
    <div class="wrap">
        <div class="top">
            <div class="brand">Yukti<em>One</em> <small>· Calorie &amp; Nutrition Tracker</small></div>
            <div class="nav">
                <button type="button" data-go="2" id="nToday">Today</button>
                <button type="button" data-go="1" id="nTarget">My target</button>
                <button type="button" data-go="3" id="nHist">History</button>
            </div>
        </div>

        <section id="s1" hidden>
            <div class="tg">
                <div class="tgh">
                    <div class="tgk">Your daily target</div>
                    <div class="tgn"><b id="tK"></b></div>
                    <div class="tgs">
                        <input type="range" id="ck" min="1000" max="4000" step="10" aria-label="Daily calorie target">
                        <div class="tgsl"><span>1,000</span><span id="sgMark"></span><span>4,000</span></div>
                        <div id="ownBox" hidden>
                            <p class="disc">You changed the suggested target. Do this only on a doctor’s or nutritionist’s advice. Below <span id="flK"></span> kcal a day is not safe without medical advice.</p>
                            <button type="button" class="lnk" id="resetT">↺ Use suggested target</button>
                        </div>
                    </div>
                    <div class="tgw" id="tWhy"></div>
                    <div class="tgm">
                        <div><i class="p"></i><b id="tP"></b><small>Protein</small></div>
                        <div><i class="cb"></i><b id="tC"></b><small>Carbs</small></div>
                        <div><i class="f"></i><b id="tF"></b><small>Fat</small></div>
                    </div>
                </div>
                <div class="tgb">
                    <div class="seg sx" id="sex">
                        <button type="button" data-v="f">♀ Woman</button>
                        <button type="button" data-v="m">♂ Man</button>
                    </div>
                    <div class="tg3">
                        <div>
                            <div class="fh"><b>Age</b><span id="vAge"></span></div>
                            <input type="range" id="age" min="18" max="80" step="1" aria-label="Age">
                        </div>
                        <div>
                            <div class="fh"><b>Height</b><span id="vH"></span></div>
                            <input type="range" id="ht" min="140" max="200" step="1" aria-label="Height">
                        </div>
                        <div>
                            <div class="fh"><b>Weight</b><span id="vW"></span></div>
                            <input type="range" id="wt" min="35" max="150" step="1" aria-label="Weight">
                        </div>
                    </div>
                    <div class="tgl">How active are you?</div>
                    <div class="seg ac" id="act">
                        <button type="button" data-v="0"><span>🪑</span>Sitting</button>
                        <button type="button" data-v="1"><span>🚶</span>Light</button>
                        <button type="button" data-v="2"><span>🏃</span>Active</button>
                        <button type="button" data-v="3"><span>🏋️</span>Very active</button>
                    </div>
                    <div class="hint" id="actHint"></div>
                    <button type="button" class="btn" id="startBtn">Start tracking →</button>
                    <p class="tgn2">For healthy adults. Pregnant, under 18 or a health condition? Ask a nutritionist first.</p>
                </div>
            </div>
        </section>

        <section id="s2" hidden>
            <div class="daynav">
                <button type="button" id="dPrev" aria-label="Previous day">‹</button>
                <b id="dLabel"></b>
                <button type="button" id="dNext" aria-label="Next day">›</button>
            </div>
            <div class="card">
                <div class="sum">
                    <div class="ring">
                        <svg viewBox="0 0 120 120" aria-hidden="true">
                            <circle cx="60" cy="60" r="52" fill="none" stroke="#eceef1" stroke-width="12"/>
                            <circle id="rg" cx="60" cy="60" r="52" fill="none" stroke="#2e9b5a" stroke-width="12" stroke-linecap="round" stroke-dasharray="326.7" stroke-dashoffset="326.7"/>
                        </svg>
                        <div class="c"><div><b id="eatK">0</b><small id="ofK">of 0 kcal</small></div></div>
                    </div>
                    <div>
                        <div class="left" id="leftT"></div>
                        <div class="mbar"><div class="fh"><b>Protein</b><span id="mP"></span></div><div class="track"><i class="p" id="bP"></i></div></div>
                        <div class="mbar"><div class="fh"><b>Carbs</b><span id="mC"></span></div><div class="track"><i class="cb" id="bC"></i></div></div>
                        <div class="mbar"><div class="fh"><b>Fat</b><span id="mF"></span></div><div class="track"><i class="f" id="bF"></i></div></div>
                        <div class="hint" id="mFib"></div>
                    </div>
                </div>
            </div>
            <div class="meals" id="meals"></div>
            <div class="tip" id="tip"></div>
            <div class="pro">
                <div>
                    <b>Want a meal plan that fits you?</b>
                    <div style="font-size:14px;opacity:.9">A nutritionist can turn this into a simple weekly plan.</div>
                </div>
                <a href="{{ $nutritionistUrl }}">Book a session with a nutritionist →</a>
            </div>
            <div class="attr" id="ykAttr">
                <p><b>Sources &amp; licence</b> Packaged foods include Open Food Facts India data under the Open Database License (ODbL) — keep derived data open and show “Data: Open Food Facts, ODbL”. Values are volunteer-entered from labels; check your pack. Home dishes use the Indian Nutrient Databank (INDB). Raw foods reference ICMR-NIN IFCT 2017. Brand and trademark names belong to their owners.</p>
                <p><b>Health note</b> For healthy adults. Not medical advice. Pregnant people, under 18s, or anyone with a health condition should ask a doctor or nutritionist first. Deep-fried and estimated dishes may need professional review. Unpublished draft catalogue foods (local preview) are not publicly approved.</p>
            </div>
        </section>

        <section id="s3" hidden>
            <h1 class="h">History</h1>
            <p class="lead" id="hLead"></p>
            <div class="card" id="hChartCard"><b>Last 7 days</b><svg class="chart" id="hChart" viewBox="0 0 700 220" role="img" aria-label="Seven day calorie chart"></svg></div>
            <div id="hList"></div>
            <div class="attr">
                <p>Saved days keep the calorie and macro targets from when you tapped Save. Editing My Target later does not rewrite those historical targets or past meal nutrient snapshots.</p>
            </div>
        </section>
    </div>

    <div class="cta" id="cta">
        <button type="button" class="p" id="bSave">Save</button>
        <button type="button" id="bEdit">Edit target</button>
        <button type="button" id="bHist">View history</button>
        <button type="button" id="bNew">New day</button>
    </div>

    <div class="sheet" id="sheet" hidden>
        <div class="sh">
            <div class="shh">
                <div class="row">
                    <h3 id="shT">Add food</h3>
                    <button type="button" class="close" id="shX" aria-label="Close">×</button>
                </div>
                <div id="pickHead">
                    <div class="sbox"><span>🔍</span><input class="search" id="q" type="search" placeholder="Search foods or brands" autocomplete="off"></div>
                    <div class="chips" id="cats"></div>
                    <div class="chips" id="brs" hidden></div>
                </div>
            </div>
            <div class="shb" id="shb"></div>
        </div>
    </div>
</div>
@endsection
