# Phase 25 — Payment Security Report (Razorpay)

**Project:** YuktiOne Laravel  
**Date:** 2026-12-03  
**Scope:** Razorpay checkout, verify callbacks, webhooks, mobile API booking pay flow  
**Out of scope:** PCI SAQ-D full assessment, Razorpay KYC, penetration test contract

---

## 1. Security objectives

1. **Never treat browser success alone as payment proof** — require Razorpay signature verification and, where configured, payment fetch amount/capture checks.
2. **Never trust client-submitted payable amounts** for consultation, events, add-ons, or plans.
3. **Prevent duplicate application of the same `payment_id`.**
4. **Reject unsigned or replayed webhooks.**
5. **Keep secrets server-side** — key/secret/webhook secret not in client bundles beyond public `RAZORPAY_KEY`.

---

## 2. Threat model (summary)

| Threat | Pre–Phase 25 exposure | Phase 25 control |
|---|---|---|
| Tampered `total_amount` / price in POST body | High (web consultation, events) | Server rate / `starting_fees` / owned row price; session stores `rate_id` |
| Forged payment callback without Razorpay signature | Medium (signature existed) | Centralized `verifyCheckoutSignature`; invalid → no paid booking |
| Signature valid but wrong amount captured | High | `assertCapturedAmount` via Razorpay Payments API |
| Double submit same payment id | Medium | DB lookup + cache locks + unique indexes (when no dup rows) |
| Webhook spoofing | High (no endpoint) | `POST /webhooks/razorpay` + HMAC; 400 if invalid |
| Webhook replay | N/A | `claimEventOnce` on `event_id` |
| Race on concurrent verify | Medium | Per-order `Cache::lock` keys per flow |
| Secret leakage in logs | Medium | Reduced logging; guard strips signature fields in `logRejected` |
| CSRF on webhook | N/A | Route in `VerifyCsrfToken::$except` (external caller only) |
| Mobile API amount bypass | Medium | Same guard on `/api/v1/bookings/verify` |

---

## 3. Controls by layer

### 3.1 Configuration

| Control | Implementation |
|---|---|
| Named env keys | `RAZORPAY_KEY`, `RAZORPAY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` → `config/services.php` |
| No secrets in repo | `.env.example` placeholders only; `RazorpayConfigSafetyTest` |
| Public vs secret | Only **key** returned to authenticated clients for Checkout; secret never exposed |
| Webhook secret empty until activation | `verifyWebhookSignature` returns false → 400 |

### 3.2 Authentication & authorization

| Surface | Requirement |
|---|---|
| Customer web pay routes | `auth:user` middleware groups |
| Mobile bookings pay | Sanctum token + active session middleware (existing) |
| Professional plan pay | Professional auth |
| Admin booking pay | Admin auth |
| Webhook | **No session** — HMAC only |

### 3.3 Integrity — checkout verify pipeline

Typical order for consultation (web/API) and similar flows:

1. Validate required Razorpay fields present.
2. `RazorpayPaymentGuard::verifyCheckoutSignature()`.
3. Optional: session or cache order id must match request order id.
4. `recallOrder(order_id)` — if missing, reject or fail safe.
5. `assertCapturedAmount(payment_id, expected_paise)` when Razorpay API reachable.
6. Reject if `payment_id` already linked to a paid entity (user-scoped where applicable).
7. Acquire short-lived cache lock per order id.
8. Create/update booking inside transaction; set `payment_status` paid.
9. `forgetOrder(order_id)`.

**Events / add-ons / plans:** Same guard steps with flow-specific ownership checks (`user_id`, purchase row).

### 3.4 Webhook pipeline

1. Raw body preserved (`$request->getContent()`).
2. Compare `X-Razorpay-Signature` to HMAC-SHA256(body, webhook secret) via `hash_equals`.
3. Parse JSON; reject malformed → 400.
4. Idempotent event id → duplicate returns 200 without side effects.
5. Processing lock (cache lock or soft fallback).
6. For `payment.captured` / `order.paid`:
   - Skip if `payment_id` already on any known table.
   - Require order intent in cache; optional amount equality.
   - **Additional service / plan:** transactional update with `lockForUpdate`.
   - **Consultation / event:** info log only (callback owns business rules).

