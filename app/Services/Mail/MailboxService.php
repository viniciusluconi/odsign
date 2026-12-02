<?php

namespace App\Services\Mail;

use App\Models\ActivityLog;
use App\Models\EmailInbound;
use App\Models\EmailSuppression;
use App\Models\Setting;
use Illuminate\Support\Arr;

/**
 * Superadmin › E-mail: a caixa da Mail API como um cliente de e-mail (pastas, mensagens, ações em lote, envio,
 * resposta e encaminhamento), assinaturas e modelos da equipe, endereços bloqueados, mensagens classificadas e a
 * conexão com a API (token, caixa e webhook).
 */
class MailboxService
{
    public const FOLDERS = ['INBOX' => 'Entrada', 'INBOX.Sent' => 'Enviados', 'INBOX.Junk' => 'Spam', 'INBOX.Trash' => 'Lixeira', 'INBOX.Drafts' => 'Rascunhos'];

    public const ACTIONS = ['read', 'unread', 'flag', 'unflag', 'inbox', 'spam', 'trash', 'delete'];

    public const LIBRARY_SETTING = 'mail.library';

    /** @return array{0: HostingerMailClient, 1: string} */
    private function box(): array
    {
        $client = MailApi::client();
        $mailbox = MailApi::mailbox();
        if (! $client || ! $mailbox) {
            throw new MailApiException(409, 'Conecte a API de e-mail da Hostinger para usar a caixa.');
        }

        return [$client, $mailbox];
    }

    public static function folder(?string $folder): string
    {
        return is_string($folder) && array_key_exists($folder, self::FOLDERS) ? $folder : 'INBOX';
    }

    /** @return array<string, mixed> */
    public function page(?string $folder, int $page, int $perPage): array
    {
        [$client, $mailbox] = $this->box();
        $folder = self::folder($folder);
        $folders = [];
        foreach ($client->folders($mailbox) as $f) {
            $path = (string) ($f['path'] ?? '');
            if (array_key_exists($path, self::FOLDERS)) {
                $folders[$path] = ['path' => $path, 'label' => self::FOLDERS[$path], 'total' => (int) ($f['messageCount'] ?? 0), 'unread' => (int) ($f['unreadCount'] ?? 0)];
            }
        }
        $folders = array_values(array_filter(array_map(static fn ($k) => $folders[$k] ?? null, array_keys(self::FOLDERS))));
        $list = $client->page($mailbox, $folder, max(1, $page), min(50, max(10, $perPage)));
        $ids = array_values(array_filter(array_map(static fn ($m) => is_string($m['messageId'] ?? null) ? $m['messageId'] : null, $list['data'])));
        $kinds = $ids ? EmailInbound::whereIn('message_id', $ids)->pluck('kind', 'message_id')->all() : [];
        $addr = static fn ($a) => is_array($a) ? ['name' => (string) ($a['name'] ?? ''), 'address' => (string) ($a['address'] ?? '')] : null;

        return [
            'folder' => $folder,
            'folders' => $folders,
            'data' => array_map(static fn ($m) => [
                'uid' => (int) ($m['uid'] ?? 0),
                'date' => $m['date'] ?? null,
                'unseen' => (bool) ($m['unseen'] ?? false),
                'flagged' => in_array('\\Flagged', (array) ($m['flags'] ?? []), true),
                'subject' => $m['subject'] ?? null,
                'from' => $addr($m['from'] ?? null),
                'to' => array_values(array_filter(array_map($addr, (array) ($m['to'] ?? [])))),
                'hasAttachments' => count(array_filter((array) ($m['attachments'] ?? []), static fn ($a) => is_array($a) && empty($a['inline']))) > 0,
                'kind' => is_string($m['messageId'] ?? null) ? ($kinds[$m['messageId']] ?? null) : null,
            ], $list['data']),
            'page' => max(1, $page),
            'perPage' => min(50, max(10, $perPage)),
            'total' => $list['total'],
        ];
    }

