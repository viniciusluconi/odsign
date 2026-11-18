<?php

namespace App\Services\Marketing;

use App\Models\Account;
use App\Models\MarketingEvent;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\Subscription;
use App\Support\AccountProfile;
use App\Support\Dates;
use App\Support\SignupOrigin;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Relatório Origem (Superadmin › Origem): o funil por fonte, meio, campanha, página de entrada, domínio de referência,
 * clique de anúncio ou parceiro, no período. Visitas e cadastros iniciados vêm das somas do site (site_metrics); as
 * contas criadas no período (coorte) e os marcos delas vêm de accounts.settings.signup.origin e de marketing_events. O
 * gasto mensal com anúncios, por fonte, é digitado à mão e dá o custo por conta e por cliente pagante.
 */
class OriginReport
{
    public const DIMENSIONS = [
        'source' => 'Fonte',
        'medium' => 'Meio',
        'campaign' => 'Campanha',
        'lp' => 'Página de entrada',
        'referrer' => 'Domínio de referência',
        'click' => 'Clique de anúncio',
        'partner' => 'Parceiro',
        // Respostas do "Conte sobre você" (Primeiros passos): só das contas; visitas e cadastros ficam sem origem.
        'segment' => 'Ramo',
        'heard' => 'Como conheceu',
    ];

    public const PERIODS = ['7d' => 'Últimos 7 dias', '30d' => 'Últimos 30 dias', '90d' => 'Últimos 90 dias', '365d' => 'Últimos 365 dias', 'month' => 'Este mês', 'last_month' => 'Mês passado'];

    /** Linha sem o dado do agrupamento (visita direta, conta sem campanha...). */
    public const NONE = '(sem origem)';

    /** Colunas do funil, na ordem. */
    public const COLUMNS = ['visits' => 'Visitas', 'signups' => 'Cadastros iniciados', 'accounts' => 'Contas criadas', 'activated' => 'Ativação', 'completed' => '1º concluído', 'paying' => 'Pagamento', 'revenue' => 'Receita (R$)', 'mrr' => 'Receita mensal (R$)', 'spend' => 'Gasto (R$)', 'cpa' => 'Custo por conta (R$)', 'cac' => 'Custo por cliente (R$)'];

