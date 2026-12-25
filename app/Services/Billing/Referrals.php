<?php

namespace App\Services\Billing;

use App\Jobs\ApplyReferralReward;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Subscription;
use App\Models\User;
use App\Services\FeatureManager;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\ShortLink;
use App\Support\SignupOrigin;
use App\Support\TaxId;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Programa de indicação, Indique e ganhe (decisão de 02/12/2026): cada conta tem um código e o link
 * odsign.com.br/?indicacao=CODIGO, que viaja na origem do cadastro (SignupOrigin, chave `referral`). A conta criada pelo
 * link fica ligada a quem indicou (Referral) e, no primeiro pagamento real dela (cobrança de assinatura confirmada, nunca
 * estornada antes), as duas ganham 1 mês grátis (ReferralReward): a próxima mensalidade de um plano pago sai grátis (a
 * cobrança é excluída no Asaas; no plano anual, a anuidade seguinte sai com o valor de um mês descontado). A aplicação é
 * pela fila (ApplyReferralReward) e espera a próxima mensalidade se ela ainda não existir (quem indicou no plano gratuito
 * ganha quando assinar). Antifraude mínima: a mesma pessoa ou empresa (CPF ou CNPJ, e-mail, domínio próprio de e-mail ou
 * celular) não vale, uma indicação por conta indicada e uma recompensa de cada lado. Funcionalidade `referral`, desligada
 * por padrão. Nada aqui interrompe o cadastro ou o pagamento (`safely`).
 */
class Referrals
{
    public const FEATURE = 'referral';

    /** Letras e algarismos sem os que se confundem (0/O, 1/I/L), para o código ser ditado e digitado sem erro. */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Provedores de e-mail pessoal: o domínio deles não diz que duas contas são a mesma empresa. */
    public const PUBLIC_DOMAINS = [
        'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.com.br', 'outlook.com', 'outlook.com.br', 'live.com', 'msn.com',
        'yahoo.com', 'yahoo.com.br', 'icloud.com', 'me.com', 'mac.com', 'uol.com.br', 'bol.com.br', 'terra.com.br', 'ig.com.br',
        'globo.com', 'globomail.com', 'r7.com', 'proton.me', 'protonmail.com', 'aol.com', 'zoho.com', 'gmx.com',
    ];

    /** Valor mínimo de uma cobrança no Asaas: a anuidade com o desconto de um mês nunca fica abaixo dele. */
    public const MIN_CHARGE = 5.0;

    /** Aplicando uma recompensa agora: o espelho das cobranças (handleWebhook) não dispara outra aplicação. */
    protected static bool $applying = false;

    public function __construct(protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= app(AsaasClient::class);
    }

