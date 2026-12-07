<?php

namespace App\Services\Proofs\Timestamp;

/**
 * Reserva da FreeTSA (integração `digicert`, desligada até o Superadmin ligar). O servidor público da DigiCert só atende
 * por HTTP: a resposta vale pela assinatura, pela cadeia até a raiz e pelo nonce, conferidos como os da FreeTSA. O
 * certificado da TSA muda pelo menos a cada 15 meses e vem no próprio carimbo, por isso só a raiz fica guardada.
 */
class DigiCert extends TimestampAuthority
{
    public const KEY = 'digicert';

    public const NAME = 'DigiCert';

    public const SITE = 'https://www.digicert.com';
}
