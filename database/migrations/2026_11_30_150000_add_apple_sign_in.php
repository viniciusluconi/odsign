<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Login nativo dos apps (docs/modulos/app-login.md): Iniciar sessão com a Apple no iPhone. A funcionalidade
 * login.apple é de base, como a login.google, e o botão só aparece com a integração Apple ligada no Superadmin. O
 * vínculo guarda, cifrado, o refresh token da Apple para revogar na exclusão da conta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_identities') && ! Schema::hasColumn('user_identities', 'secret')) {
            Schema::table('user_identities', function (Blueprint $table) {
                $table->text('secret')->nullable()->after('hosted_domain');
            });
        }
        if (Schema::hasTable('features')) {
            DB::table('features')->insertOrIgnore(['key' => 'login.apple', 'name' => 'Iniciar sessão com a Apple', 'area' => 'app', 'default_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget('features.data');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_identities', 'secret')) {
            Schema::table('user_identities', fn (Blueprint $table) => $table->dropColumn('secret'));
        }
        DB::table('features')->where('key', 'login.apple')->delete();
        Cache::forget('features.data');
    }
};
