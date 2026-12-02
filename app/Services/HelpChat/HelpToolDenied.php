<?php

namespace App\Services\HelpChat;

/** Pedido do agente fora do que a pessoa pode ver ou fazer: volta ao agente como erro, com a explicação. */
class HelpToolDenied extends \RuntimeException {}
