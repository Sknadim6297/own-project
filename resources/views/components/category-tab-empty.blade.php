@props([
    /** @var 'experts'|'tools'|'programmes' */
    'variant' => 'programmes',
    'title' => null,
    'accent' => null,
    'description' => null,
    'actionHref' => null,
    'actionLabel' => null,
    'showAction' => true,
])

@php
    $presets = [
        'experts' => [
            'title' => 'No experts available',
            'accent' => 'yet.',
            'description' => null,
            'actionHref' => route('professionals'),
            'actionLabel' => 'Browse all experts',
        ],
        'tools' => [
            'title' => 'No tools available',
            'accent' => 'yet.',
            'description' => null,
            'actionHref' => route('tools.index'),
            'actionLabel' => 'Browse all tools',
        ],
        'programmes' => [
            'title' => 'No programmes available',
            'accent' => 'yet.',
            'description' => null,
            'actionHref' => route('tools.index'),
            'actionLabel' => 'Explore Free Tools',
        ],
    ];
    $preset = $presets[$variant] ?? $presets['programmes'];
    $resolvedTitle = $title ?? $preset['title'];
    $resolvedAccent = $accent ?? $preset['accent'];
    $resolvedDescription = $description ?? $preset['description'];
    $resolvedHref = $actionHref ?? $preset['actionHref'];
    $resolvedLabel = $actionLabel ?? $preset['actionLabel'];
@endphp

<section {{ $attributes->class(['yk-programmes-empty']) }} role="status">
    <span class="yk-programmes-empty__icon" aria-hidden="true">
        @if ($variant === 'experts')
            <svg viewBox="0 0 32 32" fill="none">
                <circle cx="16" cy="11" r="4.5" stroke="currentColor" stroke-width="1.8" />
                <path d="M8 26c0-4.4 3.6-8 8-8s8 3.6 8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </svg>
        @elseif ($variant === 'careers')
            <svg viewBox="0 0 32 32" fill="none">
                <rect x="6" y="11" width="20" height="14" rx="2.5" stroke="currentColor" stroke-width="1.8" />
                <path d="M12.5 11V9a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v2M6 17h20" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </svg>
        @elseif ($variant === 'tools')
            <svg viewBox="0 0 32 32" fill="none">
                <path d="M12.5 19.5 8 24l1 1 4.5-4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M21 8.5a4.5 4.5 0 0 0-6.4 6.4L8 21.5 10.5 24l6.1-6.1A4.5 4.5 0 0 0 21 8.5Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        @else
            <svg viewBox="0 0 32 32" fill="none">
                <path d="M16 25V15m0 4c-5.3 0-8.5-2.9-8.5-8 5.2 0 8.5 2.5 8.5 8Zm0-5c0-5 3.2-8 8.5-8 0 5.1-3.2 8-8.5 8Z" />
            </svg>
        @endif
    </span>
    <h2 class="yk-programmes-empty__title">{{ $resolvedTitle }} <span>{{ $resolvedAccent }}</span></h2>
    @if (filled($resolvedDescription))
        <p class="yk-programmes-empty__description">{{ $resolvedDescription }}</p>
    @endif
    @if ($showAction && filled($resolvedHref) && filled($resolvedLabel))
        <a class="yk-programmes-empty__action" href="{{ $resolvedHref }}">
            {{ $resolvedLabel }}
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M5 12h14m-6-6 6 6-6 6" />
            </svg>
        </a>
    @endif
</section>