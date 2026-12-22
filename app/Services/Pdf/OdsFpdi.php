<?php

namespace App\Services\Pdf;

use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * FPDI/TCPDF sem o texto oculto "Powered by TCPDF" que a biblioteca injeta na última página e com os erros em exceção: o padrão
 * dela é encerrar o processo no meio, com a mensagem em inglês na tela.
 */
class OdsFpdi extends Fpdi
{
    public function __construct(...$args)
    {
        parent::__construct(...$args);
        $this->tcpdflink = false;
    }

    public function Error($msg): never
    {
        throw new \Exception('TCPDF: '.$msg);
    }
}
