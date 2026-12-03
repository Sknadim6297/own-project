# Phase 21 — Journal History Report

**Excel Row 28 focus:** history format; by month; by prompt.  
**Status:** PASS on website + API. Mobile history UI code complete; device UI Phase 26.

## Website history behaviour verified

| Check | Result |
| --- | --- |
| Newly saved entry appears | Yes — redirected to history with status “Your private journal entry was saved.” |
| Loads from database | Yes — `psychology_journal_entries` ids 1 and 2 |
| Chronological ordering | Newest first within December 2026 (id 2 then id 1) |
| Dates / timestamps | Card date `3 Dec 2026`; detail `3 Dec 2026, 2:56 PM` Asia/Kolkata |
| Content | Title + excerpt match DB; detail shows full body |
| Duplicates / placeholders | None observed |
| Pagination | Existing page size preserved (website); not needed for 2 QA rows |
| Filters | All Entries; By Month (`?filter=month`); By Prompt (`?filter=prompt&prompt=personal-growth` → 1 entry) |
| Search | `?q=P21-MOBILE` → mobile API entry only |
| Empty state | Covered by existing `DigitalJournalHistoryTest` |
| Edit / delete | Edit + save verified; delete UI present (not executed destructively on QA sync set) |

## Month and prompt (client wording)

- **By month how:** history groups under month headings (`December 2026`) and offers a month select when filter=month. API returns `months` and `groups` with `month_key` / `month_label`.
- **By prompt how:** prompt select filters to a single prompt key. API `prompt=` validates against `DigitalJournal::promptKeys()`.

## API history contract (backward compatible)

`GET /api/v1/my/journal-entries?from=&to=&q=&month=YYYY-MM&prompt=`

Returns `status`, `range`, `filters`, `months`, `groups`, `entries`, `meta`. Existing clients that only read `entries` / `meta` continue to work.

`GET /api/v1/my/journal-entries/{id}` returns `{ status, entry }` with `body` for the owner only.

## Screenshots

`docs/phase-21-digital-journal-screenshots/02-*.png`, `04-*.png`, `05-*.png`, `07-*.png`.
