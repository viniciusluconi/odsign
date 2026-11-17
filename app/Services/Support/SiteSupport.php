<?php

namespace App\Services\Support;

use App\Models\ActivityLog;
use App\Models\AssistantUsage;
use App\Models\Setting;
use App\Models\SupportContact;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Services\Consent\MarketingConsent;
use App\Services\SignupService;
use App\Support\Dates;
use App\Support\Phone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Chat do site e da central de ajuda (fase 2 do suporte por IA, docs/estrategia-suporte-ia.md): o canal "site" do
 * atendimento, com a mesma IA (SupportAssistant) e o mesmo Chat do Superadmin. É o painel do app (AppSupport: entrega,
 * pedido da equipe, confirmação automática, nota e o que a janela mostra) com outra identidade:
 *
 * - Quem escreve não está logado: o chat já abre na conversa e o próprio assistente pergunta, num roteiro fixo do
 *   navegador (sem a IA, sem custo e sem nada gravado antes da hora), como pode ajudar, o nome e o WhatsApp; a conversa
 *   nasce com a pergunta, o nome e o celular. O contato (SupportContact, um por celular) junta as conversas do mesmo
 *   número; nada do que foi digitado é conferido, e o contato que já confirmou a identidade não tem o nome trocado por
 *   quem digitar o mesmo número depois.
 * - Celular igual ao de um usuário (o cadastro exige o celular): a conversa fica ligada ao cadastro dele (user_id e
 *   account_id), como no WhatsApp, só como pista para a equipe; a IA não vê essa ligação.
 * - Dicas e ofertas pelo WhatsApp: uma pergunta no chat, uma vez por contato (MarketingConsent::setContact, com a prova;
 *   "Agora não" tira o contato do marketing), para a jornada de quem conversou e não se cadastrou
 *   (App\Services\Journeys). O contato entra na agenda do Chat do WhatsApp (WhatsAppChat::contacts).
 * - A conversa fica presa a um token aleatório de TOKEN_LENGTH caracteres, guardado no banco só como hash (token_hash)
 *   e no navegador no cookie COOKIE: HttpOnly (o JavaScript da página não lê), só nos caminhos /atendimento e no
 *   domínio principal (cookieDomain), para o site e a central de ajuda dividirem a mesma conversa. Sem o cookie, a
 *   conversa não abre; Sair da conversa apaga o cookie (a conversa continua com a equipe).
 * - Dados da conta só depois do código no e-mail da conta (SupportTools, como no WhatsApp).
 * - A resposta da equipe aparece no chat e, quando a pessoa não está com ele aberto, vai pelo WhatsApp informado
 *   (modelo de utilidade da ação support_reply; nas conversas antigas, por e-mail) (AppSupport::notifyContact).
 * - Proteções: o campo escondido (_hp) e o tempo mínimo desde que o chat abriu (MIN_FORM_SECONDS), os limitadores por IP,
 *   por celular e por token (AppServiceProvider) e o teto de gasto diário da IA no canal: atingido, a IA para até 0h
 *   (Brasília) e quem escreve recebe a confirmação automática, com o aviso à equipe.
 *
 * Ajustes em SETTING (Superadmin › Atendimento › Assistente): ligado (desligado por padrão, até passar pela
 * avaliação) e o teto de gasto diário (US$, preço de tabela de AssistantUsageMeter).
 */
class SiteSupport extends AppSupport
{
    public const SETTING = 'support.site';

    public const DEFAULTS = ['enabled' => false, 'daily_budget_usd' => 5.0];

    /** Teto diário aceito na tela (US$). */
    public const MAX_DAILY_BUDGET = 200.0;

    /** Conversa começada antes disto depois de o chat abrir: robô (o navegador manda a hora em que o roteiro começou). */
    public const MIN_FORM_SECONDS = 3;

    /** Tamanho do token do visitante (letras e números; o banco guarda só o SHA-256). */
    public const TOKEN_LENGTH = 40;

    /** Cookie com o token da conversa (HttpOnly, só em /atendimento, no domínio principal do site). */
    public const COOKIE = 'odsign_atendimento';

    /** Validade do cookie, renovada a cada mensagem: a resposta da equipe por e-mail ainda abre a conversa. */
    public const COOKIE_DAYS = 30;

    /** @return array{enabled: bool, daily_budget_usd: float} */
    public static function settings(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        $s = (is_array($saved) ? $saved : []) + self::DEFAULTS;

        return ['enabled' => (bool) $s['enabled'], 'daily_budget_usd' => round(min(self::MAX_DAILY_BUDGET, max(0.0, (float) $s['daily_budget_usd'])), 2)];
    }

