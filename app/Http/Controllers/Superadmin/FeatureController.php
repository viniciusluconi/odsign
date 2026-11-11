<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Services\FeatureManager;
use App\Services\Review\AppModuleReviewCatalog;
use App\Services\Review\ModuleReviewService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeatureController extends Controller
{
    public function index(Request $request, FeatureManager $fm): Response
    {
        $fm->sync();
        $counts = FeatureOverride::selectRaw('feature_key, scope, count(*) as c')->groupBy('feature_key', 'scope')->get()->groupBy('feature_key');

        return Inertia::render('Superadmin/Features', [
            'features' => Feature::orderBy('area')->orderBy('name')->get()->map(fn (Feature $f) => [
                'key' => $f->key, 'name' => $f->name, 'area' => $f->area, 'enabled' => $f->default_enabled,
                'overrides' => ($counts[$f->key] ?? collect())->pluck('c', 'scope'),
            ]),
            'tab' => $request->input('tab', 'app'),
            // Revisão de módulo pela IA: só para quem tem o módulo Sistema (altera o código local).
            'reviews' => fn () => feature('superadmin.system', $request->user()) ? [
                'modules' => app(ModuleReviewService::class)->overview(),
                // Módulos do app sem chave de funcionalidade (aba Outros módulos): só revisão, sem liga/desliga.
                'others' => AppModuleReviewCatalog::list(),
                'blockers' => app(ModuleReviewService::class)->blockers(),
            ] : null,
        ]);
    }

    public function update(Request $request, FeatureManager $fm)
    {
        $data = $request->validate([
            'key' => ['required', 'exists:features,key'],
            'enabled' => ['nullable', 'boolean'],
            'scope' => ['nullable', 'in:global,user'],
            'user_id' => ['nullable', 'required_if:scope,user', 'exists:users,id'],
            'value' => ['nullable', 'in:on,off,inherit'],
        ]);
        if (($data['scope'] ?? 'global') === 'user') {
            if ($data['value'] === 'inherit') {
                FeatureOverride::where(['feature_key' => $data['key'], 'scope' => 'user', 'scope_id' => $data['user_id']])->delete();
            } else {
                FeatureOverride::updateOrCreate(['feature_key' => $data['key'], 'scope' => 'user', 'scope_id' => $data['user_id']], ['enabled' => $data['value'] === 'on']);
            }
        } else {
            Feature::where('key', $data['key'])->update(['default_enabled' => (bool) $data['enabled']]);
            ActivityLog::record('feature_toggled', null, ['key' => $data['key'], 'enabled' => (bool) $data['enabled']], $data['key']);
        }
        $fm->flush();

        return back()->with('success', 'Funcionalidade atualizada.');
    }
}
