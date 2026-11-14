<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\EnvelopeService;
use App\Services\Mobile\MobileEnvelopes;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\MobileApp;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * App do celular: quem é a pessoa e o que ela pode fazer, o aparelho (push), os números do Início, os destinatários
 * recentes e o pedido de exclusão da conta (a App Store exige a opção dentro do app, mesmo sem cadastro nele).
 * Nada de plano ou preço aqui: o app não vende nem chama para a contratação (ver MobileApp).
 */
class AccountController extends Controller
{
    /** Formatos aceitos no envio (os do site; .doc e .docx só com a conversão no plano). */
    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const DELETION_MESSAGE = 'Recebemos o seu pedido de exclusão da conta. A equipe do ODSign confirma pelo seu e-mail em até 15 dias. Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei.';

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => self::payload($request->user())]);
    }

    /** @return array<string, mixed> */
    public static function payload(User $user): array
    {
        $account = $user->account;
        $authOptions = app(EnvelopeService::class)->authOptions($account);
        $whatsapp = app(WhatsAppService::class)->senderOptions($account);
        $sms = app(SmsService::class)->senderOptions($account);
        $channel = fn (string $key, string $label, string $via, array $o) => [
            'key' => $key,
            'label' => $label,
            'available' => (bool) ($o['available'] && $o['invite']),
            'reason' => $o['available'] && $o['invite'] ? null : "O envio {$via} não está disponível para esta conta.",
        ];

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'role_label' => User::ROLES[$user->role] ?? $user->role,
                'is_admin' => $user->isAdmin(),
                'can_send' => $user->can('send'),
            ],
            'account' => ['id' => $account?->id, 'name' => $account?->name],
            'capabilities' => [
                'auth_methods' => collect($authOptions)->map(fn ($o, $key) => ['key' => $key, 'label' => Recipient::AUTH_METHODS[$key] ?? $key, 'available' => $o['available'], 'reason' => MobileApp::neutralReason($o['reason'])])->values()->all(),
                'channels' => [
                    ['key' => 'email', 'label' => 'E-mail', 'available' => true, 'reason' => null],
                    $channel('whatsapp', 'WhatsApp', 'pelo WhatsApp', $whatsapp),
                    $channel('sms', 'SMS', 'por SMS', $sms),
                ],
                'file_types' => feature('docx_conversion', $user) ? [...self::FILE_TYPES, 'doc', 'docx'] : self::FILE_TYPES,
                'max_files' => 10,
                'max_file_mb' => 25,
            ],
            'notifications' => app(NotificationCenter::class)->summary($user, MobileApp::NOTIFICATION_TYPES),
            'links' => MobileApp::links(),
        ];
    }

    /** Aparelho do token: dados do app e o token do push (o mesmo aparelho em outra conta perde o token antigo). */
    public function device(Request $request): JsonResponse
    {
        $data = $request->validate([
            'push_token' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{32,200}$/'],
            'push_environment' => ['nullable', Rule::in(UserDevice::ENVIRONMENTS)],
            'push_enabled' => ['nullable', 'boolean'],
            'name' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:50'],
            'os_version' => ['nullable', 'string', 'max:20'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ]);
        /** @var ApiToken $token */
        $token = $request->attributes->get('api_token');
        $device = UserDevice::firstOrNew(['api_token_id' => $token->id], ['user_id' => $token->user_id, 'platform' => 'ios']);
        if (array_key_exists('push_token', $data)) {
            $push = $data['push_token'] ? strtolower($data['push_token']) : null;
            if ($push) {
                UserDevice::where('push_token', $push)->where('api_token_id', '!=', $token->id)->update(['push_token' => null]);
            }
            $device->push_token = $push;
            $device->push_failed_at = null;
        }
        foreach (['push_environment', 'name', 'model', 'os_version', 'app_version'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $device->{$key} = $data[$key];
            }
        }
        if (array_key_exists('push_enabled', $data) && $data['push_enabled'] !== null) {
            $device->push_enabled = (bool) $data['push_enabled'];
        }
        $device->last_seen_at = now();
        $device->save();

        return response()->json(['data' => ['push_enabled' => $device->push_enabled, 'push_registered' => (bool) $device->push_token]]);
    }

    /**
     * Destinatários dos últimos envelopes da pessoa (o mais recente de cada e-mail ou celular), para preencher o
     * destinatário com um toque, com a forma de envio e de autenticação usadas da última vez.
     */
    public function recipients(Request $request): JsonResponse
    {
        $user = $request->user();
        $ids = Envelope::envelopes()->where('sender_id', $user->id)->whereNotNull('sent_at')->latest('sent_at')->limit(30)->pluck('id');
        $seen = [];
        $items = [];
        foreach (Recipient::whereIn('envelope_id', $ids)->latest('id')->limit(200)->get() as $r) {
            $key = strtolower((string) ($r->email ?: $r->phone));
            if ($key === '' || isset($seen[$key]) || ! $r->name) {
                continue;
            }
            $seen[$key] = true;
            $items[] = ['name' => $r->name, 'email' => $r->email, 'phone' => $r->phone, 'channel' => $r->channel(), 'auth_method' => $r->authMethod()];
            if (count($items) >= 20) {
                break;
            }
        }

        return response()->json(['data' => $items]);
    }

    /**
     * "Excluir minha conta": registra o pedido, avisa a equipe no sino do Superadmin e confirma por e-mail. A exclusão é
     * feita pela equipe (documentos assinados e trilhas seguem o prazo legal). Um pedido por dia vale como o mesmo.
     */
    public function requestDeletion(Request $request): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], [], ['reason' => 'motivo']);
        $user = $request->user();
        $repeated = ActivityLog::where('action', 'account_deletion_requested')->where('target_type', 'User')->where('target_id', $user->id)
            ->where('created_at', '>=', now()->subDay())->exists();
        if (! $repeated) {
            ActivityLog::record('account_deletion_requested', $user, [], $user->activityLabel().' pediu a exclusão da conta pelo app do celular');
            app(PlatformAlerts::class)->accountDeletion($user, $data['reason'] ?? null);
            app(Notifier::class)->plain($user->email, 'Pedido de exclusão de conta — '.config('app.name'), 'Recebemos o seu pedido', [
                "Olá, {$user->name}.",
                'Recebemos pelo app do celular o seu pedido para excluir a sua conta no '.config('app.name').'.',
                'A equipe confirma a exclusão por este e-mail em até 15 dias. Se não foi você quem pediu, responda a este e-mail.',
                'Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.',
            ]);
        }

        return response()->json(['message' => self::DELETION_MESSAGE]);
    }

    /** Início: o que aguarda a assinatura da pessoa, os números e o que mudou por último. */
    public function home(Request $request): JsonResponse
    {
        $user = $request->user();
        $row = fn ($e) => Presenter::envelopeRow($e);

        return response()->json(['data' => [
            'overview' => MobileEnvelopes::overview($user),
            'tasks' => MobileEnvelopes::filtered($user, 'action')->limit(10)->get()->map($row)->values(),
            'recent' => MobileEnvelopes::visible($user)->with(['recipients', 'sender'])->where('status', '!=', 'created')->orderByDesc('updated_at')->limit(8)->get()->map($row)->values(),
        ]]);
    }
}
