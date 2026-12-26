<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Links curtos grátis do site, sem conta (App\Services\Links\FreeLinks): o link pode não ter conta, e uma tabela conta quantos já saíram para
 * a mesma rede ou o mesmo navegador. Nada do que existe muda, e a criação nasce desligada (Setting `links.free`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('short_urls', fn (Blueprint $table) => $table->unsignedBigInteger('account_id')->nullable()->change());

        // Só o HMAC da rede ou do código do navegador, sem o link que saiu: a tabela não diz quem encurtou o quê.
        Schema::create('free_link_uses', function (Blueprint $table) {
            $table->char('key', 64)->primary();
            $table->unsignedSmallInteger('used')->default(0);
            // Quando a conta recomeça e a linha sai (model:prune).
            $table->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('free_link_uses');
        DB::table('short_urls')->whereNull('account_id')->delete();
        Schema::table('short_urls', fn (Blueprint $table) => $table->unsignedBigInteger('account_id')->nullable(false)->change());
    }
};
