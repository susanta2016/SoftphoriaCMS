# Public Form Email Abuse Protection (Turnstile, caps, anti-relay)

December 2026 hardening (JacobCMS) after Amazon SES reported that a third
party used a public form of allthethingslight.com to send unsolicited email.
Newsletter details: `docs/NEWSLETTER-SIGNUP-DOUBLE-OPT-IN.md`.

## 1. What is protected

Every public, unauthenticated endpoint that emails an address the visitor
types in:

| Endpoint | Per-IP limit | Bot screening | Email to typed address | Caps (per address / site-wide) |
|---|---|---|---|---|
| `POST /newsletter/subscribe` | 3/min, 10/h, 20/day | honeypot, time trap, Turnstile `newsletter_signup` | confirmation link | 1 per 15 min, 3/day / 20/h, 60/day (`config/newsletter.php`) |
| `POST /contact` | 3/10 min, 20/day | honeypot, bans, time trap, Turnstile `contact_form` | **generic** receipt (no message, no name) | 1 per 10 min, 3/day / 20/h, 60/day |
| `POST /poetry-prose/submit` | 3/10 min, 20/day (new `poetry-submit`, was 6/min) | honeypot, **time trap (new)**, Turnstile `poetry_prose_submission` | **generic** receipt (no name/subject) | 1 per 10 min, 3/day / 20/h, 60/day |
| `POST /inspirational-resources/submit` | 3/10 min, 20/day | honeypot, time trap, Turnstile `resource_submission` | **generic** receipt (no name/subject) | 1 per 10 min, 3/day / 20/h, 60/day |
| `POST /register/free`, `/register/pro` | 6/min | honeypot, Turnstile `registration`; name may not contain links or `<>` | welcome + verification (free); "light post received" if a light message is given (free and Pro, before payment) | 3/day / 30/h, 100/day each (`registration`, `registration_light_post`); Pro welcome only after Stripe payment |
| `POST /register/resend-verification` | 3/min | — (only pending accounts, which passed registration) | verification link | 1 per 5 min, 5/day / 30/h, 100/day |

Not in scope: password reset (only to existing accounts; Laravel's own
throttle), guest checkout emails (require a Stripe payment), admin-triggered
mail.

Signed-in members are exempt from Turnstile only when the email goes to their
own account address: always on Poetry/Prose and Resources (the account
address is used, never the typed one); on newsletter, contact and
registration only if the typed address equals their account address —
otherwise they are challenged like a guest, so a throwaway account can't
unlock the forms for strangers' addresses.

## 2. How it works

- **Turnstile** — `App\Shared\Support\Spam\Turnstile` verifies the widget
  token server-side (`siteverify`, secret key, expected action, optional
  hostnames) with Laravel's HTTP client; widget markup is the
  `components/turnstile.blade.php` Blade component. Fails closed: missing
  secret, network error, non-200, wrong action/hostname → rejected, a retry
  message shown, nothing saved or sent. Off unless `TURNSTILE_ENABLED=true`.
- **Caps** — `App\Shared\Support\Spam\OutboundEmailLimiter`, scopes in
  `config/spam.php`. Each limit's check-and-count runs under its own atomic
  cache lock (Redis `SET NX`, 10 s expiry, released in a `finally`; waits at
  most 5 s, then fails closed — no email). A read-only pre-check outside the
  lock turns away requests already over a limit. Verified by forked-process
  tests against real Redis (`OutboundEmailLimiterConcurrencyTest`): without
  the lock, 9 of 24 simultaneous requests passed a cap of 5; with it,
  exactly 5 (and exactly 1 for one address). Keys:
  `outbound-email:<scope>:{cooldown|address-day}:<sha256(address)>`,
  `outbound-email:<scope>:{global-hour|global-day}` and
  `outbound-email-lock:<key>`, all under the cache prefix — scopes never
  share counters. A capped email is skipped and
  logged (no address); the submission is still saved and admins notified.
  A slot is used before sending and never refunded, so failed deliveries
  can't be retried around the caps; all of this mail is sent synchronously
  (no queue retries).
- **Anti-relay** — receipts to typed addresses are sent with no
  visitor-typed variables at all, so even a template that still references
  `{{message}}` can only show the literal token. Admin alerts carry the
  content HTML-escaped (raw in the plain-text part). The full message stays
  on the stored submission.

## 3. Production configuration (required)

**Cache:** `CACHE_STORE=redis` (docs/PRODUCTION-OPERATIONS.md §6 — confirm in
the prod `.env`). All app, queue and scheduler containers use the one `redis`
service and the same `.env`, so they share counters, locks and the cache
prefix. Redis provides the atomic locks the caps rely on; the `array` store
must never be used in production. Redis runs with AOF on, so counters survive
a restart; a `FLUSHALL`/`FLUSHDB` resets every cap window (and sessions and
the queue) — never flush prod Redis.

**Turnstile** (`config/services.php`):

