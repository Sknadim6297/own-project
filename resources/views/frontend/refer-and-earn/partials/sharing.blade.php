<div @class(['re-card' => empty($inSharingDialog)])>
    @if (!empty($inSharingDialog))
        <h3 id="refer-earn-sharing-title">Share with a friend</h3>
    @else
        <h3>Your invite link</h3>
    @endif
    <div class="re-link">
        <input value="{{ $inviteUrl ? \Illuminate\Support\Str::after($inviteUrl, '://') : 'Invite link unavailable' }}" readonly aria-label="Invite link">
        <button type="button" class="re-btn" data-copy="{{ $inviteUrl }}" data-copy-feedback="Link copied" @disabled(!$inviteUrl)>Copy</button>
    </div>
    <div class="re-share">
        <button type="button" data-open-dialog aria-haspopup="dialog" aria-controls="refer-earn-whatsapp" @disabled(!$inviteUrl)><svg viewBox="0 0 24 24" fill="#25d366" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2z"/></svg>WhatsApp</button>
        <button type="button" data-share-link @disabled(!$inviteUrl)><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg>Share</button>
        <button type="button" data-open-dialog aria-haspopup="dialog" aria-controls="refer-earn-qr" @disabled(!$inviteUrl)><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/></svg>QR code</button>
    </div>
    <div class="re-codebox">
        <div><small>Your invite code</small><b>{{ $inviteCode }}</b></div>
        <button type="button" data-copy="{{ $inviteCode }}" data-copy-feedback="Code copied" @disabled(!$inviteUrl)>Copy code</button>
    </div>
    <div class="re-code">Tip: every tool, expert and programme page also has a <b>Share with a friend</b> button. It uses this same link.</div>
</div>
