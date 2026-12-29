@extends('customer.layout.layout')

@section('title', 'My Bookings | Yuktione')

@section('content')
<div class="mx-auto grid max-w-7xl gap-6">
    <x-tazen-v2.panel.breadcrumbs :items="[
        ['label' => 'Dashboard', 'url' => route('user.dashboard')],
        ['label' => 'My Bookings'],
    ]" />

    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-semibold uppercase tracking-wide text-brand-primary">Consultations</p>
            <h1 class="mt-1 font-display text-page-title font-semibold text-brand-secondary">My Bookings</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-text-secondary sm:text-base">
                Review your consultation bookings, payment status and related appointments.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('user.my-sessions') }}" class="inline-flex min-h-10 items-center justify-center rounded-control border border-brand-primary bg-brand-primary px-3 text-sm font-semibold text-white transition-colors hover:border-brand-800 hover:bg-brand-800">
                My Sessions
            </a>
            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3 py-1.5 text-sm font-semibold text-brand-secondary">
                <x-tazen-v2.panel.icon name="inbox" class="size-4 text-brand-primary" />
                {{ $bookings->total() }} {{ Str::plural('booking', $bookings->total()) }}
            </span>
        </div>
    </header>

    @if($hasSavedConsultation ?? false)
        <aside class="flex flex-wrap items-center justify-between gap-3 rounded-panel border border-border bg-surface p-4">
            <p>Consultation draft saved. No appointment has been booked yet.</p>
            <x-tazen-v2.ui.button href="{{ route('user.booking') }}" variant="outline" size="sm">Reopen saved booking</x-tazen-v2.ui.button>
        </aside>
    @endif

    @if(($paymentReviews ?? collect())->isNotEmpty())
        <section class="grid gap-3">
            @foreach($paymentReviews as $review)
                <article class="rounded-panel border border-border bg-surface p-4">
                    <p class="text-sm font-semibold text-brand-primary">{{ $review['label'] }}</p>
                    <p class="mt-1 text-sm text-text-secondary">{{ $review['message'] }}</p>
                    <p class="mt-2 text-sm">₹{{ number_format($review['amount'], 2) }} · {{ $review['order_id'] }}</p>
                    <a href="{{ $review['review_url'] }}" class="mt-3 inline-flex min-h-10 items-center rounded-control border border-brand-200 bg-brand-50 px-3 text-sm font-semibold text-brand-primary">
                        {{ $review['awaiting_customer'] ? 'Review proposed slot' : 'View payment status' }}
                    </a>
                </article>
            @endforeach
        </section>
    @endif

    @if($bookings && $bookings->count() > 0)
        <div class="grid gap-3">
            @foreach($bookings as $booking)
                @php
                    $status = strtolower((string) ($booking->status ?? 'pending'));
                    $professionalName = $booking->professional->name ?? 'Not Assigned';
                    $serviceName = $booking->service_name ?? optional($booking->service)->name ?? 'N/A';
                    $today = \Carbon\Carbon::today('Asia/Kolkata')->toDateString();
                    $joinLink = $booking->meeting_link
                        ?: optional($booking->timedates->first(function ($timedate) use ($today) {
                            return filled($timedate->meeting_link)
                                && $timedate->date >= $today
                                && ! \App\Models\BookingTimedate::isReleasedStatus($timedate->status);
                        }))->meeting_link
                        ?: optional($booking->timedates->first(fn ($timedate) => filled($timedate->meeting_link)))->meeting_link;
                @endphp
                <article class="rounded-panel border border-border bg-surface p-4 shadow-card sm:p-5">
                    <div class="flex items-start justify-between gap-3 border-b border-divider pb-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-brand-primary">Booking #{{ $booking->id }}</p>
                            <h2 class="mt-1 truncate font-display text-base font-semibold text-brand-secondary" title="{{ $serviceName }}">{{ $serviceName }}</h2>
                        </div>
                        <x-tazen-v2.panel.status-badge :status="$status" class="shrink-0 whitespace-nowrap" />
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 text-sm sm:grid-cols-4">
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Professional</dt>
                            <dd class="mt-0.5 truncate font-medium text-text-primary" title="{{ $professionalName }}">{{ $professionalName }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Booking date</dt>
                            <dd class="mt-0.5 font-medium text-text-primary">
                                {{ $booking->booking_date ? date('M d, Y', strtotime($booking->booking_date)) : 'N/A' }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Amount</dt>
                            <dd class="mt-0.5 font-semibold text-text-primary">
                                {{ getCurrencySymbol() }}{{ number_format(convertCurrency($booking->amount), 2) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Payment</dt>
                            <dd class="mt-0.5 break-words font-medium text-text-primary">
                                {{ $booking->is_mock_payment ? 'Mock payment successful — no funds charged' : \App\Services\Payments\CashfreePaymentStatus::present(null, $booking->payment_status)['label'] }}
                            </dd>
                        </div>
                        @if($booking->is_mock_payment)
                            <div class="col-span-2">
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Scheduled sessions (IST)</dt>
                                <dd class="mt-0.5 font-medium text-text-primary">
                                    @foreach($booking->timedates->sortBy('date') as $timedate)
                                        <span class="block">{{ \Carbon\Carbon::parse($timedate->date)->format('d M Y') }} · {{ $timedate->time_slot }}</span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                    </dl>

                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-divider pt-3 sm:justify-end">
                        @if($joinLink)
                            <a
                                href="{{ $joinLink }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-10 items-center justify-center rounded-control border border-brand-200 bg-brand-50 px-3 text-sm font-semibold text-brand-primary transition-colors hover:bg-brand-100"
                            >
                                Join meeting
                            </a>
                        @endif
                        <a
                            href="{{ route('user.all-appointment.index') }}"
                            class="inline-flex min-h-10 items-center justify-center rounded-control border border-border bg-surface px-3 text-sm font-semibold text-text-primary transition-colors hover:bg-surface-muted"
                        >
                            View appointments
                        </a>
                        @if($booking->professional_id)
                            <a
                                href="{{ route('user.chat.open', $booking->id) }}"
                                class="inline-flex min-h-10 items-center justify-center rounded-control border border-brand-primary bg-brand-primary px-3 text-sm font-semibold text-white transition-colors hover:border-brand-800 hover:bg-brand-800"
                            >
                                Open chat
                            </a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-2">
            {{ $bookings->links() }}
        </div>
    @else
        <x-tazen-v2.panel.empty-state
            title="No bookings found"
            description="You haven't made any bookings yet. Find a professional to get started."
            icon="calendar"
        >
            <x-slot:actions>
                <x-tazen-v2.ui.button href="{{ route('professionals') }}" size="sm">Browse professionals</x-tazen-v2.ui.button>
            </x-slot:actions>
        </x-tazen-v2.panel.empty-state>
    @endif
</div>
@endsection
