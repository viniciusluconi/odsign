<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Aplicativo de outra empresa que pede acesso às contas pelo OAuth 2.0 (App\Services\OAuth\OAuthServer), um aplicativo
 * conectado como qualquer outro. Cadastrado pela equipe com `php artisan oauth:client` (o segredo aparece uma única vez e fica só em SHA-256)
 * e listado, com o liga e desliga, em Superadmin › Integrações. Desligado, o aplicativo não abre a tela de
 * consentimento, não troca código nem renova token, e os tokens dele deixam de valer na API.
 *
 * `can_provision` (nasce desligado): o aplicativo também cria contas pelo /oauth/provision, sem a tela de consentimento
 * (docs/integracoes/oauth.md, "Provisão pelo aplicativo"). Hoje só o Orvya, cadastrado com --provision.
 */
class OauthClient extends Model
{
    use LogsActivity;

    protected $fillable = ['client_id', 'secret_hash', 'name', 'logo_url', 'homepage_url', 'privacy_url', 'terms_url', 'redirect_uris', 'scopes', 'events_url', 'events_secret', 'active', 'can_provision', 'created_by'];

    protected $hidden = ['secret_hash', 'events_secret'];

    protected $casts = ['redirect_uris' => 'array', 'scopes' => 'array', 'events_secret' => 'encrypted', 'active' => 'boolean', 'can_provision' => 'boolean'];

    public function connections(): HasMany
    {
        return $this->hasMany(OauthConnection::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('active', true);
    }

    /**
     * Cadastra o aplicativo e devolve o segredo do cliente e o segredo dos eventos em texto, para mostrar uma única vez.
     *
     * @param  array{name: string, redirect_uris: list<string>, scopes: list<string>, events_url?: string|null, can_provision?: bool, logo_url?: string|null, homepage_url?: string|null, privacy_url?: string|null, terms_url?: string|null}  $data
     * @return array{0: self, 1: string, 2: string|null}
     */
    public static function register(array $data, ?User $by = null): array
    {
        $secret = 'odcs_'.Str::random(48);
        $eventsSecret = ! empty($data['events_url']) ? 'whsec_'.Str::random(32) : null;
        $client = static::create([
            'client_id' => Str::random(32),
            'secret_hash' => hash('sha256', $secret),
            'name' => $data['name'],
            'logo_url' => $data['logo_url'] ?? null,
            'homepage_url' => $data['homepage_url'] ?? null,
            'privacy_url' => $data['privacy_url'] ?? null,
            'terms_url' => $data['terms_url'] ?? null,
            'redirect_uris' => array_values($data['redirect_uris']),
            'scopes' => array_values($data['scopes']),
            'events_url' => $data['events_url'] ?? null,
            'events_secret' => $eventsSecret,
            'active' => true,
            'can_provision' => (bool) ($data['can_provision'] ?? false),
            'created_by' => $by?->id,
        ]);

        return [$client, $secret, $eventsSecret];
    }

    /** Troca o segredo do cliente (o antigo para de valer na hora) e devolve o novo, para mostrar uma única vez. */
    public function rotateSecret(): string
    {
        $secret = 'odcs_'.Str::random(48);
        $this->forceFill(['secret_hash' => hash('sha256', $secret)])->save();

        return $secret;
    }

    public function verifySecret(string $secret): bool
    {
        return hash_equals($this->secret_hash, hash('sha256', $secret));
    }

    /** Endereço de retorno cadastrado, comparado byte a byte (sem curinga nem prefixo). */
    public function allowsRedirect(string $uri): bool
    {
        return in_array($uri, $this->redirect_uris ?? [], true);
    }

    /** O log de atividades nunca leva o hash do segredo nem o segredo dos eventos. */
    public function activityChanges(array $changes): array
    {
        return collect($changes)->except(['secret_hash', 'events_secret'])->all();
    }

    public function activityLabel(): string
    {
        return $this->name;
    }
}
