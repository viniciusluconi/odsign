<?php

namespace App\Services\Journeys;

use App\Jobs\ProcessJourneySend;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\JourneySend;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\SupportContact;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Services\Consent\MarketingConsent;
use App\Services\Help\HelpCenter;
use App\Services\SignupService;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\AccountProfile;
use App\Support\BusinessHours;
use App\Support\Dates;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Jornadas de relacionamento pelo WhatsApp (docs/estrategia-whatsapp.md): para usuários da plataforma e, nas etapas
 * lead_*, para quem conversou pelo chat do site, não respondeu "Agora não" às ofertas e não se cadastrou (contato do
 * site, sem usuário; sai da jornada quando o celular aparece num cadastro).
 *
 * - Gatilhos do app (cadastro, primeiro acesso, cartão recusado, plano ativado) criam a etapa na hora; o agendador
 *   (whatsapp:journeys, a cada 5 min) descobre as demais (dia 2 e 7 sem envio, 60 dias parado, primeira conclusão,
 *   80% e 100% do limite, pedido sem pagamento) e processa as que venceram.
 * - Regras: mensagens da conta saem sempre (sem aceite e a qualquer hora); marketing para quem não pediu para parar
 *   (MarketingConsent, decisão de 16/11/2026), pelo número de relacionamento, depois da verificação da empresa (limite
 *   acima de 250), dentro do teto (4 a cada 30 dias, 72 h entre elas, 24 h para os gatilhos que perdem valor), do
 *   horário, do orçamento e da reserva de 50% do limite diário para convites e códigos; 10% ficam no grupo de controle.
 * - Superadmin › WhatsApp › Jornadas: liga e desliga tudo (padrão: desligado), orçamento, custos e resultados.
 */
class JourneyService
{
    public const SETTING = 'whatsapp.journeys';

    /** Motivo de quem não recebe marketing: pediu para parar (SAIR, "Parar promoções", a Meta, Meu perfil ou "Agora não"). */
    public const STOPPED = 'A pessoa pediu para parar as dicas e ofertas pelo WhatsApp.';

    public const DEFAULTS = [
        'enabled' => false,
        'budget' => 300.0,
        'cost_marketing' => 0.32,
        'cost_utility' => 0.035,
        'control_pct' => 10,
        'review_url' => '',
        'support_hours' => 'dias úteis, das 9h às 18h',
    ];

    public function __construct(protected WhatsAppService $whatsapp, protected MarketingConsent $consent) {}

