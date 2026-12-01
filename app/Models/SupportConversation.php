<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conversa do atendimento (Superadmin › Atendimento) pelo WhatsApp da plataforma: todas as mensagens trocadas com um
 * número, enviadas (WhatsappMessage: convites, códigos, jornadas, respostas) e recebidas (WhatsappReply). A tabela se
 * chamava whatsapp_conversations até 13/11/2026 (migração 2026_11_13_100000). Os canais do app e do site (channel "app"
 * e "site") e o assistente de IA saíram em 01/12/2026: channel fica sempre "whatsapp".
 *
 * - wa_id: o número no formato da Cloud API (chave da conversa); bsuid: o identificador da pessoa no portfólio, que a
 *   Meta manda sempre e, de quem usa nome de usuário no WhatsApp, às vezes sem o número. Conversa só com o BSUID não tem
 *   número (wa_id e phone vazios) até o número vir junto (WhatsAppChat::conversation).
 *
 * - mode "ai": as respostas automáticas atendem (o valor ficou do tempo do assistente de IA); "human": a equipe atende
 *   (assigned_to: quem assumiu, e nada automático é enviado; vazio: aguardando alguém assumir, com as respostas
 *   automáticas).
 * - user_id: cadastro com o mesmo celular, só uma pista (verified_user_id: a identidade confirmada pelo código no e-mail,
 *   nas conversas antigas, VERIFIED_HOURS).
 * - Contato: name é o nome do perfil do WhatsApp; contact_name é o nome completo, salvo pela equipe (contact_source
 *   "manual") ou o do cadastro público não concluído ("signup") ou do signatário ("recipient") com o mesmo número. A
 *   conversa sem mensagens é só um contato (não aparece na lista do Chat).
 * - Janela de atendimento da Meta: mensagem livre só até 24 h depois da última mensagem recebida.
 */
class SupportConversation extends Model
{
    public const MODES = ['ai' => 'Automático', 'human' => 'Equipe'];

    public const WINDOW_HOURS = 24;

    public const VERIFIED_HOURS = 24;

    /** Sem canal informado, a conversa é do WhatsApp (o padrão da coluna, já no objeto antes de gravar). */
    protected $attributes = ['channel' => 'whatsapp'];

    protected $fillable = ['channel', 'wa_id', 'bsuid', 'phone', 'name', 'contact_name', 'contact_source', 'user_id', 'account_id', 'phone_number_id', 'mode', 'assigned_to', 'handoff_reason', 'verified_user_id', 'verified_at', 'last_inbound_at', 'last_message_at', 'last_preview', 'last_direction', 'unread', 'answered_reply_id', 'opened_at', 'nudged_at', 'rating_requested_at', 'closed_at', 'rating', 'contact_id', 'marketing_stopped_at'];

    protected $casts = ['verified_at' => 'datetime', 'last_inbound_at' => 'datetime', 'last_message_at' => 'datetime', 'unread' => 'integer', 'answered_reply_id' => 'integer', 'opened_at' => 'datetime', 'nudged_at' => 'datetime', 'rating_requested_at' => 'datetime', 'closed_at' => 'datetime', 'rating' => 'integer', 'marketing_stopped_at' => 'datetime'];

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

    /** Usuário com a identidade confirmada pelo código no e-mail (conversas antigas), ainda dentro do prazo. */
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

        return $this->user?->name ?: ($this->contact_name ?: ($this->name ?: $this->numberLabel()));
    }

    /**
     * Para onde enviar: o número (com DDI) ou, de quem usa nome de usuário e nunca mandou o número, o BSUID (a Meta
     * aceita os dois como destinatário).
     */
    public function address(): string
    {
        return (string) ($this->phone ?: ($this->wa_id ?: $this->bsuid));
    }

    /** O número formatado ou, sem ele, o aviso de que a pessoa usa nome de usuário no WhatsApp. */
    public function numberLabel(): string
    {
        $number = $this->phone ?: $this->wa_id;

        return $number ? Phone::format($number) : 'Sem número (nome de usuário do WhatsApp)';
    }

    public function activityLabel(): string
    {
        return $this->title();
    }
}
