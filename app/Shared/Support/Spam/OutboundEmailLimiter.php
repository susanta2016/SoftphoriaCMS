<?php

namespace App\Shared\Support\Spam;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;

/**
 * Caps on email that a public, unauthenticated action sends to an address
 * the visitor typed in (newsletter confirmation, Contact Us receipt,
 * registration and verification email). Without them, anyone can
 * make the site mail arbitrary people — the abuse behind the December 2026
 * newsletter subscription-bombing.
 *
 * Two layers per scope (config/spam.php `outbound_email.<scope>`, or limits
 * passed in directly):
 * - per address: a cooldown (one email per N minutes) and a daily maximum,
 *   so no single address can be mail-bombed, whoever submits;
 * - site-wide: an hourly and a daily maximum across all addresses and IPs,
 *   the backstop against an attacker spreading requests over many IPs and
 *   many victims.
 *
 * Concurrency: each limit's check-and-count runs under an atomic cache
 * lock for that limit (Redis locally; file or database on shared hosting
 * — every CACHE_STORE this app can use has atomic locks), so simultaneous
 * requests are serialised and can never together exceed a limit. Not
 * RateLimiter::increment() alone: when several processes create the same
 * counter at once it can reset it to 1 and lose counts (proven by
 * OutboundEmailLimiterConcurrencyTest — 9 of 24 got through a cap of 5).
 * A lock that can't be taken within a few seconds fails closed (no email).
 * Per-address limits are counted first, so hammering one address never
 * uses up the site-wide budget.
 *
 * A slot is consumed before sending and never refunded, so a send that then
 * fails (SMTP error) can't be retried in a loop to get around the caps.
 * Mail here is sent synchronously; there are no queue retries.
 *
 * The cache only ever holds a SHA-256 of the address, never the address.
 */
class OutboundEmailLimiter
{
    private readonly RateLimiter $limiter;

    /**
     * @param  Repository  $cache  the default cache store (CACHE_STORE)
     */
    public function __construct(private readonly Repository $cache)
    {
        $this->limiter = new RateLimiter($cache);
    }

    /**
     * @param  array{cooldown_minutes?: int, max_per_address_per_day?: int, global_max_per_hour?: int, global_max_per_day?: int}|null  $limits
     *                                                                                                                                          null = config("spam.outbound_email.{$scope}")
     */
    public function allow(string $scope, string $email, ?array $limits = null): bool
    {
        $limits ??= (array) config("spam.outbound_email.{$scope}", []);
        $address = hash('sha256', mb_strtolower(trim($email)));

        $perAddress = array_filter([
            isset($limits['cooldown_minutes'])
                ? ["outbound-email:{$scope}:cooldown:{$address}", 1, max(1, (int) $limits['cooldown_minutes']) * 60]
                : null,
            isset($limits['max_per_address_per_day'])
                ? ["outbound-email:{$scope}:address-day:{$address}", max(0, (int) $limits['max_per_address_per_day']), 86400]
                : null,
        ]);

        if (! $this->withinLimits($perAddress)) {
            Log::info('Outbound email skipped: per-address limit reached', ['scope' => $scope]);

            return false;
        }

        $global = array_filter([
            isset($limits['global_max_per_hour'])
                ? ["outbound-email:{$scope}:global-hour", max(0, (int) $limits['global_max_per_hour']), 3600]
                : null,
            isset($limits['global_max_per_day'])
                ? ["outbound-email:{$scope}:global-day", max(0, (int) $limits['global_max_per_day']), 86400]
                : null,
        ]);

        if (! $this->withinLimits($global)) {
            // Operator signal: someone is driving this form site-wide.
            Log::warning('Outbound email skipped: site-wide limit reached', ['scope' => $scope]);

            return false;
        }

        return true;
    }

    /**
     * @param  array<int, array{0: string, 1: int, 2: int}>  $limits  [key, max, decay seconds]
     */
    private function withinLimits(array $limits): bool
    {
        // Cheap pre-check outside the locks, so requests already over a
        // limit don't queue for them. Strictly read-only: RateLimiter::
        // tooManyAttempts() can DELETE a counter whose window just ended,
        // which outside a lock could race a locked writer and lose counts.
        // A limit of 0 means "send none" (RateLimiter treats 0 as unlimited
        // until a counter exists).
        foreach ($limits as [$key, $max]) {
            if ($max <= 0 || ($this->limiter->attempts($key) >= $max && $this->cache->has($key.':timer'))) {
                return false;
            }
        }

        foreach ($limits as [$key, $max, $decay]) {
            if (! $this->consume($key, $max, $decay)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check-and-count for one limit, serialised across processes by an
     * atomic lock on that limit.
     */
    private function consume(string $key, int $max, int $decay): bool
    {
        $attempt = function () use ($key, $max, $decay): bool {
            if ($this->limiter->tooManyAttempts($key, $max)) {
                return false;
            }

            $this->limiter->hit($key, $decay);

            return true;
        };

        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            // Every store this app can use (redis, database, file, array)
            // provides locks; this is only a safety net.
            Log::warning('Outbound email limiter: cache store has no atomic locks; limits are best-effort');

            return $attempt();
        }

        try {
            return (bool) $store->lock("outbound-email-lock:{$key}", 10)->block(5, $attempt);
        } catch (LockTimeoutException) {
            Log::warning('Outbound email limiter: lock timeout; email skipped');

            return false;
        }
    }
}
