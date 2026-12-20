@extends('layouts.layout')

@section('title', $programme->heading.' | Programmes | YuktiOne')
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags((string) $programme->short_description), 150))

@section('content')
@php
    $imageUrl = static function ($path) {
        if (! filled($path)) {
            return null;
        }
        if (is_string($path)) {
            $decoded = json_decode($path, true);
            if (is_string($decoded)) {
                $decoded = json_decode($decoded, true);
            }
            if (is_array($decoded)) {
                $path = $decoded;
            }
        }
        $path = is_array($path) ? ($path[0] ?? null) : $path;
        if (! filled($path)) {
            return null;
        }
        $path = trim(str_replace('\\/', '/', (string) $path));
        if (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }
        $path = ltrim($path, '/');
        $path = \Illuminate\Support\Str::startsWith($path, 'storage/')
            ? \Illuminate\Support\Str::after($path, 'storage/')
            : $path;

        return asset('storage/'.$path);
    };

    $banner = $imageUrl($eventDetail?->banner_image) ?: $imageUrl($programme->card_image);
    $date = filled($programme->date) ? \Carbon\Carbon::parse($programme->date) : null;
    $isPast = $date && $date->copy()->startOfDay()->lt(\Carbon\Carbon::today());
    $fee = $programme->starting_fees ?? $eventDetail?->starting_fees;
    $priceLabel = is_numeric($fee) && (float) $fee == 0.0 ? 'Free' : formatPrice($fee);
    $mode = $eventDetail?->event_mode;
    $venue = filled($eventDetail?->city) ? $eventDetail->city : null;
    $description = trim((string) ($eventDetail?->event_details ?: $programme->short_description));
    $gallery = [];
    if ($eventDetail?->event_gallery) {
        $decodedGallery = is_array($eventDetail->event_gallery)
            ? $eventDetail->event_gallery
            : json_decode((string) $eventDetail->event_gallery, true);
        if (is_string($decodedGallery)) {
            $decodedGallery = json_decode($decodedGallery, true);
        }
        $gallery = is_array($decodedGallery) ? $decodedGallery : [];
    }
@endphp
<link rel="stylesheet" href="{{ asset('frontend/assets/css/yuktione-programmes-page.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-programmes-page.css')) }}">

