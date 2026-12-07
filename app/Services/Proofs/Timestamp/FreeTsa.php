<?php

namespace App\Services\Proofs\Timestamp;

/** Autoridade principal do carimbo do tempo (raiz e certificado da TSA publicados em freetsa.org/files). */
class FreeTsa extends TimestampAuthority
{
    public const KEY = 'freetsa';

    public const NAME = 'FreeTSA';

    public const SITE = 'https://freetsa.org';
}
