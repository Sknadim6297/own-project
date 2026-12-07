@props([
    'title' => 'No programmes here',
    'accent' => 'just yet',
    'description' => 'We don’t have a programme in this category right now. Do check back later, or explore our free tools meanwhile.',
])

<section class="yk-programmes-empty" role="status">
    <span class="yk-programmes-empty__icon" aria-hidden="true">
        <svg viewBox="0 0 32 32" fill="none">
            <path d="M16 25V15m0 4c-5.3 0-8.5-2.9-8.5-8 5.2 0 8.5 2.5 8.5 8Zm0-5c0-5 3.2-8 8.5-8 0 5.1-3.2 8-8.5 8Z" />
        </svg>
    </span>
    <h2 class="yk-programmes-empty__title">{{ $title }} <span>{{ $accent }}</span></h2>
    <p class="yk-programmes-empty__description">{{ $description }}</p>
    <a class="yk-programmes-empty__action" href="{{ route('tools.index') }}">
        Explore Free Tools
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M5 12h14m-6-6 6 6-6 6" />
        </svg>
    </a>
</section>