| Variable | Value | Secret? |
|---|---|---|
| `TURNSTILE_SITE_KEY` | widget site key (public, rendered in pages) | no |
| `TURNSTILE_SECRET_KEY` | widget secret key | **yes** — `.env` only |
| `TURNSTILE_ALLOWED_HOSTNAMES` | `allthethingslight.com,www.allthethingslight.com` | no |
| `TURNSTILE_ENABLED` | `true` — set **last** | no |

Order: create the widget → add site key, secret key and hostnames → recreate
the containers → confirm the widget renders → then set `TURNSTILE_ENABLED=true`
and recreate again. Enabled without a secret key rejects every protected
form; enabled without a site key renders no widget, so every guest
submission fails.

Optional caps (defaults): `NEWSLETTER_CONFIRMATION_MAX_PER_HOUR=20`,
`NEWSLETTER_CONFIRMATION_MAX_PER_DAY=60`, `CONTACT_RECEIPT_MAX_PER_HOUR=20`,
`CONTACT_RECEIPT_MAX_PER_DAY=60`. Everything else: `config/spam.php`.

**`.env` takes effect only when containers are created** (`env_file:` in
docker-compose.prod.yml; config is not cached). `config:clear` alone does not
apply a change — recreate app, queue and scheduler, then nginx.

## 4. Migration `2026_12_16_100000_make_public_form_receipt_templates_generic`

Runs automatically during the deploy (`migrate --force`). It:

- touches only the **user** rows of `contact_form_submitted`,
  `poetry_prose_submission_pending`, `inspirational_resource_pending`
  (admin rows and every other template are untouched);
- sets their `available_variables` to `["site_name"]`;
- replaces subject/HTML/text with the new generic default **only** for a row
  that still references a visitor-typed token (`{{message}}`, `{{name}}`,
  `{{submitter_name}}`, `{{subject}}`, …). A row an admin already made
  generic keeps its wording; `is_enabled` is never changed;
- writes a backup of those rows **before** changing anything, to
  `storage/app/private/email-template-backups/2026_12_16_public_form_receipts.json`
  (persistent `softphoria_prod_storage_data` volume; not web-served — only
  `storage/app/public` is linked). If the backup can't be written, the
  migration throws and changes nothing. Updates run in one transaction;
- is safe to re-run: an existing backup is never overwritten, and already
  generic rows are only re-touched for the variable list;
- never touches contact submissions, subscribers or suppressions.

Rollback (`php artisan migrate:rollback --step=1`, only this migration if it
is the last batch) restores the backed-up subject/HTML/text/variables. Admin
wording in the replaced rows is otherwise intentionally discarded: the old
copy depended on visitor-typed values the code no longer supplies, so an
admin who wants custom wording rewrites it using `{{site_name}}` only.

Take the full database backup (§7 step 1) before deploying anyway.

## 5. Privacy Policy text (paste into the prod page)

