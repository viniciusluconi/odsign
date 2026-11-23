<?php

namespace App\Services\Pdf;

use TCPDF;

/**
 * Roboto na TCPDF (resources/fonts/tcpdf, geradas dos TTF de resources/fonts): regular e negrito, em subconjunto no PDF.
 * A TCPDF ignora o que já foi registrado, então registrar antes de cada uso não custa nada.
 */
class Roboto
{
    public const FAMILY = 'roboto';

    public static function register(TCPDF $pdf): string
    {
        $pdf->AddFont(self::FAMILY, '', resource_path('fonts/tcpdf/roboto.php'));
        $pdf->AddFont(self::FAMILY, 'B', resource_path('fonts/tcpdf/robotob.php'));

        return self::FAMILY;
    }
}
