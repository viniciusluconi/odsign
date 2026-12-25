<?php

namespace App\Services\WhatsApp;

use App\Jobs\SendWhatsAppMessage;
use App\Jobs\SendWhatsAppQrMessage;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\EnvelopeBatchRow;
use App\Models\Integration;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifications\QueuedNotices;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\Qr\QrUnavailable;
use App\Services\WhatsApp\Qr\WahaException;
use App\Support\Dates;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * WhatsApp da plataforma (exclusivo do Superadmin): uma conta WhatsApp Business da Meta, modelos aprovados e o
 * modelo escolhido para cada ação. Usuários e contas nunca conectam o próprio WhatsApp.
 *
 * - sendNow(): códigos (a pessoa espera o resultado; falha vira mensagem na tela).
 * - queue(): avisos de envelope (convite, lembrete...), em segundo plano e sem travar o e-mail.
 * - Cota mensal por plano (Account::limit('max_whatsapp_month')): só as ações de envelope contam.
 *
 * Dois métodos de conexão, um por vez (15/12/2026): a Cloud API da Meta, com os modelos aprovados, ou um número comum
 * conectado por QR Code (WAHA, App\Services\WhatsApp\Qr), que envia as mesmas ações como mensagens comuns (PlainTexts).
 * No QR Code, um código que não sai pelo número vai pela Cloud API, se a ação estiver pronta lá, ou lança QrUnavailable
 * (WhatsAppCodes tenta o SMS); a assinatura pelo WhatsApp (botões e Flow) fica só na Cloud API. Na Cloud API, com a
 * conversa aberta (a pessoa escreveu ao número nas últimas 24 h, ConversationWindows), o mesmo texto comum sai no lugar
 * do modelo, se o Superadmin ligou a opção; o modelo continua sendo a reserva.
 */
class WhatsAppService
{
    /** Marca dos envios do ODSign (biz_opaque_callback_data), devolvida pela Meta na situação de cada mensagem. */
    public const CALLBACK_PREFIX = 'odsign:';

    /** Classificação de qualidade dos números na Meta, da melhor para a pior (UNKNOWN e NA: sem avaliação, não contam). */
    public const QUALITY_RANK = ['GREEN' => 3, 'YELLOW' => 2, 'RED' => 1];

    /** Última classificação conhecida de cada número (id => GREEN|YELLOW|RED), para notar a queda na sincronização. */
    public const QUALITY_SEEN = 'whatsapp.number_quality';

    /** @var array<string, WhatsappAction|null> */
    protected array $actions = [];

    /** @return array<string, mixed> credenciais em uso (painel ativo > .env) */
    public function credentials(): array
    {
        return (array) config('services.whatsapp', []);
    }

    /**
     * Token de verificação e segredo do app para o webhook: valem as credenciais salvas no painel mesmo com a
     * integração desligada (a Meta confere o endereço antes de você ligar), senão o .env.
     *
     * @return array{verify_token: string, app_secret: string}
     */
    public function webhookSecrets(): array
    {
        try {
            $saved = Integration::where('type', 'whatsapp')->first()?->credentials ?? [];
        } catch (\Throwable) {
            $saved = [];
        }
        $env = $this->credentials();

        return [
            'verify_token' => (string) (($saved['verify_token'] ?? null) ?: ($env['verify_token'] ?? '')),
            'app_secret' => (string) (($saved['app_secret'] ?? null) ?: ($env['app_secret'] ?? '')),
        ];
    }

    public function client(?array $credentials = null): MetaClient
    {
        return MetaClient::fromCredentials($credentials ?? $this->credentials());
    }

    public function configured(): bool
    {
        return $this->client()->configured();
    }

    public function qr(): QrConnection
    {
        return app(QrConnection::class);
    }

    /** Método de conexão em uso: a Cloud API da Meta (cloud) ou o número conectado por QR Code (qr). */
    public function method(): string
    {
        return $this->qr()->active() ? 'qr' : 'cloud';
    }

    public function qrMode(): bool
    {
        return $this->method() === 'qr';
    }

    /** Ação configurada (memorizada por requisição). */
    public function action(string $key): ?WhatsappAction
    {
        if (! array_key_exists($key, $this->actions)) {
            try {
                $this->actions[$key] = WhatsappAction::with('template')->find($key);
            } catch (\Throwable) {
                $this->actions[$key] = null; // tabela ainda não migrada
            }
        }

        return $this->actions[$key];
    }

    public function forget(): void
    {
        $this->actions = [];
    }

    /**
     * Situação da ação: pronta para enviar ou a lista do que falta.
     *
     * @return array{ready: bool, issues: list<string>}
     */
    public function status(string $key): array
    {
        $def = WhatsAppActions::get($key);
        if (! $def) {
            return ['ready' => false, 'issues' => ['Ação desconhecida.']];
        }

        return $this->qrMode() ? $this->qrStatus($key) : $this->cloudStatus($key, $def);
    }

    /**
     * No QR Code: a ação tem texto comum, o número foi conectado e a ação está ligada (a mesma chave da Cloud API: as
     * jornadas ligadas lá seguem ligadas aqui). Sessão caída ou freio não tiram a ação do ar: os códigos vão pela reserva
     * e os avisos esperam na fila.
     *
     * @return array{ready: bool, issues: list<string>}
     */
    public function qrStatus(string $key): array
    {
        $issues = [];
        if (! PlainTexts::supports($key)) {
            $issues[] = 'Indisponível no WhatsApp por QR Code: usa os botões e a confirmação da Cloud API. Os envelopes recebem o convite com o link pessoal.';
        }
        $qr = $this->qr();
        if (! $qr->configured()) {
            $issues[] = 'Informe o endereço e a chave do WAHA em Superadmin › WhatsApp › Conexão.';
        } elseif (! $qr->paired()) {
            $issues[] = 'Conecte o número pelo QR Code em Superadmin › WhatsApp › Conexão.';
        }
        $action = $this->action($key);
        if (! $action?->active && ! $issues) {
            $issues[] = 'Ação desligada.';
        }

        return ['ready' => ! $issues && (bool) $action?->active, 'issues' => $issues];
    }

    /** Pronta na Cloud API (a reserva dos códigos no modo QR Code). */
    public function cloudReady(string $key): bool
    {
        $def = WhatsAppActions::get($key);

        return $def && $this->cloudStatus($key, $def)['ready'];
    }

    /**
     * Na Cloud API: credenciais, modelo aprovado e completo e a ação ligada.
     *
     * @param  array<string, mixed>  $def
     * @return array{ready: bool, issues: list<string>}
     */
    public function cloudStatus(string $key, array $def): array
    {
        $issues = [];
        if (! $this->configured()) {
            $issues[] = 'Conecte a conta WhatsApp Business em Superadmin › WhatsApp › Conexão.';
        }
        $action = $this->action($key);
        $template = $action?->template;
        if (! $template) {
            $issues[] = 'Escolha o modelo de mensagem.';
        } else {
            if (! $template->isApproved()) {
                $issues[] = 'O modelo "'.$template->name.'" ainda não está aprovado pela Meta ('.(WhatsappTemplate::STATUS_LABELS[$template->status] ?? $template->status).').';
            }
            array_push($issues, ...TemplateSchema::issues($template, $def['category'], $def['variables'], $action->mapping ?? [], $def));
        }
        // Assinatura pelo WhatsApp: o Assinar abre o Flow de confirmação (CPF e aceite), publicado na Meta.
        if (! empty($def['replies']) && ! preg_match('/^\d{5,30}$/', (string) $action?->option('flow_id'))) {
            $issues[] = 'Informe o ID do Flow de confirmação (CPF e aceite), publicado na Meta.';
        }
        if ($action && ! $action->active && ! $issues) {
            $issues[] = 'Ação desligada.';
        }

        return ['ready' => ! $issues && (bool) $action?->active, 'issues' => $issues];
    }

