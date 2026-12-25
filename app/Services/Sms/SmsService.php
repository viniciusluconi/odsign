<?php

namespace App\Services\Sms;

use App\Jobs\FollowSmsCode;
use App\Jobs\SendSmsMessage;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Services\Notifications\QueuedNotices;
use App\Services\Notifier;
use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\PlainTexts;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\Queues;
use App\Support\ShortLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SMS da plataforma (exclusivo do Superadmin): provedores na ordem de envio (hoje só a SMS Mais; liga/desliga em
 * Superadmin › SMS), o texto de cada ação e o histórico. Contas e usuários nunca conectam
 * o próprio SMS. Todos os módulos enviam por aqui, qualquer que seja o provedor. Os códigos da conta (PhoneOtpService)
 * levam uma última linha própria e têm a Comtele de reserva, também quando a SMS Mais aceita e não entrega.
 *
 * - sendNow(): códigos (cadastro público, celular, senha, signatário); a pessoa espera o resultado.
 * - follow(): depois do aceite, confere por até 3 minutos se o código chegou; se não, o mesmo sai pela reserva (FollowSmsCode).
 * - queue(): avisos de envelope e lembretes de cobrança, em segundo plano (job SendSmsMessage).
 * - deliver(): tenta os provedores na ordem. Recusa certa (fora do ar, sem saldo, credencial recusada, texto
 *   longo demais) passa para o próximo na hora; sem confirmação (tempo esgotado depois do envio) para tudo e não
 *   reenvia por outro provedor: reconcile() consulta a situação depois e só envia de novo se o provedor não
 *   recebeu (com o mesmo identificador, que a SMS Mais não duplica).
 * - Cota mensal por plano (Account::limit('max_sms_month')): só as ações de envelope contam.
 */
class SmsService
{
    /** Segundos até conferir um código sem confirmação (a consulta da situação resolve a dúvida). */
    public const RECHECK_SECONDS = 10;

    /**
     * Esperas entre as conferências de um código aceito (aos 5, 10, 20, 40, 60, 90, 120, 150 e 180 s do envio). Desde
     * 03/12/2026, a situação na SMS Mais só muda na virada do minuto, e a de que a operadora não entregou levou mais de 2
     * minutos (antes, 2 s).
     */
    public const FOLLOW_SECONDS = [5, 5, 10, 20, 20, 30, 30, 30, 30];

    /** Onde fica o retrato (saldo) de cada provedor. */
    public const SNAPSHOT_KEYS = ['smsmais' => 'sms.snapshot.smsmais', 'comtele' => 'sms.snapshot.comtele'];

    /** Último aviso recebido no webhook de cada provedor. */
    public const WEBHOOK_KEYS = ['smsmais' => 'sms.webhook_last_at.smsmais', 'comtele' => 'sms.webhook_last_at.comtele'];

    /** @var array<string, SmsAction|null> */
    protected array $actions = [];

    protected SmsProviders $providers;

    public function __construct(?SmsProviders $providers = null)
    {
        $this->providers = $providers ?? new SmsProviders;
    }

    public function providers(): SmsProviders
    {
        return $this->providers;
    }

    /** Algum provedor ligado e pronto para enviar. */
    public function configured(): bool
    {
        return $this->providers->ready();
    }

    /**
     * Token secreto do webhook do provedor (vai na URL; a SMS Mais manda também o token que o Superadmin
     * cadastrar): vale o salvo no painel mesmo com a integração desligada, senão o .env. Vazio = webhook recusado.
     */
    public function webhookToken(string $provider = 'smsmais'): string
    {
        $saved = $this->providers->integration($provider)?->credentials ?? [];

        return (string) (($saved['webhook_token'] ?? null) ?: (config(SmsProviders::PROVIDERS[$provider]['config'].'.webhook_token') ?? ''));
    }

    /** URL do webhook a cadastrar no portal do provedor (null sem token). */
    public function webhookUrl(string $provider = 'smsmais'): ?string
    {
        $token = $this->webhookToken($provider);

        return $token !== '' ? Notifier::url('webhooks.'.$provider, $token) : null;
    }

    /** Ação configurada (memorizada por requisição). */
    public function action(string $key): ?SmsAction
    {
        if (! array_key_exists($key, $this->actions)) {
            try {
                $this->actions[$key] = SmsAction::find($key);
            } catch (\Throwable) {
                $this->actions[$key] = null; // tabela ainda não migrada
            }
        }

        return $this->actions[$key];
    }

    public function forget(): void
    {
        $this->actions = [];
        $this->providers->forget();
    }

    /** Texto da ação, como se edita no Superadmin: o próprio ou o padrão. */
    protected function body(string $key): string
    {
        return $this->action($key)?->text() ?? (string) (SmsActions::get($key)['default'] ?? '');
    }

    /** Texto que sai pela ação: nos códigos da conta, com a última linha do PhoneOtpService. */
    public function template(string $key): string
    {
        return PhoneOtpService::sends($key) ? PhoneOtpService::text($this->body($key)) : $this->body($key);
    }

