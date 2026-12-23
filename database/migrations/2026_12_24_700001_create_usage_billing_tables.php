<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pague pelo uso e excedente (docs/modulos/pague-pelo-uso.md): o tipo do plano, os preços com data de início, o cartão guardado, o
 * registro de cada envelope a cobrar e as faturas. Só acrescenta: nada do que existe muda, o plano nasce fora de venda e as duas
 * funcionalidades nascem desligadas, para ligar conta a conta.
 */
return new class extends Migration
{
    protected const FEATURES = ['billing.usage' => 'Pague pelo uso', 'billing.overage' => 'Excedente por envelope'];

    public function up(): void
    {
        // O que o plano cobra: a mensalidade (como sempre foi) ou o uso do mês.
        Schema::table('plans', fn (Blueprint $table) => $table->boolean('usage_based')->default(false));

        // Uma linha por tabela de preços: vale do dia 1º de starts_on até a próxima começar.
        Schema::create('usage_prices', function (Blueprint $table) {
            $table->id();
            $table->date('starts_on')->unique();
            $table->unsignedInteger('free_envelopes');
            $table->unsignedInteger('free_months');
            $table->json('tiers');
            $table->decimal('overage_price', 8, 2);
            $table->decimal('minimum', 8, 2);
            $table->timestamps();
        });

        // Um cartão por conta: o código do Asaas (cifrado) e o que a pessoa vê, nunca o número nem o CVV.
        Schema::create('saved_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('asaas_customer_id');
            $table->text('token');
            $table->string('brand', 30)->nullable();
            $table->string('last4', 4)->nullable();
            $table->timestamps();
        });

        Schema::create('usage_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('month');
            // Cópia do que foi cobrado: mudar os preços depois nunca muda uma fatura fechada.
            $table->unsignedInteger('envelopes');
            $table->unsignedInteger('free');
            $table->json('lines');
            $table->decimal('amount', 10, 2);
            $table->decimal('carried', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->string('status', 10)->index();
            // A fatura seguinte, que levou o valor desta (abaixo do mínimo).
            $table->foreignId('carried_to_id')->nullable()->index()->constrained('usage_invoices')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('closed_at');
            // A cobrança no cartão (UsageCharging): recusas, faltas de resposta seguidas, o que houve na última e quando é a próxima.
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('doubts')->default(0);
            $table->string('result', 10)->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['account_id', 'kind', 'month']);
        });

        // Um envelope, uma linha, para sempre: sem chave estrangeira, para continuar na fatura depois de excluído.
        Schema::create('usage_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->uuid('envelope_id')->unique();
            $table->string('kind', 10);
            $table->date('month');
            $table->timestamp('sent_at');
            $table->foreignId('usage_invoice_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->index(['account_id', 'kind', 'month']);
        });

        DB::table('usage_prices')->insert([
            'starts_on' => '2026-12-01', 'free_envelopes' => 5, 'free_months' => 12, 'overage_price' => 1.99, 'minimum' => 5.00,
            'tiers' => json_encode([['up_to' => 10, 'price' => '1.99'], ['up_to' => 30, 'price' => '1.69'], ['up_to' => 50, 'price' => '1.49'], ['up_to' => null, 'price' => '1.19']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('plans')->insert([
            'name' => 'Pague pelo uso', 'usage_based' => true, 'price' => 0, 'discount_pct' => 0, 'trial_days' => 0, 'cycle' => 'monthly',
            // Sem limite nenhum, também de WhatsApp e SMS, que nas colunas nascem em 0 (não incluído).
            'max_users' => null, 'max_envelopes_month' => null, 'max_whatsapp_month' => null, 'max_sms_month' => null,
            'active' => false, 'is_public' => false, 'purchasable' => false, 'sort_order' => 15,
            'description' => 'Para quem envia de vez em quando: use no mês e pague depois, só pelos envelopes enviados.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (self::FEATURES as $key => $name) {
            DB::table('features')->insertOrIgnore(['key' => $key, 'name' => $name, 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::forget('features.data');
    }

    public function down(): void
    {
        DB::table('feature_overrides')->whereIn('feature_key', array_keys(self::FEATURES))->delete();
        DB::table('features')->whereIn('key', array_keys(self::FEATURES))->delete();
        Cache::forget('features.data');
        Schema::dropIfExists('usage_records');
        Schema::dropIfExists('usage_invoices');
        Schema::dropIfExists('saved_cards');
        Schema::dropIfExists('usage_prices');
        DB::table('plans')->where('usage_based', true)->delete();
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('usage_based'));
    }
};
