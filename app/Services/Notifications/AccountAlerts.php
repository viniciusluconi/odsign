<?php

namespace App\Services\Notifications;

use App\Models\Account;
use App\Models\OauthConnection;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\ShortUrl;
use App\Models\Subscription;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\BillingService;
use App\Services\Billing\UsageBilling;
use App\Services\Links\ShortUrls;
use App\Services\Notifier;
use App\Support\Dates;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Avisos da conta no sino, para os administradores: 80% e 100% dos envelopes do mês, cota de WhatsApp ou SMS esgotada,
 * plano ativado, pagamento confirmado, cobrança vencida, o teste grátis e o período grátis acabando e encerrados e o plano
 * cancelado (a confirmação, o fim chegando e o fim; estes sete também por e-mail, conforme a preferência). Cada um sai uma
 * vez (por mês, cobrança, pedido, teste, cancelamento ou conta).
 */
class AccountAlerts
{
    public function __construct(protected NotificationCenter $center) {}

    /** Depois de cada envio: a mesma contagem do limite do plano (EnvelopeService::assertMonthlyLimit). */
    public function usage(?Account $account): void
    {
        NotificationCenter::safely(function () use ($account) {
            $limit = $account?->limit('max_envelopes_month');
            if (! $account || ! $limit || $limit <= 0) {
                return;
            }
            $month = Dates::monthStart();
            $used = AccountUsage::envelopes($account)['used'];
            $ym = $month->format('Y-m');
            $data = ['used' => $used, 'limit' => $limit, 'month' => $ym] + $this->beyond($account);
            if ($used >= $limit) {
                $this->center->send($this->admins($account), 'plan.limit_reached', $data, 'account', $account->id, "limit:100:{$ym}", once: true);
            } elseif ($used >= (int) ceil($limit * 0.8)) {
                $this->center->send($this->admins($account), 'plan.limit_warning', $data, 'account', $account->id, "limit:80:{$ym}", once: true);
            }
        });
    }

    /**
     * O que vem depois do limite do mês, para o texto do aviso: o excedente ligado (com o preço), o teto das contas novas do Pague pelo
     * uso ou, no plano gratuito, a oferta dele a quem está liberado.
     *
     * @return array{next?: string, price?: float}
     */
    protected function beyond(Account $account): array
    {
        $billing = app(UsageBilling::class);

        return match (true) {
            UsageBilling::onUsage($account) => ['next' => 'cap'],
            $billing->overageOn($account) => ['next' => 'overage', 'price' => (float) UsagePrice::forMonth(UsageBilling::monthOf(now()))->overage_price],
            $account->onFreePlan() && $billing->offered(UsageBilling::USAGE, $account) => ['next' => 'offer'],
            default => [],
        };
    }

    /** Um evento não chegou ao webhook da conta, depois de todas as tentativas (DeliverWebhook): um aviso por webhook e dia. */
    public function webhookFailed(Webhook $webhook, WebhookDelivery $delivery): void
    {
        NotificationCenter::safely(function () use ($webhook, $delivery) {
            if ($account = Account::find($webhook->account_id)) {
                $this->center->send($this->admins($account), 'account.webhook_failed', [
                    'host' => (string) parse_url($webhook->url, PHP_URL_HOST), 'event' => $delivery->event, 'error' => $delivery->error,
                ], 'webhook', $webhook->id, "webhook:{$webhook->id}:".Dates::today(), once: true);
            }
        });
    }

    /**
     * Um link curto da conta foi bloqueado agora: $by, ShortUrl::GOOGLE (ShortUrls::recheck) ou TEAM (Superadmin › Links curtos). O que foi
     * liberado e volta a ser bloqueado avisa de novo. O grátis do site não tem conta.
     */
    public function linkBlocked(ShortUrl $link, string $by): void
    {
        NotificationCenter::safely(function () use ($link, $by) {
            if ($account = Account::find($link->account_id)) {
                $this->center->send($this->admins($account), 'account.link_blocked', ['link' => $link->activityLabel(), 'host' => $link->host(), 'by' => $by], 'short_url', $link->id, "link-blocked:{$link->id}");
            }
        });
    }

