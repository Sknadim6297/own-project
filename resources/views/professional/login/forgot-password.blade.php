<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#8a0f4d">
    <title>Forgot Password | YuktiOne</title>
    @include('partials.dm-sans')
    <link rel="icon" type="image/png" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
    @vite(['resources/css/tazen.css', 'resources/css/auth-theme.css', 'resources/css/yuktione-feedback.css'])
    @include('partials.auth-recovery-chrome')
</head>
<body class="yuktione-auth-page auth-recovery-page auth-recovery-page--professional min-h-screen bg-background font-sans text-text-primary antialiased">
    <main class="mx-auto flex min-h-dvh w-full max-w-md items-center justify-center px-4 py-8 sm:px-6">
        <section class="w-full rounded-panel border border-border bg-surface p-5 shadow-popover sm:p-8" aria-labelledby="recovery-title">
            <a href="{{ route('home') }}" class="mb-5 flex justify-center" aria-label="YuktiOne home">
                <img src="{{ asset('frontend/assets/Yuktione_logo.png') }}" alt="YuktiOne" width="155" height="50" class="h-10 w-auto object-contain">
            </a>
            <div class="mb-5">
                <span class="mb-3 inline-flex rounded-full bg-brand-50 px-3 py-1 text-[10px] font-semibold tracking-wide text-brand-800">PROFESSIONAL ACCOUNT</span>
                <p class="mb-2 text-sm font-semibold uppercase tracking-[0.16em] text-brand-primary">Account recovery</p>
                <h1 id="recovery-title" class="text-2xl font-semibold text-brand-secondary">Forgot password?</h1>
                <p class="mt-2 text-sm leading-6 text-text-secondary">Enter your registered email address and we'll send you a password reset link.</p>
            </div>

            @if (session('status'))
                <div class="mb-5 rounded-card border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            <form id="forgotPasswordForm" method="POST" action="{{ route('professional.forgot.send') }}" class="grid gap-3" novalidate data-reset-status="{{ session('status') ? 'sent' : '' }}" data-cooldown-key="yuktione.professional-password-reset-cooldown">
                @csrf
                <div>
                    <label for="email" class="mb-2 block text-sm font-semibold text-text-primary">Email address</label>
                    <input
                        id="email"
                        type="email"
                        name="email"
                        value="{{ old('email') }}"
                        required
                        autocomplete="email"
                        autofocus
                        placeholder="Enter your email address"
                        aria-describedby="email-error"
                        class="min-h-11 w-full rounded-control border border-border bg-surface px-3.5 py-2.5 text-base text-text-primary placeholder:text-text-muted outline-none transition focus-visible:border-brand-primary focus-visible:ring-4 focus-visible:ring-brand-100 sm:text-sm @error('email') border-red-500 @enderror"
                    >
                    @error('email')
                        <span id="email-error" class="mt-2 block text-sm text-red-700" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>

                <button
                    type="submit"
                    id="forgotSubmit"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-control bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-wait disabled:opacity-70"
                >
                    <span id="forgotSubmitLabel">{{ __('Send Password Reset Link') }}</span>
                    <svg id="forgotSubmitSpinner" class="hidden size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"></path>
                    </svg>
                </button>
                <a href="{{ route('professional.login') }}" class="block text-center text-sm font-medium text-brand-primary transition hover:text-brand-800">Back to Professional Sign In</a>
            </form>
        </section>
    </main>
    <x-yuktione.feedback />
    @vite(['resources/js/yuktione-feedback.js', 'resources/js/password-reset-request.js'])
    <script type="module">
        const status = @json(session('status'));
        const error = @json($errors->first('email'));
        const form = document.getElementById('forgotPasswordForm');
        const submitButton = document.getElementById('forgotSubmit');
        const submitLabel = document.getElementById('forgotSubmitLabel');
        const submitSpinner = document.getElementById('forgotSubmitSpinner');

        const notify = () => {
            if (!window.YuktioneToast) {
                return false;
            }
            if (status) {
                window.YuktioneToast.success(status, { title: 'Check your email' });
            }
            if (error) {
                window.YuktioneToast.error(error, { title: 'Unable to send reset link' });
            }
            return true;
        };
        if (!notify()) {
            window.addEventListener('load', notify, { once: true });
        }

        form?.addEventListener('submit', () => {
            if (!submitButton) {
                return;
            }
            submitButton.disabled = true;
            if (submitLabel) {
                submitLabel.textContent = 'Sending…';
            }
            submitSpinner?.classList.remove('hidden');
        });
    </script>
</body>
</html>
