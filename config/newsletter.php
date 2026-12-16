<?php

/*
|--------------------------------------------------------------------------
| Newsletter Marketing module (app/Modules/Newsletter)
|--------------------------------------------------------------------------
|
| `enabled` is the module's one authoritative switch. When false, every
| Newsletter Marketing admin screen 404s and is hidden from navigation, the
| scheduler dispatches nothing, queued campaign jobs exit without sending
| and NewsletterDeliveryService refuses to send. No database setting can
| turn it on — the Newsletter Settings page only holds defaults.
|
| Deliberately NOT gated (client decision, 2026-10-30/31): the subscriber
| list (top-level "Newsletter Subscribers" without groups when off), the
| footer signup + double opt-in confirmation link and the SES/SNS webhook —
| all live before this module existed. Also not gated: the unsubscribe
| link and click redirects in emails that were already sent — a recipient's
| right to unsubscribe can't depend on an admin-side flag, and turning the
| module off must not break links people already have.
|
| Turning the module off never deletes or changes any data. A campaign that
| was scheduled or mid-send stays where it was and is revalidated by
| DispatchDueCampaignsCommand when the module is turned back on.
|
*/

return [

    'enabled' => (bool) env('NEWSLETTER_MARKETING_ENABLED', false),

    /*
    | The Laravel mailer campaigns are sent through (config/mail.php
    | `mailers`). Null = the site's own mail configuration from Website
    | Setup > Settings > Email, the same one transactional email uses —
    | fine for testing, not recommended for bulk marketing. Set to
    | "newsletter" to use the dedicated NEWSLETTER_SMTP_* mailer below
    | (e.g. the Amazon SES SMTP interface), or "ses" once aws/aws-sdk-php is
    | installed.
    */
    'mailer' => env('NEWSLETTER_MAILER'),

    /*
    | Domains campaign sender addresses may use — the domains verified with
    | the delivery provider (e.g. SES verified identities). Comma-separated.
    | Empty = only the domain of the default sender email.
    */
    'allowed_sender_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('NEWSLETTER_ALLOWED_SENDER_DOMAINS', '')),
    ))),

    /*
    | Fallback sender, used until Newsletter Settings has its own values.
    */
    'from' => [
        'address' => env('NEWSLETTER_FROM_ADDRESS', env('MAIL_FROM_ADDRESS')),
        'name' => env('NEWSLETTER_FROM_NAME', env('MAIL_FROM_NAME')),
    ],

    /*
    | Amazon SES configuration set added to every campaign email
    | (X-SES-CONFIGURATION-SET), so SES publishes Delivery/Bounce/Complaint
    | (and optionally Open/Click) events to the SNS topic behind
    | /webhooks/ses. Empty = header not sent.
    */
    'ses_configuration_set' => env('NEWSLETTER_SES_CONFIGURATION_SET'),

    /*
    | Upper bound on sends per second, whatever Newsletter Settings says —
    | keep at or below the provider's own sending rate (SES "maximum send
    | rate").
    */
    'max_rate_per_second' => (int) env('NEWSLETTER_MAX_RATE_PER_SECOND', 14),

    // Recipients claimed per queued batch job before it re-queues itself.
    'batch_size' => (int) env('NEWSLETTER_BATCH_SIZE', 100),

    // Send attempts per recipient before it is marked Failed.
    'max_attempts' => 3,

    /*
    | A scheduled campaign picked up more than this many hours after its
    | scheduled time (e.g. the module was off) is marked Failed instead of
    | being sent late. A Queued/Sending campaign with no progress for
    | `stalled_after_minutes` is re-dispatched.
    */
    'stale_after_hours' => (int) env('NEWSLETTER_STALE_AFTER_HOURS', 24),
    'stalled_after_minutes' => 15,

    'default_timezone' => 'Asia/Kolkata',

    // Queue the campaign jobs run on (the existing worker listens to "default").
    'queue' => env('NEWSLETTER_QUEUE', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Public signup double opt-in (always on, not gated by `enabled`)
    |--------------------------------------------------------------------------
    |
    | `token_ttl_hours`: how long an emailed confirmation link stays valid.
    | `resend_*`: caps on confirmation emails per address, whoever submits
    | the form — so a pending address can never be mail-bombed through the
    | signup form. A capped request still gets the generic response and
    | keeps the link already sent (no new token).
    | `global_max_per_*`: total confirmation emails the whole site may send,
    | across all addresses and IPs — the backstop against an attacker
    | spreading submissions over many IPs and many victim addresses (the
    | December 2026 SES complaint). Reaching it logs a warning; signups keep
    | getting the generic message but nothing more is emailed until the
    | window rolls over.
    */
    'confirmation' => [
        'token_ttl_hours' => (int) env('NEWSLETTER_CONFIRMATION_TTL_HOURS', 48),
        'resend_cooldown_minutes' => 15,
        'resend_max_per_day' => 3,
        'global_max_per_hour' => (int) env('NEWSLETTER_CONFIRMATION_MAX_PER_HOUR', 20),
        'global_max_per_day' => (int) env('NEWSLETTER_CONFIRMATION_MAX_PER_DAY', 60),
    ],

    /*
    | Signup form limits per visitor IP (on top of the honeypot, time trap
    | and Turnstile): per minute, per hour and per day. A real visitor
    | needs one or two submissions.
    */
    'signup_limits' => [
        'per_minute' => 3,
        'per_hour' => 10,
        'per_day' => 20,
    ],

    /*
    | SES transient ("soft") bounces never suppress an address on their own.
    | `threshold` of them within `window_days` does (reason soft_bounce), so
    | a dead-but-not-hard-bouncing mailbox isn't mailed forever.
    */
    'soft_bounces' => [
        'threshold' => 3,
        'window_days' => 30,
    ],

    /*
    | Transactional email (everything sent through TemplatedMailer::send():
    | registration, verification, contact autoreplies, newsletter
    | confirmation…) is skipped for an address on the suppression list for
    | one of these reasons — mail to a hard-bounced address can't arrive, and
    | mail to someone who reported us as spam costs reputation. A plain
    | unsubscribe or an admin marketing suppression never blocks it.
    | `exempt_templates`: notification keys always sent regardless.
    | Password reset is built through renderAsMailable() and is never gated.
    */
    'transactional_suppression' => [
        'enabled' => (bool) env('TRANSACTIONAL_SUPPRESSION_ENABLED', true),
        'reasons' => ['hard_bounce', 'soft_bounce', 'complaint', 'invalid'],
        'exempt_templates' => [],
    ],

];
