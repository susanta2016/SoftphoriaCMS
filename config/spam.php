<?php

/*
|--------------------------------------------------------------------------
| Outbound email caps for public forms
|--------------------------------------------------------------------------
|
| App\Shared\Support\Spam\OutboundEmailLimiter. Each scope caps the email a
| public form sends to the address the visitor typed in: per address
| (`cooldown_minutes`, `max_per_address_per_day`) and site-wide
| (`global_max_per_hour`, `global_max_per_day`). A capped request still
| completes normally for the visitor — a contact message or submission is
| still saved and the admins still notified — only the email to the typed
| address is skipped (and logged, without the address).
|
| The newsletter confirmation email has its own values in
| config/newsletter.php (`confirmation.*`). Per-IP request limits are the
| named route limiters in AppServiceProvider; Turnstile is in
| config/services.php.
|
| Real-world volume on these forms is a handful a day; the site-wide caps
| leave ample room for that while bounding what an attack can send.
*/

return [

    'outbound_email' => [

        // Contact Us receipt to the visitor (a generic acknowledgement).
        'contact_receipt' => [
            'cooldown_minutes' => 10,
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => (int) env('CONTACT_RECEIPT_MAX_PER_HOUR', 20),
            'global_max_per_day' => (int) env('CONTACT_RECEIPT_MAX_PER_DAY', 60),
        ],

        // Poetry/Prose "we received your writing" receipt.
        'poetry_prose_receipt' => [
            'cooldown_minutes' => 10,
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 20,
            'global_max_per_day' => 60,
        ],

        // Inspirational Resources "we received your submission" receipt.
        'resource_receipt' => [
            'cooldown_minutes' => 10,
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 20,
            'global_max_per_day' => 60,
        ],

        // Welcome + verification email after a free registration (counted as
        // one send). An address can only register once, so this is mainly
        // the site-wide backstop.
        'registration' => [
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 30,
            'global_max_per_day' => 100,
        ],

        // "Your Light Post was received" email when a registration (free or
        // Pro — sent before payment) includes a light message.
        'registration_light_post' => [
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 30,
            'global_max_per_day' => 100,
        ],

        // "Resend verification link" (pending registrations only).
        'verification_resend' => [
            'cooldown_minutes' => 5,
            'max_per_address_per_day' => 5,
            'global_max_per_hour' => 30,
            'global_max_per_day' => 100,
        ],

    ],

];
