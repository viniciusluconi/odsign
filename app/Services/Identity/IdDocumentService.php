<?php

namespace App\Services\Identity;

use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Services\AuditLogger;
use App\Services\Storage\DocumentStorage;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Autenticação por documento pessoal: recebe a foto da frente ou do verso tirada pela câmera do navegador (sem
 * galeria nem aplicativo de câmera: a página só envia quadros do vídeo ao vivo, recortados pela moldura), confere a
 * qualidade, reconhece o documento pelo texto impresso (OCR local, IdDocumentClassifier) e guarda só as fotos aceitas,
 * cifradas. Não verifica a identidade da pessoa: confirma que há um documento de identificação na imagem, do lado
 * pedido.
 */
class IdDocumentService
{
    /** Tentativas por signatário e hora (aceitas ou recusadas). */
    public const MAX_ATTEMPTS = 30;

    /** Largura máxima guardada (o recorte do navegador já vem perto disso). */
    public const MAX_WIDTH = 1600;

    /** Largura usada no OCR (texto pequeno dos documentos precisa de ~10 px por letra). */
    public const OCR_WIDTH = 1800;

    /** Nitidez mínima (variância do laplaciano na versão reduzida); abaixo disso a foto está tremida ou fora de foco. */
    public const SHARPNESS_MIN = 40;

    public function __construct(
        protected ImageAnalyzer $analyzer,
        protected TesseractOcr $ocr,
        protected IdDocumentClassifier $classifier,
        protected DocumentStorage $storage,
        protected AuditLogger $audit,
    ) {}

    /** O reconhecimento de documentos está instalado (Tesseract com português). */
    public function available(): bool
    {
        return $this->ocr->available();
    }

    /**
     * Confere e, se for um documento, guarda a foto do lado informado (substitui a anterior do mesmo lado).
     *
     * @param  array<string, mixed>  $client  dados da captura informados pelo navegador (câmera, resolução, medidas)
     * @return array{accepted: bool, side: string, message: string, reason?: string, recognized?: string, captured_at?: string}
     */
    public function capture(Recipient $r, string $side, string $type, UploadedFile $file, array $client = []): array
    {
        $key = "identity-capture:{$r->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return $this->reject($r, $side, 'Muitas tentativas seguidas. Tente de novo em '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' min.', 'rate_limit', log: false);
        }
        RateLimiter::hit($key, 3600);
        if (! $this->available()) {
            return ['accepted' => false, 'side' => $side, 'message' => 'A verificação de documentos está indisponível no momento. Tente de novo mais tarde.', 'reason' => 'unavailable'];
        }

