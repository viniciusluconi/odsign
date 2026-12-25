<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Jobs\AnnounceUsagePrices;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\ShortUrlRecord;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Services\Billing\UsageBilling;
use App\Services\Links\ShortUrls;
use App\Support\Dates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Superadmin › Planos › Pague pelo uso (mesma permissão de Planos): os preços por faixa, os envelopes grátis, o excedente e os links curtos, sempre a
 * partir de um dia 1º. Com clientes usando, a tabela em vigor não muda, e a que encarece precisa de NOTICE_DAYS dias de aviso.
 */
class UsagePriceController extends Controller
{
    /** Aviso de aumento de preço prometido nos Termos de uso (5.3). */
    public const NOTICE_DAYS = 30;

    public const MAX_TIERS = 6;

    public function index(): Response
    {
        $inUse = $this->inUse();
        $current = UsagePrice::forMonth(self::thisMonth());

        return Inertia::render('Superadmin/Plans/Usage', [
            'prices' => UsagePrice::query()->orderByDesc('starts_on')->get()->map(fn (UsagePrice $p) => [
                'id' => $p->id,
                'starts_on' => $p->starts_on->toDateString(),
                'free_envelopes' => $p->free_envelopes,
                'free_months' => $p->free_months,
                'tiers' => array_map(fn (array $t) => ['up_to' => $t['up_to'], 'price' => (float) $t['price']], $p->tiers),
                'overage_price' => (float) $p->overage_price,
                'minimum' => (float) $p->minimum,
                'link_price' => (float) $p->link_price,
                'custom_link_price' => (float) $p->custom_link_price,
                'status' => $p->is($current) ? 'current' : ($p->started() ? 'past' : 'scheduled'),
                'editable' => ! $p->started() || ($p->is($current) && ! $inUse),
                'examples' => array_map(fn (int $n) => ['envelopes' => $n, 'total' => $p->usage($n, 0)['amount']], [10, 30, 50, 100]),
            ]),
            'inUse' => $inUse,
            'firstMonth' => $inUse ? self::nextMonth() : self::thisMonth(),
            'noticeDays' => self::NOTICE_DAYS,
            'maxTiers' => self::MAX_TIERS,
            'newAccountCap' => (int) Setting::get('usage.new_account_cap', UsageBilling::NEW_ACCOUNT_CAP),
            'newAccountLinkCap' => (int) Setting::get('usage.new_account_link_cap', ShortUrls::NEW_ACCOUNT_CAP),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $price = new UsagePrice($this->validated($request));
        $price->save();

        return $this->saved($price);
    }

    public function update(Request $request, UsagePrice $price): RedirectResponse
    {
        if ($refusal = $this->refusal($price)) {
            return back()->with('error', $refusal);
        }
        $price->update($this->validated($request, $price));

        return $this->saved($price);
    }

    /** Tetos por mês até a primeira fatura paga: de envelopes, no Pague pelo uso e no excedente (UsageBilling::cap), e de links curtos (ShortUrls). */
    public function cap(Request $request): RedirectResponse
    {
        $limit = ['required', 'integer', 'min:1', 'max:'.Plan::MAX_LIMIT];
        $data = $request->validate(['cap' => $limit, 'link_cap' => ['sometimes', ...$limit]], [], ['cap' => 'limite de envelopes', 'link_cap' => 'limite de links curtos']);
        Setting::logged('Planos › Pague pelo uso', function () use ($data) {
            Setting::put('usage.new_account_cap', (int) $data['cap']);
            if (isset($data['link_cap'])) {
                Setting::put('usage.new_account_link_cap', (int) $data['link_cap']);
            }
        });

        return back()->with('success', 'Limite das contas novas salvo.');
    }

    /** Aumento com clientes usando: os administradores recebem o aviso agora, pela fila. */
    protected function saved(UsagePrice $price): RedirectResponse
    {
        $notice = ! $price->started() && $this->inUse() && ($before = $price->previous()) && $price->dearerThan($before);
        if ($notice) {
            AnnounceUsagePrices::dispatch($price->id);
        }

        return back()->with('success', 'Preços salvos: valem a partir de '.Dates::date($price->starts_on->toDateString()).'.'.($notice ? ' Os administradores das contas que usam recebem o aviso do aumento.' : ''));
    }

    public function destroy(UsagePrice $price): RedirectResponse
    {
        if ($price->started()) {
            return back()->with('error', 'Esta tabela já começou a valer e não pode ser excluída.');
        }
        $price->delete();

        return back()->with('success', 'Tabela de preços excluída.');
    }

    protected function refusal(UsagePrice $price): ?string
    {
        return match (true) {
            ! $price->started() => null,
            ! $price->is(UsagePrice::forMonth(self::thisMonth())) => 'Esta tabela já deixou de valer e não muda mais.',
            $this->inUse() => 'Há clientes usando estes preços: crie uma tabela nova, a partir do mês que vem.',
            default => null,
        };
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?UsagePrice $price = null): array
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'free_envelopes' => ['required', 'integer', 'min:0', 'max:1000'],
            'free_months' => ['required', 'integer', 'min:0', 'max:120'],
            'overage_price' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999'],
            'minimum' => ['required', 'decimal:0,2', 'min:5', 'max:9999'],
            'link_price' => ['sometimes', 'required', 'decimal:0,2', 'min:0.01', 'max:9999'],
            'custom_link_price' => ['sometimes', 'required', 'decimal:0,2', 'min:0.01', 'max:9999'],
            'tiers' => ['required', 'array', 'min:1', 'max:'.self::MAX_TIERS],
            'tiers.*.up_to' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'tiers.*.price' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999'],
        ], ['minimum.min' => 'O Asaas não cobra menos de R$ 5,00 no cartão.'], [
            'starts_on' => 'início', 'free_envelopes' => 'envelopes grátis', 'free_months' => 'meses grátis', 'overage_price' => 'preço do excedente', 'minimum' => 'valor mínimo',
            'link_price' => 'preço do link curto', 'custom_link_price' => 'preço do final personalizado',
            'tiers' => 'faixas', 'tiers.*.up_to' => 'fim da faixa', 'tiers.*.price' => 'preço da faixa',
        ]);
        $last = 0;
        $end = array_key_last($data['tiers']);
        foreach ($data['tiers'] as $i => $tier) {
            $upTo = $tier['up_to'] ?? null;
            if ($i === $end ? $upTo !== null : ($upTo === null || $upTo <= $last)) {
                throw ValidationException::withMessages(["tiers.{$i}.up_to" => $i === $end ? 'A última faixa não tem fim.' : 'Cada faixa termina depois da anterior.']);
            }
            $last = $upTo;
        }
        $data['tiers'] = array_map(fn (array $t) => ['up_to' => $t['up_to'] ?? null, 'price' => number_format((float) $t['price'], 2, '.', '')], array_values($data['tiers']));

