<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Services\Identity\IdDocumentService;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Pdf\PdfFont;
use App\Services\Pdf\PdfService;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\Verification\EmailCodes;
use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Support\Dates;
use App\Support\Raster;
use App\Support\ShortLink;
use App\Support\TaxId;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Ações do destinatário via link seguro (sem login). */
class SigningService
{
    public function __construct(
        protected AuditLogger $audit,
        protected Notifier $notifier,
        protected WebhookDispatcher $webhooks,
        protected EnvelopeService $envelopes,
        protected DocumentStorage $storage,
    ) {}

    /** Valida o token e devolve o destinatário com o envelope. */
    public function resolve(string $token): Recipient
    {
        // Link público: o destinatário pode até estar logado em outra conta; o escopo é o token.
        Tenant::clear();
        $recipient = Recipient::findByToken($token);
        abort_if(! $recipient || ! $recipient->envelope, 404, 'Este link não vale mais ou está incompleto. Abra o convite mais recente que você recebeu ou peça ao remetente para enviar de novo.');
        // Em curso, o link vale enquanto der para assinar: o prazo é o do envelope, e a página explica quando ele acaba. A
        // validade do próprio link conta depois de concluído (ou recusado e anulado), quando ele só serve para consultar.
        $envelope = $recipient->envelope;
        if (! in_array($envelope->status, [...Envelope::IN_PROGRESS, 'expired'], true) && $recipient->tokenExpiresAt($token)?->isPast()) {
            abort(410, $envelope->status === 'completed'
                ? 'Este link venceu. Peça uma cópia do documento assinado a '.($envelope->sender?->name ?: 'quem enviou').'.'
                : 'Este link venceu. Se tiver dúvidas sobre o documento, fale com '.($envelope->sender?->name ?: 'quem enviou').'.');
        }

        return $recipient;
    }

    /** Estado da sessão de assinatura para a tela. */
    public function state(Recipient $r): string
    {
        $e = $r->envelope;

        return match (true) {
            $e->status === 'voided' => 'voided',
            $e->status === 'completed' => 'completed',
            $e->status === 'declined' => 'declined',
            $e->status === 'expired' => 'expired',
            // Todos concluíram a parte deles e o PDF final ainda está sendo gerado (ou será refeito pela rotina). Antes do prazo: quem
            // assinou no último minuto não lê que ele acabou.
            in_array($r->status, ['signed', 'completed'], true) && $e->recipients->every(fn (Recipient $x) => ! $x->needsAction() || $x->isDone()) => 'finalizing',
            $e->status !== 'correct' && $e->deadline()?->isPast() => 'expired',
            $r->status === 'declined' => 'declined',
            in_array($r->status, ['signed', 'completed'], true) => 'signed',
            $e->status === 'correct' => 'correcting',
            $r->routing_order > $e->current_routing_order => 'waiting',
            default => 'sign',
        };
    }

    /** O link dá acesso ao documento: não quando ele foi anulado ou expirou, está em correção ou ainda não é a vez da pessoa. */
    public function showsDocument(Recipient $r): bool
    {
        return ! $this->locked($r) && in_array($this->state($r), ['sign', 'signed', 'finalizing', 'completed'], true);
    }

    /** Resposta a quem age sobre a versão que o remetente já corrigiu. */
    public const OUTDATED = 'O remetente corrigiu este documento depois que você abriu esta página. Leia a versão atual antes de continuar.';

    /**
     * Impressão do que a página mostra a esta pessoa e que muda numa correção: os documentos, na ordem, e o que ela assina (nome,
     * papel, rubrica, formas de autenticação e o que é pedido antes). A página a devolve em cada ação (useSigningVersion).
     */
    public function version(Recipient $r): string
    {
        $e = $r->envelope;

        return hash('sha256', serialize([
            $e->documents()->orderBy('id')->get()->map(fn (Document $d) => [$d->id, $d->sha256])->all(),
            $e->subject, $r->name, $r->type, $r->signAsLabel(), $r->initialsAllPages() ? $r->initialsText() : false, $r->authMethods(), $r->requiresTaxId(),
            array_map(fn (array $a) => [$a['name'], $a['help'], $a['required']], SignerAttachments::requests($r)),
        ]));
    }

    /**
     * A pessoa só age sobre o que leu: a versão da tela ($seen) tem de ser a atual. Sem ela no pedido (página aberta antes de 22/12/2026),
     * vale o envelope que nunca foi corrigido. Fechado ou fora da vez, quem responde é a situação dele.
     *
     * @throws ValidationException
     */
    public function assertShown(Recipient $r, ?string $seen): void
    {
        if ($this->state($r) !== 'sign' || $this->locked($r)) {
            return;
        }
        if ($seen === null ? $r->envelope->auditEvents()->where('action', 'corrected')->exists() : ! hash_equals($this->version($r), $seen)) {
            throw ValidationException::withMessages(['version' => self::OUTDATED]);
        }
    }

