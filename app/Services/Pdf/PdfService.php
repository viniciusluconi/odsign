<?php

namespace App\Services\Pdf;

use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Services\Notifier;
use App\Services\Storage\DocumentStorage;
use App\Support\Dates;
use App\Support\Hosting;
use App\Support\ImageMetadata;
use App\Support\Text;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Carbon\CarbonInterface;
use Dompdf\Canvas;
use Dompdf\Dompdf as DompdfEngine;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use setasign\Fpdi\FpdiException;
use setasign\Fpdi\PdfReader\PageBoundaries;
use Symfony\Component\Process\Process;

class PdfService
{
    /** Marcadores invisíveis da trilha (data-numero) sobre os quais os números de página são desenhados. */
    protected const PAGE_MARKS = ['rodape', 'total'];

    /** Rubrica na margem, em pontos: largura, altura, espaço entre uma e outra e distância da borda da página. */
    protected const INITIALS_W = 27;

    protected const INITIALS_H = 22;

    protected const INITIALS_GAP = 6;

    protected const INITIALS_EDGE = 7;

    /** Maior lado de uma imagem e, no PNG, quantos pontos: cabem as fotos dos celulares, e quem assina consegue abrir a página. */
    protected const MAX_SIDE = 20_000;

    protected const MAX_PIXELS = 50_000_000;

    /** Orientação EXIF da foto (como o celular estava): se está espelhada e quanto girar, em graus, no sentido do relógio. */
    protected const ORIENTATIONS = [2 => [true, 0], 3 => [false, 180], 4 => [true, 180], 5 => [true, 270], 6 => [false, 90], 7 => [true, 90], 8 => [false, 270]];

    public const BAD_IMAGE = 'Não foi possível abrir a imagem. Confira o arquivo e envie de novo.';

    public const LARGE_IMAGE = 'Esta imagem tem resolução maior que a aceita. Salve-a menor ou em PDF e envie de novo.';

    public const INCOMPLETE = 'Este arquivo está incompleto: falta o fim dele. Pegue o arquivo original de novo e envie outra vez.';

    public function __construct(protected DocumentStorage $storage) {}

    /**
     * Reescreve o PDF sem object streams/criptografia para que o FPDI consiga importá-lo, com o conteúdo de cada página num
     * trecho só: o FPDI ignora em silêncio o trecho de uma lista que não consegue abrir ou que passa de 32 MB, e a página
     * sairia incompleta no documento final.
     */
    public function normalize(string $path): string
    {
        $options = ['--decrypt', '--object-streams=disable', '--compress-streams=y'];

        return $this->rewrite([...$options, '--coalesce-contents'], $path) ?? $this->rewrite($options, $path) ?? $path;
    }

    /**
     * PDF pronto para a tela de assinatura e para o documento final: normalizado, com tudo o que os leitores desenham por
     * cima da página (campos preenchidos, textos, marcações e carimbos) já dentro dela e sem o que a tela não mostra: camada
     * desligada, comentário e anexo. Assim, o que a pessoa recebe antes de assinar é o que fica no documento assinado. No envio ($strict), o arquivo que não
     * pode ser levado assim é recusado com o que fazer; sem $strict (envelope enviado antes de 22/12/2026, guardado como veio),
     * entra na página só o que a tela mostrou, e o que não der fica no log.
     *
     * @return string caminho novo (temporário, de quem chama) ou o mesmo
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    public function prepare(string $path, bool $strict = true): string
    {
        if ($strict && ! self::isComplete($path)) {
            throw new RuntimeException(self::INCOMPLETE);
        }
        $ready = $this->normalize($path);
        $temps = [$ready];
        $kept = null;
        try {
            $page = new PageAnnotations($ready, asShown: ! $strict);
            $complete = ! $page->incomplete;
            if ($page->pending()) {
                $temps[] = $changed = $this->tempFile('oda');
                file_put_contents($changed, $page->contents());
                if ($page->visible || $page->notes || $page->recompress) {
                    $temps[] = $changed = $this->rewrite(['--object-streams=disable', '--compress-streams=y', '--flatten-annotations=screen', '--coalesce-contents', ...($page->recompress ? ['--recompress-flate'] : [])], $changed);
                }
                if ($changed && $page->hiddenLayers) {
                    $temps[] = $changed = $this->withoutHiddenLayers($changed);
                }
                // Um qpdf antigo aceita a opção e deixa anotações para trás: confere o que sobrou.
                $complete = $complete && $changed && ! (new PageAnnotations($changed, asShown: ! $strict))->pending();
                $ready = $changed ?? $ready;
            }
            if (! $complete && $strict) {
                throw new RuntimeException('Este PDF tem campos, anotações ou camadas que não podem ser levados para o documento assinado. Abra o arquivo no computador, use Imprimir e Salvar como PDF, e envie o arquivo novo.');
            }
            if (! $complete) {
                Log::error('Documento final: campos, anotações ou camadas do arquivo enviado não puderam ser levados para a página. Confira o documento assinado com o original.');
            }
            $kept = $ready;
        } catch (FpdiException) {
            // Arquivo que o FPDI não lê: quem chama confere (inspect) e diz à pessoa.
            $kept = $ready;
        } finally {
            foreach (array_diff(array_filter($temps), [$kept, $path]) as $t) {
                @unlink($t);
            }
        }

        return $kept;
    }

    /**
     * O documento guardado, pronto para entregar. O enviado desde 22/12/2026 já está (prepare) e volta igual; o de antes ainda
     * pode levar comentários e outras anotações do arquivo, que a tela não mostra e qualquer leitor de PDF abre. $strict: para um
     * envelope novo feito dele, como num envio; o que não der para levar assim fica como estava.
     */
    public function delivered(string $bytes, bool $strict = false): string
    {
        if (! preg_match('~/EmbeddedFiles\b|/Subtype\s*/(?:'.implode('|', PageAnnotations::TYPES).')\b~', $bytes) && ! preg_match(PageAnnotations::EMBEDDED, $bytes)) {
            return $bytes;
        }
        $path = $this->tempFile('odc');
        try {
            file_put_contents($path, $bytes);
            $ready = $this->prepare($path, $strict);

            return (string) file_get_contents($ready);
        } catch (RuntimeException) {
            return $bytes;
        } finally {
            foreach (array_unique([$path, $ready ?? $path]) as $t) {
                @unlink($t);
            }
        }
    }

