<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Field;
use App\Models\Recipient;
use App\Services\Proofs\Timestamp\TimestampAuthority;
use App\Services\SignerAttachments;

/** Converte models em arrays enxutos para as páginas Inertia e a API. */
class Presenter
{
    public static function date($d): ?string
    {
        return $d?->toIso8601String();
    }

    public static function envelopeRow(Envelope $e, ?int $userId = null): array
    {
        $actionable = $e->recipients->filter(fn ($r) => $r->needsAction());
        $done = $actionable->filter(fn ($r) => in_array($r->status, ['signed', 'completed'], true))->count();
        // Na vez atual pode haver mais de uma pessoa (assinatura em paralelo): é a sua vez se você é uma delas.
        $current = $actionable->filter(fn ($r) => ! $r->isDone() && $r->routing_order === $e->current_routing_order);
        $email = auth()->user()?->email;
        $mine = $email && $current->contains(fn ($r) => $r->email === $email && in_array($r->status, ['sent', 'delivered'], true));
        $waiting = $current->first();

        return [
            'id' => $e->id,
            'subject' => $e->subject ?: '(sem assunto)',
            'status' => $e->status,
            'status_label' => $e->statusLabel(),
            'recipients' => $e->recipients->pluck('name')->filter()->implode(', '),
            'progress' => $actionable->count() ? round($done / $actionable->count() * 100) : 0,
            'waiting_for' => $e->isInProgress() ? ($mine ? 'me' : $waiting?->name) : null,
            'sender' => $e->sender?->name,
            'sender_id' => $e->sender_id,
            'sender_avatar_url' => $e->sender?->avatarUrl(),
            'folder_id' => $e->folder_id,
            'updated_at' => self::date($e->updated_at),
            // O fim do dia do prazo: o envelope enviado até 22/12/2026 guarda a hora do envio, e os apps o davam por vencido nela.
            'expires_at' => self::date($e->deadline()),
            // A exclusão é definitiva (02/12/2026): o campo fica na API v1 só pela compatibilidade.
            'deleted' => false,
        ];
    }

    /**
     * Quem falta, para as telas do app (a API e o app do iPhone seguem com waiting_for e progress): quantos assinaram de
     * quantos e os nomes de quem tem a vez agora ("1 de 3 · Falta Ana e mais 1").
     *
     * @return array{signed_count: int, total_count: int, waiting_names: list<string>}
     */
    public static function waiting(Envelope $e): array
    {
        $actionable = $e->recipients->filter(fn ($r) => $r->needsAction());
        $current = in_array($e->status, ['sent', 'delivered'], true)
            ? $actionable->filter(fn ($r) => ! $r->isDone() && $r->routing_order === $e->current_routing_order)
            : collect();

        return [
            'signed_count' => $actionable->filter(fn ($r) => in_array($r->status, ['signed', 'completed'], true))->count(),
            'total_count' => $actionable->count(),
            'waiting_names' => $current->pluck('name')->filter()->values()->all(),
        ];
    }

    public static function envelope(Envelope $e): array
    {
        $e->loadMissing(['documents', 'recipients', 'fields', 'sender', 'folder']);

        return [
            'id' => $e->id,
            'is_template' => $e->is_template,
            'sign_mode' => $e->sign_mode,
            'template_name' => $e->template_name,
            'template_description' => $e->template_description,
            'subject' => $e->subject,
            'message' => $e->message,
            'status' => $e->status,
            'status_label' => $e->statusLabel(),
            'editable' => $e->isEditable(),
            'signing_order_enabled' => $e->signing_order_enabled,
            'current_routing_order' => $e->current_routing_order,
            'reminder_enabled' => $e->reminder_enabled,
            'reminder_delay_days' => $e->reminder_delay_days,
            'reminder_frequency_days' => $e->reminder_frequency_days,
            'expire_enabled' => $e->expire_enabled,
            'expire_after_days' => $e->expire_after_days,
            'expire_warn_days' => $e->expire_warn_days,
            'allow_reassign' => $e->allow_reassign,
            'category' => $e->category,
            'sender' => ['name' => $e->sender?->name, 'email' => $e->sender?->email],
            'folder' => $e->folder?->name,
            'void_reason' => $e->void_reason,
            'final_sha256' => $e->final_sha256,
            'original_sha256' => $e->original_sha256,
            'has_final' => (bool) $e->final_document_path,
            'has_certificate' => (bool) $e->certificate_path,
            'proofs' => self::proofs($e),
            'created_at' => self::date($e->created_at),
            'sent_at' => self::date($e->sent_at),
            'completed_at' => self::date($e->completed_at),
            'voided_at' => self::date($e->voided_at),
            'declined_at' => self::date($e->declined_at),
            'expires_at' => self::date($e->deadline()),
            'updated_at' => self::date($e->updated_at),
            'deleted_at' => null,
            'documents' => $e->documents->map(fn (Document $d) => self::document($d))->values(),
            'recipients' => $e->recipients->map(fn (Recipient $r) => self::recipient($r))->values(),
            'fields' => $e->fields->map(fn (Field $f) => self::field($f))->values(),
        ];
    }

