<?php

namespace App\Services;

use App\Jobs\SendEnvelopeBatch;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\EnvelopeBatchRow;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\WhatsAppService;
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

    /** A prévia conferida fica guardada até a confirmação. */
    public const PREVIEW_TTL_MINUTES = 30;

    public function __construct(protected EnvelopeService $envelopes) {}

    /**
     * Funções do modelo, na ordem do envelope: o nome da coluna, o tipo, se é fixa (já tem nome e e-mail ou celular no
     * modelo) e a forma de envio e de autenticação de cada uma.
     *
     * @return list<array{index: int, label: string, type: string, fixed: bool, name: ?string, email: ?string, phone: ?string, channel: string, auth_method: ?string}>
     */
    public function roles(Envelope $template): array
    {
        $template->loadMissing('recipients');
        $seen = [];

        return $template->recipients->values()->map(function (Recipient $r, int $i) use (&$seen) {
            $label = trim((string) ($r->role_name ?: $r->name ?: 'Destinatário '.($i + 1)));
            $key = Str::lower(Str::ascii($label));
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            if ($seen[$key] > 1) {
                $label .= ' '.$seen[$key];
            }

            return [
                'index' => $i,
                'label' => $label,
                'type' => $r->type,
                'fixed' => filled($r->name) && (filled($r->email) || filled($r->phone)),
                'name' => $r->name,
                'email' => $r->email,
                'phone' => $r->phone,
                'channel' => $r->channel(),
                'auth_method' => $r->authMethod(),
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
        fputcsv($out, $this->headers($template), ';');
        rewind($out);

        return "\xEF\xBB\xBF".stream_get_contents($out);
    }

    /**
     * Lê e confere a planilha: cada linha com as pessoas de cada função e os erros. Não envia nada.
     *
     * @return array{rows: list<array<string, mixed>>, valid: int, invalid: int, warnings: list<string>, remaining: int|null}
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
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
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
        foreach ($data as $item) {
            $row = $this->row($item['line'], $item['cells'], $roles, $map, $channels);
            // Linha repetida (as mesmas pessoas nas mesmas funções e o mesmo assunto): o mesmo envelope sairia duas vezes.
            // A mesma pessoa em várias linhas é normal (a empresa ou a testemunha de todos os contratos) e não é avisada.
            $key = collect($row['people'])->map(fn ($p) => $p['index'].':'.mb_strtolower((string) ($p['email'] ?: $p['phone'] ?: $p['name'])))->implode('|').'|'.mb_strtolower((string) $row['subject']);
            if (isset($seen[$key])) {
                $row['warnings'][] = "Linha igual à linha {$seen[$key]}: o mesmo envelope sairia duas vezes.";
            }
            $seen[$key] ??= $item['line'];
            $rows[] = $row;
        }
        $valid = count(array_filter($rows, fn ($r) => ! $r['errors']));

        return ['rows' => $rows, 'valid' => $valid, 'invalid' => count($rows) - $valid, 'warnings' => $warnings, 'remaining' => $this->envelopes->remainingThisMonth($account)];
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
     * Envia o próximo bloco de linhas do lote (fila). Cada linha vira um envelope a partir do modelo, com as pessoas da
     * planilha; linha que falha fica com o motivo e o rascunho é descartado. Devolve true quando ainda falta enviar.
     */
    public function process(int $batchId, int $limit = self::CHUNK): bool
    {
        $batch = EnvelopeBatch::withoutGlobalScopes()->find($batchId);
        if (! $batch || ! $batch->isRunning()) {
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
        // Os envelopes saem em nome de quem iniciou o envio (trilha, avisos e regras do plano dele). Quem estava antes volta
        // no fim (com a fila síncrona, o job roda dentro da requisição de quem enviou).
        $previousUser = Auth::user();
        $previousTenant = Tenant::id();
        Tenant::set($batch->account_id);
        Auth::setUser($user);
        try {
            if ($batch->status === 'pending') {
                $batch->update(['status' => 'processing', 'started_at' => now()]);
            }
            $rows = $batch->rows()->where('status', 'pending')->orderBy('line')->limit($limit)->get();
            foreach ($rows as $row) {
                if (EnvelopeBatch::withoutGlobalScopes()->whereKey($batch->id)->value('status') === 'canceled') {
                    return false;
                }
                if ($this->envelopes->remainingThisMonth($batch->account) === 0) {
                    $this->failRemaining($batch, 'O limite de envelopes do mês do plano foi atingido.');

                    return false;
                }
                $this->sendRow($batch, $row, $template, $user);
            }
            $more = $batch->rows()->where('status', 'pending')->exists();
            if (! $more) {
                $this->finish($batch->fresh());
            }

            return $more;
        } finally {
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
            Tenant::set($previousTenant);
        }
    }

    protected function sendRow(EnvelopeBatch $batch, EnvelopeBatchRow $row, Envelope $template, User $user): void
    {
        $envelope = null;
        try {
            $envelope = $this->envelopes->duplicate($template, $user, fromTemplate: true);
            $subject = Str::limit(trim((string) ($row->data['subject'] ?? '')) ?: ($template->subject ?: (string) $template->template_name), 100, '');
            $envelope->forceFill(['batch_id' => $batch->id, 'subject' => $subject] + (filled($row->data['message'] ?? null) ? ['message' => Str::limit((string) $row->data['message'], 10000, '')] : []))->save();
            $people = collect($row->data['people'] ?? [])->keyBy('index');
            // "Adicionar as pessoas aos contatos" do lote vale para cada destinatário (a opção gravada no modelo, nula ou
            // vinda de uma cópia, não decide: sem isso, ContactBook::remember não cadastrava ninguém).
            $save = (bool) ($batch->options['save_contacts'] ?? true);
            $items = $envelope->recipients()->get()->values()->map(function (Recipient $r, int $i) use ($people, $save) {
                $p = $people->get($i);

                return [
                    'id' => $r->id,
                    'type' => $r->type,
                    'name' => $p['name'] ?? $r->name,
                    'email' => ($p['channel'] ?? $r->channel()) === 'email' ? ($p['email'] ?? $r->email) : null,
                    // O celular é o da linha, também quando ela não tem (a função fixa com outro e-mail na planilha não
                    // leva o celular da pessoa do modelo); só sem a função na linha vale o do modelo.
                    'phone' => is_array($p) && array_key_exists('phone', $p) ? $p['phone'] : $r->phone,
                    'channel' => $p['channel'] ?? $r->channel(),
                    'role_name' => $r->role_name,
                    'routing_order' => $r->routing_order,
                    'save_contact' => $save,
                ];
            })->all();
            $this->envelopes->syncRecipients($envelope, $items, (bool) $envelope->signing_order_enabled);
            $this->envelopes->send($envelope->fresh());
            if ($save) {
                app(ContactBook::class)->remember($envelope->fresh(), $user);
            }
            $row->update(['status' => 'sent', 'envelope_id' => $envelope->id, 'error' => null]);
            $batch->increment('sent');
        } catch (\Throwable $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->unique()->implode(' ') : 'Não foi possível enviar este envelope. Tente de novo mais tarde.';
            if (! $e instanceof ValidationException) {
                Log::warning('Envio em massa: linha não enviada', ['batch' => $batch->id, 'line' => $row->line, 'error' => $e->getMessage()]);
            }
            // Já enviado (a falha veio depois, na agenda de contatos ou num aviso): conta como enviado.
            if ($envelope && $envelope->fresh()?->sent_at) {
                $row->update(['status' => 'sent', 'envelope_id' => $envelope->id, 'error' => null]);
                $batch->increment('sent');

                return;
            }
            if ($envelope) {
                $this->envelopes->discardDraft($envelope);
            }
            $row->update(['status' => 'failed', 'error' => Str::limit($message, 500, '')]);
            $batch->increment('failed');
        }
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
        $count = $batch->rows()->where('status', 'pending')->update(['status' => 'failed', 'error' => $reason]);
        if ($count) {
            $batch->increment('failed', $count);
        }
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
     * @param  array{email: bool, whatsapp: bool, sms: bool}  $channels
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
            }
            if ($emailCell !== '' && ! filter_var($emailCell, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "{$who}: e-mail inválido ({$emailCell}).";
                $email = '';
            }
            if ($phoneCell !== '' && ! $phone) {
                $errors[] = "{$who}: celular inválido ({$phoneCell}). Use o DDD, como (11) 91234-5678.";
            }
            $validEmail = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL);
            // Forma de envio: a do modelo quando a linha tem o contato dela; senão, a outra que estiver disponível.
            $channel = match (true) {
                $role['channel'] === 'email' && $validEmail => 'email',
                $role['channel'] !== 'email' && $phone && $channels[$role['channel']] => $role['channel'],
                (bool) $validEmail => 'email',
                $phone && $channels['whatsapp'] => 'whatsapp',
                $phone && $channels['sms'] => 'sms',
                default => null,
            };
            if (! $channel && ($validEmail || $phone || $emailCell !== '' || $phoneCell !== '' || $name !== '')) {
                $errors[] = $phone ? "{$who}: informe o e-mail (o envio por WhatsApp e SMS não está disponível no seu plano)." : "{$who}: informe o e-mail ou o celular.";
            } elseif (! $channel) {
                $errors[] = "{$who}: informe o nome e o e-mail ou o celular.";
            }
            if ($role['auth_method'] === 'email' && $channel && $channel !== 'email') {
                $errors[] = "{$who}: o token por e-mail do modelo exige o e-mail.";
            }
            if (in_array($role['auth_method'], ['sms', 'whatsapp'], true) && ! $phone) {
                $errors[] = "{$who}: informe o celular, que recebe o token ".($role['auth_method'] === 'sms' ? 'por SMS' : 'pelo WhatsApp').'.';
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

    /** @return array{email: bool, whatsapp: bool, sms: bool} formas de envio do convite disponíveis para a conta */
    protected function channels(?Account $account): array
    {
        $wa = app(WhatsAppService::class)->senderOptions($account);
        $sms = app(SmsService::class)->senderOptions($account);

        return ['email' => true, 'whatsapp' => $wa['available'] && $wa['invite'], 'sms' => $sms['available'] && $sms['invite']];
    }
}
