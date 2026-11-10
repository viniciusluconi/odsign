<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Integration extends Model
{
    use LogsActivity;

    protected $fillable = ['type', 'credentials', 'active', 'last_tested_at', 'last_test_ok', 'last_error'];

    protected $hidden = ['credentials'];

    protected $casts = ['credentials' => 'encrypted:array', 'active' => 'boolean', 'last_test_ok' => 'boolean', 'last_tested_at' => 'datetime'];

    public function activityLabel(): string
    {
        return 'Integração '.$this->type;
    }

    public function credential(string $key, mixed $default = null): mixed
    {
        return $this->credentials[$key] ?? $default;
    }

    public static function active(string $type): ?self
    {
        try {
            return static::where('type', $type)->where('active', true)->first();
        } catch (\Throwable) {
            return null;
        }
    }
}
