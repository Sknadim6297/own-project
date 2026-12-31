@extends('layouts.layout')

@section('title', ($results['query'] !== '' ? 'Search: '.$results['query'] : 'Search').' | YuktiOne')
@section('meta_description', 'Search YuktiOne tools, experts, categories, services, programmes, and articles.')

@section('content')
@php
    $query = $results['query'];
    $type = $results['type'];
    $tabs = [
        'all' => 'All',
        'tools' => 'Tools',
        'experts' => 'Experts',
        'categories' => 'Categories',
        'services' => 'Services',
        'programmes' => 'Programmes',
        'articles' => 'Articles',
    ];
    $pageUrl = function (int $page) use ($query, $type) {
        return route('search.index', array_filter([
            'q' => $query,
            'type' => $type !== 'all' ? $type : null,
            'page' => $page > 1 ? $page : null,
        ]));
    };
@endphp
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-search-page.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-search-page.css')) }}">

<main class="yk-doc yk-search-page">
    <header class="yk-search-page__hero">
        <div class="yk-doc__wrap">
            <nav class="yk-doc__crumb" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Home</a>
                <span aria-hidden="true">›</span>
                <span aria-current="page">Search</span>
            </nav>
            <h1><x-yuktione.two-tone text="Search YuktiOne" /></h1>
            <p class="yk-doc__lead">Find tools, experts, categories, services, programmes, and articles from one search.</p>
            <form class="yk-search-page__form" action="{{ route('search.index') }}" method="get" role="search">
                <label class="visually-hidden" for="search-page-query">Search YuktiOne</label>
                <input id="search-page-query" type="search" name="q" value="{{ $query }}" placeholder="Search tools, experts, topics..." autocomplete="off">
                @if ($type !== 'all')
                    <input type="hidden" name="type" value="{{ $type }}">
                @endif
                <button class="yk-doc__button" type="submit">Search</button>
            </form>
        </div>
    </header>

    <section class="yk-search-page__body">
        <div class="yk-doc__wrap">
            @if ($query === '')
                <div class="yk-search-page__empty" role="status">
                    <h2>Start with a search</h2>
                    <p>Enter a tool, expert, category, service, programme, or article name.</p>
                    @if ($popular !== [])
                        <div class="yk-search-page__popular">
                            @foreach ($popular as $item)
                                <a href="{{ route('search.index', ['q' => $item['query']]) }}">{{ $item['label'] }}</a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @else
                <div class="yk-search-page__status">
                    <p>{{ $results['total'] }} {{ $results['total'] === 1 ? 'result' : 'results' }} for “{{ $query }}”</p>
                </div>

                <nav class="yk-search-page__tabs" aria-label="Search filters">
                    @foreach ($tabs as $key => $label)
                        @if ($key === 'programmes' && ! config('yuktione.programmes_enabled'))
                            <span class="yk-search-page__tab" aria-disabled="true">{{ $label }} <span>Soon</span></span>
                            @continue
                        @endif
                        <a
                            class="yk-search-page__tab{{ $type === $key ? ' is-active' : '' }}"
                            href="{{ route('search.index', array_filter(['q' => $query, 'type' => $key !== 'all' ? $key : null])) }}"
                            @if ($type === $key) aria-current="page" @endif
                        >{{ $label }} <span>{{ $results['counts'][$key] ?? 0 }}</span></a>
                    @endforeach
                </nav>

                @if ($results['items'] === [])
                    <div class="yk-search-page__empty" role="status">
                        <h2>No matching results</h2>
                        <p>Try a shorter keyword, another spelling, or a different filter.</p>
                        <a class="yk-doc__button" href="{{ route('search.index') }}">Clear search</a>
                    </div>
                @else
                    <div class="yk-search-page__grid">
                        @foreach ($results['items'] as $item)
                            <a class="yk-search-page__card" href="{{ $item['url'] }}">
                                <span class="yk-search-page__media">
                                    @if (! empty($item['image']))
                                        <img src="{{ $item['image'] }}" alt="" width="72" height="72" loading="lazy" decoding="async" onerror="this.replaceWith(Object.assign(document.createElement('span'), {ariaHidden: 'true', textContent: this.dataset.fallback}))" data-fallback="{{ \Illuminate\Support\Str::substr($item['title'], 0, 1) }}">
                                    @else
                                        <span aria-hidden="true">{{ \Illuminate\Support\Str::substr($item['title'], 0, 1) }}</span>
                                    @endif
                                </span>
                                <span class="yk-search-page__copy">
                                    <span class="yk-search-page__type">{{ $item['type_label'] }}</span>
                                    <strong>{{ $item['title'] }}</strong>
                                    @if (! empty($item['meta']))
                                        <span>{{ $item['meta'] }}</span>
                                    @endif
                                </span>
                                <span class="yk-search-page__go" aria-hidden="true">›</span>
                            </a>
                        @endforeach
                    </div>

                    @if ($results['last_page'] > 1)
                        @php
                            $searchPaginator = new \Illuminate\Pagination\LengthAwarePaginator(
                                $results['items'],
                                $results['total'],
                                12,
                                $results['page'],
                                [
                                    'path' => route('search.index'),
                                    'query' => array_filter([
                                        'q' => $query !== '' ? $query : null,
                                        'type' => $type !== 'all' ? $type : null,
                                    ]),
                                ]
                            );
                        @endphp
                        <div class="yk-pagination-wrap">
                            {{ $searchPaginator->links('pagination.yuktione', ['ariaLabel' => 'Search pages']) }}
                        </div>
                    @endif
                @endif
            @endif
        </div>
    </section>
</main>
@endsection
