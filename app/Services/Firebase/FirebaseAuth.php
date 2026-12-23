<?php

namespace App\Services\Firebase;

use App\Models\User;
use App\Models\UserIdentity;
use App\Services\Push\FcmClient;
use App\Services\Sms\FirebasePhoneAuth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Administração do Firebase Authentication pelo servidor (16/12/2026, docs/integracoes/firebase-auth.md): só REST do
 * Identity Toolkit (sem Admin SDK nem gRPC, cabe na hospedagem compartilhada), com a conta de serviço do projeto (a do
 * push, integração "fcm" ou FCM_SERVICE_ACCOUNT_PATH, lida na hora por FcmClient) e a configuração Web da integração
 * firebase_sms (mesmo projeto). Nada aqui roda sem as funcionalidades auth.firebase.* ligadas ou um comando firebase:*.
 *
 * - Os usuários do ODSign ganham no Firebase o uid "ods-{id}" (UID_PREFIX). O hífen nunca aparece nos uids que o
 *   próprio Firebase gera, então o job DeleteFirebaseUser (que só apaga uids alfanuméricos) não alcança estes.
 * - O celular nunca vai para o Firebase como número do usuário: senão o SMS do Firebase (FirebasePhoneAuth) entraria na
 *   conta. A segunda etapa por SMS (Fase 6) usa os fatores do MFA, que são outra coisa.
 */
class FirebaseAuth
{
    public const UID_PREFIX = 'ods-';

    public const BASE = 'https://identitytoolkit.googleapis.com/v1/projects/';

    /** Endpoints públicos v2 do Identity Toolkit (MFA), chamados com a chave da API Web. */
    public const PUBLIC_V2 = 'https://identitytoolkit.googleapis.com/v2/';

    /** Destinatário dos custom tokens (signInWithCustomToken). */
    public const CUSTOM_TOKEN_AUDIENCE = 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit';

    /** Cookie de sessão do Firebase: de 5 minutos a 14 dias. */
    public const SESSION_MIN = 300;

    public const SESSION_MAX = 1209600;

    /** Lote máximo do accounts:batchCreate. */
    public const IMPORT_BATCH = 1000;

    /** Provedores do ODSign (user_identities) e os do Firebase. */
    public const PROVIDERS = [UserIdentity::GOOGLE => 'google.com', UserIdentity::APPLE => 'apple.com'];

    public function __construct(protected FcmClient $fcm, protected FirebasePhoneAuth $phone) {}

    /**
     * A segunda etapa que o Firebase pediu na última conferência da senha (checkPassword) de quem tem o app autenticador
     * cadastrado nele: o mfaPendingCredential e o fator TOTP. Null sem fator no Firebase.
     *
     * @var array{credential: string, enrollment: string}|null
     */
    public ?array $pending = null;

    /** ID do projeto do Firebase (o da configuração Web), ou null sem a integração. */
    public function projectId(): ?string
    {
        $credentials = $this->phone->integration()?->credentials ?? [];
        $project = trim((string) ($credentials['project_id'] ?? ''));

        return preg_match('/^[a-z0-9-]{4,40}$/', $project) ? $project : null;
    }

    /**
     * Conta de serviço do mesmo projeto da configuração Web.
     *
     * @return array{project_id: string, client_email: string, private_key: string}|null
     */
    public function serviceAccount(): ?array
    {
        $c = $this->fcm->credentials();

        return $c && $c['project_id'] === $this->projectId() ? $c : null;
    }

    public function configured(): bool
    {
        return $this->serviceAccount() !== null;
    }

    public static function uidFor(User $user): string
    {
        return self::UID_PREFIX.$user->getKey();
    }

    /** O usuário do ODSign de um uid do Firebase, só pelo vínculo gravado (nunca pelo e-mail). */
    public static function userFor(string $uid): ?User
    {
        return $uid === '' ? null : User::where('firebase_uid', $uid)->first();
    }

    /**
     * A cópia pode ser regravada pela importação. Quem tem o app autenticador no Firebase não: a importação com
     * sobrescrita apaga o fator, e a de TOTP o Firebase recusa (teste de 16/12/2026). Esses usam updateRecord.
     */
    public static function importable(User $user): bool
    {
        return (string) $user->two_factor_firebase_id === '';
    }

