<?php

namespace App\Services\Billing;

use App\Support\Dates;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Cliente mínimo da API v3 do Asaas (sandbox ou produção). Valores em reais (decimal), datas aaaa-mm-dd. */
class AsaasClient
{
    public function __construct(protected ?string $key = null, protected ?string $environment = null) {}

    public static function fromConfig(): self
    {
        return new self(config('services.asaas.key'), config('services.asaas.environment', 'sandbox'));
    }

    public function configured(): bool
    {
        return (bool) $this->key;
    }

    public function baseUrl(): string
    {
        return $this->environment === 'production' ? 'https://api.asaas.com/v3' : 'https://api-sandbox.asaas.com/v3';
    }

    protected function http(): PendingRequest
    {
        if (! $this->key) {
            throw new RuntimeException('Integração Asaas não configurada.');
        }

        return Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->connectTimeout(10)->timeout(20)
            ->withHeaders(['access_token' => $this->key, 'User-Agent' => 'ODSign']);
    }

    /**
     * Toda falha vira RuntimeException com mensagem clara (exibida no painel), sem a API key: AsaasRequestException,
     * com o código HTTP (0 = sem resposta). Com `$uncertain`, falta de resposta (tempo esgotado, rede) e erro 5xx viram
     * AsaasUncertainException: o Asaas pode ter processado a requisição (ex.: cobrança no cartão), então quem chamou não
     * pode repetir às cegas.
     */
    protected function call(string $method, string $uri, array $data = [], ?int $timeout = null, bool $uncertain = false): array
    {
        try {
            $http = $this->http();
            $res = ($timeout ? $http->timeout($timeout) : $http)->{$method}($uri, $data);
        } catch (ConnectionException) {
            $message = 'Asaas: sem resposta do servidor (tempo esgotado ou rede indisponível). Tente novamente.';
            throw $uncertain ? new AsaasUncertainException($message) : new AsaasRequestException($message, 0);
        }
        if (! $res->successful()) {
            $message = 'Asaas: '.$this->hideKey($this->errorMessage($res));
            throw $uncertain && $res->serverError() ? new AsaasUncertainException($message) : new AsaasRequestException($message, $res->status());
        }
        $json = $res->json();

        return is_array($json) ? $json : [];
    }

    protected function errorMessage(Response $res): string
    {
        $errors = $res->json('errors');
        $msg = is_array($errors) ? collect($errors)->map(fn ($e) => is_array($e) ? ($e['description'] ?? null) : null)->filter()->implode(' ') : '';
        if ($msg !== '') {
            return $msg;
        }
        $status = $res->status();

        return match (true) {
            $status === 401 => 'API key inválida ou de outro ambiente (sandbox/produção) (HTTP 401).',
            $status === 403 => 'acesso negado para esta API key (HTTP 403).',
            $status === 404 => 'registro não encontrado no Asaas (HTTP 404).',
            $status === 429 => 'limite de requisições atingido; tente novamente em instantes (HTTP 429).',
            $status >= 500 => 'serviço indisponível no momento (HTTP '.$status.').',
            default => 'HTTP '.$status,
        };
    }

    protected function hideKey(string $message): string
    {
        return $this->key ? str_replace($this->key, '••••', $message) : $message;
    }

    /**
     * Confere a API key e o ambiente lendo os dados comerciais da conta (name, email), "Recuperar dados comerciais" da
     * referência da API v3. O antigo GET /myAccount não é documentado (DELETE /myAccount/ é a exclusão de subconta).
     */
    public function testConnection(): array
    {
        return $this->call('get', '/myAccount/commercialInfo/');
    }

    public function createCustomer(array $data): array
    {
        return $this->call('post', '/customers', $data);
    }

    /** PUT /customers/{id} ("Atualizar cliente existente"): só os campos enviados mudam. */
    public function updateCustomer(string $id, array $data): array
    {
        return $this->call('put', "/customers/{$id}", $data);
    }

