<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\Coupons;
use App\Support\Dates;
use Carbon\CarbonInterface;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Superadmin › Planos › Cupons (mesma permissão de Planos): cupons de desconto da contratação online. Código e desconto
 * não mudam depois de criar; excluir vai para a lixeira (com Desfazer) e nunca altera quem já assina. Regras de uso em
 * App\Services\Billing\Coupons.
 */
class CouponController extends Controller
{
    public function index(Request $request): Response
    {
        $view = in_array($request->input('view'), ['active', 'inactive', 'deleted'], true) ? $request->input('view') : 'all';
        $q = Coupon::withCount('redemptions')->withCount(['subscriptions as held_count' => fn ($s) => $s->where('status', 'pending')->where('created_at', '>=', now()->subDays(Coupons::HOLD_DAYS))]);
        match ($view) {
            'deleted' => $q->onlyTrashed(),
            'active' => $q->where('active', true),
            'inactive' => $q->where('active', false),
            default => null,
        };
        $plans = $this->planOptions();
        $names = $plans->pluck('name', 'id');

        return Inertia::render('Superadmin/Coupons/Index', [
            'coupons' => $q->latest('id')->get()->map(fn (Coupon $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'discount_pct' => $c->discount_pct,
                'description' => $c->description,
                'starts_at' => $c->starts_at?->toIso8601String(),
                'ends_at' => $c->ends_at?->toIso8601String(),
                // Para os campos data e hora da gaveta (fuso de exibição).
                'starts_at_local' => self::local($c->starts_at),
                'ends_at_local' => self::local($c->ends_at),
                'max_redemptions' => $c->max_redemptions,
                'plan_ids' => array_values(array_map('intval', $c->plan_ids ?? [])),
                'plan_names' => collect($c->plan_ids ?? [])->map(fn ($id) => $names[(int) $id] ?? null)->filter()->values(),
                'cycles' => array_values($c->cycles ?? []),
                'assistant' => $c->assistant,
                'active' => $c->active,
                'used' => (int) $c->redemptions_count,
                'held' => (int) $c->held_count,
                'status' => $c->status((int) $c->redemptions_count),
                'deleted' => (bool) $c->deleted_at,
            ]),
            'plans' => $plans->values(),
            'view' => $view,
            'counts' => [
                'all' => Coupon::count(),
                'active' => Coupon::where('active', true)->count(),
                'inactive' => Coupon::where('active', false)->count(),
                'deleted' => Coupon::onlyTrashed()->count(),
            ],
            'maxPct' => Coupons::MAX_PCT,
            'minCharge' => Coupons::MIN_CHARGE,
        ]);
    }

