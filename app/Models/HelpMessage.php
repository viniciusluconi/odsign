<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensagem do chat de ajuda: da pessoa (user), do agente (ai), da equipe (team, com user_id de quem respondeu) ou do
 * próprio chat (system). screen: a tela do app em que a pessoa estava; actions: o que o agente fez nesta resposta.
 */
class HelpMessage extends Model
{
    public const SOURCES = ['user' => 'Cliente', 'ai' => 'IA', 'team' => 'Equipe', 'system' => 'Aviso'];

    protected $fillable = ['conversation_id', 'source', 'user_id', 'body', 'screen', 'actions'];

    protected $casts = ['actions' => 'array'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(HelpConversation::class, 'conversation_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
