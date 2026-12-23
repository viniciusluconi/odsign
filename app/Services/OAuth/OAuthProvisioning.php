<?php

namespace App\Services\OAuth;

use App\Models\Envelope;
use App\Models\OauthClient;
use App\Models\OauthConnection;
use App\Models\User;
use App\Services\SignupService;
use App\Support\LegalInfo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Provisão de conta pelo aplicativo conectado (`POST /oauth/provision`, docs/integracoes/oauth.md): o aplicativo
 * marcado com `can_provision` cria a conta no ODSign junto com o cadastro dele, servidor a servidor, e recebe os
 * tokens da conexão sem passar pela tela de consentimento — porque é o próprio cadastro da pessoa, feito lá com os
 * mesmos dados e com o e-mail já confirmado por ele. Hoje só o Orvya (decisão de 09/12/2026).
 *
 * Três saídas:
 * - `created`: e-mail livre. Conta e usuário administrador nascem aqui (SignupService::provision, no plano do cadastro)
 *   e a conexão sai pronta.
 * - `linked`: o e-mail já é de uma conta deste ODSign que ninguém usou — um único usuário, administrador, e nenhum
 *   envelope. Vincula sem consentimento: não há envelope de terceiro para o aplicativo alcançar.
 * - `409 account_exists`: o e-mail já é de uma conta em uso, ou de alguém que não pode autorizar. Nada é criado nem
 *   vinculado; o `reason` diz ao aplicativo o que mostrar para a pessoa, que então conecta pelo consentimento.
 */
class OAuthProvisioning
{
    /** Motivos do 409, para o aplicativo escolher o texto. */
    public const REASONS = [
        'consent' => 'Este e-mail já tem uma conta no ODSign em uso. Conecte-a pelo "Conectar com ODSign".',
        'role' => 'Este e-mail pertence a uma conta do ODSign em que a pessoa não é administradora. Só um administrador conecta aplicativos.',
        'plano' => 'A conta deste e-mail no ODSign está aguardando a contratação de um plano.',
        'suspensa' => 'A conta deste e-mail no ODSign está suspensa.',
        'bloqueado' => 'O usuário deste e-mail está bloqueado no ODSign.',
        'celular' => 'A conta deste e-mail no ODSign precisa confirmar o celular antes de conectar aplicativos.',
        'conta' => 'Este e-mail é de um usuário do ODSign que não pertence a uma conta.',
    ];

