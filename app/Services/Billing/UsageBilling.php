<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\SavedCard;
use App\Models\Setting;
use App\Models\ShortUrlRecord;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Services\FeatureManager;
use App\Services\Links\ShortUrls;
use App\Support\Dates;
use App\Support\EnvelopeQuota;
use Carbon\CarbonInterface;

/**
 * Pague pelo uso (plano sem mensalidade: usa no mês e paga depois) e excedente (nos planos com mensalidade, o que passa do limite,
 * por envelope). Regras e desenho em docs/modulos/pague-pelo-uso.md.
 */
class UsageBilling
{
    public const USAGE = 'billing.usage';

    public const OVERAGE = 'billing.overage';

    /** Chave em settings da conta: quando ela entrou no Pague pelo uso ({since, free_used: {mês: grátis já usados no Starter}}). */
    public const MARK = 'usage';

    /** Chave em settings da conta: excedente ligado pelo cliente ({on, by}). */
    public const OVERAGE_MARK = 'overage';

    /** Chave em settings da conta: o Pague pelo uso começa no fim desta assinatura ({subscription_id, by, at}). */
    public const NEXT = 'usage_next';

    /** Teto de envelopes cobrados por mês até a primeira fatura paga (Setting usage.new_account_cap). */
    public const NEW_ACCOUNT_CAP = 50;

    public function __construct(protected FeatureManager $features) {}

    /** As tabelas já existem? A migration cria as chaves junto delas: antes disso, nada no caminho comum pode consultá-las. */
    public static function installed(): bool
    {
        return app(FeatureManager::class)->explain(self::USAGE)['level'] !== 'unknown';
    }

    /**
     * Liberado para a conta. A chave precisa existir e estar ligada: a que o banco ainda não tem conta como ligada em
     * FeatureManager::enabled, e aqui isso cobraria de todos.
     */
    public function offered(string $feature, ?Account $account): bool
    {
        if (! $account) {
            return false;
        }
        $why = $this->features->explain($feature, $account);

        return $why['enabled'] && $why['level'] !== 'unknown';
    }

    /** No Pague pelo uso agora. Só olha o plano: quem nunca teve o recurso não gasta nenhuma consulta. */
    public static function onUsage(?Account $account): bool
    {
        return (bool) $account?->plan?->usage_based;
    }

    /** Já teve o Pague pelo uso ou o excedente: só essas contas consultam as tabelas do uso nos caminhos comuns. */
    public static function involved(?Account $account): bool
    {
        return $account && (self::onUsage($account) || is_array($account->setting(self::MARK)) || is_array($account->setting(self::OVERAGE_MARK)));
    }

    /** Excedente valendo: ligado pelo cliente, liberado, com cartão guardado e num plano com mensalidade em dia. */
    public function overageOn(?Account $account): bool
    {
        if (! $account || ! ($account->setting(self::OVERAGE_MARK)['on'] ?? false) || self::onUsage($account) || $account->status !== 'active') {
            return false;
        }
        $sub = $account->subscription;

        return $sub?->status === 'active' && $sub->effectiveValue() > 0 && ! $account->canceledPlanEnded()
            && $this->offered(self::OVERAGE, $account) && SavedCard::where('account_id', $account->id)->exists();
    }

    /**
     * Teto de envelopes por mês no Pague pelo uso e, à parte, no excedente: enquanto a conta não pagou nenhuma fatura de uso,
     * NEW_ACCOUNT_CAP; depois, sem teto. No Pague pelo uso, o limite próprio que a equipe põe na conta vale no lugar dele (Account::limit).
     */
    public static function cap(Account $account): ?int
    {
        return UsageInvoice::where('account_id', $account->id)->where('status', 'paid')->exists() ? null : (int) Setting::get('usage.new_account_cap', self::NEW_ACCOUNT_CAP);
    }

    /**
     * Como a conta está no mês: quantos já saíram por conta do plano (sent), quantos foram para o excedente (overage), quantos ainda
     * podem sair (left; null = sem limite) e como se cobra o próximo (next: usage, overage ou null, que é dentro do plano).
     *
     * O que já se cobra por envelope não gasta a cota do plano: quem sai do Pague pelo uso, ou sobe de plano depois do excedente, no meio
     * do mês não paga duas vezes. Só a conta que já teve um dos dois consulta os registros.
     *
     * @return array{limit: int|null, sent: int, overage: int, left: int|null, next: string|null}
     */
    public function standing(Account $account): array
    {
        $limit = $account->limit('max_envelopes_month');
        if (self::onUsage($account)) {
            $sent = $this->charged($account)[UsageRecord::USAGE] ?? 0;

            return ['limit' => $limit, 'sent' => $sent, 'overage' => 0, 'left' => $limit === null ? null : max(0, $limit - $sent), 'next' => UsageRecord::USAGE];
        }
        if ($limit === null) {
            return ['limit' => null, 'sent' => EnvelopeQuota::sentThisMonth($account->id), 'overage' => 0, 'left' => null, 'next' => null];
        }
        // No gratuito, não: os grátis do mês são os mesmos, tenham saído por um ou pelo outro.
        $charged = ! $account->onFreePlan() && (is_array($account->setting(self::MARK)) || is_array($account->setting(self::OVERAGE_MARK))) ? $this->charged($account) : [];
        $overage = $charged[UsageRecord::OVERAGE] ?? 0;
        $sent = max(0, EnvelopeQuota::sentThisMonth($account->id) - array_sum($charged));
        $left = max(0, $limit - $sent);
        $standing = ['limit' => $limit, 'sent' => $sent, 'overage' => $overage, 'left' => $left, 'next' => null];
        if (! $this->overageOn($account)) {
            return $standing;
        }
        $cap = self::cap($account);

        return ['left' => $cap === null ? null : $left + max(0, $cap - $overage), 'next' => $left > 0 ? null : UsageRecord::OVERAGE] + $standing;
    }

