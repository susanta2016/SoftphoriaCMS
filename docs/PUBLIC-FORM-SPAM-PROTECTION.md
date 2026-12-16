# Public Form Email Abuse Protection — softphoria.com (develop)

Port of the allthethingslight.com (JacobCMS) December 2026 hardening, adapted
to this codebase and to softphoria.com's Namecheap shared hosting. Goal: no
public form can be used to make this site send email to an arbitrary address.

## 1. What is protected

| Form | Endpoint | Turnstile action | Email to the typed address | Cap scope |
|---|---|---|---|---|
| Newsletter (footer + blog box) | `POST /newsletter/subscribe` | `newsletter_signup` | confirmation link | `newsletter_confirmation` (config/newsletter.php) |
| Contact Us (page form, CMS section, side widget, popup) | `POST /contact` | `contact_form` | generic receipt | `contact_receipt` |
| Registration | `POST /register` | `registration` | welcome + verification | `registration` |
| Resend verification | `POST /verify-email/resend` | — (pending accounts only) | verification link | `verification_resend` |

Unchanged and still in front of all of these: honeypot (`hp_website`),
FormTimeTrap (newsletter, contact), per-IP route throttles, ContactBan.

## 2. How it works

- **Turnstile** (`App\Shared\Support\Spam\Turnstile`, config `services.turnstile`):
  the token is verified server-side against Cloudflare's siteverify with the
  secret key, the expected action and (optionally) hostname. Fails closed.
  Guests always; signed-in members too when they type an address other than
  their own. A failure is shown to the visitor ("We couldn't verify…") so a
  person can retry; nothing is saved or emailed.
- **Lazy widget**: `resources/views/components/turnstile.blade.php` renders only
  a placeholder. `resources/js/app.js` loads Cloudflare's script and renders a
  form's widget the first time the visitor points at / focuses that form, and
  holds the submit until the token is ready. Pages carry up to four protected
  forms, so nothing runs on page load. The fetch()-based widget and popup reset
  the widget after each request (tokens are single-use).
- **OutboundEmailLimiter** (`config/spam.php`): per-address cooldown + daily cap
  and site-wide hourly + daily caps, each check-and-count under an atomic cache
  lock. Slots are never refunded. A capped request still completes for the
  visitor (contact message saved, admins notified); only the email to the
  typed address is skipped and logged (no address in the log).
- **Anti-relay contact receipt**: the receipt gets no visitor-typed values,
  only `{{site_name}}`. The admin alert still carries the full (escaped)
  message. Registration names may not contain links or `<`/`>`.

## 3. Production configuration (Namecheap)

**Cache store** — the caps need a cache store with atomic locks shared by all
PHP processes. `file` and `database` both qualify (`database` needs the
`cache` + `cache_locks` tables, which the default migrations create); `array`
must never be used. The app's default when `CACHE_STORE` is unset is
`database`. Check: `grep '^CACHE_STORE=' .env`.

**Turnstile** (`.env`):

| Variable | Value | Secret? |
|---|---|---|
| `TURNSTILE_SITE_KEY` | widget site key | no |
| `TURNSTILE_SECRET_KEY` | widget secret key | **yes** — `.env` only |
| `TURNSTILE_ALLOWED_HOSTNAMES` | `softphoria.com,www.softphoria.com` | no |
| `TURNSTILE_ENABLED` | `true` — set **last** | no |

Enabled without a secret key rejects every protected form; enabled without a
site key renders no widget, so every guest submission fails.

Optional caps (defaults): `NEWSLETTER_CONFIRMATION_MAX_PER_HOUR=20`,
`NEWSLETTER_CONFIRMATION_MAX_PER_DAY=60`, `CONTACT_RECEIPT_MAX_PER_HOUR=20`,
`CONTACT_RECEIPT_MAX_PER_DAY=60`. Everything else: `config/spam.php`.

## 4. Migration `2026_12_16_100000_make_contact_receipt_template_generic`

Touches only the `contact_form_submitted` **user** row: sets its variables to
`["site_name"]`, and replaces subject/HTML/text with the new generic default
only if they reference a visitor-typed token (`{{message}}`, `{{name}}`, …).
Backup first to `storage/app/private/email-template-backups/2026_12_16_contact_receipt.json`;
`migrate:rollback --step=1` restores it. `is_enabled` and the admin row are
never changed. Then `EmailTemplateSeeder` upgrades a never-edited receipt to
the new wording and syncs the editor's variable lists.

## 5. Deployment checklist (softphoria.com)

Run in `~/softphoria-cms` on the server unless marked.

1. **Backup the database** (cPanel → Backup, or `mysqldump`).
2. **Cloudflare [CF]** — Turnstile → Add widget → hostnames `softphoria.com`,
   `www.softphoria.com`; mode *Managed*; pre-clearance off. Keep the keys in a
   password manager.
3. **Deploy code**: `git pull` (develop), `composer install --no-dev -o` if
   dependencies changed (none in this change), then `npm run build`
   (app.js changed — the build lands live via the `public_html/build` symlink).
4. **Migrate + seed**:
   ```bash
   php artisan migrate --force
   php artisan db:seed --class=EmailTemplateSeeder --force
   ```
5. **`.env`**: add the four `TURNSTILE_*` values with `TURNSTILE_ENABLED=false`
   first; then `php artisan config:clear && php artisan view:clear` (and
   `config:cache` if the site normally runs cached config).
6. **Enable**: set `TURNSTILE_ENABLED=true`, clear/cache config again.
7. **Test [BROWSER, private window]** with addresses you own: footer newsletter,
   `/contact`, the side Contact Us tab, a "Let's Talk" popup, `/register`.
   Each succeeds. View source: a `data-turnstile` placeholder with the right
   `data-action`; no `challenges.cloudflare.com` script until you use a form.
8. **Receipt**: the contact receipt you receive has no name/message.
9. **Privacy Policy**: `LegalPagesSeeder` never overwrites an edited page — in
   Admin → Pages → Privacy Policy, add the three Turnstile / anti-spam
   passages from `resources/legal/privacy-policy.html` (§2 "Bot-protection
   signals", §4 "Bot-protection provider", §6 "Anti-spam counters").
10. **Monitor** `storage/logs/laravel.log` for `discarded as spam`,
    `Turnstile`, `Outbound email skipped`. "site-wide limit reached" warnings
    mean a form is under attack (or the caps are too low).

Rollback: `TURNSTILE_ENABLED=false` + config clear turns Turnstile off without
a deploy.

## 6. Remaining risks

- Caps live in the cache: clearing the cache store (`cache:clear`) resets
  every cap window.
- Forgot-password emails go only to existing accounts and use Laravel's own
  per-address throttle; they are not behind Turnstile.
- A real visitor whose browser blocks challenges.cloudflare.com can't submit
  the protected forms while Turnstile is enabled.
