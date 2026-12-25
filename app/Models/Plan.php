<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Plan extends Model
{
    use HasFactory, HasNumericKey, LogsActivity;

    /** Maior valor em reais (planos, descontos e cobranças) e maior limite mensal que as telas aceitam: cabem nas colunas. */
    public const MAX_PRICE = 99999999.99;

    public const MAX_LIMIT = 1000000;

    /** Os limites do plano e da conta (custom_limits), com o nome que têm nas telas. */
    public const LIMITS = ['max_users' => 'usuários', 'max_envelopes_month' => 'envelopes por mês', 'max_whatsapp_month' => 'WhatsApp por mês', 'max_sms_month' => 'SMS por mês',
        'max_short_links_month' => 'links curtos por mês', 'max_custom_links' => 'finais personalizados'];

    protected $fillable = [
        'name', 'price', 'discount_pct', 'trial_days', 'cycle', 'max_users', 'max_envelopes_month', 'max_whatsapp_month', 'max_sms_month', 'max_short_links_month', 'max_custom_links', 'active',
        // Site e contratação online (Superadmin › Planos › Site e contratação).
        'is_public', 'purchasable', 'sort_order', 'badge', 'description', 'benefits', 'cta_label', 'monthly_plan_id',
    ];

    /**
     * max_whatsapp_month / max_sms_month: envios pelo WhatsApp / SMS da plataforma por mês (vazio = ilimitado,
     * 0 = não incluído). max_short_links_month: links curtos que a conta cria por mês; max_custom_links: finais personalizados ao mesmo
     * tempo, à parte dos do mês (App\Services\Links\ShortUrls). discount_pct: desconto em % sobre o preço (0 = sem desconto); trial_days: no plano pago, dias de
     * teste grátis sem cartão (0 = o plano não oferece teste); no gratuito, por quantos dias ele vale (freeDays).
     * usage_based: o Pague pelo uso, sem mensalidade, cobrado pelo que a conta enviou no mês (UsageBilling). O preço dele é zero,
     * mas ele não é o gratuito. Não vem de formulário: há um só, criado pela migration.
     */
    protected $casts = [
        'price' => 'decimal:2', 'discount_pct' => 'integer', 'trial_days' => 'integer', 'active' => 'boolean', 'max_users' => 'integer', 'max_envelopes_month' => 'integer', 'max_whatsapp_month' => 'integer', 'max_sms_month' => 'integer', 'max_short_links_month' => 'integer', 'max_custom_links' => 'integer',
        'is_public' => 'boolean', 'purchasable' => 'boolean', 'sort_order' => 'integer', 'benefits' => 'array', 'monthly_plan_id' => 'integer', 'usage_based' => 'boolean',
    ];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** Cobra alguma coisa: tem preço ou é o Pague pelo uso, que não tem mensalidade e não é gratuito. */
    /**
     * Os planos que a equipe pode dar a uma conta, do mais barato ao mais caro: o Pague pelo uso só o próprio cliente ativa, com o cartão dele.
     *
     * @return Collection<int, Plan>
     */
    public static function assignable(): Collection
    {
        return self::where('active', true)->orderBy('price')->get()->reject(fn (Plan $p) => (bool) $p->usage_based)->values();
    }

    public function chargeable(): bool
    {
        return (float) $this->price > 0 || $this->usage_based;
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
     * Plano gratuito de entrada (o Starter, "Experimente grátis"): preço zero, menos o Interno (da operação) e o Pague pelo uso. Vale
     * freeDays() dias, só no cadastro e uma vez por conta; no fim, sem um plano pago, a conta é suspensa até contratar.
     */
    public function freeLimited(): bool
    {
        return (float) $this->price <= 0 && $this->name !== PlanCatalogSeeder::PROTECTED && ! $this->usage_based;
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
