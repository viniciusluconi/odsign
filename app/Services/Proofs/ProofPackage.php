<?php

namespace App\Services\Proofs;

use App\Models\Envelope;
use App\Services\Storage\DocumentStorage;
use App\Support\Cnpj;
use Illuminate\Support\Str;

/**
 * Arquivos de um envelope concluído para download: contrato final original (bytes exatos), comprovante (selado,
 * quando houver) e o .tsr da FreeTSA, separados ou em ZIP com as instruções e os certificados públicos da
 * FreeTSA para a verificação independente. Nada é recomposto: os PDFs saem como foram gravados.
 */
class ProofPackage
{
    public function __construct(protected DocumentStorage $storage) {}

    public static function slug(Envelope $e): string
    {
        return Str::slug($e->subject ?: 'documento') ?: 'documento';
    }

    /** Download individual: final | certificate | timestamp. @return array{content: string, name: string, type: string}|null */
    public function file(Envelope $e, string $kind): ?array
    {
        $e->loadMissing('proofs');
        $slug = self::slug($e);

        return match ($kind) {
            'final' => $e->final_document_path ? ['content' => $this->storage->get($e->final_document_path), 'name' => "{$slug}-assinado.pdf", 'type' => 'application/pdf'] : null,
            'certificate' => $e->certificate_path ? ['content' => $this->storage->get($e->certificate_path), 'name' => "{$slug}-certificado.pdf", 'type' => 'application/pdf'] : null,
            'timestamp' => ($p = $e->proof('timestamp')) && $p->isIssued() ? ['content' => $this->storage->get($p->path), 'name' => "{$slug}-assinado.pdf.tsr", 'type' => 'application/timestamp-reply'] : null,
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
            if ($cert) {
                $zip->addFromString($seal?->isIssued() ? "{$slug}-comprovante-selado.pdf" : "{$slug}-comprovante.pdf", $cert['content']);
            }
            if ($tsr) {
                $zip->addFromString($tsr['name'], $tsr['content']);
                foreach (['cacert.pem' => config('proofs.freetsa.ca_file'), 'tsa.crt' => config('proofs.freetsa.tsa_cert')] as $name => $path) {
                    if ($path && is_file($path)) {
                        $zip->addFromString("verificacao/freetsa-{$name}", (string) file_get_contents($path));
                    }
                }
            }
            $zip->addFromString('LEIA-ME.txt', $this->readme($e, $final, $tsr, $seal));
            $zip->close();

            return ['content' => (string) file_get_contents($tmp), 'name' => "{$slug}-assinado.zip", 'type' => 'application/zip'];
        } finally {
            @unlink($tmp);
        }
    }

    protected function readme(Envelope $e, array $final, ?array $tsr, $seal): string
    {
        $ts = $e->proof('timestamp');
        $lines = [
            config('app.name', 'ODSign').' — arquivos do envelope '.strtoupper($e->id),
            str_repeat('=', 60),
            '',
            'Contrato final: '.$final['name'],
            'SHA-256: '.$e->final_sha256,
            '(é o mesmo SHA-256 impresso no comprovante; confira com: sha256sum "'.$final['name'].'")',
            '',
            'Carimbo do tempo independente — FreeTSA (RFC 3161), independente da ICP-Brasil:',
        ];
        if ($tsr && $ts) {
            array_push($lines,
                '  Emitido em '.$ts->issued_at?->copy()->timezone('UTC')->format('Y-m-d H:i:s').' UTC (genTime informado pela FreeTSA), série '.strtoupper((string) $ts->meta('serial')).'.',
                '  Verificação independente (OpenSSL):',
                '    openssl ts -verify -data "'.$final['name'].'" -in "'.$tsr['name'].'" -CAfile verificacao/freetsa-cacert.pem -untrusted verificacao/freetsa-tsa.crt',
                '  Resultado esperado: "Verification: OK". Qualquer alteração no PDF faz a verificação falhar.',
            );
        } else {
            $lines[] = '  '.match ($ts?->status) {
                'pending' => 'Pendente: a FreeTSA ainda não emitiu o carimbo. Baixe o pacote de novo mais tarde.',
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
        $lines[] = 'Verificação on-line: '.route('verify.show', $e->final_sha256);

        return implode("\r\n", $lines)."\r\n";
    }
}
