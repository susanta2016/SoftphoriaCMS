<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // IP geolocation for admin review of blog comments/reactions
    // (App\Shared\Services\Geo\IpGeolocator). Optional: works without a
    // token at low volume.
    'ipinfo' => [
        'token' => env('IPINFO_TOKEN'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Cloudflare Turnstile (App\Shared\Support\Spam\Turnstile) on public
    // forms that send email to an address the visitor types in: newsletter,
    // Contact Us and registration. Verified server-side with the secret key;
    // the site key is the public one the widget uses. Off by default so
    // local and test environments need no keys; production sets
    // TURNSTILE_ENABLED=true plus both keys. Enabled without a secret key =
    // every protected submission is rejected (fail closed).
    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', false),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        // Optional: hostnames a token must have been solved on (comma-separated).
        'allowed_hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_ALLOWED_HOSTNAMES', '')),
        ))),
    ],

];