<main class="yk-doc yk-programmes-page yk-programme-detail">
    <div class="yk-doc__wrap">
        <nav class="yk-doc__crumb" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">Home</a>
            <span aria-hidden="true">›</span>
            <a href="{{ route('programmes.index') }}">Programmes</a>
            <span aria-hidden="true">›</span>
            <span aria-current="page">{{ $programme->heading }}</span>
        </nav>

        <section class="yk-programme-detail__hero">
            <figure class="yk-programme-detail__media">
                @if ($banner)
                    <img src="{{ $banner }}" alt="{{ $programme->heading }}" width="960" height="640" data-programme-detail-image>
                @endif
                <span class="programme-detail__image-fallback" aria-hidden="true" @if ($banner) hidden @endif>Programme image unavailable</span>
            </figure>
            <div class="yk-programme-detail__summary">
                <div class="yk-programmes-page__badges">
                    @if ($programme->mini_heading)
                        <span>{{ $programme->mini_heading }}</span>
                    @endif
                    @if ($date)
                        <span class="{{ $isPast ? 'is-past' : 'is-upcoming' }}">{{ $isPast ? 'Past' : 'Upcoming' }}</span>
                    @endif
                    @if ($mode)
                        <span>{{ ucfirst($mode) }}</span>
                    @endif
                </div>
                <h1>{{ $programme->heading }}</h1>
                @if (filled($programme->short_description))
                    <p class="yk-doc__lead">{{ $programme->short_description }}</p>
                @endif
                <dl class="yk-programme-detail__facts">
                    @if ($date)
                        <div>
                            <dt>Date and time</dt>
                            <dd>{{ $date->format('j M Y') }}@if ($programme->time) · {{ \Carbon\Carbon::parse($programme->time)->format('g:i A') }}@endif</dd>
                        </div>
                    @endif
                    <div>
                        <dt>Format</dt>
                        <dd>{{ $mode ? ucfirst($mode) : 'To be announced' }}</dd>
                    </div>
                    @if ($venue)
                        <div>
                            <dt>Venue</dt>
                            <dd>{{ $venue }}</dd>
                        </div>
                    @elseif ($mode === 'offline')
                        <div>
                            <dt>Venue</dt>
                            <dd>Venue details will be shared after booking</dd>
                        </div>
                    @endif
                    <div>
                        <dt>Price</dt>
                        <dd>{{ $priceLabel }}</dd>
                    </div>
                </dl>
                <div class="yk-programmes-page__actions">
                    @if (! $isPast)
                        <button class="yk-doc__button" id="bookNowBtn" type="button"
                            data-event-id="{{ $programme->id }}"
                            data-event-name="{{ $programme->heading }}"
                            data-location="{{ $venue ?: ($mode === 'online' ? 'Online' : 'To be announced') }}"
                            data-type="{{ $mode ?: 'TBD' }}"
                            data-event-date="{{ $date ? $date->format('d-m-Y') : '' }}"
                            data-amount="{{ convertCurrency($fee ?? 0) }}"
                            data-original-amount="{{ $fee ?? 0 }}">
                            Book Now
                        </button>
                    @else
                        <p class="yk-programme-detail__closed">Booking is closed for this past programme.</p>
                    @endif
                    <a class="yk-doc__button-secondary" href="{{ route('programmes.index') }}">All programmes</a>
                </div>
            </div>
        </section>

        <section class="yk-programme-detail__content">
            <article class="yk-programme-detail__panel">
                <h2>Programme details</h2>
                <p>{{ $description !== '' ? $description : 'Further details will be shared with confirmed participants.' }}</p>
                @if ($mode === 'online')
                    <p>The joining link is shared in your dashboard after a successful booking.</p>
                @endif
            </article>

            @if ($gallery !== [])
                <article class="yk-programme-detail__panel">
                    <h2>Gallery</h2>
                    <div class="yk-programme-detail__gallery">
                        @foreach ($gallery as $galleryImage)
                            @php $galleryUrl = $imageUrl($galleryImage); @endphp
                            @if ($galleryUrl)
                                <img src="{{ $galleryUrl }}" alt="{{ $programme->heading }} gallery image" loading="lazy">
                            @endif
                        @endforeach
                    </div>
                </article>
            @endif

            @if ($eventfaqs->isNotEmpty())
                <article class="yk-programme-detail__panel">
                    <h2>Questions</h2>
                    <div class="yk-programme-detail__faqs">
                        @foreach ($eventfaqs as $faq)
                            @foreach ([['question' => $faq->question1, 'answer' => $faq->answer1], ['question' => $faq->question2, 'answer' => $faq->answer2]] as $index => $item)
                                @if (filled($item['question']))
                                    <details>
                                        <summary>{{ $item['question'] }}</summary>
                                        <p>{{ $item['answer'] }}</p>
                                    </details>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                </article>
            @endif
        </section>
    </div>

    <div class="modal fade" id="bookingModal" tabindex="-1" aria-labelledby="bookingModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content yk-programme-detail__modal">
                <form id="bookingForm">
                    @csrf
                    <div class="modal-header">
                        <div>
                            <h2 class="modal-title" id="bookingModalLabel">Book this programme</h2>
                            <p>Confirm the details before payment.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="event_id" name="event_id">
                        <dl class="yk-programme-detail__facts">
                            <div>
                                <dt>Programme</dt>
                                <dd id="modalEventName">-</dd>
                            </div>
                            <div>
                                <dt>Date</dt>
                                <dd id="modalEventDate">-</dd>
                            </div>
                            <div>
                                <dt>Location</dt>
                                <dd id="modalEventLocation">-</dd>
                            </div>
                            <div>
                                <dt>Price per person</dt>
                                <dd id="modalEventPrice">-</dd>
                            </div>
                        </dl>
                        <label class="yk-programme-detail__label" for="phone">Phone number</label>
                        <input class="yk-programme-detail__input" type="text" id="phone" name="phone" maxlength="10" placeholder="10-digit mobile number" required>
                        <label class="yk-programme-detail__label" for="persons">Number of persons</label>
                        <div class="yk-programme-detail__stepper">
                            <button type="button" id="decreasePersons" aria-label="Decrease persons">−</button>
                            <input class="yk-programme-detail__input" type="number" id="persons" name="persons" min="1" value="1" required>
                            <button type="button" id="increasePersons" aria-label="Increase persons">+</button>
                        </div>
                        <div class="yk-programme-detail__breakdown">
                            <p><span>Price per person</span><span id="pricePerPerson">{{ getCurrencySymbol() }}0</span></p>
                            <p><span>Persons</span><span id="personsCount">0</span></p>
                            <p><strong>Total</strong><strong id="totalPrice">{{ getCurrencySymbol() }}0</strong></p>
                        </div>
                        <label class="yk-programme-detail__label" for="additional_info">Additional information</label>
                        <textarea class="yk-programme-detail__input" id="additional_info" name="additional_info" rows="3" placeholder="Optional notes"></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="yk-doc__button-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="yk-doc__button">Proceed to Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const bookNowBtn = document.getElementById('bookNowBtn');
    const modalElement = document.getElementById('bookingModal');
    if (!modalElement || typeof bootstrap === 'undefined') {
        return;
    }
    const bookingModal = new bootstrap.Modal(modalElement);
    const eventIdInput = document.getElementById('event_id');
    const personsInput = document.getElementById('persons');
    const phoneInput = document.getElementById('phone');
    const totalPrice = document.getElementById('totalPrice');
    const bookingForm = document.getElementById('bookingForm');
    const modalEventName = document.getElementById('modalEventName');
    const modalEventDate = document.getElementById('modalEventDate');
    const modalEventLocation = document.getElementById('modalEventLocation');
    const modalEventPrice = document.getElementById('modalEventPrice');
    const pricePerPerson = document.getElementById('pricePerPerson');
    const personsCount = document.getElementById('personsCount');
    const decreasePersons = document.getElementById('decreasePersons');
    const increasePersons = document.getElementById('increasePersons');
    const currencySymbol = @json(getCurrencySymbol());
    let eventDetails = {};

    function saveFormData(data) {
        localStorage.setItem('bookingFormData', JSON.stringify(data));
    }
    function loadFormData() {
        const savedData = localStorage.getItem('bookingFormData');
        if (!savedData) return false;
        const data = JSON.parse(savedData);
        eventIdInput.value = data.event_id || '';
        phoneInput.value = data.phone || '';
        personsInput.value = data.persons || '1';
        eventDetails = {
            event_id: data.event_id,
            event_name: data.event_name,
            location: data.location,
            type: data.type,
            event_date: data.event_date,
            amount: parseFloat(data.amount) || 0
        };
        populateModalDetails();
        updatePriceBreakdown();
        return true;
    }
    function clearFormData() {
        localStorage.removeItem('bookingFormData');
    }
    function updatePriceBreakdown() {
        const persons = parseInt(personsInput.value, 10) || 0;
        const amount = parseFloat(eventDetails.amount) || 0;
        totalPrice.textContent = currencySymbol + (persons * amount).toFixed(2);
        pricePerPerson.textContent = currencySymbol + amount.toFixed(2);
        personsCount.textContent = persons;
    }
    function populateModalDetails() {
        modalEventName.textContent = eventDetails.event_name || 'Programme';
        modalEventDate.textContent = eventDetails.event_date || 'TBD';
        modalEventLocation.textContent = eventDetails.location || 'To be announced';
        modalEventPrice.textContent = currencySymbol + (eventDetails.amount || 0).toFixed(2);
        pricePerPerson.textContent = currencySymbol + (eventDetails.amount || 0).toFixed(2);
    }
    function requireLogin(message) {
        if (window.YuktioneAuthGate && typeof window.YuktioneAuthGate.show === 'function') {
            window.YuktioneAuthGate.show({
                title: 'Sign in to continue',
                message: message,
                returnUrl: window.location.href,
            });
            return;
        }
        window.location.href = @json(route('login')) + '?return_to=' + encodeURIComponent(window.location.href);
    }

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('redirect') && loadFormData()) {
        setTimeout(function () { bookingModal.show(); }, 500);
    }

    if (bookNowBtn) {
        bookNowBtn.addEventListener('click', function () {
            eventDetails = {
                event_id: this.getAttribute('data-event-id'),
                event_name: this.getAttribute('data-event-name') || 'Programme',
                location: this.getAttribute('data-location'),
                type: this.getAttribute('data-type'),
                event_date: this.getAttribute('data-event-date'),
                amount: parseFloat(this.getAttribute('data-amount')) || 0,
                original_amount: parseFloat(this.getAttribute('data-original-amount')) || 0
            };
            fetch(@json(route('check.login')), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': @json(csrf_token()),
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ check: true })
            })
            .then(function (res) {
                if (res.status === 401) {
                    requireLogin('Please sign in to book this programme. We will bring you back here afterwards.');
                    throw new Error('Unauthorized');
                }
                if (!res.ok) {
                    return res.json().then(function (errData) {
                        throw new Error(errData.message || ('HTTP error! status: ' + res.status));
                    });
                }
                return res.json();
            })
            .then(function (data) {
                if (data.logged_in) {
                    bookingForm.reset();
                    eventIdInput.value = eventDetails.event_id;
                    personsInput.value = '1';
                    populateModalDetails();
                    updatePriceBreakdown();
                    bookingModal.show();
                }
            })
            .catch(function (error) {
                if (error.message !== 'Unauthorized') {
                    console.error('Fetch error:', error);
                    if (window.toastr) toastr.error(error.message || 'Request failed.');
                }
            });
        });

        if (urlParams.get('book') === '1') {
            bookNowBtn.click();
        }
    }

    decreasePersons?.addEventListener('click', function () {
        const currentValue = parseInt(personsInput.value, 10) || 1;
        if (currentValue > 1) {
            personsInput.value = currentValue - 1;
            updatePriceBreakdown();
        }
    });
    increasePersons?.addEventListener('click', function () {
        personsInput.value = (parseInt(personsInput.value, 10) || 0) + 1;
        updatePriceBreakdown();
    });
    personsInput?.addEventListener('input', updatePriceBreakdown);

    bookingForm?.addEventListener('submit', function (event) {
        event.preventDefault();
        const phone = phoneInput.value.trim();
        const persons = parseInt(personsInput.value, 10);
        if (!phone || phone.length !== 10) {
            if (window.toastr) toastr.error('Please enter a valid 10-digit phone number');
            return;
        }
        if (isNaN(persons) || persons < 1) {
            if (window.toastr) toastr.error('Please enter a valid number of persons');
            return;
        }
        const finalData = {
            event_id: eventDetails.event_id,
            event_name: eventDetails.event_name,
            location: eventDetails.location,
            type: eventDetails.type,
            event_date: eventDetails.event_date,
            amount: eventDetails.original_amount || eventDetails.amount,
            phone: phone,
            persons: persons,
            total_price: persons * (eventDetails.original_amount || eventDetails.amount),
            additional_info: document.getElementById('additional_info').value.trim()
        };
        saveFormData(finalData);
        fetch(@json(route('check.login')), {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': @json(csrf_token()),
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify(finalData)
        })
        .then(function (res) {
            if (res.status === 401) {
                requireLogin('Please sign in to complete this programme booking. We will bring you back here afterwards.');
                throw new Error('Unauthorized');
            }
            if (!res.ok) {
                return res.json().then(function (errData) {
                    throw new Error(errData.message || ('HTTP error! status: ' + res.status));
                });
            }
            return res.json();
        })
        .then(function (data) {
            if (data.status === 'success') {
                clearFormData();
                if (window.toastr) toastr.success(data.message || 'Booking saved successfully!');
                bookingModal.hide();
                setTimeout(function () {
                    window.location.href = @json(route('user.booking.summary'));
                }, 1500);
            } else if (data.status === 'failed') {
                Swal.fire({
                    title: 'Payment Failed',
                    text: data.message || 'Your payment was not successful. Would you like to retry?',
                    icon: 'error',
                    showCancelButton: true,
                    confirmButtonText: 'Retry Payment',
                    cancelButtonText: 'Cancel'
                }).then(function (result) {
                    if (result.isConfirmed) {
                        window.location.href = data.retry_url || @json(route('user.booking.summary'));
                    }
                });
            } else if (window.toastr) {
                toastr.error(data.message || 'Something went wrong.');
            }
        })
        .catch(function (error) {
            if (error.message !== 'Unauthorized') {
                console.error('Fetch error:', error);
                if (window.toastr) toastr.error(error.message || 'Request failed.');
            }
        });
    });
});
</script>
@endpush