> **Spam Prevention and Security**
>
> To protect our public forms (newsletter signup, contact, writing and
> resource submissions, and registration) from automated abuse, we use
> Cloudflare Turnstile, a service provided by Cloudflare, Inc. When you use
> one of these forms, Turnstile may process technical information such as
> your IP address, browser and device characteristics and interaction
> signals, in order to tell people apart from automated programs. See
> Cloudflare's Turnstile privacy addendum
> (https://www.cloudflare.com/turnstile-privacy-policy/) and Cloudflare's
> privacy policy (https://www.cloudflare.com/privacypolicy/).
>
> For the same purpose we record the IP address and browser user-agent sent
> with contact and resource submissions, keep short-lived rate-limiting
> counters keyed by IP address and by a one-way hash of the email address
> entered (never the email address itself), which expire within a day, and
> keep a list of email addresses that bounced or reported our email as spam,
> so that we do not email them again.

Have this reviewed with the rest of the policy before launch.

## 6. Remaining risks

- Turnstile protects nothing until the prod keys are set and the flag is on.
- Caps live in Redis: a flush resets them (AOF keeps them across restarts).
- Lock contention (>5 s): fails closed — that email is skipped, the
  submission is still saved. Redis outage: the limiter throws before any
  send, so no email goes out, but the request errors — as every request
  would, since sessions and per-IP limits are in Redis too.
- Resend verification has no Turnstile (only pending accounts, capped).
- Pending registrations: an attacker who solves Turnstile can still register
  a victim's address once (2 emails), bounded by the registration caps.
- Pro registration creates a pending account before payment; only the
  optional "light post received" email (capped) is sent before payment.

## 7. Production deployment checklist (exact commands)

**[HOST]** = run on the EC2 host in `/var/www/allthethingslight`.
**[LOCAL]** = your machine. **[CF]** = Cloudflare dashboard. **[BROWSER]** =
a private window, not logged in. Nothing here was run during development.

```bash
# Shorthand used below [HOST]
DC="docker compose -f docker-compose.prod.yml"
```

1. **Database backup [HOST]**
   ```bash
   mkdir -p ~/backups
   $DC exec -T mariadb sh -c 'exec mariadb-dump -u root -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --triggers "$MARIADB_DATABASE"' \
     | gzip > ~/backups/db-$(date +%F-%H%M)-pre-spam-hardening.sql.gz
   ls -lh ~/backups | tail -1          # non-zero size
   ```
2. **Check current configuration [HOST]** (prints names/values, not secrets)
   ```bash
   grep -E '^(APP_ENV|CACHE_STORE|SESSION_DRIVER|QUEUE_CONNECTION|REDIS_HOST|CACHE_PREFIX)=' .env
   grep -c '^TURNSTILE_' .env           # expect 0 before this release
   $DC exec app php artisan about --only=cache,drivers
   $DC exec redis redis-cli ping        # PONG
   ```
   `CACHE_STORE` must be `redis`. If not, stop and fix that first.
3. **Prepare Turnstile [CF]** — Turnstile → Add widget → hostnames
   `allthethingslight.com`, `www.allthethingslight.com`; widget mode
   *Managed*; pre-clearance off. Copy the site key and secret key into a
   password manager, nowhere else.
4. **Deploy the approved code [LOCAL]** — commit, push `JacobCMS`. GitHub
   Actions builds the image, runs `migrate --force` (step 5), recreates app →
   nginx/queue/scheduler, clears views and reloads PHP-FPM. Watch the run.
5. **Migration (automatic) — verify [HOST]**
   ```bash
   $DC exec app php artisan migrate:status | grep 2026_12_16_100000
   $DC exec app ls -l storage/app/private/email-template-backups/
   ```
6. **Environment variables [HOST]** — edit `.env` (e.g. `nano .env`), add
   ```
   TURNSTILE_SITE_KEY=<site key>
   TURNSTILE_SECRET_KEY=<secret key>
   TURNSTILE_ALLOWED_HOSTNAMES=allthethingslight.com,www.allthethingslight.com
   TURNSTILE_ENABLED=false
   ```
   (`false` for the first pass.)
7. **Apply `.env` (config is not cached; containers must be recreated) [HOST]**
   ```bash
   $DC exec app php artisan config:clear
   $DC up -d --force-recreate app
   $DC ps app                            # wait for "healthy"
   $DC up -d --force-recreate nginx queue scheduler   # nginx too: stale-upstream 502 otherwise
   ```
   Recreate at a quiet time (see the stuck-transaction note in
   docs/PRODUCTION-OPERATIONS.md).
8. **Reload PHP [HOST]** — recreation already starts fresh PHP-FPM; if you
   only cleared caches: `$DC exec app sh -c 'php artisan view:clear && kill -USR2 1'`.
9. **Redis connectivity [HOST]**
   ```bash
   $DC exec app php artisan tinker --execute="Cache::put('healthcheck-spam', 1, 30); echo Cache::get('healthcheck-spam');"
   ```
   Prints `1`.
10. **Enable Turnstile [HOST]** — set `TURNSTILE_ENABLED=true` in `.env`, then
    repeat step 7. Confirm the value without printing secrets:
    ```bash
    $DC exec app php artisan tinker --execute="echo json_encode(['enabled'=>config('services.turnstile.enabled'),'site_key_set'=>filled(config('services.turnstile.site_key')),'secret_set'=>filled(config('services.turnstile.secret_key')),'hosts'=>config('services.turnstile.allowed_hostnames')]);"
    ```
11. **Test each public form [BROWSER]**, using addresses you own:
    newsletter (footer), `/contact`, `/poetry-prose/submit`,
    `/inspirational-resources/submit`, `/register` (free). View source on
    each: `cf-turnstile` with `data-action` = `newsletter_signup`,
    `contact_form`, `poetry_prose_submission`, `resource_submission`,
    `registration`. Each submission succeeds.
12. **Invalid CAPTCHA [BROWSER]** — DevTools → remove the hidden
    `cf-turnstile-response` input (or empty its value) → submit. Expect
    "We couldn't verify that you're not a bot", nothing saved, no email.
    Log line `… discarded as spam` with `reason: turnstile`.
13. **Generic receipts** — the contact/poetry/resource receipts you receive
    contain no message, name or subject. Admin → Email Templates: the three
    "user" receipts read generically.
14. **Admin notifications** — admin inboxes received the contact, poetry and
    resource alerts with the full (escaped) content; Admin → Contact
    Submissions shows the full message.
15. **Monitor [HOST]** for 48 h
    ```bash
    $DC logs --since=1h app | grep -E "Outbound email skipped|discarded as spam|Turnstile|lock timeout"
    $DC exec app sh -c 'tail -n 200 storage/logs/laravel*.log' | grep -E "Outbound email|Turnstile|spam"
    $DC exec app php artisan newsletter:audit-subscribers
    ```
    [AWS console] SES → Account dashboard → bounce and complaint rates;
    reputation metrics. "site-wide limit reached" warnings mean a form is
    under attack (or the caps are too low for real traffic).

Rollback: `TURNSTILE_ENABLED=false` + step 7 switches Turnstile off without
a deploy. Code: redeploy the previous commit; the receipt templates:
`$DC exec app php artisan migrate:rollback --step=1` (only if this migration
is the last batch — check `migrate:status` first).