    /** Modelo na API v1: o mesmo formato de envelope, com os papéis e o uso do modelo. */
    public static function template(Envelope $e): array
    {
        return self::envelope($e) + [
            'roles' => $e->recipients->map(fn (Recipient $r) => $r->roleLabel())->filter()->values()->all(),
            'uses' => $e->template_use_count,
            'last_used_at' => self::date($e->template_last_used_at),
        ];
    }

    /** Linha da lista de modelos (`GET /api/v1/templates`). */
    public static function templateRow(Envelope $e): array
    {
        return [
            'id' => $e->id,
            'name' => $e->template_name ?: 'Modelo sem título',
            'description' => $e->template_description,
            'roles' => $e->recipients->map(fn (Recipient $r) => $r->roleLabel())->filter()->values()->all(),
            'documents' => $e->documents->count(),
            'uses' => $e->template_use_count,
            'sender' => $e->sender?->name,
            'sender_id' => $e->sender_id,
            'created_at' => self::date($e->created_at),
            'updated_at' => self::date($e->updated_at),
        ];
    }

    /**
     * Provas do envelope concluído (carimbo do tempo e selo ICP-Brasil): só dados públicos e o estado real.
     * null = a integração não estava ativa na conclusão (não aplicado).
     */
    public static function proofs(Envelope $e): array
    {
        $e->loadMissing('proofs');
        $one = function (?EnvelopeProof $p) {
            if (! $p) {
                return null;
            }

            return [
                'status' => $p->status,
                'issued' => $p->isIssued(),
                'issued_at' => self::date($p->issued_at),
                'verified_at' => self::date($p->verified_at),
                'attempts' => $p->attempts,
                'last_attempt_at' => self::date($p->last_attempt_at),
                'next_attempt_at' => $p->status === 'pending' ? self::date($p->next_attempt_at) : null,
                'last_error' => $p->status === 'issued' ? null : $p->last_error,
                'sha256' => $p->sha256,
                'serial' => $p->kind === 'timestamp' ? $p->meta('serial') : $p->meta('serial_hex'),
                'policy' => $p->kind === 'timestamp' ? $p->meta('policy') : $p->meta('signature_policy'),
                'authority' => $p->kind === 'timestamp' ? $p->meta('tsa_name') : $p->meta('subject_name'),
                // Nome curto da autoridade do carimbo emitido (FreeTSA ou a reserva, DigiCert).
                'provider' => $p->kind === 'timestamp' && $p->isIssued() ? TimestampAuthority::of($p)::NAME : null,
                'cnpj' => $p->kind === 'seal' ? $p->meta('cnpj') : null,
                'issuer_name' => $p->kind === 'seal' ? $p->meta('issuer_name') : null,
                'development' => (bool) $p->meta('development'),
            ];
        };

        return ['timestamp' => $one($e->proof('timestamp')), 'seal' => $one($e->proof('seal')), 'package' => $e->hasIssuedProofs()];
    }

    public static function document(Document $d, ?string $url = null): array
    {
        return [
            'id' => $d->id,
            'name' => $d->name,
            'order' => $d->order,
            'pages' => $d->pages,
            'page_sizes' => $d->page_sizes,
            'size' => $d->size,
            'restricted' => (bool) $d->restricted,
            'digitally_signed' => (bool) $d->digitally_signed,
            'url' => $url ?? route('documents.show', [$d->envelope_id, $d->id]),
        ];
    }

