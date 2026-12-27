@if ($paginator->hasPages())
    @php
        $ariaLabel = $ariaLabel ?? 'Pagination';
        $linkAttributes = $linkAttributes ?? [];
    @endphp
    <nav class="yk-pagination" aria-label="{{ $ariaLabel }}">
        @if ($paginator->onFirstPage())
            <span class="yk-pagination__nav is-disabled" aria-disabled="true">
                <svg class="yk-pagination__chevron" viewBox="0 0 20 20" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
                <span class="yk-pagination__nav-text">Previous</span>
            </span>
        @else
            <a class="yk-pagination__nav" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page" @include('pagination.partials.yk-link-attributes', ['attributes' => $linkAttributes])>
                <svg class="yk-pagination__chevron" viewBox="0 0 20 20" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
                <span class="yk-pagination__nav-text">Previous</span>
            </a>
        @endif

        <div class="yk-pagination__pages">
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="yk-pagination__gap" aria-hidden="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="yk-pagination__num is-active" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="yk-pagination__num" href="{{ $url }}" aria-label="Page {{ $page }}" @include('pagination.partials.yk-link-attributes', ['attributes' => $linkAttributes])>{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
        </div>

        @if ($paginator->hasMorePages())
            <a class="yk-pagination__nav" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page" @include('pagination.partials.yk-link-attributes', ['attributes' => $linkAttributes])>
                <span class="yk-pagination__nav-text">Next</span>
                <svg class="yk-pagination__chevron yk-pagination__chevron--next" viewBox="0 0 20 20" aria-hidden="true"><path d="M7.5 4.5 13 10l-5.5 5.5"/></svg>
            </a>
        @else
            <span class="yk-pagination__nav is-disabled" aria-disabled="true">
                <span class="yk-pagination__nav-text">Next</span>
                <svg class="yk-pagination__chevron yk-pagination__chevron--next" viewBox="0 0 20 20" aria-hidden="true"><path d="M7.5 4.5 13 10l-5.5 5.5"/></svg>
            </span>
        @endif
    </nav>
@endif