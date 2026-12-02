<?php

namespace App\Services\Mail;

use App\Models\User;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Support\Facades\URL;

/**
 * Descadastro em um clique dos avisos por e-mail ao remetente (concluído, recusado, visualizado): link assinado no
 * rodapé (e List-Unsubscribe no envio pelo SMTP). Confirmar desliga só aquele aviso por e-mail; o sino continua.
 */
class Unsubscribe
{
    public static function url(User $user, string $type): string
    {
        return rtrim((string) config('app.url'), '/').URL::signedRoute('email.unsubscribe', ['user' => $user->id, 'type' => $type], null, false);
    }

    public static function label(string $type): string
    {
        return NotificationCatalog::definition($type)['label'] ?? 'este aviso';
    }

    public static function apply(User $user, string $type): void
    {
        $prefs = $user->notification_preferences ?? [];
        data_set($prefs, 'email.'.str_replace('.', ':', $type), false);
        $user->forceFill(['notification_preferences' => $prefs])->save();
    }
}
