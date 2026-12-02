<?php

namespace App\Http\Controllers;

use App\Jobs\SyncMailInbox;
use App\Models\User;
use App\Services\Mail\MailApi;
use App\Services\Mail\Unsubscribe;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Rotas públicas do e-mail: descadastro em um clique (GET mostra a confirmação; POST desliga o aviso, inclusive o
 * One-Click do RFC 8058) e o webhook de mensagem recebida da Mail API da Hostinger (segredo como Bearer; o corpo não é
 * usado: o aviso só enfileira a leitura da caixa).
 */
class MailPublicController extends Controller
{
    /** Avisos ao remetente que têm e-mail e podem ser desligados pelo link. */
    public const TYPES = ['envelope.completed', 'envelope.declined', 'envelope.viewed'];

    public function form(Request $request, User $user, string $type): Response
    {
        if (! $request->hasValidRelativeSignature() || ! in_array($type, self::TYPES, true)) {
            return $this->page('Link inválido', '<p>Este link de descadastro não é válido. Você pode escolher os avisos em Configurações › Preferências de notificação.</p>', 400);
        }
        $label = e(Unsubscribe::label($type));
        $action = e($request->getRequestUri());

        return $this->page('Parar de receber por e-mail', '<p>Confirme para não receber mais por e-mail o aviso <strong>'.$label.'</strong>. Ele continua no sino do ODSign.</p>'
            .'<form method="post" action="'.$action.'"><button type="submit">Parar de receber</button></form>'
            .'<p class="muted">Para escolher outros avisos, acesse Configurações › Preferências de notificação.</p>');
    }

    public function apply(Request $request, User $user, string $type): Response
    {
        if (! $request->hasValidRelativeSignature() || ! in_array($type, self::TYPES, true)) {
            return $this->page('Link inválido', '<p>Este link de descadastro não é válido.</p>', 400);
        }
        Unsubscribe::apply($user, $type);

        return $this->page('Pronto', '<p>Você não vai mais receber por e-mail o aviso <strong>'.e(NotificationCatalog::definition($type)['label']).'</strong>. Para ligar de novo, acesse Configurações › Preferências de notificação.</p>');
    }

    public function webhook(Request $request): Response
    {
        $secret = MailApi::webhookSecret();
        $given = (string) $request->bearerToken();
        if (! $secret || $given === '' || ! hash_equals($secret, $given)) {
            return response('', 401);
        }
        MailApi::updateInbox(['lastWebhookAt' => now()->toIso8601String()]);
        try {
            SyncMailInbox::dispatch();
        } catch (\Throwable $e) {
            Log::warning('E-mail: leitura da caixa não enfileirada pelo webhook', ['error' => $e->getMessage()]);
        }

        return response('', 202);
    }

    private function page(string $title, string $body, int $status = 200): Response
    {
        $t = e($title);
        $html = <<<HTML
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>{$t} · ODSign</title>
<style>body{margin:0;background:#f4f5f8;font-family:Inter,Arial,sans-serif;color:#0E132F}main{max-width:460px;margin:12vh auto;padding:32px;background:#fff;border-radius:16px;box-shadow:0 1px 3px rgba(14,19,47,.08)}h1{font-size:22px;font-weight:600;margin:0 0 16px}p{font-size:15px;line-height:24px;margin:0 0 16px}.muted{color:#5b6075;font-size:13px;line-height:20px}button{background:#0E132F;color:#fff;border:0;border-radius:10px;padding:12px 20px;font:500 14px Inter,Arial,sans-serif;cursor:pointer;margin:0 0 16px}.brand{font-weight:700;margin:0 0 24px;font-size:18px}</style></head>
<body><main><p class="brand">ODSign</p><h1>{$t}</h1>{$body}</main></body></html>
HTML;

        return response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