    public function ready(string $key): bool
    {
        return $this->status($key)['ready'];
    }

    /** Confirmação do celular obrigatória antes de usar o app: só com a opção ligada no Superadmin e o envio do código pronto. */
    public function phoneVerificationRequired(): bool
    {
        return $this->ready('phone_verification') && (bool) $this->action('phone_verification')?->option('required', false);
    }

    // ---------------------------------------------------------------- cota

    /** @return array{limit: int|null, used: int, remaining: int|null} limit null = ilimitado */
    public function quota(?Account $account): array
    {
        if (! $account) {
            return ['limit' => null, 'used' => 0, 'remaining' => null];
        }
        $limit = $account->limit('max_whatsapp_month');
        $used = WhatsappMessage::countingQuota($account->id)->count();

        return ['limit' => $limit, 'used' => $used, 'remaining' => $limit === null ? null : max(0, $limit - $used)];
    }

    public function hasQuota(?Account $account, int $needed = 1): bool
    {
        $q = $this->quota($account);

        return $q['remaining'] === null || $q['remaining'] >= $needed;
    }

    /** Códigos por mês que uma pessoa ainda recebe com a cota da conta esgotada: a assinatura não trava, e o custo tem teto. */
    public const CODES_OVER_QUOTA = 3;

    /**
     * A mensagem sai agora? Com a cota do plano esgotada, só o código de quem assina um envelope já enviado (`force`), até
     * CODES_OVER_QUOTA por pessoa no mês.
     *
     * @throws RuntimeException com a mensagem para a pessoa
     */
    public function assertQuota(string $action, array $def, ?Account $account, array $context): void
    {
        if (empty($def['quota']) || $this->hasQuota($account)) {
            return;
        }
        if (empty($def['force'])) {
            throw new RuntimeException('O limite mensal de mensagens por WhatsApp do plano foi atingido.');
        }
        $recipient = $context['recipient_id'] ?? null;
        if ($recipient && WhatsappMessage::countingQuota($account->id)->where('recipient_id', $recipient)->where('action', $action)->count() >= self::CODES_OVER_QUOTA) {
            throw new RuntimeException('Você já pediu muitos códigos para este documento. Fale com quem o enviou.');
        }
    }

    /**
     * O que o remetente pode usar ao preparar um envelope (tela Preparar).
     *
     * @return array{available: bool, invite: bool, reminder: bool, code: bool, limit: int|null, used: int, remaining: int|null}
     */
    public function senderOptions(?Account $account): array
    {
        $q = $this->quota($account);
        $invite = $this->ready('signing_invite');
        $reminder = $this->ready('signing_reminder');
        $code = $this->ready('signing_code');
        $included = $q['limit'] === null || $q['limit'] > 0;

        return ['available' => $included && ($invite || $reminder || $code), 'invite' => $invite, 'reminder' => $reminder, 'code' => $code] + $q;
    }

    // ---------------------------------------------------------------- envio

    /**
     * Envia agora (códigos de verificação). Lança RuntimeException com mensagem para a pessoa.
     *
     * @param  array<string, string|null>  $values  variáveis da ação
     * @param  array{account_id?: int|null, user_id?: int|null, recipient_id?: int|null, envelope_id?: string|null}  $context
     */
    public function sendNow(string $action, string $to, array $values, array $context = [], bool $test = false, array $extras = []): WhatsappMessage
    {
        $def = WhatsAppActions::get($action) ?? throw new RuntimeException('Ação desconhecida.');
        if ($this->qrMode()) {
            return $this->sendNowQr($action, $def, $to, $values, $context, $test);
        }

        return $this->sendNowCloud($action, $def, $to, $values, $context, $test, $extras);
    }

    /** Envio agora pela Cloud API (também a reserva dos códigos no modo QR Code). */
    protected function sendNowCloud(string $action, array $def, string $to, array $values, array $context = [], bool $test = false, array $extras = []): WhatsappMessage
    {
        $status = $this->cloudStatus($action, $def);
        // Teste do Superadmin: vale com a ação desligada (para conferir antes de ligar), nunca sem modelo aprovado.
        $blocking = $test ? array_values(array_diff($status['issues'], ['Ação desligada.'])) : ($status['ready'] ? [] : ['indisponível']);
        if ($blocking) {
            throw new RuntimeException($test ? $blocking[0] : 'O envio pelo WhatsApp não está disponível no momento. Tente mais tarde ou fale com o suporte.');
        }
        $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
        $this->assertQuota($action, $def, $account, $context);
        [$message, $components] = $this->prepare($action, $to, $values, $context, (bool) $def['quota'], $extras);
        $error = $this->deliver($message, $components, text: $this->sessionText($action, $to, $values, $extras));
        // Sem confirmação, o código pode já ter chegado: vale como enviado, e a pessoa pede outro se precisar.
        if ($error && ($test || ! $error->unconfirmed)) {
            throw new RuntimeException($error->publicMessage());
        }

        return $message;
    }

    /** Texto comum da ação (PlainTexts), com o texto editado no Superadmin: o do QR Code e o da conversa aberta. */
    public function plainText(string $action, array $values): string
    {
        return PlainTexts::render($action, $values, $this->action($action)?->option('text'));
    }

    /**
     * Na Cloud API, com o "Texto comum com a conversa aberta" ligado e a pessoa tendo escrito ao número nas últimas
     * 24 h (ConversationWindows), o texto comum que sai no lugar do modelo; null: vai o modelo. Nunca com o PDF ou os
     * botões da assinatura pelo WhatsApp ($extras), que só existem no modelo.
     *
     * @param  array<string, string|null>  $values
     */
    public function sessionText(string $action, string $to, array $values, array $extras = []): ?string
    {
        if (array_filter($extras) || $this->qrMode() || ! PlainTexts::supports($action) || ! app(ConversationWindows::class)->open($to)) {
            return null;
        }

        return $this->plainText($action, $values);
    }