    public function open(Recipient $r): void
    {
        if (in_array($r->status, ['sent', 'created'], true) && $this->state($r) === 'sign') {
            $e = $r->envelope;
            $envelopeDelivered = DB::transaction(function () use ($r, $e) {
                // O envelope é travado antes da pessoa, como em finish() e ao anular: ao contrário, um esperaria pelo outro.
                // Anulado ou em correção nesse meio-tempo, a abertura não muda nada.
                if (! in_array($e->lockStatus(), ['sent', 'delivered'], true)) {
                    return null;
                }
                // Primeira abertura uma vez só: duas aberturas simultâneas (duas abas, ou o antivírus do e-mail
                // conferindo o link) não repetem o aviso "visualizou" ao remetente nem o registro na trilha.
                $now = now();
                if (Recipient::whereKey($r->id)->whereIn('status', ['sent', 'created'])->update(['status' => 'delivered', 'delivered_at' => $now]) !== 1) {
                    return null;
                }
                $r->forceFill(['status' => 'delivered', 'delivered_at' => $now])->syncOriginalAttributes(['status', 'delivered_at']);
                if ($e->status === 'sent') {
                    $e->update(['status' => 'delivered', 'delivered_at' => now(), 'status_changed_at' => now()]);

                    return true;
                }

                return false;
            });
            if ($envelopeDelivered === null) {
                return; // outra requisição registrou a abertura
            }
            $docs = $e->documents->pluck('name')->implode(', ');
            $this->audit->log($e, 'opened', "{$r->name} abriu o envelope [documentos: {$docs}]", $r);
            $this->webhooks->envelope($e, 'recipient.delivered', $r);
            if ($envelopeDelivered) {
                // Primeira abertura do envelope (enviado → entregue): evento oferecido em Configurações › API › Webhooks.
                $this->webhooks->envelope($e, 'envelope.delivered');
            }
            // E-mail de abertura ao remetente: só a preferência dele (Preferências de notificação), conferida no Notifier.
            $this->notifier->viewedBySender($e, $r);
            // Sino do remetente (silencioso: entra na lista sem acender o contador), conforme as preferências dele.
            app(EnvelopeAlerts::class)->viewed($e, $r);
        }
    }

    /** Tentativas erradas de código de acesso por destinatário antes de bloquear por ACCESS_CODE_DECAY segundos. */
    public const ACCESS_CODE_MAX_ATTEMPTS = 5;

    public const ACCESS_CODE_DECAY = 900;

    protected const BAD_NUMBER = 'Digite só o número, como 1234,56.';

    /**
     * Código de acesso combinado com o remetente ainda não informado nesta sessão. A sessão guarda uma impressão do
     * código vigente: se o remetente trocar o código (correção), quem já tinha liberado precisa informar o novo.
     */
    public function needsAccessCode(Recipient $r): bool
    {
        if (! $r->access_code) {
            return false;
        }
        $unlocked = session("signing.code.{$r->id}");

        return ! is_string($unlocked) || ! hash_equals($this->accessCodeFingerprint($r), $unlocked);
    }

    /** Marca o código de acesso como informado nesta sessão (vale só enquanto o código não mudar). */
    public function unlockAccessCode(Recipient $r): void
    {
        session(["signing.code.{$r->id}" => $this->accessCodeFingerprint($r)]);
    }

    protected function accessCodeFingerprint(Recipient $r): string
    {
        return hash('sha256', (string) $r->access_code);
    }

    /** Segundos até poder tentar de novo o código de acesso (0 = liberado). */
    public function accessCodeLockedFor(Recipient $r): int
    {
        $key = $this->accessCodeKey($r);

        return RateLimiter::tooManyAttempts($key, self::ACCESS_CODE_MAX_ATTEMPTS) ? max(1, RateLimiter::availableIn($key)) : 0;
    }

    protected function accessCodeKey(Recipient $r): string
    {
        return "signing-access-code:{$r->id}";
    }

    /** Remetente exigiu código pelo WhatsApp e ele ainda não foi confirmado nesta sessão, neste celular. */
    public function needsWhatsApp(Recipient $r): bool
    {
        return $r->whatsapp_auth && $r->phone && session("signing.whatsapp.{$r->id}") !== $r->phone;
    }

    /** Remetente exigiu código por SMS e ele ainda não foi confirmado nesta sessão, neste celular. */
    public function needsSms(Recipient $r): bool
    {
        return (bool) $r->sms_auth && $r->phone && session("signing.sms.{$r->id}") !== $r->phone;
    }

