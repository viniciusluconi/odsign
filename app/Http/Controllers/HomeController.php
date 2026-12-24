<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsageScreens;
use App\Services\Notifications\QueuedNotices;
use App\Support\AccountProfile;
use App\Support\Dates;
use App\Support\Presenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /** Linhas de cada lista do Início; o resto fica em Ver todos. */
    protected const ROWS = 5;

    /** Prazo perto do fim, como a pasta "Expiram em breve". */
    protected const EXPIRING_DAYS = 7;

    public function __invoke(Request $request): Response
    {
        $u = $request->user();
        // Só os da conta da pessoa: sem conta (ex.: Superadmin da plataforma), o Início abre vazio.
        $envelopes = Envelope::envelopes()->where('account_id', $u->account_id);
        // As listas mostram a conta toda para quem a vê em Envelopes (administrador e Visualizador); quem só envia, o que
        // enviou ou recebeu: a mesma regra da lista, porque o envelope de um colega nem abriria para ele (24/12/2026).
        $visible = Envelope::envelopes()->visibleFor($u);

        // A vez da pessoa na própria consulta (como a pasta "Aguardando você" e o contador do menu): filtrada depois do
        // limite, uma assinatura pendente sumia do Início atrás de 5 envelopes mais novos em que ela ainda não tinha a vez.
        $mine = (clone $envelopes)->whereIn('status', Envelope::SIGNABLE)
            ->whereHas('recipients', fn ($r) => $r->where('email', $u->email)->whereIn('status', ['sent', 'delivered'])
                ->whereColumn('recipients.routing_order', 'envelopes.current_routing_order'));
        $tasks = (clone $mine)->with(['recipients', 'sender'])->latest('updated_at')->orderByDesc('id')->limit(self::ROWS)->get();

        // O que a pessoa enviou e pede uma ação dela: o convite que não chegou e o prazo que acaba em 7 dias.
        $undelivered = $this->undelivered($u, (clone $envelopes)->whereNotIn('id', (clone $mine)->select('id')));
        $expiring = (clone $envelopes)->where('sender_id', $u->id)->whereNotIn('id', (clone $mine)->select('id'))->whereKeyNot(array_keys($undelivered['who']))
            ->whereIn('status', Envelope::SIGNABLE)->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(self::EXPIRING_DAYS));
        $attention = $undelivered['envelopes']->concat((clone $expiring)->with(['recipients', 'sender'])->orderBy('expires_at')->orderBy('id')->limit(self::ROWS)->get())->take(self::ROWS);

        // Em andamento: os que estão perto do prazo primeiro. Nenhum envelope aparece duas vezes na página.
        $shown = [...$tasks->modelKeys(), ...$attention->pluck('id')->all()];
        $progress = (clone $visible)->whereIn('status', Envelope::IN_PROGRESS)->whereKeyNot($shown)->with(['recipients', 'sender'])
            ->orderByRaw('case when expires_at <= ? then 0 else 1 end', [now()->addDays(self::EXPIRING_DAYS)])
            ->latest('updated_at')->orderByDesc('id')->limit(self::ROWS)->get();
        // Últimos envelopes: os alterados por último entre os demais, sem os rascunhos, que são de cada um.
        $recent = (clone $visible)->where('status', '!=', 'created')->whereKeyNot([...$shown, ...$progress->modelKeys()])->with(['recipients', 'sender'])
            ->latest('updated_at')->orderByDesc('id')->limit(self::ROWS)->get();
        $rows = fn ($list) => $list->map(fn (Envelope $e) => $this->row($e, $u) + ['undelivered' => $undelivered['who'][$e->id] ?? null])->values();

        return Inertia::render('Home', [
            'tasks' => $rows($tasks),
            'attention' => $rows($attention),
            // Quantos pedem algo da pessoa, também além das linhas mostradas.
            'pending' => ['tasks' => (clone $mine)->count(), 'attention' => count($undelivered['who']) + $expiring->count()],
            'progress' => $rows($progress),
            'recent' => $rows($recent),
            // Os números abrem a lista com o mesmo filtro. Os rascunhos são os da pessoa, como no contador do menu.
            'overview' => [
                'waiting' => (clone $visible)->whereIn('status', Envelope::IN_PROGRESS)->count(),
                'drafts' => (clone $envelopes)->where('sender_id', $u->id)->where('status', 'created')->count(),
                'completed' => (clone $visible)->where('status', 'completed')->where('completed_at', '>=', now()->subMonths(6))->count(),
            ],
            'templates' => $this->templates($u),
            'onboarding' => $this->onboarding($u),
            'plan' => $this->plan($u),
            // Fatura do uso perto de fechar, pronta ou recusada (administrador): vem no lugar da faixa do plano.
            'usageBanner' => $u->role === 'admin' && UsageBilling::involved($u->account) ? app(UsageScreens::class)->banner($u->account) : null,
        ]);
    }

    /**
     * Linha das listas do Início: a da lista de envelopes, com o prazo e quem dá para lembrar daqui.
     *
     * @return array<string, mixed>
     */
    protected function row(Envelope $e, User $u): array
    {
        $manage = $u->isAdmin() || $e->sender_id === $u->id;
        $signable = in_array($e->status, Envelope::SIGNABLE, true);
        $current = $signable ? $e->recipients->filter(fn (Recipient $r) => $r->needsAction() && ! $r->isDone() && $r->routing_order === $e->current_routing_order)->values() : collect();
        $days = $signable && $e->expires_at ? (int) Dates::local(now())->startOfDay()->diffInDays(Dates::local($e->expires_at)->startOfDay()) : null;

        return Presenter::envelopeRow($e) + Presenter::waiting($e) + [
            'can_manage' => $manage,
            'sent_at' => Presenter::date($e->sent_at),
            'expires_in' => $days !== null && $days <= self::EXPIRING_DAYS ? max(0, $days) : null,
            // Lembrar: só com uma pessoa na vez, porque com mais o botão não diria quem recebe. No "acessar como", só consulta.
            'remind' => $manage && $current->count() === 1 && in_array($current[0]->status, ['sent', 'delivered'], true) && ! session()->has('impersonator_id') ? $current[0]->id : null,
        ];
    }

    /**
     * Convites que não chegaram, pelos avisos não lidos do sino (EnvelopeAlerts). Saem daqui quando o envelope é corrigido ou
     * quando a pessoa abre o documento por outro caminho.
     *
     * @param  Builder<Envelope>  $envelopes
     * @return array{envelopes: Collection<int, Envelope>, who: array<string, string>}
     */
    protected function undelivered(User $u, Builder $envelopes): array
    {
        $notices = UserNotification::where('user_id', $u->id)->unread()->where('type', 'envelope.delivery_failed')->where('subject_type', 'envelope')
            ->latest('id')->limit(50)->get()->filter(fn (UserNotification $n) => in_array($n->data['action'] ?? null, QueuedNotices::ASKS, true) && filled($n->data['actor'] ?? null));
        if ($notices->isEmpty()) {
            return ['envelopes' => collect(), 'who' => []];
        }
        $found = $envelopes->where('sender_id', $u->id)->whereIn('status', Envelope::SIGNABLE)->whereKey($notices->pluck('subject_id')->unique()->values()->all())->with(['recipients', 'sender'])->get()->keyBy('id');
        $who = [];
        foreach ($notices as $n) {
            $e = $found->get($n->subject_id);
            $corrected = $e?->status_changed_at && $n->created_at->lt($e->status_changed_at);
            if ($e && ! $corrected && $e->recipients->contains(fn (Recipient $r) => $r->name === $n->data['actor'] && $r->status === 'sent')) {
                $who[$e->id] ??= $n->data['actor'];
            }
        }

        return ['envelopes' => collect(array_keys($who))->map(fn ($id) => $found[$id])->values(), 'who' => $who];
    }

    /**
     * Os modelos mais usados da conta, para começar por um deles sem sair do Início (só quem envia).
     *
     * @return list<array{id: string, name: string}>
     */
    protected function templates(User $u): array
    {
        if (! $u->account_id || $u->role === 'viewer' || ! feature('templates', $u) || ! feature('envelopes.send', $u)) {
            return [];
        }

        return Envelope::templates()->where('account_id', $u->account_id)->whereHas('documents')
            ->orderByDesc('template_use_count')->latest('updated_at')->orderByDesc('id')->limit(3)->get(['id', 'template_name'])
            ->map(fn (Envelope $t) => ['id' => $t->id, 'name' => $t->template_name ?: 'Modelo sem título'])->all();
    }

    /**
     * Primeiros passos (some ao concluir tudo ou ao dispensar): o primeiro envio (pode ser para você mesmo), a assinatura
     * guardada e, para o administrador, a equipe e os dados da empresa. Null quando não há o que mostrar.
     *
     * @return array{steps: list<array{key: string, done: bool}>, dismissible: bool}|null
     */
    protected function onboarding(User $u): ?array
    {
        if ($u->onboarding_dismissed_at || ! $u->account || $u->role === 'viewer' || ! feature('envelopes.send', $u)) {
            return null;
        }
        $steps = [
            ['key' => 'send', 'done' => Envelope::envelopes()->where('sender_id', $u->id)->whereNotNull('sent_at')->exists()],
            ['key' => 'signature', 'done' => $u->signatures()->exists()],
        ];
        if ($u->role === 'admin') {
            $steps[] = ['key' => 'team', 'done' => $u->account->users()->count() > 1];
            $steps[] = ['key' => 'company', 'done' => filled($u->account->document)];
            // Opcional: o ramo e como conheceu (AccountProfile), para as mensagens da conta e o relatório Origem.
            $steps[] = ['key' => 'about', 'done' => AccountProfile::of($u->account) !== null];
        }
        if (collect($steps)->every('done')) {
            return null;
        }

        // No "acessar como" a tela é só leitura: o cartão aparece, mas sem Dispensar.
        return ['steps' => $steps, 'dismissible' => ! session()->has('impersonator_id')];
    }

    /**
     * Linha do plano para o administrador, só quando importa: dias grátis, teste, plano cancelado, pagamento em atraso
     * ou 80% dos envelopes do mês usados.
     *
     * @return array<string, mixed>|null
     */
    protected function plan(User $u): ?array
    {
        if ($u->role !== 'admin' || ! $u->account) {
            return null;
        }
        $summary = app(AccountUsage::class)->summary($u->account);
        if (! $summary) {
            return null;
        }
        $env = $summary['usage']['envelopes'];
        $near = ! app(UsageBilling::class)->overageOn($u->account) && $env['limit'] !== null && $env['limit'] > 0 && $env['used'] >= 0.8 * $env['limit'];
        if (! $near && ! in_array($summary['status'], ['trial', 'free', 'free_ended', 'canceled', 'overdue', 'awaiting_plan', 'suspended'], true)) {
            return null;
        }

        return ['name' => $summary['name'], 'status' => $summary['status'], 'until' => $summary['until'], 'used' => $env['used'], 'limit' => $env['limit']];
    }

    /** Dispensar o cartão Primeiros passos (fica dispensado para sempre). */
    /** "Conte sobre você": o ramo e como conheceu o ODSign (opcional; o administrador responde uma vez e pode mudar). */
    public function about(Request $request)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O acesso como cliente é só para consulta.');
        abort_unless($request->user()->role === 'admin' && $request->user()->account, 403);
        $data = $request->validate([
            'segment' => ['required', Rule::in(array_keys(AccountProfile::SEGMENTS))],
            'segment_other' => ['nullable', 'required_if:segment,outro', 'string', 'max:60'],
            'heard' => ['required', Rule::in(array_keys(AccountProfile::HEARD))],
            'heard_other' => ['nullable', 'required_if:heard,outro', 'string', 'max:60'],
        ], [], ['segment' => 'ramo', 'segment_other' => 'qual ramo', 'heard' => 'como conheceu', 'heard_other' => 'onde conheceu']);
        $account = $request->user()->account;
        $about = [
            'segment' => $data['segment'], 'segment_other' => $data['segment'] === 'outro' ? trim((string) $data['segment_other']) : null,
            'heard' => $data['heard'], 'heard_other' => $data['heard'] === 'outro' ? trim((string) $data['heard_other']) : null,
            'at' => now()->toIso8601String(), 'by' => $request->user()->id,
        ];
        $account->update(['settings' => array_merge($account->settings ?? [], ['about' => $about])]);

        return back()->with('success', 'Obrigado! Isso nos ajuda a mostrar o que mais serve para o seu ramo.');
    }

    public function dismissOnboarding(Request $request)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O acesso como cliente é só para consulta.');
        $request->user()->forceFill(['onboarding_dismissed_at' => now()])->save();

        return back();
    }
}