    /**
     * Envio agora pelo número conectado por QR Code, como mensagem comum. Não saiu (sessão fora, 463, 475, limites ou
     * erro do WAHA): vai pela Cloud API, se a ação estiver pronta lá; senão, QrUnavailable (WhatsAppCodes tenta o SMS).
     * O teste do Superadmin não usa a reserva: mostra o erro do QR Code.
     *
     * @param  array<string, mixed>  $def
     */
    protected function sendNowQr(string $action, array $def, string $to, array $values, array $context, bool $test): WhatsappMessage
    {
        $unavailable = 'O envio pelo WhatsApp não está disponível no momento. Tente mais tarde ou fale com o suporte.';
        $status = $this->qrStatus($action);
        $blocking = $test ? array_values(array_diff($status['issues'], ['Ação desligada.'])) : ($status['ready'] ? [] : ['indisponível']);
        if ($blocking) {
            return $test ? throw new RuntimeException($blocking[0]) : $this->qrFallback($action, $def, $to, $values, $context, $unavailable);
        }
        $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
        $this->assertQuota($action, $def, $account, $context);
        $sender = app(QrSender::class);
        if ($reason = $sender->blocked()) {
            WhatsappMessage::create($this->base($action, $to, $context) + ['provider' => 'qr', 'status' => 'skipped', 'counts_quota' => false, 'error' => $reason]);
            if ($test) {
                throw new RuntimeException($reason);
            }

            return $this->qrFallback($action, $def, $to, $values, $context, $unavailable);
        }
        $message = WhatsappMessage::create($this->base($action, $to, $context) + ['provider' => 'qr', 'status' => 'queued', 'counts_quota' => (bool) $def['quota']]);
        try {
            $sender->deliver($message, $this->plainText($action, $values));
        } catch (WahaException $e) {
            if (! $e->unconfirmed) {
                $message->update(['status' => 'failed', 'failed_at' => now()]);
            }
            if ($test) {
                throw new RuntimeException($e->getMessage());
            }
            // Sem WhatsApp no número: a Cloud API também não entrega; o mesmo código pode ir por SMS (WhatsAppCodes).
            if ($e->noWhatsApp) {
                throw new QrUnavailable($e->publicMessage());
            }

            return $this->qrFallback($action, $def, $to, $values, $context, $unavailable);
        }

        return $message;
    }

    /**
     * Reserva de um código que não saiu pelo QR Code: a Cloud API, com a ação pronta lá. Sem ela, ou se a Meta também recusar
     * (token vencido, pagamento, limite), QrUnavailable: o mesmo código vai por SMS.
     */
    protected function qrFallback(string $action, array $def, string $to, array $values, array $context, string $unavailable): WhatsappMessage
    {
        if (! $this->cloudReady($action)) {
            throw new QrUnavailable($unavailable);
        }
        try {
            return $this->sendNowCloud($action, $def, $to, $values, $context);
        } catch (RuntimeException $e) {
            throw new QrUnavailable($e->getMessage(), previous: $e);
        }
    }

