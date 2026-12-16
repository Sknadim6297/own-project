@php
    $name = trim((string) $friend->referee?->name);
    $category = match ($friend->referral_type) {
        'expert' => 'Session',
        'tool' => 'Tool',
        'programme' => 'Programme',
        default => null,
    };
    $completion = $friend->activated_at ? match ($friend->activation_meta['kind'] ?? null) {
        'expert_booking' => 'Completed a session booking',
        'tool_completion' => 'Completed a tool',
        default => null,
    } : null;
@endphp

<div class="re-fr">
    <div class="re-av" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($name, 0, 1)) }}</div>
    <div>
        <b>{{ $name ?: 'Name unavailable' }}</b>@if ($category)<span class="re-ttag">{{ $category }}</span>@endif
        <small>Joined {{ $friend->signed_up_at->format('j M') }}</small>
        <div class="re-prog">
            <span class="re-ok">✓ Joined</span>
            @if ($completion)
                <span class="re-ok">✓ {{ $completion }}</span>
            @endif
        </div>
    </div>
</div>
