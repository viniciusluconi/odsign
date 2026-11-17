<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing pelo WhatsApp para todos, menos quem pediu para parar (decisão de 16/11/2026, docs/estrategia-whatsapp.md):
 * a marca de quem pediu (SAIR, "Parar promoções", a Meta, Meu perfil ou "Agora não") no usuário, no contato do chat do
 * site e na conversa do WhatsApp (o número ou o BSUID de quem não tem cadastro nem contato). Só acréscimos.
 *
 * Quem já tinha pedido continua de fora: o usuário e o contato cuja última mudança no histórico é uma saída, o contato do
 * site que respondeu "Agora não" (ou saiu pelo WhatsApp) e o convidado que respondeu "Agora não" no aviso do app. Quem
 * deixou a caixa do cadastro desmarcada não pediu nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('marketing_whatsapp_stopped_at')->nullable()->after('marketing_paused_until'));
        Schema::table('support_contacts', fn (Blueprint $table) => $table->timestamp('marketing_whatsapp_stopped_at')->nullable()->after('marketing_prompted_at'));
        Schema::table('support_conversations', fn (Blueprint $table) => $table->timestamp('marketing_stopped_at')->nullable());

        foreach (['user_id' => 'users', 'contact_id' => 'support_contacts'] as $key => $table) {
            $latest = DB::table('consent_events')->where('channel', 'whatsapp')->whereNotNull($key)->groupBy($key)->selectRaw('max(id) as id')->pluck('id');
            foreach (DB::table('consent_events')->whereIn('id', $latest)->where('granted', false)->get([$key, 'created_at']) as $event) {
                DB::table($table)->where('id', $event->{$key})->whereNull('marketing_whatsapp_at')->update(['marketing_whatsapp_stopped_at' => $event->created_at]);
            }
        }
        DB::table('support_contacts')->whereNotNull('marketing_prompted_at')->whereNull('marketing_whatsapp_at')->whereNull('marketing_whatsapp_stopped_at')
            ->update(['marketing_whatsapp_stopped_at' => DB::raw('marketing_prompted_at')]);
        // "Agora não" no aviso do app: respondeu sem nenhum registro no histórico e não veio do cadastro público.
        DB::table('users')->whereNotNull('marketing_prompted_at')->whereNull('marketing_whatsapp_at')->whereNull('marketing_whatsapp_stopped_at')
            ->whereNotExists(fn ($q) => $q->from('consent_events')->whereColumn('consent_events.user_id', 'users.id'))
            ->whereNotExists(fn ($q) => $q->from('signups')->whereColumn('signups.user_id', 'users.id'))
            ->update(['marketing_whatsapp_stopped_at' => DB::raw('marketing_prompted_at')]);
    }

    public function down(): void
    {
        Schema::table('support_conversations', fn (Blueprint $table) => $table->dropColumn('marketing_stopped_at'));
        Schema::table('support_contacts', fn (Blueprint $table) => $table->dropColumn('marketing_whatsapp_stopped_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('marketing_whatsapp_stopped_at'));
    }
};
