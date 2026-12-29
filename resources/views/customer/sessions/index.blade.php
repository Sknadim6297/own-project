@extends('customer.layout.layout')

@section('title', 'My Sessions | Yuktione')

@section('styles')
    <link href="{{ asset('frontend/assets/css/yuktione-my-sessions.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-my-sessions.css')) }}" rel="stylesheet">
@endsection

@section('content')
<div class="ykms" id="ykms-app"
     data-list-url="{{ route('user.plan-purchases.index') }}"
     data-schedule-url="{{ url('/user/plan-purchases') }}"
     data-availability-url="{{ url('/api/v1/experts') }}"
     data-bookings-url="{{ route('user.my-bookings') }}"
     data-experts-url="{{ route('professionals') }}">
    <x-tazen-v2.panel.breadcrumbs :items="[
        ['label' => 'Dashboard', 'url' => route('user.dashboard')],
        ['label' => 'My Sessions'],
    ]" />

    <header class="ykms-head">
        <div>
            <p class="ykms-kicker">Consultations</p>
            <h1 class="ykms-title">My Sessions</h1>
            <p class="ykms-lead">Prepaid plans stay here. Book remaining sessions with the same expert and no extra payment. Single-session and older bookings stay in My Bookings.</p>
        </div>
        <div class="ykms-tabs" role="tablist" aria-label="Plan purchases">
            <button type="button" class="ykms-tab is-on" data-bucket="active" role="tab" aria-selected="true">Active</button>
            <button type="button" class="ykms-tab" data-bucket="past" role="tab" aria-selected="false">Past</button>
        </div>
    </header>

    <div id="ykms-banner" hidden></div>
    <div id="ykms-body" class="ykms-state" aria-live="polite">
        <h2>Loading your session plans</h2>
        <p>Checking prepaid purchases on your account.</p>
    </div>
</div>

<div class="ykms-mask" id="ykms-mask" hidden aria-hidden="true">
    <div class="ykms-modal" role="dialog" aria-modal="true" aria-labelledby="ykms-modal-title">
        <h2 id="ykms-modal-title">Book a remaining session</h2>
        <p class="ykms-meta" id="ykms-modal-lead">Choose a date and time. This session is already paid.</p>
        <div id="ykms-calendar"></div>
        <p class="ykms-error" id="ykms-modal-error" hidden></p>
        <div class="ykms-actions">
            <button type="button" class="ykms-btn" id="ykms-cancel">Cancel</button>
            <button type="button" class="ykms-btn ykms-btn--primary" id="ykms-confirm" disabled>Confirm session</button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
