<?php

namespace App\Services\Firebase;

use RuntimeException;

/** O Firebase não respondeu (rede, erro dele ou chave recusada): quem chama usa a reserva, nunca tranca a pessoa fora. */
class FirebaseUnavailable extends RuntimeException {}
