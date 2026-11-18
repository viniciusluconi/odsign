<?php

namespace App\Services\Marketing;

use App\Models\MarketingConversion;
use App\Support\SignupOrigin;
use Carbon\CarbonImmutable;

/**
 * Arquivos de importação de conversões offline (CSV), lidos pelo Google Ads (importação programada por HTTPS, com
 * usuário e senha) e baixados para a Microsoft Ads: as linhas de saída do destino dos últimos 90 dias, com o
 * identificador do clique, o nome da conversão, o momento (fuso de Brasília), o valor e a moeda. Cada linha que sai
 * fica "exported" (a plataforma descarta a mesma conversão repetida).
 *
 * Google: "Parameters:TimeZone=America/Sao_Paulo" e as colunas Google Click ID, Conversion Name, Conversion Time,
 * Conversion Value, Conversion Currency (importação por arquivo, que o Google chama de legado; o gbraid e o wbraid só
 * pela API). Microsoft: "Parameters:TimeZone=-0300" e Microsoft Click Id, Conversion Name, Conversion Time, Conversion
 * Value, Conversion Currency Code. Confira o modelo atual de cada plataforma antes da primeira importação.
 */
class ConversionFeeds
{
    public const TIMEZONE = 'America/Sao_Paulo';

    public const LAYOUT = [
        'google' => ['Parameters:TimeZone='.self::TIMEZONE, ['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency'], 'gclid'],
        'microsoft' => ['Parameters:TimeZone=-0300', ['Microsoft Click Id', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency Code'], 'msclkid'],
    ];

    /** O arquivo do destino. $mark: marca as linhas que saíram como exportadas. */
    public function csv(string $destination, bool $mark = true): string
    {
        [$parameters, $header, $key] = self::LAYOUT[$destination];
        $rows = MarketingConversion::with('event.account')->where('destination', $destination)->whereIn('status', ['pending', 'exported'])
            ->where('created_at', '>=', now()->subDays(ConversionDestinations::WINDOW_DAYS))->orderBy('id')->get();
        $out = fopen('php://temp', 'r+');
        fwrite($out, $parameters."\n");
        fputcsv($out, $header);
        $exported = [];
        foreach ($rows as $row) {
            $event = $row->event;
            $origin = SignupOrigin::normalize($event?->account?->settings['signup']['origin'] ?? null) ?? [];
            $click = $origin['click'][$key] ?? null;
            $name = $event ? ConversionDestinations::conversionName($destination, $event->event) : null;
            if (! $click || ! $name) {
                continue;
            }
            fputcsv($out, [
                $click,
                $name,
                CarbonImmutable::instance($event->occurred_at)->timezone(self::TIMEZONE)->format('Y-m-d H:i:s'),
                $event->value_cents !== null ? number_format($event->value_cents / 100, 2, '.', '') : '',
                $event->value_cents !== null ? $event->currency : '',
            ]);
            $exported[] = $row->id;
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        if ($mark && $exported) {
            MarketingConversion::whereIn('id', $exported)->where('status', 'pending')->update(['status' => 'exported', 'sent_at' => now(), 'updated_at' => now()]);
            MarketingConversion::whereIn('id', $exported)->increment('attempts');
        }

        return $csv;
    }
}
