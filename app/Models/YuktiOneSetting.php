<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class YuktiOneSetting extends Model
{
    protected $table = 'yuktione_settings';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        if (! Schema::hasTable('yuktione_settings')) {
            return $default;
        }

        return Cache::remember('yuktione.setting.'.$key, 300, function () use ($key, $default) {
            $value = static::query()->where('key', $key)->value('value');

            return $value !== null && $value !== '' ? (string) $value : $default;
        });
    }

    public static function putValue(string $key, ?string $value): void
    {
        if (! Schema::hasTable('yuktione_settings')) {
            return;
        }

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );

        Cache::forget('yuktione.setting.'.$key);
    }
}