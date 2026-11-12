<?php

namespace App\Services\Pdf;

use App\Models\Envelope;
use App\Models\Field;
use App\Services\Storage\DocumentStorage;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\File;

class PdfService
{
    public function __construct(protected DocumentStorage $storage) {}

    /** Reescreve o PDF sem object streams/criptografia para que o FPDI consiga importá-lo. */
    public function normalize(string $path): string
    {
        $qpdf = trim((string) @shell_exec('command -v qpdf 2>/dev/null'));
        if (! $qpdf) {
            return $path;
        }
        $out = $this->tempFile('odn');
        exec(escapeshellcmd($qpdf).' --decrypt --object-streams=disable --compress-streams=y '.escapeshellarg($path).' '.escapeshellarg($out).' 2>&1', $o, $code);

        // qpdf: 0 = ok, 3 = ok com avisos
        if (in_array($code, [0, 3], true) && is_file($out) && filesize($out) > 0) {
            return $out;
        }
        @unlink($out);

        return $path;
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
        $envelope->loadMissing(['documents', 'fields.recipient', 'recipients']);
        $pdf = $this->newPdf();
        $temps = [];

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

                    if ($envelope->envelope_id_stamping) {
                        $this->stamp($pdf, $envelope, (float) $size['height']);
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
                $tpl = $pdf->importPage($i);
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

    /** Carimbo do envelope no canto inferior esquerdo de cada página (caixa com o nome do sistema e o ID, como na Clicksign). */
    protected function stamp(OdsFpdi $pdf, Envelope $envelope, float $pageHeight): void
    {
        $name = (string) config('app.name', 'OdSign');
        $id = strtoupper($envelope->id);
        $pdf->SetFont('helvetica', 'B', 6);
        $w1 = $pdf->GetStringWidth($name);
        $pdf->SetFont('helvetica', '', 6);
        $w2 = $pdf->GetStringWidth($id);
        $x = 18;
        $h = 10;
        $y = $pageHeight - 16 - $h;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(228, 227, 228); // linha
        $pdf->SetLineWidth(0.5);
        $pdf->Rect($x, $y, $w1 + $w2 + 14, $h, 'DF');
        $pdf->SetTextColor(87, 93, 111); // grafite
        $pdf->SetFont('helvetica', 'B', 6);
        $pdf->Text($x + 4, $y + 2.4, $name);
        $pdf->SetFont('helvetica', '', 6);
        $pdf->Text($x + 10 + $w1, $y + 2.4, $id);
    }

    protected function drawField(OdsFpdi $pdf, Field $field): void
    {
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
                    // Moldura "Assinado por:" (identidade visual própria)
                    $pdf->SetDrawColor(47, 75, 227); // ultramar
                    $pdf->SetLineWidth(0.6);
                    $pdf->Line($x, $y + 2, $x, $y + $h - 2);
                    $pdf->Line($x, $y + 2, $x + 6, $y + 2);
                    $pdf->Line($x, $y + $h - 2, $x + 6, $y + $h - 2);
                    $pdf->SetFont('helvetica', 'B', 5);
                    $pdf->SetTextColor(14, 19, 47); // nanquim
                    if ($field->type === 'signature') {
                        $pdf->Text($x + 7, $y, 'Assinado por:');
                    }
                    $pdf->Image($img, $x + 3, $y + 6, $w - 6, $h - 12, 'PNG', '', '', true, 300, '', false, false, 0, 'CM');
                    if ($field->type === 'signature' && $recipient->signature_hash) {
                        $pdf->SetFont('helvetica', '', 5);
                        $pdf->Text($x + 7, $y + $h - 6, strtoupper($recipient->signature_hash).'...');
                    }
                } finally {
                    @unlink($img);
                }
                break;
            case 'checkbox':
            case 'radio':
                if (in_array($field->value, ['1', 'true', 'on', 'yes'], true)) {
                    $pdf->SetFont('zapfdingbats', '', min($w, $h));
                    $pdf->SetTextColor($r, $g, $b);
                    $pdf->Text($x, $y - 1, '4');
                }
                break;
            case 'approve':
            case 'decline':
                break;
            default:
                $value = $field->value;
                $pdf->SetFont($this->font($field->font), '', (int) $field->font_size);
                $pdf->SetTextColor($r, $g, $b);
                $pdf->SetXY($x, $y);
                $pdf->MultiCell($w, $h, $value, 0, 'L', false, 1, $x, $y, true, 0, false, true, $h, 'M', true);
        }
    }

    protected function font(?string $font): string
    {
        return match ($font) {
            'times' => 'times',
            'courier' => 'courier',
            default => 'helvetica',
        };
    }

    /**
     * Comprovante de conclusão (HTML → PDF). Com $seal (metadados públicos do certificado da operadora), é a
     * versão que vai receber o selo eletrônico logo em seguida; sem ele, a versão sem selo. O estado do carimbo
     * FreeTSA é o real no momento da geração (emitido, pendente ou não aplicado).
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

    /** HTML → PDF (DomPDF, A4) com fontes em subconjunto e "Página X de Y" no rodapé de cada página. */
    protected function layout(string $view, array $data, string $of): string
    {
        // A fonte da trilha (resources/fonts) gera métricas na primeira vez: a pasta de cache precisa existir.
        $fonts = storage_path('fonts');
        File::ensureDirectoryExists($fonts);
        $pdf = DomPdf::loadView($view, $data)->setPaper('a4')->setOption([
            'isFontSubsettingEnabled' => true, 'isRemoteEnabled' => false, 'fontDir' => $fonts, 'fontCache' => $fonts, 'chroot' => base_path(),
        ]);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('Trilha') ?? $metrics->getFont('DejaVu Sans');
        $label = "Página {PAGE_NUM} de {PAGE_COUNT} {$of}";
        $width = $metrics->getTextWidth("Página 88 de 88 {$of}", $font, 7.6);
        $dompdf->getCanvas()->page_text(595.28 - 40 - $width, 841.89 - 41, $label, $font, 7.6, [0.341, 0.365, 0.435]);

        return (string) $dompdf->output();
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

    protected function newPdf(): OdsFpdi
    {
        $pdf = new OdsFpdi('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetCreator('OdSign');

        return $pdf;
    }
}
