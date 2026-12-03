# YuktiOne mobile — Phase 23 test report

Date: 3 December 2026. No Android device was used. No screenshot was taken. No live Razorpay payment was attempted.

## Code-level

| Check | Result |
| --- | --- |
| `npx tsc --noEmit` in `yuktione-mobile-app` | Passed. Exit 0. |
| ESLint on the Phase 23 screens, booking questionnaire, My Space menu, booking list, and `src/services/api/phase23.ts` | Passed. Exit 0. |
| `php -l` on `CustomerCareController.php` | No syntax errors. |
| `npx expo export --platform android` | Passed. Metro reported `Android Bundled` for `expo-router/entry.js` (2310 modules) and wrote one Android bundle. The export directory was a temporary folder and was deleted afterward. This does not open the app. |

The export command prints that Expo loaded env files. It was not a store build, a deploy, or a payment.

## API-level

Command: `php vendor/phpunit/phpunit/phpunit --filter Phase23MobileApiTest`

Result: 8 tests in that class after the cancel case was added. The combined regression command below is the current result.

Combined command:

`php vendor/phpunit/phpunit/phpunit --filter "Phase23MobileApiTest|Phase23SeriesSessionCountTest|BookingSuccessMcqSubmitTest|BookingSlotConflictAndCancelTest|ExpertBookingSecurityTest"`

Result: 23 tests, 76 assertions, 0 failures, 0 errors. PHPUnit reported 27 deprecations and printed `OK, but there were issues!` Those deprecations did not fail the suite.

The new cancel case checks that one upcoming session is released, the completed session stays completed, and the booking count stays at one.

Covered on sqlite memory:

- Guests are unauthorized on additional services, booking chats, saved answers, and reschedule.
- Additional-service list returns only the signed-in customer's rows. Another customer's row is not found.
- A service that is already paid does not open a new payment order and stays paid.
- Another customer cannot read or send booking chat. A blank message is rejected. An owned message is stored with that customer's id.
- A second MCQ submit updates the same `user_mcq_answers` row and keeps the server question text. Another customer cannot submit for that booking.
- Reschedule moves the existing timedate, leaves a single session row, and increments `reschedule_count`.
- A 4-session rate with one selected date is rejected before any booking is created.

These tests do not call Razorpay.

## Device verification

Not run. Status: pending for a later device pass. The earlier emulator launch problem was not repeated in this session.

## What this does not prove

- The new screens were not tapped on a phone.
- Razorpay checkout for an additional service was not opened.
- Website and mobile were not compared side by side in a browser and an emulator after these edits.
- Phase 23 is not complete and verified.
