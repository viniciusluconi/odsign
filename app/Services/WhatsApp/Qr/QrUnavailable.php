<?php

namespace App\Services\WhatsApp\Qr;

use RuntimeException;

/**
 * O código não saiu pelo WhatsApp por QR Code nem pela Cloud API (reserva): WhatsAppCodes tenta o mesmo código por SMS,
 * quando a finalidade tem SMS. A mensagem é para a pessoa.
 */
class QrUnavailable extends RuntimeException {}
