<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cupom de desconto da contratação online (Superadmin › Planos › Cupons). Regras de uso e de cálculo em
 * App\Services\Billing\Coupons.
 *
 * code: único (também na lixeira), em maiúsculas, de 3 a 30 letras, números, hífen ou sublinhado. discount_pct: desconto
 * em % (1 a 95) sobre o preço já com o desconto do plano. Os dois não mudam depois de criar: a assinatura guarda o
 * desconto da época, e mudar o cupom nunca altera quem já assina. starts_at / ends_at: vigência (nulo = sem limite).
 * max_redemptions: usos confirmados permitidos (nulo = sem limite; cada conta usa o cupom uma vez). plan_ids: planos base
 * (o mensal, que leva junto o anual ligado a ele) e cycles (monthly, yearly); nulo ou vazio = todos. assistant: liberado
 * para o assistente de IA oferecer, seguindo a descrição.
 */
class Coupon extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    public const CYCLES = ['monthly' => 'Mensal', 'yearly' => 'Anual'];

    /** Formato do código (validado antes de normalizar para maiúsculas). */
    public const CODE_PATTERN = '/^[A-Za-z0-9_-]{3,30}$/';

    protected $fillable = ['code', 'discount_pct', 'description', 'starts_at', 'ends_at', 'max_redemptions', 'plan_ids', 'cycles', 'assistant', 'active', 'created_by'];

    protected $casts = [
        'discount_pct' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'max_redemptions' => 'integer',
        'plan_ids' => 'array', 'cycles' => 'array', 'assistant' => 'boolean', 'active' => 'boolean',
    ];

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** Assinaturas (e pedidos da contratação) com este cupom. */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** Código como é guardado e comparado: sem espaços nas pontas e em maiúsculas. */
    public static function normalize(?string $code): string
    {
        return mb_strtoupper(trim((string) $code));
    }

    /** Plano base de um plano: o anual ligado a um mensal conta como o mensal (Planos lista um item para os dois ciclos). */
    public static function basePlanId(Plan $plan): int
    {
        return $plan->cycle === 'yearly' && $plan->monthly_plan_id ? (int) $plan->monthly_plan_id : (int) $plan->id;
    }

    /**
     * Vale para o plano escolhido (marcado ele mesmo ou o plano base dele); sem planos marcados, para todos. O próprio id
     * cobre o anual cujo mensal saiu da lista (excluído ou gratuito), que aparece como item à parte.
     */
    public function coversPlan(Plan $plan): bool
    {
        $ids = array_map('intval', $this->plan_ids ?? []);

        return $ids === [] || in_array((int) $plan->id, $ids, true) || in_array(self::basePlanId($plan), $ids, true);
    }

    /** Vale para o ciclo; sem ciclos marcados, para os dois. */
    public function coversCycle(string $cycle): bool
    {
        $cycles = $this->cycles ?? [];

        return $cycles === [] || in_array($cycle, $cycles, true);
    }

    /**
     * Situação para a lista do Superadmin: deleted, inactive (desligado), scheduled (ainda não começou), expired,
     * exhausted (limite de usos confirmados atingido) ou active (valendo agora).
     */
    public function status(int $used): string
    {
        return match (true) {
            $this->trashed() => 'deleted',
            ! $this->active => 'inactive',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at !== null && $this->ends_at->isPast() => 'expired',
            $this->max_redemptions !== null && $used >= $this->max_redemptions => 'exhausted',
            default => 'active',
        };
    }

    /** No log de atividades: "criou cupom BEMVINDO10". */
    public function activityLabel(): string
    {
        return $this->code;
    }
}
