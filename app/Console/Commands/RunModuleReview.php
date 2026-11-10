<?php

namespace App\Console\Commands;

use App\Models\ModuleReview;
use App\Services\Ai\AnthropicService;
use App\Services\Review\CheckRunner;
use App\Services\Review\ReviewAgent;
use App\Services\Review\ReviewWorkspace;
use Illuminate\Console\Command;

/** Executa uma revisão de módulo (iniciada pelo painel em segundo plano; ver ModuleReviewService::launch). */
class RunModuleReview extends Command
{
    protected $signature = 'odsign:review-module {review : ID da revisão}';

    protected $description = 'Revisa um módulo com a IA no código local (corrige, verifica e documenta)';

    public function handle(): int
    {
        set_time_limit(0);
        $review = ModuleReview::find($this->argument('review'));
        if (! $review || ! $review->isRunning() || $review->finished_at) {
            $this->error('Revisão inexistente ou já encerrada.');

            return self::FAILURE;
        }

        $agent = new ReviewAgent(
            AnthropicService::fromIntegration(),
            new ReviewWorkspace(base_path(), ReviewAgent::stateDir($review)),
            new CheckRunner,
        );
        $review = $agent->run($review);
        $this->info('Revisão '.$review->id.': '.ModuleReview::STATUSES[$review->status]);

        return self::SUCCESS;
    }
}
