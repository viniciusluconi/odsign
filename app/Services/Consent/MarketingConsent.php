<?php

namespace App\Services\Consent;

use App\Models\ConsentEvent;
use App\Models\SupportContact;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\WhatsAppChat;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Dicas, novidades e ofertas por canal, como em docs/estrategia-whatsapp.md (decisão de 16/11/2026):
 *
 * - WhatsApp: vai para todos, menos quem pediu para parar (marketing_whatsapp_stopped_at): SAIR (também PARAR,
 *   CANCELAR, STOP) ou "Parar promoções", "Ofertas e anúncios" do próprio WhatsApp e o erro 131050 da Meta, o WhatsApp
 *   desligado em Meu perfil › Comunicações e "Agora não" à pergunta das ofertas (aviso do app e chat do site). O pedido
 *   vale para o número: outro cadastro, o contato do chat do site e a conversa do WhatsApp do mesmo número (ou do mesmo
 *   BSUID, de quem não tem cadastro nem contato) também ficam de fora (stopped). Quem aceita de novo (Meu perfil, o aviso
 *   do app, "Quero receber" no chat do site) ou retoma as promoções no próprio WhatsApp volta a receber.
 * - E-mail: só com o aceite (caixa desmarcada no cadastro, o aviso do app e Meu perfil).
 *
 * Cada aceite e cada pedido para parar ficam em consent_events (data, origem, texto mostrado, IP e navegador), como
 * prova: do usuário, do contato do chat do site (com o celular) ou, de quem não tem nenhum dos dois, só do número.
 *
 * Mensagens da conta (boas-vindas, pedido e plano) não dependem disto: são parte do contrato.
 */
class MarketingConsent
{
    public const CHANNELS = ['whatsapp' => 'marketing_whatsapp_at', 'email' => 'marketing_email_at'];

    /** Respostas que tiram a pessoa das mensagens de marketing (comparadas sem acento e em maiúsculas). */
    public const STOP_WORDS = ['SAIR', 'PARAR', 'CANCELAR', 'STOP', 'PARAR PROMOCOES'];

    /** Texto do aviso no app e de Meu perfil (gravado em cada aceite). */
    public static function text(): string
    {
        return 'Quero receber dicas, novidades e ofertas do '.config('app.name').' por e-mail e WhatsApp. Posso cancelar quando quiser.';
    }

