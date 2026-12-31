<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $brand }} — email template previews (local)</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 2rem; color: #142B4D; }
        h1 { font-size: 1.35rem; }
        ul { line-height: 1.9; }
        a { color: #8a0f4d; }
        .meta { color: #64748b; font-size: 0.9rem; margin-bottom: 1.5rem; }
    </style>
</head>
<body>
    <h1>Email template previews</h1>
    <p class="meta">{{ $brand }} · local environment only · SMTP not used for previews</p>
    <p><a href="{{ route('dev.email-previews.capture') }}">Capture all templates to log mailer</a> (writes to <code>storage/logs/laravel.log</code>)</p>
    <ul>
        @foreach ($templates as $template)
            <li>
                <a href="{{ route('dev.email-previews.show', $template['slug']) }}" target="_blank" rel="noopener">{{ $template['label'] }}</a>
                @if ($template['subject'])
                    <span style="color:#64748b;"> — {{ $template['subject'] }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</body>
</html>