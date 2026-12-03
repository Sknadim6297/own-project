# Phase 23 — Booking and series booking

## Booking journey

Browser path, QA Customer, local `http://127.0.0.1:8001`:

1. `/professionals/details/20` — Anjali Ghosh (Demo).
2. Plan button “Single session ₹499” sets plan `single_session`.
3. Calendar day 4 December 2026 (enabled date).
4. Slot 09:00 AM to 10:00 AM.
5. Continue Booking stored the session and opened `/user/booking`.
6. Summary: 04 Dec 2026 · 09:00 AM – 10:00 AM, service Investments, plan Single Session, professional Anjali Ghosh (Demo).
7. Amounts on the page: base ₹499.00, CGST 9% ₹44.91, SGST 9% ₹44.91, IGST ₹0.00, total ₹588.82.
8. Book Now reached Razorpay order create. Log: Authentication failed (HTTP 401). Checkout stayed unpaid. My Bookings was still empty before this attempt, and no paid row was written to force the test.

Past dates stay disabled by Flatpickr `minDate: today`. Booked slots are still marked in the existing calendar script. Conflict blocking is covered by `BookingSlotConflictAndCancelTest` (pending slot blocks a new booking; cancelled status releases the slot; a customer cannot cancel someone else’s booking).

Professional and admin screens for this appointment were not opened, because no confirmed booking exists.

## Series booking

Series is not a separate product. It is `rates.num_sessions` plus one time per date on the same booking.

Defect: the web session store accepted any non-empty date list for a multi-session rate. A 4-session rate could be saved with one slot.

Fix: after the rate is resolved on the server, the number of selected dates must equal `num_sessions`, and the dates must be unique. The client `total_amount` is still ignored.

`Phase23SeriesSessionCountTest` posts one slot against a 4-session rate and expects HTTP 422 and an empty session.

The demo expert in the browser has only the 1-session plan, so the multi-date calendar path was not clicked. No discount, expiry, or cancellation policy was added.

Unsupported until a client rule exists: partial series cancellation, rescheduling one session inside a series, and what to do with the other sessions if payment fails after some rows are inserted. Current web confirmation still depends on the Phase 25 payment callback, which cannot complete while Razorpay returns 401.

## Status lifecycle

Existing names were not renamed. Automated coverage still checks pending slot blocking and both `canceled` and `cancelled` release behaviour. Accept, reject, reschedule, and complete were not clicked in the professional or admin UI in this pass.
