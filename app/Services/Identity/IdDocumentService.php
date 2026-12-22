<?php

namespace App\Services\Identity;

use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Services\AuditLogger;
use App\Services\Storage\DocumentStorage;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Autenticação por documento pessoal: recebe a foto da frente ou do verso tirada pela câmera do navegador (sem
 * galeria nem aplicativo de câmera: a página só envia quadros do vídeo ao vivo, recortados pela moldura), confere o
 * mínimo e a guarda cifrada, sem os metadados do arquivo. O mínimo (decisão de 02/12/2026): luz, a forma de um
 * documento na moldura e a nitidez, com limites tolerantes. O texto não é lido (desde 16/11/2026: o reconhecimento pelo
 * texto impresso recusava documentos reais, como o verso da CNH), nem o lado, o tipo ou a foto repetida. Não verifica a
 * identidade da pessoa.
 *
 * Selfie com documento (captureSelfie): a mesma ideia com a câmera frontal. A foto tem o rosto na moldura oval e o
 * documento na moldura ao lado; o servidor acha o rosto (FaceDetector) e o documento junto dele (bordas retas do
 * cartão, a foto do titular impressa nele ou o texto oficial, quando o OCR lê) e guarda a foto aceita do mesmo jeito.
 * Também não compara o rosto com a foto do documento.
 */
class IdDocumentService
{
    /** Tentativas por signatário e hora (aceitas ou recusadas). */
    public const MAX_ATTEMPTS = 30;

    /** Largura máxima guardada (o recorte do navegador já vem perto disso). */
    public const MAX_WIDTH = 1600;

    /** Largura usada no OCR (texto pequeno dos documentos precisa de ~10 px por letra). */
    public const OCR_WIDTH = 1800;

    /** Documento: luminosidade média da área interna abaixo disso é foto escura (lente tapada, quarto apagado). */
    public const DARK_BELOW = 40;

    /**
     * Documento: desfoque máximo (ImageAnalyzer::blur, 0 a 1). Calibrado com documentos fictícios do conjunto público
     * BID borrados de propósito: nítidos ficam entre 0,19 e 0,34; com o texto ainda legível, até perto de 0,48; acima
     * disso, o texto pequeno some. Nas 34 fotos reais de documento aceitas até 02/12/2026: de 0,16 a 0,41.
     */
    public const BLUR_MAX = 0.48;

    /**
     * Documento: desfoque máximo depois de BLUR_STRIKES recusas por desfoque do mesmo lado na mesma hora (câmera que
     * não foca de perto): passa a foto um pouco borrada, com o texto grande legível, e só recusa a que não mostra nada.
     */
    public const BLUR_MAX_RELAXED = 0.56;

    public const BLUR_STRIKES = 2;

    /**
     * Documento maior que a moldura (bordas do cartão por fora): partes da moldura com conteúdo (de 12) e bordas fortes.
     * Nas fotos reais aceitas até 02/12/2026, os documentos sem as bordas visíveis tinham de 10 a 12 partes e de 0,10 a
     * 0,39 de bordas fortes; rosto, parede com batente e carpete ficam abaixo.
     */
    public const FILL_COVERAGE = 8;

    public const FILL_DENSITY = 0.04;

    /** Selfie: nitidez mínima da foto inteira (rosto e parede lisa têm bem menos detalhe que um documento). */
    public const SELFIE_SHARPNESS_MIN = 12;

    /** Selfie: menor rosto aceito, em fração da largura da foto (mais longe, o documento ao lado fica ilegível). */
    public const SELFIE_FACE_MIN = 0.18;

    /**
     * Selfie: na moldura do documento, um rosto a partir desta fração da largura da foto é o da pessoa. A foto do titular
     * impressa num documento que ocupa a moldura (40% da largura) fica perto de 10%.
     */
    public const SELFIE_FACE_IN_CARD = 0.25;

    /** Selfie: largura usada na busca do rosto (o rosto ocupa boa parte do recorte enviado). */
    public const FACE_WIDTH = 360;

    public function __construct(
        protected ImageAnalyzer $analyzer,
        protected TesseractOcr $ocr,
        protected IdDocumentClassifier $classifier,
        protected DocumentStorage $storage,
        protected AuditLogger $audit,
        protected FaceDetector $faces,
    ) {}

