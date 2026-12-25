<?php

namespace App\Services\Sms;

use App\Jobs\DeleteFirebaseUser;
use App\Models\Integration;
use App\Services\Auth\IdTokens;
use App\Support\LegalInfo;
use App\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Códigos por SMS pelo Firebase Authentication (04/12/2026, docs/integracoes/sms.md): método principal dos códigos
 * digitados no site, com a SMS Mais como reserva. O Firebase não tem envio de SMS pelo servidor: o navegador pede o
 * SMS ao Firebase (reCAPTCHA invisível, resources/js/lib/firebaseSms.ts), o código digitado vira um token de
 * identidade do Firebase e o servidor confere o token (assinatura, projeto, entrada pelo telefone e o mesmo número).
 * O texto do SMS é o do Firebase (não o da ação em Superadmin › SMS).
 *
 * - Pelo navegador, só nas finalidades em que a pessoa já sabe o número (é o dela ou recebeu o link pessoal):
 *   confirmação do celular e token do signatário (PURPOSES).
 * - Pelo servidor (23/12/2026), o código para entrar e a recuperação de senha (SERVER_PURPOSES), pedidos só com o e-mail:
 *   o navegador faz apenas o reCAPTCHA e manda o resultado no campo CAPTCHA_FIELD; quem fala o número ao Firebase
 *   (sendCode) e confere o código (checkCode) é o servidor. O celular da conta nunca vai ao navegador.
 * - Token do signatário (Dado do Cliente) só a partir de LegalInfo::GOOGLE_SMS_SUBPROCESSOR_FROM, o aviso de 30 dias do
 *   Acordo de tratamento de dados; antes disso, só pela SMS Mais.
 * - Com PHONE_OTP_PROVIDER=comtele, os códigos da conta não passam por aqui (PhoneOtpService): sem reCAPTCHA nem conexão com
 *   o Google nas telas deles. O código do signatário não muda.
 * - Só quando o navegador avisa que sabe usar o Firebase (cabeçalho HEADER, posto pelo app web): os apps do celular e
 *   telas antigas em cache seguem pela SMS Mais.
 * - Configuração pública do app Web do Firebase na integração `firebase_sms` (Superadmin › SMS › Conexão), lida na hora.
 * - O usuário que o Firebase cria para o número é apagado em seguida (job DeleteFirebaseUser, conta de serviço do FCM).
 */
class FirebasePhoneAuth
{
    public const INTEGRATION = 'firebase_sms';

    /** Provedor anotado em sms_messages e nas tentativas. */
    public const PROVIDER = 'firebase';

    public const NAME = 'Firebase';

    /** Cabeçalho do app web: "sei pedir o SMS ao Firebase". */
    public const HEADER = 'X-Sms-Firebase';

    /** Finalidades de SmsCodes que podem sair pelo Firebase. */
    public const PURPOSES = ['phone', 'signing'];

    /** Finalidades em que o servidor pede o SMS ao Firebase e confere o código (o número não vai ao navegador). */
    public const SERVER_PURPOSES = ['password', 'login'];

    /** Campo com o resultado do reCAPTCHA, nos pedidos das finalidades de SERVER_PURPOSES. */
    public const CAPTCHA_FIELD = 'recaptcha';

    /** Endpoints públicos do Identity Toolkit, chamados com a chave da API Web. */
    protected const ACCOUNTS = 'https://identitytoolkit.googleapis.com/v1/accounts:';

    /** Escopo da conta de serviço para apagar o usuário criado pelo Firebase. */
    public const ADMIN_SCOPE = 'https://www.googleapis.com/auth/identitytoolkit';

    /** Folga aceita entre o código pedido e a entrada no Firebase (relógios do servidor e do Google). */
    public const CLOCK_SKEW = 60;

    public function __construct(protected IdTokens $tokens) {}

    /** Integração salva (ativa ou não). */
    public function integration(): ?Integration
    {
        try {
            return Integration::where('type', self::INTEGRATION)->first();
        } catch (Throwable) {
            return null; // tabela ainda não migrada
        }
    }

