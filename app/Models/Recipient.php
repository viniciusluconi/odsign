<?php

namespace App\Models;

use App\Services\Notifier;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Recipient extends Model
{
    use HasFactory;

    public const TYPES = [
        'signer' => 'Assinatura obrigatória',
        'in_person_signer' => 'Assinatura presencial',
        'cc' => 'Apenas cópia',
        'viewer' => 'Apenas visualização',
    ];

    public const STATUS_LABELS = [
        'created' => 'Aguardando',
        'sent' => 'Enviado',
        'delivered' => 'Visualizado',
        'signed' => 'Assinado',
        'completed' => 'Concluído',
        'declined' => 'Recusou',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'access_code'];

    protected $casts = [
        'whatsapp_auth' => 'boolean',
        'sms_auth' => 'boolean',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'consent_at' => 'datetime',
        'signed_at' => 'datetime',
        'declined_at' => 'datetime',
        'token_expires_at' => 'datetime',
    ];

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class)->withTrashed();
    }

    /** Celular (WhatsApp) sempre gravado só com dígitos e o código do país; inválido vira vazio. */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn ($value) => Phone::normalize(is_string($value) ? $value : null));
    }

    public const CHANNELS = ['email' => 'E-mail', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS'];

    /**
     * Forma de envio: a escolhida na tela Preparar (e-mail, WhatsApp ou SMS). Registros antigos, sem a escolha
     * gravada: WhatsApp quando só há celular; e-mail nos demais casos.
     */
    public function channel(): string
    {
        // Lido direto dos atributos: o método channel() tem o mesmo nome da coluna (o Eloquent o trataria como relação).
        $chosen = $this->attributes['channel'] ?? null;
        if (is_string($chosen) && isset(self::CHANNELS[$chosen])) {
            return $chosen === 'email' || $this->phone ? $chosen : 'email';
        }

        return ! $this->email && $this->phone ? 'whatsapp' : 'email';
    }

    /** Nome da forma de envio para a trilha de auditoria ("por e-mail", "por WhatsApp", "por SMS"). */
    public function channelLabel(): string
    {
        return $this->channel() === 'email' ? 'e-mail' : self::CHANNELS[$this->channel()];
    }

    /**
     * Método de identificação usado pelo participante (comprovante e verificação), ex.: "Link pessoal enviado por
     * WhatsApp com confirmação por código no WhatsApp". Ninguém assina aqui com o próprio certificado ICP-Brasil,
     * então nunca é "assinatura qualificada".
     */
    public function methodLabel(): string
    {
        $via = match ($this->channel()) {
            'whatsapp' => 'Link pessoal enviado por WhatsApp',
            'sms' => 'Link pessoal enviado por SMS',
            default => 'Link pessoal enviado por e-mail',
        };
        $confirm = array_filter([
            $this->whatsapp_auth ? 'confirmação por código no WhatsApp' : null,
            $this->sms_auth ? 'confirmação por código por SMS' : null,
            $this->access_code ? 'código de acesso' : null,
        ]);

        return $via.($confirm ? ' com '.implode(' e ', $confirm) : '');
    }

    /** Natureza do ato registrado para o participante. */
    public function actLabel(): string
    {
        return match ($this->type) {
            'cc' => 'Recebeu cópia',
            'viewer' => 'Visualização registrada',
            default => 'Assinatura eletrônica com aceite do termo',
        };
    }

    /** E-mail ou celular (forma de envio) para trilha de auditoria e certificado. */
    public function contactLabel(): string
    {
        return $this->email ?: Phone::format($this->phone);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(Field::class);
    }

    public function needsAction(): bool
    {
        return in_array($this->type, ['signer', 'in_person_signer', 'viewer'], true);
    }

    public function isDone(): bool
    {
        return in_array($this->status, ['signed', 'completed', 'declined'], true);
    }

    /** Gera um novo link seguro (token aleatório de 40 caracteres, guardado só como hash). */
    public function issueToken(int $days = 30): string
    {
        $token = Str::random(40);
        $this->forceFill([
            'token_hash' => hash('sha256', $token),
            'token_expires_at' => now()->addDays($days),
        ])->save();

        return $token;
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first();
    }

    /** Link de assinatura para e-mails: sempre a partir do APP_URL (nunca do Host da requisição). */
    public function signingUrl(string $token): string
    {
        return Notifier::url('signing.show', $token);
    }
}