### 3.5 Database

| Control | Migration |
|---|---|
| Unique `bookings.payment_id` | `2026_05_03_120000_add_unique_gateway_payment_references.php` (conditional) |
| Unique `event_bookings.razorpay_payment_id` | Same migration (conditional) |

If duplicate legacy rows exist, index creation is **skipped** — ops must reconcile before index applies.

---

## 4. Data handling

| Data | Storage | Notes |
|---|---|---|
| Razorpay payment id | `bookings.payment_id`, event/add-on/plan fields | Gateway reference |
| Signatures | Event model may store signature on success | Not secrets |
| Failure context | `payment_failure_logs` | Webhook `payment.failed` + client failures |
| Order intent | Cache only (ephemeral) | Not long-term PII store |

**PCI note:** Card data stays in Razorpay Checkout; application does not store PAN/CVV.

---

## 5. Residual risks (accepted or deferred)

| Risk | Severity | Mitigation status |
|---|---|---|
| Legacy `user.booking.store` without Razorpay | Medium | Documented; not removed in Phase 25 |
| Consultation paid only via user callback (webhook cannot complete booking) | Low (by design) | Support may see “captured without booking” logs if callback fails — needs ops playbook (checklist) |
| Webhook secret missing in production | High until set | NO-GO for activation |
| Invalid/expired API keys | High for ops | 401 on order create; rotate keys |
| Refunds not implemented | Medium business | Webhook logs only |
| File cache driver without atomic locks | Low local | Webhook soft-lock fallback |
| Re-requested services payment gap | Medium product | No routes |

---

## 6. CSRF and rate limiting

| Route | CSRF | Throttle |
|---|---|---|
| Customer/admin/professional verify POST | Protected | Existing route groups |
| `POST /webhooks/razorpay` | **Excluded** | `throttle:120,1` |

---

## 7. Logging & monitoring recommendations (production)

| Event | Suggested action |
|---|---|
| `Razorpay payment rejected` warnings | Alert if spike (attack or misconfig) |
| `invalid or missing signature` webhook | Alert |
| `amount mismatch` webhook | **Critical** — investigate fraud or pricing bug |
| `captured payment without local order intent` | Support queue — reconcile with Razorpay dashboard |
| Razorpay 401 on order create | Key rotation / env mismatch |

Do not log full `razorpay_signature` or webhook secrets.

---

## 8. Test evidence mapping

| Control | Test |
|---|---|
| Webhook HMAC required | `Phase25PaymentGatewaySecurityTest::test_unsigned_webhook_is_rejected` |
| Valid webhook + duplicate event | `test_valid_webhook_signature_is_accepted_and_duplicate_event_is_ignored` |
| Webhook idempotent paid add-on | `test_webhook_marks_additional_service_paid_idempotently_from_intent` |
| Server rate vs tampered amount | `test_store_in_session_uses_server_rate_not_client_amount` |
| Invalid signature no booking | `test_invalid_signature_does_not_create_web_booking` |
| Config wiring | `RazorpayConfigSafetyTest` |
| API invalid signature | `ExpertBookingSecurityTest::test_invalid_payment_signature_is_rejected` |

---

## 9. Verdict

| Audience | Verdict |
|---|---|
| Engineering (local codebase) | **GO** — defense-in-depth for Razorpay flows materially improved |
| Production go-live | **NO-GO** until webhook secret, valid keys, sandbox UAT, and activation checklist |
| Excel Row 19 | **Partial** — security groundwork done; live gateway proof pending |

---

*Companion: `PHASE_25_PAYMENT_FLOW_MATRIX.md`, `PHASE_25_FINAL_ACTIVATION_CHECKLIST.md`.*