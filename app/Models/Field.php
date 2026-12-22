<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Field extends Model
{
    use HasNumericKey;

    public const TYPES = [
        'signature' => ['label' => 'Assinatura', 'w' => 120, 'h' => 40],
        'initials' => ['label' => 'Iniciais', 'w' => 60, 'h' => 36],
        'date_signed' => ['label' => 'Data da assinatura', 'w' => 110, 'h' => 18],
        'name' => ['label' => 'Nome', 'w' => 150, 'h' => 18],
        'email' => ['label' => 'E-mail', 'w' => 170, 'h' => 18],
        'company' => ['label' => 'Empresa', 'w' => 150, 'h' => 18],
        'title' => ['label' => 'Cargo', 'w' => 120, 'h' => 18],
        'text' => ['label' => 'Texto', 'w' => 140, 'h' => 20],
        'number' => ['label' => 'Número', 'w' => 90, 'h' => 20],
        'checkbox' => ['label' => 'Caixa de seleção', 'w' => 14, 'h' => 14],
        'dropdown' => ['label' => 'Menu suspenso', 'w' => 130, 'h' => 20],
        'radio' => ['label' => 'Botão de opção', 'w' => 14, 'h' => 14],
        'approve' => ['label' => 'Aprovar', 'w' => 80, 'h' => 24],
        'decline' => ['label' => 'Recusar', 'w' => 80, 'h' => 24],
        'note' => ['label' => 'Nota', 'w' => 160, 'h' => 40],
        'attachment' => ['label' => 'Anexo', 'w' => 30, 'h' => 30],
    ];

    /** Tipos preenchidos automaticamente na conclusão. */
    public const AUTO = ['date_signed', 'name', 'email'];

    protected $guarded = ['id'];

    protected $casts = [
        'required' => 'boolean',
        'read_only' => 'boolean',
        'options' => 'array',
        'x' => 'float',
        'y' => 'float',
        'width' => 'float',
        'height' => 'float',
        'filled_at' => 'datetime',
    ];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isFilled(): bool
    {
        return $this->value !== null && $this->value !== '';
    }
}
