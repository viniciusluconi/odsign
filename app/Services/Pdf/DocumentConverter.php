<?php

namespace App\Services\Pdf;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Converte uploads para PDF: PDF (normalizado), imagens (TCPDF) e DOC/DOCX/ODT/RTF/TXT (Gotenberg/LibreOffice).
 */
class DocumentConverter
{
    public const OFFICE = ['doc', 'docx', 'odt', 'rtf', 'txt', 'xls', 'xlsx', 'ppt', 'pptx'];

    public const IMAGES = ['jpg', 'jpeg', 'png'];

    public function __construct(protected PdfService $pdf) {}

    /** @return string caminho temporário de um PDF pronto */
    public function toPdf(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $src = $file->getRealPath();

        if ($ext === 'pdf') {
            return $this->pdf->normalize($src);
        }
        if (in_array($ext, self::IMAGES, true)) {
            return $this->pdf->imageToPdf($src);
        }
        if (in_array($ext, self::OFFICE, true)) {
            $converted = $this->office($src, $file->getClientOriginalName());
            $normalized = $this->pdf->normalize($converted);
            if ($normalized !== $converted) {
                @unlink($converted); // intermediário temporário
            }

            return $normalized;
        }

        throw new RuntimeException('Formato não suportado. Envie PDF, DOCX ou imagem.');
    }

    protected function office(string $path, string $name): string
    {
        $url = rtrim((string) config('services.gotenberg.url'), '/');
        if ($url) {
            $res = Http::timeout(120)
                ->attach('files', fopen($path, 'r'), $name)
                ->post($url.'/forms/libreoffice/convert');
            if (! $res->successful()) {
                throw new RuntimeException('Falha ao converter o documento (Gotenberg '.$res->status().').');
            }
            $out = $this->pdf->tempFile('odc');
            file_put_contents($out, $res->body());

            return $out;
        }

        // Alternativa: LibreOffice instalado localmente.
        $soffice = trim((string) @shell_exec('command -v soffice 2>/dev/null'));
        if ($soffice) {
            $dir = sys_get_temp_dir().'/odc'.uniqid();
            @mkdir($dir);
            $copy = $dir.'/'.basename($name);
            copy($path, $copy);
            shell_exec(escapeshellcmd($soffice).' --headless --convert-to pdf --outdir '.escapeshellarg($dir).' '.escapeshellarg($copy).' 2>&1');
            $pdf = $dir.'/'.pathinfo($copy, PATHINFO_FILENAME).'.pdf';
            if (is_file($pdf)) {
                return $pdf;
            }
        }

        throw new RuntimeException('Conversão de DOCX indisponível: configure GOTENBERG_URL.');
    }
}