    /**
     * Regrava a cópia de quem tem o app autenticador no Firebase pelo accounts:update, sem apagar o fator: e-mail, nome,
     * e-mail confirmado e bloqueio. A senha vai na próxima entrada com ela (PasswordCheck); os vínculos com o Google e a
     * Apple ficam como estão.
     */
    public function updateRecord(User $user): void
    {
        $record = $this->record($user);
        $this->update($record['localId'], [
            'email' => $record['email'],
            'emailVerified' => $record['emailVerified'],
            'displayName' => $record['displayName'],
            'disableUser' => $record['disabled'],
        ]);
    }

    /**
     * O registro de importação de um usuário: e-mail, nome, hash bcrypt da senha, vínculos do Google e da Apple e o
     * bloqueio pessoal (as demais recusas, como a conta suspensa, continuam só no ODSign).
     *
     * @return array<string, mixed>
     */
    public function record(User $user): array
    {
        $record = [
            'localId' => $user->firebase_uid ?: self::uidFor($user),
            'email' => strtolower((string) $user->email),
            'emailVerified' => $user->email_verified_at !== null,
            'displayName' => mb_substr((string) $user->name, 0, 256),
            'disabled' => $user->status === 'blocked',
            'createdAt' => (string) ((int) $user->created_at?->getTimestampMs()),
        ];
        $hash = (string) $user->getAuthPassword();
        if (preg_match('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/', $hash)) {
            $record['passwordHash'] = base64_encode($hash);
        }
        $providers = [];
        foreach ($user->identities as $identity) {
            if ($providerId = self::PROVIDERS[$identity->provider] ?? null) {
                $providers[] = array_filter(['providerId' => $providerId, 'rawId' => (string) $identity->subject, 'email' => $identity->email ? strtolower($identity->email) : null]);
            }
        }
        if ($providers !== []) {
            $record['providerUserInfo'] = $providers;
        }

        return $record;
    }

    /**
     * Importa (ou reimporta, com $overwrite) usuários com o hash bcrypt do ODSign: ninguém precisa redefinir a senha.
     *
     * @param  list<array<string, mixed>>  $records
     * @return array<int, string> erros por posição do lote
     */
    public function import(array $records, bool $overwrite = false): array
    {
        if ($records === []) {
            return [];
        }
        if (count($records) > self::IMPORT_BATCH) {
            throw new RuntimeException('Lote maior que '.self::IMPORT_BATCH.' usuários.');
        }
        $response = $this->call('accounts:batchCreate', [
            'users' => $records,
            'hashAlgorithm' => 'BCRYPT',
            'allowOverwrite' => $overwrite,
            'sanityCheck' => true,
        ]);
        $errors = [];
        foreach ((array) $response->json('error', []) as $error) {
            $errors[(int) ($error['index'] ?? -1)] = (string) ($error['message'] ?? 'erro');
        }

        return $errors;
    }

    /** @return array<string, mixed>|null o usuário no Firebase, ou null se não existe */
    public function lookup(string $uid): ?array
    {
        $users = (array) $this->call('accounts:lookup', ['localId' => [$uid]])->json('users', []);

        return $users[0] ?? null;
    }

    /**
     * Muda o usuário no Firebase (e-mail, senha, nome, bloqueio, e-mail verificado, fatores do MFA...).
     *
     * @param  array<string, mixed>  $fields  campos do accounts:update
     */
    public function update(string $uid, array $fields): void
    {
        $this->call('accounts:update', ['localId' => $uid] + $fields);
    }

    /** Derruba as sessões do Firebase (cookies e tokens) emitidas até agora. */
    public function revoke(string $uid, ?int $at = null): void
    {
        $this->update($uid, ['validSince' => (string) ($at ?? time())]);
    }

    /**
     * Vários usuários de uma vez (até 100 por chamada).
     *
     * @param  list<string>  $uids
     * @return array<string, array<string, mixed>> por uid; quem não existe fica de fora
     */
    public function lookupMany(array $uids): array
    {
        $found = [];
        foreach (array_chunk($uids, 100) as $chunk) {
            foreach ((array) $this->call('accounts:lookup', ['localId' => $chunk])->json('users', []) as $user) {
                $found[(string) $user['localId']] = $user;
            }
        }

        return $found;
    }

