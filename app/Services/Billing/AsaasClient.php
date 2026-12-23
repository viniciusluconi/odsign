<?php

namespace App\Services\Billing;

use App\Support\Dates;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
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
     * com o código HTTP (0 = sem resposta). Com `$uncertain` (o que cria uma cobrança), falta de resposta (tempo esgotado,
     * rede) e erro 5xx viram AsaasUncertainException: o Asaas pode ter feito o que foi pedido, então quem chamou confere pela
     * referência antes de repetir.
     */
    protected function call(string $method, string $uri, array $data = [], ?int $timeout = null, bool $uncertain = false): array
    {
        try {
            $http = $this->http();
            $res = ($timeout ? $http->timeout($timeout) : $http)->{$method}($uri, $data);
        } catch (ConnectionException) {
            $message = 'Asaas: sem resposta do servidor (tempo esgotado ou rede indisponível).';
            throw $uncertain ? new AsaasUncertainException($message.' Confira antes de tentar de novo.') : new AsaasRequestException($message.' Tente novamente.', 0);
        }
        if (! $res->successful()) {
            $message = 'Asaas: '.$this->hideKey($this->errorMessage($res));
            throw $uncertain && $res->serverError() ? new AsaasUncertainException($message) : new AsaasRequestException($message, $res->status());
        }
        $json = $res->json();
        $json = is_array($json) ? $json : [];
        // Criado, mas sem dizer o quê: também precisa ser conferido.
        if ($uncertain && (! is_string($json['id'] ?? null) || $json['id'] === '')) {
            throw new AsaasUncertainException('Asaas: resposta sem o identificador do registro.');
        }

        return $json;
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

    /** @throws AsaasUncertainException sem resposta: ela pode ter sido criada (ver subscriptionsByReference) */
    public function createSubscription(array $data): array
    {
        return $this->call('post', '/subscriptions', $data, null, true);
    }

    /**
     * Assinatura com cartão (dados do cartão e do titular enviados direto, sem tokenização). O Asaas valida o cartão e,
     * com vencimento hoje, já cobra a 1ª mensalidade. Tempo de 60 s (recomendação do Asaas).
     *
     * @throws AsaasUncertainException sem resposta: ela pode ter sido criada, e o cartão, cobrado
     */
    public function createCardSubscription(array $data): array
    {
        return $this->call('post', '/subscriptions', $data, 60, true);
    }

    /**
     * Assinaturas do cliente com a nossa referência ("sub:ID"), as ativas primeiro: acha a que foi criada e ficou sem
     * resposta. As removidas não entram.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function subscriptionsByReference(string $customer, string $reference): Collection
    {
        return $this->byReference('/subscriptions', $customer, $reference)->sortBy(fn (array $s) => ($s['status'] ?? 'ACTIVE') === 'ACTIVE' ? 0 : 1)->values();
    }

    /** A cobrança avulsa do cliente com a nossa referência ("pay:ID"), ou null. */
    public function paymentByReference(string $customer, string $reference): ?array
    {
        return $this->byReference('/payments', $customer, $reference)->first();
    }

    /** @return Collection<int, array<string, mixed>> */
    protected function byReference(string $uri, string $customer, string $reference): Collection
    {
        $rows = $this->call('get', $uri, ['customer' => $customer, 'externalReference' => $reference])['data'] ?? [];

        return collect(is_array($rows) ? $rows : [])->filter(fn ($r) => is_array($r) && is_string($r['id'] ?? null) && $r['id'] !== '' && ($r['deleted'] ?? false) !== true
            && ($r['externalReference'] ?? null) === $reference && ($r['customer'] ?? $customer) === $customer)->values();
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
     * Muda o valor ou a forma de pagamento da assinatura e só volta com a mudança feita: sem resposta, confere lá se ela valeu.
     *
     * @throws AsaasRequestException
     */
    public function changeSubscription(string $id, array $data): void
    {
        try {
            $this->updateSubscription($id, $data);
        } catch (AsaasRequestException $e) {
            $there = $this->getSubscription($id);
            $done = (! isset($data['value']) || (is_numeric($there['value'] ?? null) && abs((float) $there['value'] - (float) $data['value']) < 0.005))
                && (! isset($data['billingType']) || ($there['billingType'] ?? null) === $data['billingType']);
            if (! $done) {
                throw $e;
            }
        }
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

    /**
     * Guarda o cartão do cliente, sem cobrar: devolve o código que vale por ele (creditCardToken), a bandeira e os 4 últimos dígitos.
     * Os dados do cartão e do titular vão direto, como em createCardSubscription. Tempo de 60 s (recomendação do Asaas).
     */
    public function tokenizeCard(array $data): array
    {
        return $this->call('post', '/creditCard/tokenizeCreditCard', $data, 60);
    }

    /**
     * Paga a cobrança com o cartão guardado do cliente dela. A recusa e a cobrança já paga respondem o mesmo erro: a situação da
     * cobrança (getPayment) é que diz.
     *
     * @throws AsaasUncertainException sem resposta: ela pode ter sido paga
     */
    public function payWithToken(string $id, string $token): array
    {
        return $this->call('post', "/payments/{$id}/payWithCreditCard", ['creditCardToken' => $token], 60, true);
    }

    /** @throws AsaasUncertainException sem resposta: ela pode ter sido criada (ver paymentByReference) */
    public function createPayment(array $data): array
    {
        return $this->call('post', '/payments', $data, null, true);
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
