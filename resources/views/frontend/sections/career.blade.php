@extends('layouts.layout')

@section('title', 'Careers | YuktiOne')
@section('meta_description', 'Browse open roles and grow with YuktiOne.')

@push('head')
    <script>document.documentElement.classList.add('yk-js')</script>
@endpush

@section('content')
@php
    $heroImage = is_file(public_path('frontend/assets/img/professionals_photos/job-bussiness-career.jpg'))
        ? asset('frontend/assets/img/professionals_photos/job-bussiness-career.jpg')
        : (is_file(public_path('frontend/assets/img/home-cats/cat-career.jpg'))
            ? asset('frontend/assets/img/home-cats/cat-career.jpg')
            : null);
@endphp
<main class="yk-doc yk-career">
    <header class="yk-career__hero">
        <div class="yk-doc__wrap yk-career__hero-grid">
            <div data-reveal>
                <nav class="yk-doc__crumb" aria-label="Breadcrumb">
                    <a href="{{ route('home') }}">Home</a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page">Careers</span>
                </nav>
                <h1><x-yuktione.two-tone text="Careers at YuktiOne" /></h1>
                <p class="yk-doc__lead">Flexibility, innovation, and room to grow. Browse open roles and apply when you are ready.</p>
                <div class="yk-doc__actions yk-career__hero-actions">
                    <a class="yk-doc__button" href="#open-positions">Open positions</a>
                </div>
            </div>
            @if ($heroImage)
                <figure class="yk-career__photo" data-reveal style="--reveal-delay: 100ms">
                    <img src="{{ $heroImage }}" alt="Join the YuktiOne team" width="960" height="720" loading="eager">
                </figure>
            @endif
        </div>
    </header>

    <section class="yk-career__section" id="open-positions" aria-labelledby="open-positions-heading">
        <div class="yk-doc__wrap">
            <header class="yk-career__intro" data-reveal>
                <p class="yk-doc__kicker">Join the team</p>
                <h2 id="open-positions-heading"><x-yuktione.two-tone text="Open positions" /></h2>
                <p>Roles published by YuktiOne. Apply from the role page when you are ready.</p>
            </header>

            <div class="yk-career__jobs" data-reveal>
                @if ($careers->isEmpty())
                    <div class="yk-doc__empty">
                        <h3>No openings right now</h3>
                        <p>Check back soon, or email <a href="mailto:{{ config('yuktione.email', 'info@yuktione.in') }}">{{ config('yuktione.email', 'info@yuktione.in') }}</a> with your interest.</p>
                    </div>
                @else
                    <ul class="yk-career__list">
                        @foreach ($careers as $career)
                            <li>
                                <a href="{{ route('job.details', $career->id) }}">
                                    <h3>{{ $career->title }}</h3>
                                    <p>
                                        {{ $career->job_type ?: 'Role type not listed' }}
                                        @if ($career->location)
                                            · {{ $career->location }}
                                        @endif
                                        @if ($career->department)
                                            · {{ $career->department }}
                                        @endif
                                    </p>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <p class="yk-career__contact" data-reveal>
                Hiring questions:
                <a href="mailto:{{ config('yuktione.email', 'info@yuktione.in') }}">{{ config('yuktione.email', 'info@yuktione.in') }}</a>
            </p>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const items = document.querySelectorAll('.yk-career [data-reveal]');
    if (reduce || !('IntersectionObserver' in window)) {
        items.forEach(function (item) { item.classList.add('is-in'); });
        return;
    }
    const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-in');
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.14 });
    items.forEach(function (item) { observer.observe(item); });
});
</script>
@endpush
