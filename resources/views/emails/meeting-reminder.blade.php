@extends('emails.layouts.base')

@php
    $brand = config('yuktione.name', 'YuktiOne');
    $tz = config('meetings.timezone', 'Asia/Kolkata');
    $sessionDate = \Carbon\Carbon::parse($timedate->date)->timezone($tz)->format('D, j M Y');
    $lead = $offsetMinutes >= 1440 ? 'in about 24 hours' : 'in about 1 hour';
@endphp

@section('title', 'Meeting reminder')
@section('preheader', 'Your '.$brand.' meeting starts '.$lead.'.')
@section('heading', 'Upcoming meeting reminder')
@section('subtitle', 'Your session starts '.$lead)

@section('content')
    <p style="margin:0 0 14px;">
        This is a friendly reminder from {{ $brand }} that your meeting is scheduled {{ $lead }}.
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

    @if (!empty($timedate->meeting_link))
        @include('emails.partials.button', [
            'url' => $timedate->meeting_link,
            'label' => 'Join meeting',
        ])
        <p style="margin:16px 0 0;font-size:13px;color:#64748b;word-break:break-all;">
            {{ $timedate->meeting_link }}
        </p>
    @endif

    @include('emails.partials.note', [
        'text' => 'If this session was cancelled or moved, you can ignore this reminder. Manage appointments from your '.$brand.' dashboard.',
    ])
@endsection