    /** Convites pelo celular deixaram de sair porque a cota do plano acabou (uma vez por mês e canal). */
    public function channelQuota(Account $account, string $channel): void
    {
        NotificationCenter::safely(function () use ($account, $channel) {
            $ym = Dates::monthStart()->format('Y-m');
            $limit = $account->limit($channel === 'sms' ? 'max_sms_month' : 'max_whatsapp_month');
            $this->center->send($this->admins($account), 'plan.channel_quota', ['channel' => $channel, 'limit' => $limit, 'month' => $ym], 'account', $account->id, "quota:{$channel}:{$ym}", once: true);
        });
    }

    /** $until: o pagamento de um pedido já cancelado vale só até esse dia, sem renovação. $scheduled: a mudança marcada começou (PlanChange). */
    public function planActivated(Account $account, ?Plan $plan, int|string $subscriptionId, ?string $until = null, bool $scheduled = false): void
    {
        NotificationCenter::safely(function () use ($account, $plan, $subscriptionId, $until, $scheduled) {
            $this->center->send($this->admins($account), 'billing.plan_activated', ['plan' => $plan?->name] + ($until ? ['until' => $until] : []) + ($scheduled ? ['scheduled' => true] : []), 'subscription', $subscriptionId, "plan:{$subscriptionId}", once: true);
        });
    }

    public function paymentConfirmed(Payment $payment): void
    {
        NotificationCenter::safely(function () use ($payment) {
            if ($account = $payment->account) {
                $this->center->send($this->admins($account), 'billing.payment_confirmed', ['value' => (float) $payment->value, 'description' => $payment->description], 'payment', $payment->id, "paid:{$payment->id}", once: true);
            }
        });
    }

    /** Cobrança vencida que a conta deve (Payment::owed): a mesma que pode suspendê-la. */
    public function paymentOverdue(Payment $payment): void
    {
        NotificationCenter::safely(function () use ($payment) {
            if (! ($account = $payment->account) || ! $payment->isOwed()) {
                return;
            }
            $this->center->send($this->admins($account), 'billing.payment_overdue', ['value' => (float) $payment->value, 'due_date' => $payment->due_date?->toDateString()], 'payment', $payment->id, "overdue:{$payment->id}", once: true);
        });
    }

    /**
     * Cobrança vencida perto de parar os envios da conta, ou que já os parou (SendOverdueNotice): sino e e-mail, uma vez para cada.
     */
    public function overdueLimit(Payment $payment): void
    {
        NotificationCenter::safely(function () use ($payment) {
            $account = $payment->account;
            $paused = $account->pausedForDebt();
            $until = $paused ? null : BillingService::lastDayToPay($payment);
            if (! $paused && ! $until) {
                return;
            }
            $admins = $this->admins($account);
            [$value, $due] = [self::money((float) $payment->value), Dates::date($payment->due_date?->toDateString())];
            $count = $account->payments()->where('status', 'overdue')->owed()->count();
            $this->center->send($admins, 'billing.payment_overdue', ['value' => (float) $payment->value, 'due_date' => $payment->due_date?->toDateString(), 'until' => $until, 'paused' => $paused],
                'payment', $payment->id, $paused ? "overdue-paused:{$account->id}:{$account->suspended_at->getTimestamp()}" : "overdue-limit:{$payment->id}:{$payment->overdue_warned_at?->getTimestamp()}", once: true);
            $kept = 'Os documentos continuam disponíveis para ver e baixar, e quem já recebeu um envelope ainda pode assinar.';
            $this->mail($admins, 'billing.payment_overdue', $paused ? 'Os envios da sua conta no '.config('app.name').' estão parados' : 'Pague até '.Dates::date($until).' para continuar enviando no '.config('app.name'),
                $paused ? 'Os envios estão parados' : ($count > 1 ? 'Há cobranças vencidas' : 'Há uma cobrança vencida'), [
                    'icon' => 'lembrete',
                    'lead' => ($count > 1 ? "A conta {$account->name} tem {$count} cobranças vencidas. A mais antiga, de {$value}, venceu em {$due}. " : "A cobrança de {$value} da conta {$account->name} venceu em {$due}. ").($paused
                        ? 'Por isso, o envio de envelopes está parado. Ele volta sozinho assim que você pagar'.($count > 1 ? ' todas' : '').'. '
                        : 'Se você não pagar até '.Dates::date($until).', o envio de envelopes para no dia seguinte. ').$kept,
                    'details' => array_values(array_filter([
                        ['label' => 'Valor', 'value' => $value],
                        ['label' => 'Vencimento', 'value' => (string) $due],
                        $until ? ['label' => 'Pague até', 'value' => (string) Dates::date($until)] : null,
                    ])),
                    'note' => 'Se você já pagou, desconsidere este aviso: o boleto leva até 3 dias úteis para ser confirmado.',
                    'button' => 'Ver a cobrança',
                ]);
        });
    }

