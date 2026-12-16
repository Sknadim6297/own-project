@php
    $name = trim((string) $friend->referee?->name);
    $claim = $friend->purchaseClaim;
    $reward = $claim?->reward;
    $category = match ($claim?->purchase_type) {
        'session' => 'Session',
        'tool' => 'Tool',
        'programme' => 'Programme',
        default => null,
    };
    $completion = $friend->activated_at ? match ($friend->activation_meta['kind'] ?? null) {
        'expert_booking' => 'Completed a session booking',
        'tool_completion' => 'Completed a tool',
        default => null,
    } : null;

    if ($claim?->completed_at) {
        $completion = 'First purchase completed';
    }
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
            @elseif ($claim?->paid_at)
                <span class="re-ok">✓ First purchase paid</span>
            @endif
            @if ($reward?->status === 'reversed')
                <span>Reward reversed</span>
            @elseif ($reward?->status === 'void')
                <span>Reward not earned</span>
            @endif
        </div>
    </div>
    @if ($reward?->status === 'earned' && $reward->grantEntry)
        <div class="re-amt re-got">+{{ $formatPaise($reward->grantEntry->amount_paise) }}</div>
    @elseif ($reward?->status === 'pending')
        <div class="re-amt re-wait">{{ $formatPaise($reward->amount_paise) }} on the way</div>
    @endif
</div>
