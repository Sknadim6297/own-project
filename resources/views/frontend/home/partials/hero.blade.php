{{-- Poster: Pollianna Bonnett, Pexels License --}}
<section class="yk-hero yk-hero--soft" aria-labelledby="yuktione-home-title">
    <div class="yk-hero__glow yk-hero__glow--a" aria-hidden="true"></div>
    <div class="yk-hero__glow yk-hero__glow--b" aria-hidden="true"></div>

    <div class="yk-hero__grid">
        <div class="yk-hero__copy">
            <p class="yk-hero__eyebrow">Your Everyday Growth Partner</p>
            <h1 id="yuktione-home-title">
                <span class="yk-hero__title-line">Feel Better. Grow Further.</span>
                <span class="yk-hero__title-line">
                    Make <span class="yk-hero__title-accent">Better Choices.</span>
                </span>
            </h1>
            <p class="yk-hero__lead">
                Expert guidance, practical tools and a supportive community for your mind, body, career, business and life.
            </p>
            <div class="yk-hero__actions">
                <a class="yk-hero__btn yk-hero__btn--primary" href="{{ route('professionals') }}">
                    Find an Expert
                    <span class="yk-hero__btn-arrow" aria-hidden="true">→</span>
                </a>
                <a class="yk-hero__btn yk-hero__btn--ghost" href="{{ route('tools.index') }}">Explore Tools</a>
            </div>
        </div>

        <div class="yk-hero__video" data-hero-video>
            <img
                class="yk-hero__poster"
                src="{{ asset('frontend/assets/img/yuktione-hero-poster.jpg') }}"
                alt="A woman with her eyes closed, face lifted toward warm sunlight"
                width="1400"
                height="2100"
                fetchpriority="high"
            >
            <video class="yk-hero__player" preload="none" playsinline>
                <source src="{{ asset('frontend/assets/video/hero-video.mp4') }}" type="video/mp4">
            </video>
            <button class="yk-hero__play" type="button" data-hero-play aria-label="Play the YuktiOne introduction video">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M8.2 5.4v13.2L18.8 12 8.2 5.4Z" fill="currentColor"></path>
                </svg>
            </button>
        </div>

        @include('frontend.home.partials.find-your-way-forward')
    </div>
</section>
