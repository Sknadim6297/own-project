@extends('emails.layouts.base')

@section('title', $subject ?? $brand.' notification')
@section('preheader', 'You have a new message from the '.$brand.' administration team.')
@section('heading', $subject ?? 'Admin notification')
@section('subtitle', 'Official communication from '.$brand)

@section('content')
    <p style="margin:0 0 16px;">Dear {{ $recipientName }},</p>
    <p style="margin:0 0 14px;">The {{ $brand }} administration team wants to share the following update:</p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:8px 0 18px;background-color:#f8fbfa;border:1px solid #e2e8ee;border-radius:10px;">
        <tr>
            <td style="padding:18px;font-size:15px;line-height:1.65;color:#142B4D;">
                {!! nl2br(e($messageContent)) !!}
            </td>
        </tr>
    </table>

    <p style="margin:0;color:#5b6b7c;font-size:14px;">
        If you have questions about this message, contact
        <a href="mailto:{{ $supportEmail }}" style="color:#8a0f4d;text-decoration:none;">{{ $supportEmail }}</a>.
    </p>
@endsection
