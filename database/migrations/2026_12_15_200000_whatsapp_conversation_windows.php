<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Texto comum também na Cloud API com a conversa aberta (15/12/2026):
 * - whatsapp_windows: de cada número que escreveu ao WhatsApp da plataforma, só a hora da última mensagem, com o número
 *   cifrado num hash (HMAC com a APP_KEY), nunca o conteúdo; apagado 24 h depois (model:prune de hora em hora);
 * - o texto editado de cada ação passa de options.qr_text para options.text (o mesmo texto vale nos dois métodos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_windows', function (Blueprint $table) {
            $table->char('key', 64)->primary();
            $table->timestamp('last_at')->index();
        });
        $this->moveOption('qr_text', 'text');
    }

    public function down(): void
    {
        $this->moveOption('text', 'qr_text');
        Schema::dropIfExists('whatsapp_windows');
    }

    protected function moveOption(string $from, string $to): void
    {
        foreach (DB::table('whatsapp_actions')->whereNotNull('options')->get(['action', 'options']) as $row) {
            $options = json_decode((string) $row->options, true);
            if (! is_array($options) || ! array_key_exists($from, $options)) {
                continue;
            }
            $options[$to] = $options[$from];
            unset($options[$from]);
            DB::table('whatsapp_actions')->where('action', $row->action)->update(['options' => json_encode($options, JSON_UNESCAPED_UNICODE)]);
        }
    }
};
