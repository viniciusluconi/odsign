<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'document', 'email', 'status', 'plan_id', 'custom_limits', 'settings', 'asaas_customer_id', 'suspended_at'];

    protected $casts = ['custom_limits' => 'array', 'settings' => 'array', 'suspended_at' => 'datetime'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class)->withTrashed();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function envelopes(): HasMany
    {
        return $this->hasMany(Envelope::class);
    }

    /**
     * Assinatura em vigor: a mais recente que não está aguardando o 1º pagamento da contratação online nem cancelada.
     * Pedido cancelado (substituído ou desistido) nunca vale: com id maior, ele escondia a assinatura em vigor, que então
     * não era cancelada (aqui e no Asaas) ao trocar de plano e seguia cobrando.
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereNotIn('status', ['pending', 'canceled']));
    }

    /** Pedido da contratação online aguardando o 1º pagamento (BillingService::checkout); o plano só muda ao pagar. */
    public function pendingSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('status', 'pending'));
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Limite efetivo: personalizado da conta > plano > ilimitado (null). */
    public function limit(string $key): ?int
    {
        $custom = $this->custom_limits[$key] ?? null;
        if ($custom !== null && $custom !== '') {
            return (int) $custom;
        }

        return $this->plan?->{$key};
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }
}
