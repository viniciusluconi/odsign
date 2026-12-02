<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * E-mail de login em minúsculas (App\Models\User grava assim desde 02/12/2026). Passa os que já existem, menos os que
 * colidiriam com outra conta do mesmo endereço (esses ficam como estão, para o Superadmin resolver; na produção eram 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereRaw('email <> lower(email)')->orderBy('id')->get(['id', 'email'])->each(function ($user) {
            $lower = mb_strtolower(trim($user->email));
            if (! DB::table('users')->where('email', $lower)->where('id', '<>', $user->id)->exists()) {
                DB::table('users')->where('id', $user->id)->update(['email' => $lower]);
            }
        });
    }

    public function down(): void
    {
        // Sem volta: a caixa original não é guardada.
    }
};
