<?php

namespace App\Support;

use App\Models\DeletedEnvelopeSend;
use App\Models\Envelope;
use Carbon\CarbonInterface;

/**
 * Envelopes enviados que contam no limite do mês: os que existem e os que foram excluídos de vez depois de enviados
 * (excluir nunca devolve o envio ao saldo; 02/12/2026).
 */
class EnvelopeQuota
{
    public static function sentSince(int $accountId, CarbonInterface $since): int
    {
        return Envelope::withoutGlobalScopes()->where('account_id', $accountId)->where('is_template', false)
            ->whereNotNull('sent_at')->where('sent_at', '>=', $since)->count()
            + DeletedEnvelopeSend::where('account_id', $accountId)->where('sent_at', '>=', $since)->count();
    }

    public static function sentThisMonth(int $accountId): int
    {
        return self::sentSince($accountId, now()->startOfMonth());
    }

    /** @return array<int, int> envios desde a data, por conta (só as que enviaram) */
    public static function sentSinceByAccount(CarbonInterface $since): array
    {
        $totals = Envelope::withoutGlobalScopes()->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', $since)
            ->selectRaw('account_id, count(*) as total')->groupBy('account_id')->pluck('total', 'account_id')->map(fn ($n) => (int) $n)->all();
        $deleted = DeletedEnvelopeSend::where('sent_at', '>=', $since)->selectRaw('account_id, count(*) as total')->groupBy('account_id')->pluck('total', 'account_id');
        foreach ($deleted as $accountId => $n) {
            $totals[$accountId] = ($totals[$accountId] ?? 0) + (int) $n;
        }

        return $totals;
    }
}
