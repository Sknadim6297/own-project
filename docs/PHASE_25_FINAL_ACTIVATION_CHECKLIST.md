# Phase 25 — Final Payment Gateway Activation Checklist

**Project:** YuktiOne Laravel  
**Provider:** Razorpay (live + test)  
**Status:** **Deferred** — complete this checklist only after explicit client/ops approval to go live  
**Date prepared:** 2026-12-03

Use `{APP_URL}` as the canonical public HTTPS origin (scheme + host, no trailing path), e.g. `https://www.yuktione.in`.

---

## 0. Activation policy

- [ ] Written approval to enable **live** Razorpay keys on production  
- [ ] Razorpay **KYC / account activation** complete for live mode  
- [ ] Phase 25 code deployed to target environment (separate from this doc commit)  
- [ ] Database backup taken before migration and key switch  
- [ ] Rollback owner assigned for first 72 hours post-activation  

**Do not register production webhooks or paste live secrets until Section 2 passes on staging.**

---

## 1. Required environment variables

Set on the **server** `.env` only (never commit).

| Variable | Required | Purpose |
|---|---|---|
| `APP_URL` | **Yes** | Absolute links, webhook URL construction, mail |
| `APP_ENV` | **Yes** | `production` on live |
| `APP_DEBUG` | **Yes** | `false` on live |
| `RAZORPAY_KEY` | **Yes** | Public key (`rzp_live_*` for production) |
| `RAZORPAY_SECRET` | **Yes** | Server-only; Orders + Payment fetch |
| `RAZORPAY_WEBHOOK_SECRET` | **Yes** (for webhooks) | HMAC verification on `POST /webhooks/razorpay` |
| `CACHE_DRIVER` | **Recommended** | `redis` or `database` for locks/idempotency at scale |

After any env change:

```bash
php artisan config:clear
php artisan config:cache   # production only, after values verified
```

Reference: `.env.example` lines 95–103.

---

## 2. Staging / sandbox verification (must pass before live)

### 2.1 Keys

- [ ] Valid **test** `RAZORPAY_KEY` + `RAZORPAY_SECRET` (dashboard → API Keys → Test Mode)  
- [ ] `php artisan tinker` or checkout flow: order create returns order id (not 401)  

### 2.2 Flow smoke tests (test mode)

For each row, complete Checkout with Razorpay test card, then confirm DB status:

| # | Flow | Order route (relative to `{APP_URL}`) | Verify route | Expected DB status |
|---|---|---|---|---|
| S1 | Web consultation | `/user/booking/initiate-payment` | `/user/booking/verify-payment` | `bookings.payment_status=paid` |
| S2 | Mobile API | `POST /api/v1/bookings/order` | `POST /api/v1/bookings/verify` | Same |
| S3 | Event | `/user/booking/payment/init` | `/user/booking/payment/success` | Event booking paid/success |
| S4 | Additional service | `.../create-payment-order` | `.../payment-success` | `additional_services.payment_status=paid` |
| S5 | Professional plan | plan `process-purchase` | `razorpay-callback` | `professional_plan_purchases.payment_status=success` |
| S6 | Admin booking | admin `initiate-payment` | admin `verify-payment` | `bookings.payment_status=paid` |

### 2.3 Security negatives (staging)

- [ ] Tampered `total_amount` on session store → server rate wins (see Phase 25 test B1)  
- [ ] Invalid verify signature → **no** paid booking  
- [ ] Unsigned `POST /webhooks/razorpay` → **400**  

### 2.4 Webhook (test mode)

1. Expose staging `{APP_URL}` to Razorpay (public HTTPS or approved tunnel).  
2. Razorpay Dashboard → **Webhooks** (Test mode) → Add endpoint:

   **Webhook URL:** `{APP_URL}/webhooks/razorpay`

3. Enable events (minimum):
   - `payment.captured`
   - `payment.failed`
   - `order.paid`
   - (Optional) `refund.created` / `refund.processed` for logging

4. Copy **Webhook Secret** → staging `RAZORPAY_WEBHOOK_SECRET`.

- [ ] Send test webhook from dashboard → application returns **200**  
- [ ] Duplicate delivery → **200**, no double add-on/plan paid rows  
- [ ] Wrong secret → **400**  

**Note:** Consultation/event bookings still require verify callback; webhook confirms reconciliation for add-ons/plans and failure logs.

---

## 3. Production activation sequence (ordered)

Execute **in order** — do not skip.

| Step | Action | Owner |
|---|---|---|
| 1 | Confirm maintenance window / low-traffic period | Ops |
| 2 | Backup database and `storage/app/public` | Ops |
| 3 | Deploy approved release containing Phase 25 payment files | DevOps |
| 4 | Run migrations (includes `2026_05_03_120000_add_unique_gateway_payment_references.php`) | DevOps |
| 5 | If migration skips unique index, run reconciliation (Section 6) then re-run migration | DevOps |
| 6 | Set **live** `RAZORPAY_KEY` / `RAZORPAY_SECRET` on production `.env` | Ops |
| 7 | `php artisan config:clear` && `config:cache` on production | DevOps |
| 8 | Smoke test **one** low-value real order in **live** mode (internal account) | QA |
| 9 | Register **live** webhook URL `{APP_URL}/webhooks/razorpay` | Ops |
| 10 | Set production `RAZORPAY_WEBHOOK_SECRET` from live webhook; `config:cache` again | Ops |
| 11 | Trigger live test webhook; confirm 200 + logs | QA |
| 12 | Monitor logs 72h (Section 7) | Ops |

