@extends('layouts.layout')

@section('title', 'Contact | YuktiOne')
@section('meta_description', 'Contact YuktiOne for support, questions, or a new opportunity.')

@push('head')
    <script>document.documentElement.classList.add('yk-js')</script>
@endpush

@section('content')
@php
    $contactEmail = config('yuktione.email');
    $contactPhoneDisplay = config('yuktione.phone_display');
    $contactPhoneTel = config('yuktione.phone_tel');
    $contactHours = config('yuktione.hours');
    $hourLines = collect(preg_split('/\.\s+/', (string) $contactHours))
        ->map(fn ($line) => trim($line, " \t\n\r\0\x0B."))
        ->filter()
        ->values();
@endphp
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-contact.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-contact.css')) }}">

<x-yuktione.page
    class="yk-contact yk-contact-page"
    title="Let's Start a Conversation"
    lead="Have a question, need support, or want to explore an opportunity? Our team is here to help."
    crumb="Contact"
>
    <div class="yk-contact-page__cards">
        @if ($contactEmail)
            <article class="yk-contact-page__card" data-reveal>
                <span class="yk-contact-page__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                </span>
                <div>
                    <h2>Email</h2>
                    <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                    <p>Write to the YuktiOne support inbox.</p>
                </div>
            </article>
        @endif

        @if ($contactPhoneDisplay && $contactPhoneTel)
            <article class="yk-contact-page__card" data-reveal style="--reveal-delay: 70ms">
                <span class="yk-contact-page__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.5-1.1a2 2 0 0 1 2.1-.5c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2Z"/></svg>
                </span>
                <div>
                    <h2>Phone</h2>
                    <a href="tel:{{ $contactPhoneTel }}">{{ $contactPhoneDisplay }}</a>
                    <p>Call during the published support hours.</p>
                </div>
            </article>
        @endif

        @if ($hourLines->isNotEmpty())
            <article class="yk-contact-page__card" data-reveal style="--reveal-delay: 140ms">
                <span class="yk-contact-page__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.25"/><path d="M12 8v4.2l2.6 1.6"/></svg>
                </span>
                <div>
                    <h2>Business hours</h2>
                    @foreach ($hourLines as $line)
                        <p class="yk-contact-page__hours">{{ $line }}</p>
                    @endforeach
                </div>
            </article>
        @endif
    </div>

    <div class="yk-contact-page__layout">
        <form class="yk-contact-page__form" method="post" action="{{ route('contact.store') }}" data-reveal data-contact-form novalidate>
            @csrf
            <div class="yk-contact-page__form-head">
                <h2>Send a message</h2>
                <p>Share a few details and the team will reply by email.</p>
            </div>

            <div class="yk-contact-page__grid">
                <div class="yk-contact-page__field">
                    <label for="name_contact">Full name <abbr title="required">*</abbr></label>
                    <input id="name_contact" name="name_contact" type="text" value="{{ old('name_contact') }}" autocomplete="name" maxlength="255" required aria-invalid="{{ $errors->has('name_contact') ? 'true' : 'false' }}" @if($errors->has('name_contact')) aria-describedby="name_contact-error" @endif>
                    @error('name_contact')<p class="yk-contact-page__error" id="name_contact-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="yk-contact-page__field">
                    <label for="email_contact">Email address <abbr title="required">*</abbr></label>
                    <input id="email_contact" name="email_contact" type="email" value="{{ old('email_contact', request('email')) }}" autocomplete="email" maxlength="255" required aria-invalid="{{ $errors->has('email_contact') ? 'true' : 'false' }}" @if($errors->has('email_contact')) aria-describedby="email_contact-error" @endif>
                    @error('email_contact')<p class="yk-contact-page__error" id="email_contact-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="yk-contact-page__field">
                    <label for="phone_contact">Phone number</label>
                    <input id="phone_contact" name="phone_contact" type="tel" value="{{ old('phone_contact') }}" autocomplete="tel" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" aria-invalid="{{ $errors->has('phone_contact') ? 'true' : 'false' }}" aria-describedby="phone_contact-hint{{ $errors->has('phone_contact') ? ' phone_contact-error' : '' }}">
                    <p class="yk-contact-page__hint" id="phone_contact-hint">Optional. Use 10 digits if you add it.</p>
                    @error('phone_contact')<p class="yk-contact-page__error" id="phone_contact-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="yk-contact-page__field">
                    <label for="subject_contact">Subject</label>
                    <input id="subject_contact" name="subject_contact" type="text" value="{{ old('subject_contact') }}" maxlength="255" aria-invalid="{{ $errors->has('subject_contact') ? 'true' : 'false' }}">
                    @error('subject_contact')<p class="yk-contact-page__error" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="yk-contact-page__field">
                <label for="message_contact">Message <abbr title="required">*</abbr></label>
                <textarea id="message_contact" name="message_contact" maxlength="5000" required aria-invalid="{{ $errors->has('message_contact') ? 'true' : 'false' }}" @if($errors->has('message_contact')) aria-describedby="message_contact-error" @endif>{{ old('message_contact') }}</textarea>
                @error('message_contact')<p class="yk-contact-page__error" id="message_contact-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="yk-contact-page__field yk-contact-page__field--verify">
                <label for="verify_contact">Verification <abbr title="required">*</abbr></label>
                <input id="verify_contact" name="verify_contact" type="text" value="{{ old('verify_contact') }}" inputmode="numeric" autocomplete="off" required aria-describedby="verify_contact-hint{{ $errors->has('verify_contact') ? ' verify_contact-error' : '' }}" aria-invalid="{{ $errors->has('verify_contact') ? 'true' : 'false' }}">
                <p class="yk-contact-page__hint" id="verify_contact-hint">What is 3 + 1?</p>
                @error('verify_contact')<p class="yk-contact-page__error" id="verify_contact-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <button class="yk-doc__button yk-contact-page__submit" id="contactSubmit" type="submit">
                <span data-contact-submit-label>Send message</span>
                <span data-contact-submit-wait hidden>Sending</span>
            </button>
        </form>

        <section class="yk-contact-page__map-card" aria-labelledby="contact-map" data-reveal style="--reveal-delay: 90ms">
            <div class="yk-contact-page__map-head">
                <h2 id="contact-map">Kolkata area</h2>
                <p>This map shows Kolkata. A street address is not published, so the pin is the city, not a confirmed office.</p>
            </div>
            <div class="yk-contact-page__map">
                <iframe title="Map of Kolkata" src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d117925.2168964497!2d88.26495015954832!3d22.535564937570197!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x39f882db4908f667%3A0x43e330e68f6c2cbc!2sKolkata%2C%20West%20Bengal!5e0!3m2!1sen!2sin!4v1729928348060!5m2!1sen!2sin" allowfullscreen loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            </div>
        </section>
    </div>