    /**
     * Regrava o PDF sem o conteúdo das camadas desligadas, que nenhum leitor mostra. Só o Ghostscript sabe tirar; as imagens e
     * os links ficam como estavam. PDF 1.4 porque ele não tem camadas: do Ghostscript 10.05 em diante, nas versões seguintes
     * do formato, elas passam para o arquivo novo em vez de serem aplicadas. `Printed=false`: vale a camada como na tela, e não como
     * na impressão.
     */
    protected function withoutHiddenLayers(string $path): ?string
    {
        $gs = PageInk::ghostscript();
        if (! $gs) {
            return null;
        }
        $out = $this->tempFile('odg');
        $images = ['-dAutoFilterColorImages=false', '-dAutoFilterGrayImages=false', '-dColorImageFilter=/FlateEncode', '-dGrayImageFilter=/FlateEncode', '-dDownsampleColorImages=false', '-dDownsampleGrayImages=false', '-dDownsampleMonoImages=false'];
        $ok = $this->run([$gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.4', '-dAutoRotatePages=/None', '-dPrinted=false', '-sColorConversionStrategy=LeaveColorUnchanged', ...$images, "-sOutputFile={$out}", $path], [0]);
        $ready = $ok && filesize($out) > 0 ? $this->normalize($out) : null;
        if ($ready !== $out) {
            @unlink($out);
        }

        return $ready;
    }

    /** qpdf com as opções dadas; null quando ele falta ou recusa o arquivo. */
    protected function rewrite(array $options, string $path): ?string
    {
        $qpdf = self::qpdf();
        if (! $qpdf) {
            return null;
        }
        $out = $this->tempFile('odn');
        // qpdf: 0 = ok, 3 = ok com avisos
        if ($this->named($path, fn (string $pdf) => $this->run([$qpdf, ...$options, $pdf, $out], [0, 3])) && is_file($out) && filesize($out) > 0) {
            return $out;
        }
        @unlink($out);

        return null;
    }

    /** O qpdf de alguns sistemas (o do Ubuntu, pelo AppArmor) só abre arquivo com o final .pdf, que o enviado não tem. */
    protected function named(string $path, \Closure $use): mixed
    {
        if (str_ends_with($path, '.pdf')) {
            return $use($path);
        }
        $copy = $this->tempFile('odp');
        try {
            copy($path, $copy);

            return $use($copy);
        } finally {
            @unlink($copy);
        }
    }

    /**
     * Argumentos em lista (sem shell) pelo Symfony Process, fora do Process do Laravel (como o OpenSsl das provas).
     *
     * @param  list<string>  $command
     * @param  list<int>  $success
     */
    protected function run(array $command, array $success): bool
    {
        try {
            return in_array((new Process($command, null, null, null, 120))->run(), $success, true);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Caminho do qpdf (QPDF_BINARY: nome no PATH ou caminho absoluto, como na hospedagem compartilhada) ou null. Sem
     * proc_open (disable_functions de algumas hospedagens), null: o PDF segue como veio.
     */
    public static function qpdf(): ?string
    {
        return Hosting::canSpawn() ? Hosting::binary(config('services.qpdf.binary'), 'qpdf') : null;
    }

    /** Arquivo temporário local com sufixo (tempnam() cria o arquivo sem sufixo; renomeado para não sobrar lixo em /tmp). */
    public function tempFile(string $prefix, string $suffix = '.pdf'): string
    {
        $base = tempnam(sys_get_temp_dir(), $prefix);
        rename($base, $base.$suffix);

        return $base.$suffix;
    }

    /**
     * Páginas e medidas do arquivo enviado. Ele é montado aqui como será no documento assinado (renderFinal), até o último byte: o
     * que não dá para montar é recusado no envio, e não depois de todos assinarem.
     *
     * @return array{pages:int, sizes: array<int, array{w: float, h: float}>}
     */
    public function inspect(string $path): array
    {
        $pdf = $this->newPdf();
        if (! $count = $pdf->setSourceFile($path)) {
            throw new RuntimeException('PDF sem nenhuma página.');
        }
        $sizes = [];
        for ($i = 1; $i <= $count; $i++) {
            $s = $this->importPage($pdf, $i);
            $sizes[] = ['w' => round($s['width'], 2), 'h' => round($s['height'], 2)];
        }
        $pdf->Output('', 'S');

        return ['pages' => $count, 'sizes' => $sizes];
    }

    /** O conteúdo é de PDF, qualquer que seja o nome do arquivo. */
    public static function isPdf(string $path): bool
    {
        return file_get_contents($path, false, null, 0, 5) === '%PDF-';
    }

    /**
     * O arquivo vai até o fim? O PDF ou a foto que ficou pela metade no caminho (um download interrompido) ainda abre: o
     * qpdf 12 remonta o PDF só com as páginas que chegaram, e a foto aparece cortada. O PDF termina com o endereço do índice,
     * e nenhum objeto vem depois; o JPEG e o PNG terminam com a marca de fim.
     */
    public static function isComplete(string $path): bool
    {
        $bytes = (string) file_get_contents($path);
        if (str_starts_with($bytes, "\xFF\xD8")) {
            // Os blocos antes do desenho são pulados pelo tamanho deles: a miniatura do celular também tem marca de fim.
            $at = 2;
            while (isset($bytes[$at + 3]) && $bytes[$at] === "\xFF" && $bytes[$at + 1] !== "\xDA") {
                $at += $bytes[$at + 1] === "\xFF" ? 1 : 2 + unpack('n', $bytes, $at + 2)[1];
            }

            return $at < strlen($bytes) && strpos($bytes, "\xFF\xD9", $at) !== false;
        }
        if (str_starts_with($bytes, "\x89PNG")) {
            return str_contains($bytes, 'IEND');
        }

        if (! str_contains(substr($bytes, 0, 1024), '%PDF-')) {
            return true; // nem é um PDF: quem lê as páginas recusa, com outro motivo
        }
        $end = strrpos($bytes, 'startxref');

        return $end !== false && ! preg_match('/\d obj\b|\bendobj\b/', substr($bytes, $end));
    }

    /**
     * Proteção do PDF: 'password' quando ele pede senha para abrir, 'restricted' quando abre sem senha, mas não deixa editar,
     * copiar ou imprimir, e null sem nenhuma. Sem o qpdf, o arquivo protegido não se lê de jeito nenhum: conta como senha.
     */
    public function protection(string $path): ?string
    {
        if (! self::isPdf($path)) {
            return null;
        }
        if (! $qpdf = self::qpdf()) {
            return str_contains((string) file_get_contents($path), '/Encrypt') ? 'password' : null;
        }
        try {
            // qpdf: 0 = pede senha, 2 = sem proteção (ou com defeito), 3 = protegido, mas abre sem senha
            return [0 => 'password', 3 => 'restricted'][$this->named($path, fn (string $pdf) => (new Process([$qpdf, '--requires-password', $pdf], null, null, null, 120))->run())] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Imagem numa folha A4, de pé como a pessoa a vê no celular e no computador. O JPEG e o PNG comum entram como vieram, sem
     * abrir os pontos: a memória não cresce com a foto.
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    public function imageToPdf(string $path): string
    {
        $flat = null;
        try {
            [$w, $h, $type] = @getimagesize($path) ?: [0, 0, null];
            if (! $w || ! $h || ! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                throw new RuntimeException(self::BAD_IMAGE);
            }
            if (max($w, $h) > self::MAX_SIDE || ($type === IMAGETYPE_PNG && $w * $h > self::MAX_PIXELS)) {
                throw new RuntimeException(self::LARGE_IMAGE);
            }
            if (! self::isComplete($path)) {
                throw new RuntimeException(self::INCOMPLETE);
            }
            $exif = $type === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (@exif_read_data($path) ?: []) : [];
            [$mirrored, $turn] = self::ORIENTATIONS[(int) ($exif['Orientation'] ?? 1)] ?? [false, 0];
            [$pageW, $pageH] = [595.28, 841.89];
            [$shownW, $shownH] = $turn % 180 ? [$h, $w] : [$w, $h];
            $scale = min(($pageW - 72) / $shownW, ($pageH - 72) / $shownH, 1);
            $flat = $type === IMAGETYPE_PNG ? $this->flatten($path, $w, $h, min(1, $scale * 300 / 72)) : $this->withoutMetadata($path);

            $pdf = $this->newPdf();
            $pdf->AddPage('P', [$pageW, $pageH]);
            [$x, $y] = [$pageW / 2, 36 + $shownH * $scale / 2]; // o centro da imagem, sobre o qual ela gira
            $pdf->StartTransform();
            if ($turn) {
                $pdf->Rotate(-$turn, $x, $y);
            }
            if ($mirrored) {
                $pdf->MirrorH($x);
            }
            if ($pdf->Image($flat ?? $path, $x - $w * $scale / 2, $y - $h * $scale / 2, $w * $scale, $h * $scale) === false) {
                throw new RuntimeException(self::BAD_IMAGE);
            }
            $pdf->StopTransform();
            $out = $this->tempFile('odi');
            $pdf->Output($out, 'F');

            return $out;
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RuntimeException(self::BAD_IMAGE, previous: $e);
        } finally {
            if ($flat) {
                @unlink($flat);
            }
        }
    }

    /** A foto entra no PDF sem ser aberta e sem o que a câmera grava nela (o lugar e o aparelho): o documento vai para todos. */
    protected function withoutMetadata(string $path): string
    {
        $out = $this->tempFile('odi', '.jpg');
        file_put_contents($out, ImageMetadata::strip((string) file_get_contents($path), 'image/jpeg'));

        return $out;
    }

    /**
     * PNG com transparência ou entrelaçado, que não entra no PDF como veio: o mesmo desenho sobre o branco da folha, reduzido por
     * $scale (300 pontos por polegada bastam para imprimir). Null quando ele entra direto.
     */
    protected function flatten(string $path, int $w, int $h, float $scale): ?string
    {
        $start = (string) file_get_contents($path, false, null, 0, 1 << 20);
        $header = strstr($start, 'IDAT', true) ?: $start;
        if (in_array(ord($header[25]), [0, 2, 3], true) && ! ord($header[28]) && ! str_contains($header, 'tRNS')) {
            return null;
        }
        // Um perfil de cor fora do padrão, comum em PNG, é só um aviso da biblioteca: a imagem abre.
        $image = @imagecreatefrompng($path) ?: throw new RuntimeException(self::BAD_IMAGE);
        $page = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagefilledrectangle($page, 0, 0, imagesx($page), imagesy($page), (int) imagecolorallocate($page, 255, 255, 255));
        imagecopyresampled($page, $image, 0, 0, 0, 0, imagesx($page), imagesy($page), $w, $h);
        $out = $this->tempFile('odi', '.png');
        imagepng($page, $out);

        return $out;
    }

    /**
     * Gera o PDF final (o "documento assinado"): os documentos com o carimbo do envelope no rodapé de cada página (e
     * os campos de envelopes antigos aplicados) e, no fim, a trilha de assinaturas no layout do log da Clicksign
     * (assinaturas, linha do tempo, validade e anexos). É sobre estes bytes que saem o SHA-256, o carimbo do tempo e a
     * verificação. Retorna o conteúdo binário.
     */
    public function renderFinal(Envelope $envelope, ?CarbonInterface $completedAt = null, ?array $icp = null): string
    {
        $envelope->loadMissing(['documents', 'fields.recipient', 'recipients', 'sender']);
        $pdf = $this->newPdf();
        $temps = [];
        $ink = null;
        // Quem rubricou todas as páginas (opção do remetente; um clique antes de assinar), na ordem do envelope.
        $initialers = $envelope->recipients
            ->filter(fn (Recipient $r) => $r->initialsAllPages() && $r->initialed_at && in_array($r->status, ['signed', 'completed'], true))
            ->sortBy([['routing_order', 'asc'], ['signed_at', 'asc']])->values();
        $tz = $envelope->sender?->timezone ?: Dates::tz();

        try {
            foreach ($envelope->documents as $doc) {
                $stored = $temps[] = $this->storage->toTemp($doc->pdf_path);
                // Os documentos enviados desde 22/12/2026 já estão prontos; nos anteriores, os campos e as anotações entram aqui.
                $local = $temps[] = $this->prepare($stored, strict: false);
                $count = $pdf->setSourceFile($local);
                $byPage = $envelope->fields->where('document_id', $doc->id)->groupBy('page');
                $ink?->close();
                $ink = $initialers->isNotEmpty() ? PageInk::open($local) : null;

                for ($i = 1; $i <= $count; $i++) {
                    $size = $this->importPage($pdf, $i);

                    $stampRight = $envelope->envelope_id_stamping ? $this->stamp($pdf, $envelope, (float) $size['height']) : 0.0;
                    if ($initialers->isNotEmpty()) {
                        [$w, $h] = [(float) $size['width'], (float) $size['height']];
                        $taken = $byPage->get($i, collect())->filter(fn (Field $f) => $f->isFilled())
                            ->map(fn (Field $f) => ['x' => (float) $f->x, 'y' => (float) $f->y, 'w' => (float) $f->width, 'h' => (float) $f->height])->values()->all();
                        if ($stampRight > 0) {
                            $taken[] = ['x' => 0.0, 'y' => $h - 28, 'w' => $stampRight + 4, 'h' => 28.0];
                        }
                        $slots = $this->initialsSlots($initialers->count(), $w, $h, $taken, fn (float $x, float $y, float $bw, float $bh) => $ink?->blank($i, $w, $h, $x, $y, $bw, $bh) ?? true);
                        $this->initials($pdf, $initialers, $slots, $tz);
                    }

                    foreach ($byPage->get($i, collect()) as $field) {
                        $this->drawField($pdf, $field);
                    }
                }
            }

            // Trilha de assinaturas (DomPDF) importada página a página no fim do documento.
            $trail = $temps[] = $this->tempFile('odt');
            file_put_contents($trail, $this->trail($envelope, $completedAt ?? now(), $icp));
            $source = $this->normalize($trail);
            if ($source !== $trail) {
                $temps[] = $source;
            }
            $count = $pdf->setSourceFile($source);
            for ($i = 1; $i <= $count; $i++) {
                $this->importPage($pdf, $i);
            }

            return $pdf->Output('', 'S');
        } finally {
            // Temporários apagados também quando a leitura do disco ou o FPDI falham no meio.
            $ink?->close();
            foreach ($temps as $t) {
                @unlink($t);
            }
        }
    }

    /**
     * Página $number do arquivo aberto, numa página nova do mesmo tamanho, com os links para fora (o FPDI só os copia quando
     * se pede: verificação, termos e leis na trilha e os que o documento enviado já tinha).
     *
     * @return array{width: float, height: float, orientation: string}
     */
    protected function importPage(OdsFpdi $pdf, int $number): array
    {
        $tpl = $pdf->importPage($number, PageBoundaries::CROP_BOX, true, true);
        $size = $pdf->getTemplateSize($tpl);
        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $pdf->useTemplate($tpl);

        return $size;
    }

    /**
     * Carimbo do envelope no canto inferior esquerdo de cada página, minimalista (02/12/2026): uma linha em Arial 6,5 pt,
     * sem moldura nem símbolo, com o nome do sistema, o ID do envelope e o endereço da verificação como link (anotação da
     * TCPDF), sobre um fundo branco justo para não se misturar ao conteúdo da página. Devolve a borda direita do carimbo
     * (as rubricas não passam por cima dele).
     */
    protected function stamp(OdsFpdi $pdf, Envelope $envelope, float $pageHeight): float
    {
        PdfFont::register($pdf);
        $size = 6.5;
        $url = Notifier::url('verify.show');
        $shown = rtrim((string) preg_replace('#^https?://#', '', $url), '/');
        $parts = [[(string) config('app.name', 'ODSign'), 'B', [14, 19, 47]], [' · Envelope '.strtoupper($envelope->id).' · Verifique em ', '', [87, 93, 111]], [$shown, '', [47, 75, 227]]];
        $widths = [];
        foreach ($parts as [$text, $style]) {
            $pdf->SetFont(PdfFont::FAMILY, $style, $size);
            $widths[] = $pdf->GetStringWidth($text);
        }
        $pad = 3;
        $h = 10;
        $x = 18;
        $y = $pageHeight - 14 - $h;
        $w = array_sum($widths) + 2 * $pad;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect($x, $y, $w, $h, 'F');
        $paddings = $pdf->getCellPaddings();
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->SetXY($x + $pad, $y);
        foreach ($parts as $i => [$text, $style, $rgb]) {
            $pdf->SetFont(PdfFont::FAMILY, $style, $size);
            $pdf->SetTextColor(...$rgb);
            $pdf->Cell($widths[$i], $h, $text, 0, 0, 'L', false, $i === 2 ? $url : '', 0, false, 'T', 'M');
        }
        $pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);

        return $x + $w;
    }

    /**
     * Rubricas eletrônicas na margem lateral da página, uma por linha numa coluna só e sem fundo (22/12/2026): as iniciais
     * em destaque e, embaixo, "Rubrica" e a data, sem moldura. A coluna é estreita para caber na margem de 1,27 cm do Word e
     * só ocupa espaço em branco (initialsSlots). A trilha diz quem rubricou e quando.
     *
     * @param  Collection<int, Recipient>  $people
     * @param  list<array{x: float, y: float, scale: float}>  $slots  um lugar por pessoa, na mesma ordem
     */
    protected function initials(OdsFpdi $pdf, Collection $people, array $slots, string $tz): void
    {
        PdfFont::register($pdf);
        $paddings = $pdf->getCellPaddings();
        $pdf->setCellPaddings(0, 0, 0, 0);
        foreach ($people->values() as $i => $r) {
            ['x' => $x, 'y' => $y, 'scale' => $k] = $slots[$i];
            $lines = [
                [$r->initialsText(), 'B', 9, 10, [14, 19, 47]], // nanquim
                ['Rubrica', '', 5.25, 6, [87, 93, 111]], // grafite
                [$r->initialed_at->copy()->timezone($tz)->format('d/m/Y'), '', 5.25, 6, [87, 93, 111]],
            ];
            foreach ($lines as [$text, $style, $size, $height, $rgb]) {
                $pdf->SetFont(PdfFont::FAMILY, $style, $size * $k);
                $pdf->SetTextColor(...$rgb);
                $pdf->SetXY($x, $y);
                $pdf->Cell(self::INITIALS_W * $k, $height * $k, $text, 0, 0, 'L', false, '', 1, false, 'T', 'M');
                $y += $height * $k;
            }
        }
        $pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
    }

    /**
     * Lugares das rubricas na página, de cima para baixo e encostados no pé: a coluna da margem direita; se ela não tem
     * espaço em branco para todos, a da esquerda; depois, as duas. O que já tem conteúdo ($blank) ou foi desenhado pelo
     * ODSign ($taken) é pulado. Quando nenhuma margem comporta (página com imagem até a borda), ficam na margem direita
     * assim mesmo, sem fundo, e encolhem se forem mais do que cabe na altura.
     *
     * @param  list<array{x: float, y: float, w: float, h: float}>  $taken
     * @param  callable(float, float, float, float): bool  $blank
     * @return list<array{x: float, y: float, scale: float}>
     */
    protected function initialsSlots(int $count, float $pageWidth, float $pageHeight, array $taken, callable $blank): array
    {
        $free = fn (float $x, float $y) => ! collect($taken)->contains(fn (array $t) => $x < $t['x'] + $t['w'] && $x + self::INITIALS_W > $t['x'] && $y < $t['y'] + $t['h'] && $y + self::INITIALS_H > $t['y']);
        $column = function (float $x, callable $fits) use ($count, $pageHeight): array {
            $slots = [];
            for ($y = $pageHeight - 16 - self::INITIALS_H; $y >= 16 && count($slots) < $count;) {
                $ok = $fits($x, $y);
                if ($ok) {
                    array_unshift($slots, ['x' => $x, 'y' => $y, 'scale' => 1.0]);
                }
                $y -= $ok ? self::INITIALS_H + self::INITIALS_GAP : 2;
            }

            return $slots;
        };
        $right = $pageWidth - self::INITIALS_EDGE - self::INITIALS_W;
        foreach ([fn (float $x, float $y) => $free($x, $y) && $blank($x - 1, $y - 1, self::INITIALS_W + 2, self::INITIALS_H + 2), $free] as $fits) {
            $first = $column($right, $fits);
            if (count($first) === $count) {
                return $first;
            }
            $second = $column(self::INITIALS_EDGE, $fits);
            if (count($second) === $count) {
                return $second;
            }
            if (count($first) + count($second) >= $count) {
                return [...$first, ...array_slice($second, count($first) - $count)];
            }
        }
        $step = self::INITIALS_H + self::INITIALS_GAP;
        $scale = min(1.0, max(1.0, $pageHeight - 32) / ($count * $step));

        return array_map(fn (int $i) => ['x' => $pageWidth - self::INITIALS_EDGE - self::INITIALS_W * $scale, 'y' => $pageHeight - 16 - ($count - $i) * $step * $scale, 'scale' => $scale], range(0, $count - 1));
    }

    protected function drawField(OdsFpdi $pdf, Field $field): void
    {
        PdfFont::register($pdf);
        if (! $field->isFilled()) {
            return;
        }
        $x = (float) $field->x;
        $y = (float) $field->y;
        $w = (float) $field->width;
        $h = (float) $field->height;
        [$r, $g, $b] = sscanf($field->font_color ?: '#0E132F', '#%02x%02x%02x') ?: [14, 19, 47];

        switch ($field->type) {
            case 'signature':
            case 'initials':
                $recipient = $field->recipient;
                $imgPath = $field->type === 'initials' ? ($recipient->initials_path ?: $recipient->signature_path) : $recipient->signature_path;
                if (! $imgPath) {
                    return;
                }
                $img = $this->storage->toTemp($imgPath, '.png');
                try {
                    // Minimalista (02/12/2026): a imagem da assinatura e, embaixo, uma linha fina em cinza com o ID, sem
                    // moldura nem símbolo; a rubrica fica só com a imagem.
                    $label = $field->type === 'signature' ? 4.5 : 0;
                    $pdf->Image($img, $x + 2, $y + 1, $w - 4, $h - 2 - $label, 'PNG', '', '', true, 300, '', false, false, 0, 'CM');
                    if ($label) {
                        $pdf->SetFont(PdfFont::FAMILY, '', 4.2);
                        $pdf->SetTextColor(87, 93, 111); // grafite
                        $pdf->SetXY($x, $y + $h - $label);
                        $pdf->Cell($w, $label, 'Assinado eletronicamente'.($recipient->signature_hash ? ' · ID '.strtoupper($recipient->signature_hash) : ''), 0, 0, 'C', false, '', 1, false, 'T', 'M');
                    }
                } finally {
                    @unlink($img);
                }
                break;
            case 'checkbox':
            case 'radio':
                if (in_array($field->value, ['1', 'true', 'on', 'yes'], true)) {
                    $icon = $field->type === 'radio' ? 'record-fill' : 'check-lg';
                    $svg = File::get(resource_path("pdf/icons/{$icon}.svg"));
                    $svg = str_replace('currentColor', sprintf('#%02x%02x%02x', $r, $g, $b), $svg);
                    $size = min($w, $h);
                    $pdf->ImageSVG('@'.$svg, $x + ($w - $size) / 2, $y + ($h - $size) / 2, $size, $size);
                }
                break;
            case 'approve':
            case 'decline':
                break;
            default:
                $value = (string) Text::nfc($field->value);
                $pdf->SetFont(PdfFont::FAMILY, '', (int) $field->font_size);
                $pdf->SetTextColor($r, $g, $b);
                $pdf->SetXY($x, $y);
                $pdf->MultiCell($w, $h, $value, 0, 'L', false, 1, $x, $y, true, 0, false, true, $h, 'M', true);
        }
    }

    /**
     * Comprovante de conclusão (HTML → PDF). Com $seal (metadados públicos do certificado da operadora), é a
     * versão que vai receber o selo eletrônico logo em seguida; sem ele, a versão sem selo. O estado do carimbo
     * do tempo é o real no momento da geração (emitido, pendente ou não aplicado).
     */
    public function certificate(Envelope $envelope, ?array $seal = null): string
    {
        $envelope->loadMissing(['recipients', 'documents', 'auditEvents', 'sender', 'account']);
        $envelope->load('proofs');

        return $this->layout('pdf.certificate', ['envelope' => $envelope, 'mode' => 'certificate', 'seal' => $seal, 'timestamp' => $envelope->proof('timestamp'), 'sealProof' => $envelope->proof('seal')], 'do comprovante');
    }

    /**
     * Trilha de assinaturas que vai no fim do documento assinado: o mesmo layout do comprovante, sem as provas (que
     * só existem depois do SHA-256 deste arquivo). $completedAt é o momento da conclusão, último item do log.
     */
    public function trail(Envelope $envelope, CarbonInterface $completedAt, ?array $icp = null): string
    {
        $envelope->loadMissing(['recipients.identityDocuments', 'documents', 'auditEvents', 'sender', 'account', 'fields']);

        return $this->layout('pdf.certificate', ['envelope' => $envelope, 'mode' => 'trail', 'completedAt' => $completedAt, 'icp' => $icp, 'seal' => null, 'timestamp' => null, 'sealProof' => null], 'da trilha');
    }

    /**
     * HTML → PDF (DomPDF, A4) com fontes em subconjunto e os números de página da trilha ("Página X de Y …" no rodapé e
     * "Y desta trilha" na linha Páginas), desenhados depois do render sobre os marcadores invisíveis da view.
     */
    protected function layout(string $view, array $data, string $of): string
    {
        $fonts = storage_path('fonts');
        File::ensureDirectoryExists($fonts);
        $html = view($view, $data)->render();
        // Nomes gravados antes de 22/12/2026 podem ter o acento separado da letra, que a Arial não desenha.
        $pdf = DomPdf::loadHTML(preg_match('/\p{M}/u', $html) ? Text::nfc($html) : $html)->setPaper('a4')->setOption([
            'defaultFont' => 'Arial', 'isFontSubsettingEnabled' => true, 'isRemoteEnabled' => false, 'fontDir' => $fonts, 'fontCache' => $fonts, 'chroot' => base_path(),
            // O DomPDF multiplica o line-height pela altura da fonte (ascendente − descendente do hhea, (1984 + 494) / 2048 =
            // 1,21 em na Inter) vezes esta razão: com 1/1,21 as entrelinhas do CSS da trilha valem exatamente o que está escrito.
            'fontHeightRatio' => 2048 / 2288, // Arial: (1854 + 434) / 2048 do hhea
        ]);
        $dompdf = $pdf->getDomPDF();
        // Os quadros de cada página somem depois de desenhados: a posição dos marcadores é guardada durante o render
        // (begin_frame também roda para os invisíveis). Atributo próprio porque o rodapé fixo é copiado em cada página e as
        // cópias perdem o id.
        $marks = [];
        $dompdf->setCallbacks([['event' => 'begin_frame', 'f' => function (Frame $frame) use (&$marks) {
            $node = $frame->get_node();
            if ($node instanceof \DOMElement && in_array($id = $node->getAttribute('data-numero'), self::PAGE_MARKS, true) && ! isset($marks[$id])) {
                $text = $frame->get_first_child() ?? $frame;
                [$x, $y] = $text->get_position();
                $marks[$id] = ['x' => (float) $x, 'y' => (float) $y, 'text' => (string) $node->textContent, 'font' => $text->get_style()->font_family, 'size' => (float) $text->get_style()->font_size];
            }
        }]]);
        $dompdf->render();
        $this->pageNumbers($dompdf, $of, $marks);

        return (string) $dompdf->output();
    }

    /**
     * Números de página da trilha, só conhecidos depois do render: "Página X de Y …" sobre o
     * marcador invisível do rodapé (alinhado à direita, como ele) e "Y desta trilha" sobre o da linha Páginas (página 1),
     * cada um com a fonte, o tamanho e a posição do próprio marcador.
     *
     * @param  array<string, array{x: float, y: float, text: string, font: string, size: float}>  $marks
     */
    protected function pageNumbers(DompdfEngine $dompdf, string $of, array $marks): void
    {
        $footer = $marks['rodape'] ?? null;
        $count = $marks['total'] ?? null;
        $dompdf->getCanvas()->page_script(function (int $page, int $total, Canvas $canvas, FontMetrics $metrics) use ($footer, $count, $of) {
            if ($footer) {
                $text = "Página {$page} de {$total} {$of}";
                $right = $footer['x'] + $metrics->getTextWidth($footer['text'], $footer['font'], $footer['size']);
                $canvas->text($right - $metrics->getTextWidth($text, $footer['font'], $footer['size']), $footer['y'], $text, $footer['font'], $footer['size'], [0.341, 0.365, 0.435]);
            }
            if ($count && $page === 1) {
                $canvas->text($count['x'], $count['y'], "{$total} desta trilha", $count['font'], $count['size'], [0.055, 0.075, 0.184]);
            }
        });
    }

    /**
     * Une vários PDFs (conteúdos binários) num só, na ordem. O qpdf junta os arquivos sem refazer as páginas, e os mesmos
     * arquivos dão sempre o mesmo resultado. Sem ele, as páginas são importadas uma a uma.
     *
     * @param  iterable<string>  $contents  um gerador lê um arquivo por vez (dez de 25 MB não cabem juntos na memória)
     */
    public function merge(iterable $contents): string
    {
        $temps = $files = [];
        try {
            foreach ($contents as $c) {
                $t = $temps[] = $this->tempFile('odm');
                file_put_contents($t, $c);
                unset($c);
                $files[] = $temps[] = $this->prepare($t, strict: false);
            }
            $out = $temps[] = $this->tempFile('odj');
            $pages = array_merge(...array_map(fn (string $file) => [$file, '1-z'], $files));
            if (($qpdf = self::qpdf()) && $this->run([$qpdf, '--empty', '--object-streams=disable', '--deterministic-id', '--pages', ...$pages, '--', $out], [0, 3]) && filesize($out) > 0) {
                return (string) file_get_contents($out);
            }
            $pdf = $this->newPdf();
            foreach ($files as $file) {
                $count = $pdf->setSourceFile($file);
                for ($i = 1; $i <= $count; $i++) {
                    $this->importPage($pdf, $i);
                }
            }

            return $pdf->Output('', 'S');
        } finally {
            foreach ($temps as $t) {
                @unlink($t);
            }
        }
    }

    /**
     * Só algumas páginas de um PDF (números a partir de 1, na ordem dada), num PDF novo. Usado no Preencher com IA, que lê
     * só o começo e o fim dos documentos longos.
     *
     * @param  list<int>  $pages
     * @return array{pdf: string, total: int} o PDF com as páginas e o total de páginas do original
     */
    public function selectPages(string $content, ?array $pages = null): array
    {
        $pdf = $this->newPdf();
        $t = $this->tempFile('ods');
        file_put_contents($t, $content);
        try {
            $total = $pdf->setSourceFile($t);
            foreach ($pages ?? range(1, $total) as $i) {
                if ($i < 1 || $i > $total) {
                    continue;
                }
                $this->importPage($pdf, $i);
            }

            return ['pdf' => $pdf->Output('', 'S'), 'total' => $total];
        } finally {
            @unlink($t);
        }
    }

    protected function newPdf(): OdsFpdi
    {
        $pdf = new OdsFpdi('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetCreator('ODSign');

        return $pdf;
    }
}
