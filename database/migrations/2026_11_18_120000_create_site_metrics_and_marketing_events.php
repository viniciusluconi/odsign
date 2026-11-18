<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Medição da origem dos clientes (docs/modulos/medicao-e-atribuicao.md), sem cookie e sem identificar ninguém:
 * - site_metrics: somas por dia das páginas do site e da central (vistas e entradas), dos cliques nos botões de chamada e
 *   dos cadastros iniciados, por página, campanha (utm_source, utm_medium, utm_campaign), tipo de clique de anúncio e
 *   domínio de referência; nada de IP, navegador ou pessoa (App\Services\Marketing\SiteMetrics);
 * - marketing_events: os marcos de cada conta no funil (cadastro, ativação, 1º concluído, teste, pedido, pagamento,
 *   renovação, cancelamento), uma vez por conta, evento e referência (App\Services\Marketing\ConversionTracker);
 * - subscriptions.origin: a origem que chegou à contratação (/contratar/{plano} vindo de um e-mail ou anúncio).
 * Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            // view (página vista), entry (entrada vinda de fora ou direta), click (botão de chamada), signup (cadastro iniciado)
            $table->string('kind', 10);
            $table->char('key_hash', 40);
            $table->string('host', 100)->default('');
            $table->string('path', 190)->default('');
            $table->string('label', 40)->default('');
            $table->string('source', 100)->default('');
            $table->string('medium', 100)->default('');
            $table->string('campaign', 100)->default('');
            $table->string('click', 10)->default('');
            $table->string('referrer', 100)->default('');
            $table->unsignedInteger('count')->default(0);
            $table->unique(['day', 'kind', 'key_hash']);
            $table->index(['kind', 'day']);
        });

        Schema::create('marketing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30);
            $table->string('reference', 80);
            $table->unsignedInteger('value_cents')->nullable();
            $table->char('currency', 3)->default('BRL');
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();
            $table->unique(['account_id', 'event', 'reference']);
            $table->index(['event', 'occurred_at']);
        });

        Schema::table('subscriptions', fn (Blueprint $table) => $table->json('origin')->nullable()->after('coupon_discount'));
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('origin'));
        Schema::dropIfExists('marketing_events');
        Schema::dropIfExists('site_metrics');
    }
};
