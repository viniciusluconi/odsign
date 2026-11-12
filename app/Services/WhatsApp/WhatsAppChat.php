<?php

namespace App\Services\WhatsApp;

use App\Models\ActivityLog;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\Consent\MarketingConsent;
use App\Services\Storage\DocumentStorage;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Chat do WhatsApp (Superadmin › WhatsApp › Chat): uma conversa por número, com tudo o que a plataforma enviou
 * (convites, códigos, lembretes, jornadas, respostas) e recebeu, quem atende (IA ou equipe) e os registros de cada
 * troca de atendimento no log de atividades (ActivityLog, alvo WhatsappConversation).
 *
 * - Assumir: a equipe atende e nada automático sai; devolver: a IA (ou as respostas automáticas) volta a atender.
 *   A equipe que ficou HUMAN_IDLE_HOURS sem responder devolve sozinha quando a pessoa escreve de novo. A IA nunca
 *   passa a conversa para a equipe: ela resolve o atendimento do começo ao fim.
 * - Atendimento: abre quando a pessoa escreve, termina encerrado (pela nota de 1 a 5 ou sem resposta, ver
 *   SupportAssistant::followUps) e reabre se ela escrever de novo. Notas, encerramentos e reaberturas ficam no log de
 *   atividades e alimentam os números do Chat (stats).
 * - Mensagem livre (texto, emoji e arquivo) só dentro da janela de 24 h da Meta, pelo número que recebeu a última
 *   mensagem; fora dela, ou para começar uma conversa com um número ou contato, a equipe envia um modelo aprovado.
 * - Contatos: o nome completo do cadastro com o mesmo número (usuário, cadastro público, signatário) ou o salvo pela
 *   equipe; a agenda da "Nova conversa" (contacts) lê os cadastros na hora, sem cópia dos dados.
 * - Arquivos: a cópia cifrada de cada arquivo enviado ou recebido fica no disco de documentos (os recebidos, baixados
 *   da Meta pela fila assim que chegam: ela só os guarda por 7 dias).
 */
class WhatsAppChat
{
    public const HUMAN_IDLE_HOURS = 24;

