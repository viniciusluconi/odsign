<?php

namespace App\Services\Marketing;

use App\Models\MarketingConversion;
use App\Support\SignupOrigin;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Arquivo de importação de conversões offline (CSV) lido pelo Google Ads na importação programada por HTTPS (usuário e
 * senha): as linhas pendentes ou já exportadas dos últimos 90 dias, com o gclid, o nome da conversão, o momento (fuso de
 * Brasília), o valor e a moeda. Cada linha que sai fica "exported" (o Google descarta a mesma conversão repetida); as da
 * conta em que alguém se opôs ficam "skipped".
 *
 * Modelo do Google: as colunas Google Click ID, Conversion Name, Conversion Time (com o fuso na própria data, como
 * "2026-12-05 12:00:00-03:00"), Conversion Value e Conversion Currency, com o cabeçalho na primeira linha: a Central de
 * dados do Google Ads (05/12/2026) lê a primeira linha como cabeçalho e não aceita a linha "Parameters:TimeZone=" do
 * modelo antigo. Nada de e-mail, celular ou nome: só o identificador do clique.
 */
class ConversionFeeds
{
    public const TIMEZONE = 'America/Sao_Paulo';

    /**
     * Código de clique da linha de marcação que vai quando não há conversões: a Central de dados recusa (na criação da
     * conexão e na importação) um arquivo sem nenhuma linha de dados. O Google recusa essa linha (gclid inválido, uma linha
     * com erro no histórico da conexão) e nada é contado; o filtro da conexão não existe para a origem HTTPS.
     */
    public const PLACEHOLDER = 'ODSIGN_SEM_DADOS';

    public const LAYOUT = [
        'google' => [['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency'], 'gclid'],
    ];

    /**
     * O arquivo do destino. $mark: marca as linhas que saíram como exportadas. $event: só aquele marco (a Central de dados
     * liga cada conexão a uma única ação de conversão e ignora a coluna do nome, então há um arquivo por ação).
     */
    public function csv(string $destination, bool $mark = true, ?string $event = null): string
    {
        [$header, $key] = self::LAYOUT[$destination];
        $open = MarketingConversion::where('destination', $destination)->whereIn('status', ['pending', 'exported']);
        // Com a oposição de alguém da conta, nada dela sai mais: nem o que ainda esperava nem o que já saiu antes.
        $opposed = (clone $open)->whereHas('event', fn (Builder $q) => $q->whereIn('account_id', ConversionTracker::opposed()))->pluck('id');
        if ($mark && $opposed->isNotEmpty()) {
            MarketingConversion::whereIn('id', $opposed)->update(['status' => 'skipped', 'last_response' => ConversionTracker::OPPOSED]);
        }
        $rows = $open->with('event.account')->whereNotIn('id', $opposed)
            ->where('created_at', '>=', now()->subDays(ConversionDestinations::WINDOW_DAYS))->orderBy('id')->get();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $header, escape: '');
        $exported = [];
        foreach ($rows as $row) {
            if ($event !== null && $row->event?->event !== $event) {
                continue;
            }
            $marco = $row->event;
            $origin = SignupOrigin::normalize($marco?->account?->settings['signup']['origin'] ?? null) ?? [];
            $click = $origin['click'][$key] ?? null;
            $name = $marco ? ConversionDestinations::conversionName($destination, $marco->event) : null;
            if (! $click || ! $name) {
                continue;
            }
            fputcsv($out, [
                $click,
                $name,
                CarbonImmutable::instance($marco->occurred_at)->timezone(self::TIMEZONE)->format('Y-m-d H:i:sP'),
                $marco->value_cents !== null ? number_format($marco->value_cents / 100, 2, '.', '') : '',
                $marco->value_cents !== null ? $marco->currency : '',
            ], escape: '');
            $exported[] = $row->id;
        }
        if (! $exported) {
            fputcsv($out, [self::PLACEHOLDER, '', now()->timezone(self::TIMEZONE)->format('Y-m-d H:i:sP'), '', ''], escape: '');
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
