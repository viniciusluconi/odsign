<?php

namespace App\Services\Review;

use App\Models\ModuleReview;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiRouting;
use App\Services\Git\GitRepository;
use App\Support\Dates;
use App\Support\Hosting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;

/**
 * Regras das revisões pela IA (Superadmin › Revisões de IA): pré-requisitos (IA configurada, agente de verificações no
 * host, branch main), uma revisão rodando por vez no sistema e as outras na fila, na ordem do pedido (a próxima começa
 * sozinha quando a atual termina: {@see startNext()}, chamado no fim do comando da revisão, ao abrir a página e ao
 * acompanhar), intervalo de 1 hora por item depois de concluir e o disparo em segundo plano (php artisan
 * odsign:review-module, fora da fila de jobs: a revisão leva bem mais que o tempo limite do worker).
 */
class ModuleReviewService
{
    /** Sem sinal de vida por esse tempo, a revisão "em andamento" é dada como interrompida. */
    public const STALE_MINUTES = 30;

    public const BRANCH = 'main';

    /** Itens por pedido (a revisão de uma categoria inteira cabe com folga). */
    public const MAX_BATCH = 60;

    /** Trava de quem mexe na fila (pedir e começar a próxima), entre processos e containers (cache no banco). */
    protected const LOCK = 'module-reviews:queue';

    public function __construct(protected AiProvider $ai, protected CheckRunner $checks, protected GitRepository $git) {}

    /**
     * Pede a revisão de um ou mais itens: sem nenhuma em andamento, a primeira começa na hora; as outras (e todas, se já
     * houver uma rodando) entram na fila e começam sozinhas, uma por vez, na ordem do pedido. Com um item só, o motivo de
     * não poder revisar volta como erro; com vários, os que não podem (em andamento, na fila ou no intervalo de 1 hora)
     * ficam de fora, com o motivo em `skipped`.
     *
     * @param  list<string>  $keys
     * @return array{created: list<ModuleReview>, started: ?ModuleReview, skipped: array<string, string>}
     */
    public function request(User $user, array $keys): array
    {
        $keys = array_values(array_unique(array_filter($keys, 'is_string')));
        $targets = [];
        foreach ($keys as $key) {
            $targets[$key] = ReviewTarget::find($key) ?? throw ValidationException::withMessages(['review' => "Item não encontrado no catálogo de revisões: {$key}."]);
        }
        if (! $targets) {
            throw ValidationException::withMessages(['review' => 'Escolha o que revisar.']);
        }
        $this->reapStale();
        $choice = AiRouting::saved()['reviews'] ?? null;
        $this->assertReady(AiRouting::resolve($choice, $user->id, $this->ai));

        $created = [];
        $skipped = [];
        Cache::lock(self::LOCK, 30)->block(10, function () use ($user, $targets, $choice, &$created, &$skipped) {
            $active = ModuleReview::whereIn('status', ['running', 'queued'])->pluck('status', 'feature_key');
            foreach ($targets as $key => $target) {
                $reason = match ($active[$key] ?? null) {
                    'running' => "A revisão de {$target->name} já está em andamento.",
                    'queued' => "{$target->name} já está na fila.",
                    default => ($at = $this->latest($key)?->availableAt())
                        ? "Revisão de {$target->name} feita há pouco: a próxima pode começar a partir de ".Dates::dateTime($at).'.'
                        : null,
                };
                if ($reason !== null) {
                    $skipped[$key] = $reason;

                    continue;
                }
                $created[] = ModuleReview::create(['feature_key' => $key, 'status' => 'queued', 'requested_by' => $user->id, 'ai_choice' => $choice]);
            }
        });
        if (! $created) {
            throw ValidationException::withMessages(['review' => count($targets) === 1 ? reset($skipped) : 'Nada a revisar agora: '.implode(' ', $skipped)]);
        }

        $started = $this->startNext();
        foreach ($created as $review) {
            $review->refresh();
        }

        return ['created' => $created, 'started' => $started, 'skipped' => $skipped];
    }