    /** Documento ainda fechado: falta o código de acesso ou o código pelo celular (WhatsApp ou SMS). */
    public function locked(Recipient $r): bool
    {
        return $this->needsAccessCode($r) || $this->needsWhatsApp($r) || $this->needsSms($r);
    }

    public function checkAccessCode(Recipient $r, string $code): bool
    {
        if (! $r->access_code) {
            return true;
        }
        // Valor gravado fora do formato bcrypt (registro antigo/corrompido) não derruba a tela: conta como incorreto.
        try {
            $ok = Hash::check($code, $r->access_code);
        } catch (RuntimeException) {
            $ok = false;
        }
        if (! $ok) {
            RateLimiter::hit($this->accessCodeKey($r), self::ACCESS_CODE_DECAY);
            $this->audit->log($r->envelope, 'access_code_failed', "Código de acesso incorreto informado por {$r->name}", $r);

            return false;
        }
        RateLimiter::clear($this->accessCodeKey($r));
        $this->audit->log($r->envelope, 'access_code_verified', "{$r->name} informou o código de acesso combinado com o remetente", $r);

        return true;
    }

    public function consent(Recipient $r): void
    {
        // O aceite vai para a trilha e o comprovante: só com o documento esperando por esta pessoa, que já passou pelo código de
        // acesso (ou pelo celular).
        $this->assertCanAct($r);
        if (! $r->consent_at) {
            $r->update(['consent_at' => now()]);
            $this->audit->log($r->envelope, 'consented', "{$r->name} aceitou o termo de uso de assinatura eletrônica", $r);
        }
    }

    /**
     * CPF ou CNPJ digitado pelo signatário antes de assinar (quando o remetente pediu). Guardado sem pontuação; a
     * trilha de auditoria registra o número parcialmente oculto (o completo vai em "Assinaturas", na trilha).
     *
     * @throws ValidationException
     */
    public function saveTaxId(Recipient $r, string $value): void
    {
        $this->assertCanAct($r);
        if (! $r->requiresTaxId()) {
            throw ValidationException::withMessages(['tax_id' => 'Este documento não pede CPF ou CNPJ.']);
        }
        // O termo avisa que o número fica registrado na trilha de assinaturas: sem o aceite, nada é guardado.
        if (! $r->consent_at) {
            throw ValidationException::withMessages(['consent' => 'Aceite o termo de uso de assinatura eletrônica antes de informar o CPF ou CNPJ.']);
        }
        $digits = TaxId::normalize($value);
        if (! $r->acceptsTaxId($digits)) {
            $kind = TaxId::kind($digits);
            throw ValidationException::withMessages(['tax_id' => match (true) {
                $kind === 'cpf' => 'CPF inválido. Confira os números e digite de novo.',
                $kind === 'cnpj' && $r->isWitness() => 'Testemunha assina com o CPF. Digite o seu CPF.',
                $kind === 'cnpj' => 'CNPJ inválido. Confira os números e digite de novo.',
                strlen($digits) > 11 && ! $r->isWitness() => 'O CNPJ tem 14 caracteres. Confira e digite de novo.',
                default => 'O CPF tem 11 números. Confira e digite de novo.',
            }]);
        }
        if ($r->tax_id === $digits) {
            return;
        }
        $this->whileSigning($r, function () use ($r, $digits) {
            $r->update(['tax_id' => $digits]);
            $this->audit->log($r->envelope, 'tax_id_informed', "{$r->name} informou o ".TaxId::label($digits).' '.TaxId::mask($digits).' para assinar', $r, ['kind' => TaxId::kind($digits)]);
        });
    }

    public function saveField(Recipient $r, Field $field, ?string $value): Field
    {
        $this->assertCanAct($r);
        abort_if($field->recipient_id !== $r->id || $field->read_only, 403);
        if (in_array($field->type, ['signature', 'initials', 'date_signed', 'name', 'email'], true)) {
            return $field; // preenchidos pelo sistema
        }
        $value = $value === null ? null : mb_substr($value, 0, $field->max_length ?: 4000);
        if ($value !== null && $value !== '' && $msg = $this->validationError($field, $value)) {
            throw ValidationException::withMessages(['value' => $msg]);
        }
        $this->whileSigning($r, fn () => $field->update(['value' => $value, 'filled_at' => $value ? now() : null]));

        return $field;
    }

