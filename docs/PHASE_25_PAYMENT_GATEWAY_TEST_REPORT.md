# Phase 25 — Payment Gateway Test Report

**Project:** YuktiOne Laravel  
**Date:** 2026-12-03  
**Environment:** Local development (Windows / XAMPP stack)  
**Provider:** Razorpay test mode intended (`rzp_test_*` in local `.env`)

---

## 1. Test objectives

1. Confirm payment **security regressions** are covered by automated tests.
2. Confirm **server-side pricing** resists tampered client amounts in browser.
3. Attempt **sandbox order create** and document actual outcome (no fabricated success).
4. Confirm **webhook rejection** behaviour for unsigned payloads.

---

## 2. Automated test execution

**Command:**

```powershell
cd c:\xampp\htdocs\dashboard\Practice-project\own-project
php artisan test --filter="Phase25PaymentGatewaySecurityTest|RazorpayConfigSafetyTest|ExpertBookingSecurityTest"
```

**Run date:** 2026-12-03  

| Suite | Tests | Passed | Failed | Notes |
|---|---:|---:|---:|---|
| `Phase25PaymentGatewaySecurityTest` | 6 | 6 | 0 | In-memory schema; dummy Razorpay config |
| `RazorpayConfigSafetyTest` | 3 | 3 | 0 | |
| `ExpertBookingSecurityTest` | 3 | 2 | 0 | 1 PHPUnit **deprecation** (Maatwebsite Excel helper) |
| **Total** | 12 | **11** | 0 | 1 deprecation, not a failure |

### 2.1 Phase25PaymentGatewaySecurityTest — cases

| Test method | Asserts |
|---|---|
| `test_env_example_documents_razorpay_webhook_secret_placeholder` | `.env.example` contains `RAZORPAY_WEBHOOK_SECRET=`; config key exists |
| `test_unsigned_webhook_is_rejected` | `POST /webhooks/razorpay` without signature → **400**; zero bookings |
| `test_valid_webhook_signature_is_accepted_and_duplicate_event_is_ignored` | Signed payload → 200; duplicate → 200; no orphan booking |
| `test_webhook_marks_additional_service_paid_idempotently_from_intent` | Intent + capture → `paid`; replay → single row |
| `test_store_in_session_uses_server_rate_not_client_amount` | `total_amount=1` tamper → session `total_amount` **499** + `rate_id` |
| `test_invalid_signature_does_not_create_web_booking` | Bad signature on verify → 422/500; **0** bookings |

### 2.2 RazorpayConfigSafetyTest — cases

| Test method | Asserts |
|---|---|
| `test_razorpay_config_keys_are_wired_from_named_env_variables` | `key` / `secret` in config |
| `test_env_example_documents_razorpay_placeholders_without_secrets` | Placeholders documented |
| `test_missing_razorpay_secret_is_not_present_in_config_when_empty` | Empty env → empty config strings |

### 2.3 ExpertBookingSecurityTest — relevant cases

| Test method | Asserts |
|---|---|
| `test_invalid_payment_signature_is_rejected` | API verify with bad signature does not create paid booking |
| `test_inactive_expert_cannot_be_booked` | Catalog guard |

---

## 3. Manual / browser testing

### 3.1 Preconditions

| Item | State |
|---|---|
| Customer account | `qa.customer.01@yuktione.demo` (logged in) |
| Expert profile tested | Professional id **20**, `/professionals/details/20` |
| `RAZORPAY_KEY` local | Present (`rzp_test_*` pattern) |
| `RAZORPAY_SECRET` local | Present |
| `RAZORPAY_WEBHOOK_SECRET` local | **Not set** (webhook UAT used PHPUnit/curl only) |

### 3.2 Test cases

