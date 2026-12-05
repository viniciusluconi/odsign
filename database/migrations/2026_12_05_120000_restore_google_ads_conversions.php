<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Volta das conversões do Google Ads (05/12/2026, docs/modulos/medicao-e-atribuicao.md), só com o Google: uma linha por
 * marco do funil a caminho do arquivo de importação (pending, exported ou skipped) e a oposição da pessoa ao envio
 * (users.ad_tracking_opt_out_at). Tudo desligado até ligar a integração Google Ads, depois da Política de privacidade
 * 2.12. Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketing_conversions')) {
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
        }
        if (! Schema::hasColumn('users', 'ad_tracking_opt_out_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->timestamp('ad_tracking_opt_out_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'ad_tracking_opt_out_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ad_tracking_opt_out_at'));
        }
        Schema::dropIfExists('marketing_conversions');
    }
};
