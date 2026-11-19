<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AppRelease;
use App\Services\Ai\CodexAccount;
use App\Services\Ai\ReleaseNotesGenerator;
use App\Services\Deploy\ReleaseService;
use App\Services\Git\GitAssistant;
use App\Services\Git\GitRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ReleaseController extends Controller
{
    /** Um commit ou push por vez no repositório (dois cliques, duas abas ou dois superadmins não se misturam). */
    public const GIT_LOCK = 'superadmin:git-operation';

    public const GIT_BUSY = 'Já há um commit ou push em andamento no repositório. Aguarde terminar e tente de novo.';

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

    /** Gera o texto de "Notas da revisão" ou "Alterações realizadas" pela integração Anthropic (JSON). */
    public function generate(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', 'in:notes,changes'],
            'version' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'changes' => ['nullable', 'string', 'max:10000'],
        ]);
        $ai = CodexAccount::forOperator(request()->user()->id);
        if (! $ai->configured()) {
            return response()->json(['message' => 'Verifique sua conexão de IA em Integrações para gerar textos.'], 422);
        }

        try {
            $text = app(ReleaseNotesGenerator::class, ['ai' => $ai])->generate($data['kind'], $data + ['current' => $this->releases->currentVersion()]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não foi possível gerar o texto: '.Str::limit($e->getMessage(), 300)], 422);
        }

        return response()->json(['text' => $text, 'model' => $ai->model()]);
    }

    /** Situação do repositório (pendências, commits a enviar/receber) para o modal (JSON). */
    public function git()
    {
        $git = app(GitRepository::class);

        return response()->json($git->status() + [
            'required' => (bool) config('services.github.require_sync'),
            'ai' => CodexAccount::forOperator(request()->user()->id)->configured(),
        ]);
    }

    /** Commit de todas as alterações pendentes, agrupadas e descritas pela IA (JSON). */
    public function commit(Request $request)
    {
        @set_time_limit(600);
        $lock = Cache::lock(self::GIT_LOCK, 900);
        if (! $lock->get()) {
            return response()->json(['message' => self::GIT_BUSY], 409);
        }
        try {
            $result = app(GitAssistant::class, ['git' => app(GitRepository::class), 'ai' => CodexAccount::forOperator(request()->user()->id)])->commit($request->user());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não foi possível fazer o commit: '.Str::limit($e->getMessage(), 400)], 422);
        } finally {
            $lock->release();
        }
        ActivityLog::record('git_commit', null, ['commits' => array_column($result['commits'], 'message')], count($result['commits']).' commit(s) pelo painel');

        return response()->json($result + ['message' => count($result['commits']).' commit(s) criado(s).']);
    }

    /** Push para o GitHub, integrando antes o que estiver no remoto (conflitos resolvidos pela IA) (JSON). */
    public function push()
    {
        @set_time_limit(900);
        $lock = Cache::lock(self::GIT_LOCK, 900);
        if (! $lock->get()) {
            return response()->json(['message' => self::GIT_BUSY], 409);
        }
        try {
            $result = app(GitAssistant::class, ['git' => app(GitRepository::class), 'ai' => CodexAccount::forOperator(request()->user()->id)])->sync();
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não foi possível sincronizar com o GitHub: '.Str::limit($e->getMessage(), 500)], 422);
        } finally {
            $lock->release();
        }
        ActivityLog::record('git_push', null, ['merged' => $result['merged'], 'pushed' => $result['pushed'], 'resolved' => array_column($result['resolved'], 'path')], $result['message']);

        return response()->json($result);
    }

    /** Pull remote: traz do GitHub o que ainda não está no servidor, sem enviar nada (JSON). */
    public function pull()
    {
        @set_time_limit(900);
        $lock = Cache::lock(self::GIT_LOCK, 900);
        if (! $lock->get()) {
            return response()->json(['message' => self::GIT_BUSY], 409);
        }
        try {
            $result = app(GitAssistant::class, ['git' => app(GitRepository::class), 'ai' => CodexAccount::forOperator(request()->user()->id)])->pull();
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Não foi possível trazer o código do GitHub: '.Str::limit($e->getMessage(), 500)], 422);
        } finally {
            $lock->release();
        }
        ActivityLog::record('git_pull', null, ['merged' => $result['merged'], 'resolved' => array_column($result['resolved'], 'path')], $result['message']);

        return response()->json($result);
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
