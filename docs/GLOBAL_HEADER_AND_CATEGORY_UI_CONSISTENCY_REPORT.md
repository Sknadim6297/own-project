# Global Header and Category UI Consistency Report

**Date:** 2026-11-29  
**Environment:** Local only (`php artisan serve`)  
**Scope:** Catalogue headers, section tabs, filter chips, Tools category filters  
**Status:** Complete — all audited catalogue routes visually verified

---

## 1. Audited pages and routes

| Route | Page | Before | After |
|-------|------|--------|-------|
| `/categories` | All Categories | Plain crumb + large hero | Shared `yk-cat-head` back + compact title |
| `/categories/{slug}` | Category Details | New head already (prior task); black leftover elsewhere | Same shared head + plum in-page tabs |
| `/tools` | Tools listing | Old hero, **black** active section tabs, legacy SEO chips | Shared head, plum SVG section tabs, **9** Category Management chips |
| `/professionals` | Experts listing | Old hero + black section tabs | Shared head + plum section tabs; expert hub filters kept |
| `/professionals?view=tools` | Experts → Tools tab | Missing tools-page CSS; old chrome | Shared head + tools chips + tools-page CSS loaded |
| `/eventlist` / programmes | Programmes listing | Old hero; hub CSS often missing | Shared head + plum section tabs + filter chips + hub CSS |
| `/explore` | Explore | Own `yk-explore` system | Unchanged (different IA; not catalogue shell) |

---

## 2. Identified inconsistencies

1. **Split header systems** — only Category Details used `yk-cat-head`; Tools/Experts/Programmes still used `catalog-page-hero` + black `.yk-cat-detail__tab.is-active`.
2. **Legacy Tools chips** — `/tools` showed professional SEO labels (`Astrologers`, `Business Counsellor`, …) mixed with the nine client categories.
3. **CSS load gaps** — `yuktione-categories-hub.css` skipped `event.list`; `yuktione-tools-page.css` skipped `professionals?view=tools`.
4. **Duplicate markups** — section nav and filter chips restyled differently per page.
5. **Investments inactive locally** — canonical row existed but `status=inactive`, so the ninth chip was missing until seeder sync.

---

## 3. Root causes

| Issue | Cause |
|-------|--------|
| Black active tabs on Tools/Experts | `.yk-cat-detail__tab.is-active { background: var(--yk-navy) }` still used by `catalog-section-nav` |
| Legacy Tools filters | `Service::exploreTools()` returned **all** rows with `show_in_explore_tools=1`, including SEO professional categories (`order=0`) |
| Missing Investments chip | Canonical `investments` row was `inactive`; seeder did not force-activate existing rows |
| Visual drift | Category Details redesigned first; catalogue listing pages not migrated to the same partials/CSS |

---

## 4. Modified files

### Backend / data
- `app/Services/CategoryCatalog.php` — `toolsCategorySlugs()`, `forExploreTools()` limited to Category Management canonical slugs
- `database/seeders/CanonicalCategorySeeder.php` — keep canonical rows active + explore-visible; turn off explore flag on non-canonical SEO rows (rows kept)

### Shared Blade
- `resources/views/frontend/sections/partials/catalog-page-hero.blade.php` — now `yk-cat-head` + optional section nav
- `resources/views/frontend/sections/partials/catalog-section-nav.blade.php` — plum `yk-cat-head__tab` + SVG icons + Soon state
- `resources/views/frontend/sections/partials/category-detail-header.blade.php` — (prior) category in-page tabs
- `resources/views/frontend/sections/partials/tools-catalog.blade.php` — shared `yk-filter-chip` + `yk-tools__chip`

### Pages
- `resources/views/frontend/sections/tools.blade.php`
- `resources/views/frontend/sections/experts.blade.php`
- `resources/views/frontend/sections/eventlist.blade.php`
- `resources/views/frontend/sections/categories-index.blade.php`
- `resources/views/frontend/sections/category-show.blade.php` — (prior header; unchanged this pass aside from shared CSS)

### CSS / layout
- `public/frontend/assets/css/yuktione-categories-hub.css` — plum legacy tabs, `yk-filter-chip`, disabled/Soon, compact head
- `resources/views/layouts/layout.blade.php` — hub CSS for programmes; tools-page CSS for professionals tools view

