<?php

namespace App\Console\Commands;

use App\Models\Integration;
use App\Services\Support\SupportMcp;
use Illuminate\Console\Command;

/** Liga, desliga e configura o servidor MCP do atendimento (docs/integracoes/mcp-atendimento.md). Sem opções, mostra a situação. */
class ConfigureSupportMcp extends Command
{
    protected $signature = 'support:mcp
        {--on : Liga o servidor}
        {--off : Desliga o servidor}
        {--token-hash= : SHA-256 do token de acesso, em hexadecimal}
        {--envelopes-from= : Dia (aaaa-mm-dd) em que termina o aviso de 30 dias do Acordo e as ferramentas de envelope passam a valer; "nunca" fecha}';

    protected $description = 'Servidor MCP do atendimento no Chatwoot';

    public function handle(): int
    {
        $integration = Integration::firstOrNew(['type' => SupportMcp::TYPE], ['active' => false]);
        $credentials = $integration->credentials ?? [];
        $hash = $this->option('token-hash');
        $from = $this->option('envelopes-from');

        if ($hash !== null && ! preg_match('/^[0-9a-f]{64}$/', $hash)) {
            $this->error('O hash precisa ter 64 caracteres hexadecimais minúsculos.');

            return self::FAILURE;
        }
        if ($from !== null && $from !== 'nunca' && (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $from, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
            $this->error('Informe o dia como aaaa-mm-dd ou "nunca".');

            return self::FAILURE;
        }
        if ($hash !== null) {
            $credentials['token_hash'] = $hash;
        }
        if ($from !== null) {
            $credentials['envelopes_from'] = $from === 'nunca' ? null : $from;
        }
        if ($this->option('on') && empty($credentials['token_hash'])) {
            $this->error('Informe o hash do token (--token-hash) antes de ligar.');

            return self::FAILURE;
        }
        if ($hash !== null || $from !== null || $this->option('on') || $this->option('off')) {
            $active = $this->option('on') || ($integration->active && ! $this->option('off'));
            $integration->fill(['credentials' => $credentials, 'active' => $active])->save();
        }

        $this->line('Servidor: '.($integration->active ? 'ligado' : 'desligado'));
        $this->line('Token: '.(empty($credentials['token_hash']) ? 'sem token' : 'definido'));
        $this->line('Ferramentas de envelope: '.(empty($credentials['envelopes_from']) ? 'fechadas' : 'a partir de '.$credentials['envelopes_from']));

        return self::SUCCESS;
    }
}
