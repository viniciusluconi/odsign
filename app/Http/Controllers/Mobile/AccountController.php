<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Ai\AiReadings;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\UsageBilling;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Mobile\MobileEnvelopes;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Services\SendingCapabilities;
use App\Services\SendModes;
use App\Support\MobileApp;
use App\Support\PlanLocks;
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
    public const FILE_TYPES = SendingCapabilities::FILE_TYPES;

    public const DELETION_MESSAGE = 'Recebemos o seu pedido de exclusão da conta. A equipe do ODSign confirma pelo seu e-mail em até 15 dias. Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei.';

    public function me(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');

        // Sessão do Firebase do aparelho (Fase 3): active, available (o app liga) ou off (o app esquece).
        return response()->json(['data' => self::payload($request->user()) + [
            'firebase_session' => app(FirebaseDeviceSessions::class)->state($token instanceof ApiToken ? $token : null, $request->user()),
        ]]);
    }

    /** @return array<string, mixed> */
    public static function payload(User $user): array
    {
        $account = $user->account;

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
            // As mesmas regras do GET /api/v1/account, com os motivos neutros (sem a palavra "plano", MobileApp).
            'capabilities' => app(SendingCapabilities::class)->forUser($user, neutral: true),
            'notifications' => app(NotificationCenter::class)->summary($user, MobileApp::NOTIFICATION_TYPES),
            'links' => MobileApp::links() + ($user->isAdmin() && $account ? ['plan' => route('settings.plan')] : []),
            // Papéis de quem assina (Assinar como, em Preparar), com os nomes do site.
            'sign_roles' => collect(Recipient::SIGN_AS)->filter(fn ($o) => $o['kind'] === 'sign')->map(fn ($o, $key) => ['key' => $key, 'label' => $o['label']])->values()->all(),
            // Itens do menu lateral do site na gaveta do app (16/12/2026): disponível ou o plano que libera (cadeado).
            'features' => self::features($user),
        ];
    }

    /** @return array<string, array{available: bool, locked: string|null, reason?: string|null}> */
    public static function features(User $user): array
    {
        $locked = PlanLocks::for($user);
        $item = fn (string $key, bool $needsAccount = true) => [
            'available' => (! $needsAccount || $user->account_id) && feature($key, $user),
            'locked' => $locked[$key] ?? null,
        ];
        $ai = app(AiReadings::class)->state($user);
        $whatsapp = $user->account_id ? app(SendModes::class)->availability($user, 'whatsapp') : ['available' => false, 'reason' => null, 'code' => 'off'];

        return [
            'templates' => $item('templates'),
            'contacts' => $item('contacts'),
            'reports' => $item('reports', false),
            'folders' => $item('folders', false),
            'whatsapp_signing' => [
                'available' => feature('whatsapp_signing', $user) && $whatsapp['available'],
                'locked' => $locked['whatsapp_signing'] ?? null,
                // off e not_ready: o item some; os demais (sem mensagens no mês…) mostram o motivo na página.
                'code' => $whatsapp['code'] ?? null,
                'reason' => $whatsapp['reason'] ?? null,
            ],
            // Preencher com IA (24/12/2026): desligado, nada aparece; sem leituras no mês, o motivo fica em Destinatários.
            'ai_recipients' => ['available' => $ai['available'] && $user->can('send'), 'locked' => null, 'reason' => $ai['reason']],
        ];
    }

    /**
     * Aparelho do token: dados do app e o token do push (o mesmo aparelho em outra conta perde o token antigo). O token da
     * Apple é hexadecimal; o do Firebase (Android) tem letras, números, ":", "-" e "_".
     */
    public function device(Request $request): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('api_token');
        $platform = $request->input('platform') ?: (UserDevice::where('api_token_id', $token->id)->value('platform') ?? 'ios');
        $data = $request->validate([
            'platform' => ['nullable', Rule::in(UserDevice::PLATFORMS)],
            'push_token' => ['nullable', 'string', $platform === 'android' ? 'regex:/^[A-Za-z0-9_:\-]{32,200}$/' : 'regex:/^[0-9a-fA-F]{32,200}$/'],
            'push_environment' => ['nullable', Rule::in(UserDevice::ENVIRONMENTS)],
            'push_enabled' => ['nullable', 'boolean'],
            'name' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:50'],
            'os_version' => ['nullable', 'string', 'max:20'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ]);
        $device = UserDevice::firstOrNew(['api_token_id' => $token->id], ['user_id' => $token->user_id, 'platform' => 'ios']);
        if (in_array($platform, UserDevice::PLATFORMS, true)) {
            $device->platform = $platform;
        }
        if (array_key_exists('push_token', $data)) {
            // O token da Apple vai em minúsculas; o do Firebase diferencia maiúsculas e minúsculas.
            $push = $data['push_token'] ? ($device->platform === 'android' ? $data['push_token'] : strtolower($data['push_token'])) : null;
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

    /**
     * Início: o que aguarda a assinatura da pessoa, os números, os últimos envelopes (desde 02/12/2026, os 5 mais recentes
     * que a pessoa enviou ou assinou, como no site) e, para o administrador de conta com limite, o uso do mês, sem plano
     * nem preço (as lojas: docs/modulos/app-login.md).
     */
    public function home(Request $request): JsonResponse
    {
        $user = $request->user();
        $row = fn ($e) => Presenter::envelopeRow($e);

        return response()->json(['data' => [
            'overview' => MobileEnvelopes::overview($user),
            'tasks' => MobileEnvelopes::filtered($user, 'action')->limit(10)->get()->map($row)->values(),
            'recent' => MobileEnvelopes::visible($user)->with(['recipients', 'sender'])->where('status', '!=', 'created')
                ->where(fn ($w) => $w->where('sender_id', $user->id)
                    ->orWhereHas('recipients', fn ($r) => $r->where('email', $user->email)->whereIn('status', ['signed', 'completed'])))
                ->orderByDesc('updated_at')->limit(5)->get()->map($row)->values(),
            'usage' => $this->usage($user),
        ]]);
    }

    /**
     * Com o excedente ligado, os envios continuam depois do limite: a faixa, que diz que ele acabou, não aparece, como no site.
     *
     * @return array{used: int, limit: int}|null
     */
    protected function usage(User $user): ?array
    {
        if (! $user->isAdmin() || ! $user->account || app(UsageBilling::class)->overageOn($user->account)) {
            return null;
        }
        $env = app(AccountUsage::class)->summary($user->account)['usage']['envelopes'] ?? null;
        if (! $env || $env['limit'] === null || (int) $env['limit'] <= 0) {
            return null;
        }

        return ['used' => (int) $env['used'], 'limit' => (int) $env['limit']];
    }
}
