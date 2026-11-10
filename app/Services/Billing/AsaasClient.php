<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Cliente mínimo da API v3 do Asaas (sandbox ou produção). */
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

        return Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(20)
            ->withHeaders(['access_token' => $this->key, 'User-Agent' => 'OdSign']);
    }

    protected function call(string $method, string $uri, array $data = []): array
    {
        $res = $this->http()->{$method}($uri, $data);
        if (! $res->successful()) {
            $msg = collect($res->json('errors', []))->pluck('description')->implode(' ') ?: 'HTTP '.$res->status();
            throw new RuntimeException('Asaas: '.$msg);
        }

        return $res->json() ?? [];
    }

    public function testConnection(): array
    {
        return $this->call('get', '/myAccount');
    }

    public function createCustomer(array $data): array
    {
        return $this->call('post', '/customers', $data);
    }

    public function createSubscription(array $data): array
    {
        return $this->call('post', '/subscriptions', $data);
    }

    public function updateSubscription(string $id, array $data): array
    {
        return $this->call('put', "/subscriptions/{$id}", $data);
    }

    public function cancelSubscription(string $id): array
    {
        return $this->call('delete', "/subscriptions/{$id}");
    }

    public function createPayment(array $data): array
    {
        return $this->call('post', '/payments', $data);
    }

    public function cancelPayment(string $id): array
    {
        return $this->call('delete', "/payments/{$id}");
    }

    public function receiveInCash(string $id, float $value): array
    {
        return $this->call('post', "/payments/{$id}/receiveInCash", ['paymentDate' => now()->toDateString(), 'value' => $value]);
    }

    public function subscriptionPayments(string $id): array
    {
        return $this->call('get', "/subscriptions/{$id}/payments");
    }
}