---

## 4. URL reference (callbacks vs webhooks)

| Type | URL | Method | CSRF |
|---|---|---|---|
| **Webhook (server)** | `{APP_URL}/webhooks/razorpay` | POST | Excluded |
| Web consultation verify | `{APP_URL}/user/booking/verify-payment` | POST | Required (session) |
| Web consultation failed | `{APP_URL}/customer/booking/payment-failed` | POST | Required |
| Mobile verify | `{APP_URL}/api/v1/bookings/verify` | POST | Bearer token |
| Mobile failed | `{APP_URL}/api/v1/bookings/payment-failed` | POST | Bearer token |
| Event success | `{APP_URL}/user/booking/payment/success` | POST | Required |
| Additional service success | `{APP_URL}/user/additional-services/{id}/payment-success` | POST | Required |
| Professional plan callback | `{APP_URL}/professional/plans/razorpay-callback` (route name `professional.plans.razorpay-callback`) | POST | Required |
| Admin verify | Admin prefix `verify-payment` (see `routes/admin.php`) | POST | Admin session |

Razorpay Checkout **return URL** is flow-specific (handled in views/controllers); payment proof remains server verify endpoints above.

**Stripe:** UI stub only — do not enable live Stripe without separate project phase.

---

## 5. Rollback & emergency disable

Use if fraud spike, mass 500s on verify, or wrong keys deployed.

### 5.1 Immediate payment stop (no code deploy)

1. In production `.env`, **clear** (empty string) `RAZORPAY_KEY`, `RAZORPAY_SECRET`, and `RAZORPAY_WEBHOOK_SECRET`.  
2. `php artisan config:clear` && `php artisan config:cache`.  
3. Controllers return safe “payment not configured” errors; Checkout cannot initialize.  
4. Communicate downtime on booking pages if needed.

### 5.2 Disable webhook endpoint only

Option A — Razorpay dashboard: disable or delete webhook endpoint.  
Option B — Application: remove route registration in `routes/web.php` (requires deploy) — prefer dashboard disable first.

### 5.3 Full application rollback

Follow `docs/PRODUCTION_ROLLBACK_PLAN.md`:

- Redeploy previous known-good commit  
- Restore DB backup **only** if migration caused data issues (unique index failure)  
- Keep cleared keys until root cause fixed  

### 5.4 Partial rollback (keys only)

Revert to previous valid key pair from secure vault; never commit old keys to git.

---

## 6. Reconciliation procedure

Run when:

- Customer charged in Razorpay but no booking/paid row  
- Webhook log: “captured payment without local order intent”  
- Duplicate `payment_id` prevented by unique index  
- Support ticket with `pay_*` id  

### 6.1 Identify payment

1. Razorpay Dashboard → Payments → search `payment_id` / `order_id`.  
2. Note amount (paise), currency, status, customer email, notes/metadata.

### 6.2 Match application

| Check | Table / location |
|---|---|
| Consultation | `bookings` where `payment_id` = `pay_*` |
| Event | `event_bookings.razorpay_payment_id` |
| Add-on | `additional_services.payment_id` |
| Plan | `professional_plan_purchases.payment_id` |
| Failures | `payment_failure_logs` |

### 6.3 Resolve

| Situation | Action |
|---|---|
| Captured + no row + **intent expired** | Manual booking/create row per ops policy; do not reuse payment_id on wrong user |
| Captured + pending row | Run verify endpoint **once** with valid signature from client receipt if available; else manual status update with audit log |
| Amount mismatch | **Do not** mark paid; refund via Razorpay dashboard (refund UX not in app) |
| Duplicate id in DB | Merge/cancel duplicate booking per business rules; fix data before unique index |

### 6.4 Duplicate `payment_id` cleanup (pre-migration)

```sql
-- Example: find duplicate booking payment ids (MySQL)
SELECT payment_id, COUNT(*) c FROM bookings
WHERE payment_id IS NOT NULL AND payment_id != ''
GROUP BY payment_id HAVING c > 1;
```

Resolve rows, then re-run migration path for unique indexes.

---

## 7. Post-activation monitoring (72 hours)

- [ ] Error rate on `/user/booking/verify-payment` and `/api/v1/bookings/verify`  
- [ ] Webhook 400/500 rate on `/webhooks/razorpay`  
- [ ] Log warnings: `Razorpay payment rejected`  
- [ ] Log errors: `amount mismatch`  
- [ ] Razorpay dashboard settlement view (no fake commission % in app logs)  

---

## 8. Explicit non-goals (remain open after activation)

- [ ] Refund workflow in application  
- [ ] Re-requested service payment routes  
- [ ] Removal of legacy `user.booking.store` unpaid path  
- [ ] PayPal or production Stripe  

---

## 9. Sign-off

| Role | Name | Date | Live activation approved? |
|---|---|---|---|
| Client product owner | | | |
| Engineering lead | | | |
| Ops / hosting | | | |

**Phase 25 default:** boxes unchecked; production payment **NO-GO** until Sections 2–3 complete.

---

*Companion: `PHASE_25_PAYMENT_GATEWAY_COMPLETE_REPORT.md`, `PHASE_25_PAYMENT_SECURITY_REPORT.md`, `PHASE_25_PAYMENT_GATEWAY_TEST_REPORT.md`.*