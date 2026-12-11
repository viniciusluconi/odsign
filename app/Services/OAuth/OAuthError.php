<?php

namespace App\Services\OAuth;

use Illuminate\Http\JsonResponse;

/**
 * Recusa do servidor de autorização, em uma de três formas:
 * - page: cliente ou endereço de retorno inválidos no /oauth/authorize, mostrados numa página do ODSign, sem
 *   redirecionar (RFC 6749 §4.1.2.1);
 * - redirect: os demais erros da autorização, devolvidos ao aplicativo com error, error_description, state e iss;
 * - token: erros do /oauth/token, do /oauth/revoke e do /oauth/provision em JSON (RFC 6749 §5.2), com no-store.
 *
 * As descrições ficam em português e sem nomes internos; nunca levam código, token ou verificador.
 */
class OAuthError extends \RuntimeException
{
    public function __construct(
        public readonly string $kind,
        public readonly string $error,
        string $description,
        public readonly ?string $redirectUri = null,
        public readonly ?string $state = null,
        public readonly int $status = 400,
        public readonly bool $basic = false,
        /** Campos extras da resposta JSON (o motivo da recusa, para o aplicativo escolher o texto). */
        public readonly array $extra = [],
    ) {
        parent::__construct($description);
    }

    public static function page(string $description): self
    {
        return new self('page', 'invalid_request', $description);
    }

    public static function redirect(string $redirectUri, string $error, string $description, ?string $state): self
    {
        return new self('redirect', $error, $description, $redirectUri, $state);
    }

    public static function token(string $error, string $description, int $status = 400): self
    {
        return new self('token', $error, $description, status: $status);
    }

    /**
     * Recusa do /oauth/provision que não é erro do pedido: o e-mail já tem conta no ODSign. 409 com o `reason`, para o
     * aplicativo mandar a pessoa conectar pelo consentimento.
     *
     * @param  array<string, mixed>  $extra
     */
    public static function conflict(string $error, string $description, array $extra = []): self
    {
        return new self('token', $error, $description, status: 409, extra: $extra);
    }

    /** Cliente sem autenticação ou com segredo errado: 401 e, se veio pelo HTTP Basic, o WWW-Authenticate do Basic. */
    public static function client(bool $basic): self
    {
        return new self('token', 'invalid_client', 'Aplicativo não autenticado: confira o client_id e o client_secret.', status: 401, basic: $basic);
    }

    /** Endereço de volta ao aplicativo com o erro (só para kind = redirect). */
    public function redirectUrl(): string
    {
        return OAuthServer::returnUrl((string) $this->redirectUri, ['error' => $this->error, 'error_description' => $this->getMessage(), 'state' => $this->state]);
    }

    public function toResponse(): JsonResponse
    {
        $headers = OAuthServer::NO_STORE;
        if ($this->basic) {
            $headers['WWW-Authenticate'] = 'Basic realm="'.config('app.name').'", charset="UTF-8"';
        }

        return response()->json(['error' => $this->error, 'error_description' => $this->getMessage()] + $this->extra, $this->status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
