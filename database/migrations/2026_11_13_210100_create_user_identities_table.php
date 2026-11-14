<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vínculos de login externo (Continuar com o Google): o usuário é achado pelo identificador do provedor (o "sub" do
 * Google, que não muda), nunca pelo e-mail depois de vinculado. Sem tokens nem foto (App\Services\Auth\GoogleLogin).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // google
            $table->string('subject', 255); // identificador do provedor (sub)
            $table->string('email')->nullable(); // e-mail da conta do provedor no vínculo
            $table->string('hosted_domain')->nullable(); // domínio do Google Workspace (hd), quando houver
            $table->timestamp('linked_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'subject']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identities');
    }
};
