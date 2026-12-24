<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;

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
        return $this->type;
    }

    /** No log, os nomes das credenciais e dos ajustes que mudaram, nunca os valores. */
    public function activityChanges(array $changes): array
    {
        if (isset($changes['credentials'])) {
            [$old, $new] = [$this->getOriginal('credentials') ?? [], $this->credentials ?? []];
            $changes['credentials'] = collect($old + $new)->keys()->filter(fn ($k) => ($old[$k] ?? null) !== ($new[$k] ?? null))->implode(', ');
        }

        return $changes;
    }

    /** Ajustes que o teste da conexão não usa: trocá-los não muda o resultado dele. */
    protected const UNTESTED = ['overdue_days', 'webhook_token', 'webhook_secret', 'webhook_url', 'verify_token', 'long_sms', 'from_name', 'hourly_limit', 'daily_limit', 'min_interval', 'icp_brand', 'feed_password', 'login_config_id', 'connected_via'];

    /** Como um segredo guardado aparece nas telas: os 4 finais, e só quando ele tem mais de 8 caracteres. */
    public static function mask(?string $secret): ?string
    {
        $secret = trim((string) $secret);

        return $secret === '' ? null : '••••'.(mb_strlen($secret) > 8 ? mb_substr($secret, -4) : '');
    }

    /**
     * O campo de um segredo voltou da tela como foi mostrado (ninguém mexeu, e o guardado fica)? Uma credencial nova colada
     * junto da máscara é recusada no campo: guardada assim não funcionaria, e ignorada pareceria trocada.
     */
    public static function untouched(string $field, mixed $sent, ?string $stored): bool
    {
        if (! is_string($sent) || ! str_contains($sent, '•')) {
            return false;
        }
        if (trim($sent) !== self::mask($stored)) {
            throw ValidationException::withMessages([$field => 'Apague o campo inteiro e cole a credencial nova. Se você não mexeu nele, recarregue a página.']);
        }

        return true;
    }

    /** Credenciais vindas de uma tela. Mudou alguma que o teste da conexão usa: o último teste era da anterior e sai. */
    public function replaceCredentials(array $credentials): void
    {
        $tested = fn (?array $c) => collect($c)->except(self::UNTESTED)->reject(fn ($v, $k) => blank($v) || str_starts_with((string) $k, 'name_'))->map(fn ($v) => (string) $v)->sortKeys()->all();
        if ($tested($this->credentials) !== $tested($credentials)) {
            $this->fill(['last_tested_at' => null, 'last_test_ok' => null, 'last_error' => null]);
        }
        $this->credentials = $credentials;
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
