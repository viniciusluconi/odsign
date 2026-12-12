<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use App\Models\Envelope;
use App\Models\Folder;
use App\Models\User;
use App\Services\Ai\AiReadings;
use App\Services\Deploy\ReleaseService;
use App\Services\FeatureManager;
use App\Services\Help\HelpCenter;
use App\Services\Notifications\NotificationCenter;
use App\Services\PhoneVerification;
use App\Services\SendModes;
use App\Services\Support\SupportChat;
use App\Support\Branding;
use App\Support\PlanLocks;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $impersonatorId = $request->session()->get('impersonator_id');

        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name'), 'env' => app()->environment(), 'logo_url' => Branding::logoUrl(), 'favicon_url' => Branding::faviconUrl(), 'version' => app(ReleaseService::class)->currentVersion()]
                // logotipo e favicon do Superadmin (próprios ou, sem eles, os do app); só para quem acessa o painel
                + ($user?->is_superadmin ? ['superadmin_logo_url' => Branding::superadminLogoUrl(), 'superadmin_favicon_url' => Branding::superadminFaviconUrl()] : []),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'initials' => $user->initials(),
                    'avatar_url' => $user->avatarUrl(),
                    'role' => $user->role,
                    'is_superadmin' => (bool) $user->is_superadmin,
                    'account' => $user->account ? ['id' => $user->account->id, 'name' => $user->account->name] : null,
                ] : null,
                // Desde quando e até quando vale o "acessar como" (termina sozinho, ExpireImpersonation).
                'impersonating' => $impersonatorId ? ['by' => User::find($impersonatorId)?->name, 'since' => ($since = ImpersonationController::startedAt($request))?->toIso8601String(), 'until' => $since?->copy()->addMinutes(ImpersonationController::MINUTES)->toIso8601String()] : null,
            ],
            // Navegação lateral: as pastas do usuário (subitens de Envelopes) e, para o administrador, o plano da conta no pé.
            'nav' => fn () => $user ? [
                'folders' => feature('folders') ? Folder::where('user_id', $user->id)->orderBy('name')->get(['id', 'name']) : [],
                'plan' => $user->role === 'admin' && ! $request->routeIs('superadmin.*') && $user->account?->plan
                    ? ['name' => $user->account->plan->name, 'envelopes' => $user->account->limit('max_envelopes_month')] : null,
            ] : null,
            'features' => fn () => $user ? app(FeatureManager::class)->all($user) : [],
            // Recursos fora do plano da conta, com o plano mais barato que os tem: o app mostra cadeado em vez de esconder.
            'locked' => fn () => $request->routeIs('superadmin.*') ? [] : PlanLocks::for($user),
            // Enviar documento do menu lateral (12/12/2026): a janela com Enviar com IA ao lado do envio normal, quando a IA aparece para a pessoa.
            'aiSend' => fn () => $user?->account_id && ! $request->routeIs('superadmin.*') ? app(AiReadings::class)->state($user) : null,
            // Janela do Enviar documento: os cartões de como a pessoa assina, a IA e a última escolha do usuário.
            'sendModes' => fn () => $user?->account_id && ! $request->routeIs('superadmin.*') ? app(SendModes::class)->state($user) : null,
            // Contadores do menu (Aguardando você e Rascunhos), em todas as páginas do app (o Superadmin não tem o menu).
            'envelopeCounts' => fn () => $user?->account_id && ! $request->routeIs('superadmin.*') ? $this->envelopeCounts($user) : null,
            // Sino do cabeçalho: novas (contador) e não lidas; depois o painel consulta /notificacoes/resumo a cada minuto.
            'notifications' => fn () => $user ? $this->notifications($user) : null,
            // WhatsApp/SMS da plataforma: com a confirmação do celular obrigatória, os formulários de usuário pedem o celular.
            'platform' => fn () => $user ? ['phone_required' => app(PhoneVerification::class)->required()] : null,
            // Ajuda: a central de ajuda e o chat do atendimento no Libredesk (fora do Superadmin; o chat também fora do
            // "acessar como", que não pode falar pela pessoa).
            'help' => fn () => $user && ! $request->routeIs('superadmin.*') ? ['url' => HelpCenter::url(), 'chat' => $impersonatorId ? null : SupportChat::for($user)] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * Aguardando você (envelopes em curso com a vez da pessoa) e os rascunhos dela; nunca derruba a página.
     *
     * @return array{action: int, drafts: int}
     */
    protected function envelopeCounts(User $user): array
    {
        try {
            return [
                'action' => Envelope::envelopes()->whereIn('status', ['sent', 'delivered'])
                    ->whereHas('recipients', fn ($r) => $r->where('email', $user->email)->whereIn('status', ['sent', 'delivered'])->whereColumn('recipients.routing_order', 'envelopes.current_routing_order'))
                    ->count(),
                'drafts' => Envelope::envelopes()->where('sender_id', $user->id)->where('status', 'created')->count(),
            ];
        } catch (\Throwable $e) {
            report($e);

            return ['action' => 0, 'drafts' => 0];
        }
    }

    /** @return array{unseen: int, unread: int} contagem que nunca derruba a página (sem a tabela, por exemplo) */
    protected function notifications(User $user): array
    {
        try {
            return app(NotificationCenter::class)->summary($user);
        } catch (\Throwable $e) {
            report($e);

            return ['unseen' => 0, 'unread' => 0];
        }
    }
}
