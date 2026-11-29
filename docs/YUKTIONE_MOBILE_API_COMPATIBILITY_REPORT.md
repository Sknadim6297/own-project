# Mobile API compatibility report

This is a contract review of `routes/api.php`. It is not a native app test.

## Existing v1 surface (unchanged URLs)

- Auth: login, forgot-password, registration OTP steps, logout, `/me`
- Profile get/put/patch
- `my` space: mood, journal, gratitude, career, skills, tarot, nutrition, water, weight, bookings, notifications, activity
- Experts, bookings, programmes, tools, debt/EMI calculator

Water routes, methods, and the default mobile goal of 2,000 ml on first API settings creation are unchanged. `MyWaterIntakeApiTest` passed in the final suite, including a settings update that returns integer `dashboard.goal_ml` of 1500 and a week day with the same integer goal. A historical day with no snapshot is `goal_ml: null` and `goal_label: "Not recorded"` on the web dashboard. The API week payload uses the same `goalForDate()` value, so a mobile client that assumes every past day has a number must tolerate null. Current settings `daily_goal_ml` stays an integer. No response field was renamed or removed.

No BMI, parenting, or mindfulness API namespace was added. Those tools remain web session flows.

No response fields were renamed or removed. `water_intake_goal_changes` is internal.

Quick-add catalogue used by the water API was not edited.
