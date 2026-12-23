<?php

namespace App\Services\Pdf;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Converte uploads para PDF: PDF (normalizado e com os campos e anotações na página, PdfService::prepare), imagens (TCPDF) e DOC/DOCX/ODT/RTF/TXT (Gotenberg ou, sem ele, o
 * LibreOffice instalado no servidor). O PDF e a foto são reconhecidos pelo conteúdo, e não pelo nome: "contrato.jpg" que é
 * um PDF segue como PDF. Os formatos de texto só entram com a funcionalidade docx_conversion, conferida por quem chama
 * (validação do upload, pela extensão do nome e pelo conteúdo). As mensagens de erro vão à tela, então não citam nomes
 * internos: o detalhe fica no log.
 */
class DocumentConverter
{
    /** Formatos de texto convertidos (os mesmos da tela Preparar e da central de ajuda; a API e o app aceitam doc e docx). */
    public const OFFICE = ['doc', 'docx', 'odt', 'rtf', 'txt'];

    public const IMAGES = ['jpg', 'jpeg', 'png'];

    /** Tempo máximo de uma conversão (segundos). */
    public const TIMEOUT = 120;

    /** PDF pelo LibreOffice local, sem campos (como no Gotenberg). */
    protected const LOCAL_FORMAT = 'pdf:writer_pdf_Export:{"ExportFormFields":{"type":"boolean","value":"false"}}';

    public const FAILED = 'Falha ao converter o documento para PDF. Abra o arquivo no editor de texto, salve como PDF e envie o PDF.';

    public const UNAVAILABLE = 'A conversão de DOCX para PDF está indisponível no momento. Envie o documento em PDF ou tente mais tarde.';

    public const PROTECTED = 'Este PDF está protegido por senha. Abra o arquivo no computador, use Imprimir e Salvar como PDF, e envie o arquivo novo, sem senha.';

    public function __construct(protected PdfService $pdf) {}

    /** @return string caminho temporário de um PDF pronto */
    public function toPdf(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());
        $src = $file->getRealPath();
        $image = in_array(@getimagesize($src)[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true);

        if (PdfService::isPdf($src) || ($ext === 'pdf' && ! $image)) {
            return $this->pdf->prepare($src);
        }
        if ($image || in_array($ext, self::IMAGES, true)) {
            return $this->pdf->imageToPdf($src);
        }
        if (in_array($ext, self::OFFICE, true)) {
            $converted = $this->office($src, $ext);
            try {
                // Os comentários do Word vêm junto como anotações do PDF: saem aqui, e não chegam a quem assina.
                $ready = $this->pdf->prepare($converted);
            } finally {
                if (($ready ?? null) !== $converted) {
                    @unlink($converted); // intermediário temporário
                }
            }

            return $ready;
        }

        throw new RuntimeException('Formato não suportado. Envie PDF, DOCX ou imagem.');
    }

    /**
     * Converte pelo Gotenberg (GOTENBERG_URL) ou pelo LibreOffice local. O arquivo vai sempre como "documento.<ext>":
     * o nome digitado por quem envia não chega ao conversor nem ao disco.
     */
    protected function office(string $path, string $ext): string
    {
        $name = 'documento.'.$ext;
        $url = rtrim((string) config('services.gotenberg.url'), '/');
        if ($url) {
            return $this->gotenberg($url, $path, $name);
        }
        if ($soffice = $this->soffice()) {
            return $this->libreOffice($soffice, $path, $name);
        }

        Log::warning('Conversão de documento para PDF sem GOTENBERG_URL e sem LibreOffice no servidor.');

        throw new RuntimeException(self::UNAVAILABLE);
    }

