<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Histórico de aceites e saídas de dicas, novidades e ofertas (LGPD, art. 8º, § 2º: o ônus da prova do consentimento
 * é de quem trata os dados). Cada linha guarda o canal, a origem, o texto mostrado, o IP e o navegador, de um usuário
 * (user_id) ou de quem conversou pelo chat do site sem cadastro (contact_id, com o celular, que fica mesmo se o contato
 * for apagado).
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
        'site_chat' => 'Chat do site',
    ];

    protected $fillable = ['user_id', 'contact_id', 'phone', 'channel', 'granted', 'source', 'text', 'ip', 'user_agent'];

    protected $casts = ['granted' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(SupportContact::class, 'contact_id');
    }
}
