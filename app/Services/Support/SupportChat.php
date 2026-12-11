<?php

namespace App\Services\Support;

use App\Models\User;

/**
 * Chat do atendimento (Libredesk) dentro do app: o widget da caixa do ODSign, com a pessoa já identificada pelo JWT que o
 * Libredesk confere com o segredo da caixa. O id externo leva a assinatura do ODSign (AtendeIdentity::externalIdFor), que
 * as ferramentas do assistente conferem: um contato criado à mão no Libredesk com o mesmo número não age como ninguém.
 * Sem o segredo, o chat abre como visitante e a pessoa se identifica pelo código no e-mail.
 */
class SupportChat
{
    /** Validade do JWT: cada página do app traz um novo. */
    private const JWT_TTL = 86400;

    /** @return array{baseURL: string, inboxID: string, userJWT: string|null}|null */
    public static function for(User $user): ?array
    {
        $widget = SupportAtende::enabled() ? SupportAtende::widget() : null;
        // O Superadmin também vê o chat (para falar com a equipe e conferir o atendimento), mas as ferramentas nunca agem
        // como ele (AtendeIdentity::eligible).
        if (! $widget || ! $user->account_id) {
            return null;
        }

        return ['baseURL' => $widget['url'], 'inboxID' => $widget['inbox'], 'userJWT' => $widget['secret'] !== '' ? self::jwt($user, $widget['secret']) : null];
    }

    /** Os campos que o Libredesk lê do token (cmd/chat.go): id externo, e-mail e nome. */
    public static function jwt(User $user, string $secret): string
    {
        [$first, $last] = array_pad(preg_split('/\s+/', trim((string) $user->name), 2) ?: [], 2, '');
        $now = time();
        $claims = array_filter([
            'external_user_id' => AtendeIdentity::externalIdFor($user),
            'email' => $user->email,
            'first_name' => $first,
            'last_name' => $last,
            'iat' => $now,
            'exp' => $now + self::JWT_TTL,
        ], fn ($v) => $v !== '' && $v !== null);
        $encode = fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $unsigned = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)).'.'
            .$encode(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $unsigned.'.'.$encode(hash_hmac('sha256', $unsigned, $secret, true));
    }
}
