# SES / SNS Bounce & Complaint Setup

Amazon SES is already the production mailer (`MAIL_MAILER=ses`,
`config/services.php` `ses`). This documents the one-time AWS console setup
required for the bounce/complaint feedback loop to reach
`App\Http\Controllers\Newsletter\SesWebhookController` (`POST /webhooks/ses`).

No AWS console configuration is performed by the application or its deploys — the
application code (webhook, signature verification, suppression) is ready to
receive events, but SES/SNS must still be wired up per the steps below before
any real event will arrive.

## Steps

1. **Create an SNS topic** in the same region as SES sending (production
   currently uses `us-east-2` — see `AWS_DEFAULT_REGION`). Standard topic,
   e.g. `softphoria-ses-events`.

2. **Configure SES feedback for ALL mail, not just campaigns.** Transactional
   email (registration, verification, contact autoreplies, newsletter
   confirmation) goes out through Website Setup → Email (SES SMTP) **without a
   configuration set**, so its bounces/complaints only reach the webhook via
   the **identity-level** notifications: SES console → Verified identities →
   the sending domain → **Notifications** tab → set **Bounce** and
   **Complaint** feedback to the SNS topic from step 1 (include original
   headers optional). Campaign mail additionally uses the configuration set in
   `NEWSLETTER_SES_CONFIGURATION_SET` (event destination → same topic, Bounce +
   Complaint, optionally Delivery/Open/Click). Receiving the same event via
   both paths is safe — it is de-duplicated by SES `feedbackId`.

3. **Subscribe the webhook to the topic**: SNS console → the topic → **Create
   subscription** → protocol `HTTPS`, endpoint
   `https://<production-domain>/webhooks/ses`. The endpoint must be reachable
   over HTTPS from the public internet — no new port or infrastructure change
   is needed, it's served by the existing nginx/app containers.

4. **Confirm the subscription**: SNS sends a `SubscriptionConfirmation`
   message to the endpoint immediately after step 3.
   `SesWebhookController` verifies its signature and automatically requests
   the `SubscribeURL` itself — no manual "click to confirm" step is needed,
   but confirm in the SNS console that the subscription status changes from
   "Pending confirmation" to "Confirmed".

5. **(Recommended) Set `SES_SNS_TOPIC_ARN`** in production's `.env` to the
   topic's ARN from step 1. The webhook always verifies the AWS signature
   first; this additional check rejects a genuine-but-wrong SNS topic (signing
   proves a message came from *some* AWS account's SNS topic, not
   specifically this one).

