<?php

namespace App\Services\WhatsApp\Qr;

use App\Models\WhatsappMessage;
use App\Support\Dates;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Envio pelo número conectado por QR Code, com o que reduz o risco de o WhatsApp banir o número:
 *
 * - Freio: com a sessão fora do ar, o bloqueio temporário de contatos novos (463) ou a cota do número (475), nada sai;
 *   os códigos vão pela reserva e os avisos esperam na fila. Nunca reinicia nem pareia de novo sozinho.
 * - Ritmo: limite por hora e por dia (o que saiu pelo QR ou pode ter saído) e, entre avisos, um intervalo aleatório, como
 *   faz quem escreve de verdade: reservado ao entrar na fila (nextSlot) e conferido na hora de sair (claimTurn), porque
 *   depois de um bloqueio, de uma queda ou da fila parada vários vencem juntos; os códigos não esperam o intervalo, mas
 *   contam nos limites.
 * - "Digitando..." por um instante antes de cada aviso (nunca nos códigos, que têm pressa).
 * - O número só recebe se tiver WhatsApp (check-exists, que também acerta o 9º dígito); a resposta fica guardada.
 */
class QrSender
{
    /** Situações em que a mensagem saiu pelo número, ou pode ter saído (contam nos limites). */
    public const SENT = ['accepted', 'sent', 'delivered', 'read', 'uncertain'];

    /** error_code da mensagem para um número sem WhatsApp. */
    public const NO_WHATSAPP = 'no_whatsapp';

    public const SLOT_KEY = 'whatsapp_qr.next_slot';

    /** Vez ocupada: até quando nenhum outro aviso sai (o intervalo mínimo desde o último). */
    public const TURN_KEY = 'whatsapp_qr.turn';

    public function __construct(protected QrConnection $qr) {}

    public function connection(): QrConnection
    {
        return $this->qr;
    }

    /** O que impede um envio agora (null: pode enviar). */
    public function blocked(): ?string
    {
        return match (true) {
            ! $this->qr->configured() => 'O WhatsApp por QR Code não está configurado.',
            ! $this->qr->connected() => 'O número do WhatsApp por QR Code não está conectado.',
            (bool) ($until = $this->qr->pausedUntil()) => 'Envios pelo QR Code parados até '.Dates::dateTime($until).': '.($this->qr->state()['pause_reason'] ?? 'limite do WhatsApp'),
            default => $this->overLimit(),
        };
    }

    /** O número só volta depois de $limit, o prazo de um aviso que está na fila? (sem data de volta, não dá para saber) */
    public function stoppedPast(CarbonInterface $limit): bool
    {
        return (bool) $this->qr->pausedUntil()?->gt($limit);
    }

    /** Limite por hora ou por dia atingido (null: dentro dos limites). */
    public function overLimit(): ?string
    {
        $s = $this->qr->settings();
        $sent = fn (Carbon $since) => WhatsappMessage::where('provider', 'qr')->whereIn('status', self::SENT)->where('sent_at', '>=', $since)->count();
        if ($sent(now()->subHour()) >= $s['hourly_limit']) {
            return "Limite de {$s['hourly_limit']} mensagens por hora do WhatsApp por QR Code atingido.";
        }
        if ($sent(now()->subDay()) >= $s['daily_limit']) {
            return "Limite de {$s['daily_limit']} mensagens por dia do WhatsApp por QR Code atingido.";
        }

        return null;
    }

    /** Segundos até poder tentar de novo um aviso parado pelo freio ou pelos limites. */
    public function retryIn(): int
    {
        if ($until = $this->qr->pausedUntil()) {
            return max(60, (int) now()->diffInSeconds($until) + random_int(30, 300));
        }

        return random_int(300, 900);
    }

