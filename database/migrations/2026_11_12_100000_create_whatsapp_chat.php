<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat do WhatsApp (Superadmin › WhatsApp › Chat): uma conversa por número de quem fala com a plataforma, com quem
 * atende (IA ou equipe), a identidade confirmada no chat e a janela de 24 h. As mensagens continuam em
 * whatsapp_messages (enviadas, agora com o texto e quem escreveu) e whatsapp_replies (recebidas), ligadas à conversa.
 * Só acréscimos; as mensagens que já existiam ganham a conversa do número.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('wa_id', 20)->unique(); // número no formato da Cloud API (Phone::whatsapp)
            $table->string('phone', 20)->nullable(); // como o app guarda (com o 9)
            $table->string('name', 120)->nullable(); // nome do perfil do WhatsApp ou do cadastro
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // cadastro com o mesmo celular (não confirma identidade)
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone_number_id', 40)->nullable(); // número da plataforma que recebeu a última mensagem
            $table->string('mode', 10)->default('ai'); // ai (IA ou respostas automáticas) | human (equipe)
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handoff_reason', 500)->nullable();
            $table->foreignId('verified_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->string('last_preview', 160)->nullable();
            $table->string('last_direction', 3)->nullable(); // in | out
            $table->unsignedSmallInteger('unread')->default(0);
            $table->unsignedBigInteger('answered_reply_id')->nullable(); // última mensagem recebida que a IA já considerou
            $table->timestamps();
            $table->index(['mode', 'assigned_to']);
        });

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->foreignId('conversation_id')->nullable()->after('envelope_id')->constrained('whatsapp_conversations')->nullOnDelete();
            $table->text('body')->nullable()->after('language');
            $table->foreignId('sender_id')->nullable()->after('conversation_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('whatsapp_replies', function (Blueprint $table) {
            $table->foreignId('conversation_id')->nullable()->after('journey_send_id')->constrained('whatsapp_conversations')->nullOnDelete();
        });

        $this->backfill();
    }

    /** Conversa de cada número que já recebeu ou mandou mensagem (o histórico da antiga aba Mensagens). */
    protected function backfill(): void
    {
        $rows = DB::table('whatsapp_messages')->select('id', 'to', 'user_id', 'account_id', 'created_at')->orderBy('id')->get()
            ->map(fn ($m) => ['table' => 'whatsapp_messages', 'id' => $m->id, 'number' => (string) $m->to, 'phone' => (string) $m->to, 'user_id' => $m->user_id, 'account_id' => $m->account_id, 'at' => $m->created_at, 'in' => false])
            ->concat(DB::table('whatsapp_replies')->select('id', 'from', 'user_id', 'phone_number_id', 'created_at')->orderBy('id')->get()
                ->map(fn ($r) => ['table' => 'whatsapp_replies', 'id' => $r->id, 'number' => (string) $r->from, 'phone' => Phone::fromWaId($r->from), 'user_id' => $r->user_id, 'account_id' => null, 'at' => $r->created_at, 'in' => true, 'phone_number_id' => $r->phone_number_id]))
            ->sortBy('at');

        $ids = [];
        foreach ($rows as $row) {
            $key = Phone::whatsapp($row['number']);
            if ($key === '') {
                continue;
            }
            if (! isset($ids[$key])) {
                $ids[$key] = DB::table('whatsapp_conversations')->insertGetId(['wa_id' => mb_substr($key, 0, 20), 'phone' => mb_substr($row['phone'], 0, 20), 'mode' => 'ai', 'created_at' => $row['at'] ?? now(), 'updated_at' => now()]);
            }
            DB::table($row['table'])->where('id', $row['id'])->update(['conversation_id' => $ids[$key]]);
            $update = array_filter(['last_message_at' => $row['at'], 'last_direction' => $row['in'] ? 'in' : 'out'] + ($row['in'] ? ['last_inbound_at' => $row['at'], 'phone_number_id' => $row['phone_number_id'] ?? null] : []));
            DB::table('whatsapp_conversations')->where('id', $ids[$key])->update($update);
            if ($row['user_id']) {
                DB::table('whatsapp_conversations')->where('id', $ids[$key])->whereNull('user_id')->update(['user_id' => $row['user_id'], 'account_id' => $row['account_id'] ?? DB::table('users')->where('id', $row['user_id'])->value('account_id')]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('whatsapp_replies', fn (Blueprint $table) => $table->dropConstrainedForeignId('conversation_id'));
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sender_id');
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropColumn('body');
        });
        Schema::dropIfExists('whatsapp_conversations');
    }
};