    /** Aumento de preço marcado (AnnounceUsagePrices): sino e e-mail com os preços novos, uma vez por tabela e valores. */
    public function usagePrices(Account $account, UsagePrice $price, string $kind): void
    {
        NotificationCenter::safely(function () use ($account, $price, $kind) {
            $admins = $this->admins($account);
            $starts = $price->starts_on->toDateString();
            $key = "usage-prices:{$price->id}:".substr(sha1(json_encode([$starts, $price->tiers, $price->overage_price, $price->free_envelopes, $price->free_months, $price->link_price, $price->custom_link_price])), 0, 12).":{$account->id}";
            if (! $this->center->send($admins, 'billing.usage_prices', ['starts_on' => $starts, 'kind' => $kind], 'account', $account->id, $key, once: true)) {
                return;
            }
            $what = $kind === UsageRecord::OVERAGE ? 'O preço do excedente' : 'Os preços do Pague pelo uso';
            $from = 1;
            $rows = $kind === UsageRecord::OVERAGE ? [['label' => 'Por envelope', 'value' => self::money((float) $price->overage_price)]] : array_map(function (array $t) use (&$from) {
                $row = ['label' => $t['up_to'] === null ? "Do {$from}º em diante" : "Do {$from}º ao {$t['up_to']}º", 'value' => self::money((float) $t['price'])];
                $from = (int) $t['up_to'] + 1;

                return $row;
            }, $price->tiers);
            $links = $kind === UsageRecord::USAGE && app(ShortUrls::class)->offered($account);
            if ($links) {
                array_push($rows, ['label' => 'Link curto', 'value' => self::money((float) $price->link_price)], ['label' => 'Final personalizado, por mês', 'value' => self::money((float) $price->custom_link_price)]);
            }
            $this->mail($admins, 'billing.usage_prices', $what.' no '.config('app.name').($kind === UsageRecord::OVERAGE ? ' muda' : ' mudam').' em '.Dates::date($starts), $kind === UsageRecord::OVERAGE ? 'Novo preço do excedente' : 'Novos preços do Pague pelo uso', [
                'icon' => 'lembrete',
                'lead' => $what.($kind === UsageRecord::OVERAGE ? ' muda' : ' mudam').' em '.Dates::date($starts).' na conta '.$account->name.'. Os envelopes enviados'.($links ? ' e os links curtos criados' : '').' antes dessa data seguem pelos preços de hoje.',
                'details' => $rows,
                'note' => 'Se preferir não continuar, você pode '.($kind === UsageRecord::OVERAGE ? 'desligar o excedente' : 'cancelar').' em Plano e cobrança até lá, sem custo.',
                'button' => 'Ver Plano e cobrança',
            ]);
        });
    }

