@extends('layouts.layout')

@php
    $initialRole = $authRole
        ?? ((request()->routeIs('professional.login') || request()->is('professional/login') || request('role') === 'professional')
            ? 'professional'
            : 'customer');
@endphp

@push('head')
    <meta name="theme-color" content="#8A0F4D">
    <style>
        /* Match register pages — plum brand on login only */
        body.yuktione-auth-page,
        body.yuktione-auth-page .yuktione-auth-page,
        #loginPanel[data-yuktione-auth],
        #loginPanel[data-yuktione-panel="customer"],
        #termsDialog[data-yuktione-panel="customer"] {
            --yk-primary: #8a0f4d;
            --yk-primary-hover: #c3196b;
            --yk-primary-light: #f8eaf1;
            --yk-mint: #fff8fb;
            --yk-eucalyptus: #f8eaf1;
            --color-brand-50: #fff8fb;
            --color-brand-100: #f8eaf1;
            --color-brand-200: #f0d4e2;
            --color-brand-300: #e0b0c4;
            --color-brand-400: #c3196b;
            --color-brand-500: #8a0f4d;
            --color-brand-600: #c3196b;
            --color-brand-700: #6e0b3c;
            --color-brand-800: #5a0932;
            --color-brand-900: #1f1f1f;
            --color-brand-950: #141414;
            --color-brand-primary: #8a0f4d;
            --color-brand-secondary: #1a1a22;
            --color-brand-accent: #e0b0c4;
            --color-background: #fff8fb;
            --color-surface: #ffffff;
            --color-surface-muted: #fff1f6;
            --color-text-primary: #1a1a22;
            --color-text-secondary: #6b6b7a;
            --color-text-muted: #6b6b7a;
            --color-border: #d9d9de;
            --color-divider: #efe7ec;
            --color-info: #8a0f4d;
            --color-info-surface: #f8eaf1;
            --color-focus-ring: #8a0f4d;
            accent-color: #8a0f4d;
        }

        body.yuktione-auth-page {
            background: #fff8fb !important;
        }

        #loginPanel.yuktione-auth-page {
            background: #fff8fb !important;
        }

        .yuktione-auth-page [role="tab"][aria-selected="true"] {
            background-color: #8a0f4d !important;
            color: #ffffff !important;
            box-shadow: none;
        }

        .yuktione-auth-page [role="tab"][aria-selected="false"] {
            color: #6b6b7a;
        }

        .yuktione-auth-page [role="tab"][aria-selected="false"]:hover {
            color: #8a0f4d;
        }

        .yuktione-auth-page #signInButton:disabled {
            border-color: #8a0f4d;
            background-color: #8a0f4d;
            color: #ffffff;
            opacity: 0.72;
            cursor: wait;
        }
    </style>
@endpush

@section('title', $initialRole === 'professional' ? 'Professional Sign In | YuktiOne' : 'Customer Sign In | YuktiOne')
@section('meta_description', $initialRole === 'professional'
    ? 'Sign in to your YuktiOne professional account to manage your practice and bookings.'
    : 'Sign in to your YuktiOne customer account to manage consultations and bookings.')
@section('body_class', 'yuktione-auth-page')