    /** @return array{enabled: bool, budget: float, cost_marketing: float, cost_utility: float, control_pct: int, review_url: string, support_hours: string} */
    public static function settings(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        $s = (is_array($saved) ? $saved : []) + self::DEFAULTS;

        return [
            'enabled' => (bool) $s['enabled'],
            'budget' => max(0.0, round((float) $s['budget'], 2)),
            'cost_marketing' => max(0.0, round((float) $s['cost_marketing'], 4)),
            'cost_utility' => max(0.0, round((float) $s['cost_utility'], 4)),
            'control_pct' => min(50, max(0, (int) $s['control_pct'])),
            'review_url' => (string) $s['review_url'],
            'support_hours' => trim((string) $s['support_hours']) ?: self::DEFAULTS['support_hours'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function save(array $data): void
    {
        Setting::put(self::SETTING, json_encode(array_intersect_key($data, self::DEFAULTS) + self::settings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function enabled(): bool
    {
        return self::settings()['enabled'];
    }

    /** Gatilhos chamados pelo app: um erro aqui nunca derruba o cadastro, o login ou a cobrança. */
    public static function safely(callable $fn): void
    {
        try {
            $fn(app(self::class));
        } catch (\Throwable $e) {
            Log::warning('Falha no gatilho da jornada de WhatsApp', ['error' => $e->getMessage()]);
        }
    }

    // ---------------------------------------------------------------- gatilhos

    /** Agenda a etapa (uma vez por ocorrência). $now: processa já, em segundo plano (boas-vindas, plano ativo). */
    public function trigger(User $user, string $step, string $reference, ?Carbon $due = null, bool $now = false): ?JourneySend
    {
        if (! JourneySteps::get($step) || ! $this->enabled()) {
            return null;
        }
        try {
            $row = JourneySend::firstOrCreate(
                ['user_id' => $user->id, 'step' => $step, 'reference' => mb_substr($reference, 0, 80)],
                ['account_id' => $user->account_id, 'due_at' => $due ?? now(), 'status' => 'scheduled'],
            );
        } catch (QueryException) {
            return null; // dois gatilhos ao mesmo tempo: o índice único segura o segundo
        }
        if ($now && $row->wasRecentlyCreated) {
            ProcessJourneySend::dispatch($row->id);
        }

        return $row;
    }

    /** Etapa de um contato do chat do site (as lead_*), uma vez por ocorrência. */
    public function triggerContact(SupportContact $contact, string $step, string $reference, ?Carbon $due = null): ?JourneySend
    {
        if (! JourneySteps::lead($step) || ! $this->enabled()) {
            return null;
        }
        try {
            return JourneySend::firstOrCreate(
                ['contact_id' => $contact->id, 'step' => $step, 'reference' => mb_substr($reference, 0, 80)],
                ['due_at' => $due ?? now(), 'status' => 'scheduled'],
            );
        } catch (QueryException) {
            return null; // dois gatilhos ao mesmo tempo: o índice único segura o segundo
        }
    }

    public function triggerAdmins(Account $account, string $step, string $reference, ?Carbon $due = null, bool $now = false): void
    {
        foreach ($this->admins($account) as $user) {
            $this->trigger($user, $step, $reference, $due, $now);
        }
    }

    /** @return Collection<int, User> */
    protected function admins(Account $account): Collection
    {
        return User::where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')->where('is_superadmin', false)->get();
    }

    // ---------------------------------------------------------------- agendador

    /** @return array{found: int, sent: int, control: int, skipped: int, deferred: int} */
    public function run(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $out = ['found' => 0, 'sent' => 0, 'control' => 0, 'skipped' => 0, 'deferred' => 0];
        if (! $this->enabled()) {
            return $out;
        }
        $out['found'] = $this->discover($now);
        $due = JourneySend::where('status', 'scheduled')->where('due_at', '<=', $now)->orderBy('due_at')->limit(300)->get()
            ->sortBy(fn (JourneySend $r) => sprintf('%d-%s', JourneySteps::get($r->step)['tier'] ?? 9, $r->due_at->format('YmdHis')));
        foreach ($due as $row) {
            $out[$this->process($row, $now)]++;
        }

        return $out;
    }

    /** Descobre as etapas por tempo e por uso (idempotente: cada ocorrência gera uma etapa só). */
    public function discover(?Carbon $now = null): int
    {
        $now = ($now ?? now())->copy();
        $before = JourneySend::count();
        $this->discoverNewAccounts($now);
        $this->discoverInactive($now);
        $this->discoverFirstCompletion($now);
        $this->discoverLimits($now);
        $this->discoverPendingOrders($now);
        $this->discoverLeads($now);

        return JourneySend::count() - $before;
    }

    /**
     * Contatos do chat do site que não pediram para parar e não têm cadastro: cada etapa lead_* no dia dela (dias depois
     * da primeira conversa, às 10h de Brasília). Quem se cadastrou fica de fora (a etapa também confere de novo ao sair,
     * com o pedido para parar do número).
     */
    protected function discoverLeads(Carbon $now): void
    {
        foreach (JourneySteps::leadSteps() as $step) {
            $days = (int) (JourneySteps::get($step)['days'] ?? 1);
            $contacts = SupportContact::whereNull('marketing_whatsapp_stopped_at')->whereNotNull('phone')
                ->whereBetween('created_at', [$now->copy()->subDays($days + 2), $now->copy()->subDays($days)])->get();
            foreach ($contacts as $contact) {
                if ($contact->linkedUser()) {
                    continue;
                }
                $due = Carbon::instance($contact->created_at)->timezone(Dates::tz())->addDays($days)->setTime(BusinessHours::SEND_AT, 0)->timezone(config('app.timezone', 'UTC'));
                $this->triggerContact($contact, $step, 'site', $due);
            }
        }
    }

    /** Documentos típicos de cada ramo, para as mensagens (variável documentos_ramo). */
    public const SEGMENT_DOCUMENTS = [
        'contabilidade' => 'contratos de honorários, procurações e termos de responsabilidade',
        'advocacia' => 'procurações, contratos de honorários e acordos',
        'imobiliaria' => 'contratos de locação, propostas e termos de vistoria',
        'rh' => 'contratos de trabalho, documentos de admissão e termos',
        'outro' => 'contratos, propostas, termos e recibos',
        '' => 'contratos, propostas, termos e recibos',
    ];

    /** Dia 2 (às 10h) e dia 7 depois da criação da conta, se ela ainda não enviou nenhum envelope. */
    protected function discoverNewAccounts(Carbon $now): void
    {
        // Conta indicada por um parceiro: dia 1, às 10h (a etapa confere de novo ao sair).
        foreach (Account::where('status', 'active')->whereNotNull('partner_id')->whereBetween('created_at', [$now->copy()->subDays(3), $now->copy()->subDay()])->get() as $account) {
            $due = Carbon::instance($account->created_at)->timezone(Dates::tz())->addDay()->setTime(BusinessHours::SEND_AT, 0)->timezone(config('app.timezone', 'UTC'));
            $this->triggerAdmins($account, 'partner_welcome', 'partner', $due);
        }
        foreach (['first_send' => [2, 'signup'], 'help_offer' => [7, 'signup:d7']] as $step => [$days, $reference]) {
            $accounts = Account::where('status', 'active')->whereBetween('created_at', [$now->copy()->subDays($days + 2), $now->copy()->subDays($days)])->get();
            foreach ($accounts as $account) {
                if ($this->sent($account->id)->exists()) {
                    continue;
                }
                $due = Carbon::instance($account->created_at)->timezone(Dates::tz())->addDays($days)->setTime(BusinessHours::SEND_AT, 0)->timezone(config('app.timezone', 'UTC'));
                $this->triggerAdmins($account, $step, $reference, $due);
            }
        }
    }

    /** 60 dias sem envio numa conta que já enviou: oferta de ajuda (uma vez por período parado). */
    protected function discoverInactive(Carbon $now): void
    {
        $rows = Envelope::withoutGlobalScopes()->where('is_template', false)->whereNotNull('sent_at')
            ->selectRaw('account_id, max(sent_at) as last_sent')->groupBy('account_id')
            ->havingRaw('max(sent_at) between ? and ?', [$now->copy()->subDays(62)->toDateTimeString(), $now->copy()->subDays(60)->toDateTimeString()])->get();
        foreach ($rows as $r) {
            if ($account = Account::where('status', 'active')->find($r->account_id)) {
                $this->triggerAdmins($account, 'help_offer', 'inactive:'.Carbon::parse($r->last_sent)->format('Y-m-d'), BusinessHours::next($now));
            }
        }
    }

    /** Primeiro envelope concluído da conta: 1 hora depois, para quem enviou. */
    protected function discoverFirstCompletion(Carbon $now): void
    {
        $recent = Envelope::withoutGlobalScopes()->where('is_template', false)->whereNotNull('completed_at')->where('completed_at', '>=', $now->copy()->subDays(2))
            ->orderBy('completed_at')->get(['id', 'account_id', 'sender_id', 'completed_at']);
        foreach ($recent->groupBy('account_id') as $accountId => $list) {
            $first = $list->first();
            $earlier = Envelope::withoutGlobalScopes()->where('account_id', $accountId)->where('is_template', false)->whereNotNull('completed_at')->where('completed_at', '<', $first->completed_at)->exists();
            $sender = $earlier ? null : User::find($first->sender_id);
            if ($sender && (int) $sender->account_id === (int) $accountId) {
                $this->trigger($sender, 'first_completion', 'envelope:'.$first->id, Carbon::instance($first->completed_at)->addHour());
            }
        }
    }

    /** 80% e 100% dos envelopes do mês, quando há um plano acima para oferecer. */
    protected function discoverLimits(Carbon $now): void
    {
        $month = $now->copy()->startOfMonth();
        $usage = Envelope::withoutGlobalScopes()->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', $month)
            ->selectRaw('account_id, count(*) as total')->groupBy('account_id')->pluck('total', 'account_id');
        foreach ($usage as $accountId => $used) {
            $account = Account::with('plan')->where('status', 'active')->find($accountId);
            $limit = $account?->limit('max_envelopes_month');
            if (! $account || ! $limit || ! $this->nextPlan($account->plan, $limit)) {
                continue;
            }
            $reference = 'month:'.$month->format('Y-m');
            if ((int) $used >= $limit) {
                $this->triggerAdmins($account, 'limit_reached', $reference, BusinessHours::next($now));
            } elseif ((int) $used >= (int) ceil($limit * 0.8)) {
                $this->triggerAdmins($account, 'limit_warning', $reference, BusinessHours::next($now));
            }
        }
    }

    /** Pedido de plano por Pix ou boleto sem pagamento: 2 h depois e, se continuar, 24 h depois. */
    protected function discoverPendingOrders(Carbon $now): void
    {
        $subs = Subscription::with('account')->where('status', 'pending')->whereIn('billing_type', ['PIX', 'BOLETO'])
            ->where('created_at', '>=', $now->copy()->subDays(3))->where('created_at', '<=', $now->copy()->subHours(2))->get();
        foreach ($subs as $sub) {
            if (! $sub->account || $sub->account->status !== 'active') {
                continue;
            }
            $created = Carbon::instance($sub->created_at);
            $late = $created->lte($now->copy()->subDay());
            $this->triggerAdmins($sub->account, 'order_pending', 'sub:'.$sub->id.($late ? ':24h' : ':2h'), $late ? $created->copy()->addDay() : $created->copy()->addHours(2));
        }
    }

    protected function sent(int $accountId): Builder
    {
        return Envelope::withoutGlobalScopes()->where('account_id', $accountId)->where('is_template', false)->whereNotNull('sent_at');
    }

    // ---------------------------------------------------------------- processamento

    /** Avalia e envia (ou adia, ou descarta) uma etapa vencida. Devolve sent|control|skipped|deferred. */
    public function process(?JourneySend $row, ?Carbon $now = null): string
    {
        if (! $row) {
            return 'skipped';
        }
        $now = ($now ?? now())->copy();
        $result = Cache::lock('journey-send:'.$row->id, 30)->get(fn () => $this->evaluate($row->fresh(), $now));

        return is_string($result) ? $result : 'deferred';
    }

    protected function evaluate(?JourneySend $row, Carbon $now): string
    {
        if (! $row || $row->status !== 'scheduled') {
            return 'skipped';
        }
        $step = JourneySteps::get($row->step);
        if (! $step) {
            return $this->skip($row, 'Etapa desconhecida.');
        }
        if ($row->due_at->lt($now->copy()->subDays($step['expires']))) {
            return $this->skip($row, 'Passou do tempo em que a mensagem fazia sentido.');
        }
        if ($row->contact_id || JourneySteps::lead($row->step)) {
            return $this->evaluateLead($row, $step, $now);
        }
        $user = $row->user;
        $account = $user?->account;
        if ($reason = $this->audienceProblem($user, $account, $step)) {
            return $this->skip($row, $reason);
        }
        if ($reason = $this->stillValid($row, $user, $account, $now)) {
            return $this->skip($row, $reason);
        }
        if (! $this->whatsapp->ready($row->step)) {
            return $this->skip($row, 'Ação sem modelo aprovado ou desligada (Superadmin › WhatsApp › Mensagens).');
        }
        $phoneId = $this->whatsapp->relationshipNumberId();
        if ($step['kind'] === 'marketing') {
            if ($reason = $this->marketingBlock($user, $row, $phoneId)) {
                return $this->skip($row, $reason);
            }
            if ($until = $this->marketingWait($user, $step, $now)) {
                $row->update(['due_at' => $until, 'reason' => null]);

                return 'deferred';
            }
            if ($this->inControlGroup($user, $row->step)) {
                $row->update(['status' => 'control', 'reason' => 'Grupo de controle: não recebe, para medir o ganho real da jornada.']);

                return 'control';
            }
        }

        return $this->send($row, $user, $account, $step, $phoneId);
    }

    protected function skip(JourneySend $row, string $reason): string
    {
        $row->update(['status' => 'skipped', 'reason' => Str::limit($reason, 250)]);

        return 'skipped';
    }

    /** Quem nunca recebe (ou não recebe esta etapa). */
    protected function audienceProblem(?User $user, ?Account $account, array $step): ?string
    {
        if (! $user || $user->trashed() || $user->status !== 'active') {
            return 'Usuário inativo ou excluído.';
        }
        if ($user->is_superadmin) {
            return 'Superadmins não recebem as jornadas.';
        }
        if (! $account || $account->trashed() || $account->status !== 'active' || $account->suspended_at) {
            return 'Conta suspensa, cancelada ou excluída.';
        }
        if ($account->plan?->name === PlanCatalogSeeder::PROTECTED) {
            return 'Contas do plano Interno não recebem as jornadas.';
        }
        if (! $user->phone) {
            return 'Usuário sem celular cadastrado.';
        }
        // Segmento por ramo e etapa de parceiro (preparadas; as jornadas seguem desligadas até o dono ligar).
        if (isset($step['segments']) && ! in_array(AccountProfile::segment($account), $step['segments'], true)) {
            return 'Etapa de outro ramo.';
        }
        if (! empty($step['partner']) && ! $account->partner_id) {
            return 'Só para contas indicadas por um parceiro.';
        }
        $audience = $step['audience'] ?? null;
        if ($audience === 'admin' && $user->role !== 'admin') {
            return 'Só administradores da conta recebem esta mensagem.';
        }
        if ($audience === 'sender' && ! in_array($user->role, ['admin', 'sender'], true)) {
            return 'Só quem envia documentos recebe esta mensagem.';
        }
        if ($step['kind'] === 'marketing') {
            if (! SignupService::brazilianMobile($user->phone)) {
                return 'Marketing só vai para celulares brasileiros.';
            }
            if (Payment::where('account_id', $account->id)->where('status', 'overdue')->exists()) {
                return 'Conta com cobrança em atraso: só recebe a cobrança.';
            }
        }

        return null;
    }

    /** A ocorrência ainda vale na hora de enviar? (null = sim) */
    protected function stillValid(JourneySend $row, User $user, Account $account, Carbon $now): ?string
    {
        $ref = $row->reference;
        $part = fn (int $i) => explode(':', $ref)[$i] ?? '';

        return match ($row->step) {
            'first_send' => $this->sent($account->id)->exists() ? 'A conta já enviou um envelope.' : null,
            'help_offer' => str_starts_with($ref, 'inactive:')
                ? ($this->sent($account->id)->where('sent_at', '>', Carbon::parse($part(1))->endOfDay())->exists() ? 'A conta voltou a enviar.' : null)
                : ($this->sent($account->id)->exists() ? 'A conta já enviou um envelope.' : null),
            'limit_warning', 'limit_reached' => $this->limitProblem($row, $account, $now),
            'order_pending' => $this->orderProblem((int) $part(1), $user),
            'card_declined' => $this->declinedProblem((int) $part(1), $account),
            default => null,
        };
    }

    protected function limitProblem(JourneySend $row, Account $account, Carbon $now): ?string
    {
        if ($row->reference !== 'month:'.$now->format('Y-m')) {
            return 'O mês do limite já passou.';
        }
        $limit = $account->limit('max_envelopes_month');
        if (! $limit || ! $this->nextPlan($account->plan, $limit)) {
            return 'A conta não tem mais limite de envelopes ou não há plano acima.';
        }
        $used = $this->sent($account->id)->where('sent_at', '>=', $now->copy()->startOfMonth())->count();
        $threshold = $row->step === 'limit_reached' ? $limit : (int) ceil($limit * 0.8);

        return $used < $threshold ? 'A conta não está mais no limite (mudou de plano?).' : null;
    }

    protected function orderProblem(int $subscriptionId, User $user): ?string
    {
        $sub = Subscription::find($subscriptionId);
        if (! $sub || $sub->status !== 'pending') {
            return 'O pedido já foi pago ou cancelado.';
        }
        $today = now(Dates::tz())->startOfDay()->timezone(config('app.timezone', 'UTC'));
        if (SmsMessage::where('action', 'billing_reminder')->where('to', $user->phone)->where('created_at', '>=', $today)->exists()) {
            return 'O lembrete de cobrança por SMS já saiu hoje.';
        }

        return null;
    }

    protected function declinedProblem(int $planId, Account $account): ?string
    {
        if ((int) $account->plan_id === $planId) {
            return 'O plano já foi contratado.';
        }
        $pending = $account->pendingSubscription()->first();
        if ($pending && (int) $pending->plan_id === $planId && in_array($pending->billing_type, ['PIX', 'BOLETO'], true)) {
            return 'A pessoa já gerou o pagamento por Pix ou boleto.';
        }

        return null;
    }

    /** O que impede o marketing (descarta a etapa). */
    protected function marketingBlock(User $user, JourneySend $row, ?string $phoneId): ?string
    {
        if (! $this->consent->active($user, 'whatsapp')) {
            return self::STOPPED;
        }

        return $this->channelBlock($row, $phoneId, (string) $user->phone);
    }

    /** Condições do canal para qualquer marketing: número de relacionamento, limite, qualidade, orçamento e entregas. */
    protected function channelBlock(JourneySend $row, ?string $phoneId, string $phone): ?string
    {
        if (! $phoneId) {
            return 'Sem número de relacionamento (Superadmin › WhatsApp › Visão geral › Usar para relacionamento).';
        }
        $limit = $this->whatsapp->portfolioLimit();
        if (! $limit || $limit <= 250) {
            return 'Limite do portfólio ainda no inicial (250 pessoas por dia): marketing só depois da verificação da empresa na Meta.';
        }
        $number = $this->whatsapp->relationshipNumber();
        if ($number && (strtoupper((string) ($number['quality_rating'] ?? '')) === 'RED' || in_array(strtoupper((string) ($number['status'] ?? '')), ['FLAGGED', 'RESTRICTED'], true))) {
            return 'Número de relacionamento com qualidade baixa ou sinalizado: marketing pausado.';
        }
        $template = $this->whatsapp->action($row->step)?->template;
        if ($template && in_array($template->quality, ['YELLOW', 'RED'], true)) {
            return 'Qualidade do modelo em queda na Meta: envio pausado.';
        }
        if ($this->budgetLeft() < self::settings()['cost_marketing']) {
            return 'Orçamento de marketing do mês esgotado.';
        }
        if ($this->recentFailures($phone)) {
            return 'Três falhas seguidas de entrega para este celular.';
        }

        return null;
    }

    /** Quando o marketing pode sair (null = agora): pausa da pessoa, teto, intervalo, capacidade e horário. */
    protected function marketingWait(User $user, array $step, Carbon $now): ?Carbon
    {
        $paused = $user->marketing_paused_until && $user->marketing_paused_until->gt($now) ? $user->marketing_paused_until->copy() : null;

        return $this->waitFor($this->recentMarketing($user, $now), $paused, $step, $now);
    }

    /** @param  Collection<int, Carbon>  $recent  envios de marketing da pessoa nos últimos 30 dias */
    protected function waitFor(Collection $recent, ?Carbon $paused, array $step, Carbon $now): ?Carbon
    {
        $wait = $paused ? [$paused] : [];
        $cap = $step['tier'] >= 4 ? JourneySteps::LOW_TIER_CAP : JourneySteps::MONTHLY_CAP;
        if ($recent->count() >= $cap) {
            // Libera quando sair da janela de 30 dias a mensagem que mantém o teto cheio.
            $wait[] = $recent->sort()->values()[$recent->count() - $cap]->copy()->addDays(30)->addMinute();
        }
        $spacing = $step['spacing'] ?? JourneySteps::DEFAULT_SPACING;
        if (($last = $recent->max()) && $last->copy()->addHours($spacing)->gt($now)) {
            $wait[] = $last->copy()->addHours($spacing);
        }
        $limit = $this->whatsapp->portfolioLimit();
        if ($limit && $limit !== PHP_INT_MAX && $this->recipients24h($now) >= intdiv($limit, 2)) {
            $wait[] = $now->copy()->addHour();
        }
        $next = BusinessHours::next($wait ? collect($wait)->max() : $now);

        return $next->gt($now) ? $next : null;
    }

    /** @return Collection<int, Carbon> envios de marketing da pessoa nos últimos 30 dias */
    protected function recentMarketing(User $user, Carbon $now): Collection
    {
        return JourneySend::where('user_id', $user->id)->where('status', 'sent')->whereIn('step', JourneySteps::marketingSteps())
            ->where('sent_at', '>=', $now->copy()->subDays(30))->pluck('sent_at')->map(fn ($d) => Carbon::parse($d))->values();
    }

    /** Pessoas diferentes que receberam algo nas últimas 24 h (o limite do portfólio conta pessoas). */
    protected function recipients24h(Carbon $now): int
    {
        return WhatsappMessage::where('created_at', '>=', $now->copy()->subDay())->whereNotIn('status', ['failed', 'skipped'])
            ->where('action', '!=', 'relationship_reply')->distinct()->count('to');
    }

    protected function recentFailures(string $phone): bool
    {
        $last = WhatsappMessage::where('to', $phone)->where('action', '!=', 'relationship_reply')->latest('id')->limit(3)->pluck('status');

        return $last->count() === 3 && $last->every(fn ($s) => $s === 'failed');
    }

    protected function inControlGroup(User $user, string $step): bool
    {
        return $this->controlKey((string) $user->id, $step);
    }

    protected function controlKey(string $key, string $step): bool
    {
        $pct = self::settings()['control_pct'];

        return $pct > 0 && (crc32($key.'|'.$step) % 100) < $pct;
    }

    // ---------------------------------------------------------------- contatos do chat do site

    /** Etapa lead_*: as mesmas regras do marketing, para o contato do site (sem cadastro). */
    protected function evaluateLead(JourneySend $row, array $step, Carbon $now): string
    {
        $contact = $row->contact;
        if ($reason = $this->leadProblem($contact)) {
            return $this->skip($row, $reason);
        }
        if (! $this->whatsapp->ready($row->step)) {
            return $this->skip($row, 'Ação sem modelo aprovado ou desligada (Superadmin › WhatsApp › Mensagens).');
        }
        if ($row->step === 'lead_plans' && (! $this->freePlan() || ! $this->cheapestPlan())) {
            return $this->skip($row, 'Sem plano grátis ou plano pago à venda para a mensagem (Superadmin › Planos).');
        }
        $phoneId = $this->whatsapp->relationshipNumberId();
        if ($reason = $this->channelBlock($row, $phoneId, (string) $contact->phone)) {
            return $this->skip($row, $reason);
        }
        if ($until = $this->leadWait($contact, $step, $now)) {
            $row->update(['due_at' => $until, 'reason' => null]);

            return 'deferred';
        }
        if ($this->controlKey('contact:'.$contact->id, $row->step)) {
            $row->update(['status' => 'control', 'reason' => 'Grupo de controle: não recebe, para medir o ganho real da jornada.']);

            return 'control';
        }
        $code = $this->newCode();
        $values = $this->leadValues($contact) + ['rastreio' => $code];
        $message = $this->whatsapp->queue($row->step, (string) $contact->phone, $values, ['phone_number_id' => $phoneId]);
        if (! $message) {
            return $this->skip($row, 'O WhatsApp não preparou a mensagem (ação indisponível).');
        }
        $row->update(['status' => 'sent', 'sent_at' => now(), 'whatsapp_message_id' => $message->id, 'code' => $code, 'links' => $this->links($row, null, $step), 'attempts' => $row->attempts + 1, 'reason' => null]);

        return 'sent';
    }

    /** Quem nunca recebe as etapas lead_* (null: pode receber). */
    protected function leadProblem(?SupportContact $contact): ?string
    {
        if (! $contact || ! $contact->phone) {
            return 'Contato do site sem WhatsApp.';
        }
        if (! $this->consent->contactActive($contact)) {
            return self::STOPPED;
        }
        if (! SignupService::brazilianMobile($contact->phone)) {
            return 'Marketing só vai para celulares brasileiros.';
        }
        if ($contact->linkedUser()) {
            return 'O celular já tem cadastro: a pessoa segue as jornadas de usuário.';
        }

        return null;
    }

    /** Teto, intervalo, capacidade e horário do contato e, com uma conversa do site em andamento, 12 h depois dela. */
    protected function leadWait(SupportContact $contact, array $step, Carbon $now): ?Carbon
    {
        $recent = JourneySend::where('contact_id', $contact->id)->where('status', 'sent')->whereIn('step', JourneySteps::marketingSteps())
            ->where('sent_at', '>=', $now->copy()->subDays(30))->pluck('sent_at')->map(fn ($d) => Carbon::parse($d))->values();
        $talking = SupportConversation::where('contact_id', $contact->id)->whereNull('closed_at')->where('last_message_at', '>=', $now->copy()->subHours(12))->max('last_message_at');
        $paused = $talking ? Carbon::parse($talking)->addHours(12) : null;

        return $this->waitFor($recent, $paused, $step, $now);
    }

    /** @return array<string, string> variáveis das etapas lead_* (WhatsAppActions::VARIABLES) */
    public function leadValues(SupportContact $contact): array
    {
        $free = $this->freePlan();
        $paid = $this->cheapestPlan();

        return [
            'nome' => $contact->firstName(),
            'limite_gratis' => self::envelopes($free?->max_envelopes_month),
            'preco_inicial' => self::money($paid?->effectivePrice() ?? 0),
        ];
    }

    /** Plano grátis à venda no site (o começo de quem se cadastra). */
    protected function freePlan(): ?Plan
    {
        return Plan::where('active', true)->where('is_public', true)->where('cycle', 'monthly')->where('price', '<=', 0)->orderBy('sort_order')->first();
    }

    /** Plano mensal pago mais barato à venda no site. */
    protected function cheapestPlan(): ?Plan
    {
        return Plan::where('active', true)->where('is_public', true)->where('purchasable', true)->where('cycle', 'monthly')->where('price', '>', 0)->orderBy('price')->first();
    }

    public function budgetUsed(?Carbon $now = null): float
    {
        $n = JourneySend::where('status', 'sent')->whereIn('step', JourneySteps::marketingSteps())->where('sent_at', '>=', ($now ?? now())->copy()->startOfMonth())->count();

        return round($n * self::settings()['cost_marketing'], 2);
    }

    public function budgetLeft(): float
    {
        return round(self::settings()['budget'] - $this->budgetUsed(), 2);
    }

    protected function send(JourneySend $row, User $user, Account $account, array $step, ?string $phoneId): string
    {
        $code = $this->newCode();
        $values = $this->values($row, $user, $account) + ['rastreio' => $code];
        $message = $this->whatsapp->queue($row->step, (string) $user->phone, $values, ['account_id' => $account->id, 'user_id' => $user->id, 'phone_number_id' => $phoneId]);
        if (! $message) {
            return $this->skip($row, 'O WhatsApp não preparou a mensagem (ação indisponível).');
        }
        $row->update(['status' => 'sent', 'sent_at' => now(), 'whatsapp_message_id' => $message->id, 'code' => $code, 'links' => $this->links($row, $account, $step), 'attempts' => $row->attempts + 1, 'reason' => null]);

        return 'sent';
    }

    protected function newCode(): string
    {
        do {
            $code = Str::random(10);
        } while (JourneySend::where('code', $code)->exists());

        return $code;
    }

    // ---------------------------------------------------------------- conteúdo

    /** @return array<string, string> variáveis da ação (WhatsAppActions::VARIABLES) */
    public function values(JourneySend $row, User $user, Account $account): array
    {
        $plan = $account->plan;
        $limit = $account->limit('max_envelopes_month');
        $values = [
            'nome' => $this->firstName($user->name),
            'empresa' => (string) $account->name,
            'plano' => (string) ($plan?->name ?? 'sem plano'),
            'limite' => self::envelopes($limit),
            'perfil' => User::ROLES[$user->role] ?? (string) $user->role,
            // Segmento por ramo: os documentos típicos do ramo da conta ("Conte sobre você").
            'documentos_ramo' => self::SEGMENT_DOCUMENTS[AccountProfile::segment($account) ?? ''] ?? self::SEGMENT_DOCUMENTS[''],
            'parceiro' => (string) ($account->partner?->name ?? ''),
        ];
        $id = explode(':', $row->reference)[1] ?? '';
        switch ($row->step) {
            case 'first_completion':
                $e = Envelope::withoutGlobalScopes()->find($id);
                $values['tempo'] = $e?->sent_at && $e->completed_at ? self::duration($e->sent_at, $e->completed_at) : 'pouco tempo';
                break;
            case 'limit_warning':
            case 'limit_reached':
                $next = $this->nextPlan($plan, $limit);
                $values += [
                    'usados' => (string) $this->sent($account->id)->where('sent_at', '>=', now()->startOfMonth())->count(),
                    'total' => (string) $limit,
                    'proximo' => (string) ($next?->name ?? ''),
                    'proximo_limite' => self::envelopes($next?->max_envelopes_month),
                    'preco' => self::money($next?->effectivePrice() ?? 0).'/mês',
                    'data' => now()->addMonthNoOverflow()->startOfMonth()->format('d/m'),
                ];
                break;
            case 'order_pending':
                $sub = Subscription::with('plan')->find((int) $id);
                $values['plano'] = (string) ($sub?->plan?->name ?? $values['plano']);
                $values['valor'] = self::money($sub?->effectiveValue() ?? 0);
                break;
            case 'card_declined':
                $values['plano'] = (string) (Plan::find((int) $id)?->name ?? $values['plano']);
                break;
            case 'plan_active':
                $values['recursos'] = self::resources($account);
                break;
        }

        return $values;
    }

    /** @return list<string> destino de cada botão de link, na ordem do modelo */
    protected function links(JourneySend $row, ?Account $account, array $step): array
    {
        return array_values(array_map(fn (string $target) => $this->target($target, $row, $account), $step['links']));
    }

    protected function target(string $target, JourneySend $row, ?Account $account): string
    {
        if (str_starts_with($target, 'help:')) {
            return (string) HelpCenter::url(substr($target, 5));
        }
        if (str_starts_with($target, 'site:')) {
            return 'https://'.config('site.domain').'/'.ltrim(substr($target, 5), '/');
        }
        if ($target === 'signup') {
            return rtrim((string) config('app.url'), '/').'/cadastro';
        }
        if ($target === 'plan' && $account) {
            $plan = match ($row->step) {
                'limit_warning', 'limit_reached' => $this->nextPlan($account->plan, $account->limit('max_envelopes_month')),
                'card_declined' => Plan::find((int) (explode(':', $row->reference)[1] ?? 0)),
                default => null,
            };

            return route('settings.plan', $plan ? ['plano' => $plan->id] : []);
        }

        return route('home');
    }

    /** Próximo plano mensal à venda com mais envelopes (para quem chega ao limite). */
    public function nextPlan(?Plan $current, ?int $limit = null): ?Plan
    {
        $base = $current && $current->cycle === 'yearly' && $current->monthly_plan_id ? (Plan::find($current->monthly_plan_id) ?? $current) : $current;
        $price = (float) ($base?->monthlyValue() ?? 0);
        $limit ??= $base?->max_envelopes_month;

        return Plan::where('active', true)->where('is_public', true)->where('purchasable', true)->where('cycle', 'monthly')
            ->where('price', '>', $price)->orderBy('price')->get()
            ->first(fn (Plan $p) => $p->selfServiceAvailable() && ($p->max_envelopes_month === null || ($limit !== null && $p->max_envelopes_month > $limit)));
    }

    protected function firstName(?string $name): string
    {
        $first = trim((string) Str::of((string) $name)->trim()->explode(' ')->first());

        return $first !== '' ? $first : 'tudo bem';
    }

    public static function envelopes(?int $n): string
    {
        return match (true) {
            $n === null => 'envelopes ilimitados',
            $n === 1 => '1 envelope por mês',
            default => $n.' envelopes por mês',
        };
    }

    public static function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }

    public static function duration(\DateTimeInterface $from, \DateTimeInterface $to): string
    {
        $minutes = max(1, (int) round(abs($to->getTimestamp() - $from->getTimestamp()) / 60));

        return match (true) {
            $minutes < 60 => $minutes === 1 ? '1 minuto' : $minutes.' minutos',
            $minutes < 48 * 60 => ($h = (int) round($minutes / 60)) === 1 ? '1 hora' : $h.' horas',
            default => ((int) round($minutes / 1440)).' dias',
        };
    }

    /** "40 envelopes por mês, até 3 usuários e 20 envios por WhatsApp por mês" */
    public static function resources(Account $account): string
    {
        $users = $account->limit('max_users');
        $whatsapp = $account->limit('max_whatsapp_month');
        $parts = [self::envelopes($account->limit('max_envelopes_month'))];
        $parts[] = match (true) {
            $users === null => 'usuários ilimitados',
            $users === 1 => '1 usuário',
            default => 'até '.$users.' usuários',
        };
        if ($whatsapp === null) {
            $parts[] = 'envios por WhatsApp ilimitados';
        } elseif ($whatsapp > 0) {
            $parts[] = $whatsapp.' envios por WhatsApp por mês';
        }
        $last = array_pop($parts);

        return implode(', ', $parts).' e '.$last;
    }

    // ---------------------------------------------------------------- retorno da Meta

    /**
     * Falha na entrega: 131050 (a pessoa pediu ao WhatsApp para parar as ofertas do ODSign) tira o número do marketing,
     * da jornada e do Chat; numa etapa, 131049 tenta de novo em 24 h (uma vez).
     */
    public function deliveryFailed(WhatsappMessage $message): void
    {
        $code = (string) $message->error_code;
        if ($code === '131050') {
            $this->consent->revokeWhatsapp($message->to, 'delivery', $message->conversation?->bsuid);
        }
        $row = JourneySend::where('whatsapp_message_id', $message->id)->first();
        if (! $row || $row->status !== 'sent') {
            return;
        }
        if ($code === '131050') {
            if ($row->user) {
                $this->consent->set($row->user, 'whatsapp', false, 'delivery');
            }
            if ($row->contact) {
                $this->consent->setContact($row->contact, false, 'delivery');
            }
            $row->update(['status' => 'failed', 'reason' => 'A pessoa pediu ao WhatsApp para parar as ofertas: não recebe mais marketing.']);

            return;
        }
        if ($code === '131049' && $row->attempts < 2) {
            $row->update(['status' => 'scheduled', 'due_at' => BusinessHours::next(now()->addDay()), 'reason' => 'A Meta segurou pelo limite de marketing por pessoa: nova tentativa em 24 h.']);

            return;
        }
        $row->update(['status' => 'failed', 'reason' => Str::limit((string) ($message->error ?: 'Falha na entrega.'), 250)]);
    }

    /** Clique num botão de link (APP_URL/w/{código}{botão}): conta e devolve o destino (null = código desconhecido). */
    public function click(string $code): ?string
    {
        if (strlen($code) < 2) {
            return null;
        }
        $row = JourneySend::where('code', substr($code, 0, -1))->first();
        $index = substr($code, -1);
        $target = $row && ctype_digit($index) ? ($row->links[(int) $index] ?? null) : null;
        if (! $row || ! $target) {
            return null;
        }
        $row->increment('clicks');
        if (! $row->clicked_at) {
            $row->update(['clicked_at' => now()]);
        }

        return $target.(str_contains($target, '?') ? '&' : '?').http_build_query(['utm_source' => 'whatsapp', 'utm_medium' => 'mensagem', 'utm_campaign' => $row->step]);
    }

    // ---------------------------------------------------------------- painel

    /** @return list<array<string, mixed>> resultados por etapa nos últimos 90 dias */
    public function stats(): array
    {
        $s = self::settings();
        $rows = JourneySend::where('created_at', '>=', now()->subDays(90))->get(['id', 'step', 'status', 'whatsapp_message_id', 'clicks', 'reply', 'sent_at', 'account_id', 'contact_id']);
        $messages = WhatsappMessage::whereIn('id', $rows->pluck('whatsapp_message_id')->filter()->values())->get(['id', 'delivered_at', 'read_at'])->keyBy('id');
        $optouts = WhatsappReply::where('intent', 'optout')->whereIn('journey_send_id', $rows->pluck('id'))->pluck('journey_send_id')->flip();
        $out = [];
        foreach (JourneySteps::STEPS as $key => $def) {
            $list = $rows->where('step', $key);
            $sent = $list->whereIn('status', ['sent', 'failed']);
            $delivered = $sent->filter(fn ($r) => ($m = $messages[$r->whatsapp_message_id] ?? null) && ($m->delivered_at || $m->read_at));
            $out[] = [
                'key' => $key,
                'label' => WhatsAppActions::label($key),
                'kind' => $def['kind'],
                'ready' => $this->whatsapp->ready($key),
                'scheduled' => $list->where('status', 'scheduled')->count(),
                'sent' => $list->where('status', 'sent')->count(),
                'failed' => $list->where('status', 'failed')->count(),
                'control' => $list->where('status', 'control')->count(),
                'skipped' => $list->where('status', 'skipped')->count(),
                'delivered' => $delivered->count(),
                'read' => $sent->filter(fn ($r) => ($messages[$r->whatsapp_message_id] ?? null)?->read_at)->count(),
                'clicked' => $sent->where('clicks', '>', 0)->count(),
                'replied' => $sent->whereNotNull('reply')->count(),
                'optouts' => $list->filter(fn ($r) => isset($optouts[$r->id]))->count(),
                'cost' => round($list->where('status', 'sent')->count() * ($def['kind'] === 'marketing' ? $s['cost_marketing'] : $s['cost_utility']), 2),
                'lead' => ($def['audience'] ?? null) === 'lead',
                'conversions' => ($def['audience'] ?? null) === 'lead' ? $this->leadConversions($list->where('status', 'sent')) : $this->conversions($list->where('status', 'sent')),
            ];
        }

        return $out;
    }

    /** Contratações (pagamento recebido) na mesma conta até 7 dias depois do envio. */
    protected function conversions(Collection $sent): int
    {
        return $sent->filter(fn (JourneySend $r) => $r->account_id && $r->sent_at
            && Payment::where('account_id', $r->account_id)->where('status', 'received')->whereBetween('paid_at', [$r->sent_at, $r->sent_at->copy()->addDays(7)])->exists())->count();
    }

    /** Contatos do site que se cadastraram com o mesmo celular até 14 dias depois do envio. */
    protected function leadConversions(Collection $sent): int
    {
        $phones = SupportContact::whereIn('id', $sent->pluck('contact_id')->filter()->unique()->values())->pluck('phone', 'id');

        return $sent->filter(fn (JourneySend $r) => $r->sent_at && ($phone = $phones[$r->contact_id] ?? null)
            && User::where('phone', $phone)->whereBetween('created_at', [$r->sent_at, $r->sent_at->copy()->addDays(14)])->exists())->count();
    }

    /** @return list<array<string, mixed>> últimas etapas (para conferir o que saiu e por que algo não saiu) */
    public function recent(int $limit = 40): array
    {
        return JourneySend::with(['user:id,name,deleted_at', 'account:id,name,deleted_at', 'contact:id,name'])->latest('id')->limit($limit)->get()->map(fn (JourneySend $r) => [
            'id' => $r->id,
            'step' => $r->step,
            'step_label' => WhatsAppActions::label($r->step),
            'user' => $r->user?->name ?? $r->contact?->name,
            'lead' => (bool) $r->contact_id,
            'account' => $r->account ? ['id' => $r->account->id, 'name' => $r->account->name] : null,
            'status' => $r->status,
            'status_label' => JourneySend::STATUS_LABELS[$r->status] ?? $r->status,
            'reason' => $r->reason,
            'due_at' => $r->due_at?->toIso8601String(),
            'sent_at' => $r->sent_at?->toIso8601String(),
            'clicks' => $r->clicks,
            'reply' => $r->reply,
        ])->values()->all();
    }
}
