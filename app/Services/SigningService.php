<?php

namespace App\Services;

use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Support\Dates;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        abort_if(! $recipient || ! $recipient->envelope, 404, 'Link inválido.');
        abort_if($recipient->token_expires_at && $recipient->token_expires_at->isPast(), 410, 'Este link expirou. Peça ao remetente para reenviar.');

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
            $e->status === 'expired' || ($e->expires_at && $e->expires_at->isPast()) => 'expired',
            $r->status === 'declined' => 'declined',
            in_array($r->status, ['signed', 'completed'], true) => 'signed',
            $e->status === 'correct' => 'correcting',
            $r->routing_order > $e->current_routing_order => 'waiting',
            default => 'sign',
        };
    }

    public function open(Recipient $r): void
    {
        if (in_array($r->status, ['sent', 'created'], true) && $this->state($r) === 'sign') {
            $e = $r->envelope;
            $envelopeDelivered = DB::transaction(function () use ($r, $e) {
                $r->update(['status' => 'delivered', 'delivered_at' => now()]);
                if ($e->status === 'sent') {
                    $e->update(['status' => 'delivered', 'delivered_at' => now(), 'status_changed_at' => now()]);

                    return true;
                }

                return false;
            });
            $docs = $e->documents->pluck('name')->implode(', ');
            $this->audit->log($e, 'opened', "{$r->name} abriu o envelope [documentos: {$docs}]", $r);
            $this->webhooks->envelope($e, 'recipient.delivered', $r);
            if ($envelopeDelivered) {
                // Primeira abertura do envelope (enviado → entregue): evento oferecido em Configurações › Webhooks.
                $this->webhooks->envelope($e, 'envelope.delivered');
            }
            if ($e->account?->setting('notify.viewed', true)) {
                $this->notifier->viewedBySender($e, $r);
            }
        }
    }

    /** Tentativas erradas de código de acesso por destinatário antes de bloquear por ACCESS_CODE_DECAY segundos. */
    public const ACCESS_CODE_MAX_ATTEMPTS = 5;

    public const ACCESS_CODE_DECAY = 900;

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

    /** Remetente exigiu código pelo WhatsApp e ele ainda não foi confirmado nesta sessão. */
    public function needsWhatsApp(Recipient $r): bool
    {
        return $r->whatsapp_auth && $r->phone && ! session("signing.whatsapp.{$r->id}");
    }

    /** Remetente exigiu código por SMS e ele ainda não foi confirmado nesta sessão. */
    public function needsSms(Recipient $r): bool
    {
        return (bool) $r->sms_auth && $r->phone && ! session("signing.sms.{$r->id}");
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
        } catch (\RuntimeException) {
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
        if (! $r->consent_at) {
            $r->update(['consent_at' => now()]);
            $this->audit->log($r->envelope, 'consented', "{$r->name} aceitou o termo de uso de assinatura eletrônica", $r);
        }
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
        $field->update(['value' => $value, 'filled_at' => $value ? now() : null]);

        return $field;
    }

    protected function validationError(Field $f, string $v): ?string
    {
        return match ($f->validation) {
            'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Informe um e-mail válido.',
            'number' => is_numeric(str_replace(',', '.', $v)) ? null : 'Informe apenas números.',
            'letters' => preg_match('/^[\pL\s]+$/u', $v) ? null : 'Informe apenas letras.',
            'date' => preg_match('#^\d{2}/\d{2}/\d{4}$#', $v) ? null : 'Use o formato dd/mm/aaaa.',
            'cpf' => preg_match('/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/', $v) ? null : 'CPF inválido.',
            default => $f->type === 'number' && ! is_numeric(str_replace(',', '.', $v)) ? 'Informe apenas números.' : null,
        };
    }

    /**
     * Adota a assinatura (imagem PNG em base64 gerada no navegador: estilo, desenho ou upload).
     */
    public function adopt(Recipient $r, string $type, string $signaturePng, ?string $initialsPng, string $fullName, string $initials): void
    {
        $this->assertCanAct($r);
        $base = "envelopes/{$r->envelope->account_id}/{$r->envelope_id}/signatures/{$r->id}-".Str::random(8);
        $sig = $this->decodePng($signaturePng);
        $this->storage->put("{$base}-signature.png", $sig);
        $initialsPath = null;
        if ($initialsPng) {
            $this->storage->put("{$base}-initials.png", $this->decodePng($initialsPng));
            $initialsPath = "{$base}-initials.png";
        }
        $r->update([
            'name' => $r->name ?: $fullName,
            'signature_type' => in_array($type, ['style', 'draw', 'upload'], true) ? $type : 'draw',
            'signature_path' => "{$base}-signature.png",
            'initials_path' => $initialsPath,
            'signature_hash' => strtoupper(substr(hash('sha256', $r->id.'|'.$sig.'|'.now()->timestamp), 0, 12)),
        ]);
        $r->fields()->whereIn('type', ['signature', 'initials'])->update(['value' => 'signed', 'filled_at' => now()]);
    }

    protected function decodePng(string $data): string
    {
        $raw = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $data), true);
        if (! $raw || strlen($raw) > 3 * 1024 * 1024) {
            throw ValidationException::withMessages(['signature' => 'Imagem de assinatura inválida (máx. 3 MB).']);
        }
        $img = @imagecreatefromstring($raw);
        if (! $img) {
            throw ValidationException::withMessages(['signature' => 'Imagem de assinatura inválida.']);
        }
        imagesavealpha($img, true);
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /** @return array<int,string> campos obrigatórios pendentes */
    public function missing(Recipient $r): array
    {
        return $r->fields()->where('required', true)->where('read_only', false)
            ->whereNotIn('type', Field::AUTO)->get()
            ->filter(fn (Field $f) => ! $f->isFilled() && ! in_array($f->type, ['approve', 'decline'], true))
            ->map(fn (Field $f) => Field::TYPES[$f->type]['label'] ?? $f->type)->values()->all();
    }

    public function finish(Recipient $r): void
    {
        $this->assertCanAct($r);
        if ($r->type !== 'viewer' && $missing = $this->missing($r)) {
            throw ValidationException::withMessages(['fields' => 'Preencha os campos obrigatórios: '.implode(', ', array_unique($missing)).'.']);
        }
        $e = $r->envelope;
        $tz = $e->sender?->timezone ?: Dates::tz();

        DB::transaction(function () use ($r, $tz) {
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
                'signed_ip' => request()->ip(),
                'signed_user_agent' => substr((string) request()->userAgent(), 0, 1000),
            ]);
        });

        $verb = $r->type === 'viewer' ? 'visualizou e concluiu' : 'assinou';
        $this->audit->log($e, 'signed', "{$r->name} {$verb} o envelope", $r, ['signature_type' => $r->signature_type]);
        $this->webhooks->envelope($e, 'recipient.signed', $r);
        try {
            $this->envelopes->activateRoutingOrder($e->fresh());
        } catch (DocumentStorageException) {
            // A assinatura já está registrada; o PDF final/certificado não pôde ser gravado (armazenamento fora do ar).
            // O envelope continua em curso, sem caminhos inválidos, e a conclusão é refeita por envelopes:process-schedules.
        }
    }

    public function decline(Recipient $r, string $reason): void
    {
        $this->assertCanAct($r);
        $e = $r->envelope;
        $r->update(['status' => 'declined', 'declined_at' => now(), 'decline_reason' => mb_substr($reason, 0, 500)]);
        $e->update(['status' => 'declined', 'declined_at' => now(), 'status_changed_at' => now()]);
        $this->audit->log($e, 'declined', "{$r->name} recusou-se a assinar. Motivo: {$reason}", $r);
        $this->notifier->declined($e, $r);
        // Demais destinatários já notificados recebem um aviso cada (sem repetir para o remetente nem para o mesmo e-mail).
        $notified = [$e->sender?->email, $r->email];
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
    }

    protected function assertCanAct(Recipient $r): void
    {
        if ($this->state($r) !== 'sign') {
            throw ValidationException::withMessages(['envelope' => 'Este documento não está disponível para assinatura.']);
        }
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
