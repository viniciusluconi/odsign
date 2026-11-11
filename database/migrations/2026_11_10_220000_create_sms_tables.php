<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS da plataforma (API da Comtele, uma única conta configurada pelo Superadmin): texto de cada ação, histórico
 * de envios (também usado na cota mensal por plano e nos lembretes de cobrança), códigos de verificação, forma de
 * envio do destinatário (e-mail, WhatsApp ou SMS) e o cadastro público confirmado por código no celular.
 */
return new class extends Migration
{
    /** Cota de SMS do catálogo de lançamento (docs/estrategia-comercial.md); o plano Interno não é tocado. */
    protected const CATALOG = ['Rubrica' => 0, 'Firma' => 10, 'Firma Anual' => 10, 'Selo' => 50, 'Selo Anual' => 50, 'Chancela' => 150, 'Chancela Anual' => 150];

    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            // Envios por SMS por mês: vazio = ilimitado, 0 = não incluído (padrão dos planos existentes).
            $table->unsignedInteger('max_sms_month')->nullable()->default(0)->after('max_whatsapp_month');
        });
        foreach (self::CATALOG as $name => $quota) {
            DB::table('plans')->where('name', $name)->update(['max_sms_month' => $quota]);
        }

        Schema::table('recipients', function (Blueprint $table) {
            // Forma de envio escolhida (email|whatsapp|sms). Vazio nos registros antigos: deduzida do e-mail/celular.
            $table->string('channel', 10)->nullable()->after('phone');
            $table->boolean('sms_auth')->default(false)->after('whatsapp_auth'); // exige código por SMS para abrir
        });

        Schema::create('sms_actions', function (Blueprint $table) {
            $table->string('action', 40)->primary();
            $table->boolean('active')->default(false);
            $table->text('body')->nullable(); // texto próprio; vazio = texto padrão do catálogo (SmsActions)
            $table->json('options')->nullable();
            $table->timestamps();
        });

        Schema::create('signups', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('company')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('password')->nullable(); // hash
            $table->boolean('marketing_opt_in')->default(false);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['email', 'completed_at']);
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('envelope_id')->nullable()->index();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('signup_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('reference', 40)->nullable(); // etapa do lembrete de cobrança (before:3, overdue:1)
            $table->string('to', 20);
            $table->text('body')->nullable(); // texto enviado (códigos ficam mascarados)
            $table->unsignedTinyInteger('segments')->default(1);
            $table->string('request_id', 64)->nullable()->index(); // requestId devolvido pela Comtele no envio
            $table->string('provider_message_id', 64)->nullable()->index(); // messageId do webhook de status
            $table->string('status', 20)->default('queued'); // queued|accepted|sent|delivered|read|failed|skipped|canceled
            $table->string('provider_status', 30)->nullable();
            $table->string('status_detail')->nullable();
            $table->boolean('counts_quota')->default(false);
            $table->text('error')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['payment_id', 'action', 'reference']);
        });

        Schema::create('sms_codes', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 20); // signup|phone|password|signing
            $table->string('subject_type', 20); // signup|user|recipient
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
        Schema::dropIfExists('sms_codes');
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('signups');
        Schema::dropIfExists('sms_actions');
        Schema::table('recipients', fn (Blueprint $table) => $table->dropColumn(['channel', 'sms_auth']));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('max_sms_month'));
    }
};
