<?php

namespace App\Services\Proofs;

use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Integration;
use App\Services\AuditLogger;
use App\Services\Proofs\Timestamp\DigiCert;
use App\Services\Proofs\Timestamp\FreeTsa;
use App\Services\Proofs\Timestamp\TimestampAuthority;
use App\Services\Proofs\Timestamp\TimestampToken;
use App\Services\Storage\DocumentStorage;
use Illuminate\Support\Facades\Cache;

/**
 * Carimbo do tempo sobre o contrato final já gravado: pela FreeTSA e, quando ela falha ou está desligada, pela
 * DigiCert (a reserva, se ligada). Sempre lê os bytes publicados (final_document_path)
 * e confere que o SHA-256 deles é o registrado no envelope e na prova antes de pedir o carimbo: nenhuma
 * retentativa carimba outra versão. A data do carimbo é a genTime informada pela autoridade (hora real da emissão,
 * mesmo quando o pedido sai horas depois da conclusão).
 */
class TimestampService
{
    public function __construct(protected FreeTsa $primary, protected DigiCert $reserve, protected DocumentStorage $storage, protected AuditLogger $audit) {}

    /** Com ao menos uma das duas autoridades ligada, há carimbo. */
    public static function enabled(): bool
    {
        return self::primaryEnabled() || self::reserveEnabled();
    }

    protected static function primaryEnabled(): bool
    {
        return (bool) Integration::active(FreeTsa::KEY);
    }

    public static function reserveEnabled(): bool
    {
        return (bool) Integration::active(DigiCert::KEY);
    }

    /**
     * Carimbo da FreeTSA ou, com ela desligada ou em qualquer falha dela, da reserva ligada. Com as duas falhando, vale tentar de novo se uma
     * das falhas for passageira.
     *
     * @return array{request: string, token: TimestampToken, authority: TimestampAuthority}
     */
    protected function stamp(string $digest): array
    {
        if (! self::primaryEnabled()) {
            return $this->reserve->stamp($digest) + ['authority' => $this->reserve];
        }
        try {
            return $this->primary->stamp($digest) + ['authority' => $this->primary];
        } catch (ProofException $e) {
            if (! self::reserveEnabled()) {
                throw $e;
            }
        }
        try {
            return $this->reserve->stamp($digest) + ['authority' => $this->reserve];
        } catch (ProofException $r) {
            throw new ProofException($e->getMessage().' Reserva: '.$r->getMessage(), $e->transient || $r->transient, $r);
        }
    }

    public function issue(EnvelopeProof $proof): EnvelopeProof
    {
        return Cache::lock("proofs:timestamp:{$proof->id}", 120)->block(30, function () use ($proof) {
            $proof->refresh();
            if ($proof->status === 'issued') {
                return $proof; // já emitido: preserva a prova existente
            }
            $envelope = Envelope::withoutGlobalScopes()->findOrFail($proof->envelope_id);
            if (! $envelope->final_document_path || $envelope->final_sha256 !== $proof->subject_sha256) {
                throw new ProofException('O contrato final do envelope não é a versão registrada para o carimbo.');
            }
            $bytes = $this->storage->get($envelope->final_document_path);
            $digest = hash('sha256', $bytes, true);
            if (! hash_equals($proof->subject_sha256, bin2hex($digest))) {
                throw new ProofException('O arquivo do contrato final no armazenamento não corresponde ao SHA-256 registrado.');
            }

            ['request' => $request, 'token' => $token, 'authority' => $authority] = $this->stamp($digest);

            $path = preg_replace('/\.pdf$/', '', $envelope->final_document_path).'.tsr';
            $this->storage->put($path, $token->response);
            $proof->forceFill([
                'status' => 'issued',
                'path' => $path,
                'sha256' => hash('sha256', $token->response),
                'issued_at' => $token->genTime,
                'verified_at' => now(),
                'last_error' => null,
                'next_attempt_at' => null,
                'meta' => [
                    'authority' => $authority::NAME,
                    'url' => $authority::url(),
                    'gen_time' => $token->genTimeRaw,
                    'serial' => $token->serialHex,
                    'policy' => $token->policyOid,
                    'hash_algorithm' => 'SHA-256',
                    'digest' => bin2hex((string) $token->digest),
                    'nonce' => $token->nonceHex,
                    'tsa_name' => $token->signerName(),
                    'tsa_fingerprint' => $token->signerFingerprint(),
                    'request_b64' => base64_encode($request),
                ],
            ])->save();
            $this->audit->log($envelope, 'timestamped', 'Carimbo do tempo emitido pela '.$authority::NAME.' (RFC 3161) para o contrato final em '.$token->genTime->format('d/m/Y H:i:s').' UTC · série '.strtoupper((string) $token->serialHex), null, [], $proof->subject_sha256);

            return $proof;
        });
    }

    /** Teste de uma integração (freetsa ou digicert): carimba um resumo de exemplo e confere a resposta (mesmo limite). */
    public function test(string $type): string
    {
        $digest = hash('sha256', 'Teste de carimbo do tempo do ODSign '.now()->toIso8601String().' '.bin2hex(random_bytes(8)), true);
        $authority = $type === DigiCert::KEY ? $this->reserve : $this->primary;
        ['token' => $token] = $authority->stamp($digest);

        return 'Carimbo de teste emitido e conferido: '.($token->signerName() ?? $authority::NAME).' · '.$token->genTime->format('d/m/Y H:i:s').' UTC · série '.strtoupper((string) $token->serialHex).' · política '.$token->policyOid.'.';
    }
}
