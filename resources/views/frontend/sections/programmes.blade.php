@extends('layouts.layout')

@section('title', 'Programmes | YuktiOne')
@section('meta_description', 'Discover upcoming YuktiOne programmes, including online and offline sessions led around practical growth.')

@push('head')
    <script>document.documentElement.classList.add('yk-js')</script>
@endpush

@section('content')
@php
    $hasFilters = $search !== '' || $when !== '' || $mode !== '';
    $programmeCount = $programmes->count();
    $filterUrl = function (array $overrides = []) use ($search, $when, $mode) {
        $query = array_filter([
            'q' => array_key_exists('q', $overrides) ? $overrides['q'] : $search,
            'when' => array_key_exists('when', $overrides) ? $overrides['when'] : $when,
            'event_mode' => array_key_exists('event_mode', $overrides) ? $overrides['event_mode'] : $mode,
        ], fn ($value) => $value !== null && $value !== '');

        return route('programmes.index', $query);
    };
    $imageUrl = static function ($path) {
        if (! filled($path)) {
            return null;
        }
        $path = is_array($path) ? ($path[0] ?? null) : $path;
        if (! filled($path)) {
            return null;
        }
        $path = trim(str_replace('\\/', '/', (string) $path));
        if (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }
        $path = ltrim($path, '/');
        $path = \Illuminate\Support\Str::startsWith($path, 'storage/')
            ? \Illuminate\Support\Str::after($path, 'storage/')
            : $path;

        return asset('storage/'.$path);
    };
@endphp
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-programmes-page.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-programmes-page.css')) }}">

<main class="yk-doc yk-programmes-page">
    <header class="yk-programmes-page__hero">
        <div class="yk-doc__wrap">
            <nav class="yk-doc__crumb" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Home</a>
                <span aria-hidden="true">›</span>
                <span aria-current="page">Programmes</span>
            </nav>
            <h1><x-yuktione.two-tone text="Programmes for practical growth" /></h1>
            <p class="yk-doc__lead">Browse approved YuktiOne programmes, compare dates and formats, and open a session when you are ready to book.</p>
        </div>
    </header>

    <section class="yk-programmes-page__discover" aria-labelledby="programme-discover">
        <div class="yk-doc__wrap">
            <div class="yk-programmes-page__toolbar" data-reveal>
                <div>
                    <h2 id="programme-discover">Find a programme</h2>
                    <p>Search by title or topic, then narrow the list by timing or format.</p>
                </div>
                <form class="yk-programmes-page__search" action="{{ route('programmes.index') }}" method="get" role="search">
                    @if ($when !== '')
                        <input type="hidden" name="when" value="{{ $when }}">
                    @endif
                    @if ($mode !== '')
                        <input type="hidden" name="event_mode" value="{{ $mode }}">
                    @endif
                    <label class="visually-hidden" for="programme-search">Search programmes</label>
                    <input id="programme-search" type="search" name="q" value="{{ $search }}" placeholder="Search programmes" autocomplete="off">
                    <button class="yk-doc__button" type="submit">Search</button>
                </form>
            </div>

            <nav class="yk-programmes-page__filters" aria-label="Programme filters">
                <a class="yk-programmes-page__filter{{ $when === '' && $mode === '' ? ' is-active' : '' }}" href="{{ $filterUrl(['when' => '', 'event_mode' => '']) }}">All</a>
                <a class="yk-programmes-page__filter{{ $when === 'upcoming' ? ' is-active' : '' }}" href="{{ $filterUrl(['when' => 'upcoming']) }}">Upcoming</a>
                <a class="yk-programmes-page__filter{{ $mode === 'online' ? ' is-active' : '' }}" href="{{ $filterUrl(['event_mode' => 'online']) }}">Online</a>
                <a class="yk-programmes-page__filter{{ $mode === 'offline' ? ' is-active' : '' }}" href="{{ $filterUrl(['event_mode' => 'offline']) }}">Offline</a>
            </nav>

            <div class="yk-programmes-page__status">
                <p aria-live="polite">{{ $programmeCount }} {{ $programmeCount === 1 ? 'programme' : 'programmes' }}@if ($hasFilters) {{ $programmeCount === 1 ? ' matches' : ' match' }} your search @endif</p>
                @if ($hasFilters)
                    <a href="{{ route('programmes.index') }}">Clear filters</a>
                @endif
            </div>

            @if ($programmes->isEmpty())
                <div class="yk-programmes-page__empty" role="status">
                    <h2>{{ $hasFilters ? 'No programmes match these filters' : 'No programmes are published yet' }}</h2>
                    <p>{{ $hasFilters ? 'Try another search, or clear the filters to see every approved programme.' : 'Approved programmes will appear here when they are published.' }}</p>
                    @if ($hasFilters)
                        <a class="yk-doc__button" href="{{ route('programmes.index') }}">Clear filters</a>
                    @endif
                </div>
            @else
                <ul class="yk-prog-grid yk-programmes-page__grid--cards">
                    @foreach ($programmes as $programme)
                        <li>
                            @include('frontend.sections.partials.programme-card', [
                                'card' => app(\App\Services\CategoryHub::class)->presentProgramme($programme),
                            ])
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const items = document.querySelectorAll('.yk-programmes-page [data-reveal]');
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
    }, { threshold: 0.12 });
    items.forEach(function (item) { observer.observe(item); });
});
</script>
@endpush
