# Phase 25 — Payment Gateway Hardening & Activation Readiness Report

**Project:** YuktiOne Laravel (website + mobile API)  
**Phase:** 25 — Payment gateway integration hardening (Razorpay)  
**Environment audited:** Local (`APP_URL` per clone; browser pass used authenticated customer demo account)  
**Date:** 2026-12-03  
**Provider scope:** **Razorpay only** (`razorpay/razorpay` ^2.9). Stripe appears only as a **UI stub** on professional plan purchase. **No PayPal.**

---

## Executive summary

| Area | Verdict |
|---|---|
| Local payment **infrastructure** (code, tests, server-side pricing) | **GO** — with note that live Razorpay **order create** is blocked locally by invalid/expired test API keys (HTTP 401) |
| Sandbox end-to-end card payment | **BLOCKED** (Razorpay `Authentication failed` on order create) |
| Production payment **activation** | **NO-GO** until sandbox verified, `RAZORPAY_WEBHOOK_SECRET` set, Razorpay KYC complete, and production keys issued |
| Excel Row 19 (“Payment gateway to be linked at last”) | **Partial / Blocked** — not marked fully completed |
| Git commit / push / deploy | **Not performed** (per Phase 25 instructions) |

Phase 25 did **not** invent new product flows. It hardened existing Razorpay checkout paths, added webhook authenticity and reconciliation hooks, enforced server-side amounts and idempotency, and documented activation/deferral. **Refunds remain unimplemented** (pre-existing blocker). **Re-requested services** remain without customer payment routes (pre-existing gap).

---

## 1. Client requirement (Excel Row 19)

| Field | Value |
|---|---|
| Row | **19** |
| Client text (confirmed brief) | “Payment gateway to be linked at last” |
| Interpretation | Gateway wiring is intentionally last; must be secure, verifiable, and production-ready before final green |
| Phase 25 outcome | **Partial** — integration code and security controls improved; **live sandbox payment and production activation deferred** |

---

## 2. Scope

### In scope

- Razorpay order create, Checkout callback (HMAC signature), and post-signature **amount/capture verification** via Razorpay API
- Shared `RazorpayPaymentGuard` for website, admin, and `/api/v1/bookings/*`
- Server-to-server webhook endpoint `POST /webhooks/razorpay` (CSRF excluded, HMAC with webhook secret)
- Order-intent cache (amount, source, entity IDs) for reconciliation
- Idempotency locks and duplicate `payment_id` checks across flows
- Migration for additive unique indexes on gateway payment references (where no duplicates exist)
- Automated security regression tests
- Browser verification of server-side pricing (tampered client amount rejected at session layer)
- Phase 25 documentation pack (this file + four companions)

### Out of scope (explicit)

- PayPal or full Stripe implementation
- Refund booking model / customer refund UX
- New routes for re-requested service customer payment
- Expanding legacy `user.booking.store` unpaid path (noted as residual risk only)
- Production Razorpay dashboard webhook registration (deferred until activation approval)
- Commission percentages or settlement splits (not present in codebase; not invented here)

---

## 3. Baseline audit (pre–Phase 25)

| Finding | Risk |
|---|---|
| Checkout + Razorpay signature verification existed for consultation (web + mobile API), events, additional services, professional plans, admin booking | Good baseline; insufficient alone |
| **No webhooks** | No server-to-server reconciliation; client callback only |
| Web consultation trusted client `total_amount` in session | Amount tampering |
| Events used client price / default ₹500 and `env()` instead of `config()` | Wrong price + config cache unsafe |
| Weak or missing idempotency on events, add-ons, admin, plans | Double booking / double capture risk |
| No Razorpay **payment fetch** after signature | Paid status without capture/amount proof |
| No `RAZORPAY_WEBHOOK_SECRET` | Webhooks could not be verified |

---

## 4. Implementation summary

### 4.1 Core service — `App\Services\Payments\RazorpayPaymentGuard`

Centralizes:

- API client from `config('services.razorpay.*')`
- `verifyCheckoutSignature()` (Razorpay SDK utility)
- `assertCapturedAmount()` — fetches payment, checks INR paise, `captured` or `authorized`
- `verifyWebhookSignature()` — HMAC-SHA256 of raw body with webhook secret
- Order intent: `rememberOrder` / `recallOrder` / `forgetOrder` (cache TTL 120 minutes)
- Webhook event idempotency: `claimEventOnce()`
- Safe rejection logging (`logRejected`) without signature/secret leakage

### 4.2 Webhook — `App\Http\Controllers\Webhooks\RazorpayWebhookController`

