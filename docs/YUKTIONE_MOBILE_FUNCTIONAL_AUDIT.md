# Mobile functional audit

Source inspection of `yuktione-mobile-app` on 3 December 2026. The Expo app was not launched. `adb devices` showed no attached device or emulator after the adb daemon started.

## What is real in source

- App name YuktiOne, scheme `yuktione`, splash logo `assets/website/yuktione-logo.png`.
- API origin comes only from `EXPO_PUBLIC_API_BASE_URL`. Production builds reject localhost and LAN hosts.
- Booking review uses checkout amounts from the API (`base_amount`, CGST, SGST, IGST, total).
- Payment success is `verifyBookingPayment`. `ExpertScreens` states the screen does not mark a payment successful by itself.
- Auth entry text says social login is not faked when it is not configured.
- Tools screens call their API modules and show a paused state when the server says the tool is paused.
- My Bookings copy says joining and rescheduling stay on the website, and cancellation is available in the app.

## What is not native yet

- Additional services: path constant only.
- Support chat: website path `/user/admin-chat`, no chat API client in `src/services/api`.
- Refer and earn: website path constant `/customer/yukti-points`.
- Career page: no dedicated screen found in `src/app`.
- Meeting reminders: not implemented on the website, so not added here.

## Fake-data scan

Searches for a live Razorpay key, “markPaid”, and “fake payment” in app source found no success shortcut. Comments and alerts tell the user when login or payment is not configured. This does not prove every list on every screen is live. Those screens were not opened.

## Phase 23 gap matrix

| Flow | Website (Phase 23 report) | Mobile source | This pass |
| --- | --- | --- | --- |
| Book a slot and see server GST | Verified in the browser until Razorpay 401 | Same API shape | No code change |
| Series date count | Server rejects a short list on the website session store | App tracks `num_sessions` in the schedule step | Not device-tested |
| Customisation / additional services | Page loads; no QA row | No API client | Left missing |
| MCQ | Submit checks service ownership | Post-booking questions API | Not device-tested |
| Chat | Support message saved in the browser. Booking chat mime list tightened | No booking-chat client | Left missing |
| Professional and admin views | Not browser-tested in Phase 23 | Professional screens exist. Admin app was not created | Not expanded |

## Cross-platform tests

Website-to-mobile and mobile-to-website checks were not run. There is no device session, and payment confirmation cannot finish while Razorpay returns 401.
