<section class="ykb-card ykb-next" aria-labelledby="ykb-next-title">
    <h2 class="ykb-card__title" id="ykb-next-title"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Booking Already Completed</h2>
    <ul class="ykb-steps">
        <li><i class="fa-solid fa-ticket" aria-hidden="true"></i><span><strong>Booking #{{ $c['completed']['reference'] }} is confirmed</strong>You completed this booking with a later payment, so there is nothing more to pay here.</span></li>
        <li><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span><strong>This attempt stays in your history</strong>The status above describes this earlier checkout only. It was not charged.</span></li>
    </ul>
    <div class="ykb-actions">
        <a class="ykb-btn ykb-btn--primary" href="{{ $c['completed']['url'] }}">
            <i class="fa-regular fa-calendar-check" aria-hidden="true"></i> View Booking
        </a>
        <a class="ykb-btn ykb-btn--outline" href="{{ route('user.my-bookings') }}">
            <i class="fa-solid fa-list-check" aria-hidden="true"></i> View My Bookings
        </a>
    </div>
</section>
