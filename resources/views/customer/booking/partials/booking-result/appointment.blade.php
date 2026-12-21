<section class="ykb-card ykb-appointment" aria-labelledby="ykb-appointment-title">
    <h2 class="ykb-card__title" id="ykb-appointment-title"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> {{ $title }}</h2>
    <div class="ykb-expert">
        <div class="ykb-photo">
            @if ($c['expert']['photo'])
                <img src="{{ $c['expert']['photo'] }}" alt="{{ $c['expert']['name'] }}" width="96" height="96" onerror="this.hidden=true;this.nextElementSibling.hidden=false;">
                <span hidden aria-hidden="true">{{ $c['expert']['initials'] }}</span>
            @else
                <span aria-hidden="true">{{ $c['expert']['initials'] }}</span>
            @endif
        </div>
        <div style="min-width:0">
            <p class="ykb-expert__name">{{ $c['expert']['name'] }}</p>
            @if ($c['expert']['service'])
                <p class="ykb-expert__service">{{ $c['expert']['service'] }}</p>
            @endif
        </div>
    </div>
    @if ($c['facts'])
        <dl class="ykb-facts">
            @foreach ($c['facts'] as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif
    <ul class="ykb-slots">
        @foreach ($c['sessions'] as $session)
            <li class="ykb-slot">
                @if (count($c['sessions']) > 1)
                    <span class="ykb-slot__label">Session {{ $loop->iteration }}</span>
                @endif
                <div class="ykb-slot__row">
                    <span class="ykb-slot__icon"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
                    <div><strong>{{ $session['date'] }}</strong><span>Appointment date</span></div>
                </div>
                <div class="ykb-slot__row">
                    <span class="ykb-slot__icon"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
                    <div>
                        <strong>{{ $session['time'] }}</strong>
                        <span>{{ $c['timezone'] }}@if ($session['minutes']) · {{ $session['minutes'] }} minutes @endif</span>
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
</section>
