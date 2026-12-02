<?php

namespace App\Http\Controllers;

use App\Services\Billing\Referrals;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configurações › Indique e ganhe (administradores, funcionalidade `referral`): o link de indicação da conta para copiar,
 * quantos se cadastraram e pagaram e as recompensas (1 mês grátis), com a situação de cada uma (App\Services\Billing\Referrals).
 */
class ReferralController extends Controller
{
    public function show(Request $request, Referrals $referrals): Response
    {
        return Inertia::render('Settings/Referral', $referrals->summary($request->user()->account));
    }
}