        $raw = (string) @file_get_contents($file->getRealPath());
        $img = $raw !== '' ? @imagecreatefromstring($raw) : false;
        if (! $img instanceof GdImage) {
            return $this->reject($r, $side, 'Não conseguimos ler a foto. Tente de novo.', 'unreadable');
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if (min($w, $h) < 300) {
            return $this->reject($r, $side, 'A foto ficou pequena. Aproxime o documento da câmera.', 'small');
        }
        if ($w / $h < 1.2 || $w / $h > 2.2) {
            return $this->reject($r, $side, 'Fotografe o documento deitado, encaixado na moldura.', 'ratio');
        }
        if ($w > self::MAX_WIDTH) {
            $img = imagescale($img, self::MAX_WIDTH, -1, IMG_BICUBIC) ?: $img;
            [$w, $h] = [imagesx($img), imagesy($img)];
        }

        $quality = $this->analyzer->analyze($img);
        $problem = match (true) {
            $quality['brightness'] < 45 => ['A foto ficou escura. Procure um lugar mais iluminado.', 'dark'],
            // Documentos de fundo claro (CIN, verso da CNH) passam de 230 de média: o reflexo é medido pelos pixels estourados.
            $quality['brightness'] > 248 || $quality['glare'] > 0.12 => ['Há reflexo ou luz demais na foto. Incline um pouco o documento.', 'glare'],
            $quality['contrast'] < 12 || $quality['density'] < 0.01 => ['Não encontramos um documento na foto. Encaixe o documento inteiro na moldura.', 'blank'],
            $quality['sharpness'] < self::SHARPNESS_MIN => ['A foto ficou tremida ou fora de foco. Segure firme e tente de novo.', 'blur'],
            default => null,
        };
        if ($problem) {
            return $this->reject($r, $side, $problem[0], $problem[1], $quality);
        }

        $verdict = $this->recognize($img);
        $summary = ['score' => $verdict['score'], 'side' => $verdict['side'], 'type' => $verdict['type'], 'mrz' => $verdict['mrz']];
        if (! $verdict['document']) {
            return $this->reject($r, $side, 'Não reconhecemos um documento pessoal nesta foto. Use o documento original, fora do plástico, inteiro na moldura e com boa luz.', 'not_document', $quality + ['ocr' => $summary]);
        }
        if ($quality['sides'] < 2 && $verdict['score'] < 8) {
            return $this->reject($r, $side, 'Encaixe o documento inteiro na moldura, sem cortar as bordas.', 'framing', $quality + ['ocr' => $summary]);
        }
        // Lado trocado só quando o reconhecimento tem certeza (diferença clara entre os marcadores de frente e de verso).
        if ($verdict['side'] && $verdict['side'] !== $side && abs($verdict['front_score'] - $verdict['back_score']) >= 3) {
            return $this->reject($r, $side, $side === 'back'
                ? 'Esta foto parece ser a frente do documento. Vire o documento e fotografe o verso.'
                : 'Esta foto parece ser o verso do documento. Fotografe primeiro a frente (o lado com a sua foto).', 'wrong_side', $quality + ['ocr' => $summary]);
        }
        $other = $r->identityDocuments()->where('side', $side === 'front' ? 'back' : 'front')->first();
        if ($other && ImageAnalyzer::distance($other->analysis['quality']['hash'] ?? null, $quality['hash']) <= 6) {
            return $this->reject($r, $side, 'Esta foto está igual à do outro lado. Vire o documento e fotografe '.($side === 'back' ? 'o verso' : 'a frente').'.', 'duplicate', $quality + ['ocr' => $summary]);
        }

        return $this->store($r, $side, $type, $img, $quality, $verdict, $client);
    }

    /** Conteúdo (JPEG) de uma foto guardada. */
    public function read(IdentityDocument $doc): string
    {
        return Crypt::decryptString($this->storage->get($doc->path));
    }

    /**
     * Remove as fotos do signatário (correção que troca a forma de autenticação, reinicia ou retira o destinatário). O
     * arquivo só sai depois do commit de quem chamou: se a transação for desfeita, o registro volta com a foto (sem
     * isso, a trilha da conclusão tentaria ler um arquivo apagado e o envelope não concluiria).
     */
    public function forget(Recipient $r): void
    {
        foreach ($r->identityDocuments()->get() as $doc) {
            $doc->delete();
            DB::afterCommit(fn () => $this->storage->delete($doc->path));
        }
    }

    /**
     * OCR na foto preparada e, se não reconhecer, de cabeça para baixo (documento virado). Fica com a melhor leitura.
     *
     * @return array{document: bool, side: 'front'|'back'|null, type: 'rg'|'cnh'|'other'|null, score: float, strong: float, front_score: float, back_score: float, mrz: string|null, markers: list<string>}
     */
    protected function recognize(GdImage $img): array
    {
        $best = null;
        foreach ([0, 180] as $angle) {
            $prepared = $this->prepare($img, $angle);
            $path = tempnam(sys_get_temp_dir(), 'odid');
            rename($path, $path .= '.png');
            try {
                imagepng($prepared, $path, 1);
                $verdict = $this->classifier->classify($this->ocr->read($path));
            } finally {
                @unlink($path);
            }
            if (! $best || $verdict['score'] > $best['score']) {
                $best = $verdict;
            }
            if ($verdict['document']) {
                break;
            }
        }

        return $best;
    }

