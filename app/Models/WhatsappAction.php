<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Services\WhatsApp\WhatsAppActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modelo escolhido para cada ação da plataforma (lembrete, código, convite, recuperação de senha...). */
class WhatsappAction extends Model
{
    use LogsActivity;

    protected $primaryKey = 'action';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['action', 'whatsapp_template_id', 'active', 'mapping', 'options'];

    protected $casts = ['active' => 'boolean', 'mapping' => 'array', 'options' => 'array'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsappTemplate::class, 'whatsapp_template_id');
    }

    public function activityLabel(): string
    {
        return 'Ação WhatsApp: '.(WhatsAppActions::get($this->action)['label'] ?? $this->action);
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }
}
