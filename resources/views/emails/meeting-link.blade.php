@extends('emails.layouts.base')

@php
    $brand = config('yuktione.name', 'YuktiOne');
    $tz = config('meetings.timezone', 'Asia/Kolkata');
    $sessionDate = \Carbon\Carbon::parse($timedate->date)->timezone($tz)->format('D, j M Y');
@endphp

@section('title', 'Meeting link ready')
@section('preheader', 'Your '.$brand.' meeting link is ready.')
@section('heading', 'Meeting link ready')
@section('subtitle', 'Join details for your scheduled session')

@section('content')
    <p style="margin:0 0 14px;">
        @if ($recipientType === 'professional')
            A meeting link has been issued for your upcoming session with {{ $booking->customer_name }}.
        @elseif ($recipientType === 'admin')
            A meeting link was generated for booking #{{ $booking->id }}.
        @else
            Your {{ $brand }} meeting link is ready. Save it for your session.
        @endif
    </p>

    @include('emails.partials.info-card', [
        'title' => 'Session',
        'rows' => [
            ['label' => 'Service', 'value' => e($booking->service_name ?: 'Consultation')],
            ['label' => 'Date', 'value' => e($sessionDate)],
            ['label' => 'Time', 'value' => e($timedate->time_slot)],
            ['label' => 'Timezone', 'value' => e($tz)],
        ],
    ])

    @include('emails.partials.button', [
        'url' => $meetingLink,
        'label' => 'Join meeting',
    ])

    <p style="margin:16px 0 0;font-size:13px;color:#64748b;word-break:break-all;">
        {{ $meetingLink }}
    </p>

    @include('emails.partials.note', [
        'text' => '<strong>Tip:</strong> Open the link a few minutes early. This room was created with free open-source meeting software for your YuktiOne session.',
    ])
@endsection
