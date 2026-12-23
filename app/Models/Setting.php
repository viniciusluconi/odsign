<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** @var array<string, mixed>|null o que mudou desde que logged() começou */
    protected static ?array $recording = null;

    protected static function booted(): void
    {
        static::saved(function (self $s) {
            if (self::$recording !== null && ($s->wasRecentlyCreated ? filled($s->value) : $s->wasChanged('value'))) {
                self::$recording[$s->key] = $s->value;
            }
        });
    }

    /** Roda $save e registra em Atividades, numa linha só, os ajustes que ele mudou, com a tela de onde vieram. */
    public static function logged(string $screen, callable $save): mixed
    {
        self::$recording = [];
        try {
            return $save();
        } finally {
            [$changes, self::$recording] = [self::$recording, null];
            if ($changes) {
                ActivityLog::record('setting_changed', null, $changes, $screen);
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $all = Cache::memo()->rememberForever('settings.all', fn () => static::pluck('value', 'key')->all());
        } catch (\Throwable) {
            return $default;
        }

        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::memo()->forget('settings.all');
    }
}
