<?php

namespace App\Services\Identity;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

/**
 * OCR local com o Tesseract (pacotes tesseract-ocr e tesseract-ocr-por da imagem do app, docker/php/Dockerfile):
 * a foto do documento nunca sai do servidor. Usado só na selfie com documento, como extra (o tipo lido vai para a
 * trilha; sem leitura, a selfie vale do mesmo jeito). O documento pessoal (frente e verso) não passa por ele desde
 * 16/11/2026: o texto não é lido, só a luz, a forma de documento e a nitidez (ImageAnalyzer, desde 02/12/2026).
 */
class TesseractOcr
{
    public function binary(): string
    {
        return (string) config('services.tesseract.binary', 'tesseract');
    }

    /** Tesseract instalado com o português (resultado guardado por 10 minutos). */
    public function available(): bool
    {
        return Cache::remember('identity.tesseract.available', 600, function () {
            try {
                $result = Process::timeout(15)->run([$this->binary(), '--list-langs']);
            } catch (\Throwable) {
                return false;
            }

            return $result->successful() && preg_match('/^por\s*$/m', $result->output().$result->errorOutput()) === 1;
        });
    }

    /**
     * Texto reconhecido na imagem local (PNG ou JPEG); vazio quando o OCR falha. psm 11 = texto esparso (rótulos
     * espalhados pelo documento, como nos de identificação).
     */
    public function read(string $path, int $psm = 11): string
    {
        try {
            $result = Process::timeout(40)->env(['OMP_THREAD_LIMIT' => '1'])
                ->run([$this->binary(), $path, 'stdout', '-l', 'por', '--oem', '1', '--psm', (string) $psm]);
        } catch (\Throwable) {
            return '';
        }

        return $result->successful() ? $result->output() : '';
    }
}
