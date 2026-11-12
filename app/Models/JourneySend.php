<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma etapa da jornada de relacionamento para um usuário (boas-vindas, primeiro envio, limite do plano...): agendada,
 * enviada, no grupo de controle, descartada ou com falha. (user_id, step, reference) é único: a mesma etapa não sai
 * duas vezes para a mesma ocorrência. O código identifica os cliques nos botões (APP_URL/w/{código}{botão}).
 */
class JourneySend extends Model
{
    public const STATUS_LABELS = [
        'scheduled' => 'Agendada',
        'sent' => 'Enviada',
        'control' => 'Grupo de controle',
        'skipped' => 'Não enviada',
        'failed' => 'Falhou',
    ];

    protected $fillable = ['user_id', 'account_id', 'step', 'reference', 'due_at', 'status', 'reason', 'whatsapp_message_id', 'code', 'links', 'clicks', 'clicked_at', 'reply', 'replied_at', 'attempts', 'sent_at'];

    protected $casts = ['due_at' => 'datetime', 'clicked_at' => 'datetime', 'replied_at' => 'datetime', 'sent_at' => 'datetime', 'links' => 'array', 'clicks' => 'integer', 'attempts' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }
}
