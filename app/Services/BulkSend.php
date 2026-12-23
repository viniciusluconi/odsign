<?php

namespace App\Services;

use App\Jobs\SendEnvelopeBatch;
use App\Jobs\SendWhatsAppQrMessage;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\EnvelopeBatchRow;
use App\Models\Recipient;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Csv;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\Tenant;
use App\Support\Text;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Envio em massa por planilha (Modelos › Enviar em massa), como o Bulk Send da Docusign e o envio em lote da ZapSign e
 * da D4Sign: um envelope por linha a partir de um modelo. A planilha de exemplo sai das funções do modelo ("Cliente -
 * Nome", "Cliente - E-mail", "Cliente - Celular"); quem já está preenchido no modelo (a empresa, por exemplo) é fixo e a
 * célula vazia mantém o do modelo. Cada linha é conferida antes do envio; só as válidas entram no lote, que a fila envia
 * em blocos (SendEnvelopeBatch). Cada envelope conta no limite do plano.
 */
class BulkSend
{
    /** Tamanho máximo da planilha. */
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Linhas enviadas por vez na fila. */
    public const CHUNK = 15;

    /** Tempo de um bloco: passado ele, as linhas que faltam vão no próximo (o job tem 120 s, e a fila é uma só). */
    public const BLOCK_SECONDS = 60;

    public const TEMPLATE_CHANGED = 'O modelo mudou depois da conferência. Envie a planilha de novo.';

    /** A prévia conferida fica guardada até a confirmação. */
    public const PREVIEW_TTL_MINUTES = 30;

    public function __construct(protected EnvelopeService $envelopes) {}

    /**
     * Funções do modelo, na ordem do envelope: o nome da coluna, o tipo, se é fixa (já tem nome e e-mail ou celular no
     * modelo) e a forma de envio e de autenticação de cada uma.
     *
     * @return list<array{index: int, label: string, type: string, fixed: bool, name: ?string, email: ?string, phone: ?string, channel: string, auth_methods: list<string>}>
     */
    public function roles(Envelope $template): array
    {
        $template->loadMissing('recipients');
        $seen = [];

        return $template->recipients->values()->map(function (Recipient $r, int $i) use (&$seen) {
            $base = $label = trim((string) ($r->role_name ?: $r->name ?: 'Destinatário '.($i + 1)));
            for ($n = 2; isset($seen[self::norm($label)]); $n++) {
                $label = "{$base} {$n}";
            }
            $seen[self::norm($label)] = true;

            return [
                'index' => $i,
                'label' => $label,
                'type' => $r->type,
                'fixed' => filled($r->name) && (filled($r->email) || filled($r->phone)),
                'name' => $r->name,
                'email' => $r->email,
                'phone' => $r->phone,
                'channel' => $r->channel(),
                'auth_methods' => $r->authMethods(),
            ];
        })->all();
    }

    /** @return list<string> cabeçalho da planilha de exemplo */
    public function headers(Envelope $template): array
    {
        $cols = [];
        foreach ($this->roles($template) as $role) {
            array_push($cols, "{$role['label']} - Nome", "{$role['label']} - E-mail", "{$role['label']} - Celular");
        }

        return [...$cols, 'Assunto (opcional)', 'Mensagem (opcional)'];
    }

    /** Planilha de exemplo em CSV com ponto e vírgula e UTF-8 com BOM (abre direto no Excel em português). */
    public function sampleCsv(Envelope $template): string
    {
        $out = fopen('php://temp', 'w+');
        Csv::put($out, $this->headers($template));
        rewind($out);

        return Csv::BOM.stream_get_contents($out);
    }

    /**
     * Lê e confere a planilha: cada linha com as pessoas de cada função e os erros. Não envia nada.
     *
     * @return array{rows: list<array<string, mixed>>, valid: int, invalid: int, flagged: int, warnings: list<string>, remaining: int|null} flagged: linhas com aviso
     *
     * @throws ValidationException planilha ilegível ou sem as colunas
     */
    public function parse(Envelope $template, string $content, ?Account $account): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'A planilha passa de 2 MB.']);
        }
        // Sem documento, todas as linhas falhariam no envio (a tela já avisa e trava a escolha da planilha).
        if (! $template->documents()->exists()) {
            throw ValidationException::withMessages(['file' => 'Este modelo não tem documento. Edite o modelo e adicione o documento antes de enviar em massa.']);
        }
        $content = self::readable($content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            // CSV salvo pelo Excel em português (Windows-1252).
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = self::csv((string) Text::nfc($content));
        $header = array_shift($lines);
        if (! $header || count(array_filter($header, fn ($c) => trim((string) $c) !== '')) === 0) {
            throw ValidationException::withMessages(['file' => 'A planilha está vazia. Baixe a planilha de exemplo e preencha uma linha por envelope.']);
        }
        $roles = $this->roles($template);
        // O que impede o envio com qualquer linha (forma de autenticação indisponível, por exemplo) é do modelo: um aviso só.
        if ($problems = $this->sendProblems($template, array_map(fn ($r) => ['channel' => in_array('whatsapp_sign', $r['auth_methods'], true) ? 'whatsapp' : 'email'], $roles), 'Assunto')) {
            throw ValidationException::withMessages(['file' => implode(' ', $problems).' Edite o modelo e envie a planilha de novo.']);
        }
        [$map, $warnings] = $this->mapHeader($header, $roles);
        foreach ($roles as $role) {
            if (! $role['fixed'] && ! isset($map['roles'][$role['index']])) {
                throw ValidationException::withMessages(['file' => "A planilha não tem as colunas de {$role['label']} (Nome e E-mail ou Celular). Baixe a planilha de exemplo deste modelo."]);
            }
        }
        $data = [];
        foreach ($lines as $i => $cells) {
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue; // linha em branco
            }
            $data[] = ['line' => $i + 2, 'cells' => $cells];
        }
        if (! $data) {
            throw ValidationException::withMessages(['file' => 'A planilha não tem nenhuma linha preenchida abaixo do cabeçalho.']);
        }
        if (count($data) > EnvelopeBatch::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'A planilha tem mais de '.EnvelopeBatch::MAX_ROWS.' linhas preenchidas; o limite é de '.EnvelopeBatch::MAX_ROWS.' por envio. Divida em mais de um envio.']);
        }
        $channels = $this->channels($account);
        $rows = [];
        $seen = [];
        $checked = [];
        foreach ($data as $item) {
            $row = $this->row($item['line'], $item['cells'], $roles, $map, $channels);
            if (! $row['errors']) {
                // As regras do envio, uma vez para cada combinação de formas de envio e contatos.
                $key = json_encode([filled($row['subject']), array_map(fn ($p) => [$p['channel'], filled($p['phone'])], $row['people'])]);
                $row['errors'] = $checked[$key] ??= $this->sendProblems($template, $row['people'], $row['subject']);
            }
            // Linha repetida (as mesmas pessoas nas mesmas funções e o mesmo assunto): o mesmo envelope sairia duas vezes.
            // A mesma pessoa em várias linhas é normal (a empresa ou a testemunha de todos os contratos) e não é avisada.
            $key = collect($row['people'])->map(fn ($p) => $p['index'].':'.mb_strtolower((string) ($p['email'] ?: $p['phone'] ?: $p['name'])))->implode('|').'|'.mb_strtolower((string) $row['subject']);
            if (isset($seen[$key])) {
                $row['warnings'][] = "Linha igual à linha {$seen[$key]}: o mesmo envelope sairia duas vezes.";
            }
            $seen[$key] ??= $item['line'];
            $rows[] = $row;
        }
        $rows = $this->withinQuota($template, $rows, $channels);
        if ($slow = $this->whatsappPace($template, $rows)) {
            $warnings[] = $slow;
        }
        $valid = count(array_filter($rows, fn ($r) => ! $r['errors']));

        return ['rows' => $rows, 'valid' => $valid, 'invalid' => count($rows) - $valid, 'flagged' => count(array_filter($rows, fn ($r) => $r['warnings'])), 'warnings' => $warnings, 'remaining' => $this->envelopes->remainingThisMonth($account)];
    }

    /**
     * O que o envio recusaria para estas pessoas (EnvelopeService::sendErrors), sem criar nada, com o nome da função no lugar
     * do nome de cada uma.
     *
     * @param  list<array{channel: string, phone?: string|null}>  $people  na ordem das funções; sem `phone`, com um celular
     * @return list<string>
     */
    protected function sendProblems(Envelope $template, array $people, ?string $subject): array
    {
        $template->loadMissing(['documents', 'recipients.fields']);
        $labels = array_column($this->roles($template), 'label');
        $envelope = clone $template;
        $envelope->subject = $subject ?: ($template->subject ?: (string) $template->template_name);
        $envelope->setRelation('recipients', $template->recipients->values()->map(function (Recipient $r, int $i) use ($people, $labels) {
            $copy = clone $r;
            $phone = array_key_exists('phone', $people[$i]) ? $people[$i]['phone'] : '5511999999999';

            return $copy->forceFill(['name' => $labels[$i], 'email' => $people[$i]['channel'] === 'email' ? 'pessoa@exemplo.com' : null, 'phone' => $phone, 'channel' => $people[$i]['channel'], 'whatsapp_auth' => false, 'sms_auth' => false]);
        }));

        return $this->envelopes->sendErrorsOf($envelope);
    }

    /**
     * Cotas de WhatsApp e de SMS do mês: cada linha leva os convites e os códigos dela, na ordem da planilha, e a que não cabe já
     * fica com o erro na conferência, sem gastar o saldo das seguintes.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array{remaining: array{whatsapp: int|null, sms: int|null}}  $channels
     * @return list<array<string, mixed>>
     */
    protected function withinQuota(Envelope $template, array $rows, array $channels): array
    {
        $codes = collect(['whatsapp', 'sms'])->mapWithKeys(fn ($channel) => [$channel => $template->recipients->sum(fn (Recipient $r) => $r->codesBy($channel))])->all();
        $left = array_filter($channels['remaining'], fn ($n) => $n !== null);
        foreach ($rows as $i => $row) {
            $needed = $row['errors'] ? [] : array_count_values(array_column($row['people'], 'channel'));
            foreach ($row['errors'] ? [] : $codes as $channel => $n) {
                $needed[$channel] = ($needed[$channel] ?? 0) + $n;
            }
            foreach ($left as $channel => $n) {
                if (($needed[$channel] ?? 0) > $n) {
                    $what = $channel === 'sms' ? 'SMS' : 'mensagens por WhatsApp';
                    $rows[$i]['errors'][] = "O limite mensal de {$what} do seu plano não comporta os convites desta linha. Use o e-mail ou envie menos linhas.";
                }
            }
            foreach ($rows[$i]['errors'] ? [] : $left as $channel => $n) {
                $left[$channel] = $n - ($needed[$channel] ?? 0);
            }
        }

        return $rows;
    }

    /**
     * WhatsApp por QR Code: o que a planilha manda por ele vai aos poucos, na fila do envio em massa (QrSender::bulkWait). Antes de
     * confirmar, quem envia lê quantos convites são e quanto demoram.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    protected function whatsappPace(Envelope $template, array $rows): ?string
    {
        if (! app(WhatsAppService::class)->qrMode()) {
            return null;
        }
        // Só quem é chamado agora: com ordem de assinatura, os outros recebem quando chegar a vez deles.
        $asked = $template->recipients->values()->filter(fn (Recipient $r) => $r->needsAction());
        $now = $asked->where('routing_order', $asked->min('routing_order'))->keys()->all();
        $n = collect($rows)->reject(fn ($r) => $r['errors'])->flatMap(fn ($r) => $r['people'])->filter(fn ($p) => $p['channel'] === 'whatsapp' && in_array($p['index'], $now, true))->count();
        if (! $n) {
            return null;
        }
        $sender = app(QrSender::class);

        return ($n === 1 ? '1 convite vai pelo WhatsApp' : "{$n} convites vão pelo WhatsApp").', aos poucos: '.self::pace($sender).' Devem sair em '.$sender->bulkEstimate($n).'. Quem tem e-mail na planilha recebe por e-mail.';
    }

    protected static function pace(QrSender $sender): string
    {
        $limits = $sender->bulkLimits();

        return "até {$limits['hour']} por hora e {$limits['day']} por dia. O que passar disso sai no dia seguinte.";
    }

    /** O que a tela do lote diz enquanto houver convite dele na fila do WhatsApp por QR Code (null: nenhum). */
    public function whatsappWaiting(EnvelopeBatch $batch): ?string
    {
        $n = WhatsappMessage::where('bulk', true)->where('status', 'queued')->where('action', 'signing_invite')
            ->where('created_at', '>=', now()->subHours(SendWhatsAppQrMessage::BULK_WAIT_HOURS))
            ->whereIn('envelope_id', $batch->envelopes()->whereIn('status', Envelope::IN_PROGRESS)->select('id'))->count();

        return $n ? ($n === 1 ? 'Falta sair 1 convite' : "Faltam sair {$n} convites").' pelo WhatsApp. Eles vão aos poucos: '.self::pace(app(QrSender::class)).' Não precisa enviar de novo.' : null;
    }

    /** Guarda a prévia conferida até a confirmação (o envio não lê a planilha de novo). */
    public function remember(Envelope $template, User $user, array $preview): string
    {
        $token = Str::random(32);
        Cache::put("bulk-send:{$token}", ['template_id' => $template->id, 'user_id' => $user->id, 'rows' => array_values(array_filter($preview['rows'], fn ($r) => ! $r['errors']))], now()->addMinutes(self::PREVIEW_TTL_MINUTES));

        return $token;
    }

    /**
     * Cria o lote com as linhas válidas da prévia e põe na fila.
     *
     * @param  array{save_contacts?: bool}  $options
     *
     * @throws ValidationException prévia vencida ou sem saldo de envelopes
     */
    public function create(Envelope $template, User $user, string $token, array $options = []): EnvelopeBatch
    {
        // Uma confirmação por conferência: dois pedidos ao mesmo tempo com o mesmo token (clique duplo, outra aba) criariam
        // dois lotes, e cada envelope sairia duas vezes.
        $claim = Cache::lock("bulk-send-claim:{$token}", 120);
        if (! $claim->get()) {
            throw ValidationException::withMessages(['token' => 'Este envio em massa já está sendo iniciado. Confira em Envios em massa.']);
        }
        try {
            return $this->createClaimed($template, $user, $token, $options);
        } finally {
            $claim->release();
        }
    }

    /** @param  array{save_contacts?: bool}  $options */
    protected function createClaimed(Envelope $template, User $user, string $token, array $options): EnvelopeBatch
    {
        $preview = Cache::get("bulk-send:{$token}");
        if (! is_array($preview) || $preview['template_id'] !== $template->id || $preview['user_id'] !== $user->id) {
            throw ValidationException::withMessages(['token' => 'A conferência da planilha expirou. Envie a planilha de novo.']);
        }
        $rows = $preview['rows'];
        if (! $rows) {
            throw ValidationException::withMessages(['token' => 'Nenhuma linha da planilha pode ser enviada. Corrija os erros e envie a planilha de novo.']);
        }
        if (! $this->sameRoles($rows[0]['people'], $this->roles($template))) {
            throw ValidationException::withMessages(['token' => self::TEMPLATE_CHANGED]);
        }
        $remaining = $this->envelopes->remainingThisMonth($user->account);
        if ($remaining !== null && count($rows) > $remaining) {
            throw ValidationException::withMessages(['token' => $remaining === 0
                ? 'O limite de envelopes do mês do seu plano já foi atingido.'
                : "Seu plano permite mais {$remaining} ".($remaining === 1 ? 'envelope' : 'envelopes').' neste mês, e a planilha tem '.count($rows).' linhas válidas. Envie menos linhas ou mude de plano.']);
        }
        $batch = DB::transaction(function () use ($template, $user, $rows, $options) {
            $batch = EnvelopeBatch::create([
                'user_id' => $user->id,
                'template_id' => $template->id,
                'name' => Str::limit(($template->template_name ?: 'Modelo').' · '.now(Dates::tz())->format('d/m/Y H:i'), 190, ''),
                'status' => 'pending',
                'total' => count($rows),
                'options' => ['save_contacts' => (bool) ($options['save_contacts'] ?? true)],
            ]);
            foreach ($rows as $r) {
                $batch->rows()->create(['line' => $r['line'], 'data' => ['people' => $r['people'], 'subject' => $r['subject'], 'message' => $r['message']]]);
            }

            return $batch;
        });
        Cache::forget("bulk-send:{$token}");
        SendEnvelopeBatch::dispatch($batch->id);

        return $batch;
    }

    /**
     * As funções do modelo ainda são as que foram conferidas? A pessoa vai para a função dela pelo nome, em qualquer ordem.
     *
     * @param  list<array<string, mixed>>  $people  as pessoas de uma linha
     * @param  list<array<string, mixed>>  $roles
     */
    protected function sameRoles(array $people, array $roles): bool
    {
        $checked = array_column($people, 'role');
        $current = array_column($roles, 'label');
        sort($checked);
        sort($current);

        return $checked === $current;
    }

    /**
     * Envia o próximo bloco de linhas do lote (fila). Cada linha vira um envelope a partir do modelo, com as pessoas da
     * planilha; linha que falha fica com o motivo e o rascunho é descartado. Devolve true quando ainda falta enviar.
     */
    public function process(int $batchId, int $limit = self::CHUNK): bool
    {
        $batch = EnvelopeBatch::withoutGlobalScopes()->find($batchId);

        return $batch && $this->asSender($batch, fn () => $this->sendBlock($batch, $limit));
    }

    /**
     * A fila desistiu do bloco, interrompido em todas as tentativas: o que falta termina com o motivo, e quem iniciou é
     * avisado (o lote não fica "Enviando" para sempre).
     */
    public function giveUp(int $batchId): void
    {
        $batch = EnvelopeBatch::withoutGlobalScopes()->find($batchId);
        if ($batch) {
            $this->asSender($batch, function () use ($batch) {
                $this->settle($batch);
                if ($batch->isRunning()) {
                    $this->failRemaining($batch, 'O envio foi interrompido antes desta linha. Envie uma planilha só com as linhas que faltaram.');
                }
            });
        }
    }

    /**
     * Roda na conta do lote e em nome de quem o iniciou (trilha, avisos e regras do plano dele). Quem estava antes volta no fim
     * (com a fila síncrona, o job roda dentro da requisição de quem enviou).
     */
    protected function asSender(EnvelopeBatch $batch, \Closure $run): mixed
    {
        $previousUser = Auth::user();
        $previousTenant = Tenant::id();
        Tenant::set($batch->account_id);
        if ($batch->user) {
            Auth::setUser($batch->user);
        }
        try {
            return $run();
        } finally {
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
            Tenant::set($previousTenant);
        }
    }

    protected function sendBlock(EnvelopeBatch $batch, int $limit): bool
    {
        $this->settle($batch);
        if (! $batch->isRunning()) {
            return false;
        }
        $user = $batch->user;
        $template = Envelope::withoutGlobalScopes()->find($batch->template_id);
        // Quem iniciou precisa seguir na conta do lote e podendo enviar: movido para outra conta, os envelopes nasceriam
        // nela (EnvelopeService::createDraft usa a conta da pessoa) com os documentos e as pessoas desta.
        if (! $user || ! $template || ! $user->isActive() || $user->account_id !== $batch->account_id || ! $user->canSend()) {
            $this->failRemaining($batch, ! $template ? 'O modelo foi excluído.' : 'Quem iniciou o envio não está mais ativo na conta ou não pode mais enviar envelopes.');

            return false;
        }
        if ($batch->status === 'pending') {
            $batch->update(['status' => 'processing', 'started_at' => now()]);
        }
        $until = now()->addSeconds(self::BLOCK_SECONDS);
        foreach ($batch->rows()->where('status', 'pending')->orderBy('line')->limit($limit)->get() as $row) {
            if (EnvelopeBatch::withoutGlobalScopes()->whereKey($batch->id)->value('status') === 'canceled') {
                return false;
            }
            if ($this->envelopes->remainingThisMonth($batch->account) === 0) {
                $this->failRemaining($batch, 'O limite de envelopes do mês do plano foi atingido.');

                return false;
            }
            $this->sendRow($batch, $row, $template, $user);
            if (now()->gte($until)) {
                break;
            }
        }
        $more = $batch->rows()->where('status', 'pending')->exists();
        if (! $more) {
            $this->finish($batch->fresh());
        }

        return $more;
    }

    /**
     * Linhas que um processo interrompido deixou com o envelope criado e sem a situação. O que já saiu conta como enviado, com
     * os convites que faltavam; o rascunho do que não saiu é apagado, e a linha sai de novo: um envelope só por linha.
     */
    protected function settle(EnvelopeBatch $batch): void
    {
        foreach ($batch->rows()->where('status', '!=', 'sent')->whereNotNull('envelope_id')->get() as $row) {
            $envelope = Envelope::withoutGlobalScopes()->find($row->envelope_id);
            if ($envelope?->sent_at) {
                $this->envelopes->activateRoutingOrder($envelope);
                $this->sent($batch, $row, $envelope);

                continue;
            }
            if ($envelope) {
                $this->envelopes->discardDraft($envelope);
            }
            $row->update(['envelope_id' => null]);
        }
    }

    protected function sendRow(EnvelopeBatch $batch, EnvelopeBatchRow $row, Envelope $template, User $user): void
    {
        $envelope = null;
        try {
            $envelope = DB::transaction(function () use ($batch, $row, $template, $user) {
                $copy = $this->envelopes->duplicate($template, $user, fromTemplate: true);
                $subject = Str::limit(trim((string) ($row->data['subject'] ?? '')) ?: ($template->subject ?: (string) $template->template_name), 100, '');
                $copy->forceFill(['batch_id' => $batch->id, 'subject' => $subject] + (filled($row->data['message'] ?? null) ? ['message' => Str::limit((string) $row->data['message'], 10000, '')] : []))->save();
                // A linha já guarda o envelope antes de ele sair: se o processo parar no meio, settle() sabe o que houve.
                $row->update(['envelope_id' => $copy->id]);

                return $copy;
            });
            $people = collect($row->data['people'] ?? [])->keyBy('role');
            $roles = $this->roles($envelope->load('recipients'));
            if (! $this->sameRoles($people->values()->all(), $roles)) {
                throw ValidationException::withMessages(['envelope' => self::TEMPLATE_CHANGED]);
            }
            // "Adicionar as pessoas aos contatos" do lote vale para cada destinatário (a opção gravada no modelo, nula ou
            // vinda de uma cópia, não decide: sem isso, ContactBook::remember não cadastrava ninguém).
            $save = $this->savesContacts($batch);
            $items = $envelope->recipients->values()->map(function (Recipient $r, int $i) use ($people, $roles, $save) {
                $p = $people->get($roles[$i]['label']);

                return [
                    'id' => $r->id,
                    'type' => $r->type,
                    'name' => $p['name'] ?? $r->name,
                    'email' => ($p['channel'] ?? $r->channel()) === 'email' ? ($p['email'] ?? $r->email) : null,
                    // O celular é o da linha, também quando ela não tem: a função fixa com outro e-mail na planilha não leva o
                    // celular da pessoa do modelo.
                    'phone' => Phone::format(array_key_exists('phone', $p) ? $p['phone'] : $r->phone),
                    'channel' => $p['channel'] ?? $r->channel(),
                    'role_name' => $r->role_name,
                    'routing_order' => $r->routing_order,
                    'save_contact' => $save,
                ];
            })->all();
            $this->envelopes->syncRecipients($envelope, $items, (bool) $envelope->signing_order_enabled);
            $this->envelopes->send($envelope->fresh());
            $this->sent($batch, $row, $envelope);
        } catch (\Throwable $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->unique()->implode(' ') : 'Não foi possível enviar este envelope. Tente de novo mais tarde.';
            if (! $e instanceof ValidationException) {
                Log::warning('Envio em massa: linha não enviada', ['batch' => $batch->id, 'line' => $row->line, 'error' => $e->getMessage()]);
            }
            // Já enviado (a falha veio depois, na agenda de contatos ou num aviso): conta como enviado.
            if ($envelope && $envelope->fresh()?->sent_at) {
                $this->mark($batch, $row, 'sent', $envelope->id);

                return;
            }
            if ($envelope) {
                $this->envelopes->discardDraft($envelope);
            }
            $this->mark($batch, $row, 'failed', error: Str::limit($message, 500, ''));
        }
    }

    protected function savesContacts(EnvelopeBatch $batch): bool
    {
        return (bool) ($batch->options['save_contacts'] ?? true);
    }

    protected function sent(EnvelopeBatch $batch, EnvelopeBatchRow $row, Envelope $envelope): void
    {
        if ($this->savesContacts($batch) && $batch->user) {
            app(ContactBook::class)->remember($envelope->fresh(), $batch->user);
        }
        $this->mark($batch, $row, 'sent', $envelope->id);
    }

    protected function mark(EnvelopeBatch $batch, EnvelopeBatchRow $row, string $status, ?string $envelopeId = null, ?string $error = null): void
    {
        $row->update(['status' => $status, 'envelope_id' => $envelopeId, 'error' => $error]);
        $this->recount($batch);
    }

    /** As contagens do lote saem das linhas, e não de somas: um processo interrompido não as deixa erradas. */
    protected function recount(EnvelopeBatch $batch): void
    {
        $rows = $batch->rows()->reorder()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $batch->update(['sent' => (int) ($rows['sent'] ?? 0), 'failed' => (int) ($rows['failed'] ?? 0)]);
    }

    /** Cancela o que ainda não saiu (os envelopes já enviados seguem; para pará-los, anule). */
    public function cancel(EnvelopeBatch $batch): int
    {
        $count = $batch->rows()->where('status', 'pending')->update(['status' => 'canceled', 'error' => 'Cancelado antes do envio.']);
        $batch->update(['status' => 'canceled', 'finished_at' => now()]);

        return $count;
    }

    protected function failRemaining(EnvelopeBatch $batch, string $reason): void
    {
        $batch->rows()->where('status', 'pending')->update(['status' => 'failed', 'error' => $reason]);
        $this->recount($batch);
        $this->finish($batch->fresh());
    }

    protected function finish(EnvelopeBatch $batch): void
    {
        if (! $batch->isRunning()) {
            return;
        }
        $batch->update(['status' => 'done', 'finished_at' => now()]);
        // Sino de quem iniciou: quantos saíram e quantos ficaram de fora.
        app(EnvelopeAlerts::class)->batchDone($batch);
    }

    /**
     * Uma linha: as pessoas de cada função (célula vazia mantém o que o modelo já tem) e a forma de envio que vale para
     * elas. Erros por função: nome, e-mail ou celular faltando ou inválido, token que exige outro contato.
     *
     * @param  list<string|null>  $cells
     * @param  list<array<string, mixed>>  $roles
     * @param  array{roles: array<int, array<string, int>>, subject: int|null, message: int|null}  $map
     * @param  array{email: bool, whatsapp: bool, sms: bool, qr: bool, remaining: array{whatsapp: int|null, sms: int|null}}  $channels
     * @return array<string, mixed>
     */
    protected function row(int $line, array $cells, array $roles, array $map, array $channels): array
    {
        $cell = fn (?int $col) => $col === null ? '' : trim((string) ($cells[$col] ?? ''));
        $people = [];
        $errors = [];
        foreach ($roles as $role) {
            $cols = $map['roles'][$role['index']] ?? [];
            $name = $cell($cols['name'] ?? null) ?: (string) $role['name'];
            $emailCell = mb_strtolower($cell($cols['email'] ?? null));
            $phoneCell = $cell($cols['phone'] ?? null);
            $typed = $emailCell !== '' || $phoneCell !== '';
            $email = $emailCell !== '' ? $emailCell : ($typed ? '' : (string) $role['email']);
            $phone = $phoneCell !== '' ? Phone::normalize($phoneCell) : ($typed ? null : $role['phone']);
            $who = $role['label'];
            if ($name === '') {
                $errors[] = "{$who}: informe o nome.";
            } elseif (mb_strlen($name) > 150) {
                $errors[] = "{$who}: o nome pode ter no máximo 150 caracteres.";
            }
            if ($emailCell !== '' && ! filter_var($emailCell, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "{$who}: e-mail inválido ({$emailCell}).";
                $email = '';
            } elseif (mb_strlen($emailCell) > 190) {
                $errors[] = "{$who}: o e-mail pode ter no máximo 190 caracteres.";
            }
            if ($phoneCell !== '' && ! $phone) {
                $errors[] = "{$who}: celular inválido ({$phoneCell}). Use o DDD, como (11) 91234-5678.";
            }
            $validEmail = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL);
            // Forma de envio: a que a autenticação do modelo exige; com o WhatsApp por QR Code, que envia pouco por dia, o e-mail de
            // quem tem (23/12/2026); senão, a do modelo, quando a linha tem o contato dela; senão, a outra que estiver disponível.
            $auth = $role['auth_methods'];
            $required = in_array('whatsapp_sign', $auth, true) ? 'whatsapp' : (in_array('email', $auth, true) ? 'email' : null);
            $can = array_filter(['email' => (bool) $validEmail, 'whatsapp' => $phone && $channels['whatsapp'], 'sms' => $phone && $channels['sms']]);
            $channel = collect([$required, $channels['qr'] && $role['channel'] === 'whatsapp' ? 'email' : null, $role['channel'], 'email', 'whatsapp', 'sms'])->first(fn (?string $c) => $c && isset($can[$c]));
            if (! $channel && ($validEmail || $phone || $emailCell !== '' || $phoneCell !== '' || $name !== '')) {
                $errors[] = $phone ? "{$who}: informe o e-mail (o envio por WhatsApp e SMS não está disponível no seu plano)." : "{$who}: informe o e-mail ou o celular.";
            } elseif (! $channel) {
                $errors[] = "{$who}: informe o nome e o e-mail ou o celular.";
            }
            if ($required && $channel && $channel !== $required) {
                $errors[] = $required === 'email' ? "{$who}: o código por e-mail do modelo exige o e-mail." : "{$who}: informe o celular: neste modelo, a assinatura é pelo WhatsApp.";
            }
            foreach (['sms' => 'por SMS', 'whatsapp' => 'pelo WhatsApp'] as $method => $via) {
                if (in_array($method, $auth, true) && ! $phone) {
                    $errors[] = "{$who}: informe o celular, que recebe o código {$via}.";
                }
            }
            $people[] = ['index' => $role['index'], 'role' => $who, 'name' => $name, 'email' => $validEmail ? $email : null, 'phone' => $phone, 'channel' => $channel ?? 'email'];
        }

        return [
            'line' => $line,
            'people' => $people,
            'subject' => Str::limit($cell($map['subject']), 100, '') ?: null,
            'message' => Str::limit($cell($map['message']), 10000, '') ?: null,
            'errors' => array_values(array_unique($errors)),
            'warnings' => [],
        ];
    }

    /**
     * Colunas reconhecidas: "Função - Nome/E-mail/Celular" (também "Função::Nome", sem acento ou em outra ordem de
     * maiúsculas) e, com uma só função a preencher, só "Nome", "E-mail" e "Celular". Mais "Assunto" e "Mensagem".
     *
     * @param  list<string|null>  $header
     * @param  list<array<string, mixed>>  $roles
     * @return array{0: array{roles: array<int, array<string, int>>, subject: int|null, message: int|null}, 1: list<string>}
     */
    protected function mapHeader(array $header, array $roles): array
    {
        $fields = ['nome' => 'name', 'name' => 'name', 'e mail' => 'email', 'email' => 'email', 'mail' => 'email',
            'celular' => 'phone', 'telefone' => 'phone', 'whatsapp' => 'phone', 'fone' => 'phone', 'cel' => 'phone', 'telefone celular' => 'phone', 'celular whatsapp' => 'phone'];
        $labels = collect($roles)->map(fn ($r) => ['index' => $r['index'], 'key' => self::norm($r['label'])])->sortByDesc(fn ($r) => strlen($r['key']))->values();
        $variable = collect($roles)->reject(fn ($r) => $r['fixed'])->values();
        $map = ['roles' => [], 'subject' => null, 'message' => null];
        $unknown = [];
        foreach ($header as $col => $raw) {
            $h = (string) preg_replace('/\s+opcional$/', '', self::norm((string) $raw));
            if ($h === '') {
                continue;
            }
            if (in_array($h, ['assunto'], true)) {
                $map['subject'] = $col;

                continue;
            }
            if (in_array($h, ['mensagem', 'mensagem do envelope'], true)) {
                $map['message'] = $col;

                continue;
            }
            $found = false;
            foreach ($labels as $l) {
                if (str_starts_with($h, $l['key'].' ') && isset($fields[$rest = trim(substr($h, strlen($l['key'])))])) {
                    $map['roles'][$l['index']][$fields[$rest]] ??= $col;
                    $found = true;
                    break;
                }
            }
            if (! $found && isset($fields[$h]) && $variable->count() === 1) {
                $map['roles'][$variable[0]['index']][$fields[$h]] ??= $col;
                $found = true;
            }
            if (! $found) {
                $unknown[] = trim((string) $raw);
            }
        }
        $warnings = $unknown ? ['Colunas ignoradas: '.implode(', ', array_slice($unknown, 0, 6)).(count($unknown) > 6 ? '…' : '').'.'] : [];

        return [$map, $warnings];
    }

    /** "Cliente - E-mail" → "cliente e mail": minúsculas, sem acentos, só letras e números separados por espaço. */
    public static function norm(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }

    /**
     * O texto da planilha como o Excel o salva em cada sistema: tira a marca de codificação (BOM) e a linha "sep=" do começo,
     * converte o Texto Unicode (UTF-16) e o CSV do Mac antigo (Mac Roman, com as linhas separadas só por CR).
     */
    protected static function readable(string $content): string
    {
        $content = match (true) {
            str_starts_with($content, "\xEF\xBB\xBF") => substr($content, 3),
            str_starts_with($content, "\xFF\xFE") => (string) mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($content, "\xFE\xFF") => (string) mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE'),
            str_contains($content, "\r") && ! str_contains($content, "\n") && ! mb_check_encoding($content, 'UTF-8') => @iconv('MACINTOSH', 'UTF-8', $content) ?: $content,
            default => $content,
        };

        return (string) preg_replace('/^sep=.?\n/i', '', str_replace(["\r\n", "\r"], "\n", $content));
    }

    /**
     * CSV com o separador da primeira linha (ponto e vírgula, vírgula ou tabulação) e campos entre aspas.
     *
     * @return list<list<string|null>>
     */
    protected static function csv(string $content): array
    {
        $first = strtok($content, "\r\n") ?: '';
        $counts = [';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $delimiter = array_key_first($counts);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $content);
        rewind($stream);
        $rows = [];
        $filled = 0;
        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if ($cells === [null]) {
                $rows[] = [];

                continue;
            }
            $rows[] = $cells;
            // Só as linhas preenchidas contam para o corte (o cabeçalho e uma a mais que o limite, que parse() recusa):
            // contar as em branco cortava, sem aviso, as linhas preenchidas depois delas.
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) > 0 && ++$filled > EnvelopeBatch::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($stream);

        return $rows;
    }

    /** @return array{email: bool, whatsapp: bool, sms: bool, qr: bool, remaining: array{whatsapp: int|null, sms: int|null}} formas de envio do convite disponíveis para a conta, se o WhatsApp é o do QR Code e o que resta da cota do mês */
    protected function channels(?Account $account): array
    {
        $wa = ($whatsapp = app(WhatsAppService::class))->senderOptions($account);
        $sms = app(SmsService::class)->senderOptions($account);

        return ['email' => true, 'whatsapp' => $wa['available'] && $wa['invite'], 'sms' => $sms['available'] && $sms['invite'], 'qr' => $whatsapp->qrMode(), 'remaining' => ['whatsapp' => $wa['remaining'], 'sms' => $sms['remaining']]];
    }
}
