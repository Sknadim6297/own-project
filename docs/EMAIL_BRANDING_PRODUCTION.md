# YuktiOne outbound email — production configuration

Customer-facing email branding is centralized in `config/yuktione.php` and `App\Support\EmailBranding`.  
SMTP transport, usernames, and passwords are **not** changed by branding work.

## Required production `.env` values

| Variable | Purpose | Guidance |
|----------|---------|----------|
| `MAIL_FROM_NAME` | Sender display name in the **From** header | Set to `YuktiOne` (or `${YUKTIONE_NAME}`). **Do not** use legacy `Tazen`. |
| `MAIL_FROM_ADDRESS` | Authorized SMTP **From** / envelope sender | Keep the mailbox your provider authorizes (may remain a legacy domain until DNS/mailbox migration). Display name is independent of this address. |
| `MAIL_USERNAME` / `MAIL_PASSWORD` | SMTP auth | **Preserve** existing credentials. |
| `YUKTIONE_NAME` | Brand string in subjects and templates | `YuktiOne` |
| `YUKTIONE_SUPPORT_EMAIL` | Support link in footers (`info@yuktione.in`) | Public support inbox; distinct from SMTP auth address when needed. |
| `YUKTIONE_PUBLIC_URL` | Site link in headers/footers | `https://yuktione.in` |

`config/mail.php` defaults `mail.from.name` to `env('MAIL_FROM_NAME', env('YUKTIONE_NAME', 'YuktiOne'))`.

## What the application sets automatically

Active mailables and mail notifications call `EmailBranding::applyFrom()` or set `Envelope` `from` using `EmailBranding::fromName()` with `config('mail.from.address')`.  
Subjects use `EmailBranding::subject('…')` → `Title — YuktiOne`.

## After changing mail-related `.env` on a server

```bash
php artisan config:clear
php artisan config:cache   # production only, if you use config caching
```

## Local development only

- Browser previews: `/dev/email-previews` (registered only when `APP_ENV=local`).
- Log capture: `/dev/email-previews/capture?slug=professional-approved-mailable` writes to the log mailer (`storage/logs/laravel.log`), not SMTP.

### Production safety for preview routes

1. `routes/web.php` wraps `dev/email-previews` in `if (app()->environment('local'))` — routes are **never registered** when `APP_ENV` is not `local`.
2. `App\Http\Controllers\Dev\EmailTemplatePreviewController` calls `abort_unless(app()->environment('local'), 404)` as a second guard.

### Local verification checklist (log mailer)

After `MAIL_FROM_NAME=YuktiOne` and `php artisan config:clear`, capture:

`/dev/email-previews/capture?slug=professional-approved-mailable`

Confirm in `storage/logs/laravel.log`:

| Check | Expected |
|-------|----------|
| **From** | `YuktiOne <your-authorized-smtp-address>` (display name YuktiOne; address unchanged) |
| **Subject** | `Your {profile} profile is approved — … — YuktiOne` |
| **Logo** | `Yuktione_logo.png`, alt YuktiOne |
| **Body** | YuktiOne expert network, career/specialization copy |
| **Footer** | YuktiOne / yuktione.in (approved template uses pink footer strip) |

## Optional future migration (ops)

When a YuktiOne-domain mailbox is authorized on SMTP:

1. Update `MAIL_FROM_ADDRESS` (and IMAP if used) to that mailbox.
2. Keep `MAIL_FROM_NAME=YuktiOne` and `YUKTIONE_SUPPORT_EMAIL=info@yuktione.in` unless product directs otherwise.
3. Clear/config-cache as above.

## Unused / do not enable without review

- `app/Mail/WelcomeMail.php`, `ErrorNotificationMail.php` — empty stubs.
- `php artisan test:email` — sends to a hard-coded external address; not for production.