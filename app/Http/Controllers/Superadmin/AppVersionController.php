<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\Mobile\AppVersions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Superadmin › Configurações › Apps do celular (Fase 4, docs/integracoes/firebase-auth.md): a versão mínima de cada
 * plataforma (vazia: sem exigência) e as versões em uso. Uma versão mínima que ninguém em uso ainda tem é recusada, para
 * não tirar todos do app por engano.
 */
class AppVersionController extends Controller
{
    public function show(AppVersions $versions): Response
    {
        return Inertia::render('Superadmin/Settings/Apps', [
            'minimum' => collect(AppVersions::PLATFORMS)->keys()->mapWithKeys(fn ($p) => [$p => $versions->minimum($p)]),
            'usage' => $versions->usage(),
            'activeDays' => AppVersions::ACTIVE_DAYS,
        ]);
    }

    public function update(Request $request, AppVersions $versions): RedirectResponse
    {
        $data = $request->validate([
            'ios' => ['nullable', 'string', 'regex:'.AppVersions::VERSION],
            'android' => ['nullable', 'string', 'regex:'.AppVersions::VERSION],
        ], ['regex' => 'Use o número da versão, como 1.4.0.'], ['ios' => 'versão mínima do iPhone', 'android' => 'versão mínima do Android']);
        foreach (AppVersions::PLATFORMS as $platform => $label) {
            $value = trim((string) ($data[$platform] ?? ''));
            if ($value !== '' && $value !== $versions->minimum($platform) && $versions->wouldPass($platform, $value) === 0) {
                throw ValidationException::withMessages([$platform => "Nenhum aparelho em uso tem o app {$label} {$value} ou mais novo: publique a versão e espere a atualização antes de exigi-la."]);
            }
        }
        foreach (AppVersions::PLATFORMS as $platform => $label) {
            $value = trim((string) ($data[$platform] ?? ''));
            $before = $versions->minimum($platform);
            if (($before ?? '') !== $value) {
                $versions->setMinimum($platform, $value === '' ? null : $value);
                ActivityLog::record('app_min_version', null, ['plataforma' => $label, 'antes' => $before ?? 'sem exigência', 'depois' => $value ?: 'sem exigência'], "Versão mínima do app {$label}: ".($value ?: 'sem exigência'));
            }
        }

        return back()->with('success', 'Versão mínima dos apps salva.');
    }
}
