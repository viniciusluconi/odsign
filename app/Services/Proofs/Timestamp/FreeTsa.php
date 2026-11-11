<?php

namespace App\Services\Proofs\Timestamp;

use App\Services\Proofs\EgressThrottle;
use App\Services\Proofs\OpenSsl;
use App\Services\Proofs\ProofException;
use App\Support\Der;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Carimbo do tempo RFC 3161 da FreeTSA (independente da ICP-Brasil). Só o resumo SHA-256 sai do servidor:
 * a requisição leva o digest binário dos bytes exatos do arquivo (nunca o hash do texto hexadecimal), um nonce
 * aleatório e certReq = true. A resposta é conferida contra a requisição original (situação, algoritmo, digest,
 * nonce, assinatura e cadeia até a raiz da FreeTSA) antes de ser aceita.
 */
class FreeTsa
{
    public function __construct(protected OpenSsl $openssl) {}

    public static function url(): string
    {
        return (string) config('proofs.freetsa.url', 'https://freetsa.org/tsr');
    }

    /** TimeStampReq DER: versão 1, messageImprint (SHA-256), nonce e certReq. */
    public function buildRequest(string $digest, string $nonce): string
    {
        if (strlen($digest) !== 32) {
            throw new \InvalidArgumentException('O resumo enviado à FreeTSA deve ser o SHA-256 binário (32 bytes).');
        }

        return Der::seq(
            Der::int(1),
            Der::seq(Der::algorithm(Der::OID_SHA256), Der::octet($digest)),
            Der::uint($nonce),
            Der::bool(true),
        );
    }

    /** Nonce de 64 bits positivo e sem zero à esquerda (representação DER estável). */
    public static function newNonce(): string
    {
        $n = random_bytes(8);
        $n[0] = chr((ord($n[0]) & 0x7F) | 0x40);

        return $n;
    }

    /**
     * Pede e confere o carimbo para o digest. Respeita o limite global (1 por segundo por IP de saída).
     *
     * @return array{request: string, token: TimestampToken}
     */
    public function stamp(string $digest): array
    {
        $nonce = self::newNonce();
        $request = $this->buildRequest($digest, $nonce);
        $response = EgressThrottle::freeTsa()->run(fn () => $this->post($request));

        return ['request' => $request, 'token' => $this->verifyResponse($response, $request, $digest, $nonce)];
    }

    protected function post(string $request): string
    {
        try {
            $res = Http::timeout(max(1, (int) config('proofs.freetsa.timeout', 15)))
                ->connectTimeout(max(1, (int) config('proofs.freetsa.connect_timeout', 5)))
                ->accept('application/timestamp-reply')
                ->withBody($request, 'application/timestamp-query')
                ->post(self::url());
        } catch (ConnectionException $e) {
            throw ProofException::transient('FreeTSA indisponível: sem conexão ou tempo esgotado.', $e);
        }
        if (! $res->successful()) {
            throw ProofException::transient('FreeTSA indisponível: respondeu HTTP '.$res->status().'.');
        }
        $type = strtolower(trim(explode(';', (string) $res->header('Content-Type'))[0]));
        if ($type !== 'application/timestamp-reply') {
            throw ProofException::transient('FreeTSA respondeu com conteúdo inesperado ('.($type ?: 'sem tipo').').');
        }

        return $res->body();
    }

