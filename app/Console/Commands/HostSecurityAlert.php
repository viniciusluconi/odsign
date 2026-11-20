<?php

namespace App\Console\Commands;

use App\Services\Notifications\PlatformAlerts;
use Illuminate\Console\Command;

class HostSecurityAlert extends Command
{
    protected $signature = 'odsign:security-alert {event}';

    protected $description = 'Registra um alerta da VPS na central do Superadmin';

    public function handle(PlatformAlerts $alerts): int
    {
        $event = $this->argument('event');
        if (! array_key_exists($event, PlatformAlerts::SECURITY_EVENTS)) {
            return self::INVALID;
        }

        return $alerts->security($event) > 0 ? self::SUCCESS : self::FAILURE;
    }
}
