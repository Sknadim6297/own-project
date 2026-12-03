# Phase 22 — admin dashboard

Date: 3 December 2026.

## Requirement

Excel row 46: “admin dashboard”. Row 50, “tools admin”, is included because it is the admin tools registry.

## What was already working

Sidebar modules, customer management, booking list counters (all 0 in the local database), notifications, and the tools registry. The dashboard route itself only rendered a welcome message and reschedule notifications.

## What changed

`OperationalDashboard::adminCards()` now supplies the dashboard. Each card is a link:

- Customers, professionals, approved (`status = accepted`), pending approvals, active, inactive.
- Bookings (one row each, including series), series bookings (`timedates` > 1).
- Upcoming, completed, and cancelled sessions.
- Additional-service requests.
- Captured revenue from paid bookings only, formatted in rupees.
- Events, tools, and services.

Welcome subtitle colour is `#5c5c66` on white. The heading uses `clamp(28px, 4vw, 42px)` and wraps.

## Live check

Logged in as the isolated super admin. Displayed values matched the database: 4 customers, 21 professionals (all accepted and active), 0 bookings, sessions, additional services, events, and revenue, 23 tools, 9 services.

`/admin/manage-customer` loaded search, date filters, export, and per-row view. Delete and email were not submitted.

`/admin/tools` loaded 23 tools, page size 12, category and status filters, View/Edit, Disable, and pagination. A tool was not disabled or saved, so that write path was not exercised.

Screenshots: `docs/phase-22-dashboard-screenshots/admin-dashboard.png`, `admin-dashboard-360.png`, `admin-dashboard-390.png`, `admin-dashboard-1280.png`, `admin-tools-360.png`.

The 360 screenshot taken before a fresh mobile load shows the desktop sidebar still open. After reload at 390px, `data-toggled` is `close` and the welcome heading is fully readable. Overflow was absent at 360, 390, 430, 768, 1024, 1280, and 1440.

## Populated verification

Isolated `PHASE22_QA_FIXTURE` bookings produced Admin cards: Bookings 5, Series 1, Upcoming sessions 5, Completed sessions 2, Cancelled sessions 0, Captured revenue ₹1,700.00, Tools 24. Pending ₹900 and failed ₹800 were excluded. Screenshot: `admin-dashboard-populated.png`.

Cancelled sessions stay 0 because MySQL `booking_timedates.status` only allows `pending` and `completed`.

## Tools Admin (Excel row 50)

Isolated tool `phase22-qa-dashboard-tool` (id 24):

1. Search `Phase22` returned the tool.
2. Edit saved name to “Phase22 QA Dashboard Tool Edited” and updated the description.
3. Disable set `status=inactive`, `canLaunch=false`, excluded from `publiclyAvailable`.
4. Inactive filter listed the tool with Enable.
5. Re-enable restored `status=active`, `canLaunch=true`, and public availability.

Screenshots: `admin-tools-search-phase22.png`, `admin-tools-edited.png`, `admin-tools-disabled.png`, `admin-tools-reenabled.png`.

## Status

PASS for Excel rows 46 and 50, with the cancelled-session schema note on row 46. Workbook not marked.
