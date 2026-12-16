<?php

namespace App\Shared\Services\Settings;

use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

/**
 * The single read/write entry point for the existing `settings` table
 * (DB-002/003, group+key+value+type) — see docs/ARCHITECTURE.md §16.2. No
 * module or Filament screen queries the `Setting` model directly; every
 * site-wide value (Website Setup's General/Email tabs, and any future
 * settings any later module needs) goes through this class instead of a
 * module-specific settings table.
 *
 * `type` drives how `value` round-trips: `boolean` casts to/from PHP bool,
 * `encrypted` round-trips through Laravel's Crypt facade so a value like
 * the SMTP password is never stored or read back in plaintext, everything
 * else is a plain string.
 *
 * Each group's rows are read once and kept for the rest of the request or
 * queued job (a page used to run the same settings queries 15+ times).
 * Values are still cast one key at a time, so reading a key never
 * decrypts the group's other values. The cache is cleared by set(), by
 * any Setting model save or delete, at the start of every request and
 * queued job, after migrations, and when the application boots — see
 * AppServiceProvider::boot().
 */
class SettingsRepository
{
    /** @var array<string, Collection<string, Setting>> */
    private static array $groups = [];

    public static function flush(): void
    {
        self::$groups = [];
    }

    public function get(string $group, string $key, mixed $default = null): mixed
    {
        $setting = $this->rows($group)->get($key);

        if (! $setting) {
            return $default;
        }

        return $this->cast($setting);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(string $group): array
    {
        return $this->rows($group)
            ->map(fn (Setting $setting): mixed => $this->cast($setting))
            ->all();
    }

    public function set(string $group, string $key, mixed $value, string $type = 'string'): void
    {
        Setting::query()->updateOrCreate(
            ['group' => $group, 'key' => $key],
            ['value' => $this->prepareForStorage($value, $type), 'type' => $type],
        );

        self::flush();
    }

    /**
     * @return Collection<string, Setting>
     */
    private function rows(string $group): Collection
    {
        return self::$groups[$group] ??= Setting::query()->forGroup($group)->orderBy('id')->get()->keyBy('key');
    }

    private function cast(Setting $setting): mixed
    {
        return match ($setting->type) {
            'boolean' => (bool) $setting->value,
            'integer' => $setting->value !== null ? (int) $setting->value : null,
            'encrypted' => filled($setting->value) ? Crypt::decryptString($setting->value) : null,
            default => $setting->value,
        };
    }

    private function prepareForStorage(mixed $value, string $type): ?string
    {
        return match ($type) {
            'boolean' => $value ? '1' : '0',
            'encrypted' => filled($value) ? Crypt::encryptString((string) $value) : null,
            default => $value === null ? null : (string) $value,
        };
    }
}
