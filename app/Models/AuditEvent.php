<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    public const ACTION_LABELS = [
        'created' => 'Registrado',
        'sent' => 'Convite enviado',
        'resent' => 'Reenviado',
        'reminder_sent' => 'Lembrete enviado',
        'opened' => 'Aberto',
        'consented' => 'Consentimento aceito',
        'viewed' => 'Visualizado',
        'signed' => 'Assinado',
        'completed' => 'Concluído',
        'declined' => 'Recusado',
        'voided' => 'Anulado',
        'corrected' => 'Corrigido',
        'expired' => 'Expirado',
        'deleted' => 'Excluído',
        'restored' => 'Restaurado',
        'downloaded' => 'Transferido',
        'copy_sent' => 'Cópia enviada',
        'access_code_failed' => 'Falha no código de acesso',
        'access_code_verified' => 'Código de acesso confirmado',
        'not_sent' => 'E-mail não enviado',
        'delivery_failed' => 'E-mail não entregue',
        'whatsapp_sent' => 'WhatsApp enviado',
        'whatsapp_code_sent' => 'Código enviado (WhatsApp)',
        'whatsapp_verified' => 'Identidade confirmada (WhatsApp)',
        'whatsapp_code_failed' => 'Falha no código do WhatsApp',
        'whatsapp_signing_sent' => 'Documento enviado (WhatsApp)',
        'whatsapp_signing_read' => 'Mensagem lida (WhatsApp)',
        'whatsapp_signing_clicked' => 'Assinar tocado (WhatsApp)',
        'whatsapp_signing_decline_clicked' => 'Recusar tocado (WhatsApp)',
        'whatsapp_signing_failed' => 'Confirmação não aceita (WhatsApp)',
        'sms_sent' => 'SMS enviado',
        'sms_code_sent' => 'Código enviado (SMS)',
        'sms_verified' => 'Identidade confirmada (SMS)',
        'sms_code_failed' => 'Falha no código do SMS',
        'email_code_sent' => 'Código enviado (e-mail)',
        'email_code_failed' => 'Falha no código do e-mail',
        'signature_token_verified' => 'Código de assinatura confirmado',
        'identity_document_captured' => 'Documento pessoal fotografado',
        'tax_id_informed' => 'CPF ou CNPJ informado',
        'identity_document_viewed' => 'Documento pessoal visualizado',
        'timestamped' => 'Carimbo do tempo',
        'sealed' => 'Selo eletrônico ICP-Brasil',
        'document_sealed' => 'Documento assinado com certificado ICP-Brasil',
        'correction_started' => 'Correção aberta',
        'correction_canceled' => 'Correção cancelada',
        'link_shared' => 'Link de assinatura copiado',
        'recipient_corrected' => 'Destinatário corrigido',
        'recipient_added' => 'Destinatário incluído',
        'recipient_removed' => 'Destinatário retirado',
        'envelope_corrected' => 'Envelope corrigido',
        'initialed' => 'Páginas rubricadas',
        'attachment_uploaded' => 'Documento enviado',
        'attachment_removed' => 'Documento retirado',
        'attachment_viewed' => 'Documento enviado visualizado',
    ];

    protected $guarded = ['id'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }
}
