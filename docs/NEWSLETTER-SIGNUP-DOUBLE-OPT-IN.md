# Newsletter Signup, Double Opt-in & Email Suppression

Remediation of 2026-12-15 (JacobCMS), prompted by Amazon SES pausing sending
(complaint rate 0.64%, bounce rate 0.91%, **no newsletter campaigns ever
sent** — so all feedback came from transactional email). Companion docs:
`docs/SES-SNS-SETUP.md` (feedback loop), `docs/NEWSLETTER-MARKETING.md`
(campaign module).

## 1. Signup flow

`POST /newsletter/subscribe` → `NewsletterController::subscribe()` →
`SubscribeToNewsletterAction`.

Spam defences, in order:

1. **Per-IP limits** — limiter `newsletter-subscribe` (AppServiceProvider):
   3/min, 10/hour, 20/day (`config/newsletter.php` → `signup_limits`). A
   limited request gets HTTP 429 and nothing is saved or sent.
2. **Honeypot** `hp_website` — off-screen, `aria-hidden`, `tabindex=-1`,
   password-manager ignore attributes. Filled → silently discarded.
3. **Validation** (`email`, max 255).
4. **Time trap** (`FormTimeTrap`, same as Contact Us) — the form carries an
   encrypted render timestamp; missing/forged/under 3 s → silently discarded.
   **Cloudflare Turnstile** (`App\Shared\Support\Spam\Turnstile`, when
   `TURNSTILE_ENABLED=true`) — the widget token is verified server-side
   against `siteverify` with the secret key, expected action
   `newsletter_signup` and optional hostnames. Fails closed (no secret, network
   error, non-200, wrong action/hostname). A failure shows a retry message;
   nothing saved or sent.
5. **Suppression** — a subscriber row that is bounced/complained/suppressed/
   invalid, or any non-unsubscribe entry on `newsletter_suppressions`, is
   refused (nothing written, nothing sent).
6. **Per-address confirmation-email caps** — at most 1 email per 15 min and 3
   per 24 h per address, whoever submits (`confirmation.resend_*`; keyed by a
   hash of the address in the cache). A capped request keeps the link already
   sent — no token rotation, no email.
   **Site-wide caps** — at most `confirmation.global_max_per_hour` (20) and
   `global_max_per_day` (60) confirmation emails in total, across all IPs and
   addresses (env `NEWSLETTER_CONFIRMATION_MAX_PER_HOUR/_PER_DAY`). Reaching
   one logs a warning; the visitor still gets the generic message. All caps
   are enforced by the shared `OutboundEmailLimiter` (check-and-count under
   a per-limit Redis lock — see docs/PUBLIC-FORM-SPAM-PROTECTION.md); per-address caps
   are counted first so hammering one address can't drain the global budget.

**Every outcome shows the same message** (`NewsletterController::GENERIC_SIGNUP_MESSAGE`),
so the form can't reveal whether an address is subscribed, bounced or
complained. Discards are logged as `Newsletter signup discarded as spam` with
the reason and a truncated IP hash only.

On an accepted signup: `status = pending`, `consented_at = now()`,
`confirmed_at = null`, a 64-char random token is emailed and only its SHA-256
is stored, expiring after `confirmation.token_ttl_hours` (48).

## 2. Confirmation flow (two steps)

