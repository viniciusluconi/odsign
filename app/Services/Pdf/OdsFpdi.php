<?php

namespace App\Services\Pdf;

use setasign\Fpdi\Tcpdf\Fpdi;

/** FPDI/TCPDF sem o texto oculto "Powered by TCPDF" que a biblioteca injeta na última página. */
class OdsFpdi extends Fpdi
{
    public function __construct(...$args)
    {
        parent::__construct(...$args);
        $this->tcpdflink = false;
    }
}