    /** Texto da caixa do cadastro (gravado em cada aceite): só o e-mail, que depende do aceite. */
    public static function emailText(): string
    {
        return 'Quero receber dicas, novidades e ofertas do '.config('app.name').' por e-mail. Posso cancelar quando quiser.';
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

    /** O canal está ligado para a pessoa? WhatsApp: ela (e o número dela) não pediu para parar; e-mail: aceitou. */
    public function active(User $user, string $channel = 'whatsapp'): bool
    {
        if ($channel === 'whatsapp') {
            return ! $user->marketing_whatsapp_stopped_at && ! $this->stopped($user->phone);
        }
        $column = self::CHANNELS[$channel] ?? null;

        return $column && $user->{$column} !== null;
    }

    /**
     * Liga ou desliga um canal; só grava (e registra) quando muda. No WhatsApp, desligar é pedir para parar (vale até
     * aceitar de novo) e ligar é o aceite, que também tira os pedidos do mesmo número.
     */
    public function set(User $user, string $channel, bool $on, string $source, ?string $text = null, ?string $ip = null, ?string $userAgent = null): bool
    {
        $column = self::CHANNELS[$channel] ?? null;
        if (! $column) {
            return false;
        }
        $whatsapp = $channel === 'whatsapp';
        $changed = match (true) {
            ! $whatsapp => ($user->{$column} !== null) !== $on,
            $on => ! $user->marketing_whatsapp_at || ! $this->active($user),
            default => ! $user->marketing_whatsapp_stopped_at,
        };
        if (! $changed) {
            return false;
        }
        $user->forceFill([$column => $on ? now() : null, 'marketing_prompted_at' => $user->marketing_prompted_at ?? now()]
            + ($whatsapp ? ['marketing_whatsapp_stopped_at' => $on ? null : now()] : []))->saveQuietly();
        if ($whatsapp && $on) {
            $this->clearStops($user->phone);
        }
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

    /** "Agora não" no aviso do app: é pedir para não receber pelo WhatsApp (o e-mail já depende do aceite). */
    public function decline(User $user, ?string $ip = null, ?string $userAgent = null): void
    {
        $this->set($user, 'whatsapp', false, 'banner', null, $ip, $userAgent);
        $this->prompted($user);
    }

    /** Já respondeu (a caixa do cadastro): o aviso do app não aparece. Não é pedido para parar. */
    public function prompted(User $user): void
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

    // ---------------------------------------------------------------- pelo número

    /**
     * Alguém com este número (cadastro, contato do chat do site ou a conversa do WhatsApp, também pelo BSUID de quem
     * usa nome de usuário) pediu para parar o marketing pelo WhatsApp?
     */
    public function stopped(?string $number, ?string $bsuid = null): bool
    {
        $candidates = $this->candidates($number);

        return ($candidates && (User::withTrashed()->whereIn('phone', $candidates)->whereNotNull('marketing_whatsapp_stopped_at')->exists()
                || SupportContact::whereIn('phone', $candidates)->whereNotNull('marketing_whatsapp_stopped_at')->exists()))
            || $this->conversations($number, $bsuid)->whereNotNull('marketing_stopped_at')->exists();
    }

    /**
     * Pedido para parar que chega pelo número (SAIR, "Ofertas e anúncios" do WhatsApp, erro 131050): tira do marketing
     * os usuários e os contatos do site com o número e a conversa do WhatsApp dele (ou do BSUID); de quem não tem
     * cadastro nem contato, o registro fica só com o número. Devolve quantos registros mudaram.
     */
    public function revokeWhatsapp(?string $waId, string $source, ?string $bsuid = null): int
    {
        $already = $this->stopped($waId, $bsuid);
        $candidates = $this->candidates($waId);
        $users = $candidates ? User::whereIn('phone', $candidates)->get() : collect();
        $contacts = $candidates ? SupportContact::whereIn('phone', $candidates)->get() : collect();
        $n = 0;
        foreach ($users as $user) {
            $n += (int) $this->set($user, 'whatsapp', false, $source);
        }
        foreach ($contacts as $contact) {
            $n += (int) $this->setContact($contact, false, $source);
        }
        $n += $this->conversations($waId, $bsuid)->whereNull('marketing_stopped_at')->update(['marketing_stopped_at' => now()]);
        if (! $already && $candidates && $users->isEmpty() && $contacts->isEmpty()) {
            ConsentEvent::create(['phone' => Phone::fromWaId($waId), 'channel' => 'whatsapp', 'granted' => false, 'source' => $source]);
        }

        return $n;
    }

    /** A pessoa retomou as promoções no próprio WhatsApp ("Ofertas e anúncios"): o número volta a receber. */
    public function resumeWhatsapp(?string $waId, string $source = 'meta'): void
    {
        $candidates = $this->candidates($waId);
        if (! $candidates || ! $this->stopped($waId)) {
            return;
        }
        $records = User::whereIn('phone', $candidates)->whereNotNull('marketing_whatsapp_stopped_at')->get()
            ->concat(SupportContact::whereIn('phone', $candidates)->whereNotNull('marketing_whatsapp_stopped_at')->get());
        $this->clearStops($waId);
        foreach ($records as $record) {
            ConsentEvent::create(['channel' => 'whatsapp', 'granted' => true, 'source' => $source]
                + ($record instanceof User ? ['user_id' => $record->id] : ['contact_id' => $record->id, 'phone' => $record->phone]));
        }
        if ($records->isEmpty()) {
            ConsentEvent::create(['phone' => Phone::fromWaId($waId), 'channel' => 'whatsapp', 'granted' => true, 'source' => $source]);
        }
    }

    /** Tira os pedidos para parar do número: cadastros ($users), contatos do site e a conversa do WhatsApp. */
    protected function clearStops(?string $number, bool $users = true): void
    {
        if ($candidates = $this->candidates($number)) {
            if ($users) {
                User::withTrashed()->whereIn('phone', $candidates)->whereNotNull('marketing_whatsapp_stopped_at')->update(['marketing_whatsapp_stopped_at' => null]);
            }
            SupportContact::whereIn('phone', $candidates)->whereNotNull('marketing_whatsapp_stopped_at')->update(['marketing_whatsapp_stopped_at' => null]);
        }
        $this->conversations($number)->whereNotNull('marketing_stopped_at')->update(['marketing_stopped_at' => null]);
    }

    /** Formas gravadas do número, como veio e no formato da Cloud API, com e sem o 9 do celular (nenhuma para o BSUID). */
    protected function candidates(?string $number): array
    {
        return MetaClient::isBsuid($number) ? [] : array_values(array_unique([...Phone::fromWhatsapp($number), ...Phone::fromWhatsapp(Phone::whatsapp($number))]));
    }

    /** Conversas do WhatsApp do número (chave da Cloud API) ou do BSUID. */
    protected function conversations(?string $number, ?string $bsuid = null): Builder
    {
        $bsuid = WhatsAppChat::bsuid($bsuid ?? (MetaClient::isBsuid($number) ? $number : null));
        $key = WhatsAppChat::key($number);

        return SupportConversation::query()->where(function (Builder $q) use ($key, $bsuid) {
            $q->whereRaw('1 = 0');
            if ($key !== '') {
                $q->orWhere('wa_id', $key);
            }
            if ($bsuid) {
                $q->orWhere('bsuid', $bsuid);
            }
        });
    }

    // ---------------------------------------------------------------- contatos do chat do site

    /** O WhatsApp está ligado para o contato do site: tem celular e nem ele nem o número pediram para parar. */
    public function contactActive(?SupportContact $contact): bool
    {
        return $contact && $contact->phone && ! $contact->marketing_whatsapp_stopped_at && ! $this->stopped($contact->phone);
    }

    /**
     * Resposta de um contato do site, só pelo WhatsApp: "Quero receber" é o aceite (tira o pedido para parar da conversa
     * do mesmo número); "Agora não", SAIR e os outros pedidos tiram o contato do marketing. Grava a resposta (a pergunta
     * não volta) e, quando muda, a prova em consent_events.
     */
    public function setContact(SupportContact $contact, bool $on, string $source, ?string $text = null, ?string $ip = null, ?string $userAgent = null): bool
    {
        $changed = $on ? (! $contact->marketing_whatsapp_at || ! $this->contactActive($contact)) : ! $contact->marketing_whatsapp_stopped_at;
        $contact->forceFill(array_filter([
            'marketing_whatsapp_at' => $changed ? ($on ? now() : null) : false,
            'marketing_whatsapp_stopped_at' => $changed ? ($on ? null : now()) : false,
            'marketing_prompted_at' => $contact->marketing_prompted_at ? false : now(),
        ], fn ($v) => $v !== false))->saveQuietly();
        if (! $changed) {
            return false;
        }
        if ($on) {
            $this->clearStops($contact->phone, users: false); // o cadastro do mesmo número tem as próprias escolhas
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
        return $contact && $contact->phone && ! $contact->marketing_prompted_at && ! $contact->marketing_whatsapp_at && ! $contact->marketing_whatsapp_stopped_at;
    }

    /** Resposta é um pedido de saída? ("Sair", "parar", "Parar promoções"...). */
    public static function isStop(?string $text): bool
    {
        $t = strtoupper(Str::ascii((string) $text));
        $t = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Z ]/', '', $t)));

        return in_array($t, self::STOP_WORDS, true);
    }

    /**
     * Situação para Meu perfil › Comunicações: cada canal ligado ou não e, com o aceite, quando e onde foi dado.
     *
     * @return array{whatsapp: bool, email: bool, since: array<string, array{at: string, source: string}|null>}
     */
    public function status(User $user): array
    {
        $since = [];
        foreach (self::CHANNELS as $channel => $column) {
            $last = $user->{$column} && $this->active($user, $channel) ? ConsentEvent::where('user_id', $user->id)->where('channel', $channel)->where('granted', true)->latest('id')->first() : null;
            $since[$channel] = $last ? ['at' => $last->created_at->toIso8601String(), 'source' => ConsentEvent::SOURCES[$last->source] ?? $last->source] : null;
        }

        return ['whatsapp' => $this->active($user, 'whatsapp'), 'email' => $this->active($user, 'email'), 'since' => $since];
    }
}
