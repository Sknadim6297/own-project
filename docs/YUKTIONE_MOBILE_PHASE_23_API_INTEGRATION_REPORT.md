# YuktiOne mobile — Phase 23 API integration

Date: 3 December 2026. The mobile app calls the same Laravel `/api/v1` group and the same database as the website. No separate mobile database and no mock booking, chat, MCQ, or additional-service store was added.

## Confirmed contracts reused

| Website rule | Mobile use |
| --- | --- |
| Server prices the consultation in `ExpertBookingCatalog` | Existing checkout and order calls. The app still does not send a client total. |
| Slot count must equal `rates.num_sessions` | Already enforced in `validatePicks` and in the booking screen. Covered again by `Phase23MobileApiTest`. |
| Cancel releases upcoming slots for the owning customer | Existing `POST /api/v1/bookings/{booking}/cancel`. |
| Reschedule moves the next upcoming timedate and increments `reschedule_count` | `POST /api/v1/bookings/{booking}/reschedule` calls `UpcomingAppointmentController::reschedule`. |
| Additional-service negotiation floor is the professional offset, default 10 percent, against the effective base price | `POST /additional-services/{id}/negotiate` calls the website method. |
| Payment order amount is the stored service price in paise, and success requires the Razorpay signature | `payment-order` and `payment-success` call the existing methods. A paid service returns HTTP 400 and is not charged again. |
| Chat sender is the authenticated participant. Blank text without a file is HTTP 422. Another customer is HTTP 403. | `GET` and `POST /api/v1/booking-chats/{booking}` call `BookingChatController`. |
| MCQ answer is stored once per user, question, and service | `POST /api/v1/bookings/{booking}/answers`. A second submit updates that row. Unknown question ids are skipped. Question text is the server text. |

## New or modified backend endpoints

New controller: `App\Http\Controllers\Api\V1\CustomerCareController`.

Modified:

- `MyBookingsController@index` — optional `booking_id`, meeting link, reschedule counts.
- `ExpertBookingController@savedAnswers` — `GET /api/v1/bookings/{booking}/saved-answers`.

No migration was added. No production credentials were changed. Razorpay signature and amount checks were not edited.

## Authorization

Every new route sits in the existing `auth:sanctum`, `api.token.user`, and `api.active.session` group. Guests receive HTTP 401. A customer token cannot read another customer's additional service (HTTP 404) or booking chat (HTTP 403). MCQ answers for another customer's booking return HTTP 404.

The first authorized chat open creates the same system welcome message the website creates when the chat is empty.

## Data shared with the website

A booking, chat message, MCQ answer, negotiation, or additional-service confirmation written through these endpoints is a normal Laravel row. The website session pages read those same tables. A row created on the website is returned by these Sanctum reads for that customer.

## Payment boundary

Additional-service checkout uses the existing Razorpay order and verify methods. The known test-key authentication failure still stops order creation. The mobile client shows that error. It does not set `payment_status` to paid by itself.

## Not exposed

Re-requested services, admin chat, invoice PDF generation, and meeting-link creation have no new API. Meeting links are only returned when a value is already stored.
