<?php

namespace App\Services\HelpChat;

use App\Models\HelpConversation;

/**
 * Ponte com o agente do chat de ajuda (Managed Agents da Anthropic). HelpAgent é a de verdade; os testes trocam por uma
 * falsa no container.
 */
interface HelpAgentGateway
{
    /**
     * Há API key, agente e ambiente (Superadmin › Integrações › Anthropic, com os ids do agente e do ambiente criados na plataforma) e a integração está
     * ativa; com $preview (Superadmin testando), basta estar pronta, mesmo desligada.
     */
    public function configured(bool $preview = false): bool;

    /** Abre a sessão do agente para a conversa e devolve o id (sesn_...). */
    public function startSession(HelpConversation $conversation): string;

    /**
     * Manda os eventos (system.message e user.message) e acompanha o turno até o agente parar, executando as
     * ferramentas pedidas por $tool(nome, entrada) => resultado.
     *
     * @param  list<array{type: string, text: string}>  $events  user.message ou system.message, com o texto
     * @param  callable(string, array<string, mixed>): array<string, mixed>  $tool
     * @return array{texts: list<string>, ok: bool, error: string|null}
     */
    public function turn(string $sessionId, array $events, callable $tool): array;
}
