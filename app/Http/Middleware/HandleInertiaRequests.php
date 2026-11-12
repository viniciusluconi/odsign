<?php

namespace App\Http\Middleware;

use App\Models\Folder;
use App\Models\User;
use App\Services\Consent\MarketingConsent;
use App\Services\Deploy\ReleaseService;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCenter;
use App\Services\PhoneVerification;
use App\Support\Branding;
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
                'impersonating' => $impersonatorId ? ['by' => User::find($impersonatorId)?->name] : null,
            ],
            // Pastas do usuário para a navegação lateral (subitens de Envelopes).
            'nav' => fn () => $user ? [
                'folders' => feature('folders') ? Folder::where('user_id', $user->id)->orderBy('name')->get(['id', 'name']) : [],
            ] : null,
            'features' => fn () => $user ? app(FeatureManager::class)->all($user) : [],
            // Sino do cabeçalho: novas (contador) e não lidas; depois o painel consulta /notificacoes/resumo a cada minuto.
            'notifications' => fn () => $user ? $this->notifications($user) : null,
            // WhatsApp/SMS da plataforma: com a confirmação do celular obrigatória, os formulários de usuário pedem o celular.
            'platform' => fn () => $user ? ['phone_required' => app(PhoneVerification::class)->required()] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'undo' => fn () => $request->session()->get('undo'),
            ],
        ];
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
