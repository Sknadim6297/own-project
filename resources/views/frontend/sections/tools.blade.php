@extends('layouts.layout')

@section('title', 'Tools | YuktiOne')
@section('meta_description', 'Assess, plan, reflect and grow across mind, career, wellbeing and life with practical Yukti tools.')
@section('body_class', 'yk-category-page yk-tools-page')

@section('content')
<main class="yk-cat-detail" id="tools" data-tools>
    <header class="yk-tools-hero" aria-labelledby="yk-tools-hero-title">
        {{-- Original lotus + ribbon PNG (full width, transparent bg). --}}
        <div class="yk-tools-hero__art" aria-hidden="true">
            <img
                class="yk-tools-hero__art-img"
                src="{{ asset('frontend/assets/img/yuktione-tools-hero-lotus.png') }}?v=2172"
                alt=""
                width="2172"
                height="724"
                loading="eager"
                decoding="async"
            >
        </div>

        <div class="yk-cat-detail__wrap yk-tools-hero__wrap">
            <a class="yk-tools-hero__back" href="{{ route('categories.index') }}">
                <span class="yk-tools-hero__back-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M19 12H5"/>
                        <path d="m12 19-7-7 7-7"/>
                    </svg>
                </span>
                <span>All Categories</span>
            </a>

            <div class="yk-tools-hero__copy">
                <p class="yk-tools-hero__eyebrow">Yukti Tools</p>
                <h1 id="yk-tools-hero-title" class="yk-tools-hero__title">
                    Tools for a <span>Better You</span>
                </h1>
                <p class="yk-tools-hero__lead">
                    Assess, plan, reflect and grow across mind, career, wellbeing and life.
                </p>
            </div>
        </div>
    </header>

    <section class="yk-cat-detail__tabs-wrap" id="yk-tools-catalog" aria-label="Tools catalogue">
        <div class="yk-cat-detail__wrap">
            @include('frontend.sections.partials.tools-catalog', [
                'tItems' => $items,
                'tFilters' => $filters,
                'tCategories' => $categories,
                'tCounts' => $counts ?? [],
                'tRoute' => 'tools.index',
                'tExtra' => [],
            ])
        </div>
    </section>
</main>
@endsection
