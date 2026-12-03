# YuktiOne website and mobile parity — master matrix

Audit date: 3 December 2026. Repositories: Laravel `own-project`, Expo app `yuktione-mobile-app`. Same intended backend. No commit, push, or deployment.

Website phase reports in `docs/` exist for Phases 19, 20, 21, 22, 23, 24, and 25. Phases 1–18 were not re-audited in this pass. Their website column is **report not in this docs folder** unless noted. A mobile screen existing in source is not treated as device-verified. Phase 19 (3 December 2026) completed Parenting Stress Check history/result presentation (Excel Row 26) on website + shared API with mobile parity code; device UI remains Phase 26. Phase 21 completed Digital Journal history (Excel Row 28). Phase 22 is website dashboard work; PARTIAL fixtures verification, not COMPLETE AND VERIFIED on device.

Device check: `adb devices` listed no emulator and no phone. No Expo screen was opened. Nothing below is **COMPLETE AND VERIFIED**.

Customer and professional route groups both exist in the app. Admin mobile was not added. Professional screens that already exist were not expanded.

Phase 23 mobile code was added later on 3 December 2026. That row is code- and API-tested only. It is not COMPLETE AND VERIFIED, and no device screenshot was taken.

| Phase | Requirement | Website | Mobile applicability | Mobile status | API | Mobile change this pass | Backend change | Verification | Blocker |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Homepage | Report not in docs | Yes | Screens exist (`home.tsx`). Not retested | Public catalog APIs exist in the app client | None | None | NOT VERIFIED | No device |
| 2 | Category experts | Report not in docs | Yes | `categories/[slug].tsx`, experts browse | Catalog client present | None | None | NOT VERIFIED | No device |
| 3 | Expert database mapping | Report not in docs | Yes | Expert detail uses API types | Not retested | None | None | NOT VERIFIED | No device |
| 4 | Explore and tools | Report not in docs | Yes | Explore and tools tabs | Tool APIs present in `src/services/api` | None | None | NOT VERIFIED | No device |
| 5 | Expert filters | Report not in docs | Yes | Directory screens exist | Not compared field by field | None | None | NOT VERIFIED | No device |
| 6 | General consultation booking | Report not in docs | Yes | `BookSessionFlowScreen` calls checkout, order, verify | `POST /api/v1/bookings/*` | None | Already server-priced | NOT VERIFIED | Razorpay 401 |
| 7 | Login and forgot password | Report not in docs | Yes | Auth screens exist | Sanctum `/api/v1` | None | None | NOT VERIFIED | No device |
| 8 | Expert profile | Report not in docs | Yes | `experts/profile/[id].tsx` | Detail API used by the screen | None | None | NOT VERIFIED | No device |
| 9 | Refer and earn | Report not in docs | Yes | Website path constant only (`/customer/yukti-points`) | Not confirmed in the app client | None | None | MISSING until API use is confirmed | May still be website-only |
| 10 | Career page | Report not in docs | Public content | Not found as a native screen | Unknown | None | None | MISSING or web-only | No device |
| 11 | Help and About | Report not in docs | Yes | `account/help.tsx` | Unknown | None | None | NOT VERIFIED | No device |
| 12 | Join us | Report not in docs | Professional signup already in the app | `professional/register.tsx` and setup | Professional auth client exists | None. Not expanded | None | NOT VERIFIED | Role boundary kept |
| 13 | Meeting links and reminders | Website Phase 23 says this is not implemented | Yes when the website has it | Join is disabled until payment; no reminder engine found | No new meeting API | None | Do not invent | NOT APPLICABLE until Phase 13 exists on the website | Website Phase 13 not done |
| 14 | Mood journey | Report not in docs | Yes | `MoodCheckinScreen` | Mood API client present | None | None | NOT VERIFIED | No cross-platform test |
| 15 | Career interest | Report not in docs | Yes | `CareerInterestScreen` | Not retested | None | None | NOT VERIFIED | No device |
| 16 | BMI | Report not in docs | Yes | `BmiBmrScreen` | Not retested | None | None | NOT VERIFIED | No sync test |
| 17 | Tarot | Report not in docs | Yes | `TarotReflectionScreen` | Not retested | None | None | NOT VERIFIED | No device |
| 18 | Money planner | Report not in docs | Yes | `PfmToolScreen` | PFM client present | None | None | NOT VERIFIED | No sync test |
| 19 | Parenting stress (Excel Row 26) | PASS website + browser. See `PHASE_19_PARENTING_STRESS_REPORT.md` | Yes | Moderate highlight, date-right, care areas on history; shared API sync fields | History enriched with level/score/care_areas | ParentingStressScreen + PsHistoryPanel + psTools types | History calendar + stress history presentation; scoring unchanged | Browser questionnaire→result→history + PHPUnit/tsc/Android export. No device UI | Device Phase 26; Excel workbook not marked |
| 20 | Mindfulness (Excel Row 27) | PASS website + browser. See `PHASE_20_MINDFULNESS_REPORT.md` | Yes | Category filters, step nav, voiceover, optional media WebView, enriched history | Options/calculate media; history sync fields | MindfulnessScreen + MindfulnessMedia + history meta | Media resolve helper; history enrichment; voiceover JS | Browser practise/save + live API history sync + PHPUnit/tsc/Android export. No device UI | Device Phase 26; no client video files yet |
| 21 | Journal history (Excel Row 28) | PASS website + browser. See `PHASE_21_DIGITAL_JOURNAL_COMPLETE_REPORT.md` | Yes | `JournalScreen` All/By month/By prompt + detail; ToolHistory month groups | `GET /my/journal-entries` (+ filters/groups) and `GET /my/journal-entries/{id}` | History filters, detail fetch, hooks fix | Month Kolkata bounds; journal list/show API | Browser create/history/filters/edit + live API sync + PHPUnit/tsc/eslint/Android export. No device UI | Device UI Phase 26; Excel workbook not marked |
| 22 | Dashboards (Excel rows 44, 45, 46, 50) | PASS for website verification with isolated QA fixtures. See `PHASE_22_DASHBOARD_COMPLETE_REPORT.md` | Customer yes. Admin and professional dashboards are website-only | Existing My Space and account screens left unchanged | No `/api/v1` contract change | None | `OperationalDashboard`. Captured revenue is `payment_status=paid` or `paid_status=paid` unless `payment_status=failed` | Populated browser dashboards + Tools Admin edit/disable/enable + PHPUnit. No device | Local `booking_timedates.status` enum is only `pending|completed`, so cancelled session cards stay 0. Razorpay sandbox still HTTP 401. Excel workbook not marked |
| 23 | Booking, customisation, chat, MCQ, series | PARTIAL. See Phase 23 reports | Yes for customer flows | Native screens added for booking detail, series sessions, reschedule, MCQ steps, additional services, and booking chat. Not device-verified | Sanctum routes under `/api/v1/bookings`, `/additional-services`, `/booking-chats` reuse the website controllers | Screens and API client in `yuktione-mobile-app`. See the Phase 23 mobile reports | `CustomerCareController` plus saved-answer and booking-detail fields. No payment bypass | Code, PHPUnit, typecheck, lint, and Android bundle. Device UI not opened | Razorpay test auth 401; no device |
| 24 | Tazen cleanup | Local templates cleaned. Excel still partial | Yes | App name, splash, and package are YuktiOne. User-facing strings sampled as YuktiOne | N/A | Example API paths no longer mention the old `tazen_web` tree | None | Source scan only | No device screenshot |
| 25 | Payment gateway | Server price, signature, and amount checks. Sandbox BLOCKED (HTTP 401) | Yes | App uses `POST /bookings/order` and `/verify`. It does not send a client total. Razorpay opens in the existing checkout WebView | Mobile order route already uses `RazorpayPaymentGuard` | None. No bypass added | None | Code inspection. Sandbox not run | Razorpay test API 401 |
| 26 | Final acceptance | Not started | Yes | Not started | — | None | None | NOT STARTED | Waiting on phases 1–25 |

## Status key

COMPLETE AND VERIFIED, IMPLEMENTED BUT NOT VERIFIED, PARTIAL, MISSING, BLOCKED, and NOT APPLICABLE. This audit does not use COMPLETE AND VERIFIED.
