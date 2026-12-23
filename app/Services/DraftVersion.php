<?php

namespace App\Services;

use App\Models\Envelope;
use Illuminate\Support\Facades\Cache;

/**
 * O rascunho que Preparar guarda sozinho (EnvelopeController::autosave): cada aba diz a versão que tem, e só grava se
 * ninguém mudou o rascunho depois dela. A própria aba segue gravando quando a resposta anterior se perdeu (conexão que caiu,
 * página recarregada com um pedido a caminho), sempre com o pedido mais novo.
 */
class DraftVersion
{
    /** O que a aba manda: o nome dela, o número do pedido e a versão que ela tem. */
    public const RULES = ['tab' => ['required', 'string', 'max:40'], 'seq' => ['required', 'integer', 'min:1'], 'base' => ['required', 'string', 'max:40']];

    protected const FIELDS = ['subject', 'message', 'category', 'signing_order_enabled', 'reminder_enabled', 'reminder_delay_days',
        'reminder_frequency_days', 'expire_enabled', 'expire_after_days', 'expire_warn_days', 'allow_reassign'];

    /** Muda quando muda qualquer coisa que Preparar grava, menos os documentos, que já são gravados na hora. */
    public function of(Envelope $envelope): string
    {
        $people = $envelope->recipients()->toBase()->orderBy('id')->get()->map(fn (object $r) => array_diff_key((array) $r, ['created_at' => 1, 'updated_at' => 1]));

        return hash('xxh128', (string) json_encode([$envelope->only(self::FIELDS), $people]));
    }

    /** @param array{tab: string, seq: int|string, base: string} $from */
    public function accepts(Envelope $envelope, array $from): bool
    {
        $now = $this->of($envelope);
        [$tab, $seq, $version] = Cache::get($this->key($envelope)) ?? [null, 0, null];

        return $tab === $from['tab'] && $version === $now ? (int) $from['seq'] > $seq : $from['base'] === $now;
    }

    /** @param array{tab: string, seq: int|string, base: string} $from */
    public function saved(Envelope $envelope, array $from): string
    {
        $now = $this->of($envelope->refresh());
        Cache::put($this->key($envelope), [$from['tab'], (int) $from['seq'], $now], now()->addDay());

        return $now;
    }

    protected function key(Envelope $envelope): string
    {
        return "draft-version:{$envelope->id}";
    }
}
