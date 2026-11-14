<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat do site com nome e WhatsApp (no lugar do formulário com e-mail) e quem conversou pelo site como contato do
 * WhatsApp (docs/estrategia-whatsapp.md, "Contatos do chat do site").
 *
 * - support_contacts: um contato por celular (o e-mail fica só nos contatos antigos), com o aceite de dicas e ofertas
 *   pelo WhatsApp dado no próprio chat (marketing_whatsapp_at) e a resposta à pergunta, sim ou não
 *   (marketing_prompted_at).
 * - consent_events: o aceite e a saída de um contato do site (contact_id, sem usuário), com o celular, para a prova
 *   continuar mesmo se o contato for apagado.
 * - journey_sends: as etapas da jornada de quem conversou pelo site e não se cadastrou (contact_id, sem usuário).
 *
 * Os dois user_id passam a aceitar nulo (as linhas de usuário continuam como estão).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_contacts', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->change();
            $table->index('phone');
            $table->timestamp('marketing_whatsapp_at')->nullable()->after('verified_at');
            $table->timestamp('marketing_prompted_at')->nullable()->after('marketing_whatsapp_at');
        });

        Schema::table('consent_events', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('contact_id')->nullable()->after('user_id')->constrained('support_contacts')->nullOnDelete();
            $table->string('phone', 20)->nullable()->after('contact_id');
            $table->index(['contact_id', 'channel', 'created_at']);
        });

        Schema::table('journey_sends', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('contact_id')->nullable()->after('user_id')->constrained('support_contacts')->cascadeOnDelete();
            $table->unique(['contact_id', 'step', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::table('journey_sends', function (Blueprint $table) {
            $table->dropForeign(['contact_id']);
            $table->dropUnique(['contact_id', 'step', 'reference']);
            $table->dropColumn('contact_id');
        });
        DB::table('journey_sends')->whereNull('user_id')->delete();
        Schema::table('journey_sends', fn (Blueprint $table) => $table->unsignedBigInteger('user_id')->nullable(false)->change());

        Schema::table('consent_events', function (Blueprint $table) {
            $table->dropForeign(['contact_id']);
            $table->dropIndex(['contact_id', 'channel', 'created_at']);
            $table->dropColumn(['contact_id', 'phone']);
        });
        DB::table('consent_events')->whereNull('user_id')->delete();
        Schema::table('consent_events', fn (Blueprint $table) => $table->unsignedBigInteger('user_id')->nullable(false)->change());

        Schema::table('support_contacts', function (Blueprint $table) {
            $table->dropIndex(['phone']);
            $table->dropColumn(['marketing_whatsapp_at', 'marketing_prompted_at']);
        });
        DB::table('support_contacts')->whereNull('email')->update(['email' => '']);
        Schema::table('support_contacts', fn (Blueprint $table) => $table->string('email', 190)->nullable(false)->change());
    }
};
