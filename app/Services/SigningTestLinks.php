<?php

namespace App\Services;

use App\Models\Envelope;
use App\Models\EnvelopeCertificate;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Identity\IdDocumentService;
use App\Services\Pdf\PdfFont;
use App\Services\Storage\DocumentStorage;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use TCPDF;

/**
 * Links públicos de teste da assinatura (`php artisan signing:test-links`, 22/12/2026): um envelope de verdade para cada
 * forma com câmera (documento pessoal e selfie com documento), pela mesma página, regras e conferência das fotos de quem
 * recebe um convite. A única diferença na tela é o ícone Começar de novo, que devolve o envelope ao que era no envio
 * (restart). Nenhum aviso sai destes envelopes: e-mail, sino e webhook (envelopes.test_link).
 */
class SigningTestLinks
{
    /** @var array<string, string> forma de autenticação => assunto do envelope */
    public const KINDS = [
        'document' => 'Contrato de teste — Documento pessoal',
        'selfie' => 'Contrato de teste — Selfie com documento',
    ];

    /** Validade do link, renovada a cada recomeço. */
    public const DAYS = 365;

    /** Destinatário fictício (example.com não recebe e-mail, RFC 2606; e nenhum aviso sai do envelope de teste). */
    protected const NAME = 'Pessoa de Teste';

    protected const EMAIL = 'teste@example.com';

    public function __construct(
        protected EnvelopeService $envelopes,
        protected IdDocumentService $identity,
        protected DocumentStorage $storage,
    ) {}

    /**
     * Os dois links, criando o que faltar em nome de $sender (o link anulado ou excluído pelo remetente sai novo).
     *
     * @return array<string, string> forma de autenticação => endereço
     */
    public function ensure(User $sender): array
    {
        $urls = [];
        foreach (array_keys(self::KINDS) as $kind) {
            Tenant::clear();
            $r = $this->find($sender, $kind) ?? $this->create($sender, $kind);
            $token = $r->shareToken();
            $this->renew($r);
            $urls[$kind] = $r->signingUrl($token);
        }

        return $urls;
    }

    /**
     * Começar de novo: apaga as fotos, o CPF, o aceite, a assinatura, o documento assinado, as provas e a trilha desta
     * rodada; o link é o mesmo.
     *
     * @throws ValidationException enquanto o documento assinado está sendo gerado
     */
    public function restart(Recipient $r): void
    {
        abort_unless((bool) $r->envelope?->test_link, 404);
        $e = DB::transaction(function () use ($r) {
            $e = Envelope::withoutGlobalScopes()->whereKey($r->envelope_id)->lockForUpdate()->firstOrFail();
            // A conclusão roda logo depois da resposta e lê as fotos: recomeçar no meio a deixaria sem elas.
            if ($e->isInProgress() && $r->fresh()->isDone()) {
                throw ValidationException::withMessages(['restart' => 'O documento assinado está sendo gerado. Tente de novo em instantes.']);
            }
            // Anulado ou em correção pelo remetente: quem manda no envelope é ele.
            abort_unless(in_array($e->status, ['sent', 'delivered', 'completed', 'declined'], true), 404);

            $this->identity->restart($r);
            $e->proofs()->withoutGlobalScopes()->delete();
            EnvelopeCertificate::where('envelope_id', $e->id)->delete();
            $e->auditEvents()->whereNotIn('action', ['created', 'sent'])->delete();
            $r->forceFill([
                'status' => 'sent',
                ...array_fill_keys([
                    'delivered_at', 'consent_at', 'signed_at', 'declined_at', 'decline_reason', 'signed_ip', 'signed_user_agent',
                    'signature_type', 'signature_path', 'initials_path', 'signature_hash', 'tax_id', 'initialed_at',
                ], null),
            ])->save();
            $e->forceFill([
                'status' => 'sent',
                'status_changed_at' => now(),
                ...array_fill_keys(['delivered_at', 'completed_at', 'declined_at', 'final_document_path', 'certificate_path', 'final_sha256'], null),
            ])->saveQuietly();
            $this->renew($r);

            return $e;
        });
        $this->clean($e);
    }