    /** Roda sem nunca interromper quem chamou (cadastro, pagamento, webhook): a falha vai para o log. */
    public static function safely(callable $fn): void
    {
        try {
            $fn(app(self::class));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function enabledFor(?Account $account): bool
    {
        return $account !== null && app(FeatureManager::class)->enabledForAccount(self::FEATURE, $account);
    }

    /** Código da conta, criado na primeira vez (8 caracteres de ALPHABET, único). */
    public function codeFor(Account $account): string
    {
        if ($account->referral_code) {
            return $account->referral_code;
        }
        for ($i = 0; $i < 10; $i++) {
            $code = '';
            for ($j = 0; $j < 8; $j++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if (! Account::where('referral_code', $code)->exists()) {
                $account->forceFill(['referral_code' => $code])->saveQuietly();

                return $code;
            }
        }
        throw new \RuntimeException('Não foi possível gerar o código de indicação. Tente de novo.');
    }

    /** Link de indicação, para a conta divulgar: o curto (ods.li/i/CODIGO) ou, sem ele, o endereço no site. */
    public function link(Account $account): string
    {
        $code = $this->codeFor($account);

        return ShortLink::referral($code, self::address($code));
    }

    /**
     * Para onde o link leva: a página inicial do site com o código (o site leva o parâmetro até o cadastro do app).
     *
     * @param  array<string, mixed>  $query  o que mais veio no link (campanha)
     */
    public static function address(string $code, array $query = []): string
    {
        $domain = (string) config('site.domain');
        $base = $domain !== '' ? 'https://'.$domain.'/' : rtrim((string) config('app.url'), '/').'/cadastro';

        return $base.'?'.http_build_query(['indicacao' => $code] + $query);
    }

    /**
     * Conta nova criada pelo cadastro: liga a quem indicou (o código da origem). Código desconhecido, da própria conta ou
     * de quem está com o programa desligado não liga nada. A mesma pessoa ou empresa fica registrada como "não vale".
     */
    public function attach(Account $referred, mixed $origin): ?Referral
    {
        $code = SignupOrigin::code(is_array($origin) ? ($origin['referral'] ?? null) : null);
        $referrer = $code ? Account::where('referral_code', $code)->first() : null;
        if (! $referrer || ! $this->enabledFor($referrer)) {
            return null;
        }
        if ($existing = Referral::where('referred_account_id', $referred->id)->first()) {
            return $existing;
        }
        $reason = $this->sameOwner($referrer, $referred);
        $referral = Referral::create([
            'referrer_account_id' => $referrer->id, 'referred_account_id' => $referred->id, 'code' => $code,
            'status' => $reason ? 'blocked' : 'signed_up', 'reason' => $reason,
        ]);
        ActivityLog::record('referral_signup', $referred, array_filter(['code' => $code, 'referrer' => $referrer->id, 'reason' => $reason]),
            'Cadastro pela indicação de '.$referrer->name.($reason ? ' (não vale: '.Referral::REASONS[$reason].')' : ''), true);

        return $referral;
    }

    /**
     * Pagamento confirmado ou estornado (BillingService, depois de ativar o plano). O primeiro pagamento real da conta
     * indicada, de uma cobrança de assinatura, concede as recompensas; o estorno dele, antes de usadas, as revoga.
     */
    public function paymentChanged(Payment $payment, string $to, bool $first): void
    {
        if ($to === 'refunded') {
            $this->revoke($payment);
        } elseif ($to === 'received' && $first) {
            $this->qualify($payment);
        }
    }

    /** Primeiro pagamento da conta indicada: as duas recompensas, uma vez por indicação. */
    public function qualify(Payment $payment): ?Referral
    {
        if (! $payment->isFee() || (float) $payment->value <= 0) {
            return null;
        }
        $rewards = [];
        $referral = DB::transaction(function () use ($payment, &$rewards) {
            $referral = Referral::where('referred_account_id', $payment->account_id)->lockForUpdate()->first();
            if (! $referral || $referral->status !== 'signed_up') {
                return null;
            }
            $referrer = $referral->referrer;
            $referred = $referral->referred;
            if (! $referrer || ! $referred || ! $this->enabledFor($referrer)) {
                return null;
            }
            // De novo agora: o CPF ou CNPJ (pedido na contratação) e os usuários convidados depois do cadastro.
            if ($reason = $this->sameOwner($referrer, $referred)) {
                $referral->update(['status' => 'blocked', 'reason' => $reason, 'payment_id' => $payment->id]);
                ActivityLog::record('referral_blocked', $referred, ['reason' => $reason, 'referrer' => $referrer->id],
                    'Indicação de '.$referrer->name.' não vale: '.Referral::REASONS[$reason], true);

                return $referral;
            }
            $referral->update(['status' => 'qualified', 'payment_id' => $payment->id, 'qualified_at' => now()]);
            foreach (['referrer' => $referrer, 'referred' => $referred] as $role => $account) {
                $rewards[] = ReferralReward::create(['referral_id' => $referral->id, 'account_id' => $account->id, 'role' => $role, 'status' => 'pending']);
            }
            ActivityLog::record('referral_qualified', $referrer, ['referred' => $referred->id, 'payment' => $payment->id],
                'Indicação paga: '.$referred->name.' fez o primeiro pagamento; 1 mês grátis para as duas contas', true);
            ActivityLog::record('referral_qualified', $referred, ['referrer' => $referrer->id, 'payment' => $payment->id],
                'Primeiro pagamento pela indicação de '.$referrer->name.': 1 mês grátis para as duas contas', true);

            return $referral;
        });
        foreach ($rewards as $reward) {
            $this->applyLater($reward->id);
        }

        return $referral;
    }

    /** O pagamento que valeu foi estornado: as recompensas ainda não usadas deixam de valer (as usadas ficam no log). */
    public function revoke(Payment $payment): void
    {
        $referral = Referral::where('payment_id', $payment->id)->where('status', 'qualified')->first();
        if (! $referral) {
            return;
        }
        $referral->update(['status' => 'revoked']);
        $applied = $referral->rewards()->where('status', 'applied')->count();
        $referral->rewards()->where('status', 'pending')->update(['status' => 'revoked']);
        ActivityLog::record('referral_revoked', $referral->referred, ['payment' => $payment->id, 'applied' => $applied],
            'Primeiro pagamento estornado: as recompensas da indicação não usadas foram canceladas'.($applied ? " ({$applied} já usada)" : ''), true);
    }

    /** Uma cobrança de assinatura da conta apareceu em aberto: tenta aplicar as recompensas que esperam por ela. */
    public function retryPending(int $accountId): void
    {
        if (self::$applying) {
            return;
        }
        ReferralReward::where('account_id', $accountId)->where('status', 'pending')->pluck('id')->each(fn ($id) => $this->applyLater((int) $id));
    }

    /** Pela fila; se nem isso der, a recompensa continua esperando a próxima mensalidade (retryPending). */
    protected function applyLater(int $rewardId): void
    {
        rescue(fn () => Bus::dispatch(new ApplyReferralReward($rewardId)));
    }

    /**
     * Aplica a recompensa na próxima mensalidade em aberto da assinatura paga em vigor (pela fila). Sem assinatura paga, sem
     * mensalidade gerada ou com a integração desligada, fica esperando (retryPending, quando uma cobrança chegar). Devolve se
     * aplicou. Falha do Asaas lança (a fila tenta de novo), e a mensalidade escolhida fica gravada na recompensa antes da
     * chamada: se só a resposta se perdeu, a nova tentativa termina a mesma, em vez de dar outro mês.
     */
    public function apply(ReferralReward $reward): bool
    {
        return Cache::lock('referral-apply:'.$reward->account_id, 120)->block(30, function () use ($reward) {
            $reward->refresh();
            $account = $reward->account;
            $sub = $reward->status === 'pending' && $account ? $this->paidSubscription($account) : null;
            if (! $sub) {
                return false;
            }
            // Só a do plano em vigor: a do plano trocado saiu com ele (a do plano cancelado, PlanCancellation já soltou).
            $started = $reward->payment?->subscription_id === $sub->id && in_array($reward->payment->status, ['pending', 'canceled'], true) ? $reward->payment : null;
            $payment = $started ?? $this->nextPayment($sub);
            // Com a integração desligada, a mensalidade seguiria cobrando lá: a recompensa espera.
            if (! $payment || ($payment->inAsaas() && ! $this->asaas->configured())) {
                return false;
            }
            $yearly = $sub->plan?->cycle === 'yearly';
            $value = (float) $payment->value;
            $amount = $started ? (float) $reward->amount : ($yearly ? round($value / 12, 2) : $value);
            if ($yearly && $value - $amount < self::MIN_CHARGE) {
                return false;
            }
            $reward->update(['payment_id' => $payment->id, 'amount' => $amount]);
            $remote = $payment->asaas_payment_id;
            $changes = $yearly
                ? $this->discountYearly($payment, $sub, $amount, $remote, $started !== null)
                : ['status' => 'canceled', 'description' => trim(($payment->description ?: 'Mensalidade').' (grátis pela indicação)')];
            if ($remote && ! $yearly) {
                $this->asaas->removePayment($remote);
            }
            DB::transaction(function () use ($reward, $account, $sub, $payment, $changes, $yearly, $amount) {
                $payment->update($changes);
                // A mensalidade grátis conta como paga: o próximo vencimento passa para o ciclo seguinte.
                $next = $payment->due_date->copy()->addMonthNoOverflow();
                if (! $yearly && (! $sub->next_due_date || $next->gt($sub->next_due_date))) {
                    $sub->update(['next_due_date' => $next->toDateString()]);
                }
                $reward->update(['status' => 'applied', 'applied_at' => now()]);
                ActivityLog::record('referral_reward_applied', $account, ['payment' => $payment->id, 'amount' => $amount, 'role' => $reward->role],
                    'Indicação: 1 mês grátis na cobrança de '.$payment->due_date->format('d/m/Y'), true);
            });

            return true;
        });
    }

    /** Fim da descrição da anuidade com o desconto da indicação: é por ele que se sabe, no Asaas, que ela já o tem. */
    protected const YEARLY_NOTE = '(1 mês grátis pela indicação)';

    /**
     * O valor de um mês descontado da anuidade seguinte, no Asaas. Numa nova tentativa, a que já saiu com o desconto fica
     * como está. Devolve o que muda na cobrança daqui.
     *
     * @return array{value: float, description: string}
     */
    protected function discountYearly(Payment $payment, Subscription $sub, float $amount, ?string $remote, bool $again): array
    {
        $there = $remote && $again ? $this->asaas->getPayment($remote) : [];
        if (str_ends_with((string) ($there['description'] ?? ''), self::YEARLY_NOTE)) {
            return ['value' => (float) $there['value'], 'description' => $there['description']];
        }
        $changes = ['value' => round((float) $payment->value - $amount, 2), 'description' => trim(($payment->description ?: 'Plano '.$sub->plan?->name).' '.self::YEARLY_NOTE)];
        if ($remote) {
            $this->asaas->updatePayment($remote, $changes);
        }

        return $changes;
    }

    /** Assinatura paga em vigor, com renovação (não cortesia, teste, pedido ou cancelada). */
    protected function paidSubscription(Account $account): ?Subscription
    {
        $sub = $account->subscription()->with('plan')->first();
        if (! $sub || ! in_array($sub->status, ['active', 'overdue'], true) || $sub->courtesy || $sub->canceled_at || $sub->effectiveValue() <= 0) {
            return null;
        }

        return $sub;
    }

    /**
     * Próxima mensalidade em aberto da assinatura (vence hoje ou depois e ainda não tem recompensa), conferida antes no
     * Asaas: o webhook da cobrança gerada pode não ter chegado. Só entre as que o Asaas diz serem da assinatura: a avulsa,
     * que aqui também fica ligada a ela, nunca sai de graça. Sem o número do Asaas, a avulsa é a que tem a referência dela.
     */
    protected function nextPayment(Subscription $sub): ?Payment
    {
        $ids = null;
        if ($sub->asaas_subscription_id && $this->asaas->configured()) {
            $ids = [];
            self::$applying = true;
            try {
                $list = $this->asaas->subscriptionPayments($sub->asaas_subscription_id, ['status' => 'PENDING'])['data'] ?? [];
                foreach (is_array($list) ? $list : [] as $data) {
                    if (is_array($data) && is_string($data['id'] ?? null) && $data['id'] !== '') {
                        app(BillingService::class)->handleWebhook(['event' => 'PAYMENT_CREATED', 'payment' => $data + ['subscription' => $sub->asaas_subscription_id]]);
                        $ids[] = $data['id'];
                    }
                }
            } finally {
                self::$applying = false;
            }
        }
        $used = ReferralReward::whereNotNull('payment_id')->pluck('payment_id');

        return Payment::where('subscription_id', $sub->id)->where('status', 'pending')->whereDate('due_date', '>=', Dates::today())
            ->when($ids !== null, fn ($q) => $q->whereIn('asaas_payment_id', $ids), fn ($q) => $q->whereNull('asaas_reference'))
            ->whereNotIn('id', $used)->orderBy('due_date')->orderBy('id')->first();
    }

    /**
     * A mesma pessoa ou empresa nas duas contas (por que a indicação não vale), ou null: a própria conta, o mesmo CPF ou
     * CNPJ, um mesmo e-mail (sem o "+apelido" e, no Gmail, sem os pontos), um mesmo domínio próprio de e-mail (os de
     * provedores pessoais não contam) ou um mesmo celular, entre a conta e todos os usuários de cada lado.
     */
    public function sameOwner(Account $a, Account $b): ?string
    {
        if ($a->is($b)) {
            return 'same_account';
        }
        $doc = TaxId::normalize($a->document);
        if ($doc !== '' && $doc === TaxId::normalize($b->document)) {
            return 'document';
        }
        [$ea, $eb] = [$this->emails($a), $this->emails($b)];
        if ($ea->intersect($eb)->isNotEmpty()) {
            return 'email';
        }
        $domains = fn (Collection $emails) => $emails->map(fn ($e) => Str::after($e, '@'))->reject(fn ($d) => in_array($d, self::PUBLIC_DOMAINS, true))->unique();
        if ($domains($ea)->intersect($domains($eb))->isNotEmpty()) {
            return 'domain';
        }
        $phones = fn (Account $x) => User::where('account_id', $x->id)->pluck('phone')->map(fn ($p) => Phone::stored($p))->filter()->unique();
        if ($phones($a)->intersect($phones($b))->isNotEmpty()) {
            return 'phone';
        }

        return null;
    }

    /** @return Collection<int, string> e-mails da conta e dos usuários, na forma canônica */
    protected function emails(Account $account): Collection
    {
        return collect([$account->email])->merge(User::where('account_id', $account->id)->pluck('email'))
            ->filter()->map(fn ($e) => self::canonicalEmail((string) $e))->filter()->unique()->values();
    }

    public static function canonicalEmail(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        if (! str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = [Str::beforeLast($email, '@'), Str::afterLast($email, '@')];
        $local = Str::before($local, '+');
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            [$local, $domain] = [str_replace('.', '', $local), 'gmail.com'];
        }

        return $local !== '' && $domain !== '' ? $local.'@'.$domain : null;
    }

    /**
     * Resumo para a tela Indique e ganhe: o link, quantos se cadastraram (sem os que não valem), quantos pagaram e as
     * recompensas desta conta (como quem indicou e como indicada), com a situação de cada uma.
     *
     * @return array<string, mixed>
     */
    public function summary(Account $account): array
    {
        $counts = Referral::where('referrer_account_id', $account->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $rewards = ReferralReward::where('account_id', $account->id)->with('payment:id,due_date')->latest('id')->limit(50)->get();

        return [
            'link' => $this->link($account),
            'code' => $this->codeFor($account),
            'signups' => (int) (($counts['signed_up'] ?? 0) + ($counts['qualified'] ?? 0) + ($counts['revoked'] ?? 0)),
            'paid' => (int) ($counts['qualified'] ?? 0),
            'earned' => $rewards->whereIn('status', ['pending', 'applied'])->count(),
            'paidPlan' => $this->paidSubscription($account) !== null,
            'rewards' => $rewards->map(fn (ReferralReward $r) => [
                'id' => $r->id,
                'role' => $r->role,
                'status' => $r->status,
                'created_at' => $r->created_at?->toIso8601String(),
                'due_date' => $r->payment?->due_date?->toDateString(),
                'amount' => $r->amount !== null ? (float) $r->amount : null,
            ])->values()->all(),
        ];
    }

    /** A conta chegou por uma indicação que ainda vai valer no primeiro pagamento (aviso em Plano e cobrança). */
    public function pendingWelcome(Account $account): bool
    {
        $referral = $account->referredBy()->first();

        return $referral?->status === 'signed_up' && $this->enabledFor($referral->referrer()->first());
    }
}
