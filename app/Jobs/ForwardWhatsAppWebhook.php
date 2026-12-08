<?php

namespace App\Jobs;

use App\Models\Integration;
use App\Services\WhatsApp\ChatwootForwarder;
use App\Support\OutboundUrl;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Repassa um evento do WhatsApp ao Chatwoot, com o corpo e a assinatura da Meta sem alteração (ChatwootForwarder).
 * Cifrado na fila e sem passar por failed_jobs: depois da última tentativa (cerca de 1h40) o conteúdo é descartado e
 * fica só o motivo, no log e em Integrações › Chatwoot.
 */
class ForwardWhatsAppWebhook implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** Espera, em segundos, antes de cada nova tentativa (uma atualização do Chatwoot leva alguns minutos). */
    public const WAITS = [30, 120, 600, 1800, 3600];

    public int $timeout = 45;

    public function __construct(public string $url, public string $body, public string $signature) {}

    public function handle(): void
    {
        // Desligada depois do evento: nada mais sai.
        if (! Integration::active(ChatwootForwarder::TYPE)) {
            return;
        }
        $error = $this->send();
        if ($error === null) {
            $this->mark(true, null);

            return;
        }
        $this->mark(false, $error);
        if ($this->attempts() < $this->tries) {
            $this->release(self::WAITS[$this->attempts() - 1] ?? 3600);

            return;
        }
        Log::warning('Mensagem do WhatsApp não chegou ao Chatwoot.', ['error' => $error]);
    }

    /** Motivo da falha, ou null quando o Chatwoot aceitou. */
    protected function send(): ?string
    {
        try {
            $ips = OutboundUrl::check($this->url);
            $res = Http::connectTimeout(10)->timeout(20)->withoutRedirecting()
                ->withOptions(OutboundUrl::pinOptions($this->url, $ips))
                ->withHeaders(['X-Hub-Signature-256' => $this->signature])
                ->withBody($this->body, 'application/json')
                ->post($this->url);
        } catch (ConnectionException) {
            return 'O Chatwoot não respondeu ao repasse.';
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return $e->getMessage();
        }

        return match (true) {
            $res->successful() => null,
            $res->status() === 401 => 'O Chatwoot recusou a assinatura: confira o segredo do app da Meta na caixa do WhatsApp.',
            default => 'O Chatwoot recusou o repasse (HTTP '.$res->status().').',
        };
    }

    /** Situação em Integrações: só grava quando muda, sem encher o registro de atividades. */
    protected function mark(bool $ok, ?string $error): void
    {
        $i = Integration::where('type', ChatwootForwarder::TYPE)->first();
        if ($i && ($i->last_test_ok !== $ok || $i->last_error !== $error)) {
            Integration::whereKey($i->id)->update(['last_test_ok' => $ok, 'last_error' => $error, 'last_tested_at' => now()]);
        }
    }
}
