<?php

namespace App\Services\WhatsApp;

use App\Jobs\SendWhatsAppMessage;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\AuditLogger;
use App\Services\Journeys\JourneyService;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Storage\DocumentStorage;
use App\Support\Dates;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * WhatsApp da plataforma (exclusivo do Superadmin): uma conta WhatsApp Business da Meta, modelos aprovados e o
 * modelo escolhido para cada ação. Usuários e contas nunca conectam o próprio WhatsApp.
 *
 * - sendNow(): códigos (a pessoa espera o resultado; falha vira mensagem na tela).
 * - queue(): avisos de envelope (convite, lembrete...), em segundo plano e sem travar o e-mail.
 * - Cota mensal por plano (Account::limit('max_whatsapp_month')): só as ações de envelope contam.
 */
class WhatsAppService
{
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
            array_push($issues, ...TemplateSchema::issues($template, $def['category'], $def['variables'], $action->mapping ?? []));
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

    /** Confirmação do celular obrigatória antes de usar o app (só quando o envio do código está pronto). */
    public function phoneVerificationRequired(): bool
    {
        return $this->ready('phone_verification') && (bool) $this->action('phone_verification')?->option('required', true);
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
    public function sendNow(string $action, string $to, array $values, array $context = [], bool $test = false): WhatsappMessage
    {
        $def = WhatsAppActions::get($action) ?? throw new RuntimeException('Ação desconhecida.');
        $status = $this->status($action);
        // Teste do Superadmin: vale com a ação desligada (para conferir antes de ligar), nunca sem modelo aprovado.
        $blocking = $test ? array_values(array_diff($status['issues'], ['Ação desligada.'])) : ($status['ready'] ? [] : ['indisponível']);
        if ($blocking) {
            throw new RuntimeException($test ? $blocking[0] : 'O envio pelo WhatsApp não está disponível no momento. Tente mais tarde ou fale com o suporte.');
        }
        $account = isset($context['account_id']) ? Account::withTrashed()->find($context['account_id']) : null;
        if ($def['quota'] && empty($def['force']) && ! $this->hasQuota($account)) {
            throw new RuntimeException('O limite mensal de mensagens por WhatsApp do plano foi atingido.');
        }
        [$message, $components] = $this->prepare($action, $to, $values, $context, (bool) $def['quota']);
        if ($error = $this->deliver($message, $components)) {
            throw new RuntimeException($error->publicMessage());
        }

        return $message;
    }

    /**
     * Envia em segundo plano (avisos). Nunca lança: sem configuração nada acontece; sem cota fica registrado como
     * "Não enviada".
     *
     * @param  array<string, string|null>  $values
     * @param  array{account_id?: int|null, user_id?: int|null, recipient_id?: int|null, envelope_id?: string|null}  $context
     */
    public function queue(string $action, string $to, array $values, array $context = []): ?WhatsappMessage
    {
        try {
            $def = WhatsAppActions::get($action);
            if (! $def || ! $this->ready($action)) {
                return null;
            }
            $account = isset($context['account_id']) ? Account::withTrashed()->find($context['account_id']) : null;
            if ($def['quota'] && empty($def['force']) && ! $this->hasQuota($account)) {
                return WhatsappMessage::create($this->base($action, $to, $context) + ['status' => 'skipped', 'error' => 'Limite mensal de mensagens por WhatsApp do plano atingido.']);
            }
            [$message, $components] = $this->prepare($action, $to, $values, $context, (bool) $def['quota']);
            SendWhatsAppMessage::dispatch($message->id, $components);

            return $message;
        } catch (\Throwable $e) {
            Log::warning('Falha ao preparar mensagem do WhatsApp', ['action' => $action, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Aviso de envelope para um destinatário com a forma de envio WhatsApp (convite, lembrete e documento concluído
     * para quem não tem e-mail). Sem a ação pronta, tenta a reserva. $audit: o que registrar na trilha ("Convite",
     * "Lembrete"...); sem ele, nada é registrado.
     */
    public function notifyRecipient(string $action, Envelope $e, Recipient $r, ?string $token = null, ?string $audit = null): void
    {
        if (! $r->phone || $r->channel() !== 'whatsapp' || $e->is_template || ! ($use = $this->resolve($action))) {
            return;
        }
        $message = $this->queue($use, $r->phone, [
            'nome' => $r->name,
            'remetente' => $e->sender?->name ?: (string) config('app.name'),
            'empresa' => $e->account?->name ?: (string) config('app.name'),
            'documento' => $e->subject ?: 'Documento',
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo definido',
            'link' => $token,
        ], ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id]);

        if ($message && $message->status !== 'skipped' && $audit) {
            app(AuditLogger::class)->log($e, 'whatsapp_sent', "{$audit} enviado por WhatsApp a {$r->name} [".Phone::mask($r->phone).']', $r);
        }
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
            if (TemplateSchema::issues($t, $def['category'], $def['variables'], TemplateSchema::autoMapping($t, $def['variables']))) {
                continue;
            }
            $score = ($t->isApproved() ? 100 : ($t->status === 'PENDING' ? 50 : 0))
                + ($t->category === ($code ? 'AUTHENTICATION' : 'UTILITY') ? 10 : 0)
                + ($t->name === ($def['recommended'] ?? null) ? 5 : 0);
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
            $currentOk = $current && ! TemplateSchema::issues($current, $def['category'], $def['variables'], $a->mapping ?? []);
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
     *
     * @return array{0: WhatsappMessage, 1: list<array<string, mixed>>}
     */
    protected function prepare(string $action, string $to, array $values, array $context, bool $countsQuota): array
    {
        $a = $this->action($action);
        $template = $a->template;
        $components = TemplateSchema::components($template, $a->mapping ?? [], $values);
        $message = WhatsappMessage::create($this->base($action, $to, $context) + [
            'template_name' => $template->name,
            'language' => $template->language,
            'body' => TemplateSchema::render($template, $a->mapping ?? [], $values), // texto para o Chat (código e links mascarados)
            'status' => 'queued',
            'counts_quota' => $countsQuota,
        ]);

        return [$message, $components];
    }

    /** @return array<string, mixed> $to: número ou, de quem usa nome de usuário no WhatsApp, o BSUID (fica como veio) */
    protected function base(string $action, string $to, array $context): array
    {
        return [
            'action' => $action,
            'to' => MetaClient::isBsuid($to) ? $to : (Phone::normalize($to) ?? (string) preg_replace('/\D+/', '', $to)),
            'account_id' => $context['account_id'] ?? null,
            'user_id' => $context['user_id'] ?? null,
            'recipient_id' => $context['recipient_id'] ?? null,
            'envelope_id' => $context['envelope_id'] ?? null,
            'phone_number_id' => $context['phone_number_id'] ?? null,
        ];
    }

    // ---------------------------------------------------------------- relacionamento (jornadas)

    /**
     * Número de relacionamento (Superadmin › WhatsApp › Visão geral › "Usar para relacionamento"): boas-vindas,
     * jornadas e respostas dos clientes saem por ele, separados dos convites e códigos. Só vale se ainda estiver
     * entre os números da conta.
     */
    public function relationshipNumberId(): ?string
    {
        $id = (string) Setting::get('whatsapp.relationship_number_id', '');
        if ($id === '') {
            return null;
        }
        $numbers = $this->snapshot()['numbers'] ?? [];

        return ! $numbers || collect($numbers)->contains(fn ($n) => (string) ($n['id'] ?? '') === $id) ? $id : null;
    }

    public function setRelationshipNumber(?string $id): void
    {
        Setting::put('whatsapp.relationship_number_id', (string) $id);
    }

    /** @return array<string, mixed>|null o número de relacionamento como está no retrato da conta */
    public function relationshipNumber(): ?array
    {
        $id = $this->relationshipNumberId();

        return $id ? collect($this->snapshot()['numbers'] ?? [])->first(fn ($n) => (string) ($n['id'] ?? '') === $id) : null;
    }

    /**
     * Limite do portfólio (pessoas por 24 h fora da janela de atendimento), lido do retrato: o maior entre a conta e
     * os números. Null: desconhecido. PHP_INT_MAX: ilimitado.
     */
    public function portfolioLimit(): ?int
    {
        $s = $this->snapshot();
        $tiers = [$s['waba']['whatsapp_business_manager_messaging_limit'] ?? null];
        foreach ($s['numbers'] ?? [] as $n) {
            $tiers[] = $n['whatsapp_business_manager_messaging_limit'] ?? $n['messaging_limit_tier'] ?? null;
        }
        $max = null;
        foreach ($tiers as $tier) {
            $v = self::tierValue(is_string($tier) ? $tier : null);
            if ($v !== null) {
                $max = max($max ?? 0, $v);
            }
        }

        return $max;
    }

    public static function tierValue(?string $tier): ?int
    {
        return match (strtoupper((string) $tier)) {
            'TIER_50' => 50,
            'TIER_250' => 250,
            'TIER_1K' => 1000,
            'TIER_2K' => 2000,
            'TIER_10K' => 10000,
            'TIER_100K' => 100000,
            'TIER_UNLIMITED' => PHP_INT_MAX,
            default => null,
        };
    }

    /**
     * Resposta em texto livre (dentro da janela de atendimento), pelo número que recebeu a mensagem. Fica no histórico
     * como "Resposta automática" ou, no Chat, como resposta da equipe (chat_reply, com quem escreveu em sender_id). As
     * antigas do assistente de IA ficaram como chat_ai. Nunca lança: devolve null quando não saiu (o erro da Meta fica no registro).
     *
     * @param  array{account_id?: int|null, user_id?: int|null, sender_id?: int|null}  $context
     */
    public function sendText(string $to, string $body, ?string $phoneNumberId = null, array $context = [], string $action = 'relationship_reply'): ?WhatsappMessage
    {
        if (! $this->configured()) {
            return null;
        }
        $message = WhatsappMessage::create($this->base($action, $to, $context + ['phone_number_id' => $phoneNumberId]) + ['status' => 'queued', 'counts_quota' => false, 'body' => mb_substr($body, 0, 4096), 'sender_id' => $context['sender_id'] ?? null]);
        try {
            $res = $this->client()->sendText($message->to, $body, $phoneNumberId, str_contains($body, 'https://'));
            $message->update(['status' => 'accepted', 'wamid' => $res['messages'][0]['id'] ?? null, 'wa_id' => $res['contacts'][0]['wa_id'] ?? $res['contacts'][0]['user_id'] ?? null]);

            return $message;
        } catch (MetaApiException $e) {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error_code' => $e->metaCode ? (string) $e->metaCode : null, 'error' => $e->getMessage()]);
            Log::warning('Falha na resposta automática do WhatsApp', ['message_id' => $message->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Arquivo da equipe no Chat (imagem, vídeo, áudio ou documento, só dentro da janela de atendimento): guarda a cópia
     * cifrada para a conversa, envia o arquivo para a Meta e a mensagem com o id dele. Nunca lança: o registro volta
     * "failed", com o erro da Meta, quando não saiu.
     *
     * @param  array{type: string, mime: string, name: string, size: int}  $media
     * @param  array{account_id?: int|null, user_id?: int|null, sender_id?: int|null}  $context
     */
    public function sendMedia(string $to, array $media, string $contents, ?string $caption = null, ?string $phoneNumberId = null, array $context = [], string $action = 'chat_reply'): WhatsappMessage
    {
        $message = WhatsappMessage::create($this->base($action, $to, $context + ['phone_number_id' => $phoneNumberId]) + ['status' => 'queued', 'counts_quota' => false, 'body' => $caption, 'media' => $media, 'sender_id' => $context['sender_id'] ?? null]);
        try {
            $path = 'whatsapp/chat/'.($message->conversation_id ?: 'sem-conversa').'/out-'.$message->id;
            app(DocumentStorage::class)->put($path, Crypt::encryptString($contents));
            $media['path'] = $path;
        } catch (\Throwable $e) {
            Log::warning('Falha ao guardar a cópia do arquivo do Chat', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }
        try {
            $client = $this->client();
            $media['id'] = $client->uploadMedia($contents, $media['mime'], $media['name'], $phoneNumberId);
            $res = $client->sendMedia($message->to, $media['type'], $media['id'], $caption, $media['name'], $phoneNumberId);
            $message->update(['status' => 'accepted', 'media' => $media, 'phone_number_id' => $phoneNumberId ?: $client->phoneNumberId(), 'wamid' => $res['messages'][0]['id'] ?? null, 'wa_id' => $res['contacts'][0]['wa_id'] ?? $res['contacts'][0]['user_id'] ?? null]);
        } catch (MetaApiException $e) {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'media' => $media, 'error_code' => $e->metaCode ? (string) $e->metaCode : null, 'error' => $e->getMessage()]);
            Log::warning('Falha no envio de arquivo pelo WhatsApp', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }

        return $message;
    }

    /**
     * Modelo aprovado escolhido no Chat (fora das ações): os valores vêm digitados pela equipe, um por parâmetro do
     * modelo (body.1, header.1, button.0; a imagem do cabeçalho é a do modelo). Envia na hora e devolve o registro e o
     * erro da Meta (null quando aceito). Não conta na cota de nenhuma conta.
     *
     * @param  array<string, string>  $values
     * @param  array{account_id?: int|null, user_id?: int|null, sender_id?: int|null, phone_number_id?: string|null}  $context
     * @return array{0: WhatsappMessage, 1: MetaApiException|null}
     */
    public function sendTemplateNow(WhatsappTemplate $t, string $to, array $values, array $context = [], string $action = 'chat_template'): array
    {
        $mapping = collect(TemplateSchema::parameters($t))->mapWithKeys(fn ($p) => [$p['key'] => $p['key']])->all();
        $message = WhatsappMessage::create($this->base($action, $to, $context) + [
            'template_name' => $t->name,
            'language' => $t->language,
            'body' => TemplateSchema::render($t, $mapping, $values),
            'status' => 'queued',
            'counts_quota' => false,
            'sender_id' => $context['sender_id'] ?? null,
        ]);

        return [$message, $this->deliver($message, TemplateSchema::components($t, $mapping, $values))];
    }

    /**
     * Cria o modelo a partir do formulário (editor ou recomendado): com imagem no cabeçalho, envia antes a amostra
     * para a Meta (header_handle).
     *
     * @param  array<string, mixed>  $data  validado por TemplateBuilder::rules()
     */
    public function createFromForm(array $data, ?User $by = null): WhatsappTemplate
    {
        if (($image = trim((string) ($data['header_image'] ?? ''))) !== '' && empty($data['header_handle'])) {
            $data['header_handle'] = $this->headerHandle($image);
        }
        $built = TemplateBuilder::build($data);

        return $this->createTemplate($built['payload'], $by, $built['variables']);
    }

    /** Envia a imagem de cabeçalho (public/whatsapp/{nome}.png) como amostra e devolve o header_handle. */
    public function headerHandle(string $image): string
    {
        $path = WhatsAppActions::headerImagePath($image);
        if (! is_file($path)) {
            throw new MetaApiException('Imagem do cabeçalho não encontrada: public/whatsapp/'.basename($image).'.png.');
        }

        return $this->client()->uploadSample((string) file_get_contents($path), basename($path), 'image/png');
    }

    /**
     * Chama a Cloud API e grava o resultado no registro; devolve o erro da Meta (ou null quando aceita).
     * Erro transitório (limites, rede) relança para a fila tentar de novo quando $retry for verdadeiro.
     *
     * @param  list<array<string, mixed>>  $components
     */
    public function deliver(WhatsappMessage $message, array $components, bool $retry = false): ?MetaApiException
    {
        try {
            // Marketing vai pela Marketing Messages API; o número é o gravado na mensagem (relacionamento) ou o da integração.
            $category = WhatsappTemplate::where('name', (string) $message->template_name)->where('language', (string) $message->language)->value('category');
            if ($category === 'AUTHENTICATION' && MetaClient::isBsuid($message->to)) {
                // A Meta recusa (131062): códigos só vão para número de celular.
                throw new MetaApiException('Modelo de autenticação só vai para número de celular: esta pessoa usa nome de usuário no WhatsApp e não informou o número.', 131062);
            }
            $client = $this->client();
            $res = $client->sendTemplate($message->to, (string) $message->template_name, (string) $message->language, $components, 'odsign:'.$message->id, $message->phone_number_id, $category === 'MARKETING');
            $held = in_array($res['messages'][0]['message_status'] ?? null, ['held_for_quality_assessment', 'paused'], true);
            $message->update([
                'phone_number_id' => $message->phone_number_id ?: $client->phoneNumberId(),
                'status' => 'accepted',
                'wamid' => $res['messages'][0]['id'] ?? null,
                // Quem adotou nome de usuário pode vir só com o BSUID (user_id) em vez do wa_id.
                'wa_id' => $res['contacts'][0]['wa_id'] ?? $res['contacts'][0]['user_id'] ?? null,
                'error_code' => null,
                // Ritmo de envio do portfólio em avaliação: a Meta segura a mensagem e pode descartá-la (135000).
                'error' => $held ? 'Retida pela Meta para avaliação de qualidade: pode atrasar ou não ser entregue.' : null,
            ]);

            return null;
        } catch (MetaApiException $e) {
            if ($retry && $e->transient()) {
                $message->update(['error_code' => $e->metaCode ? (string) $e->metaCode : null, 'error' => $e->getMessage()]);

                throw $e;
            }
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error_code' => $e->metaCode ? (string) $e->metaCode : null, 'error' => $e->getMessage()]);
            Log::warning('Falha no envio pelo WhatsApp', ['message_id' => $message->id, 'action' => $message->action, 'error' => $e->getMessage()]);

            return $e;
        }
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
                app(PlatformAlerts::class)->whatsappQuality($id, (string) (($n['display_phone_number'] ?? '') ?: $id), $before, $now, $id === $sender, $id === $this->relationshipNumberId());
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
        $remote = ($client ?? $this->client())->templates();
        $seen = [];
        foreach ($remote as $t) {
            $row = $this->upsertTemplate($t);
            $seen[] = $row->id;
        }
        WhatsappTemplate::whereNotIn('id', $seen ?: [0])->where('status', '!=', 'DELETED')->update(['status' => 'DELETED', 'synced_at' => now()]);
        Setting::put('whatsapp.templates_synced_at', now()->toIso8601String());

        return count($remote);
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
        $row->save();

        return $row;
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
        $this->forget();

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
                    'messages' => $this->messagesChange($value),
                    'user_preferences' => $this->inbound()->preferences($value),
                    'message_template_status_update' => $this->templateStatus($value),
                    'message_template_quality_update' => $this->templateChange($value, ['quality' => strtoupper((string) ($value['new_quality_score'] ?? 'UNKNOWN'))]),
                    'template_category_update' => $this->categoryChange($value),
                    'phone_number_quality_update', 'phone_number_name_update', 'account_update', 'account_review_update', 'business_capability_update' => $this->snapshotChanged($change['field'], $value),
                    default => null,
                };
            }
        }
    }

    /** Campo "messages": situação das mensagens enviadas e mensagens recebidas (botões, texto, SAIR). */
    protected function messagesChange(array $value): void
    {
        $this->statuses(is_array($value['statuses'] ?? null) ? $value['statuses'] : []);
        if (is_array($value['messages'] ?? null) && $value['messages']) {
            $this->inbound()->receive($value);
        }
    }

    protected function inbound(): WhatsAppInbound
    {
        return app(WhatsAppInbound::class);
    }

    /** @param  list<array<string, mixed>>  $statuses */
    protected function statuses(array $statuses): void
    {
        foreach ($statuses as $s) {
            $message = is_array($s) && isset($s['id']) && is_string($s['id']) ? WhatsappMessage::where('wamid', $s['id'])->first() : null;
            if (! $message) {
                continue;
            }
            $status = is_string($s['status'] ?? null) ? $s['status'] : '';
            $at = isset($s['timestamp']) && is_scalar($s['timestamp']) ? Carbon::createFromTimestamp((int) $s['timestamp']) : now();
            $data = [];
            // Quem recebeu, pelo BSUID (recipient_user_id, desde abril de 2026; o número, recipient_id, só quando a Meta
            // pode mostrar): o BSUID fica na mensagem (wa_id) e na conversa.
            $bsuid = is_string($s['recipient_user_id'] ?? null) && MetaClient::isBsuid($s['recipient_user_id']) ? $s['recipient_user_id'] : null;
            if ($bsuid && $message->wa_id !== $bsuid) {
                $data['wa_id'] = $bsuid;
            }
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
            }
            if ($bsuid) {
                app(WhatsAppChat::class)->learn($message, is_string($s['recipient_id'] ?? null) ? (string) preg_replace('/\D+/', '', $s['recipient_id']) : null, $bsuid);
            }
            if (($data['status'] ?? null) === 'failed') {
                // 131050 (a pessoa parou as ofertas no WhatsApp) tira o número do marketing; etapa de jornada com 131049
                // tenta de novo em 24 h.
                try {
                    app(JourneyService::class)->deliveryFailed($message);
                } catch (\Throwable $e) {
                    Log::warning('Falha ao tratar a entrega da jornada', ['message_id' => $message->id, 'error' => $e->getMessage()]);
                }
            }
        }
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
     * a mudança feita traz previous_category e new_category.
     */
    protected function categoryChange(array $value): void
    {
        $t = $this->findTemplate($value);
        if (! $t) {
            return;
        }
        if (! empty($value['correct_category'])) {
            $when = isset($value['category_update_timestamp']) ? ' em '.Dates::dateTime(Carbon::createFromTimestamp((int) $value['category_update_timestamp'])) : '';
            $t->update(['status_detail' => 'A Meta vai reclassificar este modelo para '.(WhatsappTemplate::CATEGORY_LABELS[strtoupper((string) $value['correct_category'])] ?? $value['correct_category']).$when.'.']);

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
