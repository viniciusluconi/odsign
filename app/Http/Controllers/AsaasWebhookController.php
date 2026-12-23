<?php

namespace App\Http\Controllers;

use App\Services\Billing\BillingService;
use App\Support\Tenant;
use Illuminate\Http\Request;

class AsaasWebhookController extends Controller
{
    public function __invoke(Request $request, BillingService $billing)
    {
        $expected = (string) config('services.asaas.webhook_token');
        if ($expected === '' || ! hash_equals($expected, (string) $request->header('asaas-access-token'))) {
            $billing->webhookRefused($request->all());
            abort(401);
        }
        Tenant::clear();
        $billing->handleWebhook($request->all());

        return response()->json(['received' => true]);
    }
}
