<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Services\Notifications\AccountAlerts;
use App\Support\OutboundUrl;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Entrega um webhook assinado com HMAC-SHA256 do corpo enviado (cabeçalho X-Signature), o evento em X-Event e o id da
 * entrega em X-Delivery, o mesmo em todas as tentativas, para quem recebe não processar o evento duas vezes.
 * Tenta por 6 horas (GIVE_UP_HOURS), com intervalos crescentes, e então avisa os administradores da conta no sino; entrega já
 * feita, webhook excluído ou desligado não são (re)enviados.
 * Só envia para endereços públicos (OutboundUrl), sem seguir redirecionamentos.
 *
 * Servidor que não responde: cada pedido segura a fila até o tempo limite, então só uma entrega por vez o chama; as outras para
 * o mesmo endereço esperam uma pausa, que cresce enquanto ele não volta, e as das outras contas passam.
 *
 * Evento do aplicativo (entrega com oauth_connection_id): vai à URL de eventos do aplicativo conectado, assinado com o
 * segredo dos eventos dele, com o momento do envio em X-Timestamp. Aplicativo desativado ou conexão desfeita não
 * recebem mais nada, menos o próprio connection.revoked.
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    /** Horas em que uma entrega é tentada (e em que ela espera um servidor que não responde). */
    public const GIVE_UP_HOURS = 6;

    /** Segundos entre uma tentativa e a seguinte; a última é no fim do prazo. */
    public const INTERVALS = [10, 60, 300, 900, 1800, 3600, 7200];

    /** Tentativas que uma entrega sempre tem, também quando a fila ficou parada mais que o prazo. */
    public const MIN_ATTEMPTS = 3;

    /** Só a proteção contra o processo que morre no meio, de novo e de novo: quem encerra as tentativas é retry(). */
    public int $tries = 20;

    /**
     * Tempo máximo do job no worker: acima do tempo limite HTTP mais alto (60 s, mais a consulta de DNS), para o worker
     * (padrão 60 s) não matar a entrega no meio sem registrar o erro, e abaixo do retry_after da fila.
     */
    public int $timeout = 75;

    /** Bytes da resposta guardados na entrega (o resto não é lido). */
    public const RESPONSE_BYTES = 2000;

    /**
     * Segundos de pausa depois de cada pedido seguido que o servidor não responde (o último vale daí em diante). A primeira passa
     * um pouco do 2º intervalo entre as tentativas, para a entrega que abriu a pausa fazer as três dela antes de outra começar.
     */
    public const PAUSES = [70, 70, 70, 300, 600, 900];

    /** @param  int|null  $waitingSince  desde quando (Unix) a entrega espera o servidor voltar a responder */
    public function __construct(public int $deliveryId, public ?int $waitingSince = null)
    {
        $this->onQueue(Queues::WEBHOOKS);
    }

    public function handle(): void
    {
        $delivery = WebhookDelivery::with(['webhook', 'connection.client'])->find($this->deliveryId);
        $target = $delivery && ! $delivery->delivered_at ? self::target($delivery) : null;
        // Reentrega da fila depois do sucesso, webhook excluído ou desligado após o evento: nada a enviar.
        if (! $target) {
            return;
        }
        [$url, $secret, $headers] = $target;
        // Também nos endereços guardados antes: o que se confere, o que se chama e o que fica em pausa é escrito de um jeito só.
        $url = rescue(fn () => OutboundUrl::normalize($url), $url, false);
        if ($this->waits($delivery, $url)) {
            return;
        }
        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $body, $secret);
        $delivery->increment('attempts');

        try {
            $url = OutboundUrl::normalize($url);
            $ips = OutboundUrl::check($url);
        } catch (\InvalidArgumentException $e) {
            // Endereço interno/reservado (ex.: DNS trocado depois do cadastro): bloqueado, sem novas tentativas.
            $delivery->update(['status_code' => null, 'response' => null, 'error' => $e->getMessage()]);

            return;
        } catch (\RuntimeException $e) {
            $delivery->update(['status_code' => null, 'response' => null, 'error' => $e->getMessage()]);
            self::pause($url, $delivery);
            $this->retry($delivery);

            return;
        }

        $timeout = min(60, max(1, (int) config('services.webhooks.timeout', 10)));
        try {
            $res = Http::timeout($timeout)
                ->withoutRedirecting()
                ->withOptions(OutboundUrl::pinOptions($url, $ips))
                ->withHeaders(['X-Signature' => $signature, 'X-Event' => $delivery->event, 'X-Delivery' => (string) $delivery->id] + $headers)
                ->withBody($body, 'application/json')
                ->post($url);
        } catch (\Throwable $e) {
            // Só a chamada HTTP fica no try: falha ao gravar o resultado não vira "falha de entrega" com texto interno.
            if ($e instanceof ConnectionException) {
                self::pause($url, $delivery);
            } else {
                Log::warning('Falha inesperada na entrega de webhook.', ['delivery' => $delivery->id, 'error' => $e::class]);
            }
            $delivery->update(['status_code' => null, 'response' => null, 'error' => $e instanceof ConnectionException
                ? "Sem resposta do servidor (tempo limite de {$timeout} s ou falha de conexão)."
                : 'Não foi possível enviar a requisição.']);
            $this->retry($delivery);

            return;
        }

        Cache::forget(self::pauseKey($url));
        $ok = $res->successful();
        $delivery->update([
            'status_code' => $res->status(),
            'response' => self::excerpt($res),
            'error' => $ok ? null : 'HTTP '.$res->status(),
            'delivered_at' => $ok ? now() : null,
        ]);
        if (! $ok) {
            $this->retry($delivery);
        }
    }

    /**
     * Para onde vai a entrega: endereço, segredo e cabeçalhos a mais, ou null quando não há mais o que enviar.
     *
     * @return array{0: string, 1: string, 2: array<string, string>}|null
     */
    protected static function target(WebhookDelivery $delivery): ?array
    {
        if ($delivery->oauth_connection_id) {
            $connection = $delivery->connection;
            $client = $connection?->client;
            if (! $client || ! $client->active || ! $client->events_url || ! $client->events_secret
                || ($connection->revoked_at && $delivery->event !== 'connection.revoked')) {
                return null;
            }

            return [$client->events_url, (string) $client->events_secret, ['X-Timestamp' => (string) now()->getTimestamp()]];
        }
        $webhook = $delivery->webhook;
        // O teste manual (test.ping) vale também para webhook desligado.
        if (! $webhook || (! $webhook->active && $delivery->event !== 'test.ping')) {
            return null;
        }

        return [$webhook->url, (string) $webhook->secret, []];
    }

    /**
     * Início da resposta (até RESPONSE_BYTES), sem carregar o corpo inteiro na memória e sempre em UTF-8 válido:
     * resposta em Latin-1 ou binária não pode impedir a gravação (MySQL recusa UTF-8 inválido) nem gerar reentrega.
     */
    protected static function excerpt(Response $res): string
    {
        $stream = $res->toPsrResponse()->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $out = '';
        while (strlen($out) < self::RESPONSE_BYTES && ! $stream->eof()) {
            $chunk = $stream->read(self::RESPONSE_BYTES - strlen($out));
            if ($chunk === '') {
                break;
            }
            $out .= $chunk;
        }

        return mb_scrub(mb_strcut($out, 0, self::RESPONSE_BYTES, 'UTF-8'), 'UTF-8');
    }

    /**
     * O servidor deste endereço acabou de não responder a outra entrega: esta volta para a fila no fim da pausa, sem gastar
     * tentativa, ou desiste no fim do prazo. O botão Testar, fora da fila, chama na hora.
     *
     * @return bool falso: pode enviar
     */
    protected function waits(WebhookDelivery $delivery, string $url): bool
    {
        $pause = Cache::get(self::pauseKey($url));
        $left = ($pause['until'] ?? 0) - now()->getTimestamp();
        if ($left <= 0 || $pause['by'] === $delivery->id || ! $this->job || $this->job instanceof SyncJob) {
            return false;
        }
        // O prazo conta do evento; a que nunca foi tentada (a fila pode ter ficado parada), de quando começou a esperar.
        $since = $this->waitingSince ?? ($delivery->attempts ? $delivery->created_at->getTimestamp() : now()->getTimestamp());
        if (now()->getTimestamp() - $since < self::GIVE_UP_HOURS * 3600) {
            // Olha de novo antes do fim da pausa: outra entrega pode ter achado o servidor de volta.
            self::dispatch($this->deliveryId, $since)->delay(min($left, 300));

            return true;
        }
        if (! $delivery->attempts) {
            $delivery->update(['error' => 'O servidor não respondeu às entregas anteriores, e esta não foi enviada.']);
        }
        self::giveUp($delivery);

        return true;
    }

    /** O servidor não respondeu ou não foi encontrado: começa a pausa do endereço, que não vale para esta entrega. */
    protected static function pause(string $url, WebhookDelivery $delivery): void
    {
        $times = (Cache::get(self::pauseKey($url))['times'] ?? 0) + 1;
        $seconds = self::PAUSES[$times - 1] ?? self::PAUSES[array_key_last(self::PAUSES)];
        Cache::put(self::pauseKey($url), ['until' => now()->addSeconds($seconds)->getTimestamp(), 'by' => $delivery->id, 'times' => $times], now()->addDay());
    }

    protected static function pauseKey(string $url): string
    {
        return 'webhook.pause:'.hash('sha256', $url);
    }

    /** Nova tentativa com backoff, só enquanto houver prazo (a última falha fica registrada, sem ir para failed_jobs). */
    protected function retry(WebhookDelivery $delivery): void
    {
        // As da entrega também contam as de antes de uma espera, que a pôs num trabalho novo na fila.
        $tried = max($this->attempts(), $delivery->attempts);
        $delay = self::INTERVALS[$tried - 1] ?? self::INTERVALS[array_key_last(self::INTERVALS)];
        $left = $delivery->created_at->copy()->addHours(self::GIVE_UP_HOURS)->getTimestamp() - now()->getTimestamp();
        if ($left <= 0 && $tried >= self::MIN_ATTEMPTS) {
            self::giveUp($delivery);

            return;
        }
        if ($left > 0 && $delay > $left - 1800) {
            $delay = $left; // a última, no fim do prazo, sem outra poucos minutos antes
        }
        // Trabalho posto na fila pela versão anterior, que só tinha 3 tentativas: segue num novo.
        if ($this->job?->maxTries() && $this->attempts() >= $this->job->maxTries()) {
            self::dispatch($this->deliveryId, $this->waitingSince ?? null)->delay($delay);
        } else {
            $this->release($delay);
        }
    }

    /** Acabaram as tentativas: a falha fica em Últimas entregas, e os administradores da conta são avisados no sino. */
    protected static function giveUp(WebhookDelivery $delivery): void
    {
        if ($delivery->event !== 'test.ping' && $webhook = $delivery->webhook) {
            app(AccountAlerts::class)->webhookFailed($webhook, $delivery);
        }
    }

    /** O processo morreu no meio em todas as vezes. */
    public function failed(?\Throwable $e): void
    {
        $delivery = WebhookDelivery::with('webhook')->find($this->deliveryId);
        if ($delivery && ! $delivery->delivered_at) {
            $delivery->update(['error' => $delivery->error ?? 'Não foi possível enviar a requisição.']);
            self::giveUp($delivery);
        }
    }
}
