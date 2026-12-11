<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Models\User;
use App\Services\Ai\AiReadings;
use App\Services\Billing\AccountUsage;
use App\Support\AccountProfile;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $u = $request->user();
        $mine = Envelope::envelopes()->where(fn ($w) => $w->where('sender_id', $u->id)
            ->orWhereHas('recipients', fn ($r) => $r->where('email', $u->email)->where('status', '!=', 'created')));

        // A vez da pessoa na própria consulta (como a pasta "Aguardando você" e o contador do menu): filtrada depois do
        // limite, uma assinatura pendente sumia do Início atrás de 5 envelopes mais novos em que ela ainda não tinha a vez.
        $tasks = Envelope::envelopes()->whereIn('status', ['sent', 'delivered'])->with(['recipients', 'sender'])
            ->whereHas('recipients', fn ($r) => $r->where('email', $u->email)->whereIn('status', ['sent', 'delivered'])
                ->whereColumn('recipients.routing_order', 'envelopes.current_routing_order'))
            ->latest('updated_at')->limit(5)->get();

        return Inertia::render('Home', [
            'tasks' => $tasks->map(fn ($e) => Presenter::envelopeRow($e) + Presenter::waiting($e))->values(),
            // Últimos envelopes (02/12/2026): os 5 mais recentes que a pessoa enviou ou assinou (o que só recebeu e ainda não
            // assinou fica em "Aguardando você").
            'activity' => Envelope::envelopes()->with(['recipients', 'sender'])->where('status', '!=', 'created')
                ->where(fn ($w) => $w->where('sender_id', $u->id)
                    ->orWhereHas('recipients', fn ($r) => $r->where('email', $u->email)->whereIn('status', ['signed', 'completed'])))
                ->latest('updated_at')->limit(5)->get()->map(fn ($e) => Presenter::envelopeRow($e) + Presenter::waiting($e))->values(),
            // Os números da Visão geral abrem a lista com o mesmo filtro (enviados por você; concluídos dos últimos 6 meses).
            'overview' => [
                'waiting' => (clone $mine)->where('sender_id', $u->id)->whereIn('status', ['sent', 'delivered'])->count(),
                'expiring' => (clone $mine)->where('sender_id', $u->id)->whereIn('status', ['sent', 'delivered'])->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(7))->count(),
                'drafts' => Envelope::envelopes()->where('sender_id', $u->id)->where('status', 'created')->count(),
                'completed' => (clone $mine)->where('status', 'completed')->where('completed_at', '>=', now()->subMonths(6))->count(),
            ],
            'onboarding' => $this->onboarding($u),
            'plan' => $this->plan($u),
            // Envio com IA: o botão Enviar com IA ao lado do Enviar documento (com o motivo quando as leituras acabaram).
            'ai' => app(AiReadings::class)->state($u),
        ]);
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
        $near = $env['limit'] !== null && $env['limit'] > 0 && $env['used'] >= 0.8 * $env['limit'];
        if (! $near && ! in_array($summary['status'], ['trial', 'free', 'free_ended', 'canceled', 'overdue'], true)) {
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
