<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conversa do Chat (Superadmin › WhatsApp › Chat): todas as mensagens trocadas com um número, enviadas
 * (WhatsappMessage: convites, códigos, jornadas, respostas) e recebidas (WhatsappReply).
 *
 * - mode "ai": a IA (ou, com ela desligada, as respostas automáticas) atende; "human": a equipe atende e nada
 *   automático é enviado (assigned_to vazio = aguardando alguém assumir).
 * - user_id: cadastro com o mesmo celular, só uma pista; quem escreve só tem acesso aos dados da conta depois de
 *   confirmar o e-mail com o código (verified_user_id, vale VERIFIED_HOURS).
 * - Contato: name é o nome do perfil do WhatsApp; contact_name é o nome completo, salvo pela equipe (contact_source
 *   "manual") ou o do cadastro público não concluído ("signup") ou do signatário ("recipient") com o mesmo número. A
 *   conversa sem mensagens é só um contato (não aparece na lista do Chat).
 * - Janela de atendimento da Meta: mensagem livre só até 24 h depois da última mensagem recebida.
 * - Atendimento: abre quando a pessoa escreve (opened_at), tem no máximo um lembrete de inatividade (nudged_at), o
 *   pedido de nota (rating_requested_at) e termina encerrado (closed_at) com a nota de 1 a 5 (rating). Escrever de
 *   novo depois de encerrado abre um novo atendimento.
 */
class WhatsappConversation extends Model
{
    public const MODES = ['ai' => 'IA', 'human' => 'Equipe'];

    public const WINDOW_HOURS = 24;

    public const VERIFIED_HOURS = 24;

    protected $fillable = ['wa_id', 'phone', 'name', 'contact_name', 'contact_source', 'user_id', 'account_id', 'phone_number_id', 'mode', 'assigned_to', 'handoff_reason', 'verified_user_id', 'verified_at', 'last_inbound_at', 'last_message_at', 'last_preview', 'last_direction', 'unread', 'answered_reply_id', 'opened_at', 'nudged_at', 'rating_requested_at', 'closed_at', 'rating'];

    protected $casts = ['verified_at' => 'datetime', 'last_inbound_at' => 'datetime', 'last_message_at' => 'datetime', 'unread' => 'integer', 'answered_reply_id' => 'integer', 'opened_at' => 'datetime', 'nudged_at' => 'datetime', 'rating_requested_at' => 'datetime', 'closed_at' => 'datetime', 'rating' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function verifiedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class, 'conversation_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(WhatsappReply::class, 'conversation_id');
    }

    /** Fim da janela de 24 h para mensagem livre (null: a pessoa nunca escreveu). */
    public function windowEndsAt(): ?Carbon
    {
        return $this->last_inbound_at?->copy()->addHours(self::WINDOW_HOURS);
    }

    public function windowOpen(): bool
    {
        return (bool) $this->windowEndsAt()?->isFuture();
    }

    /** Usuário com a identidade confirmada no chat (código no e-mail) e ainda dentro do prazo. */
    public function verified(): ?User
    {
        if (! $this->verified_user_id || ! $this->verified_at || $this->verified_at->lt(now()->subHours(self::VERIFIED_HOURS))) {
            return null;
        }

        return $this->verifiedUser;
    }

    /**
     * Nome para as telas e o log de atividades, como na agenda do celular: o contato salvo pela equipe, o nome do
     * cadastro (usuário da plataforma, cadastro público ou signatário), o perfil do WhatsApp ou o número.
     */
    public function title(): string
    {
        if ($this->contact_source === 'manual' && $this->contact_name) {
            return $this->contact_name;
        }

        return $this->user?->name ?: ($this->contact_name ?: ($this->name ?: Phone::format($this->phone ?: $this->wa_id)));
    }

    public function activityLabel(): string
    {
        return $this->title();
    }
}
