<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\LogsActivity;
use App\Support\Dates;
use App\Support\NameSearch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Envelope extends Model
{
    use BelongsToAccount, HasFactory, HasUuids, LogsActivity;

    public const STATUS_LABELS = [
        'created' => 'Rascunho',
        'sent' => 'Em curso',
        'delivered' => 'Em curso',
        'correct' => 'A corrigir',
        'completed' => 'Concluído',
        'declined' => 'Recusado',
        'voided' => 'Anulado',
        'expired' => 'Expirado',
    ];

    public const IN_PROGRESS = ['sent', 'delivered', 'correct'];

    /** Situações em que alguém pode assinar. Concluído, recusado, anulado e expirado são finais: nada sai delas. */
    public const SIGNABLE = ['sent', 'delivered'];

    protected $guarded = ['id', 'account_id'];

    protected $casts = [
        'is_template' => 'boolean',
        'signing_order_enabled' => 'boolean',
        'reminder_enabled' => 'boolean',
        'expire_enabled' => 'boolean',
        'expire_warned' => 'boolean',
        'allow_reassign' => 'boolean',
        'allow_comments' => 'boolean',
        'envelope_id_stamping' => 'boolean',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'completed_at' => 'datetime',
        'voided_at' => 'datetime',
        'declined_at' => 'datetime',
        'status_changed_at' => 'datetime',
        'expires_at' => 'datetime',
        'last_reminder_at' => 'datetime',
        'template_last_used_at' => 'datetime',
        // Preencher com IA: a leitura em curso ou a última (só as sugestões; App\Services\Ai\AiReadings), apagada no envio.
        'ai_extraction' => 'array',
        // Link público de teste (App\Services\SigningTestLinks): a página ganha o Começar de novo e nenhum aviso sai.
        'test_link' => 'boolean',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Quem recebe os avisos do envelope, no sino e por e-mail: quem enviou, enquanto está ativo nesta conta; sem ele, o
     * administrador ativo mais antigo. Nos links de teste, ninguém.
     */
    public function watcher(): ?User
    {
        if ($this->test_link) {
            return null;
        }
        $sender = $this->sender;
        if ($sender?->status === 'active' && (int) $sender->account_id === (int) $this->account_id) {
            return $sender;
        }

        return User::where('account_id', $this->account_id)->where('role', 'admin')->where('status', 'active')->orderBy('id')->first();
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderBy('order');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(Recipient::class)->orderBy('routing_order')->orderBy('id');
    }

    /** Na ordem em que foram postos: sem ela, o PostgreSQL devolve por último o campo que acabou de ser gravado. */
    public function fields(): HasMany
    {
        return $this->hasMany(Field::class)->orderBy('id');
    }

    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** Carimbo do tempo do contrato final e selo ICP-Brasil do comprovante (no máximo um de cada). */
    public function proofs(): HasMany
    {
        return $this->hasMany(EnvelopeProof::class);
    }

    public function proof(string $kind): ?EnvelopeProof
    {
        return $this->proofs->firstWhere('kind', $kind);
    }

    /** Há prova emitida e verificada (o download combinado vira ZIP para não recompor os PDFs). */
    public function hasIssuedProofs(): bool
    {
        return $this->proofs->contains(fn (EnvelopeProof $p) => $p->isIssued());
    }

    public function scopeEnvelopes(Builder $q): Builder
    {
        return $q->where('is_template', false);
    }

    public function scopeTemplates(Builder $q): Builder
    {
        return $q->where('is_template', true);
    }

    /** Envelopes que o usuário enviou ou recebeu (rascunhos alheios não contam como recebidos). */
    public function scopeOwnOrReceived(Builder $q, User $user): Builder
    {
        return $q->where(fn ($w) => $w->where('sender_id', $user->id)
            ->orWhereHas('recipients', fn ($r) => $r->where('email', $user->email)->where('status', '!=', 'created')));
    }

    /**
     * Pesquisa de envelopes, a mesma na lista, no cabeçalho, nos apps e no atendimento: o assunto, o nome ou o e-mail de quem
     * está nele e o ID do envelope.
     */
    public function scopeMatching(Builder $q, string $text): Builder
    {
        $like = '%'.addcslashes($text, '%_\\').'%';

        return $q->where(fn ($w) => $w->where(fn ($s) => NameSearch::apply($s, $text, 'subject'))
            ->when(Str::isUuid($text), fn ($i) => $i->orWhere('id', $text))
            ->orWhereHas('recipients', fn ($r) => $r->where(fn ($p) => $p->where(fn ($n) => NameSearch::apply($n, $text))->orWhereLike('email', $like))));
    }

    /** Pesquisa de modelos: o nome ou a descrição. */
    public function scopeTemplatesMatching(Builder $q, string $text): Builder
    {
        return $q->where(fn ($w) => $w->where(fn ($n) => NameSearch::apply($n, $text, 'template_name'))
            ->orWhere(fn ($d) => NameSearch::apply($d, $text, 'template_description')));
    }

    /** Mesma regra de `visibleTo()`, como filtro de consulta. */
    public function scopeVisibleFor(Builder $q, User $user): Builder
    {
        // Só os da conta da pessoa: sem conta, nenhum, porque não há tenant para separar as contas.
        $q->where($q->qualifyColumn('account_id'), $user->account_id);

        return $user->is_superadmin || in_array($user->role, ['admin', 'viewer'], true) ? $q : $q->ownOrReceived($user);
    }

    public function isDraft(): bool
    {
        return $this->status === 'created';
    }

    public function isInProgress(): bool
    {
        return in_array($this->status, self::IN_PROGRESS, true);
    }

    /**
     * Último instante em que dá para assinar: o fim do dia do prazo, no horário de Brasília. As mensagens e as telas dizem só a
     * data ("Disponível até 06/03/2027"), e o dia informado vale inteiro. null: sem prazo.
     */
    public function deadline(): ?CarbonInterface
    {
        return $this->expires_at ? Dates::local($this->expires_at)->endOfDay()->utc() : null;
    }

    /**
     * Trava a linha do envelope até o fim da transação e lê a situação gravada agora. Assinar, recusar, anular, corrigir,
     * expirar e concluir passam por aqui antes de gravar: vale quem chegou primeiro, e o outro vê a situação nova em vez de
     * escrever por cima dela com a que leu no começo da requisição. No PostgreSQL, a trava é a que não segura os registros na
     * trilha (a chave estrangeira deles lê esta linha): quem abre o documento não espera outra pessoa assinar ou concluir.
     */
    public function lockStatus(): string
    {
        $query = static::withoutGlobalScopes()->whereKey($this->getKey());
        $status = (string) $query->lock($query->getConnection()->getDriverName() === 'pgsql' ? 'for no key update' : true)->value('status');
        $this->setAttribute('status', $status)->syncOriginalAttribute('status');

        return $status;
    }

    /**
     * Mesma regra de visibilidade da listagem (EnvelopeController::query): admin, visualizador e superadmin veem a conta toda;
     * os demais, o que enviaram e o que receberam. Modelos são compartilhados na conta. O isolamento entre contas vem do tenant.
     */
    public function visibleTo(User $user): bool
    {
        if ($this->is_template || $user->is_superadmin || in_array($user->role, ['admin', 'viewer'], true) || $this->sender_id === $user->id) {
            return true;
        }

        return $this->recipients()->where('email', $user->email)->where('status', '!=', 'created')->exists();
    }

    public function isEditable(): bool
    {
        return $this->is_template || in_array($this->status, ['created', 'correct'], true);
    }

    /** Alguém assina neste envelope? O que só tem cópias ou visualizadores é concluído sem assinatura nenhuma. */
    public function hasSigners(): bool
    {
        return $this->recipients->contains(fn (Recipient $r) => $r->signs());
    }

    /** Outra pessoa do envelope recebe no mesmo e-mail ou celular (casal, sócios): o nome diz de quem é cada link. */
    public function sharesContact(Recipient $r): bool
    {
        return $this->recipients->contains(fn (Recipient $o) => $o->id !== $r->id && (($r->email && strcasecmp((string) $o->email, $r->email) === 0) || ($r->phone && $o->phone === $r->phone)));
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** O que a IA leu do documento não vai para o registro de atividades: lá fica só a contagem (App\Jobs\ExtractRecipients). */
    public function activityChanges(array $changes): array
    {
        unset($changes['ai_extraction']);

        return $changes;
    }

    public function activityLabel(): string
    {
        return $this->is_template ? (string) $this->template_name : (string) $this->subject;
    }
}
