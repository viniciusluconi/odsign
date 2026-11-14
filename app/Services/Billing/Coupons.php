<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Site\PlanCatalog;
use App\Support\Dates;
use Carbon\CarbonInterface;

/**
 * Cupons de desconto da contratação online (Superadmin › Planos › Cupons). A pessoa informa o código na página de
 * pagamento; ele é conferido na hora (check) e de novo ao gerar a cobrança (BillingService::checkout).
 *
 * Regras (decisões de 14/11/2026, docs/estrategia-comercial.md):
 * - só percentual, de 1 a MAX_PCT%: valor fixo ficou de fora (o mesmo valor daria descontos desproporcionais entre o
 *   mensal e o anual, que custa 10 vezes mais, e podia zerar a mensalidade);
 * - acumula com o desconto do plano: o cupom incide sobre o preço já com o desconto do plano (quote), em centavos;
 * - vale em todas as renovações enquanto plano e ciclo forem mantidos: a assinatura guarda o preço de tabela em value, o
 *   desconto total em discount e a parte do cupom em coupon_discount, e o Asaas recebe o valor final. Trocar de plano ou
 *   de ciclo é uma contratação nova, sem o cupom; cancelar e desfazer mantêm a mesma assinatura (e o desconto);
 * - cada conta usa o cupom uma vez, e o uso só conta quando o pagamento é confirmado (redeem, na ativação do pedido);
 * - enquanto o pedido aguarda o pagamento, ele segura a vaga do limite de usos por até HOLD_DAYS dias (held): outro
 *   pedido não passa do limite, e cancelar ou trocar o pedido devolve a vaga. Um pedido mais antigo que for pago depois
 *   de o limite encher é honrado (a pessoa já pagou com o desconto);
 * - nenhuma cobrança com cupom fica abaixo de MIN_CHARGE;
 * - desligar, mudar a validade ou excluir o cupom não altera quem já assina.
 */
class Coupons
{
    /** Desconto máximo de um cupom (%). */
    public const MAX_PCT = 95;

    /** Dias em que um pedido aguardando pagamento segura a vaga no limite de usos (boleto: 3 dias + compensação). */
    public const HOLD_DAYS = 7;

    /** Menor valor por cobrança com cupom (regra do ODSign: a cobrança não fica simbólica nem esbarra em mínimos de pagamento). */
    public const MIN_CHARGE = 5.0;

    /** O cupom pelo código digitado (maiúsculas ou minúsculas, também o excluído); null se o formato for inválido. */
    public function find(?string $code): ?Coupon
    {
        $code = Coupon::normalize($code);
        if (! preg_match(Coupon::CODE_PATTERN, $code)) {
            return null;
        }

        return Coupon::withTrashed()->where('code', $code)->first();
    }

    /** Usos confirmados (pagamentos). */
    public function used(Coupon $coupon): int
    {
        return $coupon->redemptions()->count();
    }

    /** Pedidos com o cupom aguardando pagamento que ainda seguram vaga (criados nos últimos HOLD_DAYS dias), menos os da conta. */
    public function held(Coupon $coupon, ?int $exceptAccountId = null): int
    {
        return Subscription::where('coupon_id', $coupon->id)->where('status', 'pending')
            ->where('created_at', '>=', now()->subDays(self::HOLD_DAYS))
            ->when($exceptAccountId, fn ($q) => $q->where('account_id', '<>', $exceptAccountId))
            ->count();
    }

    /**
     * Confere se a conta pode usar o cupom no plano agora: devolve o cupom ou lança CouponException com a mensagem para a
     * pessoa. Conta só os pedidos de outras contas: o da própria conta é substituído pela nova contratação.
     *
     * @throws CouponException
     */
    public function check(string|Coupon $code, Account $account, Plan $plan): Coupon
    {
        $coupon = $code instanceof Coupon ? $code : $this->find($code);
        if (! $coupon || $coupon->trashed()) {
            throw new CouponException('Cupom não encontrado. Confira o código.');
        }
        if (! $coupon->active) {
            throw new CouponException('Este cupom não está disponível.');
        }
        if ($coupon->starts_at?->isFuture()) {
            throw new CouponException('Este cupom vale a partir de '.self::when($coupon->starts_at).'.');
        }
        if ($coupon->ends_at?->isPast()) {
            throw new CouponException('Este cupom expirou em '.self::when($coupon->ends_at).'.');
        }
        if (CouponRedemption::where('coupon_id', $coupon->id)->where('account_id', $account->id)->exists()) {
            throw new CouponException('Sua conta já usou este cupom.');
        }
        if ((float) $plan->price <= 0) {
            throw new CouponException('Cupons valem só para planos pagos.');
        }
        if (! $coupon->coversPlan($plan)) {
            throw new CouponException('Este cupom não vale para o plano '.$plan->name.'.');
        }
        if (! $coupon->coversCycle($plan->cycle)) {
            throw new CouponException('Este cupom vale só no plano '.(in_array('yearly', $coupon->cycles ?? [], true) ? 'anual' : 'mensal').'.');
        }
        if ($coupon->max_redemptions !== null && $this->used($coupon) + $this->held($coupon, $account->id) >= $coupon->max_redemptions) {
            throw new CouponException('Este cupom atingiu o limite de usos.');
        }
        if (self::quote($plan, $coupon)['value'] < self::MIN_CHARGE) {
            throw new CouponException('Com este cupom, a cobrança ficaria abaixo de '.PlanCatalog::money(self::MIN_CHARGE).', o mínimo da contratação online.');
        }

        return $coupon;
    }

