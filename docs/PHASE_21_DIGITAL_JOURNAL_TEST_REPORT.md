# Phase 21 — Digital Journal Test Report

**Date:** 3 December 2026  
**Isolated test DB:** PHPUnit sqlite / project `phpunit.xml` (unchanged). Live browser QA used local MySQL with synthetic markers only.

## Exact commands

### Backend

```bash
cd own-project
php vendor/phpunit/phpunit/phpunit --filter "Phase21DigitalJournalHistoryApiTest|DigitalJournalHistoryTest|MySpaceApiTest::test_journal" --display-deprecations
```

**Result:** OK — **8 tests**, **115 assertions**, **27 deprecations**. Exit 0.

Deprecations: all from `vendor/maatwebsite/excel` implicit nullable parameters (same pattern as Phases 22–25). Not introduced by Phase 21. Not suppressed.

### Mobile

```bash
cd yuktione-mobile-app
npx tsc --noEmit -p .
npx eslint "src/features/tools/journal/JournalScreen.tsx" "src/features/customer/myspace/ToolHistoryScreen.tsx" "src/features/customer/myspace/accountData.ts" "src/services/api/mySpace.ts"
npx expo export --platform android --output-dir .tmp-phase21-export
```

**Results:** TypeScript exit 0; ESLint exit 0; Expo Android export exit 0 (bundle `_expo/static/js/android/entry-*.hbc`).

### Live sync helper (local QA, not PHPUnit)

```bash
php storage/app/_phase21_api_sync.php
php storage/app/_phase21_guest_check.php
```

Used for Scenario A/B ownership and guest redirect checks against `http://127.0.0.1:8001`.

## Coverage mapped to requirements

| Requirement | Covered by |
| --- | --- |
| Journal creation | Website browser + `MySpaceApiTest` journal posts + live API create (id 2) |
| Required field validation | Existing My Space journal validation tests; create needs `completion_key` |
| Journal history | `DigitalJournalHistoryTest` + Phase21 API test + browser |
| Ordering | Phase21 API assertions + browser (id 2 then id 1) |
| Persistence | Browser refresh/navigation; DB read after edit |
| Ownership / unauthorized | Phase21 API foreign 404; guest 302 login; API unauth 401 |
| Update / delete | Website edit Scenario C; destroy covered in existing history tests |
| Website↔mobile sync | Live API list/show of website entry; website history of API entry |
| Duplicate submission | Existing `completion_key` uniqueness path (My Space / Digital Journal) |
| API compatibility | List still returns `entries` + `meta`; new fields additive |

## Failed / skipped

| Item | Status |
| --- | --- |
| Failed automated tests | None in the Phase 21 filter run |
| Skipped tests | None in that filter |
| Emulator / device UI | Skipped deliberately (Phase 26); prior blocker not re-attempted |

## Assertions note

Phase21 suite uses `withoutMiddleware(EnsureApiActiveSession::class)` consistent with `MySpaceApiTest` / `Phase23MobileApiTest`, because the in-memory test DB does not provision `active_sessions` for Sanctum tokens.
