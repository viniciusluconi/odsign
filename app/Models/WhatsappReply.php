<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensagem recebida no WhatsApp da plataforma (toque num botão de resposta rápida ou texto livre), com a intenção
 * reconhecida: saída (SAIR), pedido de ajuda, avaliação positiva, neutra ou negativa, nota do atendimento (1 a 5,
 * das conversas antigas, quando a IA pedia ao encerrar) ou texto. from: o número de quem escreveu; vazio quando a Meta manda só o BSUID (bsuid),
 * de quem usa nome de usuário no WhatsApp.
 */
class WhatsappReply extends Model
{
    public const INTENT_LABELS = [
        'optout' => 'Saiu das mensagens',
        'help' => 'Pediu ajuda',
        'positive' => 'Avaliação positiva',
        'neutral' => 'Avaliação neutra',
        'negative' => 'Avaliação negativa',
        'text' => 'Mensagem livre',
        'rating' => 'Nota do atendimento',
    ];

    /** Tipos que não são texto: o Chat mostra o arquivo (baixado da Meta, que guarda por 7 dias) e a legenda. */
    public const TYPE_LABELS = [
        'image' => 'Imagem',
        'video' => 'Vídeo',
        'audio' => 'Áudio',
        'document' => 'Documento',
        'sticker' => 'Figurinha',
        'location' => 'Localização',
        'contacts' => 'Contato',
        'reaction' => 'Reação',
        'unsupported' => 'Mensagem não suportada',
    ];

    protected $fillable = ['wamid', 'from', 'bsuid', 'user_id', 'whatsapp_message_id', 'journey_send_id', 'conversation_id', 'phone_number_id', 'type', 'text', 'media', 'intent', 'answered'];

    /** media: id do arquivo na Meta, formato, nome e, depois de baixado, a cópia cifrada (WhatsAppChat::fetchMedia). */
    protected $casts = ['media' => 'array', 'answered' => 'boolean'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    /** Texto para o Chat e para a IA: o que a pessoa escreveu ou, em mídia, o tipo e a legenda. */
    public function display(): string
    {
        $label = self::TYPE_LABELS[$this->type] ?? null;

        return $label ? '['.$label.']'.($this->text ? ' '.$this->text : '') : (string) $this->text;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function journey(): BelongsTo
    {
        return $this->belongsTo(JourneySend::class, 'journey_send_id');
    }
}