(function () {
    const root = document.getElementById('ykms-app');
    if (!root) return;

    const body = document.getElementById('ykms-body');
    const banner = document.getElementById('ykms-banner');
    const mask = document.getElementById('ykms-mask');
    const calendar = document.getElementById('ykms-calendar');
    const modalLead = document.getElementById('ykms-modal-lead');
    const modalError = document.getElementById('ykms-modal-error');
    const confirmBtn = document.getElementById('ykms-confirm');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let purchases = [];
    let bucket = 'active';
    let booking = null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (char) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char];
        });
    }

    function formatDate(value) {
        if (!value) return '—';
        const date = new Date(value + 'T00:00:00');
        if (Number.isNaN(date.getTime())) return value;
        return date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function initials(name) {
        return String(name || 'Y').split(/\s+/).slice(0, 2).map(function (part) { return part.charAt(0); }).join('').toUpperCase();
    }

    function showBanner(kind, text) {
        banner.hidden = false;
        banner.className = kind === 'success' ? 'ykms-success' : 'ykms-state';
        banner.innerHTML = '<p>' + escapeHtml(text) + '</p>';
    }

    function renderState(title, text, actions) {
        body.className = 'ykms-state';
        body.innerHTML = '<h2>' + escapeHtml(title) + '</h2><p>' + escapeHtml(text) + '</p>' + (actions || '');
    }

    function statusLabel(status) {
        return ({ booked: 'Booked', completed: 'Completed', cancelled: 'Cancelled', unscheduled: 'Unscheduled' })[status] || status;
    }

    function card(purchase) {
        const used = Number(purchase.sessions_used || 0);
        const total = Number(purchase.session_count || 0);
        const remaining = Number(purchase.remaining_sessions || 0);
        const width = total > 0 ? Math.min(100, Math.round((used / total) * 100)) : 0;
        const name = purchase.professional?.name || 'YuktiOne professional';
        const photo = purchase.professional?.photo_url;
        const photoHtml = photo
            ? '<img class="ykms-photo" src="' + escapeHtml(photo) + '" alt="">'
            : '<div class="ykms-photo" aria-hidden="true">' + escapeHtml(initials(name)) + '</div>';
        const rows = (purchase.sessions || []).map(function (session) {
            const when = [session.date ? formatDate(session.date) : null, session.time_slot].filter(Boolean).join(' · ');
            const action = session.can_book
                ? '<button type="button" class="ykms-book" data-book="' + purchase.id + '">Book Session</button>'
                : '<span class="ykms-status is-' + escapeHtml(session.status) + '">' + escapeHtml(statusLabel(session.status)) + '</span>';
            return '<div class="ykms-row"><span>Session ' + session.index + (when ? ' · ' + escapeHtml(when) : '') + '</span>' + action + '</div>';
        }).join('');
        const disabledNote = purchase.can_schedule
            ? ''
            : '<p class="ykms-note">' + (purchase.status === 'expired' ? 'This plan has expired. Remaining sessions cannot be booked.' : 'No remaining sessions can be booked on this plan.') + '</p>';

        return '<article class="ykms-card">' +
            '<div class="ykms-top">' + photoHtml +
            '<div class="ykms-who"><p class="ykms-plan">' + escapeHtml(purchase.plan_name || 'Session plan') + ' · ' + escapeHtml(name) + '</p>' +
            '<p class="ykms-meta">' + escapeHtml(purchase.validity_label || 'Plan validity') + '</p></div>' +
            '<span class="ykms-badge' + (purchase.bucket === 'past' ? ' is-past' : '') + '">' + escapeHtml(purchase.status || 'active') + '</span></div>' +
            '<dl class="ykms-facts">' +
            '<div class="ykms-fact"><dt>Purchased</dt><dd>' + escapeHtml(formatDate(purchase.purchased_at)) + '</dd></div>' +
            '<div class="ykms-fact"><dt>Valid from</dt><dd>' + escapeHtml(formatDate(purchase.valid_from)) + '</dd></div>' +
            '<div class="ykms-fact"><dt>Expires</dt><dd>' + escapeHtml(formatDate(purchase.valid_till)) + '</dd></div>' +
            '<div class="ykms-fact"><dt>Duration</dt><dd>' + escapeHtml(purchase.duration || '—') + '</dd></div>' +
            '</dl>' +
            '<div class="ykms-bar" aria-hidden="true"><i style="width:' + width + '%"></i></div>' +
            '<p class="ykms-progress">' + used + ' of ' + total + ' used · valid till ' + escapeHtml(formatDate(purchase.valid_till)) + '</p>' +
            '<div class="ykms-counts">' +
            '<span class="ykms-count">Booked ' + Number(purchase.sessions_booked || 0) + '</span>' +
            '<span class="ykms-count">Completed ' + Number(purchase.sessions_completed || 0) + '</span>' +
            '<span class="ykms-count">Remaining ' + remaining + '</span>' +
            '</div>' +
            '<div class="ykms-rows">' + rows + '</div>' +
            disabledNote +
            '</article>';
    }

    function renderList() {
        const items = purchases.filter(function (purchase) { return purchase.bucket === bucket; });
        if (!purchases.length) {
            renderState(
                'No session plans yet',
                'Prepaid monthly, quarterly and 6-month plans appear here after a successful purchase. Single-session bookings stay in My Bookings.',
                '<div class="ykms-actions"><a class="ykms-btn ykms-btn--primary" href="' + escapeHtml(root.dataset.expertsUrl) + '">Browse professionals</a><a class="ykms-btn" href="' + escapeHtml(root.dataset.bookingsUrl) + '">Open My Bookings</a></div>'
            );
            return;
        }
        if (!items.length) {
            renderState(
                bucket === 'active' ? 'No active plans' : 'No past plans',
                bucket === 'active' ? 'Expired purchases move to Past. Single-session bookings stay in My Bookings.' : 'Expired plans will appear here.',
                '<div class="ykms-actions"><a class="ykms-btn" href="' + escapeHtml(root.dataset.bookingsUrl) + '">Open My Bookings</a></div>'
            );
            return;
        }
        body.className = 'ykms-grid';
        body.innerHTML = items.map(card).join('');
    }

    async function loadPurchases() {
        renderState('Loading your session plans', 'Checking prepaid purchases on your account.');
        try {
            const response = await fetch(root.dataset.listUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (response.status === 401 || response.status === 419) {
                window.location.href = @json(route('login'));
                return;
            }
            const data = await response.json();
            if (!response.ok || data.status !== 'success') {
                throw new Error(data.message || 'Session plans could not be loaded.');
            }
            purchases = Array.isArray(data.purchases) ? data.purchases : [];
            renderList();
        } catch (error) {
            renderState('Could not load My Sessions', error.message || 'Please try again.', '<div class="ykms-actions"><button type="button" class="ykms-btn ykms-btn--primary" id="ykms-retry">Try again</button><a class="ykms-btn" href="' + escapeHtml(root.dataset.bookingsUrl) + '">Open My Bookings</a></div>');
        }
    }

    function closeModal() {
        mask.classList.remove('is-on');
        mask.hidden = true;
        mask.setAttribute('aria-hidden', 'true');
        booking = null;
        confirmBtn.disabled = true;
        modalError.hidden = true;
    }

    function renderCalendar() {
        if (!booking) return;
        const dates = booking.dates || [];
        if (!dates.length) {
            calendar.innerHTML = '<p class="ykms-note">No open times are available for this expert before the plan expires.</p>';
            return;
        }
        const days = dates.map(function (day) {
            return '<button type="button" class="ykms-day' + (day.date === booking.date ? ' is-on' : '') + '" data-date="' + escapeHtml(day.date) + '">' + escapeHtml(formatDate(day.date)) + '</button>';
        }).join('');
        const selected = dates.find(function (day) { return day.date === booking.date; });
        const slots = (selected?.slots || []).map(function (slot) {
            return '<button type="button" class="ykms-slot' + (slot.value === booking.slot ? ' is-on' : '') + '" data-slot="' + escapeHtml(slot.value) + '"' + (slot.booked ? ' disabled' : '') + '>' + escapeHtml(slot.label || slot.value) + (slot.booked ? ' · Booked' : '') + '</button>';
        }).join('');
        calendar.innerHTML = '<p class="ykms-meta">All times IST</p><div class="ykms-days">' + days + '</div><div class="ykms-slots">' + (slots || '<p class="ykms-note">Pick a date to see times.</p>') + '</div>';
        confirmBtn.disabled = !(booking.date && booking.slot);
    }

    async function openBooking(purchaseId) {
        const purchase = purchases.find(function (item) { return Number(item.id) === Number(purchaseId); });
        if (!purchase || !purchase.can_schedule) return;
        booking = { purchase: purchase, dates: [], date: null, slot: null };
        mask.hidden = false;
        mask.setAttribute('aria-hidden', 'false');
        mask.classList.add('is-on');
        modalLead.textContent = (purchase.plan_name || 'Plan') + ' with ' + (purchase.professional?.name || 'your expert') + '. No additional payment is due.';
        calendar.innerHTML = '<p class="ykms-note">Loading this expert’s calendar…</p>';
        confirmBtn.disabled = true;
        modalError.hidden = true;
        try {
            const response = await fetch(root.dataset.availabilityUrl + '/' + purchase.professional.id + '/availability', { headers: { 'Accept': 'application/json' } });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') {
                throw new Error(data.message || 'Availability could not be loaded.');
            }
            const validTill = purchase.valid_till;
            booking.dates = (data.dates || []).filter(function (day) {
                return (!validTill || day.date <= validTill) && (day.slots || []).some(function (slot) { return !slot.booked; });
            });
            renderCalendar();
        } catch (error) {
            calendar.innerHTML = '';
            modalError.hidden = false;
            modalError.textContent = error.message || 'Availability could not be loaded.';
        }
    }

    async function confirmBooking() {
        if (!booking?.date || !booking?.slot) return;
        confirmBtn.disabled = true;
        modalError.hidden = true;
        try {
            const response = await fetch(root.dataset.scheduleUrl + '/' + booking.purchase.id + '/sessions', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ date: booking.date, time_slot: booking.slot })
            });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') {
                throw new Error(data.message || 'This session could not be booked.');
            }
            closeModal();
            showBanner('success', data.message || 'Session booked from your prepaid plan. No additional payment is due.');
            await loadPurchases();
        } catch (error) {
            modalError.hidden = false;
            modalError.textContent = error.message || 'This session could not be booked.';
            confirmBtn.disabled = false;
        }
    }

    root.addEventListener('click', function (event) {
        const tab = event.target.closest('[data-bucket]');
        if (tab) {
            bucket = tab.getAttribute('data-bucket');
            root.querySelectorAll('[data-bucket]').forEach(function (button) {
                const on = button === tab;
                button.classList.toggle('is-on', on);
                button.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            renderList();
            return;
        }
        const book = event.target.closest('[data-book]');
        if (book) openBooking(book.getAttribute('data-book'));
        if (event.target.id === 'ykms-retry') loadPurchases();
    });

    calendar.addEventListener('click', function (event) {
        const day = event.target.closest('[data-date]');
        if (day && booking) {
            booking.date = day.getAttribute('data-date');
            booking.slot = null;
            renderCalendar();
            return;
        }
        const slot = event.target.closest('[data-slot]');
        if (slot && booking && !slot.disabled) {
            booking.slot = slot.getAttribute('data-slot');
            renderCalendar();
        }
    });

    document.getElementById('ykms-cancel').addEventListener('click', closeModal);
    confirmBtn.addEventListener('click', confirmBooking);
    mask.addEventListener('click', function (event) { if (event.target === mask) closeModal(); });

    loadPurchases();
})();
</script>
@endsection
