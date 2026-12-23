<?php

namespace App\Jobs;

use App\Services\Storage\DocumentStorage;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use InvalidArgumentException;
use RuntimeException;

/**
 * Apaga do armazenamento a pasta do que já saiu do banco (App\Services\Erasure): sem o registro, ninguém mais acharia estes
 * arquivos. Com o armazenamento fora do ar, a fila tenta de novo por cerca de dois dias; sem sucesso, fica entre os jobs com
 * falha, com o aviso no sino da equipe (PlatformAlerts::failedJobs), e pode ser refeito no Painel.
 */
class DeleteStoredFiles implements ShouldQueue
{
    use Queueable;

    public int $tries = 7;

    public array $backoff = [60, 600, 3600, 21600, 43200, 86400];

    public int $timeout = 120;

    /** @param  string  $directory  envelopes/{conta}, envelopes/{conta}/{envelope} ou users/{usuário} */
    public function __construct(public string $directory)
    {
        // Um caminho incompleto ("users/") apagaria os arquivos de todo mundo.
        if (! preg_match('#^(envelopes/\d+(/[0-9a-f-]{36})?|users/\d+)$#', $directory)) {
            throw new InvalidArgumentException("Pasta inesperada: {$directory}");
        }
        $this->onQueue(Queues::SLOW);
    }

    public function handle(DocumentStorage $storage): void
    {
        // O disco não lança a falha (throw => false): sem conferir a resposta, ela passaria por sucesso.
        if (! $storage->disk()->deleteDirectory($this->directory)) {
            throw new RuntimeException("O armazenamento não apagou a pasta {$this->directory}.");
        }
    }
}
