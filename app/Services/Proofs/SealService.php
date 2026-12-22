<?php

namespace App\Services\Proofs;

use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Pdf\PdfService;
use App\Services\Proofs\Seal\ChainValidator;
use App\Services\Proofs\Seal\PadesSigner;
use App\Services\Proofs\Seal\PadesVerifier;
use App\Services\Proofs\Seal\SealCredential;
use App\Services\Proofs\Seal\SealCredentialValidator;
use App\Services\Proofs\Seal\SealPolicies;
use App\Services\Proofs\Seal\SealValidationException;
use App\Services\Proofs\Seal\SealVault;
use App\Services\Storage\DocumentStorage;
use App\Support\Cnpj;
use App\Support\Der;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Selo eletrônico ICP-Brasil do ODSign: instala/substitui/remove o certificado da operadora (validando o novo
 * antes de trocar o ativo), testa com um PDF de exemplo e sela o comprovante de conclusão como última operação,
 * conferindo o arquivo selado antes de publicá-lo. Trocar ou remover o certificado só afeta selagens novas.
 */
class SealService
{
    public const TEST_SAMPLE_PATH = 'seal-tests/teste-selo.pdf';

    public function __construct(
        protected SealVault $vault,
        protected SealCredentialValidator $validator,
        protected ChainValidator $chains,
        protected PadesSigner $signer,
        protected PadesVerifier $verifier,
        protected DocumentStorage $storage,
        protected AuditLogger $audit,
    ) {}

    public static function enabled(): bool
    {
        return (bool) Integration::active('icp_seal') && SealCertificate::current()?->hasSecrets();
    }

