<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Forma de autenticação do signatário (escolhida em Preparar, ao lado da forma de envio): assinatura manuscrita
 * desenhada na tela, token por SMS, token pelo WhatsApp ou documento pessoal fotografado pela câmera do navegador.
 * A assinatura vai para a folha de assinaturas anexada ao documento final (sem campos posicionados).
 *
 * Vazio: destinatário anterior a esta opção (assinatura pelos campos posicionados no editor, fluxo antigo). Rascunhos e
 * modelos não são convertidos aqui: a tela Preparar sugere a forma equivalente (quem exigia código pelo celular para
 * abrir vira "token", pedido na hora de assinar; os demais, assinatura manuscrita) e grava ao salvar ou enviar.
 * Envelopes já enviados seguem como estavam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->string('auth_method', 20)->nullable()->after('channel');
        });

        // Fotos do documento pessoal (frente e verso) do signatário: só as aceitas (reconhecidas como documento), uma por
        // lado; o arquivo fica cifrado no armazenamento e só o remetente (ou administrador da conta) pode vê-lo.
        Schema::create('identity_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('envelope_id');
            $table->foreign('envelope_id')->references('id')->on('envelopes')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained()->cascadeOnDelete();
            $table->string('side', 10); // front|back
            $table->string('document_type', 20); // escolhido pelo signatário (rg|cnh|other)
            $table->string('recognized_type', 20)->nullable(); // reconhecido na imagem
            $table->string('path');
            $table->string('sha256', 64);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('bytes');
            $table->json('analysis')->nullable(); // marcadores reconhecidos, qualidade e dados da captura (nunca o texto lido)
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->unique(['recipient_id', 'side']);
        });

        // Funcionalidade nova (Superadmin › Funcionalidades), ligada por padrão como as demais.
        if (Schema::hasTable('features')) {
            DB::table('features')->insertOrIgnore([
                'key' => 'auth_document', 'name' => 'Autenticação por documento pessoal', 'area' => 'app', 'default_enabled' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('features')) {
            DB::table('features')->where('key', 'auth_document')->delete();
        }
        Schema::dropIfExists('identity_documents');
        Schema::table('recipients', fn (Blueprint $table) => $table->dropColumn('auth_method'));
    }
};
