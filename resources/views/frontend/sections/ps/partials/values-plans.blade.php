@php
    $plans = array_values(is_array($result['user_plans'] ?? null) ? $result['user_plans'] : []);
    $total = count($plans);
    $completed = count(array_filter($plans, fn ($plan) => ! empty($plan['completed'])));
    $remaining = max(0, $total - $completed);
    $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
    $values = array_keys(\App\Support\ParentingSpirituality\PsContent::valueMappings());
@endphp
<section class="yk-ps__plans" aria-label="Your action plans">
    <h2 class="yk-ps__section-title">Your action plans</h2>
    <p class="yk-ps__hint yk-ps__hint--block">Write plans in your own words. Suggested prompts above are optional.</p>
    <div class="yk-ps__stats" aria-label="Action plan progress">
        <p><strong>{{ $total }}</strong> total</p>
        <p><strong>{{ $completed }}</strong> completed</p>
        <p><strong>{{ $remaining }}</strong> remaining</p>
        <p><strong>{{ $percent }}%</strong> complete</p>
    </div>
    @if ($total === 0)
        <p class="yk-ps__hint yk-ps__hint--block">No action plans yet. Add one when you are ready.</p>
    @endif
    @if (! empty($plansPostUrl))
        <ul class="yk-ps__cards">
            @foreach ($plans as $plan)
                <li class="yk-ps__card-item">
                    <div>
                        <p class="yk-ps__card-text">{{ $plan['text'] ?? '' }}</p>
                        <p class="yk-ps__card-label">
                            @if (! empty($plan['related_value'])) {{ $plan['related_value'] }} @endif
                            @if (! empty($plan['target_date'])) · Target {{ $plan['target_date'] }} @endif
                            · {{ ! empty($plan['completed']) ? 'Completed' : 'Open' }}
                        </p>
                        <form method="post" action="{{ $plansPostUrl }}" class="yk-ps__plan-edit">
                            @csrf
                            <input type="hidden" name="plan_action" value="update">
                            <input type="hidden" name="plan_id" value="{{ $plan['id'] ?? '' }}">
                            <label class="visually-hidden" for="plan-text-{{ $plan['id'] ?? $loop->index }}">Plan text</label>
                            <input class="yk-ps__input" id="plan-text-{{ $plan['id'] ?? $loop->index }}" name="plan_text" value="{{ $plan['text'] ?? '' }}" maxlength="500" required>
                            <label class="visually-hidden" for="plan-value-{{ $plan['id'] ?? $loop->index }}">Related value</label>
                            <select class="yk-ps__input" id="plan-value-{{ $plan['id'] ?? $loop->index }}" name="related_value">
                                <option value="">No related value</option>
                                @foreach ($values as $value)
                                    <option value="{{ $value }}" @selected(($plan['related_value'] ?? '') === $value)>{{ $value }}</option>
                                @endforeach
                            </select>
                            <label class="visually-hidden" for="plan-date-{{ $plan['id'] ?? $loop->index }}">Target date</label>
                            <input class="yk-ps__input" id="plan-date-{{ $plan['id'] ?? $loop->index }}" type="date" name="target_date" value="{{ $plan['target_date'] ?? '' }}">
                            <button class="yk-ps__btn yk-ps__btn--ghost" type="submit">Save plan</button>
                        </form>
                        <form method="post" action="{{ $plansPostUrl }}">
                            @csrf
                            <input type="hidden" name="plan_action" value="{{ ! empty($plan['completed']) ? 'reopen' : 'complete' }}">
                            <input type="hidden" name="plan_id" value="{{ $plan['id'] ?? '' }}">
                            <button class="yk-ps__btn yk-ps__btn--ghost" type="submit">{{ ! empty($plan['completed']) ? 'Reopen' : 'Mark complete' }}</button>
                        </form>
                        <form method="post" action="{{ $plansPostUrl }}" onsubmit="return confirm('Delete this action plan?');">
                            @csrf
                            <input type="hidden" name="plan_action" value="delete">
                            <input type="hidden" name="plan_id" value="{{ $plan['id'] ?? '' }}">
                            <button class="yk-ps__btn yk-ps__btn--ghost" type="submit">Delete</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
        <form method="post" action="{{ $plansPostUrl }}" class="yk-ps__field">
            @csrf
            <input type="hidden" name="plan_action" value="add">
            <label class="yk-ps__label" for="new-plan-text">New action plan</label>
            <textarea class="yk-ps__input yk-ps__textarea" id="new-plan-text" name="plan_text" rows="3" maxlength="500" required placeholder="Write what you want to do"></textarea>
            <label class="yk-ps__label" for="new-plan-value">Related value <small>(optional)</small></label>
            <select class="yk-ps__input" id="new-plan-value" name="related_value">
                <option value="">No related value</option>
                @foreach ($values as $value)
                    <option value="{{ $value }}">{{ $value }}</option>
                @endforeach
            </select>
            <label class="yk-ps__label" for="new-plan-date">Target date <small>(optional)</small></label>
            <input class="yk-ps__input" id="new-plan-date" type="date" name="target_date">
            <button class="yk-ps__btn" type="submit">Add action plan</button>
        </form>
    @endif
</section>
