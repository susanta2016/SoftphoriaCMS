<?php

namespace App\Shared\Support\Analytics;

use App\Shared\Support\Settings\DefaultedSettings;

/**
 * Website Setup → Analytics & Tracking, stored in the `settings` table under
 * group "analytics". See AnalyticsIntegrations for how each value is used.
 */
class AnalyticsSettings extends DefaultedSettings
{
    public const GROUP = 'analytics';

    /**
     * key => [default, storage type]
     */
    public const FIELDS = [
        'enabled' => [true, 'boolean'],
        'exclude_admins' => [true, 'boolean'],
        'ga4_id' => [null, 'string'],
        'gtm_id' => [null, 'string'],
        'clarity_id' => [null, 'string'],
        'meta_pixel_id' => [null, 'string'],
        'linkedin_partner_id' => [null, 'string'],
        // Google AdSense: the publisher ID drives the account-verification
        // meta tag and /ads.txt; ads load only when serving is switched on
        // (after AdSense approval) AND the visitor consents to Targeting.
        'adsense_publisher_id' => [null, 'string'],
        'adsense_serving_enabled' => [false, 'boolean'],
        'google_site_verification' => [null, 'string'],
        'bing_site_verification' => [null, 'string'],
        'custom_head_code' => [null, 'string'],
        'custom_body_code' => [null, 'string'],
        'custom_code_category' => ['tracking', 'string'],
        'custom_code_description' => [null, 'string'],
        // Added to every page by Cloudflare, not by this site — disclosure only.
        'cloudflare_web_analytics' => [false, 'boolean'],
    ];
}
