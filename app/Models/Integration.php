<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;

class Integration extends Model
{
    use LogsActivity;

    protected $fillable = ['type', 'credentials', 'active', 'last_tested_at', 'last_test_ok', 'last_error'];

    protected $hidden = ['credentials'];

    protected $casts = ['credentials' => 'encrypted:array', 'active' => 'boolean', 'last_test_ok' => 'boolean', 'last_tested_at' => 'datetime'];

    /**
     * Credenciais e chave liga/desliga valem para a fila só no próximo início do worker (IntegrationConfigurator roda
     * no boot): mudou uma delas, o worker termina o job em curso e sobe de novo com as novas. Sem isso, um número do
     * WhatsApp trocado no painel seguia saindo pelo ID antigo até alguém reiniciar a fila (erro 100 da Meta, 10/12/2026).
     * O resultado dos testes (last_tested_at, last_test_ok, last_error) não reinicia.
     */
    protected static function booted(): void
    {
        static::saved(function (self $i) {
            if ($i->wasRecentlyCreated || $i->wasChanged(['credentials', 'active'])) {
                Artisan::call('queue:restart');
            }
        });
        static::deleted(fn () => Artisan::call('queue:restart'));
    }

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
