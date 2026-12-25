<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SMS com mais de um provedor: o histórico guarda por qual
 * provedor cada SMS saiu e as tentativas (provedor, quando, desfecho), que mostram a reserva em ação e impedem
 * reenviar por outro provedor quando não dá para saber se o primeiro aceitou.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->string('provider', 20)->nullable()->after('segments');
            $table->json('attempts')->nullable()->after('provider');
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', fn (Blueprint $table) => $table->dropColumn(['provider', 'attempts']));
    }
};
