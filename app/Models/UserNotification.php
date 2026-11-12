<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso da central de notificações (sino do cabeçalho). Pertence ao usuário, sem escopo de conta (os avisos da
 * plataforma vão para a equipe do Superadmin). Título, texto e link saem do catálogo a partir de `data`
 * (NotificationCatalog::present). `created_at` é o momento do último evento: um aviso agrupado sobe para o topo.
 */
class UserNotification extends Model
{
    protected $fillable = ['user_id', 'type', 'category', 'subject_type', 'subject_id', 'group_key', 'data', 'seen_at', 'read_at', 'archived_at', 'created_at'];

    protected $casts = ['data' => 'array', 'seen_at' => 'datetime', 'read_at' => 'datetime', 'archived_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Caixa de entrada: tudo o que não foi arquivado. */
    public function scopeInbox(Builder $q): Builder
    {
        return $q->whereNull('archived_at');
    }

    public function scopeUnread(Builder $q): Builder
    {
        return $q->whereNull('archived_at')->whereNull('read_at');
    }

    /** Contador do sino: não lidas que a pessoa ainda não viu no painel. */
    public function scopeUnseen(Builder $q): Builder
    {
        return $q->whereNull('archived_at')->whereNull('read_at')->whereNull('seen_at');
    }
}
