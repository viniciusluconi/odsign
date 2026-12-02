<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plano gratuito (Starter) de 30/11/2026: grátis por um ano (não mais um mês), com 10 envelopes por mês, só envio por
 * e-mail (WhatsApp e SMS 0) e autenticação só por link pessoal, assinatura manuscrita e código por e-mail (documento
 * pessoal e selfie desligados no plano; o código de acesso já era). O mesmo do PlanCatalogSeeder.
 *
 * Só no Starter gratuito (preço zero); os pagos e o "Interno" não são tocados. As contas ainda dentro dos dias grátis
 * ganham o ano inteiro (free_until vai a um ano do cadastro no gratuito, contado do free_until antigo de 30 dias); as já
 * encerradas não mudam (o Superadmin estende uma a uma, em Contas).
 */
return new class extends Migration
{
    protected const OFF = ['auth_document', 'auth_selfie'];

    protected const DAYS = 365;

    public function up(): void
    {
        $plan = DB::table('plans')->where('name', 'Starter')->when(Schema::hasColumn('plans', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))->where('price', '<=', 0)->first();
        if (! $plan) {
            return;
        }
        $before = (int) $plan->trial_days > 0 ? (int) $plan->trial_days : 30;
        $now = now();
        DB::table('plans')->where('id', $plan->id)->update([
            'trial_days' => self::DAYS, 'max_envelopes_month' => 10, 'max_whatsapp_month' => 0, 'max_sms_month' => 0, 'updated_at' => $now,
        ]);
        foreach (self::OFF as $key) {
            DB::table('feature_overrides')->updateOrInsert(
                ['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $plan->id],
                ['enabled' => false, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        if ($before < self::DAYS) {
            $today = Carbon::today()->toDateString();
            DB::table('accounts')->where('plan_id', $plan->id)->where('status', 'active')->whereNull('free_ended_at')
                ->whereDate('free_until', '>=', $today)->get(['id', 'free_until'])
                ->each(fn ($a) => DB::table('accounts')->where('id', $a->id)->update([
                    'free_until' => Carbon::parse($a->free_until)->addDays(self::DAYS - $before)->toDateString(),
                    'free_reminded_at' => null,
                ]));
        }

        Cache::forget('features.data');
    }

    public function down(): void
    {
        // Dado comercial: sem reversão automática (antes: 30 dias, WhatsApp ilimitado, documento e selfie de base).
    }
};
