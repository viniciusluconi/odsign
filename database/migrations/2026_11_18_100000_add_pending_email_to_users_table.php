<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Troca do e-mail de login confirmada por link (App\Services\Auth\EmailChanges): o endereço novo fica pendente até a
 * pessoa abrir o link enviado a ele, e o login continua no e-mail atual. Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending_email', 190)->nullable()->after('email');
            $table->timestamp('pending_email_at')->nullable()->after('pending_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['pending_email', 'pending_email_at']));
    }
};
