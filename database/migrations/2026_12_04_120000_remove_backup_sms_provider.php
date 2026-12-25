<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Fim do provedor de SMS de reserva (04/12/2026): a SMS Mais passa a ser o único provedor de SMS. Apaga a
 * integração antiga (tipo "sms", com as credenciais cifradas), o retrato e o último aviso do webhook dela e deixa
 * só os provedores atuais na ordem e na lista de desligados de Superadmin › SMS. O histórico de mensagens continua.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('integrations')->where('type', 'sms')->delete();
        DB::table('settings')->whereIn('key', ['sms.snapshot', 'sms.webhook_last_at'])->delete();

        foreach (['sms.providers.order', 'sms.providers.disabled'] as $key) {
            $value = DB::table('settings')->where('key', $key)->value('value');
            $list = json_decode((string) $value, true);
            if (! is_array($list)) {
                continue;
            }
            $kept = array_values(array_intersect($list, ['smsmais']));
            DB::table('settings')->where('key', $key)->update(['value' => json_encode($kept)]);
        }

        try {
            Cache::forget('settings.all');
        } catch (Throwable) {
            // Sem cache, nada a limpar.
        }
    }

    public function down(): void
    {
        // Sem volta: exclusão definitiva (as credenciais apagadas não são recriadas).
    }
};
