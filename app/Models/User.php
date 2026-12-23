<?php

namespace App\Models;

use App\Jobs\RevokeAppleSignIn;
use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use App\Services\Firebase\FirebaseMirror;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Support\Avatar;
use App\Support\NameSearch;
use App\Support\Phone;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasNumericKey, LogsActivity, Notifiable;

    public const ROLES = ['admin' => 'Administrador', 'sender' => 'Remetente', 'viewer' => 'Visualizador'];

    protected $fillable = ['account_id', 'name', 'email', 'phone', 'password', 'role', 'is_superadmin', 'status', 'timezone', 'last_login_at', 'notification_preferences'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'firebase_synced_at' => 'datetime',
            'tokens_valid_after' => 'datetime',
            // Último convite com o link para criar a senha (App\Services\Auth\PasswordLinks).
            'invited_at' => 'datetime',
            // Troca do e-mail de login aguardando o link enviado ao endereço novo (App\Services\Auth\EmailChanges).
            'pending_email_at' => 'datetime',
            'password' => 'hashed',
            'phone_verified_at' => 'datetime',
            'is_superadmin' => 'boolean',
            // Oposição ao envio das conversões ao Google Ads (ConversionTracker).
            'ad_tracking_opt_out_at' => 'datetime',
            'notification_preferences' => 'array',
            'send_choice' => 'array',
            'onboarding_dismissed_at' => 'datetime',
            // Verificação em duas etapas (App\Services\Auth\TwoFactor): segredo cifrado e só os hashes dos códigos de recuperação.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $alertAdmin = static function (User $user): void {
            if ($user->isAdmin()) {
                DB::afterCommit(fn () => NotificationCenter::safely(
                    fn () => app(PlatformAlerts::class)->security('admin', $user->id)
                ));
            }
        };
        static::created($alertAdmin);
        // Espelho no Firebase Authentication (Fase 1, docs/integracoes/firebase-auth.md): pela fila, só se ligado.
        static::created(fn (User $user) => app(FirebaseMirror::class)->queue($user));
        static::updated(function (User $user) {
            if ($user->wasChanged(FirebaseMirror::FIELDS)) {
                app(FirebaseMirror::class)->queue($user);
            }
        });
        static::deleting(fn (User $user) => app(FirebaseMirror::class)->forget($user));
        static::updated(static function (User $user) use ($alertAdmin) {
            if (($user->wasChanged('role') && $user->role === 'admin') || ($user->wasChanged('is_superadmin') && $user->is_superadmin)) {
                $alertAdmin($user);
            }
            // Movida para outra conta: nada da conta anterior continua no sino dela.
            if ($user->wasChanged('account_id')) {
                app(NotificationCenter::class)->forgetAccount($user);
            }
        });

        // Usuário excluído com Iniciar sessão com a Apple: revoga o acesso na Apple (App Store, regra 5.1.1(v)).
        // A exclusão é definitiva e o vínculo sai junto (cascata): o token é lido antes e vai no job, cifrado.
        static::deleting(function (User $u) {
            $u->identities()->where('provider', UserIdentity::APPLE)->whereNotNull('secret')->get()
                ->each(fn (UserIdentity $i) => RevokeAppleSignIn::dispatch($i->secret)->afterCommit());
        });

        // Número ou e-mail trocado sem o código (admin, Superadmin): precisa ser confirmado de novo.
        static::updating(function (User $u) {
            foreach (['phone' => 'phone_verified_at', 'email' => 'email_verified_at'] as $contact => $verified) {
                if ($u->isDirty($contact) && ! $u->isDirty($verified)) {
                    $u->{$verified} = null;
                }
            }
            // O convite foi para o endereço antigo, e o link dele não vale mais (PasswordLinks::stamp).
            if ($u->isDirty('email') && ! $u->isDirty('invited_at')) {
                $u->invited_at = null;
            }
        });
    }

    /** E-mail de login (e o pedido de troca) sempre sem espaços e em minúsculas: "Ana@Empresa.test" é a mesma conta. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn ($value) => is_string($value) ? mb_strtolower(trim($value)) : $value);
    }

    protected function pendingEmail(): Attribute
    {
        return Attribute::make(set: fn ($value) => is_string($value) ? mb_strtolower(trim($value)) : $value);
    }

    /**
     * Celular (WhatsApp) gravado só com dígitos e o código do país; inválido vira vazio. O que a pessoa digitou é lido uma vez
     * só, no formulário (Phone::normalize): aqui já chega com o código do país, que pode ser outro.
     */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn ($value) => Phone::stored(is_string($value) ? $value : null));
    }

    /** Pesquisa de Usuários, como a de Contatos: o nome sem diferença de acentos, o e-mail e, sem letras, o celular. */
    public function scopeSearch(Builder $q, string $text): Builder
    {
        $digits = (string) preg_replace('/\D+/', '', $text);

        return $q->where(fn ($w) => $w->where(fn ($n) => NameSearch::apply($n, $text))->orWhereLike('email', '%'.addcslashes($text, '%_\\').'%')
            ->when(strlen($digits) >= 3 && ! preg_match('/[\p{L}@_]/u', $text), fn ($p) => $p->orWhereLike('phone', "%{$digits}%")));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(UserSignature::class);
    }

    /** Vínculos de login externo (Continuar com o Google). */
    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    public function defaultSignature(): ?UserSignature
    {
        return $this->signatures()->where('is_default', true)->latest()->first();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' || $this->is_superadmin;
    }

    public function canSend(): bool
    {
        return in_array($this->role, ['admin', 'sender'], true) || $this->is_superadmin;
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && (! $this->account || $this->account->status === 'active' || $this->is_superadmin);
    }

    /**
     * Pode entrar no app: ativo ou administrador de conta suspensa aguardando um plano pago (entra só para contratar, ver
     * SetTenant). A API continua usando isActive: conta suspensa não usa token.
     */
    public function canSignIn(): bool
    {
        return $this->isActive() || ($this->status === 'active' && $this->role === 'admin' && (bool) $this->account?->awaitingPlan());
    }

    /** Por que não entra (chave de LoginController::NOTICES) ou null: bloqueado, plano (conta aguardando plano) ou suspensa. */
    public function signInRefusal(): ?string
    {
        return match (true) {
            $this->canSignIn() => null,
            $this->status === 'blocked' => 'bloqueado',
            (bool) $this->account?->awaitingPlan() => 'plano',
            default => 'suspensa',
        };
    }

    public function avatarUrl(): ?string
    {
        return Avatar::url($this);
    }

    /**
     * E-mail de redefinição de senha (esqueci a senha e Superadmin › Usuários): em português, com o mesmo layout
     * dos demais e-mails, link a partir do APP_URL e envio na hora (Notifier::plainNow: a pessoa espera o link na tela; se falhar, vai pela fila).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
        app(Notifier::class)->plainNow(
            $this->email,
            'Redefinição de senha — '.config('app.name'),
            'Criar uma nova senha',
            ["Olá, {$this->name}.", 'Recebemos um pedido para criar uma nova senha para a sua conta.', "O link vale por {$minutes} minutos e só pode ser usado uma vez."],
            'Criar nova senha',
            Notifier::url('password.reset', ['token' => $token, 'email' => $this->email]),
            'Se você não pediu a troca de senha, ignore este e-mail: a senha atual continua valendo. Não encaminhe este e-mail nem o link para outras pessoas.',
            ['icon' => 'codigo', 'lead' => "Use o botão abaixo para escolher uma nova senha. O link vale por {$minutes} minutos.", 'noteTitle' => 'Não foi você?', 'validUntil' => now()->addMinutes($minutes)->getTimestamp()],
        );
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }
}