    public const SPEND_SETTING = 'marketing.spend';

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} primeiro e último dia do período, no fuso de exibição */
    public static function range(string $period): array
    {
        $today = CarbonImmutable::now(Dates::tz())->startOfDay();

        return match ($period) {
            '7d' => [$today->subDays(6), $today],
            '90d' => [$today->subDays(89), $today],
            '365d' => [$today->subDays(364), $today],
            'month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => [$today->subDays(29), $today],
        };
    }

    /**
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function funnel(CarbonImmutable $from, CarbonImmutable $to, string $dimension): array
    {
        $dimension = isset(self::DIMENSIONS[$dimension]) ? $dimension : 'source';
        $rows = [];
        $row = function (string $key) use (&$rows): void {
            $rows[$key] ??= ['key' => $key, 'visits' => 0, 'signups' => 0, 'accounts' => 0, 'activated' => 0, 'completed' => 0, 'paying' => 0, 'revenue_cents' => 0, 'mrr_cents' => 0];
        };

        // Visitas (entradas) e cadastros iniciados, somados por dia no site.
        $metrics = DB::table('site_metrics')->whereIn('kind', ['entry', 'signup'])->whereBetween('day', [$from->toDateString(), $to->toDateString()])->get();
        foreach ($metrics as $m) {
            $key = $this->metricKey($m, $dimension);
            $row($key);
            $rows[$key][$m->kind === 'entry' ? 'visits' : 'signups'] += (int) $m->count;
        }

        // Contas criadas pelo cadastro no período (fuso de exibição) e os marcos delas até hoje.
        $start = $from->timezone(Dates::tz())->startOfDay()->utc();
        $end = $to->timezone(Dates::tz())->endOfDay()->utc();
        $accounts = Account::withTrashed()->whereBetween('created_at', [$start, $end])->get(['id', 'settings', 'plan_id', 'created_at'])
            ->filter(fn (Account $a) => ! empty($a->settings['signup']['at']) && ! ConversionTracker::excluded($a));
        $ids = $accounts->pluck('id')->all();
        $events = MarketingEvent::whereIn('account_id', $ids)->get()->groupBy('account_id');
        $mrr = Subscription::whereIn('account_id', $ids)->whereIn('status', ['active', 'overdue'])->where('courtesy', false)->with('plan')->get()
            ->groupBy('account_id')->map(fn ($subs) => $subs->sum(fn (Subscription $s) => (int) round($s->effectiveValue() * 100 / ($s->plan?->cycle === 'yearly' ? 12 : 1))));
        foreach ($accounts as $account) {
            $key = in_array($dimension, ['segment', 'heard'], true)
                ? $this->aboutKey($account, $dimension)
                : $this->originKey(SignupOrigin::normalize($account->settings['signup']['origin'] ?? null), $dimension);
            $row($key);
            $mine = $events[$account->id] ?? collect();
            $rows[$key]['accounts']++;
            $rows[$key]['activated'] += $mine->contains('event', 'ativacao') ? 1 : 0;
            $rows[$key]['completed'] += $mine->contains('event', 'conclusao_1') ? 1 : 0;
            $rows[$key]['paying'] += $mine->contains('event', 'pagamento_1') ? 1 : 0;
            $rows[$key]['revenue_cents'] += (int) $mine->whereIn('event', ['pagamento_1', 'renovacao'])->sum('value_cents') - (int) $mine->where('event', 'estorno')->sum('value_cents');
            $rows[$key]['mrr_cents'] += (int) ($mrr[$account->id] ?? 0);
        }

        // Gasto com anúncios (só por fonte): os meses que tocam o período.
        $spend = $dimension === 'source' ? $this->spendBySource($from, $to) : [];
        foreach (array_keys($spend) as $source) {
            $row($source);
        }
        $out = [];
        foreach ($rows as $key => $r) {
            $out[] = $this->present($r, $spend[$key] ?? null);
        }
        usort($out, fn ($a, $b) => [$b['accounts'], $b['visits'], $a['key']] <=> [$a['accounts'], $a['visits'], $b['key']]);
        $totals = ['key' => 'Total'];
        foreach (['visits', 'signups', 'accounts', 'activated', 'completed', 'paying', 'revenue_cents', 'mrr_cents'] as $col) {
            $totals[$col] = array_sum(array_column($rows, $col));
        }

        return ['rows' => $out, 'totals' => $this->present($totals, $dimension === 'source' && $spend ? array_sum($spend) : null)];
    }

    /** Valores da linha em reais e os custos por conta e por cliente pagante. */
    protected function present(array $r, ?int $spendCents): array
    {
        return [
            'key' => $r['key'], 'visits' => $r['visits'], 'signups' => $r['signups'], 'accounts' => $r['accounts'], 'activated' => $r['activated'],
            'completed' => $r['completed'], 'paying' => $r['paying'], 'revenue' => round($r['revenue_cents'] / 100, 2), 'mrr' => round($r['mrr_cents'] / 100, 2),
            'spend' => $spendCents !== null ? round($spendCents / 100, 2) : null,
            'cpa' => $spendCents !== null && $r['accounts'] > 0 ? round($spendCents / 100 / $r['accounts'], 2) : null,
            'cac' => $spendCents !== null && $r['paying'] > 0 ? round($spendCents / 100 / $r['paying'], 2) : null,
        ];
    }

    /** O valor da dimensão numa soma do site. */
    protected function metricKey(object $m, string $dimension): string
    {
        $value = match ($dimension) {
            'source' => $m->source,
            'medium' => $m->medium,
            'campaign' => $m->campaign,
            'lp' => $m->host !== '' ? $m->host.($m->path !== '/' ? $m->path : '') : '',
            'referrer' => $m->referrer,
            'click' => $m->click,
            default => '',
        };

        return $value !== '' ? (string) $value : self::NONE;
    }

    /** A resposta do "Conte sobre você" (o rótulo; "Outro: …" com o texto digitado). */
    protected function aboutKey(Account $account, string $dimension): string
    {
        $about = AccountProfile::of($account);
        if (! $about || ($dimension === 'heard' && ! $about['heard'])) {
            return self::NONE;
        }
        [$value, $other, $labels] = $dimension === 'segment' ? [$about['segment'], $about['segment_other'], AccountProfile::SEGMENTS] : [$about['heard'], $about['heard_other'], AccountProfile::HEARD];

        return $value === 'outro' && $other ? 'Outro: '.$other : ($labels[$value] ?? self::NONE);
    }

    /** O valor da dimensão na origem guardada da conta. */
    protected function originKey(?array $origin, string $dimension): string
    {
        $value = match ($dimension) {
            'source', 'medium', 'campaign' => $origin['utm'][$dimension] ?? null,
            'lp' => $origin['lp'] ?? null,
            'referrer' => $origin['src'] ?? (isset($origin['ref']) ? explode('/', $origin['ref'])[0] : null),
            'click' => SignupOrigin::clickPlatform($origin),
            'partner' => $origin['partner'] ?? null,
            default => null,
        };

        return $value ? (string) $value : self::NONE;
    }

    /**
     * Gasto digitado em Superadmin › Origem: {"aaaa-mm": {"fonte": centavos}}.
     *
     * @return array<string, array<string, int>>
     */
    public static function spend(): array
    {
        $data = json_decode((string) Setting::get(self::SPEND_SETTING, '{}'), true);
        $clean = [];
        foreach (is_array($data) ? $data : [] as $month => $sources) {
            if (! is_string($month) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || ! is_array($sources)) {
                continue;
            }
            foreach ($sources as $source => $cents) {
                if (is_string($source) && SignupOrigin::clean($source) !== null && is_numeric($cents) && $cents >= 0) {
                    $clean[$month][$source] = (int) $cents;
                }
            }
        }
        krsort($clean);

        return $clean;
    }

    /** Grava (ou apaga, com valor zero) o gasto de uma fonte num mês. */
    public static function saveSpend(string $month, string $source, int $cents): void
    {
        $data = self::spend();
        if ($cents > 0) {
            $data[$month][$source] = $cents;
        } else {
            unset($data[$month][$source]);
            if (empty($data[$month])) {
                unset($data[$month]);
            }
        }
        Setting::put(self::SPEND_SETTING, json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, int> centavos por fonte nos meses que tocam o período */
    protected function spendBySource(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];
        foreach (self::spend() as $month => $sources) {
            $first = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', Dates::tz())->startOfDay();
            if ($first->endOfMonth()->lt($from) || $first->gt($to)) {
                continue;
            }
            foreach ($sources as $source => $cents) {
                $out[$source] = ($out[$source] ?? 0) + $cents;
            }
        }

        return $out;
    }

    /**
     * Cadastros não concluídos dos últimos 7 dias (os dados somem do banco em 7 dias): quando, o e-mail mascarado, até
     * onde a pessoa foi e a origem.
     *
     * @return list<array<string, mixed>>
     */
    public function unfinished(): array
    {
        return Signup::whereNull('completed_at')->where('created_at', '>=', now()->subDays(7))->latest()->limit(100)->get()
            ->map(fn (Signup $s) => [
                'id' => $s->id,
                'created_at' => $s->created_at?->toIso8601String(),
                'email' => self::maskEmail((string) $s->email),
                'name' => $s->first_name ? trim($s->first_name.' '.mb_substr((string) $s->last_name, 0, 1)).($s->last_name ? '.' : '') : null,
                'step' => $s->phone ? 'Código do celular' : ($s->first_name ? 'Dados' : 'E-mail'),
                'origin' => SignupOrigin::label($s->origin),
            ])->values()->all();
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'***@'.$domain;
    }
}