</x-yuktione.page>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const items = document.querySelectorAll('.yk-contact-page [data-reveal]');
    if (reduce || !('IntersectionObserver' in window)) {
        items.forEach(function (item) { item.classList.add('is-in'); });
    } else {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }
                entry.target.classList.add('is-in');
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.16 });
        items.forEach(function (item) { observer.observe(item); });
    }

    const toast = window.YuktioneToast;
    @if ($errors->any())
        toast?.error('Check the highlighted fields and try again.');
    @endif

    const form = document.querySelector('[data-contact-form]');
    const button = document.getElementById('contactSubmit');
    const label = button?.querySelector('[data-contact-submit-label]');
    const wait = button?.querySelector('[data-contact-submit-wait]');
    let sending = false;

    const setSending = function (active) {
        sending = active;
        if (!button) {
            return;
        }
        button.disabled = active;
        button.setAttribute('aria-busy', active ? 'true' : 'false');
        button.classList.toggle('is-loading', active);
        if (label) {
            label.hidden = active;
        }
        if (wait) {
            wait.hidden = !active;
        }
    };

    form?.addEventListener('submit', function (event) {
        if (sending) {
            event.preventDefault();
            return;
        }
        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
            toast?.error('Please complete the required fields.');
            return;
        }
        setSending(true);
    });

    window.addEventListener('pageshow', function () {
        setSending(false);
    });
});
</script>
@endpush
