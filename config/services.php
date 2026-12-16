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

        // App\Http\Controllers\Newsletter\SesWebhookController — checked
        // against an already-signature-verified SNS message's TopicArn so a
        // different AWS account's own SNS topic (which would also pass
        // signature verification, since it's genuinely signed by AWS) can't
        // feed fake bounce/complaint events into this webhook. Optional:
        // unset in local/testing, where there's no real topic to compare.
        'sns_topic_arn' => env('SES_SNS_TOPIC_ARN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // ADMIN-008: Commerce module (App\Modules\Commerce\Services\Stripe\StripeGateway).
    // Never stored in the `settings` table — that table is for admin-editable
    // content, not secrets.
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    // Cloudflare Turnstile (App\Shared\Support\Spam\Turnstile) on public
    // forms that send email to an address the visitor types in — currently
    // the newsletter signup. Verified server-side with the secret key; the
    // site key is the public one the widget uses. Off by default so local
    // and test environments need no keys; production sets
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
