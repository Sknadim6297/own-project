<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="You are already logged in to YuktiOne">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#8A0F4D">
    <title>You are already logged in | YuktiOne</title>
    @include('partials.dm-sans')
    <link rel="icon" type="image/png" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
    @vite(['resources/css/tazen.css', 'resources/css/auth-theme.css'])
</head>
<body class="yuktione-auth-page min-h-screen bg-background font-sans text-text-primary antialiased">
    <main class="flex min-h-screen items-center justify-center bg-linear-to-br from-brand-50 via-background to-white px-3 py-5 sm:px-5">
        <section class="w-full max-w-lg rounded-panel border border-divider bg-surface p-5 shadow-card sm:p-8" aria-labelledby="already-logged-in-title">
            <header class="mb-6">
                <a href="{{ route('home') }}" aria-label="YuktiOne home" class="mb-5 inline-flex items-center">
                    <img src="{{ asset('frontend/assets/Yuktione_logo.png') }}" alt="YuktiOne" class="h-8 w-auto max-w-36 object-contain sm:h-9">
                </a>
                <p class="text-xs font-semibold uppercase tracking-wide text-brand-primary">Customer account</p>
                <h1 id="already-logged-in-title" class="mt-2 text-2xl font-semibold tracking-tight text-brand-950 sm:text-3xl">
                    You are already logged in
                </h1>
                <p class="mt-2 text-sm leading-6 text-text-muted">
                    @if(($context ?? 'register') === 'login')
                        You already have an active customer session, so the login form is not needed.
                    @else
                        You already have a customer account, so customer registration is not needed.
                    @endif
                </p>
            </header>

            <div class="space-y-3">
                <a
                    href="{{ $dashboardUrl }}"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-control border border-brand-primary bg-brand-primary px-4 text-sm font-semibold text-white transition hover:bg-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"
                >
                    Go to your dashboard
                </a>

                <a
                    href="{{ $professionalRegisterUrl }}"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-control border border-brand-200 bg-brand-50 px-4 text-sm font-semibold text-brand-primary transition hover:bg-brand-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"
                >
                    Join as a Professional
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 12h15M13 6l6 6-6 6"/>
                    </svg>
                </a>

                <a
                    href="{{ route('home') }}"
                    class="inline-flex min-h-10 w-full items-center justify-center rounded-control px-4 text-sm font-medium text-text-secondary transition hover:text-brand-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"
                >
                    Back to home
                </a>
            </div>
        </section>
    </main>
</body>
</html>
