<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Histórico de aceites e saídas de dicas, novidades e ofertas (LGPD, art. 8º, § 2º: o ônus da prova do consentimento
 * é de quem trata os dados). Cada linha guarda o canal, a origem, o texto mostrado, o IP e o navegador.
 */
class ConsentEvent extends Model
{
    public const SOURCES = [
        'signup' => 'Cadastro',
        'profile' => 'Meu perfil',
        'banner' => 'Aviso no app',
        'whatsapp' => 'Resposta no WhatsApp',
        'meta' => '"Ofertas e anúncios" do WhatsApp',
        'delivery' => 'A pessoa pediu à Meta para parar',
    ];

    protected $fillable = ['user_id', 'channel', 'granted', 'source', 'text', 'ip', 'user_agent'];

    protected $casts = ['granted' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
