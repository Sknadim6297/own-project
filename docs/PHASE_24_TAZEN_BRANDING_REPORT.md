# Phase 24 — Tazen branding cleanup

Excel rows:

- Row 18: “still tazen word comes in email”
- Row 56: “Tazen display”

## Verdict

User-facing email copy, sender name, and live pages already resolved to **YuktiOne**. This phase removed the remaining places a Tazen wordmark could still be shown, and aligned visible labels with the approved spelling.

Excel rows stay **partial** until a production mailbox send is confirmed. Local templates do not contain the word Tazen. Production `MAIL_FROM_NAME` was not changed on any server.

## Classification

| Kind | Examples | Action |
| --- | --- | --- |
| User-facing branding | Invoice fallback `tazen_logo.png`, public `tazen-favicon.png`, alt/aria “Yuktione”, `APP_NAME` fallback `Laravel` | Replaced or removed |
| Internal identifiers | CSS `tazen.css`, classes `tazen-footer`, Blade namespace `x-tazen-v2`, Vite entry `tazen-v2/panel.js` | Preserved |
| Historical records | Filepath comments under old `tazen_marge_code` paths, legal audit docs | Preserved |
| CMS display safety | Homepage FAQ/benefits `str_ireplace` of stored “Tazen” | Preserved (renders YuktiOne) |
| Database content | Text-column scan | No rows contained “tazen” |
| Third-party | Vendor, node_modules | Not modified |

## Email

Mailables and notification views under `resources/views/emails` use the YuktiOne layout, logo, and `config('yuktione.name')`. `config/mail.php` default from-name is YuktiOne. `.env.example` documents `APP_NAME=YuktiOne` and warns against `support@tazen.in`.

Local `.env` already has `APP_NAME=YuktiOne` and `MAIL_FROM_NAME="${APP_NAME}"`. The from-address does not contain “tazen”. SMTP credentials were not changed.

## Logo

Approved asset remains `public/frontend/assets/Yuktione_logo.png` (filename kept so existing tests and URLs stay valid).

Removed unused public files that still rendered the old TaZeN mark:

- `public/customer-css/assets/images/tazen_logo.png`
- `public/tazen-favicon.png`

Customer invoice PDF/print no longer falls back to that logo.

## Database

Read-only scan of application text columns found **no** stored “tazen” values. No update or rollback was required. User journals, chats, bookings, and invoices were not rewritten.

## Not renamed

Route names, middleware, database tables, and stylesheet/component filenames that include “tazen” stay as technical identifiers.

## Tests

`php artisan test --filter=PasswordResetBrandingTest`

Covers forgot/reset pages, reset emails, mail config, app-name fallback, and absence of the old logo files.
