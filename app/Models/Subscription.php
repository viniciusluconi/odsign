<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use LogsActivity;

    public const STATUS_LABELS = ['active' => 'Ativa', 'overdue' => 'Inadimplente', 'canceled' => 'Cancelada', 'courtesy' => 'Cortesia', 'pending' => 'Aguardando pagamento'];

    protected $fillable = ['account_id', 'plan_id', 'status', 'value', 'discount', 'courtesy', 'billing_type', 'next_due_date', 'asaas_subscription_id'];

    protected $casts = ['value' => 'decimal:2', 'discount' => 'decimal:2', 'courtesy' => 'boolean', 'next_due_date' => 'date'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class)->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function effectiveValue(): float
    {
        return $this->courtesy ? 0.0 : max(0, (float) $this->value - (float) $this->discount);
    }

    public function activityLabel(): string
    {
        return 'Assinatura #'.$this->id;
    }
}