    protected function validationError(Field $f, string $v): ?string
    {
        return match ($f->validation) {
            'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Informe um e-mail válido.',
            'number' => $this->isNumber($v) ? null : self::BAD_NUMBER,
            'letters' => preg_match('/^[\pL\s]+$/u', $v) ? null : 'Informe apenas letras.',
            'date' => preg_match('#^\d{2}/\d{2}/\d{4}$#', $v) ? null : 'Use o formato dd/mm/aaaa.',
            'cpf' => preg_match('/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/', $v) ? null : 'CPF inválido.',
            default => $f->type === 'number' && ! $this->isNumber($v) ? self::BAD_NUMBER : null,
        };
    }

    /** Como a pessoa escreve: 1234,56, 1.234,56 ou 1234.56. O documento sai com o que ela digitou. */
    protected function isNumber(string $v): bool
    {
        return is_numeric(str_replace(',', '.', $v)) || preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', trim($v)) === 1;
    }

    /**
     * Adota a assinatura (imagem PNG em base64 gerada no navegador: estilo, desenho ou upload).
     */
    public function adopt(Recipient $r, string $type, string $signaturePng, ?string $initialsPng, string $fullName, string $initials): void
    {
        $this->assertCanAct($r);
        // Assinatura na tela: só o desenho feito na tela (sem estilo pronto nem imagem carregada).
        if ($r->hasAuth('signature') && $type !== 'draw') {
            throw ValidationException::withMessages(['signature' => 'Desenhe sua assinatura no quadro com o dedo, o mouse ou uma caneta.']);
        }
        $base = "envelopes/{$r->envelope->account_id}/{$r->envelope_id}/signatures/{$r->id}-".Str::random(8);
        $sig = $this->decodePng($signaturePng);
        $this->storage->put("{$base}-signature.png", $sig);
        $initialsPath = null;
        if ($initialsPng) {
            $this->storage->put("{$base}-initials.png", $this->decodePng($initialsPng));
            $initialsPath = "{$base}-initials.png";
        }
        try {
            $this->whileSigning($r, function () use ($r, $fullName, $type, $base, $initialsPath, $sig) {
                $r->update([
                    'name' => $r->name ?: $fullName,
                    'signature_type' => in_array($type, ['style', 'draw', 'upload'], true) ? $type : 'draw',
                    'signature_path' => "{$base}-signature.png",
                    'initials_path' => $initialsPath,
                    'signature_hash' => strtoupper(substr(hash('sha256', $r->id.'|'.$sig.'|'.now()->timestamp), 0, 12)),
                ]);
                $r->fields()->whereIn('type', ['signature', 'initials'])->update(['value' => 'signed', 'filled_at' => now()]);
            });
        } catch (\Throwable $ex) {
            foreach (array_filter(["{$base}-signature.png", $initialsPath]) as $path) {
                $this->storage->delete($path);
            }

            throw $ex;
        }
    }

    protected function decodePng(string $data): string
    {
        return Raster::signature($data) ?? throw ValidationException::withMessages(['signature' => 'Imagem de assinatura inválida ou grande demais (até 3 MB). Faça a assinatura de novo.']);
    }

    /** Estado da rubrica para a tela (null quando o remetente não pediu). */
    public function initialsState(Recipient $r): ?array
    {
        if (! $r->initialsAllPages()) {
            return null;
        }

        // A data da prévia é a mesma que sai no canto das páginas (o fuso de quem enviou, como no PdfService).
        $tz = $r->envelope->sender?->timezone ?: Dates::tz();

        $text = $r->initialsText();

        return ['text' => $text, 'fit' => PdfFont::rubric($text, PdfService::INITIALS_W, PdfService::INITIALS_NAME_H), 'pages' => (int) $r->envelope->documents->sum('pages'), 'done' => (bool) $r->initialed_at,
            'date' => ($r->initialed_at?->copy() ?? now())->timezone($tz)->format('d/m/Y')];
    }

    /** @return array<int,string> campos obrigatórios pendentes */
    public function missing(Recipient $r): array
    {
        return $r->fields()->where('required', true)->where('read_only', false)
            ->whereNotIn('type', Field::AUTO)->get()
            ->filter(fn (Field $f) => ! $f->isFilled() && ! in_array($f->type, ['approve', 'decline'], true))
            ->map(fn (Field $f) => Field::TYPES[$f->type]['label'] ?? $f->type)->values()->all();
    }

