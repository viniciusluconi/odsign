<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AppRelease;
use App\Services\Ai\AiReadingFailed;
use App\Services\Ai\ReleaseNotesWriter;
use App\Services\Deploy\ReleaseService;
use App\Services\Git\GitRepository;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReleaseController extends Controller
{
    public function __construct(protected ReleaseService $releases) {}

    public function store(Request $request)
    {
        $data = $request->validate([
            'version' => ['required', 'string', 'max:20'],
            'notes' => ['required', 'string', 'max:5000'],
            'changes' => ['required', 'string', 'max:10000'],
        ], [], ['version' => 'versão', 'notes' => 'notas da revisão', 'changes' => 'alterações realizadas']);

        if (config('services.github.require_sync') && ($blocker = app(GitRepository::class)->releaseBlocker())) {
            return back()->withErrors(['version' => $blocker]);
        }

        $changes = collect(preg_split('/\R/', $data['changes']))
            ->map(fn ($l) => trim(preg_replace('/^\s*[-*•]\s*/u', '', $l)))
            ->filter()->values()->all();
        if (! $changes) {
            return back()->withErrors(['changes' => 'Informe ao menos uma alteração.']);
        }

        $release = $this->releases->request($request->user(), trim($data['version']), $data['notes'], $changes);
        ActivityLog::record('system_release', $release, ['version' => $release->version, 'previous' => $release->previous_version], 'Troca de versão solicitada');

        return back()->with('success', "Versão {$release->version} enviada para redeploy. O sistema pode ficar indisponível por alguns instantes.");
    }

    /** As faíscas dos campos do modal: o texto escrito pela IA a partir dos commits, para conferir antes de trocar a versão. */
    public function write(Request $request, ReleaseNotesWriter $writer)
    {
        $field = $request->validate(['field' => ['required', Rule::in(ReleaseNotesWriter::FIELDS)]])['field'];
        try {
            $text = $writer->write($field);
        } catch (AiReadingFailed $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
        ActivityLog::record('system_release_ai', null, ['field' => $field], $field === 'notes' ? 'Notas da revisão' : 'Alterações realizadas');

        return response()->json(['text' => $text]);
    }

    /** Situação do repositório (pendências, commits a enviar/receber) para o modal (JSON). */
    public function git()
    {
        $git = app(GitRepository::class);

        return response()->json($git->status() + [
            'required' => (bool) config('services.github.require_sync'),
        ]);
    }

    public function cancel(AppRelease $release)
    {
        $this->releases->cancel($release);

        return back()->with('success', 'Troca de versão cancelada.');
    }

    /** Consulta leve (JSON) usada pelo painel durante o redeploy. */
    public function status()
    {
        $this->releases->sync();
        $active = AppRelease::whereIn('status', ['pending', 'running'])->latest('id')->first();

        return response()->json([
            'version' => $this->releases->currentVersion(),
            'active' => $active ? ['id' => $active->id, 'status' => $active->status, 'log' => $active->log] : null,
        ]);
    }
}
