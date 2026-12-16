<?php

namespace Tests\Feature\Spam;

use App\Shared\Support\Spam\OutboundEmailLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;

/**
 * Real concurrency against the real Redis cache store (production's cache
 * driver): many forked PHP processes released at the same instant all try
 * to send through OutboundEmailLimiter, and the caps must still hold
 * exactly. In-process tests can't show this — they run one request at a
 * time.
 *
 * Skipped (not failed) where pcntl or Redis isn't available, e.g. CI
 * without Redis. Uses unique keys and removes them afterwards; never
 * touches the database.
 */
class OutboundEmailLimiterConcurrencyTest extends TestCase
{
    private const int WORKERS = 24;

    private string $scope;

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('pcntl/posix not available.');
        }

        try {
            Cache::store('redis')->put('outbound-email-concurrency-probe', 1, 5);
        } catch (Throwable) {
            $this->markTestSkipped('Redis cache store not reachable.');
        }

        $this->scope = 'concurrency-test-'.Str::lower(Str::random(10));
        $this->disconnectRedis();
    }

    protected function tearDown(): void
    {
        if (isset($this->scope)) {
            $connection = Cache::store('redis')->getStore()->connection();

            foreach ($connection->keys("*{$this->scope}*") as $key) {
                // keys() returns names with the connection prefix; del() adds it again.
                $connection->del(Str::after($key, (string) config('database.redis.options.prefix')));
            }
        }

        parent::tearDown();
    }

    /**
     * No Redis socket may be open while forking: a child closing an
     * inherited connection would close the parent's too.
     */
    private function disconnectRedis(): void
    {
        app('redis')->purge(config('cache.stores.redis.connection', 'cache'));
        app('cache')->forgetDriver('redis');
    }

    /**
     * Forks WORKERS processes that all call allow() at the same instant.
     *
     * @param  callable(int): string  $emailFor
     * @param  array<string, int>  $limits
     * @return int how many were allowed
     */
    private function race(callable $emailFor, array $limits): int
    {
        $startAt = microtime(true) + 1.5;
        $pids = [];

        for ($i = 0; $i < self::WORKERS; $i++) {
            $pid = pcntl_fork();

            if ($pid === -1) {
                $this->fail('fork failed');
            }

            if ($pid === 0) {
                // Child: fresh Redis connection, wait for the start line,
                // try once, record the outcome, die without running any
                // shutdown code of the parent's test process.
                try {
                    $store = Cache::store('redis');
                    $limiter = new OutboundEmailLimiter($store);

                    while (microtime(true) < $startAt) {
                        usleep(100);
                    }

                    if ($limiter->allow($this->scope, $emailFor($i), $limits)) {
                        $store->increment("{$this->scope}:allowed");
                    }

                    $store->increment("{$this->scope}:done");
                } finally {
                    posix_kill(getmypid(), SIGKILL);
                }
            }

            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $this->assertSame(self::WORKERS, (int) Cache::store('redis')->get("{$this->scope}:done"), 'every worker ran');

        return (int) Cache::store('redis')->get("{$this->scope}:allowed", 0);
    }

    public function test_simultaneous_requests_for_different_addresses_cannot_exceed_the_global_cap(): void
    {
        // The newsletter confirmation's limits shape, with a small global cap.
        $allowed = $this->race(fn (int $i): string => "victim{$i}@example.com", [
            'cooldown_minutes' => 15,
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 5,
            'global_max_per_day' => 60,
        ]);

        $this->assertSame(5, $allowed);
    }

    public function test_simultaneous_requests_for_one_address_send_exactly_once(): void
    {
        $allowed = $this->race(fn (): string => 'same@example.com', [
            'cooldown_minutes' => 15,
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 100,
            'global_max_per_day' => 100,
        ]);

        $this->assertSame(1, $allowed);
    }
}