    public static function recipient(Recipient $r): array
    {
        return [
            'id' => $r->id,
            'type' => $r->type,
            'type_label' => Recipient::TYPES[$r->type] ?? $r->type,
            'role_name' => $r->role_name,
            'name' => $r->name,
            'email' => $r->email,
            'routing_order' => $r->routing_order,
            'status' => $r->status,
            'status_label' => Recipient::STATUS_LABELS[$r->status] ?? $r->status,
            'has_access_code' => (bool) $r->access_code,
            'phone' => $r->phone,
            // Forma de envio (e-mail, WhatsApp ou SMS) e códigos exigidos pelo celular.
            'channel' => $r->channel(),
            'whatsapp_auth' => (bool) $r->whatsapp_auth,
            'sms_auth' => (bool) $r->sms_auth,
            // Forma de autenticação (null: quem não assina ou destinatário anterior à opção, que assina pelos campos).
            'auth_method' => $r->authMethod(),
            // Todas as formas, na ordem das etapas (várias desde 28/11/2026); auth_method é a primeira.
            'auth_methods' => $r->authMethods() ?: null,
            'auth_label' => $r->authLabel(),
            // CPF ou CNPJ antes de assinar (null: quem não assina ou destinatário anterior à opção) e o número informado.
            'require_tax_id' => $r->signs() ? $r->require_tax_id : null,
            'tax_id' => $r->tax_id ? TaxId::format($r->tax_id) : null,
            // Papéis na assinatura ("assinar como"): os códigos, o texto livre de "Outro" e o nome para mostrar.
            'sign_as' => $r->signAs(),
            'sign_as_label' => in_array('other', $r->signAs(), true) ? $r->sign_as_label : null,
            'sign_as_text' => $r->signAsLabel(),
            // Rubricar todas as páginas e quando a pessoa rubricou.
            'initials' => $r->initialsAllPages(),
            'initialed_at' => self::date($r->initialed_at),
            // Documentos pedidos a quem assina (os arquivos enviados só aparecem para quem gerencia o envelope).
            'attachment_requests' => SignerAttachments::requests($r),
            'color_index' => $r->color_index,
            'sent_at' => self::date($r->sent_at),
            'delivered_at' => self::date($r->delivered_at),
            'signed_at' => self::date($r->signed_at),
            'declined_at' => self::date($r->declined_at),
            'decline_reason' => $r->decline_reason,
        ];
    }

    public static function field(Field $f, bool $withValue = false): array
    {
        return [
            'id' => $f->id,
            'document_id' => $f->document_id,
            'recipient_id' => $f->recipient_id,
            'type' => $f->type,
            'page' => $f->page,
            'x' => (float) $f->x,
            'y' => (float) $f->y,
            'width' => (float) $f->width,
            'height' => (float) $f->height,
            'required' => $f->required,
            'read_only' => $f->read_only,
            'label' => $f->label,
            'tooltip' => $f->tooltip,
            'default_value' => $f->default_value,
            'options' => $f->options,
            'validation' => $f->validation,
            'max_length' => $f->max_length,
            'font' => $f->font,
            'font_size' => $f->font_size,
            'font_color' => $f->font_color,
        ] + ($withValue ? ['value' => $f->value] : []);
    }

    public static function audit(AuditEvent $a): array
    {
        // Pelo link, quem agiu é o destinatário. Até 22/12/2026 o registro levava a sessão do ODSign aberta no navegador dele, que
        // pode ser de outra conta.
        $signer = $a->user_id && in_array($a->action, Trail::PARTICIPANT_ACTIONS, true) ? $a->recipient : null;

        return [
            'id' => $a->id,
            'action' => $a->action,
            'action_label' => AuditEvent::ACTION_LABELS[$a->action] ?? $a->action,
            'description' => $a->action === 'downloaded' ? Trail::downloadName((string) $a->description) : $a->description,
            'actor_name' => $signer ? $signer->name : $a->actor_name,
            'actor_email' => $signer ? $signer->email : $a->actor_email,
            'source' => $a->source,
            'ip' => $a->ip,
            'envelope_status' => $a->envelope_status,
            'document_sha256' => $a->document_sha256,
            'created_at' => self::date($a->created_at),
        ];
    }
}