    /** Mensagem completa, marcada como lida ao abrir. @return array<string, mixed> */
    public function message(int $uid, ?string $folder): array
    {
        [$client, $mailbox] = $this->box();
        $folder = self::folder($folder);
        $m = $client->message($mailbox, $uid, $folder);
        $body = $client->text($mailbox, $uid, $folder);
        if (! empty($m['unseen'])) {
            try {
                $client->markSeen($mailbox, $uid, true, $folder);
            } catch (\Throwable) {
                // Marcar como lida é só conveniência.
            }
        }
        $messageId = is_string($m['messageId'] ?? null) ? $m['messageId'] : null;
        $inbound = $messageId ? EmailInbound::where('message_id', $messageId)->first() : null;
        $list = static fn ($l) => array_values(array_map(static fn ($a) => ['name' => (string) ($a['name'] ?? ''), 'address' => (string) ($a['address'] ?? '')], array_filter((array) $l, 'is_array')));

        return [
            'uid' => $uid,
            'folder' => $folder,
            'date' => $m['date'] ?? null,
            'subject' => $m['subject'] ?? null,
            'from' => is_array($m['from'] ?? null) ? ['name' => (string) ($m['from']['name'] ?? ''), 'address' => (string) ($m['from']['address'] ?? '')] : null,
            'to' => $list($m['to'] ?? []),
            'cc' => $list($m['cc'] ?? []),
            'replyTo' => $list($m['replyTo'] ?? []),
            'attachments' => array_values(array_map(static fn ($a) => ['id' => (string) $a['id'], 'filename' => $a['filename'] ?? null, 'contentType' => (string) ($a['contentType'] ?? ''), 'size' => (int) ($a['sizeBytes'] ?? 0)], array_filter((array) ($m['attachments'] ?? []), static fn ($a) => is_array($a) && isset($a['id']) && empty($a['inline'])))),
            'text' => $body['text'],
            'html' => $body['html'],
            'kind' => $inbound?->kind,
            'bounce' => $inbound && $inbound->kind === 'bounce' ? ['email' => $inbound->bounce_email, 'status' => $inbound->bounce_status, 'detail' => $inbound->bounce_detail] : null,
        ];
    }

    /** @return array{body: string, type: string, filename: string} */
    public function attachment(int $uid, string $attachmentId, ?string $folder): array
    {
        [$client, $mailbox] = $this->box();
        $folder = self::folder($folder);
        $m = $client->message($mailbox, $uid, $folder);
        $meta = collect((array) ($m['attachments'] ?? []))->first(static fn ($a) => is_array($a) && ($a['id'] ?? null) === $attachmentId);
        if (! $meta) {
            throw new MailApiException(404, 'Anexo não encontrado.');
        }

        return $client->attachment($mailbox, $uid, $attachmentId, $folder) + ['filename' => (string) ($meta['filename'] ?? 'anexo')];
    }

    /** @param list<int> $uids */
    public function action(?string $folder, array $uids, string $action): int
    {
        [$client, $mailbox] = $this->box();
        $folder = self::folder($folder);
        $uids = array_values(array_unique(array_filter(array_map('intval', $uids), static fn ($u) => $u > 0)));
        match ($action) {
            'read' => $client->bulkFlags($mailbox, $folder, $uids, ['\\Seen']),
            'unread' => $client->bulkFlags($mailbox, $folder, $uids, [], ['\\Seen']),
            'flag' => $client->bulkFlags($mailbox, $folder, $uids, ['\\Flagged']),
            'unflag' => $client->bulkFlags($mailbox, $folder, $uids, [], ['\\Flagged']),
            'inbox' => $folder === 'INBOX' ? null : $client->bulkMove($mailbox, $folder, $uids, 'INBOX'),
            'spam' => $folder === 'INBOX.Junk' ? null : $client->bulkMove($mailbox, $folder, $uids, 'INBOX.Junk'),
            'trash' => $folder === 'INBOX.Trash' ? null : $client->bulkMove($mailbox, $folder, $uids, 'INBOX.Trash'),
            'delete' => $folder === 'INBOX.Trash' ? $client->bulkDelete($mailbox, $folder, $uids) : throw new MailApiException(422, 'Excluir de vez só vale na Lixeira. Mova para a Lixeira primeiro.'),
        };
        if (in_array($action, ['delete', 'trash', 'spam', 'inbox'], true)) {
            ActivityLog::record('mail.'.$action, null, [], 'Caixa de e-mail: '.count($uids).' mensagem(ns) ('.$action.')');
        }

        return count($uids);
    }

