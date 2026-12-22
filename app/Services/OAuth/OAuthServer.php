<?php

namespace App\Services\OAuth;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\OauthAuthorization;
use App\Models\OauthClient;
use App\Models\OauthConnection;
use App\Models\OauthRefreshToken;
use App\Models\User;
use App\Services\Auth\AppLogins;
use App\Services\Auth\LoginHandoffs;
use App\Services\Firebase\FirebaseSessions;
use App\Services\Help\HelpCenter;
use App\Services\PhoneVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Servidor de autorização OAuth 2.0 do ODSign (docs/integracoes/oauth.md), no desenho do login do app do iPhone
 * (AppLogins) e sobre o mesmo login (LoginHandoffs), sem pacote de OAuth:
 *
 * 1. GET /oauth/authorize: confere o aplicativo e o endereço de retorno (inválidos: página de erro, nunca
 *    redireciona) e o resto do pedido (PKCE S256 obrigatório, state, escopos). Sem sessão, guarda o pedido
 *    (PENDING) e manda ao login ou ao cadastro; o pedido vence o destino do cadastro e volta ao consentimento.
 * 2. Tela de consentimento, sempre exibida: Permitir grava um código de uso único de CODE_SECONDS (só o SHA-256) e
 *    volta ao aplicativo com code, state e iss (RFC 9207); Cancelar devolve access_denied. Só o administrador da
 *    conta autoriza (D4).
 * 3. POST /oauth/token: o aplicativo troca o código (com o code_verifier e o segredo) pela conexão, por um access
 *    token de ACCESS_SECONDS (api_tokens.kind = oauth) e por um refresh token rotativo que vence depois de
 *    REFRESH_DAYS dias sem uso. Código repetido revoga o que ele já emitiu; refresh token repetido fora da janela
 *    de tolerância revoga a conexão inteira (RFC 9700 §4.14.2).
 * 4. POST /oauth/revoke (RFC 7009): o aplicativo desconecta.
 */
class OAuthServer
{
    public const ACCESS_SECONDS = 3600;

    public const REFRESH_DAYS = 180;

    public const CODE_SECONDS = 60;

    /** Tempo para entrar (ou criar a conta) e decidir na tela de consentimento. */
    public const REQUEST_MINUTES = 15;

    /** Tolerância para o mesmo refresh token chegar de novo logo depois da renovação (pedidos simultâneos). */
    public const REUSE_GRACE_SECONDS = 60;

    /** Sessão do app: o pedido de autorização em andamento de quem ainda vai entrar ou criar a conta. */
    public const PENDING = 'oauth.pending';

    /** Respostas com token ou código (RFC 6749 §5.1). */
    public const NO_STORE = ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'];

    /**
     * Escopos, na ordem da tela de consentimento, com o texto que a pessoa lê. O token pessoal vale por todos.
     *
     * @var array<string, array{label: string, description: string, icon: string}>
     */
    public const SCOPES = [
        'account:read' => ['label' => 'Ver a conta e o plano', 'description' => 'O nome da conta, o seu nome e perfil, o plano, os limites e o uso do mês e as formas de envio e de autenticação disponíveis.', 'icon' => 'Building2'],
        'envelopes:read' => ['label' => 'Ver os envelopes', 'description' => 'Os envelopes da conta, os destinatários, o andamento das assinaturas e o histórico de cada um.', 'icon' => 'FileText'],
        'envelopes:write' => ['label' => 'Criar e enviar envelopes', 'description' => 'Criar rascunhos e enviar, reenviar e anular envelopes em seu nome.', 'icon' => 'Send'],
        'documents:read' => ['label' => 'Baixar os documentos', 'description' => 'Os documentos originais e assinados, a trilha de assinaturas e as provas de integridade.', 'icon' => 'Download'],
    ];

    /** Por que a pessoa não pode autorizar (chaves de refusalInfo). */
    public const REFUSALS = ['impersonating', 'conta', 'bloqueado', 'suspensa', 'plano', 'celular', 'role'];

    public function __construct(protected OAuthConnections $connections) {}

