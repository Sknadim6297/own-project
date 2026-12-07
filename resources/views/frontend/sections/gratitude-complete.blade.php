@extends('layouts.layout')

@section('title', 'Beautifully done! | YuktiOne')
@section('meta_description', 'You took a moment to appreciate the good in your day.')
@section('body_class', 'yk-gratitude-body')

@section('content')
@php
    $nextMilestone = null;
    foreach ($milestones as $candidate) {
        if ($dashboard['notes'] < $candidate['count']) {
            $nextMilestone = $candidate;
            break;
        }
    }

    $jarColors = ['#f5b041', '#e88bb0', '#9b7ee6', '#7fc8a9', '#f28c6b', '#6fb3e0'];
    $jarPaperCount = min($notesInJar, 30);
    $noteRotations = ['-1.5deg', '1deg', '-.5deg'];
    $confettiColors = ['#f5b041', '#e88bb0', '#9b7ee6', '#7fc8a9', '#c2246f', '#6fb3e0'];
@endphp
<main class="yk-gratitude yk-gratitude-complete yk-tools-ds" data-yk-tools-ds data-yk-gratitude>
    <div class="yk-gratitude__wrap yk-gratitude-complete__wrap">
        <section class="yk-gratitude-complete__panel">
            @if ($milestone)
                <div class="yk-gratitude-complete__milestone" role="status">
                    <div class="yk-gratitude-complete__confetti" aria-hidden="true">
                        @for ($confetti = 0; $confetti < 36; $confetti++)
                            @php
                                $confettiLeft = ($confetti * 29) % 100;
                                $confettiDelay = ($confetti % 9) * 0.12;
                                $confettiDuration = 2.2 + ($confetti % 5) * 0.3;
                            @endphp
                            <i style="left: {{ $confettiLeft }}%; background: {{ $confettiColors[$confetti % count($confettiColors)] }}; animation-delay: {{ $confettiDelay }}s; animation-duration: {{ $confettiDuration }}s"></i>
                        @endfor
                    </div>
                    <svg class="yk-gratitude-complete__medal" viewBox="0 0 64 64" aria-hidden="true">
                        <path d="M20 4h10l4 16H24zM44 4H34l-4 16h10z" fill="#a51359"/>
                        <circle cx="32" cy="38" r="20" fill="#f5b041" stroke="#bd720e" stroke-width="3"/>
                        <circle cx="32" cy="38" r="14" fill="none" stroke="#fff3d6" stroke-width="2"/>
                        <text x="32" y="43" text-anchor="middle" font-family="Outfit,sans-serif" font-weight="600" font-size="{{ $milestone['count'] > 99 ? 12 : 15 }}" fill="#7d4a0c">{{ $milestone['count'] }}</text>
                    </svg>
                    <div>
                        <small>MILESTONE UNLOCKED</small>
                        <h2>{{ $milestone['title'] }}</h2>
                        <p>{{ $milestone['description'] }}</p>
                    </div>
                </div>
            @endif

            <div class="yk-gratitude-complete__done">
                <div class="yk-gratitude-complete__jar" role="img" aria-label="Jar {{ $jarNumber }}, {{ $notesInJar }} of 30 gratitude notes">
                    <svg viewBox="0 0 240 240" aria-hidden="true">
                        <ellipse cx="120" cy="226" rx="78" ry="8" fill="#000" opacity=".07"/>
                        <rect x="82" y="22" width="76" height="16" rx="6" fill="#c9a27a"/>
                        <rect x="78" y="34" width="84" height="10" rx="4" fill="#b8895f"/>
                        <path d="M84 44q-38 10-38 50v108q0 20 20 20h108q20 0 20-20V94q0-40-38-50z" fill="rgba(255,255,255,.55)" stroke="#d9cbd6" stroke-width="3"/>
                        <defs>
                            <clipPath id="yk-gratitude-jar-clip">
                                <path d="M86 47q-36 10-36 47v108q0 17 17 17h106q17 0 17-17V94q0-37-36-47z"/>
                            </clipPath>
                        </defs>
                        <g clip-path="url(#yk-gratitude-jar-clip)">
                            @for ($jarNote = 0; $jarNote < $jarPaperCount; $jarNote++)
                                @php
                                    $jarRow = intdiv($jarNote, 6);
                                    $jarColumn = $jarNote % 6;
                                    $jarX = 56 + $jarColumn * 21 + ($jarRow % 2 ? 6 : 0);
                                    $jarY = 196 - $jarRow * 29;
                                    $jarRotation = (($jarNote * 37) % 30) - 15;
                                    $jarDelay = ($jarNote - $jarPaperCount + 3) * 0.15 + 0.2;
                                @endphp
                                <rect
                                    x="{{ $jarX }}"
                                    y="{{ $jarY }}"
                                    width="22"
                                    height="20"
                                    rx="4"
                                    fill="{{ $jarColors[$jarNote % count($jarColors)] }}"
                                    transform="rotate({{ $jarRotation }} {{ $jarX + 11 }} {{ $jarY + 10 }})"
                                    @if ($jarNote >= $jarPaperCount - 3)
                                        style="animation: yk-gratitude-note-drop .7s {{ $jarDelay }}s ease backwards"
                                    @endif
                                />
                            @endfor
                        </g>
                        <path d="M64 80q-6 30 0 110" stroke="#fff" stroke-width="6" stroke-linecap="round" opacity=".7"/>
                    </svg>
                    <p class="yk-gratitude-complete__jar-count"><b>Jar {{ $jarNumber }}</b> · {{ $notesInJar }} of 30 notes</p>
                </div>

                <div class="yk-gratitude-complete__message">
                    <h1>Beautifully done</h1>
                    @if ($feelings !== [])
                        <div class="yk-gratitude-complete__feelings" aria-label="How you felt">
                            @foreach ($feelings as $feeling)
                                <i>{{ $feeling['emoji'] }} {{ $feeling['label'] }}</i>
                            @endforeach
                        </div>
                    @endif
                    <p class="yk-gratitude-complete__subtitle">
                        @if ($dashboard['streak'] > 1)
                            {{ $dashboard['streak'] }} days in a row. Keep growing, one day at a time.
                        @else
                            You took a moment to appreciate the good in your day.
                        @endif
                    </p>
                    <div class="yk-gratitude-complete__notes">
                        @foreach ($cards as $card)
                            @if (!$card['skipped'])
                                @php
                                    $noteTone = ['c1', 'c2', 'c3'][$loop->index % 3];
                                    $noteRotation = $noteRotations[$loop->index % count($noteRotations)];
                                @endphp
                                <article class="yk-gratitude-complete__note {{ $noteTone }}" style="--note-rotation: {{ $noteRotation }}">
                                    <small>{{ $card['label'] }}</small>
                                    <p>{{ $card['answer'] }}</p>
                                </article>
                            @endif
                        @endforeach
                    </div>
                    @if ($nextMilestone)
                        <p class="yk-gratitude-complete__next">
                            {{ $nextMilestone['count'] - $dashboard['notes'] }} more note{{ $nextMilestone['count'] - $dashboard['notes'] === 1 ? '' : 's' }} to unlock “{{ $nextMilestone['title'] }}”
                        </p>
                    @endif
                </div>
            </div>

            @if ($needsCare)
                <aside class="yk-gratitude-complete__care">
                    <b>Tough days happen ❤️</b>
                    <p>You still found something good today. That takes strength. Be gentle with yourself tonight.</p>
                </aside>
            @endif

            @if ($memory)
                <aside class="yk-gratitude-complete__memory">
                    <small>FROM YOUR JAR</small>
                    <p>“{{ $memory['answer'] }}”</p>
                    <span>{{ $memory['label'] }} · {{ \Carbon\Carbon::parse($memory['datetime'])->timezone(\App\Services\GratitudeJournal::TIMEZONE)->format('j M') }}</span>
                </aside>
            @endif

            <aside class="yk-gratitude-complete__support">
                <p>
                    {{ $needsCare ? 'Feeling heavy today?' : 'Need someone to listen?' }}
                    <span>{{ $needsCare ? 'Sometimes it helps to talk it through. A YuktiOne psychologist is here for you, privately.' : 'Talk privately with a YuktiOne psychologist. No judgement, just support.' }}</span>
                </p>
                <a href="{{ $psychologistsUrl }}" target="_blank" rel="noopener">Book a private session <span aria-hidden="true">→</span></a>
            </aside>
        </section>
    </div>

    <div class="yk-gratitude__cta yk-gratitude-complete__cta">
        <div class="yk-gratitude__cta-inner">
            <span class="yk-gratitude-complete__saved">Saved for {{ \Carbon\Carbon::parse($datetime)->timezone(\App\Services\GratitudeJournal::TIMEZONE)->format('j M') }}</span>
            <a class="yk-gratitude-complete__action" href="{{ route('tools.psychology.gratitude.edit', $entry->id) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg> Edit
            </a>
            <a class="yk-gratitude-complete__action" href="{{ route('tools.psychology.gratitude.history') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg> History
            </a>
            <a class="yk-gratitude-complete__action is-primary" href="{{ route('tools.psychology.gratitude') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg> New
            </a>
        </div>
    </div>
</main>
@endsection