| ID | Scenario | Steps | Expected | **Actual** | Pass? |
|---|---|---|---|---|---|
| B1 | Tampered session amount | Session store with `total_amount=1`, valid `rate_id` | Server uses rate **₹499** + GST | Checkout showed ₹499 / ₹44.91 / ₹44.91 / **₹588.82** | **Yes** |
| B2 | Checkout render | Navigate `/user/booking` after B1 | Totals match GST breakdown | Consistent with B1 | **Yes** |
| B3 | Dashboard access | `/user/dashboard` | Authenticated dashboard loads | OK | **Yes** |
| B4 | Razorpay order create | `initiate-payment` on checkout | Order id returned; Checkout opens | **Razorpay 401 Authentication failed** | **No** (blocked) |
| B5 | Sandbox card payment | Complete Razorpay test card flow | Captured payment + verify creates booking | **Not executed** (blocked by B4) | **N/A** |
| B6 | Unsigned webhook | `curl -X POST {APP_URL}/webhooks/razorpay` with JSON body, no signature | HTTP **400** | **400** `Invalid signature` | **Yes** |

### 3.3 Screenshots

Directory: `docs/phase-25-payment-gateway-screenshots/`

| File | Description |
|---|---|
| `01-expert-booking-1280.png` | Expert booking / professional details context |
| `02-customer-checkout-1280.png` | Checkout totals after tamper resistance |
| `03-customer-dashboard-1280.png` | Customer dashboard post-flow |

Responsive-width captures may be partial for this pass.

### 3.4 curl webhook sample (unsigned)

Replace host with local `APP_URL`:

```bash
curl -s -o /dev/null -w "%{http_code}" -X POST "http://localhost/webhooks/razorpay" \
  -H "Content-Type: application/json" \
  -d "{\"event\":\"payment.captured\",\"payload\":{}}"
```

Observed: **400**

Signed webhook UAT is covered by PHPUnit with `whsec_test_dummy` injected in test config (not local `.env`).

---

## 4. Negative results (explicit)

| Attempt | Outcome | Interpretation |
|---|---|---|
| Razorpay Orders API via `initiate-payment` | HTTP **401** Authentication failed | Test key/secret pair invalid, expired, or mismatched dashboard account |
| End-to-end card capture | Not run | Blocked by order create failure |
| Production webhook registration | Not performed | Deferred per activation policy |
| Local `.env` modification for webhook secret | **Not performed** in Phase 25 doc pass | Use activation checklist on approved environment |

**No sandbox payment success is claimed in this report.**

---

## 5. Regression scope not re-run

| Area | Note |
|---|---|
| Full application regression | See `YUKTIONE_FULL_REGRESSION_TEST_REPORT.md` |
| Professional onboarding pay | Not browser-walked this pass |
| Admin booking pay | Covered by controller changes + partial patterns in tests only |
| Event booking browser E2E | Automated guard patterns; no live card test |
| Mobile app on device | API contracts unchanged; no device test this pass |

---

## 6. Traceability to Excel Row 19

| Requirement | Test evidence |
|---|---|
| Gateway linked | Code + config present; **live link unproven** (401) |
| Safe pricing | B1 + `test_store_in_session_uses_server_rate_not_client_amount` |
| Server verification | Phase25 + ExpertBooking security tests |
| Webhook readiness | Unsigned rejection + signed unit tests; dashboard registration **pending** |

**Row 19 status:** **Partial / Blocked** — cannot mark fully green without successful sandbox capture.

---

## 7. Recommendations before next test pass

1. Regenerate **Razorpay test API key + secret** from dashboard; update non-committed `.env`; `php artisan config:clear`.
2. Set `RAZORPAY_WEBHOOK_SECRET` from a **test mode webhook** in Razorpay dashboard pointing to a tunnel URL or staging `{APP_URL}/webhooks/razorpay`.
3. Re-run B4–B5 with official test cards (Razorpay docs).
4. Run migration on target DB if not applied: `php artisan migrate --path=database/migrations/2026_05_03_120000_add_unique_gateway_payment_references.php`.
5. After one successful pay, verify `payment_failure_logs` empty and booking row `payment_status=paid`.

---

## 8. Verdict

| Class | Result |
|---|---|
| Automated security tests | **PASS** |
| Browser pricing integrity | **PASS** |
| Sandbox payment E2E | **BLOCKED** (401) |
| Production activation | **Not tested** |

---

*Companion: `PHASE_25_PAYMENT_GATEWAY_COMPLETE_REPORT.md`, `PHASE_25_FINAL_ACTIVATION_CHECKLIST.md`.*