    /**
     * Conclui a parte do destinatário. Com forma de autenticação: link pessoal, só o acesso pelo link (e o aceite do
     * termo); assinatura na tela exige a assinatura desenhada; token, o código de 6 dígitos ($code) enviado agora ao e-mail ou
     * ao celular; documento pessoal, a frente e o verso aceitos (pelo WhatsApp, só a frente); selfie com documento, a selfie aceita. Antes de tudo,
     * o CPF ou CNPJ, quando o remetente pediu. Assinatura pelo WhatsApp: $origin ['channel' => 'whatsapp', 'user_agent'
     * => ...] vem da confirmação no WhatsApp (WhatsAppSigning), sem IP da pessoa; pela página, vale como o link pessoal.
     * $seen: a versão que a pessoa leu (version()).
     */
    public function finish(Recipient $r, ?string $code = null, bool $initials = false, ?array $origin = null, ?string $seen = null): void
    {
        $this->assertCanAct($r);
        $this->assertShown($r, $seen);
        if ($r->type !== 'viewer' && $missing = $this->missing($r)) {
            throw ValidationException::withMessages(['fields' => 'Preencha os campos obrigatórios: '.implode(', ', array_unique($missing)).'.']);
        }
        // CPF ou CNPJ antes de assinar (opção do remetente, marcada por padrão): conferido antes da forma de autenticação.
        if ($r->requiresTaxId() && ! $r->acceptsTaxId($r->tax_id)) {
            throw ValidationException::withMessages(['tax_id' => $r->isWitness() ? 'Informe seu CPF para assinar.' : 'Informe seu CPF ou CNPJ para assinar.']);
        }
        // Documentos pedidos pelo remetente e a rubrica das páginas, antes da forma de autenticação.
        if ($missing = app(SignerAttachments::class)->missing($r)) {
            throw ValidationException::withMessages(['attachments' => 'Envie '.(count($missing) === 1 ? 'o documento pedido' : 'os documentos pedidos').': '.implode(', ', $missing).'.']);
        }
        // Rubrica de todas as páginas (opção do remetente): a pessoa a confirma na mesma janela da assinatura, que mostra as
        // iniciais; ela fica registrada junto com a assinatura, nunca sozinha.
        $rubricate = $r->initialsAllPages() && ! $r->initialed_at;
        if ($rubricate && ! $initials) {
            throw ValidationException::withMessages(['initials' => 'Confirme a rubrica das páginas para assinar.']);
        }
        if ($rubricate && ! $r->consent_at) {
            throw ValidationException::withMessages(['consent' => 'Aceite o termo de uso de assinatura eletrônica antes de assinar.']);
        }
        $this->authenticate($r, $code, $origin);
        $e = $r->envelope;
        $tz = $e->sender?->timezone ?: Dates::tz();

        // A assinatura e o registro dela na trilha entram juntos, com o envelope travado: se alguém recusou, anulou ou abriu
        // a correção nesse meio-tempo, nada é gravado, e o segundo toque em Assinar não assina de novo.
        $signed = DB::transaction(function () use ($r, $e, $tz, $rubricate, $origin, $seen) {
            $e->lockStatus();
            if (in_array(Recipient::whereKey($r->id)->value('status'), ['signed', 'completed'], true)) {
                return false;
            }
            if ($this->state($r) !== 'sign') {
                throw ValidationException::withMessages(['envelope' => 'Este documento não está mais disponível para assinatura. Abra o link de novo para ver a situação dele.']);
            }
            // De novo com o envelope travado: uma correção inteira cabe entre a conferência acima e esta linha.
            if ($current = Recipient::find($r->id)) {
                $this->assertShown($current, $seen);
            }
            if ($rubricate) {
                $r->update(['initialed_at' => now()]);
            }
            foreach ($r->fields()->whereIn('type', Field::AUTO)->get() as $f) {
                $f->update(['value' => match ($f->type) {
                    'date_signed' => now()->timezone($tz)->format('d/m/Y'),
                    'name' => $r->name,
                    'email' => $r->email,
                }, 'filled_at' => now()]);
            }
            $r->update([
                'status' => 'signed',
                'signed_at' => now(),
                // Pelo WhatsApp, a requisição é o webhook da Meta: nada de IP ou navegador dela como se fossem da pessoa.
                'signed_ip' => $origin ? null : request()->ip(),
                'signed_user_agent' => substr((string) ($origin ? ($origin['user_agent'] ?? 'WhatsApp') : request()->userAgent()), 0, 1000),
                // Código da assinatura na trilha de assinaturas (o desenho já recebe o seu na adoção).
                'signature_hash' => $r->signature_hash ?: ($r->signs() ? strtoupper(substr(hash('sha256', $r->id.'|'.$r->envelope_id.'|'.Str::random(32)), 0, 12)) : null),
            ]);
            if ($rubricate) {
                $pages = (int) $e->documents->sum('pages');
                $this->audit->log($e, 'initialed', "{$r->name} rubricou ".($pages === 1 ? 'a página' : "as {$pages} páginas").' do documento (rubrica: '.$r->initialsText().')', $r, ['pages' => $pages]);
            }
            $how = $r->authLabel() ? ' ('.mb_strtolower($r->usedAuthLabel()).')' : '';
            $this->audit->log($e, 'signed', "{$r->name} {$r->signedSentence()}{$how}", $r, array_filter(['signature_type' => $r->signature_type, 'auth_method' => $r->authMethod(), 'auth_methods' => count($r->authMethods()) > 1 ? $r->authMethods() : null, 'sign_as' => $r->signAs() ?: null]));

            return true;
        });
        if (! $signed) {
            return;
        }

        // Agenda de contatos da conta: o CPF ou CNPJ que a pessoa digitou vai para o contato ligado a ela, se ainda não tem.
        app(ContactBook::class)->signed($r);

        $this->webhooks->envelope($e, 'recipient.signed', $r);
        $this->envelopes->activateRoutingOrder($e->fresh());
        // Sino: "assinou" para o remetente enquanto falta alguém (concluído já avisou) e o "para você assinar" lido.
        app(EnvelopeAlerts::class)->signed($e, $r);
    }

