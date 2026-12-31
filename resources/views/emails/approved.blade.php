@extends('emails.layouts.base')

@section('emailBrandTheme', 'yuktione')
@section('title', 'Application approved')
@section('preheader', 'Complete your profile to go live and start receiving bookings.')
@section('heading', 'Application approved 🎉')
@section('subtitle', 'Welcome to the '.$brand.' expert network')

@section('content')
    <p style="margin:0 0 16px;">Hi {{ $firstName }},<br>Your application is approved for:</p>
    <p style="margin:0 0 22px;padding:14px 18px;background:#fff1f6;border-radius:8px;color:#8a0f4d;">
        <strong>{{ $profileTitle }}@if ($category !== '') · {{ $category }}@endif</strong>
    </p>
    <p style="margin:0 0 10px;">Complete your profile to <strong>go live</strong> and start receiving bookings:</p>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
        @foreach (['Photo and short bio', 'Prices and session plans', 'Available slots'] as $item)
            <tr>
                <td width="26" style="padding:4px 0;color:#8a0f4d;font-weight:700;">✓</td>
                <td style="padding:4px 0;">{{ $item }}</td>
            </tr>
        @endforeach
    </table>
    <p style="margin:16px 0;">Your profile becomes visible to customers as soon as these are added.</p>
    @include('emails.partials.button', [
        'url' => route('professional.profile.index'),
        'label' => 'Complete my profile',
    ])
    <p style="margin:0;text-align:center;font-size:14px;">Need help?
        <a href="https://wa.me/919147421560?text=Hi%2C%20I%27m%20a%20newly%20approved%20expert%20and%20need%20help%20completing%20my%20profile." style="color:#8a0f4d;font-weight:700;">Chat with us on WhatsApp →</a>
    </p>
@endsection

@section('emailFooter')
    @php($emailBrand = \App\Support\EmailBranding::layoutVariables())
    <div style="background:#fff1f6;padding:22px 28px;text-align:center;font-size:12px;line-height:1.7;color:#626270;">
        <strong style="color:#1f1f1f;">{{ $emailBrand['brand'] }}</strong><br>
        <a href="{{ $emailBrand['brandUrl'] }}" style="color:#8a0f4d;">{{ parse_url($emailBrand['brandUrl'], PHP_URL_HOST) ?: $emailBrand['brandUrl'] }}</a><br>
        This is an automated message. Please do not reply to this email.
    </div>
@endsection