    protected function find(User $sender, string $kind): ?Recipient
    {
        return Recipient::where('auth_method', $kind)
            ->whereHas('envelope', fn ($q) => $q->withoutGlobalScopes()->where('test_link', true)->where('sender_id', $sender->id)
                ->whereIn('status', ['sent', 'delivered', 'completed', 'declined']))
            ->latest('id')->first();
    }

    protected function create(User $sender, string $kind): Recipient
    {
        Tenant::set($sender->account_id);
        $pdf = $this->pdf(self::KINDS[$kind]);
        try {
            $e = $this->envelopes->createDraft($sender);
            $e->update(['test_link' => true, 'reminder_enabled' => false, 'expire_enabled' => false]);
            $this->envelopes->addDocument($e, new UploadedFile($pdf, self::KINDS[$kind].'.pdf', 'application/pdf', null, true));
            // Como sai de Preparar: a forma de autenticação e o CPF, que vem marcado.
            $this->envelopes->syncRecipients($e, [[
                'type' => 'signer', 'name' => self::NAME, 'email' => self::EMAIL, 'channel' => 'email',
                'auth_method' => $kind, 'require_tax_id' => true, 'save_contact' => false,
            ]], false);
            $this->envelopes->send($e->fresh());
        } catch (\Throwable $ex) {
            // Nada de rascunho pela metade na conta (a forma fora do plano, por exemplo).
            if (isset($e) && $e->fresh()?->isDraft()) {
                app(Erasure::class)->envelope($e->fresh());
            }

            throw $ex;
        } finally {
            Tenant::clear();
            @unlink($pdf);
        }

        return $e->recipients()->firstOrFail();
    }

    protected function renew(Recipient $r): void
    {
        $r->forceFill(['share_token_expires_at' => now()->addDays(self::DAYS)])->save();
    }

    /** Tudo o que a rodada gravou (fotos, documento assinado, comprovante, provas): na pasta fica só o documento enviado. */
    protected function clean(Envelope $e): void
    {
        $keep = $e->documents()->get()->flatMap(fn ($d) => [$d->pdf_path, $d->original_path])->all();
        foreach (array_diff($this->storage->disk()->allFiles("envelopes/{$e->account_id}/{$e->id}"), $keep) as $path) {
            $this->storage->delete($path);
        }
    }

    protected function pdf(string $title): string
    {
        $pdf = new TCPDF('P', 'pt', 'A4');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(72, 72, 72);
        $pdf->SetAutoPageBreak(true, 72);
        $pdf->SetTitle($title);
        $font = PdfFont::register($pdf);
        $pdf->AddPage();
        $pdf->SetFont($font, 'B', 16);
        $pdf->MultiCell(0, 22, $title, 0, 'L');
        $pdf->Ln(10);
        $pdf->SetFont($font, '', 10);
        foreach ([
            'Este documento é fictício e serve só para testar a assinatura eletrônica no ODSign. Ele não cria obrigação para ninguém.',
            'Cláusula 1 — Do objeto. O presente instrumento tem por objeto a prestação dos serviços descritos na proposta aceita pelas partes.',
            'Cláusula 2 — Do prazo. Este documento vigora por doze meses a partir da assinatura e pode ser renovado por acordo entre as partes.',
            'Cláusula 3 — Do foro. Fica eleito o foro da comarca do domicílio da contratante para dirimir dúvidas deste instrumento.',
            'E, por estarem de acordo, as partes assinam eletronicamente o presente instrumento.',
        ] as $text) {
            $pdf->MultiCell(0, 15, $text, 0, 'L');
            $pdf->Ln(8);
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'ods-teste');
        file_put_contents($path, $pdf->Output('', 'S'));

        return $path;
    }
}
