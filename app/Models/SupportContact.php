<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Pessoa que escreveu pelo chat do site ou da central de ajuda: um contato por celular (o WhatsApp informado no chat),
 * com o nome informado. Nada disso é conferido:
 * - o celular igual ao de um usuário liga a conversa ao cadastro dele só como pista para a equipe (linkedUser), nunca
 *   como identidade: os dados da conta continuam só depois do código no e-mail da conta (user_id, verified_at);
 * - a resposta à pergunta das ofertas pelo WhatsApp no chat (o aceite em marketing_whatsapp_at; "Agora não", SAIR e os
 *   outros pedidos para parar em marketing_whatsapp_stopped_at, com a prova em consent_events) vale para a jornada de
 *   quem conversou e não se cadastrou (App\Services\Journeys), que vai para todos, menos quem pediu para parar.
 *
 * Os contatos antigos (antes de 13/11/2026) têm o e-mail do formulário e podem não ter celular.
 */
class SupportContact extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'company', 'user_id', 'verified_at', 'marketing_whatsapp_at', 'marketing_prompted_at', 'marketing_whatsapp_stopped_at', 'last_seen_at'];

    protected $casts = ['verified_at' => 'datetime', 'marketing_whatsapp_at' => 'datetime', 'marketing_prompted_at' => 'datetime', 'marketing_whatsapp_stopped_at' => 'datetime', 'last_seen_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(SupportConversation::class, 'contact_id');
    }

    /**
     * Usuário da plataforma com o mesmo celular (o cadastro exige o celular): a pista que a equipe vê no Chat e o que
     * tira o contato da jornada de quem não se cadastrou. Não confirma a identidade de quem escreveu.
     */
    public function linkedUser(): ?User
    {
        return self::userByPhone($this->phone);
    }

    /** $phone: dígitos com DDI, como o app guarda (Phone::normalize). */
    public static function userByPhone(?string $phone): ?User
    {
        $phone = (string) preg_replace('/\D+/', '', (string) $phone);

        return $phone !== '' ? User::where('phone', $phone)->where('is_superadmin', false)->orderByDesc('phone_verified_at')->orderByDesc('id')->first() : null;
    }

    /**
     * Contatos do site com um número recebido da Meta (wa_id: o celular brasileiro antigo pode vir sem o 9).
     *
     * @return Collection<int, self>
     */
    public static function byWhatsapp(?string $waId): Collection
    {
        $numbers = Phone::fromWhatsapp($waId);

        return $numbers ? self::whereIn('phone', $numbers)->get() : collect();
    }

    /** Primeiro nome para as mensagens (o nome digitado no chat). */
    public function firstName(): string
    {
        $first = trim((string) strtok(trim((string) $this->name), ' '));

        return $first !== '' ? $first : 'tudo bem';
    }
}