    /** Confere a resposta contra a requisição enviada. */
    public function verifyResponse(string $response, string $request, string $digest, string $nonce): TimestampToken
    {
        $t = TimestampToken::parse($response);
        if (! $t->granted()) {
            $info = implode(', ', $t->failInfo);
            $why = 'FreeTSA recusou o carimbo (situação '.(TimestampToken::STATUS[$t->status] ?? $t->status).($info ? ": {$info}" : '').($t->statusText ? " — {$t->statusText}" : '').').';
            // Falha passageira do lado da TSA: tenta de novo; recusa do pedido em si: falha.
            throw new ProofException($why, $t->status === 3 || array_intersect($t->failInfo, ['timeNotAvailable', 'systemFailure', 'addInfoNotAvailable']) !== []);
        }
        if (! $t->token) {
            throw new ProofException('A resposta da FreeTSA não trouxe o token do carimbo.');
        }
        if ($t->version !== 1) {
            throw new ProofException('Versão do TSTInfo inesperada.');
        }
        if ($t->hashAlgorithmOid !== Der::OID_SHA256) {
            throw new ProofException('A FreeTSA carimbou outro algoritmo de resumo ('.$t->hashAlgorithmOid.'), não SHA-256.');
        }
        if (! hash_equals($digest, (string) $t->digest)) {
            throw new ProofException('O resumo carimbado não corresponde ao SHA-256 do arquivo enviado.');
        }
        if ($t->nonceHex !== Der::intHex($nonce)) {
            throw new ProofException('O nonce da resposta não corresponde ao da requisição (possível resposta repetida).');
        }

        $check = $this->openssl->withTempDir(function (string $dir) use ($request, $response) {
            file_put_contents("{$dir}/req.tsq", $request);
            file_put_contents("{$dir}/resp.tsr", $response);

            return $this->openssl->run(['ts', '-verify', '-queryfile', "{$dir}/req.tsq", '-in', "{$dir}/resp.tsr", ...$this->trustArgs()]);
        });
        if ($check['code'] !== 0 || ! str_contains($check['stdout'], 'Verification: OK')) {
            throw new ProofException('Assinatura ou cadeia do carimbo inválida: '.OpenSsl::reason($check['stderr'].$check['stdout']));
        }

        return $t;
    }

    /**
     * Verificação independente de um .tsr guardado contra os bytes de um arquivo (o openssl calcula o SHA-256
     * do arquivo) na data do carimbo (genTime), como qualquer pessoa faria com os arquivos do ZIP.
     *
     * @return array{ok: bool, reason: string|null, token: TimestampToken|null}
     */
    public function verifyFile(string $tsr, string $dataPath): array
    {
        try {
            $t = TimestampToken::parse($tsr);
        } catch (ProofException $e) {
            return ['ok' => false, 'reason' => $e->getMessage(), 'token' => null];
        }
        if (! $t->granted() || ! $t->token) {
            return ['ok' => false, 'reason' => 'O arquivo .tsr não contém um carimbo emitido.', 'token' => $t];
        }
        if (! hash_equals((string) $t->digest, hash_file('sha256', $dataPath, true))) {
            return ['ok' => false, 'reason' => 'O SHA-256 do arquivo não corresponde ao resumo carimbado: o arquivo foi alterado ou é outro.', 'token' => $t];
        }
        $check = $this->openssl->withTempDir(function (string $dir) use ($tsr, $dataPath, $t) {
            file_put_contents("{$dir}/resp.tsr", $tsr);

            return $this->openssl->run(['ts', '-verify', '-data', $dataPath, '-in', "{$dir}/resp.tsr", ...$this->trustArgs(), '-attime', (string) $t->genTime->getTimestamp()]);
        });
        $ok = $check['code'] === 0 && str_contains($check['stdout'], 'Verification: OK');

        return ['ok' => $ok, 'reason' => $ok ? null : 'Assinatura ou cadeia do carimbo inválida: '.OpenSsl::reason($check['stderr'].$check['stdout']), 'token' => $t];
    }

    /** @return list<string> */
    protected function trustArgs(): array
    {
        $ca = (string) config('proofs.freetsa.ca_file');
        $tsa = (string) config('proofs.freetsa.tsa_cert');
        if (! is_file($ca)) {
            throw new ProofException('Raiz da FreeTSA ausente no servidor ('.basename($ca).').');
        }

        return ['-CAfile', $ca, ...(is_file($tsa) ? ['-untrusted', $tsa] : [])];
    }

    /** Dados públicos para a verificação independente (impressões SHA-256 da raiz e do certificado da TSA). */
    public static function publicInfo(): array
    {
        $fp = function (?string $path) {
            if (! $path || ! is_file($path)) {
                return null;
            }
            $der = Der::pemToDer((string) file_get_contents($path));

            return strtoupper(implode(':', str_split(hash('sha256', $der), 2)));
        };

        return [
            'url' => self::url(),
            'ca_fingerprint' => $fp(config('proofs.freetsa.ca_file')),
            'tsa_fingerprint' => $fp(config('proofs.freetsa.tsa_cert')),
        ];
    }
}
