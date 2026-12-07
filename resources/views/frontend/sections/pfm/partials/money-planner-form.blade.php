@php
    $value = fn (string $key, $default) => old($key, $old[$key] ?? $default);
    $income = (float) $value('monthly_income', 100000);
    $needs = (float) $value('essential_expenses', 50000);
    $wants = (float) $value('lifestyle_expenses', 15000) + (float) $value('other_recurring', 0);
    $emis = (float) $value('emis', 0);
    $investments = (float) $value('investments', 10000);
@endphp
<div class="yk-mmp">
    <div class="yk-mmp__card">
        @if ($editing)
            <p class="yk-mmp__notice" role="status">Editing saved calculation #{{ $editingId }} · changes are not saved until you Save Changes</p>
        @elseif (! empty($latestSaved))
            <div class="yk-mmp__quick-links">
                <span>You have a saved calculation.</span>
                <a href="{{ route($tool['route'].'.history.show', $latestSaved) }}">Show Saved</a>
                <a href="{{ route($tool['route'].'.history') }}">View History</a>
                @include('frontend.sections.pfm.partials.new-calculation-action', [
                    'tool' => $tool,
                    'toolKey' => $toolKey,
                    'confirm' => (bool) ($unsavedWork ?? false),
                    'buttonClass' => 'yk-mmp__quick-action',
                ])
            </div>
        @elseif ($hasResult)
            <div class="yk-mmp__quick-links">
                <span>You have a recent unsaved result.</span>
                <a href="{{ route($tool['route'].'.results') }}">View results</a>
                @include('frontend.sections.pfm.partials.new-calculation-action', [
                    'tool' => $tool,
                    'toolKey' => $toolKey,
                    'confirm' => true,
                    'buttonClass' => 'yk-mmp__quick-action',
                ])
            </div>
        @endif
        @if (session('status'))
            <p class="yk-mmp__notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p class="yk-mmp__error" role="alert">{{ $errors->first() }}</p>
        @endif
        <form method="post" action="{{ route($tool['route'].'.calculate') }}" data-pfm-form autocomplete="off" novalidate>
            @csrf
            <input type="hidden" name="monthly_income" value="{{ $income }}">
            <input type="hidden" name="essential_expenses" value="{{ $needs }}">
            <input type="hidden" name="lifestyle_expenses" value="{{ $wants }}">
            <input type="hidden" name="emis" value="{{ $emis }}">
            <input type="hidden" name="other_recurring" value="0">
            <input type="hidden" name="investments" value="{{ $investments }}">

            <section class="yk-mmp__screen">
                <div class="yk-mmp__heading">
                    <h1>{{ $editing ? 'Edit Calculation · Monthly money planner' : 'Monthly money planner' }}</h1>
                    <a class="yk-mmp__text-link" href="{{ route($tool['route'].'.history') }}" aria-label="View saved plans">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        History
                    </a>
                </div>
                <div class="yk-mmp__hero">
                    <div>
                        <h2>Where does your money go?</h2>
                        <p>Plan your month in <b>2 quick steps</b> and see your <b>free cash</b>.</p>
                    </div>
                    <svg class="yk-mmp__hero-art" viewBox="0 0 120 80" aria-hidden="true"><rect x="4" y="30" width="44" height="20" rx="6"/><rect x="50" y="30" width="22" height="20" rx="6"/><rect x="74" y="30" width="12" height="20" rx="6"/><rect x="88" y="30" width="28" height="20" rx="6"/></svg>
                </div>

                <div class="yk-mmp__section">
                    <div class="yk-mmp__context">
                        <div class="yk-mmp__section-title">
                            <span class="yk-mmp__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/></svg></span>
                            <span><small>Step 1 of 2</small><b>Money in each month</b><span>Take-home, after tax</span></span>
                        </div>
                        <div class="yk-mmp__chips" id="mmp-chips">
                            @foreach ([25000, 50000, 100000, 200000] as $amount)
                                <button class="yk-mmp__chip" type="button" data-income="{{ $amount }}">₹{{ $amount >= 100000 ? rtrim(rtrim(number_format($amount / 100000, 1), '0'), '.').'L' : number_format($amount / 1000).'K' }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="yk-mmp__controls">
                        <div class="yk-mmp__field">
                            <div class="yk-mmp__field-head"><label for="mmp-income">Income</label><output id="mmp-income-value"></output></div>
                            <input type="range" id="mmp-income" min="0" max="1000" value="0" data-amount="monthly_income" data-kind="income" aria-label="Monthly take-home income">
                        </div>
                    </div>
                </div>

                <div class="yk-mmp__section">
                    <div class="yk-mmp__context">
                        <div class="yk-mmp__section-title">
                            <span class="yk-mmp__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9v9z"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15z"/></svg></span>
                            <span><small>Step 2 of 2</small><b>Where does it go?</b></span>
                        </div>
                        <p class="yk-mmp__guide"><b>Needs:</b> rent, groceries, bills, school fees<br><b>Wants:</b> eating out, shopping, trips<br><b>Investments:</b> SIP, PPF, RD</p>
                    </div>
                    <div class="yk-mmp__controls">
                        @foreach ([
                            'essential_expenses' => ['Needs', '#3d434d', $needs],
                            'lifestyle_expenses' => ['Wants', '#d9709d', $wants],
                            'emis' => ['EMIs', '#e7a83a', $emis],
                            'investments' => ['Investments', '#8f96a1', $investments],
                        ] as $key => [$label, $color, $amount])
                            <div class="yk-mmp__field">
                                <div class="yk-mmp__field-head">
                                    <label for="mmp-{{ $key }}"><i style="background:{{ $color }}"></i>{{ $label }}</label>
                                    <output id="mmp-{{ $key }}-value"></output>
                                </div>
                                <input type="range" id="mmp-{{ $key }}" min="0" max="1000" value="0" data-amount="{{ $key }}" data-kind="amount" aria-label="{{ $label }}">
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="yk-mmp__story" id="mmp-story-box">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2"/><circle cx="12" cy="12.5" r="2.5"/></svg>
                    <div class="yk-mmp__story-content"><p id="mmp-story"></p><div class="yk-mmp__mini" id="mmp-mini"></div></div>
                </div>
                <button class="yk-mmp__primary" type="submit">{{ $editing ? 'Recalculate' : 'See my result' }}</button>
            </section>
        </form>
        @if ($editing)
            <div class="yk-mmp__edit-actions">
                <form method="post" action="{{ route($tool['route'].'.cancel-edit') }}" onsubmit="return confirm('Discard unsaved edits? The saved calculation will not change.');">
                    @csrf
                    <button class="yk-mmp__action" type="submit">Cancel Edit</button>
                </form>
                @include('frontend.sections.pfm.partials.new-calculation-action', [
                    'tool' => $tool,
                    'toolKey' => $toolKey,
                    'confirm' => true,
                    'buttonClass' => 'yk-mmp__action',
                ])
            </div>
        @endif
    </div>
</div>
