<?php

namespace App\Support;

/**
 * Filas do app. A default leva o que a pessoa espera (conclusão do envelope, e-mails, WhatsApp, SMS e push); a slow leva o
 * que pode levar minutos (selo do comprovante, carimbo do tempo, webhooks de terceiros, envio e anulação em massa), para um
 * job demorado nunca segurar um aviso. Workers: docker-compose.yml na VPS (dois, um deles só com a default) e
 * bootstrap/app.php na hospedagem compartilhada.
 */
final class Queues
{
    public const SLOW = 'slow';
}