    /**
     * Exclui vários usuários (até 1000 por chamada), mesmo os que não existem mais.
     *
     * @param  list<string>  $uids
     * @return int quantos falharam
     */
    public function deleteMany(array $uids): int
    {
        $failed = 0;
        foreach (array_chunk($uids, self::IMPORT_BATCH) as $chunk) {
            $failed += count((array) $this->call('accounts:batchDelete', ['localIds' => $chunk, 'force' => true])->json('errors', []));
        }

        return $failed;
    }

    public function delete(string $uid): void
    {
        $this->call('accounts:delete', ['localId' => $uid], allowMissing: true);
    }

    /** Cookie de sessão do Firebase a partir de um ID token recém-emitido. */
    public function sessionCookie(string $idToken, int $seconds): string
    {
        $seconds = max(self::SESSION_MIN, min(self::SESSION_MAX, $seconds));
        $cookie = (string) $this->call(':createSessionCookie', ['idToken' => $idToken, 'validDuration' => (string) $seconds])->json('sessionCookie');
        if ($cookie === '') {
            throw new RuntimeException('O Firebase não abriu a sessão. Entre de novo.');
        }

        return $cookie;
    }

    /**
     * Link de ação (PASSWORD_RESET, VERIFY_EMAIL) gerado pelo Firebase sem enviar e-mail: quem envia é o Notifier.
     */
    public function actionLink(string $type, string $email): string
    {
        $link = (string) $this->call('accounts:sendOobCode', ['requestType' => $type, 'email' => strtolower($email), 'returnOobLink' => true])->json('oobLink');
        if ($link === '') {
            throw new RuntimeException('O Firebase não gerou o link.');
        }

        return $link;
    }

    /** Chave da API Web do projeto (pública, a mesma do SDK), da integração firebase_sms. */
    public function apiKey(): ?string
    {
        $key = trim((string) (($this->phone->integration()?->credentials ?? [])['api_key'] ?? ''));

        return preg_match('/^AIza[0-9A-Za-z_-]{30,}$/', $key) ? $key : null;
    }

