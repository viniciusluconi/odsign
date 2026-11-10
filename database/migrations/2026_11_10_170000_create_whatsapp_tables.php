<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp da plataforma (Cloud API da Meta, uma única conta WhatsApp Business configurada pelo Superadmin):
 * modelos de mensagem sincronizados com a Meta, modelo escolhido por ação, histórico de envios (também usado na
 * cota mensal por plano), códigos de verificação, celular dos usuários e dos destinatários.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email'); // só dígitos, com DDI (E.164 sem o +)
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
        });

        Schema::table('recipients', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->boolean('whatsapp_auth')->default(false)->after('access_code'); // exige código pelo WhatsApp para abrir
        });

        Schema::table('plans', function (Blueprint $table) {
            // Envios por WhatsApp por mês: vazio = ilimitado, 0 = não incluído (padrão dos planos existentes).
            $table->unsignedInteger('max_whatsapp_month')->nullable()->default(0)->after('max_storage_mb');
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('meta_id')->nullable()->index();
            $table->string('name');
            $table->string('language', 15);
            $table->string('category', 30);
            $table->string('status', 30)->default('PENDING');
            $table->string('parameter_format', 15)->nullable();
            $table->json('components')->nullable();
            $table->json('variables')->nullable(); // criado pelo app: parâmetro numerado (body.1...) => variável ({{nome}} no editor)
            $table->string('quality', 20)->nullable();
            $table->string('rejected_reason')->nullable();
            $table->text('status_detail')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['name', 'language']);
        });

        Schema::create('whatsapp_actions', function (Blueprint $table) {
            $table->string('action', 40)->primary();
            $table->foreignId('whatsapp_template_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('active')->default(false);
            $table->json('mapping')->nullable(); // parâmetro do modelo (body.1, body.nome, button.0...) => variável da ação
            $table->json('options')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('envelope_id')->nullable()->index();
            $table->string('action', 40);
            $table->string('template_name')->nullable();
            $table->string('language', 15)->nullable();
            $table->string('to', 20);
            $table->string('wa_id', 191)->nullable(); // wa_id ou, para quem usa nome de usuário, o BSUID (user_id)
            $table->string('wamid')->nullable()->unique();
            $table->string('status', 20)->default('queued'); // queued|accepted|sent|delivered|read|failed|skipped
            $table->boolean('counts_quota')->default(false);
            $table->string('error_code', 20)->nullable();
            $table->text('error')->nullable();
            $table->string('pricing_category', 40)->nullable();
            $table->string('pricing_type', 40)->nullable(); // regular|free_customer_service|free_entry_point...
            $table->boolean('billable')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('whatsapp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 20); // phone|password|signing
            $table->string('subject_type', 20); // user|recipient
            $table->unsignedBigInteger('subject_id');
            $table->string('phone', 20);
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
        Schema::dropIfExists('whatsapp_codes');
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_actions');
        Schema::dropIfExists('whatsapp_templates');
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('max_whatsapp_month'));
        Schema::table('recipients', fn (Blueprint $table) => $table->dropColumn(['phone', 'whatsapp_auth']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['phone', 'phone_verified_at']));
    }
};
