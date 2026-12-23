<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\ErasedDocument;
use App\Services\Proofs\CompletionCertificate;
use App\Services\Proofs\Seal\PadesVerifier;
use App\Services\Proofs\Timestamp\TimestampAuthority;
use App\Services\Storage\DocumentStorage;
use App\Support\Dates;
use App\Support\Presenter;
use App\Support\ShortLink;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verificação pública (verificar.odsign.com.br, routes/verify.php): por hash SHA-256 ou envio do arquivo. Separa três respostas: correspondência de hash
 * (contrato final ou comprovante registrados), verificação do carimbo do tempo e verificação do selo. O documento original, de antes
 * das assinaturas, também é reconhecido, com o envelope em que foi concluído, mas não vale como documento assinado (match
 * original, valid false).
 * Com o arquivo enviado, carimbo e selo são conferidos de novo, agora, sobre os bytes recebidos.
 */
class VerifyController extends Controller
{
    /** Maior PDF que o envio aceita, em bytes: 25 MB ou o limite do PHP, se for menor. Acima dele, a página confere pelo SHA-256. */
    public static function uploadLimit(): int
    {
        return (int) min(25 * 1024 * 1024, UploadedFile::getMaxFilesize());
    }

    public function show(?string $hash = null): Response
    {
        // Código curto de verificação (comprovantes antigos): início do SHA-256 do contrato final em base62.
        if ($hash && ($prefix = ShortLink::verifyPrefix($hash))) {
            Tenant::clear();
            $hash = Envelope::query()->where('status', 'completed')->where('final_sha256', 'like', $prefix.'%')->value('final_sha256')
                ?? ErasedDocument::where('sha256', 'like', $prefix.'%')->value('sha256') ?? $hash;
        }

        return Inertia::render('Verify', ['result' => $hash ? $this->lookup($hash) : null, 'hash' => $hash, 'siteUrl' => self::siteUrl(), 'uploadLimit' => self::uploadLimit()]);
    }

