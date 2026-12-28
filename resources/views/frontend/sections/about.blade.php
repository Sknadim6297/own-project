@extends('layouts.layout')

@section('title', 'About Us | YuktiOne')
@section('meta_description', 'YuktiOne connects individuals and businesses with professionals across career, wellness, lifestyle, and other specialized services.')

@section('content')
@php
    $heroImage = $aboutImage ?: $storyImage;
    $storyPhoto = $storyImage ?: $aboutImage;
    $showStoryPhoto = $storyPhoto && $storyPhoto !== $heroImage;

    $reasons = [
        ['icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="3"/><path d="M19 8v6M22 11h-6"/>', 'title' => 'Trusted Professionals', 'text' => 'Profiles on Explore are professionals who have been accepted and listed on YuktiOne. Open a profile to read what that person offers.'],
        ['icon' => '<path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>', 'title' => 'Transparent Pricing', 'text' => 'When a professional publishes a rate, it is shown on their profile and used for that booking. You can review it before you pay.'],
        ['icon' => '<path d="M12 3a7 7 0 0 0-4 12.7V19a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2v-3.3A7 7 0 0 0 12 3Z"/><path d="M9 22h6"/>', 'title' => 'Personalized Guidance', 'text' => 'You choose the professional and the consultation plan shown on their profile, rather than joining a generic group session.'],
        ['icon' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/>', 'title' => 'Convenient Consultations', 'text' => 'Booking uses the times that professional has opened. Sign in, pick an available slot, and finish checkout from the same page.'],
        ['icon' => '<circle cx="6" cy="7" r="2.5"/><circle cx="17" cy="8" r="2"/><circle cx="9" cy="17" r="2.5"/><path d="M8 9.2 15.2 9.6M14 9.8 10.2 15"/>', 'title' => 'Diverse Expertise', 'text' => 'Active services cover the categories published on this page, including career, wellness, lifestyle, and other specialist work.'],
        ['icon' => '<path d="M21 12a8 8 0 0 1-8 8H7l-4 3V12a8 8 0 1 1 18 0Z"/>', 'title' => 'Ongoing Support', 'text' => 'After a booking is confirmed, it stays in My Bookings. From your account you can review it, reschedule an upcoming appointment, and message about that booking.'],
    ];

    $steps = [
        ['title' => 'Discover Your Needs', 'text' => 'Start from Explore or open one of the active services to see the kind of guidance you want.'],
        ['title' => 'Explore Professionals', 'text' => "Open a profile to read the professional's details, services, and any rate they have published."],
        ['title' => 'Book a Consultation', 'text' => 'Sign in, choose an available date and time, and complete checkout. The booking is confirmed when payment succeeds.'],
        ['title' => 'Get Personalized Guidance', 'text' => 'The confirmed appointment is saved to My Bookings, where you can follow it and message about that booking.'],
    ];
@endphp
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-about.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-about.css')) }}">

<main class="yk-doc yk-about yk-about-page">
    <header class="yk-about-page__hero">
        <div class="yk-doc__wrap yk-about-page__hero-grid{{ $heroImage ? '' : ' is-text-only' }}">
            <div class="yk-about-page__hero-copy">
                <nav class="yk-doc__crumb" aria-label="Breadcrumb">
                    <a href="{{ route('home') }}">Home</a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page">About Us</span>
                </nav>
                <h1><x-yuktione.two-tone text="Empowering Growth Through Expert Guidance" /></h1>
                <p class="yk-doc__lead">YuktiOne connects individuals and businesses with professionals across career, wellness, lifestyle, and other specialized services.</p>
                <div class="yk-about-page__actions">
                    <a class="yk-doc__button" href="{{ route('professionals') }}">Explore Experts</a>
                    <a class="yk-doc__button-secondary" href="{{ route('categories.index') }}">View services</a>
                </div>
            </div>
            @if ($heroImage)
                <figure class="yk-about-page__media yk-about-page__media--hero">
                    <img src="{{ $heroImage }}" alt="People gathered around a table in conversation" width="720" height="540" loading="eager" decoding="async">
                </figure>
            @endif
        </div>
    </header>

    <section class="yk-about-page__section" aria-labelledby="about-story">
        <div class="yk-doc__wrap">
            <div class="yk-about-page__story{{ $showStoryPhoto ? '' : ' is-text-only' }}">
                @if ($showStoryPhoto)
                    <figure class="yk-about-page__media yk-about-page__media--story">
                        <img src="{{ $storyPhoto }}" alt="People working together in a meeting room" width="800" height="600" loading="lazy" decoding="async">
                    </figure>
                @endif
                <div class="yk-about-page__story-copy">
                    <h2 id="about-story"><x-yuktione.two-tone text="About YuktiOne" /></h2>
                    <p>YuktiOne is a place to find a professional for a specific question, then book time with that person. The aim is practical guidance that is easier to reach than hunting for separate specialists on your own.</p>
                    <p>Browse the services that are currently published, open a profile, and book an available consultation when you are ready.</p>
                    <ul class="yk-about-page__points">
                        <li>Browse professionals by the service you need.</li>
                        <li>Read the profile and published rate before you book.</li>
                        <li>Keep confirmed appointments in your account.</li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <section class="yk-about-page__section" aria-labelledby="about-why">
        <div class="yk-doc__wrap">
            <header class="yk-about-page__intro">
                <h2 id="about-why"><x-yuktione.two-tone text="Why Choose YuktiOne?" /></h2>
                <p>A clearer way to find a professional, see what they offer, and book a time that is actually open.</p>
            </header>
            <div class="yk-about-page__cards">
                @foreach ($reasons as $reason)
                    <article class="yk-about-page__card">
                        <div class="yk-about-page__card-head">
                            <span class="yk-about-page__icon" aria-hidden="true"><svg viewBox="0 0 24 24">{!! $reason['icon'] !!}</svg></span>
                            <h3>{{ $reason['title'] }}</h3>
                        </div>
                        <p>{{ $reason['text'] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    @if ($listedProfessionals > 0 || $services->isNotEmpty())
        <section class="yk-about-page__section yk-about-page__section--tight" aria-labelledby="about-highlights">
            <div class="yk-doc__wrap">
                <div class="yk-about-page__stats">
                    <header class="yk-about-page__stats-copy">
                        <h2 id="about-highlights"><x-yuktione.two-tone text="On the platform today" /></h2>
                        <p>These figures come from the profiles and services currently published.</p>
                    </header>
                    <div class="yk-about-page__stat-grid">
                        @if ($listedProfessionals > 0)
                            <article class="yk-about-page__stat">
                                <strong>{{ number_format($listedProfessionals) }}</strong>
                                <div>
                                    <h3>Professionals listed</h3>
                                    <p>Accepted profiles that are active on Explore.</p>
                                </div>
                            </article>
                        @endif
                        @if ($services->isNotEmpty())
                            <article class="yk-about-page__stat">
                                <strong>{{ $services->count() }}</strong>
                                <div>
                                    <h3>Active services</h3>
                                    <p>Service categories you can open right now.</p>
                                </div>
                            </article>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    @endif

    <section class="yk-about-page__section" aria-labelledby="about-steps">
        <div class="yk-doc__wrap">
            <header class="yk-about-page__intro">
                <h2 id="about-steps"><x-yuktione.two-tone text="How YuktiOne Works" /></h2>
                <p>The path from looking around to a confirmed consultation.</p>
            </header>
            <ol class="yk-about-page__steps">
                @foreach ($steps as $step)
                    <li class="yk-about-page__step">
                        <span class="yk-about-page__step-num" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <div>
                            <h3>{{ $step['title'] }}</h3>
                            <p>{{ $step['text'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    @if ($services->isNotEmpty())
        <section class="yk-about-page__section" aria-labelledby="about-expertise">
            <div class="yk-doc__wrap">
                <header class="yk-about-page__intro">
                    <h2 id="about-expertise"><x-yuktione.two-tone text="Areas of Expertise" /></h2>
                    <p>Open a published category to see the professionals and tools available in that area.</p>
                </header>
                <div class="yk-about-page__expertise">
                    @foreach ($services as $service)
                        @php
                            $slug = (string) ($service->public_slug ?? $service->slug ?? '');
                            $presentation = \App\Services\CategoryCatalog::DEFAULT_PRESENTATION[$slug]
                                ?? ['tone' => $service->tone ?: 'lilac', 'icon' => $service->icon_name ?: 'career'];
                            $categoryUrl = \Illuminate\Support\Facades\Route::has('categories.show')
                                ? route('categories.show', ['category' => $slug])
                                : route('service.show', $service);
                        @endphp
                        <a class="yk-about-page__expertise-card tone-{{ $presentation['tone'] }}" href="{{ $categoryUrl }}">
                            <span class="yk-about-page__expertise-icon category-icon-circle" aria-hidden="true">
                                @include('frontend.partials.category-glyph', [
                                    'icon' => $presentation['icon'],
                                    'categorySlug' => $slug,
                                ])
                            </span>
                            <span class="yk-about-page__expertise-copy">
                                <strong>{{ $service->name }}</strong>
                                <em>Explore category</em>
                            </span>
                            <svg class="yk-about-page__expertise-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="yk-about-page__close" aria-labelledby="about-close">
        <div class="yk-doc__wrap">
            <div class="yk-about-page__close-card">
                <div>
                    <h2 id="about-close"><x-yuktione.two-tone text="Find the right expert for your next step" /></h2>
                    <p>Browse listed professionals, or open a service category and choose the guidance that fits the question you have now.</p>
                </div>
                <div class="yk-about-page__actions">
                    <a class="yk-doc__button" href="{{ route('professionals') }}">Explore Experts</a>
                    <a class="yk-doc__button-secondary" href="{{ route('categories.index') }}">View services</a>
                </div>
            </div>
        </div>
    </section>
</main>
@endsection
