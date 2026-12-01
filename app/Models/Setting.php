<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-editable settings, stored as JSON by key (e.g. charge_clock.skip_weekends).
 * Read with Setting::get(); missing keys fall back to config('cts.*').
 */
#[Fillable(['key', 'value', 'updated_by'])]
class Setting extends Model
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::query()->where('key', $key)->first();

        return $row ? $row->value : config("cts.{$key}", $default);
    }

    /** @return array<string, mixed> every key of a group (e.g. charge_clock), stored or default */
    public static function group(string $group): array
    {
        $values = config("cts.{$group}", []);
        foreach (static::query()->where('key', 'like', "{$group}.%")->get() as $row) {
            $values[substr($row->key, strlen($group) + 1)] = $row->value;
        }

        return $values;
    }

    public static function put(string $key, mixed $value, ?User $by = null): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by?->id]);
    }

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
