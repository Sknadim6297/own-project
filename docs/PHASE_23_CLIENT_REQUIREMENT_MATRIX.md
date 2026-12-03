# Phase 23 — Client requirement matrix

Workbook `mark cells in green which gets completed (1).xlsx` was not modified. Nothing below is eligible to be marked green, because each essential end-to-end path still has an unverified or blocked step.

| Row | Item | Existing implementation | Issues found | Issues fixed | Automated | Browser | API | Dependencies | Status | Green |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 47 | Booking | Profile → plan → date → slot → checkout. Server GST price. Razorpay confirm | Test gateway returns 401, so confirmation cannot finish | None in the payment path (Phase 25 left intact) | Slot conflict, ownership, Phase 25 amount and signature tests passed | Checkout for Anjali Ghosh (Demo), 4 Dec 2026 09:00–10:00, total ₹588.82. Book Now logged Authentication failed | Expert booking security tests passed. Native app not opened | Razorpay test authentication | PARTIAL | No |
| 48 | Customisation | Additional services for customer, professional, and admin. Re-requested controllers have no routes | Re-requested flow is unreachable. QA customer has no service row | No new approval or pricing rules | Not a separate new suite | Additional services page loads with filters and an empty list | Routes unchanged | Client needs to confirm whether re-requested services should be routed | PARTIAL | No |
| 49 | MCQ | Admin questions plus `user.mcq.submit` | Client could store an arbitrary question id and question text | Submit now uses questions for that service and the stored question text | `BookingSuccessMcqSubmitTest` passed | Success-page form not reached, because payment did not complete | Submit contract unchanged | Paid booking success page | PARTIAL | No |
| 51 | Chat | Booking chat per appointment, plus customer–admin support chat | Booking-chat uploads had no mime allow-list; blank text was possible | Mime allow-list and blank-message rejection on booking chat | No new chat feature test | Support message sent and still present after reload. Professional side not opened | Routes unchanged | A confirmed booking is required for two-party booking chat | PARTIAL | No |
| 55 | Series booking | `rates.num_sessions` and one slot per date | Web session store allowed the wrong number of dates | Session count must match the rate | `Phase23SeriesSessionCountTest` passed (4-session rate rejected with 1 slot) | Demo expert only offers 1 session, so a multi-date series was not booked in the browser | API catalog rules were not rewritten | A real multi-session rate, and Razorpay, to finish checkout | PARTIAL | No |

## Clarification for row 48

Please confirm which workflow “Customisation” means:

- additional services on an existing booking (this is the one with routes), or
- re-requested services (controllers and mail exist, routes do not), or
- something else already agreed in the workbook.

No new price or approval rule will be added until that is confirmed.
