# Pending issues and blockers

## Client-dependent

1. **Task 12 — Business Consulting registration.** The site already has a Business Consulting category, professional registration, and service booking. The workbook was not available, so a second registration flow was not invented. Clarification needed: is the existing professional registration enough, or is a separate application form required?
2. **Task 55 — Two-line topics layout.** Preview layouts exist. The live default stays single-row. Do not turn two-row on globally until the client picks it.
3. **Task 72 — Weight reference screen.** The client screenshot was not found. The current one-page Weight Journey stays in place.
4. **Task 75 — Additional mindfulness practices.** The catalogue already has 20 practices. Newly written scripts still need content approval. No further practices were added.
5. **Task 80 — Parenting pressure areas.** The existing question bank and scores were not changed. The unanswered question is which pressure areas the client wants added, removed, or renamed.

## Missing data

6. **Task 73 — Food Catalogue.** These files are not in the project or under `c:\xampp`:
   - `YuktiOne_350_Indian_Food_Masterlist.xlsx`
   - `YuktiOne_700_Food_Database_Populated.xlsx`
   No foods, calories, or nutrients were fabricated. Import command remains ready for a later dry-run.

## Technical failures

The final sqlite suite on 2026-11-29 has no failing tests. See `YUKTIONE_FULL_REGRESSION_TEST_REPORT.md`.

The earlier 22 failures were fixed without deleting tests:

- Tools, registry, scroller, compact header, and topic-label expectations now match the nine-category catalogue and Task 54 scrollbar.
- Career scale option 1 returns the `angry` icon.
- Two-tone headings keep the full phrase as text, so mood, gratitude, and psychology assertions can see it.
- Journal subjects render as a plain heading.
- Journal compose expects the Task 39 page lead.
- Money Planner results say “New Calculation”.
- The professional header CTA says “Go to Professional Dashboard”.
- Tarot intro includes “without prediction”.
- The mood check-in badge again says “Free tool”.
- The booking test schema includes `sub_services.slug`, which the model writes and the real migration adds.

## Still not verified in the browser

- Professional onboarding, booking, and test-mode payment.
- Admin category and tool management.
- A values result saved, then checked again after logout and login.
- A mindfulness timer left to reach 00:00 on its own.
- A water tab left open across a real midnight.
- Native mobile app. The water API tests passed in the suite.
