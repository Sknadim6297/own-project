# Phase 25 — Payment Flow Matrix (Razorpay)

**Project:** YuktiOne Laravel  
**Date:** 2026-12-03  
**Provider:** Razorpay only (`composer.json`: `razorpay/razorpay` ^2.9)

This matrix maps each payable flow to routes, controllers, server pricing source, verification steps, webhook behaviour, and persisted status fields. URLs below use `{APP_URL}` as the public origin (no trailing slash), e.g. `https://www.yuktione.in`.

---

## Legend

| Column | Meaning |
|---|---|
| **Order create** | Server calls Razorpay Orders API; stores order id + intent cache |
| **Verify** | Client posts `razorpay_order_id`, `razorpay_payment_id`, `razorpay_signature` |
| **Guard steps** | Signature → (optional) session/order match → intent recall → `assertCapturedAmount` → idempotency lock → DB update |

---

## 1. Customer web — expert consultation

| Field | Value |
|---|---|
| Session pricing | `POST {APP_URL}/user/booking/session-store` → `HomeController::storeInSession` (`user.booking.session.store`) |
| Price source | `Rate` row via `rate_id` + professional rates; **not** client `total_amount` |
| Checkout page | `GET {APP_URL}/user/booking` (authenticated customer) |
| Order create | `POST {APP_URL}/user/booking/initiate-payment` → `CustomerBookingController::initiatePayment` |
| Verify | `POST {APP_URL}/user/booking/verify-payment` → `CustomerBookingController::verifyPayment` |
| Payment failed | `POST {APP_URL}/customer/booking/payment-failed` → `CustomerBookingController::paymentFailed` |
| Order intent `source` | `web_consultation` (and related metadata: user, professional, rate, paise, GST) |
| DB | `bookings.payment_status` → `paid` / `failed`; `payment_id` = Razorpay payment id |
| Webhook | Logs capture; **does not** finalize consultation booking without verify callback |
| Mobile parity | See §2 |

**GST (observed local UAT):** Base from server rate (e.g. ₹499) → CGST/SGST 9% → total with GST on checkout.

---

## 2. Mobile API — expert consultation (WebView / native)

| Field | Value |
|---|---|
| Prefix | `/api/v1` (Sanctum-authenticated customer) |
| Checkout payload | `POST /api/v1/bookings/checkout` |
| Order create | `POST /api/v1/bookings/order` → `ExpertBookingController::order` |
| Verify | `POST /api/v1/bookings/verify` → `ExpertBookingController::verify` |
| Payment failed | `POST /api/v1/bookings/payment-failed` |
| Price source | Server catalog: `rate_id`, professional availability, session type |
| Guard | Shared `RazorpayPaymentGuard` + cache order key + verify locks |
| DB | Same `bookings` table and `payment_status` values |
| Webhook | Same reconciliation policy as web consultation |

**Compatibility:** Paths and request field names preserved; verify may fail if captured amount ≠ server paise.

---

## 3. Customer web — programme / event booking

| Field | Value |
|---|---|
| Init payment | `POST {APP_URL}/user/booking/payment/init` → `Customer\BookingController::initPayment` (`user.booking.payment.init`) |
| Success verify | `POST {APP_URL}/user/booking/payment/success` → `BookingController::paymentSuccess` (`user.booking.payment.success`) |
| Failed | `POST {APP_URL}/user/booking/payment/failed` → `BookingController::paymentFailed` (`user.booking.payment.failed`) |
| Price source | `AllEvent.starting_fees` via `config('services.razorpay')` (no client default ₹500) |
| Idempotency | Duplicate `razorpay_payment_id` rejected |
| DB | `event_bookings` — `razorpay_payment_id`, signature fields, payment outcome |
| Webhook | Logs; booking confirmation via success callback |

---

## 4. Customer web — additional services

