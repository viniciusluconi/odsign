<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

class ScanUploads
{
    public function handle(Request $request, Closure $next): Response
    {
        $socket = config('services.clamav.socket');
        if ($socket) {
            foreach (Arr::flatten($request->allFiles()) as $file) {
                if ($file instanceof UploadedFile && $file->isValid()) {
                    $stream = @fopen($file->getPathname(), 'rb');
                    $this->scan($socket, $stream);
                }
            }
            // A assinatura e a rubrica desenhadas chegam em base64, inclusive pelo aplicativo móvel.
            foreach (['signature', 'initials_image'] as $key) {
                $value = $request->input($key);
                if (is_string($value) && $value !== '') {
                    $bytes = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $value), true);
                    if ($bytes !== false && $bytes !== '') {
                        $stream = fopen('php://temp', 'w+b');
                        try {
                            abort_unless(fwrite($stream, $bytes) === strlen($bytes) && rewind($stream), 503);
                        } catch (\Throwable $e) {
                            fclose($stream);
                            throw $e;
                        }
                        $this->scan($socket, $stream);
                    }
                }
            }
        }

        return $next($request);
    }

    /** Envia blocos INSTREAM ao daemon local. Só uma resposta completa e limpa libera o arquivo. */
    private function scan(string $socket, mixed $stream): void
    {
        $unavailable = 'A verificação de segurança está indisponível. Tente enviar o arquivo novamente.';
        abort_unless(is_resource($stream), 503, $unavailable);
        $client = null;
        try {
            $client = @stream_socket_client('unix://'.$socket, $errno, $error, 3);
            abort_unless($client, 503, $unavailable);
            stream_set_timeout($client, 35);
            $write = static function (string $data) use ($client, $unavailable): void {
                while ($data !== '') {
                    $sent = @fwrite($client, $data);
                    abort_unless($sent > 0, 503, $unavailable);
                    $data = substr($data, $sent);
                }
            };
            $write("zINSTREAM\0");
            while (! feof($stream)) {
                $chunk = fread($stream, 65536);
                abort_if($chunk === false, 503, $unavailable);
                if ($chunk !== '') {
                    $write(pack('N', strlen($chunk)).$chunk);
                }
            }
            $write(pack('N', 0));
            $reply = stream_get_contents($client, 4096);
            abort_if(is_string($reply) && str_ends_with($reply, " FOUND\0"), 422, 'O arquivo foi recusado pela verificação de segurança.');
            abort_unless($reply === "stream: OK\0", 503, $unavailable);
        } finally {
            fclose($stream);
            if (is_resource($client)) {
                fclose($client);
            }
        }
    }
}
