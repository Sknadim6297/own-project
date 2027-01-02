@php
    $expertName = trim($profile->name ?? $profile->professional?->name ?? 'Expert');
    $nameParts = collect(preg_split('/\s+/', $expertName))->filter()->take(2);
    $initials = $nameParts->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('');
    $photoUrl = \App\Helpers\ImageHelper::professionalPhotoUrl($profile->photo ?? null);

    $approvedReviews = collect($profile->professional?->reviews ?? [])->filter(fn ($review) => (int) ($review->is_approved ?? 0) === 1)->values();
    $reviewCount = $approvedReviews->count();
    $averageRating = $reviewCount > 0 ? number_format((float) $approvedReviews->avg('rating'), 1) : null;
    $isVerified = (bool) ($isPubliclyEligible ?? false);
    $hasAvailability = collect($enabledDates ?? [])->isNotEmpty();

    $formatMoney = function ($amount) {
        if (!is_numeric($amount)) {
            return null;
        }
        $converted = convertCurrency($amount);
        $decimals = ((float) $converted == floor((float) $converted)) ? 0 : 2;
        return getCurrencySymbol() . number_format((float) $converted, $decimals);
    };

    $lowestRate = $rates
        ->map(fn ($rate) => \App\Support\Catalogue\YuktiOneSessionPlans::perSessionPrice($rate->final_rate, (int) $rate->num_sessions))
        ->filter(fn ($price) => $price > 0)
        ->min();
    $priceLabel = $formatMoney($lowestRate);
    if (!$priceLabel && filled($profile->starting_price) && is_numeric($profile->starting_price)) {
        $priceLabel = $formatMoney($profile->starting_price);
    }

    $experience = trim((string) ($profile->experience ?? ''));
    if ($experience !== '' && !preg_match('/year/i', $experience)) {
        $experience .= str_contains($experience, '-') ? ' years' : ' years of experience';
    }

    $professionalTitle = $profile->professional
        ? app(\App\Services\CategoryCatalog::class)->displayCategoryLabelForProfessional($profile->professional)
        : '';
    if ($professionalTitle === \App\Services\CategoryCatalog::MAPPING_REQUIRED_LABEL) {
        $professionalTitle = '';
    }

    $mappedSubs = collect(
        $profile->professional
            ? app(\App\Support\Experts\ExpertListingSubcategories::class)->labels($profile->professional)
            : []
    );
    $visibleSubs = $mappedSubs->take(4);
    $hiddenSubs = $mappedSubs->slice(4)->values();
    $extraSubCount = $hiddenSubs->count();

    $bio = trim(strip_tags((string) ($profile->bio ?? '')));
    $quote = trim(strip_tags((string) ($profile->comments ?? '')));
    if (strlen($quote) > 180) {
        $quote = '';
    }

    $languages = trim((string) ($profile->languages ?? ''));
    if ($languages === '' && preg_match('/Languages(?:\s*\([^)]*\))?:\s*([^.]+)/i', $bio, $languageMatch)) {
        $languages = trim($languageMatch[1]);
    }

    $featureLines = collect();
    $rawFeatures = $services?->features ?? [];
    if (is_string($rawFeatures)) {
        $rawFeatures = json_decode($rawFeatures, true) ?: [];
    }
    foreach ((array) $rawFeatures as $feature) {
        $text = trim(strip_tags((string) $feature));
        if ($text !== '') {
            $featureLines->push($text);
        }
    }
    $rawRequirements = $services?->requirements ?? [];
    if (is_string($rawRequirements)) {
        $rawRequirements = json_decode($rawRequirements, true) ?: preg_split('/\s*,\s*/', $rawRequirements);
    }
    foreach ((array) $rawRequirements as $requirement) {
        if (is_array($requirement) || is_object($requirement)) {
            continue;
        }
        $text = trim(strip_tags((string) $requirement));
        if ($text !== '') {
            $featureLines->push($text);
        }
    }
    foreach ($rates as $rate) {
        foreach ((array) ($rate->features ?? []) as $feature) {
            $text = trim(strip_tags((string) $feature));
            if ($text !== '') {
                $featureLines->push($text);
            }
        }
    }
    $featureLines = $featureLines->unique()->values();

    $consultationMode = trim((string) ($profile->consultation_mode ?? ''));
    if ($consultationMode === '') {
        foreach ($featureLines as $feature) {
            if (preg_match('/^Consultation mode(?:\s*\([^)]*\))?:\s*(.+)$/i', $feature, $modeMatch)) {
                $consultationMode = trim($modeMatch[1]);
                break;
            }
        }
    }
    if ($consultationMode === '' && preg_match('/Consultation mode(?:\s*\([^)]*\))?:\s*([^.]+)/i', $bio, $modeMatch)) {
        $consultationMode = trim($modeMatch[1]);
    }

    $sessionTicks = $featureLines->reject(function ($feature) {
        return (bool) preg_match('/^(demo only|consultation mode|duration:|fee:|languages)/i', $feature);
    })->values();

    $qualifications = collect();
    $educationPayload = $requestedService?->education;
    if (is_string($educationPayload)) {
        $educationPayload = json_decode($educationPayload, true);
    }
    if (is_array($educationPayload) && isset($educationPayload['college_name']) && is_array($educationPayload['college_name'])) {
        foreach ($educationPayload['college_name'] as $index => $college) {
            $degree = trim((string) ($educationPayload['degree'][$index] ?? ''));
            $college = trim((string) $college);
            if ($degree !== '' || $college !== '') {
                $qualifications->push(['title' => $degree !== '' ? $degree : $college, 'place' => $degree !== '' ? $college : '']);
            }
        }
    }
    foreach (['education', 'education2'] as $educationField) {
        $value = trim(strip_tags((string) ($profile->{$educationField} ?? '')));
        if ($value !== '' && !str_starts_with($value, '{') && !str_starts_with($value, '[')) {
            $qualifications->push(['title' => $value, 'place' => '']);
        }
    }
    $qualifications = $qualifications->unique('title')->values();

    $durations = collect()
        ->merge($availabilities->pluck('session_duration'))
        ->merge($rates->pluck('duration'))
        ->filter(fn ($duration) => filled($duration) && is_numeric($duration) && (int) $duration > 0)
        ->map(fn ($duration) => (int) $duration)
        ->unique()
        ->sort()
        ->values();

    $bundlePerSession = $rates
        ->filter(fn ($rate) => (int) $rate->num_sessions > 1)
        ->map(fn ($rate) => \App\Support\Catalogue\YuktiOneSessionPlans::perSessionPrice($rate->final_rate, (int) $rate->num_sessions))
        ->filter(fn ($price) => $price > 0)
        ->min();
    $bundleFromLabel = $formatMoney($bundlePerSession);

    $bestValueRateId = null;
    if ($rates->count() > 1) {
        $bestValueRateId = optional(
            $rates->sortBy(fn ($rate) => \App\Support\Catalogue\YuktiOneSessionPlans::perSessionPrice($rate->final_rate, (int) $rate->num_sessions))->first()
        )->id;
    }

    $address = trim((string) ($profile->full_address ?? $profile->address ?? ''));

    $availabilityMonthAbbr = function ($availability) {
        $monthFull = strtolower(trim((string) $availability->month));
        $monthMap = [
            'january' => 'jan', 'february' => 'feb', 'march' => 'mar',
            'april' => 'apr', 'may' => 'may', 'june' => 'jun',
            'july' => 'jul', 'august' => 'aug', 'september' => 'sep',
            'october' => 'oct', 'november' => 'nov', 'december' => 'dec',
            'jan' => 'jan', 'feb' => 'feb', 'mar' => 'mar',
            'apr' => 'apr', 'jun' => 'jun', 'jul' => 'jul',
            'aug' => 'aug', 'sep' => 'sep', 'oct' => 'oct',
            'nov' => 'nov', 'dec' => 'dec',
        ];
        if (preg_match('/^\d{4}-(\d{2})$/', $monthFull, $matches)) {
            $monthNum = (int) $matches[1];
            $abbrs = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'];
            return $monthNum >= 1 && $monthNum <= 12 ? $abbrs[$monthNum - 1] : 'jan';
        }
        $monthAbbr = $monthMap[$monthFull] ?? 'jan';
        if ($monthAbbr === 'jan' && $monthFull !== 'jan' && $monthFull !== 'january') {
            foreach ($monthMap as $full => $abbr) {
                if (strlen($full) > 3 && str_contains($monthFull, $full)) {
                    return $abbr;
                }
            }
        }
        return $monthAbbr;
    };

    $availabilityMatchesDate = function ($availability, \Carbon\Carbon $date) use ($availabilityMonthAbbr) {
        $month = trim((string) $availability->month);
        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            return $month === $date->format('Y-m');
        }
        return $availabilityMonthAbbr($availability) === strtolower($date->format('M'));
    };

    $nextAvailableLabel = null;
    if (!$bookingBlockReason && $hasAvailability) {
        $nowIst = \Carbon\Carbon::now('Asia/Kolkata');
        $bookedByDate = $existingBookings ?? [];
        foreach (collect($enabledDates)->unique()->sort()->values() as $dateStr) {
            $date = \Carbon\Carbon::parse($dateStr, 'Asia/Kolkata')->startOfDay();
            $weekday = strtolower($date->format('D'));
            $openTimes = [];
            foreach ($availabilities as $availability) {
                if (!$availabilityMatchesDate($availability, $date)) {
                    continue;
                }
                foreach ($availability->slots as $slot) {
                    $slotDay = strtolower(trim((string) $slot->weekday));
                    if ($slotDay !== '' && $slotDay !== $weekday) {
                        continue;
                    }
                    try {
                        $start = \Carbon\Carbon::createFromFormat('H:i:s', $slot->start_time);
                        $end = \Carbon\Carbon::createFromFormat('H:i:s', $slot->end_time);
                    } catch (\Throwable $e) {
                        continue;
                    }
                    $slotValue = $start->format('h:i A') . ' to ' . $end->format('h:i A');
                    $startAt = $date->copy()->setTimeFromTimeString($slot->start_time);
                    if ($startAt->lte($nowIst)) {
                        continue;
                    }
                    $booked = collect($bookedByDate[$dateStr] ?? [])->contains(
                        fn ($bookedTime) => \App\Models\BookingTimedate::timeSlotsMatch($bookedTime, $slotValue)
                    );
                    if ($booked) {
                        continue;
                    }
                    $openTimes[] = $start->format('g:i A');
                }
            }
            if ($openTimes !== []) {
                sort($openTimes);
                if ($date->isSameDay($nowIst)) {
                    $dayLabel = 'Today';
                } elseif ($date->isSameDay($nowIst->copy()->addDay())) {
                    $dayLabel = 'Tomorrow';
                } else {
                    $dayLabel = $date->format('D, j M');
                }
                $nextAvailableLabel = $dayLabel . ', ' . $openTimes[0];
                break;
            }
        }
    }

    $showAbout = $bio !== '';
    $showSession = $sessionTicks->isNotEmpty();
    $showQualifications = $qualifications->isNotEmpty() || $experience !== '';
    $showReviews = true;