    public function createSubscription(array $data): array
    {
        return $this->call('post', '/subscriptions', $data);
    }

    /**
     * Assinatura com cartão (dados do cartão e do titular enviados direto, sem tokenização). O Asaas valida o cartão e,
     * com vencimento hoje, já cobra a 1ª mensalidade. Tempo de 60 s (recomendação do Asaas) e resultado incerto em
     * caso de timeout: a assinatura pode ter sido criada lá (ver findSubscriptions por externalReference).
     */
    public function createCardSubscription(array $data): array
    {
        return $this->call('post', '/subscriptions', $data, 60, true);
    }

    /** GET /subscriptions com filtros (ex.: externalReference). */
    public function findSubscriptions(array $query): array
    {
        return $this->call('get', '/subscriptions', $query);
    }

    /** QR Code Pix da cobrança: encodedImage (PNG base64), payload (copia e cola) e expirationDate. */
    public function pixQrCode(string $paymentId): array
    {
        return $this->call('get', "/payments/{$paymentId}/pixQrCode");
    }

    /** Linha digitável do boleto: identificationField, nossoNumero e barCode. */
    public function identificationField(string $paymentId): array
    {
        return $this->call('get', "/payments/{$paymentId}/identificationField");
    }

    public function updateSubscription(string $id, array $data): array
    {
        return $this->call('put', "/subscriptions/{$id}", $data);
    }

    /**
     * Remove a assinatura: encerra a recorrência de vez e, segundo a documentação do Asaas, exclui as cobranças pendentes
     * ou vencidas dela (as pagas ficam). Resposta: {"deleted": true, "id": "sub_..."}.
     */
    public function cancelSubscription(string $id): array
    {
        return $this->call('delete', "/subscriptions/{$id}");
    }

    /** GET /subscriptions/{id} (traz "deleted"); usado para conferir uma remoção que ficou sem resposta. */
    public function getSubscription(string $id): array
    {
        return $this->call('get', "/subscriptions/{$id}");
    }

    /**
     * Remove a assinatura e só volta com ela fora: já removida ou inexistente (404) conta como feita. Recusa ou falta de
     * resposta lança, e quem chamou tenta de novo.
     */
    public function removeSubscription(string $id): void
    {
        $this->remove(fn () => $this->cancelSubscription($id), fn () => $this->getSubscription($id));
    }

    /** Remove a cobrança, com a mesma certeza de removeSubscription. */
    public function removePayment(string $id): void
    {
        $this->remove(fn () => $this->cancelPayment($id), fn () => $this->getPayment($id));
    }

    protected function remove(\Closure $delete, \Closure $read): void
    {
        try {
            $delete();
        } catch (AsaasRequestException $e) {
            if ($e->status === 404 || ($read()['deleted'] ?? false) === true) {
                return;
            }
            throw $e;
        }
    }

    public function createPayment(array $data): array
    {
        return $this->call('post', '/payments', $data);
    }

    public function getPayment(string $id): array
    {
        return $this->call('get', "/payments/{$id}");
    }

    /** PUT /payments/{id} ("Atualizar cobrança existente"): só os campos enviados mudam (ex.: value, description). */
    public function updatePayment(string $id, array $data): array
    {
        return $this->call('put', "/payments/{$id}", $data);
    }

    public function cancelPayment(string $id): array
    {
        return $this->call('delete', "/payments/{$id}");
    }

    public function receiveInCash(string $id, float $value): array
    {
        return $this->call('post', "/payments/{$id}/receiveInCash", ['paymentDate' => Dates::today(), 'value' => round($value, 2)]);
    }

    /** Cobranças da assinatura (até 100 por página: `limit`/`offset`). */
    public function subscriptionPayments(string $id, array $query = []): array
    {
        return $this->call('get', "/subscriptions/{$id}/payments", $query);
    }
}
