# Phase 22 — customer dashboard

Date: 3 December 2026.

## Requirement

Excel row 44: “CUstomer dashboard”.

## What was already working

The authenticated customer dashboard already showed profile completion, upcoming consultations, saved tools, booking activity, billing, messages, referrals, and account links. Empty states were already present. Counts are computed for the signed-in user.

## What changed

Labels now say “Upcoming sessions” and “Total sessions”, with the hint “completed sessions”. The queries are unchanged. A series remains one booking; the cards count sessions and say so.

No placeholder counts were added. No other customer’s data is queried on this page.

## Live check

Signed in as `qa.customer.01@yuktione.demo`. An existing-session prompt was confirmed with “Continue here” before the dashboard opened.

- Upcoming sessions 0, none scheduled today.
- Total sessions 0, 0 completed.
- Profile completion 25%.
- Saved tools: “No recent tool activity”.
- Upcoming consultations: “No upcoming appointments”.
- Recent booking activity: “No booking activity yet”.
- Notifications: “You're all caught up”.

Navigation present: upcoming appointments, all appointments, my bookings, additional services, messages, refer and earn, billing, profile. Those destination pages were not each submitted.

Resource timing on this load listed no HTTP 400+ responses.

Overflow was absent at 360, 390, 430, 768, 1024, 1280, and 1440. Screenshots: `customer-dashboard.png`, `customer-dashboard-360.png`.

## Mobile

No customer API payload changed. Existing My Space and account screens were left as they are.

## Populated verification

QA customer dashboard after fixtures: Upcoming sessions 5, Total sessions 7 with 2 completed, upcoming list shows Anjali Ghosh (Demo) Phase22 QA Consultation, recent activity shows Paid, Pending, and Failed payment labels. Screenshot: `customer-dashboard-populated.png`.

## Status

PASS for Excel row 44. Workbook not marked.
