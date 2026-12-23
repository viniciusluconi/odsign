<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\UsageBilling;
use App\Services\SendingCapabilities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/account: a conta e o usuário do token, o plano com a situação, os limites e o uso do mês, as formas de
 * envio e de autenticação disponíveis agora e as funcionalidades que mudam o envio. Os números são os de Plano e
 * cobrança (AccountUsage) e as formas, as regras do próprio envio (SendingCapabilities): servem para o sistema
 * conectado mostrar e orientar; quem decide no envio continua sendo o ODSign.
 */
class AccountApiController extends Controller
{
    /** Funcionalidades do plano que mudam o envio de um envelope. */
    public const FEATURES = ['signer_attachments', 'docx_conversion', 'reminders', 'templates', 'access_code'];

    public function show(Request $request, AccountUsage $usage, SendingCapabilities $capabilities, UsageBilling $billing): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = $user->account->loadMissing('plan');
        $plan = $account->plan;

        return response()->json(['data' => [
            'account' => ['id' => $account->id, 'name' => $account->name],
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'role_label' => User::ROLES[$user->role] ?? $user->role],
            'plan' => ($plan ? ['id' => $plan->id, 'name' => $plan->name, 'cycle' => $plan->cycle, 'free' => ! $plan->chargeable()] : ['id' => null, 'name' => null, 'cycle' => null, 'free' => false]) + $usage->status($account),
            // null = ilimitado; 0 = não incluído no plano (ou pausado até contratar).
            // Com o excedente ligado, os envios seguem depois do limite do plano.
            'usage' => collect($usage->usage($account))->map(fn (array $u, string $key) => $u + ['remaining' => match (true) {
                $key === 'envelopes' && $billing->overageOn($account) => $billing->standing($account)['left'],
                $u['limit'] === null => null,
                default => max(0, $u['limit'] - $u['used']),
            }])->all(),
            'capabilities' => $capabilities->forUser($user, neutral: false),
            // Pela pessoa do token (usuário > conta > plano > global), como no envio feito por ela.
            'features' => collect(self::FEATURES)->mapWithKeys(fn (string $key) => [$key => feature($key, $user)])->all(),
            'links' => ['plan' => route('settings.plan'), 'connected_apps' => route('settings.api', ['tab' => 'aplicativos'])],
        ]], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