    /**
     * Situação da ação: pronta para enviar ou a lista do que falta.
     *
     * @return array{ready: bool, issues: list<string>}
     */
    public function status(string $key): array
    {
        $def = SmsActions::get($key);
        if (! $def) {
            return ['ready' => false, 'issues' => ['Ação desconhecida.']];
        }
        $issues = [];
        if (! $this->providers->ready($key)) {
            $issues[] = $this->providerIssue();
        }
        $text = $this->body($key);
        if (trim($text) === '') {
            $issues[] = 'Escreva o texto da mensagem.';
        } else {
            $used = SmsText::variables($text);
            foreach ($def['required'] ?? [] as $var) {
                if (! in_array($var, $used, true)) {
                    $issues[] = 'O texto precisa ter {{'.$var.'}}.';
                }
            }
        }
        $action = $this->action($key);
        if (! $action?->active && ! $issues) {
            $issues[] = 'Ação desligada.';
        }

        return ['ready' => ! $issues && (bool) $action?->active, 'issues' => $issues];
    }

    /** O que falta para algum provedor enviar. */
    protected function providerIssue(): string
    {
        $off = false;
        foreach ($this->providers->order() as $key) {
            if ($this->providers->client($key)->hasKey() && ! $this->providers->enabled($key)) {
                $off = true;
            }
        }

        return $off
            ? 'Ligue um provedor de SMS em Superadmin › SMS.'
            : 'Conecte um provedor de SMS (SMS Mais) em Superadmin › SMS › Conexão.';
    }

    public function ready(string $key): bool
    {
        return $this->status($key)['ready'];
    }

    /** Ação pronta para enviar: a própria ou a reserva (null: nenhuma). */
    public function resolve(string $action): ?string
    {
        if ($this->ready($action)) {
            return $action;
        }
        $fallback = SmsActions::get($action)['fallback'] ?? null;

        return $fallback && $this->ready($fallback) ? $fallback : null;
    }

    /** Remover acentos (padrão): o texto cabe em 160 caracteres por parte em vez de 70. */
    public function stripAccents(): bool
    {
        return Setting::get('sms.strip_accents', '1') !== '0';
    }

    // ---------------------------------------------------------------- cota

    /** @return array{limit: int|null, used: int, remaining: int|null} limit null = ilimitado */
    public function quota(?Account $account): array
    {
        if (! $account) {
            return ['limit' => null, 'used' => 0, 'remaining' => null];
        }
        $limit = $account->limit('max_sms_month');
        $used = SmsMessage::countingQuota($account->id)->count();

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
            throw new RuntimeException('O limite mensal de SMS do plano foi atingido.');
        }
        $recipient = $context['recipient_id'] ?? null;
        if ($recipient && SmsMessage::countingQuota($account->id)->where('recipient_id', $recipient)->where('action', $action)->count() >= self::CODES_OVER_QUOTA) {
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

        return ['available' => $included && ($invite || $code), 'invite' => $invite, 'reminder' => $reminder, 'code' => $code] + $q;
    }

    // ---------------------------------------------------------------- texto

    /** Do que o texto abre mão para caber num SMS, nesta ordem, e o mínimo que fica de cada um. Nunca do link nem do código. */
    protected const SHRINKS = ['documento' => 12, 'empresa' => 12, 'remetente' => 18, 'nome' => 10];

    /**
     * Texto enviado e o texto guardado no histórico (código e token do link mascarados). Sempre num SMS só: o assunto e, se
     * preciso, os nomes são encurtados com "...". O texto dos códigos da conta (PhoneOtpService) sai como foi escrito, com os
     * acentos, e o Superadmin só o salva se couber.
     *
     * @param  array<string, string|null>  $values
     * @return array{0: string, 1: string}
     */
    public function compose(string $action, array $values, ?string $template = null): array
    {
        $template ??= $this->template($action);
        $def = SmsActions::get($action);
        if ($def && PlainTexts::asksToSign($template, $def['variables'], $values)) {
            $template = $def['default'];
        }
        $values += ['app' => (string) config('app.name'), 'minutos' => SmsActions::minutes($action)];
        $values = $this->shrink($template, $values);
        $masked = $values;
        if (isset($masked['codigo']) && $masked['codigo'] !== '') {
            $masked['codigo'] = str_repeat('•', 6);
        }
        if (isset($masked['link']) && is_string($masked['link'])) {
            $masked['link'] = (string) preg_replace('#(/(?:s/|assinar/)?[A-Za-z0-9]{3})[A-Za-z0-9]{8,}$#', '$1…', $masked['link']);
        }
        $text = SmsText::render($template, $values);
        $stored = SmsText::render($template, $masked);
        if ($this->stripAccents() && ! PhoneOtpService::sends($action)) {
            [$text, $stored] = [SmsText::ascii($text), SmsText::ascii($stored)];
        }

        return [$text, $stored];
    }

    /**
     * Encurta os valores longos até o texto caber em 160 caracteres (o limite de um SMS e da SMS Mais).
     *
     * @param  array<string, string|null>  $values
     * @return array<string, string|null>
     */
    protected function shrink(string $template, array $values): array
    {
        $plain = fn (string $text) => $this->stripAccents() ? SmsText::ascii($text) : $text;
        $excess = function () use ($template, $plain, &$values): int {
            $text = $plain(SmsText::render($template, $values));
            $size = SmsText::measure($text);

            // Com acentos, a SMS Mais conta caracteres (e cobra mais partes); sem eles, as posições do alfabeto do SMS.
            return ($size['unicode'] ? mb_strlen($text) : $size['chars']) - SmsMaisClient::MAX_CHARS;
        };
        foreach (array_intersect_key(self::SHRINKS, array_flip(SmsText::variables($template))) as $key => $least) {
            while (($over = $excess()) > 0 && ($length = mb_strlen($value = $plain(trim((string) ($values[$key] ?? ''))))) > $least) {
                $values[$key] = rtrim(mb_substr($value, 0, max($least, $length - $over) - 3), ' .').'...';
            }
        }

        return $values;
    }

