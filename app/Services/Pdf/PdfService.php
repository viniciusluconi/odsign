<?php

namespace App\Services\Pdf;

use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Services\Notifier;
use App\Services\Storage\DocumentStorage;
use App\Support\Dates;
use App\Support\Hosting;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Carbon\CarbonInterface;
use Dompdf\Canvas;
use Dompdf\Dompdf as DompdfEngine;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use setasign\Fpdi\PdfReader\PageBoundaries;
use Symfony\Component\Process\Process;

class PdfService
{
    /** Marcadores invisíveis da trilha (data-numero) sobre os quais os números de página são desenhados. */
    protected const PAGE_MARKS = ['rodape', 'total'];

    public function __construct(protected DocumentStorage $storage) {}

    /** Reescreve o PDF sem object streams/criptografia para que o FPDI consiga importá-lo. */
    public function normalize(string $path): string
    {
        $qpdf = self::qpdf();
        if (! $qpdf) {
            return $path;
        }
        $out = $this->tempFile('odn');
        // Argumentos em lista (sem shell) pelo Symfony Process, fora do Process do Laravel (como o OpenSsl das provas).
        $process = new Process([$qpdf, '--decrypt', '--object-streams=disable', '--compress-streams=y', $path, $out], null, null, null, 120);
        try {
            $code = $process->run();
        } catch (\Throwable) {
            $code = -1;
        }

        // qpdf: 0 = ok, 3 = ok com avisos
        if (in_array($code, [0, 3], true) && is_file($out) && filesize($out) > 0) {
            return $out;
        }
        @unlink($out);

        return $path;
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

    /** @return array{pages:int, sizes: array<int, array{w: float, h: float}>} */
    public function inspect(string $path): array
    {
        $pdf = $this->newPdf();
        $count = $pdf->setSourceFile($path);
        $sizes = [];
        for ($i = 1; $i <= $count; $i++) {
            $s = $pdf->getTemplateSize($pdf->importPage($i));
            $sizes[] = ['w' => round($s['width'], 2), 'h' => round($s['height'], 2)];
        }

        return ['pages' => $count, 'sizes' => $sizes];
    }

    public function imageToPdf(string $path): string
    {
        [$w, $h] = getimagesize($path) ?: [595, 842];
        $pageW = 595.28;
        $pageH = 841.89;
        $scale = min(($pageW - 72) / $w, ($pageH - 72) / $h, 1);
        $pdf = $this->newPdf();
        $pdf->AddPage('P', [$pageW, $pageH]);
        $pdf->Image($path, ($pageW - $w * $scale) / 2, 36, $w * $scale, $h * $scale);
        $out = $this->tempFile('odi');
        $pdf->Output($out, 'F');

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
        // Quem rubricou todas as páginas (opção do remetente; um clique antes de assinar), na ordem do envelope.
        $initialers = $envelope->recipients
            ->filter(fn (Recipient $r) => $r->initialsAllPages() && $r->initialed_at && in_array($r->status, ['signed', 'completed'], true))
            ->sortBy([['routing_order', 'asc'], ['signed_at', 'asc']])->values();
        $tz = $envelope->sender?->timezone ?: Dates::tz();

        try {
            foreach ($envelope->documents as $doc) {
                $local = $temps[] = $this->storage->toTemp($doc->pdf_path);
                $count = $pdf->setSourceFile($local);
                $byPage = $envelope->fields->where('document_id', $doc->id)->groupBy('page');

                for ($i = 1; $i <= $count; $i++) {
                    $tpl = $pdf->importPage($i);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($tpl);

                    $stampRight = $envelope->envelope_id_stamping ? $this->stamp($pdf, $envelope, (float) $size['height']) : 0.0;
                    if ($initialers->isNotEmpty()) {
                        $this->initials($pdf, $initialers, (float) $size['width'], (float) $size['height'], $stampRight, $tz);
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
                // Com os links da trilha (verificação, termos, leis): o FPDI copia as anotações de URI da página.
                $tpl = $pdf->importPage($i, PageBoundaries::CROP_BOX, true, true);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }

            return $pdf->Output('', 'S');
        } finally {
            // Temporários apagados também quando a leitura do disco ou o FPDI falham no meio.
            foreach ($temps as $t) {
                @unlink($t);
            }
        }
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
     * Rubricas eletrônicas no canto inferior direito da página, uma por pessoa que rubricou, da direita para a esquerda e
     * na mesma linha de base do carimbo do envelope (subindo uma linha quando não cabem ao lado dele): as iniciais em
     * destaque e a data da rubrica, sem moldura (02/12/2026). A trilha diz quem rubricou e quando.
     *
     * @param  Collection<int, Recipient>  $people
     */
    protected function initials(OdsFpdi $pdf, Collection $people, float $pageWidth, float $pageHeight, float $stampRight, string $tz): void
    {
        PdfFont::register($pdf);
        $px = 0.75;
        $w = 78 * $px;
        $h = 34 * $px;
        $gap = 4;
        $right = $pageWidth - 18;
        $left = max(18.0, $stampRight + 8);
        $perRow = max(1, (int) floor(($right - $left + $gap) / ($w + $gap)));
        $paddings = $pdf->getCellPaddings();
        $pdf->setCellPaddings(0, 0, 0, 0);
        foreach ($people->values() as $i => $r) {
            $row = intdiv($i, $perRow);
            $col = $i % $perRow;
            $x = $right - ($col + 1) * $w - $col * $gap;
            $y = $pageHeight - 16 - $h - $row * ($h + $gap);
            if ($row > 0 && $x < 18) {
                $x = 18;
            }
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect($x, $y, $w, $h, 'F');
            $pdf->SetTextColor(14, 19, 47); // nanquim
            $pdf->SetFont(PdfFont::FAMILY, 'B', 12 * $px);
            $pdf->SetXY($x + 7 * $px, $y + 4 * $px);
            $pdf->Cell($w - 10 * $px, 15 * $px, $r->initialsText(), 0, 0, 'L', false, '', 1, false, 'T', 'M');
            $pdf->SetTextColor(87, 93, 111); // grafite
            $pdf->SetFont(PdfFont::FAMILY, '', 7 * $px);
            $pdf->SetXY($x + 7 * $px, $y + 20 * $px);
            $pdf->Cell($w - 10 * $px, 9 * $px, 'Rubrica '.$r->initialed_at->copy()->timezone($tz)->format('d/m/Y'), 0, 0, 'L', false, '', 1, false, 'T', 'M');
        }
        $pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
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
                $value = $field->value;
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
        $pdf = DomPdf::loadView($view, $data)->setPaper('a4')->setOption([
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

    /** Une vários PDFs (conteúdos binários) em um. */
    public function merge(array $contents): string
    {
        $pdf = $this->newPdf();
        $temps = [];
        try {
            foreach ($contents as $c) {
                $t = $temps[] = $this->tempFile('odm');
                file_put_contents($t, $c);
                $normalized = $this->normalize($t);
                if ($normalized !== $t) {
                    $temps[] = $normalized;
                }
                $count = $pdf->setSourceFile($normalized);
                for ($i = 1; $i <= $count; $i++) {
                    $tpl = $pdf->importPage($i);
                    $s = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($s['orientation'], [$s['width'], $s['height']]);
                    $pdf->useTemplate($tpl);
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
     * Só algumas páginas de um PDF (números a partir de 1, na ordem dada), num PDF novo. Usado no Envio com IA, que lê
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
                $tpl = $pdf->importPage($i);
                $s = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($s['orientation'], [$s['width'], $s['height']]);
                $pdf->useTemplate($tpl);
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
