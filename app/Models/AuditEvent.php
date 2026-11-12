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
        'deleted' => 'Eliminado',
        'restored' => 'Restaurado',
        'downloaded' => 'Transferido',
        'copy_sent' => 'Cópia enviada',
        'access_code_failed' => 'Falha no código de acesso',
        'access_code_verified' => 'Código de acesso confirmado',
        'whatsapp_sent' => 'WhatsApp enviado',
        'whatsapp_code_sent' => 'Código enviado (WhatsApp)',
        'whatsapp_verified' => 'Identidade confirmada (WhatsApp)',
        'whatsapp_code_failed' => 'Falha no código do WhatsApp',
        'sms_sent' => 'SMS enviado',
        'sms_code_sent' => 'Código enviado (SMS)',
        'sms_verified' => 'Identidade confirmada (SMS)',
        'sms_code_failed' => 'Falha no código do SMS',
        'email_code_sent' => 'Código enviado (e-mail)',
        'email_code_failed' => 'Falha no código do e-mail',
        'signature_token_verified' => 'Token de assinatura confirmado',
        'identity_document_captured' => 'Documento pessoal fotografado',
        'tax_id_informed' => 'CPF ou CNPJ informado',
        'identity_document_viewed' => 'Documento pessoal visualizado',
        'timestamped' => 'Carimbo do tempo (FreeTSA)',
        'sealed' => 'Selo eletrônico ICP-Brasil',
        'document_sealed' => 'Documento assinado com certificado ICP-Brasil',
    ];

    protected $guarded = ['id'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class)->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }
}
