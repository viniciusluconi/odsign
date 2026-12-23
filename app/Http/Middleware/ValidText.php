<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Todo texto que chega é UTF-8 válido e sem caractere nulo: um endereço antigo, um sistema ou o nome de um arquivo do Windows
 * pode trazer os acentos em Windows-1252, e o PostgreSQL e o JSON recusariam o pedido inteiro. Vale para os campos, os nomes
 * dos arquivos e o navegador (que fica nas sessões e na trilha).
 */
class ValidText extends TransformsRequest
{
    public function handle($request, Closure $next)
    {
        if ($agent = $request->headers->get('User-Agent')) {
            $request->headers->set('User-Agent', self::text($agent));
        }
        $files = $request->files->all();
        array_walk_recursive($files, fn ($file) => $file instanceof UploadedFile ? $this->rename($file) : null);

        return parent::handle($request, $next);
    }

    protected function transform($key, $value)
    {
        return is_string($value) ? self::text($value) : $value;
    }

    protected static function text(string $value): string
    {
        return str_replace("\0", '', mb_check_encoding($value, 'UTF-8') ? $value : (string) mb_convert_encoding($value, 'UTF-8', 'Windows-1252'));
    }

    /** O nome é privado no Symfony: refazer o arquivo com outro nome perderia o erro do envio e a marca de teste. */
    protected function rename(UploadedFile $file): void
    {
        $name = self::text($file->getClientOriginalName());
        if ($name !== $file->getClientOriginalName()) {
            Closure::bind(function () use ($name) {
                $this->originalName = $name;
            }, $file, UploadedFile::class)();
        }
    }
}
