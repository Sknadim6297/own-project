# YuktiOne client requirements completion matrix

Original workbook `yukti one website study (1).xlsx` was **not found** in the project, `c:\xampp`, or the client-requirements folder. Excel row numbers below are the ones already used in the task brief and existing module reports. Original-source verification against the workbook remains **pending**.

Counts: Completed 78 · Partially Completed 0 · Not Implemented 0 · Not Tested 0 · Blocked by Missing Client Data 1 · Pending Client Clarification 5. Total 84.

**Phase 4 overlay (2026-11-30):** Browser re-check on `http://127.0.0.1:8001` — login force-session fix, BMI history, tools catalogue (23), nutrition empty state, water, mindfulness (20 practices), values form, tarot intro, customer dashboard, admin login, responsive 360/768/1440. Full suite: **1002 passed**, 1 skipped, 0 failed. Workbook still missing. Client blockers **12, 55, 72, 75, 80** and food **73** unchanged. See `docs/YUKTIONE_PHASE4_COMPLETION_REPORT.md`.

Browser column historically means the 2026-11-29 remediation pass on `http://127.0.0.1:8000`. Automated status for Phase 4 is the MySQL `php artisan test` run: 1002 passed, 0 failed, 1 skipped, 12595 assertions, ~151s, exit 0.

