<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensagem do chat do app (painel Ajuda) ou do chat do site: da pessoa (in) ou para ela (out, da IA, da equipe ou
 * automática). As do WhatsApp ficam em WhatsappMessage (enviadas) e WhatsappReply (recebidas). screen: a tela do app em
 * que a pessoa estava; page: a página do site ou da central de ajuda (domínio e caminho, sem a consulta).
 */
class SupportMessage extends Model
{
    public const SOURCES = ['ai' => 'IA', 'team' => 'Equipe', 'auto' => 'Resposta automática'];

    /** Intenções da mensagem da pessoa: texto livre ou o botão Falar com a equipe. */
    public const INTENT_LABELS = ['human' => 'Falar com a equipe'];

    protected $fillable = ['conversation_id', 'direction', 'source', 'user_id', 'body', 'intent', 'screen', 'page', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function inbound(): bool
    {
        return $this->direction === 'in';
    }
}
