<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O celular deixa de travar o primeiro acesso (25/12/2026, docs/modulos/cadastro-publico.md): a confirmação obrigatória sai dos dois
 * canais e vira um convite no Início, com o "Agora não" guardado por pessoa. Quem já confirmou não muda, e o Superadmin pode exigi-la
 * de novo nas Mensagens do WhatsApp ou do SMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('phone_invite_dismissed_at')->nullable());

        foreach (['whatsapp_actions', 'sms_actions'] as $table) {
            $options = json_decode((string) DB::table($table)->where('action', 'phone_verification')->value('options'), true);
            if (! empty($options['required'])) {
                DB::table($table)->where('action', 'phone_verification')->update(['options' => json_encode(['required' => false] + $options), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('phone_invite_dismissed_at'));
    }
};
