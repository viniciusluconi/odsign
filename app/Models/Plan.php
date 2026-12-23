<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory, HasNumericKey, LogsActivity;

    /** Maior valor em reais (planos, descontos e cobranças) e maior limite mensal que as telas aceitam: cabem nas colunas. */
    public const MAX_PRICE = 99999999.99;

    public const MAX_LIMIT = 1000000;

    /** Os limites do plano e da conta (custom_limits), com o nome que têm nas telas. */
    public const LIMITS = ['max_users' => 'usuários', 'max_envelopes_month' => 'envelopes por mês', 'max_whatsapp_month' => 'WhatsApp por mês', 'max_sms_month' => 'SMS por mês'];

    protected $fillable = [
        'name', 'price', 'discount_pct', 'trial_days', 'cycle', 'max_users', 'max_envelopes_month', 'max_whatsapp_month', 'max_sms_month', 'active',
        // Site e contratação online (Superadmin › Planos › Site e contratação).
        'is_public', 'purchasable', 'sort_order', 'badge', 'description', 'benefits', 'cta_label', 'monthly_plan_id',
    ];

    /**
     * max_whatsapp_month / max_sms_month: envios pelo WhatsApp / SMS da plataforma por mês (vazio = ilimitado,
     * 0 = não incluído). discount_pct: desconto em % sobre o preço (0 = sem desconto); trial_days: no plano pago, dias de
     * teste grátis sem cartão (0 = o plano não oferece teste); no gratuito, por quantos dias ele vale (freeDays).
     */
    protected $casts = [
        'price' => 'decimal:2', 'discount_pct' => 'integer', 'trial_days' => 'integer', 'active' => 'boolean', 'max_users' => 'integer', 'max_envelopes_month' => 'integer', 'max_whatsapp_month' => 'integer', 'max_sms_month' => 'integer',
        'is_public' => 'boolean', 'purchasable' => 'boolean', 'sort_order' => 'integer', 'benefits' => 'array', 'monthly_plan_id' => 'integer',
    ];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** Pode ser contratado online agora: à venda, público, contratável e pago. */
    public function selfServiceAvailable(): bool
    {
        return $this->active && $this->is_public && $this->purchasable && (float) $this->price > 0;
    }

    /** Desconto do plano em reais (price × discount_pct, em centavos). */
    public function discountAmount(): float
    {
        $pct = max(0, min(99, (int) $this->discount_pct));

        return round((float) $this->price * $pct / 100, 2);
    }

    /**
     * Preço com o desconto do plano: o que a contratação online cobra a cada ciclo e o que o site e o app mostram. O
     * preço de tabela (price) segue nos indicadores do Superadmin ("preço de tabela × contas").
     */
    public function effectivePrice(): float
    {
        return round((float) $this->price - $this->discountAmount(), 2);
    }

    /** Duração do plano gratuito quando os dias não foram preenchidos (um ano desde 30/11/2026). */
    public const DEFAULT_FREE_DAYS = 365;

    /**
     * Plano gratuito de entrada (o Starter, "Experimente grátis"): preço zero, menos o Interno (da operação). Vale
     * freeDays() dias, só no cadastro e uma vez por conta; no fim, sem um plano pago, a conta é suspensa até contratar.
     */
    public function freeLimited(): bool
    {
        return (float) $this->price <= 0 && $this->name !== PlanCatalogSeeder::PROTECTED;
    }

    /** No plano gratuito, por quantos dias ele vale para a conta (o campo dos dias de teste; padrão DEFAULT_FREE_DAYS). */
    public function freeDays(): int
    {
        return (int) $this->trial_days > 0 ? (int) $this->trial_days : self::DEFAULT_FREE_DAYS;
    }

    /** Oferece teste grátis: dias configurados num plano pago (0 = sem teste). */
    public function hasTrial(): bool
    {
        return (int) $this->trial_days > 0 && (float) $this->price > 0;
    }

    /** Valor mensal equivalente (para MRR). */
    public function monthlyValue(): float
    {
        return $this->cycle === 'yearly' ? round((float) $this->price / 12, 2) : (float) $this->price;
    }
}