    /** A selfie com documento depende só do detector de rosto; o reconhecimento do texto, quando instalado, é um extra. */
    public function selfieAvailable(): bool
    {
        return $this->faces->available();
    }

    /**
     * Confere o mínimo e guarda a foto do lado informado (substitui a anterior do mesmo lado). Volta a foto escura, a
     * que não tem a forma de um documento (looksLikeDocument) e a borrada; o texto, o lado e a foto repetida não são
     * conferidos. O limite de desfoque afrouxa depois de BLUR_STRIKES recusas por desfoque do mesmo lado, para a câmera
     * que não foca de perto não travar a assinatura. O limite de tentativas continua, contra abuso.
     *
     * @param  array<string, mixed>  $client  dados da captura informados pelo navegador (câmera, resolução, medidas)
     * @return array{accepted: bool, side: string, message: string, reason?: string, recognized?: string, captured_at?: string}
     */
    public function capture(Recipient $r, string $side, string $type, UploadedFile $file, array $client = []): array
    {
        return $this->captureBytes($r, $side, $type, (string) @file_get_contents($file->getRealPath()), $client);
    }

    /**
     * O mesmo de capture(), com a foto em bytes: a da página e a que chega pelo Flow do WhatsApp (12/12/2026, câmera do
     * WhatsApp, sem a moldura da página). $origin: de onde veio, quando não é a requisição (o WhatsApp não tem IP da
     * pessoa): ['ip' => null, 'user_agent' => '...'].
     *
     * @param  array<string, mixed>  $client
     * @param  array{ip?: string|null, user_agent?: string|null}|null  $origin
     * @return array{accepted: bool, side: string, message: string, reason?: string, recognized?: string, captured_at?: string}
     */
    public function captureBytes(Recipient $r, string $side, string $type, string $raw, array $client = [], ?array $origin = null): array
    {
        $key = "identity-capture:{$r->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return $this->reject($r, $side, 'Muitas tentativas seguidas. Tente de novo em '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' min.', 'rate_limit', log: false);
        }
        RateLimiter::hit($key, 3600);

        $img = $raw !== '' ? @imagecreatefromstring($raw) : false;
        if (! $img instanceof GdImage) {
            return $this->reject($r, $side, 'Não conseguimos ler a foto. Tente de novo.', 'unreadable');
        }
        if (imagesx($img) > self::MAX_WIDTH) {
            $img = imagescale($img, self::MAX_WIDTH, -1, IMG_BICUBIC) ?: $img;
        }

        $strikes = "identity-blur:{$r->id}:{$side}";
        $quality = $this->analyzer->analyze($img, tolerant: true) + [
            'blur' => $this->analyzer->blur($img),
            'blur_max' => (int) Cache::get($strikes, 0) >= self::BLUR_STRIKES ? self::BLUR_MAX_RELAXED : self::BLUR_MAX,
        ];
        $problem = match (true) {
            $quality['brightness'] < self::DARK_BELOW => ['A foto ficou escura. Procure um lugar mais iluminado e tente de novo.', 'dark'],
            ! $this->looksLikeDocument($quality) => ['Não encontramos um documento na foto. Encaixe o documento inteiro na moldura e tente de novo.', 'no_document'],
            $quality['blur'] > $quality['blur_max'] => ['A foto ficou tremida ou fora de foco. Segure firme, espere a imagem ficar nítida e tente de novo.', 'blur'],
            default => null,
        };
        if ($problem) {
            if ($problem[1] === 'blur') {
                Cache::put($strikes, (int) Cache::get($strikes, 0) + 1, now()->addHour());
            }

            return $this->reject($r, $side, $problem[0], $problem[1], $quality);
        }
        Cache::forget($strikes);

