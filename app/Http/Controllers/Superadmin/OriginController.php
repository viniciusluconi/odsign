<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Marketing\ConversionDestinations;
use App\Services\Marketing\ConversionFeeds;
use App\Services\Marketing\OriginReport;
use App\Support\SignupOrigin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Superadmin › Origem (módulo Cobranças): de onde vêm as visitas, os cadastros, as contas e os clientes pagantes, com a
 * receita e o custo por cliente (App\Services\Marketing\OriginReport). O gasto com anúncios é digitado aqui, por mês e
 * fonte.
 */
class OriginController extends Controller
{
    public function index(Request $request, OriginReport $report): Response
    {
        [$period, $dimension] = $this->filters($request);
        [$from, $to] = OriginReport::range($period);

        return Inertia::render('Superadmin/Origin/Index', [
            'filters' => ['period' => $period, 'dimension' => $dimension],
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'periods' => collect(OriginReport::PERIODS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'dimensions' => collect(OriginReport::DIMENSIONS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'funnel' => $report->funnel($from, $to, $dimension),
            'spend' => collect(OriginReport::spend())->map(fn ($sources, $month) => ['month' => $month, 'sources' => collect($sources)->map(fn ($c, $s) => ['source' => $s, 'value' => $c / 100])->values()])->values(),
            'unfinished' => $report->unfinished(),
            // Identificadores de clique (desligados até a Política 2.11) e a situação de cada plataforma de anúncio.
            'conversions' => [
                'click_ids' => SignupOrigin::clickIdsEnabled(),
                'destinations' => collect(ConversionDestinations::TYPES)->map(fn ($type, $dest) => ['key' => $dest, 'enabled' => ConversionDestinations::enabled($dest), 'counts' => ConversionDestinations::counts()[$dest] ?? []])->values(),
            ],
        ]);
    }

    /** Liga ou desliga a gravação dos identificadores de clique (gclid, fbclid, msclkid...). */
    public function clickIds(Request $request): RedirectResponse
    {
        $on = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, $on ? '1' : '0');
        ActivityLog::record('marketing_click_ids', null, ['enabled' => (bool) $on], $on ? 'Identificadores de clique ligados' : 'Identificadores de clique desligados');

        return back()->with('success', $on ? 'Os identificadores de clique passam a ser guardados na origem dos cadastros.' : 'Os identificadores de clique deixam de ser guardados.');
    }

    /** O arquivo de importação de conversões (Microsoft Ads, ou o do Google para conferir), sem marcar como exportado. */
    public function feed(string $destination, ConversionFeeds $feeds): \Illuminate\Http\Response
    {
        return response($feeds->csv($destination, false), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="conversoes-'.$destination.'-'.now()->format('Y-m-d').'.csv"', 'Cache-Control' => 'no-store']);
    }

    /** CSV do funil, com os mesmos filtros da tela. */
    public function export(Request $request, OriginReport $report): StreamedResponse
    {
        [$period, $dimension] = $this->filters($request);
        [$from, $to] = OriginReport::range($period);
        $funnel = $report->funnel($from, $to, $dimension);
        $name = 'origem-'.$dimension.'-'.$from->toDateString().'-a-'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($funnel, $dimension) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [OriginReport::DIMENSIONS[$dimension], ...array_values(OriginReport::COLUMNS)], ';');
            $money = ['revenue', 'mrr', 'spend', 'cpa', 'cac'];
            foreach ([...$funnel['rows'], $funnel['totals']] as $r) {
                fputcsv($out, [$r['key'], ...array_map(fn ($c) => $r[$c] === null ? '' : (in_array($c, $money, true) ? number_format((float) $r[$c], 2, ',', '') : $r[$c]), array_keys(OriginReport::COLUMNS))], ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Gasto de uma fonte num mês (zero apaga). */
    public function spend(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'source' => ['required', 'string', 'max:100'],
            'value' => ['required', 'numeric', 'min:0', 'max:10000000'],
        ], [], ['month' => 'mês', 'source' => 'fonte', 'value' => 'valor']);
        $source = SignupOrigin::clean(mb_strtolower(trim($data['source'])));
        if ($source === null) {
            return back()->withErrors(['source' => 'Use o mesmo texto do utm_source (letras, números, espaço e . _ - +).']);
        }
        OriginReport::saveSpend($data['month'], $source, (int) round((float) $data['value'] * 100));
        ActivityLog::record('marketing_spend_updated', null, ['month' => $data['month'], 'source' => $source, 'value' => (float) $data['value']], "Gasto com anúncios de {$source} em {$data['month']}");

        return back()->with('success', (float) $data['value'] > 0 ? 'Gasto salvo.' : 'Gasto apagado.');
    }

    /** @return array{0: string, 1: string} */
    protected function filters(Request $request): array
    {
        $period = (string) $request->query('period', '30d');
        $dimension = (string) $request->query('dimension', 'source');

        return [isset(OriginReport::PERIODS[$period]) ? $period : '30d', isset(OriginReport::DIMENSIONS[$dimension]) ? $dimension : 'source'];
    }
}