| Request | Route | Does |
|---|---|---|
| `GET /newsletter/confirm/{token}` | `newsletter.confirm` (10/min/IP) | **Read-only.** Valid token → page with a "Confirm Subscription" button (plain HTML form, no JS). Expired / invalid-or-used → explanatory page. Changes nothing, sends nothing. `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, noindex. |
| `POST /newsletter/confirm` (token in body) | `newsletter.confirm.store` (CSRF, 10/min/IP) | Re-validates the token, then a single conditional `UPDATE … WHERE id=? AND status='pending' AND confirmation_token_hash=?` inside a transaction with a row lock. Exactly one concurrent request can win; the loser gets the "couldn't confirm" page and nothing is sent. |

Email security scanners that prefetch links therefore can't subscribe anyone.
(A scanner that renders the page *and* clicks buttons could in theory still
submit the POST — see residual risks in §6.)

On success: `status = subscribed`, `confirmed_at = now()`, `unsubscribed_at =
null`, token hash/expiry cleared (single-use), a plain unsubscribe on the
suppression list is lifted, and `newsletter_subscribed` is sent **once**.
An expired token POSTed is consumed and refused. A row suppressed after signup
(e.g. its confirmation email bounced) cannot be confirmed.

### Timestamp semantics

| Column | Meaning |
|---|---|
| `consented_at` | When the visitor submitted the signup form (latest accepted submission). Never changed by confirmation. |
| `confirmed_at` | When they pressed "Confirm Subscription". |
| `created_at` | First time the row was created. |

Legacy data, deliberately **not** back-filled:

- Rows confirmed before 2026-12-15: the old GET handler overwrote
  `consented_at` with the confirmation time, so for them `consented_at ≈
  confirmed_at`; `created_at` is the best evidence of the original signup.
- Rows still pending from before 2026-12-15 have `consented_at = null` (old
  signup nulled it). If they confirm now, `consented_at` stays null —
  `confirmed_at` is their consent record.
- `subscribed` rows with `confirmed_at = null` pre-date double opt-in
  (single opt-in, 2026-08-19 → 2026-09-14) or were added by an admin with
  attested consent. They remain sendable; see §6.

## 3. Email inventory (all go through Amazon SES)

"Typed address" = the recipient is whatever an anonymous visitor typed — the
main complaint/bounce risk, since a bot can type anyone's address.
"Gated" = skipped when the address is suppressed for hard/soft bounce,
complaint or invalid (`TemplatedMailer::send()`).

| Email (template key) | Trigger | Recipient | Risk | Gated |
|---|---|---|---|---|
| `newsletter_confirmation` | Footer signup | Typed address | **High** | Yes + signup refuses suppressed + per-address caps |
| `newsletter_subscribed` | Explicit POST confirmation | Confirmed subscriber | Low | Yes |
| `user_registered` + `email_verification` | Free registration | Typed address (2 emails) | **High** | Yes |
| `pro_member_registered` + `email_verification` | Pro registration (after payment) | Purchaser | Medium | Yes |
| `email_verification` | Resend verification / email change | Account owner / new address | Medium | Yes |
| `password_reset` | Forgot password | Existing account email | Medium | **No** (via `renderAsMailable()`; security email) |
| `contact_form_submitted` (user copy) | Contact form / widget | Typed address | **High** | Yes |
| `inspirational_resource_pending` | Resource submission | Typed address | **High** | Yes |
| `poetry_prose_submission_pending` | Poetry/Prose submission | Typed address | **High** | Yes |
| `inspirational_resource_published`, `poetry_prose_submission_approved` | Admin approval | Submitter | Medium | Yes |
| `order_confirmation`, `guest_download_access` | Stripe payment | Purchaser | Low | Yes |
| `new_music_published`, `new_podcast_episode_published`, `new_inspirational_resource_published` (`SendNewContentAlertJob`) | Album/Single/episode/resource goes live | **All Active members** (bulk) | **Medium-High** | Yes |
| `gratitude_journal_reminder` | Scheduler, per member preference | Opted-in members | Medium | Yes |
| `gratitude_journal_submitted`, `light_post_submitted`, `review_published`, `*_flagged` (user copy) | Member actions | Member | Low | Yes |
| Admin copies (`contact_form_submitted`, `*_submitted`, `*_flagged`) | Various | Admin users | Internal | Yes |
| Contact submission Reply | Admin manual reply (flag-gated) | Contact submitter | Low | No (admin decision) |
| SMTP test mail (`Mail::raw`, Settings) | Admin button | Admin-typed address | Internal | No |
| Newsletter campaigns / test sends | Admin (module off in prod) | `sendable()` subscribers only / admin-typed | — | Own checks: status + suppression re-checked at send |

## 4. Configuration (`config/newsletter.php`)

`confirmation.token_ttl_hours` (env `NEWSLETTER_CONFIRMATION_TTL_HOURS`, 48),
`confirmation.resend_cooldown_minutes` (15), `confirmation.resend_max_per_day`
(3), `signup_limits.*`, `soft_bounces.threshold` (3) / `window_days` (30),
`transactional_suppression.enabled` (env `TRANSACTIONAL_SUPPRESSION_ENABLED`,
true), `.reasons`, `.exempt_templates`.

Turnstile: `config/services.php` → `turnstile` (env `TURNSTILE_ENABLED`,
`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_ALLOWED_HOSTNAMES`).
Read-only lookup of one reported address (prints no address or token):
`php artisan newsletter:audit-subscribers --lookup=<address>`.

## 5. Deployment (JacobCMS)

Pushing to `JacobCMS` auto-deploys (build, migrate, recreate, view:clear).

1. Review, commit, push (owner only).
2. Migration `2026_12_15_100000_create_ses_feedback_events_table` runs
   automatically: **additive new table only**, no existing data touched.
   Rollback: `php artisan migrate:rollback --step=1` (drops only that table;
   the webhook would then fail on bounces until the code is also reverted, so
   revert code + migration together).
3. No seeder needed — the email templates are unchanged. Make sure the
   `newsletter_confirmation` template body (admin → Email Templates) says
   the link opens a page where they must press **Confirm Subscription**.
4. Turnstile (added after the AWS sample of 2026-12-08): create a Turnstile
   widget for `allthethingslight.com` in the Cloudflare dashboard (works
   without proxying the site through Cloudflare), then set in the prod
   `.env`: `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`,
   `TURNSTILE_ALLOWED_HOSTNAMES=allthethingslight.com,www.allthethingslight.com`,
   `TURNSTILE_ENABLED=true`, then recreate the containers (`.env` is read at
   container creation — see docs/PUBLIC-FORM-SPAM-PROTECTION.md §7). Set the keys
   before the flag — enabled without a secret rejects every signup.
5. After deploy: run the read-only audit
   `docker exec softphoria_app php artisan newsletter:audit-subscribers`
   and keep the output for the AWS case. Open a confirmation link from a test
   signup with an address you own and check GET shows the button and only the
   POST subscribes.
6. Verify the SES identity-level Bounce/Complaint notifications point at the
   SNS topic (`docs/SES-SNS-SETUP.md` step 2) — without it transactional
   feedback never reaches the app.

Code rollback: revert the commit; links already emailed keep working (the
GET URL is unchanged — with old code a GET would confirm again).

## 6. Residual risks

- A scanner that fully renders pages *and* clicks buttons could submit the
  confirmation POST. Rare; Turnstile protects the signup, not the confirm page.
- Rate limits/caps use the cache (Redis); a cache flush resets them.
- `subscribed` rows without `confirmed_at` (single opt-in era / admin adds)
  are still sendable. Before any campaign, consider a re-permission campaign
  or excluding them (`whereNotNull('confirmed_at')`) — a business decision.
- New-content alerts mail every Active member with no per-user opt-out — the
  likeliest recurring complaint source among member email. Recommend adding
  an opt-out preference + unsubscribe link.
- Contact/resource/poetry autoreplies and registration still email
  typed addresses (now with suppression gating + their existing spam
  defences). Consider removing the user-copy autoreplies if not essential.
- Password reset is not suppression-gated by design.
