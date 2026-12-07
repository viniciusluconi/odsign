<?php

namespace App\Services\Proofs;

use App\Models\Envelope;
use App\Services\Pdf\PdfService;
use App\Services\Proofs\Timestamp\TimestampAuthority;
use App\Services\Storage\DocumentStorage;
use App\Support\Cnpj;
use App\Support\Downloads;
use App\Support\ShortLink;
use Illuminate\Support\Str;

/**
 * Arquivos de um envelope concluído para download. Os três oferecidos na tela: "Documento assinado" (o documento com a
 * trilha de assinaturas no fim, bytes exatos do SHA-256), "Documento original" (os PDFs enviados, antes de assinar) e
 * "Trilha completa (.zip)" (tudo: documento assinado, original, comprovante selado quando houver, .tsr do carimbo com
 * os certificados públicos e as instruções de verificação). Nada é recomposto: os PDFs saem como foram gravados.
 */
class ProofPackage
{
    /** Fim do nome do documento assinado, depois do nome do documento original. */
    public const SIGNED_SUFFIX = '-ODSign';

    public function __construct(protected DocumentStorage $storage) {}

    public static function slug(Envelope $e): string
    {
        return Str::slug($e->subject ?: 'documento') ?: 'documento';
    }

    /**
     * Nome do documento assinado: o do documento original sem a extensão (com vários, o primeiro, que também dá o nome
     * sugerido do envelope) mais "-ODSign.pdf". O carimbo do tempo leva o mesmo nome, com ".tsr".
     */
    public static function signedName(Envelope $e): string
    {
        $e->loadMissing('documents');

        return Downloads::safeName((string) $e->documents->first()?->baseName(), self::slug($e)).self::SIGNED_SUFFIX.'.pdf';
    }

    /**
     * O documento assinado já traz a trilha no fim (envelopes concluídos a partir da trilha no layout da Clicksign)?
     * Nos anteriores, o documento final só tem as assinaturas nos campos e a trilha fica no comprovante.
     */
    public static function hasTrail(Envelope $e): bool
    {
        $completed = $e->relationLoaded('auditEvents') ? $e->auditEvents->where('action', 'completed')->last() : $e->auditEvents()->where('action', 'completed')->latest('id')->first();

        return (bool) ($completed?->meta['trail'] ?? false);
    }

    /**
     * "Documento assinado" (documento + trilha). Com a trilha embutida, é o próprio contrato final. Nos envelopes
     * anteriores, o documento e o comprovante num PDF só, enquanto não há prova emitida (juntar os arquivos mudaria
     * os bytes carimbados e desfaria o selo; aí sai o contrato final e o resto fica no ZIP).
     *
     * @return array{content: string, name: string, type: string}|null
     */
    public function signed(Envelope $e): ?array
    {
        $e->loadMissing('proofs');
        $final = $this->file($e, 'final');
        if (! $final || ! $e->certificate_path || self::hasTrail($e) || $e->hasIssuedProofs()) {
            return $final;
        }

        return ['content' => app(PdfService::class)->merge([$final['content'], $this->storage->get($e->certificate_path)]), 'name' => $final['name'], 'type' => 'application/pdf'];
    }

    /** Download combinado nos links antigos do envelope, do signatário e da API. */
    public function combined(Envelope $envelope): ?array
    {
        return $envelope->hasIssuedProofs() ? $this->zip($envelope) : $this->signed($envelope);
    }

    /** "Documento original": os PDFs enviados, na ordem, antes de qualquer assinatura (o SHA-256 do original). */
    public function original(Envelope $e): ?array
    {
        $e->loadMissing('documents');
        if ($e->documents->isEmpty()) {
            return null;
        }
        $contents = $e->documents->map(fn ($d) => $this->storage->get($d->pdf_path))->all();

        return ['content' => count($contents) === 1 ? $contents[0] : app(PdfService::class)->merge($contents), 'name' => self::slug($e).'-original.pdf', 'type' => 'application/pdf'];
    }

    /** Download individual: final | certificate | timestamp. @return array{content: string, name: string, type: string}|null */
    public function file(Envelope $e, string $kind): ?array
    {
        $e->loadMissing('proofs');
        $slug = self::slug($e);

        return match ($kind) {
            'final' => $e->final_document_path ? ['content' => $this->storage->get($e->final_document_path), 'name' => self::signedName($e), 'type' => 'application/pdf'] : null,
            'certificate' => $e->certificate_path ? ['content' => $this->storage->get($e->certificate_path), 'name' => "{$slug}-certificado.pdf", 'type' => 'application/pdf'] : null,
            'timestamp' => ($p = $e->proof('timestamp')) && $p->isIssued() ? ['content' => $this->storage->get($p->path), 'name' => self::signedName($e).'.tsr', 'type' => 'application/timestamp-reply'] : null,
            default => null,
        };
    }