@section('content')
<main id="loginPanel" data-yuktione-auth class="yuktione-auth-page flex min-h-dvh w-full items-center justify-center bg-background px-4 py-8 sm:px-6">
    <section class="w-full max-w-md rounded-panel border border-border bg-surface p-5 shadow-popover sm:p-8" aria-labelledby="login-heading">
        <div class="mx-auto w-full max-w-md">
            <a href="{{ route('home') }}" class="inline-flex items-center rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus-ring" aria-label="YuktiOne home">
                <img src="{{ asset('frontend/assets/Yuktione_logo.png') }}" alt="YuktiOne" width="155" height="50" class="h-10 w-auto object-contain object-left">
            </a>

            <div class="mt-4">
                <p id="roleEyebrow" class="text-xs font-semibold uppercase tracking-[0.14em] text-brand-primary">
                    {{ $initialRole === 'customer' ? 'Customer Sign In' : 'Professional Sign In' }}
                </p>
                <h1 id="login-heading" class="mt-1 font-display text-3xl font-semibold tracking-tight text-brand-secondary">
                    {{ $initialRole === 'customer' ? 'Customer Sign In' : 'Professional Sign In' }}
                </h1>
                <p id="roleLead" class="mt-1.5 text-sm leading-5 text-text-secondary">
                    {{ $initialRole === 'customer'
                        ? 'Sign in to book experts, manage appointments, and use your customer tools.'
                        : 'Sign in to manage your practice, client bookings, and professional dashboard.' }}
                </p>
            </div>

            <div class="mt-4 grid grid-cols-2 rounded-control border border-border bg-surface-muted p-1" role="tablist" aria-label="Choose account type">
                <button type="button" id="customerTab" role="tab" aria-controls="loginForm" aria-selected="{{ $initialRole === 'customer' ? 'true' : 'false' }}" tabindex="{{ $initialRole === 'customer' ? '0' : '-1' }}" data-role="customer" class="min-h-10 rounded-[0.25rem] px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-focus-ring {{ $initialRole === 'customer' ? 'bg-surface text-brand-secondary shadow-card' : 'text-text-secondary hover:text-brand-primary' }}">
                    Customer
                </button>
                <button type="button" id="professionalTab" role="tab" aria-controls="loginForm" aria-selected="{{ $initialRole === 'professional' ? 'true' : 'false' }}" tabindex="{{ $initialRole === 'professional' ? '0' : '-1' }}" data-role="professional" class="min-h-10 rounded-[0.25rem] px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-focus-ring {{ $initialRole === 'professional' ? 'bg-surface text-brand-secondary shadow-card' : 'text-text-secondary hover:text-brand-primary' }}">
                    Professional
                </button>
            </div>

            <form id="loginForm" action="{{ $initialRole === 'professional' ? route('professional.store') : route('login.submit') }}" method="POST" class="mt-3 grid gap-3" novalidate>
                @csrf

                <div class="grid gap-1">
                    <label for="email" class="text-sm font-semibold text-text-primary">Email address</label>
                    <input
                        type="email"
                        name="email"
                        id="email"
                        value="{{ old('email') }}"
                        placeholder="you@example.com"
                        autocomplete="email"
                        inputmode="email"
                        required
                        aria-describedby="email-error"
                        class="min-h-11 w-full rounded-control border border-border bg-surface px-3.5 py-2.5 text-base text-text-primary placeholder:text-text-muted focus-visible:border-brand-primary sm:text-sm"
                    >
                    <p id="email-error" class="hidden text-xs font-medium text-error" role="alert"></p>
                </div>

                <div class="grid gap-1">
                    <label for="password" class="text-sm font-semibold text-text-primary">Password</label>
                    <div class="relative">
                        <input
                            type="password"
                            name="password"
                            id="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                            class="min-h-11 w-full rounded-control border border-border bg-surface py-2.5 pl-3.5 pr-12 text-base text-text-primary placeholder:text-text-muted focus-visible:border-brand-primary sm:text-sm"
                        >
                        <button
                            type="button"
                            id="togglePassword"
                            aria-label="Show password"
                            aria-pressed="false"
                            class="absolute inset-y-0 right-0 inline-flex min-w-11 items-center justify-center rounded-r-control text-text-secondary transition-colors hover:text-brand-primary focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-focus-ring"
                        >
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6.25 9.75-6.25S21.75 12 21.75 12 18.25 18.25 12 18.25 2.25 12 2.25 12Z" />
                                <circle cx="12" cy="12" r="2.75" />
                            </svg>
                        </button>
                    </div>
                    <p id="password-error" class="hidden text-xs font-medium text-error" role="alert"></p>
                </div>

                <div class="flex min-h-9 flex-wrap items-center justify-between gap-x-4 gap-y-1">
                    <label for="remember" class="inline-flex min-h-9 cursor-pointer items-center gap-2 text-sm text-text-secondary">
                        <input type="checkbox" name="remember" id="remember" class="size-4 rounded border-border accent-brand-primary focus-visible:outline-focus-ring">
                        Remember me
                    </label>
                    <a id="forgotLink" href="{{ $initialRole === 'professional' ? route('professional.forgot.form') : route('forgot.form') }}" class="inline-flex min-h-9 items-center text-sm font-semibold text-brand-primary underline-offset-4 hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-focus-ring">
                        Forgot password?
                    </a>
                </div>

                <div id="termsAcceptBox" class="flex cursor-pointer items-start gap-2.5 rounded-card border border-border bg-surface-muted px-3 py-2.5">
                    <input type="checkbox" name="terms_accepted" id="terms_accepted" aria-describedby="terms-error" class="mt-0.5 size-4 shrink-0 cursor-pointer rounded border-border accent-brand-primary">
                    <div class="min-w-0 text-xs leading-5 text-text-secondary">
                        <label for="terms_accepted" class="cursor-pointer">I have read and accept the</label>
                        <button type="button" id="openTerms" class="ml-0.5 font-semibold text-brand-primary underline underline-offset-2 hover:text-brand-800">Terms and Conditions</button>
                        <p id="terms-error" class="mt-1 hidden text-xs font-medium text-error" role="alert">Please read and accept the terms to continue.</p>
                    </div>
                </div>

                <button
                    type="submit"
                    id="signInButton"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-control border border-brand-primary bg-brand-primary px-5 py-2.5 text-sm font-semibold text-white shadow-card transition duration-200 hover:-translate-y-0.5 hover:border-brand-800 hover:bg-brand-800 hover:shadow-popover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-wait disabled:opacity-70"
                >
                    <span id="signInLabel">{{ $initialRole === 'professional' ? 'Sign In as Professional' : 'Sign In as Customer' }}</span>
                    <svg id="signInSpinner" class="hidden size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"></path>
                    </svg>
                </button>

                <p class="text-center text-sm text-text-secondary">
                    <span id="registerPrompt">{{ $initialRole === 'professional' ? 'New professional on YuktiOne?' : 'New customer on YuktiOne?' }}</span>
                    <a id="registerLink" href="{{ $initialRole === 'professional' ? route('professional.register', request()->only(['return_to', 'intended', 'redirect'])) : route('register', array_merge(['as' => 'customer'], request()->only(['return_to', 'intended', 'redirect']))) }}" class="font-semibold text-brand-primary underline-offset-4 hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-focus-ring">
                        {{ $initialRole === 'professional' ? 'Register as a Professional' : 'Register as a Customer' }}
                    </a>
                </p>
                <p class="text-center text-xs text-text-muted">
                    Chose the wrong account type?
                    <button type="button" id="changeAccountTypeHint" class="font-semibold text-brand-primary underline-offset-2 hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-focus-ring">
                        Change account type
                    </button>
                </p>
            </form>
        </div>
    </section>