    /** Identificador do servidor (RFC 8414 e RFC 9207): o endereço do app, sem barra no fim. */
    public static function issuer(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** Endereço de volta ao aplicativo, sempre com o iss (também nos erros, RFC 9207 §2). */
    public static function returnUrl(string $redirectUri, array $params): string
    {
        $params = array_filter($params + ['iss' => self::issuer()], fn ($v) => $v !== null && $v !== '');

        return $redirectUri.(str_contains($redirectUri, '?') ? '&' : '?').http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Confere o pedido do GET /oauth/authorize, na ordem do RFC 6749 §4.1.2.1.
     *
     * @return array{client: OauthClient, redirect_uri: string, scopes: list<string>, state: string, code_challenge: string, prompt: string|null, screen_hint: string|null, login_hint: string|null}
     *
     * @throws OAuthError
     */
    public function validate(array $q): array
    {
        $clientId = $q['client_id'] ?? null;
        $client = is_string($clientId) && $clientId !== '' ? OauthClient::where('client_id', $clientId)->first() : null;
        if (! $client || ! $client->active) {
            throw OAuthError::page('O aplicativo que pediu a conexão não está cadastrado no '.config('app.name').' ou foi desativado.');
        }
        $redirect = $q['redirect_uri'] ?? null;
        if (! is_string($redirect) || ! $client->allowsRedirect($redirect)) {
            throw OAuthError::page('O endereço de retorno do aplicativo não confere com o cadastrado. Por segurança, a conexão não continua.');
        }
        $state = is_string($q['state'] ?? null) ? $q['state'] : null;
        $fail = fn (string $error, string $description) => throw OAuthError::redirect($redirect, $error, $description, $state);

        if (($q['response_type'] ?? null) !== 'code') {
            $fail('unsupported_response_type', 'Use response_type=code.');
        }
        if ($state === null || $state === '' || strlen($state) > 255) {
            $fail('invalid_request', 'O parâmetro state é obrigatório, com até 255 caracteres.');
        }
        // Sem o método, o padrão do RFC 7636 seria "plain": só S256 é aceito, também para o aplicativo com segredo.
        if (($q['code_challenge_method'] ?? null) !== 'S256' || ! AppLogins::validChallenge($q['code_challenge'] ?? null)) {
            $fail('invalid_request', 'PKCE é obrigatório: envie code_challenge com code_challenge_method=S256.');
        }
        $scopes = $this->scopes($q['scope'] ?? null, $client);
        if ($scopes === null) {
            $fail('invalid_scope', 'Escopo não permitido para este aplicativo.');
        }
        $prompt = $q['prompt'] ?? null;
        if ($prompt !== null && ! in_array($prompt, ['login', 'consent', 'none'], true)) {
            $fail('invalid_request', 'O parâmetro prompt aceita login, consent ou none.');
        }
        $hint = $q['login_hint'] ?? null;

        return [
            'client' => $client,
            'redirect_uri' => $redirect,
            'scopes' => $scopes,
            'state' => $state,
            'code_challenge' => $q['code_challenge'],
            'prompt' => $prompt,
            'screen_hint' => ($q['screen_hint'] ?? null) === 'signup' ? 'signup' : null,
            'login_hint' => is_string($hint) && filter_var($hint, FILTER_VALIDATE_EMAIL) ? $hint : null,
        ];
    }

    /**
     * Escopos pedidos (separados por espaço), na ordem de SCOPES; sem o parâmetro, os permitidos ao aplicativo
     * (RFC 6749 §3.3). Null quando algum não existe ou não é permitido.
     *
     * @return list<string>|null
     */
    public function scopes(mixed $raw, OauthClient $client): ?array
    {
        $allowed = array_values(array_intersect(array_keys(self::SCOPES), $client->scopes ?? []));
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return $allowed ?: null;
        }
        if (! is_string($raw)) {
            return null;
        }
        $asked = array_unique(preg_split('/ +/', trim($raw)) ?: []);
        if (array_diff($asked, $allowed)) {
            return null;
        }

        return array_values(array_intersect(array_keys(self::SCOPES), $asked));
    }

    /** O pedido de quem ainda vai entrar, guardado na sessão do app (sem o prompt, para não pedir o login de novo). */
    public function rememberPending(Request $request, array $params): void
    {
        $request->session()->put(self::PENDING, ['url' => self::authorizeUrl($params), 'at' => now()->getTimestamp()]);
    }

    /** Endereço do /oauth/authorize com o pedido já conferido (sem prompt, screen_hint e login_hint). */
    public static function authorizeUrl(array $params): string
    {
        return self::appUrl('/oauth/authorize?'.http_build_query(array_filter([
            'response_type' => 'code',
            'client_id' => $params['client']->client_id,
            'redirect_uri' => $params['redirect_uri'],
            'scope' => implode(' ', $params['scopes']),
            'state' => $params['state'],
            'code_challenge' => $params['code_challenge'],
            'code_challenge_method' => 'S256',
        ], fn ($v) => $v !== null && $v !== '')));
    }

    /** Endereço absoluto no app, sempre a partir do APP_URL (nunca do Host da requisição). */
    protected static function appUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    /**
     * Depois de entrar ou criar a conta: o pedido de autorização guardado na sessão, se ainda valer. Ele vence o destino
     * do cadastro (início ou Plano e cobrança), do Google e do código por SMS, para a pessoa voltar ao consentimento.
     */
    public function takePending(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }
        $pending = $request->session()->pull(self::PENDING);
        if (! is_array($pending) || ! is_string($pending['url'] ?? null) || ! is_int($pending['at'] ?? null)
            || $pending['at'] < now()->subMinutes(self::REQUEST_MINUTES)->getTimestamp()) {
            return null;
        }
        $path = LoginHandoffs::appPath($pending['url']);
        if ($path === null || parse_url($path, PHP_URL_PATH) !== '/oauth/authorize') {
            return null;
        }

        return self::appUrl($path);
    }

