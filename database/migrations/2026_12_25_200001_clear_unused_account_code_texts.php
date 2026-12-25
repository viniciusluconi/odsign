<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Os textos dos códigos da conta voltam a ser editáveis em Superadmin › SMS › Mensagens (docs/integracoes/sms.md). Os que
 * estavam salvos não saíam mais desde o texto único destes códigos: saem daqui para não voltarem sozinhos às mensagens.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sms_actions')->whereIn('action', ['phone_verification', 'login_code', 'password_reset'])->update(['body' => null]);
    }

    public function down(): void {}
};