    /** Cartão recusado na fatura do uso, ou nenhum guardado (UsageCharging): sino e e-mail, uma vez por tentativa. $next: a próxima. */
    public function usageDeclined(UsageInvoice $invoice, Payment $payment, ?CarbonInterface $next): void
    {
        NotificationCenter::safely(function () use ($invoice, $payment, $next) {
            $account = $invoice->account;
            $admins = $this->admins($account);
            $on = $next ? Dates::local($next)->toDateString() : null;
            $this->center->send($admins, 'billing.usage_declined', ['month' => $invoice->month->format('Y-m'), 'total' => (float) $invoice->total, 'next' => $on], 'payment', $payment->id, "usage-declined:{$invoice->id}:{$invoice->attempts}", once: true);
            $until = BillingService::lastDayToPay($payment);
            $this->mail($admins, 'billing.usage_declined', 'O cartão não foi aceito na sua fatura do '.config('app.name'), $invoice->result === 'no_card' ? 'Falta um cartão para a sua fatura' : 'O cartão não foi aceito', [
                'icon' => 'lembrete',
                'lead' => ($invoice->result === 'no_card' ? 'A conta '.$account->name.' não tem um cartão guardado para pagar a fatura' : 'O banco não aprovou o cartão da conta '.$account->name.' na fatura').' de '.self::money((float) $invoice->total).' ('.$invoice->description().'). '
                    .($on ? 'Vamos tentar de novo em '.Dates::date($on).'. ' : '').'Você pode trocar o cartão ou pagar com Pix em Plano e cobrança.',
                'details' => array_values(array_filter([
                    ['label' => 'Valor', 'value' => self::money((float) $invoice->total)],
                    ['label' => 'Vencimento', 'value' => (string) Dates::date($payment->due_date?->toDateString())],
                    $on ? ['label' => 'Nova tentativa', 'value' => (string) Dates::date($on)] : null,
                ])),
                'note' => $until ? 'Por enquanto, nada muda: os envios continuam. Eles só param se a fatura seguir em aberto depois de '.Dates::date($until).', e você é avisado antes.' : null,
                'button' => 'Ver a fatura',
            ]);
        });
    }

    /** Pague pelo uso cancelado (UsagePlan::leave): sino para os outros administradores e e-mail para todos, como comprovante. */
    public function usageCanceled(Account $account, User $by, ?Plan $fallback, float $balance): void
    {
        NotificationCenter::safely(function () use ($account, $by, $fallback, $balance) {
            $admins = $this->admins($account);
            $this->center->send($admins->reject(fn (User $u) => (int) $u->id === (int) $by->id), 'billing.plan_canceled', ['plan' => 'Pague pelo uso', 'usage' => true, 'by' => $by->name], 'account', $account->id, 'usage-canceled:'.$account->id.':'.now()->getTimestamp(), once: true);
            $this->mail($admins, 'billing.plan_canceled', 'Pague pelo uso cancelado', 'O Pague pelo uso foi cancelado', [
                'icon' => 'cancelado',
                'lead' => $by->name.' cancelou o Pague pelo uso da conta '.$account->name.'. '.($balance > 0 ? 'O que já foi usado, '.self::money($balance).' até agora, sai na fatura do dia 1º. ' : 'Não há nada a pagar. ')
                    .($fallback ? 'A conta está agora no plano '.$fallback->name.'.' : 'O envio de envelopes está parado até você contratar um plano. Seus envelopes, documentos e modelos continuam disponíveis.')
                    .(($links = app(ShortUrls::class)->customsAfter($account, $fallback)) ? ' '.$links : ''),
            ]);
        });
    }

