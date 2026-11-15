<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento enviado por quem assina, pedido pelo remetente em Preparar (recipients.attachment_requests): RG, comprovante
 * de residência, contrato social... O arquivo fica cifrado no disco de documentos (SignerAttachments::read) e só o
 * remetente e os administradores da conta o veem; a trilha de assinaturas lista o nome e o SHA-256 de cada um.
 */
class RecipientAttachment extends Model
{
    /** Tipos aceitos: PDF e fotos (JPEG ou PNG). */
    public const MIMES = ['application/pdf' => 'PDF', 'image/jpeg' => 'JPEG', 'image/png' => 'PNG'];

    /** Tamanho máximo de cada arquivo, em KB (10 MB). */
    public const MAX_KB = 10240;

    /** Arquivos por documento pedido (frente e verso, várias páginas...). */
    public const MAX_FILES = 5;

    protected $guarded = ['id'];

    protected $casts = ['size' => 'integer'];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class)->withTrashed();
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
