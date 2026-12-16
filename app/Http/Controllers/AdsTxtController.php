<?php

namespace App\Http\Controllers;

use App\Shared\Support\Analytics\AnalyticsIntegrations;
use Illuminate\Http\Response;

/**
 * /ads.txt, generated from the AdSense publisher ID saved in Website Setup →
 * Analytics & Tracking. It's served by the app (the same way as robots.txt)
 * so it works on hosts where the web root isn't the project's public/
 * folder, and so it can't drift from the ID used for verification.
 *
 * f08c47fec0942fa0 is Google's published certification authority ID, the
 * same value for every AdSense publisher.
 */
class AdsTxtController extends Controller
{
    public const GOOGLE_CERTIFICATION_ID = 'f08c47fec0942fa0';

    public function __invoke(AnalyticsIntegrations $integrations): Response
    {
        $publisherId = $integrations->adsensePublisherId();

        abort_if($publisherId === null, 404);

        // ads.txt uses "pub-…"; the AdSense script and meta tag use "ca-pub-…".
        $line = 'google.com, '.substr($publisherId, 3).', DIRECT, '.self::GOOGLE_CERTIFICATION_ID;

        return response($line."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
