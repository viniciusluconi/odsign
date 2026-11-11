<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provas do envelope concluído (carimbo FreeTSA do contrato final e selo ICP-Brasil do comprovante) e o
 * certificado de selo eletrônico da operadora. Só acrescenta tabelas: envelopes antigos seguem como estão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seal_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('active')->index(); // active | replaced | removed
            $table->string('subject_name')->nullable();
            $table->string('cnpj', 14)->nullable();
            $table->string('issuer_name')->nullable();
            $table->string('serial_hex', 80)->nullable();
            $table->string('fingerprint_sha256', 64)->nullable();
            $table->timestamp('not_before')->nullable();
            $table->timestamp('not_after')->nullable();
            $table->json('policy_oids')->nullable();
            $table->string('profile', 20)->nullable(); // SE-S | e-CNPJ A1 | DEV
            $table->boolean('is_development')->default(false);
            $table->string('key_type', 20)->nullable();
            $table->longText('chain_pem')->nullable(); // certificados públicos (folha + cadeia)
            $table->json('checks')->nullable();
            $table->string('revocation_status', 20)->nullable();
            $table->timestamp('revocation_checked_at')->nullable();
            // Segredos cifrados com a chave do cofre do selo (SealVault); nunca saem do serviço que sela.
            $table->longText('pfx_ciphertext')->nullable();
            $table->text('password_ciphertext')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable();
            $table->foreignId('retired_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
        });

        Schema::create('envelope_proofs', function (Blueprint $table) {
            $table->id();
            $table->uuid('envelope_id');
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // timestamp | seal
            $table->string('status', 20)->default('pending')->index(); // pending | issued | failed
            // SHA-256 do contrato final ao qual a prova se refere (o mesmo de envelopes.final_sha256).
            $table->string('subject_sha256', 64);
            $table->string('path')->nullable(); // .tsr ou comprovante selado
            $table->string('sha256', 64)->nullable()->index(); // do .tsr ou do comprovante selado
            $table->timestamp('issued_at', 6)->nullable(); // genTime da FreeTSA ou hora do selo
            $table->timestamp('verified_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->foreignId('seal_certificate_id')->nullable()->constrained()->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['envelope_id', 'kind']);
            $table->foreign('envelope_id')->references('id')->on('envelopes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('envelope_proofs');
        Schema::dropIfExists('seal_certificates');
    }
};
