@extends('emails.layouts.base')

@section('title', 'Welcome to '.$brand)
@section('preheader', 'Welcome to '.$brand.' — guidance for a brighter you.')
@section('heading', 'Welcome to '.$brand)
@section('subtitle', 'Guidance for a brighter you')

@section('content')
    <p style="margin:0 0 16px;">Hello{{ !empty($name) ? ' '.$name : '' }},</p>
    <p style="margin:0 0 14px;">Welcome to {{ $brand }}. Explore trusted professionals, practical tools, and personalised guidance in one place.</p>

    @include('emails.partials.button', [
        'url' => url('/'),
        'label' => 'Explore '.$brand,
    ])
@endsection
