# Phase 22 — dashboard test report

Date: 3 December 2026. Isolated PHPUnit sqlite database. Local website `http://127.0.0.1:8001`.

## Command

```
php vendor/phpunit/phpunit/phpunit --filter "Phase22DashboardStatsTest|Phase23MobileApiTest|Phase23SeriesSessionCountTest|Phase25PaymentGatewaySecurityTest|PasswordResetBrandingTest" --display-deprecations
```

Working directory: `own-project`.

## Result

- Passed: 21
- Failed: 0
- Skipped: 0
- Assertions: 135
- Deprecations: 27
- Time: 3.449s
- Memory: 64.00 MB
- Exit code: 0
- PHPUnit 10.5.58, PHP 8.5.13

`Phase22DashboardStatsTest` is the new focused test. The other filters are the Phase 23 mobile API, series session count, Phase 25 payment security, and Phase 24 password-reset branding regressions. They were not skipped or weakened.

## Deprecations

All 27 are PHP 8.5 implicit-nullable-parameter deprecations in the installed Maatwebsite Excel package:

- `vendor/maatwebsite/excel/src/Excel.php` lines 81, 93, 114, 143, 158, 168, 178, 191
- `vendor/maatwebsite/excel/src/Exporter.php` lines 17, 30, 40
- `vendor/maatwebsite/excel/src/Importer.php` lines 17, 26, 35, 44

Methods: `download`, `store`, `queue`, `import`, `toArray`, `toCollection`, `queueImport`, `export`. PHPUnit reports them as triggered by `PasswordResetBrandingTest` because that test boots the application and the package is loaded. They are not dashboard defects. Vendor files were not edited and warnings were not suppressed.

## What the new test asserts

- Captured total excludes a pending ₹900 row and a failed row that also has `paid_status = paid`.
- Captured total includes `payment_status = paid` and a legacy `paid_status = paid` row with null `payment_status`.
- December and November splits follow `paid_date`, or `created_at` when `paid_date` is null.
- A series with two future sessions counts as one booking and two upcoming sessions.
- Earnings change uses the existing margin share and compares calendar months.
- Admin cards report booking count, series count, upcoming sessions, and captured revenue text.

## Browser evidence

Screenshots are in `docs/phase-22-dashboard-screenshots/`. They are captures from the local browser session, not generated images.

## Follow-up regression after populated verification

Command:

```
php vendor/phpunit/phpunit/phpunit --filter "Phase22DashboardStatsTest|Phase23MobileApiTest|Phase25PaymentGatewaySecurityTest|PasswordResetBrandingTest"
```

Result: 20 tests, 133 assertions, 0 failures, 27 deprecations, exit 0.

`Phase22DashboardStatsTest` now asserts that admin/legacy `paid_status=paid` with `payment_status=pending` is captured, while unpaid pending and failed rows are not.

## Not run

- Full PHPUnit suite.
- TypeScript, ESLint, and Expo Android bundle. No mobile file changed.
- Android emulator and device. Those remain pending and were not restarted.
