# Phase 23 — Regression tests

PHPUnit, sqlite in memory from `phpunit.xml`. Working directory: `own-project`. No test was removed or skipped to get a pass.

Deprecation on several classes is `Maatwebsite\Excel\Excel::download()` implicitly marking a parameter nullable. That is an environment warning, not a failed assertion.

## Commands and results

`php artisan test --filter=Phase23SeriesSessionCountTest`

- Passed: 1
- Failed: 0
- Assertions: 2
- Deprecations: the Excel warning is reported against this class

`php artisan test --filter=Phase25PaymentGatewaySecurityTest`

- Passed: 5
- Failed: 0
- Assertions: 19

`php artisan test --filter=BookingSuccessMcqSubmitTest`

- Passed: 5
- Deprecated: 1 (same Excel warning on the class)
- Failed: 0
- Assertions: 24

`php artisan test --filter=BookingSlotConflictAndCancelTest|ExpertBookingSecurityTest`

- Passed: 7
- Deprecated: 1 (`canceled` spelling test, Excel warning)
- Failed: 0
- Assertions: 11
- Covers pending-slot block, cancellation slot release, cross-customer cancel denial, guest booking rejection, inactive expert, invalid payment signature

`php artisan test --filter=BookingSlotConflictAndCancelTest|MyBookingsIndexTest|ExpertBookingSecurityTest|PasswordResetBrandingTest|Phase25PaymentGatewaySecurityTest|Phase23SeriesSessionCountTest|RazorpayConfigSafetyTest`

- Passed: 26
- Deprecated: 1
- Failed: 0
- Assertions: 131
- This run overlaps the Phase 23, Phase 25, Razorpay config, slot, and expert tests above. It also includes My Bookings ownership/pagination (4) and Phase 24 password-reset branding (5). Do not add 131 to the earlier assertion counts.

## Not run as a separate native app

Mobile API behaviour covered here is the existing `ExpertBookingSecurityTest` HTTP checks only. The mobile application repository was not built or opened.

## Skipped

None in these commands.
