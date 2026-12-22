<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Services\FeatureManager;
use App\Services\SignupService;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
                'features' => ($overrides[$p->id] ?? collect())->pluck('enabled', 'feature_key')->reject(fn ($on, $key) => FeatureManager::isBase((string) $key)),
                'monthly' => round($monthly($p), 2),
                // Preço com o desconto do plano (o que a contratação online cobra).
                'effective' => $p->effectivePrice(),
                // Plano gratuito de entrada: por quantos dias ele vale para a conta (null nos pagos e no Interno).
                'free_days' => $p->freeLimited() ? $p->freeDays() : null,
            ]),
            // base: em todos os planos (FeatureManager::BASE), sem ajuste por plano.
            'featureRows' => Feature::where('area', 'app')->orderBy('name')->get(['key', 'name', 'default_enabled'])
                ->map(fn (Feature $f) => $f->only(['key', 'name', 'default_enabled']) + ['base' => FeatureManager::isBase($f->key)]),
            // Para ligar o anual ao mensal ("Mesmo plano no ciclo mensal").
            'monthlyPlans' => Plan::where('cycle', 'monthly')->orderBy('sort_order')->orderBy('price')->get(['id', 'name', 'price']),
            'siteUrl' => filled(config('site.domain')) ? 'https://'.config('site.domain').'/planos' : null,
            // Plano das novas contas do cadastro público (Experimente grátis): o escolhido ou o gratuito à venda.
            'signup' => [
                'plan_id' => ($id = Setting::get('signup.plan_id')) ? (int) $id : null,
                'default_plan' => app(SignupService::class)->plan()?->name,
                'plans' => Plan::where('active', true)->orderBy('price')->orderBy('name')->get(['id', 'name', 'price', 'cycle']),
            ],
            'view' => $view,
            'counts' => [
                'all' => $live->count(),
                'active' => $live->where('active', true)->count(),
                'inactive' => $live->where('active', false)->count(),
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

    /**
     * Plano das novas contas do cadastro público (antes em Configurações gerais, que exige o módulo Sistema): só planos à
     * venda; vazio volta ao padrão (o gratuito à venda). Vai para o log.
     */
    public function signupPlan(Request $request): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where('active', true)]], [], ['plan_id' => 'plano do cadastro']);
        $id = $data['plan_id'] ?? null;
        Setting::put('signup.plan_id', $id ? (string) $id : null);
        $name = app(SignupService::class)->plan()?->name;
        ActivityLog::record('signup_plan_changed', $id ? Plan::find($id) : null, ['plan_id' => $id], $id ? null : 'padrão: '.($name ?? 'sem plano gratuito à venda'));

        return back()->with('success', 'As novas contas do cadastro começam no plano '.($name ?? 'padrão').'.');
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            // Desconto em % sobre o preço e dias de teste grátis (opcionais: "Tirar de venda" não manda e não apaga).
            'discount_pct' => ['sometimes', 'integer', 'min:0', 'max:99'],
            'trial_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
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
        ], [], ['benefits.*' => 'destaque', 'monthly_plan_id' => 'plano mensal correspondente', 'cta_label' => 'texto do botão', 'badge' => 'selo', 'discount_pct' => 'desconto', 'trial_days' => 'teste grátis']);
    }

    /**
     * Plano gratuito não tem desconto. Nele, os dias são a duração (o plano de entrada do cadastro vale esses dias, uma vez
     * por conta): de 1 a 365. O Interno, da operação, fica de fora.
     */
    protected function pricingFields(array $data, ?Plan $plan = null): array
    {
        $name = $data['name'] ?? $plan?->name;
        if ((float) ($data['price'] ?? $plan?->price ?? 0) <= 0) {
            $errors = array_filter([
                'discount_pct' => (int) ($data['discount_pct'] ?? 0) > 0 ? 'Plano gratuito não tem desconto.' : null,
                'trial_days' => array_key_exists('trial_days', $data) && (int) $data['trial_days'] < 1 && $name !== PlanCatalogSeeder::PROTECTED
                    ? 'Informe por quantos dias o plano gratuito vale (de 1 a 365).' : null,
            ]);
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }

        return $data;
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
        // As de base valem em todos os planos: nenhum ajuste por plano (e some o que tiver ficado gravado).
        FeatureOverride::where(['scope' => 'plan', 'scope_id' => $plan->id])->whereIn('feature_key', FeatureManager::BASE)->delete();
        foreach ($features as $key => $value) {
            if (FeatureManager::isBase((string) $key)) {
                continue;
            }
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
        $data = $this->pricingFields($this->siteFields($this->validated($request)));
        $plan = Plan::create(collect($data)->except('features')->all());
        $this->syncFeatures($plan, $data['features'] ?? [], $fm);

        return back()->with('success', 'Plano criado.');
    }

    public function update(Request $request, Plan $plan, FeatureManager $fm)
    {
        $data = $this->pricingFields($this->siteFields($this->validated($request), $plan), $plan);
        $plan->update(collect($data)->except('features')->all());
        $this->syncFeatures($plan, $data['features'] ?? [], $fm);

        return back()->with('success', 'Plano atualizado.');
    }

    /**
     * Exclusão definitiva. O Interno nunca sai; plano com contas ou assinaturas em vigor também não (desative-o ou mude
     * as contas de plano antes), nem o plano das novas contas do cadastro.
     */
    public function destroy(Plan $plan)
    {
        abort_if($plan->name === PlanCatalogSeeder::PROTECTED, 422, 'O plano Interno não pode ser excluído.');
        $accounts = $plan->accounts()->count();
        if ($accounts || Subscription::where('plan_id', $plan->id)->whereIn('status', ['active', 'pending', 'overdue', 'trial'])->exists()) {
            return back()->with('error', $accounts
                ? "O plano {$plan->name} está em {$accounts} conta(s): mude as contas de plano ou desative o plano."
                : "O plano {$plan->name} tem assinaturas em vigor: desative o plano em vez de excluí-lo.");
        }
        if ((int) Setting::get('signup.plan_id') === $plan->id) {
            return back()->with('error', "O plano {$plan->name} é o das novas contas do cadastro: escolha outro antes de excluí-lo.");
        }
        $plan->delete();

        return back()->with('success', "Plano {$plan->name} excluído.");
    }
}
