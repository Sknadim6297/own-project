{{--
    Home Programmes showcase — driven by admin All Events (approved + show on homepage).
--}}
@php
    $programmes = collect($showcaseProgrammes ?? []);
    $enabled = config('yuktione.programmes_enabled');
    if (! $enabled) {
        $programmes = $programmes->take(3);
    }
@endphp

<section class="yk-prog-show" aria-labelledby="yk-prog-show-title">
    <div class="yk-prog-show__container">
        <div class="yk-prog-show__panel">
            <span class="yk-prog-show__swoosh" aria-hidden="true"></span>

            <div class="yk-prog-show__intro">
                <span class="yk-prog-show__icon" aria-hidden="true">
                    <svg viewBox="0 0 32 32" focusable="false">
                        <rect x="4" y="6" width="24" height="22" rx="4.5"/>
                        <path d="M10 3.5v5M22 3.5v5M4 13h24"/>
                        <path d="M10.5 18h.01M16 18h.01M21.5 18h.01M10.5 23h.01M16 23h.01M21.5 23h.01" stroke-width="2.4"/>
                    </svg>
                </span>
                <h2 class="yk-prog-show__title" id="yk-prog-show-title"><x-yuktione.two-tone text="Programmes" :words="1" /></h2>
                <p class="yk-prog-show__lead">Structured guidance, practical learning and long-term transformation.</p>
                <a class="yk-prog-show__all" @if ($enabled) href="{{ route('programmes.index') }}" @else role="button" tabindex="0" data-programme-preview aria-describedby="programme-soon" @endif>
                    View All Programmes
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 12h15M13 6l6 6-6 6"/></svg>
                </a>
            </div>

            @if ($programmes->isEmpty())
                <p class="yk-prog-show__empty">New programmes coming soon.</p>
            @else
                <ul class="yk-prog-show__cards">
                    @foreach ($programmes as $programme)
                        @php
                            $title = trim((string) ($programme->heading ?? ''));
                            $meta = trim((string) ($programme->mini_heading ?? ''));
                            $imagePath = ltrim((string) ($programme->card_image ?? ''), '/');
                            $publicFallbacks = [
                                'frontend/assets/img/programmes/programme-calm.jpg',
                                'frontend/assets/img/programmes/programme-career.jpg',
                                'frontend/assets/img/programmes/programme-habits.jpg',
                            ];
                            $fallbackUrl = asset($publicFallbacks[$loop->index % count($publicFallbacks)]);
                            $imageUrl = $fallbackUrl;

                            // Match live: use the admin card_image whenever a storage file is present.
                            if ($imagePath !== '' && \Illuminate\Support\Str::startsWith($imagePath, ['http://', 'https://'])) {
                                $imageUrl = $imagePath;
                            } elseif ($imagePath !== '') {
                                $storagePath = \Illuminate\Support\Str::startsWith($imagePath, 'storage/')
                                    ? \Illuminate\Support\Str::after($imagePath, 'storage/')
                                    : $imagePath;
                                $onDisk = \Illuminate\Support\Facades\Storage::disk('public')->exists($storagePath)
                                    || is_file(public_path('storage/'.$storagePath));
                                if ($onDisk) {
                                    // Root-relative avoids APP_URL host/port mismatches.
                                    $imageUrl = '/storage/'.$storagePath;
                                }
                            }
                            $onErrorFallback = asset($publicFallbacks[($loop->index + 1) % count($publicFallbacks)]);
                        @endphp
                        <li>
                            <a class="yk-prog-card" @if ($enabled) href="{{ route('programmes.show', $programme->id) }}" @else role="button" tabindex="0" data-programme-preview aria-describedby="programme-soon" @endif>
                                <span class="yk-prog-card__media">
                                    <img
                                        src="{{ $imageUrl }}"
                                        alt="{{ $title }}"
                                        width="720"
                                        height="360"
                                        loading="lazy"
                                        decoding="async"
                                        data-prog-card-image="1"
                                        onerror="this.onerror=null;this.src='{{ $onErrorFallback }}';"
                                    >
                                </span>
                                <h3 class="yk-prog-card__title">{{ $title }}</h3>
                                <p class="yk-prog-card__meta">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M6 7.5h12a1.5 1.5 0 0 1 1.5 1.5v9A1.5 1.5 0 0 1 18 19.5H6A1.5 1.5 0 0 1 4.5 18V9A1.5 1.5 0 0 1 6 7.5Z"/>
                                        <path d="M9 7.5V6a1.5 1.5 0 0 1 1.5-1.5h3A1.5 1.5 0 0 1 15 6v1.5"/>
                                    </svg>
                                    @if ($meta !== '')
                                        <span>{{ $meta }}</span>
                                        <span class="yk-prog-card__dot" aria-hidden="true">&bull;</span>
                                    @endif
                                    <span>Self-paced</span>
                                </p>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="yk-prog-show__dots" aria-hidden="true">
                    @foreach ($programmes as $programme)
                        <span></span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>