    public function decline(Recipient $r, string $reason): void
    {
        $this->assertCanAct($r);
        // Só quem assina, aprova ou testemunha recusa: a recusa encerra o envelope de todos.
        if (! $r->signs()) {
            throw ValidationException::withMessages(['reason' => 'Só quem assina pode recusar o documento. Em caso de dúvida, fale com quem enviou.']);
        }
        $e = $r->envelope;
        DB::transaction(function () use ($r, $e, $reason) {
            $e->lockStatus();
            $r->refresh();
            if ($this->state($r) !== 'sign') {
                throw ValidationException::withMessages(['envelope' => 'Este documento não está mais disponível para recusa. Abra o link de novo para ver a situação dele.']);
            }
            $r->update(['status' => 'declined', 'declined_at' => now(), 'decline_reason' => mb_substr($reason, 0, 500)]);
            $e->update(['status' => 'declined', 'declined_at' => now(), 'status_changed_at' => now()]);
            $this->audit->log($e, 'declined', "{$r->name} recusou-se a assinar. Motivo: {$reason}", $r);
        });
        $this->notifier->declined($e, $r);
        // Demais destinatários já notificados recebem um aviso cada (sem repetir para o remetente nem para o mesmo e-mail).
        $notified = [$e->watcher()?->email, $r->email];
        foreach ($e->recipients as $other) {
            if ($other->id === $r->id || ! in_array($other->status, ['sent', 'delivered', 'signed'], true)
                || collect($notified)->contains(fn ($email) => Notifier::sameEmail($email, $other->email))) {
                continue;
            }
            $notified[] = $other->email;
            $this->notifier->declined($e, $r, $other);
        }
        $this->webhooks->envelope($e, 'recipient.declined', $r);
        $this->webhooks->envelope($e, 'envelope.declined');
        app(EnvelopeAlerts::class)->declined($e, $r);
    }

    /**
     * Confere as formas de autenticação antes de concluir: todas as escolhidas pelo remetente, na ordem das etapas.
     *
     * @throws ValidationException
     */
    protected function authenticate(Recipient $r, ?string $code, ?array $origin = null): void
    {
        foreach ($r->authMethods() as $method) {
            $this->authenticateOne($r, $method, $code, $origin);
        }
    }

