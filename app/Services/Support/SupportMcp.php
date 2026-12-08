<?php

namespace App\Services\Support;

use App\Models\Integration;
use App\Support\Dates;

/**
 * Situação do servidor MCP do atendimento (docs/integracoes/mcp-atendimento.md): nasce desligado e é configurado só pelo
 * comando support:mcp. Do token de acesso fica só o hash SHA-256.
 */
class SupportMcp
{
    public const TYPE = 'support_mcp';

    public static function enabled(): bool
    {
        return Integration::active(self::TYPE) !== null;
    }

    public static function accepts(?string $token): bool
    {
        $hash = (string) Integration::active(self::TYPE)?->credential('token_hash');

        return $hash !== '' && $token !== null && hash_equals($hash, hash('sha256', $token));
    }

    /**
     * Os dados dos envelopes são Dados do Cliente: só chegam a um suboperador novo (a IA do atendimento) depois dos 30 dias
     * de aviso do Acordo de tratamento de dados (7.2). Sem a data do fim do aviso, ficam fechados.
     */
    public static function envelopesAllowed(): bool
    {
        $from = (string) Integration::active(self::TYPE)?->credential('envelopes_from');

        return $from !== '' && now()->timezone(Dates::tz())->toDateString() >= $from;
    }
}
