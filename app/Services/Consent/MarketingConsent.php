<?php

namespace App\Services\Consent;

use App\Models\ConsentEvent;
use App\Models\SupportContact;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Aceite de dicas, novidades e ofertas por usuário e por canal (WhatsApp e e-mail), como em docs/estrategia-whatsapp.md:
 * caixa desmarcada no cadastro, Meu perfil › Comunicações e o aviso no app. Cada aceite e cada saída ficam em
 * consent_events (data, origem, texto mostrado, IP e navegador), porque a prova do consentimento é do ODSign.
 *
 * Quem conversou pelo chat do site sem cadastro (SupportContact) tem o próprio aceite, só do WhatsApp, dado com um toque
 * no chat (contactText), com a mesma prova e as mesmas saídas (SAIR, "Parar promoções", "Ofertas e anúncios" do
 * WhatsApp e o erro 131050).
 *
 * Mensagens da conta (boas-vindas, pedido e plano) não dependem deste aceite: são parte do contrato.
 */
class MarketingConsent
{
    public const CHANNELS = ['whatsapp' => 'marketing_whatsapp_at', 'email' => 'marketing_email_at'];

    /** Respostas que tiram a pessoa das mensagens de marketing (comparadas sem acento e em maiúsculas). */
    public const STOP_WORDS = ['SAIR', 'PARAR', 'CANCELAR', 'STOP', 'PARAR PROMOCOES'];

    /** Texto da caixa do cadastro e do aviso no app (gravado em cada aceite). */
    public static function text(): string
    {
        return 'Quero receber dicas, novidades e ofertas do '.config('app.name').' por e-mail e WhatsApp. Posso cancelar quando quiser.';
    }

    /** Pergunta das ofertas no chat do site (o chat mostra este texto, com os botões Quero receber e Agora não). */
    public static function contactQuestion(): string
    {
        return 'Quer receber dicas, novidades e ofertas do '.config('app.name').' pelo WhatsApp? No máximo 4 mensagens por mês, e você sai quando quiser respondendo SAIR.';
    }

    /** O que fica gravado em cada aceite de um contato do site: a pergunta mostrada e o botão tocado. */
    public static function contactText(): string
    {
        return self::contactQuestion().' Resposta: Quero receber.';
    }

    public function active(User $user, string $channel = 'whatsapp'): bool
    {
        $column = self::CHANNELS[$channel] ?? null;

        return $column && $user->{$column} !== null;
    }

    /** Liga ou desliga um canal; só grava (e registra) quando muda. */
    public function set(User $user, string $channel, bool $on, string $source, ?string $text = null, ?string $ip = null, ?string $userAgent = null): bool
    {
        $column = self::CHANNELS[$channel] ?? null;
        if (! $column || ($user->{$column} !== null) === $on) {
            return false;
        }
        $user->forceFill([$column => $on ? now() : null, 'marketing_prompted_at' => $user->marketing_prompted_at ?? now()])->saveQuietly();
        ConsentEvent::create([
            'user_id' => $user->id,
            'channel' => $channel,
            'granted' => $on,
            'source' => $source,
            'text' => $on ? mb_substr((string) ($text ?? self::text()), 0, 500) : null,
            'ip' => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
        ]);

        return true;
    }

    /** @param  list<string>  $channels */
    public function grant(User $user, array $channels, string $source, ?string $text = null, ?string $ip = null, ?string $userAgent = null): void
    {
        foreach ($channels as $channel) {
            $this->set($user, $channel, true, $source, $text, $ip, $userAgent);
        }
    }

    /** @param  list<string>  $channels */
    public function revoke(User $user, array $channels, string $source, ?string $ip = null, ?string $userAgent = null): void
    {
        foreach ($channels as $channel) {
            $this->set($user, $channel, false, $source, null, $ip, $userAgent);
        }
    }

    /** Pessoa respondeu "Agora não" no aviso do app: não pergunta de novo (o perfil continua disponível). */
    public function dismiss(User $user): void
    {
        if (! $user->marketing_prompted_at) {
            $user->forceFill(['marketing_prompted_at' => now()])->saveQuietly();
        }
    }

