<?php

namespace App\Services\WhatsApp\Qr;

use App\Jobs\SendWhatsAppQrMessage;
use App\Models\WhatsappMessage;
use App\Support\Dates;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
 * - Envio em massa (23/12/2026): fila própria, no máximo na metade de cada limite e só com os outros avisos em dia, para nunca
 *   atrasar convite, código ou lembrete de outra conta; o que passa do limite do dia sai no seguinte (bulkWait).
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

    /** O mesmo que as duas de cima, na fila do envio em massa. */
    public const BULK_SLOT_KEY = 'whatsapp_qr.bulk_slot';

    public const BULK_TURN_KEY = 'whatsapp_qr.bulk_turn';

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
    public function nextSlot(bool $bulk = false): Carbon
    {
        $min = $bulk ? $this->bulkInterval() : $this->qr->settings()['min_interval'];
        $key = $bulk ? self::BULK_SLOT_KEY : self::SLOT_KEY;
        $reserve = function () use ($min, $key, $bulk): Carbon {
            $next = Cache::get($key);
            $slot = $next && Carbon::parse($next)->isFuture() ? Carbon::parse($next) : now();
            $after = $slot->copy()->addSeconds(random_int($min, $bulk ? (int) ($min * 1.2) : $min * 2));
            Cache::put($key, $after->toIso8601String(), $after->copy()->addDay());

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
        if ($message->bulk && ! Cache::add(self::BULK_TURN_KEY, now()->addSeconds($this->bulkInterval())->getTimestamp(), $this->bulkInterval())) {
            return max(1, (int) Cache::get(self::BULK_TURN_KEY) - now()->getTimestamp()) + $this->bulkAhead($message);
        }
        if (Cache::add(self::TURN_KEY, now()->addSeconds($min)->getTimestamp(), $min)) {
            return 0;
        }
        $left = max(1, (int) Cache::get(self::TURN_KEY) - now()->getTimestamp()) + random_int(0, $min);
        if ($message->bulk) {
            Cache::forget(self::BULK_TURN_KEY);

            return $left;
        }

        return $left + (int) ($this->queued(false)->where('id', '<', $message->id)->count() * $min * 1.5);
    }

    // ---------------------------------------------------------------- envio em massa

    /** Quanto dos limites do número um envio em massa pode usar: o resto fica para os outros avisos e os códigos. */
    protected const BULK_SHARE = 0.5;

    /** @return array{hour: int, day: int} avisos de envio em massa por hora e por dia */
    public function bulkLimits(): array
    {
        $s = $this->qr->settings();

        return ['hour' => max(1, (int) ($s['hourly_limit'] * self::BULK_SHARE)), 'day' => max(1, (int) ($s['daily_limit'] * self::BULK_SHARE))];
    }

    /** Segundos entre um aviso de envio em massa e o seguinte: espalhados pela hora, e não todos no começo dela. */
    protected function bulkInterval(): int
    {
        return max($this->qr->settings()['min_interval'], (int) ceil(3600 / $this->bulkLimits()['hour']));
    }

    /** Em quanto tempo saem mais estes avisos de envio em massa, depois dos que já esperam: "cerca de 5 horas", "cerca de 3 dias". */
    public function bulkEstimate(int $messages): string
    {
        $limits = $this->bulkLimits();
        $total = $messages + $this->queued(true)->count();
        [$n, $one, $many] = $total <= $limits['day'] ? [ceil($total / $limits['hour']), 'hora', 'horas'] : [ceil($total / $limits['day']), 'dia', 'dias'];

        return "cerca de {$n} ".($n > 1 ? $many : $one);
    }

    /**
     * Segundos que um aviso de envio em massa ainda espera (0: pode sair): enquanto houver outro aviso na fila ou metade do limite
     * da hora já usada. Com metade do limite do dia, espera o dia seguinte, das 8h às 20h.
     */
    public function bulkWait(WhatsappMessage $message): int
    {
        // Só os da última hora: um aviso parado há mais tempo (a correção que não termina) não segura o lote.
        if ($others = $this->queued(false)->where('created_at', '>=', now()->subHour())->count()) {
            return (int) ($others * $this->qr->settings()['min_interval'] * 1.5) + random_int(5, 30) + $this->bulkAhead($message);
        }
        $limits = $this->bulkLimits();
        $free = [$this->freeAt($limits['hour'], now()->subHour(), 3600), $this->freeAt($limits['day'], now()->subDay(), 86400)];
        $free[1] = $free[1] ? Dates::daytime($free[1]) : null;
        $at = collect($free)->filter()->max();

        return $at ? max(1, (int) ceil(now()->diffInSeconds($at))) + $this->bulkAhead($message) : 0;
    }

    /** Quando o número volta a ter menos de $max envios na janela (null: já tem). */
    protected function freeAt(int $max, Carbon $since, int $window): ?Carbon
    {
        $oldest = WhatsappMessage::where('provider', 'qr')->whereIn('status', self::SENT)->where('sent_at', '>=', $since)->orderByDesc('sent_at')->skip($max - 1)->value('sent_at');

        return $oldest ? Carbon::parse($oldest)->addSeconds($window + 1) : null;
    }

    /** Segundos dos avisos de envio em massa que estão na frente deste, para eles não acordarem todos juntos. */
    public function bulkAhead(WhatsappMessage $message): int
    {
        return $this->queued(true)->where('id', '<', $message->id)->count() * $this->bulkInterval();
    }

    /** @return Builder<WhatsappMessage> avisos do QR Code na fila: os de envio em massa ou os outros */
    protected function queued(bool $bulk): Builder
    {
        // Mais velho que o prazo dele, o registro perdeu o job.
        return WhatsappMessage::where('provider', 'qr')->where('status', 'queued')->where('bulk', $bulk)
            ->where('created_at', '>=', now()->subHours($bulk ? SendWhatsAppQrMessage::BULK_WAIT_HOURS : SendWhatsAppQrMessage::WAIT_HOURS));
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