    /**
     * Arquivos que a Meta aceita no Chat (rótulo, tamanho máximo em MB e formatos). O documento fica no limite de envio
     * do app (25 MB; a Meta aceita até 100 MB).
     */
    public const MEDIA = [
        'image' => ['label' => 'Imagem', 'max' => 5, 'mimes' => ['image/jpeg', 'image/png', 'image/webp']],
        'video' => ['label' => 'Vídeo', 'max' => 16, 'mimes' => ['video/mp4', 'video/3gpp']],
        'audio' => ['label' => 'Áudio', 'max' => 16, 'mimes' => ['audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg']],
        'document' => ['label' => 'Documento', 'max' => 25, 'mimes' => ['application/pdf', 'text/plain', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation']],
    ];

    /** Extensão de cada formato aceito (seletor de arquivos e contêineres que o conteúdo não identifica sozinho). */
    public const EXTENSIONS = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'mp4' => 'video/mp4', '3gp' => 'video/3gpp',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg', 'opus' => 'audio/ogg', 'aac' => 'audio/aac', 'amr' => 'audio/amr',
        'pdf' => 'application/pdf', 'txt' => 'text/plain', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /** Outros nomes que os navegadores e o finfo dão aos mesmos formatos. */
    protected const ALIASES = ['image/jpg' => 'image/jpeg', 'image/pjpeg' => 'image/jpeg', 'video/3gp' => 'video/3gpp', 'audio/x-m4a' => 'audio/mp4', 'audio/m4a' => 'audio/mp4', 'audio/mp3' => 'audio/mpeg', 'audio/x-mpeg' => 'audio/mpeg', 'audio/x-hx-aac-adts' => 'audio/aac', 'audio/x-aac' => 'audio/aac', 'audio/opus' => 'audio/ogg', 'application/x-pdf' => 'application/pdf'];

    /** Conteúdo que o finfo não distingue (Office em zip ou OLE, binário desconhecido): vale a extensão. */
    protected const GENERIC = ['application/zip', 'application/octet-stream', 'application/x-ole-storage', 'application/cdfv2', 'application/vnd.ms-office'];

    /** Maior arquivo recebido que o Chat baixa da Meta (bytes). */
    public const MAX_DOWNLOAD = 25 * 1024 * 1024;

    /** Origem do nome do contato, do mais confiável para o menos (a agenda junta um por número). */
    public const CONTACT_SOURCES = ['manual' => 'Contato salvo', 'user' => 'Usuário', 'signup' => 'Cadastro público não concluído', 'recipient' => 'Signatário', 'whatsapp' => 'Conversa no WhatsApp'];

    /** Respostas rápidas da equipe (atalho "/" na caixa de mensagem), em Setting. */
    public const QUICK_REPLIES = 'whatsapp.quick_replies';

    /** Registros da conversa no log de atividades (o texto da linha do tempo sai daqui). */
    public const EVENTS = ['whatsapp_takeover', 'whatsapp_handback', 'whatsapp_handoff', 'whatsapp_verified', 'whatsapp_identity_code', 'whatsapp_password_link', 'whatsapp_nudge', 'whatsapp_rating', 'whatsapp_closed', 'whatsapp_reopened'];

    /** @var array<string, WhatsappTemplate|null> */
    protected array $templates = [];

    /** Chave da conversa: o número como a Cloud API usa (celular brasileiro sem o 9), igual para enviadas e recebidas. */
    public static function key(?string $number): string
    {
        return mb_substr(Phone::whatsapp($number), 0, 20);
    }

    public function conversation(string $number): WhatsappConversation
    {
        $key = self::key($number);
        try {
            return WhatsappConversation::firstOrCreate(['wa_id' => $key], ['mode' => 'ai']);
        } catch (QueryException) {
            return WhatsappConversation::where('wa_id', $key)->firstOrFail(); // criada ao mesmo tempo por outro processo
        }
    }

    /** Mensagem enviada entra na conversa do número (chamado ao criar o registro; nunca interrompe o envio). */
    public function track(WhatsappMessage $m): void
    {
        try {
            if ($m->conversation_id || ! $m->to) {
                return;
            }
            $c = $this->conversation($m->to);
            $m->conversation_id = $c->id;
            $m->saveQuietly();
            // Nos avisos de envelope, user_id é quem enviou o documento: o cadastro da conversa é só o de quem recebe.
            $user = $m->user_id && ! $m->recipient_id ? $m->user : null;
            $recipient = $m->recipient_id ? trim((string) $m->recipient?->name) : '';
            $c->fill(array_filter([
                'phone' => $c->phone ?: $m->to,
                'user_id' => $c->user_id ?: ($user && ! $user->is_superadmin ? $user->id : null),
                // Conta só de quem usa a plataforma; a de quem enviou um convite fica na própria mensagem.
                'account_id' => $c->account_id ?: ($user && ! $user->is_superadmin ? $user->account_id : null),
            ]) + ($recipient !== '' && ! in_array($c->contact_source, ['manual', 'signup'], true) ? ['contact_name' => mb_substr($recipient, 0, 120), 'contact_source' => 'recipient'] : [])
                + ['last_message_at' => $m->created_at ?? now(), 'last_direction' => 'out', 'last_preview' => $this->preview($m)])->save();
        } catch (\Throwable $e) {
            Log::warning('Falha ao ligar a mensagem do WhatsApp à conversa', ['message_id' => $m->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Mensagem recebida: conversa do número, nome do perfil, cadastro com o mesmo celular, a janela de 24 h e o
     * atendimento (abre um novo depois de encerrado; a nota pedida pela IA, mesmo depois do encerramento, é registrada
     * e a mensagem fica com a intenção "rating").
     */
    public function received(WhatsappReply $r, ?string $profileName = null, ?User $user = null): WhatsappConversation
    {
        $c = $this->conversation($r->from);
        $r->update(['conversation_id' => $c->id]);
        $rating = $c->rating_requested_at ? self::parseRating($r->text) : null;
        $profileName = trim((string) $profileName);
        $c->fill(array_filter([
            'phone' => $c->phone ?: Phone::fromWaId($r->from),
            'name' => $profileName !== '' ? mb_substr($profileName, 0, 120) : $c->name,
            'user_id' => $c->user_id ?: $user?->id,
            'account_id' => $c->account_id ?: $user?->account_id,
            'phone_number_id' => $r->phone_number_id ?: $c->phone_number_id,
        ]) + ['last_inbound_at' => now(), 'last_message_at' => now(), 'last_direction' => 'in', 'last_preview' => mb_substr($r->display(), 0, 160), 'unread' => min(9999, $c->unread + 1)])->save();
        if (! $c->user_id && ! $c->contact_name) {
            $this->remember($c);
        }

        if ($rating !== null) {
            $r->update(['intent' => 'rating']);
            $this->rate($c, $rating);

            return $c;
        }
        if ($c->closed_at || ! $c->opened_at) {
            $this->open($c);
        }

        // Equipe sem responder há HUMAN_IDLE_HOURS: a pessoa voltou a escrever, a IA volta a atender.
        if ($c->mode === 'human' && $this->lastTeamActivity($c)?->lt(now()->subHours(self::HUMAN_IDLE_HOURS))) {
            $this->handBack($c, null, 'A equipe ficou '.self::HUMAN_IDLE_HOURS.' h sem responder');
        }

        return $c;
    }

    // ---------------------------------------------------------------- quem atende

    public function takeOver(WhatsappConversation $c, User $by): WhatsappConversation
    {
        $c->update(['mode' => 'human', 'assigned_to' => $by->id]);
        ActivityLog::record('whatsapp_takeover', $c);

        return $c;
    }

    public function handBack(WhatsappConversation $c, ?User $by = null, ?string $why = null): WhatsappConversation
    {
        $c->update(['mode' => 'ai', 'assigned_to' => null, 'handoff_reason' => null]);
        ActivityLog::record('whatsapp_handback', $c, $why ? ['motivo' => $why] : []);

        return $c;
    }

    // ---------------------------------------------------------------- atendimento

    /** Novo atendimento (primeira mensagem ou depois de encerrado): sem lembrete nem pedido de nota. */
    protected function open(WhatsappConversation $c): void
    {
        $closed = $c->closed_at;
        $c->update(['opened_at' => now(), 'nudged_at' => null, 'rating_requested_at' => null, 'closed_at' => null]);
        if ($closed) {
            ActivityLog::record('whatsapp_reopened', $c, ['horas' => (int) floor($closed->diffInMinutes(now()) / 60)]);
        }
    }

    /** A IA perguntou se pode encerrar e pediu a nota; o atendimento encerra com a nota (ou sem resposta). */
    public function requestRating(WhatsappConversation $c): void
    {
        $c->update(['rating_requested_at' => now()]);
    }

    public function rate(WhatsappConversation $c, int $rating, ?string $comment = null): void
    {
        $rating = max(1, min(5, $rating));
        $c->update(['rating' => $rating, 'rating_requested_at' => null]);
        ActivityLog::record('whatsapp_rating', $c, array_filter(['nota' => $rating, 'comentario' => $comment ? mb_substr(trim($comment), 0, 300) : null]));
        $this->close($c, 'nota');
    }

    /** Encerra o atendimento; "resolvido pela IA" quando ninguém da equipe assumiu durante ele. */
    public function close(WhatsappConversation $c, string $reason): void
    {
        if ($c->closed_at) {
            return;
        }
        $teamJoined = ActivityLog::where('target_type', class_basename($c))->where('target_id', (string) $c->id)->where('action', 'whatsapp_takeover')
            ->where('created_at', '>=', $c->opened_at ?? $c->created_at)->exists();
        $c->update(['closed_at' => now()]);
        ActivityLog::record('whatsapp_closed', $c, ['motivo' => $reason, 'resolvida_pela_ia' => ! $teamJoined]);
    }

    /** Nota de 1 a 5 escrita pela pessoa: "5", "nota 4", "4/5", "5 estrelas" ou só as estrelas (⭐⭐⭐). */
    public static function parseRating(?string $text): ?int
    {
        $t = trim((string) $text);
        $stars = preg_match_all('/[⭐★]/u', $t);
        if ($stars >= 1 && $stars <= 5 && trim((string) preg_replace('/[⭐★\x{FE0F}\s]+/u', '', $t)) === '') {
            return $stars;
        }
        $t = trim((string) preg_replace('/[!.,]+$/', '', mb_strtolower(Str::ascii($t))));

        return preg_match('/^(nota\s*)?([1-5])(\s*(\/|de)\s*5)?(\s*estrelas?)?$/', $t, $m) ? (int) $m[2] : null;
    }

    /**
     * Números do Chat nos últimos $days dias: atendimentos encerrados, resolvidos pela IA, notas (média e 4 ou 5) e
     * pessoas que voltaram até 24 h depois do encerramento.
     *
     * @return array{closed: int, resolved_by_ai: int, ratings: int, rating_avg: float|null, rating_good: int, reopened_24h: int}
     */
    public function stats(int $days = 30): array
    {
        $events = ActivityLog::where('target_type', 'WhatsappConversation')->whereIn('action', ['whatsapp_closed', 'whatsapp_rating', 'whatsapp_reopened'])
            ->where('created_at', '>=', now()->subDays($days))->get(['action', 'changes']);
        $closed = $events->where('action', 'whatsapp_closed');
        $ratings = $events->where('action', 'whatsapp_rating')->map(fn (ActivityLog $e) => (int) ($e->changes['nota'] ?? 0))->filter();

        return [
            'closed' => $closed->count(),
            'resolved_by_ai' => $closed->filter(fn (ActivityLog $e) => ! empty($e->changes['resolvida_pela_ia']))->count(),
            'ratings' => $ratings->count(),
            'rating_avg' => $ratings->count() ? round((float) $ratings->avg(), 1) : null,
            'rating_good' => $ratings->filter(fn (int $n) => $n >= 4)->count(),
            'reopened_24h' => $events->where('action', 'whatsapp_reopened')->filter(fn (ActivityLog $e) => (int) ($e->changes['horas'] ?? 99) < 24)->count(),
        ];
    }

    /** Último sinal da equipe na conversa: mensagem enviada, quando alguém assumiu ou quando a IA passou para ela. */
    protected function lastTeamActivity(WhatsappConversation $c): ?Carbon
    {
        $sent = WhatsappMessage::where('conversation_id', $c->id)->whereIn('action', ['chat_reply', 'chat_template'])->max('created_at');
        $took = ActivityLog::where('target_type', class_basename($c))->where('target_id', (string) $c->id)->whereIn('action', ['whatsapp_takeover', 'whatsapp_handoff'])->max('created_at');

        return collect([$sent, $took])->filter()->map(fn ($d) => Carbon::parse($d))->max();
    }

    // ---------------------------------------------------------------- envio pela equipe

    /**
     * Mensagem da equipe. Com a IA atendendo, quem escreve assume a conversa antes (a IA para de responder).
     * Lança RuntimeException com a mensagem para a tela (janela fechada, WhatsApp desligado, recusa da Meta).
     */
    public function send(WhatsappConversation $c, User $by, string $text): WhatsappMessage
    {
        $text = trim($text);
        if ($text === '') {
            throw new RuntimeException('Escreva a mensagem.');
        }
        $whatsapp = $this->claim($c, $by);
        $before = (int) WhatsappMessage::max('id');
        $message = $whatsapp->sendText((string) ($c->phone ?: $c->wa_id), $text, $c->phone_number_id, ['user_id' => $c->user_id, 'account_id' => $c->account_id, 'sender_id' => $by->id], 'chat_reply');
        if (! $message) {
            $error = WhatsappMessage::where('id', '>', $before)->where('conversation_id', $c->id)->where('action', 'chat_reply')->latest('id')->value('error');

            throw new RuntimeException($error ?: 'A Meta não aceitou a mensagem. Tente de novo.');
        }

        return $message;
    }

    /**
     * Antes de a equipe enviar: janela de 24 h aberta (mensagem livre e arquivo), WhatsApp conectado e a conversa com
     * quem escreve (com a IA atendendo, ela deixa de responder nesta conversa).
     */
    protected function claim(WhatsappConversation $c, User $by, bool $window = true): WhatsAppService
    {
        if ($window && ! $c->windowOpen()) {
            throw new RuntimeException('A janela de 24 h está fechada: a Meta só aceita mensagem livre até 24 h depois da última mensagem da pessoa. Envie um modelo aprovado.');
        }
        $whatsapp = app(WhatsAppService::class);
        if (! $whatsapp->configured()) {
            throw new RuntimeException('Conecte o WhatsApp em Integrações › WhatsApp.');
        }
        if ($c->mode !== 'human' || (int) $c->assigned_to !== $by->id) {
            $this->takeOver($c, $by);
        }

        return $whatsapp;
    }

    /** Arquivo da equipe (imagem, vídeo, áudio ou documento), com legenda (o áudio não leva). */
    public function sendMedia(WhatsappConversation $c, User $by, UploadedFile $file, ?string $caption = null): WhatsappMessage
    {
        [$type, $mime] = self::mediaType($file) ?? throw new RuntimeException('Formato que o WhatsApp não aceita. Envie JPG, PNG ou WEBP (imagem), MP4 ou 3GP (vídeo), MP3, M4A, OGG, AAC ou AMR (áudio), ou PDF, Word, Excel, PowerPoint ou TXT (documento).');
        $max = self::MEDIA[$type]['max'];
        if ((int) $file->getSize() > $max * 1024 * 1024) {
            throw new RuntimeException(self::MEDIA[$type]['label']." de até {$max} MB: o arquivo é maior.");
        }
        $whatsapp = $this->claim($c, $by);
        $caption = $type === 'audio' ? null : (trim((string) $caption) ?: null);
        $message = $whatsapp->sendMedia((string) ($c->phone ?: $c->wa_id), ['type' => $type, 'mime' => $mime, 'name' => self::fileName($file->getClientOriginalName(), $mime), 'size' => (int) $file->getSize()], (string) $file->get(), $caption, $c->phone_number_id, ['user_id' => $c->user_id, 'account_id' => $c->account_id, 'sender_id' => $by->id]);
        if ($message->status === 'failed') {
            throw new RuntimeException($message->error ?: 'A Meta não aceitou o arquivo. Tente de novo.');
        }

        return $message;
    }

    /**
     * Tipo da mensagem (image, video, audio, document) e formato pelo conteúdo do arquivo; a extensão só desempata o
     * que o conteúdo não identifica (Office em zip ou OLE, m4a lido como vídeo). Null: a Meta não aceita.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function mediaType(UploadedFile $file): ?array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $detected = strtolower((string) $file->getMimeType());
        $mime = self::ALIASES[$detected] ?? $detected;
        if ((in_array($detected, self::GENERIC, true) || ($mime === 'video/mp4' && $ext === 'm4a')) && isset(self::EXTENSIONS[$ext])) {
            $mime = self::EXTENSIONS[$ext];
        }
        foreach (self::MEDIA as $type => $def) {
            if (in_array($mime, $def['mimes'], true)) {
                return [$type, $mime];
            }
        }

        return null;
    }

    /** @return array<string, array{label: string, max: int, accept: string}> o que o seletor de arquivos aceita, por tipo */
    public static function mediaRules(): array
    {
        return collect(self::MEDIA)->map(fn ($def) => ['label' => $def['label'], 'max' => $def['max'], 'accept' => implode(',', [...$def['mimes'], ...array_map(fn ($e) => '.'.$e, array_keys(array_intersect(self::EXTENSIONS, $def['mimes'])))])])->all();
    }

    /** Nome do arquivo como a pessoa vê (sem caminho nem caracteres de controle), com a extensão do formato. */
    protected static function fileName(string $original, string $mime): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', basename(str_replace('\\', '/', $original))));
        $ext = array_search($mime, self::EXTENSIONS, true) ?: 'bin';

        return mb_substr($name !== '' && $name !== '.' ? $name : 'arquivo.'.$ext, -120);
    }

    // ---------------------------------------------------------------- modelos enviados pela equipe

    /**
     * Modelos aprovados que a equipe pode enviar (utilidade e marketing; os de autenticação só levam códigos), com os
     * campos de cada parâmetro já preenchidos com o que se sabe da pessoa (nome, empresa, plano) e o motivo, quando
     * o modelo não pode ir para este número.
     *
     * @return list<array<string, mixed>>
     */
    public function templates(WhatsappConversation $c, User $by): array
    {
        $c->loadMissing(['user', 'account.plan']);
        $title = $c->title();
        $known = array_filter([
            'nome' => str_starts_with($title, '+') ? null : Str::before(trim($title), ' '),
            'empresa' => $c->account?->name,
            'plano' => $c->account?->plan?->name,
            'remetente' => $by->name,
        ]);

        return WhatsappTemplate::where('status', 'APPROVED')->where('category', '!=', 'AUTHENTICATION')->orderBy('name')->orderBy('language')->get()
            ->map(function (WhatsappTemplate $t) use ($c, $known) {
                $hint = ($t->variables ?? []) + TemplateSchema::guess($t);
                $header = $t->component('HEADER');

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'language' => TemplateBuilder::LANGUAGES[$t->language] ?? $t->language,
                    'category' => $t->category,
                    'category_label' => WhatsappTemplate::CATEGORY_LABELS[$t->category] ?? $t->category,
                    // Texto com os {{…}} para a prévia preencher com o que a equipe digita.
                    'preview' => ['header' => $header && strtoupper((string) ($header['format'] ?? 'TEXT')) === 'TEXT' ? (string) ($header['text'] ?? '') : null] + array_diff_key(TemplateSchema::preview($t), ['header' => true, 'body' => true]) + ['body' => (string) ($t->component('BODY')['text'] ?? '')],
                    'fields' => array_map(fn ($p) => [
                        'key' => $p['key'],
                        'name' => $p['name'],
                        'component' => $p['component'],
                        'label' => isset(WhatsAppActions::VARIABLES[$hint[$p['key']] ?? '']) ? WhatsAppActions::VARIABLES[$hint[$p['key']]]['label'] : $p['label'],
                        'hint' => $p['component'] === 'button' ? 'Final do link do botão: '.str_replace('{{1}}', '…', (string) ($p['url'] ?? '')) : $p['label'],
                        'value' => $known[$hint[$p['key']] ?? ''] ?? '',
                    ], $this->templateFields($t)),
                    'blocked' => $this->templateBlocked($c, $t),
                ];
            })->values()->all();
    }

    /**
     * Modelo aprovado para a conversa, com os valores digitados (parâmetro => valor): começa a conversa com um número
     * ou contato e retoma depois da janela de 24 h. Quem envia assume a conversa.
     *
     * @param  array<string, string|null>  $values
     */
    public function sendTemplate(WhatsappConversation $c, User $by, WhatsappTemplate $t, array $values): WhatsappMessage
    {
        if (! $t->isApproved() || $t->category === 'AUTHENTICATION') {
            throw new RuntimeException('Escolha um modelo aprovado pela Meta (os de autenticação só enviam códigos).');
        }
        if ($why = $this->templateBlocked($c, $t)) {
            throw new RuntimeException($why);
        }
        $filled = [];
        foreach ($this->templateFields($t) as $p) {
            $value = trim((string) ($values[$p['key']] ?? ''));
            if ($value === '') {
                throw new RuntimeException("Preencha {$p['label']}.");
            }
            $filled[$p['key']] = $value;
        }
        $whatsapp = $this->claim($c, $by, false);
        [$message, $error] = $whatsapp->sendTemplateNow($t, (string) ($c->phone ?: $c->wa_id), $filled, ['user_id' => $c->user_id, 'account_id' => $c->account_id, 'sender_id' => $by->id, 'phone_number_id' => $c->phone_number_id]);
        if ($error) {
            throw new RuntimeException($error->getMessage());
        }

        return $message;
    }

    /** @return list<array<string, mixed>> parâmetros que a equipe preenche (a imagem do cabeçalho é a do modelo) */
    protected function templateFields(WhatsappTemplate $t): array
    {
        return array_values(array_filter(TemplateSchema::parameters($t), fn ($p) => ($p['kind'] ?? null) !== 'image'));
    }

    /** Marketing só para usuário da plataforma com o aceite das ofertas pelo WhatsApp (MarketingConsent). */
    protected function templateBlocked(WhatsappConversation $c, WhatsappTemplate $t): ?string
    {
        if ($t->category !== 'MARKETING') {
            return null;
        }
        $user = $c->user;

        return $user && ! $user->is_superadmin && app(MarketingConsent::class)->active($user, 'whatsapp') ? null
            : 'Modelo de marketing só vai para usuário da plataforma que aceitou receber ofertas pelo WhatsApp.';
    }

    // ---------------------------------------------------------------- contatos

    /**
     * Agenda da "Nova conversa": quem já conversou ou foi salvo e quem se cadastrou com celular (usuários da plataforma,
     * cadastro público não concluído e signatários), um por número, com o nome mais confiável (contato salvo, usuário,
     * cadastro público, signatário, perfil do WhatsApp), em ordem alfabética. Os cadastros são lidos na hora: quem se
     * cadastra aparece aqui sem cópia dos dados. typed: o número digitado na busca, para conversar com quem não está aqui.
     *
     * @return array{contacts: list<array<string, mixed>>, more: bool, typed: array{number: string, phone: string}|null}
     */
    public function contacts(string $search = '', int $limit = 40): array
    {
        $search = trim($search);
        $digits = (string) preg_replace('/\D+/', '', $search);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
        $phoneLike = strlen($digits) >= 4 ? "%{$digits}%" : null;
        $rank = array_flip(array_keys(self::CONTACT_SOURCES));
        $rows = [];
        $add = function (?string $number, ?string $name, string $source, ?string $extra = null, ?int $conversation = null, ?string $avatar = null) use (&$rows, $rank) {
            $key = self::key($number);
            $name = trim((string) $name);
            if ($key === '') {
                return;
            }
            $current = $rows[$key] ?? null;
            if (! $current || $rank[$source] < $current['rank']) {
                $rows[$key] = ['key' => $key, 'number' => (string) $number, 'phone' => Phone::format($number), 'name' => $name !== '' ? $name : Phone::format($number), 'detail' => self::CONTACT_SOURCES[$source].($extra ? ' · '.$extra : ''), 'source' => $source, 'rank' => $rank[$source], 'conversation_id' => $conversation ?? $current['conversation_id'] ?? null, 'avatar_url' => $avatar ?? $current['avatar_url'] ?? null];
            } else {
                $rows[$key]['conversation_id'] ??= $conversation;
                $rows[$key]['avatar_url'] ??= $avatar;
            }
        };
        $match = fn (Builder $q, array $columns, ?string $phone) => $search === '' ? $q : $q->where(function ($w) use ($columns, $phone, $like, $phoneLike) {
            foreach ($columns as $column) {
                $w->orWhere($column, 'like', $like);
            }
            if ($phone && $phoneLike) {
                $w->orWhere($phone, 'like', $phoneLike);
            }
        });

        $conversations = $match(WhatsappConversation::with(['user:id,name,avatar_path', 'account:id,name']), ['contact_name', 'name'], 'phone')
            ->when($search !== '', fn ($q) => $q->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)))->latest('last_message_at')->limit(500)->get();
        foreach ($conversations as $c) {
            $source = match (true) {
                $c->contact_source === 'manual' && (bool) $c->contact_name => 'manual',
                (bool) $c->user => 'user',
                in_array($c->contact_source, ['signup', 'recipient'], true) && (bool) $c->contact_name => $c->contact_source,
                default => 'whatsapp',
            };
            $add($c->phone ?: Phone::fromWaId($c->wa_id), $c->title(), $source, $c->account?->name, $c->id, $c->user?->avatarUrl());
        }
        foreach ($match(User::with('account:id,name')->whereNotNull('phone')->where('is_superadmin', false), ['name', 'email'], 'phone')->orderBy('name')->limit($limit + 1)->get() as $u) {
            $add($u->phone, $u->name, 'user', $u->account?->name, null, $u->avatarUrl());
        }
        foreach ($match(Signup::whereNotNull('phone')->whereNull('user_id'), ['first_name', 'last_name', 'email', 'company'], 'phone')->orderBy('first_name')->orderBy('last_name')->limit(($limit + 1) * 2)->get() as $s) {
            $add($s->phone, trim($s->first_name.' '.$s->last_name), 'signup', $s->company ?: null);
        }
        $recipients = $match(Recipient::query()->join('envelopes', 'envelopes.id', '=', 'recipients.envelope_id')->leftJoin('accounts', 'accounts.id', '=', 'envelopes.account_id')
            ->whereNotNull('recipients.phone')->where('envelopes.is_template', false)->whereNull('envelopes.deleted_at'), ['recipients.name', 'recipients.email'], 'recipients.phone')
            ->orderBy('recipients.name')->orderByDesc('recipients.id')->limit(($limit + 1) * 3)->get(['recipients.name', 'recipients.phone', 'accounts.name as account_name']);
        foreach ($recipients as $r) {
            $add($r->phone, $r->name, 'recipient', $r->account_name);
        }

        $sorted = collect($rows)->sortBy(fn ($r) => (str_starts_with($r['name'], '+') ? '~' : '').Str::lower(Str::ascii($r['name'])))->values();
        $typed = strlen($digits) >= 8 && ($number = Phone::normalize($search)) && ! isset($rows[self::key($number)]) ? ['number' => $number, 'phone' => Phone::format($number)] : null;

        return ['contacts' => $sorted->take($limit)->map(fn ($r) => array_diff_key($r, ['rank' => true, 'key' => true]))->all(), 'more' => $sorted->count() > $limit, 'typed' => $typed];
    }

    /** Conversa com um número ou contato da agenda (sem mensagens, é só o contato); $name salva o contato. */
    public function start(string $number, ?string $name = null): WhatsappConversation
    {
        $digits = Phone::normalize($number) ?? throw new RuntimeException('Informe um celular válido com DDD (fora do Brasil, comece com + e o código do país).');
        $c = $this->conversation($digits);
        if (! $c->phone) {
            $c->update(['phone' => $digits]);
        }
        trim((string) $name) !== '' ? $this->saveContact($c, $name) : $this->remember($c);

        return $c;
    }

    /** Nome completo salvo pela equipe (vale sobre os cadastros); vazio volta ao nome do cadastro. */
    public function saveContact(WhatsappConversation $c, ?string $name): WhatsappConversation
    {
        $name = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $name)), 0, 120);
        if ($name === '') {
            if ($c->contact_source === 'manual') {
                $c->update(['contact_name' => null, 'contact_source' => null]);
                $this->remember($c);
                ActivityLog::record('whatsapp_contact', $c, ['nome' => null]);
            }

            return $c;
        }
        if ($c->contact_source !== 'manual' || $c->contact_name !== $name) {
            $c->update(['contact_name' => $name, 'contact_source' => 'manual']);
            ActivityLog::record('whatsapp_contact', $c, ['nome' => $name]);
        }

