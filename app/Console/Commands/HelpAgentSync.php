<?php

namespace App\Console\Commands;

use App\Services\HelpChat\HelpAgent;
use Illuminate\Console\Command;

/**
 * Cria ou atualiza o agente do chat de ajuda nos Managed Agents da Anthropic (prompt e ferramentas do código) e guarda
 * os ids na integração Anthropic do Superadmin. O mesmo que o Testar da integração; rode depois de mudar
 * HelpAgentDefinition ou HelpTools::definitions.
 */
class HelpAgentSync extends Command
{
    protected $signature = 'help:agent';

    protected $description = 'Cria ou atualiza o agente de IA do chat de ajuda (Managed Agents da Anthropic)';

    public function handle(HelpAgent $agent): int
    {
        try {
            $r = $agent->sync();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info(($r['created'] ? 'Agente criado' : 'Agente atualizado').": {$r['agent_id']} (versão {$r['agent_version']}), ambiente {$r['environment_id']}.");

        return self::SUCCESS;
    }
}
