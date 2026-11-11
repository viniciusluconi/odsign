<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS com mais de um provedor (SMS Mais como principal e Comtele como reserva): o histórico guarda por qual
 * provedor cada SMS saiu e as tentativas (provedor, quando, desfecho), que mostram a reserva em ação e impedem
 * reenviar por outro provedor quando não dá para saber se o primeiro aceitou.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->string('provider', 20)->nullable()->after('segments'); // smsmais|comtele
            $table->json('attempts')->nullable()->after('provider');
        });
        // Até aqui a Comtele era o único provedor: tudo o que tentou sair saiu por ela.
        DB::table('sms_messages')->where('status', '!=', 'skipped')->whereNull('provider')->update(['provider' => 'comtele']);
    }

    public function down(): void
    {
        Schema::table('sms_messages', fn (Blueprint $table) => $table->dropColumn(['provider', 'attempts']));
    }
};