    /**
     * Configuração do app Web do Firebase (valores públicos, os mesmos do SDK), com a integração ativa e completa.
     *
     * @return array{apiKey: string, authDomain: string, projectId: string, appId: string}|null
     */
    public function config(?array $credentials = null): ?array
    {
        if ($credentials === null) {
            $i = $this->integration();
            if (! $i?->active) {
                return null;
            }
            $credentials = $i->credentials ?? [];
        }
        $key = trim((string) ($credentials['api_key'] ?? ''));
        $project = trim((string) ($credentials['project_id'] ?? ''));
        $app = trim((string) ($credentials['app_id'] ?? ''));
        $domain = trim((string) ($credentials['auth_domain'] ?? '')) ?: ($project !== '' ? "{$project}.firebaseapp.com" : '');
        if (! preg_match('/^AIza[0-9A-Za-z_-]{30,}$/', $key) || ! preg_match('/^[a-z0-9-]{4,40}$/', $project)
            || ! preg_match('/^\d+:\d+:web:[0-9a-f]+$/', $app) || ! preg_match('/^[a-z0-9.-]+$/i', $domain)) {
            return null;
        }

        return ['apiKey' => $key, 'authDomain' => $domain, 'projectId' => $project, 'appId' => $app];
    }

    public function ready(): bool
    {
        return $this->config() !== null;
    }

    /** O Firebase está pronto e pode ser usado nesta finalidade (a do signatário espera o aviso de 30 dias do Acordo). */
    public function available(string $purpose): bool
    {
        return in_array($purpose, self::PURPOSES, true) && ! PhoneOtpService::handles($purpose)
            && ($purpose !== 'signing' || LegalInfo::googleSmsSubprocessor())
            && $this->ready();
    }

    /** O código desta finalidade sai pelo Firebase nesta requisição. */
    public function wanted(string $purpose): bool
    {
        return request()->header(self::HEADER) === '1' && $this->available($purpose);
    }

    /** Configuração do reCAPTCHA para a tela que pede um código destes; null: o código não sai pelo Firebase. @return array<string, string>|null */
    public function captchaConfig(string $purpose): ?array
    {
        return in_array($purpose, self::SERVER_PURPOSES, true) && ! PhoneOtpService::handles($purpose) ? $this->config() : null;
    }

    /** Resultado do reCAPTCHA desta requisição, quando o código desta finalidade pode sair pelo servidor (senão, null). */
    public function captcha(string $purpose): ?string
    {
        $token = request()->input(self::CAPTCHA_FIELD);

        return in_array($purpose, self::SERVER_PURPOSES, true) && ! PhoneOtpService::handles($purpose) && is_string($token)
            && preg_match('/^[A-Za-z0-9_\-.]{20,8192}$/', $token) && $this->ready() ? $token : null;
    }

    /**
     * Pede o SMS ao Firebase pelo servidor. O erro leva só o código do Google (para o histórico), nunca o número.
     *
     * @return string sessão da verificação (sessionInfo), para checkCode
     *
     * @throws RuntimeException
     */
    public function sendCode(string $phone, string $captcha): string
    {
        $response = $this->account('sendVerificationCode', ['phoneNumber' => self::e164($phone), 'recaptchaToken' => $captcha]);
        $session = $response?->json('sessionInfo');
        if (! $response?->successful() || ! is_string($session) || $session === '') {
            throw new RuntimeException(self::reason($response));
        }

        return $session;
    }

    /**
     * Confere no Firebase os 6 dígitos de um SMS pedido por sendCode.
     *
     * @return array{status: 'ok'|'wrong'|'expired'|'unavailable', uid: string|null}
     */
    public function checkCode(string $session, string $digits, string $phone): array
    {
        $response = $this->account('signInWithPhoneNumber', ['sessionInfo' => $session, 'code' => $digits]);
        if ($response?->successful()) {
            $uid = (string) $response->json('localId');
            $same = hash_equals(self::e164($phone), (string) $response->json('phoneNumber'));

            return ['status' => $same && $uid !== '' ? 'ok' : 'expired', 'uid' => $uid !== '' ? $uid : null];
        }

        return ['status' => match (self::reason($response)) {
            'INVALID_CODE', 'MISSING_CODE' => 'wrong',
            'SESSION_EXPIRED', 'CODE_EXPIRED', 'INVALID_SESSION_INFO' => 'expired',
            default => 'unavailable',
        }, 'uid' => null];
    }

    /** Chamada com a chave Web (restrita ao endereço do app, daí o Referer). Null: sem resposta. @param array<string, string> $data */
    protected function account(string $method, array $data): ?Response
    {
        $key = $this->config()['apiKey'] ?? throw new RuntimeException('DESLIGADO');
        try {
            return Http::acceptJson()->connectTimeout(4)->timeout(10)
                ->withHeaders(['Referer' => rtrim((string) config('app.url'), '/').'/', 'X-Firebase-Locale' => 'pt-BR'])
                ->withQueryParameters(['key' => $key])
                ->post(self::ACCOUNTS.$method, $data);
        } catch (ConnectionException) {
            return null;
        }
    }

