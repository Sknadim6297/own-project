@php
    /** Journey HTML s5 .sum — What your cards say together. */
    $journey = $reading['journey'] ?? null;
    $cards = $reading['cards'] ?? [];
    $isThree = ($reading['spread_type'] ?? '') === 'three';
    $expertUrl = $discovery['url'] ?? route('professionals', ['category' => 'astrology-tarot']);
    $expertLabel = $discovery['label'] ?? 'Talk to a tarot expert';
@endphp
@if (is_array($journey))
<section class="yk-tarot__sum" data-tarot-journey-results aria-labelledby="tarot-sum-heading">
    <div class="yk-tarot__sum-sh">
        <i aria-hidden="true">✨</i>
        <div>
            <b id="tarot-sum-heading">What your cards say together</b>
            <small>{{ $journey['subtitle'] ?? '' }}</small>
        </div>
    </div>

    <div class="yk-tarot__sum-steps{{ $isThree ? '' : ' is-one' }}">
        @foreach ($journey['steps'] ?? [] as $si => $step)
            @if ($si > 0 && $isThree)
                <div class="yk-tarot__sum-arr" aria-hidden="true">→</div>
            @endif
            <div class="yk-tarot__st">
                <div class="yk-tarot__st-tp">
                    <div class="yk-tarot__st-th{{ ! empty($step['is_reversed']) ? ' is-rev' : '' }}">
                        @php $thumb = \App\Support\Tarot\TarotUi::imageUrl($step['image_path'] ?? null); @endphp
                        @if ($thumb)
                            <img src="{{ $thumb }}" alt="" loading="lazy" decoding="async">
                        @endif
                    </div>
                    <div>
                        <em>{{ $step['label'] ?? '' }}</em>
                        <strong>{{ $step['name'] ?? '' }}</strong>
                        @if (! empty($step['reversed_note']))
                            <span class="yk-tarot__st-rv">{{ $step['reversed_note'] }}</span>
                        @endif
                    </div>
                </div>
                <p>{{ $step['line'] ?? '' }}</p>
                <p class="yk-tarot__st-rq">💭 {{ $step['reflect'] ?? '' }}</p>
            </div>
        @endforeach
    </div>

    @if (! empty($journey['next_step']))
        <div class="yk-tarot__sum-next">
            <small>{{ $journey['next_step']['title'] ?? 'Your next step' }}</small>
            <b>{{ $journey['next_step']['body'] ?? '' }}</b>
            <span>{{ $journey['next_step']['hint'] ?? '' }}</span>
        </div>
    @endif

    @if (! empty($journey['patterns']))
        <div class="yk-tarot__sum-pats">
            @foreach ($journey['patterns'] as $pat)
                <div class="yk-tarot__pat">
                    <span>
                        <b>{{ $pat['title'] ?? '' }}</b>
                        {{ $pat['body'] ?? '' }}
                    </span>
                </div>
            @endforeach
        </div>
    @endif

    @if (! empty($journey['actions']['items']))
        @php
            $actionKey = 'tarot.actions.'.($reading['completion_key'] ?? session(\App\Services\TarotDraft::KEY.'.completion_key') ?? 'draft');
        @endphp
        <div
            class="yk-tarot__sum-todo"
            data-tarot-todo
            data-tarot-todo-key="{{ md5((string) ($reading['completion_key'] ?? ($reading['id'] ?? 'draft')).'|'.implode(',', array_column($cards, 'card_id'))) }}"
        >
            <b>{{ $journey['actions']['heading'] ?? '' }}</b>
            <div class="yk-tarot__tl3{{ $isThree ? '' : ' is-one' }}">
                @foreach ($journey['actions']['items'] as $item)
                    <label>
                        <input type="checkbox" data-n="{{ (int) ($item['n'] ?? 1) }}" data-tarot-todo-item>
                        <span>{{ $item['text'] ?? '' }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    @endif

    <details class="yk-tarot__sum-story">
        <summary>Read it as one story</summary>
        <p>{{ $journey['story'] ?? '' }}</p>
    </details>

    <div class="yk-tarot__sum-deep">
        <span>Want to talk it through with someone?</span>
        <a href="{{ $expertUrl }}" data-tarot-cta="expert">Talk to a tarot expert →</a>
    </div>
</section>
@endif
