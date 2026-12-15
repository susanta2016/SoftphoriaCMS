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
    */
    'confirmation' => [
        'token_ttl_hours' => (int) env('NEWSLETTER_CONFIRMATION_TTL_HOURS', 48),
        'resend_cooldown_minutes' => 15,
        'resend_max_per_day' => 3,
    ],

    /*
    | Signup form limits per visitor IP (on top of the honeypot and time
    | trap): per minute, per hour and per day.
    */
    'signup_limits' => [
        'per_minute' => 6,
        'per_hour' => 20,
        'per_day' => 50,
    ],

];