    /**
     * Gaveta "Usos" do cupom: as contas que usaram (pagamento confirmado) e os pedidos aguardando pagamento que seguram uma
     * vaga do limite, com o link para a conta.
     */
    public function redemptions(Request $request, Coupon $coupon): JsonResponse
    {
        $canAccounts = feature('superadmin.accounts', $request->user());
        $link = fn (?int $id) => $id && $canAccounts ? route('superadmin.accounts.show', $id) : null;

        return response()->json([
            'used' => $coupon->redemptions()->with(['account:id,name', 'plan:id,name,cycle'])->latest('redeemed_at')->limit(200)->get()->map(fn (CouponRedemption $r) => [
                'id' => $r->id, 'account' => $r->account?->name ?? 'Conta #'.$r->account_id, 'url' => $link($r->account_id),
                'plan' => $r->plan?->name, 'discount' => (float) $r->discount, 'value' => (float) $r->value, 'at' => $r->redeemed_at?->toIso8601String(),
            ]),
            'held' => $coupon->subscriptions()->where('status', 'pending')->where('created_at', '>=', now()->subDays(Coupons::HOLD_DAYS))->with(['account:id,name', 'plan:id,name'])->latest()->limit(100)->get()->map(fn (Subscription $s) => [
                'id' => $s->id, 'account' => $s->account?->name ?? 'Conta #'.$s->account_id, 'url' => $link($s->account_id),
                'plan' => $s->plan?->name, 'at' => $s->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Planos que o cupom pode marcar: os pagos (sem o Interno e sem plano gratuito, que não tem desconto), um item por
     * plano base (o mensal leva junto o anual ligado a ele), com os preços de cada ciclo já com o desconto do plano.
     *
     * @return Collection<int, array{id: int, name: string, active: bool, prices: array<string, float>}>
     */
    protected function planOptions(): Collection
    {
        $paid = Plan::where('price', '>', 0)->where('name', '<>', PlanCatalogSeeder::PROTECTED)->orderBy('sort_order')->orderBy('price')->get();
        $byId = $paid->keyBy('id');

        return $paid->groupBy(fn (Plan $p) => $byId->has(Coupon::basePlanId($p)) ? Coupon::basePlanId($p) : $p->id)
            ->map(function (Collection $group, int $id) use ($byId) {
                $base = $byId[$id];

                return [
                    'id' => $id,
                    'name' => $base->name,
                    'active' => $group->contains(fn (Plan $p) => $p->active),
                    'prices' => $group->mapWithKeys(fn (Plan $p) => [$p->cycle => $p->effectivePrice()])->all(),
                ];
            });
    }

    protected static function local(?CarbonInterface $at): ?string
    {
        return $at ? Dates::local($at)->format('Y-m-d\TH:i') : null;
    }

    /** Campos validados e prontos para gravar; na edição, código e desconto ficam de fora (não mudam). */
    protected function validated(Request $request, ?Coupon $coupon = null): array
    {
        if (! $coupon) {
            $request->merge(['code' => Coupon::normalize($request->input('code'))]);
        }
        $planIds = $this->planOptions()->keys()->all();
        $rules = [
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'starts_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:i'],
            'max_redemptions' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'plan_ids' => ['sometimes', 'nullable', 'array'],
            'plan_ids.*' => ['integer', Rule::in($planIds)],
            'cycles' => ['sometimes', 'nullable', 'array'],
            'cycles.*' => [Rule::in(array_keys(Coupon::CYCLES))],
            'assistant' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ];
        if (! $coupon) {
            $rules += [
                'code' => ['required', 'string', 'regex:'.Coupon::CODE_PATTERN, Rule::unique('coupons', 'code')],
                'discount_pct' => ['required', 'integer', 'min:1', 'max:'.Coupons::MAX_PCT],
            ];
        }
        $data = $request->validate($rules, [
            'code.regex' => 'Use de 3 a 30 letras, números, hífen ou sublinhado, sem espaços.',
            'code.unique' => 'Já existe um cupom com este código (confira também a lixeira).',
            'plan_ids.*.in' => 'Escolha planos pagos da lista.',
        ], ['code' => 'código', 'discount_pct' => 'desconto', 'description' => 'descrição', 'starts_at' => 'válido a partir de', 'ends_at' => 'válido até', 'max_redemptions' => 'limite de usos', 'plan_ids' => 'planos', 'cycles' => 'ciclos']);

        foreach (['starts_at', 'ends_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $data[$field] ? Carbon::createFromFormat('Y-m-d\TH:i', $data[$field], Dates::tz())->seconds($field === 'ends_at' ? 59 : 0)->utc() : null;
            }
        }
        foreach (['plan_ids', 'cycles'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = array_values(array_unique($data[$field] ?? [])) ?: null;
            }
        }
        $starts = array_key_exists('starts_at', $data) ? $data['starts_at'] : $coupon?->starts_at;
        $ends = array_key_exists('ends_at', $data) ? $data['ends_at'] : $coupon?->ends_at;
        if ($starts && $ends && $ends->lte($starts)) {
            throw ValidationException::withMessages(['ends_at' => 'O fim da validade precisa ser depois do início.']);
        }
        // Planos e ciclos marcados precisam combinar com algum plano (ex.: só o anual de um plano que não tem anual).
        if (! $coupon || array_key_exists('plan_ids', $data) || array_key_exists('cycles', $data)) {
            $probe = new Coupon([
                'plan_ids' => array_key_exists('plan_ids', $data) ? $data['plan_ids'] : $coupon?->plan_ids,
                'cycles' => array_key_exists('cycles', $data) ? $data['cycles'] : $coupon?->cycles,
            ]);
            $matches = Plan::where('price', '>', 0)->where('name', '<>', PlanCatalogSeeder::PROTECTED)->get()
                ->contains(fn (Plan $p) => $probe->coversPlan($p) && $probe->coversCycle($p->cycle));
            if (! $matches) {
                throw ValidationException::withMessages(['cycles' => 'Nenhum plano combina com os planos e ciclos marcados.']);
            }
        }

        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $coupon = Coupon::create($data + ['active' => true, 'assistant' => false, 'created_by' => $request->user()->id]);

        return back()->with('success', 'Cupom '.$coupon->code.' criado.');
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $coupon->update($this->validated($request, $coupon));

        return back()->with('success', 'Cupom '.$coupon->code.' atualizado.');
    }

    /** Lixeira (com Desfazer): o código fica reservado e quem já assina com ele continua com o desconto. */
    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('success', 'Cupom '.$coupon->code.' excluído.')->with('undo', ['url' => route('superadmin.coupons.restore', $coupon->id), 'label' => 'Desfazer']);
    }

    public function restore(Coupon $coupon): RedirectResponse
    {
        $coupon->restore();

        return back()->with('success', 'Cupom '.$coupon->code.' restaurado.');
    }
}
