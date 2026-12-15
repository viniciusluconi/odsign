<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;
use App\Models\WhatsappWindow;
use App\Support\Phone;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Conversa aberta na Cloud API da Meta (15/12/2026): até 24 h depois da última mensagem que a pessoa mandou ao número
 * da plataforma, a Meta aceita mensagem comum (fora de modelo), sem cobrar. Com o "Texto comum com a conversa aberta"
 * ligado em Superadmin › WhatsApp › Mensagens, as ações com texto (PlainTexts) saem assim nesse intervalo, e pelo
 * modelo quando a conversa está fechada ou a Meta recusa.
 *
 * Do que chega pelo webhook, só o número (num hash com a APP_KEY, que não volta ao número) e a hora; o conteúdo segue
 * descartado sem ser lido (regra de Canais, com esta exceção de 15/12/2026). Nada é guardado com a opção desligada, e
 * desligar apaga o que havia; cada registro some 24 h depois (model:prune).
 */
class ConversationWindows
{
    public const SETTING = 'whatsapp.session_text';

    /** A Meta conta 24 h; 1 h de margem para a fila e o relógio (como WhatsAppSigning::SESSION_WINDOW_HOURS). */
    public const HOURS = 23;

    public function enabled(): bool
    {
        return (bool) Setting::get(self::SETTING, false);
    }

    public function enable(bool $on): void
    {
        Setting::put(self::SETTING, $on ? '1' : '0');
        if (! $on) {
            WhatsappWindow::query()->delete();
        }
    }

    /** Registra uma mensagem recebida do número (wa_id da Meta) na hora dela. */
    public function touch(string $from, ?CarbonInterface $at = null): void
    {
        if (! $this->enabled() || ! preg_match('/^\d{8,15}$/', $from)) {
            return;
        }
        $at = Carbon::instance($at ?? now())->min(now());
        if ($at->lt(now()->subHours(self::HOURS))) {
            return;
        }
        $key = $this->key($from);
        $current = WhatsappWindow::find($key);
        if (! $current) {
            WhatsappWindow::create(['key' => $key, 'last_at' => $at]);
        } elseif ($current->last_at->lt($at)) {
            $current->update(['last_at' => $at]);
        }
    }

    /** A conversa com o celular está aberta agora (sempre falso com a opção desligada). */
    public function open(string $phone): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        return WhatsappWindow::where('key', $this->key($phone))->where('last_at', '>', now()->subHours(self::HOURS))->exists();
    }

    /** Conversas abertas agora (o número na tela do Superadmin). */
    public function count(): int
    {
        return $this->enabled() ? WhatsappWindow::where('last_at', '>', now()->subHours(self::HOURS))->count() : 0;
    }

    /** Hash do número no formato do WhatsApp (o celular brasileiro sem o 9, como a Meta devolve o wa_id). */
    protected function key(string $phone): string
    {
        return hash_hmac('sha256', 'whatsapp-window:'.Phone::whatsapp($phone), (string) config('app.key'));
    }
}
