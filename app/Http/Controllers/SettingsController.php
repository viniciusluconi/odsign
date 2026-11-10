<?php

namespace App\Http\Controllers;

use App\Jobs\DeliverWebhook;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Storage\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    // ---------------------------------------------------------------- perfil
    public function profile(Request $request): Response
    {
        $u = $request->user();
        $sig = $u->defaultSignature();

        return Inertia::render('Settings/Profile', [
            'profile' => ['name' => $u->name, 'email' => $u->email, 'timezone' => $u->timezone],
            'signature' => $sig ? ['full_name' => $sig->full_name, 'initials' => $sig->initials, 'type' => $sig->type, 'image' => $this->dataUri($sig->signature_path)] : null,
            'timezones' => ['America/Sao_Paulo', 'America/Manaus', 'America/Belem', 'America/Fortaleza', 'America/Recife', 'America/Cuiaba', 'America/Rio_Branco', 'America/Noronha', 'UTC', 'Europe/Lisbon'],
        ]);
    }

    protected function dataUri(?string $path): ?string
    {
        try {
            return $path ? 'data:image/png;base64,'.base64_encode(app(DocumentStorage::class)->get($path)) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function updateProfile(Request $request)
    {
        $u = $request->user();
        $u->update($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($u->id)],
            'timezone' => ['required', 'timezone'],
        ]));

        return back()->with('success', 'Perfil atualizado.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['current_password.current_password' => 'Senha atual incorreta.']);
        $request->user()->update(['password' => $data['password']]);
        $request->session()->regenerate();

        return back()->with('success', 'Senha alterada.');
    }

    public function saveSignature(Request $request, DocumentStorage $storage)
    {
        $data = $request->validate([
            'type' => ['required', 'in:style,draw,upload'],
            'full_name' => ['required', 'string', 'max:150'],
            'initials' => ['required', 'string', 'max:10'],
            'signature' => ['required', 'string'],
            'initials_image' => ['nullable', 'string'],
            'font' => ['nullable', 'string', 'max:50'],
        ]);
        $u = $request->user();
        $base = "users/{$u->id}/signature-".Str::random(8);
        $decode = fn ($d) => base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $d), true);
        $sig = $decode($data['signature']);
        abort_if(! $sig || strlen($sig) > 3 * 1024 * 1024 || ! @imagecreatefromstring($sig), 422, 'Imagem inválida.');
        $storage->put("{$base}.png", $sig);
        $ini = null;
        if (! empty($data['initials_image']) && ($raw = $decode($data['initials_image']))) {
            $storage->put("{$base}-initials.png", $raw);
            $ini = "{$base}-initials.png";
        }
        $u->signatures()->update(['is_default' => false]);
        $u->signatures()->create(['full_name' => $data['full_name'], 'initials' => $data['initials'], 'type' => $data['type'], 'font' => $data['font'] ?? null,
            'signature_path' => "{$base}.png", 'initials_path' => $ini, 'is_default' => true]);

        return back()->with('success', 'Assinatura salva.');
    }

    // ---------------------------------------------------------------- conta
    public function account(Request $request): Response
    {
        $a = $request->user()->account;

        return Inertia::render('Settings/Account', [
            'account' => [
                'name' => $a->name,
                'document' => $a->document,
                'email' => $a->email,
                'plan' => $a->plan?->name,
                'reminders' => ['enabled' => (bool) $a->setting('reminders.enabled', false), 'delay' => (int) $a->setting('reminders.delay', 1), 'frequency' => (int) $a->setting('reminders.frequency', 2)],
                'expiration' => ['enabled' => (bool) $a->setting('expiration.enabled', true), 'days' => (int) $a->setting('expiration.days', 120), 'warn' => (int) $a->setting('expiration.warn', 3)],
                'notify_viewed' => (bool) $a->setting('notify.viewed', true),
            ],
            'tokens' => ApiToken::where('user_id', $request->user()->id)->latest()->get(['id', 'name', 'last_used_at', 'created_at']),
            'newToken' => session('newToken'),
        ]);
    }

    public function updateAccount(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'reminders.enabled' => ['boolean'],
            'reminders.delay' => ['integer', 'min:1', 'max:60'],
            'reminders.frequency' => ['integer', 'min:1', 'max:60'],
            'expiration.enabled' => ['boolean'],
            'expiration.days' => ['integer', 'min:1', 'max:365'],
            'expiration.warn' => ['integer', 'min:0', 'max:60'],
            'notify_viewed' => ['boolean'],
        ]);
        $a = $request->user()->account;
        $a->update([
            'name' => $data['name'], 'document' => $data['document'] ?? null, 'email' => $data['email'] ?? null,
            'settings' => array_merge($a->settings ?? [], [
                'reminders' => $data['reminders'] ?? [],
                'expiration' => $data['expiration'] ?? [],
                'notify' => ['viewed' => (bool) ($data['notify_viewed'] ?? true)],
            ]),
        ]);

        return back()->with('success', 'Configurações da conta salvas.');
    }

    public function createToken(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        [, $plain] = ApiToken::issue($request->user(), $data['name']);

        return back()->with('success', 'Token criado. Copie agora — ele não será exibido de novo.')->with('newToken', $plain);
    }

    // ---------------------------------------------------------------- usuários da conta
    public function users(Request $request): Response
    {
        $q = User::where('account_id', $request->user()->account_id);
        if ($request->input('view') === 'deleted') {
            $q->onlyTrashed();
        }

        return Inertia::render('Settings/Users', [
            'users' => $q->orderBy('name')->get(['id', 'name', 'email', 'role', 'status', 'last_login_at', 'deleted_at']),
            'roles' => User::ROLES,
            'view' => $request->input('view', 'all'),
            'limit' => $request->user()->account->limit('max_users'),
        ]);
    }

    public function storeUser(Request $request)
    {
        $account = $request->user()->account;
        $limit = $account->limit('max_users');
        if ($limit !== null && $account->users()->count() >= $limit) {
            return back()->with('error', "Limite de {$limit} usuários do plano atingido.");
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['required', Password::defaults()],
        ]);
        User::create($data + ['account_id' => $account->id, 'status' => 'active', 'email_verified_at' => now()]);

        return back()->with('success', 'Usuário criado.');
    }

    public function updateUser(Request $request, User $user)
    {
        abort_unless($user->account_id === $request->user()->account_id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'status' => ['required', 'in:active,blocked'],
            'password' => ['nullable', Password::defaults()],
        ]);
        if ($user->id === $request->user()->id && ($data['role'] !== 'admin' || $data['status'] !== 'active')) {
            return back()->with('error', 'Você não pode remover seu próprio acesso de administrador.');
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);

        return back()->with('success', 'Usuário atualizado.');
    }

    public function destroyUser(Request $request, User $user)
    {
        abort_unless($user->account_id === $request->user()->account_id, 404);
        abort_if($user->id === $request->user()->id, 422, 'Você não pode excluir a si mesmo.');
        $user->delete();

        return back()->with('success', 'Usuário excluído.')->with('undo', ['url' => route('settings.users.restore', $user->id), 'label' => 'Desfazer']);
    }

    public function restoreUser(Request $request, User $user)
    {
        abort_unless($user->account_id === $request->user()->account_id, 404);
        $user->restore();

        return back()->with('success', 'Usuário restaurado.');
    }

    // ---------------------------------------------------------------- webhooks
    public function webhooks(): Response
    {
        return Inertia::render('Settings/Webhooks', [
            'webhooks' => Webhook::with(['deliveries' => fn ($q) => $q->limit(10)])->latest()->get()->map(fn (Webhook $w) => [
                'id' => $w->id, 'url' => $w->url, 'events' => $w->events, 'active' => $w->active,
                'secret_hint' => '••••'.substr((string) $w->secret, -4),
                'deliveries' => $w->deliveries->map(fn ($d) => ['id' => $d->id, 'event' => $d->event, 'status_code' => $d->status_code, 'attempts' => $d->attempts, 'error' => $d->error, 'created_at' => $d->created_at?->toIso8601String()]),
            ]),
            'events' => Webhook::EVENTS,
        ]);
    }

    public function storeWebhook(Request $request)
    {
        $data = $request->validate(['url' => ['required', 'url', 'max:500'], 'events' => ['required', 'array', 'min:1'], 'events.*' => [Rule::in(Webhook::EVENTS)]]);
        $secret = 'whsec_'.Str::random(32);
        Webhook::create($data + ['secret' => $secret, 'active' => true]);

        return back()->with('success', 'Webhook criado. Segredo: '.$secret.' (copie agora).');
    }

    public function updateWebhook(Request $request, Webhook $webhook)
    {
        $webhook->update($request->validate(['url' => ['required', 'url'], 'events' => ['required', 'array', 'min:1'], 'events.*' => [Rule::in(Webhook::EVENTS)], 'active' => ['boolean']]));

        return back()->with('success', 'Webhook atualizado.');
    }

    public function destroyWebhook(Webhook $webhook)
    {
        $webhook->delete();

        return back()->with('success', 'Webhook eliminado.');
    }

    public function testWebhook(Webhook $webhook)
    {
        $d = $webhook->deliveries()->create(['event' => 'test.ping', 'payload' => ['event' => 'test.ping', 'sent_at' => now()->toIso8601String()]]);
        DeliverWebhook::dispatchSync($d->id);
        $d->refresh();

        return back()->with($d->delivered_at ? 'success' : 'error', $d->delivered_at ? "Teste entregue (HTTP {$d->status_code})." : 'Falha no teste: '.($d->error ?? 'sem resposta'));
    }
}
