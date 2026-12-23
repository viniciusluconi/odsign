<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Services\Sms\SmsActions;
use Illuminate\Database\Eloquent\Model;

/** Configuração de uma ação do SMS da plataforma: ligada ou não e o texto (vazio = texto padrão do catálogo). */
class SmsAction extends Model
{
    use LogsActivity;

    protected $primaryKey = 'action';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['action', 'active', 'body', 'options'];

    protected $casts = ['active' => 'boolean', 'options' => 'array'];

    public function activityLabel(): string
    {
        return (string) (SmsActions::get($this->action)['label'] ?? $this->action);
    }

    /** Texto em uso: o próprio ou o padrão da ação. */
    public function text(): string
    {
        $own = trim((string) $this->body);

        return $own !== '' ? $own : (string) (SmsActions::get($this->action)['default'] ?? '');
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return data_get($this->options ?? [], $key, $default);
    }
}