    /** Teste grátis acabando (TrialService::sweep, REMIND_DAYS antes do último dia): sino e e-mail. */
    public function trialEnding(Account $account, Subscription $sub, ?Plan $fallback): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $fallback) {
            $plan = $sub->plan;
            $until = $sub->trial_ends_at?->toDateString();
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.trial_ending', ['plan' => $plan?->name, 'until' => $until, 'fallback' => $fallback?->name], 'subscription', $sub->id, "trial-ending:{$sub->id}", once: true);
            $after = $fallback ? 'Sem assinatura, a conta volta ao plano '.$fallback->name.' no dia seguinte.' : 'Sem assinatura, a conta para de enviar envelopes no dia seguinte, até contratar um plano; os documentos continuam disponíveis.';
            $this->mail($admins, 'billing.trial_ending', 'Seu teste grátis do '.config('app.name').' vai até '.Dates::date($until), 'Seu teste grátis está acabando', [
                'icon' => 'lembrete',
                'lead' => 'O teste grátis do plano '.$plan?->name.' da conta '.$account->name.' vai até '.Dates::date($until).'. Assine para continuar com os recursos do plano sem interrupção. '.$after,
                'details' => array_values(array_filter([
                    ['label' => 'Plano', 'value' => (string) $plan?->name],
                    ['label' => 'Último dia do teste', 'value' => (string) Dates::date($until)],
                    $plan ? ['label' => 'Depois', 'value' => self::price($plan)] : null,
                ])),
            ]);
        });
    }

    /** Teste grátis encerrado sem assinatura (TrialService::end): sino e e-mail. */
    public function trialEnded(Account $account, Subscription $sub, ?Plan $fallback): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $fallback) {
            $plan = $sub->plan;
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.trial_ended', ['plan' => $plan?->name, 'fallback' => $fallback?->name], 'subscription', $sub->id, "trial-ended:{$sub->id}", once: true);
            $this->mail($admins, 'billing.trial_ended', 'Seu teste grátis do '.config('app.name').' terminou', 'Seu teste grátis terminou', [
                'icon' => 'lembrete',
                'lead' => 'O teste grátis do plano '.$plan?->name.' da conta '.$account->name.' terminou. '.($fallback
                    ? 'A conta voltou ao plano '.$fallback->name.'. Para continuar com os recursos do '.$plan?->name.', assine em Plano e cobrança.'
                    : 'O envio de envelopes está parado até você contratar um plano em Plano e cobrança. Seus envelopes, documentos e modelos continuam disponíveis.'),
                'details' => $plan ? [['label' => 'Plano '.$plan->name, 'value' => self::price($plan)]] : [],
            ]);
        });
    }

    /** Período grátis acabando (FreePlanService::sweep, 3 dias antes do último dia): sino e e-mail. */
    public function freeEnding(Account $account): void
    {
        NotificationCenter::safely(function () use ($account) {
            $until = $account->free_until?->toDateString();
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.free_ending', ['plan' => $account->plan?->name, 'until' => $until], 'account', $account->id, "free-ending:{$account->id}", once: true);
            $this->mail($admins, 'billing.free_ending', 'Seu período grátis no '.config('app.name').' vai até '.Dates::date($until), 'Seus dias grátis estão acabando', [
                'icon' => 'lembrete',
                'lead' => 'O plano '.$account->plan?->name.' da conta '.$account->name.' é grátis até '.Dates::date($until).' e não é renovado. Contrate um plano para continuar: sem um plano pago, o envio de envelopes para no dia seguinte. Seus documentos continuam disponíveis.',
                'details' => [
                    ['label' => 'Plano', 'value' => (string) $account->plan?->name],
                    ['label' => 'Último dia grátis', 'value' => (string) Dates::date($until)],
                ],
            ]);
        });
    }

    /** Período grátis encerrado e envios parados até contratar (FreePlanService::sweep): sino e e-mail. */
    public function freeEnded(Account $account): void
    {
        NotificationCenter::safely(function () use ($account) {
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.free_ended', ['plan' => $account->plan?->name], 'account', $account->id, "free-ended:{$account->id}", once: true);
            $this->mail($admins, 'billing.free_ended', 'Os envios da sua conta no '.config('app.name').' estão parados', 'O período grátis terminou', [
                'icon' => 'lembrete',
                'lead' => 'Os dias grátis do plano '.$account->plan?->name.' da conta '.$account->name.' terminaram sem um plano pago, e o envio de envelopes está parado. Para voltar a enviar, contrate um plano em Plano e cobrança. Seus envelopes, documentos e modelos continuam disponíveis.',
            ]);
        });
    }

    /**
     * Plano cancelado pelo cliente (PlanCancellation::cancel): sino para os outros administradores (quem cancelou já vê
     * a confirmação na tela) e e-mail para todos, quem cancelou inclusive, como comprovante.
     */
    public function planCanceled(Account $account, Subscription $sub, User $by, ?Plan $fallback): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $by, $fallback) {
            $plan = $sub->plan;
            $until = $sub->ends_at?->toDateString();
            $admins = $this->admins($account);
            $others = $admins->reject(fn (User $u) => (int) $u->id === (int) $by->id);
            $this->center->send($others, 'billing.plan_canceled', ['plan' => $plan?->name, 'until' => $until, 'by' => $by->name], 'subscription', $sub->id, 'plan-canceled:'.$sub->id.':'.$sub->canceled_at?->getTimestamp(), once: true);
            $after = $fallback
                ? 'Depois dessa data, a conta vai para o plano '.$fallback->name.'.'
                : 'Depois dessa data, o envio de envelopes para até você contratar um plano. Seus envelopes, documentos e modelos continuam disponíveis.';
            $this->mail($admins, 'billing.plan_canceled', 'Plano '.$plan?->name.' cancelado: acesso até '.Dates::date($until), 'Seu plano foi cancelado', [
                'icon' => 'cancelado',
                'lead' => $by->name.' cancelou o plano '.$plan?->name.' da conta '.$account->name.'. A cobrança recorrente já foi cancelada: nenhuma nova cobrança será feita. Você continua com o plano, com todos os recursos, até '.Dates::date($until).'. '.$after,
                'details' => [
                    ['label' => 'Plano', 'value' => (string) $plan?->name],
                    ['label' => 'Acesso até', 'value' => (string) Dates::date($until)],
                    ['label' => 'Cobrança recorrente', 'value' => 'Cancelada em '.Dates::dateTime($sub->canceled_at)],
                ],
                'note' => 'Mudou de ideia? Até '.Dates::date($until).', é só clicar em Desfazer cancelamento em Plano e cobrança: a renovação volta como antes.',
            ]);
        });
    }

    /**
     * Cancelamento desfeito (PlanCancellation::resume): sino para os outros administradores e e-mail para todos, quem
     * desfez inclusive, como comprovante da renovação de volta.
     */
    public function planResumed(Account $account, Subscription $sub, User $by, bool $viaLink): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $by, $viaLink) {
            $plan = $sub->plan;
            $due = $sub->next_due_date?->toDateString();
            $admins = $this->admins($account);
            $others = $admins->reject(fn (User $u) => (int) $u->id === (int) $by->id);
            $this->center->send($others, 'billing.plan_resumed', ['plan' => $plan?->name, 'due' => $due, 'by' => $by->name, 'via_link' => $viaLink], 'subscription', $sub->id, 'plan-resumed:'.$sub->id.':'.now()->getTimestamp(), once: true);
            $this->mail($admins, 'billing.plan_resumed', 'Renovação do plano '.$plan?->name.' de volta: próxima cobrança em '.Dates::date($due), 'O cancelamento foi desfeito', [
                'icon' => 'concluido',
                'lead' => $by->name.' desfez o cancelamento do plano '.$plan?->name.' da conta '.$account->name.'. A renovação automática voltou como antes: a próxima cobrança, de '.self::money($sub->effectiveValue()).', vence em '.Dates::date($due).'.'
                    .($viaLink ? ' Ela chega com um link para pagar, por cartão, Pix ou boleto.' : ''),
                'details' => [
                    ['label' => 'Plano', 'value' => (string) $plan?->name],
                    ['label' => 'Próxima cobrança', 'value' => self::money($sub->effectiveValue()).' em '.Dates::date($due)],
                ],
            ]);
        });
    }

    /** Plano cancelado acabando (PlanCancellation::sweep, REMIND_DAYS antes do último dia): sino e e-mail. */
    public function planEnding(Account $account, Subscription $sub, ?Plan $fallback): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $fallback) {
            $plan = $sub->plan;
            $until = $sub->ends_at?->toDateString();
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.plan_ending', ['plan' => $plan?->name, 'until' => $until, 'fallback' => $fallback?->name], 'subscription', $sub->id, 'plan-ending:'.$sub->id.':'.$sub->canceled_at?->getTimestamp(), once: true);
            $after = $fallback ? 'Depois, a conta vai para o plano '.$fallback->name.'.' : 'Depois, o envio de envelopes para até você contratar um plano; os documentos continuam disponíveis.';
            $this->mail($admins, 'billing.plan_ending', 'Seu plano no '.config('app.name').' vai até '.Dates::date($until), 'Seu plano está acabando', [
                'icon' => 'lembrete',
                'lead' => 'O plano '.$plan?->name.' da conta '.$account->name.' foi cancelado e vai até '.Dates::date($until).', sem renovação. '.$after.' Para continuar com ele, clique em Desfazer cancelamento em Plano e cobrança: a renovação volta como antes.',
                'details' => [
                    ['label' => 'Plano', 'value' => (string) $plan?->name],
                    ['label' => 'Último dia', 'value' => (string) Dates::date($until)],
                ],
            ]);
        });
    }

    /** Plano cancelado encerrado no fim do período pago (PlanCancellation::end) ou pelo estorno (BillingService::endRefunded): sino e e-mail. */
    public function planEnded(Account $account, Subscription $sub, ?Plan $fallback, bool $refunded = false): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $fallback, $refunded) {
            $plan = $sub->plan;
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.plan_ended', ['plan' => $plan?->name, 'fallback' => $fallback?->name] + ($refunded ? ['refunded' => true] : []), 'subscription', $sub->id, "plan-ended:{$sub->id}", once: true);
            $this->mail($admins, 'billing.plan_ended', 'Seu plano no '.config('app.name').' terminou', 'Seu plano terminou', [
                'icon' => 'lembrete',
                'lead' => ($refunded ? 'O pagamento do plano '.$plan?->name.' da conta '.$account->name.' foi estornado, e o plano terminou. Nenhuma nova cobrança será feita. ' : 'O período pago do plano cancelado '.$plan?->name.' da conta '.$account->name.' terminou. ').($fallback
                    ? 'A conta foi para o plano '.$fallback->name.'. Para voltar aos recursos do '.$plan?->name.', contrate em Plano e cobrança.'
                    : 'O envio de envelopes está parado até você contratar um plano em Plano e cobrança. Seus envelopes, documentos e modelos continuam disponíveis.'),
            ]);
        });
    }

    /** "R$ 29,90". */
    protected static function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }

    /** "R$ 29,90 por mês" (com o desconto do plano). */
    protected static function price(Plan $plan): string
    {
        return 'R$ '.number_format($plan->effectivePrice(), 2, ',', '.').' por '.($plan->cycle === 'yearly' ? 'ano' : 'mês');
    }

    /**
     * E-mail (layout único do Notifier) para quem quer este aviso também por e-mail; falha não interrompe nada. A nota
     * (`note`) vai no parâmetro próprio do Notifier::plain, não entre as opções.
     */
    protected function mail(Collection $users, string $type, string $subject, string $heading, array $options): void
    {
        [$note, $button] = [$options['note'] ?? null, $options['button'] ?? 'Ver planos'];
        unset($options['note'], $options['button']);
        foreach ($users as $user) {
            if (! $user->email || ! NotificationCatalog::wants($user, $type, 'email')) {
                continue;
            }
            try {
                app(Notifier::class)->plain($user->email, $subject, $heading, [], $button, route('settings.plan'), $note, $options);
            } catch (\Throwable $e) {
                Log::warning('Falha ao mandar o e-mail do aviso da conta', ['type' => $type, 'user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Aplicativo conectado à conta (OAuth): sino para os outros administradores (quem autorizou acabou de ver a tela de
     * consentimento).
     */
    public function appConnected(OauthConnection $connection): void
    {
        NotificationCenter::safely(function () use ($connection) {
            $account = Account::find($connection->account_id);
            if (! $account) {
                return;
            }
            $others = $this->admins($account)->reject(fn (User $u) => (int) $u->id === (int) $connection->user_id);
            $this->center->send($others, 'account.app_connected', ['app' => $connection->client?->name, 'by' => $connection->user?->name], 'oauth_connection', $connection->id, 'app-connected:'.$connection->id, once: true);
        });
    }

    /**
     * Aplicativo desconectado: sino para os administradores (menos quem desconectou na tela), com o motivo quando foi o
     * próprio aplicativo ou a segurança do ODSign.
     */
    public function appDisconnected(OauthConnection $connection, ?User $by, string $reason): void
    {
        NotificationCenter::safely(function () use ($connection, $by, $reason) {
            $account = Account::find($connection->account_id);
            if (! $account) {
                return;
            }
            $admins = $this->admins($account)->reject(fn (User $u) => $by && (int) $u->id === (int) $by->id);
            $this->center->send($admins, 'account.app_disconnected', ['app' => $connection->client?->name, 'by' => $by?->name, 'reason' => $reason], 'oauth_connection', $connection->id, 'app-disconnected:'.$connection->id, once: true);
        });
    }

    /**
     * Mudança relevante na Política de privacidade ou no Acordo de tratamento de dados (Política, seção 16), com o resumo
     * do que muda. Disparo manual a cada versão publicada, junto do e-mail (docs/legal).
     */
    public function legalChanged(Account $account, string $version, string $summary): void
    {
        NotificationCenter::safely(function () use ($account, $version, $summary) {
            $this->center->send($this->admins($account), 'account.legal_changed', ['summary' => $summary], 'account', $account->id, "legal:{$version}", once: true);
        });
    }

    /** @return Collection<int, User> */
    protected function admins(Account $account): Collection
    {
        return User::where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')->get();
    }
}
