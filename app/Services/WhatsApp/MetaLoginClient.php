<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Graph API na conexão do WhatsApp pela tela da Meta (MetaLogin), com o token de quem entrou no Facebook: os portfólios
 * dessa pessoa, as contas WhatsApp Business e os números deles, e o usuário do sistema de onde sai o token permanente.
 */
class MetaLoginClient extends MetaClient
{
    /** Endereço da tela da Meta (Login do Facebook para Empresas): a configuração do aplicativo diz as permissões. */
    public function dialogUrl(string $configId, string $redirectUri, string $state): string
    {
        return 'https://www.facebook.com/'.$this->version().'/dialog/oauth?'.http_build_query([
            'client_id' => $this->appId, 'config_id' => $configId, 'redirect_uri' => $redirectUri, 'response_type' => 'code', 'state' => $state,
        ]);
    }

    /** Troca o código da volta pelo token da pessoa; o endereço de retorno tem de ser o mesmo da ida. */
    public function exchangeCode(string $code, string $redirectUri): string
    {
        try {
            $res = Http::baseUrl(self::BASE_URL.'/'.$this->version())->acceptJson()->connectTimeout(10)->timeout(20)
                ->get('oauth/access_token', ['client_id' => $this->appId, 'client_secret' => $this->appSecret, 'redirect_uri' => $redirectUri, 'code' => $code]);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
        $token = $res->json('access_token');

        return is_string($token) && $token !== '' ? $token : throw new MetaApiException('A Meta não devolveu o acesso. Tente de novo.');
    }

    /** @return list<array<string, mixed>> portfólios empresariais de quem entrou */
    public function businesses(): array
    {
        return array_values($this->call('get', 'me/businesses', ['fields' => 'id,name', 'limit' => 100])['data'] ?? []);
    }

    /** @return list<array<string, mixed>> contas WhatsApp Business do portfólio */
    public function accountsOf(string $businessId): array
    {
        return array_values($this->call('get', $businessId.'/owned_whatsapp_business_accounts', ['fields' => 'id,name', 'limit' => 100])['data'] ?? []);
    }

    /** @return list<array<string, mixed>> números da conta */
    public function numbersOf(string $accountId): array
    {
        return array_values($this->call('get', $accountId.'/phone_numbers', ['fields' => 'id,display_phone_number,verified_name,status', 'limit' => 50])['data'] ?? []);
    }

    /** @return list<array<string, mixed>> usuários do sistema do portfólio (só para o administrador dele) */
    public function systemUsers(string $businessId): array
    {
        return array_values($this->call('get', $businessId.'/system_users', ['fields' => 'id,name,role', 'limit' => 100])['data'] ?? []);
    }

    public function createSystemUser(string $businessId, string $name): string
    {
        $id = $this->call('post', $businessId.'/system_users', ['name' => $name, 'role' => 'EMPLOYEE'])['id'] ?? null;

        return $id ? (string) $id : throw new MetaApiException('A Meta não criou o usuário do sistema. Tente de novo ou escolha um que já existe.');
    }

    /** Dá ao usuário do sistema o controle da conta WhatsApp Business (repetir não muda nada). */
    public function assignAccount(string $accountId, string $systemUserId): void
    {
        $this->call('post', $accountId.'/assigned_users', ['user' => $systemUserId, 'tasks' => ['MANAGE']]);
    }

    /**
     * Token do usuário do sistema para este aplicativo. Sem set_token_expires_in_60_days, ele não expira.
     *
     * @param  list<string>  $scopes
     */
    public function systemUserToken(string $systemUserId, array $scopes): string
    {
        try {
            $this->call('post', $systemUserId.'/applications', ['business_app' => $this->appId]);
        } catch (MetaApiException) {
            // Aplicativo já instalado no usuário do sistema; se não estiver, a geração do token logo abaixo diz o motivo.
        }
        $token = $this->call('post', $systemUserId.'/access_tokens', ['business_app' => $this->appId, 'scope' => implode(',', $scopes)])['access_token'] ?? null;

        return is_string($token) && $token !== '' ? $token : throw new MetaApiException('A Meta não gerou o token do usuário do sistema. Tente de novo.');
    }
}
