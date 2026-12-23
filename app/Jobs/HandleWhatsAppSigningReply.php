<?php

namespace App\Jobs;

use App\Services\WhatsApp\WhatsAppSigning;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Clique em Assinar ou Recusar, motivo da recusa ou resposta do Flow de confirmação, na fila para o webhook responder à
 * Meta na hora. Leva só o mínimo (IDs, hora, número, perfil, botão, CPF e aceite), nunca texto livre, e vai cifrado.
 */
class HandleWhatsAppSigningReply implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 240; // baixa da Meta as fotos do documento pessoal

    public array $backoff = [10, 60, 300];

    /** @param  array{kind: string, wamid: string, context: string, from: string|null, profile: string|null, at: int, value: mixed}  $reply */
    public function __construct(public array $reply) {}

    public function handle(WhatsAppSigning $signing): void
    {
        $signing->handle($this->reply);
    }

    public function failed(?\Throwable $e): void
    {
        app(WhatsAppSigning::class)->replyFailed($this->reply);
    }
}