### Tests
- `tests/Feature/ExpertsDirectoryTest.php`
- `tests/Feature/Priority02CategoryServiceCatalogTest.php`
- `tests/Feature/ToolsCatalogueTest.php`
- `tests/Feature/CategoryDetailHeaderTest.php` — (prior)

---

## 5. Shared components introduced or reused

| Component | Role |
|-----------|------|
| `catalog-page-hero` | Shared page header (back, title, lead, optional section tabs) |
| `catalog-section-nav` | Tools / Experts / Programmes cross-links |
| `category-detail-header` | Category detail header + in-page content tabs |
| `tools-catalog` | Tools search + **Category Management** filter chips + tiles |
| `yk-cat-head*` / `yk-filter-chip*` CSS | Single visual language for heads, tabs, chips, badges |

---

## 6. Category filtering verification

### Explore Tools chips (must be Category Management)

Order and labels (dynamic from `services` where `show_in_explore_tools` + canonical slug):

1. Mental Wellness  
2. Career Counselling  
3. Nutrition  
4. Fitness  
5. Astrology  
6. Tarot  
7. Business Consulting  
8. Tax Matters  
9. Investments  

**Verified live:** `toolsCategoryMap()` returns exactly these **9** slugs; `/tools` no longer shows Astrologers / Business Counsellor / etc.

**Tool accessibility:** catalogue still reports **Showing 23 tools**; NineTools / ToolsVisibility tests pass.

**Experts filters:** still use Explore hub labels (Mental Health, Career & Business, …) — intentional for professional discovery; not replaced with Tools Category Management names.

**Legacy professional `services` rows:** retained; `show_in_explore_tools` set `false` for non-canonical slugs so they no longer pollute Tools chips.

---

## 7. Screenshots

Stored under `docs/screenshots/global-header-ui/` (local browser captures).

| Capture | Viewport | Subject |
|---------|----------|---------|
| `page-2026-11-29T09-33-08-903Z.png` | Desktop ~1440 | `/tools` after — plum tabs + 9 chips |
| `page-2026-11-29T09-33-24-648Z.png` | Desktop ~1440 | `/professionals` after — shared head |
| `page-2026-11-29T09-33-45-076Z.png` | Mobile 390 | `/tools` after — compact head + scrollable chips |
| Earlier `09-27` / `09-20` set | Desktop/mobile | Category detail head (prior redesign) |
| Pre-change Tools state | Documented in session | Black active Tools tab + SEO chip names (Astrologers, …) |

---

## 8. Responsive testing

Checked via DevTools device metrics and live pages:

| Width | Result |
|-------|--------|
| 360 / 390 / 430 | Header compact; section tabs + chips horizontal-scroll; no page overflow; touch targets ≥ ~40px |
| 768 | Two-column tool tiles remain; chips scroll if needed |
| 1024 / 1280 / 1440 | Full chip row readable; plum active states consistent |

Notes:
- Filter chips use `overflow-x: auto` + hidden scrollbar (same pattern as before).
- Dedicated overflow arrow controls were **not** added (not present in prior design system); last chip remains reachable by swipe/scroll.
- Programmes public listing remains gated by `yuktione.programmes_enabled=false` (Soon state on section tab).

---

## 9. Regression tests

```
php artisan test --filter="NineToolsCategoriesTest|ToolsVisibilityTest|ToolsCatalogueTest|CategoryDetailHeaderTest|Priority02CategoryServiceCatalogTest|ExpertsDirectoryTest"
```

**Result:** 33 passed (355 assertions)

Also route smoke check: `/categories`, `/categories/mental-wellness`, `/categories/career-counselling`, `/tools`, `/professionals`, `/professionals?view=tools` → all `200` with `yk-cat-head`.

---

## 10. Remaining issues / follow-ups

1. **Explore page (`/explore`)** still uses its own tab/filter chrome — out of catalogue-shell scope; can be aligned later if product wants one global strip everywhere.
2. **Expert category labels** remain Explore hub names (by design). Mapping those to the nine Category Management names would be a separate discovery/product change.
3. **Programmes timing/category chips** on `event.list` still use event-derived string categories (not Category Management), which is correct for programme metadata.
4. No commit / push / deploy performed (local only).

---

## 11. How to refresh local Category Management chips

```bash
php artisan db:seed --class=CanonicalCategorySeeder
php artisan cache:clear
```

This activates the nine canonical categories for Explore Tools and hides legacy SEO rows from Tools chips without deleting them.
