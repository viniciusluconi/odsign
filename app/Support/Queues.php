<?php

namespace App\Support;

/**
 * Filas do app. A default leva o que a pessoa espera (conclusão do envelope, e-mails, WhatsApp, SMS e push); a slow leva o
 * que pode levar minutos (selo do comprovante, carimbo do tempo, envio e anulação em massa), para um job demorado nunca
 * segurar um aviso; a webhooks leva as entregas aos sistemas dos clientes, que só andam com as outras vazias, para um servidor
 * que não responde não segurar o trabalho de outra conta. Workers: docker-compose.yml na VPS (dois, um deles só com a
 * default) e bootstrap/app.php na hospedagem compartilhada.
 */
final class Queues
{
    public const SLOW = 'slow';

    public const WEBHOOKS = 'webhooks';
}
