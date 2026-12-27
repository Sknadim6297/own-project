@extends('layouts.layout')

@section('title', 'My Readings | Tarot Reflection')
@section('meta_description', 'Reopen your saved YuktiOne Tarot readings.')
@section('body_class', 'yk-tarot-body')

@section('content')
<main class="yk-tarot yk-tools-ds yk-tool-shell yk-tarot--focus yk-tarot--history" data-yk-tools-ds data-yk-tarot data-yk-tool-shell="1">
    @include('frontend.sections.partials.tool-compact-header', [
        'title' => 'My readings',
        'titleId' => 'tarot-history-heading',
        'eyebrow' => 'Tarot Reflection',
        'icon' => 'sparkles',
        'crumbs' => [['Tarot Reflection', route('tools.tarot.category')], ['My readings', null]],
        'lead' => 'Saved to your YuktiOne account. Only you can see these readings.',
    ])

    <div class="yk-tool-shell__rail yk-tool-shell__sheet">
        <section class="yk-ds-card yk-tarot__sheet" aria-labelledby="tarot-history-heading">
            <div class="yk-tarot__history-header">
                <p class="yk-tarot__history-count">
                    @if ($readings->isEmpty())
                        Nothing saved yet
                    @else
                        {{ $readings->total() }} saved {{ \Illuminate\Support\Str::plural('reading', $readings->total()) }}
                    @endif
                </p>
                <div class="yk-ds-actions yk-tarot__history-tools">
                    <a class="yk-ds-btn yk-ds-btn--secondary" href="{{ route('tools.tarot.library') }}">All 78 cards</a>
                    <form method="post" action="{{ route('tools.tarot.start') }}" data-tarot-once class="yk-tarot__tl-form">
                        @csrf
                        <input type="hidden" name="restart" value="1">
                        <button class="yk-ds-btn yk-ds-btn--primary" type="submit">New reading</button>
                    </form>
                </div>
            </div>

            @if (session('status'))
                <p class="yk-tarot__success" role="status">{{ session('status') }}</p>
            @endif

            @if ($readings->isEmpty())
                <div class="yk-ds-empty yk-tarot__empty" role="status">
                    <p class="yk-tarot__empty-title">No saved readings yet</p>
                    <p>Complete a reading and save it to see it here.</p>
                    <a class="yk-ds-btn yk-ds-btn--primary" href="{{ route('tools.tarot.intro') }}">Start a Reading</a>
                </div>
            @else
                <ul class="yk-tarot__history">
                    @foreach ($readings as $item)
                        @php $ui = \App\Support\Tarot\TarotUi::categoryPresentation($item->category); @endphp
                        <li class="yk-tarot__history-card">
                            <span class="yk-tarot__history-icon" aria-hidden="true">
                                <x-yk-icon :name="$ui['icon']" class="yk-icon--md" />
                            </span>
                            <div class="yk-tarot__history-main">
                                <div class="yk-tarot__history-head">
                                    <h2 class="yk-tarot__history-title">{{ \App\Support\Tarot\TarotCatalog::categoryLabel($item->category) }}</h2>
                                    @if ($item->created_at)
                                        <time class="yk-tarot__history-date" datetime="{{ $item->created_at->toAtomString() }}">{{ $item->created_at->timezone('Asia/Kolkata')->format('d M Y · g:i A') }}</time>
                                    @endif
                                </div>
                                @if (filled($item->question))
                                    <p class="yk-tarot__history-q">“{{ \Illuminate\Support\Str::limit($item->question, 110) }}”</p>
                                @endif
                                <p class="yk-tarot__history-meta">
                                    <span class="yk-tarot__history-pill">{{ \App\Support\Tarot\TarotCatalog::spreadLabel($item->spread_type) }}</span>
                                    <span>{{ $item->cards_count }} {{ \Illuminate\Support\Str::plural('card', $item->cards_count) }}</span>
                                </p>
                            </div>
                            <a class="yk-ds-btn yk-ds-btn--secondary yk-tarot__history-open" href="{{ route('tools.tarot.history.show', $item) }}">Open Reading</a>
                        </li>
                    @endforeach
                </ul>

                @if ($readings->hasPages())
                    <div class="yk-pagination-wrap">
                        {{ $readings->withQueryString()->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</main>
@endsection
