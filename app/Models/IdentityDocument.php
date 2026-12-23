<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto do documento pessoal de um signatário (frente ou verso), tirada pela câmera do navegador (sem reconhecimento do
 * texto desde 16/11/2026; desde 02/12/2026 só a conferência mínima de luz, forma de documento e nitidez, cujas medidas
 * ficam em analysis.quality), ou a selfie com o documento (side = 'selfie', forma de autenticação
 * "Selfie com documento"), com o rosto detectado e o documento ao lado. O arquivo fica cifrado (IdDocumentService::read);
 * a análise guarda os dados da captura e, na selfie, os marcadores reconhecidos, a posição do rosto e a qualidade da
 * imagem, nunca o texto lido do documento.
 */
class IdentityDocument extends Model
{
    use HasNumericKey;

    public const SIDES = ['front' => 'Frente', 'back' => 'Verso', 'selfie' => 'Selfie com documento'];

    /** Lados do documento pessoal (forma "Documento pessoal"); a selfie é a foto única da forma "Selfie com documento". */
    public const DOCUMENT_SIDES = ['front', 'back'];

    /** Tipos que o signatário escolhe antes de fotografar. */
    public const TYPES = [
        'rg' => 'RG ou Carteira de Identidade (CIN)',
        'cnh' => 'CNH (carteira de motorista)',
        'other' => 'Outro documento oficial com foto',
    ];

    /** Nome curto do tipo (comprovante e trilha de assinaturas): o reconhecido na selfie ou o escolhido pelo signatário. */
    public const RECOGNIZED = [
        'rg' => 'RG/CIN',
        'cnh' => 'CNH',
        'other' => 'documento oficial',
    ];

    protected $guarded = ['id'];

    protected $casts = ['analysis' => 'array'];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }

    public function sideLabel(): string
    {
        return self::SIDES[$this->side] ?? $this->side;
    }

    /** Tipo para mostrar: o reconhecido na imagem ou, sem reconhecimento, o escolhido pelo signatário. */
    public function typeLabel(): string
    {
        return self::RECOGNIZED[$this->recognized_type ?: $this->document_type] ?? self::RECOGNIZED['other'];
    }

    /** O tipo como prova: ninguém confere o que o signatário escolheu, então a trilha diz de onde ele veio. */
    public function declaredLabel(): string
    {
        return $this->recognized_type ? $this->typeLabel().' reconhecido pelo texto impresso' : 'tipo informado: '.$this->typeLabel();
    }

    /** A câmera como prova: "frontal" só quando o navegador disse que era (na selfie, dá para trocar de câmera). */
    public function cameraLabel(): string
    {
        $capture = $this->analysis['capture'] ?? [];

        return match (true) {
            ($capture['source'] ?? null) === 'whatsapp' => 'câmera do WhatsApp',
            $this->side === 'selfie' && ($capture['facing'] ?? null) === 'user' => 'câmera frontal do navegador',
            default => 'câmera do navegador',
        };
    }
}
