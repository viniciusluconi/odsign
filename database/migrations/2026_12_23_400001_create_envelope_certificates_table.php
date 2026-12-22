<?php

use App\Services\Storage\DocumentStorage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SHA-256 de cada comprovante de conclusão entregue, para a verificação pública reconhecer também o que não tem o selo. Os dos
 * envelopes já concluídos entram agora: os arquivos são só lidos, nada é gerado de novo.
 */
return new class extends Migration
{
    /** Ler os arquivos do armazenamento não pode segurar a tabela de envelopes. */
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('envelope_certificates')) {
            Schema::create('envelope_certificates', function (Blueprint $table) {
                $table->string('sha256', 64)->primary();
                $table->foreignUuid('envelope_id')->index()->constrained()->cascadeOnDelete();
                $table->timestamp('created_at')->useCurrent();
            });
        }
        DB::table('envelopes')->where('status', 'completed')->whereNotNull('certificate_path')->select('id', 'certificate_path')->orderBy('id')->chunk(100, function ($envelopes) {
            foreach ($envelopes as $envelope) {
                $seal = json_decode((string) DB::table('envelope_proofs')->where('envelope_id', $envelope->id)->where('kind', 'seal')->value('meta'), true);
                foreach (array_unique(array_filter([$envelope->certificate_path, $seal['unsealed_path'] ?? null])) as $path) {
                    try {
                        $sha256 = hash('sha256', app(DocumentStorage::class)->get($path));
                    } catch (Throwable) {
                        continue; // arquivo que o armazenamento não lê: a falha já foi para o log
                    }
                    DB::table('envelope_certificates')->insertOrIgnore(['sha256' => $sha256, 'envelope_id' => $envelope->id]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('envelope_certificates');
    }
};
