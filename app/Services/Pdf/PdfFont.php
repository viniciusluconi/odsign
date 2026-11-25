<?php

namespace App\Services\Pdf;

use TCPDF;

/**
 * Fonte do que o ODSign desenha nas páginas do documento (carimbo, rubricas, selo e texto dos campos) desde 25/11/2026:
 * a Arimo (resources/fonts/tcpdf, gerada dos TTF de resources/fonts), a versão aberta da Arial, com as mesmas larguras;
 * regular e negrito, em subconjunto no PDF. As fontes do próprio arquivo enviado não mudam.
 * A TCPDF ignora o que já foi registrado, então registrar antes de cada uso não custa nada.
 */
class PdfFont
{
    public const FAMILY = 'arimo';

    public static function register(TCPDF $pdf): string
    {
        $pdf->AddFont(self::FAMILY, '', resource_path('fonts/tcpdf/arimo.php'));
        $pdf->AddFont(self::FAMILY, 'B', resource_path('fonts/tcpdf/arimob.php'));

        return self::FAMILY;
    }
}