    /** @param  array<string, mixed>  $data */
    public static function save(array $data): void
    {
        Setting::put(self::SETTING, json_encode(array_intersect_key($data, self::DEFAULTS) + self::settings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** O botão do chat aparece no site e na central de ajuda? */
    public static function enabled(): bool
    {
        try {
            return self::settings()['enabled'];
        } catch (\Throwable) {
            return false; // sem banco (ou sem a tabela), o site continua sem o chat
        }
    }

    /** Gasto da IA no canal hoje (desde 0h em Brasília), em US$ pelo preço de tabela. */
    public static function spentToday(): float
    {
        $since = now()->timezone(Dates::tz())->startOfDay()->timezone(config('app.timezone'));

        return round((float) AssistantUsage::where('channel', 'site')->where('created_at', '>=', $since)->sum('cost_usd'), 4);
    }

    /** Teto do dia atingido: a IA para de responder no site até 0h (Brasília). */
    public static function overBudget(): bool
    {
        $budget = self::settings()['daily_budget_usd'];

        return $budget <= 0 || self::spentToday() >= $budget;
    }

    /**
     * Página do site ou da central de ajuda: domínio e caminho, sem a consulta nem o fragmento, só dos domínios do
     * próprio site ($host, o domínio do pedido, quando vem só o caminho). Qualquer outra coisa: null.
     */
    public static function page(?string $value, string $host): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $parts = parse_url(str_starts_with($value, '/') ? 'https://'.$host.$value : $value);
        $domain = mb_strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '/');
        $allowed = array_filter([mb_strtolower((string) config('site.domain')), mb_strtolower((string) config('site.docs_domain'))]);
        if (! in_array($domain, $allowed, true) || ! preg_match('#^/[A-Za-z0-9/_.\-]*$#', $path)) {
            return null;
        }

        return mb_substr($domain.($path === '/' ? '' : rtrim($path, '/')), 0, 190);
    }

    /**
     * De onde a pessoa veio (o document.referrer): só o domínio e o caminho, sem a consulta (que pode ter dados
     * pessoais ou tokens de outros sites).
     */
    public static function referrer(?string $value): ?string
    {
        $parts = parse_url(trim((string) $value));
        $domain = mb_strtolower((string) ($parts['host'] ?? ''));
        if ($domain === '' || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! preg_match('/^[a-z0-9.\-]+$/', $domain)) {
            return null;
        }
        $path = (string) ($parts['path'] ?? '');

        return mb_substr($domain.(preg_match('#^/[A-Za-z0-9/_.\-]*$#', $path) && $path !== '/' ? rtrim($path, '/') : ''), 0, 190);
    }

    /** UTM da página (utm_source, utm_medium, utm_campaign): texto curto, só letras, números e sinais simples. */
    public static function utm(mixed $value): array
    {
        $utm = [];
        foreach (['source', 'medium', 'campaign'] as $key) {
            $v = is_array($value) ? trim((string) ($value[$key] ?? '')) : '';
            if ($v !== '' && preg_match('/^[\pL\pN _.\-+]{1,100}$/u', $v)) {
                $utm[$key] = $v;
            }
        }

        return $utm;
    }

    /** O formulário foi enviado rápido demais (robô)? $openedAt: a hora em que ele apareceu (segundos ou milissegundos). */
    public static function tooFast(mixed $openedAt): bool
    {
        $t = (int) $openedAt;
        if ($t > 100_000_000_000) {
            $t = intdiv($t, 1000);
        }

        return $t <= 0 || time() - $t < self::MIN_FORM_SECONDS;
    }

    /**
     * Começa a conversa (o roteiro do chat terminou): o contato do celular (um por número; o que já confirmou a
     * identidade não tem o nome trocado), a ligação com o cadastro do mesmo celular (só como pista, como no WhatsApp), a
     * conversa com um token novo e a primeira mensagem, que já segue para a IA (ou para a equipe). Devolve o token, a
     * única vez que ele existe em texto (vai só no cookie, nunca no corpo da resposta).
     *
     * @param  array{nome: string, celular: string, mensagem: string, pagina?: ?string}  $form
     * @param  array{page?: ?string, referrer?: ?string, utm?: array<string, string>}  $origin
     * @return array{0: string, 1: SupportConversation}
     */
    public function start(array $form, array $origin): array
    {
        $name = self::cleanName($form['nome']);
        $phone = Phone::normalize($form['celular']) ?? throw new \InvalidArgumentException('Celular inválido.');

        $contact = Cache::lock('support-site-contact:'.$phone, 10)->block(5, function () use ($name, $phone) {
            $contact = SupportContact::where('phone', $phone)->latest('id')->first();
            if (! $contact) {
                return SupportContact::create(['name' => $name, 'phone' => $phone, 'last_seen_at' => now()]);
            }
            // Contato que já confirmou a identidade: só o "visto por último" muda (quem digitar o mesmo número depois
            // não troca o nome dele).
            $contact->fill($contact->verified_at ? ['last_seen_at' => now()] : ['name' => $name, 'last_seen_at' => now()])->save();

            return $contact;
        });
        $user = SupportContact::userByPhone($phone);

        $token = Str::random(self::TOKEN_LENGTH);
        $c = SupportConversation::create([
            'channel' => 'site', 'contact_id' => $contact->id, 'token_hash' => self::hashToken($token), 'name' => $name, 'mode' => 'ai',
            'user_id' => $user?->id, 'account_id' => $user?->account_id,
            'origin' => array_filter([
                'page' => $origin['page'] ?? null,
                'referrer' => $origin['referrer'] ?? null,
                'utm' => ($origin['utm'] ?? []) ?: null,
            ]),
        ]);
        $this->receiveSite($c, (string) $form['mensagem'], 'text', $origin['page'] ?? null);

        return [$token, $c->refresh()];
    }

    /** Nome como a pessoa digitou, numa linha só. */
    public static function cleanName(string $name): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $name)), 0, 120);
    }

    /**
     * O que o chat mostra (AppSupport::thread) e, no site, se pergunta das dicas e ofertas pelo WhatsApp: uma vez por
     * contato, para celular brasileiro (o marketing só vai para eles) que não é de um usuário (quem tem conta escolhe em
     * Meu perfil › Comunicações).
     *
     * @return array<string, mixed>
     */
    public function thread(SupportConversation $c, int $after = 0, bool $seen = true): array
    {
        $contact = $c->contact;
        $offer = app(MarketingConsent::class)->contactNeedsPrompt($contact) && SignupService::brazilianMobile($contact?->phone) && ! $c->user_id && ! $contact?->linkedUser();

        return parent::thread($c, $after, $seen) + ['offer' => $offer, 'offer_text' => $offer ? MarketingConsent::contactQuestion() : ''];
    }

    /** Resposta à pergunta das ofertas no chat (com a prova: o texto mostrado, o IP e o navegador). */
    public function offers(SupportConversation $c, bool $accept, ?string $ip, ?string $userAgent): void
    {
        $contact = $c->contact;
        if (! $contact?->phone) {
            return;
        }
        app(MarketingConsent::class)->setContact($contact, $accept, 'site_chat', MarketingConsent::contactText(), $ip, $userAgent);
        ActivityLog::record($accept ? 'support_offers_accepted' : 'support_offers_declined', $c);
    }

    /**
     * Domínio do cookie da conversa: o do site quando a central de ajuda é um subdomínio dele (odsign.com.br e
     * docs.odsign.com.br dividem a conversa). Domínios sem relação: null (cookie só do próprio domínio, sem dividir;
     * um sufixo comum como "com.br" seria recusado pelo navegador).
     */
    public static function cookieDomain(): ?string
    {
        $site = mb_strtolower(trim((string) config('site.domain')));
        $docs = mb_strtolower(trim((string) config('site.docs_domain')));
        if ($site === '' || $docs === '') {
            return null;
        }
        if ($docs === $site || str_ends_with($docs, '.'.$site)) {
            return $site;
        }

        return str_ends_with($site, '.'.$docs) ? $docs : null;
    }

    /** O cookie com o token (renovado a cada mensagem). */
    public static function cookie(string $token, bool $secure): Cookie
    {
        return cookie(self::COOKIE, $token, self::COOKIE_DAYS * 24 * 60, '/atendimento', self::cookieDomain(), $secure, true, false, 'lax');
    }

    /** Apaga o cookie (Sair da conversa ou token que não abre mais nada). */
    public static function forgetCookie(bool $secure): Cookie
    {
        return cookie(self::COOKIE, '', -2628000, '/atendimento', self::cookieDomain(), $secure, true, false, 'lax');
    }

    /**
     * Pedido que muda alguma coisa vindo de outro lugar: só o site e a central de ajuda (o Origin do navegador). Sem o
     * Origin (navegador antigo ou programa), vale: quem não está na página também não tem o cookie da pessoa.
     */
    public static function trustedOrigin(?string $origin): bool
    {
        if ($origin === null || $origin === '') {
            return true;
        }
        $host = mb_strtolower((string) parse_url($origin, PHP_URL_HOST));

        return $host !== '' && in_array($host, array_filter([mb_strtolower((string) config('site.domain')), mb_strtolower((string) config('site.docs_domain'))]), true);
    }

    /** A conversa do token que o navegador mandou (null: token inválido, de outra conversa ou apagada). */
    public function conversationByToken(?string $token): ?SupportConversation
    {
        $token = trim((string) $token);
        if (strlen($token) !== self::TOKEN_LENGTH || ! ctype_alnum($token)) {
            return null;
        }

        return SupportConversation::where('channel', 'site')->where('token_hash', self::hashToken($token))->first();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Mensagem da pessoa no chat do site: entra na conversa, abre o atendimento e vai para a IA (ou para a equipe).
     * $intent "human": o botão Falar com a equipe (a equipe é avisada na hora). $page: a página em que ela está.
     */
    public function receiveSite(SupportConversation $c, string $text, string $intent = 'text', ?string $page = null): SupportMessage
    {
        $text = trim(mb_substr($text, 0, self::MAX_LENGTH));
        $message = SupportMessage::create([
            'conversation_id' => $c->id, 'direction' => 'in', 'body' => $text,
            'intent' => $intent === 'human' ? 'human' : 'text', 'page' => $page,
        ]);
        $c->fill([
            'last_inbound_at' => now(), 'last_message_at' => now(), 'last_direction' => 'in',
            'last_preview' => self::preview($text), 'unread' => min(9999, $c->unread + 1), 'last_seen_at' => now(),
        ])->save();
        $c->contact?->forceFill(['last_seen_at' => now()])->saveQuietly();
        $this->route($c, $message);

        return $message;
    }
}