@unless ($enabled)
    <div id="programme-soon" class="yk-programme-soon" role="status" aria-live="polite">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
            <path d="M7 20a5 5 0 1 1 1-10 6 6 0 0 1 11 3 3.5 3.5 0 0 1-1 7Z" fill="white"/>
            <path d="M5 2v5M2.5 4.5h5M19 3v4M17 5h4"/>
        </svg>
        <strong>Coming Soon</strong>
    </div>
@endunless

@push('scripts')
    <script>
        (function () {
            const root = document.querySelector('.yk-prog-show');
            const notice = document.getElementById('programme-soon');
            if (root && notice) {
                let hideTimer;
                const hide = () => {
                    clearTimeout(hideTimer);
                    notice.classList.remove('is-visible');
                };
                root.querySelectorAll('[data-programme-preview]').forEach(item => {
                    const show = () => {
                        clearTimeout(hideTimer);
                        item.appendChild(notice);
                        notice.classList.add('is-visible');
                    };
                    const dismiss = () => {
                        if (notice.parentElement === item) hide();
                    };
                    item.addEventListener('mouseenter', show);
                    item.addEventListener('mouseleave', dismiss);
                    item.addEventListener('focus', show);
                    item.addEventListener('blur', dismiss);
                    item.addEventListener('click', event => {
                        show();
                        if (event.pointerType === 'touch' || !item.matches(':hover')) {
                            hideTimer = setTimeout(dismiss, 2400);
                        }
                    });
                    item.addEventListener('keydown', event => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            show();
                        }
                        if (event.key === 'Escape') dismiss();
                    });
                });
            }
            const track = root && root.querySelector('.yk-prog-show__cards');
            const dots = root ? [...root.querySelectorAll('.yk-prog-show__dots span')] : [];
            if (!track || !dots.length) return;

            const update = () => {
                const cards = [...track.children];
                let active = 0;
                let best = Infinity;
                cards.forEach((card, index) => {
                    const distance = Math.abs(card.offsetLeft - track.offsetLeft - track.clientLeft - parseFloat(getComputedStyle(track).paddingLeft || '0') - track.scrollLeft);
                    if (distance < best) {
                        best = distance;
                        active = index;
                    }
                });
                dots.forEach((dot, index) => dot.classList.toggle('is-active', index === active));
            };

            track.addEventListener('scroll', () => window.requestAnimationFrame(update), { passive: true });
            window.addEventListener('resize', update);
            update();

            // Auto-advance every 3 seconds on phones; loops back to the first card.
            // Pauses while the user touches/hovers or focuses the row, and never runs with reduced motion.
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
            const isSwipeRow = () => window.matchMedia('(max-width: 640px)').matches && track.scrollWidth > track.clientWidth + 1;
            let paused = false;
            // Scroll offset that lines a card up with the row's padding edge (matches scroll-padding in CSS).
            const offsetFor = (card) => card.offsetLeft - track.offsetLeft - track.clientLeft - parseFloat(getComputedStyle(track).paddingLeft || '0');
            const advance = () => {
                if (paused || reduceMotion.matches || !isSwipeRow()) return;
                const current = track.scrollLeft;
                const maxScroll = track.scrollWidth - track.clientWidth;
                const next = [...track.children].find((card) => offsetFor(card) - current > 8);
                if (!next || current >= maxScroll - 2) {
                    track.scrollTo({ left: 0, behavior: 'smooth' });
                    return;
                }
                track.scrollTo({ left: offsetFor(next), behavior: 'smooth' });
            };
            let timer = window.setInterval(advance, 3000);
            const pause = () => { paused = true; };
            const resume = () => { paused = false; };
            track.addEventListener('pointerdown', pause, { passive: true });
            track.addEventListener('pointerup', resume, { passive: true });
            track.addEventListener('pointerleave', resume, { passive: true });
            track.addEventListener('mouseenter', pause);
            track.addEventListener('mouseleave', resume);
            track.addEventListener('focusin', pause);
            track.addEventListener('focusout', resume);
            window.addEventListener('pagehide', () => window.clearInterval(timer));
        })();
    </script>
@endpush