        return $this->store($r, $side, $type, $img, $quality, $this->emptyVerdict(), $client, origin: $origin);
    }

    /**
     * A forma de um documento na moldura: ao menos 2 bordas retas do cartão junto às linhas dela (um canto ou dois
     * lados paralelos) ou, com o documento maior que a moldura (bordas por fora), conteúdo forte em quase toda ela. Não
     * lê o documento: outro objeto retangular também passa (decisão de 02/12/2026); tela preta, parede, teto, rosto, dedo
     * na lente ou mesa vazia, não.
     *
     * @param  array{sides: int, coverage: int, density: float}  $q
     */
    protected function looksLikeDocument(array $q): bool
    {
        return $q['sides'] >= 2 || ($q['coverage'] >= self::FILL_COVERAGE && $q['density'] >= self::FILL_DENSITY);
    }

    /**
     * Confere e guarda a selfie com o documento (substitui a anterior). A página manda o quadro da câmera frontal sem
     * espelhar (o texto do documento fica legível), recortado em volta das molduras do rosto e do documento, e a
     * posição das molduras em `guides` (frações da foto): elas só dizem onde procurar o documento; o servidor confere
     * tudo de novo.
     *
     * @param  array<string, mixed>  $client
     * @return array{accepted: bool, side: string, message: string, reason?: string, recognized?: string, captured_at?: string}
     */
    public function captureSelfie(Recipient $r, string $type, UploadedFile $file, array $client = []): array
    {
        $side = 'selfie';
        $key = "identity-capture:{$r->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return $this->reject($r, $side, 'Muitas tentativas seguidas. Tente de novo em '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' min.', 'rate_limit', log: false);
        }
        RateLimiter::hit($key, 3600);
        if (! $this->selfieAvailable()) {
            return ['accepted' => false, 'side' => $side, 'message' => 'A verificação da selfie está indisponível no momento. Tente de novo mais tarde.', 'reason' => 'unavailable'];
        }

        $raw = (string) @file_get_contents($file->getRealPath());
        $img = $raw !== '' ? @imagecreatefromstring($raw) : false;
        if (! $img instanceof GdImage) {
            return $this->reject($r, $side, 'Não conseguimos ler a foto. Tente de novo.', 'unreadable');
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        if (min($w, $h) < 360) {
            return $this->reject($r, $side, 'A foto ficou pequena. Tire a selfie de novo pela câmera desta página.', 'small');
        }
        if ($w / $h < 0.45 || $w / $h > 2.4) {
            return $this->reject($r, $side, 'Tire a selfie pela câmera desta página, com o rosto e o documento nas molduras.', 'ratio');
        }
        if (max($w, $h) > self::MAX_WIDTH) {
            $img = imagescale($img, $w >= $h ? self::MAX_WIDTH : (int) round($w * self::MAX_WIDTH / $h), -1, IMG_BICUBIC) ?: $img;
            [$w, $h] = [imagesx($img), imagesy($img)];
        }

        $quality = $this->analyzer->analyze($img);
        if ($quality['brightness'] < 40) {
            return $this->reject($r, $side, 'A foto ficou escura. Fique de frente para uma janela ou lâmpada e tente de novo.', 'dark', $quality);
        }
        $found = $this->faces->detect($img, self::FACE_WIDTH, 0.12);
        $hint = $this->hintRect($client['guides']['card'] ?? null, $w, $h);
        // A foto do titular impressa no documento também é um rosto: o da pessoa é o maior fora da moldura do documento.
        $face = collect($found)->first(fn ($f) => ! $hint || ! $this->within($f['x'], $f['y'], $hint));
        $tilted = null;
        if (! $face || $face['size'] < $w * self::SELFIE_FACE_MIN) {
            // Sem rosto fora da moldura do documento, ou só um pequeno (pode ser a foto impressa num documento fora dela).
            if ($swapped = collect($found)->first(fn ($f) => $f['size'] >= $w * self::SELFIE_FACE_IN_CARD)) {
                // Rosto e documento em lados trocados: um rosto deste tamanho na moldura do documento é o da pessoa. A
                // moldura deixa de valer e o documento é procurado dos dois lados do rosto.
                [$face, $hint] = [$swapped, null];
            } elseif ($oval = $this->hintRect($client['guides']['face'] ?? null, $w, $h)) {
                // Cabeça inclinada: a busca se repete com a foto girada, só na moldura do rosto e com pontuação maior.
                $tilted = $this->faces->detectTilted($img, $oval);
                $face = $tilted && $tilted['score'] >= FaceDetector::TILT_MIN_SCORE ? $tilted : $face;
            }
        }
        if (! $face) {
            // No log, o melhor candidato e a pontuação dele, para calibrar.
            return $this->reject($r, $side, 'Não encontramos seu rosto na foto. Encaixe o rosto na moldura oval, olhando para a câmera, sem boné nem óculos escuros.', 'no_face', $quality + ($tilted ? ['face' => $this->faceInfo($img, $tilted)] : []));
        }
        $faceInfo = $this->faceInfo($img, $face) + ['ratio' => round($face['size'] / $w, 3)];
        if ($face['size'] < $w * self::SELFIE_FACE_MIN) {
            return $this->reject($r, $side, 'Seu rosto ficou pequeno na foto. Aproxime o celular até o rosto preencher a moldura oval.', 'face_small', $quality + ['face' => $faceInfo]);
        }
        if ($faceInfo['brightness'] < 70 && $quality['brightness'] - $faceInfo['brightness'] > 60) {
            return $this->reject($r, $side, 'Há uma luz forte atrás de você e o rosto ficou escuro. Vire-se de frente para a luz e tente de novo.', 'backlight', $quality + ['face' => $faceInfo]);
        }
        if ($faceInfo['brightness'] < 45) {
            return $this->reject($r, $side, 'Seu rosto ficou escuro na foto. Procure um lugar mais iluminado, com a luz à sua frente.', 'face_dark', $quality + ['face' => $faceInfo]);
        }
        if ($quality['sharpness'] < self::SELFIE_SHARPNESS_MIN) {
            return $this->reject($r, $side, 'A foto ficou tremida ou fora de foco. Segure o celular firme e tente de novo.', 'blur', $quality + ['face' => $faceInfo]);
        }

        $card = $this->findCard($img, $face, $hint);
        $verdict = $this->emptyVerdict();
        if ($this->ocr->available()) {
            // O texto do documento numa selfie é pequeno: quando o OCR lê os marcadores oficiais, o tipo fica registrado
            // (e o documento conta como encontrado mesmo sem as bordas do cartão); quando não lê, a foto não é recusada.
            $read = $this->recognize(imagecrop($img, $card['zone']) ?: $img, [0]);
            if ($read['document']) {
                $verdict = $read;
            }
        }
        $summary = ['score' => $verdict['score'], 'type' => $verdict['type']];
        if (! $card['present'] && ! $verdict['document']) {
            return $this->reject($r, $side, 'Não encontramos o documento ao lado do seu rosto. Segure o documento dentro da moldura retangular, com a foto dele virada para a câmera.', 'no_document', $quality + ['face' => $faceInfo, 'card' => $card, 'ocr' => $summary]);
        }

        return $this->store($r, $side, $type, $img, $quality, $verdict, $client, ['face' => $faceInfo, 'card' => $card]);
    }

    /**
     * Luz e posição do rosto: luminosidade média do quadrado do rosto e o centro e o tamanho em frações da foto.
     *
     * @param  array{x: float, y: float, size: float, score: float}  $face
     * @return array{x: float, y: float, size: float, score: float, brightness: float}
     */
    protected function faceInfo(GdImage $img, array $face): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $box = $this->clampRect(['x' => $face['x'] - $face['size'] * 0.35, 'y' => $face['y'] - $face['size'] * 0.35, 'w' => $face['size'] * 0.7, 'h' => $face['size'] * 0.7], $w, $h);
        $crop = imagecrop($img, $box);
        $l = $crop ? $this->analyzer->luma($crop, 64)['l'] : [];

        return [
            'x' => round($face['x'] / $w, 3),
            'y' => round($face['y'] / $h, 3),
            'size' => round($face['size'] / $w, 3),
            'score' => $face['score'],
            'brightness' => $l ? round(array_sum($l) / count($l), 1) : 0.0,
        ] + (empty($face['tilt']) ? [] : ['tilt' => $face['tilt']]);
    }

    /**
     * Documento junto do rosto: na moldura informada pela página ou, sem ela (ou sem documento nela), dos dois lados do
     * rosto. Conta como documento: ao menos 2 bordas retas do cartão com conteúdo dentro, ou a foto do titular impressa
     * nele (um rosto pequeno na área do documento).
     *
     * @param  array{x: float, y: float, size: float, score: float}  $face
     * @param  array{x: float, y: float, w: float, h: float}|null  $hint  moldura do documento informada pela página, em pixels
     * @return array{present: bool, zone: array{x: int, y: int, width: int, height: int}, sides: int, density: float, contrast: float, photo: bool, source: string}
     */
    protected function findCard(GdImage $img, array $face, ?array $hint): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $zones = [];
        if ($hint) {
            $zones['guide'] = ['x' => $hint['x'] - $hint['w'] * 0.12, 'y' => $hint['y'] - $hint['h'] * 0.12, 'w' => $hint['w'] * 1.24, 'h' => $hint['h'] * 1.24];
        }
        $s = $face['size'];
        foreach (['left' => -1, 'right' => 1] as $name => $dir) {
            $zones[$name] = ['x' => $face['x'] + $dir * 1.1 * $s - 0.65 * $s, 'y' => $face['y'] - 0.4 * $s, 'w' => 1.3 * $s, 'h' => 1.1 * $s];
        }
        $best = null;
        foreach ($zones as $source => $zone) {
            $rect = $this->clampRect($zone, $w, $h);
            if ($rect['width'] < 60 || $rect['height'] < 40 || ! ($crop = imagecrop($img, $rect))) {
                continue;
            }
            // O documento seguro na mão raramente encosta nas linhas da moldura: sem 2 bordas junto às margens, elas são
            // procuradas também até 42% para dentro (vale a que achar mais).
            $q = $this->analyzer->analyze($crop);
            if ($q['sides'] < 2) {
                $wide = $this->analyzer->analyze($crop, 0.42);
                $q['sides'] = max($q['sides'], $wide['sides']);
            }
            // A foto do titular impressa no documento é um rosto pequeno (cerca de 1/5 da altura do cartão).
            $photo = collect($this->faces->detect($crop, 480, 0.08))
                ->contains(fn ($f) => $f['size'] < 0.7 * $s && ! $this->inside($f['x'] + $rect['x'], $f['y'] + $rect['y'], $face));
            $candidate = [
                'present' => ($q['sides'] >= 2 && $q['density'] >= 0.012 && $q['contrast'] >= 10) || $photo,
                'zone' => $rect, 'sides' => $q['sides'], 'density' => $q['density'], 'contrast' => $q['contrast'], 'photo' => $photo, 'source' => $source,
            ];
            if ($candidate['present']) {
                return $candidate;
            }
            if (! $best || [$candidate['sides'], $candidate['density']] > [$best['sides'], $best['density']]) {
                $best = $candidate;
            }
        }

        return $best ?? ['present' => false, 'zone' => $this->clampRect(['x' => 0, 'y' => 0, 'w' => $w, 'h' => $h], $w, $h), 'sides' => 0, 'density' => 0.0, 'contrast' => 0.0, 'photo' => false, 'source' => 'none'];
    }

    /**
     * Moldura do documento informada pela página ([x, y, largura, altura] em frações da foto), em pixels; null quando
     * falta ou não é plausível (a página só diz onde procurar: o servidor confere o que há lá).
     *
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    protected function hintRect(mixed $hint, int $w, int $h): ?array
    {
        if (! is_array($hint) || count($hint) !== 4 || ! array_is_list($hint) || ! collect($hint)->every(fn ($v) => is_numeric($v))) {
            return null;
        }
        [$x, $y, $gw, $gh] = array_map('floatval', $hint);
        if ($x < -0.05 || $y < -0.05 || $x + $gw > 1.05 || $y + $gh > 1.05 || $gw < 0.12 || $gh < 0.06) {
            return null;
        }

        return ['x' => $x * $w, 'y' => $y * $h, 'w' => $gw * $w, 'h' => $gh * $h];
    }

    /** @param  array{x: float, y: float, w: float, h: float}  $r */
    protected function within(float $x, float $y, array $r): bool
    {
        return $x >= $r['x'] && $x <= $r['x'] + $r['w'] && $y >= $r['y'] && $y <= $r['y'] + $r['h'];
    }

    /** O ponto está dentro do quadrado do rosto? */
    protected function inside(float $x, float $y, array $face): bool
    {
        return abs($x - $face['x']) < $face['size'] / 2 && abs($y - $face['y']) < $face['size'] / 2;
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $r
     * @return array{x: int, y: int, width: int, height: int}
     */
    protected function clampRect(array $r, int $w, int $h): array
    {
        $x = (int) max(0, floor($r['x']));
        $y = (int) max(0, floor($r['y']));
        $x2 = (int) min($w, ceil($r['x'] + $r['w']));
        $y2 = (int) min($h, ceil($r['y'] + $r['h']));

        return ['x' => $x, 'y' => $y, 'width' => max(1, $x2 - $x), 'height' => max(1, $y2 - $y)];
    }

    /** @return array{document: bool, side: null, type: null, score: float, strong: float, front_score: float, back_score: float, mrz: null, markers: list<string>} */
    protected function emptyVerdict(): array
    {
        return ['document' => false, 'side' => null, 'type' => null, 'score' => 0.0, 'strong' => 0.0, 'front_score' => 0.0, 'back_score' => 0.0, 'mrz' => null, 'markers' => []];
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

    /** Links de teste (SigningTestLinks): sem as fotos, as tentativas e o desfoque já contados, como na primeira visita. */
    public function restart(Recipient $r): void
    {
        $this->forget($r);
        RateLimiter::clear("identity-capture:{$r->id}");
        foreach (array_keys(IdentityDocument::SIDES) as $side) {
            Cache::forget("identity-blur:{$r->id}:{$side}");
        }
    }

    /**
     * OCR na foto preparada e, se não reconhecer, de cabeça para baixo (documento virado). Fica com a melhor leitura.
     *
     * @return array{document: bool, side: 'front'|'back'|null, type: 'rg'|'cnh'|'other'|null, score: float, strong: float, front_score: float, back_score: float, mrz: string|null, markers: list<string>}
     */
    protected function recognize(GdImage $img, array $angles = [0, 180]): array
    {
        $best = null;
        foreach ($angles as $angle) {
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
    protected function store(Recipient $r, string $side, string $type, GdImage $img, array $quality, array $verdict, array $client, array $extra = [], ?array $origin = null): array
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
            'capture' => collect($client)->only(['source', 'auto', 'camera', 'facing', 'video', 'crop', 'metrics', 'attempt', 'device', 'guides', 'mirrored', 'layout'])->all(),
        ] + $extra;

        $old = null;
        try {
            $doc = DB::transaction(function () use ($r, &$old, $side, $type, $verdict, $path, $sha, $img, $jpeg, $analysis, $request, $origin) {
                // Uma gravação por signatário de cada vez: duas fotos do mesmo lado ao mesmo tempo (o computador e o
                // celular do "Continuar no celular", ou dois toques) esbarrariam no unique(recipient_id, side) e a
                // segunda daria erro 500; com a trava, a segunda substitui a primeira, como uma foto nova.
                Recipient::whereKey($r->id)->lockForUpdate()->first();
                $old = $r->identityDocuments()->where('side', $side)->first();
                $old?->delete();

                return $r->identityDocuments()->create([
                    'envelope_id' => $r->envelope_id,
                    'side' => $side,
                    'document_type' => $type,
                    'recognized_type' => $verdict['document'] ? $verdict['type'] : null,
                    'path' => $path,
                    'sha256' => $sha,
                    'width' => imagesx($img),
                    'height' => imagesy($img),
                    'bytes' => strlen($jpeg),
                    'analysis' => $analysis,
                    'ip' => $origin ? ($origin['ip'] ?? null) : $request?->ip(),
                    'user_agent' => substr((string) ($origin ? ($origin['user_agent'] ?? '') : $request?->userAgent()), 0, 1000),
                ]);
            });
        } catch (\Throwable $ex) {
            $this->storage->delete($path);

            throw $ex;
        }
        if ($old) {
            $this->storage->delete($old->path);
        }

        $camera = ($client['source'] ?? null) === 'whatsapp' ? 'pela câmera do WhatsApp' : 'pela câmera do navegador';
        $what = match ($side) {
            'back' => 'Verso do documento pessoal de '.$r->name.' fotografado '.$camera,
            'selfie' => 'Selfie de '.$r->name.' com o documento pessoal tirada pela câmera frontal, com o rosto detectado e o documento ao lado',
            default => 'Frente do documento pessoal de '.$r->name.' fotografada '.$camera,
        };
        $this->audit->log($e, 'identity_document_captured', "{$what} ({$doc->typeLabel()})", $r, [
            'side' => $side, 'document_type' => $type, 'recognized_type' => $doc->recognized_type, 'score' => $verdict['score'],
        ], $sha);

        return [
            'accepted' => true,
            'side' => $side,
            'message' => match ($side) {
                'front' => 'Frente reconhecida.', 'back' => 'Verso reconhecido.', default => 'Selfie aceita.'
            },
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
                + collect($details)->only(['brightness', 'contrast', 'sharpness', 'glare', 'density', 'sides', 'coverage', 'blur', 'blur_max', 'ocr', 'face', 'card'])->all());
        }

        return ['accepted' => false, 'side' => $side, 'message' => $message, 'reason' => $reason];
    }
}