    /**
     * Confere e-mail e senha no Firebase (accounts:signInWithPassword, pelo servidor, com o Referer do app, que a
     * restrição da chave exige).
     *
     * @return string|null o uid do Firebase, ou null com e-mail ou senha errados
     *
     * @throws FirebaseUnavailable sem resposta do Firebase (quem chama decide a reserva)
     * @throws RuntimeException usuário desativado no Firebase
     */
    public function checkPassword(string $email, #[\SensitiveParameter] string $password): ?string
    {
        $this->pending = null;
        $response = $this->client('accounts:signInWithPassword', ['email' => strtolower($email), 'password' => $password, 'returnSecureToken' => true]);
        if ($response->successful()) {
            $this->pending = self::pendingFrom($response);

            return (string) $response->json('localId');
        }
        $reason = (string) $response->json('error.message');
        if (preg_match('/^(INVALID_LOGIN_CREDENTIALS|INVALID_PASSWORD|EMAIL_NOT_FOUND)/', $reason)) {
            return null;
        }
        // Todas as conferências saem do IP do servidor: um bloqueio do Firebase por tentativas pode valer para todos de
        // uma vez. Vira "sem resposta" e quem chama usa a reserva (a senha do ODSign, com o limite de tentativas dele).
        if (str_starts_with($reason, 'TOO_MANY_ATTEMPTS_TRY_LATER')) {
            throw new FirebaseUnavailable('O Firebase barrou por excesso de tentativas.');
        }
        if (str_starts_with($reason, 'USER_DISABLED')) {
            throw new RuntimeException('Usuário bloqueado.');
        }

        throw new FirebaseUnavailable("O Firebase não conferiu a senha ({$reason}).");
    }

    /** @return array{credential: string, enrollment: string}|null */
    protected static function pendingFrom(Response $response): ?array
    {
        $credential = (string) $response->json('mfaPendingCredential');
        if ($credential === '') {
            return null;
        }
        foreach ((array) $response->json('mfaInfo', []) as $factor) {
            if (is_array($factor) && array_key_exists('totpInfo', $factor) && ! empty($factor['mfaEnrollmentId'])) {
                return ['credential' => $credential, 'enrollment' => (string) $factor['mfaEnrollmentId']];
            }
        }

        return null;
    }

    // ── Duas etapas (MFA do Identity Platform, Fase 6) ──────────────────────────────────────────────────────────────

    /**
     * Começa o cadastro do app autenticador como fator TOTP do Firebase. O Firebase só aceita o cadastro logo depois de
     * uma entrada de primeiro fator: a senha é conferida nele agora. Quem já tem um fator no Firebase (troca de celular)
     * tem os fatores retirados antes (o código atual já foi conferido pelo ODSign).
     *
     * @return array{secret: string, session: string, id_token: string}|null null com a senha errada
     *
     * @throws FirebaseUnavailable sem resposta do Firebase (quem chama usa o TOTP só do ODSign)
     */
    public function startTotpEnrollment(string $uid, string $email, #[\SensitiveParameter] string $password): ?array
    {
        $signIn = fn () => $this->client('accounts:signInWithPassword', ['email' => strtolower($email), 'password' => $password, 'returnSecureToken' => true]);
        $response = $signIn();
        if (! $response->successful()) {
            $reason = (string) $response->json('error.message');

            return preg_match('/^(INVALID_LOGIN_CREDENTIALS|INVALID_PASSWORD|EMAIL_NOT_FOUND)/', $reason) ? null : throw new FirebaseUnavailable("O Firebase não conferiu a senha ({$reason}).");
        }
        if ((string) $response->json('localId') !== $uid) {
            return null;
        }
        if ($response->json('mfaPendingCredential')) {
            $this->removeFactors($uid);
            $response = $signIn();
        }
        $idToken = (string) $response->json('idToken');
        $start = $this->client('accounts/mfaEnrollment:start', ['idToken' => $idToken, 'totpEnrollmentInfo' => (object) []], self::PUBLIC_V2);
        $secret = (string) $start->json('totpSessionInfo.sharedSecretKey');
        $session = (string) $start->json('totpSessionInfo.sessionInfo');
        if ($idToken === '' || $secret === '' || $session === '') {
            throw new FirebaseUnavailable('O Firebase não começou o cadastro do app autenticador ('.($start->json('error.message') ?? 'HTTP '.$start->status()).').');
        }

        return ['secret' => $secret, 'session' => $session, 'id_token' => $idToken];
    }

    /**
     * Termina o cadastro com o primeiro código do app.
     *
     * @return string|null o mfaEnrollmentId do fator, ou null com o código errado
     *
     * @throws FirebaseUnavailable sem resposta, cadastro vencido ou recusado por outro motivo
     */
    public function finishTotpEnrollment(string $idToken, string $session, string $code): ?string
    {
        $response = $this->client('accounts/mfaEnrollment:finalize', [
            'idToken' => $idToken,
            'displayName' => 'App autenticador',
            'totpVerificationInfo' => ['sessionInfo' => $session, 'verificationCode' => $code],
        ], self::PUBLIC_V2);
        $reason = (string) $response->json('error.message');
        if (str_starts_with($reason, 'INVALID_CODE')) {
            return null;
        }
        $claims = self::claimsOf((string) $response->json('idToken'));
        $id = (string) ($claims['firebase']['second_factor_identifier'] ?? '');
        if (! $response->successful() || $id === '') {
            throw new FirebaseUnavailable('O Firebase não terminou o cadastro do app autenticador ('.($reason ?: 'HTTP '.$response->status()).').');
        }

        return $id;
    }

    /**
     * Segunda etapa da entrada com a senha: o código do app autenticador conferido pelo Firebase. O ID token devolvido
     * leva o sign_in_second_factor (totp) e abre a sessão do site ou do aparelho.
     *
     * @param  array{credential: string, enrollment: string}  $pending
     * @return array{id_token: string, refresh_token: string, expires_in: int}|null null com o código errado
     *
     * @throws FirebaseUnavailable sem resposta ou a etapa vencida (quem chama confere o código no ODSign)
     */
    public function finishTotpSignIn(array $pending, string $code): ?array
    {
        $response = $this->client('accounts/mfaSignIn:finalize', [
            'mfaPendingCredential' => $pending['credential'],
            'mfaEnrollmentId' => $pending['enrollment'],
            'totpVerificationInfo' => ['verificationCode' => $code],
        ], self::PUBLIC_V2);
        $reason = (string) $response->json('error.message');
        if (str_starts_with($reason, 'INVALID_CODE')) {
            return null;
        }
        $id = (string) $response->json('idToken');
        $refresh = (string) $response->json('refreshToken');
        if (! $response->successful() || $id === '' || $refresh === '') {
            throw new FirebaseUnavailable('O Firebase não conferiu o código ('.($reason ?: 'HTTP '.$response->status()).').');
        }

        return ['id_token' => $id, 'refresh_token' => $refresh, 'expires_in' => 3600];
    }

    /** Retira os fatores de duas etapas da pessoa no Firebase (desativar, trocar para o WhatsApp). */
    public function removeFactors(string $uid): void
    {
        $this->update($uid, ['mfa' => ['enrollments' => []]]);
    }

    /**
     * Declarações de um token recebido agora do próprio Firebase ou já conferido neste pedido (aqui a assinatura não é
     * conferida: nunca para token vindo de fora).
     *
     * @return array<string, mixed>
     */
    public static function claimsOf(string $jwt): array
    {
        $part = explode('.', $jwt)[1] ?? '';
        $claims = json_decode((string) base64_decode(strtr($part, '-_', '+/')), true);

        return is_array($claims) ? $claims : [];
    }

    /**
     * Troca um custom token por um ID token do Firebase (accounts:signInWithCustomToken), para abrir a sessão de quem o
     * ODSign já conferiu.
     */
    public function exchangeCustomToken(string $customToken): string
    {
        $response = $this->client('accounts:signInWithCustomToken', ['token' => $customToken, 'returnSecureToken' => true]);
        $token = (string) $response->json('idToken');
        if (! $response->successful() || $token === '') {
            throw new FirebaseUnavailable('O Firebase não abriu a sessão ('.($response->json('error.message') ?? 'HTTP '.$response->status()).').');
        }

        return $token;
    }

    /**
     * Sessão do Firebase para um aparelho (Fase 3): o ID token (1 hora) e o refresh token, a partir de um custom token
     * do usuário já conferido. Com $claims, as declarações do ODSign no token (ods_2fa: a segunda etapa conferida).
     *
     * @param  array<string, string>  $claims
     * @return array{id_token: string, refresh_token: string, expires_in: int}
     */
    public function deviceSession(string $uid, array $claims = []): array
    {
        $response = $this->client('accounts:signInWithCustomToken', ['token' => $this->customToken($uid, $claims), 'returnSecureToken' => true]);
        $id = (string) $response->json('idToken');
        $refresh = (string) $response->json('refreshToken');
        if (! $response->successful() || $id === '' || $refresh === '') {
            throw new FirebaseUnavailable('O Firebase não abriu a sessão do aparelho ('.($response->json('error.message') ?? 'HTTP '.$response->status()).').');
        }

        return ['id_token' => $id, 'refresh_token' => $refresh, 'expires_in' => (int) ($response->json('expiresIn') ?: 3600)];
    }

    /**
     * Renova a sessão de um aparelho (securetoken: grant_type=refresh_token). Sessões cortadas no Firebase (validSince),
     * usuário excluído ou desativado: null. Limite de pedidos ou chave da API recusada não são o fim da sessão do aparelho.
     *
     * @return array{id_token: string, refresh_token: string, expires_in: int, uid: string}|null
     *
     * @throws FirebaseUnavailable o Firebase não disse se a sessão vale (o app tenta de novo depois)
     */
    public function refreshDeviceSession(#[\SensitiveParameter] string $refreshToken): ?array
    {
        $response = $this->client('token', ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], 'https://securetoken.googleapis.com/v1/', asForm: true);
        if (! $response->successful()) {
            $reason = (string) $response->json('error.message');
            if (preg_match('/^(INVALID_REFRESH_TOKEN|MISSING_REFRESH_TOKEN|TOKEN_EXPIRED|USER_DISABLED|USER_NOT_FOUND)/', $reason)) {
                return null;
            }

            throw new FirebaseUnavailable('O Firebase não renovou a sessão do aparelho ('.($reason ?: 'HTTP '.$response->status()).').');
        }
        $id = (string) $response->json('id_token');
        $refresh = (string) $response->json('refresh_token');
        $uid = (string) $response->json('user_id');

        return $id !== '' && $refresh !== '' && $uid !== '' ? ['id_token' => $id, 'refresh_token' => $refresh, 'expires_in' => (int) ($response->json('expires_in') ?: 3600), 'uid' => $uid] : null;
    }

    /** Chamada pública (chave da API Web), como faria o SDK do navegador. @param  array<string, mixed>  $body */
    protected function client(string $method, array $body, string $base = 'https://identitytoolkit.googleapis.com/v1/', bool $asForm = false): Response
    {
        $key = $this->apiKey() ?? throw new FirebaseUnavailable('Chave da API Web do Firebase não configurada.');
        try {
            $http = Http::acceptJson()->timeout(10)->withHeaders(['Referer' => rtrim((string) config('app.url'), '/').'/']);
            $response = ($asForm ? $http->asForm() : $http)->post($base.$method.'?key='.urlencode($key), $body);
        } catch (ConnectionException) {
            throw new FirebaseUnavailable('Sem resposta do Firebase.');
        }
        if ($response->serverError() || $response->status() === 403) {
            throw new FirebaseUnavailable('O Firebase recusou o pedido (HTTP '.$response->status().').');
        }

        return $response;
    }

    /** Quantos usuários o projeto tem (teste da conta de serviço e conferência da importação). */
    public function count(): int
    {
        return (int) $this->call('accounts:query', ['returnUserInfo' => false])->json('recordsCount', 0);
    }

    /**
     * Custom token (RS256, assinado com a chave da conta de serviço) para o app ou o navegador entrar no Firebase com
     * signInWithCustomToken: cadastro concluído, código por SMS e a troca silenciosa da sessão antiga.
     *
     * @param  array<string, scalar>  $claims
     */
    public function customToken(string $uid, array $claims = [], ?int $now = null): string
    {
        $c = $this->serviceAccount() ?? throw new RuntimeException('Firebase Authentication não configurado.');
        $now ??= time();
        $encode = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = array_filter([
            'iss' => $c['client_email'],
            'sub' => $c['client_email'],
            'aud' => self::CUSTOM_TOKEN_AUDIENCE,
            'iat' => $now,
            'exp' => $now + 3600,
            'uid' => $uid,
            'claims' => $claims ?: null,
        ], fn ($v) => $v !== null);
        $body = $encode(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $key = openssl_pkey_get_private($c['private_key']) ?: throw new RuntimeException('Chave da conta de serviço do Firebase inválida.');
        if (! openssl_sign("{$header}.{$body}", $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Não foi possível assinar com a chave da conta de serviço do Firebase.');
        }

        return "{$header}.{$body}.".$encode($signature);
    }

    /** Teste: a conta de serviço administra o Authentication do projeto. */
    public function test(): string
    {
        $project = $this->projectId() ?? throw new RuntimeException('Configure o Firebase em Superadmin › SMS › Conexão (ID do projeto).');
        if (! $this->configured()) {
            throw new RuntimeException("A conta de serviço do Firebase (integração FCM) não é do projeto {$project}.");
        }
        $count = $this->count();

        return "Conta de serviço com acesso ao Authentication do projeto {$project} ({$count} usuários).";
    }

    /** @param  array<string, mixed>  $body */
    protected function call(string $method, array $body, bool $allowMissing = false): Response
    {
        $c = $this->serviceAccount() ?? throw new RuntimeException('Firebase Authentication não configurado.');
        $url = self::BASE.$c['project_id'].(str_starts_with($method, ':') ? $method : '/'.$method);
        try {
            $response = Http::acceptJson()->timeout(15)
                ->withToken($this->fcm->accessToken($c, FirebasePhoneAuth::ADMIN_SCOPE))
                ->post($url, $body);
        } catch (ConnectionException) {
            throw new RuntimeException('Não conseguimos falar com o Firebase agora. Tente de novo em instantes.');
        }
        if (! $response->successful()) {
            $reason = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
            if ($allowMissing && str_contains($reason, 'USER_NOT_FOUND')) {
                return $response;
            }

            throw new RuntimeException("O Firebase recusou o pedido ({$reason}).");
        }

        return $response;
    }
}