    /** Aviso no app: quem nunca respondeu (usuário antigo ou convidado por um administrador). */
    public function needsPrompt(User $user): bool
    {
        return ! $user->is_superadmin && ! $user->marketing_prompted_at && ! $user->marketing_whatsapp_at && ! $user->marketing_email_at;
    }

    /** Sem marketing por alguns dias (pediu ajuda, teve dificuldade, deu nota baixa): primeiro resolver. */
    public function pause(User $user, int $days = 7): void
    {
        $until = now()->addDays($days);
        if (! $user->marketing_paused_until || $user->marketing_paused_until->lt($until)) {
            $user->forceFill(['marketing_paused_until' => $until])->saveQuietly();
        }
    }

    /**
     * Usuários com o celular de um wa_id recebido (SAIR, "Ofertas e anúncios" do WhatsApp, erro 131050).
     *
     * @return Collection<int, User>
     */
    public function usersByWhatsapp(?string $waId): Collection
    {
        $candidates = Phone::fromWhatsapp($waId);

        return $candidates ? User::whereIn('phone', $candidates)->get() : collect();
    }

    /** Tira do WhatsApp de marketing todos os usuários e contatos do site com o número (devolve quantos saíram). */
    public function revokeWhatsapp(?string $waId, string $source): int
    {
        $n = 0;
        foreach ($this->usersByWhatsapp($waId) as $user) {
            $n += (int) $this->set($user, 'whatsapp', false, $source);
        }
        foreach (SupportContact::byWhatsapp($waId) as $contact) {
            $n += (int) $this->setContact($contact, false, $source);
        }

        return $n;
    }

    // ---------------------------------------------------------------- contatos do chat do site

    public function contactActive(?SupportContact $contact): bool
    {
        return (bool) $contact?->marketing_whatsapp_at;
    }

    /**
     * Aceite (ou saída) de um contato do site, só pelo WhatsApp: grava a resposta (a pergunta não volta) e, quando muda,
     * a prova em consent_events. "Agora não" de quem nunca aceitou só registra que respondeu.
     */
    public function setContact(SupportContact $contact, bool $on, string $source, ?string $text = null, ?string $ip = null, ?string $userAgent = null): bool
    {
        $changed = ($contact->marketing_whatsapp_at !== null) !== $on;
        $contact->forceFill(array_filter([
            'marketing_whatsapp_at' => $changed ? ($on ? now() : null) : false,
            'marketing_prompted_at' => $contact->marketing_prompted_at ? false : now(),
        ], fn ($v) => $v !== false))->saveQuietly();
        if (! $changed) {
            return false;
        }
        ConsentEvent::create([
            'contact_id' => $contact->id,
            'phone' => $contact->phone,
            'channel' => 'whatsapp',
            'granted' => $on,
            'source' => $source,
            'text' => $on ? mb_substr((string) ($text ?? self::contactText()), 0, 500) : null,
            'ip' => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
        ]);

        return true;
    }

    /** Contato do site ainda sem resposta à pergunta das ofertas (o chat pergunta uma vez por contato). */
    public function contactNeedsPrompt(?SupportContact $contact): bool
    {
        return $contact && $contact->phone && ! $contact->marketing_prompted_at && ! $contact->marketing_whatsapp_at;
    }

    /** Resposta é um pedido de saída? ("Sair", "parar", "Parar promoções"...). */
    public static function isStop(?string $text): bool
    {
        $t = strtoupper(Str::ascii((string) $text));
        $t = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Z ]/', '', $t)));

        return in_array($t, self::STOP_WORDS, true);
    }

    /**
     * Situação para Meu perfil › Comunicações.
     *
     * @return array{whatsapp: bool, email: bool, since: array<string, array{at: string, source: string}|null>}
     */
    public function status(User $user): array
    {
        $since = [];
        foreach (array_keys(self::CHANNELS) as $channel) {
            $last = $this->active($user, $channel) ? ConsentEvent::where('user_id', $user->id)->where('channel', $channel)->where('granted', true)->latest('id')->first() : null;
            $since[$channel] = $last ? ['at' => $last->created_at->toIso8601String(), 'source' => ConsentEvent::SOURCES[$last->source] ?? $last->source] : null;
        }

        return ['whatsapp' => $this->active($user, 'whatsapp'), 'email' => $this->active($user, 'email'), 'since' => $since];
    }
}
