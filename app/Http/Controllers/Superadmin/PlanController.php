<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Services\FeatureManager;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index(Request $request): Response
    {
        $view = $request->input('view', 'all');
        $q = Plan::withCount('accounts');
        match ($view) {
            'deleted' => $q->onlyTrashed(),
            'active' => $q->where('active', true),
            'inactive' => $q->where('active', false),
            default => null,
        };
        $overrides = FeatureOverride::where('scope', 'plan')->get()->groupBy('scope_id');
        $live = Plan::withCount('accounts')->get();
        $monthly = fn (Plan $p) => $p->cycle === 'yearly' ? (float) $p->price / 12 : (float) $p->price;
        $paying = $live->sum('accounts_count');
        $forecast = $live->sum(fn (Plan $p) => $monthly($p) * $p->accounts_count);

        return Inertia::render('Superadmin/Plans/Index', [
            'plans' => $q->orderBy('sort_order')->orderBy('price')->get()->map(fn (Plan $p) => $p->toArray() + [
                'features' => ($overrides[$p->id] ?? collect())->pluck('enabled', 'feature_key'),
                'monthly' => round($monthly($p), 2),
                'deleted' => (bool) $p->deleted_at,
            ]),
            'features' => Feature::where('area', 'app')->orderBy('name')->get(['key', 'name', 'default_enabled']),
            // Para ligar o anual ao mensal ("Mesmo plano no ciclo mensal").
            'monthlyPlans' => Plan::where('cycle', 'monthly')->orderBy('sort_order')->orderBy('price')->get(['id', 'name', 'price']),
            'siteUrl' => config('site.enabled') ? 'https://'.config('site.domain').'/planos' : null,
            'view' => $view,
            'counts' => [
                'all' => $live->count(),
                'active' => $live->where('active', true)->count(),
                'inactive' => $live->where('active', false)->count(),
                'deleted' => Plan::onlyTrashed()->count(),
            ],
            'kpis' => [
                'active' => $live->where('active', true)->count(),
                'accounts' => $paying,
                'without_plan' => Account::whereNull('plan_id')->count(),
                'forecast' => round($forecast, 2),
                'ticket' => $paying ? round($forecast / $paying, 2) : 0,
            ],
        ]);
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            'cycle' => ['required', 'in:monthly,yearly'],
            'max_users' => ['nullable', 'integer', 'min:0'],
            'max_envelopes_month' => ['nullable', 'integer', 'min:0'],
            'max_whatsapp_month' => ['nullable', 'integer', 'min:0'],
            'max_sms_month' => ['nullable', 'integer', 'min:0'],
            'active' => ['boolean'],
            'features' => ['nullable', 'array'],
            // Site e contratação (opcionais: quem não manda, como "Tirar de venda", não apaga os textos).
            'is_public' => ['sometimes', 'boolean'],
            'purchasable' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65000'],
            'badge' => ['sometimes', 'nullable', 'string', 'max:40'],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'benefits' => ['sometimes', 'nullable', 'array', 'max:8'],
            'benefits.*' => ['nullable', 'string', 'max:120'],
            'cta_label' => ['sometimes', 'nullable', 'string', 'max:40'],
            'monthly_plan_id' => ['sometimes', 'nullable', 'integer', 'exists:plans,id'],
        ], [], ['benefits.*' => 'destaque', 'monthly_plan_id' => 'plano mensal correspondente', 'cta_label' => 'texto do botão', 'badge' => 'selo']);
    }

    /** Normaliza os campos do site: destaques sem linhas vazias e o vínculo mensal só em plano anual. */
    protected function siteFields(array $data, ?Plan $plan = null): array
    {
        if (array_key_exists('benefits', $data)) {
            $data['benefits'] = array_values(array_filter(array_map(fn ($b) => trim((string) $b), $data['benefits'] ?? []), 'strlen')) ?: null;
        }
        if (($data['cycle'] ?? $plan?->cycle) !== 'yearly') {
            $data['monthly_plan_id'] = null;
        } elseif (! empty($data['monthly_plan_id']) && ((int) $data['monthly_plan_id'] === $plan?->id || Plan::whereKey($data['monthly_plan_id'])->value('cycle') !== 'monthly')) {
            throw ValidationException::withMessages(['monthly_plan_id' => 'Escolha um plano mensal.']);
        }

        return $data;
    }

    protected function syncFeatures(Plan $plan, array $features, FeatureManager $fm): void
    {
        foreach ($features as $key => $value) {
            if ($value === null || $value === 'inherit') {
                FeatureOverride::where(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $plan->id])->delete();
            } else {
                FeatureOverride::updateOrCreate(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $plan->id], ['enabled' => filter_var($value, FILTER_VALIDATE_BOOLEAN)]);
            }
        }
        $fm->flush();
    }

    public function store(Request $request, FeatureManager $fm)
    {
        $data = $this->siteFields($this->validated($request));
        $plan = Plan::create(collect($data)->except('features')->all());
        $this->syncFeatures($plan, $data['features'] ?? [], $fm);

        return back()->with('success', 'Plano criado.');
    }

    public function update(Request $request, Plan $plan, FeatureManager $fm)
    {
        $data = $this->siteFields($this->validated($request), $plan);
        $plan->update(collect($data)->except('features')->all());
        $this->syncFeatures($plan, $data['features'] ?? [], $fm);

        return back()->with('success', 'Plano atualizado.');
    }

    public function destroy(Plan $plan)
    {
        $plan->delete();

        return back()->with('success', 'Plano excluído.')->with('undo', ['url' => route('superadmin.plans.restore', $plan->id), 'label' => 'Desfazer']);
    }

    public function restore(Plan $plan)
    {
        $plan->restore();

        return back()->with('success', 'Plano restaurado.');
    }
}
