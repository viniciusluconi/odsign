<?php

namespace App\Services\Review;

use App\Models\ModuleReview;
use App\Models\User;
use App\Services\Ai\AnthropicService;
use App\Services\Git\GitRepository;
use App\Support\Dates;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;

/**
 * Regras da revisão de módulo: pré-requisitos (IA configurada, agente de verificações no host, branch main),
 * uma revisão por vez no sistema, intervalo de 1 hora por módulo após concluir, e o disparo em segundo
 * plano (php artisan odsign:review-module, fora da fila — a revisão leva bem mais que o timeout do worker).
 */
class ModuleReviewService
{
    /** Sem sinal de vida por esse tempo, a revisão "em andamento" é dada como interrompida. */
    public const STALE_MINUTES = 30;

    public const BRANCH = 'main';

    public function __construct(protected AnthropicService $ai, protected CheckRunner $checks, protected GitRepository $git) {}

    public function start(User $user, string $key): ModuleReview
    {
        $target = ReviewTarget::find($key);
        if (! $target) {
            throw ValidationException::withMessages(['review' => 'Módulo ou integração não encontrado.']);
        }
        $this->reapStale();

        if (! $this->ai->configured()) {
            throw ValidationException::withMessages(['review' => 'Configure a integração com a Anthropic (API key ou assinatura Claude) em Integrações › Anthropic para revisar módulos.']);
        }
        if (! $this->checks->hostAgentInstalled()) {
            throw ValidationException::withMessages(['review' => 'Instale o agente de verificações no servidor para revisar módulos: no host, como root, na pasta do projeto, rode sudo bash scripts/install-check-agent.sh.']);
        }
        $branch = $this->git->isRepo() ? $this->git->branch() : null;
        if ($branch !== self::BRANCH) {
            throw ValidationException::withMessages(['review' => 'A revisão roda só na branch '.self::BRANCH.' local (branch atual: '.($branch ?? 'sem repositório git').').']);
        }
        if ($running = ModuleReview::where('status', 'running')->first()) {
            throw ValidationException::withMessages(['review' => "Já existe uma revisão em andamento ({$running->feature_key}). Aguarde terminar."]);
        }
        $last = $this->latest($key);
        if ($at = $last?->availableAt()) {
            throw ValidationException::withMessages(['review' => ($target->isIntegration() ? 'Esta integração foi revisada' : 'Este módulo foi revisado').' há pouco. Nova revisão disponível a partir de '.Dates::dateTime($at).'.']);
        }

        $review = ModuleReview::create([
            'feature_key' => $key,
            'status' => 'running',
            'requested_by' => $user->id,
            'started_at' => now(),
            'heartbeat_at' => now(),
            'model' => $this->ai->model(),
        ]);
        $this->launch($review);

        return $review;
    }

    /** Dispara o comando desacoplado da requisição (sobrevive ao fim dela). */
    public function launch(ModuleReview $review): void
    {
        $log = storage_path('logs/module-review.log');
        Process::path(base_path())->run(['sh', '-c', 'setsid nohup php artisan odsign:review-module '.(int) $review->id.' >> '.escapeshellarg($log).' 2>&1 < /dev/null &']);
    }

    public function cancel(ModuleReview $review): void
    {
        if (! $review->isRunning()) {
            throw ValidationException::withMessages(['review' => 'Esta revisão já terminou.']);
        }
        $review->update(['cancel_requested' => true]);
    }

    /** Marca como erro as revisões "em andamento" cujo processo parou de dar sinal de vida. */
    public function reapStale(): void
    {
        ModuleReview::where('status', 'running')
            ->where('heartbeat_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->get()
            ->each(function (ModuleReview $r) {
                $r->appendLog('Sem sinal do processo há mais de '.self::STALE_MINUTES.' min: revisão interrompida.');
                $r->fill(['status' => 'error', 'summary' => 'O processo da revisão parou de responder (reinício do container ou falha). As alterações feitas até ali continuam no código local.', 'finished_at' => now()])->save();
            });
    }

    public function latest(string $key): ?ModuleReview
    {
        return ModuleReview::where('feature_key', $key)->latest('id')->first();
    }

    /**
     * Situação da última revisão de cada módulo/integração (páginas Funcionalidades e Integrações), por chave.
     *
     * @return array<string, array<string, mixed>>
     */
    public function overview(): array
    {
        $this->reapStale();
        $ids = ModuleReview::selectRaw('max(id) as id')->groupBy('feature_key')->pluck('id');
        $lastFinished = ModuleReview::whereNotNull('finished_at')->selectRaw('feature_key, max(finished_at) as at')->groupBy('feature_key')->pluck('at', 'feature_key');

        return ModuleReview::whereIn('id', $ids)->get()->mapWithKeys(fn (ModuleReview $r) => [$r->feature_key => [
            'id' => $r->id,
            'status' => $r->status,
            'status_label' => ModuleReview::STATUSES[$r->status] ?? $r->status,
            'last_review_at' => Dates::dateTime($lastFinished[$r->feature_key] ?? null),
            'available_at' => $r->availableAt()?->toIso8601String(),
            'available_at_label' => Dates::dateTime($r->availableAt()),
        ]])->all();
    }

    /** @return array<string, mixed> */
    public function present(ModuleReview $r): array
    {
        $r->loadMissing('requester:id,name');

        return [
            'id' => $r->id,
            'feature_key' => $r->feature_key,
            'status' => $r->status,
            'status_label' => ModuleReview::STATUSES[$r->status] ?? $r->status,
            'summary' => $r->summary,
            'findings' => $r->findings ?? [],
            'changed_files' => $r->changed_files ?? [],
            'checks' => collect($r->checks ?? [])->map(fn ($c, $k) => ['key' => $k, 'label' => CheckRunner::CHECKS[$k] ?? $k, 'ok' => $c['ok']])->values(),
            'log' => $r->log,
            'usage' => $r->usage,
            'model' => $r->model,
            'requested_by' => $r->requester?->name,
            'cancel_requested' => $r->cancel_requested,
            'started_at' => Dates::dateTime($r->started_at),
            'finished_at' => Dates::dateTime($r->finished_at),
            'available_at_label' => Dates::dateTime($r->availableAt()),
        ];
    }

    /** Pré-requisitos que faltam (para avisar na página antes de clicar). */
    public function blockers(): array
    {
        $out = [];
        if (! $this->ai->configured()) {
            $out[] = 'Integração com a Anthropic não configurada. Informe a API key ou o token da assinatura Claude em Integrações › Anthropic.';
        }
        if (! $this->checks->hostAgentInstalled()) {
            $out[] = 'Agente de verificações do servidor não instalado. Ele roda vue-tsc, eslint, build e sanitize-evidence no container do Node. Instale uma vez, no host, como root, na pasta do projeto: sudo bash scripts/install-check-agent.sh';
        }
        $branch = $this->git->isRepo() ? $this->git->branch() : null;
        if ($branch !== self::BRANCH) {
            $out[] = 'O código local não está na branch '.self::BRANCH.' (atual: '.($branch ?? 'sem git').').';
        }

        return $out;
    }
}