    /**
     * Envio pela caixa (novo, resposta ou encaminhamento); a cópia vai para Enviados pela própria Hostinger. Endereço com
     * devolução permanente é recusado antes do envio.
     *
     * @param  array<string, mixed>  $input
     */
    public function send(array $input): void
    {
        [$client, $mailbox] = $this->box();
        foreach (array_merge($input['to'] ?? [], $input['cc'] ?? [], $input['bcc'] ?? []) as $email) {
            if (($row = Suppressions::activeFor($email)) && $row->reason === 'hard_bounce') {
                throw new MailApiException(422, "O endereço {$email} não existe (devolução permanente). Libere em Bloqueados se ele foi corrigido.");
            }
        }
        $html = '<div style="font-family:Inter,Arial,sans-serif;font-size:14px;line-height:1.6;color:#0E132F">'.(string) ($input['html'] ?? '').'</div>';
        $text = trim(html_entity_decode(strip_tags((string) preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|li|blockquote)>/i'], ["\n", "\n\n"], $html)), ENT_QUOTES | ENT_HTML5));
        $ref = ! empty($input['replyTo']) ? ['inReplyTo' => ['uid' => (int) $input['replyTo']['uid'], 'folder' => self::folder($input['replyTo']['folder'] ?? null)]]
            : (! empty($input['forwardOf']) ? ['forwardOf' => ['uid' => (int) $input['forwardOf']['uid'], 'folder' => self::folder($input['forwardOf']['folder'] ?? null)]] : []);
        $attachments = array_map(static fn ($a) => array_filter(['filename' => (string) $a['filename'], 'content' => (string) $a['content'], 'contentType' => $a['contentType'] ?? null]), $input['attachments'] ?? []);
        try {
            $client->send($mailbox, array_filter([
                'to' => array_values($input['to'] ?? []) ?: null,
                'cc' => array_values($input['cc'] ?? []) ?: null,
                'bcc' => array_values($input['bcc'] ?? []) ?: null,
                'displayName' => (string) (MailApi::integration()?->credential('from_name') ?: config('app.name')),
                'subject' => (string) ($input['subject'] ?? ''),
                'html' => $html,
                'text' => $text,
                'attachments' => $attachments ?: null,
            ], static fn ($v) => $v !== null) + $ref);
        } catch (MailApiTransportException $e) {
            throw new MailApiException($e->status >= 400 && $e->status < 500 ? 422 : 502, $e->getMessage());
        }
        ActivityLog::record('mail.send', null, [], 'E-mail enviado pela caixa para '.implode(', ', array_slice($input['to'] ?? [], 0, 5)).': '.mb_substr((string) ($input['subject'] ?? ''), 0, 120));
    }

    /** @return array{signatures: list<array<string, mixed>>, templates: list<array<string, mixed>>} */
    public function library(): array
    {
        $v = MailApi::json(Setting::get(self::LIBRARY_SETTING));

        return [
            'signatures' => array_values((array) ($v['signatures'] ?? [['id' => 'sig-odsign', 'name' => 'Equipe ODSign', 'html' => '<p>Atenciosamente,</p><p><strong>Equipe ODSign</strong><br>Assinatura eletrônica de documentos<br><a href="https://odsign.com.br">odsign.com.br</a> · suporte@odsign.com.br</p>', 'default' => true]])),
            'templates' => array_values((array) ($v['templates'] ?? [
                ['id' => 'tpl-boas-vindas', 'name' => 'Boas-vindas', 'subject' => 'Boas-vindas ao ODSign', 'html' => '<p>Olá, {{nome}}.</p><p>Que bom ter você no ODSign! Se precisar de ajuda para enviar o primeiro documento, é só responder este e-mail.</p>'],
                ['id' => 'tpl-retorno', 'name' => 'Retorno do atendimento', 'subject' => 'Sobre o seu atendimento', 'html' => '<p>Olá, {{nome}}.</p><p>Obrigado por entrar em contato. Verificamos a sua solicitação e </p>'],
                ['id' => 'tpl-cobranca', 'name' => 'Lembrete de pagamento', 'subject' => 'Lembrete: fatura do ODSign', 'html' => '<p>Olá, {{nome}}.</p><p>Passando para lembrar que a fatura do seu plano está em aberto. Se já pagou, desconsidere esta mensagem.</p>'],
            ])),
        ];
    }

    /** @param array{signatures: list<array<string, mixed>>, templates: list<array<string, mixed>>} $input */
    public function saveLibrary(array $input): array
    {
        $hasDefault = false;
        $signatures = [];
        foreach ($input['signatures'] as $sig) {
            $default = ! $hasDefault && ! empty($sig['default']);
            $hasDefault = $hasDefault || $default;
            $signatures[] = ['id' => (string) (($sig['id'] ?? null) ?: 'sig-'.bin2hex(random_bytes(5))), 'name' => mb_substr(trim((string) $sig['name']), 0, 80), 'html' => mb_substr((string) ($sig['html'] ?? ''), 0, 50000), 'default' => $default];
        }
        $templates = array_map(static fn ($t) => ['id' => (string) (($t['id'] ?? null) ?: 'tpl-'.bin2hex(random_bytes(5))), 'name' => mb_substr(trim((string) $t['name']), 0, 80), 'subject' => mb_substr(trim((string) ($t['subject'] ?? '')), 0, 250), 'html' => mb_substr((string) ($t['html'] ?? ''), 0, 50000)], $input['templates']);
        Setting::put(self::LIBRARY_SETTING, json_encode(['signatures' => $signatures, 'templates' => array_values($templates)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        ActivityLog::record('mail.library', null, [], 'Assinaturas e modelos de e-mail atualizados');

        return $this->library();
    }

    /** Números e situação para a aba de entregabilidade. @return array<string, mixed> */
    public function overview(): array
    {
        $i = MailApi::integration();
        $since = now()->subDays(30);

        return [
            'connected' => MailApi::connected(),
            'enabled' => $i?->active ?? false,
            'address' => MailApi::address(),
            'webhook' => (bool) $i?->credential('webhook_id'),
            'smtpFallback' => trim((string) $i?->credential('host')) !== '',
            'inbox' => Arr::only(MailApi::inbox(), ['lastRunAt', 'lastWebhookAt', 'lastResult']),
            'inbound' => EmailInbound::where('created_at', '>=', $since)->selectRaw('kind, count(*) as c')->groupBy('kind')->pluck('c', 'kind')->map(fn ($v) => (int) $v)->all(),
            'bounces' => EmailInbound::where('kind', 'bounce')->where('created_at', '>=', $since)->count(),
            'suppressed' => EmailSuppression::where('active', true)->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function suppressions(bool $onlyActive, ?string $q, int $page): array
    {
        $query = EmailSuppression::query()->when($onlyActive, fn ($w) => $w->where('active', true))
            ->when($q, fn ($w) => $w->where('email', 'like', '%'.addcslashes(mb_strtolower((string) $q), '%_\\').'%'))
            ->orderByDesc('active')->orderByDesc('last_event_at');
        $p = $query->paginate(20, ['*'], 'page', max(1, $page));

        return ['data' => $p->items(), 'page' => $p->currentPage(), 'perPage' => $p->perPage(), 'total' => $p->total()];
    }

    /** Conecta a caixa: confere o token, escolhe a caixa e cria o webhook. @return array<string, mixed> */
    public function connect(string $token, ?string $fromName): array
    {
        $me = (new HostingerMailClient($token))->me();
        if ($me['mailboxes'] === []) {
            throw new MailApiException(422, 'O token não dá acesso a nenhuma caixa. Gere outro escolhendo a caixa que vai enviar.');
        }
        $mailbox = $me['mailboxes'][0];
        MailApi::updateCredentials(['driver' => 'hostinger', 'api_token' => $token, 'mailbox_id' => $mailbox['resourceId'], 'address' => $mailbox['address'], 'from_name' => $fromName ?: null]);
        try {
            $this->ensureWebhook();
        } catch (\Throwable) {
            // Sem o webhook, a leitura de 10 em 10 minutos cobre as devoluções.
        }

        return ['address' => $mailbox['address']];
    }

    public function ensureWebhook(): void
    {
        [$client, $mailbox] = $this->box();
        $url = rtrim((string) config('app.url'), '/').'/webhooks/hostinger-mail';
        foreach ($client->listWebhooks($mailbox) as $hook) {
            if (($hook['url'] ?? null) === $url && isset($hook['id'])) {
                $client->deleteWebhook($mailbox, (string) $hook['id']);
            }
        }
        $hook = $client->createWebhook($mailbox, $url, 'ODSign');
        if (! isset($hook['id'], $hook['secret'])) {
            throw new MailApiException(502, 'A Hostinger não devolveu o segredo do webhook.');
        }
        MailApi::updateCredentials(['webhook_id' => (string) $hook['id'], 'webhook_secret' => (string) $hook['secret']]);
    }
}