    /** Envelopes deste mês já registrados para cobrar, por tipo. @return array<string, int> */
    public function charged(Account $account): array
    {
        return UsageRecord::where('account_id', $account->id)->whereDate('month', self::monthOf(now()))
            ->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Registra o envelope que se cobra, na transação do envio e com a conta travada: ou os dois valem, ou nenhum. O tipo é o do momento
     * do envio (standing) e não muda depois. A correção não passa por aqui: não é um envelope novo.
     */
    public function record(Envelope $envelope, ?string $kind, CarbonInterface $at): void
    {
        if ($kind) {
            UsageRecord::create(['account_id' => $envelope->account_id, 'envelope_id' => $envelope->id, 'kind' => $kind, 'month' => self::monthOf($at), 'sent_at' => $at]);
        }
    }

    /**
     * Quanto custa o que a conta já usou neste mês e ainda não está em nenhuma fatura, se ele fechasse agora: os envelopes e, no Pague pelo
     * uso, os links curtos (extras). Depois de um fechamento antecipado (a equipe cobrou antes de excluir a conta), os grátis do mês já foram
     * usados nele.
     *
     * @return array{envelopes: int, free: int, lines: list<array<string, int|float>>, amount: float, extras: list<array{key: string, quantity: int, price: float, amount: float}>}
     */
    public function estimate(Account $account, string $kind = UsageRecord::USAGE): array
    {
        $month = self::monthOf(now());
        $price = UsagePrice::forMonth($month);
        $all = $this->charged($account)[$kind] ?? 0;
        $billed = $all ? UsageRecord::where('account_id', $account->id)->where('kind', $kind)->whereDate('month', $month)->whereNotNull('usage_invoice_id')->count() : 0;

        $sum = $kind === UsageRecord::USAGE ? $price->usage($all - $billed, $billed ? 0 : $this->freeIn($account, $month, $price)) : $price->overage($all - $billed);
        $links = $kind === UsageRecord::USAGE && ShortUrls::installed() ? ShortUrlRecord::where('account_id', $account->id)->where('charged', true)->whereDate('month', $month)->whereNull('usage_invoice_id')
            ->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind') : collect();
        $extras = $price->extras((int) $links->get(ShortUrlRecord::LINK, 0), (int) $links->get(ShortUrlRecord::CUSTOM, 0));

        return array_merge($sum, ['amount' => round($sum['amount'] + array_sum(array_column($extras, 'amount')), 2), 'extras' => $extras]);
    }

    /**
     * O que a conta ainda não pagou do uso: faturas em aberto, o que acumulou abaixo do mínimo e o mês em curso.
     *
     * @return array{open: float, carried: float, current: float, total: float}
     */
    public function balance(Account $account): array
    {
        $sum = fn (string $status) => (float) UsageInvoice::where('account_id', $account->id)->where('status', $status)->whereNull('carried_to_id')->sum('total');
        $parts = ['open' => $sum('open'), 'carried' => $sum('carried'), 'current' => $this->estimate($account)['amount'] + $this->estimate($account, UsageRecord::OVERAGE)['amount']];

        return array_map(fn (float $v) => round($v, 2), $parts + ['total' => array_sum($parts)]);
    }

    /** O mês (aaaa-mm-01) de um envio, no horário de Brasília. */
    public static function monthOf(CarbonInterface $at): string
    {
        return Dates::local($at)->format('Y-m-01');
    }

    /**
     * Envelopes grátis da conta num mês: contados do cadastro dela, e trocar de plano não os reinicia. O mês em que o prazo termina
     * ainda é grátis por inteiro; a partir do seguinte, cobra desde o primeiro.
     */
    public function freeIn(Account $account, string $month, ?UsagePrice $price = null): int
    {
        $price ??= UsagePrice::forMonth($month);
        $ends = Dates::local($account->created_at)->addMonthsNoOverflow($price->free_months)->toDateString();

        // Os que a conta já usou no Starter no mesmo mês, antes de trocar, saem daqui.
        $used = (int) ($account->setting(self::MARK)['free_used'][$month] ?? 0);

        return $month < $ends ? max(0, $price->free_envelopes - $used) : 0;
    }
}
