<?php

namespace App\Services\Proofs;

use App\Models\Document;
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
     * "Documento assinado" (documento + trilha): o contrato final como foi gravado, que é o que a verificação pública confere. Nos
     * envelopes concluídos até 12/11/2026, a trilha não está nele: vem no comprovante, dentro da Trilha completa.
     *
     * @return array{content: string, name: string, type: string}|null
     */
    public function signed(Envelope $e): ?array
    {
        return $this->file($e, 'final');
    }

    /** Download combinado nos links antigos do envelope, do signatário e da API. */
    public function combined(Envelope $envelope): ?array
    {
        return $envelope->hasIssuedProofs() ? $this->zip($envelope) : $this->signed($envelope);
    }

    /**
     * "Documento original": os PDFs enviados, na ordem, antes de qualquer assinatura. Com um documento, o próprio PDF; com
     * vários, o arquivo juntado no envio (keepOriginal), sempre os mesmos bytes. No rascunho, na correção que trocou
     * documentos e nos envelopes concluídos antes de 22/12/2026, junta na hora.
     */
    public function original(Envelope $e): ?array
    {
        $e->loadMissing('documents');
        if ($e->documents->isEmpty()) {
            return null;
        }
        $kept = self::originalPath($e, (string) $e->original_sha256);
        $content = match (true) {
            $e->documents->count() === 1 => $this->storage->get($e->documents->first()->pdf_path),
            $e->original_sha256 && $this->storage->exists($kept) => $this->storage->get($kept),
            default => $this->join($e),
        };

        return ['content' => $content, 'name' => self::slug($e).'-original.pdf', 'type' => 'application/pdf'];
    }

    /**
     * Fixa no envio o arquivo do "Documento original" e devolve o SHA-256 dele, o "SHA-256 original" da trilha, da tela e da
     * API: quem baixa o original confere o número. Com os mesmos documentos, o arquivo e o número não mudam.
     */
    public function keepOriginal(Envelope $e): string
    {
        $e->loadMissing('documents');
        if ($e->documents->count() === 1) {
            return $e->documents->first()->sha256 ?: hash('sha256', $this->storage->get($e->documents->first()->pdf_path));
        }
        if ($e->original_sha256 && $this->storage->exists(self::originalPath($e, $e->original_sha256))) {
            return $e->original_sha256;
        }
        $content = $this->join($e);
        $sha = hash('sha256', $content);
        $this->storage->put(self::originalPath($e, $sha), $content);

        return $sha;
    }

    /** Depois da correção que trocou documentos: o arquivo juntado antes sai, com o documento que a pessoa retirou dentro dele. */
    public function forgetOldOriginals(Envelope $e): void
    {
        $e->loadMissing('documents');
        $kept = $e->documents->count() > 1 ? self::originalPath($e, (string) $e->original_sha256) : null;
        foreach ($this->storage->disk()->files("envelopes/{$e->account_id}/{$e->id}") as $path) {
            if (str_starts_with(basename($path), 'original-') && $path !== $kept) {
                $this->storage->delete($path);
            }
        }
    }

    protected function join(Envelope $e): string
    {
        return app(PdfService::class)->merge($e->documents->lazy()->map(fn (Document $d) => $this->storage->get($d->pdf_path)));
    }

    /** O nome leva os documentos e o SHA-256 do arquivo: depois de trocar um documento na correção, o de antes não serve. */
    protected static function originalPath(Envelope $e, string $sha): string
    {
        $set = hash('sha256', $e->documents->map(fn (Document $d) => $d->id.' '.$d->sha256)->implode("\n"));

        return "envelopes/{$e->account_id}/{$e->id}/original-".substr($set, 0, 8).'-'.substr($sha, 0, 16).'.pdf';
    }

    /** Comprovante de conclusão: o publicado, com o nome que também vai no pacote. Todo comprovante entregue fica registrado. */
    protected function certificate(Envelope $e): array
    {
        $content = $this->storage->get($e->certificate_path);
        CompletionCertificate::remember($e, $content);

        return ['content' => $content, 'name' => self::slug($e).($e->proof('seal')?->isIssued() ? '-comprovante-selado.pdf' : '-comprovante.pdf'), 'type' => 'application/pdf'];
    }

    /** Download individual: final | certificate | timestamp. @return array{content: string, name: string, type: string}|null */
    public function file(Envelope $e, string $kind): ?array
    {
        $e->loadMissing('proofs');

        return match ($kind) {
            'final' => $e->final_document_path ? ['content' => $this->storage->get($e->final_document_path), 'name' => self::signedName($e), 'type' => 'application/pdf'] : null,
            'certificate' => $e->certificate_path ? $this->certificate($e) : null,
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
            $original = $this->original($e);
            if ($original) {
                $zip->addFromString($original['name'], $original['content']);
            }
            if ($cert) {
                $zip->addFromString($cert['name'], $cert['content']);
            }
            if ($tsr) {
                $zip->addFromString($tsr['name'], $tsr['content']);
                foreach ($this->tsaFiles($e) as $name => $path) {
                    $zip->addFromString("verificacao/{$name}", (string) file_get_contents($path));
                }
            }
            $zip->addFromString('LEIA-ME.txt', $this->readme($e, $final, $original, $tsr, $seal));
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

    protected function readme(Envelope $e, array $final, ?array $original, ?array $tsr, $seal): string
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
            ...($original ? $this->aboutOriginal($e, $original) : []),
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
                'failed' => 'Não emitido até a geração deste pacote.',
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
                'failed' => 'Não aplicado a este comprovante.',
                default => 'Este comprovante não tem selo eletrônico.',
            };
        }
        $lines[] = '';
        $lines[] = 'Verificação on-line: '.ShortLink::verify($e->final_sha256);

        return implode("\r\n", $lines)."\r\n";
    }

    /** @return list<string> */
    protected function aboutOriginal(Envelope $e, array $original): array
    {
        $sha = hash('sha256', $original['content']);
        $documents = $e->documents->map(fn (Document $d, int $i) => '  '.($i + 1).'. '.$d->name.' ('.$d->pages.' '.((int) $d->pages === 1 ? 'página' : 'páginas').')');

        return [
            'Documento original (antes das assinaturas): '.$original['name'].($documents->count() > 1 ? ' (os documentos juntos, na ordem do envelope)' : ''),
            ...($documents->count() > 1 ? $documents->all() : []),
            'SHA-256: '.$sha,
            // Até 22/12/2026 o número da trilha era o de uma montagem usada só no envio, que ninguém baixava.
            $sha === $e->original_sha256
                ? '(é o mesmo "SHA-256 original" impresso na trilha de assinaturas)'
                : '(o "SHA-256 original" impresso na trilha deste envelope é o da montagem usada no envio, não o deste arquivo)',
            'É o PDF mostrado a quem assinou, preparado a partir do arquivo enviado (que tem outro SHA-256).',
            '',
        ];
    }
}