    public function check(Request $request): Response
    {
        $size = 'Envie um PDF de até '.intdiv(self::uploadLimit(), 1024 * 1024).' MB. Para conferir um maior, cole o hash SHA-256 dele no campo abaixo.';
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:'.intdiv(self::uploadLimit(), 1024)]], [
            'file.required' => 'Escolha o PDF do documento assinado ou do comprovante.',
            'file.uploaded' => $size,
            'file.max' => $size,
            'file.mimes' => 'Envie o PDF do documento assinado ou do comprovante. No pacote (.zip), eles estão dentro: abra o arquivo antes.',
        ]);
        $path = $request->file('file')->getRealPath();
        $hash = hash_file('sha256', $path);

        return Inertia::render('Verify', ['result' => $this->lookup($hash, $path), 'hash' => $hash, 'siteUrl' => self::siteUrl(), 'uploadLimit' => self::uploadLimit()]);
    }

    /** "Verificado pelo ODSign — conheça": o site, com a campanha da verificação pública. */
    protected static function siteUrl(): ?string
    {
        return filled(config('site.domain')) ? 'https://'.config('site.domain').'/?utm_source=verificacao&utm_medium=pagina-de-verificacao&utm_campaign=verificado' : null;
    }

    protected function lookup(string $hash, ?string $uploaded = null): array
    {
        Tenant::clear();
        $hash = strtolower($hash);
        $valid = preg_match('/^[a-f0-9]{64}$/', $hash) === 1;
        $match = null;
        $sealed = false;
        $e = $valid ? Envelope::query()->where('final_sha256', $hash)->where('status', 'completed')->with(['recipients', 'proofs', 'sender'])->first() : null;
        if ($e) {
            $match = 'contract';
        } elseif ($valid && ($p = EnvelopeProof::where('kind', 'seal')->where('status', 'issued')->where('sha256', $hash)->first())) {
            $e = Envelope::query()->with(['recipients', 'proofs', 'sender'])->find($p->envelope_id);
            $match = $e ? 'certificate' : null;
            $sealed = true;
        } elseif ($valid && ($e = CompletionCertificate::find($hash)?->load(['recipients', 'proofs', 'sender']))) {
            $match = 'certificate';
        }

        $live = ['timestamp' => null, 'seal' => null];
        if ($uploaded) {
            $bytes = (string) file_get_contents($uploaded);
            if ($match === 'contract' && ($ts = $e->proof('timestamp')) && $ts->isIssued()) {
                try {
                    $r = app(TimestampAuthority::of($ts))->verifyFile(app(DocumentStorage::class)->get($ts->path), $uploaded);
                    $live['timestamp'] = ['ok' => $r['ok'], 'reason' => $r['reason']];
                } catch (\Throwable) {
                    // Armazenamento ou certificados da autoridade indisponíveis no servidor: a página pública não cai.
                    $live['timestamp'] = ['ok' => false, 'reason' => 'verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da autoridade inacessíveis no servidor). Tente de novo mais tarde.'];
                }
            }
            if ($match !== 'contract' && str_contains($bytes, '/ByteRange')) {
                $v = app(PadesVerifier::class)->verify($bytes);
                $live['seal'] = [
                    'ok' => $v['valid'], 'integrity' => $v['integrity'], 'covers_whole_file' => $v['covers_whole_file'], 'chain' => $v['chain'],
                    'development' => $v['development'], 'signed_at' => $v['signed_at'], 'errors' => $v['errors'],
                    'signer' => $v['signer'] ? ['subject_name' => $v['signer']['subject_name'], 'cnpj' => $v['signer']['cnpj'], 'issuer_name' => $v['signer']['issuer_name']] : null,
                ];
            }
        }

        if (! $e) {
            // Envelope excluído por quem enviou: o documento é o verdadeiro, e só isto ficou guardado.
            $erased = $valid ? ErasedDocument::find($hash) : null;
            $original = $valid && ! $erased ? $this->original($hash) : null;

            return ['valid' => false, 'match' => $erased ? 'erased' : ($original !== null ? 'original' : null), 'completed_on' => $erased ? Dates::date($erased->completed_on) : null,
                ...($original !== null ? ['file' => $uploaded !== null, ...$original] : []), 'live' => $live];
        }
        // As mesmas horas da trilha, no fuso de quem enviou, com ele escrito ao lado.
        $tz = $e->sender?->timezone ?: Dates::tz();
        $proofs = Presenter::proofs($e);
        // Página pública: sem motivos técnicos de falha (ficam na página do envelope, para quem tem acesso).
        foreach (['timestamp', 'seal'] as $k) {
            if ($proofs[$k]) {
                unset($proofs[$k]['last_error'], $proofs[$k]['attempts'], $proofs[$k]['last_attempt_at'], $proofs[$k]['sha256']);
            }
        }

        return [
            'valid' => true,
            'match' => $match,
            // Comprovante com o selo ICP-Brasil ou sem ele (o de antes de o selo sair, ou de um envelope sem selo).
            'sealed' => $sealed,
            'envelope_id' => strtoupper($e->id),
            'subject' => $e->subject,
            'completed_at' => $e->completed_at?->toIso8601String(),
            'timezone' => ['name' => $tz, 'label' => Trail::zoneLabel($tz, $e->completed_at)],
            'final_sha256' => $e->final_sha256,
            'signers' => $e->recipients->whereIn('status', ['completed', 'signed'])->filter(fn ($r) => $r->signs())
                ->map(fn ($r) => ['name' => $r->name, 'signed_at' => $r->signed_at?->toIso8601String(), 'method' => $r->methodLabel()])->values(),
            'timestamp' => $proofs['timestamp'],
            'seal' => $proofs['seal'],
            'live' => $live,
        ];
    }

    /**
     * O "SHA-256 original" impresso na trilha, o do arquivo de antes das assinaturas: o envelope concluído com ele, para comparar com
     * a trilha. Sem assunto nem nomes: quem tem o arquivo original não tem, por isso, o assinado. Com o mesmo arquivo em mais de um
     * envelope (envio em massa, modelo), só o reconhecimento, porque o número não diz qual deles é. Null: não é o de nenhum.
     *
     * @return array<string, mixed>|null
     */
    protected function original(string $hash): ?array
    {
        $found = Envelope::query()->where('original_sha256', $hash)->where('status', 'completed')->with(['recipients', 'sender'])->limit(2)->get();
        if ($found->count() !== 1) {
            return $found->isEmpty() ? null : [];
        }
        $e = $found->first();
        $tz = $e->sender?->timezone ?: Dates::tz();

        return [
            'envelope_id' => strtoupper($e->id),
            'completed_at' => $e->completed_at?->toIso8601String(),
            'timezone' => ['name' => $tz, 'label' => Trail::zoneLabel($tz, $e->completed_at)],
            'signatures' => $e->recipients->whereIn('status', ['completed', 'signed'])->filter(fn ($r) => $r->signs())->count(),
        ];
    }
}
