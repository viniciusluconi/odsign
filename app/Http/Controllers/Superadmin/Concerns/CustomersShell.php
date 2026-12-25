<?php

namespace App\Http\Controllers\Superadmin\Concerns;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\User;
use App\Support\Dates;
use App\Support\ShortLink;
use Illuminate\Http\Request;

/**
 * Dados comuns da área "Clientes" (abas Contas e Usuários): indicadores do topo, abas
 * liberadas pelos módulos do Superadmin e formatação do histórico de atividades.
 */
trait CustomersShell
{
    protected function shell(Request $request): array
    {
        $user = $request->user();
        $clients = User::where('is_superadmin', false);

        return [
            'kpis' => [
                'accounts_active' => Account::where('status', 'active')->count(),
                'accounts_suspended' => Account::where('status', 'suspended')->count(),
                'accounts_new' => Account::where('created_at', '>=', now()->subDays(30))->count(),
                'users' => (clone $clients)->count(),
                'users_active_7d' => (clone $clients)->where('last_login_at', '>=', now()->subDays(7))->count(),
                'users_blocked' => (clone $clients)->where('status', 'blocked')->count(),
                'envelopes_month' => Envelope::withoutGlobalScopes()->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', Dates::monthStart())->count(),
            ],
            'can' => [
                'accounts' => feature('superadmin.accounts', $user),
                'users' => feature('superadmin.users', $user),
                'team' => feature('superadmin.team', $user),
                // Página da conta: trocar plano, cortesia e cobranças (Cobranças) e onde mudar as funcionalidades
                // (Planos).
                'billing' => feature('superadmin.billing', $user),
                'plans' => feature('superadmin.plans', $user),
                // Links curtos dos clientes: só com o domínio curto no ar.
                'links' => feature('superadmin.accounts', $user) && ShortLink::domain() !== null,
            ],
        ];
    }

    protected function activityRow(ActivityLog $l): array
    {
        return [
            'id' => $l->id, 'user' => $l->user?->name ?? 'Sistema', 'user_id' => $l->user_id, 'avatar_url' => $l->user?->avatarUrl(), 'action' => $l->action, 'target_type' => $l->target_type,
            'description' => $l->description, 'changes' => $l->changes, 'ip' => $l->ip, 'impersonated' => (bool) $l->impersonator_id,
            'created_at' => $l->created_at?->toIso8601String(),
        ];
    }
}
