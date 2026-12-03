<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsMessage;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\Verification\VerificationCodes;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\ShortLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SMS da plataforma (exclusivo do Superadmin): SMS Mais como provedor principal e Comtele como reserva automática
 * (ordem e liga/desliga em Superadmin › SMS), o texto de cada ação e o histórico. Contas e usuários nunca conectam
 * o próprio SMS. Todos os módulos enviam por aqui, qualquer que seja o provedor.
 *
 * - sendNow(): códigos (cadastro público, celular, senha, signatário); a pessoa espera o resultado.
 * - queue(): avisos de envelope e lembretes de cobrança, em segundo plano (job SendSmsMessage).
 * - deliver(): tenta os provedores na ordem. Recusa certa (fora do ar, sem saldo, credencial recusada, texto
 *   longo demais) passa para o próximo na hora; sem confirmação (tempo esgotado depois do envio) para tudo e não
 *   reenvia por outro provedor: reconcile() consulta a situação depois e só envia de novo se o provedor não
 *   recebeu (com o mesmo identificador, que a SMS Mais não duplica).
 * - Código que a operadora não entregou (falha avisada pelo provedor depois de aceitar, ex.: "Undelivered" da SMS
 *   Mais segundos depois): sai uma vez pela reserva, enquanto o código vale (retryElsewhere).
 * - Cota mensal por plano (Account::limit('max_sms_month')): só as ações de envelope contam.
 */
class SmsService
{
    /** Tamanho máximo com a linha do código ligado ao domínio (o da SMS Mais sem SMS longo). */
    public const ORIGIN_MAX_CHARS = 160;

    /** Segundos até conferir um código sem confirmação (a consulta da situação resolve a dúvida). */
    public const RECHECK_SECONDS = 60;

    /**
     * Texto de um código (cifrado, enquanto ele vale) para a reserva enviar quando a operadora não entregar. Só o
     * cache guarda: o histórico tem o texto mascarado e o código, no banco, só o hash.
     */
    public const RETRY_KEY = 'sms.retry.';

    /** Onde fica o retrato (saldo, rotas) de cada provedor; o da Comtele mantém a chave original. */
    public const SNAPSHOT_KEYS = ['smsmais' => 'sms.snapshot.smsmais', 'comtele' => 'sms.snapshot'];

    /** Último aviso recebido no webhook de cada provedor. */
    public const WEBHOOK_KEYS = ['smsmais' => 'sms.webhook_last_at.smsmais', 'comtele' => 'sms.webhook_last_at'];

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
     * Token secreto do webhook do provedor (a Comtele não assina os callbacks; a SMS Mais manda o token que o
     * Superadmin cadastrar): vale o salvo no painel mesmo com a integração desligada, senão o .env. Vazio = webhook
     * recusado.
     */
    public function webhookToken(string $provider = 'comtele'): string
    {
        $saved = $this->providers->integration($provider)?->credentials ?? [];

        return (string) (($saved['webhook_token'] ?? null) ?: (config(SmsProviders::PROVIDERS[$provider]['config'].'.webhook_token') ?? ''));
    }

