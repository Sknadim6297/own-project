@extends('layouts.layout')

@section('title', 'Need Help | YuktiOne')
@section('meta_description', 'Contact YuktiOne support on WhatsApp or send a message through the help form.')

@push('head')
    <script>document.documentElement.classList.add('yk-js')</script>
@endpush

@section('content')
@php
    $whatsappUrl = 'https://wa.me/+919147421560?text=' . rawurlencode('Hello ' . config('yuktione.name', 'YuktiOne') . '! I need assistance with your services.');
    $supportEmail = config('yuktione.email');
    $supportPhoneDisplay = config('yuktione.phone_display');
    $supportPhoneTel = config('yuktione.phone_tel');
    $supportHours = config('yuktione.hours');
@endphp
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-help.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-help.css')) }}">

<x-yuktione.page
    class="yk-contact yk-help-support yk-help-page"
    title="Need help?"
    lead="Message us on WhatsApp for a quick reply, or fill in the form and our team will get back to you."
    crumb="Help"
>
    <div class="yk-help-page__cards">
        <article class="yk-help-page__card" data-reveal>
            <span class="yk-help-page__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.5a9.3 9.3 0 0 0-8 14l-1.2 4.4 4.5-1.2A9.5 9.5 0 1 0 12 2.5Z"/><path d="M9.2 9.6c.2-.5.5-.5.8-.5h.6c.2 0 .4.1.5.4l.7 1.6c0 .2 0 .3-.1.5l-.2.4-.4.5c-.1.1-.1.3 0 .5.1.2.6.9 1.2 1.4.9.8 1.6 1 1.8 1.1.2.1.4.1.5-.1.2-.1.6-.7.8-.9.1-.2.3-.2.5-.1.2.1 1.3.7 1.5.8.2.1.3.2.4.3.1.1.1.5-.1 1-.2.5-1 .9-1.5 1-.4.1-1 .1-1.6-.1-.3-.1-.8-.2-1.4-.5-2.5-1.1-4.2-3.6-4.3-3.8-.1-.1-1-1.1-1-2.5s.7-1.9.9-2.1Z"/></svg>
            </span>
            <div class="yk-help-page__card-body">
                <h2>WhatsApp support</h2>
                <p>Ask about bookings, payments, or your account.</p>
                <a class="yk-doc__button yk-help-page__cta" href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer">Chat on WhatsApp</a>
            </div>
        </article>

        <article class="yk-help-page__card" data-reveal style="--reveal-delay: 80ms">
            <span class="yk-help-page__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg>
            </span>
            <div class="yk-help-page__card-body">
                <h2>Browse FAQs</h2>
                <p>Find answers about bookings, payments, and accounts.</p>
                <a class="yk-doc__button-secondary yk-help-page__cta" href="{{ route('faq.index') }}">Open FAQ</a>
            </div>
        </article>
    </div>

    <div class="yk-help-page__layout">
        <form class="yk-help-page__form" method="post" action="{{ route('contact.store') }}" data-reveal data-help-form novalidate>
            @csrf
            <div class="yk-help-page__form-head">
                <h2>Send a message</h2>
                <p>Share a few details and the team will reply by email.</p>
            </div>

            <div class="yk-help-page__grid">
                <div class="yk-help-page__field">
                    <label for="help_name">Full name <abbr title="required">*</abbr></label>
                    <input id="help_name" name="name_contact" type="text" value="{{ old('name_contact') }}" autocomplete="name" maxlength="255" required aria-invalid="{{ $errors->has('name_contact') ? 'true' : 'false' }}" @if($errors->has('name_contact')) aria-describedby="help_name-error" @endif>
                    @error('name_contact')<p class="yk-help-page__error" id="help_name-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="yk-help-page__field">
                    <label for="help_email">Email address <abbr title="required">*</abbr></label>
                    <input id="help_email" name="email_contact" type="email" value="{{ old('email_contact') }}" autocomplete="email" maxlength="255" required aria-invalid="{{ $errors->has('email_contact') ? 'true' : 'false' }}" @if($errors->has('email_contact')) aria-describedby="help_email-error" @endif>
                    @error('email_contact')<p class="yk-help-page__error" id="help_email-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="yk-help-page__field">
                    <label for="help_phone">Phone number</label>
                    <input id="help_phone" name="phone_contact" type="tel" value="{{ old('phone_contact') }}" autocomplete="tel" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" aria-invalid="{{ $errors->has('phone_contact') ? 'true' : 'false' }}" aria-describedby="help_phone-hint{{ $errors->has('phone_contact') ? ' help_phone-error' : '' }}">
                    <p class="yk-help-page__hint" id="help_phone-hint">Optional. Use 10 digits if you add it.</p>
                    @error('phone_contact')<p class="yk-help-page__error" id="help_phone-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="yk-help-page__field">
                    <label for="help_subject">Subject</label>
                    <input id="help_subject" name="subject_contact" type="text" value="{{ old('subject_contact', 'Help request') }}" maxlength="255" aria-invalid="{{ $errors->has('subject_contact') ? 'true' : 'false' }}">
                    @error('subject_contact')<p class="yk-help-page__error" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="yk-help-page__field">
                <label for="help_message">Message <abbr title="required">*</abbr></label>
                <textarea id="help_message" name="message_contact" maxlength="5000" required aria-invalid="{{ $errors->has('message_contact') ? 'true' : 'false' }}" @if($errors->has('message_contact')) aria-describedby="help_message-error" @endif>{{ old('message_contact') }}</textarea>
                @error('message_contact')<p class="yk-help-page__error" id="help_message-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="yk-help-page__field yk-help-page__field--verify">
                <label for="help_verify">Verification <abbr title="required">*</abbr></label>
                <input id="help_verify" name="verify_contact" type="text" value="{{ old('verify_contact') }}" inputmode="numeric" autocomplete="off" required aria-describedby="help_verify-hint{{ $errors->has('verify_contact') ? ' help_verify-error' : '' }}" aria-invalid="{{ $errors->has('verify_contact') ? 'true' : 'false' }}">
                <p class="yk-help-page__hint" id="help_verify-hint">What is 3 + 1?</p>
                @error('verify_contact')<p class="yk-help-page__error" id="help_verify-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <button class="yk-doc__button yk-help-page__submit" id="helpSubmit" type="submit">
                <span data-help-submit-label>Send message</span>
                <span data-help-submit-wait hidden>Sending</span>
            </button>
        </form>

        <aside class="yk-help-page__aside" data-reveal style="--reveal-delay: 90ms">
            <div class="yk-help-page__aside-head">
                <h2>Other ways to reach us</h2>
                <p>Use the same support details published across YuktiOne.</p>
            </div>

            <div class="yk-help-page__reach">
                @if ($supportEmail)
                    <a class="yk-help-page__reach-item" href="mailto:{{ $supportEmail }}">
                        <span class="yk-help-page__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        </span>
                        <span>
                            <strong>Email</strong>
                            <em>{{ $supportEmail }}</em>
                        </span>
                    </a>
                @endif

                @if ($supportPhoneDisplay && $supportPhoneTel)
                    <a class="yk-help-page__reach-item" href="tel:{{ $supportPhoneTel }}">
                        <span class="yk-help-page__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.5-1.1a2 2 0 0 1 2.1-.5c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2Z"/></svg>
                        </span>
                        <span>
                            <strong>Phone</strong>
                            <em>{{ $supportPhoneDisplay }}</em>
                        </span>
                    </a>
                @endif

                @if ($supportHours)
                    <div class="yk-help-page__reach-item yk-help-page__reach-item--static">
                        <span class="yk-help-page__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.25"/><path d="M12 8v4.2l2.6 1.6"/></svg>
                        </span>
                        <span>
                            <strong>Business hours</strong>
                            <em>{{ $supportHours }}</em>
                        </span>
                    </div>
                @endif
            </div>

            <p class="yk-help-page__emergency" role="note">YuktiOne is not an emergency service. If you are in crisis, call your local emergency number.</p>
        </aside>
    </div>
</x-yuktione.page>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const items = document.querySelectorAll('.yk-help-page [data-reveal]');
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

    const form = document.querySelector('[data-help-form]');
    const button = document.getElementById('helpSubmit');
    const label = button?.querySelector('[data-help-submit-label]');
    const wait = button?.querySelector('[data-help-submit-wait]');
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