    /**
     * Começa a próxima revisão da fila, se nenhuma estiver em andamento e os pré-requisitos estiverem prontos (senão a
     * fila espera: ao abrir a página, ela anda sozinha). Seguro em chamadas simultâneas.
     */
    public function startNext(): ?ModuleReview
    {
        $next = Cache::lock(self::LOCK, 30)->get(function () {
            if (ModuleReview::where('status', 'running')->exists()) {
                return null;
            }
            $next = ModuleReview::where('status', 'queued')->orderBy('id')->first();
            if (! $next) {
                return null;
            }
            $provider = AiRouting::resolve($next->ai_choice, $next->requested_by, $this->ai);
            if ($this->blockers($provider)) {
                return null;
            }
            $next->forceFill(['status' => 'running', 'started_at' => now(), 'heartbeat_at' => now(), 'model' => $provider->model()])->save();

            return $next;
        });
        if (! $next instanceof ModuleReview) {
            return null;
        }
        $this->launch($next);

        return $next;
    }

    /** O que roda a cada visita e acompanhamento: encerra as interrompidas e faz a fila andar. */
    public function tick(): void
    {
        $this->reapStale();
        $this->startNext();
    }

    /** Dispara o comando desacoplado da requisição (sobrevive ao fim dela). */
    public function launch(ModuleReview $review): void
    {
        $log = storage_path('logs/module-review.log');
        // setsid quando existe (na hospedagem compartilhada pode faltar) e o PHP de linha de comando da hospedagem
        // (no servidor web da Hostinger, o "php" do PATH pode ser outra versão).
        $cmd = escapeshellarg(Hosting::php()).' artisan odsign:review-module '.(int) $review->id;
        Process::path(base_path())->run(['sh', '-c', 'S=$(command -v setsid || true); $S nohup '.$cmd.' >> '.escapeshellarg($log).' 2>&1 < /dev/null &']);
    }

    /**
     * Cancela: a revisão em andamento para no próximo passo (as alterações feitas até ali ficam); a da fila sai dela.
     *
     * @return 'canceled'|'dequeued'
     */
    public function cancel(ModuleReview $review): string
    {
        if ($review->isQueued()) {
            if (! ModuleReview::whereKey($review->getKey())->where('status', 'queued')->delete()) {
                throw ValidationException::withMessages(['review' => 'Esta revisão já começou: cancele pela revisão em andamento.']);
            }

            return 'dequeued';
        }
        if (! $review->isRunning()) {
            throw ValidationException::withMessages(['review' => 'Esta revisão já terminou.']);
        }
        $review->update(['cancel_requested' => true]);

        return 'canceled';
    }

    /** Tira todas as revisões da fila (a que está em andamento continua). */
    public function clearQueue(): int
    {
        return ModuleReview::where('status', 'queued')->delete();
    }