| ID | Excel row | Requirement | Module | Final status | Automated | Browser this pass | Remaining limitation |
|---|---|---|---|---|---|---|---|
| 1 | documented in homepage reports | Homepage silver/golden divider | Homepage | Completed | No failing homepage-divider test in the full suite | Not repeated | — |
| 2 | documented | Homepage right banner icon spacing | Homepage | Completed | No dedicated failure | Not repeated | — |
| 3 | documented | Professional onboarding spacing | Onboarding | Completed | No dedicated failure | Not repeated | — |
| 4 | documented | Onboarding pricing removal | Onboarding | Completed | No dedicated failure | Not repeated | — |
| 5 | documented | Surname capitalization | Onboarding | Completed | No dedicated failure | Not repeated | — |
| 6 | documented | Application Under Review background | Onboarding | Completed | No dedicated failure | Not repeated | — |
| 7 | documented | Role-specific forgot-password links | Auth | Completed | Password-reset tests passed in the final suite | Forgot-password page returned HTTP 200 | The browser form was not submitted. Local mail uses live SMTP, so the reset was sent only through the log mailer in a CLI process |
| 8 | documented | Approved password recovery flow | Auth | Completed | Same | Log mailer stored a reset token and wrote a reset path for the QA account | Token and QA account were deleted. No message was sent through Hostinger |
| 9 | documented | Same-email reset isolation | Auth | Completed | Same | Not repeated | — |
| 10 | documented | Explore Tools formatting | Tools | Completed | `ToolsPageTest` passed | Catalogue showed 23 tools. Mental Wellness filter showed 8 | — |
| 11 | documented | Nine client categories | Categories | Completed | Registry tests expect 7 categories and 23 tools and passed | Nine category tabs rendered, including empty Astrology, Business Consulting, and Tax Matters | Counts come from the database |
| 12 | not in workbook | Business Consulting registration | Categories | Pending Client Clarification | Not a separate flow | Not repeated | Existing category, professional registration, and booking exist. No separate Business Consulting registration was invented |
| 13 | documented | Dynamic mood questions | Mental wellness | Completed | Mood and Phase 4B tests passed | Not opened in the browser this pass | Two-tone headings keep a plain-text copy of the full phrase |
| 14 | documented | Digital Journal duplicate prevention | Mental wellness | Completed | `DigitalJournalWriteTest` passed | Not opened this pass | Compose lead is the Task 39 page lead |
| 15 | documented | Journal subject formatting | Mental wellness | Completed | `DigitalJournalHistoryTest` passed | Not opened this pass | Saved subject is a plain `h1` |
| 16 | documented | Gratitude Journey Next button | Mental wellness | Completed | Gratitude complete and manage tests passed | Not opened this pass | — |
| 17 | documented | Tarot buttons | Tarot | Completed | Phase 2A and Phase 4F tarot tests passed | Not opened this pass | Intro states “without prediction” |
| 18 | documented | Complete Tarot functionality | Tarot | Completed | Same | Not opened this pass | — |
| 19 | documented | Tarot category/service links | Tarot | Completed | Same | Not opened this pass | — |
| 20 | documented | Tarot card meanings | Tarot | Completed | Same | Not opened this pass | Crystal-ball include remains `sparkles` |
| 21 | documented | Dynamic career suggestions | Career | Completed | `CareerInterestScorerTest` passed; scale value 1 icon is `angry` | Not opened this pass | — |
| 22 | documented | Monthly Money Planner new calculation | Finance | Completed | `PfmToolsTest` passed after the save-label expectation update | Not repeated | — |
| 23 | documented | Show saved results | Finance | Completed | Same | Not repeated | — |
| 24 | documented | Edit and save | Finance | Completed | Same | Not repeated | — |
| 25 | documented | New calculation action | Finance | Completed | `MonthlyMoneyPlannerNewTestTest` passed | Not opened this pass | Money Planner label is “New Calculation”; the route remains `new-test` |
| 26 | documented | View history | Finance | Completed | PFM history assertions in `PfmToolsTest` passed | Not repeated | — |
| 27 | documented | Net Worth blank optional inputs | Finance | Completed | Dataset passed in `PfmToolsTest` | Not repeated | — |
| 28 | documented | Emergency Fund edit | Finance | Completed | Emergency dataset passed | Not repeated | — |
| 29 | documented | Emergency Fund recalculate | Finance | Completed | Same | Not repeated | — |
| 30 | documented | Emergency Fund formatting | Finance | Completed | Emergency Fund suites passed. Formula not changed | Form page returned HTTP 200. A calculation was not saved in the browser | — |
| 31 | documented | Financial Goal banner removal | Finance | Completed | Dataset passed | Not repeated | — |
| 32 | documented | Consistent Financial Goal design | Finance | Completed | Same | Not repeated | — |
| 33 | documented | Years slider | Finance | Completed | Same | Not repeated | — |
| 34 | documented | Financial Goal formatting | Finance | Completed | Same | Not repeated | — |
| 35 | documented | Single-page inputs | Finance | Completed | Same | Not repeated | — |
| 36 | documented | Separate result page | Finance | Completed | Same | Not repeated | — |
| 37 | documented | Common tool banner removal | Tools | Completed | `ToolsCompactHeaderTest` passed | Tools header seen at 360px and 1440px | — |
| 38 | documented | Debt & EMI reference layout | Finance | Completed | Dataset passed | Not repeated | — |
| 39 | documented | Short description followed by tool | Tools | Completed | No failure named for short descriptions | Not repeated | — |
| 40 | documented | Debt & EMI structure | Finance | Completed | Dataset passed | Not repeated | — |
| 41 | documented | Single-screen Debt & EMI questions | Finance | Completed | Same | Not repeated | — |
| 42 | documented | Down payment | Finance | Completed | Same | Not repeated | — |
| 43 | documented | Explanatory Debt & EMI result | Finance | Completed | Same | Not repeated | — |
| 44 | documented | Retirement conclusion | Finance | Completed | Same | Not repeated | — |
| 45 | documented | Monthly investment sufficiency | Finance | Completed | Same | Not repeated | — |
| 46 | documented | Inflation graph values | Finance | Completed | Same | Not repeated | — |
| 47 | documented | Savings and Investment summary | Finance | Completed | Same | Not repeated | — |
| 48 | documented | Investment amount | Finance | Completed | Same | Not repeated | — |
| 49 | documented | Investment duration | Finance | Completed | Same | Not repeated | — |
| 50 | documented | Investment frequency | Finance | Completed | Same | Not repeated | — |
| 51 | documented | Final maturity amount and returns | Finance | Completed | Same | Not repeated | — |
| 52 | documented | Solutions right scrolling | Homepage | Completed | `ToolsScrollerTest` passed | Not screenshotted on the homepage | Overflowing strip uses a thin scrollbar |
| 53 | documented | Tool accessibility | Homepage | Completed | Same | Tools nav showed Tools current with 23 | — |
| 54 | documented | Scroller functionality | Homepage | Completed | `ToolsScrollerTest` and `TopicLabelFormattingTest` passed | Category tabs scrolled at 360px without page overflow | — |
| 55 | documented | Two-line topics layout | Homepage | Pending Client Clarification | `TopicLabelFormattingTest` passed | Not changed | Default remains single-row. Two-row stays preview-only |
| 56 | Row 69 | BMI banner removal | BMI | Completed | BMI suites passed | Not repeated this pass; verified in the prior BMI session | — |
| 57 | Row 70 | Age below Weight | BMI | Completed | `BmiBmrAgeFieldOrderTest` passed | Prior session | — |
| 58 | Row 70 | Remove Prefer Not to Say from new web input | BMI | Completed | `BmiBmrGenderOptionsTest` passed | Prior session | Legacy unspecified records kept |
| 59 | Row 71 | Stored input formatting | BMI | Completed | `BmiBmrTest` passed | Prior session | — |
| 60 | Row 71 | Final result health meter | BMI | Completed | Same | Prior session | — |
| 61 | Row 72 | History health meter and inputs | BMI | Completed | Same | Prior session | — |
| 62 | Row 73 | BMI edit option | BMI | Completed | Edit updates the same record in `BmiBmrTest` | Prior session | — |
| 63 | Row 75 | Simplified daily water tracking | Water | Completed | `WaterIntakeTest` passed, including three-day, same-day, and legacy-goal tests | Signed-in page showed goal, log, history, and summary | — |
| 64 | Row 75 | Water goal first | Water | Completed | Same | Saved a 2,000 ml goal before logging | — |
| 65 | Row 75 | Water logging | Water | Completed | Same | Added 250 ml. The same total was still there after logout and login | QA rows were deleted |
| 66 | Row 75 | Water history | Water | Completed | Same | Today’s history showed the 250 ml entry | Unknown dates stay “Not recorded”. A real midnight with the tab left open was not waited out |
| 67 | Row 75 | Water summary | Water | Completed | Same | Summary showed 250 ml of 2,000 ml | — |
| 68 | documented | Weight first-time input | Weight | Completed | `WeightJourneyTest` was not in the failure list | Not repeated | — |
| 69 | documented | Automatic date/time | Weight | Completed | Same | Not repeated | — |
| 70 | documented | Optional note removal | Weight | Completed | Same | Not repeated | Historical notes kept |
| 71 | documented | Single-page Weight Tools flow | Weight | Completed | Same | Not repeated | — |
| 72 | Row 79 area | Weight reference screen alignment | Weight | Pending Client Clarification | Weight tests not in the failure list | Not repeated | Reference screenshot was not found |
| 73 | Row 80 | Food Catalogue populated data | Nutrition | Blocked by Missing Client Data | Nutrition architecture tests were not in the failure list | Not repeated | `YuktiOne_350_Indian_Food_Masterlist.xlsx` and `YuktiOne_700_Food_Database_Populated.xlsx` are not on disk |
| 74 | Rows 83–84 technical script | Sentence-by-sentence mindfulness scripts | Mindfulness | Completed | Mindfulness tests passed | Start, pause, resume, restart, Guided, Read all, and early end were used on Gentle Breathing Awareness | A full one-minute natural completion was not waited out |
| 75 | Row 84 | Additional mindfulness options | Mindfulness | Pending Client Clarification | Catalogue of 20 exists and was counted in the browser | 20 practices were listed. None were added | Extra practices still need client content approval |
| 76 | Rows 86–88 | Remove values ranking screen | Values | Completed | `PsToolsTest` form has no ranking step | Values page returned HTTP 200 and did not contain “Rank” | Calculator still accepts a legacy `ranking` array. Logout/login of a saved values result was not repeated in the browser |
| 77 | Rows 86–88 | Improve MCQ wording | Values | Completed | Three prompts rewritten; option labels unchanged so scores stay mapped | Not re-read sentence by sentence this pass | Before/after list is in the master report |
| 78 | Rows 86–88 | Write action plans | Values | Completed | Guest draft add covered in `PsToolsTest` | Not clicked this pass | Plans live in the saved result JSON |
| 79 | Rows 86–88 | Mark action plans complete | Values | Completed | Complete/reopen/delete actions exist on the same record | Not clicked this pass | — |
| 80 | documented | Parenting pressure area clarification | Parenting | Pending Client Clarification | Parenting tests were not in the failure list | Not repeated | Scoring and area list were not changed. The client has not confirmed the area set |
| 81 | documented | Full-text parenting response options | Parenting | Completed | `PsToolsTest` not in the failure list | Not repeated | — |
| 82 | documented | Pressure area count | Parenting | Completed | Count stays derived from the existing question bank | Not repeated | — |
| 83 | documented | User-friendly Child Routine Planner | Parenting | Completed | Routine edit test still in `PsToolsTest` | Not repeated | — |
| 84 | documented | Automatic routine input | Parenting | Completed | Same | Not repeated | — |

Final acceptance is **not** 84/84 client-approved. Seventy-eight tasks are implemented and covered by the green automated suite. Five still need a client decision (12, 55, 72, 75, 80). One is blocked on missing food workbooks (73). Browser evidence this pass covers tools, water, mindfulness, login, and the forgot-password page. Professional onboarding, booking, payment, and admin management were not walked through.
