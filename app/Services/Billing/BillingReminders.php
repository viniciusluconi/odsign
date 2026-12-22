<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Sms\SmsService;
use App\Support\Dates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Lembretes de cobrança da plataforma por SMS (Superadmin › Cobranças › Lembretes por SMS):
 *
 * - antes do vencimento, nos dias escolhidos (ex.: 3 e 1 dia antes), exceto assinaturas no cartão de crédito,
 *   que o Asaas cobra automaticamente;
 * - em atraso (inadimplência), nos dias de atraso escolhidos (ex.: 1, 3 e 7), para qualquer forma de pagamento.
 *
 * Vão para o celular dos administradores da conta (confirmados primeiro). Cada etapa de cada cobrança sai uma
 * vez só (o histórico de SMS guarda a etapa em "reference"). Não contam na cota de SMS do plano.
 */
class BillingReminders
{
    public const SETTING = 'billing.sms_reminders';

    public const DEFAULTS = ['before_enabled' => true, 'before_days' => [3, 1], 'overdue_enabled' => true, 'overdue_days' => [1, 3, 7]];

    /** Formas de pagamento debitadas automaticamente nas assinaturas (sem lembrete antes do vencimento). */
    public const AUTOMATIC = ['CREDIT_CARD'];

    public function __construct(protected SmsService $sms) {}

    /** @return array{before_enabled: bool, before_days: list<int>, overdue_enabled: bool, overdue_days: list<int>} */
    public static function settings(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        $s = (is_array($saved) ? $saved : []) + self::DEFAULTS;
        $days = fn ($v, int $max) => collect(is_array($v) ? $v : [])->map(fn ($d) => (int) $d)->filter(fn ($d) => $d >= 1 && $d <= $max)->unique()->sortDesc()->values()->all();

        return [
            'before_enabled' => (bool) $s['before_enabled'],
            'before_days' => $days($s['before_days'], 30),
            'overdue_enabled' => (bool) $s['overdue_enabled'],
            'overdue_days' => array_reverse($days($s['overdue_days'], 60)),
        ];
    }

    public static function save(array $data): void
    {
        Setting::put(self::SETTING, json_encode(array_intersect_key($data, self::DEFAULTS) + self::DEFAULTS));
    }

    /** Assinatura cobrada automaticamente (cartão de crédito): não recebe lembrete antes do vencimento. */
    public static function automatic(Payment $p): bool
    {
        if (! $p->subscription_id) {
            return false;
        }
        $type = strtoupper((string) ($p->subscription?->billing_type ?: $p->billing_type));

        return in_array($type, self::AUTOMATIC, true) || in_array(strtoupper((string) $p->billing_type), self::AUTOMATIC, true);
    }

    /**
     * Envia os lembretes do dia. Roda pelo agendador (billing:sms-reminders) uma vez por dia; pode rodar de novo
     * sem duplicar.
     *
     * @return array{before: int, overdue: int}
     */
    public function run(?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::parse(Dates::today()))->copy()->startOfDay();
        $s = self::settings();
        $out = ['before' => 0, 'overdue' => 0];
        if ($s['before_enabled'] && $this->sms->ready('billing_reminder')) {
            foreach ($s['before_days'] as $d) {
                $payments = $this->owed(['pending'])->whereDate('due_date', $today->copy()->addDays($d)->toDateString())->get();
                foreach ($payments as $p) {
                    if (! self::automatic($p)) {
                        $out['before'] += $this->send($p, 'billing_reminder', "before:{$d}", $d);
                    }
                }
            }
        }
        if ($s['overdue_enabled'] && $this->sms->ready('billing_overdue')) {
            foreach ($s['overdue_days'] as $d) {
                // Cobranças só locais não mudam para "vencida" sozinhas: pendente com vencimento passado também conta.
                $payments = $this->owed(['overdue', 'pending'])->whereDate('due_date', $today->copy()->subDays($d)->toDateString())->get();
                foreach ($payments as $p) {
                    $out['overdue'] += $this->send($p, 'billing_overdue', "overdue:{$d}", $d);
                }
            }
        }

        return $out;
    }

    /**
     * Cobranças em aberto de quem deve de fato: a de um pedido que nunca foi pago (contratação aberta e abandonada) fica fora,
     * porque o plano nem mudou (a mesma regra da suspensão e do sino, BillingService::countingOverdue).
     *
     * @param  list<string>  $statuses
     * @return Builder<Payment>
     */
    protected function owed(array $statuses): Builder
    {
        return Payment::with(['account.plan', 'subscription'])->whereIn('status', $statuses)
            ->where(fn ($q) => $q->whereNull('subscription_id')->orWhereHas('subscription', fn ($s) => $s->where('status', '<>', 'pending')));
    }

    /** Envia a etapa ($reference) da cobrança para os administradores; devolve quantos SMS foram para a fila. */
    protected function send(Payment $p, string $action, string $reference, int $days): int
    {
        $account = $p->account;
        if (! $account || SmsMessage::where('payment_id', $p->id)->where('reference', $reference)->exists()) {
            return 0;
        }
        $context = ['account_id' => $account->id, 'payment_id' => $p->id, 'reference' => $reference];
        $admins = $this->admins($account);
        if (! $admins) {
            SmsMessage::create($context + ['action' => $action, 'to' => '', 'status' => 'skipped', 'error' => 'A conta não tem administrador com celular cadastrado.']);

            return 0;
        }
        $sent = 0;
        foreach ($admins as $admin) {
            $message = $this->sms->queue($action, $admin->phone, [
                'nome' => SmsService::firstName($admin->name),
                'empresa' => $account->name,
                'valor' => 'R$ '.number_format((float) $p->value, 2, ',', '.'),
                'vencimento' => (string) Dates::date($p->due_date?->toDateString()),
                'dias' => (string) $days,
                'fatura' => $p->invoice_url ?: Notifier::url('login'),
                'plano' => $account->plan?->name ?? '',
            ], $context + ['user_id' => $admin->id]);
            $sent += $message && $message->status !== 'skipped' ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Administradores ativos com celular: os confirmados (um SMS por número); sem nenhum confirmado, o primeiro
     * administrador com celular cadastrado.
     *
     * @return list<User>
     */
    public function admins(Account $account): array
    {
        $admins = $account->users()->where('role', 'admin')->where('status', 'active')->where('is_superadmin', false)->whereNotNull('phone')->orderBy('id')->get();
        $verified = $admins->whereNotNull('phone_verified_at')->unique('phone')->values();

        return ($verified->isNotEmpty() ? $verified : $admins->take(1))->all();
    }
}
