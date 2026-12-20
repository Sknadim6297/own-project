@extends('layouts.layout')

@section('title', 'FAQ | YuktiOne')
@section('meta_description', 'Search YuktiOne answers about bookings, payments, programmes, and your account.')

@push('head')
    <script>document.documentElement.classList.add('yk-js')</script>
@endpush

@section('content')
@php
    $brandizeFaq = static fn (?string $text): string => \App\Support\BrandCopy::publicText($text);
    $categoryLabel = static fn (string $name): string => $name === 'Events' ? 'Programmes' : $name;
    $activeCategories = collect(\App\Models\Help::CATEGORIES)
        ->merge($helps->pluck('category')->filter())
        ->unique()
        ->filter(fn ($name) => $helps->contains(fn ($help) => $help->category === $name))
        ->values();
    $categoryIcons = [
        'General' => '<circle cx="12" cy="12" r="8.25"/><path d="M9.6 9.4a2.4 2.4 0 1 1 3.3 2.2c-.7.3-1.1.8-1.1 1.6V14"/><path d="M12 16.6h.01"/>',
        'Booking' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3.5V7M16 3.5V7M4 10h16"/>',
        'Events' => '<rect x="3.5" y="6" width="17" height="13" rx="2"/><path d="M8 3.5v4M16 3.5v4M3.5 11h17"/>',
        'Payment' => '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18M7 14.5h4"/>',
        'Blogs and Reviews' => '<path d="M5 5.5h14v10.5H9l-4 3.2V5.5Z"/><path d="M8.5 9.5h7M8.5 12.5h4.5"/>',
        'Contacts' => '<path d="M12 3.5a6.5 6.5 0 0 0-5.6 9.8L5.5 18l4.8-.9A6.5 6.5 0 1 0 12 3.5Z"/>',
    ];
    $fallbackIcon = '<circle cx="12" cy="12" r="8.25"/><path d="M12 8.2v4.2M12 15.6h.01"/>';
    $normalizedSearch = mb_strtolower($search);
@endphp
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-faq.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-faq.css')) }}">

<x-yuktione.page
    class="yk-contact yk-faq-page"
    title="Help Center"
    lead="Search answers about bookings, payments, programmes, and your YuktiOne account."
    crumb="FAQ"
