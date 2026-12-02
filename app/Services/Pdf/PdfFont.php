<?php

namespace App\Services\Pdf;

use TCPDF;

/**
 * Fonte do que o ODSign desenha nas páginas do documento (carimbo, rubricas, assinatura e texto dos campos) desde
 * 02/12/2026: a Arial (resources/fonts/tcpdf, gerada dos TTF de resources/fonts; licença assumida pelo dono), regular e
 * negrito, em subconjunto no PDF. A família se chama "odsarial" porque a TCPDF troca "arial" pela Helvetica embutida,
 * que não é incorporada. As fontes do próprio arquivo enviado não mudam.
 * A TCPDF ignora o que já foi registrado, então registrar antes de cada uso não custa nada.
 */
class PdfFont
{
    public const FAMILY = 'odsarial';

    public static function register(TCPDF $pdf): string
    {
        $pdf->AddFont(self::FAMILY, '', resource_path('fonts/tcpdf/odsarial.php'));
        $pdf->AddFont(self::FAMILY, 'B', resource_path('fonts/tcpdf/odsarialb.php'));

        return self::FAMILY;
    }
}