</main>

<dialog id="termsDialog" @if($initialRole === 'customer') data-yuktione-panel="customer" @endif aria-labelledby="termsDialogTitle" class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-2xl overflow-hidden rounded-panel border border-border bg-surface p-0 text-text-primary shadow-popover backdrop:bg-brand-950/50">
    <div class="flex items-center justify-between gap-4 border-b border-divider px-4 py-3 sm:px-6">
        <h2 id="termsDialogTitle" class="font-display text-lg font-semibold text-brand-secondary">Terms and Conditions</h2>
        <button type="button" id="closeTerms" class="inline-flex size-9 shrink-0 items-center justify-center rounded-control text-text-secondary hover:bg-surface-muted hover:text-text-primary focus-visible:outline-2 focus-visible:outline-focus-ring" aria-label="Close terms and conditions">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m6 6 12 12M18 6 6 18" />
            </svg>
        </button>
    </div>
    <div id="termsContent" tabindex="0" class="max-h-[60dvh] overflow-y-auto px-4 py-4 text-sm leading-6 text-text-secondary sm:px-6">
        <div id="customerTerms" @if($initialRole !== 'customer') hidden @endif>
            @include('frontend.partials.terms_agreement')
        </div>
        <div id="professionalTerms" @if($initialRole !== 'professional') hidden @endif>
            @include('professional.terms_agreement')
        </div>
    </div>
    <div class="flex flex-col gap-2 border-t border-divider px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <p id="termsScrollStatus" class="text-xs text-text-muted" aria-live="polite">Scroll to the end of the terms to enable acceptance.</p>
        <div class="flex justify-end gap-2">
            <button type="button" id="cancelTerms" class="inline-flex min-h-9 items-center justify-center rounded-control border border-border bg-surface px-3 text-sm font-semibold text-text-primary hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-focus-ring">Close</button>
            <button type="button" id="agreeTerms" disabled class="inline-flex min-h-9 items-center justify-center rounded-control border border-brand-primary bg-brand-primary px-3 text-sm font-semibold text-white hover:bg-brand-800 focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-50">I Agree</button>
        </div>
    </div>
