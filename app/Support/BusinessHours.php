<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Horário das mensagens de marketing pelo WhatsApp (docs/estrategia-whatsapp.md), no fuso de Brasília: dias úteis das
 * 9h às 19h e sábado das 9h às 13h; nunca aos domingos e feriados nacionais (também Carnaval, Sexta-feira Santa e
 * Corpus Christi). O que cair fora vai para as 10h do próximo horário permitido.
 */
final class BusinessHours
{
    public const SEND_AT = 10;

    public static function allowed(CarbonInterface $at): bool
    {
        $local = Carbon::instance($at)->timezone(Dates::tz());
        if (! self::workingDay($local)) {
            return false;
        }
        $minutes = $local->hour * 60 + $local->minute;
        $end = $local->isSaturday() ? 13 * 60 : 19 * 60;

        return $minutes >= 9 * 60 && $minutes < $end;
    }

    /** O próprio instante, se permitido; senão as 10h (Brasília) do próximo dia permitido, ou de hoje se ainda não deu 9h. */
    public static function next(CarbonInterface $at): Carbon
    {
        $at = Carbon::instance($at);
        if (self::allowed($at)) {
            return $at->copy();
        }
        $local = $at->copy()->timezone(Dates::tz());
        $day = $local->hour < 9 && self::workingDay($local) ? $local->copy()->startOfDay() : $local->copy()->addDay()->startOfDay();
        for ($i = 0; $i < 15 && ! self::workingDay($day); $i++) {
            $day->addDay();
        }

        return $day->setTime(self::SEND_AT, 0)->timezone(config('app.timezone', 'UTC'));
    }

    public static function workingDay(CarbonInterface $local): bool
    {
        return ! $local->isSunday() && ! in_array($local->format('Y-m-d'), self::holidays((int) $local->format('Y')), true);
    }

    /** @return list<string> feriados nacionais (e pontos facultativos nacionais) do ano, em Y-m-d */
    public static function holidays(int $year): array
    {
        $fixed = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];
        $easter = self::easter($year);
        $movable = [-48, -47, -2, 60]; // Carnaval (segunda e terça), Sexta-feira Santa, Corpus Christi

        return array_merge(
            array_map(fn ($d) => "{$year}-{$d}", $fixed),
            array_map(fn ($offset) => $easter->copy()->addDays($offset)->format('Y-m-d'), $movable),
        );
    }

    /** Domingo de Páscoa (algoritmo de Meeus/Jones/Butcher, calendário gregoriano). */
    public static function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day, 0, 0, 0, Dates::tz());
    }
}
