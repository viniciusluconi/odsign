<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origem do cadastro público (App\Support\SignupOrigin): a campanha (UTM) e o endereço de onde a pessoa chegou, para
 * medir anúncios e links. Com a conta criada, a origem também fica em accounts.settings.signup.origin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            $table->json('origin')->nullable()->after('user_agent');
        });
    }

    public function down(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            $table->dropColumn('origin');
        });
    }
};