    /** Marca como erro as revisões "em andamento" cujo processo parou de dar sinal de vida. */
    public function reapStale(): int
    {
        return ModuleReview::where('status', 'running')
            ->where('heartbeat_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->get()
            ->each(function (ModuleReview $r) {
                $r->appendLog('Sem sinal do processo há mais de '.self::STALE_MINUTES.' min: revisão interrompida.');
                $r->fill(['status' => 'error', 'summary' => 'O processo da revisão parou de responder (reinício do container ou falha). As alterações feitas até ali continuam no código local.', 'finished_at' => now()])->save();
            })
            ->count();
    }

    /** Última revisão de um item que rodou ou está rodando (sem as da fila). */
    public function latest(string $key): ?ModuleReview
    {
        return ModuleReview::where('feature_key', $key)->where('status', '!=', 'queued')->latest('id')->first();
    }

    /**
     * Situação da última revisão de cada item, por chave: a página mostra a situação, a data, o intervalo e os achados.
     *
     * @return array<string, array<string, mixed>>
     */
    public function overview(): array
    {
        $ids = ModuleReview::where('status', '!=', 'queued')->selectRaw('max(id) as id')->groupBy('feature_key')->pluck('id');
        $lastFinished = ModuleReview::whereNotNull('finished_at')->selectRaw('feature_key, max(finished_at) as at')->groupBy('feature_key')->pluck('at', 'feature_key');

        return ModuleReview::whereIn('id', $ids)->get(['id', 'feature_key', 'status', 'findings', 'started_at', 'finished_at'])->mapWithKeys(function (ModuleReview $r) use ($lastFinished) {
            $findings = collect($r->findings ?? []);
            $finishedAt = $lastFinished[$r->feature_key] ?? null;

            return [$r->feature_key => [
                'id' => $r->id,
                'status' => $r->status,
                'status_label' => ModuleReview::STATUSES[$r->status] ?? $r->status,
                'last_review_at' => Dates::dateTime($finishedAt),
                'last_review_iso' => $finishedAt ? Dates::local($finishedAt)?->toIso8601String() : null,
                'available_at' => $r->availableAt()?->toIso8601String(),
                'available_at_label' => Dates::dateTime($r->availableAt()),
                'findings' => $findings->count(),
                'pending' => $findings->where('fixed', false)->count(),
                // Só pendência alta ou média pede atenção; a baixa (observação da IA num item íntegro) é informativa.
                'pending_major' => self::major($findings),
            ]];
        })->all();
    }

    /**
     * A que está em andamento e as da fila, na ordem em que vão rodar.
     *
     * @return list<array<string, mixed>>
     */
    public function queue(): array
    {
        $rows = ModuleReview::whereIn('status', ['running', 'queued'])->with('requester:id,name')->orderBy('id')->get(['id', 'feature_key', 'status', 'started_at', 'created_at', 'requested_by', 'cancel_requested']);
        $position = 0;

        return $rows->sortBy(fn (ModuleReview $r) => [$r->isRunning() ? 0 : 1, $r->id])->values()->map(function (ModuleReview $r) use (&$position) {
            return [
                'id' => $r->id,
                'key' => $r->feature_key,
                'status' => $r->status,
                'position' => $r->isQueued() ? ++$position : 0,
                'started_at' => $r->started_at?->toIso8601String(),
                'requested_at' => $r->created_at?->toIso8601String(),
                'requested_by' => $r->requester?->name,
                'cancel_requested' => $r->cancel_requested,
            ];
        })->all();
    }

    /**
     * Histórico das revisões que rodaram (a mais recente primeiro): de todos os itens, de uma categoria ou de um só.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, total: int, per_page: int}}
     */
    public function history(?string $key = null, ?string $category = null, int $page = 1, int $perPage = 25): array
    {
        $prefixes = ['interface' => InterfaceReviewCatalog::PREFIX, 'integrations' => ReviewTarget::INTEGRATION_PREFIX, 'others' => AppModuleReviewCatalog::PREFIX, 'superadmin' => 'superadmin.'];
        $p = ModuleReview::where('status', '!=', 'queued')
            ->when($key, fn ($q) => $q->where('feature_key', $key))
            ->when(isset($prefixes[$category]), fn ($q) => $q->whereLike('feature_key', $prefixes[$category].'%'))
            ->when($category === 'app', fn ($q) => $q->where(fn ($w) => collect($prefixes)->each(fn ($prefix) => $w->where('feature_key', 'not like', $prefix.'%'))))
            ->with('requester:id,name')
            ->latest('id')
            ->paginate($perPage, ['id', 'feature_key', 'status', 'findings', 'changed_files', 'started_at', 'finished_at', 'requested_by'], 'page', $page);

        return [
            'data' => collect($p->items())->map(function (ModuleReview $r) {
                $findings = collect($r->findings ?? []);

                return [
                    'id' => $r->id,
                    'key' => $r->feature_key,
                    'category' => ReviewTarget::category($r->feature_key),
                    'status' => $r->status,
                    'status_label' => ModuleReview::STATUSES[$r->status] ?? $r->status,
                    'started_at' => $r->started_at?->toIso8601String(),
                    'finished_at' => $r->finished_at?->toIso8601String(),
                    'minutes' => $r->started_at && $r->finished_at ? max(1, (int) round($r->started_at->diffInSeconds($r->finished_at) / 60)) : null,
                    'requested_by' => $r->requester?->name,
                    'findings' => $findings->count(),
                    'pending' => $findings->where('fixed', false)->count(),
                    'pending_major' => self::major($findings),
                    'changed_files' => count($r->changed_files ?? []),
                ];
            })->all(),
            'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => $p->perPage()],
        ];
    }

    /** Achados sem correção de gravidade alta ou média. @param  \Illuminate\Support\Collection<int, mixed>  $findings */
    protected static function major($findings): int
    {
        return $findings->where('fixed', false)->whereIn('severity', ['alta', 'media'])->count();
    }

    /** Duração média (minutos) das últimas revisões concluídas, para a estimativa da fila; 20 sem histórico. */
    public function averageMinutes(): int
    {
        $durations = ModuleReview::whereIn('status', ModuleReview::COOLDOWN_STATUSES)->whereNotNull('started_at')->whereNotNull('finished_at')
            ->latest('id')->limit(30)->get(['started_at', 'finished_at'])
            ->map(fn (ModuleReview $r) => $r->started_at->diffInSeconds($r->finished_at) / 60);

        return $durations->isEmpty() ? 20 : max(1, (int) round($durations->avg()));
    }

    /** @return array<string, mixed> */
    public function present(ModuleReview $r): array
    {
        $r->loadMissing('requester:id,name');

        return [
            'id' => $r->id,
            'feature_key' => $r->feature_key,
            'name' => ReviewTarget::find($r->feature_key)?->name ?? $r->feature_key,
            'category' => ReviewTarget::category($r->feature_key),
            'status' => $r->status,
            'status_label' => ModuleReview::STATUSES[$r->status] ?? $r->status,
            'position' => $r->isQueued() ? ModuleReview::where('status', 'queued')->where('id', '<=', $r->id)->count() : null,
            'summary' => $r->summary,
            'findings' => $r->findings ?? [],
            'changed_files' => $r->changed_files ?? [],
            'checks' => collect($r->checks ?? [])->map(fn ($c, $k) => ['key' => $k, 'label' => CheckRunner::CHECKS[$k] ?? $k, 'ok' => $c['ok']])->values(),
            'log' => $r->log,
            'usage' => $r->usage,
            'model' => $r->model,
            'requested_by' => $r->requester?->name,
            'cancel_requested' => $r->cancel_requested,
            'requested_at' => Dates::dateTime($r->created_at),
            'started_at' => Dates::dateTime($r->started_at),
            'finished_at' => Dates::dateTime($r->finished_at),
            'available_at_label' => Dates::dateTime($r->availableAt()),
        ];
    }

    /** Recusa o pedido com o primeiro pré-requisito que falta (as mensagens dizem como resolver). */
    protected function assertReady(AiProvider $provider): void
    {
        if (! $provider->configured()) {
            throw ValidationException::withMessages(['review' => 'Configure a OpenAI ou a Anthropic em Integrações para usar as revisões de IA.']);
        }
        if (! $this->checks->hostAgentInstalled()) {
            throw ValidationException::withMessages(['review' => Hosting::shared()
                ? 'Instale o Node.js na hospedagem para usar as revisões de IA (scripts/hostinger/install.sh, docs/hostinger.md) e informe o caminho em HOSTING_NODE_BIN.'
                : 'Instale o agente de verificações no servidor para usar as revisões de IA: no host, como root, na pasta do projeto, rode sudo bash scripts/install-check-agent.sh.']);
        }
        $branch = $this->git->isRepo() ? $this->git->branch() : null;
        if ($branch !== self::BRANCH) {
            throw ValidationException::withMessages(['review' => 'A revisão roda só na branch '.self::BRANCH.' local (branch atual: '.($branch ?? 'sem repositório git').').']);
        }
    }

    /** Pré-requisitos que faltam (para avisar na página antes de clicar). */
    public function blockers(?AiProvider $provider = null): array
    {
        $provider ??= AiRouting::resolve(AiRouting::saved()['reviews'] ?? null, auth()->id(), $this->ai);
        $out = [];
        if (! $provider->configured()) {
            $out[] = 'Configure o provedor de IA em Integrações › OpenAI ou Anthropic.';
        }
        if (! $this->checks->hostAgentInstalled()) {
            $out[] = Hosting::shared()
                ? 'Node.js não encontrado na hospedagem: ele roda vue-tsc, eslint e build. Instale com scripts/hostinger/install.sh e informe o caminho em HOSTING_NODE_BIN (docs/hostinger.md).'
                : 'Agente de verificações do servidor não instalado. Ele roda vue-tsc, eslint e build no container do Node. Instale uma vez, no host, como root, na pasta do projeto: sudo bash scripts/install-check-agent.sh';
        }
        $branch = $this->git->isRepo() ? $this->git->branch() : null;
        if ($branch !== self::BRANCH) {
            $out[] = 'O código local não está na branch '.self::BRANCH.' (atual: '.($branch ?? 'sem git').').';
        }

        return $out;
    }
}