    /** @throws ValidationException */
    protected function authenticateOne(Recipient $r, string $method, ?string $code, ?array $origin = null): void
    {
        switch ($method) {
            case 'whatsapp_sign':
                // Pelo WhatsApp: o toque em Assinar e o Flow com o CPF e o aceite já conferidos (WhatsAppSigning). Pela
                // página (o link pessoal de reserva, quando o WhatsApp falha), vale como o link pessoal.
                if (($origin['channel'] ?? null) === 'whatsapp' && ! $r->whatsappSignings()->where('status', 'confirming')->whereNotNull('confirmed_at')->exists()) {
                    throw ValidationException::withMessages(['whatsapp' => 'Confirme a assinatura no WhatsApp.']);
                }
                break;
            case 'signature':
                if (! $r->signature_path || $r->signature_type !== 'draw') {
                    throw ValidationException::withMessages(['signature' => 'Desenhe sua assinatura para concluir.']);
                }
                break;
            case 'email':
            case 'sms':
            case 'whatsapp':
                // Token por SMS pelo Firebase: o código digitado chega como o token do Firebase (SmsCodes::verify).
                $digits = $method === 'sms' && FirebasePhoneAuth::looksLikeToken($code) ? trim((string) $code) : (string) preg_replace('/\D+/', '', (string) $code);
                if ($digits === '') {
                    throw ValidationException::withMessages(['code' => $method === 'email' ? 'Informe o código de 6 dígitos enviado ao seu e-mail.' : 'Informe o código de 6 dígitos enviado ao seu celular.']);
                }
                $codes = $this->tokenCodes($r);
                $via = $codes->sentVia('signing', $r);
                try {
                    $codes->verify('signing', $r, $digits);
                } catch (RuntimeException $ex) {
                    $this->audit->log($r->envelope, "{$via}_code_failed", "Código de assinatura incorreto ou expirado informado por {$r->name}", $r);

                    throw ValidationException::withMessages(['code' => $ex->getMessage()]);
                }
                $r->rememberCodeVia('token', $via === $method ? null : $via);
                $this->audit->log($r->envelope, 'signature_token_verified', "Assinatura de {$r->name} confirmada com o código enviado ".self::tokenVia($via).' ['.$r->tokenDestinationMasked().']', $r, ['channel' => $via]);
                break;
            case 'document':
                // Pela página, a frente e o verso; pelo WhatsApp (12/12/2026), a foto do lado com a foto basta (o Flow pede
                // uma só). A origem whatsapp só vem do WhatsAppSigning, depois do Flow conferido; a página nunca a passa.
                $sides = $r->identityDocuments()->pluck('side')->all();
                $needed = ($origin['channel'] ?? null) === 'whatsapp' ? ['front'] : IdentityDocument::DOCUMENT_SIDES;
                if (array_diff($needed, $sides)) {
                    throw ValidationException::withMessages(['document' => ($origin['channel'] ?? null) === 'whatsapp'
                        ? 'Fotografe o seu documento pessoal para concluir.'
                        : 'Fotografe a frente e o verso do seu documento pessoal para concluir.']);
                }
                break;
            case 'selfie':
                if (! $r->identityDocuments()->where('side', 'selfie')->exists()) {
                    throw ValidationException::withMessages(['selfie' => 'Tire a selfie segurando o seu documento para concluir.']);
                }
                break;
        }
    }

    /** Códigos do canal do token (e-mail, SMS ou WhatsApp); no celular, os mesmos do código do signatário. */
    public function tokenCodes(Recipient $r): VerificationCodes
    {
        return match ($r->tokenMethod()) {
            'email' => app(EmailCodes::class),
            'sms' => app(SmsCodes::class),
            default => app(WhatsAppCodes::class),
        };
    }

    /** "por e-mail", "por SMS", "pelo WhatsApp". */
    public static function tokenVia(?string $method): string
    {
        return match ($method) {
            'email' => 'por e-mail',
            'sms' => 'por SMS',
            default => 'pelo WhatsApp',
        };
    }

    /**
     * Envia (ou reenvia) o token de assinatura ao e-mail ou ao celular do destinatário.
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    public function sendToken(Recipient $r): void
    {
        $this->assertCanAct($r);
        if (! ($to = $r->tokenDestination())) {
            throw new RuntimeException('Este documento não usa código de assinatura.');
        }
        $e = $r->envelope;
        $method = (string) $r->tokenMethod();
        $sms = $method === 'sms';
        $codes = $this->tokenCodes($r);
        $codes->send('signing', $r, $to, ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $r->envelope_id], array_filter([
            'nome' => $sms ? SmsService::firstName($r->name) : null, 'remetente' => $e->sender?->name, 'empresa' => $e->account?->name, 'documento' => $e->subject,
        ], fn ($v) => $v !== null));
        $via = $codes->sentVia('signing', $r);
        $this->audit->log($e, "{$via}_code_sent", 'Código de assinatura enviado '.self::tokenVia($via)." a {$r->name} [".$r->tokenDestinationMasked().']', $r);
    }

    /**
     * Forma de autenticação para a tela de assinatura (sem dados das fotos do documento além do lado e do tipo).
     *
     * @return array<string, mixed>|null
     */
    public function authState(Recipient $r, string $token): ?array
    {
        $method = $r->authMethod();
        if (! $method) {
            return null;
        }
        // Assinatura pelo WhatsApp aberta pela página (link pessoal de reserva): a tela segue como o link pessoal.
        if ($method === 'whatsapp_sign') {
            return ['method' => 'link', 'methods' => ['link'], 'label' => Recipient::AUTH_METHODS['link']];
        }
        // method: a principal (a primeira etapa); methods: todas, na ordem das etapas (várias formas, 28/11/2026).
        // Com o documento pessoal (12/12/2026), a assinatura pelo WhatsApp pela página vale como o link: fica só a etapa do
        // documento.
        $state = ['method' => $method, 'methods' => array_values(array_diff($r->authMethods(), ['whatsapp_sign'])), 'label' => $r->authLabel()];
        if ($r->usesToken()) {
            $codes = $this->tokenCodes($r);
            $sent = (bool) $codes->pending('signing', $r);
            $state['token'] = [
                'channel' => $r->tokenMethod(),
                // Por onde o código na mão da pessoa saiu (a reserva por SMS do WhatsApp): só muda o texto da tela.
                'via' => $sent ? $codes->sentVia('signing', $r) : $r->tokenMethod(),
                'masked' => $r->tokenDestinationMasked(),
                'sent' => $sent,
                'resend_in' => $codes->cooldown('signing', $r),
                'ttl' => VerificationCodes::TTL_MINUTES,
            ];
        }
        if ($r->hasAuth('document')) {
            $docs = $r->identityDocuments()->get()->keyBy('side');
            $state['document'] = [
                // Sempre disponível (a conferência mínima é só GD, sem nada a instalar no servidor); a tela ainda confere o campo.
                'available' => true,
                'types' => IdentityDocument::TYPES,
                'front' => $this->capturedSide($docs->get('front')),
                'back' => $this->capturedSide($docs->get('back')),
                // Continuar no celular: o mesmo link pessoal (QR Code gerado pelo servidor).
                'handoff_url' => ShortLink::signing($token),
            ];
        }
        if ($r->hasAuth('selfie')) {
            $selfie = $r->identityDocuments()->where('side', 'selfie')->first();
            $state['selfie'] = [
                'available' => app(IdDocumentService::class)->selfieAvailable(),
                'types' => IdentityDocument::TYPES,
                'photo' => $this->capturedSide($selfie),
                'handoff_url' => ShortLink::signing($token),
            ];
        }

        return $state;
    }

