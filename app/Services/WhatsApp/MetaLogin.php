<?php

namespace App\Services\WhatsApp;

use App\Models\Integration;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Conexão da Cloud API pela tela da Meta (24/12/2026), ao lado do preenchimento manual: a pessoa entra no Facebook pelo
 * aplicativo da plataforma (o ODSign, do portfólio Orvya Digital), escolhe a conta e o número, e o token permanente de um
 * usuário do sistema é gerado aqui, sem copiar nada do Gerenciador de Negócios.
 *
 * É o Login do Facebook para Empresas, e não o Cadastro incorporado (Embedded Signup): este só conecta contas de clientes, e a
 * Meta recusa a conta do portfólio dono do aplicativo (erro 3441128), que é o caso da plataforma.
 *
 * O token da pessoa serve só para isso: fica cifrado no cache por alguns minutos, nunca vai à tela nem às credenciais, e sai
 * ao concluir. As credenciais em uso só mudam depois de as novas responderem na Meta.
 */
class MetaLogin
{
    /** Permissões pedidas na tela da Meta e no token do usuário do sistema. */
    public const SCOPES = ['business_management', 'whatsapp_business_management', 'whatsapp_business_messaging'];

    /** Nome do usuário do sistema criado no portfólio quando nenhum é escolhido. */
    public const SYSTEM_USER = 'ODSign';

    /** Minutos para voltar da tela da Meta e, depois, para escolher o número. */
    public const MINUTES = 15;

    protected const OAUTH = 'whatsapp_meta_oauth';

    protected const PENDING = 'whatsapp_meta_pending';

    public function __construct(protected WhatsAppService $whatsapp) {}

    /**
     * Aplicativo da Meta usado na conexão: o salvo no painel, mesmo com a integração desligada, senão o do .env.
     *
     * @return array{app_id: string, app_secret: string, config_id: string, api_version: string}
     */
    protected function app(): array
    {
        $saved = Integration::where('type', 'whatsapp')->first()?->credentials ?? [];
        $env = $this->whatsapp->credentials();
        $own = filled($saved['app_id'] ?? null) ? $saved : $env; // o ID de um com o segredo do outro não serve

        return ['app_id' => (string) ($own['app_id'] ?? ''), 'app_secret' => (string) ($own['app_secret'] ?? ''),
            'config_id' => (string) ($saved['login_config_id'] ?? ''), 'api_version' => (string) ($own['api_version'] ?? '')];
    }

