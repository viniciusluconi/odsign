<?php

namespace App\Services\Proofs\Seal;

use App\Services\Proofs\OpenSsl;
use App\Support\Der;

/**
 * Abre um arquivo .pfx/.p12 em memória. Tenta a extensão OpenSSL do PHP e, quando o arquivo usa algoritmos
 * antigos (RC2/3DES, comuns em A1 da ICP-Brasil) que o OpenSSL 3 só lê com o provedor legado, o binário
 * `openssl pkcs12 -legacy` lendo da entrada padrão, com a senha por variável de ambiente (nada no disco nem na
 * linha de comando). Identifica a folha pela chave privada correspondente.
 */
class Pkcs12Reader
{
    public function __construct(protected OpenSsl $openssl) {}

    public function read(#[\SensitiveParameter] string $pfx, #[\SensitiveParameter] string $password): SealCredential
    {
        $certs = [];
        $keyPem = null;
        if (@openssl_pkcs12_read($pfx, $out, $password)) {
            $keyPem = $out['pkey'] ?? null;
            $certs = array_filter([$out['cert'] ?? null, ...($out['extracerts'] ?? [])]);
        } else {
            $errors = $this->drainErrors();
            $res = $this->openssl->run(['pkcs12', '-legacy', '-nodes', '-passin', 'env:ODS_P12_PASS'], $pfx, ['ODS_P12_PASS' => $password], 30);
            if ($res['code'] !== 0) {
                $all = strtolower($errors.' '.$res['stderr']);
                if (str_contains($all, 'mac verify') || str_contains($all, 'invalid password') || str_contains($all, 'maybe wrong password')) {
                    throw new SealValidationException('password', 'Senha incorreta para este arquivo .pfx/.p12.');
                }
                throw new SealValidationException('file', 'O arquivo não é um PKCS#12 (.pfx/.p12) válido ou está corrompido.');
            }
            if (preg_match('/-----BEGIN (?:RSA |EC |ENCRYPTED )?PRIVATE KEY-----.+?-----END (?:RSA |EC |ENCRYPTED )?PRIVATE KEY-----/s', $res['stdout'], $m)) {
                $keyPem = $m[0];
            }
            $certs = array_map(fn ($d) => Der::derToPem($d), Der::pemBlocks($res['stdout']));
        }
        if (! $keyPem || ! ($key = @openssl_pkey_get_private($keyPem))) {
            throw new SealValidationException('key', 'O arquivo não contém a chave privada do certificado.');
        }
        $leaf = null;
        $chain = [];
        foreach ($certs as $pem) {
            $der = Der::pemToDer($pem);
            if (! $leaf && @openssl_x509_check_private_key($pem, $key)) {
                $leaf = $der;
            } else {
                $chain[] = $der;
            }
        }
        if (! $leaf) {
            throw new SealValidationException('key', 'A chave privada do arquivo não corresponde a nenhum certificado dele.');
        }

        return new SealCredential($leaf, array_values(array_unique($chain)), $key);
    }

    protected function drainErrors(): string
    {
        $out = [];
        while ($e = openssl_error_string()) {
            $out[] = $e;
        }

        return implode(' ', $out);
    }
}