    /**
     * Por que esta pessoa não pode autorizar agora (chave de REFUSALS) ou null. O Superadmin da plataforma que é
     * administrador de uma conta conecta por ela, como no token pessoal: a API fica no escopo da conta de quem autorizou
     * (AuthenticateToken). Sem conta, não há o que conectar. O login do app do iPhone (AppLogins) segue recusando o
     * Superadmin.
     */
    public function refusal(User $user, ?Request $request = null): ?string
    {
        if ($request?->hasSession() && $request->session()->has('impersonator_id')) {
            return 'impersonating';
        }

        return match (true) {
            ! $user->account_id => 'conta',
            $user->status === 'blocked' => 'bloqueado',
            ! $user->isActive() => $user->account?->awaitingPlan() ? 'plano' : 'suspensa',
            ! $user->phone_verified_at && app(PhoneVerification::class)->required() => 'celular',
            $user->role !== 'admin' => 'role',
            default => null,
        };
    }

    /**
     * Texto da recusa na tela de consentimento, com o próximo passo quando há um.
     *
     * @return array{code: string, title: string, message: string, link: array{label: string, href: string}|null}
     */
    public function refusalInfo(string $code, User $user, OauthClient $client): array
    {
        $app = config('app.name');
        $account = $user->account;
        [$title, $message, $link] = match ($code) {
            'impersonating' => ['Indisponível no "acessar como"', "Para conectar o {$client->name}, a própria pessoa precisa entrar no {$app} e autorizar.", null],
            'conta' => ['Este usuário não pertence a uma conta', "Entre com o usuário de uma conta do {$app} para conectar o {$client->name}.", null],
            'bloqueado' => ['Seu usuário está bloqueado', 'Fale com um administrador da conta para voltar a usar o '.$app.'.', null],
            'suspensa' => ['A conta está suspensa', "Enquanto a conta estiver suspensa, nenhum aplicativo pode ser conectado. Fale com a equipe do {$app}.", null],
            'plano' => ['A conta está aguardando um plano', 'Contrate um plano para voltar a enviar documentos e conectar aplicativos.', ['label' => 'Ir para Plano e cobrança', 'href' => route('settings.plan')]],
            'celular' => ['Confirme seu celular', "Antes de conectar o {$client->name}, confirme o seu celular.", ['label' => 'Confirmar celular', 'href' => route('phone.show')]],
            default => ['Só um administrador pode conectar', 'Seu perfil na conta '.($account?->name ?? '').' é '.(User::ROLES[$user->role] ?? $user->role).". Peça a um administrador da conta para conectar o {$client->name}.", null],
        };

        return ['code' => $code, 'title' => $title, 'message' => $message, 'link' => $link];
    }