- Route: `POST /webhooks/razorpay` (`webhooks.razorpay`), `throttle:120,1`
- CSRF excluded in `VerifyCsrfToken::$except`
- Unsigned or invalid signature → **HTTP 400**
- Duplicate `event_id` → **HTTP 200** (no double apply)
- Handles `payment.captured`, `order.paid`, `payment.failed`, refund events (logged only; no refund model)
- **Additional services** and **professional plans**: webhook can mark paid from order intent + amount match
- **Consultation / event bookings**: webhook logs reconciliation; **authoritative confirmation remains authenticated verify callback** (slot/ownership checks)

### 4.3 Configuration

- `config/services.php`: `razorpay.key`, `razorpay.secret`, `razorpay.webhook_secret`
- `.env.example`: documents `RAZORPAY_KEY`, `RAZORPAY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` (no secrets in git)

### 4.4 Flow-specific hardening

| Area | Controller | Changes |
|---|---|---|
| Expert session → checkout | `Frontend\HomeController::storeInSession` | Server `Rate` pricing + `rate_id` in session; ignores tampered `total_amount` |
| Web consultation | `Customer\CustomerBookingController` | Recalculation, order intent, amount verify, locks, reduced secret logging |
| Events | `Customer\BookingController` | Price from `AllEvent.starting_fees`, `config()`, idempotency, amount verify |
| Additional services | `Customer\AdditionalServiceController` | Ownership, idempotency, amount, order intent |
| Professional plans | `Professional\PlanController` | Same pattern on Razorpay callback |
| Mobile API | `Api\V1\ExpertBookingController` | Shared guard, amount verify, order intent |
| Admin booking | `Admin\AdminBookingController` | Duplicate `payment_id` + amount check |

### 4.5 Frontend

- `resources/views/frontend/sections/expert-profile.blade.php` — `data-rate-id` on plan controls
- `resources/views/frontend/sections/professional-details.blade.php` — submits `rate_id` with session store

### 4.6 Database

- Migration `2026_05_03_120000_add_unique_gateway_payment_references.php` — additive unique indexes on `bookings.payment_id` and `event_bookings.razorpay_payment_id` when no duplicate values exist (skips index if duplicates present to preserve history)

---

## 5. Payment surfaces (provider matrix)

| Surface | Provider | Callback style | Webhook role |
|---|---|---|---|
| Customer web consultation | Razorpay | Browser POST verify | Reconciliation log; verify path authoritative |
| Mobile API `/api/v1/bookings/*` | Razorpay | App POST verify | Same |
| Event booking | Razorpay | Browser POST success | Same |
| Additional service | Razorpay | Browser POST success | Can mark paid if intent + amount match |
| Professional plan purchase | Razorpay (+ Stripe stub UI) | Browser POST callback | Can mark plan purchase success |
| Admin-assisted booking | Razorpay | Admin POST verify | Same as web consultation |

See companion: `docs/PHASE_25_PAYMENT_FLOW_MATRIX.md`.

---

## 6. API compatibility (mobile)

Existing authenticated routes unchanged in path and contract:

| Method | Path |
|---|---|
| POST | `/api/v1/bookings/checkout` |
| POST | `/api/v1/bookings/order` |
| POST | `/api/v1/bookings/verify` |
| POST | `/api/v1/bookings/payment-failed` |

**Additive behaviour only:** server may reject verify when Razorpay captured amount does not match server-computed paise (stricter security; clients still send same fields).

---

## 7. Status enums preserved

No new conflicting payment enums introduced:

| Entity | Values used |
|---|---|
| `bookings` | `payment_status`: pending / paid / failed |
| Event bookings | success / failed (payment fields on model) |
| Professional plan purchases | pending / success / failed |
| Additional services | pending / paid / failed |

---

## 8. Automated testing

| Suite | Result (2026-12-03 local run) |
|---|---|
| `Phase25PaymentGatewaySecurityTest` | **6 passed** — webhook HMAC, duplicate events, add-on idempotency, tampered session amount, invalid signature |
| `RazorpayConfigSafetyTest` | **3 passed** — config wiring, `.env.example` placeholders |
| `ExpertBookingSecurityTest` | **2 passed** (+ 1 deprecation notice from Maatwebsite Excel) — inactive expert, invalid signature |
| **Total** | **11 passed**, 1 deprecation |

Command used:

```bash
php artisan test --filter="Phase25PaymentGatewaySecurityTest|RazorpayConfigSafetyTest|ExpertBookingSecurityTest"
```

---

## 9. Browser verification (local)