        return $c;
    }

    /**
     * Cadastro com o mesmo número: o usuário da plataforma (cadastro da conversa) e, sem contato salvo, o nome do cadastro
     * público não concluído ou do signatário mais recente.
     */
    public function remember(WhatsappConversation $c): void
    {
        $numbers = Phone::fromWhatsapp($c->wa_id);
        if (! $numbers) {
            return;
        }
        if (! $c->user_id && ($user = User::whereIn('phone', $numbers)->where('is_superadmin', false)->orderByDesc('phone_verified_at')->first())) {
            $c->fill(['user_id' => $user->id, 'account_id' => $c->account_id ?: $user->account_id]);
        }
        if ($c->contact_source !== 'manual') {
            $signup = Signup::whereIn('phone', $numbers)->whereNull('user_id')->latest('id')->first();
            $name = $signup ? trim($signup->first_name.' '.$signup->last_name) : trim((string) Recipient::whereIn('phone', $numbers)->latest('id')->value('name'));
            if ($name !== '') {
                $c->fill(['contact_name' => mb_substr($name, 0, 120), 'contact_source' => $signup ? 'signup' : 'recipient']);
            }
        }
        if ($c->isDirty()) {
            $c->save();
        }
    }

    // ---------------------------------------------------------------- leitura e arquivos

    /** ✓✓ azuis para a pessoa (ao abrir a conversa) e, com $typing, "digitando…" enquanto a equipe escreve. Nunca lança. */
    public function markRead(WhatsappConversation $c, bool $typing = false): void
    {
        try {
            $whatsapp = app(WhatsAppService::class);
            $last = $c->windowOpen() && $whatsapp->configured() ? WhatsappReply::where('conversation_id', $c->id)->whereNotNull('wamid')->latest('id')->first() : null;
            if ($last) {
                $whatsapp->client()->markRead((string) $last->wamid, $last->phone_number_id ?: $c->phone_number_id, $typing);
            }
        } catch (\Throwable $e) {
            Log::info('WhatsApp: não foi possível marcar a conversa como lida', ['conversation_id' => $c->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Baixa da Meta o arquivo recebido e guarda a cópia cifrada (a fila chama assim que a mensagem chega; abrir o
     * arquivo tenta de novo, se faltar). Erro passageiro não fica gravado; $retry relança para a fila tentar de novo.
     *
     * @return array<string, mixed>
     */
    public function fetchMedia(WhatsappReply $r, bool $retry = false): array
    {
        $media = (array) $r->media;
        $whatsapp = app(WhatsAppService::class);
        if (! empty($media['path']) || empty($media['id']) || ! empty($media['error']) || ! $whatsapp->configured()) {
            return $media;
        }
        try {
            $client = $whatsapp->client();
            $info = $client->media((string) $media['id']);
            if (($info['file_size'] ?? 0) > self::MAX_DOWNLOAD) {
                throw new MetaApiException('Arquivo de '.(int) ceil($info['file_size'] / 1048576).' MB: grande demais para abrir no Chat.', null, null, null, 413);
            }
            $contents = $client->download($info['url'], self::MAX_DOWNLOAD);
            $path = 'whatsapp/chat/'.($r->conversation_id ?: 'sem-conversa').'/in-'.$r->id;
            app(DocumentStorage::class)->put($path, Crypt::encryptString($contents));
            $media = ['path' => $path, 'size' => strlen($contents), 'mime' => $media['mime'] ?? $info['mime_type']] + $media;
        } catch (MetaApiException $e) {
            if ($e->transient()) {
                return $retry ? throw $e : $media;
            }
            $media['error'] = $e->getMessage();
        } catch (\Throwable $e) {
            Log::warning('Falha ao guardar o arquivo recebido no WhatsApp', ['reply_id' => $r->id, 'error' => $e->getMessage()]);

            return $retry ? throw $e : $media;
        }
        $r->update(['media' => $media]);

        return $media;
    }

    /**
     * Arquivo de uma mensagem da conversa (a cópia cifrada; o recebido que ainda não veio da Meta é baixado agora).
     *
     * @return array{0: string, 1: string, 2: string} conteúdo, formato e nome
     */
    public function file(WhatsappMessage|WhatsappReply $record): array
    {
        $media = $record instanceof WhatsappReply ? $this->fetchMedia($record) : (array) $record->media;
        if (empty($media['path'])) {
            throw new RuntimeException((string) ($media['error'] ?? 'Arquivo indisponível.'));
        }
        $mime = strtolower(trim(Str::before((string) ($media['mime'] ?? ''), ';'))) ?: 'application/octet-stream';
        $ext = array_search($mime, self::EXTENSIONS, true) ?: Str::after($mime, '/');

        return [Crypt::decryptString(app(DocumentStorage::class)->get((string) $media['path'])), $mime, (string) ($media['name'] ?? (self::MEDIA[$media['type'] ?? '']['label'] ?? 'Arquivo').'.'.$ext)];
    }

    /** Formatos que o navegador mostra na própria página (imagem, vídeo e áudio); o resto só baixa. */
    public static function inline(string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/3gpp'], true) || str_starts_with($mime, 'audio/');
    }

    /** @return array<string, mixed>|null arquivo ou localização de uma mensagem, para a tela */
    protected function mediaItem(?int $conversation, string $key, ?array $media, ?Carbon $at, bool $inbound): ?array
    {
        if (! $media || ! ($type = $media['type'] ?? null)) {
            return null;
        }
        if ($type === 'location') {
            return isset($media['lat'], $media['lng']) ? ['type' => 'location', 'url' => 'https://www.google.com/maps/search/?api=1&query='.$media['lat'].','.$media['lng']] : null;
        }
        // Recebido ainda não baixado: a Meta guarda por 7 dias.
        $available = ! empty($media['path']) || ($inbound && ! empty($media['id']) && empty($media['error']) && (! $at || $at->gt(now()->subDays(7))));

        return [
            'type' => $type,
            'mime' => $media['mime'] ?? null,
            'name' => $media['name'] ?? null,
            'size' => $media['size'] ?? null,
            'voice' => ! empty($media['voice']),
            'url' => $available && $conversation ? route('superadmin.whatsapp.chat.file', [$conversation, $key]) : null,
            'error' => $available ? null : ($media['error'] ?? ($inbound ? 'A Meta só guarda os arquivos recebidos por 7 dias.' : 'A cópia do arquivo não foi guardada.')),
        ];
    }

    // ---------------------------------------------------------------- respostas rápidas

    /** @return list<array{shortcut: string, text: string}> */
    public static function quickReplies(): array
    {
        $saved = json_decode((string) Setting::get(self::QUICK_REPLIES, ''), true);

        return collect(is_array($saved) ? $saved : [])->filter(fn ($r) => is_array($r) && trim((string) ($r['shortcut'] ?? '')) !== '' && trim((string) ($r['text'] ?? '')) !== '')
            ->map(fn ($r) => ['shortcut' => (string) $r['shortcut'], 'text' => (string) $r['text']])->values()->all();
    }

    /**
     * Atalho sem acento, minúsculo, com letras, números, "-" e "_" (até 30); um texto por atalho, em ordem alfabética.
     *
     * @param  list<array{shortcut?: string|null, text?: string|null}>  $replies
     * @return list<array{shortcut: string, text: string}>
     */
    public static function saveQuickReplies(array $replies): array
    {
        $clean = collect($replies)->map(fn ($r) => [
            'shortcut' => mb_substr((string) preg_replace('/[^a-z0-9_-]+/', '', Str::lower(Str::ascii((string) ($r['shortcut'] ?? '')))), 0, 30),
            'text' => trim((string) ($r['text'] ?? '')),
        ])->filter(fn ($r) => $r['shortcut'] !== '' && $r['text'] !== '')->unique('shortcut')->sortBy('shortcut')->take(100)->values()->all();
        Setting::put(self::QUICK_REPLIES, json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $clean;
    }

    // ---------------------------------------------------------------- lista e conversa (telas)

    /**
     * Lista única (Todas): toda conversa do número, inclusive os envios sem resposta (convites, códigos), a mais recente primeiro.
     *
     * @return array{conversations: list<array<string, mixed>>, more: bool, counts: array<string, int>}
     */
    public function listing(User $me, string $search = '', int $limit = 40): array
    {
        // Conversa sem mensagens é só um contato da agenda (Nova conversa).
        $q = WhatsappConversation::with(['user:id,name,avatar_path', 'account:id,name', 'assignee:id,name'])->whereNotNull('last_message_at');
        if (($search = trim($search)) !== '') {
            $digits = (string) preg_replace('/\D+/', '', $search);
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('contact_name', 'like', $like)
                ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', "%{$digits}%")->orWhere('wa_id', 'like', "%{$digits}%"))
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->orWhereHas('account', fn ($a) => $a->where('name', 'like', $like)));
        }
        $rows = $q->orderByDesc('last_message_at')->orderByDesc('id')->limit($limit + 1)->get();

        return ['conversations' => $rows->take($limit)->map(fn (WhatsappConversation $c) => $this->row($c))->values()->all(), 'more' => $rows->count() > $limit, 'counts' => $this->counts($me)];
    }

    /** @return array<string, int> */
    public function counts(User $me): array
    {
        return [
            'waiting' => WhatsappConversation::where('mode', 'human')->whereNull('assigned_to')->count(),
            'mine' => WhatsappConversation::where('assigned_to', $me->id)->count(),
            'unread' => WhatsappConversation::where('unread', '>', 0)->count(),
        ];
    }

    /** @return array<string, mixed> linha da lista de conversas */
    public function row(WhatsappConversation $c): array
    {
        return [
            'id' => $c->id,
            'title' => $c->title(),
            'phone' => Phone::format($c->phone ?: $c->wa_id),
            'avatar_url' => $c->user?->avatarUrl(),
            'preview' => $c->last_preview,
            'direction' => $c->last_direction,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'unread' => $c->unread,
            'mode' => $c->mode,
            'assignee' => $c->assignee ? ['id' => $c->assignee->id, 'name' => $c->assignee->name] : null,
            'window_open' => $c->windowOpen(),
            'verified' => $c->verified_user_id && $c->verified_at?->gt(now()->subHours(WhatsappConversation::VERIFIED_HOURS)),
            'account' => $c->account?->name,
            'has_inbound' => (bool) $c->last_inbound_at,
            'rating' => $c->rating,
            'closed' => (bool) $c->closed_at,
        ];
    }

    /** @return array<string, mixed> cabeçalho da conversa aberta: cadastro, conta, identidade, janela e número */
    public function detail(WhatsappConversation $c): array
    {
        $c->loadMissing(['user', 'account.plan', 'assignee:id,name', 'verifiedUser']);
        $verified = $c->verified();
        $number = collect(app(WhatsAppService::class)->snapshot()['numbers'] ?? [])->first(fn ($n) => $c->phone_number_id && (string) ($n['id'] ?? '') === (string) $c->phone_number_id);

        return $this->row($c) + [
            'name' => $c->name,
            // Nome do perfil do WhatsApp quando é diferente do contato (como o "~nome" do WhatsApp).
            'profile_name' => $c->name && $c->name !== $c->title() ? $c->name : null,
            'contact_name' => $c->contact_source === 'manual' ? $c->contact_name : null,
            'user' => $c->user ? ['id' => $c->user->id, 'name' => $c->user->name, 'email' => $c->user->email, 'phone_verified' => (bool) $c->user->phone_verified_at, 'superadmin' => (bool) $c->user->is_superadmin] : null,
            'account_info' => $c->account ? ['id' => $c->account->id, 'name' => $c->account->name, 'plan' => $c->account->plan?->name, 'status' => $c->account->status] : null,
            'verified_user' => $verified ? ['id' => $verified->id, 'name' => $verified->name, 'email' => $verified->email, 'at' => $c->verified_at?->toIso8601String()] : null,
            'window_ends_at' => $c->windowEndsAt()?->toIso8601String(),
            'handoff_reason' => $c->mode === 'human' ? $c->handoff_reason : null,
            'opened_at' => $c->opened_at?->toIso8601String(),
            'closed_at' => $c->closed_at?->toIso8601String(),
            'awaiting_rating' => (bool) $c->rating_requested_at,
            'number' => $number['display_phone_number'] ?? null,
        ];
    }

    // ---------------------------------------------------------------- linha do tempo

    /**
     * Itens da conversa em ordem (mensagens enviadas, recebidas e registros de atendimento), os últimos $limit antes de
     * $before. Cada item: kind (in|out|event), at, text e os detalhes de cada tipo.
     *
     * @return array{items: list<array<string, mixed>>, has_more: bool}
     */
    public function items(WhatsappConversation $c, ?Carbon $before = null, int $limit = 60): array
    {
        $scope = fn (Builder $q, string $column = 'created_at') => $before ? $q->where($column, '<', $before) : $q;
        $out = $scope(WhatsappMessage::with(['sender:id,name', 'account:id,name'])->where('conversation_id', $c->id))->latest('created_at')->latest('id')->limit($limit + 1)->get();
        $in = $scope(WhatsappReply::where('conversation_id', $c->id))->latest('created_at')->latest('id')->limit($limit + 1)->get();
        $events = $scope(ActivityLog::with('user:id,name')->where('target_type', class_basename($c))->where('target_id', (string) $c->id)->whereIn('action', self::EVENTS))->latest('created_at')->latest('id')->limit($limit + 1)->get();

        $items = $out->map(fn (WhatsappMessage $m) => $this->outItem($m))
            ->concat($in->map(fn (WhatsappReply $r) => $this->inItem($r)))
            ->concat($events->map(fn (ActivityLog $l) => $this->eventItem($l)))
            ->sortBy([['at', 'asc'], ['order', 'asc'], ['seq', 'asc']])->values();
        $more = $items->count() > $limit;

        return ['items' => $items->slice(-$limit)->map(fn ($i) => array_diff_key($i, ['order' => true, 'seq' => true]))->values()->all(), 'has_more' => $more];
    }

    /** @return array<string, mixed> */
    protected function outItem(WhatsappMessage $m): array
    {
        $source = match ($m->action) {
            'chat_ai' => 'ai',
            'chat_reply', 'chat_template' => 'team',
            'relationship_reply' => 'auto',
            default => 'template',
        };
        $template = $m->template_name ? $this->template($m->template_name, (string) $m->language) : null;

        return [
            'key' => 'out-'.$m->id,
            'kind' => 'out',
            'at' => $m->created_at?->toIso8601String(),
            'order' => 1, // no mesmo segundo: recebida, enviada, registro (e a ordem de criação)
            'seq' => $m->id,
            'text' => $m->body,
            'source' => $source,
            'label' => match ($source) {
                'ai' => 'IA',
                'team' => $m->sender?->name ?? 'Equipe',
                default => WhatsAppActions::label($m->action),
            },
            'template' => $m->template_name,
            'account' => $source === 'template' ? $m->account?->name : null,
            // Mesma regra de WhatsappMessage::countingQuota: falhas e não enviadas não contam.
            'counts_quota' => $m->counts_quota && $m->account_id && ! in_array($m->status, ['failed', 'skipped'], true),
            'buttons' => $template ? array_values(array_filter(array_column(TemplateSchema::preview($template)['buttons'], 'text'))) : [],
            'media' => $this->mediaItem($m->conversation_id, 'out-'.$m->id, $m->media, $m->created_at, false),
            'type_label' => isset($m->media['type']) ? (WhatsappReply::TYPE_LABELS[$m->media['type']] ?? null) : null,
            'status' => $m->status,
            'status_label' => WhatsappMessage::STATUS_LABELS[$m->status] ?? $m->status,
            'error' => $m->error,
        ];
    }

    /** @return array<string, mixed> */
    protected function inItem(WhatsappReply $r): array
    {
        return [
            'key' => 'in-'.$r->id,
            'kind' => 'in',
            'at' => $r->created_at?->toIso8601String(),
            'order' => 0,
            'seq' => $r->id,
            'id' => $r->id,
            'text' => $r->text,
            'type' => $r->type,
            'type_label' => WhatsappReply::TYPE_LABELS[$r->type] ?? null,
            'media' => $this->mediaItem($r->conversation_id, 'in-'.$r->id, $r->media, $r->created_at, true),
            'intent' => in_array($r->intent, ['optout', 'help', 'positive', 'neutral', 'negative', 'rating'], true) ? (WhatsappReply::INTENT_LABELS[$r->intent] ?? null) : null,
        ];
    }

    /** @return array<string, mixed> */
    protected function eventItem(ActivityLog $l): array
    {
        $who = $l->user?->name;
        $why = $l->changes['motivo'] ?? null;
        $detail = $l->changes['detalhe'] ?? null;

        return [
            'key' => 'ev-'.$l->id,
            'kind' => 'event',
            'at' => $l->created_at?->toIso8601String(),
            'order' => 2,
            'seq' => $l->id,
            'action' => $l->action,
            'text' => match ($l->action) {
                'whatsapp_takeover' => ($who ?? 'A equipe').' assumiu a conversa',
                'whatsapp_handback' => ($who ? "{$who} devolveu a conversa para a IA" : 'A conversa voltou para a IA').($why ? " ({$why})" : ''),
                'whatsapp_handoff' => 'A IA passou a conversa para a equipe'.($why ? ": {$why}" : ''),
                'whatsapp_verified' => 'Identidade confirmada pelo código no e-mail'.($detail ? ": {$detail}" : ''),
                'whatsapp_identity_code' => 'Código de confirmação de identidade enviado por e-mail'.($detail ? " ({$detail})" : ''),
                'whatsapp_password_link' => 'Link para criar nova senha pedido'.($detail ? " ({$detail})" : ''),
                'whatsapp_nudge' => 'A IA perguntou se ficou alguma dúvida (a pessoa não respondia)',
                'whatsapp_rating' => 'Nota do atendimento: '.($l->changes['nota'] ?? '?').' de 5'.(! empty($l->changes['comentario']) ? ' · “'.$l->changes['comentario'].'”' : ''),
                'whatsapp_closed' => 'Atendimento encerrado'.match ($l->changes['motivo'] ?? null) {
                    'nota' => '',
                    'sem resposta' => ' (sem resposta da pessoa)',
                    default => '',
                },
                'whatsapp_reopened' => 'Novo atendimento',
                default => $l->description ?? $l->action,
            },
        ];
    }

    protected function template(string $name, string $language): ?WhatsappTemplate
    {
        return $this->templates["{$name}|{$language}"] ??= WhatsappTemplate::where('name', $name)->where('language', $language)->first();
    }

    /** Resumo de uma mensagem enviada para a lista de conversas. */
    public function preview(WhatsappMessage $m): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', str_replace('*', '', (string) $m->body)));
        $type = $m->media['type'] ?? null;
        if ($type) {
            $text = trim('['.(WhatsappReply::TYPE_LABELS[$type] ?? 'Arquivo').'] '.($text !== '' ? $text : ($type === 'document' ? (string) ($m->media['name'] ?? '') : '')));
        }

        return mb_substr($text !== '' ? $text : WhatsAppActions::label($m->action), 0, 160);
    }
}
