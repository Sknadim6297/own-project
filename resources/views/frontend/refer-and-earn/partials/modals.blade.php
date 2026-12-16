<dialog class="re-modal" id="refer-earn-qr" aria-labelledby="refer-earn-qr-title">
    <div class="re-mbox">
        <button type="button" class="re-x" data-close-dialog aria-label="Close" autofocus>×</button>
        <h3 id="refer-earn-qr-title">Scan to join YuktiOne</h3>
        <p>
            Show this to your friend. They scan it with their phone camera.
            @if ($localQrPreview)<br><small>This local preview link won’t open on another device.</small>@endif
        </p>
        <div class="re-qr">
            <canvas data-qr-canvas aria-label="QR code for your YuktiOne referral link" hidden></canvas>
            <span class="re-qr-note" data-qr-status role="status"></span>
        </div>
        <div class="re-gift2">🎁 They get {{ $friendDiscount }} off · Code <b>{{ $inviteCode }}</b></div>
        <div class="re-mbtns">
            <button type="button" class="re-btn re-ghost" data-qr-download disabled>Download QR</button>
            <button type="button" class="re-btn" data-qr-share disabled>Share QR</button>
        </div>
    </div>
</dialog>

<dialog class="re-modal" id="refer-earn-whatsapp" aria-labelledby="refer-earn-whatsapp-title">
    <div class="re-mbox">
        <button type="button" class="re-x" data-close-dialog aria-label="Close" autofocus>×</button>
        <h3 id="refer-earn-whatsapp-title">Message your friend gets</h3>
        <p>Opens WhatsApp with this ready to send.</p>
        <div class="re-msg">Hi! I use YuktiOne to talk to trusted experts and use their tools. Join with my link and get <b>{{ $friendDiscount }}</b> off your first session, tool or programme 🎁<br><br>👉 {{ $inviteUrl }}<br><br>Or use my code: <b>{{ $inviteCode }}</b></div>
        @if ($whatsAppUrl)
            <a class="re-btn re-whatsapp-send" href="{{ $whatsAppUrl }}" target="_blank" rel="noopener noreferrer">Open WhatsApp</a>
        @endif
    </div>
</dialog>
