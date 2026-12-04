<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Códigos por SMS pelo Firebase (04/12/2026): o navegador pede o SMS ao Firebase e o código digitado volta como o
 * token de identidade do Firebase. `via` separa esses códigos (firebase) dos enviados pela SMS Mais (null) e
 * `sms_message_id` liga o código ao registro do histórico (entregue quando o token é conferido).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_codes', function (Blueprint $table) {
            $table->string('via', 20)->nullable()->after('code_hash');
            $table->foreignId('sms_message_id')->nullable()->after('via')->constrained('sms_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sms_codes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sms_message_id');
            $table->dropColumn('via');
        });
    }
};