| Field | Value |
|---|---|
| Order create | `POST {APP_URL}/user/additional-services/{id}/create-payment-order` → `AdditionalServiceController::createPaymentOrder` |
| Success | `POST .../payment-success` → `handlePaymentSuccess` |
| Failed | `POST .../payment-failed` → `handlePaymentFailure` |
| Price source | Service `final_price` on owned row |
| Intent `source` | `additional_service` + `additional_service_id`, `user_id`, `paise` |
| DB | `additional_services.payment_status`: pending → paid / failed; `payment_id` |
| Webhook | **Can** mark `paid` when intent exists and amount matches; idempotent |

---

## 5. Professional — subscription / plan purchase

| Field | Value |
|---|---|
| Purchase | `POST` professional plan `process-purchase` → `PlanController::processPurchase` |
| Razorpay UI | View `professional.plans.razorpay` when `payment_method=razorpay` |
| Stripe | **Stub only** — alternate branch in `processPurchase`; not a live gateway |
| Callback | `POST` `professional.plans.razorpay-callback` → `PlanController::razorpayCallback` |
| Intent `source` | `professional_plan` + `purchase_id`, paise |
| DB | `professional_plan_purchases.payment_status`: pending → success / failed |
| Webhook | Can mark `success` with intent + amount match |

---

## 6. Admin — assisted customer booking

| Field | Value |
|---|---|
| Order create | Admin route `initiate-payment` → `AdminBookingController::initiatePayment` |
| Verify | Admin route `verify-payment` → `AdminBookingController::verifyPayment` |
| Price source | Admin session / booking form server logic |
| Extra checks | Duplicate `payment_id`; session order id match; payment fetch amount check |
| DB | `bookings` with `payment_id` / `payment_status` |

---

## 7. Server webhook (all flows)

| Field | Value |
|---|---|
| URL | `POST {APP_URL}/webhooks/razorpay` |
| Auth | Header `X-Razorpay-Signature` = HMAC-SHA256(raw body, `RAZORPAY_WEBHOOK_SECRET`) |
| CSRF | Excluded (`VerifyCsrfToken`) |
| Throttle | `120,1` |
| Events handled | `payment.captured`, `order.paid`, `payment.failed`, `refund.*` (log only) |
| Idempotency | `event_id` cache + processing lock |

**Razorpay dashboard registration (deferred):** Set webhook URL to `{APP_URL}/webhooks/razorpay` only after activation checklist approval.

---

## 8. Non-integrated / residual paths

| Flow | Status |
|---|---|
| `POST` `user.booking.store` (`HomeController::store`) | Legacy unpaid path **still present** — not hardened in Phase 25 |
| Re-requested service customer payment | Email links reference URLs; **no** payment order/verify routes wired |
| Refunds | No application refund workflow |

---

## 9. Callback vs webhook matrix

| Flow | Client callback required? | Webhook can set paid? |
|---|---|---|
| Web consultation | **Yes** (slot/booking logic) | No (log only) |
| API consultation | **Yes** | No (log only) |
| Event booking | **Yes** | No (log only) |
| Additional service | Yes (primary) | Yes (reconciliation backup) |
| Professional plan | Yes (primary) | Yes (reconciliation backup) |
| Admin booking | **Yes** | No (log only) |

---

## 10. Order intent cache contract

Stored under `razorpay-order:{order_id}` for **120 minutes** (typical fields):

| Key | Purpose |
|---|---|
| `source` | Flow discriminator (`web_consultation`, `additional_service`, `professional_plan`, etc.) |
| `paise` | Expected order amount in paise (INR) |
| `user_id` | Ownership |
| `professional_id` | Where applicable |
| `additional_service_id` / `purchase_id` | Entity linkage |
| Other flow-specific keys | Passed through to failure logs |

Webhook and verify handlers both consult intent before applying paid status.

---

*Companion: `PHASE_25_PAYMENT_GATEWAY_COMPLETE_REPORT.md`, `PHASE_25_PAYMENT_SECURITY_REPORT.md`.*