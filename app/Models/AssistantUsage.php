<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uso do modelo pelo assistente de IA (SupportAssistant), gravado por AssistantUsageMeter: uma linha por resposta ou
 * lembrete, com os tokens somados de todas as chamadas ao modelo (rodadas de ferramenta e tentativas do fallback do
 * servidor), o modelo que respondeu, o custo estimado pelo preço de tabela no momento e o desfecho.
 *
 * - purpose: reply (resposta a uma mensagem) ou nudge (lembrete de inatividade).
 * - outcome: sent (a resposta da IA saiu, whatsapp_message_id), discarded (a equipe assumiu enquanto a IA escrevia ou,
 *   no lembrete, a pessoa escreveu antes de ele sair), empty (o modelo não devolveu texto) ou failed (erro depois de
 *   chamar o modelo, também na entrega).
 * - cache_write_tokens: escrita no cache de 5 min e de 1 h juntas (o custo já separa as duas).
 */
class AssistantUsage extends Model
{
    public const PURPOSES = ['reply' => 'Resposta', 'nudge' => 'Lembrete'];

    public const OUTCOMES = ['sent' => 'Enviada', 'discarded' => 'Descartada (a equipe assumiu ou a pessoa escreveu)', 'empty' => 'Sem texto', 'failed' => 'Falhou'];

    protected $fillable = ['conversation_id', 'channel', 'purpose', 'model', 'calls', 'input_tokens', 'cache_write_tokens', 'cache_read_tokens', 'output_tokens', 'cost_usd', 'outcome', 'whatsapp_message_id', 'support_message_id'];

    protected $casts = ['calls' => 'integer', 'input_tokens' => 'integer', 'cache_write_tokens' => 'integer', 'cache_read_tokens' => 'integer', 'output_tokens' => 'integer', 'cost_usd' => 'float'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }

    /** No app: a mensagem do painel com o texto da IA. */
    public function supportMessage(): BelongsTo
    {
        return $this->belongsTo(SupportMessage::class, 'support_message_id');
    }
}
