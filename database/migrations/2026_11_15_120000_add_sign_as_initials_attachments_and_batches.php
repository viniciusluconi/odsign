<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Papel na assinatura, rubrica, documentos pedidos a quem assina e envio em massa (15/11/2026, docs/estrategia-concorrencia.md,
 * itens 1.1, 1.2, 1.4 e 1.5). Tudo aditivo: destinatários antigos ficam com as colunas vazias e seguem como antes.
 *
 * - recipients.sign_as / sign_as_label: papéis de quem assina ("assinar como" parte, testemunha, fiador...; lista com os
 *   códigos de Recipient::SIGN_AS, até três qualificações ou uma ação como "Aprovar"). Vazio = "Assinar", sem papel.
 *   sign_as_label guarda o texto livre do papel "Outro".
 * - recipients.initials / initialed_at: rubricar todas as páginas dos documentos; quem assina rubrica com um clique antes
 *   de concluir (initialed_at) e a rubrica sai na margem de cada página na conclusão.
 * - recipients.attachment_requests: documentos pedidos a quem assina ([{id, name, help, required}]), enviados antes de
 *   assinar e guardados cifrados em recipient_attachments.
 * - envelope_batches / envelope_batch_rows: envio em massa por planilha a partir de um modelo (um envelope por linha);
 *   envelopes.batch_id liga cada envelope ao lote.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->json('sign_as')->nullable()->after('role_name');
            $table->string('sign_as_label', 60)->nullable()->after('sign_as');
            $table->boolean('initials')->nullable()->after('require_tax_id');
            $table->timestamp('initialed_at')->nullable()->after('initials');
            $table->json('attachment_requests')->nullable()->after('initialed_at');
        });

        Schema::create('recipient_attachments', function (Blueprint $table) {
            $table->id();
            $table->uuid('envelope_id');
            $table->foreign('envelope_id')->references('id')->on('envelopes')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained()->cascadeOnDelete();
            $table->string('request_id', 20); // item de recipients.attachment_requests
            $table->string('path'); // arquivo cifrado no disco de documentos
            $table->string('name', 190); // nome do arquivo enviado
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->string('sha256', 64);
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['recipient_id', 'request_id']);
        });

        Schema::create('envelope_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('template_id')->nullable()->index();
            $table->string('name', 190);
            $table->string('status', 20)->default('pending'); // pending | processing | done | canceled
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->json('options')->nullable(); // assunto, mensagem e "Adicionar aos contatos"
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
        });

        Schema::create('envelope_batch_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envelope_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line'); // linha da planilha (a primeira é o cabeçalho)
            $table->json('data'); // nome, e-mail e celular de cada papel do modelo
            $table->uuid('envelope_id')->nullable()->index();
            $table->string('status', 20)->default('pending'); // pending | sent | failed | canceled
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['envelope_batch_id', 'status']);
        });

        Schema::table('envelopes', function (Blueprint $table) {
            $table->unsignedBigInteger('batch_id')->nullable()->after('template_id')->index();
        });

        // Funcionalidades novas, ligadas por padrão (Superadmin › Planos liga e desliga por plano). O envio em massa
        // também depende de Modelos.
        if (Schema::hasTable('features')) {
            foreach ([
                ['key' => 'signer_attachments', 'name' => 'Documentos pedidos a quem assina'],
                ['key' => 'bulk_send', 'name' => 'Envio em massa por planilha'],
            ] as $feature) {
                DB::table('features')->insertOrIgnore($feature + ['area' => 'app', 'default_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('features')) {
            DB::table('features')->whereIn('key', ['signer_attachments', 'bulk_send'])->delete();
        }
        Schema::table('envelopes', fn (Blueprint $table) => $table->dropColumn('batch_id'));
        Schema::dropIfExists('envelope_batch_rows');
        Schema::dropIfExists('envelope_batches');
        Schema::dropIfExists('recipient_attachments');
        Schema::table('recipients', fn (Blueprint $table) => $table->dropColumn(['sign_as', 'sign_as_label', 'initials', 'initialed_at', 'attachment_requests']));
    }
};
