<?php

namespace App\Services\Host;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Hosting;
use App\Support\SuperadminModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Superadmin › CLI (docs/modulos/cli.md): o terminal do root no servidor. Quem o abre é o serviço do host
 * (scripts/cli/gateway.py), e a senha do root e o que se digita vão do navegador direto a ele, sem passar por aqui. O app só
 * assina o ingresso de quem pode abrir a conexão, responde ao serviço se a pessoa ainda pode estar lá e registra quem entrou,
 * quem errou a senha e quem saiu. A chave das assinaturas é criada pelo instalador (scripts/install-cli-agent.sh).
 */
class CliGateway
{
    /** A mesma do serviço, do agente e da página: diferente dela, o servidor precisa do instalador de novo. */
    public const VERSION = 1;

    /** O WebSocket: o nginx do host o entrega ao serviço, e ele nunca chega ao app. */
    public const PATH = '/superadmin/cli/servidor';

    public const HEADER = 'X-ODSign-CLI';

    /** Validade do ingresso e a folga entre os relógios, em segundos. */
    public const TICKET_SECONDS = 60;

    protected const CLOCK = 120;

    /** O que o serviço avisa, com o código das Atividades. Encerrados sem a pessoa pedir: cli_expired. */
    public const EVENTS = ['opened', 'denied', 'blocked', 'closed'];

    protected const REASONS = [
        'expired' => 'ninguém voltou aos terminais',
        'restart' => 'o serviço da CLI reiniciou',
        'lost' => 'a sessão do root terminou no servidor',
    ];

    /** @param  string|null  $file  o que o instalador deixou para o app: a chave e a versão */
    public function __construct(protected ?string $file = null) {}

    /** @return array{key: string, version: int}|null */
    protected function settings(): ?array
    {
        $data = json_decode((string) @file_get_contents($this->file ?? storage_path('app/cli/gateway.json')), true);

        return is_array($data) && is_string($data['key'] ?? null) && strlen($data['key']) >= 32 ? ['key' => $data['key'], 'version' => (int) ($data['version'] ?? 0)] : null;
    }

    /** `shared`: sem servidor próprio; `missing`: falta instalar; `outdated`: falta instalar de novo; `ready`. */
    public function state(): string
    {
        $settings = Hosting::shared() ? null : $this->settings();

        return match (true) {
            Hosting::shared() => 'shared',
            $settings === null => 'missing',
            $settings['version'] !== self::VERSION => 'outdated',
            default => 'ready',
        };
    }

    protected function sign(string $kind, string $text): string
    {
        return hash_hmac('sha256', $kind.'.'.$text, $this->settings()['key'] ?? Str::random(64));
    }

    /**
     * Ingresso para abrir uma conexão: vale por um minuto, uma vez só. Leva o número da pessoa e uma referência da sessão dela
     * (nunca o ID), que o serviço devolve nas conferências.
     */
    public function ticket(Request $request): string
    {
        $session = Str::random(40);
        $this->remember($session, $request->session()->getId());
        $payload = rtrim(strtr(base64_encode((string) json_encode([
            'user' => $request->user()->id, 'session' => $session, 'id' => Str::random(32), 'until' => now()->getTimestamp() + self::TICKET_SECONDS,
        ])), '+/', '-_'), '=');

        return "ticket.{$payload}.{$this->sign('ticket', $payload)}";
    }

    protected function remember(string $session, string $id): void
    {
        Cache::put("cli:session:{$session}", $id, now()->addDay());
    }

    /**
     * O pedido do serviço, com a assinatura, a hora e o código conferidos: cada um vale uma vez. Sem isso, null.
     *
     * @return array{code: string, event: string, user: int, session: string, data: array<string, mixed>}|null
     */
    public function read(Request $request): ?array
    {
        [$at, $code, $signature] = array_pad(explode('.', (string) $request->header(self::HEADER), 3), 3, '');
        if ($this->settings() === null || ! ctype_digit($at) || abs(now()->getTimestamp() - (int) $at) > self::CLOCK || strlen($code) < 16
            || ! hash_equals($this->sign('event', "{$at}.{$code}.{$request->getContent()}"), $signature)) {
            return null;
        }
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? [
            'code' => $code, 'event' => (string) ($body['event'] ?? ''), 'user' => (int) ($body['user'] ?? 0),
            'session' => is_string($body['session'] ?? null) ? $body['session'] : '', 'data' => (array) ($body['data'] ?? []),
        ] : null;
    }

    /** Se a pessoa ainda pode estar na CLI: na equipe, com o módulo e na mesma sessão do navegador, fora do "acessar como". */
    public function allows(User $user, string $session): bool
    {
        $id = Cache::get("cli:session:{$session}");
        if (! is_string($id) || $user->status !== 'active' || TwoFactor::missing($user) || ! SuperadminModules::any($user, 'cli')) {
            return false;
        }
        // Só para ler a sessão do navegador da pessoa: a deste pedido, que é do serviço, não muda.
        $store = clone app('session')->driver();
        $store->flush();
        $store->setId($id);
        $store->start();
        if ((int) $store->get(Auth::guard('web')->getName()) !== $user->id || $store->has('impersonator_id')) {
            return false;
        }
        $this->remember($session, $id);

        return true;
    }

    /**
     * Registra nas Atividades o que aconteceu na CLI, nunca o que foi digitado, e avisa os outros da equipe quando alguém entra e
     * a equipe toda quando a senha do root é errada demais.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(User $user, string $event, array $data): void
    {
        Auth::setUser($user);
        $on = 'CLI do servidor';
        $time = isset($data['seconds']) ? ['tempo' => self::duration((int) $data['seconds'])] : [];
        $reason = self::REASONS[$data['reason'] ?? ''] ?? null;
        match (true) {
            $event === 'opened' => ActivityLog::record('cli_opened', null, ($data['again'] ?? false) ? ['terminais' => 'os que já estavam abertos'] : [], $on),
            $event === 'denied' => ActivityLog::record('cli_denied', null, ['tentativas_que_sobram' => (int) ($data['left'] ?? 0)], $on),
            $event === 'blocked' => ActivityLog::record('cli_blocked', null, [], $on),
            $reason !== null => ActivityLog::record('cli_expired', null, $time + ['motivo' => $reason], $on),
            default => ActivityLog::record('cli_closed', null, $time, $on),
        };
        if ($event === 'opened' || $event === 'blocked') {
            NotificationCenter::safely(fn () => app(PlatformAlerts::class)->security($event === 'opened' ? 'cli' : 'cli_blocked', $user->id));
        }
    }

    protected static function duration(int $seconds): string
    {
        $minutes = max(1, intdiv($seconds, 60));

        return $minutes < 60 ? "{$minutes} min" : intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' min' : '');
    }
}