    /** Primeiro nome, com o tratamento quando há ("Olá, Dr. João"): as mensagens do celular são curtas. */
    public static function firstName(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name)) ?: [''];
        $first = (string) array_shift($words);
        while ($words && str_ends_with($first, '.')) {
            $first .= ' '.array_shift($words);
        }

        return rtrim(Str::limit($first, 30, ''), '. ');
    }

    // ---------------------------------------------------------------- envio

    /**
     * Envia agora (códigos de verificação). Lança RuntimeException com mensagem para a pessoa quando nenhum provedor
     * aceitou. Sem confirmação do provedor, a mensagem fica "Sem confirmação" (a pessoa pode já ter recebido; nada
     * é reenviado por outro provedor) e a situação é conferida em RECHECK_SECONDS.
     *
     * @param  array<string, string|null>  $values  variáveis da ação
     * @param  array<string, mixed>  $context  account_id, user_id, recipient_id, envelope_id, payment_id, signup_id, reference
     * @param  string|null  $prefer  provedor que vai na frente (teste de um deles)
     */
    public function sendNow(string $action, string $to, array $values, array $context = [], bool $test = false, ?string $prefer = null): SmsMessage
    {
        $def = SmsActions::get($action) ?? throw new RuntimeException('Ação desconhecida.');
        $status = $this->status($action);
        // Teste do Superadmin: vale com a ação desligada (para conferir antes de ligar), nunca sem conexão ou texto.
        $blocking = $test ? array_values(array_diff($status['issues'], ['Ação desligada.'])) : ($status['ready'] ? [] : ['indisponível']);
        if ($blocking) {
            throw new RuntimeException($test ? $blocking[0] : 'O envio por SMS não está disponível no momento. Tente mais tarde ou fale com o suporte.');
        }
        $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
        $this->assertQuota($action, $def, $account, $context);
        [$message, $text] = $this->prepare($action, $to, $values, $context, (bool) $def['quota'] && ! $test);
        $error = $this->deliver($message, $text, prefer: $prefer);
        if ($error && ! $error->uncertain()) {
            throw new RuntimeException($test ? $error->getMessage() : $error->publicMessage());
        }
        $minutes = (int) ($values['minutos'] ?? VerificationCodes::TTL_MINUTES);
        if ($error) {
            $this->recheckLater($message, $text, $minutes);
        } elseif (! $test) {
            $this->follow($message, $text, $minutes);
        }

        return $message;
    }

    /** Marca a próxima conferência de um código aceito, enquanto houver reserva para mandá-lo de novo. */
    protected function follow(SmsMessage $message, string $text, int $minutes, int $step = 0): void
    {
        if (isset(self::FOLLOW_SECONDS[$step]) && $this->hasReserve($message)) {
            FollowSmsCode::dispatch($message->id, $text, $minutes, $step)->delay(now()->addSeconds(self::FOLLOW_SECONDS[$step]));
        }
    }

    /** Há outro provedor para este SMS, que ainda não o recusou nem o aceitou. */
    protected function hasReserve(SmsMessage $message): bool
    {
        return collect($this->providers->route($message->action))->keys()
            ->contains(fn (string $key) => $key !== $message->provider && ! in_array($message->lastOutcome($key), [SmsException::REJECTED, 'accepted'], true));
    }

    /**
     * Confere um código que o provedor aceitou (job FollowSmsCode). Entregue: acabou. Não entregue (pela consulta ou pelo
     * webhook): o mesmo código sai pela reserva, uma vez. Ainda sem notícia: confere de novo depois; o silêncio nunca vira
     * reenvio, porque o SMS pode estar a caminho. Código já usado: acabou, diga o provedor o que disser.
     */
    public function followUp(SmsMessage $message, string $text, int $minutes, int $step): void
    {
        // Vencido, com os dados já excluídos ou trocado por um código mais novo do mesmo celular: não sai de novo.
        $over = $message->to === '' || $message->created_at->copy()->addMinutes($minutes)->isPast()
            || SmsMessage::where('to', $message->to)->where('id', '>', $message->id)->whereIn('action', PhoneOtpService::PURPOSES)->exists();
        if ($over || $this->spent($message) || ! $this->hasReserve($message)) {
            return;
        }
        $key = (string) $message->provider;
        $client = $this->providers->client($key);
        if (in_array($message->status, ['accepted', 'sent'], true) && $client->supportsLookup()) {
            try {
                if ($found = $client->lookup($message->externalId())) {
                    $this->confirm($message, $key, $found, inQueue: true);
                }
            } catch (SmsException) {
                // Sem resposta da consulta: a próxima conferência tenta de novo.
            }
            $message->refresh();
        }
        if (in_array($message->status, ['accepted', 'sent'], true)) {
            $this->follow($message, $text, $minutes, $step + 1);

            return;
        }
        // Só um processo leva a mensagem de volta para a fila; um aviso atrasado do primeiro provedor já não a muda.
        if (! SmsMessage::whereKey($message->id)->where('status', 'failed')->update(['status' => 'queued', 'failed_at' => null, 'sent_at' => null, 'provider_status' => null, 'status_detail' => null])) {
            return;
        }
        $message->refresh();
        $message->recordAttempt($key, SmsException::REJECTED, 'Aceitou e não entregou. '.$message->error);
        $message->save();
        $this->deliver($message, $text);
    }

    /**
     * O código desta mensagem não serve mais: a pessoa já o usou, pediu outro pelo WhatsApp ou esgotou as tentativas. O
     * registro dele nasce logo antes da mensagem; o do WhatsApp que saiu por SMS (WhatsAppCodes) fica noutra tabela, e a
     * conferência segue até o prazo.
     */
    protected function spent(SmsMessage $message): bool
    {
        $code = SmsCode::where('purpose', (string) array_search($message->action, PhoneOtpService::PURPOSES, true))
            ->where('subject_type', 'user')->where('subject_id', $message->user_id)
            ->where('created_at', '>=', $message->created_at->copy()->subSeconds(VerificationCodes::RESEND_SECONDS / 2))
            ->latest('id')->first();

        return $code !== null && ! $code->usable();
    }

    /**
     * Envia em segundo plano (avisos e lembretes). Nunca lança, e nada some em silêncio: sem a ação pronta, o aviso de
     * envelope fica registrado como "Falhou"; sem cota, como "Não enviado" (nos dois, o remetente é avisado, EnvelopeAlerts).
     * $notice: o que o aviso é (QueuedNotices), para a trilha depois do aceite.
     *
     * @param  array<string, string|null>  $values
     * @param  array<string, mixed>  $context
     */
    public function queue(string $action, string $to, array $values, array $context = [], ?string $notice = null): ?SmsMessage
    {
        try {
            $def = SmsActions::get($action);
            if (! $def) {
                return null;
            }
            $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
            $obstacle = $this->obstacle($action, $account);
            if ($obstacle === 'service') {
                return empty($context['envelope_id']) ? null : SmsMessage::create($this->base($action, $to, $context) + ['status' => 'failed', 'failed_at' => now(),
                    'error' => 'O envio por SMS está indisponível: '.($this->status($action)['issues'][0] ?? 'ação não configurada.')]);
            }
            if ($obstacle === 'quota') {
                return SmsMessage::create($this->base($action, $to, $context) + ['status' => 'skipped', 'error' => 'Limite mensal de SMS do plano atingido.']);
            }
            [$message, $text] = $this->prepare($action, $to, $values, $context, (bool) $def['quota']);
            SendSmsMessage::dispatch($message->id, $text, $notice);

            return $message;
        } catch (\Throwable $e) {
            Log::warning('Falha ao preparar SMS', ['action' => $action, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** Por que um aviso não sai por SMS: "service" (a ação não está pronta), "quota" (a cota do plano acabou) ou null (sai). */
    public function obstacle(string $action, ?Account $account): ?string
    {
        $def = SmsActions::get($action);

        return match (true) {
            ! $this->ready($action) => 'service',
            $def['quota'] && empty($def['force']) && ! $this->hasQuota($account) => 'quota',
            default => null,
        };
    }

    /**
     * Aviso de envelope para um destinatário com a forma de envio SMS (convite, lembrete e documento concluído
     * para quem não tem e-mail). Sem a ação pronta, tenta a reserva. A trilha registra o envio quando o provedor o aceita.
     */
    public function notifyRecipient(string $action, Envelope $e, Recipient $r, ?string $token = null, ?string $notice = null): void
    {
        if (! $r->phone || $r->channel() !== 'sms' || $e->is_template || ! app(QueuedNotices::class)->takesTurn(SmsMessage::class, $r, $action, $notice)) {
            return;
        }
        $this->queue($this->resolve($action) ?? $action, $r->phone, [
            'nome' => self::firstName($r->name),
            'remetente' => $e->sender?->name ?: (string) config('app.name'),
            'empresa' => $e->account?->name ?: (string) config('app.name'),
            'documento' => $e->subject ?: 'Documento',
            'acao' => $r->askedTo(),
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo definido',
            'link' => $token ? ShortLink::signing($token) : null,
        ], ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id], $notice);
    }

    /**
     * Cria o registro (conta na cota na hora, para dois envios simultâneos não passarem do limite) e o texto.
     *
     * @return array{0: SmsMessage, 1: string}
     */
    protected function prepare(string $action, string $to, array $values, array $context, bool $countsQuota): array
    {
        [$text, $stored] = $this->compose($action, $values);
        $message = SmsMessage::create($this->base($action, $to, $context) + [
            'body' => $stored,
            'segments' => max(1, SmsText::measure($text)['segments']),
            'status' => 'queued',
            'counts_quota' => $countsQuota,
        ]);

        return [$message, $text];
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
            'payment_id' => $context['payment_id'] ?? null,
            'signup_id' => $context['signup_id'] ?? null,
            'reference' => $context['reference'] ?? null,
        ];
    }

    /**
     * Provedores para este SMS, na ordem de envio: sem os que já recusaram esta mensagem e, quando outro aceita o
     * tamanho, sem os que não aceitam (SMS Mais sem SMS longo: até 160 caracteres). Os pulados por tamanho ficam
     * anotados nas tentativas. $prefer vai na frente, mesmo em pausa (reenvio pelo provedor que não duplica).
     *
     * @return array<string, SmsProvider>
     */
    protected function candidates(SmsMessage $message, string $text, ?string $prefer = null): array
    {
        $chars = mb_strlen($text);
        $fits = [];
        $tooLong = [];
        $route = $this->providers->route($message->action);
        if ($prefer && isset($route[$prefer])) {
            $route = [$prefer => $route[$prefer]] + $route;
        }
        foreach ($route as $key => $client) {
            if ($message->lastOutcome($key) === SmsException::REJECTED) {
                continue;
            }
            $max = $client->maxChars();
            if ($max !== null && $chars > $max) {
                $tooLong[$key] = $max;
            } else {
                $fits[$key] = $client;
            }
        }
        if ($fits) {
            foreach ($tooLong as $key => $max) {
                $message->recordAttempt($key, 'skipped', "Texto com {$chars} caracteres: o limite é {$max} (sem SMS longo contratado).");
            }

            return $fits;
        }
        foreach ($tooLong as $key => $max) {
            $message->recordAttempt($key, SmsException::REJECTED, "Texto com {$chars} caracteres: o limite é {$max} (sem SMS longo contratado).");
        }

        return [];
    }

    /**
     * Envia pelo primeiro provedor que aceitar e grava o resultado; devolve o erro (null quando aceito).
     *
     * Recusa certa ou provedor fora do ar: anota, pausa o provedor quando o problema é dele (não da mensagem) e
     * passa para o próximo. Sem confirmação: para aqui, sem reserva (a mensagem pode ter saído); com $retry e um
     * provedor que consulta a situação, relança para a fila conferir depois. Nenhum aceitou: com $retry e alguma
     * falha passageira, relança para a fila tentar de novo; senão, "Falhou".
     */
    public function deliver(SmsMessage $message, string $text, bool $retry = false, ?string $prefer = null): ?SmsException
    {
        $last = null;
        $passing = false;
        foreach ($this->candidates($message, $text, $prefer) as $key => $client) {
            try {
                $res = $client->send($message->to, $text, $message->action, $message->externalId());
            } catch (SmsException $e) {
                $last = $e;
                $message->recordAttempt($key, $e->outcome, $e->getMessage());
                if ($e->pause) {
                    $this->providers->pause($key, $e->pause, $e->getMessage(), $e->status);
                }
                if ($e->uncertain()) {
                    $message->fill(['provider' => $key, 'error' => $e->getMessage()])->save();
                    SmsMessage::whereKey($message->id)->where('status', 'queued')->update(['status' => 'uncertain']);
                    $message->refresh();
                    Log::warning('SMS sem confirmação do provedor', ['message_id' => $message->id, 'provider' => $key, 'error' => $e->getMessage()]);
                    if ($retry && $client->supportsLookup()) {
                        throw $e;
                    }

                    return $e;
                }
                $passing = $passing || $e->transient();

                continue;
            }
            $message->recordAttempt($key, 'accepted', $res['note'] ?? null);
            $message->fill(['provider' => $key, 'request_id' => $res['request_id'] ?? null, 'error' => null] + (empty($res['note']) ? [] : ['status_detail' => $res['note']]))->save();
            // O webhook pode chegar antes desta linha: só marca "aceito" se ainda estiver na fila (não desfaz "entregue").
            SmsMessage::whereKey($message->id)->whereIn('status', ['queued', 'uncertain'])->update(['status' => 'accepted']);
            $message->refresh();
            if (empty($res['pause'])) {
                $this->providers->resume($key);
            } else {
                // Aceito, mas retido (SMS Mais sem saldo): o provedor fica em pausa até a recarga.
                $this->providers->pause($key, (int) $res['pause'], (string) $res['note'], 402);
            }

            return null;
        }
        if (! $last) {
            // Nenhum provedor para tentar: o motivo é a última recusa anotada (ex.: texto longo demais) ou a configuração.
            $attempts = $message->attempts ?? [];
            $why = $attempts ? (string) ($attempts[array_key_last($attempts)]['detail'] ?? '') : '';
            $last = new SmsException($why ?: ($this->providers->ready($message->action) ? 'Nenhum provedor de SMS aceita esta mensagem.' : $this->providerIssue()));
        }
        if ($retry && $passing) {
            $message->fill(['error' => $last->getMessage()])->save();

            throw $last;
        }
        $message->fill(['error' => $last->getMessage()] + ($last->reason ? ['provider_status' => Str::limit($last->reason, 30, '')] : []))->save();
        SmsMessage::whereKey($message->id)->whereIn('status', ['queued', 'uncertain'])->update(['status' => 'failed', 'failed_at' => now()]);
        $message->refresh();
        Log::warning('Falha no envio de SMS', ['message_id' => $message->id, 'action' => $message->action, 'error' => $last->getMessage()]);

        return $last;
    }

    /**
     * SMS sem confirmação: consulta o provedor pelo identificador. Achou: segue a situação dele (nada é reenviado).
     * Não achou: o pedido anterior não chegou, então envia de novo, primeiro pelo mesmo provedor (o mesmo
     * identificador impede o envio em dobro na SMS Mais, até se o pedido antigo ainda chegar) e, se ele recusar, pela
     * reserva. Sem resposta da consulta: continua sem confirmação (com $retry, a fila tenta de novo). Provedor sem
     * consulta: espera o webhook.
     *
     * @param  int|null  $minutes  quanto vale o código da mensagem (null: os 10 minutos de sempre); vencido, não sai de novo
     */
    public function reconcile(SmsMessage $message, string $text, bool $retry = false, ?int $minutes = null): ?SmsException
    {
        $key = (string) $message->provider;
        $client = isset(SmsProviders::PROVIDERS[$key]) ? $this->providers->client($key) : null;
        if (! $client?->supportsLookup() || ! $client->hasKey()) {
            return null;
        }
        try {
            $found = $client->lookup($message->externalId());
        } catch (SmsException $e) {
            if ($retry) {
                throw $e;
            }

            return $e;
        }
        if ($found) {
            $this->confirm($message, $key, $found, inQueue: true);

            return null;
        }
        $message->recordAttempt($key, SmsException::UNAVAILABLE, 'A consulta mostrou que o provedor não recebeu o pedido anterior.');
        $message->save();
        if ($this->tooLate($message, $minutes)) {
            return null;
        }
        SmsMessage::whereKey($message->id)->where('status', 'uncertain')->update(['status' => 'queued']);
        $message->refresh();

        return $message->status === 'queued' ? $this->deliver($message, $text, $retry, prefer: $key) : null;
    }

    /** A fila demorou, e o SMS que não chegou ao provedor não serve mais: o código venceu ou o aviso perdeu o sentido. */
    protected function tooLate(SmsMessage $message, ?int $minutes): bool
    {
        if (! in_array($message->action, SmsCodes::PURPOSES, true)) {
            return app(QueuedNotices::class)->drops($message);
        }
        if ($message->created_at->copy()->addMinutes($minutes ?? VerificationCodes::TTL_MINUTES)->isFuture()) {
            return false;
        }
        $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => 'O código venceu antes de sair.']);

        return true;
    }

    /** Código sem confirmação: a fila confere a situação daqui a pouco (só com provedor que tem consulta). $minutes: quanto ele vale. */
    protected function recheckLater(SmsMessage $message, string $text, int $minutes): void
    {
        if ($message->provider && $this->providers->client($message->provider)->supportsLookup()) {
            SendSmsMessage::dispatch($message->id, $text, minutes: $minutes)->onQueue(Queues::CODES)->delay(now()->addSeconds(self::RECHECK_SECONDS));
        }
    }

    /** O provedor tem a mensagem: aceita (se estava em dúvida) e aplica a situação informada. $inQueue: o job registra na trilha. */
    protected function confirm(SmsMessage $message, string $provider, array $found, bool $inQueue = false): void
    {
        $doubt = $message->status === 'uncertain';
        if ($doubt) {
            $message->recordAttempt($provider, 'accepted', 'Confirmado pela consulta da situação.');
            $message->fill(['error' => null])->save();
            SmsMessage::whereKey($message->id)->where('status', 'uncertain')->update(['status' => 'accepted']);
            $message->refresh();
        }
        // A consulta diz quando o SMS saiu, e não quando chegou: a hora da entrega fica para o webhook.
        $this->applyProviderStatus($message, $provider, (string) ($found['status'] ?? ''), sentAt: empty($found['sent_at']) ? null : SmsMaisClient::time($found['sent_at']));
        if ($doubt && ! $inQueue) {
            app(QueuedNotices::class)->left($message, confirmed: true);
        }
    }

    /**
     * Consulta manual (Superadmin › SMS › Histórico). Não reenvia (o histórico só guarda o texto mascarado):
     * mensagem que o provedor não recebeu e cuja verificação automática já acabou fica como "Falhou".
     */
    public function check(SmsMessage $message): string
    {
        $key = (string) $message->provider;
        $client = isset(SmsProviders::PROVIDERS[$key]) ? $this->providers->client($key) : null;
        if (! $client?->supportsLookup()) {
            throw new RuntimeException('A situação deste SMS chega pelo webhook do provedor (sem consulta).');
        }
        $found = $client->lookup($message->externalId());
        if ($found) {
            $this->confirm($message, $key, $found);

            return 'Situação na '.SmsProviders::label($key).': '.($found['status'] ?: 'sem situação').'.';
        }
        if ($message->status === 'uncertain' && $message->created_at->lt(now()->subMinutes(15))) {
            $message->recordAttempt($key, SmsException::REJECTED, 'A consulta mostrou que o provedor não recebeu a mensagem.');
            $message->fill(['error' => SmsProviders::label($key).' não recebeu a mensagem.'])->save();
            SmsMessage::whereKey($message->id)->where('status', 'uncertain')->update(['status' => 'failed', 'failed_at' => now()]);

            return SmsProviders::label($key).' não recebeu esta mensagem: ela fica como "Falhou" (não é reenviada sozinha).';
        }

        return SmsProviders::label($key).' ainda não tem esta mensagem.'.($message->status === 'uncertain' ? ' A verificação automática continua.' : '');
    }

    /**
     * Situação dos SMS da SMS Mais sem aviso pelo webhook (ou com ele fora do ar): consulta os aceitos, enviados e
     * sem confirmação das últimas 48 h, os mais antigos primeiro (até $limit por vez, de hora em hora).
     */
    public function syncStatuses(int $limit = 50): int
    {
        $client = $this->providers->client('smsmais');
        if (! $client->hasKey()) {
            return 0;
        }
        $updated = 0;
        $pending = SmsMessage::where('provider', 'smsmais')->whereIn('status', ['accepted', 'sent', 'uncertain'])
            ->where('created_at', '>=', now()->subHours(48))->where('updated_at', '<=', now()->subMinutes(10))
            ->orderBy('updated_at')->limit($limit)->get();
        foreach ($pending as $m) {
            try {
                $found = $client->lookup($m->externalId());
            } catch (SmsException $e) {
                if ($e->uncertain()) {
                    $m->touch(); // resposta estranha só desta consulta: vai para o fim da fila e as demais seguem

                    continue;
                }

                break; // provedor fora do ar ou credencial recusada: tenta na próxima rodada
            }
            $before = $m->status;
            if ($found) {
                $this->confirm($m, 'smsmais', $found);
            } elseif ($m->status === 'uncertain' && $m->created_at->lt(now()->subMinutes(30))) {
                $m->recordAttempt('smsmais', SmsException::REJECTED, 'A consulta mostrou que o provedor não recebeu a mensagem.');
                $m->fill(['error' => 'SMS Mais não recebeu a mensagem.'])->save();
                SmsMessage::whereKey($m->id)->where('status', 'uncertain')->update(['status' => 'failed', 'failed_at' => now()]);
            }
            $m->refresh();
            if ($m->status !== $before) {
                $updated++;
            } else {
                $m->touch(); // sem novidade: vai para o fim da fila de consultas
            }
        }

        return $updated;
    }

    /** Respostas (MO) da SMS Mais, que não tem webhook de respostas: lidas desde o último cursor. */
    public function syncReplies(): int
    {
        $client = $this->providers->client('smsmais');
        if (! $client instanceof SmsMaisClient || ! $client->hasKey()) {
            return 0;
        }
        $since = (int) Setting::get('sms.smsmais.replies_cursor', 0);
        try {
            $res = $client->replies($since);
        } catch (SmsException) {
            return 0;
        }
        $n = 0;
        foreach ($res['items'] as $r) {
            $m = $r['reference'] ? SmsMessage::findByExternalId($r['reference']) : null;
            // Sem o celular, o envelope ou a pessoa já foi excluído (PersonalTraces): a resposta não volta para o histórico.
            if ($m && $m->provider === 'smsmais' && $m->to !== '') {
                $m->update(['reply' => Str::limit($r['text'], 1000), 'replied_at' => SmsMaisClient::time($r['at'])]);
                $n++;
            }
        }
        if ($res['last_id'] > $since) {
            Setting::put('sms.smsmais.replies_cursor', (string) $res['last_id']);
        }

        return $n;
    }

    // ---------------------------------------------------------------- saldo e rotas

    /**
     * Lê o saldo (e as rotas da Comtele) e guarda um retrato para as telas (Superadmin › SMS). Com a consulta
     * aceita, o provedor sai da pausa. Sem saldo para um SMS, ele fica no fim da ordem, e a equipe é avisada quando acaba.
     *
     * @return array<string, mixed>
     */
    public function refreshSnapshot(string $provider = 'smsmais', ?SmsProvider $client = null): array
    {
        $client ??= $this->providers->client($provider);
        $wasBroke = self::broke($this->snapshot($provider));
        $snapshot = ['fetched_at' => now()->toIso8601String(), 'error' => null, 'balance' => null, 'price' => null, 'sms' => null, 'sandbox' => $client instanceof SmsMaisClient && $client->sandbox()];
        try {
            $snapshot = array_replace($snapshot, $client->account());
            if (! self::broke($snapshot)) {
                $this->providers->resume($provider);
            } elseif (! $wasBroke) {
                $this->providers->pause($provider, SmsProviders::PAUSE_LONG, SmsProviders::label($provider).': sem saldo para um SMS. Recarregue a conta.', 402);
            }
        } catch (SmsException $e) {
            $snapshot['error'] = $e->getMessage();
        }
        Setting::put(self::SNAPSHOT_KEYS[$provider], json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $snapshot;
    }

    /** O saldo do retrato não cobre um SMS. @param array<string, mixed> $snapshot */
    protected static function broke(array $snapshot): bool
    {
        $balance = $snapshot['balance'] ?? null;

        return $balance !== null && empty($snapshot['sandbox']) && ($balance <= 0 || $balance < ($snapshot['price'] ?? 0));
    }

    /** @return array<string, mixed> */
    public function snapshot(string $provider = 'smsmais'): array
    {
        $data = json_decode((string) Setting::get(self::SNAPSHOT_KEYS[$provider], ''), true);

        return is_array($data) ? $data : ['fetched_at' => null, 'error' => null, 'balance' => null, 'price' => null, 'sms' => null, 'sandbox' => false];
    }

    // ---------------------------------------------------------------- webhooks

    /**
     * Webhook de entrega da SMS Mais (token já conferido): lista de {externalid, delivery, data, data_entrega}. Só vale
     * para mensagens que saíram (ou podem ter saído) pela SMS Mais.
     */
    public function handleSmsMaisWebhook(array $payload): void
    {
        Setting::put(self::WEBHOOK_KEYS['smsmais'], now()->toIso8601String());
        foreach (SmsMaisClient::events($payload) as $event) {
            $message = SmsMessage::findByExternalId($event['reference']);
            if ($message && $message->provider === 'smsmais') {
                $this->applyProviderStatus($message, 'smsmais', $event['status'], SmsMaisClient::time($event['at']), sentAt: $event['sent_at'] ? SmsMaisClient::time($event['sent_at']) : null);
            }
        }
    }

    /**
     * Webhook de situação da Comtele (token já conferido). A mensagem é achada pelo identificador do ODSign, que volta em
     * `messageCustom` (Painel Novo) ou no fim do `Sender` (Painel Antigo), e só vale para o que saiu por ela. As respostas das
     * pessoas não são lidas nem guardadas: a um código ninguém precisa responder.
     *
     * @param  list<array<string, mixed>>  $events
     */
    public function handleComteleWebhook(array $events): void
    {
        Setting::put(self::WEBHOOK_KEYS['comtele'], now()->toIso8601String());
        foreach ($events as $event) {
            $text = fn (string $field) => is_string($event[$field] ?? null) ? $event[$field] : '';
            $status = $text('messageStatus') ?: $text('Status');
            $message = ($event['webhookType'] ?? 'Status') === 'Status' && $status !== ''
                ? SmsMessage::findByExternalId(Str::afterLast($text('messageCustom') ?: $text('Sender'), ' ')) : null;
            if ($message?->provider !== 'comtele') {
                continue;
            }
            $id = Str::limit($text('messageId'), 64, '');
            // Só o Painel Antigo diz a hora da situação; no Novo, vale a da chegada do aviso.
            $at = rescue(fn () => $text('StatusDate') !== '' ? Carbon::parse($text('StatusDate'), 'UTC')->utc() : now(), now(), false);
            $this->applyProviderStatus($message, 'comtele', $status, $at, Str::limit($text('messageStatusDetails'), 250) ?: null,
                $id !== '' && ! $message->provider_message_id ? ['provider_message_id' => $id] : []);
        }
    }

    /**
     * Aplica uma situação do provedor à mensagem. A situação só avança (um "Enviado" atrasado não desfaz
     * "Entregue"); falha não desfaz entrega; "Cancelado" só vale antes do envio à operadora e um cancelado só muda
     * com a entrega de fato. Sem confirmação + qualquer situação conhecida = o provedor aceitou.
     *
     * As horas são só as que o provedor diz: sem elas, a saída e a entrega ficam em branco, à espera de quem as diga.
     *
     * @param  Carbon|null  $at  hora da situação
     * @param  array<string, mixed>  $data  outros campos a gravar junto
     * @param  Carbon|null  $sentAt  hora em que o SMS saiu do provedor para a operadora
     */
    public function applyProviderStatus(SmsMessage $message, string $provider, string $status, ?Carbon $at = null, ?string $detail = null, array $data = [], ?Carbon $sentAt = null): void
    {
        $doubt = $message->status === 'uncertain';
        [$map, $failures] = $provider === 'comtele' ? [ComteleClient::STATUS_MAP, ComteleClient::FAILURES] : [SmsMaisClient::STATUS_MAP, SmsMaisClient::FAILURES];
        // Situação do provedor guardada só quando o evento vale (falha ou avanço): um "Sent" atrasado não apaga o "Delivered".
        $fields = ['provider_status' => Str::limit($status, 30, ''), 'status_detail' => $detail];
        if (isset($failures[$status])) {
            // Na fila (reenviando depois da consulta): um aviso atrasado não a derruba.
            if (! in_array($message->status, ['delivered', 'read', 'queued'], true)) {
                $data += $fields + ['status' => 'failed', 'failed_at' => $message->failed_at ?? $at ?? now(), 'error' => $failures[$status].($detail ? " ({$detail})" : '')];
            }
        } elseif (($local = $map[$status] ?? null) && $message->status !== 'failed') {
            $current = SmsMessage::PROGRESS[$message->status] ?? -1;
            if ($local === 'canceled') {
                // Só cancela o que ainda não foi para a operadora: um "Canceled" atrasado não desfaz "Enviado" ou "Entregue".
                if ($message->status !== 'canceled' && $current < SmsMessage::PROGRESS['sent']) {
                    $data += $fields + ['status' => 'canceled'];
                }
            } elseif (SmsMessage::PROGRESS[$local] >= $current && ($message->status !== 'canceled' || SmsMessage::PROGRESS[$local] >= SmsMessage::PROGRESS['sent'])) {
                // Cancelado só muda se o provedor avisar que saiu de fato: um "Criado"/"Na fila" atrasado não reabre a
                // mensagem (nem a faz contar na cota de novo).
                $data += $fields + (SmsMessage::PROGRESS[$local] > $current ? ['status' => $local] : []);
                if ($message->status === 'uncertain') {
                    $data['error'] = null;
                }
            }
            if (($left = $sentAt ?? $at) && in_array($local, ['sent', 'delivered', 'read'], true) && ! $message->sent_at) {
                $data['sent_at'] = $left;
            }
            if ($at && in_array($local, ['delivered', 'read'], true) && ! $message->delivered_at) {
                $data['delivered_at'] = $at;
            }
        }
        if ($data) {
            $message->update($data);
        }
        if ($doubt) {
            app(QueuedNotices::class)->left($message, confirmed: true);
        }
    }
}
