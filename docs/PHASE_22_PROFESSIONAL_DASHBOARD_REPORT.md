# Phase 22 — professional dashboard

Date: 3 December 2026.

## Requirement

Excel row 45: “professional dashboard”.

## Defect

Earnings used `where('paid_status', 'paid')`. Successful website and mobile Razorpay verification set `payment_status = paid` and leave `paid_status` unset, so captured bookings were omitted. The hint also compared that lifetime total with the previous month.

## Correction

The Blade now uses `OperationalDashboard::capturedAmount()` and `earningsChangePercent()`. The share remains `(100 - margin) / 100`. A null margin still falls back to 20. Pending work is labelled “Pending sessions” because the count is session rows, not booking rows.

No commission percentage, payout rule, or plan price was added.

## Live check

Signed in as `demo.expert.19@yuktione.demo` (Anjali Ghosh (Demo)).

- Total bookings 0.
- Earnings ₹0.00.
- Hint: “No captured earnings last month”.
- Active clients 0.
- Pending sessions 0.
- Main margin, service-request margin, and negotiation offset all 0.00%, which is the stored value on this account.

Profile setup still links to Other information. Quick links for bookings, billing, additional services, and plan were present. They were not used to change records.

Overflow was absent at 360, 390, 430, 768, 1024, 1280, and 1440. Screenshots: `professional-dashboard-1280.png`, `professional-dashboard-390.png`.

The calculation defect is covered by `Phase22DashboardStatsTest` on sqlite: pending and failed amounts excluded, legacy `paid_status` included, series counted once, month-over-month share calculated with a 20% margin.

## Populated verification

With fixtures on professional id 20: Total bookings 5, Your earnings ₹1,700.00, Active clients 1, Pending sessions 5, hint “650.0% up versus last month” ((1500−200)/200×100 with margin 0.00%). Screenshot: `professional-dashboard-populated.png`.

## Status

PASS for Excel row 45. Workbook not marked.
