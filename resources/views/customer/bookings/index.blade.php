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
        <span class="inline-flex w-fit items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3 py-1.5 text-sm font-semibold text-brand-secondary">
            <x-tazen-v2.panel.icon name="inbox" class="size-4 text-brand-primary" />
            {{ $bookings->total() }} {{ Str::plural('booking', $bookings->total()) }}
        </span>
    </header>

    @if($bookings && $bookings->count() > 0)
        <div class="grid gap-4">
            @foreach($bookings as $booking)
                @php
                    $status = strtolower((string) ($booking->status ?? 'pending'));
                    $professionalName = $booking->professional->name ?? 'Not Assigned';
                    $serviceName = $booking->service_name ?: optional($booking->service)->name ?: 'Booking';
                    $today = \Carbon\Carbon::today('Asia/Kolkata')->toDateString();
                    $scheduledSession = $booking->timedates
                        ->filter(fn ($timedate) => $timedate->date >= $today && strtolower((string) $timedate->status) === 'pending')
                        ->sortBy('date')
                        ->first() ?: $booking->timedates->first();
                    $appointmentDate = $scheduledSession->date ?? $booking->booking_date;
                    $appointmentTime = $scheduledSession->time_slot ?? $booking->booking_time ?? $booking->time_slot;
                    $bookingTypeValue = $booking->session_type ?: $booking->plan_type;
                    $bookingType = $bookingTypeValue
                        ? ucwords(str_replace('_', ' ', (string) $bookingTypeValue))
                        : null;
                    $joinLink = $booking->meeting_link
                        ?: optional($booking->timedates->first(function ($timedate) use ($today) {
                            return filled($timedate->meeting_link)
                                && $timedate->date >= $today
                                && ! \App\Models\BookingTimedate::isReleasedStatus($timedate->status);
                        }))->meeting_link
                        ?: optional($booking->timedates->first(fn ($timedate) => filled($timedate->meeting_link)))->meeting_link;
                @endphp
                <article class="rounded-panel border border-border bg-surface p-4 shadow-card sm:p-5">
                    <div class="flex items-start justify-between gap-4 border-b border-divider pb-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-brand-primary">Booking #{{ $booking->id }}</p>
                            <h2 class="mt-1 truncate font-display text-base font-semibold text-brand-secondary">{{ $serviceName }}</h2>
                            @if($booking->sub_service_name)
                                <p class="mt-0.5 truncate text-sm text-text-secondary">{{ $booking->sub_service_name }}</p>
                            @endif
                        </div>
                        <x-tazen-v2.panel.status-badge :status="$status" />
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-x-5 gap-y-3 sm:grid-cols-4">
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Specialist</dt>
                            <dd class="mt-0.5 truncate text-sm font-medium text-text-primary">{{ $professionalName }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Date & time</dt>
                            <dd class="mt-0.5 text-sm font-medium text-text-primary">
                                {{ $appointmentDate ? \Carbon\Carbon::parse($appointmentDate)->format('M d, Y') : '—' }}
                                @if($appointmentTime)<span class="text-text-secondary">· {{ $appointmentTime }}</span>@endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Booking type</dt>
                            <dd class="mt-0.5 text-sm font-medium text-text-primary">{{ $bookingType ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">Payment</dt>
                            <dd class="mt-0.5 text-sm font-medium text-text-primary">{{ ucfirst((string) ($booking->payment_status ?? '—')) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-divider pt-3">
                        <p class="text-sm font-semibold text-text-primary">
                            {{ getCurrencySymbol() }}{{ number_format(convertCurrency($booking->amount), 2) }}
                        </p>
                        <div class="flex flex-wrap gap-2">
                        @if($joinLink)
                            <a
                                href="{{ $joinLink }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-10 items-center justify-center gap-2 rounded-control border border-brand-200 bg-brand-50 px-3 text-sm font-semibold text-brand-primary transition-colors hover:bg-brand-100"
                            >
                                <span class="inline-flex items-center rounded-full bg-brand-primary px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">Meeting</span>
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
