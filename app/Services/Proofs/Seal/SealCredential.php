<?php

namespace App\Services\Proofs\Seal;

use App\Support\Der;

/**
 * Credencial do selo em memória (certificado, cadeia e chave privada), só durante a selagem ou a validação.
 * Não é serializável (nunca vai para fila, cache ou log) e não expõe a chave em dumps.
 */
final class SealCredential
{
    /** @param list<string> $chain certificados DER da cadeia (sem a folha) */
    public function __construct(
        public readonly string $certificate,
        public readonly array $chain,
        #[\SensitiveParameter] private readonly \OpenSSLAsymmetricKey $privateKey,
    ) {}

    public function sign(string $data): string
    {
        if (! openssl_sign($data, $signature, $this->privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Falha ao assinar com a chave do selo.');
        }

        return $signature;
    }

    /** Mesma chave com a cadeia completa (intermediárias obtidas pelo AIA na validação). */
    public function withChain(array $chain): self
    {
        return new self($this->certificate, array_values(array_unique($chain)), $this->privateKey);
    }

    public function keyType(): int
    {
        return (int) (openssl_pkey_get_details($this->privateKey)['type'] ?? -1);
    }

    public function matchesCertificate(): bool
    {
        return openssl_x509_check_private_key(Der::derToPem($this->certificate), $this->privateKey);
    }

    public function __serialize(): array
    {
        throw new \LogicException('A credencial do selo não pode ser serializada.');
    }

    public function __debugInfo(): array
    {
        return ['certificate' => hash('sha256', $this->certificate), 'chain' => count($this->chain), 'privateKey' => '[oculta]'];
    }
}
