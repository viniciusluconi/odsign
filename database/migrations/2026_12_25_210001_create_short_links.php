<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Links curtos dos clientes no ods.li (docs/modulos/links-curtos.md): os links, o que conta no limite do plano ou vai para a fatura, os
 * códigos que ninguém mais pode usar, os limites de cada plano e os dois preços do Pague pelo uso. Só acrescenta: nada do que existe muda, e a
 * funcionalidade nasce desligada.
 */
return new class extends Migration
{
    protected const FEATURE = 'short_links';

    /** Links por mês e finais personalizados de cada plano (decisão de 25/12/2026). O Interno e o Pague pelo uso ficam sem limite. */
    protected const LIMITS = ['Starter' => [2, 1], 'Team' => [5, 1], 'Business' => [10, 1], 'Corporate' => [15, 1], 'Enterprise' => [20, 1]];

    public function up(): void
    {
        Schema::create('short_urls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            // O que vem depois de ods.li/, sempre em minúsculas: sorteado ou escolhido pela pessoa (custom).
            $table->string('code', 50)->unique();
            $table->boolean('custom')->default(false);
            $table->text('url');
            // Última conferência no Google Web Risk e o bloqueio, dele ou da equipe.
            $table->timestamp('checked_at')->nullable()->index();
            $table->timestamp('blocked_at')->nullable();
            $table->string('blocked_reason', 10)->nullable();
            $table->timestamps();
            $table->index(['account_id', 'id']);
        });

        // Um registro por link criado e um por mês de cada final personalizado cobrado. Não depende do link: excluí-lo não devolve o limite
        // nem tira o valor da fatura. O código fica só como hash.
        Schema::create('short_url_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->char('code_hash', 64);
            $table->string('kind', 10);
            $table->boolean('charged')->default(false);
            $table->date('month');
            $table->timestamp('created_at')->nullable();
            $table->foreignId('usage_invoice_id')->nullable()->index()->constrained()->nullOnDelete();
            // Um final é cobrado uma vez por mês, também quando a rotina repete ou a pessoa o exclui e cria de novo.
            $table->unique(['code_hash', 'kind', 'month']);
            $table->index(['account_id', 'month']);
        });

        // Códigos excluídos: nunca passam para outra conta. Sem conta, ninguém mais os usa.
        Schema::create('retired_short_codes', function (Blueprint $table) {
            $table->char('hash', 64)->primary();
            $table->foreignId('account_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('max_short_links_month')->nullable();
            $table->unsignedInteger('max_custom_links')->nullable();
        });
        foreach (DB::table('plans')->where('usage_based', false)->where('name', '<>', 'Interno')->get(['id', 'name']) as $plan) {
            // O anual leva o limite do mensal de mesmo nome; um plano fora do catálogo, o do menor.
            [$links, $custom] = self::LIMITS[Str::before($plan->name, ' ')] ?? self::LIMITS['Starter'];
            DB::table('plans')->where('id', $plan->id)->update(['max_short_links_month' => $links, 'max_custom_links' => $custom]);
        }

        Schema::table('usage_prices', function (Blueprint $table) {
            $table->decimal('link_price', 8, 2)->default(0.10);
            $table->decimal('custom_link_price', 8, 2)->default(5.00);
        });
        // O que a fatura cobrou além dos envelopes: [{key, quantity, price, amount}].
        Schema::table('usage_invoices', fn (Blueprint $table) => $table->json('extras')->nullable());

        DB::table('features')->insertOrIgnore(['key' => self::FEATURE, 'name' => 'Links curtos', 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('features.data');
    }

    public function down(): void
    {
        DB::table('feature_overrides')->where('feature_key', self::FEATURE)->delete();
        DB::table('features')->where('key', self::FEATURE)->delete();
        Cache::forget('features.data');
        Schema::table('usage_invoices', fn (Blueprint $table) => $table->dropColumn('extras'));
        Schema::table('usage_prices', fn (Blueprint $table) => $table->dropColumn(['link_price', 'custom_link_price']));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['max_short_links_month', 'max_custom_links']));
        Schema::dropIfExists('retired_short_codes');
        Schema::dropIfExists('short_url_records');
        Schema::dropIfExists('short_urls');
    }
};
