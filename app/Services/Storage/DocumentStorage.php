<?php

namespace App\Services\Storage;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Disco de documentos (local em dev; S3 quando a integração está ativa ou DOCUMENTS_DISK=s3).
 * Os discos usam `throw => false` (falha vira false/null em silêncio); aqui toda falha de gravação ou leitura
 * vira DocumentStorageException, para nunca registrar no banco um caminho que não foi gravado nem servir um PDF vazio.
 */
class DocumentStorage
{
    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    public function diskName(): string
    {
        return (string) config('filesystems.documents', 'local');
    }

    public function put(string $path, string $contents): string
    {
        try {
            $ok = $this->disk()->put($path, $contents);
        } catch (\Throwable $e) {
            $this->fail('gravar', $path, $e);
        }
        if (! $ok) {
            $this->fail('gravar', $path);
        }

        return $path;
    }

    public function get(string $path): string
    {
        try {
            $contents = $this->disk()->get($path);
        } catch (\Throwable $e) {
            $this->fail('ler', $path, $e);
        }
        if ($contents === null) {
            $this->fail('ler', $path);
        }

        return (string) $contents;
    }

    /**
     * O arquivo existe? `exists` do S3 lança exceção mesmo com `throw => false` (credencial errada, bucket inexistente,
     * sem conexão): aqui a falha conta como "ausente" e fica no log, para a tela que pergunta não cair com erro 500.
     */
    public function exists(string $path): bool
    {
        try {
            return $this->disk()->exists($path);
        } catch (\Throwable $e) {
            Log::warning('Armazenamento de documentos: falha ao consultar arquivo.', ['disk' => $this->diskName(), 'path' => $path, 'reason' => StorageError::describe($e)]);

            return false;
        }
    }

    /** Copia o arquivo para um caminho temporário local (necessário para FPDI/qpdf). Quem chama apaga o arquivo depois do uso. */
    public function toTemp(string $path, string $suffix = '.pdf'): string
    {
        $contents = $this->get($path);
        $base = tempnam(sys_get_temp_dir(), 'ods');
        $tmp = $base.$suffix;
        // tempnam() cria o arquivo sem sufixo: renomeia para não deixar um arquivo vazio para trás.
        rename($base, $tmp);
        file_put_contents($tmp, $contents);

        return $tmp;
    }

    /** Apaga o arquivo. Falha não interrompe quem chama (arquivo órfão é preferível a registro sem arquivo); fica no log. */
    public function delete(string $path): bool
    {
        try {
            $ok = $this->disk()->delete($path);
        } catch (\Throwable $e) {
            $ok = false;
            $error = $e;
        }
        if (! $ok) {
            Log::warning('Armazenamento de documentos: falha ao apagar arquivo.', ['disk' => $this->diskName(), 'path' => $path, 'reason' => isset($error) ? StorageError::describe($error) : null]);
        }

        return (bool) $ok;
    }

    protected function fail(string $action, string $path, ?\Throwable $e = null): never
    {
        Log::error("Armazenamento de documentos: falha ao {$action} arquivo.", [
            'disk' => $this->diskName(),
            'path' => $path,
            'reason' => $e ? StorageError::describe($e) : ($action === 'ler' ? 'arquivo ausente ou ilegível' : 'gravação recusada pelo disco'),
        ]);

        throw new DocumentStorageException($action === 'ler'
            ? 'Não foi possível ler o documento no armazenamento. Tente novamente em instantes; se persistir, avise o administrador.'
            : 'Não foi possível gravar o documento no armazenamento. Tente novamente em instantes; se persistir, avise o administrador.');
    }
}
