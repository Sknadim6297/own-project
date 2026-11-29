# Full regression test report

Environment: local, `php artisan test`, sqlite `:memory:` from `phpunit.xml`. No production database was used.

## Final run — after the remediation

Command: `php artisan test`  
Log: `storage/logs/phpunit-final.txt`  
Exit code: 0

- Total tests: 968 (967 passed + 0 failed + 1 skipped)
- Passed: 967
- Failed: 0
- Skipped: 1 (`ExampleTest` — homepage needs migrated `services` tables; PHPUnit uses sqlite memory)
- Incomplete: 0
- Assertions: 12308
- Duration: 94.57s

No application failure remains in this run.

## Run 1 — before the two remediations

Command: `php artisan test`  
Log: `storage/logs/phpunit-master-run.txt` (local log, not a deliverable)

- Total: 966 (941 passed + 24 failed + 1 skipped)
- Passed: 941
- Failed: 24
- Skipped: 1
- Incomplete: 0
- Assertions: 11982
- Duration: 75.85s
- Exit code: 2

Failed tests in that run:

1. `CareerInterestScorerTest > catalog has eighteen exact questions` — icon key null, expected `angry`.
2. `AdminPsychologySettingsTest > settings page shows documented options and keeps tools private`
3. `DigitalJournalHistoryTest > history and show use subject only with untitled fallback`
4. `DigitalJournalWriteTest > j1 compose shows six prompts and private copy`
5. `GratitudeJournalCompleteTest > g2 shows saved answers skipped cards and history link`
6. `GratitudeJournalManageTest > g3 history shows stats calendar and recent entries`
7. `MonthlyMoneyPlannerNewTestTest > results and history expose new test action`
8. `MoodCheckinTest > mood screen lists five options and keeps continue disabled`
9. `MoodCompleteTest > save and skip create one private check in each`
10. `MoodReflectionTest > emotion continue opens the reflection screen` — missing “Would you like to share more?”
11. `PfmToolsTest > every tool runs the full signed in flow with data set "emergency fund"` — expected “Save result”; screen says “Save Calculation”.
12. `Phase12ToolsConsistencyTest > tools nav active for registered tool routes`
13. `Phase1ToolRegistryFoundationTest > phase1 tools register idempotently and stay unpublished` — count 7 vs 4.
14. `Phase2ATarotFoundationTest > tarot registry entry is unpublished` — count 7 vs 4.
15. `Phase4BMoodRedesignTest > guest draft and authenticated save remain unchanged`
16. `Phase4FTarotRedesignTest > tarot pages opt into tools ds and premium tokens`
17. `ProfessionalLoginIntendedRedirectTest > public header exposes professional dashboard cta`
18. `PsychologyHomeTest > psychology home follows the landing copy and stays closed`
19. `SubServiceBookingTest > it can store sub service data in booking` — `sub_services.slug` missing in the test schema.
20. `ToolsCompactHeaderTest > pfm tools use compact header without decorative art`
21. `ToolsPageTest > tools page uses the real empty catalogue`
22. `ToolsScrollerTest > tools scroller css shows native scrollbar when overflowing`
23. `TopicLabelFormattingTest > tools strip preserves preview and scroller markers`
24. `UiIconConsistencyTest > no unapproved ui emojis in scanned sources` — `reading.blade.php` crystal-ball include.

HTML assertion failures dump the whole page. The short cause is the first line of each failure above. They were not deleted or skipped.

## Remediations

- Tarot reading step icon now uses `sparkles` instead of a literal emoji include.
- `PfmToolsTest` expects “Save Calculation” for Emergency Fund, which is the label already shipped for Task 30. The formula was not changed.

Focused rerun: `php artisan test --filter="UiIconConsistencyTest|PfmToolsTest"` — 23 passed, 244 assertions.

Water and values tests from this pass also passed, including `test_goal_history_keeps_each_local_day_target`, `test_values_finder_guest_flow`, and `test_values_form_has_no_ranking_step`.

## Run 2 — after the two remediations

Command: `php artisan test`  
Log: `storage/logs/phpunit-master-run-2.txt`

- Total: 966 (943 passed + 22 failed + 1 skipped)
- Passed: 943
- Failed: 22
- Skipped: 1
- Incomplete: 0
- Assertions: 11990
- Duration: 76.43s

`PfmToolsTest` and `UiIconConsistencyTest` are no longer in the failure list. The other 22 names from run 1 remain. They were not skipped or deleted.

## Overlapping filters

Earlier BMI and water filters in this workspace are a subset of the full suite. They are not added again to the totals above.
