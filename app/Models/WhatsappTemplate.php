<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use App\Services\Notifications\PlatformAlerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de mensagem (template) da conta WhatsApp Business da plataforma, espelho do que está na Meta. */
class WhatsappTemplate extends Model
{
    use HasNumericKey, LogsActivity;

    public const STATUS_LABELS = [
        'APPROVED' => 'Aprovado',
        'PENDING' => 'Em análise',
        'REJECTED' => 'Rejeitado',
        'PAUSED' => 'Pausado',
        'DISABLED' => 'Desativado',
        'IN_APPEAL' => 'Em recurso',
        'PENDING_DELETION' => 'Excluindo',
        'DELETED' => 'Excluído',
        'LIMIT_EXCEEDED' => 'Limite excedido',
        'LOCKED' => 'Bloqueado',
        'ARCHIVED' => 'Arquivado',
    ];

    /** Motivos de recusa mais comuns (os demais aparecem como a Meta envia). */
    public const REJECTION_LABELS = [
        'ABUSIVE_CONTENT' => 'Conteúdo abusivo',
        'INCORRECT_CATEGORY' => 'Categoria incorreta',
        'INVALID_FORMAT' => 'Formato inválido',
        'SCAM' => 'Suspeita de golpe',
        'TAG_CONTENT_MISMATCH' => 'Conteúdo não corresponde à categoria',
        'PROMOTIONAL' => 'Conteúdo promocional',
    ];

    public const CATEGORY_LABELS = ['AUTHENTICATION' => 'Autenticação', 'UTILITY' => 'Utilidade', 'MARKETING' => 'Marketing'];

    public const QUALITY_LABELS = ['GREEN' => 'Alta', 'YELLOW' => 'Média', 'RED' => 'Baixa', 'UNKNOWN' => 'Sem avaliação'];

    protected $fillable = ['meta_id', 'name', 'language', 'category', 'status', 'parameter_format', 'components', 'variables', 'quality', 'rejected_reason', 'status_detail', 'created_by', 'synced_at'];

    protected $casts = ['components' => 'array', 'variables' => 'array', 'synced_at' => 'datetime'];

    protected static function booted(): void
    {
        // Rejeitado, pausado, desativado ou reclassificado pela Meta (webhook ou sincronização): aviso no sino da equipe.
        static::updated(function (WhatsappTemplate $t) {
            if ($t->wasChanged('status')) {
                app(PlatformAlerts::class)->whatsappTemplate($t);
            }
            if ($t->wasChanged('category')) {
                app(PlatformAlerts::class)->whatsappTemplateReclassified($t);
            }
        });
    }

    public function actions(): HasMany
    {
        return $this->hasMany(WhatsappAction::class);
    }

    public function activityLabel(): string
    {
        return $this->name.' ('.$this->language.')';
    }

    public function isApproved(): bool
    {
        return $this->status === 'APPROVED';
    }

    /** @return array<string, mixed>|null */
    public function component(string $type): ?array
    {
        foreach ($this->components ?? [] as $c) {
            if (strtoupper((string) ($c['type'] ?? '')) === $type) {
                return $c;
            }
        }

        return null;
    }
}
