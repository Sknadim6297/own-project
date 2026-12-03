# Phase 23 — Customisation and MCQ

## What customisation is in this app

The routed workflow is **additional services**:

- Customer: `/user/additional-services`
- Professional and admin route groups under `additional-services`
- Status filter values on the customer screen: payment pending, paid, in progress, completed

A second set of classes exists for re-requested services (`ReRequestedService`, customer and admin controllers, approval and rejection mailables). No route file references `ReRequested`. Those screens cannot be opened. They were not wired in this phase, because that would add an approval flow the client has not confirmed.

## Browser

QA Customer opened Additional Services. The page shows filters (start date, end date, status, professional), “0 matching services”, and the empty copy. No request was created, because this account has no paid booking to attach a service to, and a fake paid booking was not inserted.

## MCQ inventory

- Admin resources: `servicemcq`, `mcq`, and MCQ answer index/export.
- Customer booking success posts to `user.mcq.submit`.
- Answers live in `user_mcq_answers`, keyed in practice by user, service, and question (`updateOrCreate`).
- Tool questionnaires elsewhere in the app were not redesigned.

## Defect and fix

`submitMCQAnswers` saved the question string from the request and did not prove the question belonged to `service_id`.

It now loads `ServiceMCQ::getQuestionsForService($serviceId)`, ignores ids that are not in that set, stores the database question text with tags stripped, and sets `booking_id` only when `session('booking_success.booking_id')` belongs to the same user. A payload with no matching answers returns 422. Repeat submits still update the same row.

`BookingSuccessMcqSubmitTest` still passes, including the success-page field names and the single-row persist check.

The success-page questionnaire was not completed in the browser, because that page follows a verified payment and Razorpay returned 401.

Scoring formulas were not changed. This service MCQ stores the selected answer; it does not calculate a new score.
