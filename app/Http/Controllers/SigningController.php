<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Field;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Models\UserSignature;
use App\Services\AuditLogger;
use App\Services\Identity\IdDocumentService;
use App\Services\Pdf\PdfService;
use App\Services\Proofs\ProofPackage;
use App\Services\SignerAttachments;
use App\Services\SigningService;
use App\Services\SigningTestLinks;
use App\Services\SignupService;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Support\Downloads;
use App\Support\Phone;
use App\Support\Presenter;
use App\Support\ShortLink;
use App\Support\SignerInvite;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

/** Experiência de assinatura pública (link seguro enviado por e-mail, sem login). */
class SigningController extends Controller
{
    /** Maior lado aceito na foto do documento pessoal, em pixels (a página envia até 1600 px de largura). */
    public const IDENTITY_MAX_SIDE = 4000;

    /** Cabeçalho com a versão que a página mostra (resources/js/composables/useSigningVersion.ts). */
    public const VERSION_HEADER = 'X-Signing-Version';

    public function __construct(protected SigningService $signing) {}

    /** Destinatário de uma ação da página, que só vale para a versão que está na tela dele. */
    protected function acting(string $token): Recipient
    {
        $r = $this->signing->resolve($token);
        $this->signing->assertShown($r, request()->header(self::VERSION_HEADER));

        return $r;
    }