    /** Cinza, contraste reforçado e largura de OCR_WIDTH (o Tesseract lê melhor letras com ~10 px ou mais). */
    protected function prepare(GdImage $img, int $angle): GdImage
    {
        $copy = imagescale($img, self::OCR_WIDTH, -1, IMG_BICUBIC) ?: $img;
        imagefilter($copy, IMG_FILTER_GRAYSCALE);
        imagefilter($copy, IMG_FILTER_CONTRAST, -20);

        return $angle ? (imagerotate($copy, $angle, 0) ?: $copy) : $copy;
    }

    /**
     * @param  array<string, mixed>  $quality
     * @param  array<string, mixed>  $verdict
     * @param  array<string, mixed>  $client
     */
    protected function store(Recipient $r, string $side, string $type, GdImage $img, array $quality, array $verdict, array $client): array
    {
        // Reencodificada no servidor: nenhum metadado do arquivo enviado (EXIF, localização) é guardado.
        ob_start();
        imagejpeg($img, null, 90);
        $jpeg = (string) ob_get_clean();
        $sha = hash('sha256', $jpeg);
        $e = $r->envelope;
        $path = "envelopes/{$e->account_id}/{$e->id}/identity/{$r->id}-{$side}-".Str::random(12).'.jpg.enc';
        $this->storage->put($path, Crypt::encryptString($jpeg));
        $request = request();
        $analysis = [
            'quality' => $quality,
            'recognition' => collect($verdict)->only(['score', 'strong', 'front_score', 'back_score', 'side', 'type', 'mrz', 'markers'])->all(),
            'capture' => collect($client)->only(['source', 'auto', 'camera', 'facing', 'video', 'crop', 'metrics', 'attempt', 'device'])->all(),
        ];

        $old = $r->identityDocuments()->where('side', $side)->first();
        try {
            $doc = DB::transaction(function () use ($r, $old, $side, $type, $verdict, $path, $sha, $img, $jpeg, $analysis, $request) {
                $old?->delete();

                return $r->identityDocuments()->create([
                    'envelope_id' => $r->envelope_id,
                    'side' => $side,
                    'document_type' => $type,
                    'recognized_type' => $verdict['type'],
                    'path' => $path,
                    'sha256' => $sha,
                    'width' => imagesx($img),
                    'height' => imagesy($img),
                    'bytes' => strlen($jpeg),
                    'analysis' => $analysis,
                    'ip' => $request?->ip(),
                    'user_agent' => substr((string) $request?->userAgent(), 0, 1000),
                ]);
            });
        } catch (\Throwable $ex) {
            $this->storage->delete($path);

            throw $ex;
        }
        if ($old) {
            $this->storage->delete($old->path);
        }

        $what = $side === 'back' ? 'Verso do documento pessoal de '.$r->name.' fotografado pela câmera e reconhecido' : 'Frente do documento pessoal de '.$r->name.' fotografada pela câmera e reconhecida';
        $this->audit->log($e, 'identity_document_captured', "{$what} como documento de identificação ({$doc->typeLabel()})", $r, [
            'side' => $side, 'document_type' => $type, 'recognized_type' => $verdict['type'], 'score' => $verdict['score'],
        ], $sha);

        return [
            'accepted' => true,
            'side' => $side,
            'message' => $side === 'front' ? 'Frente reconhecida.' : 'Verso reconhecido.',
            'recognized' => $doc->typeLabel(),
            'captured_at' => $doc->created_at?->toIso8601String(),
        ];
    }

    /**
     * Foto recusada: nada é guardado e a trilha do envelope não muda (as tentativas não são prova de nada). O log do
     * app registra só as medidas, sem imagem nem texto lido, para ajustar os limites com fotos reais.
     *
     * @param  array<string, mixed>  $details
     */
    protected function reject(Recipient $r, string $side, string $message, string $reason, array $details = [], bool $log = true): array
    {
        if ($log) {
            Log::warning('Documento pessoal recusado na assinatura.', ['recipient' => $r->id, 'side' => $side, 'reason' => $reason]
                + collect($details)->only(['brightness', 'contrast', 'sharpness', 'glare', 'density', 'sides', 'ocr'])->all());
        }

        return ['accepted' => false, 'side' => $side, 'message' => $message, 'reason' => $reason];
    }
}
