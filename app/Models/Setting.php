<?php

namespace App\Models;

use App\Shared\Services\Settings\SettingsRepository;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['group', 'key', 'value', 'type'])]
class Setting extends Model
{
    protected static function booted(): void
    {
        // Keep SettingsRepository's per-request cache in step with any write.
        static::saved(fn () => SettingsRepository::flush());
        static::deleted(fn () => SettingsRepository::flush());
    }

    public function scopeForGroup(Builder $query, string $group): Builder
    {
        return $query->where('group', $group);
    }
}
