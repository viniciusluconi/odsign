<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saída das conversões para as plataformas de anúncio (docs/modulos/medicao-e-atribuicao.md): uma linha por marco do
 * funil e destino (google, meta, microsoft), com a situação (pending, sent, exported, failed, skipped), as tentativas e a
 * última resposta. users.ad_tracking_opt_out_at é a oposição da pessoa ao envio, que o envio respeita. Tudo desligado
 * até ligar cada destino em Superadmin › Integrações. Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_event_id')->constrained()->cascadeOnDelete();
            $table->string('destination', 20);
            $table->string('status', 12)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_response')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['marketing_event_id', 'destination']);
            $table->index(['destination', 'status']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('ad_tracking_opt_out_at')->nullable()->after('marketing_whatsapp_stopped_at'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ad_tracking_opt_out_at'));
        Schema::dropIfExists('marketing_conversions');
    }
};