</dialog>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('loginForm');
    const email = document.getElementById('email');
    const password = document.getElementById('password');
    const togglePassword = document.getElementById('togglePassword');
    const termsAccepted = document.getElementById('terms_accepted');
    const termsDialog = document.getElementById('termsDialog');
    const loginPanel = document.getElementById('loginPanel');
    const termsContent = document.getElementById('termsContent');
    const agreeTerms = document.getElementById('agreeTerms');
    const termsError = document.getElementById('terms-error');
    const signInButton = document.getElementById('signInButton');
    const signInLabel = document.getElementById('signInLabel');
    const signInSpinner = document.getElementById('signInSpinner');
    const roleTabs = [...document.querySelectorAll('[role="tab"][data-role]')];
    const roleLinks = {
        customer: {
            action: @json(route('login.submit')),
            forgot: @json(route('forgot.form')),
            register: @json(route('register', ['as' => 'customer'])),
            pageUrl: @json(route('login', ['role' => 'customer'])),
            label: 'Register as a Customer',
            prompt: 'New customer on YuktiOne?',
            eyebrow: 'Customer Sign In',
            heading: 'Customer Sign In',
            lead: 'Sign in to book experts, manage appointments, and use your customer tools.',
            button: 'Sign In as Customer',
        },
        professional: {
            action: @json(route('professional.store')),
            forgot: @json(route('professional.forgot.form')),
            register: @json(route('professional.register')),
            pageUrl: @json(route('professional.login')),
            label: 'Register as a Professional',
            prompt: 'New professional on YuktiOne?',
            eyebrow: 'Professional Sign In',
            heading: 'Professional Sign In',
            lead: 'Sign in to manage your practice, client bookings, and professional dashboard.',
            button: 'Sign In as Professional',
        },
    };
    let role = @json($initialRole);
    let loginRequestInProgress = false;
    let loginRedirectPending = false;

    // Terms were already accepted when the account was created, so the box is ticked automatically.
    // The "Terms and Conditions" link still opens the full text, and the user can untick the box.
    const autoAcceptTerms = () => {
        termsAccepted.dataset.unlocked = '1';
        termsAccepted.checked = true;
        termsError.classList.add('hidden');
    };
    const closeTerms = () => termsDialog.close();
    const setFieldError = (field, message) => {
        const error = document.getElementById(`${field.id}-error`);
        if (!error) return;
        error.textContent = message || '';
        error.classList.toggle('hidden', !message);
        field.setAttribute('aria-invalid', message ? 'true' : 'false');
    };
    const showLoginError = (title, message, type = 'error') => {
        const notify = window.YuktioneToast?.[type];
        if (typeof notify === 'function') {
            notify(message, { title });
            return;
        }
        termsError.textContent = message;
        termsError.classList.remove('hidden');
    };
    const signInButtonLabel = () => roleLinks[role]?.button || 'Sign In';
    const setLoading = (loading) => {
        signInButton.disabled = loading;
        signInLabel.textContent = loading ? 'Signing in…' : signInButtonLabel();
        signInSpinner.classList.toggle('hidden', !loading);
    };
    const syncRoleUrl = () => {
        const config = roleLinks[role];
        if (!config?.pageUrl || !window.history?.replaceState) return;
        try {
            // Keep return_to / intended / redirect so post-login restore survives role tab sync.
            const next = new URL(config.pageUrl, window.location.origin);
            const current = new URL(window.location.href);
            ['return_to', 'intended', 'redirect'].forEach((key) => {
                const value = current.searchParams.get(key);
                if (value) {
                    next.searchParams.set(key, value);
                }
            });
            window.history.replaceState({}, '', next.pathname + next.search);
            document.title = role === 'professional'
                ? 'Professional Sign In | YuktiOne'
                : 'Customer Sign In | YuktiOne';
        } catch (error) {
            // Ignore history failures; form role still works.
        }
    };
    const buildRegisterUrl = (baseUrl) => {
        const destination = new URL(baseUrl, window.location.href);
        const current = new URL(window.location.href);
        ['return_to', 'intended', 'redirect'].forEach((key) => {
            const value = current.searchParams.get(key);
            if (value) {
                destination.searchParams.set(key, value);
            }
        });
        return destination.toString();
    };
    const setRole = (nextRole, focusTab = false) => {
        if (!roleLinks[nextRole]) {
            return;
        }
        const roleChanged = role !== nextRole;
        role = nextRole;
        // Keep login on plum brand; do not attach customer-panel teal tokens.
        delete loginPanel.dataset.yuktionePanel;
        if (role === 'customer') termsDialog.dataset.yuktionePanel = 'customer';
        else delete termsDialog.dataset.yuktionePanel;
        const config = roleLinks[role];
        form.action = config.action;
        document.getElementById('forgotLink').href = config.forgot;
        document.getElementById('registerLink').href = buildRegisterUrl(config.register);
        document.getElementById('registerLink').textContent = config.label;
        document.getElementById('registerPrompt').textContent = config.prompt;
        document.getElementById('roleEyebrow').textContent = config.eyebrow;
        document.getElementById('login-heading').textContent = config.heading;
        document.getElementById('roleLead').textContent = config.lead;
        if (!loginRequestInProgress) {
            signInLabel.textContent = config.button;
        }
        document.getElementById('customerTerms').hidden = role !== 'customer';
        document.getElementById('professionalTerms').hidden = role !== 'professional';
        autoAcceptTerms();
        roleTabs.forEach((tab) => {
            const selected = tab.dataset.role === role;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            tab.className = `min-h-10 rounded-[0.25rem] px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-focus-ring ${selected ? 'bg-surface text-brand-secondary shadow-card' : 'text-text-secondary hover:text-brand-primary'}`;
        });
        if (roleChanged) syncRoleUrl();
        if (focusTab) document.querySelector(`[data-role="${role}"]`).focus();
    };

    roleTabs.forEach((tab) => {
        tab.addEventListener('click', () => setRole(tab.dataset.role));
        tab.addEventListener('keydown', (event) => {
            const currentIndex = roleTabs.indexOf(tab);
            let nextIndex = currentIndex;
            if (event.key === 'ArrowRight' || event.key === 'ArrowDown') nextIndex = (currentIndex + 1) % roleTabs.length;
            else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') nextIndex = (currentIndex - 1 + roleTabs.length) % roleTabs.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = roleTabs.length - 1;
            else return;
            event.preventDefault();
            setRole(roleTabs[nextIndex].dataset.role, true);
        });
    });
    document.getElementById('changeAccountTypeHint')?.addEventListener('click', () => {
        const alternate = role === 'customer' ? 'professional' : 'customer';
        setRole(alternate, true);
    });
    setRole(role);
    syncRoleUrl();
    autoAcceptTerms();
    window.addEventListener('pageshow', autoAcceptTerms);

    togglePassword.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        togglePassword.setAttribute('aria-pressed', String(visible));
        togglePassword.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    });

    const openTermsDialog = () => {
        agreeTerms.disabled = true;
        termsContent.scrollTop = 0;
        document.getElementById('termsScrollStatus').textContent = 'Scroll to the end of the terms to enable acceptance.';
        termsDialog.showModal();
        requestAnimationFrame(() => {
            if (termsContent.scrollHeight <= termsContent.clientHeight + 10) {
                agreeTerms.disabled = false;
                document.getElementById('termsScrollStatus').textContent = 'You have reached the end of the terms.';
            }
        });
    };

    const isTermsUnlocked = () => termsAccepted.dataset.unlocked === '1';

    document.getElementById('openTerms').addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        openTermsDialog();
    });

    // Clicking the checkbox / label / box opens Terms automatically so users are not stuck.
    termsAccepted.addEventListener('click', (event) => {
        if (isTermsUnlocked()) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        openTermsDialog();
    });

    document.getElementById('termsAcceptBox')?.addEventListener('click', (event) => {
        if (event.target.closest('#openTerms')) {
            return;
        }
        if (isTermsUnlocked()) {
            return;
        }
        event.preventDefault();
        openTermsDialog();
    });

    termsContent.addEventListener('scroll', () => {
        if (termsContent.scrollTop + termsContent.clientHeight >= termsContent.scrollHeight - 10) {
            agreeTerms.disabled = false;
            document.getElementById('termsScrollStatus').textContent = 'You have reached the end of the terms.';
        }
    });
    ['closeTerms', 'cancelTerms'].forEach((id) => document.getElementById(id).addEventListener('click', closeTerms));
    agreeTerms.addEventListener('click', () => {
        termsAccepted.dataset.unlocked = '1';
        termsAccepted.checked = true;
        termsError.classList.add('hidden');
        closeTerms();
    });
    termsAccepted.addEventListener('change', () => {
        if (!isTermsUnlocked()) {
            termsAccepted.checked = false;
            openTermsDialog();
            return;
        }
        termsError.classList.add('hidden');
    });
    email.addEventListener('input', () => setFieldError(email, ''));
    password.addEventListener('input', () => setFieldError(password, ''));

    const submitLogin = async (forceLogin = false) => {
        if (loginRequestInProgress) {
            return;
        }

        setFieldError(email, '');
        setFieldError(password, '');
        if (!email.value.trim()) {
            setFieldError(email, 'Please enter your email address.');
            email.focus();
            return;
        }
        if (!email.validity.valid) {
            setFieldError(email, 'Please enter a valid email address.');
            email.focus();
            return;
        }
        if (!password.value) {
            setFieldError(password, 'Please enter your password.');
            password.focus();
            return;
        }
        if (!termsAccepted.checked) {
            termsError.textContent = 'Please read and accept the terms to continue.';
            termsError.classList.remove('hidden');
            document.getElementById('openTerms').focus();
            return;
        }

        const formData = new FormData(form);
        if (forceLogin && role === 'customer') {
            formData.set('force_login', '1');
        }
        const url = form.action;

        loginRequestInProgress = true;
        setLoading(true);
        try {
            const response = await fetch(url, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            let payload = {};
            try {
                payload = await response.json();
            } catch (error) {
                payload = {};
            }

            if (response.status === 429) {
                showLoginError('Too many attempts', 'Please wait a moment before trying again.', 'warning');
                return;
            }

            if (response.status === 419) {
                showLoginError('Session expired', 'Your session has expired. Refresh the page and try again.', 'warning');
                return;
            }

            if (response.ok && payload.status === 'confirm_logout' && role === 'customer' && !forceLogin) {
                setLoading(false);
                signInButton.focus();
                let confirmed = false;
                if (window.YuktioneAuthGate && typeof window.YuktioneAuthGate.confirm === 'function') {
                    confirmed = await window.YuktioneAuthGate.confirm({
                        title: "You're signed in elsewhere",
                        message: 'Another active session was detected. Would you like to sign out of your other sessions and continue on this device?',
                        cancelText: 'Cancel',
                        confirmText: 'Continue Here',
                    });
                } else if (window.YuktioneDialog && typeof window.YuktioneDialog.confirm === 'function') {
                    confirmed = await window.YuktioneDialog.confirm({
                        title: "You're signed in elsewhere",
                        message: 'Another active session was detected. Would you like to sign out of your other sessions and continue on this device?',
                        cancelText: 'Cancel',
                        confirmText: 'Continue Here',
                        variant: 'primary',
                    });
                } else {
                    confirmed = window.confirm(
                        'Another active session was detected. Sign out of other sessions and continue on this device?'
                    );
                }
                if (confirmed) {
                    loginRequestInProgress = false;
                    await submitLogin(true);
                }
                return;
            }
            if (payload.status === 'confirm_logout' && forceLogin) {
                showLoginError('Something went wrong', "We couldn't complete your request right now. Please try again later.");
                return;
            }
            if (payload.redirect_url && (response.ok || payload.status === 'rejected')) {
                const rejected = payload.status === 'rejected';
                loginRedirectPending = true;
                showLoginError(
                    rejected ? 'Profile needs attention' : 'Signed in',
                    payload.message || (rejected
                        ? 'Your profile has been rejected. Please review and resubmit your details.'
                        : 'You are successfully logged in!'),
                    rejected ? 'warning' : 'success'
                );
                window.setTimeout(() => window.location.assign(payload.redirect_url), 700);
                return;
            }
            if (response.status === 422 && payload.errors && typeof payload.errors === 'object') {
                Object.entries(payload.errors).forEach(([field, messages]) => {
                    if (field === 'email') setFieldError(email, messages[0]);
                    else if (field === 'password') setFieldError(password, messages[0]);
                });
                return;
            }

            if (response.status === 401) {
                const authMessage = payload.message || 'Incorrect email or password. Please check your details and try again.';
                setFieldError(email, '');
                setFieldError(password, authMessage);
                password.focus();
                return;
            }

            if (response.status === 403 && payload.status === 'deactivated') {
                showLoginError('Account unavailable', 'This professional account is currently unavailable. Please contact support.');
                return;
            }

            if (response.status === 403 && payload.status === 'role_mismatch') {
                showLoginError('Wrong account type', payload.message || 'Please use the matching Customer or Professional Sign In.', 'warning');
                if (payload.redirect_url) {
                    window.setTimeout(() => window.location.assign(payload.redirect_url), 1200);
                } else {
                    setRole(role === 'customer' ? 'professional' : 'customer', true);
                }
                return;
            }

            if (response.status >= 500 || !response.ok) {
                showLoginError('Something went wrong', "We couldn't complete your request right now. Please try again later.");
                return;
            }

            showLoginError('Something went wrong', "We couldn't complete your request right now. Please try again later.");
        } catch (error) {
            showLoginError('Something went wrong', "We couldn't complete your request right now. Please try again later.");
        } finally {
            if (!loginRedirectPending) {
                loginRequestInProgress = false;
                setLoading(false);
            }
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        submitLogin();
    });

})();
</script>
@endpush
