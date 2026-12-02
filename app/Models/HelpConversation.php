<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversa do chat de ajuda do app web (docs/modulos/chat-de-ajuda.md): da pessoa com o agente de IA e, se preciso, com
 * a equipe (Superadmin › Atendimento › App). Cada conversa tem a sessão própria do agente (agent_session_id).
 *
 * - mode "ai": o agente responde; "human": a equipe assumiu (assigned_to) ou foi chamada (handoff_at), e o agente fica
 *   quieto até a equipe devolver a conversa.
 * - unread_user / unread_team: mensagens que a pessoa / a equipe ainda não viu.
 */
class HelpConversation extends Model
{
    public const MODES = ['ai' => 'IA', 'human' => 'Equipe'];

    protected $fillable = ['user_id', 'account_id', 'status', 'mode', 'assigned_to', 'handoff_at', 'handoff_reason', 'agent_session_id', 'answered_message_id', 'title', 'last_preview', 'last_source', 'last_message_at', 'unread_user', 'unread_team', 'rating', 'closed_at'];

    protected $casts = ['handoff_at' => 'datetime', 'last_message_at' => 'datetime', 'closed_at' => 'datetime', 'unread_user' => 'integer', 'unread_team' => 'integer', 'rating' => 'integer', 'answered_message_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(HelpMessage::class, 'conversation_id');
    }

    /** Nome no log de atividades ("respondeu no chat de ajuda do app na conversa de Ana"). */
    public function activityLabel(): string
    {
        return 'conversa de '.($this->user?->name ?? '#'.$this->id);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** O agente responde agora (conversa aberta e sem a equipe). */
    public function aiActive(): bool
    {
        return $this->isOpen() && $this->mode === 'ai';
    }
}
