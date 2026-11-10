<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, LogsActivity, Notifiable, SoftDeletes;

    public const ROLES = ['admin' => 'Administrador', 'sender' => 'Remetente', 'viewer' => 'Visualizador'];

    protected $fillable = ['account_id', 'name', 'email', 'password', 'role', 'is_superadmin', 'status', 'timezone', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_superadmin' => 'boolean',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(UserSignature::class);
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

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }
}
