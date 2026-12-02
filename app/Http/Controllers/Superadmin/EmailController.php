<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncMailInbox;
use App\Models\ActivityLog;
use App\Models\EmailSuppression;
use App\Services\Mail\InboxSync;
use App\Services\Mail\MailApi;
use App\Services\Mail\MailApiException;
use App\Services\Mail\MailboxService;
use App\Services\Mail\Suppressions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Superadmin › E-mail (superadmin:support): a caixa da plataforma pela Mail API da Hostinger, com escrever, responder,
 * encaminhar, anexos, assinaturas e modelos, ações em lote, endereços bloqueados e a entregabilidade. A conexão com a
 * API (token e webhook) exige também superadmin:integrations.
 */
class EmailController extends Controller
{
    public function __construct(private MailboxService $mail) {}

    public function page(): InertiaResponse
    {
        return Inertia::render('Superadmin/Email/Index', ['overview' => $this->mail->overview()]);
    }

    public function overview(): JsonResponse
    {
        return response()->json($this->mail->overview());
    }

    public function mailbox(Request $request): JsonResponse
    {
        return $this->guard(fn () => $this->mail->page($request->query('folder'), (int) $request->query('page', 1), (int) $request->query('perPage', 25)));
    }

    public function message(Request $request, int $uid): JsonResponse
    {
        return $this->guard(fn () => $this->mail->message($uid, $request->query('folder')));
    }

    public function attachment(Request $request, int $uid, string $attachment): Response
    {
        try {
            $file = $this->mail->attachment($uid, $attachment, $request->query('folder'));
        } catch (MailApiException $e) {
            abort($e->status, $e->getMessage());
        }

        return response($file['body'], 200, [
            'Content-Type' => $file['type'],
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file['filename'], 'anexo'),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function action(Request $request): JsonResponse
    {
        $data = $request->validate([
            'folder' => ['nullable', 'string', 'max:60'],
            'uids' => ['required', 'array', 'min:1', 'max:500'],
            'uids.*' => ['integer', 'min:1'],
            'action' => ['required', 'in:'.implode(',', MailboxService::ACTIONS)],
        ]);

        return $this->guard(fn () => ['count' => $this->mail->action($data['folder'] ?? null, $data['uids'], $data['action'])]);
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'to' => ['array', 'max:50'], 'to.*' => ['email'],
            'cc' => ['array', 'max:50'], 'cc.*' => ['email'],
            'bcc' => ['array', 'max:50'], 'bcc.*' => ['email'],
            'subject' => ['nullable', 'string', 'max:250'],
            'html' => ['nullable', 'string', 'max:2000000'],
            'attachments' => ['array', 'max:10'],
            'attachments.*.filename' => ['required', 'string', 'max:200'],
            'attachments.*.content' => ['required', 'string'],
            'attachments.*.contentType' => ['nullable', 'string', 'max:150'],
            'replyTo.uid' => ['nullable', 'integer', 'min:1'], 'replyTo.folder' => ['nullable', 'string', 'max:60'],
            'forwardOf.uid' => ['nullable', 'integer', 'min:1'], 'forwardOf.folder' => ['nullable', 'string', 'max:60'],
        ], ['*.email' => 'Endereço de e-mail inválido.']);
        if (empty($data['to']) && empty($data['cc']) && empty($data['bcc'])) {
            return response()->json(['message' => 'Informe ao menos um destinatário.'], 422);
        }
        $data['replyTo'] = ! empty($data['replyTo']['uid']) ? $data['replyTo'] : null;
        $data['forwardOf'] = ! empty($data['forwardOf']['uid']) ? $data['forwardOf'] : null;

        return $this->guard(function () use ($data) {
            $this->mail->send($data);

            return ['ok' => true];
        });
    }

    public function library(): JsonResponse
    {
        return response()->json($this->mail->library());
    }

    public function saveLibrary(Request $request): JsonResponse
    {
        $data = $request->validate([
            'signatures' => ['present', 'array', 'max:30'],
            'signatures.*.id' => ['nullable', 'string', 'max:40'],
            'signatures.*.name' => ['required', 'string', 'max:80'],
            'signatures.*.html' => ['nullable', 'string', 'max:50000'],
            'signatures.*.default' => ['boolean'],
            'templates' => ['present', 'array', 'max:100'],
            'templates.*.id' => ['nullable', 'string', 'max:40'],
            'templates.*.name' => ['required', 'string', 'max:80'],
            'templates.*.subject' => ['nullable', 'string', 'max:250'],
            'templates.*.html' => ['nullable', 'string', 'max:50000'],
        ], ['*.name.required' => 'Dê um nome a cada assinatura e modelo.']);

        return response()->json($this->mail->saveLibrary($data));
    }

    public function suppressions(Request $request): JsonResponse
    {
        return response()->json($this->mail->suppressions($request->boolean('active', true), $request->query('q'), (int) $request->query('page', 1)));
    }

    public function block(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:320'], 'detail' => ['nullable', 'string', 'max:300']]);
        $row = Suppressions::block($data['email'], $data['detail'] ?? null);
        ActivityLog::record('mail.block', null, [], 'Endereço bloqueado para e-mails: '.$row->email);

        return response()->json(['id' => $row->id]);
    }

    public function release(EmailSuppression $suppression): JsonResponse
    {
        Suppressions::release($suppression->email);
        ActivityLog::record('mail.release', null, [], 'Endereço liberado para e-mails: '.$suppression->email);

        return response()->json(['ok' => true]);
    }

    public function sync(InboxSync $sync): JsonResponse
    {
        return $this->guard(fn () => $sync->run());
    }

    /** Conecta a caixa da Mail API (superadmin:integrations): confere o token, guarda a caixa e cria o webhook. */
    public function connect(Request $request): JsonResponse
    {
        $data = $request->validate(['api_token' => ['required', 'string', 'max:400'], 'from_name' => ['nullable', 'string', 'max:100']]);
        $result = $this->guard(fn () => $this->mail->connect(trim($data['api_token']), $data['from_name'] ?? null));
        if ($result->isOk()) {
            ActivityLog::record('mail.connect', null, [], 'API de e-mail da Hostinger conectada ('.(MailApi::address() ?? '').')');
            SyncMailInbox::dispatch();
        }

        return $result;
    }

    public function webhook(): JsonResponse
    {
        return $this->guard(function () {
            $this->mail->ensureWebhook();

            return ['ok' => true];
        });
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return response()->json($fn());
        } catch (MailApiException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
    }
}
