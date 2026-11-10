<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Services\FeatureManager;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index(Request $request): Response
    {
        $q = Plan::withCount('accounts');
        if ($request->input('view') === 'deleted') {
            $q->onlyTrashed();
        }
        $overrides = FeatureOverride::where('scope', 'plan')->get()->groupBy('scope_id');

        return Inertia::render('Superadmin/Plans/Index', [
            'plans' => $q->orderBy('price')->get()->map(fn (Plan $p) => $p->toArray() + [
                'features' => ($overrides[$p->id] ?? collect())->pluck('enabled', 'feature_key'),
                'deleted' => (bool) $p->deleted_at,
            ]),
            'features' => Feature::where('area', 'app')->orderBy('name')->get(['key', 'name', 'default_enabled']),
            'view' => $request->input('view', 'all'),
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
            'max_storage_mb' => ['nullable', 'integer', 'min:0'],
            'active' => ['boolean'],
            'features' => ['nullable', 'array'],
        ]);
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
        $data = $this->validated($request);
        $plan = Plan::create(collect($data)->except('features')->all());
        $this->syncFeatures($plan, $data['features'] ?? [], $fm);

        return back()->with('success', 'Plano criado.');
    }

    public function update(Request $request, Plan $plan, FeatureManager $fm)
    {
        $data = $this->validated($request);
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
