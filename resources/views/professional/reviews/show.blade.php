@extends('professional.layout.layout')

@section('title', 'Review details | Yuktione')

@section('content')
@php
    $reviewerName = $review->user->name ?? 'Anonymous';
    $reviewRating = (int) $review->rating;
@endphp
<div class="mx-auto w-full max-w-3xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-brand-700">Your reputation</p>
            <h1 class="mt-1 text-2xl font-semibold leading-tight text-brand-950">Review details</h1>
            <p class="mt-1 text-sm text-text-muted">Customer feedback for your professional profile.</p>
        </div>
        <a href="{{ route('professional.reviews.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-control border border-border bg-white px-4 text-sm font-semibold text-text-secondary hover:bg-brand-50">Back to reviews</a>
    </header>

    <article class="rounded-panel border border-divider bg-white p-5 shadow-card">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-brand-950">{{ $reviewerName }}</h2>
                <time class="mt-1 block text-xs text-text-muted" datetime="{{ $review->created_at->toIso8601String() }}">{{ $review->created_at->format('M d, Y') }}</time>
            </div>
            <p class="text-sm font-semibold text-brand-800">{{ $reviewRating }} / 5</p>
        </div>
        <p class="mt-3 text-xs font-semibold uppercase tracking-wide {{ $review->is_approved ? 'text-success' : 'text-warning' }}">
            {{ $review->is_approved ? 'Published' : 'Pending publication' }}
        </p>
        @if(filled($review->review_text))
            <p class="mt-4 whitespace-pre-line break-words text-sm leading-6 text-text-secondary">{{ $review->review_text }}</p>
        @else
            <p class="mt-4 text-sm text-text-muted">This customer left a rating without written feedback.</p>
        @endif
    </article>
</div>
@endsection
