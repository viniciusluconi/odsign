<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Referência com que a cobrança avulsa foi mandada ao Asaas ("pay:ID"), gravada antes da chamada: com ela e sem o id do
 * Asaas, a cobrança ficou sem resposta e é conferida antes de criar outra. Também separa a avulsa da mensalidade, que fica
 * sem referência: as avulsas em aberto recebem a delas aqui. Coluna nova e nula: o código anterior continua funcionando.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->string('asaas_reference', 40)->nullable()->after('asaas_payment_id'));
        // A mensalidade espelhada traz a descrição da assinatura ("Plano Team") ou nenhuma; a avulsa, a que a equipe escreveu.
        DB::table('payments')->whereNotNull('asaas_payment_id')->whereNotNull('subscription_id')->whereIn('status', ['pending', 'overdue'])
            ->whereNotNull('description')->where('description', 'not like', 'Plano %')
            ->pluck('id')->each(fn ($id) => DB::table('payments')->where('id', $id)->update(['asaas_reference' => 'pay:'.$id]));
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('asaas_reference'));
    }
};
