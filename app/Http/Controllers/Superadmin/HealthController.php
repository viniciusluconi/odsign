<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EnvelopeProof;
use App\Services\Proofs\ProofManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saúde da plataforma em Configurações › Sistema (módulo Sistema): os jobs com falha da fila (reprocessar ou descartar um
 * a um; "Reprocessar todos" é a ação do sistema) e as provas dos envelopes concluídos (carimbo e selo) pendentes ou com
 * falha, com "Reemitir" pelo mesmo reprocessamento da página do envelope (ProofManager::retry).
 */
class HealthController extends Controller
{
    /** Itens por lista (os mais recentes). */
    public const LIMIT = 50;

    /** @return array{total: int, items: list<array<string, mixed>>} */
    public static function failedJobs(): array
    {
        try {
            $rows = DB::table('failed_jobs')->orderByDesc('id')->limit(self::LIMIT)->get(['id', 'uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at']);

            return [
                'total' => DB::table('failed_jobs')->count(),
                'items' => $rows->map(fn ($r) => [
                    'id' => (int) $r->id,
                    'uuid' => $r->uuid,
                    'queue' => $r->queue,
                    'job' => self::jobName($r->payload),
                    'error' => self::summary($r->exception),
                    'failed_at' => $r->failed_at ? Carbon::parse($r->failed_at)->toIso8601String() : null,
                ])->values()->all(),
            ];
        } catch (\Throwable $e) {
            report($e);

            return ['total' => 0, 'items' => []];
        }
    }

    /** @return array{total: int, items: list<array<string, mixed>>} provas com falha (primeiro) e pendentes */
    public static function proofs(): array
    {
        $q = fn () => EnvelopeProof::withoutGlobalScopes()->whereIn('status', ['failed', 'pending']);
        $rows = $q()->with('account:id,name')
            ->orderByRaw("case when status = 'failed' then 0 else 1 end")->latest('updated_at')->limit(self::LIMIT)->get();

        return [
            'total' => $q()->count(),
            'items' => $rows->map(fn (EnvelopeProof $p) => [
                'id' => $p->id,
                'kind' => $p->kind,
                'kind_label' => EnvelopeProof::KINDS[$p->kind] ?? $p->kind,
                'status' => $p->status,
                'account' => $p->account ? ['id' => $p->account->id, 'name' => $p->account->name] : null,
                'envelope' => $p->envelope_id ? substr((string) $p->envelope_id, 0, 8) : null,
                'attempts' => (int) $p->attempts,
                'error' => $p->last_error,
                'last_attempt_at' => $p->last_attempt_at?->toIso8601String(),
                'next_attempt_at' => $p->next_attempt_at?->toIso8601String(),
                'created_at' => $p->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    public function retryJob(string $uuid): RedirectResponse
    {
        $job = DB::table('failed_jobs')->where('uuid', $uuid)->first(['uuid', 'queue', 'payload']);
        abort_unless($job, 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $name = self::jobName($job->payload);
        ActivityLog::record('job_retried', null, ['job' => $name, 'queue' => $job->queue], $name);

        return back()->with('success', "{$name} voltou para a fila.");
    }

    public function forgetJob(string $uuid): RedirectResponse
    {
        $job = DB::table('failed_jobs')->where('uuid', $uuid)->first(['uuid', 'queue', 'payload']);
        abort_unless($job, 404);
        Artisan::call('queue:forget', ['id' => $uuid]);
        $name = self::jobName($job->payload);
        ActivityLog::record('job_discarded', null, ['job' => $name, 'queue' => $job->queue], $name);

        return back()->with('success', "{$name} descartado.");
    }

    /** Reemitir: volta a prova para pendente e para a fila (a emitida é preservada como está). */
    public function retryProof(int $proof, ProofManager $proofs): RedirectResponse
    {
        $p = EnvelopeProof::withoutGlobalScopes()->findOrFail($proof);
        if (! $proofs->retry($p)) {
            return back()->with('error', 'Esta prova já foi emitida e é preservada como está.');
        }
        $label = EnvelopeProof::KINDS[$p->kind] ?? $p->kind;
        ActivityLog::record('proof_reissued', $p, ['kind' => $p->kind, 'envelope' => (string) $p->envelope_id], $label.' · envelope '.substr((string) $p->envelope_id, 0, 8));

        return back()->with('success', $label.' enviado para reprocessamento.');
    }

    /** Nome curto do job (a classe), lido do payload da fila. */
    public static function jobName(?string $payload): string
    {
        $data = json_decode((string) $payload, true);

        return class_basename((string) (is_array($data) ? ($data['displayName'] ?? $data['job'] ?? 'Job') : 'Job'));
    }

    /** Primeira linha do erro, sem o caminho do arquivo e a pilha. */
    public static function summary(?string $exception): string
    {
        $line = (string) Str::of((string) $exception)->before("\n")->trim();
        $line = (string) preg_replace('/ in \/\S+:\d+$/', '', $line);

        return Str::limit($line, 240);
    }
}
