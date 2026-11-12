<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat do WhatsApp: contato com o nome completo e arquivos.
 *
 * - whatsapp_conversations.contact_name/contact_source: nome do contato, salvo pela equipe (manual) ou o do cadastro
 *   público não concluído (signup) ou do signatário (recipient) com o mesmo número; o usuário da plataforma vem do
 *   cadastro (user_id). O "name" continua sendo o nome do perfil do WhatsApp.
 * - whatsapp_messages.media/whatsapp_replies.media: arquivo enviado pela equipe ou recebido (tipo, formato, nome, id na
 *   Meta e o caminho da cópia cifrada).
 *
 * Só acréscimos. As conversas existentes ganham o nome do cadastro com o mesmo número, e as que foram ligadas a quem
 * enviou um convite (o user_id dos avisos de envelope é o remetente) voltam a ficar sem cadastro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->string('contact_name', 120)->nullable()->after('name');
            $table->string('contact_source', 20)->nullable()->after('contact_name'); // manual | signup | recipient
        });
        Schema::table('whatsapp_messages', fn (Blueprint $table) => $table->json('media')->nullable()->after('body'));
        Schema::table('whatsapp_replies', fn (Blueprint $table) => $table->json('media')->nullable()->after('text'));

        $this->backfill();
    }

    protected function backfill(): void
    {
        foreach (DB::table('whatsapp_conversations')->orderBy('id')->get(['id', 'wa_id', 'user_id', 'verified_user_id']) as $c) {
            $numbers = Phone::fromWhatsapp($c->wa_id);
            if (! $numbers) {
                continue;
            }
            // Ligada pelo aviso de envelope a quem enviou o documento (outro número): sem cadastro.
            if ($c->user_id && (int) $c->user_id !== (int) $c->verified_user_id
                && ! in_array((string) DB::table('users')->where('id', $c->user_id)->value('phone'), $numbers, true)
                && DB::table('whatsapp_messages')->where('conversation_id', $c->id)->whereNotNull('recipient_id')->where('user_id', $c->user_id)->exists()) {
                DB::table('whatsapp_conversations')->where('id', $c->id)->update(['user_id' => null, 'account_id' => null]);
            }
            $signup = DB::table('signups')->whereIn('phone', $numbers)->whereNull('user_id')->orderByDesc('id')->first(['first_name', 'last_name']);
            $name = $signup ? trim($signup->first_name.' '.$signup->last_name) : '';
            $source = 'signup';
            if ($name === '') {
                $name = trim((string) DB::table('recipients')->whereIn('phone', $numbers)->orderByDesc('id')->value('name'));
                $source = 'recipient';
            }
            if ($name !== '') {
                DB::table('whatsapp_conversations')->where('id', $c->id)->update(['contact_name' => mb_substr($name, 0, 120), 'contact_source' => $source]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('whatsapp_replies', fn (Blueprint $table) => $table->dropColumn('media'));
        Schema::table('whatsapp_messages', fn (Blueprint $table) => $table->dropColumn('media'));
        Schema::table('whatsapp_conversations', fn (Blueprint $table) => $table->dropColumn(['contact_name', 'contact_source']));
    }
};
