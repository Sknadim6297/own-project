# Production service catalogue migration (9 × 45)

**Source:** `requirments/html/YuktiOne Service Catalogue.html` (developer logic table)  
**Code authority:** `App\Support\Catalogue\YuktiOneServiceCatalogue`  
**Command:** `php artisan yuktione:sync-service-catalogue`

## Safety rules

- **No hard deletes** of `services`, `sub_services`, `professionals`, bookings, rates, or availability.
- **Idempotent:** upsert by canonical `slug`; re-running updates names, `booking_mode`, `whatsapp_code`, and display order only.
- **Preserves IDs** when a hub/sub row already exists (including legacy slug rename, e.g. `nutrition` → `nutrition-and-diet` on the same row when safe).
- **Legacy hubs** (`nutrition`, `fitness`, `tax-matters`, `investments`, `tarot`): `show_on_homepage = 0` only.
- **Professionals:** explicit rules in `YuktiOneCatalogueProfessionalMapping`; unmapped professionals are **unchanged** and listed in the JSON report.
- **Bookable consultation service IDs** on `professional_services` are **not** repointed to hub rows.

## Pre-check (SQL)

```sql
SELECT COUNT(*) FROM services;
SELECT COUNT(*) FROM sub_services;
SELECT COUNT(*) FROM professionals;
SELECT slug, name, show_on_homepage FROM services WHERE slug IN (
  'mental-wellness','nutrition-and-diet','physical-fitness','career-counselling',
  'business-consulting','tax-consulting','finance-and-investments','astrology','tarot-reading',
  'nutrition','fitness','tax-matters','investments','tarot'
);
```

## Local / staging

1. `php artisan migrate` (adds `booking_mode`, `whatsapp_code`).
2. `php artisan yuktione:sync-service-catalogue` (dry run).
3. Review report under `storage/app/catalogue-sync/reports/`.
4. Apply locally with a backup path:  
   `php artisan yuktione:sync-service-catalogue --apply --confirm=sync-yuktione-catalogue-v1 --backup=C:\path\to\dump.sql`

## Production (do not run until review sign-off)

1. **Full database backup** (verify file exists on disk).
2. Deploy code + migration only (no auto-seed on deploy).
3. Dry run on production:  
   `php artisan yuktione:sync-service-catalogue`
4. Review mapping counts (mapped vs unmapped) and affected hub/sub actions.
5. **Single apply:**  
   `php artisan yuktione:sync-service-catalogue --apply --confirm=sync-yuktione-catalogue-v1 --backup=/secure/yuktione-pre-catalogue-YYYYMMDD.sql`
6. Post-check SQL:

```sql
SELECT slug, name, booking_mode, show_on_homepage FROM services
WHERE slug IN ('mental-wellness','nutrition-and-diet','physical-fitness','career-counselling',
  'business-consulting','tax-consulting','finance-and-investments','astrology','tarot-reading')
ORDER BY display_order;
SELECT COUNT(*) FROM sub_services WHERE whatsapp_code IS NOT NULL;
```

7. **One focused verification:** open `/categories/mental-wellness`, confirm All + 6 chips, booking CTA mode, and registration API `/api/v1/professional/auth/register/catalogue-subcategories?category_slug=mental-wellness`.

## Rollback / inactive strategy

- **Reactivate legacy hub homepages:**  
  `UPDATE services SET show_on_homepage = 1 WHERE slug IN ('nutrition','fitness','tax-matters','investments','tarot');`
- **Reactivate old expert categories:**  
  `UPDATE expert_categories SET is_active = 1, show_on_customer = 1 WHERE slug IN (...);`  
  (use pre-migration backup list of slugs)
- **Catalogue rows:** leave in place (inactive flags only); restore from backup if a full rollback is required.
- **Column rollback:** `php artisan migrate:rollback` for `2026_12_29_120000_add_yuktione_catalogue_fields` only if no code depends on `booking_mode` / `whatsapp_code`.

## Surfaces using synced data

- Public category pages: `CategoryHub` + `catalogue_subs` chips (`?sub=` filter).
- Registration API: `/api/v1/professional/auth/register/options` (9 categories), `/api/v1/professional/auth/register/catalogue-subcategories`.
- Admin / resubmission / mobile: consume the same `services` + `sub_services` rows after sync (run sync on local and production so slugs align).