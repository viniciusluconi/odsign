<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Datas para exibição. O banco e o PHP trabalham em UTC (config app.timezone); tudo que é
 * mostrado ao usuário (telas, e-mails, CSV, PDF, log) usa o fuso de exibição (padrão
 * America/Sao_Paulo, GMT-3) no formato dd/mm/aaaa e 24 h.
 */
class Dates
{
    public static function tz(): string
    {
        return config('app.display_timezone', 'America/Sao_Paulo');
    }

    /** Converte para o fuso de exibição (cópia; não altera o original). */
    public static function local(CarbonInterface|string|null $d): ?CarbonInterface
    {
        if ($d === null || $d === '') {
            return null;
        }

        return ($d instanceof CarbonInterface ? $d->copy() : Carbon::parse($d))->timezone(self::tz());
    }

    /** dd/mm/aaaa. Data pura ("aaaa-mm-dd", ex.: vencimento) é formatada sem conversão de fuso. */
    public static function date(CarbonInterface|string|null $d): ?string
    {
        if (is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            return Carbon::createFromFormat('Y-m-d', $d)->format('d/m/Y');
        }

        return self::local($d)?->format('d/m/Y');
    }

    /** dd/mm/aaaa HH:mm (24 h); com $seconds, HH:mm:ss */
    public static function dateTime(CarbonInterface|string|null $d, bool $seconds = false): ?string
    {
        return self::local($d)?->format($seconds ? 'd/m/Y H:i:s' : 'd/m/Y H:i');
    }

    /** Começo do mês civil no horário de Brasília, em UTC: os limites do plano viram à meia-noite daqui, não às 21h do dia 31. */
    public static function monthStart(): CarbonInterface
    {
        return now(self::tz())->startOfMonth()->utc();
    }

    /** Horário em que um aviso automático pode chegar no celular ou no e-mail de alguém: das 8h às 20h de Brasília (23/12/2026). */
    public const DAY_STARTS = 8;

    public const DAY_ENDS = 20;

    /** Este momento, se for das 8h às 20h de Brasília; senão, as próximas 8h (UTC). */
    public static function daytime(CarbonInterface $at): CarbonInterface
    {
        $local = self::local($at);
        $opens = $local->copy()->setTime(self::DAY_STARTS, 0);

        return match (true) {
            $local->lt($opens) => $opens->utc(),
            $local->gte($local->copy()->setTime(self::DAY_ENDS, 0)) => $opens->addDay()->utc(),
            default => $at->copy(),
        };
    }

    public static function isDaytime(CarbonInterface $at): bool
    {
        return self::daytime($at)->equalTo($at);
    }

    /** Data de hoje (aaaa-mm-dd) no fuso de exibição — para vencimentos e validação "a partir de hoje". */
    public static function today(): string
    {
        return now(self::tz())->toDateString();
    }
}
