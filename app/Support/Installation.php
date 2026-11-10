<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class Installation
{
    protected static ?bool $done = null;

    public static function done(): bool
    {
        if (static::$done === true) {
            return true;
        }
        try {
            if (! Schema::hasTable('users')) {
                return false;
            }
            static::$done = Setting::get('installed_at') !== null || User::withTrashed()->where('is_superadmin', true)->exists();
        } catch (\Throwable) {
            return false;
        }

        return static::$done;
    }

    public static function reset(): void
    {
        static::$done = null;
    }
}
