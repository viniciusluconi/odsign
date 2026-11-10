<?php

namespace App\Services\Storage;

use Illuminate\Support\Str;

/** Traduz erros do S3/compatíveis em mensagens claras e remove credenciais e o corpo XML das respostas. */
class StorageError
{
    /** Códigos de erro do S3 => mensagem. */
    public const CODES = [
        'InvalidAccessKeyId' => 'Access key inválida ou inexistente (InvalidAccessKeyId).',
        'SignatureDoesNotMatch' => 'Secret incorreto para esta access key (SignatureDoesNotMatch).',
        'NoSuchBucket' => 'Bucket não encontrado (NoSuchBucket). Confira o nome e a região.',
        'InvalidBucketName' => 'Nome de bucket inválido (InvalidBucketName).',
        'AuthorizationHeaderMalformed' => 'Região incorreta para este bucket (AuthorizationHeaderMalformed).',
        'PermanentRedirect' => 'O bucket está em outra região ou endpoint (PermanentRedirect). Confira a região.',
        'AccessDenied' => 'Acesso negado ao bucket (AccessDenied). A chave precisa de permissão para ler, gravar e apagar.',
        'RequestTimeTooSkewed' => 'Relógio do servidor fora de sincronia com o S3 (RequestTimeTooSkewed).',
    ];

    /** Trechos de falha de rede (cURL/Guzzle). */
    public const NETWORK = ['cURL error', 'Could not resolve host', 'Connection refused', 'Failed to connect', 'timed out', 'Connection timed out'];

    /** @param  array<int, string|null>  $secrets  valores que nunca podem aparecer na mensagem */
    public static function describe(\Throwable $e, array $secrets = []): string
    {
        $text = '';
        for ($x = $e; $x; $x = $x->getPrevious()) {
            $text .= ' '.$x->getMessage();
            if (method_exists($x, 'getAwsErrorCode') && ($code = $x->getAwsErrorCode())) {
                $text .= ' '.$code;
            }
        }
        foreach (self::CODES as $code => $message) {
            if (str_contains($text, $code)) {
                return $message;
            }
        }
        foreach (self::NETWORK as $needle) {
            if (stripos($text, $needle) !== false) {
                return 'Sem conexão com o servidor S3 (endpoint inacessível ou fora do ar).';
            }
        }

        return self::sanitize($e->getMessage(), $secrets) ?: 'Erro desconhecido no armazenamento.';
    }

    /** @param  array<int, string|null>  $secrets */
    public static function sanitize(string $text, array $secrets = []): string
    {
        $secrets = array_merge($secrets, [config('filesystems.disks.s3.key'), config('filesystems.disks.s3.secret')]);
        // Corpo XML da resposta (traz AWSAccessKeyId, StringToSign etc.).
        $text = (string) preg_replace('/\s*-?\s*(<\?xml|<Error>).*$/s', '', $text);
        $text = (string) preg_replace('/\b(AKIA|ASIA)[A-Z0-9]{12,}\b/', '••••', $text);
        foreach ($secrets as $s) {
            if (is_string($s) && strlen($s) >= 4) {
                $text = str_replace($s, '••••', $text);
            }
        }

        return Str::limit(trim($text), 300);
    }
}
