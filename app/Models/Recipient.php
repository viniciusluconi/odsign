<?php

namespace App\Models;

use App\Services\Notifier;
use App\Support\Phone;
use App\Support\TaxId;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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

    protected $hidden = ['token_hash', 'access_code', 'tax_id'];

    protected $casts = [
        'whatsapp_auth' => 'boolean',
        'sms_auth' => 'boolean',
        'require_tax_id' => 'boolean',
        'save_contact' => 'boolean',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'consent_at' => 'datetime',
        'signed_at' => 'datetime',
        'declined_at' => 'datetime',
        'token_expires_at' => 'datetime',
        'previous_token_expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Link revogado (correção, anulação, expiração): o anterior guardado na conclusão também deixa de valer.
        static::saving(function (Recipient $r) {
            if ($r->isDirty('token_hash') && $r->token_hash === null) {
                $r->previous_token_hash = null;
                $r->previous_token_expires_at = null;
            }
        });
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class)->withTrashed();
    }

    /** Contato da agenda da conta ligado ao destinatário em Preparar (App\Services\ContactBook). */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** Celular (WhatsApp) sempre gravado só com dígitos e o código do país; inválido vira vazio. */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn ($value) => Phone::normalize(is_string($value) ? $value : null));
    }

    public const CHANNELS = ['email' => 'E-mail', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS'];

    /**
     * Forma de autenticação do signatário, escolhida em Preparar ao lado da forma de envio. A assinatura vai para a
     * trilha de assinaturas anexada ao documento final (não há campos a posicionar).
     */
    public const AUTH_METHODS = [
        'link' => 'Link pessoal',
        'signature' => 'Assinatura manuscrita',
        'email' => 'Token por e-mail',
        'sms' => 'Token por SMS',
        'whatsapp' => 'Token pelo WhatsApp',
        'document' => 'Documento pessoal',
        'selfie' => 'Selfie com documento',
    ];

    /** Formas que guardam fotos (identity_documents): frente e verso do documento, ou a selfie com o documento. */
    public const PHOTO_METHODS = ['document', 'selfie'];

    /** Formas com token de 6 dígitos pedido na hora de assinar => canal do código. */
    public const TOKEN_METHODS = ['email' => 'e-mail', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    /** Tipos que assinam (e por isso têm forma de autenticação). */
    public const SIGNER_TYPES = ['signer', 'in_person_signer'];

    /**
     * Tamanho do token do link pessoal: 11 caracteres base62 = 65,5 bits de entropia, o menor tamanho acima do mínimo
     * de 64 bits da OWASP para identificadores secretos (o link vale como credencial; ainda há validade e limite de
     * tentativas por IP).
     */
    public const TOKEN_LENGTH = 11;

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
        $auth = match ($this->authMethod()) {
            'link' => 'assinatura confirmada pelo link pessoal',
            'signature' => 'assinatura manuscrita desenhada na tela',
            'email' => 'assinatura confirmada por token enviado por e-mail',
            'sms' => 'assinatura confirmada por token enviado por SMS',
            'whatsapp' => 'assinatura confirmada por token enviado pelo WhatsApp',
            'document' => 'documento pessoal (frente e verso) fotografado pela câmera',
            'selfie' => 'selfie com o documento pessoal fotografada pela câmera frontal',
            default => null,
        };
        if ($this->requiresTaxId() && $this->tax_id) {
            $auth = ($auth ? $auth.'; ' : '').TaxId::label($this->tax_id).' informado antes de assinar';
        }

        return $via.($confirm ? ' com '.implode(' e ', $confirm) : '').($auth ? '; '.$auth : '');
    }

    /**
     * Forma de autenticação na assinatura. Null: quem não assina (cópia, visualização) ou destinatário anterior a esta
     * opção, que assina pelos campos posicionados no documento (fluxo antigo).
     */
    public function authMethod(): ?string
    {
        $method = $this->attributes['auth_method'] ?? null;

        return $this->signs() && is_string($method) && isset(self::AUTH_METHODS[$method]) ? $method : null;
    }

    public function signs(): bool
    {
        return in_array($this->type, self::SIGNER_TYPES, true);
    }

    /**
     * O remetente pediu o CPF ou o CNPJ antes da assinatura (opção marcada por padrão em Preparar). Destinatário
     * anterior à opção (nulo) não é perguntado.
     */
    public function requiresTaxId(): bool
    {
        return $this->signs() && $this->require_tax_id === true;
    }

    /** "CPF: 123.456.789-09" ou "CNPJ: 12.345.678/0001-95" (vazio sem número informado). */
    public function taxIdLine(): string
    {
        return $this->tax_id ? TaxId::label($this->tax_id).': '.TaxId::format($this->tax_id) : '';
    }

    /** Token de 6 dígitos pedido na hora de assinar: por e-mail ou pelo celular (SMS ou WhatsApp). */
    public function usesToken(): bool
    {
        return isset(self::TOKEN_METHODS[(string) $this->authMethod()]);
    }

    /** Token pelo celular (SMS ou WhatsApp): exige o celular do destinatário. */
    public function usesMobileToken(): bool
    {
        return in_array($this->authMethod(), ['sms', 'whatsapp'], true);
    }

    /** Para onde vai o token de assinatura: o e-mail (token por e-mail) ou o celular (SMS e WhatsApp). */
    public function tokenDestination(): ?string
    {
        if (! $this->usesToken()) {
            return null;
        }

        return $this->authMethod() === 'email' ? ($this->email ?: null) : ($this->phone ?: null);
    }

    /** Destino do token parcialmente oculto, para a tela de assinatura e a trilha. */
    public function tokenDestinationMasked(): string
    {
        return $this->authMethod() === 'email' ? self::maskEmail($this->email) : Phone::mask($this->phone);
    }

    /** "ma***@empresa.com.br": as duas primeiras letras do usuário e o domínio. */
    public static function maskEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return '';
        }
        [$user, $domain] = explode('@', $email, 2);

        return mb_substr($user, 0, min(2, max(1, mb_strlen($user) - 1))).'***@'.$domain;
    }

    public function authLabel(): ?string
    {
        $method = $this->authMethod();

        return $method ? self::AUTH_METHODS[$method] : null;
    }

    /** Como a assinatura foi autenticada, para a trilha de assinaturas e o comprovante. */
    public function authEvidence(): ?string
    {
        return match ($this->authMethod()) {
            'link' => 'Acesso pelo link pessoal enviado por '.$this->channelLabel().' e assinatura confirmada na tela',
            'signature' => 'Assinatura manuscrita desenhada na tela',
            'email' => 'Token de 6 dígitos enviado por e-mail para '.self::maskEmail($this->email).' e confirmado na assinatura',
            'sms' => 'Token de 6 dígitos enviado por SMS para '.Phone::mask($this->phone).' e confirmado na assinatura',
            'whatsapp' => 'Token de 6 dígitos enviado pelo WhatsApp para '.Phone::mask($this->phone).' e confirmado na assinatura',
            'document' => $this->documentEvidence(),
            'selfie' => $this->selfieEvidence(),
            default => null,
        };
    }

    protected function documentEvidence(): string
    {
        $docs = $this->relationLoaded('identityDocuments') ? $this->identityDocuments : $this->identityDocuments()->get();
        $front = $docs->firstWhere('side', 'front');
        $type = $front?->typeLabel();

        return 'Documento pessoal'.($type ? " ({$type})" : '').': frente e verso fotografados pela câmera do navegador e reconhecidos como documento de identificação';
    }

    /** O tipo reconhecido pelo texto impresso, quando lido; senão, o que o signatário escolheu. */
    protected function selfieEvidence(): string
    {
        $docs = $this->relationLoaded('identityDocuments') ? $this->identityDocuments : $this->identityDocuments()->get();
        $selfie = $docs->firstWhere('side', 'selfie');
        $type = $selfie ? ($selfie->recognized_type ? $selfie->typeLabel().' reconhecido pelo texto impresso' : $selfie->typeLabel()) : null;

        return 'Selfie com o documento pessoal'.($type ? " ({$type})" : '').': rosto e documento fotografados juntos pela câmera frontal do navegador, com o rosto detectado na moldura e o documento ao lado';
    }

    public function identityDocuments(): HasMany
    {
        return $this->hasMany(IdentityDocument::class)->orderByRaw("CASE side WHEN 'front' THEN 0 WHEN 'back' THEN 1 ELSE 2 END");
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

    /**
     * Gera um novo link seguro: token aleatório (CSPRNG) de TOKEN_LENGTH caracteres, guardado só como hash. Também é o
     * código do link curto (ods.li/{token}); os tokens antigos, de 40 caracteres, valem até expirar.
     *
     * O novo link substitui o anterior (reenvio, correção, lembrete). $keepCurrent (só na conclusão do envelope): o
     * link atual continua valendo até a própria validade, para quem acabou de assinar seguir na mesma página até ver
     * o documento concluído, enquanto o novo vai no e-mail com a via assinada.
     */
    public function issueToken(int $days = 30, bool $keepCurrent = false): string
    {
        do {
            $token = Str::random(self::TOKEN_LENGTH);
            $hash = hash('sha256', $token);
        } while (static::withoutGlobalScopes()->where(fn ($q) => $q->where('token_hash', $hash)->orWhere('previous_token_hash', $hash))->exists());
        $keep = $keepCurrent && $this->token_hash && ! $this->token_expires_at?->isPast();
        $this->forceFill([
            'previous_token_hash' => $keep ? $this->token_hash : null,
            'previous_token_expires_at' => $keep ? $this->token_expires_at : null,
            'token_hash' => $hash,
            'token_expires_at' => now()->addDays($days),
        ])->save();

        return $token;
    }

    public static function findByToken(string $token): ?self
    {
        $hash = hash('sha256', $token);

        return static::where('token_hash', $hash)->first() ?? static::where('previous_token_hash', $hash)->first();
    }

    /** Validade do link informado (o atual ou o anterior guardado na conclusão). */
    public function tokenExpiresAt(string $token): ?Carbon
    {
        return hash_equals((string) $this->previous_token_hash, hash('sha256', $token)) ? $this->previous_token_expires_at : $this->token_expires_at;
    }

    /** Link de assinatura para e-mails: sempre a partir do APP_URL (nunca do Host da requisição). */
    public function signingUrl(string $token): string
    {
        return Notifier::url('signing.show', $token);
    }
}
