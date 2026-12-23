<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasNumericKey, LogsActivity;

    public const STATUS_LABELS = ['pending' => 'Pendente', 'received' => 'Paga', 'overdue' => 'Vencida', 'canceled' => 'Cancelada', 'refunded' => 'Estornada'];

    protected $fillable = ['account_id', 'subscription_id', 'value', 'due_date', 'status', 'billing_type', 'description', 'invoice_url', 'asaas_payment_id', 'paid_at'];

    protected $casts = ['value' => 'decimal:2', 'due_date' => 'date', 'paid_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function activityLabel(): string
    {
        return 'Cobrança #'.$this->id.' R$ '.number_format((float) $this->value, 2, ',', '.');
    }
}
