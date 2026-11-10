<?php

namespace App\Services\Storage;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/** Disco de documentos (local em dev; S3 quando a integração está ativa ou DOCUMENTS_DISK=s3). */
class DocumentStorage
{
    public function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.documents', 'local'));
    }

    public function put(string $path, string $contents): string
    {
        $this->disk()->put($path, $contents);

        return $path;
    }

    public function get(string $path): string
    {
        return (string) $this->disk()->get($path);
    }

    /** Copia o arquivo para um caminho temporário local (necessário para FPDI/qpdf). */
    public function toTemp(string $path, string $suffix = '.pdf'): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ods').$suffix;
        file_put_contents($tmp, $this->get($path));

        return $tmp;
    }

    public function delete(string $path): void
    {
        $this->disk()->delete($path);
    }
}
