<?php

use App\Services\WhatsApp\WhatsAppActions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retira as ações de WhatsApp e SMS que não são essenciais (avisos ao remetente, recusa, anulação, expiração, cópia
 * e reenvio com modelo próprio): apaga só a configuração delas (modelo associado, texto, liga/desliga). O histórico
 * de mensagens já enviadas continua, com o nome em WhatsAppActions::RETIRED.
 */
return new class extends Migration
{
    public function up(): void
    {
        $retired = array_keys(WhatsAppActions::RETIRED);
        DB::table('whatsapp_actions')->whereIn('action', $retired)->delete();
        DB::table('sms_actions')->whereIn('action', $retired)->delete();
    }

    public function down(): void
    {
        // Sem volta: a configuração apagada era só o vínculo com o modelo ou o texto editado (recriáveis no painel).
    }
};
