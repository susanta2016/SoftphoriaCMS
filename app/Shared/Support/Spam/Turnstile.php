<?php

namespace App\Shared\Support\Spam;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cloudflare Turnstile, verified server-side (config services.turnstile).
 * Protects every public form that emails an address the visitor types in:
 * newsletter signup (footer + blog), Contact Us (page form, CMS section,
 * side widget and popup) and registration. The widget markup is the shared
 * resources/views/components/turnstile.blade.php component; resources/js/
 * app.js ([data-turnstile]) only renders it once the visitor starts using
 * that form, so a page carrying several protected forms doesn't run a
 * challenge for each of them on load.
 *
 * The widget in the browser only produces a one-time token; it proves
 * nothing until this class sends that token with the secret key to
 * Cloudflare's siteverify endpoint. A form protected by Turnstile must call
 * verify() and treat anything but `true` as a failed check — never trust a
 * client-side "passed" signal.
 *
 * Fails closed: when enabled, a missing secret key, a network error, a
 * non-200 answer, an unexpected action or hostname all count as a failure.
 * When disabled (TURNSTILE_ENABLED=false, the default for local/tests),
 * verify() returns true and the form relies on its other layers.
 *
 * Uses Laravel's own HTTP client — no SDK dependency.
 */
class Turnstile
{
    /** The hidden input the Turnstile widget adds to its form. */
    public const FIELD = 'cf-turnstile-response';

    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Cloudflare's documented maximum token length. */
    private const MAX_TOKEN_LENGTH = 2048;

    /** Shown to a visitor whose check failed, so a real person can retry. */
    public const FAILURE_MESSAGE = "We couldn't verify that you're not a bot. Please try again.";

    public function enabled(): bool
    {
        return (bool) config('services.turnstile.enabled', false);
    }

    /**
     * The check a protected public form calls.
     *
     * A signed-in member is only exempt when the email goes to their OWN
     * account address: pass the typed-in recipient as $recipient on forms
     * where a member can still type any address (newsletter, contact) —
     * otherwise one throwaway account would skip the check for every
     * stranger it targets. Pass null only on a form that always uses the
     * member's account address.
     */
    public function passes(Request $request, string $action, ?string $recipient = null): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $user = $request->user();

        if ($user !== null && ($recipient === null || self::sameAddress($recipient, (string) $user->email))) {
            return true;
        }

        return $this->verify($request->input(self::FIELD), $request->ip(), $action);
    }

    /**
     * Whether to render the widget. $guestsOnly=false for forms where a
     * signed-in member may type a different address (see passes()).
     */
    public function shouldRender(Request $request, bool $guestsOnly = true): bool
    {
        return $this->enabled() && $this->siteKey() !== null && (! $guestsOnly || $request->user() === null);
    }

    private static function sameAddress(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    public function siteKey(): ?string
    {
        $key = config('services.turnstile.site_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * @param  string  $action  must match the widget's data-action, so a token
     *                          solved on another form can't be replayed here
     */
    public function verify(mixed $token, ?string $ip, string $action): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $secret = config('services.turnstile.secret_key');

        if (! is_string($secret) || $secret === '') {
            Log::error('Turnstile is enabled but TURNSTILE_SECRET_KEY is not set; rejecting the submission.');

            return false;
        }

        if (! is_string($token) || $token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(5)
                ->post(self::VERIFY_URL, array_filter([
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $ip,
                    'idempotency_key' => (string) Str::uuid(),
                ], fn ($value): bool => $value !== null));
        } catch (Throwable $exception) {
            Log::warning('Turnstile verification request failed', ['exception' => $exception::class]);

            return false;
        }

        if (! $response->ok()) {
            Log::warning('Turnstile verification returned an error status', ['status' => $response->status()]);

            return false;
        }

        $result = $response->json();

        if (! is_array($result) || ($result['success'] ?? false) !== true) {
            Log::info('Turnstile verification failed', [
                'error_codes' => is_array($result) ? array_values((array) ($result['error-codes'] ?? [])) : ['unparseable-response'],
                'action' => $action,
            ]);

            return false;
        }

        if (($result['action'] ?? null) !== $action) {
            Log::info('Turnstile token was issued for a different action', ['action' => $action]);

            return false;
        }

        $hostnames = (array) config('services.turnstile.allowed_hostnames', []);

        if ($hostnames !== [] && ! in_array($result['hostname'] ?? null, $hostnames, true)) {
            Log::info('Turnstile token was issued for an unexpected hostname', ['action' => $action]);

            return false;
        }

        return true;
    }
}
