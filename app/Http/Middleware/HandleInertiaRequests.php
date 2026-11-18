<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use App\Models\Envelope;
use App\Models\Folder;
use App\Models\User;
use App\Services\Consent\MarketingConsent;
use App\Services\Deploy\ReleaseService;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCenter;
use App\Services\PhoneVerification;
use App\Services\Support\AppSupport;
use App\Services\WhatsApp\WhatsAppChat;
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
                    // Aviso "Receba dicas e novidades" (uma vez, só para quem nunca respondeu; nunca no "acessar como").
                    'marketing_prompt' => ! $impersonatorId && app(MarketingConsent::class)->needsPrompt($user),
                ] : null,
                // Desde quando e até quando vale o "acessar como" (termina sozinho, ExpireImpersonation).
                'impersonating' => $impersonatorId ? ['by' => User::find($impersonatorId)?->name, 'since' => ($since = ImpersonationController::startedAt($request))?->toIso8601String(), 'until' => $since?->copy()->addMinutes(ImpersonationController::MINUTES)->toIso8601String()] : null,
            ],
            // Pastas do usuário para a navegação lateral (subitens de Envelopes).
            'nav' => fn () => $user ? [
                'folders' => feature('folders') ? Folder::where('user_id', $user->id)->orderBy('name')->get(['id', 'name']) : [],
            ] : null,
            'features' => fn () => $user ? app(FeatureManager::class)->all($user) : [],
            // Recursos fora do plano da conta, com o plano mais barato que os tem: o app mostra cadeado em vez de esconder.
            'locked' => fn () => $request->routeIs('superadmin.*') ? [] : PlanLocks::for($user),
            // Contadores do menu (Aguardando você e Rascunhos), em todas as páginas do app (o Superadmin não tem o menu).
            'envelopeCounts' => fn () => $user?->account_id && ! $request->routeIs('superadmin.*') ? $this->envelopeCounts($user) : null,
            // Sino do cabeçalho: novas (contador) e não lidas; depois o painel consulta /notificacoes/resumo a cada minuto.
            'notifications' => fn () => $user ? $this->notifications($user) : null,
            // WhatsApp/SMS da plataforma: com a confirmação do celular obrigatória, os formulários de usuário pedem o celular.
            'platform' => fn () => $user ? ['phone_required' => app(PhoneVerification::class)->required()] : null,
            // Painel Ajuda: a conversa com o atendimento (só para quem pode usar, AppSupport::availableFor) e a central de
            // ajuda. Null para visitante, Superadmin e no "acessar como".
            'support' => fn () => $user ? $this->support($user) : null,
            // Superadmin › Atendimento: conversas aguardando a equipe (número no item do menu do painel), só para quem tem o
            // módulo e só nas páginas do Superadmin.
            'support_waiting' => fn () => $user?->is_superadmin && ! $impersonatorId && $request->routeIs('superadmin.*') ? $this->supportWaiting($user) : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'undo' => fn () => $request->session()->get('undo'),
            ],
        ];
    }

    /** @return array{chat: bool, unread: int, docs: bool}|null painel Ajuda; nunca derruba a página */
    protected function support(User $user): ?array
    {
        if ($user->is_superadmin || session()->has('impersonator_id')) {
            return null;
        }
        try {
            $chat = AppSupport::availableFor($user);

            return ['chat' => $chat, 'unread' => $chat ? AppSupport::unread($user) : 0, 'docs' => filled(config('site.docs_domain'))];
        } catch (\Throwable $e) {
            report($e);

            return ['chat' => false, 'unread' => 0, 'docs' => filled(config('site.docs_domain'))];
        }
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

    /** Conversas aguardando a equipe no Atendimento (null sem o módulo); nunca derruba a página. */
    protected function supportWaiting(User $user): ?int
    {
        try {
            return feature('superadmin.support', $user) ? WhatsAppChat::waitingCount() : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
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
