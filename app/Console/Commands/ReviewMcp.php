<?php

namespace App\Console\Commands;

use App\Models\ModuleReview;
use App\Services\Review\CheckRunner;
use App\Services\Review\ReviewAgent;
use App\Services\Review\ReviewMcpServer;
use App\Services\Review\ReviewTarget;
use App\Services\Review\ReviewTools;
use App\Services\Review\ReviewWorkspace;
use Illuminate\Console\Command;

/**
 * Servidor MCP (stdio) das ferramentas da revisão de módulo. Não é para rodar à mão: o Claude Code o inicia
 * na revisão pela assinatura (ver ReviewAgent). A saída padrão é só do protocolo; erros vão para stderr.
 */
class ReviewMcp extends Command
{
    protected $signature = 'odsign:review-mcp {review : ID da revisão}';

    protected $description = 'Servidor MCP com as ferramentas da revisão de módulo (usado pelo Claude Code na conexão pela assinatura)';

    protected $hidden = true;

    public function handle(): int
    {
        set_time_limit(0);
        // Avisos do PHP na saída padrão quebrariam o protocolo.
        ini_set('display_errors', 'stderr');

        $review = ModuleReview::find($this->argument('review'));
        $target = $review ? ReviewTarget::find($review->feature_key) : null;
        if (! $review || ! $target || ! $review->isRunning() || $review->finished_at) {
            fwrite(STDERR, "Revisão inexistente ou já encerrada.\n");

            return self::FAILURE;
        }

        $tools = new ReviewTools($review, $target, new ReviewWorkspace(base_path(), ReviewAgent::stateDir($review)), new CheckRunner);
        (new ReviewMcpServer($review, $tools))->serve(STDIN, STDOUT);

        return self::SUCCESS;
    }
}