    /** ZIP com tudo o que foi emitido. @return array{content: string, name: string, type: string} */
    public function zip(Envelope $e): array
    {
        $e->loadMissing('proofs');
        $slug = self::slug($e);
        $final = $this->file($e, 'final') ?? throw new \RuntimeException('Envelope sem contrato final.');
        $cert = $this->file($e, 'certificate');
        $tsr = $this->file($e, 'timestamp');
        $seal = $e->proof('seal');

        $tmp = tempnam(sys_get_temp_dir(), 'odz');
        try {
            $zip = new \ZipArchive;
            if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Não foi possível montar o ZIP.');
            }
            $zip->addFromString($final['name'], $final['content']);
            if ($original = $this->original($e)) {
                $zip->addFromString($original['name'], $original['content']);
            }
            if ($cert) {
                $zip->addFromString($seal?->isIssued() ? "{$slug}-comprovante-selado.pdf" : "{$slug}-comprovante.pdf", $cert['content']);
            }
            if ($tsr) {
                $zip->addFromString($tsr['name'], $tsr['content']);
                foreach ($this->tsaFiles($e) as $name => $path) {
                    $zip->addFromString("verificacao/{$name}", (string) file_get_contents($path));
                }
            }
            $zip->addFromString('LEIA-ME.txt', $this->readme($e, $final, $tsr, $seal));
            $zip->close();

            return ['content' => (string) file_get_contents($tmp), 'name' => "{$slug}-trilha-completa.zip", 'type' => 'application/zip'];
        } finally {
            @unlink($tmp);
        }
    }

    /** Certificados públicos da autoridade que emitiu o carimbo: raiz e, quando guardado, o da TSA. @return array<string, string> */
    protected function tsaFiles(Envelope $e): array
    {
        $key = TimestampAuthority::of($e->proof('timestamp'))::KEY;

        return array_filter(["{$key}-cacert.pem" => config("proofs.{$key}.ca_file"), "{$key}-tsa.crt" => config("proofs.{$key}.tsa_cert")], fn ($path) => $path && is_file($path));
    }

    protected function readme(Envelope $e, array $final, ?array $tsr, $seal): string
    {
        $ts = $e->proof('timestamp');
        $tsa = TimestampAuthority::of($ts);
        $lines = [
            config('app.name', 'ODSign').' — arquivos do envelope '.strtoupper($e->id),
            str_repeat('=', 60),
            '',
            'Documento assinado'.(self::hasTrail($e) ? ' (documento + trilha de assinaturas no fim)' : '').': '.$final['name'],
            'SHA-256: '.$e->final_sha256,
            '(é o mesmo SHA-256 impresso no comprovante; confira com: sha256sum '.escapeshellarg('./'.$final['name']).')',
            '',
            'Documento original (antes das assinaturas): '.self::slug($e).'-original.pdf'.($e->documents->count() > 1 ? ' (os documentos juntos, na ordem do envelope)' : ''),
            ...$e->documents->map(fn ($d) => '  SHA-256 de "'.$d->name.'" como enviado: '.$d->sha256)->all(),
            '',
            'Comprovante de conclusão: a mesma trilha, com as provas de integridade (carimbo do tempo e selo).',
            '',
            'Carimbo do tempo'.($tsr ? ' — '.$tsa::NAME : '').' (RFC 3161), independente da ICP-Brasil:',
        ];
        if ($tsr && $ts) {
            array_push($lines,
                '  Emitido em '.$ts->issued_at?->copy()->timezone('UTC')->format('Y-m-d H:i:s').' UTC (genTime informado pela '.$tsa::NAME.'), série '.strtoupper((string) $ts->meta('serial')).'.',
                '  Verificação independente (OpenSSL):',
                '    openssl ts -verify -data '.escapeshellarg('./'.$final['name']).' -in '.escapeshellarg('./'.$tsr['name']).' -CAfile verificacao/'.$tsa::KEY.'-cacert.pem'.(isset($this->tsaFiles($e)[$tsa::KEY.'-tsa.crt']) ? ' -untrusted verificacao/'.$tsa::KEY.'-tsa.crt' : ''),
                '  Resultado esperado: "Verification: OK". Qualquer alteração no PDF faz a verificação falhar.',
            );
        } else {
            $lines[] = '  '.match ($ts?->status) {
                'pending' => 'Pendente: o carimbo ainda não foi emitido. Baixe o pacote de novo mais tarde.',
                'failed' => 'Não emitido: '.$ts->last_error,
                default => 'Não aplicado a este envelope.',
            };
        }
        $lines[] = '';
        $lines[] = 'Selo eletrônico ICP-Brasil do ODSign (no comprovante):';
        if ($seal?->isIssued()) {
            array_push($lines,
                '  '.$seal->meta('subject_name').' — CNPJ '.Cnpj::format($seal->meta('cnpj')).' — AC emissora: '.$seal->meta('issuer_name'),
                '  Selado em '.$seal->issued_at?->copy()->timezone('UTC')->format('Y-m-d H:i:s').' UTC. SHA-256 do comprovante selado: '.$seal->sha256,
                '  Confira a assinatura no leitor de PDF ou em https://validar.iti.gov.br.',
            );
            if ($seal->meta('development')) {
                $lines[] = '  ATENÇÃO: credencial de DESENVOLVIMENTO (fictícia), sem validade jurídica.';
            }
        } else {
            $lines[] = '  '.match ($seal?->status) {
                'pending' => 'Pendente.',
                'failed' => 'Não aplicado: '.$seal->last_error,
                default => 'Este comprovante não tem selo eletrônico.',
            };
        }
        $lines[] = '';
        $lines[] = 'Verificação on-line: '.ShortLink::verify($e->final_sha256);

        return implode("\r\n", $lines)."\r\n";
    }
}
