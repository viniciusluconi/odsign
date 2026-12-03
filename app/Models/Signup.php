<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cadastro público em andamento (e-mail → dados → confirmação do celular pelo WhatsApp ou código por SMS). A conta e o usuário só são criados depois do
 * código certo no celular; até lá o cadastro guarda os dados (senha já em hash) por no máximo 24 horas.
 */
class Signup extends Model
{
    public const TTL_HOURS = 24;

    // origin: de onde veio o cadastro (campanha UTM e endereço de chegada), App\Support\SignupOrigin.
    protected $fillable = ['email', 'first_name', 'last_name', 'company', 'phone', 'password', 'marketing_opt_in', 'ip', 'user_agent', 'origin', 'user_id', 'phone_verified_at', 'completed_at', 'whatsapp_message_id', 'whatsapp_answer', 'whatsapp_answered_at'];

    protected $hidden = ['password'];

    protected $casts = ['marketing_opt_in' => 'boolean', 'origin' => 'array', 'phone_verified_at' => 'datetime', 'completed_at' => 'datetime', 'whatsapp_answered_at' => 'datetime', 'password' => 'hashed'];

    /** E-mail sempre sem espaços e em minúsculas, como o do usuário que o cadastro cria. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn ($value) => is_string($value) ? mb_strtolower(trim($value)) : $value);
    }

    /** Celular sempre só com dígitos e o código do país; inválido vira vazio. */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn ($value) => Phone::normalize(is_string($value) ? $value : null));
    }

    /** Nome usado nas mensagens (o código por SMS chama a pessoa pelo primeiro nome). */
    protected function name(): Attribute
    {
        return Attribute::make(get: fn () => trim(($this->first_name ?? '').' '.($this->last_name ?? '')) ?: $this->email);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expired(): bool
    {
        return $this->created_at && $this->created_at->lt(now()->subHours(self::TTL_HOURS));
    }

    public function hasDetails(): bool
    {
        return $this->first_name && $this->last_name && $this->phone && $this->password;
    }
}
