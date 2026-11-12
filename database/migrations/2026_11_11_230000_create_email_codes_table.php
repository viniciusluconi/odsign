<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Token por e-mail (forma de autenticação "Token por e-mail"): código de 6 dígitos enviado ao e-mail do signatário na
 * hora de assinar, guardado só como HMAC, com as mesmas regras dos códigos do SMS e do WhatsApp (VerificationCodes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_codes', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 20); // signing
            $table->string('subject_type', 20); // recipient
            $table->unsignedBigInteger('subject_id');
            $table->string('email');
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['purpose', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_codes');
    }
};
