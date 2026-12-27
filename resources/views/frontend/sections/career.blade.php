@extends('layouts.layout')

@section('title', 'Careers | YuktiOne')
@section('meta_description', 'Browse open roles and grow with YuktiOne.')

@section('content')
@php
    $careerEmail = config('yuktione.email', 'info@yuktione.in');
@endphp
<x-yuktione.page
    class="yk-career"
    title="Careers at YuktiOne"
    lead="Flexibility, innovation, and room to grow. Browse open roles and apply when you are ready."
    crumb="Careers"
>
    <section class="yk-career__section" id="open-positions" aria-labelledby="open-positions-heading">
        <header class="yk-career__head">
            <h2 id="open-positions-heading">Open positions</h2>
            @if ($careers->isNotEmpty())
                <span class="yk-career__count">{{ $careers->count() }} {{ \Illuminate\Support\Str::plural('role', $careers->count()) }}</span>
            @endif
        </header>

        @if ($careers->isEmpty())
            <x-category-tab-empty
                variant="careers"
                title="No openings right"
                accent="now"
                description="Check back soon, or email us with your interest."
                :action-href="'mailto:'.$careerEmail"
                action-label="Email {{ $careerEmail }}"
            />
        @else
            <ul class="yk-career__grid">
                @foreach ($careers as $career)
                    @php
                        $summary = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $career->description))), 150);
                        $facts = array_values(array_filter([$career->job_type, $career->location, $career->department]));
                    @endphp
                    <li>
                        <a class="yk-career__card" href="{{ route('job.details', $career->id) }}">
                            <h3>{{ $career->title }}</h3>
                            @if ($facts !== [])
                                <ul class="yk-career__facts" aria-label="Role details">
                                    @foreach ($facts as $fact)
                                        <li>{{ $fact }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="yk-career__facts-empty">Role type not listed</p>
                            @endif
                            @if ($summary !== '')
                                <p class="yk-career__summary">{{ $summary }}</p>
                            @endif
                            <span class="yk-career__cta">
                                View role &amp; apply
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($careers->isNotEmpty())
            <p class="yk-career__contact">
                Hiring questions:
                <a href="mailto:{{ $careerEmail }}">{{ $careerEmail }}</a>
            </p>
        @endif
    </section>
</x-yuktione.page>
@endsection
