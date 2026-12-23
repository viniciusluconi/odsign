<?php

namespace App\Services\Support\Concerns;

use App\Jobs\DeliverWebhook;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Auth\PasswordLinks;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentMethodChange;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\PlanChange;
use App\Services\Erasure;
use App\Services\Support\SupportToolDenied;
use App\Support\Dates;
use App\Support\TaxId;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * A conta pelo atendimento, sempre por um administrador dela: plano menor, pedido em aberto, forma de pagamento, dados da empresa,
 * usuários e webhooks. As mesmas regras de Configurações; cortesia, desconto, estorno e limite próprio não existem aqui.
 */
trait ActsOnAccount
{
    /**
     * Plano menor: começa no próximo vencimento, sem pagar agora. O valor de agora não é devolvido nem descontado.
     *
     * @return array<string, mixed>
     */
    protected function scheduleSmallerPlan(User $user, Plan $plan, string $preview, string $conversation): array
    {
        $changes = app(PlanChange::class);
        $sub = $changes->available($user->account, $plan) ?? throw new SupportToolDenied('Esta mudança não está mais disponível. Consulte odsign_resumo_da_conta.');
        $data = ['plano' => $plan->id, 'tipo' => 'menor', 'valor' => $plan->effectivePrice(), 'quando' => (string) $sub->paidUntil()];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_alterar_plano', $user, $data, [
                'plano_atual' => $sub->plan?->name,
                'plano_novo' => $plan->name,
                'valor' => PlanCatalog::money($plan->effectivePrice()).($plan->cycle === 'yearly' ? ' por ano' : ' por mês'),
                'quando_muda' => 'Em '.Dates::date($sub->paidUntil()).', no próximo vencimento. Nada é cobrado agora, e o plano atual vale até lá.',
                'da_para_desistir' => 'Até esse dia.',
            ]);
        }
        $this->consume($conversation, 'odsign_alterar_plano', $user, $data, $preview);
        $sub = $this->billed(fn () => $changes->schedule($user->account, $plan));

        return ['feito' => true, 'plano_novo' => $sub->nextPlan?->name, 'comeca_em' => Dates::date($sub->next_plan_on?->toDateString()), 'plano_ate_la' => $sub->plan?->name];
    }

    /** @return array<string, mixed> */
    protected function keepPlan(User $user, string $preview, string $conversation): array
    {
        $sub = $user->account->subscription()->with(['plan', 'nextPlan'])->first();
        if (! $sub?->next_plan_id) {
            throw new SupportToolDenied('Não há uma mudança de plano marcada.');
        }
        $data = ['sub' => $sub->id, 'proximo' => $sub->next_plan_id];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_desistir_da_mudanca', $user, $data, [
                'mudanca_marcada' => 'Do '.$sub->plan?->name.' para o '.$sub->nextPlan?->name.', em '.Dates::date($sub->next_plan_on?->toDateString()),
                'depois' => 'A conta continua no '.$sub->plan?->name.', por '.PlanCatalog::money($sub->effectiveValue()).', como antes.',
            ]);
        }
        $this->consume($conversation, 'odsign_desistir_da_mudanca', $user, $data, $preview);
        $sub = $this->billed(fn () => app(PlanChange::class)->undo($user->account));

        return ['feito' => true, 'plano' => $sub->plan?->name];
    }

    /** @return array<string, mixed> */
    protected function cancelOrder(User $user, string $preview, string $conversation): array
    {
        $order = $user->account->pendingSubscription()->with('plan')->first() ?? throw new SupportToolDenied('Não há pedido de plano aguardando pagamento.');
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_cancelar_pedido', $user, ['pedido' => $order->id], [
                'pedido' => 'Plano '.$order->plan?->name.', '.PlanCatalog::money($order->effectiveValue()),
                'depois' => 'A cobrança deste pedido deixa de valer, e o plano atual continua como está.',
            ]);
        }
        $this->consume($conversation, 'odsign_cancelar_pedido', $user, ['pedido' => $order->id], $preview);

        return $this->billed(function () use ($user, $order) {
            $billing = app(BillingService::class);
            if (! $billing->confirmPending($order) && ! $order->asaas_subscription_id) {
                throw new RuntimeException(BillingService::waiting($order));
            }
            $done = $order->status === 'pending' ? $billing->cancelPending($order) : null;
            if (in_array($order->status, ['active', 'overdue'], true)) {
                return ['feito' => false, 'orientacao' => 'O pagamento já tinha sido aprovado, e o plano '.$order->plan?->name.' está ativo.'];
            }
            ActivityLog::record('support_action', $user->account, ['plan' => $order->plan?->name], 'Pedido do plano '.$order->plan?->name.' cancelado pelo atendimento, a pedido de '.$user->name);

            return ['feito' => true, 'orientacao' => 'Pedido cancelado.'.($done === false ? ' O sistema de pagamentos não respondeu agora: se a cobrança ainda chegar, não precisa pagar.' : '')];
        });
    }

    /** @return array<string, mixed> */
    protected function changeMethod(User $user, string $method, string $preview, string $conversation): array
    {
        if ($method === 'cartao') {
            return ['link' => route('settings.plan'), 'orientacao' => 'O cartão é informado pela própria pessoa, na página de pagamento: em Plano e cobrança, na forma de pagamento, escolher Cartão de crédito. Nunca peça nem aceite dados de cartão no chat.'];
        }
        $type = self::METHODS[$method] ?? throw new SupportToolDenied('Escolha pix, boleto ou cartao.');
        $sub = app(PaymentMethodChange::class)->current($user->account) ?? throw new SupportToolDenied('Não há uma assinatura paga em que trocar a forma de pagamento.');
        if ($sub->billing_type === $type && ! $sub->next_billing_type) {
            throw new SupportToolDenied('A forma de pagamento já é '.PaymentMethodChange::LABELS[$type].'.');
        }
        $data = ['sub' => $sub->id, 'forma' => $type];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_trocar_forma_de_pagamento', $user, $data, [
                'plano' => $sub->plan?->name,
                'de' => PaymentMethodChange::LABELS[$sub->billing_type] ?? 'escolha na fatura',
                'para' => PaymentMethodChange::LABELS[$type],
                'depois' => 'Vale para as próximas cobranças e para as que estão em aberto, com o mesmo valor e o mesmo vencimento.',
            ]);
        }
        $this->consume($conversation, 'odsign_trocar_forma_de_pagamento', $user, $data, $preview);
        $this->billed(fn () => app(PaymentMethodChange::class)->to($user->account, $type));

        return ['feito' => true, 'forma_de_pagamento' => PaymentMethodChange::LABELS[$type]];
    }

    /**
     * @param  array<string, string>  $in
     * @return array<string, mixed>
     */
    protected function updateCompany(User $user, array $in, string $preview, string $conversation): array
    {
        $account = $user->account;
        $data = [];
        if (($name = trim($in['nome'] ?? '')) !== '' && $name !== $account->name) {
            $data['name'] = $name;
        }
        if (($document = trim($in['documento'] ?? '')) !== '') {
            if (! TaxId::valid($document)) {
                throw new SupportToolDenied('O CPF ou CNPJ não é válido. Confira o número com a pessoa.');
            }
            if (TaxId::normalize($document) !== TaxId::normalize($account->document)) {
                $data['document'] = TaxId::format($document);
            }
        }
        if (($email = mb_strtolower(trim($in['email'] ?? ''))) !== '' && $email !== $account->email) {
            $data['email'] = $email;
        }
        Validator::make($data, ['name' => ['string', 'max:150'], 'email' => ['email:filter', 'max:190']])->validate();
        if ($data === []) {
            throw new SupportToolDenied('Com estes dados nada muda na conta.');
        }
        $labels = ['name' => 'nome', 'document' => 'cpf_ou_cnpj', 'email' => 'email'];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_atualizar_dados_da_conta', $user, $data, [
                'mudancas' => collect($data)->map(fn (string $v, string $k) => $labels[$k].': '.($account->{$k} ? 'de '.$account->{$k}.' para ' : '').$v)->values()->all(),
            ]);
        }
        $this->consume($conversation, 'odsign_atualizar_dados_da_conta', $user, $data, $preview);
        $account->update($data);

        return ['feito' => true, 'conta' => ['nome' => $account->name, 'cpf_ou_cnpj' => $account->document, 'email' => $account->email]];
    }

    // ---------------------------------------------------------------- usuários

    /** @return array<string, mixed> */
    protected function people(User $user): array
    {
        $account = $user->account;
        $limit = $account->limit('max_users');
        $invite = ['sent' => 'convite enviado', 'expired' => 'convite vencido'];

        return [
            'usuarios' => $account->users()->where('is_superadmin', false)->orderBy('name')->orderBy('id')->limit(100)->get()->map(fn (User $u) => array_filter([
                'id' => (string) $u->id,
                'nome' => $u->name,
                'email' => $u->email,
                'perfil' => User::ROLES[$u->role] ?? $u->role,
                'situacao' => $u->status === 'active' ? 'ativo' : 'bloqueado',
                'convite' => $invite[PasswordLinks::inviteStatus($u) ?? ''] ?? null,
                'ultimo_acesso' => Dates::dateTime($u->last_login_at),
                'e_a_propria_pessoa' => $u->id === $user->id ?: null,
            ], fn ($v) => $v !== null))->values()->all(),
            'limite' => $limit === null ? 'ilimitado' : $account->users()->count().' de '.$limit,
        ];
    }

    /**
     * @param  array<string, string>  $in
     * @return array<string, mixed>
     */
    protected function managePerson(User $user, array $in, string $preview, string $conversation): array
    {
        $action = trim($in['acao'] ?? '');
        if ($action === 'convidar') {
            return $this->invitePerson($user, $in, $preview, $conversation);
        }
        $id = trim($in['usuario_id'] ?? '');
        $person = ctype_digit($id) ? $user->account->users()->where('is_superadmin', false)->whereKey((int) $id)->first() : null;
        if (! $person) {
            throw new SupportToolDenied('Usuário não encontrado nesta conta. Use odsign_usuarios para ver os ids.');
        }
        $links = app(PasswordLinks::class);
        if ($action === 'enviar_link') {
            if ($person->status !== 'active') {
                throw new SupportToolDenied('Usuário bloqueado não recebe o link. Desbloqueie antes.');
            }
            $invite = PasswordLinks::isInvite($person);
            if (! $links->send($person, $user)) {
                throw new SupportToolDenied('Um link acabou de ser enviado para esta pessoa. Espere um minuto.');
            }

            return ['feito' => true, 'enviado_para' => $person->email, 'tipo' => $invite ? 'convite' : 'link para criar nova senha'];
        }
        if ($person->id === $user->id) {
            throw new SupportToolDenied('A pessoa não pode mudar, bloquear nem excluir o próprio acesso de administrador. Outro administrador da conta faz isso.');
        }
        $role = trim($in['perfil'] ?? '');
        [$change, $after] = match ($action) {
            'mudar_perfil' => [
                isset(User::ROLES[$role]) ? ($role !== $person->role ? ['role' => $role] : throw new SupportToolDenied('Esta pessoa já tem esse perfil.')) : throw new SupportToolDenied('O perfil precisa ser admin, sender ou viewer.'),
                'O perfil passa de '.(User::ROLES[$person->role] ?? $person->role).' para '.User::ROLES[$role].'.',
            ],
            'bloquear' => [$person->status === 'active' ? ['status' => 'blocked'] : throw new SupportToolDenied('Esta pessoa já está bloqueada.'), 'A pessoa deixa de entrar. Os envelopes dela continuam na conta.'],
            'desbloquear' => [$person->status !== 'active' ? ['status' => 'active'] : throw new SupportToolDenied('Esta pessoa já está ativa.'), 'A pessoa volta a entrar, com a mesma senha.'],
            'excluir' => [[], 'O acesso some para sempre. Os envelopes e modelos dela passam para '.$user->name.'.'],
            default => throw new SupportToolDenied('A ação precisa ser convidar, enviar_link, mudar_perfil, bloquear, desbloquear ou excluir.'),
        };
        $data = ['acao' => $action, 'usuario' => $person->id] + $change;
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_gerenciar_usuario', $user, $data, ['usuario' => $person->name.' ('.$person->email.')', 'depois' => $after]);
        }
        $this->consume($conversation, 'odsign_gerenciar_usuario', $user, $data, $preview);
        if ($action === 'excluir') {
            try {
                app(Erasure::class)->user($person, $user);
            } catch (ValidationException) {
                throw new SupportToolDenied('Esta pessoa tem envelopes em outra conta e só a equipe pode excluir. Ofereça bloquear o acesso agora.');
            }

            return ['feito' => true, 'orientacao' => 'Usuário excluído.'];
        }
        $person->update($change);

        return ['feito' => true, 'usuario' => ['nome' => $person->name, 'perfil' => User::ROLES[$person->role], 'situacao' => $person->status === 'active' ? 'ativo' : 'bloqueado']];
    }

    /**
     * @param  array<string, string>  $in
     * @return array<string, mixed>
     */
    protected function invitePerson(User $user, array $in, string $preview, string $conversation): array
    {
        $account = $user->account;
        $limit = $account->limit('max_users');
        if ($limit !== null && $account->users()->count() >= $limit) {
            throw new SupportToolDenied("A conta já usa os {$limit} usuários do plano. Para incluir outro, é preciso um plano maior ou excluir alguém.");
        }
        $data = Validator::make([
            'name' => trim($in['nome'] ?? ''), 'email' => mb_strtolower(trim($in['email'] ?? '')), 'role' => trim($in['perfil'] ?? '') ?: 'sender',
        ], [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:filter', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ], [], ['name' => 'nome', 'email' => 'e-mail', 'role' => 'perfil'])->validate();
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_gerenciar_usuario', $user, $data, [
                'convidar' => $data['name'].' ('.$data['email'].')', 'perfil' => User::ROLES[$data['role']], 'depois' => 'A pessoa recebe um e-mail para criar a senha e passa a contar no limite de usuários.',
            ]);
        }
        $this->consume($conversation, 'odsign_gerenciar_usuario', $user, $data, $preview);
        $person = User::create($data + ['account_id' => $account->id, 'status' => 'active', 'password' => Str::random(40)]);
        app(PasswordLinks::class)->send($person, $user);

        return ['feito' => true, 'convite_enviado_para' => $person->email];
    }

    // ---------------------------------------------------------------- webhooks

    /**
     * @param  array<string, string>  $in
     * @return array<string, mixed>
     */
    protected function webhooks(User $user, array $in): array
    {
        if (! feature('webhooks', $user)) {
            throw new SupportToolDenied('Os webhooks não estão no plano desta conta.');
        }
        $id = trim($in['webhook_id'] ?? '');
        $action = trim($in['acao'] ?? '');
        if ($action !== '') {
            $hook = ctype_digit($id) ? Webhook::where('account_id', $user->account_id)->whereKey((int) $id)->first() : null;
            if (! $hook) {
                throw new SupportToolDenied('Webhook não encontrado nesta conta. Chame sem acao para ver os ids.');
            }
            if ($action === 'testar') {
                if (! RateLimiter::attempt('support-webhook:'.$hook->id, 5, fn () => true, 60)) {
                    throw new SupportToolDenied('Já foram feitos vários testes agora. Espere um minuto.');
                }
                // Pela fila: o servidor do cliente pode demorar mais do que a ferramenta espera.
                $delivery = $hook->deliveries()->create(['event' => 'test.ping', 'payload' => ['event' => 'test.ping', 'sent_at' => now()->toIso8601String()]]);
                DeliverWebhook::dispatch($delivery->id);

                return ['feito' => true, 'orientacao' => 'O teste saiu. Chame de novo sem acao para ver o resultado em entregas.'];
            }
            if (! in_array($action, ['ligar', 'desligar'], true)) {
                throw new SupportToolDenied('A ação precisa ser testar, ligar ou desligar.');
            }
            $hook->update(['active' => $action === 'ligar']);

            return ['feito' => true, 'situacao' => $hook->active ? 'ligado' : 'desligado'];
        }

        return [
            'webhooks' => Webhook::where('account_id', $user->account_id)->orderBy('id')->limit(20)->get()->map(fn (Webhook $w) => [
                'id' => (string) $w->id,
                // Sem a consulta: ela pode levar uma chave do sistema do cliente.
                'endereco' => Str::before($w->url, '?'),
                'situacao' => $w->active ? 'ligado' : 'desligado',
                'eventos' => $w->events,
                'entregas' => $w->deliveries()->limit(5)->get()->map(fn (WebhookDelivery $d) => Dates::dateTime($d->created_at).': '.$d->event.', '
                    .($d->delivered_at ? 'entregue (HTTP '.$d->status_code.')' : ($d->attempts ? 'não entregue depois de '.$d->attempts.' tentativa(s)'.($d->status_code ? ', HTTP '.$d->status_code : '').($d->error ? ': '.mb_substr($d->error, 0, 160) : '') : 'na fila')))->all(),
            ])->all(),
            'onde_ver_no_app' => route('settings.api', ['tab' => 'webhooks']),
        ];
    }

    // ---------------------------------------------------------------- apoio

    /** A recusa da cobrança já vem com a frase para a pessoa. */
    protected function billed(\Closure $fn): mixed
    {
        try {
            return $fn();
        } catch (RuntimeException $e) {
            throw $e instanceof SupportToolDenied ? $e : new SupportToolDenied($e->getMessage());
        }
    }
}
