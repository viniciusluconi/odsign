<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ligado por decisão do dono em 11/12/2026, com a Política de privacidade, o Acordo de tratamento de dados e os Termos
 * 2.17 publicados no mesmo dia (docs/legal/textos-2.17.md):
 *
 * - Funcionalidades `envelopes.ai_recipients` (Envio com IA) e `whatsapp_signing` (Assinatura pelo WhatsApp) ligadas no
 *   padrão global. Cada uma ainda depende da integração: a IA, da chave da Anthropic em Superadmin › Integrações; a
 *   assinatura pelo WhatsApp, dos modelos aprovados e do Flow na Meta. Sem isso, nada aparece.
 * - Plano gratuito (Starter) com 5 envelopes por mês (decisão do dono; o catálogo dizia 10). Só onde ainda está em 10:
 *   um valor ajustado à mão no Superadmin não muda.
 * - Aviso da versão 2.17 aos administradores, por e-mail e no sino (php artisan legal:notify, uma vez por pessoa).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('features')->whereIn('key', ['envelopes.ai_recipients', 'whatsapp_signing'])->update(['default_enabled' => true, 'updated_at' => now()]);
        DB::table('plans')->where('name', 'Starter')->where('max_envelopes_month', 10)->update(['max_envelopes_month' => 5, 'updated_at' => now()]);
        Cache::forget('features.data');
        if (DB::table('accounts')->exists()) {
            Artisan::call('legal:notify');
        }
    }

    public function down(): void
    {
        DB::table('features')->whereIn('key', ['envelopes.ai_recipients', 'whatsapp_signing'])->update(['default_enabled' => false, 'updated_at' => now()]);
        DB::table('plans')->where('name', 'Starter')->where('max_envelopes_month', 5)->update(['max_envelopes_month' => 10, 'updated_at' => now()]);
        Cache::forget('features.data');
    }
};
