<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conversa do atendimento (Chat do Superadmin), de um canal (channel). A tabela se chamava whatsapp_conversations até
 * 13/11/2026 (migração 2026_11_13_100000).
 *
 * - WhatsApp: todas as mensagens trocadas com um número, enviadas (WhatsappMessage: convites, códigos, jornadas,
 *   respostas) e recebidas (WhatsappReply).
 * - App (painel Ajuda): uma conversa por usuário (user_id é o dono), com as mensagens em SupportMessage. Sem janela de
 *   24 h, sem número e sem código: a identidade é a sessão (owner). typing_until mostra "digitando…" da IA ou da equipe
 *   no painel, last_seen_at é a última consulta do painel (online agora), screen a tela em que a pessoa estava e
 *   user_unread as mensagens que ela ainda não viu.
 * - Site e central de ajuda: a pessoa não está logada; o contato (contact_id, SupportContact, um por celular) junta as
 *   conversas do mesmo WhatsApp e a conversa é aberta pelo token do navegador (token_hash, só o hash). name é o nome
 *   informado no chat desta conversa; origin, a página, a referência e o UTM de onde ela começou (nas conversas
 *   antigas, também o celular e a empresa do formulário, em form). user_id e account_id: o cadastro com o mesmo celular,
 *   só como pista (como no WhatsApp). Mensagens em SupportMessage, como no app; a identidade da conta só com o código no
 *   e-mail (verified_user_id), como no WhatsApp: o nome e o celular digitados no chat não confirmam nada.
 *
 * - wa_id: o número no formato da Cloud API (chave da conversa); bsuid: o identificador da pessoa no portfólio, que a
 *   Meta manda sempre e, de quem usa nome de usuário no WhatsApp, às vezes sem o número. Conversa só com o BSUID não tem
 *   número (wa_id e phone vazios) até o número vir junto (WhatsAppChat::conversation).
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
class SupportConversation extends Model
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'app' => 'App', 'site' => 'Site'];

    /** Consulta do painel há menos que isto: a pessoa está com o painel aberto (online agora). */
    public const ONLINE_SECONDS = 30;

    public const MODES = ['ai' => 'IA', 'human' => 'Equipe'];

    public const WINDOW_HOURS = 24;

    public const VERIFIED_HOURS = 24;

    /** Sem canal informado, a conversa é do WhatsApp (o padrão da coluna, já no objeto antes de gravar). */
    protected $attributes = ['channel' => 'whatsapp'];

    protected $fillable = ['channel', 'wa_id', 'bsuid', 'phone', 'name', 'contact_name', 'contact_source', 'user_id', 'account_id', 'phone_number_id', 'mode', 'assigned_to', 'handoff_reason', 'verified_user_id', 'verified_at', 'last_inbound_at', 'last_message_at', 'last_preview', 'last_direction', 'unread', 'answered_reply_id', 'opened_at', 'nudged_at', 'rating_requested_at', 'closed_at', 'rating', 'typing_until', 'last_seen_at', 'screen', 'user_unread', 'contact_id', 'token_hash', 'origin', 'marketing_stopped_at'];

    protected $casts = ['verified_at' => 'datetime', 'last_inbound_at' => 'datetime', 'last_message_at' => 'datetime', 'unread' => 'integer', 'answered_reply_id' => 'integer', 'opened_at' => 'datetime', 'nudged_at' => 'datetime', 'rating_requested_at' => 'datetime', 'closed_at' => 'datetime', 'rating' => 'integer', 'typing_until' => 'datetime', 'last_seen_at' => 'datetime', 'user_unread' => 'integer', 'origin' => 'array', 'marketing_stopped_at' => 'datetime'];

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

    /** Mensagens do chat do app. */
    public function appMessages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'conversation_id');
    }

    public function isApp(): bool
    {
        return $this->channel === 'app';
    }

    public function isSite(): bool
    {
        return $this->channel === 'site';
    }

    /** Conversa do painel (app ou site): mensagens em SupportMessage, sem janela de 24 h, sem número nem modelos. */
    public function usesPanel(): bool
    {
        return $this->isApp() || $this->isSite();
    }

    /** Quem escreveu pelo site (o nome e o WhatsApp informados no chat). */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(SupportContact::class, 'contact_id');
    }

    /**
     * A equipe pode mandar mensagem livre agora? No WhatsApp, só na janela de 24 h; no app, sempre (a pessoa vê no painel
     * e recebe o aviso).
     */
    public function canReply(): bool
    {
        return $this->usesPanel() || $this->windowOpen();
    }

    /** O dono da conversa do app, enquanto pode ser atendido por ela: ativo, com conta e sem ser Superadmin. */
    public function owner(): ?User
    {
        $user = $this->isApp() ? $this->user : null;

        return $user && ! $user->trashed() && $user->status === 'active' && ! $user->is_superadmin && $user->account_id ? $user : null;
    }

    /** Janela do chat consultada há menos de ONLINE_SECONDS (app e site). */
    public function online(): bool
    {
        return $this->usesPanel() && (bool) $this->last_seen_at?->gt(now()->subSeconds(self::ONLINE_SECONDS));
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

    /**
     * Usuário com a identidade confirmada no chat: no WhatsApp, pelo código no e-mail e ainda dentro do prazo; no app, o
     * dono da conversa (a sessão).
     */
    public function verified(): ?User
    {
        if ($this->isApp()) {
            return $this->owner();
        }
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
        if ($this->isSite()) {
            // O nome informado nesta conversa (o do contato pode ser de outra conversa do mesmo celular).
            return (string) ($this->name ?: ($this->contact?->name ?: 'Visitante do site'));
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

    /**
     * O número formatado ou, sem ele, o aviso de que a pessoa usa nome de usuário no WhatsApp (no app, o e-mail; no site,
     * o WhatsApp informado no chat ou, nas conversas antigas, o e-mail do formulário).
     */
    public function numberLabel(): string
    {
        if ($this->isApp()) {
            return (string) ($this->user?->email ?? 'App');
        }
        if ($this->isSite()) {
            return $this->contact?->phone ? Phone::format($this->contact->phone) : (string) ($this->contact?->email ?: 'Site');
        }
        $number = $this->phone ?: $this->wa_id;

        return $number ? Phone::format($number) : 'Sem número (nome de usuário do WhatsApp)';
    }

    public function activityLabel(): string
    {
        return $this->title();
    }
}
