<?php

namespace App\Services\Ai;

use App\Jobs\ReadUploadedDocuments;
use App\Models\ActivityLog;
use App\Models\AiReading;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\Storage\DocumentStorage;
use App\Support\Hosting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Preencher com IA nos apps do celular (24/12/2026, docs/integracoes/anthropic.md): lá, o envelope em montagem fica no aparelho,
 * e o servidor só o conhece no envio. O app manda os documentos só para a leitura, com a resposta da pessoa à pergunta, e consulta
 * o resultado, como Preparar faz com o rascunho.
 *
 * Nada fica: os documentos são cifrados, saem assim que a IA lê (ou desiste), e as sugestões, cifradas no cache, saem quando o app
 * as recebe e, se ele não voltar, em minutos. As regras, o limite do mês e o registro do uso são os de AiReadings.
 */
class UploadedReadings
{
    /** Minutos que a leitura espera o app: o dobro do tempo em que a tela dele desiste, com folga para uma volta ao app. */
    public const MINUTES = 15;

    /** Dentro da pasta da conta: excluir a conta apaga também o que estiver aqui. */
    protected const FOLDER = 'leituras-ia';

    /** Hora do dia (UTC) em que a limpeza vê todas as contas: 3h de Brasília. */
    protected const SWEEP_HOUR = 6;

    public function __construct(protected AiReadings $ai, protected EnvelopeService $envelopes, protected DocumentStorage $storage) {}

    /**
     * Recebe os documentos e põe a leitura na fila.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array<string, mixed> a leitura como vai para o app (present)
     */
    public function start(User $user, array $files): array
    {
        $this->ai->assertAvailable($user);
        // Antes de contar a leitura: o arquivo que não se lê é erro do arquivo.
        $documents = array_map(fn (UploadedFile $file) => $this->envelopes->readPdf($file)['pdf'], array_values($files));

        $reading = AiReading::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'status' => 'pending', 'model' => AiReadings::model()]);
        $paths = [];
        try {
            foreach ($documents as $pdf) {
                $path = "envelopes/{$user->account_id}/".self::FOLDER."/{$reading->id}-".Str::random(20);
                $paths[] = $path;
                $this->storage->put($path, Crypt::encryptString($pdf));
            }
        } catch (\Throwable $e) {
            $this->erase($paths);
            $reading->update(['status' => 'failed', 'error' => 'O documento não pôde ser guardado para a leitura.']);

            throw $e;
        }
        $this->remember($reading, ['status' => 'reading', 'started_at' => now()->toIso8601String(), 'paths' => $paths]);
        ActivityLog::record('ai_requested', $user->account, [], 'Leitura dos destinatários pela IA, no app do celular');

        $job = new ReadUploadedDocuments($reading->id);
        Hosting::shared() ? dispatch($job)->afterResponse() : dispatch($job);

        return $this->present($reading);
    }

    /**
     * A leitura no formato do app. Sem resposta além do tempo, vira falha, como em AiReadings::present; a que venceu ou foi
     * cancelada também, e a tela segue no preenchimento manual.
     *
     * @return array<string, mixed>
     */
    public function present(AiReading $reading): array
    {
        $x = $this->state($reading);
        $stale = ($x['status'] ?? null) === 'reading' && now()->diffInMinutes($x['started_at'], true) >= (int) config('ai.stale_minutes', 5);
        if ($stale) {
            AiReading::whereKey($reading->id)->where('status', 'pending')->update(['status' => 'failed', 'error' => 'Sem resposta da fila no tempo esperado.']);
            $this->forget($reading);
        }

        return ['id' => $reading->id] + AiReadings::shape($stale || ! $x ? ['status' => 'failed', 'error' => RecipientExtractor::GENERIC_ERROR] : $x);
    }

    /** O app recebeu as sugestões ou a pessoa escolheu preencher manualmente: nada da leitura fica. */
    public function forget(AiReading $reading): void
    {
        $this->erase($this->state($reading)['paths'] ?? []);
        Cache::forget($this->key($reading));
    }

    /**
     * Os documentos da leitura, que saem do armazenamento aqui: a IA os lê uma vez só. Nulo: cancelada ou vencida.
     *
     * @return list<string>|null
     */
    public function take(AiReading $reading): ?array
    {
        $x = $this->state($reading);
        $paths = $x['paths'] ?? [];
        if (! $paths) {
            return null;
        }
        try {
            return array_map(fn (string $path) => Crypt::decryptString($this->storage->get($path)), $paths);
        } finally {
            $this->erase($paths);
            $this->remember($reading, ['paths' => []] + $x);
        }
    }

    /** Guarda o resultado para o app buscar, se ele ainda espera por esta leitura. */
    public function store(AiReading $reading, array $result): void
    {
        if ($this->state($reading)) {
            $this->remember($reading, $result);
        }
    }

    /**
     * O que uma fila parada deixou para trás (system:prune, de hora em hora): as contas com leituras recentes e, uma vez por dia, todas,
     * porque o agendador ou o armazenamento também podem ter ficado dias parados. Devolve quantos arquivos saíram.
     */
    public function prune(): int
    {
        $erased = 0;
        $old = AiReading::whereNull('envelope_id')->where('created_at', '<=', now()->subHour())
            ->when(now()->hour !== self::SWEEP_HOUR, fn ($q) => $q->where('created_at', '>=', now()->subDays(2)));
        foreach ($old->distinct()->pluck('account_id') as $account) {
            $folder = "envelopes/{$account}/".self::FOLDER;
            foreach (rescue(fn () => $this->storage->disk()->files($folder), [], false) as $path) {
                if ($this->storage->disk()->lastModified($path) < now()->subHour()->getTimestamp()) {
                    $erased += (int) $this->storage->delete($path);
                }
            }
        }

        return $erased;
    }

    /** @param list<string> $paths */
    protected function erase(array $paths): void
    {
        foreach ($paths as $path) {
            if ($this->storage->exists($path)) {
                $this->storage->delete($path);
            }
        }
    }

    /** @return array<string, mixed>|null */
    protected function state(AiReading $reading): ?array
    {
        $value = Cache::get($this->key($reading));

        return is_string($value) ? json_decode(Crypt::decryptString($value), true) : null;
    }

    /** @param array<string, mixed> $state */
    protected function remember(AiReading $reading, array $state): void
    {
        Cache::put($this->key($reading), Crypt::encryptString((string) json_encode($state)), now()->addMinutes(self::MINUTES));
    }

    protected function key(AiReading $reading): string
    {
        return 'ai-upload:'.$reading->id;
    }
}
