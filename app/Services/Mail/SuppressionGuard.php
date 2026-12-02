<?php

namespace App\Services\Mail;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Antes de cada envio (MessageSending): tira os destinatários bloqueados por devolução e cancela a mensagem quando não
 * sobra nenhum. Códigos e redefinição de senha passam sempre.
 */
class SuppressionGuard
{
    private const BYPASS_ICONS = ['codigo', 'confirmacao'];

    public function handle(MessageSending $event): ?bool
    {
        $message = $event->message;
        if (! $message instanceof Email || $this->bypass($event)) {
            return null;
        }
        try {
            if (! Schema::hasTable('email_suppressions')) {
                return null;
            }
            $keep = array_values(array_filter($message->getTo(), static fn (Address $a) => Suppressions::activeFor($a->getAddress()) === null));
        } catch (\Throwable) {
            return null; // Sem o banco, o envio segue como antes.
        }
        if (count($keep) === count($message->getTo())) {
            return null;
        }
        if ($keep === []) {
            Log::info('E-mail não enviado: destinatário bloqueado por devolução', ['subject' => $message->getSubject()]);

            return false;
        }
        $message->to(...$keep);

        return null;
    }

    private function bypass(MessageSending $event): bool
    {
        $data = $event->data;

        return in_array($data['icon'] ?? null, self::BYPASS_ICONS, true) || ! empty($data['code'])
            || (bool) preg_match('/senha|código|codigo/i', (string) ($event->message instanceof Email ? $event->message->getSubject() : ''));
    }
}