    /**
     * Mostrar a marca ICP-Brasil nos PDFs assinados com o certificado da operadora (Superadmin › Integrações › Selo
     * ICP-Brasil). Desligada por padrão: a Resolução CG ICP-Brasil nº 82/2010 (art. 4º, § 2º) exige autorização
     * expressa do ITI para o uso da marca por instituições públicas ou privadas.
     */
    public static function showBrand(): bool
    {
        return filter_var(Integration::where('type', 'icp_seal')->first()?->credential('icp_brand') ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Dados do certificado para a trilha do documento assinado quando ele vai ser assinado com o certificado
     * ICP-Brasil da operadora (selo ativo, com certificado no cofre e dentro da validade); null quando não vai.
     *
     * @return array<string, mixed>|null
     */
    public function documentSeal(): ?array
    {
        $cert = static::enabled() ? SealCertificate::current() : null;
        if (! $cert || ($cert->not_after && $cert->not_after->isPast())) {
            return null;
        }

        return $this->sealInfo($cert) + ['brand' => static::showBrand()];
    }

    /**
     * Assina o documento assinado (documento + trilha) com o certificado ICP-Brasil da operadora, como a última
     * operação antes do SHA-256 (atualização incremental PAdES: os bytes anteriores ficam intactos), e confere o
     * resultado. Falha (cofre, cadeia, LCR, verificação) vira ProofException: quem chama conclui sem a assinatura.
     */
    public function sealDocument(string $pdf, Envelope $envelope): string
    {
        $cert = SealCertificate::current();
        if (! $cert?->hasSecrets()) {
            throw new ProofException('Nenhum certificado de selo ativo em Superadmin › Integrações.');
        }
        $credential = $this->freshCredential($cert);
        $info = ['name' => config('app.name', 'ODSign'), 'reason' => 'Assinatura digital ICP-Brasil do documento assinado do envelope '.strtoupper($envelope->id), 'location' => 'Brasil'];
        $signed = $this->signer->sign($pdf, $credential, $info, now(), array_filter([SealPolicies::signaturePolicyAttribute()]));
        $check = $this->verifier->verify($signed);
        if (! $check['valid'] || $check['signer']['fingerprint'] !== $cert->fingerprint_sha256) {
            throw new ProofException('O documento assinado não passou na verificação da assinatura: '.implode(' ', $check['errors']));
        }

        return $signed;
    }

    public static function operatorCnpj(): ?string
    {
        return Cnpj::digits(Integration::where('type', 'icp_seal')->first()?->credential('operator_cnpj')) ?? Cnpj::digits(config('proofs.seal.operator_cnpj'));
    }

    /**
     * Valida e instala um novo certificado. O ativo só é trocado depois de todas as conferências e de uma
     * selagem de teste verificada; se algo falhar, o certificado atual continua valendo.
     */
    public function install(#[\SensitiveParameter] string $pfx, #[\SensitiveParameter] string $password, User $by): SealCertificate
    {
        $result = $this->validator->validate($pfx, $password, self::operatorCnpj());
        $this->trial($result['credential']);
        $info = $result['info'];
        $secrets = $this->vault->protect($pfx, $password);

        $new = DB::transaction(function () use ($info, $result, $secrets, $by) {
            $previous = SealCertificate::where('status', 'active')->lockForUpdate()->get();
            foreach ($previous as $old) {
                $old->forceFill(['status' => 'replaced', 'pfx_ciphertext' => null, 'password_ciphertext' => null, 'retired_by' => $by->id, 'retired_at' => now()])->save();
            }
            $new = SealCertificate::create([
                'status' => 'active',
                'subject_name' => $info['subject_name'],
                'cnpj' => $info['cnpj'],
                'issuer_name' => $info['issuer_name'],
                'serial_hex' => $info['serial_hex'],
                'fingerprint_sha256' => $info['fingerprint'],
                'not_before' => $info['not_before'],
                'not_after' => $info['not_after'],
                'policy_oids' => $info['policy_oids'],
                'profile' => $result['profile'],
                'is_development' => $result['development'] || $result['profile'] === 'DEV',
                'key_type' => $info['key_type'],
                'chain_pem' => implode('', array_map(fn ($d) => Der::derToPem($d), [$info['der'], ...$result['chain']['intermediates']])),
                'checks' => $result['report'],
                'revocation_status' => $result['chain']['revocation'],
                'revocation_checked_at' => now(),
                'uploaded_by' => $by->id,
                'uploaded_at' => now(),
            ] + $secrets);
            ActivityLog::record($previous->isEmpty() ? 'seal_certificate_installed' : 'seal_certificate_replaced', $new, $this->publicChanges($new, $previous->first()), ($previous->isEmpty() ? 'Certificado de selo enviado: ' : 'Certificado de selo substituído por: ').$this->summary($new));

            return $new;
        });

        return $new;
    }

    public function remove(User $by): ?SealCertificate
    {
        return DB::transaction(function () use ($by) {
            $current = SealCertificate::where('status', 'active')->lockForUpdate()->latest('id')->first();
            if (! $current) {
                return null;
            }
            $current->forceFill(['status' => 'removed', 'pfx_ciphertext' => null, 'password_ciphertext' => null, 'retired_by' => $by->id, 'retired_at' => now()])->save();
            if ($i = Integration::where('type', 'icp_seal')->first()) {
                $i->forceFill(['active' => false])->save();
            }
            ActivityLog::record('seal_certificate_removed', $current, $this->publicChanges($current), 'Certificado de selo removido: '.$this->summary($current));

            return $current;
        });
    }

    /** Teste do botão "Testar selo": confere a credencial agora, sela um PDF de exemplo e verifica o resultado. */
    public function test(): string
    {
        $cert = SealCertificate::current();
        if (! $cert?->hasSecrets()) {
            throw new SealValidationException('vault', 'Envie o certificado de selo (.pfx/.p12) antes de testar.');
        }
        $credential = $this->freshCredential($cert);
        $result = $this->trial($credential);
        $this->storage->put(self::TEST_SAMPLE_PATH, $result['pdf']);

        return 'PDF de exemplo selado e verificado: '.$cert->subject_name.' (CNPJ '.Cnpj::format($cert->cnpj).'), cadeia '
            .implode(' › ', array_column($result['verification']['chain_path'] ?? [], 'subject'))
            .($result['verification']['development'] ? ' — CREDENCIAL DE DESENVOLVIMENTO (fictícia, não vale em produção)' : '').'.';
    }

    /**
     * Sela o comprovante do envelope. Mantém a versão do contrato (subject_sha256 = final_sha256) e nunca regrava
     * um comprovante já selado (a prova emitida é preservada).
     */
    public function sealEnvelope(EnvelopeProof $proof): EnvelopeProof
    {
        return Cache::lock("proofs:seal:{$proof->id}", 300)->block(30, function () use ($proof) {
            $proof->refresh();
            if ($proof->status === 'issued') {
                return $proof;
            }
            $envelope = Envelope::withoutGlobalScopes()->with(['proofs'])->findOrFail($proof->envelope_id);
            if ($envelope->status !== 'completed' || $envelope->final_sha256 !== $proof->subject_sha256) {
                throw new ProofException('O contrato final do envelope não é a versão registrada para o selo.');
            }
            if (! $envelope->final_document_path || ! hash_equals($proof->subject_sha256, hash('sha256', $this->storage->get($envelope->final_document_path)))) {
                throw new ProofException('O arquivo do contrato final no armazenamento não corresponde ao SHA-256 registrado.');
            }
            $cert = SealCertificate::current();
            if (! $cert?->hasSecrets()) {
                throw new ProofException('Nenhum certificado de selo ativo em Superadmin › Integrações.');
            }
            $credential = $this->freshCredential($cert);
            $at = now();
            $pdf = app(PdfService::class)->certificate($envelope, $this->sealInfo($cert));
            $signed = $this->signer->sign($pdf, $credential, $this->signatureInfo($envelope), $at, array_filter([SealPolicies::signaturePolicyAttribute()]));
            $check = $this->verifier->verify($signed);
            if (! $check['valid'] || $check['signer']['fingerprint'] !== $cert->fingerprint_sha256) {
                throw new ProofException('O comprovante selado não passou na verificação: '.implode(' ', $check['errors']));
            }
            $sha = hash('sha256', $signed);
            $path = "envelopes/{$envelope->account_id}/{$envelope->id}/comprovante-selado-".substr($sha, 0, 16).'.pdf';
            $this->storage->put($path, $signed);
            DB::transaction(function () use ($proof, $envelope, $path, $sha, $at, $cert, $check) {
                $proof->forceFill([
                    'status' => 'issued',
                    'path' => $path,
                    'sha256' => $sha,
                    'issued_at' => $at,
                    'verified_at' => now(),
                    'last_error' => null,
                    'next_attempt_at' => null,
                    'seal_certificate_id' => $cert->id,
                    'meta' => [
                        'subject_name' => $cert->subject_name,
                        'cnpj' => $cert->cnpj,
                        'issuer_name' => $cert->issuer_name,
                        'serial_hex' => $cert->serial_hex,
                        'fingerprint' => $cert->fingerprint_sha256,
                        'not_after' => $cert->not_after?->toIso8601String(),
                        'profile' => $cert->profile,
                        'development' => (bool) $check['development'],
                        'signature_policy' => SealPolicies::signaturePolicy()['label'] ?? 'PAdES baseline B-B',
                        'chain' => array_column($check['chain_path'] ?? [], 'subject'),
                        'unsealed_path' => $envelope->certificate_path,
                        'timestamp_status_at_seal' => $envelope->proof('timestamp')?->status,
                    ],
                ])->save();
                // O comprovante publicado passa a ser o selado (o sem selo fica guardado, sem link).
                $envelope->forceFill(['certificate_path' => $path])->saveQuietly();
            });
            $this->audit->log($envelope, 'sealed', 'Comprovante de conclusão selado com o selo eletrônico ICP-Brasil de '.$cert->subject_name.' (CNPJ '.Cnpj::format($cert->cnpj).')'.($check['development'] ? ' — credencial de desenvolvimento' : ''), null, [], $proof->subject_sha256);

            return $proof;
        });
    }

    /** Abre a credencial e confere de novo vigência, cadeia e revogação (LCR em cache por pouco tempo). */
    protected function freshCredential(SealCertificate $cert): SealCredential
    {
        try {
            $credential = $this->vault->open($cert);
        } catch (SealValidationException $e) {
            throw new ProofException($e->getMessage());
        }
        if ($cert->not_after && $cert->not_after->isPast()) {
            throw new ProofException('O certificado de selo expirou em '.$cert->not_after->format('d/m/Y').'. Envie um novo em Superadmin › Integrações.');
        }
        // As ACs conferidas na instalação ficam guardadas (chain_pem): um arquivo sem a cadeia não depende do repositório da AC.
        $chain = $this->chains->validate($credential->certificate, [...$credential->chain, ...Der::pemBlocks((string) $cert->chain_pem)], true);
        $cert->forceFill(['revocation_status' => $chain['revocation'], 'revocation_checked_at' => now()])->saveQuietly();
        if (! $chain['ok']) {
            // AC fora do ar ou LCR vencida: passageiro (tenta de novo); revogado ou cadeia inválida: falha.
            throw new ProofException((string) $chain['error'], $chain['transient']);
        }

        return $credential->withChain($chain['intermediates']);
    }

    /** @return array{pdf: string, verification: array} */
    protected function trial(SealCredential $credential): array
    {
        $sample = DomPdf::loadHTML('<html><head><style>@font-face { font-family: \'Arial\'; src: url(\''.resource_path('fonts/Arial-Regular.ttf').'\') format(\'truetype\'); } body { font-family: \'Arial\'; }</style></head><body><h1>ODSign — PDF de exemplo do selo</h1><p>Arquivo gerado em '.now()->format('d/m/Y H:i:s').' UTC para testar o selo eletrônico. Não é um documento válido.</p></body></html>')->setPaper('a4')->output();
        $signed = $this->signer->sign($sample, $credential, ['name' => 'ODSign', 'reason' => 'Teste do selo eletrônico'], now(), array_filter([SealPolicies::signaturePolicyAttribute()]));
        $verification = $this->verifier->verify($signed);
        if (! $verification['valid']) {
            throw new SealValidationException('trial', 'A selagem de teste não passou na verificação: '.implode(' ', $verification['errors']));
        }

        return ['pdf' => $signed, 'verification' => $verification];
    }

    protected function sealInfo(SealCertificate $cert): array
    {
        return ['subject_name' => $cert->subject_name, 'cnpj' => $cert->cnpj, 'issuer_name' => $cert->issuer_name, 'not_before' => $cert->not_before, 'not_after' => $cert->not_after, 'development' => $cert->is_development, 'policy' => SealPolicies::signaturePolicy()['label'] ?? null];
    }

    protected function signatureInfo(Envelope $envelope): array
    {
        return ['name' => config('app.name', 'ODSign'), 'reason' => 'Selo eletrônico ICP-Brasil do comprovante de conclusão do envelope '.strtoupper($envelope->id), 'location' => 'Brasil'];
    }

    protected function summary(SealCertificate $c): string
    {
        return trim($c->subject_name.' · CNPJ '.Cnpj::format($c->cnpj).' · emissor '.$c->issuer_name.' · válido até '.$c->not_after?->format('d/m/Y').' · SHA-256 '.substr((string) $c->fingerprint_sha256, 0, 16).'…'.($c->is_development ? ' · DESENVOLVIMENTO' : ''));
    }

    /** Só metadados públicos (nunca PFX nem senha). */
    protected function publicChanges(SealCertificate $new, ?SealCertificate $old = null): array
    {
        $pick = fn (SealCertificate $c) => collect($c->publicData())->only(['subject_name', 'cnpj', 'issuer_name', 'serial_hex', 'fingerprint_sha256', 'not_before', 'not_after', 'profile', 'is_development', 'status'])->all();

        return array_filter(['new' => $pick($new), 'old' => $old ? $pick($old) : null]);
    }
}
