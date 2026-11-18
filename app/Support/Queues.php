<?php

namespace App\Support;

/**
 * Filas do app. A default leva o que a pessoa espera receber logo (e-mails, WhatsApp, SMS e push); a slow leva o que
 * pode levar minutos (selo ICP-Brasil, carimbo do tempo, webhooks de terceiros, mídia do WhatsApp, envio e anulação em
 * massa, jornadas e conversões), para um job demorado nunca segurar um aviso. A assistant é a da IA
 * (AnswerWhatsAppReply::QUEUE). Workers: docker-compose.yml na VPS e bootstrap/app.php na hospedagem compartilhada.
 */
final class Queues
{
    public const SLOW = 'slow';
}
