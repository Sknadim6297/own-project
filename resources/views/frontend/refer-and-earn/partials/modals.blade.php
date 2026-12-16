<dialog class="re-modal" id="refer-earn-qr" aria-labelledby="refer-earn-qr-title">
    <div class="re-mbox">
        <button type="button" class="re-x" data-close-dialog aria-label="Close" autofocus>×</button>
        <h3 id="refer-earn-qr-title">Scan to join YuktiOne</h3>
        <p>Show this to your friend. They scan it with their phone camera.</p>
        <div class="re-qr">
            <div class="re-logo">Y1</div>
            <span class="re-qr-note">QR code not available yet.</span>
        </div>
        <div class="re-gift2">🎁 They get {{ $friendDiscount }} off · Code <b>{{ $inviteCode }}</b></div>
        <div class="re-mbtns">
            <button type="button" class="re-btn re-ghost" disabled>Download QR</button>
            <button type="button" class="re-btn" disabled>Share QR</button>
        </div>
    </div>
</dialog>

<dialog class="re-modal" id="refer-earn-whatsapp" aria-labelledby="refer-earn-whatsapp-title">
    <div class="re-mbox">
        <button type="button" class="re-x" data-close-dialog aria-label="Close" autofocus>×</button>
        <h3 id="refer-earn-whatsapp-title">Message your friend gets</h3>
        <p>Opens WhatsApp with this ready to send.</p>
        <div class="re-msg">Hi! I use YuktiOne to talk to trusted experts and use their tools. Join with my link and get <b>{{ $friendDiscount }}</b> off your first session, tool or programme 🎁<br><br>👉 {{ $inviteUrl }}<br>Or use my code: <b>{{ $inviteCode }}</b></div>
        <button type="button" class="re-btn re-whatsapp-send" disabled title="Sending from this preview is not available">Open WhatsApp</button>
    </div>
</dialog>
