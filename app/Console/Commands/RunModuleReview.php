<?php

namespace App\Console\Commands;

use App\Models\ModuleReview;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiRouting;
use App\Services\Review\CheckRunner;
use App\Services\Review\ModuleReviewService;
use App\Services\Review\ReviewAgent;
use App\Services\Review\ReviewWorkspace;
use Illuminate\Console\Command;
use Throwable;

/**
 * Executa uma revisão pela IA (iniciada pelo painel em segundo plano; ver ModuleReviewService::launch). No fim, dando
 * certo ou não, começa a próxima da fila: este é o processo com o ambiente do pedido (o servidor MCP da revisão pela
 * assinatura roda com o ambiente do Claude Code e não dispara nada).
 */
class RunModuleReview extends Command
{
    protected $signature = 'odsign:review-module {review : ID da revisão}';

    protected $description = 'Revisa com a IA um item das Revisões de IA no código local (corrige, verifica e documenta)';

    public function handle(): int
    {
        set_time_limit(0);
        try {
            $review = ModuleReview::find($this->argument('review'));
            if (! $review || ! $review->isRunning() || $review->finished_at) {
                $this->error('Revisão inexistente ou já encerrada.');

                return self::FAILURE;
            }

            $agent = new ReviewAgent(
                AiRouting::resolve($review->ai_choice, $review->requested_by, app(AiProvider::class)),
                new ReviewWorkspace(base_path(), ReviewAgent::stateDir($review)),
                new CheckRunner,
            );
            $review = $agent->run($review);
            $this->info('Revisão '.$review->id.': '.(ModuleReview::STATUSES[$review->status] ?? $review->status));

            return self::SUCCESS;
        } finally {
            try {
                app(ModuleReviewService::class)->startNext();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