    /** URL do webhook a cadastrar no portal do provedor (null sem token). */
    public function webhookUrl(string $provider = 'comtele'): ?string
    {
        $token = $this->webhookToken($provider);

        return $token !== '' ? Notifier::url($provider === 'smsmais' ? 'webhooks.smsmais' : 'webhooks.sms', $token) : null;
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

    /** Texto em uso pela ação (o próprio ou o padrão). */
    public function template(string $key): string
    {
        return $this->action($key)?->text() ?? (string) (SmsActions::get($key)['default'] ?? '');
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
        if (! $this->providers->ready()) {
            $issues[] = $this->providerIssue();
        }
        $text = $this->template($key);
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
        $noRoute = false;
        $off = false;
        foreach ($this->providers->order() as $key) {
            $client = $this->providers->client($key);
            if (! $client->hasKey()) {
                continue;
            }
            if (! $this->providers->enabled($key)) {
                $off = true;
            } elseif (! $client->configured()) {
                $noRoute = true;
            }
        }

        return match (true) {
            $noRoute => 'Escolha a rota de envio da Comtele em Superadmin › SMS.',
            $off => 'Ligue um provedor de SMS em Superadmin › SMS.',
            default => 'Conecte um provedor de SMS (SMS Mais ou Comtele) em Superadmin › SMS › Conexão.',
        };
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

    /**
     * Texto enviado e o texto guardado no histórico (código e token do link mascarados).
     *
     * @param  array<string, string|null>  $values
     * @return array{0: string, 1: string}
     */
    public function compose(string $action, array $values, ?string $template = null, ?string $origin = null): array
    {
        $template ??= $this->template($action);
        $values += ['app' => (string) config('app.name'), 'minutos' => (string) VerificationCodes::TTL_MINUTES];
        $masked = $values;
        if (isset($masked['codigo']) && $masked['codigo'] !== '') {
            $masked['codigo'] = str_repeat('•', 6);
        }
        if (isset($masked['link']) && is_string($masked['link'])) {
            $masked['link'] = (string) preg_replace('#(/(?:s/|assinar/)?[A-Za-z0-9]{3})[A-Za-z0-9]{8,}$#', '$1…', $masked['link']);
        }
        $text = SmsText::render($template, $values);
        $stored = SmsText::render($template, $masked);
        if ($this->stripAccents()) {
            [$text, $stored] = [SmsText::ascii($text), SmsText::ascii($stored)];
        }
        // Código ligado ao endereço onde é digitado (última linha "@host #código", padrão do Safari e do Chrome): o
        // celular só oferece preencher o código nesse endereço, não numa página falsa. Fica fora do texto editável e só
        // entra se o SMS continuar com até 160 caracteres e sem parte a mais (o histórico guarda a linha mascarada).
        if ($origin && preg_match('/^[a-z0-9.-]+$/i', $origin) && preg_match('/^\d{4,8}$/', (string) ($values['codigo'] ?? ''))) {
            $line = "\n@{$origin} #".$values['codigo'];
            if (mb_strlen($text.$line) <= self::ORIGIN_MAX_CHARS && SmsText::measure($text.$line)['segments'] <= max(1, SmsText::measure($text)['segments'])) {
                $text .= $line;
                $stored .= "\n@{$origin} #".str_repeat('•', 6);
            }
        }

        return [$text, $stored];
    }

    /** Primeiro nome (SMS é curto: "Olá, Maria" em vez do nome completo). */
    public static function firstName(?string $name): string
    {
        $first = (string) (preg_split('/\s+/', trim((string) $name))[0] ?? '');

        return Str::limit($first, 30, '');
    }

    // ---------------------------------------------------------------- envio

    /**
     * Envia agora (códigos de verificação). Lança RuntimeException com mensagem para a pessoa quando nenhum provedor
     * aceitou. Sem confirmação do provedor, a mensagem fica "Sem confirmação" (a pessoa pode já ter recebido; nada
     * é reenviado por outro provedor) e a situação é conferida em RECHECK_SECONDS.
     *
     * @param  array<string, string|null>  $values  variáveis da ação
     * @param  array<string, mixed>  $context  account_id, user_id, recipient_id, envelope_id, payment_id, signup_id, reference
     */
    public function sendNow(string $action, string $to, array $values, array $context = [], bool $test = false): SmsMessage
    {
        $def = SmsActions::get($action) ?? throw new RuntimeException('Ação desconhecida.');
        $status = $this->status($action);
        // Teste do Superadmin: vale com a ação desligada (para conferir antes de ligar), nunca sem conexão ou texto.
        $blocking = $test ? array_values(array_diff($status['issues'], ['Ação desligada.'])) : ($status['ready'] ? [] : ['indisponível']);
        if ($blocking) {
            throw new RuntimeException($test ? $blocking[0] : 'O envio por SMS não está disponível no momento. Tente mais tarde ou fale com o suporte.');
        }
        $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
        if ($def['quota'] && empty($def['force']) && ! $this->hasQuota($account)) {
            throw new RuntimeException('O limite mensal de SMS do plano foi atingido.');
        }
        [$message, $text] = $this->prepare($action, $to, $values, $context, (bool) $def['quota'] && ! $test);
        // Guardado antes do envio: o aviso de falha da operadora pode chegar segundos depois. O teste do Superadmin
        // confere um provedor e não passa para outro.
        $retryable = ! $test && ($values['codigo'] ?? '') !== '' && $this->keepForRetry($message, $text);
        $error = $this->deliver($message, $text);
        if ($error && ! $error->uncertain()) {
            if ($retryable) {
                $this->forgetRetry($message);
            }

            throw new RuntimeException($test ? $error->getMessage() : $error->publicMessage());
        }
        if ($error) {
            $this->recheckLater($message, $text);
        }

        return $message;
    }

    /**
     * Envia em segundo plano (avisos e lembretes). Nunca lança: sem configuração nada acontece; sem cota fica
     * registrado como "Não enviado".
     *
     * @param  array<string, string|null>  $values
     * @param  array<string, mixed>  $context
     */
    public function queue(string $action, string $to, array $values, array $context = []): ?SmsMessage
    {
        try {
            $def = SmsActions::get($action);
            if (! $def || ! $this->ready($action)) {
                return null;
            }
            $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
            if ($def['quota'] && empty($def['force']) && ! $this->hasQuota($account)) {
                return SmsMessage::create($this->base($action, $to, $context) + ['status' => 'skipped', 'error' => 'Limite mensal de SMS do plano atingido.']);
            }
            [$message, $text] = $this->prepare($action, $to, $values, $context, (bool) $def['quota']);
            SendSmsMessage::dispatch($message->id, $text);

            return $message;
        } catch (\Throwable $e) {
            Log::warning('Falha ao preparar SMS', ['action' => $action, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Aviso de envelope para um destinatário com a forma de envio SMS (convite, lembrete e documento concluído
     * para quem não tem e-mail). Sem a ação pronta, tenta a reserva. $audit: o que registrar na trilha ("Convite",
     * "Lembrete"...); sem ele, nada é registrado.
     */
    public function notifyRecipient(string $action, Envelope $e, Recipient $r, ?string $token = null, ?string $audit = null): void
    {
        if (! $r->phone || $r->channel() !== 'sms' || $e->is_template || ! ($use = $this->resolve($action))) {
            return;
        }
        $message = $this->queue($use, $r->phone, [
            'nome' => self::firstName($r->name),
            'remetente' => $e->sender?->name ?: (string) config('app.name'),
            'empresa' => $e->account?->name ?: (string) config('app.name'),
            'documento' => $e->subject ?: 'Documento',
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo definido',
            'link' => $token ? ShortLink::signing($token) : null,
        ], ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id]);

        if ($message && $message->status !== 'skipped' && $audit) {
            app(AuditLogger::class)->log($e, 'sms_sent', "{$audit} enviado por SMS a {$r->name} [".Phone::mask($r->phone).']', $r);
        }
    }

    /**
     * Cria o registro (conta na cota na hora, para dois envios simultâneos não passarem do limite) e o texto.
     *
     * @return array{0: SmsMessage, 1: string}
     */
    protected function prepare(string $action, string $to, array $values, array $context, bool $countsQuota): array
    {
        [$text, $stored] = $this->compose($action, $values, null, isset($context['origin']) && is_string($context['origin']) ? $context['origin'] : null);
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
            'to' => Phone::normalize($to) ?? (string) preg_replace('/\D+/', '', $to),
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
        $route = $this->providers->route();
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
                // Aceito, mas retido (SMS Mais sem saldo): os próximos saem pela reserva até a recarga.
                $this->providers->pause($key, (int) $res['pause'], (string) $res['note'], 402);
            }

            return null;
        }
        if (! $last) {
            // Nenhum provedor para tentar: o motivo é a última recusa anotada (ex.: texto longo demais) ou a configuração.
            $attempts = $message->attempts ?? [];
            $why = $attempts ? (string) ($attempts[array_key_last($attempts)]['detail'] ?? '') : '';
            $last = new SmsException($why ?: ($this->providers->ready() ? 'Nenhum provedor de SMS aceita esta mensagem.' : $this->providerIssue()));
        }
        if ($retry && $passing) {
            $message->fill(['error' => $last->getMessage()])->save();

            throw $last;
        }
        $message->fill(['error' => $last->getMessage()])->save();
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
     * consulta (Comtele): espera o webhook.
     */
    public function reconcile(SmsMessage $message, string $text, bool $retry = false): ?SmsException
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
            $this->confirm($message, $key, $found);

            return null;
        }
        $message->recordAttempt($key, SmsException::UNAVAILABLE, 'A consulta mostrou que o provedor não recebeu o pedido anterior.');
        $message->save();
        SmsMessage::whereKey($message->id)->where('status', 'uncertain')->update(['status' => 'queued']);
        $message->refresh();

        return $message->status === 'queued' ? $this->deliver($message, $text, $retry, prefer: $key) : null;
    }

    /** Guarda o texto do código para a reserva (falha do cache só desliga a reserva deste código). */
    protected function keepForRetry(SmsMessage $message, string $text): bool
    {
        try {
            return Cache::put(self::RETRY_KEY.$message->id, Crypt::encryptString($text), now()->addMinutes(VerificationCodes::TTL_MINUTES));
        } catch (\Throwable) {
            return false;
        }
    }

    protected function forgetRetry(SmsMessage $message): void
    {
        try {
            Cache::forget(self::RETRY_KEY.$message->id);
        } catch (\Throwable) {
        }
    }

    /**
     * Código aceito por um provedor que avisou depois que a operadora não entregou (RETRY_ELSEWHERE do provedor):
     * volta para a fila e sai pela reserva, uma vez só (o texto sai do cache) e só enquanto o código vale. Sem outro
     * provedor pronto, fica como "Falhou". Nunca em dobro: a falha avisada diz que o SMS não chegou ao aparelho.
     */
    protected function retryElsewhere(SmsMessage $message, string $provider, string $status): void
    {
        $retry = $provider === 'smsmais' ? SmsMaisClient::RETRY_ELSEWHERE : ComteleClient::RETRY_ELSEWHERE;
        if (! in_array($status, $retry, true)) {
            return;
        }
        try {
            $sealed = Cache::pull(self::RETRY_KEY.$message->id);
            $text = is_string($sealed) ? Crypt::decryptString($sealed) : null;
        } catch (\Throwable) {
            $text = null;
        }
        if ($text === null) {
            return;
        }
        $others = array_filter($this->providers->route(), fn ($client, $key) => $key !== $provider && $message->lastOutcome($key) !== SmsException::REJECTED, ARRAY_FILTER_USE_BOTH);
        if (! $others) {
            return;
        }
        $message->recordAttempt($provider, SmsException::REJECTED, "A operadora não entregou ({$status}): o código vai pela reserva.");
        $message->save();
        $reset = SmsMessage::whereKey($message->id)->where('status', 'failed')
            ->update(['status' => 'queued', 'failed_at' => null, 'provider_status' => null, 'status_detail' => null]);
        $message->refresh();
        if ($reset) {
            SendSmsMessage::dispatch($message->id, $text);
        }
    }

    /** Código sem confirmação: a fila confere a situação daqui a pouco (só com provedor que tem consulta). */
    protected function recheckLater(SmsMessage $message, string $text): void
    {
        if ($message->provider && $this->providers->client($message->provider)->supportsLookup()) {
            SendSmsMessage::dispatch($message->id, $text)->delay(now()->addSeconds(self::RECHECK_SECONDS));
        }
    }

    /** O provedor tem a mensagem: aceita (se estava em dúvida) e aplica a situação informada. */
    protected function confirm(SmsMessage $message, string $provider, array $found): void
    {
        if ($message->status === 'uncertain') {
            $message->recordAttempt($provider, 'accepted', 'Confirmado pela consulta da situação.');
            $message->fill(['error' => null])->save();
            SmsMessage::whereKey($message->id)->where('status', 'uncertain')->update(['status' => 'accepted']);
            $message->refresh();
        }
        $this->applyProviderStatus($message, $provider, (string) ($found['status'] ?? ''), SmsMaisClient::time($found['at'] ?? null));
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
            if ($m && $m->provider === 'smsmais') {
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
     * Lê saldo (e, na Comtele, as rotas) e guarda um retrato para as telas (Superadmin › SMS). Com a consulta
     * aceita, o provedor sai da pausa (menos a de saldo da SMS Mais enquanto o saldo não cobre um SMS).
     *
     * @return array<string, mixed>
     */
    public function refreshSnapshot(string $provider = 'comtele', ?SmsProvider $client = null): array
    {
        $client ??= $this->providers->client($provider);
        $snapshot = ['fetched_at' => now()->toIso8601String(), 'error' => null, 'balance' => null]
            + ($client instanceof ComteleClient ? ['routes' => [], 'api' => $client->api()] : ['price' => null, 'sms' => null, 'sandbox' => $client instanceof SmsMaisClient && $client->sandbox()]);
        try {
            $snapshot = array_replace($snapshot, $client->account());
            $pause = $this->providers->paused($provider);
            $broke = ($pause['status'] ?? null) === 402 && $snapshot['balance'] !== null && ($snapshot['price'] ?? null) !== null && $snapshot['balance'] < $snapshot['price'];
            if (! $broke) {
                $this->providers->resume($provider);
            }
        } catch (SmsException $e) {
            $snapshot['error'] = $e->getMessage();
        }
        Setting::put(self::SNAPSHOT_KEYS[$provider], json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $snapshot;
    }

    /** @return array<string, mixed> */
    public function snapshot(string $provider = 'comtele'): array
    {
        $data = json_decode((string) Setting::get(self::SNAPSHOT_KEYS[$provider], ''), true);

        return is_array($data) ? $data : ['fetched_at' => null, 'error' => null, 'balance' => null] + ($provider === 'comtele' ? ['routes' => [], 'api' => null] : ['price' => null, 'sms' => null, 'sandbox' => false]);
    }

    // ---------------------------------------------------------------- webhooks

    /**
     * Callback da Comtele (token da URL já conferido): situação de entrega ("Status") ou resposta do destinatário
     * ("Replies"). A mensagem é encontrada pelo "custom" enviado (identificador do ODSign) ou pelo messageId.
     * Idempotente: a situação só avança e campos em formato inesperado são ignorados.
     */
    public function handleWebhook(array $payload): void
    {
        Setting::put(self::WEBHOOK_KEYS['comtele'], now()->toIso8601String());
        $message = $this->findComteleMessage($payload);
        // Só vale para o que saiu (ou pode ter saído) pela Comtele; sem provedor anotado são os registros antigos.
        if (! $message || ! in_array($message->provider, [null, 'comtele'], true)) {
            return;
        }
        $type = is_string($payload['webhookType'] ?? null) ? $payload['webhookType'] : 'Status';
        $data = [];
        $providerId = is_string($payload['messageId'] ?? null) ? Str::limit($payload['messageId'], 64, '') : null;
        if ($providerId && ! $message->provider_message_id) {
            $data['provider_message_id'] = $providerId;
        }
        if ($type === 'Replies') {
            $content = $payload['replyContent'] ?? null;
            if (is_string($content) && $content !== '') {
                $data['reply'] = Str::limit($content, 1000);
                $data['replied_at'] = $this->time($payload['replyTimestamp'] ?? null);
            }
            if ($data) {
                $message->update($data);
            }

            return;
        }
        $status = is_string($payload['messageStatus'] ?? null) ? $payload['messageStatus'] : '';
        $detail = is_string($payload['messageStatusDetails'] ?? null) ? Str::limit($payload['messageStatusDetails'], 250) : null;
        $this->applyProviderStatus($message, 'comtele', $status, now(), $detail, $data);
    }

    /**
     * Webhook de entrega da SMS Mais (token já conferido): lista de {externalid, delivery, data_entrega}. Só vale
     * para mensagens que saíram (ou podem ter saído) pela SMS Mais.
     */
    public function handleSmsMaisWebhook(array $payload): void
    {
        Setting::put(self::WEBHOOK_KEYS['smsmais'], now()->toIso8601String());
        foreach (SmsMaisClient::events($payload) as $event) {
            $message = SmsMessage::findByExternalId($event['reference']);
            if ($message && $message->provider === 'smsmais') {
                $this->applyProviderStatus($message, 'smsmais', $event['status'], SmsMaisClient::time($event['at']));
            }
        }
    }

    /**
     * Aplica uma situação do provedor à mensagem. A situação só avança (um "Enviado" atrasado não desfaz
     * "Entregue"); falha não desfaz entrega; "Cancelado" só vale antes do envio à operadora e um cancelado só muda
     * com a entrega de fato. Sem confirmação + qualquer situação conhecida = o provedor aceitou.
     *
     * @param  array<string, mixed>  $data  outros campos a gravar junto
     */
    public function applyProviderStatus(SmsMessage $message, string $provider, string $status, ?Carbon $at = null, ?string $detail = null, array $data = []): void
    {
        $at ??= now();
        [$map, $failures] = $provider === 'smsmais' ? [SmsMaisClient::STATUS_MAP, SmsMaisClient::FAILURES] : [ComteleClient::STATUS_MAP, ComteleClient::FAILURES];
        // Situação do provedor guardada só quando o evento vale (falha ou avanço): um "Sent" atrasado não apaga o "Delivered".
        $fields = ['provider_status' => Str::limit($status, 30, ''), 'status_detail' => $detail];
        if (isset($failures[$status])) {
            // Na fila (indo pela reserva depois da falha): um aviso repetido do provedor anterior não a derruba.
            if (! in_array($message->status, ['delivered', 'read', 'queued'], true)) {
                $data += $fields + ['status' => 'failed', 'failed_at' => $message->failed_at ?? $at, 'error' => $failures[$status].($detail ? " ({$detail})" : '')];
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
            if (in_array($local, ['sent', 'delivered', 'read'], true) && ! $message->sent_at) {
                $data['sent_at'] = $at;
            }
            if (in_array($local, ['delivered', 'read'], true) && ! $message->delivered_at) {
                $data['delivered_at'] = $at;
            }
        }
        if ($data) {
            $message->update($data);
            if (($data['status'] ?? null) === 'failed') {
                $this->retryElsewhere($message, $provider, $status);
            }
        }
    }

    protected function findComteleMessage(array $payload): ?SmsMessage
    {
        $custom = is_string($payload['messageCustom'] ?? null) ? $payload['messageCustom'] : '';
        if ($custom !== '' && ($found = SmsMessage::findByExternalId($custom, legacy: true))) {
            return $found;
        }
        $id = is_string($payload['messageId'] ?? null) ? $payload['messageId'] : '';

        // Só entre os SMS da Comtele (e os antigos, sem provedor anotado): o id de outro provedor pode coincidir.
        return $id !== '' ? SmsMessage::where(fn ($q) => $q->where('provider', 'comtele')->orWhereNull('provider'))
            ->where(fn ($q) => $q->where('provider_message_id', $id)->orWhere('request_id', $id))->latest('id')->first() : null;
    }

    protected function time(mixed $value): Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value)->utc() : now();
        } catch (\Throwable) {
            return now();
        }
    }
}