    /**
     * Valores por ciclo: preço de tabela, desconto do plano, desconto do cupom (sobre o preço já com o desconto do plano),
     * desconto total e o valor cobrado. Tudo em centavos.
     *
     * @return array{list: float, plan_discount: float, coupon_discount: float, discount: float, value: float}
     */
    public static function quote(Plan $plan, ?Coupon $coupon = null): array
    {
        $list = round((float) $plan->price, 2);
        $planDiscount = $plan->discountAmount();
        $base = round($list - $planDiscount, 2);
        $pct = $coupon ? max(0, min(self::MAX_PCT, (int) $coupon->discount_pct)) : 0;
        $couponDiscount = round($base * $pct / 100, 2);

        return [
            'list' => $list,
            'plan_discount' => $planDiscount,
            'coupon_discount' => $couponDiscount,
            'discount' => round($planDiscount + $couponDiscount, 2),
            'value' => round($base - $couponDiscount, 2),
        ];
    }

    /** Resumo para a página de pagamento: o cupom e os valores no plano escolhido. */
    public static function summary(Plan $plan, Coupon $coupon): array
    {
        $q = self::quote($plan, $coupon);

        return [
            'code' => $coupon->code,
            'pct' => (int) $coupon->discount_pct,
            'plan_id' => $plan->id,
            'list_value' => $q['list'],
            'plan_discount' => $q['plan_discount'],
            'discount' => $q['coupon_discount'],
            'value' => $q['value'],
        ];
    }

    /**
     * Pagamento confirmado de um pedido com cupom: grava o uso (um por conta e cupom), registra no log da conta e, se este
     * uso fechou o limite, avisa a equipe. Idempotente.
     */
    public function redeem(Subscription $sub): ?CouponRedemption
    {
        if (! $sub->coupon_id || ! ($coupon = $sub->coupon()->first())) {
            return null;
        }
        $redemption = CouponRedemption::firstOrCreate(['coupon_id' => $coupon->id, 'account_id' => $sub->account_id], [
            'subscription_id' => $sub->id,
            'plan_id' => $sub->plan_id,
            'discount' => (float) $sub->coupon_discount,
            'value' => $sub->effectiveValue(),
            'redeemed_at' => now(),
        ]);
        if (! $redemption->wasRecentlyCreated) {
            return $redemption;
        }
        $account = $sub->account;
        if ($account) {
            ActivityLog::record('coupon_redeemed', $account, ['coupon' => $coupon->code, 'pct' => (int) $coupon->discount_pct, 'plan' => $sub->plan?->name, 'discount' => (float) $sub->coupon_discount],
                'Cupom '.$coupon->code.' ('.$coupon->discount_pct.'%) usado na contratação do plano '.$sub->plan?->name, true);
        }
        if ($coupon->max_redemptions !== null && $this->used($coupon) >= $coupon->max_redemptions) {
            app(PlatformAlerts::class)->couponExhausted($coupon);
        }

        return $redemption;
    }

    /**
     * Cupons que o assistente de IA pode oferecer agora (liberados, ativos, valendo e com vaga), com a descrição como
     * orientação de quando oferecer.
     *
     * @return list<Coupon>
     */
    public function forAssistant(): array
    {
        return Coupon::where('assistant', true)->where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('code')->get()
            ->filter(fn (Coupon $c) => $c->max_redemptions === null || $this->used($c) + $this->held($c) < $c->max_redemptions)
            ->values()->all();
    }

    /** "31/12/2026 às 23:59" no fuso de exibição. */
    public static function when(CarbonInterface $at): string
    {
        $local = Dates::local($at);

        return $local->format('d/m/Y').' às '.$local->format('H:i');
    }
}