    public function show(string $token, WhatsAppCodes $codes, SmsCodes $smsCodes): Response
    {
        $r = $this->signing->resolve($token);
        $e = $this->signing->envelopeFor($r);
        $state = $this->signing->state($r);
        $needsCode = $this->signing->needsAccessCode($r);
        // Código pelo celular (WhatsApp ou SMS) depois do código de acesso (quando o remetente pediu os dois).
        $needsWhatsApp = ! $needsCode && $this->signing->needsWhatsApp($r);
        $needsSms = ! $needsCode && ! $needsWhatsApp && $this->signing->needsSms($r);
        $locked = $needsCode || $needsWhatsApp || $needsSms;

        if ($state === 'sign' && ! $locked) {
            $this->signing->open($r);
        }

        $user = auth()->user();
        $default = $user && $user->email === $r->email ? $user->defaultSignature() : null;

        return Inertia::render('Signing/Show', [
            'token' => $token,
            'state' => $state,
            'needsCode' => $needsCode,
            'needsWhatsApp' => $needsWhatsApp,
            'whatsapp' => $needsWhatsApp ? [
                'via' => ($sent = (bool) $codes->pending('signing', $r)) ? $codes->sentVia('signing', $r) : 'whatsapp',
                'masked' => Phone::mask($r->phone),
                'sent' => $sent,
                'resend_in' => $codes->cooldown('signing', $r),
                'ttl' => WhatsAppCodes::TTL_MINUTES,
            ] : null,
            'needsSms' => $needsSms,
            'sms' => $needsSms ? [
                'masked' => Phone::mask($r->phone),
                'sent' => (bool) $smsCodes->pending('signing', $r),
                'resend_in' => $smsCodes->cooldown('signing', $r),
                'ttl' => SmsCodes::TTL_MINUTES,
            ] : null,
            // A tela só abre conexões com o Google antes do código quando o Firebase pode enviá-lo (FirebasePhoneAuth).
            'smsFirebase' => app(FirebasePhoneAuth::class)->available('signing'),
            'needsConsent' => ! $r->consent_at,
            // O que a tela mostra, devolvido em cada ação: se o remetente corrigir depois, a página abre de novo (assertShown).
            'version' => $state === 'sign' && ! $locked ? $this->signing->version($r) : null,
            // Link de teste (SigningTestLinks): o ícone Começar de novo.
            'testLink' => (bool) $e->test_link,
            // Termo de uso de assinatura: links dos Termos e da Política de privacidade (LGPD, art. 9º).
            'legal' => ['terms_url' => app(SignupService::class)->termsUrl(), 'privacy_url' => app(SignupService::class)->privacyUrl()],
            // Forma de autenticação escolhida pelo remetente (null: assinatura pelos campos, envelopes antigos).
            'auth' => $state === 'sign' && ! $locked ? $this->signing->authState($r, $token) : null,
            // CPF ou CNPJ pedido antes de assinar (opção do remetente; null quando não pediu).
            'taxId' => $state === 'sign' && ! $locked ? $this->signing->taxIdState($r) : null,
            // Papel na assinatura ("assinar como") e o verbo do botão (Assinar, Aprovar, Homologar, Acusar recebimento).
            'signAs' => $r->signs() ? ['label' => $r->signAsLabel(), 'kind' => $r->signKind(), 'action' => $r->actionLabel(), 'witness' => $r->isWitness()] : null,
            // Rubrica de todas as páginas, confirmada junto com a assinatura (null quando o remetente não pediu).
            'initials' => $state === 'sign' && ! $locked ? $this->signing->initialsState($r) : null,
            // Documentos pedidos pelo remetente, com os arquivos já enviados (nomes e tamanhos, nunca o conteúdo).
            'attachments' => $state === 'sign' && ! $locked ? app(SignerAttachments::class)->state($r) : [],
            'envelope' => [
                'id' => $e->id,
                'subject' => $e->subject,
                'message' => $e->message,
                'sender' => ['name' => $e->sender?->name, 'email' => $e->sender?->email],
                'status' => $e->status,
                'void_reason' => $e->status === 'voided' ? $e->void_reason : null,
                'has_final' => (bool) $e->final_document_path,
                'has_signers' => $e->hasSigners(),
                // Documento assinado exibido na própria página depois da conclusão.
                'final_url' => $state === 'completed' && $e->final_document_path && ! $locked ? route('signing.final', $token) : null,
                'proofs' => $e->final_document_path ? ['package' => $e->hasIssuedProofs(), 'timestamp_issued' => (bool) $e->proof('timestamp')?->isIssued()] : null,
                'expires_at' => Presenter::date($e->deadline()),
            ],
            'recipient' => [
                'id' => $r->id,
                'name' => $r->name,
                'email' => $r->email,
                'type' => $r->type,
                'shared' => $e->sharesContact($r),
                'initials' => mb_strtoupper(collect(preg_split('/\s+/', trim((string) $r->name)))->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(3)->implode('')),
                'has_signature' => (bool) $r->signature_path,
                'signature_type' => $r->signature_type,
                // Imagens da assinatura só depois de liberar o documento (código de acesso/celular).
                'signature_image' => $state === 'sign' && ! $locked ? $this->dataUri($r->signature_path) : null,
                'initials_image' => $state === 'sign' && ! $locked ? $this->dataUri($r->initials_path) : null,
            ],
            'documents' => ! $this->signing->showsDocument($r) ? [] : $e->documents->map(fn (Document $d) => Presenter::document($d, route('signing.document', [$token, $d->id])))->values(),
            'fields' => $locked || $state !== 'sign' ? [] : $r->fields()->get()->map(fn (Field $f) => Presenter::field($f, true))->values(),
            'savedSignature' => $default ? ['full_name' => $default->full_name, 'initials' => $default->initials, 'type' => $default->type, 'font' => $default->font] : null,
            // Depois de assinar, um convite discreto para conhecer o ODSign (só com o cadastro público ligado e para quem
            // não tem conta aberta), com a origem na UTM.
            'signupUrl' => in_array($state, ['signed', 'finalizing', 'completed'], true) && ! $user ? SignerInvite::url($r->email) : null,
            // "Tecnologia ODSign" do rodapé: o site, com a campanha da página de assinatura (nunca oferta a quem assina).
            'siteUrl' => filled(config('site.domain')) ? 'https://'.config('site.domain').'/?utm_source=assinatura&utm_medium=pagina-de-assinatura&utm_campaign=tecnologia' : null,
        ]);
    }

