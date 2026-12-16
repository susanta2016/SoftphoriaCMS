<?php

namespace Tests\Support;

use App\Shared\Support\Spam\Turnstile;
use Illuminate\Support\Facades\Http;

/**
 * Turns Cloudflare Turnstile on with test keys and fakes Cloudflare's
 * siteverify endpoint — no real network call is ever made.
 */
trait FakesTurnstile
{
    protected function enableTurnstile(): void
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
            'services.turnstile.allowed_hostnames' => [],
        ]);
    }

    /**
     * Siteverify answers "success" for the given action (or failure).
     */
    protected function fakeSiteverify(string $action, bool $success = true): void
    {
        Http::fake([
            Turnstile::VERIFY_URL => Http::response([
                'success' => $success,
                'action' => $action,
                'hostname' => 'allthethingslight.com',
                'error-codes' => $success ? [] : ['invalid-input-response'],
            ]),
        ]);
    }
}
