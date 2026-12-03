# Phase 21 — Digital Journal History (Excel Row 28) — Complete Report

**Date:** 3 December 2026  
**Status:** **PASS** (functional website + shared API + mobile parity code). Device UI remains Phase 26.  
**Excel green marking eligibility:** Yes for Row 28 functional completion. Workbook was **not** modified.  
**Git:** No commit, push, or deploy.

## Original client requirement (Excel Row 28)

From `mark cells in green which gets completed (1).xlsx` Sheet1:

| Column | Text |
| --- | --- |
| A | Digital Journey |
| B | history format ; not complete |
| C | by month how |
| D | by prompt how |

Interpreted as: complete Digital Journal history in a proper history format, including **by month** and **by prompt** filters. No new unsupported journal fields were invented.

## Initial audit

| Area | Finding |
| --- | --- |
| Website create / save / show / edit / delete | Already present via `DigitalJournalController` and journal blades |
| Website history | Month groups, search, All / By Month / By Prompt already implemented |
| API list | `GET /api/v1/my/journal-entries` existed but lacked month/prompt parity and detail body |
| API detail | Missing `GET /api/v1/my/journal-entries/{entry}` |
| Mobile | Create/save existed; history lacked month/prompt modes, groups, and detail fetch |
| Month filter timezone | Needed Kolkata calendar bounds → UTC for shared queries |
| Ownership | Website and API already scoped by customer; foreign IDs → 404 |

## Confirmed defects and root causes

1. **Mobile/API history parity gap** — Excel “by month” / “by prompt” worked on the website but were not exposed consistently on the mobile API payload or Journal history UI.  
2. **No authenticated journal detail endpoint** — mobile could not open the full saved body from the same backend record.  
3. **Month filter UTC mismatch risk** — filtering `Y-m` without Asia/Kolkata bounds could miss edge entries near month boundaries.  
4. **Mobile hooks order** — history `useMemo` was after early returns (ESLint rules-of-hooks). Fixed during verification.

## Implemented fixes

### Backend

- `DigitalJournal::historyQuery` month filter uses `Asia/Kolkata` start/end converted to UTC.
- `MyActivityController::journal` accepts `q`, `month`, `prompt`; returns `filters`, `months`, `groups`, `entries`, `meta`.
- `MyActivityController::showJournal` returns owned entry with full `body`.
- `MySpacePresenter::journal(..., $includeBody)` adds `month_key` / `month_label` and optional body.
- Route: `GET /api/v1/my/journal-entries/{entry}` (`whereNumber`).

### Mobile

- `mySpace.ts`: history query params; `fetchJournalEntry`; richer `JournalEntry` type.
- `accountData.ts`: `useJournalHistory` filters; `useJournalEntry`.
- `JournalScreen.tsx`: All / By month / By prompt, month groups, detail, load more; hooks moved above early returns.
- `ToolHistoryScreen.tsx`: journal month blocks; gratitude/mood kind narrowing for TypeScript.

### Tests

- `tests/Feature/Phase21DigitalJournalHistoryApiTest.php` (Sanctum active-session middleware bypassed like other My Space API tests).

## Modified / new files (Phase 21 scope)

**Backend**

- `app/Services/DigitalJournal.php`
- `app/Support/Psychology/MySpacePresenter.php`
- `app/Http/Controllers/Api/V1/MyActivityController.php`
- `routes/api.php`
- `tests/Feature/Phase21DigitalJournalHistoryApiTest.php` (new)

**Mobile**

- `yuktione-mobile-app/src/services/api/mySpace.ts`
- `yuktione-mobile-app/src/features/customer/myspace/accountData.ts`
- `yuktione-mobile-app/src/features/tools/journal/JournalScreen.tsx`
- `yuktione-mobile-app/src/features/customer/myspace/ToolHistoryScreen.tsx`

**Docs / screenshots**

- `docs/PHASE_21_DIGITAL_JOURNAL_COMPLETE_REPORT.md`
- `docs/PHASE_21_DIGITAL_JOURNAL_HISTORY_REPORT.md`
- `docs/YUKTIONE_MOBILE_PHASE_21_JOURNAL_PARITY_REPORT.md`
- `docs/PHASE_21_DIGITAL_JOURNAL_TEST_REPORT.md`
- `docs/phase-21-digital-journal-screenshots/*`
- Updated parity matrix / trackers

**Database:** no migration. Existing `psychology_journal_entries` preserved. QA rows id `1` (website) and `2` (mobile API) for user `qa.customer.01@yuktione.demo` (user id 3).

## Cross-platform synchronization evidence

| Scenario | Result |
| --- | --- |
| A Website → Mobile API | Entry id `1`, same title/body marker `2026-12-03-P21-WEB`, `written_at` `2026-12-03T14:56:33+05:30` via authenticated `GET /api/v1/my/journal-entries` and `.../1` |
| B Mobile API → Website | Entry id `2` title `Phase 21 QA — mobile API entry` appears on website history (2 entries) |
| C Updates | Website edit of id `1` persisted “Scenario C” text; DB body confirmed; history still lists both entries |
| Ownership | Guest history/show → 302 `/login`. Unauthenticated API show → 401. Other customer → 404 |

## Browser verification (actual)

Local server `http://127.0.0.1:8001`. QA customer session. Screenshots under `docs/phase-21-digital-journal-screenshots/`:

1. `01-journal-create-form.png`
2. `02-journal-history-after-save.png`
3. `03-journal-entry-detail.png`
4. `04-journal-history-two-entries-sync.png`
5. `05-journal-history-by-prompt.png`
6. `06-journal-entry-after-edit.png`
7. `07-journal-history-360.png`

Observed: save success flash, December 2026 grouping, prompt filter (1 entry), search `P21-MOBILE` (1 entry), edit + update flash, persistence after navigation/refresh.

## Automated verification

See `PHASE_21_DIGITAL_JOURNAL_TEST_REPORT.md`.

## Remaining blockers

- Physical device / emulator UI walkthrough deferred to Phase 26 (prior emulator failure not re-attempted).
- Excel workbook not marked green in-file (per instructions).

## Final readiness verdict

**PASS** for Excel Row 28 Digital Journal history format (by month and by prompt) across website and shared mobile API, with mobile screens updated for parity. Safe for green eligibility on the functional requirement once the client marks the workbook.
