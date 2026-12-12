<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Envio com IA (11/12/2026, docs/integracoes/anthropic.md): a IA da Anthropic lê o documento do envelope e sugere quem
 * assina, por escolha de quem envia.
 *
 * - envelopes.ai_extraction: a leitura em curso ou a última (situação, sugestões e quem foi citado sem assinar). Só as
 *   sugestões, nunca o texto do documento nem a resposta bruta; apagada quando o envelope é enviado ou excluído.
 * - ai_readings: uma linha por leitura, para o limite do mês (1,5 vez o limite de envelopes do plano, AiReadings) e o
 *   custo em Superadmin › Integrações. Sem nada do documento; fica mesmo com o envelope excluído (a leitura já contou).
 * - Funcionalidade `envelopes.ai_recipients`: de base (todos os planos), nasce desligada no padrão global (recurso novo),
 *   ligada pelo dono depois do teste com documentos reais e dos 30 dias do Acordo de tratamento de dados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envelopes', function (Blueprint $table) {
            $table->json('ai_extraction')->nullable();
        });
        Schema::create('ai_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // envelopes.id é UUID: foreignId (bigint) quebra a chave estrangeira no PostgreSQL.
            $table->foreignUuid('envelope_id')->nullable()->constrained()->nullOnDelete();
            // pending, done ou failed.
            $table->string('status', 20)->default('pending');
            $table->string('model', 60)->nullable();
            $table->unsignedSmallInteger('pages')->nullable();
            $table->unsignedSmallInteger('pages_sent')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->decimal('cost_usd', 10, 6)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedSmallInteger('suggested')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
        });
        DB::table('features')->insertOrIgnore(['key' => 'envelopes.ai_recipients', 'name' => 'Envio com IA', 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('features')->where('key', 'envelopes.ai_recipients')->delete();
        Schema::dropIfExists('ai_readings');
        Schema::table('envelopes', function (Blueprint $table) {
            $table->dropColumn('ai_extraction');
        });
    }
};