>
    <x-slot:actions>
        <form class="yk-faq-page__search" action="{{ route('faq.index') }}" method="get" role="search" data-faq-search>
            <label class="visually-hidden" for="faq-search">Search the Help Center</label>
            <span class="yk-faq-page__search-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.25"/><path d="m16 16 3.5 3.5"/></svg>
            </span>
            <input id="faq-search" type="search" name="search" value="{{ $search }}" placeholder="Search questions and answers" maxlength="120" autocomplete="off" data-faq-search-input>
            <input type="hidden" name="category" value="{{ $category }}" data-faq-category-field @if ($category === '') disabled @endif>
            <button class="yk-faq-page__clear" type="button" data-faq-clear @if ($search === '') hidden @endif>Clear search</button>
            <button class="yk-doc__button yk-faq-page__search-submit" type="submit">Search</button>
        </form>
    </x-slot:actions>

    <section class="yk-faq-page__topics" aria-labelledby="faq-topics">
        <div class="yk-faq-page__section-head">
            <h2 id="faq-topics">Browse by topic</h2>
            <p data-faq-status>{{ $helps->count() }} {{ $helps->count() === 1 ? 'answer' : 'answers' }} available</p>
        </div>
        <div class="yk-faq-page__cards">
            <button class="yk-faq-page__card{{ $category === '' ? ' is-active' : '' }}" type="button" data-faq-category="" aria-pressed="{{ $category === '' ? 'true' : 'false' }}">
                <span class="yk-faq-page__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 6.5h14M5 12h14M5 17.5h9"/></svg>
                </span>
                <span>
                    <strong>All topics</strong>
                    <em>{{ $helps->count() }} {{ $helps->count() === 1 ? 'answer' : 'answers' }}</em>
                </span>
            </button>
            @foreach ($activeCategories as $name)
                @php
                    $count = $helps->where('category', $name)->count();
                    $icon = $categoryIcons[$name] ?? $fallbackIcon;
                    $isActive = $category === $name;
                @endphp
                <button class="yk-faq-page__card{{ $isActive ? ' is-active' : '' }}" type="button" data-faq-category="{{ $name }}" aria-pressed="{{ $isActive ? 'true' : 'false' }}">
                    <span class="yk-faq-page__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $icon !!}</svg>
                    </span>
                    <span>
                        <strong>{{ $categoryLabel($name) }}</strong>
                        <em>{{ $count }} {{ $count === 1 ? 'answer' : 'answers' }}</em>
                    </span>
                </button>
            @endforeach
        </div>
    </section>

    <section class="yk-faq-page__list-wrap" aria-labelledby="faq-list">
        <div class="yk-faq-page__section-head">
            <h2 id="faq-list" data-faq-list-title>{{ $category !== '' ? $categoryLabel($category).' FAQs' : 'All FAQs' }}</h2>
            <p data-faq-visible-count></p>
        </div>

        <div class="yk-faq-page__list" data-faq-list>
            @foreach ($helps as $help)
                @php
                    $question = $brandizeFaq($help->question);
                    $answer = $brandizeFaq($help->answer);
                    $haystack = mb_strtolower($question.' '.$answer.' '.$help->category.' '.$categoryLabel((string) $help->category));
                    $matchesSearch = $normalizedSearch === '' || str_contains($haystack, $normalizedSearch);
                    $matchesCategory = $category === '' || $help->category === $category;
                    $visible = $matchesSearch && $matchesCategory;
                @endphp
                <article
                    class="yk-faq-page__item"
                    data-faq-item
                    data-category="{{ $help->category }}"
                    data-search="{{ $haystack }}"
                    @if (! $visible) hidden @endif
                >
                    <h3>
                        <button
                            class="yk-faq-page__toggle"
                            type="button"
                            id="faq-question-{{ $help->id }}"
                            aria-expanded="false"
                            aria-controls="faq-answer-{{ $help->id }}"
                            data-faq-toggle
                        >
                            <span>{{ $question }}</span>
                            <span class="yk-faq-page__chevron" aria-hidden="true"></span>
                        </button>
                    </h3>
                    <div
                        class="yk-faq-page__panel"
                        id="faq-answer-{{ $help->id }}"
                        role="region"
                        aria-labelledby="faq-question-{{ $help->id }}"
                        data-faq-panel
                    >
                        <div class="yk-faq-page__answer">{!! nl2br(e($answer)) !!}</div>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="yk-faq-page__empty" data-faq-empty @if ($helps->contains(function ($help) use ($brandizeFaq, $categoryLabel, $normalizedSearch, $category) {
            $question = $brandizeFaq($help->question);
            $answer = $brandizeFaq($help->answer);
            $haystack = mb_strtolower($question.' '.$answer.' '.$help->category.' '.$categoryLabel((string) $help->category));
            return ($normalizedSearch === '' || str_contains($haystack, $normalizedSearch)) && ($category === '' || $help->category === $category);
        })) hidden @endif>
            <h3>No matching answers</h3>
            <p>Try a different search, or clear the current filters to see every Help Center answer.</p>
            <button class="yk-doc__button" type="button" data-faq-reset>Clear search</button>
        </div>
    </section>

    <section class="yk-faq-page__support" aria-labelledby="faq-support" data-reveal>
        <div>
            <h2 id="faq-support">Still need help?</h2>
            <p>If these answers do not cover your question, contact the YuktiOne team or send a support message.</p>
        </div>
        <div class="yk-faq-page__support-actions">
            <a class="yk-doc__button" href="{{ route('help.index') }}">Get support</a>
            <a class="yk-doc__button-secondary" href="{{ route('contact') }}">Contact Us</a>
        </div>
    </section>
