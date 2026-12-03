# Phase 20 — Daily Mindfulness & Calm (Excel Row 27)

**Date:** 3 December 2026  
**Status:** **PASS** (website + shared API + mobile parity code). Device UI deferred to Phase 26.  
**Excel green marking eligibility:** Yes for Row 27 functional completion. Workbook was **not** modified.  
**Git:** No commit, push, or deploy. Phase 19 not started.

## Original client requirement

From `mark cells in green which gets completed (1).xlsx` Sheet1 Row 27:

| Column | Text |
| --- | --- |
| A | Daily Mindfulness & Calm |
| B | sync is missing |
| C | video play or voiceover...video would be good |

## Audit (relevant module only)

| Area | Finding |
| --- | --- |
| Website catalogue / filters / guided player / timer / history | Already present (20 practices; Rows 83–84 work retained) |
| Sync | Website saves to `ps_tool_results`; mobile history API returned thin rows (id/title/summary only), so cross-platform history felt incomplete |
| Video / voiceover | No guided media player or voiceover control; previous notes treated mandatory TTS as out of scope |
| Admin CMS for media | Not in existing product; optional file-based media paths supported instead of inventing CMS |
| Mobile | Calculate / timer / auto-save / history existed; missing category filters, step next/prev, voiceover, media playback, enriched history fields |

## Completed changes

### Sync
- History API items for `daily-mindfulness-calm` now include `practice_id`, `practice_name`, `duration`, `completion_status`, `completed_seconds`, `target_seconds`.
- Mobile history list shows those sync fields.
- Live check: website-saved id `1` for `qa.customer.01@yuktione.demo` returned identically from `GET /api/v1/my/ps/mindfulness/history`.

### Voiceover / video
- Website player: **Voiceover** control (device SpeechSynthesis) pauses with the timer.
- Optional HTML5 **video/audio** when a practice has resolvable `media` (`type` + public `path`). Missing files return `null` (no broken URLs).
- API catalogue/calculate expose resolved `media` (or `null`).
- Mobile: category filters; step Previous/Next; voiceover via existing WebView; media via `MindfulnessMedia` WebView HTML5 player.

### Drop folder for future published media
- `public/frontend/assets/mindfulness/` (`.gitkeep`) — place files and set optional `media` on catalogue rows when client supplies guided video/audio.

## Modified / new files

**Backend / website**
- `app/Support/ParentingSpirituality/PsContent.php`
- `app/Services/Ps/PsCalculator.php`
- `app/Http/Controllers/Api/V1/PsToolApiController.php`
- `resources/views/frontend/sections/ps/partials/result-body.blade.php`
- `public/frontend/assets/js/yuktione-ps.js`
- `public/frontend/assets/css/yuktione-ps.css`
- `public/frontend/assets/mindfulness/.gitkeep`
- `tests/Feature/Phase20MindfulnessSyncTest.php` (new)

**Mobile**
- `yuktione-mobile-app/src/services/api/psTools.ts`
- `yuktione-mobile-app/src/features/tools/ps/MindfulnessScreen.tsx`
- `yuktione-mobile-app/src/features/tools/ps/MindfulnessMedia.tsx` (new)
- `yuktione-mobile-app/src/features/tools/ps/psShared.tsx`

**Docs**
- `docs/PHASE_20_MINDFULNESS_REPORT.md`
- `docs/phase-20-mindfulness-screenshots/*`
- Updated parity matrix / mobile tracker / master checklist

**Database:** no migration.

## Browser evidence (actual)

Local `http://127.0.0.1:8001`, QA customer session.

| Step | Result |
| --- | --- |
| Open catalogue | 20 practices + category filters |
| Start 1-minute Mindful Pause | Results player loaded |
| Start / Pause / Voiceover / End session | Controls worked; voiceover `aria-pressed`; session summary “Ended early” (~12s) |
| Save result | History shows “1-minute Mindful Pause” |
| API history | Same id `1`, `practice_id=mindful-pause`, `completed_seconds=12` |

Screenshots: `docs/phase-20-mindfulness-screenshots/01-mindfulness-catalogue.png`, `02-mindfulness-player-voiceover.png`, `03-mindfulness-history-saved.png`.

## Test results

```bash
php vendor/phpunit/phpunit/phpunit --filter "Phase20MindfulnessSyncTest|ApiV1PsToolsTest::test_mindfulness|PsToolsTest::test_mindfulness|PsCalculatorTest::test_mindfulness"
```

**13 tests, 737 assertions, OK** (27 existing Maatwebsite Excel deprecations).

```bash
npx tsc --noEmit -p .
npx expo export --platform android --output-dir .tmp-phase20-export
```

Both exit 0.

## Remaining blockers

- Device UI / emulator still Phase 26 (not re-attempted).
- No client-supplied guided video files yet; player is ready and skips missing paths.
- Excel workbook not marked green in-file.

## Excel Row 27 verdict

**PASS** — sync fields restored across website↔mobile API; voiceover delivered; optional video/audio path ready without broken URLs or invented unsupported CMS.