        $starts = Carbon::parse($data['starts_on']);
        $inUse = $this->inUse();
        $message = match (true) {
            $starts->day !== 1 => 'Os preços mudam sempre num dia 1º.',
            $starts->toDateString() < ($inUse ? self::nextMonth() : self::thisMonth()) => $inUse ? 'Com clientes usando, a tabela nova vale a partir do mês que vem.' : 'Escolha este mês ou um dos próximos.',
            UsagePrice::query()->whereDate('starts_on', $starts)->when($price, fn ($q) => $q->whereKeyNot($price->id))->exists() => 'Já existe uma tabela a partir desta data.',
            default => null,
        };
        if ($message) {
            throw ValidationException::withMessages(['starts_on' => $message]);
        }
        $before = (new UsagePrice($data))->previous($price?->id);
        $notice = Carbon::parse(Dates::today())->addDays(self::NOTICE_DAYS);
        if ($inUse && $before && $starts->lt($notice) && (new UsagePrice($data))->dearerThan($before)) {
            throw ValidationException::withMessages(['starts_on' => 'Aumento de preço pede aviso de '.self::NOTICE_DAYS.' dias aos clientes: escolha um início a partir de '.$notice->format('d/m/Y').'.']);
        }

        return $data;
    }

    /** Alguma conta está no Pague pelo uso ou já teve envelope ou link curto cobrado por estes preços. */
    protected function inUse(): bool
    {
        return UsageRecord::query()->exists() || ShortUrlRecord::where('charged', true)->exists() || Account::query()->whereHas('plan', fn ($q) => $q->where('usage_based', true))->exists();
    }

    protected static function thisMonth(): string
    {
        return substr(Dates::today(), 0, 7).'-01';
    }

    protected static function nextMonth(): string
    {
        return Carbon::parse(self::thisMonth())->addMonth()->toDateString();
    }
}