    /**
     * Envia em segundo plano (avisos). Nunca lança, e nada some em silêncio: sem a ação pronta, o aviso fica registrado como
     * "Falhou"; sem cota, como "Não enviada" (nos dois, o remetente é avisado, EnvelopeAlerts). $notice: o que o aviso é
     * (QueuedNotices), para a trilha depois do aceite.
     *
     * @param  array<string, string|null>  $values
     * @param  array{account_id?: int|null, user_id?: int|null, recipient_id?: int|null, envelope_id?: string|null}  $context
     * @param  bool  $bulk  de um envio em massa: no QR Code, a fila dele, que não atrasa os outros avisos (QrSender::bulkWait)
     */
    public function queue(string $action, string $to, array $values, array $context = [], ?string $notice = null, bool $bulk = false): ?WhatsappMessage
    {
        try {
            $def = WhatsAppActions::get($action);
            if (! $def) {
                return null;
            }
            $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
            $qr = $this->qrMode();
            $refusal = $this->refusal($action, $account);
            if ($refusal === 'service') {
                return WhatsappMessage::create($this->base($action, $to, $context) + ['provider' => $qr ? 'qr' : 'cloud', 'status' => 'failed', 'failed_at' => now(),
                    'error' => 'O envio pelo WhatsApp está indisponível: '.($this->status($action)['issues'][0] ?? 'ação não configurada.')]);
            }
            if ($refusal === 'quota') {
                return WhatsappMessage::create($this->base($action, $to, $context) + ['provider' => $qr ? 'qr' : 'cloud', 'status' => 'skipped', 'error' => 'Limite mensal de mensagens por WhatsApp do plano atingido.']);
            }
            // QR Code: a mensagem comum no próximo horário livre (intervalo aleatório entre avisos, QrSender::nextSlot).
            if ($qr) {
                $message = WhatsappMessage::create($this->base($action, $to, $context) + ['provider' => 'qr', 'bulk' => $bulk, 'status' => 'queued', 'counts_quota' => (bool) $def['quota']]);
                SendWhatsAppQrMessage::dispatch($message->id, $this->plainText($action, $values), $notice, $bulk ? SendWhatsAppQrMessage::BULK_WAIT_HOURS : SendWhatsAppQrMessage::WAIT_HOURS)->delay(app(QrSender::class)->nextSlot($bulk));

                return $message;
            }
            [$message, $components] = $this->prepare($action, $to, $values, $context, (bool) $def['quota']);
            SendWhatsAppMessage::dispatch($message->id, $components, $this->sessionText($action, $to, $values), $notice);

            return $message;
        } catch (\Throwable $e) {
            Log::warning('Falha ao preparar mensagem do WhatsApp', ['action' => $action, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** Por que um aviso não sai pelo WhatsApp: "service" (a ação não está pronta), "quota" (a cota do plano acabou) ou null (sai). */
    protected function refusal(string $action, ?Account $account): ?string
    {
        $def = WhatsAppActions::get($action);

        return match (true) {
            ! $this->ready($action) && ! ($this->qrMode() && $this->waitsForNumber($action)) => 'service',
            $def['quota'] && empty($def['force']) && ! $this->hasQuota($account) => 'quota',
            default => null,
        };
    }

    /**
     * O que segura um aviso posto na fila agora: o mesmo de refusal() ou, com o número do QR Code parado, "waiting" (sai quando ele
     * voltar) ou "service" (ele só volta depois do prazo do aviso, e a mensagem não espera).
     */
    public function obstacle(string $action, ?Account $account): ?string
    {
        if (($refusal = $this->refusal($action, $account)) || ! $this->qrMode() || app(QrSender::class)->blocked() === null) {
            return $refusal;
        }

        return app(QrSender::class)->stoppedPast(now()->addHours(SendWhatsAppQrMessage::WAIT_HOURS)) ? 'service' : 'waiting';
    }

    /** No QR Code, a ação ligada só espera o número ser conectado de novo: o aviso fica na fila, como na queda da sessão. */
    protected function waitsForNumber(string $action): bool
    {
        return PlainTexts::supports($action) && $this->qr()->configured() && (bool) $this->action($action)?->active;
    }

    /**
     * Aviso de envelope para um destinatário com a forma de envio WhatsApp (convite, lembrete e documento concluído
     * para quem não tem e-mail). Sem a ação pronta, tenta a reserva. A trilha registra o envio quando o WhatsApp o aceita.
     */
    public function notifyRecipient(string $action, Envelope $e, Recipient $r, ?string $token = null, ?string $notice = null): void
    {
        if (! $r->phone || $r->channel() !== 'whatsapp' || $e->is_template || ! app(QueuedNotices::class)->takesTurn(WhatsappMessage::class, $r, $action, $notice)) {
            return;
        }
        $this->queue($this->resolve($action) ?? $action, $r->phone, [
            'nome' => $r->name,
            'remetente' => $e->sender?->name ?: (string) config('app.name'),
            'empresa' => $e->account?->name ?: (string) config('app.name'),
            'documento' => $e->subject ?: 'Documento',
            'acao' => $r->askedTo(),
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo definido',
            'link' => $token,
        ], ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id], $notice, $this->fromBulkSend($e, $notice));
    }

    /**
     * Aviso que sai em bando por causa de um envio em massa: os convites que ele manda e, depois, os lembretes automáticos e os
     * avisos de prazo. O convite da vez seguinte, a correção e os botões Reenviar e Lembrar são de um envelope só, e não esperam.
     */
    protected function fromBulkSend(Envelope $e, ?string $notice): bool
    {
        return $e->batch_id && (in_array($notice, [QueuedNotices::SCHEDULED, QueuedNotices::EXPIRING], true)
            || ($notice === QueuedNotices::INVITE && EnvelopeBatchRow::where('envelope_id', $e->id)->where('status', '!=', 'sent')->exists()));
    }

    /** Ação pronta para enviar: a própria ou a reserva (null: nenhuma). */
    public function resolve(string $action): ?string
    {
        if ($this->ready($action)) {
            return $action;
        }
        $fallback = WhatsAppActions::get($action)['fallback'] ?? null;

        return $fallback && $this->ready($fallback) ? $fallback : null;
    }

    /**
     * Modelo que melhor corresponde à ação entre os da conta: pelo nome (palavras da ação), com todos os parâmetros
     * associáveis; aprovado antes de "Em análise". Para códigos vale qualquer modelo de autenticação e também os de
     * utilidade com o código em algum parâmetro.
     */
    public function suggest(string $action): ?WhatsappTemplate
    {
        $def = WhatsAppActions::get($action);
        if (! $def) {
            return null;
        }
        $code = $def['category'] === 'AUTHENTICATION';
        $best = null;
        $bestScore = -1;
        foreach (WhatsappTemplate::whereNotIn('status', ['DELETED', 'PENDING_DELETION', 'DISABLED'])->orderBy('id')->get() as $t) {
            $name = mb_strtolower($t->name);
            $hit = ($code && $t->category === 'AUTHENTICATION') || collect($def['keywords'])->contains(fn ($w) => str_contains($name, $w));
            if (! $hit || collect($def['avoid'] ?? [])->contains(fn ($w) => str_contains($name, $w)) || (! $code && $t->category === 'AUTHENTICATION')) {
                continue;
            }
            if (TemplateSchema::issues($t, $def['category'], $def['variables'], TemplateSchema::autoMapping($t, $def['variables']), $def)) {
                continue;
            }
            $score = ($t->isApproved() ? 100 : ($t->status === 'PENDING' ? 50 : 0))
                + ($t->category === ($code ? 'AUTHENTICATION' : 'UTILITY') ? 10 : 0)
                + ($t->name === WhatsAppActions::recommendedFor($action) ? 5 : 0);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$t, $score];
            }
        }

        return $best;
    }

    /**
     * Liga cada ação ao modelo correspondente (suggest), com os parâmetros associados e a ação ligada. Não mexe
     * nas ações que já usam um modelo aprovado e completo, nem troca um aprovado por um em análise.
     *
     * @param  bool  $approvedOnly  só liga modelos já aprovados (sem isso, um modelo em análise serve quando não há outro)
     * @return array{linked: array<string, string>, kept: array<string, string>, missing: list<string>}
     */
    public function autoLink(bool $approvedOnly = false): array
    {
        $out = ['linked' => [], 'kept' => [], 'missing' => []];
        foreach (WhatsAppActions::ACTIONS as $key => $def) {
            $a = WhatsappAction::with('template')->firstOrNew(['action' => $key]);
            $current = $a->template;
            $currentOk = $current && ! TemplateSchema::issues($current, $def['category'], $def['variables'], $a->mapping ?? [], $def);
            if ($currentOk && $current->isApproved()) {
                $out['kept'][$key] = $current->name;

                continue;
            }
            $t = $this->suggest($key);
            if ($t && $approvedOnly && ! $t->isApproved()) {
                $t = null;
            }
            // Sem sugestão, ou a sugestão não é melhor que o modelo atual (completo e em análise): fica como está.
            if (! $t || ($currentOk && ! $t->isApproved()) || ($currentOk && $t->id === $current->id)) {
                if ($currentOk) {
                    $out['kept'][$key] = $current->name;
                } elseif (! $t) {
                    $out['missing'][] = $key;
                }
                if (! $t || $currentOk) {
                    continue;
                }
            }
            $a->fill([
                'whatsapp_template_id' => $t->id,
                'mapping' => TemplateSchema::autoMapping($t, $def['variables']),
                'active' => true,
                'options' => $a->options ?? ($key === 'phone_verification' ? ['required' => true] : null),
            ])->save();
            $out['linked'][$key] = $t->name;
        }
        $this->forget();

        return $out;
    }

    /**
     * Cria o registro (conta na cota na hora, para dois envios simultâneos não passarem do limite) e os components.
     * $extras: o PDF do cabeçalho e o payload dos botões de resposta (TemplateSchema::components).
     *
     * @return array{0: WhatsappMessage, 1: list<array<string, mixed>>}
     */
    public function prepare(string $action, string $to, array $values, array $context, bool $countsQuota, array $extras = []): array
    {
        $a = $this->action($action);
        $template = $a->template;
        $components = TemplateSchema::components($template, $a->mapping ?? [], $values, $extras);
        $message = WhatsappMessage::create($this->base($action, $to, $context) + [
            'template_name' => $template->name,
            'language' => $template->language,
            'status' => 'queued',
            'counts_quota' => $countsQuota,
        ]);

        return [$message, $components];
    }

    /**
     * Mensagem de sessão (fora de modelo), dentro da janela de 24 h aberta pela pessoa: só a assinatura pelo WhatsApp
     * (WhatsAppActions::SESSION). Fica no histórico sem o texto e não conta na cota (a cota conta os modelos).
     *
     * @param  array<string, mixed>  $content  {type: interactive|text, ...}
     */
    public function sendSession(string $action, string $to, array $content, array $context = [], ?string $replyTo = null): ?WhatsappMessage
    {
        $message = WhatsappMessage::create($this->base($action, $to, $context) + ['status' => 'queued', 'counts_quota' => false]);
        try {
            $res = $this->client()->sendMessage($message->to, $content, self::CALLBACK_PREFIX.$message->id, $replyTo);
            $message->update(['status' => 'accepted', 'wamid' => $res['messages'][0]['id'] ?? null, 'wa_id' => $res['contacts'][0]['wa_id'] ?? null]);

            return $message;
        } catch (MetaApiException $e) {
            if ($e->unconfirmed) {
                return $this->unconfirmed($message, $e); // pode ter chegado: a situação que voltar da Meta diz
            }
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error_code' => $e->metaCode ? (string) $e->metaCode : null, 'error' => $e->getMessage()]);
            Log::warning('Falha no envio pelo WhatsApp', ['message_id' => $message->id, 'action' => $action, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** A Meta recebeu o pedido e não confirmou o envio: nada é mandado de novo; a situação chega pelo webhook (statuses). */
    protected function unconfirmed(WhatsappMessage $message, MetaApiException $e): WhatsappMessage
    {
        $message->update(['status' => 'uncertain', 'error' => $e->getMessage()]);
        Log::warning('WhatsApp sem confirmação da Meta', ['message_id' => $message->id, 'action' => $message->action]);

        return $message;
    }

    /** @return array<string, mixed> */
    protected function base(string $action, string $to, array $context): array
    {
        return [
            'action' => $action,
            'to' => Phone::stored($to) ?? (string) preg_replace('/\D+/', '', $to),
            'account_id' => $context['account_id'] ?? null,
            'user_id' => $context['user_id'] ?? null,
            'recipient_id' => $context['recipient_id'] ?? null,
            'envelope_id' => $context['envelope_id'] ?? null,
        ];
    }

    /** Nome do Flow de confirmação da assinatura pelo WhatsApp na conta da Meta (CPF e aceite). */
    public const SIGNING_FLOW = 'odsign_confirmar';

    /**
     * Flow da assinatura pelo WhatsApp com a foto do documento pessoal (CPF, tipo, 1 foto pela câmera do lado com a foto e
     * aceite). Uma foto só desde 12/12/2026, num Flow novo (o publicado não muda): o odsign_confirmar_documento, com a
     * frente e o verso, fica na Meta sem uso, e a resposta dele ainda é aceita (WhatsAppSigning::photos).
     */
    public const SIGNING_FLOW_DOCUMENT = 'odsign_confirmar_documento_foto';

    /** Opção da ação signing_whatsapp => nome do Flow na Meta (resources/whatsapp/flows/<nome>.json). */
    public const SIGNING_FLOWS = ['flow_id' => self::SIGNING_FLOW, 'flow_document_id' => self::SIGNING_FLOW_DOCUMENT];

    /**
     * Flows da assinatura pelo WhatsApp: cria e publica na Meta pela integração, ou reaproveita o que já existe com o
     * mesmo nome (o rascunho é publicado), e grava o ID nas opções da ação. Nada a fazer para o que já tem o ID. Devolve
     * o ID do Flow do CPF (o de sempre).
     */
    public function ensureSigningFlow(): string
    {
        $action = WhatsappAction::firstOrNew(['action' => 'signing_whatsapp']);
        $client = $this->client();
        $remote = null;
        foreach (self::SIGNING_FLOWS as $option => $name) {
            if ((string) $action->option($option)) {
                continue;
            }
            $remote ??= $client->flows();
            $existing = collect($remote)->first(fn ($f) => ($f['name'] ?? null) === $name && in_array($f['status'] ?? null, ['DRAFT', 'PUBLISHED'], true));
            if ($existing) {
                $id = (string) $existing['id'];
                if ($existing['status'] === 'DRAFT') {
                    $client->publishFlow($id);
                }
            } else {
                $json = (string) file_get_contents(resource_path('whatsapp/flows/'.$name.'.json'));
                $id = $client->createFlow($name, ['OTHER'], (string) json_encode(json_decode($json, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            $action->options = [$option => $id] + ($action->options ?? []);
        }
        if ($action->isDirty()) {
            $action->active ??= false;
            $action->save();
            $this->forget();
        }

        return (string) $action->option('flow_id');
    }

    /** O Flow com a foto do documento está publicado e gravado na ação (a forma "Documento pessoal" pelo WhatsApp). */
    public function signingDocumentFlowReady(): bool
    {
        return (bool) preg_match('/^\d{5,30}$/', (string) $this->action('signing_whatsapp')?->option('flow_document_id'));
    }

    /**
     * Cria o modelo a partir do formulário (editor ou recomendado).
     *
     * @param  array<string, mixed>  $data  validado por TemplateBuilder::rules()
     */
    public function createFromForm(array $data, ?User $by = null): WhatsappTemplate
    {
        // Documento no cabeçalho: a Meta pede um PDF de exemplo na aprovação (Resumable Upload API).
        $example = TemplateBuilder::isDocument($data) ? $this->client()->uploadExample(ExamplePdf::make(), 'application/pdf', 'exemplo.pdf') : null;
        $built = TemplateBuilder::build($data, $example);

        return $this->createTemplate($built['payload'], $by, $built['variables']);
    }

    /**
     * Chama a Cloud API e grava o resultado no registro; devolve o erro da Meta (ou null quando aceita).
     * Erro transitório (limites, rede) relança para a fila tentar de novo quando $retry for verdadeiro; o envio sem resposta
     * fica "Sem confirmação" (MetaApiException::$unconfirmed) e não é repetido, nem pelo modelo.
     * $text: a conversa está aberta (sessionText) e vai o texto comum; a Meta recusou (a conversa fechou antes do
     * previsto, por exemplo), vai o modelo, no mesmo registro.
     *
     * @param  list<array<string, mixed>>  $components
     */
    public function deliver(WhatsappMessage $message, array $components, bool $retry = false, ?string $text = null): ?MetaApiException
    {
        try {
            if ($text !== null && $this->deliverText($message, $text, $retry)) {
                return null;
            }
            $res = $this->client()->sendTemplate($message->to, (string) $message->template_name, (string) $message->language, $components, self::CALLBACK_PREFIX.$message->id);
            $held = in_array($res['messages'][0]['message_status'] ?? null, ['held_for_quality_assessment', 'paused'], true);
            $message->update([
                'status' => 'accepted',
                'wamid' => $res['messages'][0]['id'] ?? null,
                'wa_id' => $res['contacts'][0]['wa_id'] ?? null,
                'error_code' => null,
                // Ritmo de envio do portfólio em avaliação: a Meta segura a mensagem e pode descartá-la (135000).
                'error' => $held ? 'Retida pela Meta para avaliação de qualidade: pode atrasar ou não ser entregue.' : null,
            ]);

            return null;
        } catch (MetaApiException $e) {
            if ($e->unconfirmed) {
                $this->unconfirmed($message, $e);

                return $e;
            }
            if ($retry && $e->transient()) {
                $message->update(['error_code' => $e->metaCode ? (string) $e->metaCode : null, 'error' => $e->getMessage()]);

                throw $e;
            }
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error_code' => $e->metaCode ? (string) $e->metaCode : null, 'error' => $e->getMessage()]);
            Log::warning('Falha no envio pelo WhatsApp', ['message_id' => $message->id, 'action' => $message->action, 'error' => $e->getMessage()]);

            return $e;
        }
    }

    /** Texto comum na conversa aberta; falso quando a Meta recusa (e o modelo vai no lugar). */
    protected function deliverText(WhatsappMessage $message, string $text, bool $retry): bool
    {
        try {
            $res = $this->client()->sendMessage($message->to, ['type' => 'text', 'text' => ['body' => $text, 'preview_url' => false]], self::CALLBACK_PREFIX.$message->id);
        } catch (MetaApiException $e) {
            if ($e->unconfirmed || ($retry && $e->transient())) {
                throw $e;
            }
            Log::info('Texto comum recusado pela Meta: vai o modelo', ['message_id' => $message->id, 'action' => $message->action, 'error' => $e->getMessage()]);

            return false;
        }
        // Sem modelo no histórico: saiu como texto comum.
        $message->update(['status' => 'accepted', 'wamid' => $res['messages'][0]['id'] ?? null, 'wa_id' => $res['contacts'][0]['wa_id'] ?? null,
            'template_name' => null, 'language' => null, 'error_code' => null, 'error' => null]);

        return true;
    }

    // ---------------------------------------------------------------- Meta: conta, números e modelos

    /**
     * Lê conta, números e inscrição do app e guarda um retrato para as telas (Superadmin › WhatsApp).
     *
     * @return array<string, mixed>
     */
    public function refreshSnapshot(?MetaClient $client = null): array
    {
        $client ??= $this->client();
        $snapshot = ['fetched_at' => now()->toIso8601String(), 'error' => null, 'waba' => null, 'numbers' => [], 'subscribed' => null, 'token' => null, 'events' => $this->snapshot()['events'] ?? []];
        try {
            $snapshot['waba'] = $client->account();
            try {
                $snapshot['token'] = $client->debugToken();
            } catch (MetaApiException $e) {
                $snapshot['token'] = ['valid' => false, 'error' => $e->getMessage()];
            }
            $snapshot['numbers'] = $client->phoneNumbers();
            $this->watchQuality($snapshot['numbers']);
            try {
                $snapshot['subscribed'] = count($client->subscribedApps()) > 0;
            } catch (MetaApiException) {
                $snapshot['subscribed'] = null; // sem permissão para ler: não é erro da conexão
            }
        } catch (MetaApiException $e) {
            $snapshot['error'] = $e->getMessage();
        }
        Setting::put('whatsapp.snapshot', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $snapshot;
    }

    /**
     * Webhook da conta em uso: endereço e eventos no app (com o ID e o segredo dele), inscrição do app na conta e fim do
     * desvio no número.
     *
     * @return list<string> o que foi feito, para a tela
     */
    public function connectWebhook(): array
    {
        $secrets = $this->webhookSecrets();
        $client = $this->client();
        $done = [];
        if (! empty($this->credentials()['app_id']) && $secrets['app_secret'] && $secrets['verify_token']) {
            $client->subscribeAppWebhook(route('webhooks.whatsapp'), $secrets['verify_token']);
            $done[] = 'endereço e eventos configurados no app';
        }
        $client->subscribeApp();
        $done[] = 'app inscrito na conta WhatsApp Business';
        if ($client->phoneNumberId() && ($other = $client->clearNumberOverride(route('webhooks.whatsapp')))) {
            $done[] = 'número de volta ao ODSign (os eventos iam para '.(parse_url($other, PHP_URL_HOST) ?: 'outro endereço').')';
        }

        return $done;
    }

    /**
     * Queda da classificação de qualidade de um número (alta → média ou baixa, média → baixa): avisa a equipe com o módulo
     * Integrações (platform.whatsapp_quality). O webhook phone_number_quality_update da Meta não traz a classificação (só
     * a mudança de capacidade de envio), então a comparação é feita a cada leitura dos números (Sincronizar, Testar
     * conexão e whatsapp:sync, de hora em hora) com a última classificação conhecida. Número sem avaliação não muda a
     * referência; o primeiro registro de cada número não avisa.
     *
     * @param  list<array<string, mixed>>  $numbers  números como a Graph API devolve
     */
    public function watchQuality(array $numbers): void
    {
        $seen = json_decode((string) Setting::get(self::QUALITY_SEEN, ''), true);
        $seen = is_array($seen) ? $seen : [];
        $sender = (string) ($this->credentials()['phone_number_id'] ?? '');
        $changed = false;
        foreach ($numbers as $n) {
            $id = (string) ($n['id'] ?? '');
            $now = strtoupper((string) ($n['quality_rating'] ?? ''));
            if ($id === '' || ! isset(self::QUALITY_RANK[$now]) || ($seen[$id] ?? null) === $now) {
                continue;
            }
            $before = $seen[$id] ?? null;
            if (isset(self::QUALITY_RANK[$before]) && self::QUALITY_RANK[$now] < self::QUALITY_RANK[$before]) {
                app(PlatformAlerts::class)->whatsappQuality($id, (string) (($n['display_phone_number'] ?? '') ?: $id), $before, $now, $id === $sender);
            }
            $seen[$id] = $now;
            $changed = true;
        }
        if ($changed) {
            Setting::put(self::QUALITY_SEEN, json_encode($seen));
        }
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $data = json_decode((string) Setting::get('whatsapp.snapshot', ''), true);

        return is_array($data) ? $data : ['fetched_at' => null, 'error' => null, 'waba' => null, 'numbers' => [], 'subscribed' => null];
    }

    /** Traz os modelos da Meta (cria, atualiza e marca como excluídos os que sumiram). Devolve quantos vieram. */
    public function syncTemplates(?MetaClient $client = null): int
    {
        $client ??= $this->client();
        $remote = $client->templates();
        $seen = [];
        foreach ($remote as $t) {
            $row = $this->upsertTemplate($t);
            $seen[] = $row->id;
        }
        WhatsappTemplate::whereNotIn('id', $seen ?: [0])->where('status', '!=', 'DELETED')->update(['status' => 'DELETED', 'synced_at' => now()]);
        Setting::put('whatsapp.templates_synced_at', now()->toIso8601String());
        $this->dropForeignFlows($client);

        return count($remote);
    }

    /**
     * Flows da assinatura que não estão na conta (a conta da Meta mudou ou o Flow foi excluído): o ID sai da ação,
     * que deixa de estar pronta, e "Criar recomendados" volta a criá-los. Sem a lista da Meta, os IDs ficam.
     */
    protected function dropForeignFlows(MetaClient $client): void
    {
        $action = WhatsappAction::find('signing_whatsapp');
        $saved = array_filter(array_intersect_key($action?->options ?? [], self::SIGNING_FLOWS));
        if (! $saved) {
            return;
        }
        try {
            $remote = array_map(fn ($f) => (string) ($f['id'] ?? ''), $client->flows());
        } catch (MetaApiException $e) {
            Log::warning('Falha ao conferir os Flows do WhatsApp', ['error' => $e->getMessage()]);

            return;
        }
        // A Meta devolve até 100: com a lista cheia, a ausência não prova nada.
        $foreign = count($remote) < 100 ? array_diff($saved, $remote) : [];
        if ($foreign) {
            $action->update(['options' => array_diff_key($action->options, $foreign)]);
            $this->forget();
        }
    }

    /** @param  array<string, mixed>  $t  modelo como a Graph API devolve */
    public function upsertTemplate(array $t, ?User $by = null): WhatsappTemplate
    {
        $t['language'] = str_replace('-', '_', (string) ($t['language'] ?? ''));
        $row = (! empty($t['id']) ? WhatsappTemplate::where('meta_id', (string) $t['id'])->first() : null)
            ?? WhatsappTemplate::firstOrNew(['name' => (string) $t['name'], 'language' => $t['language']]);
        $quality = $t['quality_score']['score'] ?? null;
        $row->fill([
            'meta_id' => (string) ($t['id'] ?? $row->meta_id),
            'name' => (string) ($t['name'] ?? $row->name),
            'language' => (string) ($t['language'] ?? $row->language),
            'category' => strtoupper((string) ($t['category'] ?? $row->category ?? 'UTILITY')),
            'status' => strtoupper((string) ($t['status'] ?? $row->status ?? 'PENDING')),
            'parameter_format' => isset($t['parameter_format']) ? strtoupper((string) $t['parameter_format']) : $row->parameter_format,
            'components' => $t['components'] ?? $row->components,
            'quality' => $quality ? strtoupper((string) $quality) : $row->quality,
            'rejected_reason' => isset($t['rejected_reason']) && $t['rejected_reason'] !== 'NONE' ? (string) $t['rejected_reason'] : null,
            'synced_at' => now(),
        ]);
        if ($by && ! $row->exists) {
            $row->created_by = $by->id;
        }
        // Texto ou botões mudaram (edição no app ou no WhatsApp Manager): a correspondência antiga dos parâmetros não vale
        // mais, e as ações que usam o modelo são associadas de novo. Só o texto conta: o link do PDF de exemplo muda a
        // cada leitura.
        $changed = $row->exists && self::shape($row->getOriginal('components')) !== self::shape($row->components);
        if ($changed) {
            $row->variables = null;
        }
        $row->save();
        if ($changed) {
            $this->remapActions($row);
        }

        return $row;
    }

    /** O que define os parâmetros de um modelo: textos, formato do cabeçalho e botões (sem os exemplos). */
    protected static function shape(mixed $components): string
    {
        return (string) json_encode(collect(is_array($components) ? $components : [])->map(fn ($c) => [
            strtoupper((string) ($c['type'] ?? '')), strtoupper((string) ($c['format'] ?? '')), (string) ($c['text'] ?? ''),
            collect($c['buttons'] ?? [])->map(fn ($b) => [strtoupper((string) ($b['type'] ?? '')), (string) ($b['text'] ?? ''), (string) ($b['url'] ?? '')])->all(),
        ])->values()->all());
    }

    /**
     * Associa de novo os parâmetros das ações que usam o modelo (texto mudou). O que não der para associar fica em
     * branco e a ação aparece com a pendência em Mensagens, em vez de sair com a informação no lugar errado.
     */
    public function remapActions(WhatsappTemplate $t): void
    {
        foreach (WhatsappAction::where('whatsapp_template_id', $t->id)->get() as $a) {
            $def = WhatsAppActions::get($a->action);
            if ($def) {
                $a->update(['mapping' => TemplateSchema::autoMapping($t, $def['variables'])]);
            }
        }
        $this->forget();
    }

    /**
     * Cria o modelo na Meta (fica "Em análise" até a aprovação) e guarda o retrato local.
     *
     * @param  array<string, mixed>  $payload  corpo de POST /{waba}/message_templates
     */
    public function createTemplate(array $payload, ?User $by = null, array $variables = []): WhatsappTemplate
    {
        $client = $this->client();
        $res = $client->createTemplate($payload);
        $data = ['id' => $res['id'] ?? null, 'name' => $payload['name'], 'language' => $payload['language'], 'category' => $res['category'] ?? $payload['category'], 'status' => $res['status'] ?? 'PENDING', 'parameter_format' => $payload['parameter_format'] ?? null, 'components' => $payload['components'] ?? []];
        // Versão "oficial" do modelo (textos de autenticação e botões como a Meta os guarda); sem ela, fica a enviada.
        if (! empty($res['id'])) {
            try {
                $data = $client->template((string) $res['id']) + $data;
            } catch (MetaApiException) {
            }
        }

        $row = $this->upsertTemplate($data, $by);
        $row->update(['variables' => $variables ?: null]);

        return $row;
    }

    /**
     * Edita os components na Meta (o modelo volta para análise) e relê a versão gravada.
     *
     * @param  array<string, mixed>  $payload  {components, message_send_ttl_seconds?}
     */
    public function editTemplate(WhatsappTemplate $t, array $payload, array $variables = []): WhatsappTemplate
    {
        if (! $t->meta_id) {
            throw new MetaApiException('Este modelo ainda não tem ID na Meta: sincronize antes de editar.');
        }
        $client = $this->client();
        $client->editTemplate($t->meta_id, $payload);
        try {
            $this->upsertTemplate($client->template($t->meta_id));
        } catch (MetaApiException) {
            $t->update(['components' => $payload['components'], 'status' => 'PENDING']);
        }
        $t->refresh()->update(['variables' => $variables ?: null]);
        $this->remapActions($t);

        return $t;
    }

    public function deleteTemplate(WhatsappTemplate $t): void
    {
        if ($t->status !== 'DELETED') {
            $this->client()->deleteTemplate($t->name, $t->meta_id ?: null);
        }
        WhatsappAction::where('whatsapp_template_id', $t->id)->update(['whatsapp_template_id' => null, 'active' => false]);
        $t->delete();
        $this->forget();
    }

    // ---------------------------------------------------------------- webhook

    /** Processa um POST do webhook da Meta (assinatura já conferida). */
    public function handleWebhook(array $payload): void
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return;
        }
        Setting::put('whatsapp.webhook_last_at', now()->toIso8601String());
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                match ($change['field'] ?? null) {
                    'messages' => $this->messages($value),
                    'message_template_status_update' => $this->templateStatus($value),
                    'message_template_quality_update' => $this->templateChange($value, ['quality' => strtoupper((string) ($value['new_quality_score'] ?? 'UNKNOWN'))]),
                    'template_category_update' => $this->categoryChange($value),
                    'phone_number_quality_update', 'phone_number_name_update', 'account_update', 'account_review_update', 'business_capability_update' => $this->snapshotChanged($change['field'], $value),
                    default => null,
                };
            }
        }
    }

    /**
     * Campo "messages": a situação das enviadas e, das mensagens que chegam, só o clique nos botões e a resposta do Flow
     * da assinatura pelo WhatsApp, casados com uma mensagem nossa (WhatsAppSigning::incoming), e o número e a hora de
     * quem mandou, para a conversa aberta (windows). O resto (texto, mídia, reações, outros cliques) é descartado sem
     * ser lido nem guardado.
     */
    protected function messages(array $value): void
    {
        $this->statuses(is_array($value['statuses'] ?? null) ? $value['statuses'] : []);
        if (is_array($value['messages'] ?? null) && $value['messages']) {
            $this->windows($value['messages']);
            try {
                app(WhatsAppSigning::class)->incoming($value);
            } catch (\Throwable $e) {
                // O webhook responde 200 de qualquer jeito: a Meta não reenvia, e a pessoa recebe a resposta de erro ao tocar de novo.
                Log::warning('Falha ao tratar resposta da assinatura pelo WhatsApp', ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Conversa aberta (ConversationWindows): de cada mensagem que chega, só o número de quem mandou e a hora, com o
     * "Texto comum com a conversa aberta" ligado; o conteúdo não é lido.
     *
     * @param  array<int, mixed>  $messages
     */
    protected function windows(array $messages): void
    {
        if ($this->qrMode()) {
            return;
        }
        $windows = app(ConversationWindows::class);
        foreach ($messages as $m) {
            if (is_array($m) && is_string($m['from'] ?? null)) {
                $windows->touch($m['from'], is_numeric($m['timestamp'] ?? null) ? Carbon::createFromTimestamp((int) $m['timestamp']) : null);
            }
        }
    }

    /**
     * Situação das mensagens enviadas (enviada, entregue, lida ou com falha).
     *
     * @param  list<array<string, mixed>>  $statuses
     */
    protected function statuses(array $statuses): void
    {
        foreach ($statuses as $s) {
            $message = is_array($s) && isset($s['id']) && is_string($s['id']) ? (WhatsappMessage::where('wamid', $s['id'])->first() ?? $this->claimUnconfirmed($s)) : null;
            if (! $message) {
                continue;
            }
            $doubt = $message->status === 'uncertain';
            $status = is_string($s['status'] ?? null) ? $s['status'] : '';
            $at = isset($s['timestamp']) && is_scalar($s['timestamp']) ? Carbon::createFromTimestamp((int) $s['timestamp']) : now();
            $data = [];
            // pricing chega no sent ou no delivered/read; "billable" está obsoleto: cobrança = type "regular".
            if (isset($s['pricing']['category']) && is_string($s['pricing']['category'])) {
                $data['pricing_category'] = $s['pricing']['category'];
            }
            if (isset($s['pricing']['type']) && is_string($s['pricing']['type'])) {
                $data['pricing_type'] = (string) $s['pricing']['type'];
                $data['billable'] = $s['pricing']['type'] === 'regular';
            } elseif (is_array($s['pricing'] ?? null) && array_key_exists('billable', $s['pricing'])) {
                $data['billable'] = (bool) $s['pricing']['billable'];
            }
            if ($status === 'failed') {
                $err = is_array($s['errors'][0] ?? null) ? $s['errors'][0] : [];
                $code = isset($err['code']) ? (int) $err['code'] : null;
                // Só textos: um campo em outro formato não pode derrubar os demais status do mesmo lote.
                $title = $err['title'] ?? $err['message'] ?? null;
                $details = $err['error_data']['details'] ?? null;
                $data += ['status' => 'failed', 'failed_at' => $at, 'error_code' => $code ? (string) $code : null,
                    'error' => MetaApiException::describe($code, is_string($title) ? $title : 'falha na entrega', is_string($details) ? $details : null)];
            } elseif (isset(WhatsappMessage::PROGRESS[$status]) && $message->status !== 'failed') {
                if (WhatsappMessage::PROGRESS[$status] > (WhatsappMessage::PROGRESS[$message->status] ?? -1)) {
                    $data['status'] = $status;
                }
                $column = $status.'_at';
                if (in_array($column, ['sent_at', 'delivered_at', 'read_at'], true) && ! $message->{$column}) {
                    $data[$column] = $at;
                }
                // "Lida" implica "entregue" (a Meta pode mandar só o read).
                if ($status === 'read' && ! $message->delivered_at) {
                    $data['delivered_at'] = $at;
                }
            }
            if ($data) {
                $message->update($data);
                if ($doubt) {
                    app(QueuedNotices::class)->left($message, confirmed: true);
                }
                // Assinatura pelo WhatsApp: "lida" entra na trilha (Documento visualizado no WhatsApp), sem valer para assinar.
                if ($message->action === 'signing_whatsapp' && isset($data['read_at'])) {
                    app(WhatsAppSigning::class)->read($message);
                }
            }
        }
    }

    /** Mensagem sem confirmação que a Meta aceitou: a marca do envio diz qual é, e o ID passa a valer para ela. */
    protected function claimUnconfirmed(array $status): ?WhatsappMessage
    {
        $mark = $status['biz_opaque_callback_data'] ?? null;
        $message = is_string($mark) && preg_match('/^'.preg_quote(self::CALLBACK_PREFIX, '/').'(\d+)$/', $mark, $m)
            ? WhatsappMessage::whereKey((int) $m[1])->where('status', 'uncertain')->whereNull('wamid')->first() : null;
        $message?->update(['wamid' => $status['id'], 'error' => null]);

        return $message;
    }

    protected function findTemplate(array $value): ?WhatsappTemplate
    {
        $id = (string) ($value['message_template_id'] ?? '');

        // Webhooks trazem o idioma com hífen ("pt-BR"); a API e o banco usam sublinhado ("pt_BR").
        $language = str_replace('-', '_', (string) ($value['message_template_language'] ?? ''));

        return ($id !== '' ? WhatsappTemplate::where('meta_id', $id)->first() : null)
            ?? WhatsappTemplate::where('name', (string) ($value['message_template_name'] ?? ''))->where('language', $language)->first();
    }

    protected function templateStatus(array $value): void
    {
        $t = $this->findTemplate($value);
        if (! $t) {
            $this->syncQuietly();

            return;
        }
        $event = strtoupper((string) ($value['event'] ?? ''));
        if ($event === 'UNARCHIVED') {
            $this->syncQuietly(); // volta ao status anterior ao arquivamento: lê da Meta

            return;
        }
        $status = match ($event) {
            'REINSTATED' => 'APPROVED',
            'FLAGGED', '' => $t->status,
            default => $event,
        };
        $reason = $value['reason'] ?? null;
        $t->update([
            'status' => $status,
            'rejected_reason' => $reason && $reason !== 'NONE' ? (string) $reason : ($status === 'REJECTED' ? $t->rejected_reason : null),
            'status_detail' => $value['other_info']['description'] ?? ($event === 'FLAGGED' ? 'Sinalizado pela Meta: qualidade em queda.' : null),
            'synced_at' => now(),
        ]);
        $this->forget();
    }

    /**
     * Reclassificação de categoria: o aviso prévio (24 h) traz correct_category e new_category = categoria atual;
     * a mudança feita traz previous_category e new_category. O modelo com texto de Autenticação pode ser recusado, em vez de
     * só trocar de categoria. A equipe é avisada no sino enquanto dá para mudar o texto; a mudança feita, pelo próprio modelo
     * (WhatsappTemplate).
     */
    protected function categoryChange(array $value): void
    {
        $t = $this->findTemplate($value);
        if (! $t) {
            return;
        }
        if (! empty($value['correct_category'])) {
            $category = strtoupper((string) $value['correct_category']);
            $at = isset($value['category_update_timestamp']) ? Carbon::createFromTimestamp((int) $value['category_update_timestamp']) : null;
            $t->update(['status_detail' => 'A Meta vai '.($category === 'AUTHENTICATION' ? 'recusar este modelo ou reclassificá-lo' : 'reclassificar este modelo')
                .' para '.(WhatsappTemplate::CATEGORY_LABELS[$category] ?? $category).($at ? ' em '.Dates::dateTime($at) : '').'.']);
            app(PlatformAlerts::class)->whatsappTemplateWarned($t, $category, $at);

            return;
        }
        if (! empty($value['new_category'])) {
            $t->update(['category' => strtoupper((string) $value['new_category']), 'status_detail' => null, 'synced_at' => now()]);
            $this->forget();
        }
    }

    protected function templateChange(array $value, array $data): void
    {
        if ($data && ($t = $this->findTemplate($value))) {
            $t->update($data + ['synced_at' => now()]);
        }
    }

    /**
     * Mudança na conta ou num número (qualidade, limite, nome): guarda o evento para as telas e marca o retrato
     * como desatualizado (o webhook responde rápido; a releitura na Meta fica para o "Atualizar" e o agendador).
     */
    protected function snapshotChanged(string $field, array $value): void
    {
        $snapshot = $this->snapshot();
        $snapshot['events'][$field] = ['at' => now()->toIso8601String(), 'value' => $value];
        $snapshot['stale'] = true;
        Setting::put('whatsapp.snapshot', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    protected function syncQuietly(): void
    {
        try {
            if ($this->configured()) {
                $this->syncTemplates();
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao sincronizar modelos do WhatsApp', ['error' => $e->getMessage()]);
        }
    }
}
