@extends('layouts.layout')

@section('title', 'My Readings | Tarot Reflection')
@section('meta_description', 'Reopen your saved YuktiOne Tarot readings.')
@section('body_class', 'yk-tarot-body')

@section('content')
<main class="yk-tarot yk-tools-ds yk-tarot--focus" data-yk-tools-ds data-yk-tarot>
    <div class="yk-tarot__wrap yk-tarot__wrap--focus">
        <div class="yk-tarot__top">
            <span class="yk-tarot__brand">Yukti<em>One</em><small> · Tarot Reflection</small></span>
            <div class="yk-tarot__tl">
                <a class="yk-tarot__tl-btn" href="{{ route('tools.tarot.library') }}">All 78 cards</a>
                <form method="post" action="{{ route('tools.tarot.start') }}" data-tarot-once class="yk-tarot__tl-form">
                    @csrf
                    <input type="hidden" name="restart" value="1">
                    <button class="yk-tarot__tl-btn" type="submit">New reading</button>
                </form>
            </div>
        </div>
        <a class="yk-tarot__q-back" href="{{ route('tools.tarot.category') }}">← Back</a>

        <h1 class="yk-tarot__h">My readings</h1>
        <p class="yk-tarot__sub">Saved to your YuktiOne account.</p>

        @if (session('status'))
            <p class="yk-tarot__success" role="status">{{ session('status') }}</p>
        @endif

        @if ($readings->isEmpty())
            <section class="yk-tarot__empty">
                <p>
                    @include('frontend.sections.tarot.partials.emoji', ['icon' => 'sparkles'])
                    No saved readings yet.
                </p>
                <a class="yk-tarot__btn" href="{{ route('tools.tarot.intro') }}">Start a Reading</a>
            </section>
        @else
            <ul class="yk-tarot__history">
                @foreach ($readings as $item)
                    @php $ui = \App\Support\Tarot\TarotUi::categoryPresentation($item->category); @endphp
                    <li class="yk-tarot__history-card">
                        <div>
                            <p class="yk-tarot__history-date">{{ optional($item->created_at)->timezone('Asia/Kolkata')->format('d M Y · g:i A') }}</p>
                            <h2>
                                @include('frontend.sections.tarot.partials.emoji', ['icon' => $ui['icon']])
                                {{ \App\Support\Tarot\TarotCatalog::categoryLabel($item->category) }}
                            </h2>
                            @if (filled($item->question))
                                <p class="yk-tarot__history-q">“{{ \Illuminate\Support\Str::limit($item->question, 110) }}”</p>
                            @endif
                            <p class="yk-tarot__history-meta">
                                {{ \App\Support\Tarot\TarotCatalog::spreadLabel($item->spread_type) }}
                                · {{ $item->cards_count }} {{ \Illuminate\Support\Str::plural('card', $item->cards_count) }}
                            </p>
                        </div>
                        <a class="yk-tarot__btn yk-tarot__btn--compact" href="{{ route('tools.tarot.history.show', $item) }}">Open Reading</a>
                    </li>
                @endforeach
            </ul>

            <div class="yk-tarot__pager">
                {{ $readings->links() }}
            </div>
        @endif
    </div>
</main>
@endsection
