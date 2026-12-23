<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * De onde veio o CPF ou CNPJ do contato: de alguém da conta ou da própria pessoa, ao assinar. Só o informado pela conta serve
 * para conferir o CPF na assinatura pelo WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', fn (Blueprint $table) => $table->boolean('tax_id_from_signature')->default(false));

        // Os contatos de antes: o registro do sistema (sem autor) no log de atividades diz que o número veio de uma assinatura,
        // e a última mudança do número é a que vale. O registro de quem já foi excluído da conta também fica sem autor: por isso,
        // só com uma assinatura do contato que tenha o mesmo número.
        $last = [];
        DB::table('activity_log')->where('target_type', 'Contact')->where('action', 'updated')->whereNotNull('changes->tax_id')
            ->orderBy('id')->select(['id', 'target_id', 'user_id'])->each(function ($log) use (&$last) {
                $last[$log->target_id] = $log->user_id;
            });
        foreach (array_chunk(array_keys(array_filter($last, fn ($user) => $user === null)), 500) as $ids) {
            DB::table('contacts')->whereIn('id', $ids)->whereNotNull('tax_id')
                ->whereExists(fn ($q) => $q->from('recipients')->whereColumn('recipients.contact_id', 'contacts.id')->whereColumn('recipients.tax_id', 'contacts.tax_id')->whereNotNull('recipients.signed_at'))
                ->update(['tax_id_from_signature' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('tax_id_from_signature'));
    }
};
