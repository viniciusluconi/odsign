<?php

namespace App\Services\Notifications;

use App\Models\Account;
use App\Models\OauthConnection;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Notifier;
use App\Support\Dates;
use App\Support\EnvelopeQuota;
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
            $used = EnvelopeQuota::sentSince($account->id, $month);
            $ym = $month->format('Y-m');
            $data = ['used' => $used, 'limit' => $limit, 'month' => $ym];
            if ($used >= $limit) {
                $this->center->send($this->admins($account), 'plan.limit_reached', $data, 'account', $account->id, "limit:100:{$ym}", once: true);
            } elseif ($used >= (int) ceil($limit * 0.8)) {
                $this->center->send($this->admins($account), 'plan.limit_warning', $data, 'account', $account->id, "limit:80:{$ym}", once: true);
            }
        });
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

    /** Convites pelo celular deixaram de sair porque a cota do plano acabou (uma vez por mês e canal). */
    public function channelQuota(Account $account, string $channel): void
    {
        NotificationCenter::safely(function () use ($account, $channel) {
            $ym = Dates::monthStart()->format('Y-m');
            $limit = $account->limit($channel === 'sms' ? 'max_sms_month' : 'max_whatsapp_month');
            $this->center->send($this->admins($account), 'plan.channel_quota', ['channel' => $channel, 'limit' => $limit, 'month' => $ym], 'account', $account->id, "quota:{$channel}:{$ym}", once: true);
        });
    }

    /** $until: o pagamento de um pedido já cancelado vale só até esse dia, sem renovação. */
    public function planActivated(Account $account, ?Plan $plan, int|string $subscriptionId, ?string $until = null): void
    {
        NotificationCenter::safely(function () use ($account, $plan, $subscriptionId, $until) {
            $this->center->send($this->admins($account), 'billing.plan_activated', ['plan' => $plan?->name] + ($until ? ['until' => $until] : []), 'subscription', $subscriptionId, "plan:{$subscriptionId}", once: true);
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

    /** Teste grátis acabando (TrialService::sweep, REMIND_DAYS antes do último dia): sino e e-mail. */
    public function trialEnding(Account $account, Subscription $sub, ?Plan $fallback): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $fallback) {
            $plan = $sub->plan;
            $until = $sub->trial_ends_at?->toDateString();
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.trial_ending', ['plan' => $plan?->name, 'until' => $until, 'fallback' => $fallback?->name], 'subscription', $sub->id, "trial-ending:{$sub->id}", once: true);
            $after = $fallback ? 'Sem assinatura, a conta volta ao plano '.$fallback->name.' no dia seguinte.' : 'Sem assinatura, a conta é suspensa no dia seguinte e só volta contratando um plano.';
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
                    : 'A conta foi suspensa até contratar um plano: entre e contrate em Plano e cobrança. Seus envelopes, documentos e modelos continuam guardados.'),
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
                'lead' => 'O plano '.$account->plan?->name.' da conta '.$account->name.' é grátis até '.Dates::date($until).' e não é renovado. Contrate um plano para continuar: sem um plano pago, a conta é suspensa no dia seguinte e só volta contratando um plano.',
                'details' => [
                    ['label' => 'Plano', 'value' => (string) $account->plan?->name],
                    ['label' => 'Último dia grátis', 'value' => (string) Dates::date($until)],
                ],
            ]);
        });
    }

    /** Período grátis encerrado e conta suspensa até contratar (FreePlanService::sweep): sino e e-mail. */
    public function freeEnded(Account $account): void
    {
        NotificationCenter::safely(function () use ($account) {
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.free_ended', ['plan' => $account->plan?->name], 'account', $account->id, "free-ended:{$account->id}", once: true);
            $this->mail($admins, 'billing.free_ended', 'Sua conta no '.config('app.name').' foi suspensa', 'O período grátis terminou', [
                'icon' => 'lembrete',
                'lead' => 'Os dias grátis do plano '.$account->plan?->name.' da conta '.$account->name.' terminaram sem um plano pago, e a conta foi suspensa. Para reativá-la, entre e contrate um plano em Plano e cobrança: seus envelopes, documentos e modelos continuam guardados.',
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
                : 'Depois dessa data, a conta fica suspensa até contratar um plano. Seus envelopes, documentos e modelos continuam guardados.';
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
            $after = $fallback ? 'Depois, a conta vai para o plano '.$fallback->name.'.' : 'Depois, a conta fica suspensa até contratar um plano.';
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

    /** Plano cancelado encerrado no fim do período pago (PlanCancellation::end): sino e e-mail. */
    public function planEnded(Account $account, Subscription $sub, ?Plan $fallback): void
    {
        NotificationCenter::safely(function () use ($account, $sub, $fallback) {
            $plan = $sub->plan;
            $admins = $this->admins($account);
            $this->center->send($admins, 'billing.plan_ended', ['plan' => $plan?->name, 'fallback' => $fallback?->name], 'subscription', $sub->id, "plan-ended:{$sub->id}", once: true);
            $this->mail($admins, 'billing.plan_ended', 'Seu plano no '.config('app.name').' terminou', 'Seu plano terminou', [
                'icon' => 'lembrete',
                'lead' => 'O período pago do plano cancelado '.$plan?->name.' da conta '.$account->name.' terminou. '.($fallback
                    ? 'A conta foi para o plano '.$fallback->name.'. Para voltar aos recursos do '.$plan?->name.', contrate em Plano e cobrança.'
                    : 'A conta foi suspensa até contratar um plano: entre e contrate em Plano e cobrança. Seus envelopes, documentos e modelos continuam guardados.'),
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
        $note = $options['note'] ?? null;
        unset($options['note']);
        foreach ($users as $user) {
            if (! $user->email || ! NotificationCatalog::wants($user, $type, 'email')) {
                continue;
            }
            try {
                app(Notifier::class)->plain($user->email, $subject, $heading, [], 'Ver planos', route('settings.plan'), $note, $options);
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