    /** Abre a tela de consentimento: grava o pedido, que vale REQUEST_MINUTES. */
    public function start(Request $request, array $params, User $user): OauthAuthorization
    {
        return OauthAuthorization::create([
            'oauth_client_id' => $params['client']->id,
            'user_id' => $user->id,
            'account_id' => $user->account_id,
            'redirect_uri' => $params['redirect_uri'],
            'scopes' => $params['scopes'],
            'state' => $params['state'],
            'code_challenge' => $params['code_challenge'],
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'expires_at' => now()->addMinutes(self::REQUEST_MINUTES),
        ]);
    }

    /** Permitir: código de uso único (só o SHA-256) e o endereço de volta ao aplicativo. */
    public function approve(OauthAuthorization $authorization): string
    {
        $code = Str::random(48);
        $authorization->forceFill(['code_hash' => hash('sha256', $code), 'code_expires_at' => now()->addSeconds(self::CODE_SECONDS)])->save();

        return self::returnUrl($authorization->redirect_uri, ['code' => $code, 'state' => $authorization->state]);
    }

    /** Cancelar (ou a recusa): o pedido encerra e o aplicativo recebe access_denied. */
    public function deny(OauthAuthorization $authorization, string $description = 'A pessoa cancelou a conexão.'): string
    {
        $authorization->forceFill(['expires_at' => now()])->save();

        return self::returnUrl($authorization->redirect_uri, ['error' => 'access_denied', 'error_description' => $description, 'state' => $authorization->state]);
    }

    /**
     * Autenticação do aplicativo no /oauth/token e no /oauth/revoke: HTTP Basic (client_secret_basic, com o
     * form-urlencoded do RFC 6749 §2.3.1) ou no corpo (client_secret_post), nunca os dois.
     *
     * @throws OAuthError
     */
    public function authenticateClient(Request $request): OauthClient
    {
        $basicId = $request->getUser();
        $basic = is_string($basicId) && $basicId !== '';
        if ($basic && ($request->request->has('client_secret') || $request->request->has('client_id'))) {
            throw OAuthError::token('invalid_request', 'Autentique o aplicativo de um jeito só: pelo cabeçalho Authorization ou pelo corpo.');
        }
        $id = $basic ? urldecode($basicId) : $request->request->get('client_id');
        $secret = $basic ? urldecode((string) $request->getPassword()) : $request->request->get('client_secret');
        $client = is_string($id) && $id !== '' ? OauthClient::where('client_id', $id)->first() : null;
        if (! $client || ! $client->active || ! is_string($secret) || $secret === '' || ! $client->verifySecret($secret)) {
            throw OAuthError::client($basic);
        }

        return $client;
    }

    /**
     * grant_type=authorization_code: confere o código (deste aplicativo, do mesmo redirect_uri e com o verificador
     * PKCE), consome-o uma única vez dentro do prazo e cria a conexão com os tokens. Verificador ou redirect_uri errados
     * não gastam o código (quem o interceptou não atrapalha o aplicativo de verdade).
     *
     * @throws OAuthError
     */
    public function exchangeCode(OauthClient $client, array $input): array
    {
        $code = $input['code'] ?? null;
        $redirect = $input['redirect_uri'] ?? null;
        $verifier = $input['code_verifier'] ?? null;
        if (! is_string($code) || $code === '') {
            throw OAuthError::token('invalid_request', 'Informe o code recebido na volta da autorização.');
        }
        if (! is_string($redirect) || $redirect === '') {
            throw OAuthError::token('invalid_request', 'Informe o redirect_uri usado na autorização.');
        }
        if (! is_string($verifier) || $verifier === '') {
            throw OAuthError::token('invalid_request', 'Informe o code_verifier (PKCE).');
        }
        $invalid = fn (string $why = 'Código de autorização inválido, vencido ou já usado.') => OAuthError::token('invalid_grant', $why);
        $authorization = preg_match('/^[A-Za-z0-9]{48}$/', $code) ? OauthAuthorization::with('connection')->where('code_hash', hash('sha256', $code))->first() : null;
        if (! $authorization || (int) $authorization->oauth_client_id !== (int) $client->id) {
            throw $invalid();
        }
        if ($authorization->consumed_at) {
            // Código repetido: o que ele já emitiu deixa de valer (alguém pode ter interceptado o código).
            if ($authorization->connection) {
                $this->connections->revoke($authorization->connection, 'code_reuse');
            }
            throw $invalid();
        }
        if ($authorization->redirect_uri !== $redirect) {
            throw $invalid('O redirect_uri não é o mesmo da autorização.');
        }
        if (! AppLogins::validVerifier($verifier) || ! hash_equals($authorization->code_challenge, AppLogins::challengeFor($verifier))) {
            throw $invalid('O code_verifier não confere com o code_challenge da autorização.');
        }
        $used = OauthAuthorization::whereKey($authorization->id)->whereNull('consumed_at')->where('code_expires_at', '>', now())->update(['consumed_at' => now()]);
        if (! $used) {
            throw $invalid();
        }
        $user = User::with('account')->find($authorization->user_id);
        if (! $user || (int) $user->account_id !== (int) $authorization->account_id || $this->refusal($user) !== null) {
            throw $invalid('Quem autorizou não pode mais conectar aplicativos a esta conta.');
        }

        [$connection, $tokens] = DB::transaction(function () use ($client, $authorization, $user) {
            $connection = OauthConnection::create([
                'oauth_client_id' => $client->id,
                'account_id' => $user->account_id,
                'user_id' => $user->id,
                'scopes' => $authorization->scopes,
            ]);
            $connection->setRelation('client', $client);
            $authorization->forceFill(['oauth_connection_id' => $connection->id])->save();

            return [$connection, $this->issueTokens($connection)];
        });
        $connection->setRelation('user', $user);
        $this->connections->connected($connection);

        return $this->tokenResponse($connection, $tokens);
    }

