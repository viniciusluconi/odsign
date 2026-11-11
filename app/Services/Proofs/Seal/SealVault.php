<?php

namespace App\Services\Proofs\Seal;

use App\Models\SealCertificate;
use Illuminate\Encryption\Encrypter;

/**
 * Cofre do PFX e da senha do selo: cifra com uma chave própria (SEAL_VAULT_KEY ou, sem ela, derivada da APP_KEY
 * por HKDF com contexto exclusivo, de modo que o Crypt genérico do app não abre esses valores). Só este serviço
 * decifra, e só para selar ou testar; nada decifrado é guardado, logado ou serializado.
 */
class SealVault
{
    public function __construct(protected Pkcs12Reader $reader) {}

    protected function encrypter(): Encrypter
    {
        $configured = (string) config('proofs.seal.vault_key');
        if ($configured !== '') {
            $key = base64_decode(str_starts_with($configured, 'base64:') ? substr($configured, 7) : $configured, true);
            if (! is_string($key) || strlen($key) !== 32) {
                throw new \RuntimeException('SEAL_VAULT_KEY deve ter 32 bytes em base64.');
            }
        } else {
            $app = (string) config('app.key');
            $raw = str_starts_with($app, 'base64:') ? base64_decode(substr($app, 7), true) : $app;
            if (! $raw) {
                throw new \RuntimeException('APP_KEY ausente: não é possível proteger o certificado do selo.');
            }
            $key = hash_hkdf('sha256', $raw, 32, 'odsign.icp-seal.vault.v1');
        }

        return new Encrypter($key, 'aes-256-gcm');
    }

    /** @return array{pfx_ciphertext: string, password_ciphertext: string} */
    public function protect(#[\SensitiveParameter] string $pfx, #[\SensitiveParameter] string $password): array
    {
        $e = $this->encrypter();

        return ['pfx_ciphertext' => $e->encryptString(base64_encode($pfx)), 'password_ciphertext' => $e->encryptString($password)];
    }

    /** Credencial do certificado (só no processo que sela). */
    public function open(SealCertificate $certificate): SealCredential
    {
        $pfx = $certificate->getRawOriginal('pfx_ciphertext');
        $pass = $certificate->getRawOriginal('password_ciphertext');
        if (! $pfx || ! $pass) {
            throw new SealValidationException('vault', 'O certificado do selo foi removido ou substituído.');
        }
        $e = $this->encrypter();
        try {
            $bytes = base64_decode($e->decryptString($pfx), true);
            $password = $e->decryptString($pass);
        } catch (\Throwable) {
            throw new SealValidationException('vault', 'Não foi possível abrir o cofre do selo (chave do cofre alterada?). Envie o certificado novamente.');
        }

        return $this->reader->read((string) $bytes, $password);
    }
}