@endphp

<div class="yk-profile">
    <div class="yk-profile__wrap">
        <nav class="yk-profile__crumbs" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">Home</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('professionals') }}">Experts</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Expert Profile</span>
        </nav>

        <div class="yk-profile__layout">
            <div>
                <article class="yk-profile__card yk-profile__hero">
                    <div class="yk-profile__photo-col">
                        <div class="yk-profile__photo-wrap">
                            @if ($photoUrl)
                                <img class="yk-profile__photo" src="{{ $photoUrl }}" alt="{{ $expertName }}" width="340" height="400" onerror="this.hidden=true; this.nextElementSibling.hidden=false;">
                                <span class="yk-profile__initials" hidden>{{ $initials }}</span>
                            @else
                                <span class="yk-profile__initials">{{ $initials }}</span>
                            @endif
                            @if ($hasAvailability && !$bookingBlockReason)
                                <span class="yk-profile__available"><i></i> Available for sessions</span>
                            @endif
                        </div>
                        @if ($mappedSubs->isNotEmpty())
                            <div class="yk-profile__spec">
                                <b>Specialises in</b>
                                <ul class="yk-profile__chips">
                                    @foreach ($visibleSubs as $chip)
                                        <li>{{ $chip }}</li>
                                    @endforeach
                                    @foreach ($hiddenSubs as $chip)
                                        <li class="yk-profile__chip-extra" hidden>{{ $chip }}</li>
                                    @endforeach
                                    @if ($extraSubCount > 0)
                                        <li>
                                            <button class="yk-profile__chip-more" type="button" data-yk-more-subs>+{{ $extraSubCount }}</button>
                                        </li>
                                    @endif
                                </ul>
                            </div>
                        @endif
                    </div>

                    <div class="yk-profile__identity">
                        <div class="yk-profile__name-row">
                            <h1 id="professional_name"><x-yuktione.two-tone :text="$expertName" /></h1>
                            @if ($isVerified)
                                <span class="yk-profile__verified" title="Approved expert">
                                    <svg viewBox="0 0 16 16" aria-hidden="true"><path fill="currentColor" d="M6.4 11.2 3.7 8.5l1.1-1.1 1.6 1.6 4.8-4.8 1.1 1.1z"></path></svg>
                                </span>
                            @endif
                        </div>
                        @if ($professionalTitle !== '')
                            <p class="yk-profile__meta">{{ $professionalTitle }}</p>
                        @endif
                        <ul class="yk-profile__facts">
                            @if ($experience !== '')
                                <li>{{ $experience }}</li>
                            @endif
                            @if ($languages !== '')
                                <li>{{ $languages }}</li>
                            @endif
                            @if ($durations->isNotEmpty())
                                <li>{{ $durations->first() }} min</li>
                            @endif
                            @if ($consultationMode !== '')
                                <li>{{ $consultationMode }}</li>
                            @endif
                            @if ($averageRating)
                                <li>{{ $averageRating }} ({{ $reviewCount }} {{ \Illuminate\Support\Str::plural('review', $reviewCount) }})</li>
                            @endif
                        </ul>
                        <div class="yk-profile__price-row">
                            @if ($priceLabel)
                                <p class="yk-profile__price">{{ $priceLabel }} <span>/ session</span></p>
                            @elseif (filled($profile->starting_price))
                                <p class="yk-profile__price">{{ $profile->starting_price }} <span>starting price</span></p>
                            @endif
                            @if ($bookingBlockReason)
                                <p class="yk-profile__empty" role="status">{{ $bookingBlockReason }}</p>
                            @else
                                <a class="yk-profile__book-jump" href="#yk-book">Book a Session</a>
                            @endif
                        </div>
                        @if ($bundleFromLabel)
                            <p class="yk-profile__from">Plans from {{ $bundleFromLabel }}/session</p>
                        @endif
                        <p id="professional_address" class="yk-profile__sr">{{ $address !== '' ? $address : 'Address not available' }}</p>
                    </div>

                    <div class="yk-profile__rail">
                        @if ($nextAvailableLabel)
                            <div class="yk-profile__next">
                                <b>Next available</b>
                                <strong>{{ $nextAvailableLabel }}</strong>
                            </div>
                        @endif
                        @if ($isVerified)
                            <article class="yk-profile__badge">
                                <span class="yk-profile__trust-icon yk-profile__trust-icon--mint">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2 4 6v6c0 5 3.4 8.4 8 10 4.6-1.6 8-5 8-10V6l-8-4zm-1.2 13.2-3-3 1.4-1.4 1.6 1.6 3.8-3.8 1.4 1.4-5.2 5.2z"></path></svg>
                                </span>
                                <div>
                                    <h2>Verified Expert</h2>
                                    <p>Profile approved</p>
                                </div>
                            </article>
                        @endif
                        <article class="yk-profile__badge">
                            <span class="yk-profile__trust-icon yk-profile__trust-icon--blue">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6v12h12V10h-1V7a5 5 0 0 0-5-5zm0 2a3 3 0 0 1 3 3v3H9V7a3 3 0 0 1 3-3z"></path></svg>
                            </span>
                            <div>
                                <h2>Safe &amp; Private</h2>
                                <p>Booked via YuktiOne</p>
                            </div>
                        </article>
                        <article class="yk-profile__badge">
                            <span class="yk-profile__trust-icon yk-profile__trust-icon--gold">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="m12 3 2.6 5.4 6 .9-4.3 4.2 1 5.9L12 16.8 6.7 19.4l1-5.9L3.4 9.3l6-.9L12 3z"></path></svg>
                            </span>
                            <div>
                                @if ($reviewCount < 5)
                                    <h2>New on YuktiOne</h2>
                                    <p>{{ $reviewCount > 0 ? $reviewCount . ' approved ' . \Illuminate\Support\Str::plural('review', $reviewCount) : 'First sessions open' }}</p>
                                @else
                                    <h2>{{ $averageRating }} rating</h2>
                                    <p>From {{ $reviewCount }} approved {{ \Illuminate\Support\Str::plural('review', $reviewCount) }}</p>
                                @endif
                            </div>
                        </article>
                    </div>
                </article>

                @if ($showAbout || $showSession || $showQualifications || $showReviews)
                    <div class="yk-profile__card yk-profile__content">
                        <nav class="yk-profile__snav" aria-label="Profile sections">
                            @if ($showAbout)
                                <a href="#s-about">About me</a>
                            @endif
                            @if ($showSession)
                                <a href="#s-first">In your session</a>
                            @endif
                            @if ($showQualifications)
                                <a href="#s-qual">Qualifications</a>
                            @endif
                            @if ($showReviews)
                                <a href="#s-rev">Reviews</a>
                            @endif
                        </nav>

                        @if ($showAbout)
                            <section class="yk-profile__sec" id="s-about">
                                <h3>About me</h3>
                                <p class="yk-profile__bio">{{ $bio }}</p>
                            </section>
                        @endif

                        @if ($showSession)
                            <section class="yk-profile__sec" id="s-first">
                                <h3>In your session</h3>
                                <ul class="yk-profile__ticks">
                                    @foreach ($sessionTicks as $tick)
                                        <li>{{ $tick }}</li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        @if ($showQualifications)
                            <section class="yk-profile__sec" id="s-qual">
                                <h3>Qualifications &amp; experience</h3>
                                <div class="yk-profile__qrow">
                                    @foreach ($qualifications as $qualification)
                                        <div class="yk-profile__q">
                                            <span class="yk-profile__qual-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="18" height="18"><path fill="none" stroke="currentColor" stroke-width="1.8" d="M12 3 3 8l9 5 9-5-9-5zm-6 8.5V16c0 1.5 2.7 3 6 3s6-1.5 6-3v-4.5"></path></svg>
                                            </span>
                                            <div>
                                                <b>{{ $qualification['title'] }}</b>
                                                @if ($qualification['place'] !== '')
                                                    <span>{{ $qualification['place'] }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                    @if ($experience !== '')
                                        <div class="yk-profile__q">
                                            <span class="yk-profile__qual-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 2a10 10 0 1 0 .01 20.01A10 10 0 0 0 12 2zm1 11h4v-2h-3V6h-2v7z"></path></svg>
                                            </span>
                                            <div>
                                                <b>{{ $experience }}</b>
                                                <span>Experience</span>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </section>
                        @endif

                        @if ($showReviews)
                            <section class="yk-profile__sec" id="s-rev">
                                <h3>Reviews{{ $reviewCount ? ' ('.$reviewCount.')' : '' }}</h3>
                                @forelse ($approvedReviews as $review)
                                    <article class="yk-profile__review">
                                        <strong>{{ number_format((float) $review->rating, 1) }} / 5</strong>
                                        @if (filled($review->review_text))
                                            <p class="yk-profile__bio">{{ $review->review_text }}</p>
                                        @endif
                                    </article>
                                @empty
                                    <div class="yk-profile__rev-empty">Reviews from verified sessions will appear here.</div>
                                @endforelse
                                <button class="yk-profile__review-btn" type="button" data-bs-toggle="modal" data-bs-target="#reviewModal">Leave a review</button>
                            </section>
                        @endif
                    </div>
                @endif
            </div>

            @php
                $bookingSignedIn = Auth::guard('user')->check();
                $multipleDurations = $durations->count() > 1;
            @endphp
            <aside
                class="yk-profile__book{{ $bookingSignedIn ? '' : ' yk-book--guest' }}"
                id="yk-book"
                aria-labelledby="yk-book-title"
                data-yk-booking-widget
                data-yk-signed-in="{{ $bookingSignedIn ? '1' : '0' }}"
                data-yk-multi-duration="{{ $multipleDurations ? '1' : '0' }}"
                data-yk-sticky-fallback="{{ $priceLabel ?: 'Book' }}"
            >
                @if ($bookingBlockReason)
                    <h2 id="yk-book-title">Booking unavailable</h2>
                    <p class="yk-profile__empty">{{ $bookingBlockReason }}</p>
                    <a class="yk-profile__continue" href="{{ route('professionals') }}">View other experts</a>
                @else
                <div class="yk-profile__book-head">
                    <div>
                        <h2 id="yk-book-title">Book <span>a Session</span></h2>
                        <p>
                            @if ($durations->isNotEmpty())
                                {{ $durations->first() }} min
                            @endif
                            @if ($durations->isNotEmpty() && $consultationMode !== '')
                                ·
                            @endif
                            @if ($consultationMode !== '')
                                {{ $consultationMode }}
                            @endif
                        </p>
                    </div>
                </div>

                <ol class="yk-profile__steps" id="yk-booking-steps" aria-label="Booking progress">
                    <li class="yk-profile__step-pill" data-step="signin"><i class="fa-regular fa-user" aria-hidden="true"></i><span>Sign in</span></li>
                    <li class="yk-profile__step-pill" data-step="plan"><i class="fa-solid fa-layer-group" aria-hidden="true"></i><span>Plan</span></li>
                    @if ($multipleDurations)
                        <li class="yk-profile__step-pill" data-step="duration"><i class="fa-regular fa-hourglass" aria-hidden="true"></i><span>Duration</span></li>
                    @endif
                    <li class="yk-profile__step-pill" data-step="date"><i class="fa-regular fa-calendar" aria-hidden="true"></i><span>Date</span></li>
                    <li class="yk-profile__step-pill" data-step="time"><i class="fa-regular fa-clock" aria-hidden="true"></i><span>Time</span></li>
                </ol>
                <p class="yk-profile__flow-hint" id="yk-flow-hint" data-default-hint="{{ $bookingSignedIn ? 'Choose a plan to start booking.' : 'Sign in to choose a plan and continue.' }}">
                    {{ $bookingSignedIn ? 'Choose a plan to start booking.' : 'Sign in to choose a plan and continue.' }}
                </p>

                <div class="yk-profile__step-block" data-yk-step="plan">
                <p class="yk-profile__label"><i class="fa-solid fa-layer-group yk-profile__label-ico" aria-hidden="true"></i> Choose a plan</p>
                @if ($rates->isEmpty())
                    <p class="yk-profile__empty">This expert has not published a bookable plan yet.</p>
                @else
                    <div class="yk-profile__plans">
                        @foreach ($rates as $rate)
                            @php
                                $safeId = strtolower(str_replace(' ', '_', $rate->session_type));
                                $sessions = (int) $rate->num_sessions;
                                $perSessionAmount = \App\Support\Catalogue\YuktiOneSessionPlans::perSessionPrice($rate->final_rate, $sessions);
                                $perSession = $formatMoney($perSessionAmount);
                                $validityLabel = \App\Support\Catalogue\YuktiOneSessionPlans::validityLabel($rate->session_type);
                            @endphp
                            <button
                                class="yk-profile__plan select-plan"
                                type="button"
                                data-plan="{{ $safeId }}"
                                data-rate-id="{{ $rate->id }}"
                                data-sessions="{{ $rate->num_sessions }}"
                                data-checkout-slots="{{ \App\Support\Catalogue\YuktiOneSessionPlans::isMultiSessionRate($rate) ? 1 : (int) $rate->num_sessions }}"
                                data-validity="{{ \App\Support\Catalogue\YuktiOneSessionPlans::validityLabel($rate->session_type) }}"
                                data-rate="{{ $rate->final_rate }}"
                                data-original-rate="{{ $rate->final_rate }}"
                                data-plan-label="{{ ucfirst($rate->session_type) }}"
                                data-duration="{{ $rate->duration }}"
                            >
                                @if ($bestValueRateId && (int) $rate->id === (int) $bestValueRateId)
                                    <span class="yk-profile__plan-tag">Best value</span>
                                @endif
                                <strong>{{ ucfirst($rate->session_type) }}</strong>
                                <small>{{ $sessions }} {{ \Illuminate\Support\Str::plural('session', $sessions) }}@if ($validityLabel) · {{ $validityLabel }}@endif</small>
                                <span class="yk-profile__plan-price">{{ $formatMoney($rate->final_rate) }}</span>
                                @if ($sessions > 1 && $perSession)
                                    <span class="yk-profile__plan-unit">{{ $perSession }}/session</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                @endif

                <input type="hidden" id="selected_plan" name="selected_plan" value="">

                @if ($durations->isEmpty())
                    <p class="yk-profile__empty">No session duration is published yet.</p>
                @elseif ($durations->count() === 1)
                    <p class="yk-profile__dur-line" data-yk-single-duration="{{ $durations->first() }}">{{ $durations->first() }} min per session</p>
                @endif
                </div>

                @if ($multipleDurations)
                <div class="yk-profile__step-block is-locked" data-yk-step="duration" aria-disabled="true">
                    <p class="yk-profile__label"><i class="fa-regular fa-hourglass yk-profile__label-ico" aria-hidden="true"></i> Session duration</p>
                    <div class="yk-profile__durations">
                        @foreach ($durations as $duration)
                            <button class="yk-profile__duration" type="button" data-yk-duration data-duration="{{ $duration }}">
                                <strong>{{ $duration }} min</strong>
                            </button>
                        @endforeach
                    </div>
                </div>
                @endif

                <div class="yk-profile__step-block is-locked" data-yk-step="date" aria-disabled="true">
                <p class="yk-profile__label yk-profile__label--split">
                    <span id="yk-date-label"><i class="fa-regular fa-calendar yk-profile__label-ico" aria-hidden="true"></i> <span id="yk-date-label-text">Pick a date</span></span>
                    <button class="yk-profile__cal-toggle" type="button" id="yk-full-calendar" aria-expanded="false" aria-controls="yk-calendar-panel" disabled>Full calendar</button>
                </p>
                <div class="yk-profile__days is-disabled" id="yk-day-strip" aria-label="Next 7 days"></div>
                <div class="yk-profile__calendar" id="yk-calendar-panel" hidden>
                    <ul class="yk-profile__legend" aria-label="Calendar legend">
                        <li><span class="yk-legend yk-legend--available"></span> Available</li>
                        <li><span class="yk-legend yk-legend--selected"></span> Selected</li>
                        <li><span class="yk-legend yk-legend--booked"></span> Booked</li>
                        <li><span class="yk-legend yk-legend--unavailable"></span> Unavailable</li>
                    </ul>
                    <input type="text" id="rangeInput" hidden>
                    <div id="calendarDiv"></div>
                </div>
                </div>

                <div class="yk-profile__step-block is-locked" data-yk-step="time" aria-disabled="true">
                <p class="yk-profile__label yk-profile__label--split">
                    <span><i class="fa-regular fa-clock yk-profile__label-ico" aria-hidden="true"></i> Time</span>
                    <span class="yk-profile__tz">All times IST</span>
                </p>
                <p class="yk-profile__slots-hint" id="yk-slots-hint">Select a plan and date to see available times.</p>
                <div class="yk-profile__slots is-disabled" id="yk-slot-region">
                    <div class="radio_select">
                        @foreach($availabilities as $availability)
                            @php $monthAbbr = $availabilityMonthAbbr($availability); @endphp
                            @foreach($availability->slots as $slot)
                                @php
                                    $weekday = strtolower($slot->weekday);
                                    $startTime = \Carbon\Carbon::createFromFormat('H:i:s', $slot->start_time)->format('h:i A');
                                    $endTime = \Carbon\Carbon::createFromFormat('H:i:s', $slot->end_time)->format('h:i A');
                                @endphp
                                <div class="slot-box" data-weekday="{{ $weekday }}" data-month="{{ $monthAbbr }}" data-duration="{{ $availability->session_duration }}" style="display: none;">
                                    <input type="radio"
                                        id="time_{{ $slot->id }}_{{ $weekday }}_{{ $monthAbbr }}"
                                        name="time"
                                        class="time-slot"
                                        data-id="{{ $slot->id }}"
                                        data-month="{{ $monthAbbr }}"
                                        value="{{ $startTime }} to {{ $endTime }}"
                                        data-start="{{ $startTime }}"
                                        data-end="{{ $endTime }}">
                                    <label for="time_{{ $slot->id }}_{{ $weekday }}_{{ $monthAbbr }}">{{ $startTime }} - {{ $endTime }}</label>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
                <ul id="selected-time-list" class="yk-profile__chosen" hidden></ul>
                </div>

                <div class="yk-profile__sum" id="yk-booking-sum">
                    <div class="yk-profile__sum-row"><span><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Plan</span><b id="yk-sum-plan">—</b></div>
                    <div class="yk-profile__sum-row"><span><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> Session</span><b id="yk-sum-session">—</b></div>
                    <div class="yk-profile__sum-row yk-profile__sum-row--total"><span><i class="fa-solid fa-indian-rupee-sign" aria-hidden="true"></i> Total</span><b id="yk-sum-total">—</b></div>
                </div>

                <a href="javascript:void(0);" class="yk-profile__continue booking" id="bookNowBtn" aria-disabled="true"><i class="fa-solid fa-lock yk-profile__continue-ico" aria-hidden="true"></i> Continue Booking <span aria-hidden="true">→</span></a>
                <p class="yk-profile__reassure"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Secure booking through your YuktiOne account.</p>
                @endif
            </aside>
        </div>
    </div>

    @if (!$bookingBlockReason)
        <div class="yk-profile__sticky" id="yk-sticky-book">
            <div>
                <b id="yk-sticky-price">{{ $priceLabel ?: 'Book' }}</b>
                <div class="yk-profile__sticky-note" id="yk-sticky-note">{{ $durations->isNotEmpty() ? $durations->first().' min session' : 'Choose a plan to continue' }}</div>
            </div>
            <a class="yk-profile__book-jump" href="#yk-book">Book now</a>
        </div>
    @endif
</div>

<div class="modal fade yk-profile-modal" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content yk-profile-modal__content">
            <div class="modal-header yk-profile-modal__header">
                <h5 class="modal-title" id="reviewModalLabel">Rate your experience</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body yk-profile-modal__body">
                @if(Auth::guard('user')->check())
                    <form id="reviewForm">
                        @csrf
                        <input type="hidden" name="professional_id" value="{{ $profile->professional_id }}">
                        <div class="star-rating">
                            @foreach ([5, 4, 3, 2, 1] as $star)
                                <input type="radio" id="star{{ $star }}" name="rating" value="{{ $star }}">
                                <label for="star{{ $star }}">{{ $star }} stars</label>
                            @endforeach
                        </div>
                        <label class="yk-profile-modal__label" for="review_text">Your review</label>
                        <textarea class="yk-profile-modal__textarea" name="review_text" id="review_text" rows="4"></textarea>
                    </form>
                @else
                    <p>Please <a href="{{ route('login', ['return_to' => url()->current()]) }}">sign in</a> to leave a review.</p>
                @endif
            </div>
            <div class="modal-footer yk-profile-modal__footer">
                <button type="button" class="yk-profile-modal__cancel" data-bs-dismiss="modal">Cancel</button>
                @if(Auth::guard('user')->check())
                    <button type="button" class="yk-profile-modal__submit" id="submitReview">Submit review</button>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var moreBtn = document.querySelector('[data-yk-more-subs]');
        if (moreBtn) {
            moreBtn.addEventListener('click', function () {
                document.querySelectorAll('.yk-profile__chip-extra').forEach(function (chip) {
                    chip.hidden = false;
                });
                moreBtn.parentElement.hidden = true;
            });
        }

        var snav = document.querySelectorAll('.yk-profile__snav a');
        snav.forEach(function (link) {
            link.addEventListener('click', function () {
                snav.forEach(function (item) { item.classList.toggle('is-active', item === link); });
            });
        });

        function bindStickyBookingCoordination() {
            var sticky = document.getElementById('yk-sticky-book');
            var book = document.getElementById('yk-book');
            if (!sticky || !book) {
                return;
            }
            var mq = window.matchMedia('(max-width: 1023px)');
            var observer = null;

            function syncStickyVisibility() {
                if (!mq.matches) {
                    sticky.classList.remove('is-hidden-for-booking');
                    return;
                }
                var stickyHeight = sticky.getBoundingClientRect().height || 72;
                var bookRect = book.getBoundingClientRect();
                var viewportHeight = window.innerHeight || document.documentElement.clientHeight;
                var overlapsBooking = bookRect.top < viewportHeight - stickyHeight && bookRect.bottom > viewportHeight - stickyHeight;
                sticky.classList.toggle('is-hidden-for-booking', overlapsBooking);
            }

            function setup() {
                if (observer) {
                    observer.disconnect();
                    observer = null;
                }
                sticky.classList.remove('is-hidden-for-booking');
                if (!mq.matches || typeof IntersectionObserver === 'undefined') {
                    window.removeEventListener('scroll', syncStickyVisibility, true);
                    window.removeEventListener('resize', syncStickyVisibility);
                    return;
                }
                observer = new IntersectionObserver(function () {
                    syncStickyVisibility();
                }, { root: null, threshold: [0, 0.05, 0.2, 0.5] });
                observer.observe(book);
                window.addEventListener('scroll', syncStickyVisibility, { passive: true, capture: true });
                window.addEventListener('resize', syncStickyVisibility);
                syncStickyVisibility();
            }

            setup();
            if (mq.addEventListener) {
                mq.addEventListener('change', setup);
            } else if (mq.addListener) {
                mq.addListener(setup);
            }
        }

        bindStickyBookingCoordination();

        function selectedDuration() {
            var current = document.querySelector('[data-yk-duration].is-current');
            if (current) {
                return String(current.getAttribute('data-duration') || '');
            }
            var single = document.querySelector('[data-yk-single-duration]');
            return single ? String(single.getAttribute('data-yk-single-duration') || '') : '';
        }

        function applyDurationFilter() {
            var duration = selectedDuration();
            if (!duration) return;
            document.querySelectorAll('.slot-box[data-current-date]').forEach(function (box) {
                var boxDuration = String(box.getAttribute('data-duration') || '');
                if (boxDuration && boxDuration !== duration) {
                    box.style.display = 'none';
                }
            });
        }

        function formatDayLabel(date) {
            return date.toLocaleDateString('en-IN', { weekday: 'short' });
        }

        function monthShort(date) {
            return date.toLocaleDateString('en-IN', { month: 'short' });
        }

        function ymd(date) {
            var offset = date.getTimezoneOffset();
            return new Date(date.getTime() - offset * 60000).toISOString().split('T')[0];
        }

        function refreshDayStrip(selectedDates) {
            var strip = document.getElementById('yk-day-strip');
            if (!strip) return;
            var selected = (selectedDates || []).map(function (value) { return String(value); });
            strip.querySelectorAll('[data-date]').forEach(function (button) {
                button.classList.toggle('is-selected', selected.indexOf(button.getAttribute('data-date')) !== -1);
            });
        }

        function moneyFromRate(rate) {
            var sample = document.querySelector('.yk-profile__price');
            var symbol = sample ? (sample.textContent.trim().charAt(0) || '₹') : '₹';
            var amount = Number(rate);
            if (!isFinite(amount)) return '—';
            return symbol + amount.toLocaleString('en-IN', { maximumFractionDigits: amount % 1 ? 2 : 0 });
        }

        function refreshSummary() {
            var planBtn = document.querySelector('.select-plan.is-selected');
            var planEl = document.getElementById('yk-sum-plan');
            var sessionEl = document.getElementById('yk-sum-session');
            var totalEl = document.getElementById('yk-sum-total');
            var stickyPrice = document.getElementById('yk-sticky-price');
            var stickyNote = document.getElementById('yk-sticky-note');
            var widget = document.querySelector('[data-yk-booking-widget]');
            var fallbackSticky = widget ? (widget.getAttribute('data-yk-sticky-fallback') || 'Book') : 'Book';
            var duration = selectedDuration();
            if (!duration) {
                var singleDur = document.querySelector('[data-yk-single-duration]');
                duration = singleDur ? String(singleDur.getAttribute('data-yk-single-duration') || '') : '';
            }
            duration = String(duration).replace(/\s*min\s*/gi, ' min').trim();

            if (planEl) {
                planEl.textContent = planBtn
                    ? (planBtn.getAttribute('data-plan-label') + ' · ' + planBtn.getAttribute('data-sessions') + (duration ? ' × ' + duration + ' min' : ''))
                    : '—';
            }

            var chosen = planBtn ? Array.from(document.querySelectorAll('#selected-time-list .selected-booking-item > span')).map(function (node) {
                return node.textContent.trim();
            }) : [];

            if (sessionEl) {
                if (!planBtn) {
                    sessionEl.textContent = '—';
                } else {
                    var totalSessions = parseInt(planBtn.getAttribute('data-sessions'), 10) || 1;
                    var validity = planBtn.getAttribute('data-validity') || '';
                    if (!chosen.length) {
                        sessionEl.textContent = totalSessions > 1 ? 'Choose session 1 date & time' : 'Choose date & time';
                    } else if (totalSessions > 1) {
                        sessionEl.textContent = 'Session 1 of ' + totalSessions + ': ' + chosen.join('; ')
                            + (validity ? ' · valid ' + validity : '')
                            + ' · ' + (totalSessions - 1) + ' remaining later';
                    } else {
                        sessionEl.textContent = chosen.join('; ');
                    }
                }
            }
            if (totalEl) {
                totalEl.textContent = planBtn ? moneyFromRate(planBtn.getAttribute('data-rate')) : '—';
            }
            if (stickyPrice) {
                stickyPrice.textContent = planBtn ? moneyFromRate(planBtn.getAttribute('data-rate')) : fallbackSticky;
            }
            if (stickyNote) {
                stickyNote.textContent = planBtn
                    ? (planBtn.getAttribute('data-plan-label') + (duration ? ' · ' + duration + ' min' : ''))
                    : (widget && widget.dataset.ykSignedIn === '1' ? 'Choose a plan to start booking.' : 'Sign in to choose a plan and continue.');
            }
        }

        window.ykOnCalendarChange = function () {
            applyDurationFilter();
            var picker = document.querySelector('#calendarDiv') && document.querySelector('#calendarDiv')._flatpickr;
            var selected = picker ? picker.selectedDates.map(ymd) : [];
            refreshDayStrip(selected);
            refreshSummary();
        };
        window.ykOnPlanChange = refreshSummary;
        window.ykOnBookingsChange = refreshSummary;

        window.ykInitProfileBookingUi = function (ctx) {
            var strip = document.getElementById('yk-day-strip');
            var calendarPanel = document.getElementById('yk-calendar-panel');
            var calendarToggle = document.getElementById('yk-full-calendar');
            var pickerEl = document.getElementById('calendarDiv');
            var picker = pickerEl ? pickerEl._flatpickr : null;
            var today = new Date();
            today.setHours(0, 0, 0, 0);

            if (calendarToggle && calendarPanel) {
                calendarToggle.addEventListener('click', function () {
                    if (calendarToggle.disabled) return;
                    var open = calendarPanel.hasAttribute('hidden');
                    calendarPanel.toggleAttribute('hidden', !open);
                    calendarPanel.classList.toggle('is-open', open);
                    calendarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    calendarToggle.textContent = open ? 'Hide calendar' : 'Full calendar';
                    if (open && picker) picker.redraw();
                });
            }

            if (strip) {
                strip.innerHTML = '';
                for (var i = 0; i < 7; i++) {
                    var date = new Date(today.getTime());
                    date.setDate(today.getDate() + i);
                    var dateString = ctx.formatLocalDate ? ctx.formatLocalDate(date) : ymd(date);
                    var enabled = (ctx.enabledDates || []).indexOf(dateString) !== -1;
                    var fullyBooked = typeof ctx.isDateFullyBooked === 'function' ? ctx.isDateFullyBooked(dateString) : false;
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'yk-profile__day';
                    button.setAttribute('data-date', dateString);
                    button.disabled = !enabled || fullyBooked;
                    button.innerHTML = (i === 0 ? 'Today' : formatDayLabel(date)) + '<b>' + date.getDate() + '</b>' + monthShort(date);
                    button.addEventListener('click', function () {
                        if (!picker || this.disabled || strip.classList.contains('is-disabled')) return;
                        if (typeof window.ykBookingFlow !== 'undefined' && window.ykBookingFlow.canPickDate && !window.ykBookingFlow.canPickDate()) return;
                        var chosen = this.getAttribute('data-date');
                        var current = picker.selectedDates.map(ymd);
                        var plan = document.querySelector('.select-plan.is-selected');
                        var sessions = plan ? parseInt(plan.getAttribute('data-checkout-slots') || plan.getAttribute('data-sessions'), 10) : 1;
                        if (sessions <= 1) {
                            picker.setDate([chosen], true);
                        } else if (current.indexOf(chosen) === -1) {
                            picker.setDate(current.concat([chosen]), true);
                        } else {
                            picker.setDate(current.filter(function (item) { return item !== chosen; }), true);
                        }
                    });
                    strip.appendChild(button);
                }
            }

            document.querySelectorAll('[data-yk-duration]').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (button.closest('.is-locked')) return;
                    document.querySelectorAll('[data-yk-duration]').forEach(function (item) {
                        item.classList.toggle('is-current', item === button);
                        item.classList.toggle('is-selected', item === button);
                    });
                    applyDurationFilter();
                    refreshSummary();
                    if (window.ykBookingFlow && typeof window.ykBookingFlow.onDurationPick === 'function') {
                        window.ykBookingFlow.onDurationPick();
                    }
                });
            });

            refreshSummary();
        };
    })();
</script>
