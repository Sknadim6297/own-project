<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Refer &amp; Earn | YuktiOne</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&amp;family=DM+Sans:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link href="{{ asset('frontend/assets/css/refer-and-earn.css') }}?v={{ filemtime(public_path('frontend/assets/css/refer-and-earn.css')) }}" rel="stylesheet">
</head>
<body class="refer-earn re-invitation-page">
    <main class="re-wrap">
        <section class="re-card re-land" aria-labelledby="re-invitation-title">
            @if ($code)
                <span class="re-tag">🎁 A gift from {{ $inviter }}</span>
                <h2 id="re-invitation-title">{{ $inviter }} invited you to YuktiOne</h2>
                <p>Talk to trusted experts for mind, career, money and more.</p>
                @if ($discount !== null)
                    <div class="re-coupon"><div class="re-num">{{ $discount }}</div><small>off your first session, tool or programme</small></div>
                @endif
                <div class="re-applied" role="status">✓ Code {{ $code }} applied</div>
                <a class="re-btn" href="{{ $registerUrl }}">{{ $discount === null ? 'Join free' : 'Join free and claim '.$discount }}</a>
            @else
                <h2 id="re-invitation-title">Invited to YuktiOne?</h2>
                <p>Enter your friend's referral code to see their invitation.</p>
            @endif

            <form class="re-note re-manual" method="post" action="{{ route('referral.apply') }}">
                @csrf
                <b>Signing up without the link?</b><br><label for="referral-code">Enter the code your friend gave you:</label>
                <div class="re-enter">
                    <input id="referral-code" name="referral_code" type="text" maxlength="32" autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="Enter invite code" required @if ($feedback) aria-describedby="referral-feedback" @endif>
                    <button class="re-btn re-lite" type="submit">Apply</button>
                </div>
                @if ($feedback)
                    <div id="referral-feedback" class="re-feedback" role="status">{{ $feedback }}</div>
                @endif
            </form>
            <div class="re-note">Already have an account? <a href="{{ $loginUrl }}">Log in</a></div>
        </section>
    </main>
</body>
</html>