    public function __construct(
        protected OAuthServer $server,
        protected OAuthConnections $connections,
        protected SignupService $signups,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> a resposta do /oauth/token mais `provisioned` (created, linked ou existing)
     *
     * @throws OAuthError
     */
    public function provision(OauthClient $client, array $input): array
    {
        if (! $client->can_provision) {
            throw OAuthError::token('unauthorized_client', 'Este aplicativo não cria contas no ODSign.', 403);
        }
        $email = is_string($input['email'] ?? null) ? mb_strtolower(trim($input['email'])) : '';
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $company = is_string($input['company'] ?? null) ? trim($input['company']) : null;
        $externalId = is_string($input['external_id'] ?? null) ? trim($input['external_id']) : '';
        $terms = is_string($input['terms_version'] ?? null) ? trim($input['terms_version']) : '';
        if ($email === '' || mb_strlen($email) > 190 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw OAuthError::token('invalid_request', 'Informe um e-mail válido.');
        }
        if ($name === '' || mb_strlen($name) > 140) {
            throw OAuthError::token('invalid_request', 'Informe o nome da pessoa (até 140 caracteres).');
        }
        if ($company !== null && mb_strlen($company) > 150) {
            throw OAuthError::token('invalid_request', 'O nome da empresa tem no máximo 150 caracteres.');
        }
        if ($externalId === '' || mb_strlen($externalId) > 64) {
            throw OAuthError::token('invalid_request', 'Informe o external_id da conta no aplicativo (até 64 caracteres).');
        }
        if ($terms !== '' && ! preg_match('/^\d{1,4}(\.\d{1,4}){0,2}$/', $terms)) {
            throw OAuthError::token('invalid_request', 'Informe em terms_version o número da versão dos Termos do ODSign que a pessoa aceitou (ex.: '.LegalInfo::VERSION.').');
        }
        $scopes = $this->server->scopes($input['scope'] ?? null, $client);
        if ($scopes === null) {
            throw OAuthError::token('invalid_scope', 'Escopo desconhecido ou não permitido a este aplicativo.');
        }
        if (! $this->signups->plan()) {
            throw OAuthError::token('temporarily_unavailable', 'Não é possível criar contas agora. Tente de novo mais tarde.', 503);
        }

        // Chamada repetida (a fila do aplicativo tentou de novo): a mesma conexão, com um par de tokens novo.
        if ($existing = $this->existing($client, $externalId)) {
            return $this->tokens($existing, 'existing');
        }
        $lock = Cache::lock('oauth-provision:'.$client->id.':'.hash('sha256', $externalId), 60);
        if (! $lock->get()) {
            throw OAuthError::token('temporarily_unavailable', 'Já há uma criação de conta em andamento. Tente de novo em instantes.', 503);
        }
        try {
            if ($existing = $this->existing($client, $externalId)) {
                return $this->tokens($existing, 'existing');
            }
            $user = User::with('account')->where('email', $email)->first();
            if ($user) {
                return $this->link($client, $user, $scopes, $externalId);
            }
            try {
                $created = $this->signups->provision([
                    'email' => $email, 'name' => $name, 'company' => $company, 'terms' => $terms ?: null,
                    'origin' => ['source' => 'app', 'client' => $client->client_id, 'external_id' => $externalId],
                ]);
            } catch (RuntimeException $e) {
                // O e-mail pode ter nascido entre a consulta e a gravação (dois cadastros ao mesmo tempo).
                if ($again = User::with('account')->where('email', $email)->first()) {
                    return $this->link($client, $again, $scopes, $externalId);
                }
                throw OAuthError::token('temporarily_unavailable', 'Não foi possível criar a conta agora. Tente de novo mais tarde.', 503);
            } catch (Throwable $e) {
                Log::error('[OAuth] Provisão de conta falhou: '.$e->getMessage());
                throw OAuthError::token('temporarily_unavailable', 'Não foi possível criar a conta agora. Tente de novo mais tarde.', 503);
            }

            return $this->connect($client, $created, $scopes, $externalId, 'created');
        } finally {
            $lock->release();
        }
    }

    /** Conexão ativa já provisionada para esta conta do aplicativo. */
    private function existing(OauthClient $client, string $externalId): ?OauthConnection
    {
        return OauthConnection::withoutGlobalScopes()->with(['client', 'user.account'])
            ->where('oauth_client_id', $client->id)->where('external_id', $externalId)->whereNull('revoked_at')->first();
    }

    /**
     * E-mail já cadastrado: vincula sem consentimento só a conta que ninguém usou (um usuário, administrador, nenhum
     * envelope). Em qualquer outro caso, 409 com o motivo — o aplicativo manda a pessoa conectar pelo consentimento.
     *
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     *
     * @throws OAuthError
     */
    private function link(OauthClient $client, User $user, array $scopes, string $externalId): array
    {
        $reason = $this->server->refusal($user) ?? ($this->untouched($user) ? null : 'consent');
        if ($reason !== null) {
            throw OAuthError::conflict('account_exists', self::REASONS[$reason] ?? self::REASONS['consent'], ['reason' => $reason, 'role' => $user->role]);
        }

        return $this->connect($client, $user, $scopes, $externalId, 'linked');
    }

    /**
     * Conta que ninguém usou: o único usuário é esta pessoa e nenhum envelope foi criado. Sem envelope de terceiro, o
     * vínculo automático não dá ao aplicativo nada que já não seja da própria pessoa.
     */
    private function untouched(User $user): bool
    {
        $users = User::withoutGlobalScopes()->where('account_id', $user->account_id)->count();
        if ($users !== 1) {
            return false;
        }

        return ! Envelope::withoutGlobalScopes()->where('account_id', $user->account_id)->exists();
    }

    /**
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     */
    private function connect(OauthClient $client, User $user, array $scopes, string $externalId, string $provisioned): array
    {
        [$connection, $tokens] = DB::transaction(function () use ($client, $user, $scopes, $externalId) {
            $connection = OauthConnection::create([
                'oauth_client_id' => $client->id,
                'account_id' => $user->account_id,
                'user_id' => $user->id,
                'external_id' => $externalId,
                'scopes' => $scopes,
            ]);
            $connection->setRelation('client', $client);

            return [$connection, $this->server->issueTokens($connection)];
        });
        $connection->setRelation('user', $user);
        $this->connections->connected($connection);

        return $this->server->tokenResponse($connection, $tokens) + ['provisioned' => $provisioned];
    }

    /** @return array<string, mixed> */
    private function tokens(OauthConnection $connection, string $provisioned): array
    {
        return $this->server->tokenResponse($connection, $this->server->issueTokens($connection)) + ['provisioned' => $provisioned];
    }
}
