# Database and security report

## Database

New additive migration:

`database/migrations/2026_11_29_220000_create_water_intake_goal_changes_table.php`

- Table `water_intake_goal_changes`
- Columns: `user_id`, `effective_on` (date), `goal_ml`, timestamps
- Unique `(user_id, effective_on)`
- Backfill inserts the **current** `daily_goal_ml` on the local date of `goal_changed_at` or `created_at`
- It does **not** invent earlier goals
- `down()` only drops this new table

Existing water entries, settings, BMI calculations, and other tool results are not rewritten.

`previous_goal_ml` and `goal_changed_at` stay for the current API and for the single legacy prior snapshot.

Effective-date policy:

- A goal applies from its Asia/Kolkata calendar date forward until the next saved date.
- Another change on the same local day replaces that day’s snapshot only.
- A date with no snapshot on or before it is “not recorded”, except when there is exactly one snapshot and `previous_goal_ml` is set. Those earlier days show that one known prior value, and the start date of that prior value is unknown.

Values action plans are stored inside the existing `ps_tool_results.outputs` JSON (`user_plans`). No new table.

Isolated sqlite check, then removed:

- One settings row with current goal 2200 and previous goal 1800, change time 2026-11-05 10:15.
- `up()` created one snapshot: effective 2026-11-05, goal 2200. It did not create a row for 1800.
- Settings were unchanged.
- `down()` dropped only `water_intake_goal_changes`. Settings, including `previous_goal_ml` 1800, remained.

The same migration was then applied to local `yuki_one_db`. That database had no water settings, so the backfill wrote zero rows. Production was not migrated. PHPUnit still uses sqlite memory and its own tables.

Booking ownership still stores `sub_service_id`. The isolated booking test schema now includes `slug` because `SubService` writes one on create, matching migration `2026_11_27_120100_add_service_fields_to_sub_services_table.php`.

## Security checks that remain in place

- Water entries stay owned by `user_id`, with idempotency keys and server-side millilitre checks.
- Values plan updates on a saved result call the existing ownership and tool-key check. Another tool’s result cannot be updated through the values route.
- Plan text is limited to 500 characters. Related values must be one of the existing mapped values or blank.
- CSRF stays on the web POST routes.
- Client-calculated water totals and BMI results are not stored as the source of truth.

## Not claimed

- A new penetration test was not performed.
- Production credentials were not opened.
- Rate-limit behaviour was not re-measured beyond the existing authentication tests that still pass.