    protected function client(#[\SensitiveParameter] ?string $token = null): MetaLoginClient
    {
        $app = $this->app();

        return new MetaLoginClient($token, null, null, $app['api_version'], $app['app_id'], $app['app_secret']);
    }

    /** Pronto para abrir a tela da Meta: aplicativo, segredo e configuração do login salvos. */
    public function ready(): bool
    {
        $app = $this->app();

        return $app['app_id'] !== '' && $app['app_secret'] !== '' && $app['config_id'] !== '';
    }

    /** Endereço de retorno, que precisa estar entre os URIs de redirecionamento do OAuth do aplicativo na Meta. */
    public function redirectUri(): string
    {
        return route('superadmin.whatsapp.meta.callback');
    }

    /** Começa a ida à Meta e devolve o endereço da tela dela. */
    public function start(Session $session): string
    {
        $this->forget($session);
        $state = Str::random(40);
        $session->put(self::OAUTH, ['state' => $state, 'at' => now()->getTimestamp()]);

        return $this->client()->dialogUrl($this->app()['config_id'], $this->redirectUri(), $state);
    }

    /** A volta é a da ida que esta sessão começou, há poucos minutos? Vale uma vez. */
    public function returned(Session $session, mixed $state): bool
    {
        $oauth = $session->pull(self::OAUTH);

        return is_array($oauth) && is_string($state) && hash_equals((string) ($oauth['state'] ?? ''), $state)
            && (int) ($oauth['at'] ?? 0) >= now()->subMinutes(self::MINUTES)->getTimestamp();
    }

    /** Troca o código da Meta, lê o que a pessoa pode conectar e guarda para a escolha do número. */
    public function accept(Session $session, #[\SensitiveParameter] string $code): void
    {
        $token = $this->client()->exchangeCode($code, $this->redirectUri());
        $client = $this->client($token);
        $info = $client->debugToken();
        if (! ($info['valid'] ?? false) || $info['app_id'] !== $this->app()['app_id']) {
            throw new MetaApiException('A Meta não confirmou o acesso. Tente de novo.');
        }
        if ($info['type'] !== 'USER') {
            throw new MetaApiException('A configuração do login na Meta usa o token de usuário do sistema. Crie outra com o Token de acesso do usuário e salve o ID dela aqui.');
        }
        if ($missing = array_diff(self::SCOPES, $info['scopes'])) {
            throw new MetaApiException('Faltou autorizar na Meta: '.implode(', ', $missing).'. Confira as permissões da configuração do login e conecte de novo.');
        }
        $businesses = $this->read($client);
        if (! $businesses) {
            throw new MetaApiException('Nenhum número do WhatsApp Business nos portfólios autorizados. Entre com quem administra o portfólio e o selecione na tela da Meta.');
        }
        $id = Str::random(40);
        Cache::put(self::PENDING.':'.$id, Crypt::encrypt(['token' => $token, 'app_id' => $info['app_id'], 'businesses' => $businesses]), now()->addMinutes(self::MINUTES));
        $session->put(self::PENDING, $id);
    }

    /**
     * Portfólios com alguma conta e algum número. O portfólio que a pessoa não administra por inteiro fica de fora.
     *
     * @return list<array{id: string, name: string, numbers: list<array<string, string>>, system_users: list<array<string, string>>}>
     */
    protected function read(MetaLoginClient $client): array
    {
        $out = [];
        $failure = null;
        foreach ($client->businesses() as $b) {
            $id = (string) ($b['id'] ?? '');
            try {
                $numbers = [];
                foreach ($client->accountsOf($id) as $account) {
                    foreach ($client->numbersOf((string) $account['id']) as $n) {
                        $numbers[] = ['id' => (string) $n['id'], 'number' => (string) ($n['display_phone_number'] ?? ''), 'name' => (string) ($n['verified_name'] ?? ''),
                            'status' => (string) ($n['status'] ?? ''), 'account_id' => (string) $account['id'], 'account' => (string) ($account['name'] ?? $account['id'])];
                    }
                }
                if ($numbers) {
                    $users = array_map(fn ($u) => ['id' => (string) $u['id'], 'name' => (string) ($u['name'] ?? $u['id'])], $client->systemUsers($id));
                    $out[] = ['id' => $id, 'name' => (string) ($b['name'] ?? $id), 'numbers' => $numbers, 'system_users' => $users];
                }
            } catch (MetaApiException $e) {
                $failure = $e;
            }
        }
        if (! $out && $failure) {
            throw $failure;
        }

        return $out;
    }

    /** @return array{token: string, app_id: string, businesses: list<array<string, mixed>>}|null */
    protected function pending(Session $session): ?array
    {
        $id = $session->get(self::PENDING);
        $held = is_string($id) ? Cache::get(self::PENDING.':'.$id) : null;
        $data = is_string($held) ? rescue(fn () => Crypt::decrypt($held), null, false) : null;

        // Trocado o aplicativo no meio do caminho, o acesso era do anterior.
        return is_array($data) && $data['app_id'] === $this->app()['app_id'] ? $data : null;
    }

    /** @return list<array<string, mixed>>|null o que a pessoa pode escolher, sem o token dela */
    public function choices(Session $session): ?array
    {
        return $this->pending($session)['businesses'] ?? null;
    }

    public function forget(Session $session): void
    {
        $id = $session->pull(self::PENDING);
        if (is_string($id)) {
            Cache::forget(self::PENDING.':'.$id);
        }
    }

    /**
     * Gera o token permanente para o número escolhido e devolve as credenciais novas, já conferidas na Meta. Não salva nada.
     *
     * @param  string|null  $systemUserId  usuário do sistema do portfólio; null usa o "ODSign" ou o cria
     * @return array{token: string, waba_id: string, phone_number_id: string}
     */
    public function credentialsFor(Session $session, string $numberId, ?string $systemUserId): array
    {
        $data = $this->pending($session) ?? throw new MetaApiException('A autorização da Meta expirou. Conecte de novo.');
        $business = collect($data['businesses'])->first(fn ($b) => in_array($numberId, array_column($b['numbers'], 'id'), true));
        $users = collect($business['system_users'] ?? []);
        if (! $business || ($systemUserId !== null && ! $users->contains('id', $systemUserId))) {
            throw new MetaApiException('Escolha um número e um usuário do sistema do mesmo portfólio.');
        }
        $accountId = (string) collect($business['numbers'])->firstWhere('id', $numberId)['account_id'];
        $client = $this->client($data['token']);
        // Lido de novo: numa tentativa anterior que parou no meio, o "ODSign" já pode ter sido criado.
        $systemUserId ??= collect($client->systemUsers($business['id']))->firstWhere('name', self::SYSTEM_USER)['id'] ?? $client->createSystemUser($business['id'], self::SYSTEM_USER);
        $client->assignAccount($accountId, (string) $systemUserId);
        $credentials = ['token' => $client->systemUserToken((string) $systemUserId, self::SCOPES), 'waba_id' => $accountId, 'phone_number_id' => $numberId];
        $this->check($credentials);

        return $credentials;
    }

    /** O token novo lê a conta e o número? O acesso recém-dado pode levar alguns segundos para valer na Meta. */
    protected function check(array $credentials): void
    {
        $client = $this->whatsapp->client($credentials + $this->app());
        $numbers = retry(3, fn () => $client->phoneNumbers(), 1500, fn ($e) => $e instanceof MetaApiException);
        if (! collect($numbers)->contains(fn ($n) => (string) ($n['id'] ?? '') === $credentials['phone_number_id'])) {
            throw new MetaApiException('O token gerado não alcança o número escolhido. Nada foi trocado; tente de novo.');
        }
    }
}
