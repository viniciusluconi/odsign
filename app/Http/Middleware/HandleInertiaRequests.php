<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\FeatureManager;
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
            'app' => ['name' => config('app.name'), 'env' => app()->environment()],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'initials' => $user->initials(),
                    'role' => $user->role,
                    'is_superadmin' => (bool) $user->is_superadmin,
                    'account' => $user->account ? ['id' => $user->account->id, 'name' => $user->account->name] : null,
                ] : null,
                'impersonating' => $impersonatorId ? ['by' => User::find($impersonatorId)?->name] : null,
            ],
            'features' => fn () => $user ? app(FeatureManager::class)->all($user) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'undo' => fn () => $request->session()->get('undo'),
            ],
        ];
    }
}