    /**
     * Próximo horário livre para um aviso: o anterior mais um intervalo aleatório (de min_interval a 2×). Reservado de
     * forma atômica, para dois envelopes enviados juntos não saírem no mesmo segundo.
     */
    public function nextSlot(): Carbon
    {
        $min = $this->qr->settings()['min_interval'];
        $reserve = function () use ($min): Carbon {
            $next = Cache::get(self::SLOT_KEY);
            $slot = $next && Carbon::parse($next)->isFuture() ? Carbon::parse($next) : now();
            Cache::put(self::SLOT_KEY, $slot->copy()->addSeconds(random_int($min, $min * 2))->toIso8601String(), now()->addDay());

            return $slot;
        };
        try {
            return Cache::lock('whatsapp_qr:slot', 10)->block(5, $reserve);
        } catch (\Throwable) {
            return now()->addSeconds(random_int($min, $min * 2));
        }
    }

    /**
     * Na hora de sair: ocupa a vez deste aviso (0) ou diz quantos segundos ele ainda espera, na ordem em que os avisos foram
     * criados, para os que venceram juntos não acordarem todos de novo ao mesmo tempo.
     */
    public function claimTurn(WhatsappMessage $message): int
    {
        $min = $this->qr->settings()['min_interval'];
        if (Cache::add(self::TURN_KEY, now()->addSeconds($min)->getTimestamp(), $min)) {
            return 0;
        }
        $ahead = WhatsappMessage::where('provider', 'qr')->where('status', 'queued')->where('id', '<', $message->id)->where('created_at', '>=', now()->subDay())->count();

        return max(1, (int) Cache::get(self::TURN_KEY) - now()->getTimestamp()) + random_int(0, $min) + (int) ($ahead * $min * 1.5);
    }

    /**
     * Envia e grava o resultado na mensagem (Aceita, com o ID do WhatsApp). $file: o PDF {bytes, filename}, com o texto
     * na legenda. Lança WahaException quando não sai; com o 463 ou o 475, antes para os envios (QrConnection::pause).
     *
     * @param  array{bytes: string, filename: string}|null  $file
     */
    public function deliver(WhatsappMessage $message, string $text, bool $notice = false, ?array $file = null): void
    {
        $client = $this->qr->client();
        try {
            $chat = $this->chat($client, (string) $message->to);
            if ($notice) {
                $client->typing($chat, true);
                Sleep::usleep(random_int(1200, 2500) * 1000);
                $client->typing($chat, false);
            }
            $id = $file ? $client->sendFile($chat, $file['bytes'], $file['filename'], $text) : $client->sendText($chat, $text);
        } catch (WahaException $e) {
            if ($e->restriction) {
                $this->qr->pause($e->restriction);
            } elseif ($e->sessionDown) {
                $this->qr->refresh(); // a situação guardada estava velha: relê, avisa o Superadmin e segura os próximos
            }
            $code = $e->noWhatsApp ? self::NO_WHATSAPP : ($e->restriction ?? ($e->status ?: null));
            $message->update(($e->unconfirmed ? ['status' => 'uncertain', 'sent_at' => now()] : []) + ['error_code' => $code === null ? null : (string) $code, 'error' => $e->getMessage()]);
            Log::warning('Falha no envio pelo WhatsApp por QR Code', ['message_id' => $message->id, 'action' => $message->action, 'error' => $e->getMessage()]);

            throw $e;
        }
        $message->update([
            'status' => 'accepted', 'wamid' => $id ?: null, 'wa_id' => preg_replace('/\D+/', '', explode('@', $chat)[0]) ?: null,
            'sent_at' => now(), 'error' => null, 'error_code' => null,
        ]);
    }

    /** Conversa do celular no WhatsApp (guardada por 30 dias; sem WhatsApp, não guarda e lança). */
    protected function chat(WahaClient $client, string $phone): string
    {
        $key = self::chatKey($phone);
        if ($chat = Cache::get($key)) {
            return (string) $chat;
        }
        $chat = $client->chatId($phone);
        if (! $chat) {
            throw new WahaException('Este número não tem WhatsApp.', 0, null, true);
        }
        Cache::put($key, $chat, now()->addDays(30));

        return $chat;
    }

    protected static function chatKey(string $phone): string
    {
        return 'whatsapp_qr.chat.'.hash('sha256', $phone);
    }

    /** O envelope ou a pessoa deste celular foi excluído (PersonalTraces): a conversa guardada sai junto. */
    public static function forgetChat(string $phone): void
    {
        Cache::forget(self::chatKey($phone));
    }
}
