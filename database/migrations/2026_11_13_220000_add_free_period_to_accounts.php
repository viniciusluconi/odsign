<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plano gratuito vale 1 mês por conta, sem renovação (decisão de 13/11/2026):
 * - accounts.free_until: último dia do mês grátis, gravado a primeira vez que a conta entra num plano gratuito (cadastro,
 *   Superadmin) e nunca refeito; depois dele, a conta precisa assinar um plano pago (envios pausados até lá);
 * - accounts.free_reminded_at / free_ended_at: o aviso de fim (3 dias antes) e o de encerramento já saíram (uma vez).
 * Contas que já estão num plano gratuito (menos o Interno e as da operação, com Superadmin) ganham o mês a partir de hoje.
 * Só acrescenta colunas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->date('free_until')->nullable()->after('plan_id');
            $table->timestamp('free_reminded_at')->nullable()->after('free_until');
            $table->timestamp('free_ended_at')->nullable()->after('free_reminded_at');
            $table->index('free_until');
        });

        $until = Carbon::now(config('app.display_timezone', 'America/Sao_Paulo'))->startOfDay()->addMonthNoOverflow()->subDay()->toDateString();
        $free = DB::table('plans')->where('price', '<=', 0)->where('name', '<>', 'Interno')->pluck('id');
        $operators = DB::table('users')->where('is_superadmin', true)->whereNotNull('account_id')->pluck('account_id');
        DB::table('accounts')->whereIn('plan_id', $free)->whereNotIn('id', $operators)->whereNull('deleted_at')->whereNull('free_until')->update(['free_until' => $until]);
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropIndex(['free_until']);
            $table->dropColumn(['free_until', 'free_reminded_at', 'free_ended_at']);
        });
    }
};
