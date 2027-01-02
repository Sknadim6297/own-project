{{--
    Shared header for Category Detail pages:
    breadcrumb, category title, dynamic description, and section tabs.
--}}
@php
    $category = $category ?? [];
    $tabs = $tabs ?? [];
    $activeTab = $tab ?? 'tools';
    $label = trim((string) ($category['label'] ?? ''));
    $description = trim((string) ($category['description'] ?? $category['tagline'] ?? ''));
    if ($description !== '' && strcasecmp($description, $label) === 0) {
        $description = '';
    }

    $tabIcons = [
        'experts' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'tools' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'programmes' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    ];
@endphp

<header class="yk-cat-head yk-cat-head--reference" aria-labelledby="yk-cat-head-title">
    <div class="yk-cat-head__art" aria-hidden="true">
        <img
            src="{{ asset('frontend/assets/img/categories-books.png') }}?v={{ @filemtime(public_path('frontend/assets/img/categories-books.png')) }}"
            alt=""
            width="2000"
            height="500"
            loading="eager"
            decoding="async"
        >
    </div>
    <div class="yk-cat-detail__wrap">
        <nav class="yk-cat-head__breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">Home</a>
            <span aria-hidden="true">›</span>
            <a href="{{ route('categories.index') }}" aria-label="All Categories">Explore</a>
            <span aria-hidden="true">›</span>
            <span aria-current="page">{{ $label }}</span>
        </nav>

        <div class="yk-cat-head__hero">
            <span class="yk-cat-head__category-icon category-icon-circle" aria-hidden="true">
                @include('frontend.partials.category-glyph', [
                    'icon' => $category['icon'] ?? 'career',
                    'categorySlug' => $category['slug'] ?? null,
                ])
            </span>
            <div class="yk-cat-head__intro">
                <h1 id="yk-cat-head-title" class="yk-cat-head__title">
                    <x-yuktione.two-tone :text="$label" />
                </h1>
                @if ($description !== '')
                    <p class="yk-cat-head__lead">{{ $description }}</p>
                @endif
            </div>
        </div>

        @php
            $catalogueSubs = $catalogue_subs ?? [];
            $activeSub = request()->query('sub');
        @endphp
        @if (! empty($catalogueSubs))
            <div class="yk-cat-head__subs" role="navigation" aria-label="{{ $label }} services">
                <a
                    href="{{ route('categories.show', ['category' => $category['slug'] ?? '', 'tab' => $activeTab]) }}"
                    class="yk-cat-head__sub{{ $activeSub ? '' : ' is-active' }}"
                >All</a>
                @foreach ($catalogueSubs as $sub)
                    @php
                        $waText = ($sub['whatsapp_code'] ?? null)
                            ? sprintf("Hi YuktiOne, I'm looking for help with %s – %s. [%s]", $label, $sub['name'], $sub['whatsapp_code'])
                            : null;
                    @endphp
                    <a
                        href="{{ route('categories.show', array_filter([
                            'category' => $category['slug'] ?? '',
                            'sub' => $sub['slug'] ?? '',
                            'tab' => ($activeTab !== 'tools' && $activeTab !== '') ? $activeTab : null,
                        ])) }}"
                        class="yk-cat-head__sub{{ ($activeSub === ($sub['slug'] ?? '')) ? ' is-active' : '' }}"
                        @if ($waText) data-wa-prefill="{{ $waText }}" @endif
                    >{{ $sub['name'] }}</a>
                @endforeach
            </div>
        @endif

        @if (! empty($tabs))
            <div class="yk-cat-head__tabs" role="tablist" aria-label="{{ $label }} content">
                @foreach ($tabs as $key => $tabLabel)
                    @php
                        $isActive = $activeTab === $key;
                        $icon = $tabIcons[$key] ?? $tabIcons['tools'];
                        $displayLabel = $key === 'tools'
                            ? match ($category['slug'] ?? '') {
                                'career-counselling' => 'Career Tools',
                                'mental-wellness' => 'Wellness Tools',
                                default => $label.' Tools',
                            }
                            : $tabLabel;
                    @endphp
                    <button
                        type="button"
                        class="yk-cat-head__tab{{ $isActive ? ' is-active' : '' }}"
                        role="tab"
                        id="cat-tab-{{ $key }}"
                        aria-selected="{{ $isActive ? 'true' : 'false' }}"
                        aria-controls="cat-panel-{{ $key }}"
                        data-cat-tab="{{ $key }}"
                        tabindex="{{ $isActive ? '0' : '-1' }}"
                    >
                        <span class="yk-cat-head__tab-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">{!! $icon !!}</svg>
                        </span>
                        <span class="yk-cat-head__tab-label">{{ $displayLabel }}</span>
                    </button>
                @endforeach
                @if (! config('yuktione.programmes_enabled'))
                    <button type="button" class="yk-cat-head__tab is-disabled" role="tab"
                            aria-selected="false" aria-disabled="true" disabled>
                        <span class="yk-cat-head__tab-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">{!! $tabIcons['programmes'] !!}</svg>
                        </span>
                        <span class="yk-cat-head__tab-label">Programmes</span>
                        <em class="yk-cat-head__soon">Soon</em>
                    </button>
                @endif
            </div>
        @endif
    </div>
</header>
