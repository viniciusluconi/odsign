<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name', 'price', 'cycle', 'max_users', 'max_envelopes_month', 'max_whatsapp_month', 'max_sms_month', 'active',
        // Site e contratação online (Superadmin › Planos › Site e contratação).
        'is_public', 'purchasable', 'sort_order', 'badge', 'description', 'benefits', 'cta_label', 'monthly_plan_id',
    ];

    /**
     * max_whatsapp_month / max_sms_month: envios pelo WhatsApp / SMS da plataforma por mês (vazio = ilimitado,
     * 0 = não incluído).
     */
    protected $casts = [
        'price' => 'decimal:2', 'active' => 'boolean', 'max_users' => 'integer', 'max_envelopes_month' => 'integer', 'max_whatsapp_month' => 'integer', 'max_sms_month' => 'integer',
        'is_public' => 'boolean', 'purchasable' => 'boolean', 'sort_order' => 'integer', 'benefits' => 'array', 'monthly_plan_id' => 'integer',
    ];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** No plano anual: o mesmo plano no ciclo mensal (site e Plano e cobrança mostram os dois num cartão só). */
    public function monthlyPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'monthly_plan_id');
    }

    /** No plano mensal: as versões anuais ligadas a ele. */
    public function yearlyPlans(): HasMany
    {
        return $this->hasMany(Plan::class, 'monthly_plan_id');
    }

    /** Pode ser contratado online agora: à venda, público, contratável e pago. */
    public function selfServiceAvailable(): bool
    {
        return $this->active && $this->is_public && $this->purchasable && ! $this->trashed() && (float) $this->price > 0;
    }

    /** Valor mensal equivalente (para MRR). */
    public function monthlyValue(): float
    {
        return $this->cycle === 'yearly' ? round((float) $this->price / 12, 2) : (float) $this->price;
    }
}