6. **Test a bounce** (staging, or production with SES's simulator only —
   never a real subscriber's address): sign up through the footer form with
   `bounce@simulator.amazonses.com`, or use the SES console's simulator. The
   confirmation email bounces; confirm the address now appears in the
   suppression list (admin: Newsletter Subscribers → the row is **Suppressed
   (hard bounce)**) and `php artisan newsletter:audit-subscribers` shows one
   more `hard_bounce` and one `ses_feedback_ledger` event.

7. **Test a complaint**: same, with `complaint@simulator.amazonses.com`.
   The address becomes **Suppressed (spam complaint)**.

8. **Confirm suppression holds**: submit the same simulator address through
   the footer form again. The visitor sees the normal generic message, but no
   row changes and **no email is sent** (also logged as `Templated email
   skipped: recipient is on the suppression list` if anything else tries).

9. **Confirm marketing sends exclude pending/suppressed addresses**: they
   query through `NewsletterSubscriber::sendable()` (status `subscribed` AND
   not on `newsletter_suppressions`) and are re-checked at send time — see
   `tests/Feature/Newsletter/NewsletterSendableScopeTest.php` and
   `TransactionalSuppressionTest.php`.

## How feedback is processed (2026-12-15)

| SES event | Effect |
|---|---|
| Bounce, `Permanent` | Immediately: subscriber row (if any) → `bounced`; address added to `newsletter_suppressions` (reason `hard_bounce`) even with no subscriber row (e.g. a registration email). |
| Bounce, `Transient` / `Undetermined` | Recorded only. `newsletter.soft_bounces.threshold` (3) within `window_days` (30) → reason `soft_bounce`, subscriber → `bounced`. Never downgrades a stronger existing reason. |
| Complaint (any type) | Immediately: subscriber → `complained`; reason `complaint`. |
| Delivery/Open/Click/… | Campaign reporting only (Newsletter Marketing). |

- **Idempotency**: every (event, recipient) is written first to
  `ses_feedback_events` with a unique `dedupe_key` built from the SES
  `feedbackId` (falling back to the SNS `MessageId`). A redelivery, or the same
  event arriving via identity notifications *and* a configuration set, is
  logged as a duplicate and skipped. Each recipient is processed in its own
  DB transaction, so a failure rolls back its ledger row and SNS's retry
  processes it again.
- **Privacy**: the ledger stores a SHA-256 of the normalized address, never the
  address. Webhook logs carry SNS message id, event type and subscriber id —
  never the payload or address.
- **Failures are observable**: an unverifiable message → 400 + warning log; a
  processing exception → `Newsletter SES webhook: failed to process
  notification` error log with the message id, then HTTP 500 so SNS retries.
- **What suppression blocks**:
  - Newsletter marketing: every reason, including a plain unsubscribe.
  - Public newsletter signup: every reason except a plain unsubscribe
    (double opt-in may lift that one only).
  - Transactional email via `TemplatedMailer::send()` (registration,
    verification, contact autoreply, submissions, newsletter confirmation…):
    `hard_bounce`, `soft_bounce`, `complaint`, `invalid` only — configurable in
    `config/newsletter.php` → `transactional_suppression` (kill switch
    `TRANSACTIONAL_SUPPRESSION_ENABLED=false`). Unsubscribe/admin marketing
    suppressions never block account email. Password reset (built via
    `renderAsMailable()`) and admin manual contact replies are not gated.
- **Lifting**: never automatic for bounce/complaint — re-submitting the
  signup form cannot do it. Only an admin's explicit, audit-logged "lift
  suppression" action in the Newsletter Subscribers resource; it leaves the
  subscriber *Unsubscribed* (fresh consent still required). Do this only
  when the person has asked and the mailbox is confirmed working — AWS
  expects complaint suppressions to be honoured.

## Monitoring and troubleshooting

- `php artisan newsletter:audit-subscribers` (read-only; `--json` available):
  status counts, consent gaps, pending-token state, suppression reasons,
  signup bursts, ledger counts. Prints no addresses.
- Log lines to watch (`storage/logs/laravel.log`, prod: the storage volume):
  `Newsletter SES webhook: …`, `Newsletter signup discarded as spam`
  (honeypot/time-trap, with a truncated IP hash), `Newsletter signup:
  confirmation email throttled`, `Templated email skipped: recipient is on
  the suppression list`.
- No events arriving? Check the SNS subscription is *Confirmed*, the identity
  Notifications tab points at the topic, `SES_SNS_TOPIC_ARN` matches, and the
  endpoint returns 200 for SNS (not blocked by the beta gate/maintenance mode).
- The SES console's account-level suppression list is separate and still
  applies; it does not replace this app's list (the app's list is what stops
  the *app* from attempting the send and what the signup form checks).

## Notes

- Signature verification uses AWS's own `aws/aws-php-sns-message-validator`
  package (openssl-based, checks the signing certificate's domain and the
  RSA signature) — not a custom implementation.
- No SNS signing secret or webhook secret is stored in `.env` — AWS's
  signature scheme uses a public certificate SNS itself serves over HTTPS,
  fetched and verified per request.
- Public signup / double opt-in details: `docs/NEWSLETTER-SIGNUP-DOUBLE-OPT-IN.md`.