    /**
     * CPF ou CNPJ pedido antes de assinar, para a tela (null quando o remetente não pediu). O número já informado sai
     * parcialmente oculto, como no histórico da trilha: o link pode ser aberto por mais de uma pessoa.
     *
     * @return array{value: string|null, kind: string|null}|null
     */
    public function taxIdState(Recipient $r): ?array
    {
        if (! $r->requiresTaxId()) {
            return null;
        }
        $informed = $r->acceptsTaxId($r->tax_id) ? $r->tax_id : null;

        return ['value' => $informed ? TaxId::mask($informed) : null, 'kind' => TaxId::kind($informed)];
    }

    /** @return array{type: string, recognized: string, captured_at: string|null}|null */
    protected function capturedSide(?IdentityDocument $doc): ?array
    {
        return $doc ? ['type' => $doc->document_type, 'recognized' => $doc->typeLabel(), 'captured_at' => $doc->created_at?->toIso8601String()] : null;
    }

    public function assertCanAct(Recipient $r): void
    {
        if ($this->state($r) !== 'sign') {
            throw ValidationException::withMessages(['envelope' => 'Este documento não está disponível para assinatura.']);
        }
        $this->assertUnlocked($r);
    }

    /**
     * Grava o que é de quem está assinando (foto, arquivo, desenho, CPF, campo) só se ainda for a vez dela. Conferir uma
     * foto ou receber um arquivo leva alguns segundos, e nesse meio-tempo a pessoa pode ter assinado em outro aparelho, ou
     * o remetente anulado ou corrigido: depois disso, nenhuma prova muda. O envelope fica travado enquanto grava, como em
     * finish(), e duas gravações ao mesmo tempo entram uma depois da outra.
     *
     * @template T
     *
     * @param  \Closure(): T  $save  só o banco: os arquivos vão antes, e quem chama os apaga se nada foi gravado
     * @return T
     *
     * @throws ValidationException
     */
    public function whileSigning(Recipient $r, \Closure $save): mixed
    {
        return DB::transaction(function () use ($r, $save) {
            $r->envelope->lockStatus();
            $r->refresh();
            if ($this->state($r) !== 'sign') {
                throw ValidationException::withMessages(['envelope' => 'Este documento não está disponível para assinatura.']);
            }

            return $save();
        });
    }

    /** Documento liberado: código de acesso e código pelo celular (WhatsApp ou SMS) já informados nesta sessão. */
    public function assertUnlocked(Recipient $r): void
    {
        if ($this->needsAccessCode($r)) {
            throw ValidationException::withMessages(['access_code' => 'Informe o código de acesso.']);
        }
        if ($this->needsWhatsApp($r)) {
            throw ValidationException::withMessages(['whatsapp' => 'Confirme o código enviado pelo WhatsApp.']);
        }
        if ($this->needsSms($r)) {
            throw ValidationException::withMessages(['sms' => 'Confirme o código enviado por SMS.']);
        }
    }

    public function envelopeFor(Recipient $r): Envelope
    {
        return $r->envelope->load(['documents', 'sender']);
    }
}