    protected function gotenberg(string $url, string $path, string $name): string
    {
        $stream = fopen($path, 'r');
        try {
            // Sem campos no PDF: o que foi preenchido no Word sai no meio do texto, como lá, e não numa caixa por cima dele.
            $res = Http::timeout(self::TIMEOUT)->attach('files', $stream, $name)->post($url.'/forms/libreoffice/convert', ['exportFormFields' => 'false']);
        } catch (ConnectionException $e) {
            Log::warning('Conversão de documento: Gotenberg fora do ar.', ['error' => $e->getMessage()]);

            throw new RuntimeException(self::UNAVAILABLE);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if (! $res->successful() || ! str_starts_with($res->body(), '%PDF')) {
            Log::warning('Conversão de documento recusada pelo Gotenberg.', ['status' => $res->status()]);

            throw new RuntimeException(self::FAILED);
        }
        $out = $this->pdf->tempFile('odc');
        file_put_contents($out, $res->body());

        return $out;
    }

    /**
     * LibreOffice local, numa pasta temporária própria (com o perfil e os temporários dele dentro: duas conversões ao mesmo tempo com o
     * perfil padrão falham), apagada no fim, com a cópia do documento.
     */
    protected function libreOffice(string $soffice, string $path, string $name): string
    {
        $dir = sys_get_temp_dir().'/odc'.Str::random(16);
        File::ensureDirectoryExists($dir);
        // O arquivo pode citar imagens e estilos de outros endereços: o conversor não busca nenhum (proxy numa porta fechada).
        $env = ['HOME' => $dir, 'TMPDIR' => $dir, 'http_proxy' => 'http://127.0.0.1:9', 'https_proxy' => 'http://127.0.0.1:9', 'no_proxy' => ''];
        try {
            copy($path, $dir.'/'.$name);
            // Perfil já criado numa conversão anterior (storage/app/libreoffice): copiado para a pasta desta conversão,
            // evita o LibreOffice criar o perfil e reiniciar (código 81) a cada documento.
            $template = storage_path('app/libreoffice/perfil');
            if (is_dir($template)) {
                File::copyDirectory($template, $dir.'/perfil');
            }
            try {
                $command = [
                    $soffice, '-env:UserInstallation=file://'.$dir.'/perfil', '--headless', '--convert-to', self::LOCAL_FORMAT, '--outdir', $dir, $dir.'/'.$name,
                ];
                $result = Process::timeout(self::TIMEOUT)->path($dir)->env($env)->run($command);
                // Com o perfil novo, o LibreOffice só cria o perfil e sai com 81 (pedido de reinício), sem converter.
                if ($result->exitCode() === 81) {
                    $result = Process::timeout(self::TIMEOUT)->path($dir)->env($env)->run($command);
                }
                $ok = $result->successful();
                if ($ok && ! is_dir($template) && is_dir($dir.'/perfil')) {
                    File::copyDirectory($dir.'/perfil', $template);
                }
            } catch (\Throwable $e) {
                Log::warning('Conversão de documento: LibreOffice não terminou.', ['error' => $e->getMessage()]);
                $ok = false;
            }
            $pdf = $dir.'/'.pathinfo($name, PATHINFO_FILENAME).'.pdf';
            if (! $ok || ! is_file($pdf) || ! str_starts_with((string) file_get_contents($pdf, false, null, 0, 4), '%PDF')) {
                Log::warning('Conversão de documento recusada pelo LibreOffice.');

                throw new RuntimeException(self::FAILED);
            }
            $out = $this->pdf->tempFile('odc');
            File::copy($pdf, $out);

            return $out;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * Caminho do LibreOffice (null = não há): LIBREOFFICE_BINARY com caminho absoluto (na hospedagem compartilhada, o
     * da pasta do usuário, docs/hostinger.md) ou o soffice do PATH.
     */
    protected function soffice(): ?string
    {
        $bin = trim((string) config('services.libreoffice.binary')) ?: 'soffice';
        if (str_contains($bin, '/')) {
            return is_file($bin) && is_executable($bin) ? $bin : null;
        }

        return (new ExecutableFinder)->find($bin);
    }
}