| Step | Result |
|---|---|
| Login as `qa.customer.01@yuktione.demo` | OK |
| Expert details `/professionals/details/20` | OK |
| `POST` session store with tampered `total_amount=1` | Server priced **₹499** + GST; checkout displayed base **₹499**, CGST/SGST **₹44.91** each, total **₹588.82** |
| Checkout `/user/booking` | OK (pricing consistent) |
| Customer dashboard `/user/dashboard` | OK |
| `initiate-payment` (Razorpay order create) | **Failed** — Razorpay API **401 Authentication failed** (test keys present as `rzp_test_*` but not accepted by API) |
| Unsigned webhook via curl | **HTTP 400** (expected) |

**Screenshots:** `docs/phase-25-payment-gateway-screenshots/`  
- `01-expert-booking-1280.png`  
- `02-customer-checkout-1280.png`  
- `03-customer-dashboard-1280.png`  
(Responsive variants may be partial.)

**Not completed:** Real sandbox card payment (blocked by 401 on order create). `RAZORPAY_WEBHOOK_SECRET` not set in local `.env` (webhook tests use injected config).

---

## 10. Known residual risks & blockers

| Item | Status |
|---|---|
| Refunds | **Not implemented** — webhook logs `refund.*` only |
| Re-requested services customer payment | **Orphaned** — admin/email links exist; no wired payment routes in Phase 25 |
| Legacy `user.booking.store` unpaid path | **Still exists** — not expanded; avoid for new flows |
| Consultation booking via webhook alone | **By design** — does not create booking without verified callback |
| Duplicate historical `payment_id` rows | Migration **skips** unique index if duplicates exist — manual cleanup may be needed before index applies |
| Local Razorpay keys | **401** — refresh test keys from Razorpay dashboard before sandbox UAT |

---

## 11. File inventory

### New files

| Path |
|---|
| `app/Services/Payments/RazorpayPaymentGuard.php` |
| `app/Http/Controllers/Webhooks/RazorpayWebhookController.php` |
| `database/migrations/2026_05_03_120000_add_unique_gateway_payment_references.php` |
| `tests/Feature/Phase25PaymentGatewaySecurityTest.php` |
| `docs/PHASE_25_PAYMENT_GATEWAY_COMPLETE_REPORT.md` |
| `docs/PHASE_25_PAYMENT_FLOW_MATRIX.md` |
| `docs/PHASE_25_PAYMENT_SECURITY_REPORT.md` |
| `docs/PHASE_25_PAYMENT_GATEWAY_TEST_REPORT.md` |
| `docs/PHASE_25_FINAL_ACTIVATION_CHECKLIST.md` |
| `docs/phase-25-payment-gateway-screenshots/*` |

### Modified files (Phase 25)

| Path |
|---|
| `config/services.php` |
| `.env.example` |
| `app/Http/Middleware/VerifyCsrfToken.php` |
| `routes/web.php` |
| `app/Http/Controllers/Frontend/HomeController.php` |
| `app/Http/Controllers/Customer/CustomerBookingController.php` |
| `app/Http/Controllers/Customer/BookingController.php` |
| `app/Http/Controllers/Customer/AdditionalServiceController.php` |
| `app/Http/Controllers/Professional/PlanController.php` |
| `app/Http/Controllers/Api/V1/ExpertBookingController.php` |
| `app/Http/Controllers/Admin/AdminBookingController.php` |
| `resources/views/frontend/sections/expert-profile.blade.php` |
| `resources/views/frontend/sections/professional-details.blade.php` |

---

## 12. Related documentation

| Document | Purpose |
|---|---|
| `PHASE_25_PAYMENT_FLOW_MATRIX.md` | Per-flow routes, controllers, verify steps |
| `PHASE_25_PAYMENT_SECURITY_REPORT.md` | Threat model and controls |
| `PHASE_25_PAYMENT_GATEWAY_TEST_REPORT.md` | Test and browser evidence |
| `PHASE_25_FINAL_ACTIVATION_CHECKLIST.md` | Production activation sequence (deferred) |

---

## 13. Sign-off matrix

| Stakeholder action | Required for Row 19 green |
|---|---|
| Valid Razorpay **test** keys + successful sandbox payment | Yes |
| Webhook secret configured + signed test event | Yes |
| Razorpay **live** KYC + production keys | Yes (for go-live) |
| Business approval to register webhook URL on Razorpay dashboard | Yes |
| Deploy migration `2026_05_03_120000_*` on production DB | Yes |

**Phase 25 engineering sign-off:** Infrastructure **GO** locally; client Excel row **Partial / Blocked** until sandbox and production activation checklist complete.

---

*End of Phase 25 Payment Gateway Complete Report.*