    /**
     * grant_type=refresh_token: rotação. O token gasto não vale de novo: dentro de REUSE_GRACE_SECONDS (dois pedidos ao
     * mesmo tempo, ou a resposta anterior perdida) é aceito; depois disso, revoga a conexão inteira.
     *
     * @throws OAuthError
     */
    public function refresh(OauthClient $client, array $input): array
    {
        $plain = $input['refresh_token'] ?? null;
        if (! is_string($plain) || $plain === '') {
            throw OAuthError::token('invalid_request', 'Informe o refresh_token.');
        }
        $invalid = fn (string $why = 'Refresh token inválido, vencido ou revogado.') => OAuthError::token('invalid_grant', $why);
        $token = preg_match('/^odrt_[A-Za-z0-9]{48}$/', $plain) ? OauthRefreshToken::with('connection.client')->where('token_hash', hash('sha256', $plain))->first() : null;
        $connection = $token?->connection;
        if (! $token || ! $connection || (int) $connection->oauth_client_id !== (int) $client->id) {
            throw $invalid();
        }
        if ($connection->revoked_at || $token->revoked_at) {
            throw $invalid('A conexão foi desfeita. Conecte de novo.');
        }
        if ($token->expires_at->isPast()) {
            throw $invalid('O refresh token venceu depois de '.self::REFRESH_DAYS.' dias sem uso. Conecte de novo.');
        }
        $user = User::with('account')->find($connection->user_id);
        if (! $connection->authorizedBy($user)) {
            $this->connections->revoke($connection, 'user');
            throw $invalid('Quem autorizou não é mais administrador da conta. Peça a um administrador para conectar de novo.');
        }
        $now = now();
        $rotated = OauthRefreshToken::whereKey($token->id)->whereNull('rotated_at')->whereNull('revoked_at')->update(['rotated_at' => $now]);
        if (! $rotated) {
            $token->refresh();
            $graceful = $token->rotated_at && ! $token->revoked_at && $token->rotated_at->diffInSeconds($now, true) <= self::REUSE_GRACE_SECONDS;
            if (! $graceful) {
                $this->connections->revoke($connection, 'reuse');
                throw $invalid('Este refresh token já foi usado. Por segurança, a conexão foi desfeita: conecte de novo.');
            }
        }
        $tokens = $this->issueTokens($connection, $token);
        if ($rotated) {
            $token->forceFill(['replaced_by' => $tokens['refresh']->id])->save();
        }
        $connection->setRelation('user', $user);

        return $this->tokenResponse($connection, $tokens);
    }

