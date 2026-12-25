<?php

namespace App\Services\Auth;

use RuntimeException;

/** O Google ou a Apple não respondeu e não há chaves guardadas: não dá para dizer se o token vale. */
class ProviderUnavailable extends RuntimeException {}
