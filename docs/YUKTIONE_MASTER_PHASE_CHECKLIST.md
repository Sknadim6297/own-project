# YuktiOne master phase checklist

Started: 2026-11-29. Updated after the final remediation. Local only. No commit, push, or deploy.

| Phase | Status | Notes |
|---|---|---|
| 1 Audit | Done | Workbook not found. Checklist used. |
| 2 Emergency Fund UI | Done | Formula unchanged. Form page returned HTTP 200. |
| 3 Purpose & Values | Done | Ranking step stays off. Browser did not replay logout/login for a saved result. |
| 4 Mindfulness | Done for the existing catalogue | 20 practices. Start, pause, resume, restart, Guided, Read all, and early end checked. Natural 00:00 not waited out. |
| 5 Water intake | Done | Goal history tested. Local migration applied. Logout/login kept the 250 ml entry. |
| 6 Header and categories | Done | Tools page and registry tests pass. Catalogue verified in the browser. |
| 7 SVG icons | Done | Career scale icon `angry` restored. Icon scan passes. |
| 8 Food catalogue | Blocked | Workbooks not on disk. Nothing imported. |
| 9 Client-dependent items | Open | Tasks 12, 55, 72, 75, 80. |
| 10 Regression | Done | Final suite 967 passed, 0 failed, 1 skipped, 12308 assertions, 94.57s. |
| 11 Browser QA | Partial | Customer login, tools, water, mindfulness, experts, emergency-fund form, forgot-password page. Professional, booking, payment, and admin not walked. |
| 12 Responsive | Partial | Tools page measured at 360, 390, 430, 768, 1024, 1280, 1440 with no page overflow. Screenshots at 360 and 1440 only. |
| 13 Mobile API | Done for the suite | Water API tests passed. No device install. |
| 14 Database | Done locally | Isolated up/down, then the one pending migration on local MySQL. |
| 15 Security | Partial | Ownership and CSRF stay covered by the suite. No new pentest. |
| 16–18 Reports | Done | Counts are 78 completed, 0 partial, 0 not implemented, 0 not tested, 1 blocked, 5 pending clarification. |

## Client workbook Phase 20 (3 December 2026)

Excel Row 27 — Daily Mindfulness & Calm (sync missing; video/voiceover). Recorded in `PHASE_20_MINDFULNESS_REPORT.md`. Status: **PASS** (website + shared API + mobile parity code; voiceover live; optional video path ready). Device UI Phase 26. Excel workbook not marked green. No commit, push, or deploy.

## Client workbook Phase 21 (3 December 2026)

Excel Row 28 — Digital Journey / journal history format (by month, by prompt). Recorded in `PHASE_21_DIGITAL_JOURNAL_COMPLETE_REPORT.md`. Status: **PASS** (website + shared API + mobile parity code). Device UI Phase 26. Excel workbook not marked green. No commit, push, or deploy.

## Client workbook Phase 22 (3 December 2026)

This table above is the November remediation checklist. It is not the Excel phase list. Excel rows 44, 45, 46, and 50 are recorded in `PHASE_22_DASHBOARD_COMPLETE_REPORT.md`. Status: PARTIAL. Not marked green. No commit, push, or deploy.
