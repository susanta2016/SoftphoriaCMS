<?php

namespace Tests\Feature\Spam;

use App\Shared\Support\Spam\OutboundEmailLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

/**
 * Real concurrency: many forked PHP processes released at the same instant
 * all try to send through OutboundEmailLimiter, and the caps must still
 * hold exactly. In-process tests can't show this — they run one request at
 * a time.
 *
 * Run against both cache stores this app uses: Redis (local Docker) and the
 * file store (what shared hosting falls back to). Skipped (not failed)
 * where pcntl or Redis isn't available. Uses unique keys / a temporary
 * directory and removes them afterwards; never touches the database.
 */
class OutboundEmailLimiterConcurrencyTest extends TestCase
{
    private const int WORKERS = 24;

    private string $scope;

    private string $store;

    private ?string $fileDir = null;

    /**
     * @return array<string, array{string}>
     */
    public static function stores(): array
    {
        return ['redis' => ['redis'], 'file' => ['race_file']];
    }

    private function useStore(string $store): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('pcntl/posix not available.');
        }

        $this->store = $store;
        $this->scope = 'concurrency-test-'.Str::lower(Str::random(10));

        if ($store === 'race_file') {
            $this->fileDir = sys_get_temp_dir().'/outbound-email-race-'.Str::lower(Str::random(10));
            config(['cache.stores.race_file' => ['driver' => 'file', 'path' => $this->fileDir, 'lock_path' => $this->fileDir]]);

            return;
        }

        try {
            Cache::store('redis')->put('outbound-email-concurrency-probe', 1, 5);
        } catch (Throwable) {
            $this->markTestSkipped('Redis cache store not reachable.');
        }

        // No Redis socket may be open while forking: a child closing an
        // inherited connection would close the parent's too.
        app('redis')->purge(config('cache.stores.redis.connection', 'cache'));
        app('cache')->forgetDriver('redis');
    }

    protected function tearDown(): void
    {
        if (isset($this->store) && $this->store === 'redis') {
            $connection = Cache::store('redis')->getStore()->connection();

            foreach ($connection->keys("*{$this->scope}*") as $key) {
                // keys() returns names with the connection prefix; del() adds it again.
                $connection->del(Str::after($key, (string) config('database.redis.options.prefix')));
            }
        }

        if ($this->fileDir !== null) {
            File::deleteDirectory($this->fileDir);
        }

        parent::tearDown();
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
                // Child: fresh store connection, wait for the start line,
                // try once, record the outcome, die without running any
                // shutdown code of the parent's test process.
                try {
                    $store = Cache::store($this->store);
                    $limiter = new OutboundEmailLimiter($store);

                    while (microtime(true) < $startAt) {
                        usleep(100);
                    }

                    $allowed = $limiter->allow($this->scope, $emailFor($i), $limits);

                    // Tallies go under the store's own lock too: the file
                    // store's increment() is not atomic across processes.
                    $store->lock("{$this->scope}:tally", 10)->block(10, function () use ($store, $allowed): void {
                        if ($allowed) {
                            $store->increment("{$this->scope}:allowed");
                        }
                        $store->increment("{$this->scope}:done");
                    });
                } finally {
                    posix_kill(getmypid(), SIGKILL);
                }
            }

            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $this->assertSame(self::WORKERS, (int) Cache::store($this->store)->get("{$this->scope}:done"), 'every worker ran');

        return (int) Cache::store($this->store)->get("{$this->scope}:allowed", 0);
    }

    #[DataProvider('stores')]
    public function test_simultaneous_requests_for_different_addresses_cannot_exceed_the_global_cap(string $store): void
    {
        $this->useStore($store);

        // The newsletter confirmation's limits shape, with a small global cap.
        $allowed = $this->race(fn (int $i): string => "victim{$i}@example.com", [
            'cooldown_minutes' => 15,
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 5,
            'global_max_per_day' => 60,
        ]);

        $this->assertSame(5, $allowed);
    }

    #[DataProvider('stores')]
    public function test_simultaneous_requests_for_one_address_send_exactly_once(string $store): void
    {
        $this->useStore($store);

        $allowed = $this->race(fn (): string => 'same@example.com', [
            'cooldown_minutes' => 15,
            'max_per_address_per_day' => 3,
            'global_max_per_hour' => 100,
            'global_max_per_day' => 100,
        ]);

        $this->assertSame(1, $allowed);
    }
}
