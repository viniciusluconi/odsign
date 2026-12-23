<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class Installation
{
    protected static ?bool $done = null;

    /** Com o banco fora do ar, a falha segue: sem ele não dá para saber, e uma queda não é uma instalação nova. */
    public static function done(): bool
    {
        if (static::$done === true) {
            return true;
        }

        return static::$done = Schema::hasTable('users') && (Setting::get('installed_at') !== null || User::query()->where('is_superadmin', true)->exists());
    }

    public static function reset(): void
    {
        static::$done = null;
    }
}
