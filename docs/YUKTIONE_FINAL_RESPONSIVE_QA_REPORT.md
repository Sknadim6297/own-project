# Responsive QA report — 2026-11-29 remediation

Local app: `http://127.0.0.1:8000/tools`, signed in as a temporary QA customer who was deleted afterwards.

## Measured

Tools catalogue horizontal overflow (`documentElement.scrollWidth` versus the viewport):

| Width | Page overflow |
|---|---|
| 360 | No |
| 390 | No |
| 430 | No |
| 768 | No |
| 1024 | No |
| 1280 | No |
| 1440 | No |

At 360px the category tab list itself scrolls. The page does not. The header uses the menu button. At 1440px the header shows Explore, Tools, Experts, and Programmes.

Screenshots were captured for the tools catalogue at 360px and 1440px (`tools-360.png`, `tools-1440.png` in the browser screenshot folder). The other five widths were measured, not individually screenshotted.

## Also loaded

- `/professionals` — HTTP 200
- `/tools/pfm/emergency-fund` — HTTP 200
- `/tools/ps/values-finder` — HTTP 200, and the HTML did not contain “Rank”
- `/forgot-password` — HTTP 200
- `/tools/water-intake` — goal, log, history, and summary were visible
- `/tools/ps/mindfulness` — 20 practices, then the player

## Not screenshotted at every width

Emergency Fund, Values Finder, Water, Mindfulness, Experts, homepage, booking, payment, professional onboarding, and admin screens were not captured at all seven widths. Console and network panels were not recorded as a formal log. The pages that were opened returned their expected content and did not show a failed navigation.
