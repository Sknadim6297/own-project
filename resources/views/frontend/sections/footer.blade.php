<footer class="tazen-footer" id="tazen-public-footer">
    <svg class="tazen-footer__wave-art" viewBox="0 0 2000 700" preserveAspectRatio="none" aria-hidden="true" focusable="false">
        <path d="M0 430c170 120 245 118 405 60 157-57 270-74 440-8 154 60 274 181 475 149 175-28 250-159 415-154 103 3 174 51 265 111v112H0Z" fill="#F8EAF1" fill-opacity=".35"></path>
        <path d="M0 490c160 101 252 113 430 57 181-57 267-73 425-2 171 77 293 162 465 118 186-47 263-150 426-121 95 17 177 62 254 108v89H0Z" fill="#D9D9DE" fill-opacity=".45"></path>
    </svg>
    <div class="tazen-footer__main">
        <div class="tazen-footer__brand">
            <a class="tazen-footer__logo" href="{{ url('/') }}" aria-label="{{ config('yuktione.name', 'YuktiOne') }} home">
                <img src="{{ asset('frontend/assets/Yuktione_logo.png') }}" alt="{{ config('yuktione.name', 'YuktiOne') }}" width="300" height="100" loading="lazy">
            </a>
            <p>Discover trusted professionals and services for your next step.</p>
            <h2 class="tazen-footer__social-title">Connect With Us</h2>
            <nav class="tazen-footer__social" aria-label="Connect with us">
                <a class="is-facebook" href="https://www.facebook.com/share/18vaMJRLFG/" target="_blank" rel="noopener noreferrer" aria-label="YuktiOne on Facebook" title="Facebook">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M14.5 8.5V6.8c0-.7.5-1 1.2-1H17V3h-2.1C12.2 3 11 4.5 11 6.6v1.9H9v2.7h2V21h3.1v-9.8h2.4l.4-2.7h-2.8Z"></path></svg>
                </a>
                {{-- Approved YuktiOne LinkedIn only. Obsolete Tazen Instagram/YouTube/X links removed until official replacements are provided. --}}
                <a class="is-linkedin" href="https://www.linkedin.com/company/YuktiOne/" target="_blank" rel="noopener noreferrer" aria-label="YuktiOne on LinkedIn" title="LinkedIn">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5.2 8.5a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6ZM3.7 10h3v10h-3zM9 10h2.9v1.4h.1a3.2 3.2 0 0 1 2.9-1.6c3.1 0 3.7 2 3.7 4.6V20h-3v-5c0-1.2 0-2.7-1.7-2.7s-2 1.3-2 2.6V20H9z"></path></svg>
                </a>
                <a class="is-whatsapp" href="https://wa.me/+919147421560?text=Hello%20{{ rawurlencode(config('yuktione.name', 'YuktiOne')) }}!%20I%20need%20assistance%20with%20your%20services." target="_blank" rel="noopener noreferrer" aria-label="{{ config('yuktione.name', 'YuktiOne') }} on WhatsApp" title="WhatsApp">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5a9.3 9.3 0 0 0-8 14l-1.2 4.4 4.5-1.2A9.5 9.5 0 1 0 12 2.5Zm0 17.1a7.6 7.6 0 0 1-3.9-1.1l-.3-.2-2.7.7.7-2.6-.2-.3A7.6 7.6 0 1 1 12 19.6Zm4.2-5.7c-.2-.1-1.3-.7-1.5-.8-.2-.1-.4-.1-.5.1-.2.2-.6.8-.8.9-.1.2-.3.2-.5.1-.2-.1-.9-.3-1.8-1.1-.6-.5-1.1-1.2-1.2-1.4-.1-.2 0-.4.1-.5l.4-.5.2-.4c.1-.2 0-.3 0-.5l-.7-1.6c-.2-.4-.4-.4-.5-.4h-.5c-.2 0-.5.1-.7.3-.2.2-.9.9-.9 2.1s.9 2.4 1 2.5c.1.2 1.8 2.7 4.3 3.8.6.3 1.1.4 1.4.5.6.2 1.2.2 1.6.1.5-.1 1.3-.5 1.5-1 .2-.5.2-.9.1-1-.1-.1-.3-.2-.5-.3Z"></path></svg>
                </a>
            </nav>
        </div>

        <nav class="tazen-footer__column" aria-label="Quick links">
            <h2>Quick Links</h2>
            @php
                $customerAuthenticated = auth('user')->check();
                $professionalAuthenticated = !$customerAuthenticated && auth('professional')->check();
            @endphp
            <ul>
                <li><a href="{{ route('home') }}">Home</a></li>
                <li><a href="{{ route('about') }}">About Us</a></li>
                @if ($customerAuthenticated)
                    <li><a href="{{ route('user.dashboard') }}">My Dashboard</a></li>
                    <li><a href="{{ route('user.my-bookings') }}">My Bookings</a></li>
                    <li><a href="{{ route('user.profile.index') }}">My Profile</a></li>
                @elseif ($professionalAuthenticated)
                    <li><a href="{{ route('professional.dashboard') }}">My Dashboard</a></li>
                    <li><a href="{{ route('professional.booking.index') }}">My Appointments</a></li>
                    <li><a href="{{ route('professional.profile.index') }}">My Profile</a></li>
                @else
                    <li><a href="{{ route('professional.register') }}">Join Us as professional</a></li>
                    <li><a href="{{ route('login', ['role' => 'customer']) }}">Customer Login</a></li>
                    <li><a href="{{ route('professional.login') }}">Professional Login</a></li>
                @endif
                <li><a href="{{ route('career') }}">Careers</a></li>
            </ul>
        </nav>

        <nav class="tazen-footer__column" aria-label="Services and resources">
            <h2>Services &amp; Resources</h2>
            <ul>
                <li><a href="{{ route('categories.index') }}">All Categories</a></li>
                <li><a href="{{ route('faq.index') }}">FAQ</a></li>
                <li><a href="{{ route('help.index') }}">Need Help</a></li>
                <li><a href="{{ route('blog.index') }}">Articles</a></li>
                @if (config('yuktione.programmes_enabled'))
                    <li><a href="{{ route('programmes.index') }}">Programmes</a></li>
                @else
                    <li><span aria-disabled="true">Programmes <small class="yk-navbar__soon">Soon</small></span></li>
                @endif
                <li><a href="{{ url('/contact') }}">Contact Us</a></li>
            </ul>

            <div class="tazen-footer__apps">
                <h2>Get the App</h2>
                <div class="tazen-footer__store-list">
                    <span class="tazen-footer__store">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701"/></svg>
                        <span><small>Download on the</small>App Store</span>
                    </span>
                    <span class="tazen-footer__store tazen-footer__store--google">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4.3 2.6c-.2.2-.3.6-.3 1.1v16.6c0 .5.1.9.3 1.1l.1.1 9.3-9.3v-.2L4.4 2.5z"/><path d="m16.8 15.9-3.1-3.1v-.2l3.1-3.1.1.1 3.7 2.1c1 .6 1 1.6 0 2.2l-3.7 2.1z"/><path d="m16.9 15.8-3.2-3.2-9.4 9.4c.4.4 1 .4 1.7 0z"/><path d="m16.9 8.4-10.6-6c-.7-.4-1.3-.3-1.7.1l9.4 9.4z"/></svg>
                        <span><small>GET IT ON</small>Google Play</span>
                    </span>
                </div>
            </div>
        </nav>

        <div class="tazen-footer__column tazen-footer__contact">
            <h2>Get in Touch</h2>
            <a href="mailto:{{ config('yuktione.email', 'info@yuktione.in') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="m4 7 8 6 8-6"></path></svg>
                <span>{{ config('yuktione.email', 'info@yuktione.in') }}</span>
            </a>
            @if (config('yuktione.phone_tel'))
                <a href="tel:{{ config('yuktione.phone_tel') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.5-1.1a2 2 0 0 1 2.1-.5c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2Z"></path></svg>
                    <span>{{ config('yuktione.phone_display') }}</span>
                </a>
            @endif
            <p>For support and enquiries, contact the {{ config('yuktione.name', 'YuktiOne') }} team.</p>
            <form class="tazen-footer__contact-form" data-contact-redirect>
                <label for="tazen-footer-email">Send us your email</label>
                <div>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="m4 7 8 6 8-6"></path></svg>
                    <input id="tazen-footer-email" type="email" name="email" placeholder="Your email address" required>
                    <button type="submit" aria-label="Continue to contact form">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 12h15M13 5l7 7-7 7"></path></svg>
                    </button>
                </div>
                <p>Get the latest updates, resources and news directly in your inbox.</p>
            </form>
        </div>
    </div>

    <div class="tazen-footer__bottom">
        <div class="tazen-footer__copyright">
            <span>&copy; {{ date('Y') }} {{ config('yuktione.name', 'YuktiOne') }}. All rights reserved.</span>
            <span>Building a trusted community for a brighter tomorrow.</span>
        </div>
        <div class="tazen-footer__preferences">
            <label class="tazen-footer__select-wrap">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"></circle><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"></path></svg>
                <span class="visually-hidden">Language</span>
                <select aria-label="Language">
                    <option value="English" selected>English</option>
                </select>
                <svg class="tazen-footer__select-chevron" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"></path></svg>
            </label>
            @php
                $supportedCurrencies = app(\App\Services\CurrencyService::class)->getSupportedCurrencies();
                $currentCurrency = getCurrentCurrency();
            @endphp
            <form action="{{ route('currency.switch') }}" method="POST" class="tazen-footer__currency-form">
                @csrf
                <label class="tazen-footer__select-wrap">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 5h10M7 9h10M9 5c4 0 6 2 6 5s-2 5-6 5h-2l8 6"></path></svg>
                    <span class="visually-hidden">Currency</span>
                    <select name="currency" aria-label="Select currency" onchange="this.form.submit()">
                        @foreach ($supportedCurrencies as $code => $data)
                            <option value="{{ $code }}" @selected($currentCurrency === $code)>{{ $code }} ({{ $data['symbol'] }})</option>
                        @endforeach
                    </select>
                    <svg class="tazen-footer__select-chevron" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"></path></svg>
                </label>
            </form>
        </div>
        <nav aria-label="Legal links">
            <a href="{{ url('/terms') }}">Terms and conditions</a>
            <a href="{{ url('/privacy') }}">Privacy Policy</a>
            <a href="{{ asset('sitemap.xml') }}">Sitemap</a>
        </nav>
    </div>
</footer>

<div id="toTop" aria-label="Back to top"></div>
<div class="layer"></div>