    /**
     * POST /oauth/revoke (RFC 7009): o access token ou o refresh token de uma conexão deste aplicativo desfaz a conexão
     * (todos os tokens dela). Token desconhecido não é erro; token de outro aplicativo é recusado.
     *
     * @throws OAuthError
     */
    public function revoke(OauthClient $client, array $input): void
    {
        $plain = $input['token'] ?? null;
        if (! is_string($plain) || $plain === '') {
            throw OAuthError::token('invalid_request', 'Informe o token a revogar.');
        }
        $hash = hash('sha256', $plain);
        // O token_type_hint só muda a ordem da procura (RFC 7009 §2.1).
        $lookups = [
            'refresh_token' => fn () => OauthRefreshToken::with('connection')->where('token_hash', $hash)->first()?->connection,
            'access_token' => fn () => ApiToken::with('connection')->where('kind', 'oauth')->where('token_hash', $hash)->first()?->connection,
        ];
        if (($input['token_type_hint'] ?? null) === 'access_token') {
            $lookups = array_reverse($lookups, true);
        }
        $connection = null;
        foreach ($lookups as $lookup) {
            if ($connection = $lookup()) {
                break;
            }
        }
        if (! $connection) {
            return;
        }
        if ((int) $connection->oauth_client_id !== (int) $client->id) {
            throw OAuthError::token('invalid_request', 'Este token não é deste aplicativo.');
        }
        $this->connections->revoke($connection, 'client');
    }

    /**
     * Novo par de tokens da conexão: access token de ACCESS_SECONDS e refresh token de REFRESH_DAYS dias.
     *
     * @return array{access: string, refresh_plain: string, refresh: OauthRefreshToken}
     */
    public function issueTokens(OauthConnection $connection, ?OauthRefreshToken $parent = null): array
    {
        [, $access] = ApiToken::issueOauth($connection, (string) $connection->client?->name, self::ACCESS_SECONDS);
        $plain = 'odrt_'.Str::random(48);
        $refresh = OauthRefreshToken::create([
            'oauth_connection_id' => $connection->id,
            'token_hash' => hash('sha256', $plain),
            'parent_id' => $parent?->id,
            'expires_at' => now()->addDays(self::REFRESH_DAYS),
        ]);

        return ['access' => $access, 'refresh_plain' => $plain, 'refresh' => $refresh];
    }

    /** Resposta do /oauth/token (RFC 6749 §5.1), com a conexão: id, conta e quem autorizou. */
    public function tokenResponse(OauthConnection $connection, array $tokens): array
    {
        $user = $connection->user;
        $account = $user?->account ?? Account::find($connection->account_id);

        return [
            'access_token' => $tokens['access'],
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_SECONDS,
            'refresh_token' => $tokens['refresh_plain'],
            'scope' => implode(' ', $connection->scopes ?? []),
            'connection' => [
                'id' => $connection->id,
                'account' => ['id' => $connection->account_id, 'name' => $account?->name],
                'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role] : null,
            ],
        ];
    }

    /** Conexão do access token OAuth da requisição (para o limitador da API), sem depender da ordem dos middlewares. */
    public static function connectionIdFor(Request $request): ?int
    {
        if ($connection = $request->attributes->get('oauth_connection')) {
            return (int) $connection->id;
        }
        $bearer = $request->bearerToken();
        if (! is_string($bearer) || ! str_starts_with($bearer, 'odat_')) {
            return null;
        }
        $id = ApiToken::where('kind', 'oauth')->where('token_hash', hash('sha256', $bearer))->value('oauth_connection_id');

        return $id !== null ? (int) $id : null;
    }

    /** Metadados do servidor (RFC 8414), em /.well-known/oauth-authorization-server. */
    public function metadata(): array
    {
        $issuer = self::issuer();

        return [
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer.'/oauth/authorize',
            'token_endpoint' => $issuer.'/oauth/token',
            'revocation_endpoint' => $issuer.'/oauth/revoke',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
            'revocation_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
            'scopes_supported' => array_keys(self::SCOPES),
            'authorization_response_iss_parameter_supported' => true,
            'service_documentation' => HelpCenter::article('aplicativos-conectados'),
        ];
    }

    /**
     * Sai do app (Entrar com outra conta, prompt=login) mantendo a sessão para guardar o pedido de autorização. O cookie do
     * Firebase sai junto: ele é da conta que saiu.
     */
    public static function logout(Request $request): void
    {
        app(FirebaseSessions::class)->close($request);
        Auth::guard('web')->logout();
        $request->session()->forget(['impersonator_id']);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
    }
}