    /** Código do erro do Google ("INVALID_CODE : detalhe" → INVALID_CODE). */
    protected static function reason(?Response $response): string
    {
        if (! $response) {
            return 'SEM_RESPOSTA';
        }

        return preg_match('/^[A-Z][A-Z0-9_]{2,60}(?=\s|:|$)/', (string) $response->json('error.message'), $m) ? $m[0] : 'HTTP_'.$response->status();
    }

    /** O que o navegador recebe para pedir o SMS ao Firebase. @return array<string, mixed> */
    public function challenge(string $handle, string $purpose, string $phone): array
    {
        return ['handle' => $handle, 'purpose' => $purpose, 'phone' => self::e164($phone), 'config' => $this->config()];
    }

    /** "+5511987654321" a partir dos dígitos com DDI (App\Support\Phone). */
    public static function e164(string $phone): string
    {
        return '+'.(Phone::stored($phone) ?? preg_replace('/\D+/', '', $phone));
    }

    /** O "código" enviado é um token do Firebase (JWT), não os 6 dígitos. */
    public static function looksLikeToken(?string $code): bool
    {
        $code = trim((string) $code);

        return strlen($code) > 100 && strlen($code) <= 8192 && substr_count($code, '.') === 2 && (bool) preg_match('/^[A-Za-z0-9_\-.]+$/', $code);
    }

    /**
     * Confere o token: do projeto configurado, entrada pelo telefone, o mesmo número do código e entrada depois do pedido.
     *
     * @return array<string, mixed> claims (sub = usuário do Firebase)
     *
     * @throws RuntimeException
     */
    public function verify(string $token, string $phone, \DateTimeInterface $requestedAt): array
    {
        $config = $this->config() ?? throw new RuntimeException('O envio pelo Firebase está desligado.');
        $claims = $this->tokens->firebasePhone($token, $config['projectId']);
        if (! hash_equals(self::e164($phone), (string) $claims['phone_number'])) {
            throw new RuntimeException('O código foi confirmado para outro número.');
        }
        if ((int) ($claims['auth_time'] ?? 0) < $requestedAt->getTimestamp() - self::CLOCK_SKEW) {
            throw new RuntimeException('Peça um novo código.');
        }

        return $claims;
    }

    /** Apaga, em segundo plano, o usuário que o Firebase criou para o número (nada fica guardado lá). */
    public function forgetUser(string $uid): void
    {
        if (($project = $this->config()['projectId'] ?? null) && preg_match('/^[A-Za-z0-9]{1,128}$/', $uid)) {
            DeleteFirebaseUser::dispatch($project, $uid);
        }
    }

    /**
     * Teste de Superadmin › SMS › Conexão: a chave Web responde pelo projeto e o endereço do app é um domínio autorizado.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function test(array $credentials): string
    {
        $config = $this->config($credentials) ?? throw new RuntimeException('Informe a chave da API Web (AIza...), o ID do projeto e o ID do app Web (1:...:web:...).');
        try {
            $response = Http::acceptJson()->timeout(10)->withHeaders(['Referer' => rtrim((string) config('app.url'), '/').'/'])
                ->get('https://identitytoolkit.googleapis.com/v1/projects', ['key' => $config['apiKey']]);
        } catch (Throwable) {
            throw new RuntimeException('Não conseguimos falar com o Firebase agora. Tente de novo em instantes.');
        }
        if (! $response->successful()) {
            $reason = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());

            throw new RuntimeException("O Firebase recusou a chave da API Web ({$reason}). Confira a chave e as restrições dela no Google Cloud.");
        }
        // O Firebase responde com o número do projeto (o mesmo do meio do ID do app Web, 1:{número}:web:...).
        if (! in_array((string) $response->json('projectId'), [$config['projectId'], explode(':', $config['appId'])[1] ?? ''], true)) {
            throw new RuntimeException('A chave da API Web é de outro projeto do Firebase.');
        }
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $domains = (array) $response->json('authorizedDomains', []);
        if ($host !== '' && ! in_array($host, $domains, true)) {
            throw new RuntimeException("Autorize o domínio {$host} no Firebase (Authentication › Configurações › Domínios autorizados).");
        }

        return "Conectado ao Firebase (projeto {$config['projectId']}), com {$host} entre os domínios autorizados.";
    }
}
