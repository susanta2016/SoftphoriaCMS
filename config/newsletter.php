<?php

/*
|--------------------------------------------------------------------------
| Public newsletter signup (double opt-in + anti-abuse)
|--------------------------------------------------------------------------
|
| See NewsletterController / SubscribeToNewsletterAction /
| ConfirmNewsletterSubscriptionAction.
|
*/

return [

    /*
    | `token_ttl_hours`: how long an emailed confirmation link stays valid.
    | `resend_*`: caps on confirmation emails per address, whoever submits
    | the form — so a third party's address can't be mail-bombed through the
    | signup form. A capped request still gets the generic response and
    | keeps the link already sent (no new token).
    | `global_max_per_*`: total confirmation emails the whole site may send,
    | across all addresses and IPs — the backstop against an attacker
    | spreading submissions over many IPs and many victim addresses.
    | Reaching it logs a warning; signups keep getting the generic message
    | but nothing more is emailed until the window rolls over.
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

];
