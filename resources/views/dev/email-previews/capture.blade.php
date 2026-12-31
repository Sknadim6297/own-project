<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Email capture (log mailer)</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 2rem; }
        li { margin: 0.35rem 0; }
        code { background: #f1f5f9; padding: 0.15rem 0.35rem; border-radius: 4px; }
    </style>
</head>
<body>
    <h1>Captured to log mailer</h1>
    <p>Inspect <code>{{ $logPath }}</code> for Message-ID blocks (no messages sent to real inboxes).</p>
    <ul>
        @foreach ($captured as $line)
            <li>{{ $line }}</li>
        @endforeach
    </ul>
    <p><a href="{{ route('dev.email-previews.index') }}">Back to index</a></p>
</body>
</html>