</x-yuktione.page>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const page = document.querySelector('.yk-faq-page');
    if (!page) {
        return;
    }

    const form = page.querySelector('[data-faq-search]');
    const input = page.querySelector('[data-faq-search-input]');
    const clearButton = page.querySelector('[data-faq-clear]');
    const resetButton = page.querySelector('[data-faq-reset]');
    const categoryField = page.querySelector('[data-faq-category-field]');
    const items = Array.from(page.querySelectorAll('[data-faq-item]'));
    const cards = Array.from(page.querySelectorAll('[data-faq-category]'));
    const empty = page.querySelector('[data-faq-empty]');
    const status = page.querySelector('[data-faq-status]');
    const visibleCount = page.querySelector('[data-faq-visible-count]');
    const listTitle = page.querySelector('[data-faq-list-title]');
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let category = new URLSearchParams(window.location.search).get('category') || '';

    const labelFor = function (name) {
        return name === 'Events' ? 'Programmes' : name;
    };

    const closeItem = function (item) {
        const button = item.querySelector('[data-faq-toggle]');
        item.classList.remove('is-open');
        if (button) {
            button.setAttribute('aria-expanded', 'false');
        }
    };

    const syncUrl = function () {
        const url = new URL(window.location.href);
        const query = input.value.trim();
        if (query) {
            url.searchParams.set('search', query);
        } else {
            url.searchParams.delete('search');
        }
        if (category) {
            url.searchParams.set('category', category);
        } else {
            url.searchParams.delete('category');
        }
        window.history.replaceState({}, '', url);
    };

    const applyFilters = function () {
        const query = input.value.trim().toLowerCase();
        let shown = 0;

        items.forEach(function (item) {
            const matchesCategory = !category || item.dataset.category === category;
            const matchesSearch = !query || (item.dataset.search || '').includes(query);
            const visible = matchesCategory && matchesSearch;
            item.hidden = !visible;
            if (!visible) {
                closeItem(item);
            }
            if (visible) {
                shown += 1;
            }
        });

        cards.forEach(function (card) {
            const active = (card.dataset.faqCategory || '') === category;
            card.classList.toggle('is-active', active);
            card.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        if (categoryField) {
            categoryField.value = category;
            categoryField.disabled = !category;
        }

        if (clearButton) {
            clearButton.hidden = input.value.trim() === '';
        }
        if (empty) {
            empty.hidden = shown !== 0;
        }
        if (listTitle) {
            listTitle.textContent = category ? labelFor(category) + ' FAQs' : 'All FAQs';
        }
        if (visibleCount) {
            visibleCount.textContent = shown + (shown === 1 ? ' result' : ' results');
        }
        if (status) {
            status.textContent = shown + (shown === 1 ? ' answer' : ' answers') + (query || category ? (shown === 1 ? ' matches your filters' : ' match your filters') : ' available');
        }
        syncUrl();
    };

    form?.addEventListener('submit', function (event) {
        event.preventDefault();
        applyFilters();
    });

    input?.addEventListener('input', applyFilters);

    clearButton?.addEventListener('click', function () {
        input.value = '';
        input.focus();
        applyFilters();
    });

    resetButton?.addEventListener('click', function () {
        input.value = '';
        category = '';
        applyFilters();
        input.focus();
    });

    cards.forEach(function (card) {
        card.addEventListener('click', function () {
            const next = card.dataset.faqCategory || '';
            category = category === next ? '' : next;
            applyFilters();
        });
    });

    page.querySelectorAll('[data-faq-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            const item = button.closest('[data-faq-item]');
            const open = item.classList.contains('is-open');
            page.querySelectorAll('[data-faq-item].is-open').forEach(closeItem);
            if (!open) {
                item.classList.add('is-open');
                button.setAttribute('aria-expanded', 'true');
            }
        });
    });

    if (!reduce) {
        page.querySelectorAll('[data-reveal]').forEach(function (item) {
            item.classList.add('is-in');
        });
    } else {
        page.querySelectorAll('[data-reveal]').forEach(function (item) {
            item.classList.add('is-in');
        });
    }

    applyFilters();
});
</script>
@endpush
