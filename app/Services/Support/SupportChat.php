<?php

namespace App\Services\Support;

use App\Models\Integration;
use App\Models\User;
use App\Services\WhatsApp\ChatwootForwarder;

/**
 * Chat com a equipe dentro do app (08/12/2026): o widget do Chatwoot, carregado só quando a pessoa abre. Precisa da
 * integração Chatwoot ligada e do código do widget. A pessoa só vai identificada com a chave de identidade da caixa, que
 * assina o identificador; sem a chave, o chat pergunta nome e e-mail, porque um identificador sem assinatura deixaria
 * qualquer um abrir a conversa de outra pessoa.
 */
class SupportChat
{
    /** @return array{url: string, code: string, user: array{id: string, hash: string, name: string, email: string}|null}|null */
    public static function for(User $user): ?array
    {
        $c = Integration::active(ChatwootForwarder::TYPE)?->credentials ?? [];
        $url = rtrim(trim((string) ($c['url'] ?? '')), '/');
        $code = trim((string) ($c['widget_code'] ?? ''));
        if ($url === '' || $code === '') {
            return null;
        }
        $key = trim((string) ($c['identity_key'] ?? ''));
        $id = 'odsign-'.$user->id;

        return [
            'url' => $url,
            'code' => $code,
            'user' => $key === '' ? null : ['id' => $id, 'hash' => hash_hmac('sha256', $id, $key), 'name' => $user->name, 'email' => $user->email],
        ];
    }
}