    protected function dataUri(?string $path): ?string
    {
        try {
            return $path ? 'data:image/png;base64,'.base64_encode(app(DocumentStorage::class)->get($path)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function accessCode(Request $request, string $token)
    {
        $r = $this->signing->resolve($token);
        $request->validate(['code' => ['required', 'string', 'max:50']], [], ['code' => 'código']);
        // Sem código configurado (removido numa correção) não há o que validar: volta para a tela.
        if (! $r->access_code) {
            return redirect()->route('signing.show', $token);
        }
        // Bloqueio por destinatário (não só por IP): impede descobrir o código por tentativa e erro.
        if ($wait = $this->signing->accessCodeLockedFor($r)) {
            return back()->withErrors(['code' => 'Muitas tentativas incorretas. Tente de novo em '.max(1, (int) ceil($wait / 60)).' min.']);
        }
        if (! $this->signing->checkAccessCode($r, (string) $request->input('code'))) {
            return back()->withErrors(['code' => 'Código de acesso incorreto.']);
        }
        $this->signing->unlockAccessCode($r);

        return redirect()->route('signing.show', $token);
    }

    /** Envia (ou reenvia) o código de 6 dígitos para o WhatsApp informado pelo remetente. */
    public function whatsappSend(string $token, WhatsAppCodes $codes, AuditLogger $audit)
    {
        $r = $this->signing->resolve($token);
        abort_unless($r->whatsapp_auth && $r->phone, 404);
        if ($this->signing->needsAccessCode($r)) {
            return back()->withErrors(['whatsapp' => 'Informe primeiro o código de acesso.']);
        }
        // Assinar ou, depois de concluído, baixar o documento (os downloads também exigem o código).
        if (! in_array($this->signing->state($r), ['sign', 'completed'], true)) {
            return back();
        }
        try {
            $e = $r->envelope;
            $codes->send('signing', $r, $r->phone, ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $r->envelope_id], [
                'remetente' => $e->sender?->name, 'empresa' => $e->account?->name, 'documento' => $e->subject,
            ]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['whatsapp' => $e->getMessage()]);
        }
        $via = $codes->sentVia('signing', $r);
        $audit->log($r->envelope, "{$via}_code_sent", 'Código de verificação enviado por '.Recipient::CHANNELS[$via]." a {$r->name} [".Phone::mask($r->phone).']', $r);

        return back();
    }

    public function whatsappVerify(Request $request, string $token, WhatsAppCodes $codes, AuditLogger $audit)
    {
        $r = $this->signing->resolve($token);
        abort_unless($r->whatsapp_auth && $r->phone, 404);
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        $via = $codes->sentVia('signing', $r);
        try {
            $codes->verify('signing', $r, (string) $request->input('code'));
        } catch (RuntimeException $e) {
            $audit->log($r->envelope, "{$via}_code_failed", 'Código do '.Recipient::CHANNELS[$via]." incorreto ou expirado informado por {$r->name}", $r);

            return back()->withErrors(['code' => $e->getMessage()]);
        }
        session(["signing.whatsapp.{$r->id}" => $r->phone]);
        $r->rememberCodeVia('open', $via === 'whatsapp' ? null : $via);
        $audit->log($r->envelope, "{$via}_verified", "Identidade de {$r->name} confirmada por código enviado ".($via === 'sms' ? 'por SMS' : 'ao WhatsApp').' ['.Phone::mask($r->phone).']', $r);

        return redirect()->route('signing.show', $token);
    }

    /** Envia (ou reenvia) o código de 6 dígitos por SMS para o celular informado pelo remetente. */
    public function smsSend(string $token, SmsCodes $codes, AuditLogger $audit)
    {
        $r = $this->signing->resolve($token);
        abort_unless($r->sms_auth && $r->phone, 404);
        if ($this->signing->needsAccessCode($r)) {
            return back()->withErrors(['sms' => 'Informe primeiro o código de acesso.']);
        }
        if (! in_array($this->signing->state($r), ['sign', 'completed'], true)) {
            return back();
        }
        try {
            $e = $r->envelope;
            $codes->send('signing', $r, $r->phone, ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $r->envelope_id], [
                'nome' => SmsService::firstName($r->name), 'remetente' => $e->sender?->name, 'empresa' => $e->account?->name, 'documento' => $e->subject,
            ]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['sms' => $e->getMessage()]);
        }
        $audit->log($r->envelope, 'sms_code_sent', "Código de verificação enviado por SMS a {$r->name} [".Phone::mask($r->phone).']', $r);

        return back();
    }

    public function smsVerify(Request $request, string $token, SmsCodes $codes, AuditLogger $audit)
    {
        $r = $this->signing->resolve($token);
        abort_unless($r->sms_auth && $r->phone, 404);
        $request->validate(['code' => ['required', 'string', 'max:8192']], [], ['code' => 'código']);
        try {
            $codes->verify('signing', $r, (string) $request->input('code'));
        } catch (RuntimeException $e) {
            $audit->log($r->envelope, 'sms_code_failed', "Código do SMS incorreto ou expirado informado por {$r->name}", $r);

            return back()->withErrors(['code' => $e->getMessage()]);
        }
        session(["signing.sms.{$r->id}" => $r->phone]);
        $audit->log($r->envelope, 'sms_verified', "Identidade de {$r->name} confirmada por código enviado por SMS [".Phone::mask($r->phone).']', $r);

        return redirect()->route('signing.show', $token);
    }

    public function consent(string $token)
    {
        $this->signing->consent($this->acting($token));

        return back();
    }

    public function document(string $token, Document $document, DocumentStorage $storage, PdfService $pdf)
    {
        $r = $this->signing->resolve($token);
        abort_unless($document->envelope_id === $r->envelope_id, 404);
        abort_unless($this->signing->showsDocument($r), 403);

        return response($pdf->delivered($storage->get($document->pdf_path)), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function field(Request $request, string $token, Field $field)
    {
        $r = $this->acting($token);
        $request->validate(['value' => ['nullable', 'string', 'max:4000']]);
        $field = $this->signing->saveField($r, $field, $request->input('value'));

        return response()->json(['id' => $field->id, 'value' => $field->value]);
    }

    public function adopt(Request $request, string $token)
    {
        $r = $this->acting($token);
        $data = $request->validate([
            'type' => ['required', 'in:style,draw,upload'],
            'full_name' => ['required', 'string', 'max:150'],
            'initials' => ['required', 'string', 'max:10'],
            'signature' => ['required', 'string'],
            'initials_image' => ['nullable', 'string'],
            'font' => ['nullable', 'string', 'max:50'],
            'remember' => ['boolean'],
        ]);
        $this->signing->consent($r);
        $this->signing->adopt($r, $data['type'], $data['signature'], $data['initials_image'] ?? null, $data['full_name'], $data['initials']);

        // Usuário logado que é o próprio destinatário pode guardar a assinatura para reutilizar. Guardar nunca impede de assinar.
        $user = auth()->user();
        if ($user && $user->email === $r->email && ($data['remember'] ?? true)) {
            rescue(function () use ($r, $user, $data) {
                $storage = app(DocumentStorage::class);
                $r->refresh();
                UserSignature::replace($user, $data, $storage->get($r->signature_path), $r->initials_path ? $storage->get($r->initials_path) : null);
            });
        }

        return response()->json(['ok' => true, 'fields' => $r->fields()->get()->map(fn (Field $f) => Presenter::field($f, true))->values()]);
    }

    public function finish(Request $request, string $token)
    {
        $r = $this->signing->resolve($token);
        $request->validate(['code' => ['nullable', 'string', 'max:8192'], 'initials' => ['nullable', 'boolean']]);
        $signed = fn (?Recipient $r) => in_array($r?->status, ['signed', 'completed'], true);
        // A resposta da primeira vez se perdeu e a pessoa tocou de novo: já está assinado, e a página mostra isso.
        if (! $signed($r)) {
            try {
                // "initials": a pessoa confirmou, na janela da assinatura, a rubrica das páginas pedida pelo remetente.
                $this->signing->finish($r, $request->input('code'), $request->boolean('initials'), seen: $request->header(self::VERSION_HEADER));
            } catch (Throwable $e) {
                // A assinatura foi gravada e só o que vem depois dela falhou (um aviso, por exemplo): para quem assina, ela valeu.
                throw_unless($signed($r->fresh()), $e);
                report($e);
            }
        }

        return redirect()->route('signing.show', $token);
    }

    /** Token de assinatura (forma de autenticação "Token por e-mail", "Token por SMS" ou "Token pelo WhatsApp"): envia ou reenvia. */
    public function tokenSend(string $token)
    {
        $r = $this->acting($token);
        abort_unless((bool) $r->tokenDestination(), 404);
        try {
            $this->signing->sendToken($r);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $codes = $this->signing->tokenCodes($r);

        // Token por SMS pelo Firebase: o navegador pede o SMS (SmsCodes::challenge).
        $firebase = $codes instanceof SmsCodes ? $codes->challenge() : null;

        return response()->json(['sent' => true, 'via' => $codes->sentVia('signing', $r), 'masked' => $r->tokenDestinationMasked(), 'resend_in' => $codes->cooldown('signing', $r), 'ttl' => SmsCodes::TTL_MINUTES] + ($firebase ? ['firebase' => $firebase] : []));
    }

    /** CPF ou CNPJ digitado antes de assinar (com a pontuação ou sem): confere os dígitos e guarda. */
    public function taxId(Request $request, string $token)
    {
        $r = $this->acting($token);
        abort_unless($r->requiresTaxId(), 404);
        $data = $request->validate(['tax_id' => ['required', 'string', 'max:30']], ['tax_id.required' => 'Digite seu CPF ou CNPJ.'], ['tax_id' => 'CPF ou CNPJ']);
        $this->signing->saveTaxId($r, $data['tax_id']);

        return response()->json($this->signing->taxIdState($r->fresh()));
    }

    /**
     * Arquivo de um documento pedido pelo remetente (PDF, JPG ou PNG, até 10 MB), enviado antes de assinar. Volta a lista
     * dos pedidos com os arquivos.
     */
    public function attachmentStore(Request $request, string $token, SignerAttachments $attachments)
    {
        $r = $this->acting($token);
        $data = $request->validate([
            'request_id' => ['required', 'string', 'max:20'],
            'file' => ['required', 'file', 'max:'.RecipientAttachment::MAX_KB, 'mimetypes:'.implode(',', array_keys(RecipientAttachment::MIMES))],
        ], [
            'file.max' => 'O arquivo passa de 10 MB. Envie um arquivo menor (fotos do celular costumam ter 2 a 5 MB).',
            'file.mimetypes' => 'Envie o documento em PDF, JPG ou PNG.',
            'file.uploaded' => 'Não foi possível receber o arquivo. Tente de novo; o limite é de 10 MB.',
        ], ['file' => 'arquivo']);
        $this->signing->assertCanAct($r);
        // O termo avisa que os documentos ficam com o remetente: sem o aceite, nada é guardado.
        if (! $r->consent_at) {
            throw ValidationException::withMessages(['consent' => 'Aceite o termo de uso de assinatura eletrônica antes de enviar documentos.']);
        }
        $attachments->store($r, $data['request_id'], $request->file('file'));

        return response()->json(['attachments' => $attachments->state($r)]);
    }

    public function attachmentDestroy(string $token, int $attachment, SignerAttachments $attachments)
    {
        $r = $this->acting($token);
        $this->signing->assertCanAct($r);
        $attachments->delete($r, $r->attachments()->findOrFail($attachment));

        return response()->json(['attachments' => $attachments->state($r)]);
    }

    /**
     * Foto da frente ou do verso do documento pessoal, ou a selfie com o documento, tirada pela câmera do navegador (a
     * página não oferece galeria nem o aplicativo de câmera). A resposta diz se a foto foi aceita e, se não, o que
     * corrigir.
     */
    public function identityCapture(Request $request, string $token, IdDocumentService $docs)
    {
        $r = $this->acting($token);
        abort_unless((bool) array_intersect($r->authMethods(), Recipient::PHOTO_METHODS), 404);
        // Documento e selfie podem vir juntos (várias formas): o lado enviado diz qual é, e só vale o que foi pedido.
        $selfie = $r->hasAuth('selfie') && (! $r->hasAuth('document') || $request->input('side') === 'selfie');
        $data = $request->validate([
            // Documento pessoal: frente ou verso; selfie com documento: a foto única.
            'side' => ['required', Rule::in($selfie ? ['selfie'] : IdentityDocument::DOCUMENT_SIDES)],
            'document_type' => ['required', Rule::in(array_keys(IdentityDocument::TYPES))],
            // A página envia o recorte da moldura com até 1600 px de largura. As medidas são lidas só do cabeçalho, antes
            // de o GD abrir a imagem: um arquivo pequeno com resolução enorme esgotaria a memória (erro 500).
            'image' => ['required', 'file', 'mimetypes:image/jpeg,image/png', 'max:8192', Rule::dimensions()->maxWidth(self::IDENTITY_MAX_SIDE)->maxHeight(self::IDENTITY_MAX_SIDE)],
            'meta' => ['nullable', 'string', 'max:6000'],
        ], ['image.dimensions' => $selfie ? 'A foto enviada tem resolução maior que a aceita. Tire a selfie de novo pela câmera desta página.' : 'A foto enviada tem resolução maior que a aceita. Fotografe de novo pela câmera desta página.'], ['image' => 'foto']);
        $this->signing->assertCanAct($r);
        // As fotos só são guardadas depois do aceite do termo, que avisa que elas vão para a trilha de assinaturas.
        if (! $r->consent_at) {
            throw ValidationException::withMessages(['consent' => $selfie ? 'Aceite o termo de uso de assinatura eletrônica antes de tirar a selfie.' : 'Aceite o termo de uso de assinatura eletrônica antes de fotografar o documento.']);
        }
        $meta = json_decode((string) ($data['meta'] ?? ''), true);
        $meta = is_array($meta) ? $meta : [];

        return response()->json($selfie
            ? $docs->captureSelfie($r, $data['document_type'], $request->file('image'), $meta)
            : $docs->capture($r, $data['side'], $data['document_type'], $request->file('image'), $meta));
    }

    /** QR Code do link pessoal (continuar a captura do documento ou da selfie no celular). */
    public function qrCode(string $token)
    {
        $r = $this->signing->resolve($token);
        abort_unless((bool) array_intersect($r->authMethods(), Recipient::PHOTO_METHODS) && $this->signing->state($r) === 'sign' && ! $this->signing->locked($r), 404);
        $svg = (new \TCPDF2DBarcode(ShortLink::signing($token), 'QRCODE,M'))->getBarcodeSVGcode(5, 5, '#0E132F');

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function decline(Request $request, string $token)
    {
        $r = $this->acting($token);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Informe o motivo da recusa.']);
        if ($r->status !== 'declined') {
            $this->signing->decline($r, $data['reason']);
        }

        return redirect()->route('signing.show', $token);
    }

    /** Começar de novo (só nos links de teste). */
    public function restart(string $token, SigningTestLinks $links)
    {
        $links->restart($this->signing->resolve($token));

        return redirect()->route('signing.show', $token);
    }

    /** Documento assinado para exibir na página (pdf.js), sem registrar download. */
    public function finalDocument(string $token, DocumentStorage $storage)
    {
        $r = $this->signing->resolve($token);
        $e = $r->envelope;
        abort_unless($e->status === 'completed' && $e->final_document_path, 404);
        abort_if($this->signing->locked($r), 403);

        return response($storage->get($e->final_document_path), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store']);
    }

    public function download(string $token, string $kind, DocumentStorage $storage)
    {
        $r = $this->signing->resolve($token);
        $e = $r->envelope;
        // O original, para ler antes de assinar (na vez da pessoa, o que a página já mostra: 23/12/2026) ou guardar depois da sua
        // parte, antes de todos assinarem (o assinado sai na conclusão).
        $ownOriginal = $kind === 'original' && ($this->signing->state($r) === 'sign'
            || (in_array($r->status, ['signed', 'completed'], true) && ! in_array($e->status, ['voided', 'declined'], true)));
        abort_unless($ownOriginal || ($e->status === 'completed' && $e->final_document_path && in_array($kind, ['signed', 'original', 'package', 'combined', 'final', 'certificate', 'timestamp'], true)), 404);
        // Mesma barreira do documento e da tela: com código de acesso ou pelo celular, o link sozinho não basta. A página pede o
        // código de novo a quem ficou com ela aberta até a sessão vencer.
        if ($this->signing->locked($r)) {
            return redirect()->route('signing.show', $token);
        }
        $package = app(ProofPackage::class);
        $file = match ($kind) {
            'package' => $package->zip($e),
            'combined' => $package->combined($e),
            'signed' => $package->signed($e),
            'original' => $package->original($e),
            default => $package->file($e, $kind),
        };
        abort_unless($file, 404);
        app(AuditLogger::class)->log($e, 'downloaded', "{$r->name} transferiu o documento ({$kind})", $r);

        return response($file['content'], 200, ['Content-Type' => $file['type'], 'Content-Disposition' => Downloads::disposition($file['name'])]);
    }
}
