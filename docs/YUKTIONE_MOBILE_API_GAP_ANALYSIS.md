# Mobile API gap analysis

Scope: customer app against the Laravel API. Phase 25 and 24 were compared in code. Phase 23 is a gap list only.

## Phase 25 — payment

Mobile client (`src/services/api/booking.ts`):

- `POST /api/v1/bookings/checkout` with `professional_id`, `rate_id`, and slots. The response amounts are what the review screen shows.
- `POST /api/v1/bookings/order` with the same selection plus a 10-digit phone. The Razorpay key, amount, and order id come back from the server.
- `POST /api/v1/bookings/verify` sends only `razorpay_order_id`, `razorpay_payment_id`, and `razorpay_signature`.
- `POST /api/v1/bookings/payment-failed` reports a failed attempt.

Server (`ExpertBookingController::order` and `verify`):

- Price is computed from the rate. Paise are stored on the order intent.
- Verify checks the cached intent owner, the checkout signature, and the captured amount through `RazorpayPaymentGuard`.
- Duplicate `payment_id` for the same user returns the existing booking.

No client amount field is sent. No mobile change was required to keep Phase 25. No bypass was added.

Gap: order creation still depends on Razorpay credentials. The website log shows HTTP 401 Authentication failed for the test key. The mobile app will get HTTP 502 with “We couldn't start the payment” until those credentials work. Sandbox capture was not claimed.

The checkout UI uses `react-native-webview` only to host Razorpay’s script. That is the existing payment sheet, not a website clone.

## Phase 24 — branding

No API returns a brand name that the app must remap. `order.name` is set to `YuktiOne` in the mobile order response. App display name in `app.json` is YuktiOne. Package id is `com.yuktione.app`.

Developer comments in `src/constants/config.ts` and `.env.example` still pointed at a `tazen_web` folder. Those examples now use port `8001` on the current local server. Comments that name `tazen.css` or `tazen-v2` were left, matching the website rule for technical identifiers. The logo filename `Yuktione_logo.png` was left.

The local app `.env` API origin does not contain “tazen”. The value is not copied here.

## Phase 23 — gaps (not implemented in this pass)

| Website capability | Mobile API | Gap |
| --- | --- | --- |
| Consultation checkout and GST | `bookings/checkout`, `order`, `verify` | Present. Capture blocked by Razorpay 401 |
| Series session count | Checkout selection uses `num_sessions` | Website `storeInSession` now rejects a short date list. Mobile must still be checked on a multi-session rate. Not run |
| Cancel | `POST /bookings/{id}/cancel` | Present in the client. Not run on a device |
| Reschedule | Not found in the v1 booking routes read for this audit | Do not add a rule the website does not expose |
| MCQ after booking | `GET/POST /bookings/{id}/questions` and `answers` | Present. Website submit now ignores questions that are not on the service. Mobile should keep sending `mcq_id` and `answer` only |
| Additional services | No client module. Website URL constant only | Missing native flow |
| Re-requested services | No website route | Not applicable until the website routes exist |
| Booking chat | No `/api/v1` client found | Missing. Support chat is a website path (`/user/admin-chat`), not an app API |
| Meeting links | Not in Phase 23 website scope | Not applicable |

## Not changed

Endpoint URLs, methods, and JSON fields used by the app were not modified.
