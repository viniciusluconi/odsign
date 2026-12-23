<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\LoginController;
use App\Jobs\DeliverWebhook;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\OauthConnection;
use App\Models\User;
use App\Models\UserIdentity;
use App\Models\UserSignature;
use App\Models\Webhook;
use App\Services\Ai\AiReadings;
use App\Services\Auth\EmailChanges;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\PasswordLinks;
use App\Services\Auth\TwoFactor;
use App\Services\Auth\UserSessions;
use App\Services\Docs\OpenApiSpec;
use App\Services\Erasure;
use App\Services\Help\HelpCenter;
use App\Services\Marketing\ConversionDestinations;
use App\Services\Notifier;
use App\Services\OAuth\OAuthConnections;
use App\Services\OAuth\OAuthServer;
use App\Services\PhoneVerification;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Support\ListPage;
use App\Support\NameSearch;
use App\Support\OutboundUrl;
use App\Support\Phone;
use App\Support\RecentPassword;
use App\Support\TaxId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    // ---------------------------------------------------------------- perfil
    /** Perfil: dados pessoais (com a foto), celular e medição de anúncios. Assinatura e Segurança têm páginas próprias. */
    public function profile(Request $request): Response
    {
        $u = $request->user();

        return Inertia::render('Settings/Profile', [
            'profile' => ['name' => $u->name, 'email' => $u->email, 'timezone' => $u->timezone],
            // Troca do e-mail de login (janela Alterar e-mail): o endereço novo fica pendente até o código enviado a ele.
            'emailChange' => ['pending' => EmailChanges::pending($u)],
            // Celular: trocar pede código no novo número (WhatsApp ou SMS); sem canal configurado, edita direto (sem confirmação).
            'phone' => ['number' => $u->phone, 'formatted' => Phone::format($u->phone), 'verified' => (bool) $u->phone_verified_at, 'whatsapp' => app(PhoneVerification::class)->available()],
            'timezones' => ['America/Sao_Paulo', 'America/Manaus', 'America/Belem', 'America/Fortaleza', 'America/Recife', 'America/Cuiaba', 'America/Rio_Branco', 'America/Noronha', 'UTC', 'Europe/Lisbon'],
            // Medição de anúncios: a oposição ao envio das conversões ao Google Ads, só quando ele está ligado (ou já se opôs).
            'ads' => ConversionDestinations::anyEnabled() || $u->ad_tracking_opt_out_at ? ! $u->ad_tracking_opt_out_at : null,
            'impersonating' => $request->session()->has('impersonator_id'),
        ]);
    }

    /** Assinatura: a assinatura guardada, usada nos documentos que a pessoa assina. */
    public function signature(Request $request): Response
    {
        $u = $request->user();
        $sig = $u->defaultSignature();

        return Inertia::render('Settings/Signature', [
            'name' => $u->name,
            'signature' => $sig ? ['full_name' => $sig->full_name, 'initials' => $sig->initials, 'type' => $sig->type, 'image' => $this->dataUri($sig->signature_path)] : null,
        ]);
    }

    /** Segurança: as formas de entrar (e-mail e senha, Google, código por SMS) e a troca da senha. */
    public function security(Request $request): Response
    {
        $u = $request->user();

        return Inertia::render('Settings/Security', [
            'email' => $u->email,
            'impersonating' => $request->session()->has('impersonator_id'),
            'logins' => $this->logins($u),
            // Verificação em duas etapas: a ativação em andamento (QR Code ou o código pelo WhatsApp) e os códigos de
            // recuperação, só logo depois de gerados (uma vez).
            'twoFactor' => [
                'enabled' => TwoFactor::enabled($u),
                // Forma em uso (app autenticador ou WhatsApp) e o celular do WhatsApp (o em uso ou o que pode ser escolhido).
                'method' => TwoFactor::method($u),
                'phone' => TwoFactor::destination($u) ?? ($u->phone && $u->phone_verified_at ? Phone::mask((string) $u->phone) : null),
                'whatsapp_available' => app(TwoFactor::class)->whatsappAvailable($u),
                // O app autenticador vai também para o Firebase (pede a senha na ativação) e se já está nele.
                'firebase' => app(TwoFactor::class)->firebaseWanted($u),
                'in_firebase' => TwoFactor::inFirebase($u),
                'required' => TwoFactor::required($u),
                'confirmed_at' => $u->two_factor_confirmed_at?->toIso8601String(),
                'codes_left' => app(TwoFactor::class)->recoveryCodesLeft($u),
                'setup' => app(TwoFactor::class)->setup($request, $u),
                'recovery_codes' => $request->session()->get('two_factor_codes'),
            ],
        ]);
    }

    /** Formas de entrar do perfil: Google (vínculo) e código por SMS (quando vale para a pessoa). */
    protected function logins(User $u): array
    {
        $google = $u->identities()->where('provider', UserIdentity::GOOGLE)->first();

        return [
            'google' => $google || (app(GoogleOAuth::class)->configured() && feature('login.google', $u)) ? ['email' => $google?->email, 'linked_at' => $google?->linked_at?->toIso8601String()] : null,
            'sms' => LoginController::smsAllowed($u, app(SmsService::class)) ? Phone::mask($u->phone) : null,
        ];
    }

    /** Desvincula o Google (vale na hora, sem Desfazer, como revogar um token). Não vale no "acessar como". */
    public function unlinkGoogle(Request $request)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O vínculo é da própria pessoa: não pode ser desfeito no "acessar como".');
        $u = $request->user();
        $identity = $u->identities()->where('provider', UserIdentity::GOOGLE)->first();
        if ($identity) {
            $identity->delete();
            ActivityLog::record('google_unlinked', $u, [], $u->activityLabel().' ('.$identity->email.')');
        }

        return back()->with('success', 'Google desvinculado. Para entrar, use o e-mail e a senha (sem senha, crie uma em Alterar senha, pelo link por e-mail).');
    }

    /** Meu perfil › Medição de anúncios: a oposição ao envio das conversões ao Google Ads (vale para toda a conta da pessoa). */
    public function updateAdTracking(Request $request)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'A escolha é da própria pessoa: não pode ser alterada no "acessar como".');
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $u = $request->user();
        if ($enabled === (bool) $u->ad_tracking_opt_out_at) {
            $u->forceFill(['ad_tracking_opt_out_at' => $enabled ? null : now()])->save();
            ActivityLog::record('ad_tracking_changed', $u, ['enabled' => $enabled], $u->activityLabel().($enabled ? ' (medição ligada)' : ' (oposição registrada)'));
        }

        return back()->with('success', 'Preferência salva.');
    }

    protected function dataUri(?string $path): ?string
    {
        try {
            return $path ? 'data:image/png;base64,'.base64_encode(app(DocumentStorage::class)->get($path)) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Nome e fuso. O e-mail de login troca pela janela Alterar e-mail (requestEmailChange e confirmEmailChange). */
    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'timezone' => ['required', 'timezone'],
        ]);
        $request->user()->update($data);

        return back()->with('success', 'Perfil atualizado.');
    }

    /**
     * Pede a troca do e-mail de login (janela Alterar e-mail): confere a senha atual sempre e envia o código ao endereço
     * novo (EmailChanges). Nunca no "acessar como". Só maiúsculas e minúsculas trocam na hora (é a mesma caixa de entrada).
     */
    public function requestEmailChange(Request $request, EmailChanges $changes)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O e-mail de login é da própria pessoa: não pode ser alterado no "acessar como".');
        $u = $request->user();
        $request->merge(['email' => $request->string('email', '', true)->trim()->lower()->value()]);
        $data = $request->validate([
            'email' => ['required', 'email:filter', 'max:190', Rule::unique('users')->ignore($u->id)],
            'current_password' => ['required', 'string'],
        ], ['current_password.required' => 'Confirme com a sua senha atual.']);
        if (! auth()->guard()->getProvider()->validateCredentials($u, ['password' => $data['current_password']])) {
            throw ValidationException::withMessages(['current_password' => 'Senha atual incorreta.']);
        }
        $request->session()->put(RecentPassword::KEY, time());
        if (Notifier::sameEmail($data['email'], $u->email)) {
            throw ValidationException::withMessages(['email' => 'Este já é o seu e-mail de login.']);
        }
        if (! $changes->request($u, $data['email'])) {
            throw ValidationException::withMessages(['email' => 'Um código acabou de ser enviado. Aguarde um minuto para pedir de novo.']);
        }

        return back()->with('success', "Enviamos um código para {$data['email']}.");
    }

    /** Confirma a troca com o código enviado ao endereço novo. */
    public function confirmEmailChange(Request $request, EmailChanges $changes)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O e-mail de login é da própria pessoa: não pode ser alterado no "acessar como".');
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.required' => 'Digite o código de 6 dígitos.', 'code.digits' => 'O código tem 6 dígitos.']);
        $result = $changes->confirmCode($request->user(), $data['code']);
        if ($result === 'ok') {
            return back()->with('success', 'E-mail de login trocado. Use o novo endereço para entrar.');
        }
        throw ValidationException::withMessages(['code' => match ($result) {
            'wrong' => 'Código incorreto. Confira o e-mail e tente de novo.',
            'taken' => 'O novo e-mail passou a ser usado por outra pessoa. Peça a troca com outro endereço.',
            default => 'O código venceu ou foi substituído. Peça a troca de novo.',
        }]);
    }

    /** Cancela a troca de e-mail pendente (o código já enviado deixa de valer). */
    public function cancelEmailChange(Request $request, EmailChanges $changes)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O e-mail de login é da própria pessoa: não pode ser alterado no "acessar como".');
        $changes->cancel($request->user());

        return back()->with('success', 'Troca de e-mail cancelada. O login continua no e-mail atual.');
    }

    /** Celular sem confirmação: só quando nem o WhatsApp nem o SMS da plataforma enviam códigos (com eles, a troca exige o código). */
    public function updatePhone(Request $request)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O celular é da própria pessoa: não pode ser alterado no "acessar como".');
        abort_if(app(PhoneVerification::class)->available(), 422, 'Confirme o novo número pelo código enviado ao celular.');
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:30', Phone::rule()]], [], ['phone' => 'celular']);
        $request->user()->update(['phone' => Phone::normalize($data['phone'] ?? null)]);

        return back()->with('success', 'Celular atualizado.');
    }

    /** Troca da senha com a atual: este navegador continua, e os outros e os aparelhos entram de novo (UserSessions). */
    public function updatePassword(Request $request, UserSessions $sessions)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'A senha é da própria pessoa: não pode ser alterada no "acessar como".');
        $data = $request->validate([
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['current_password.current_password' => 'Senha atual incorreta.']);
        $request->user()->update(['password' => $data['password']]);
        $sessions->endOthers($request, $request->user());

        return back()->with('success', 'Senha alterada. Os outros navegadores e aparelhos precisam entrar de novo.');
    }

    /**
     * "Não sabe a senha atual?" (Alterar senha): o mesmo link do convite, no e-mail da pessoa, para criar uma nova sem a
     * atual (quem entrou pelo Google tem uma senha aleatória). Não vale no "acessar como": a senha é da própria pessoa.
     */
    public function sendOwnPasswordLink(Request $request, PasswordLinks $links)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'A senha é da própria pessoa: o link não pode ser pedido no "acessar como".');
        $u = $request->user();
        if (! $links->send($u, $u)) {
            return back()->with('error', 'Um link acabou de ser enviado para o seu e-mail. Aguarde um minuto para pedir de novo.');
        }

        return back()->with('success', "Enviamos para {$u->email} um link para criar uma nova senha. Ele vale por ".PasswordLinks::DAYS.' dias.');
    }

    public function saveSignature(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:style,draw,upload'],
            'full_name' => ['required', 'string', 'max:150'],
            'initials' => ['required', 'string', 'max:10'],
            'signature' => ['required', 'string'],
            'initials_image' => ['nullable', 'string'],
            'font' => ['nullable', 'string', 'max:50'],
        ], [], ['full_name' => 'nome completo', 'initials' => 'iniciais']);
        $invalid = ['signature' => 'Não conseguimos ler a imagem da assinatura (até 3 MB). Tente de novo ou use outra.'];
        $decode = fn ($d) => base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $d), true);
        $sig = $decode($data['signature']);
        if (! $sig || strlen($sig) > 3 * 1024 * 1024 || ! @imagecreatefromstring($sig)) {
            throw ValidationException::withMessages($invalid);
        }
        $raw = ! empty($data['initials_image']) ? $decode($data['initials_image']) : null;
        // Rubrica também precisa ser imagem válida: vai para o PDF final (TCPDF) e não pode quebrar a conclusão.
        if ($raw && (strlen($raw) > 3 * 1024 * 1024 || ! @imagecreatefromstring($raw))) {
            throw ValidationException::withMessages($invalid);
        }
        UserSignature::replace($request->user(), $data, $sig, $raw);

        return back()->with('success', 'Assinatura salva.');
    }

    // ---------------------------------------------------------------- dados da empresa (a conta e os padrões dos envelopes)
    public function account(Request $request): Response
    {
        $a = $request->user()->account;

        return Inertia::render('Settings/Account', [
            'account' => [
                'name' => $a->name,
                'document' => $a->document,
                'email' => $a->email,
                'plan' => $a->plan?->name,
                'reminders' => ['enabled' => (bool) $a->setting('reminders.enabled', true), 'delay' => (int) $a->setting('reminders.delay', 1), 'frequency' => (int) $a->setting('reminders.frequency', 2)],
                'expiration' => ['enabled' => (bool) $a->setting('expiration.enabled', true), 'days' => (int) $a->setting('expiration.days', 120), 'warn' => (int) $a->setting('expiration.warn', 3)],
                // Preencher com IA: o administrador desliga as opções com IA para a conta inteira (quem não aceita mandar
                // documentos à Anthropic). A opção só aparece com a IA disponível na plataforma.
                'ai' => ['enabled' => (bool) $a->setting(AiReadings::ACCOUNT_SETTING, true)],
            ],
            'aiAvailable' => feature(AiReadings::FEATURE) && AiReadings::integration() !== null,
        ]);
    }

    public function updateAccount(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'document' => ['nullable', 'string', 'max:30', TaxId::rule()],
            'email' => ['nullable', 'email:filter', 'max:190'],
            'reminders.enabled' => ['boolean'],
            'reminders.delay' => ['integer', 'min:1', 'max:60'],
            'reminders.frequency' => ['integer', 'min:1', 'max:60'],
            'expiration.enabled' => ['boolean'],
            'expiration.days' => ['integer', 'min:1', 'max:365'],
            'expiration.warn' => ['integer', 'min:0', 'max:60'],
            'ai.enabled' => ['boolean'],
        ]);
        $a = $request->user()->account;
        $a->update([
            'name' => $data['name'], 'document' => filled($data['document'] ?? null) ? TaxId::format($data['document']) : null, 'email' => $data['email'] ?? null,
            // O aviso de abertura saiu daqui: é só a preferência de cada remetente (Preferências de notificação).
            'settings' => array_merge($a->settings ?? [], [
                'reminders' => $data['reminders'] ?? [],
                'expiration' => $data['expiration'] ?? [],
                'ai' => ['enabled' => (bool) ($data['ai']['enabled'] ?? $a->setting(AiReadings::ACCOUNT_SETTING, true))],
            ]),
        ]);

        return back()->with('success', 'Dados da empresa salvos.');
    }

    // ---------------------------------------------------------------- usuários da conta
    public function users(Request $request): Response
    {
        $q = User::where('account_id', $request->user()->account_id);
        $total = $q->count();
        if (($s = NameSearch::typed($request)) !== '') {
            $q->search($s);
        }
        $page = ListPage::of($q->orderBy('name')->orderBy('id'));

        return Inertia::render('Settings/Users', [
            'users' => [
                'data' => collect($page->items())->map(fn (User $u) => $u->only(['id', 'name', 'email', 'phone', 'role', 'status', 'last_login_at']) + [
                    'avatar_url' => $u->avatarUrl(),
                    'phone_verified' => (bool) $u->phone_verified_at,
                    // Quem ainda não entrou: o último convite e se o link dele ainda vale (PasswordLinks::DAYS).
                    'invited_at' => $u->invited_at?->toIso8601String(),
                    'invite' => PasswordLinks::inviteStatus($u),
                ])->all(),
                'meta' => ListPage::meta($page),
            ],
            // Quantos a conta tem, também durante uma pesquisa: é o número que conta no limite do plano.
            'total' => $total,
            'filters' => ['q' => $s],
            'roles' => User::ROLES,
            'limit' => $request->user()->account->limit('max_users'),
            'linkDays' => PasswordLinks::DAYS,
        ]);
    }

    /**
     * Convidar usuário: só nome, e-mail e papel. A pessoa recebe por e-mail o convite com o link para criar a própria
     * senha (PasswordLinks) e, se a plataforma exigir, confirma o celular no primeiro acesso.
     */
    public function storeUser(Request $request, PasswordLinks $links)
    {
        $account = $request->user()->account;
        $limit = $account->limit('max_users');
        if ($limit !== null && $account->users()->count() >= $limit) {
            return back()->with('error', "Limite de {$limit} usuários do plano atingido.");
        }
        // O e-mail é o login e o destino do convite: sem espaços e em minúsculas.
        $request->merge(['email' => $request->string('email', '', true)->trim()->lower()->value()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:filter', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);
        // Senha aleatória até a pessoa criar a dela pelo link do convite (ninguém a conhece).
        $user = User::create($data + ['account_id' => $account->id, 'status' => 'active', 'password' => Str::random(40)]);
        $links->send($user, $request->user());

        return back()->with('success', "Convite enviado para {$user->email}.");
    }

    /** Só usuários da própria conta. Quem é da equipe do ODSign é gerenciado em Equipe, no Superadmin, também quando está nela. */
    protected function authorizeManaging(Request $request, User $user): void
    {
        abort_unless($user->account_id === $request->user()->account_id, 404);
        abort_if($user->is_superadmin && ! $request->user()->is_superadmin, 403, 'Esta pessoa é da equipe do ODSign e é gerenciada em Superadmin › Equipe.');
    }

    /**
     * Nome, papel, situação e contatos de um usuário da conta. O e-mail de login e o celular são canais de entrada e de
     * recuperação da senha: os próprios trocam só em Meu perfil, e ninguém os troca no "acessar como". O e-mail de outra
     * pessoa só vale depois que ela confirma pelo link enviado a ele (EmailChanges); o do convite que ninguém aceitou é
     * corrigido na hora, porque só entra quem abrir o link do convite, que sai de novo para o endereço certo.
     */
    public function updateUser(Request $request, User $user, EmailChanges $changes, PasswordLinks $links)
    {
        $this->authorizeManaging($request, $user);
        $request->merge(['email' => $request->string('email', '', true)->trim()->lower()->value()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            // O endereço já guardado passa como está: bloquear alguém não depende de corrigi-lo.
            'email' => ['required', $request->input('email') === $user->email ? 'string' : 'email:filter', 'max:190', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'status' => ['required', 'in:active,blocked'],
            'phone' => ['nullable', 'string', 'max:30', Phone::rule()],
        ], [], ['phone' => 'celular']);
        $self = $user->id === $request->user()->id;
        if ($self && ($data['role'] !== 'admin' || $data['status'] !== 'active')) {
            return back()->with('error', 'Você não pode remover seu próprio acesso de administrador.');
        }
        $email = Notifier::sameEmail($data['email'], $user->email) ? null : $data['email'];
        if (array_key_exists('phone', $data)) {
            $data['phone'] = Phone::normalize($data['phone']);
        }
        $phone = array_key_exists('phone', $data) && $data['phone'] !== $user->phone;
        abort_if(($email || $phone) && $request->session()->has('impersonator_id'), 403, 'O e-mail de login e o celular são da própria pessoa: não podem ser alterados no "acessar como".');
        if ($self && ($email || $phone)) {
            throw ValidationException::withMessages(array_filter([
                'email' => $email ? 'Troque o seu e-mail de login em Meu perfil.' : null,
                'phone' => $phone ? 'Troque o seu celular em Meu perfil.' : null,
            ]));
        }
        $message = 'Usuário atualizado.';
        if ($email && ($user->last_login_at || $user->email_verified_at)) {
            if ($data['status'] !== 'active') {
                throw ValidationException::withMessages(['email' => 'Usuário bloqueado não confirma o e-mail novo. Desbloqueie antes de trocar.']);
            }
            if (! $changes->request($user, $email, $request->user())) {
                throw ValidationException::withMessages(['email' => 'Um pedido de troca acabou de ser enviado. Aguarde um minuto para enviar outro.']);
            }
            unset($data['email']);
            $message .= " Enviamos um link para {$email}: o e-mail de login muda quando a pessoa confirmar.";
        }
        // A senha é só da pessoa: no lugar de defini-la, o administrador envia o link para criar uma nova.
        $user->update($data);
        if ($email && isset($data['email'])) {
            $message .= ' '.$links->reinvite($user, $request->user());
        }

        return back()->with('success', $message);
    }

    /** Reenviar convite (quem nunca entrou) ou "Enviar link para criar nova senha" (quem já entrou). */
    public function sendPasswordLink(Request $request, User $user, PasswordLinks $links)
    {
        $this->authorizeManaging($request, $user);
        if ($user->status !== 'active') {
            return back()->with('error', 'Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.');
        }
        $invite = PasswordLinks::isInvite($user);
        if (! $links->send($user, $request->user())) {
            return back()->with('error', "Um link acabou de ser enviado para {$user->email}. Aguarde um minuto para enviar de novo.");
        }

        return back()->with('success', $invite ? "Convite reenviado para {$user->email}." : "Link para criar nova senha enviado para {$user->email}.");
    }

    /** Exclusão definitiva: os envelopes, modelos e pastas do usuário passam para quem excluiu (Erasure::user). */
    public function destroyUser(Request $request, User $user, Erasure $erasure)
    {
        $this->authorizeManaging($request, $user);
        abort_if($user->id === $request->user()->id, 422, 'Você não pode excluir a si mesmo.');
        // Só os desta conta passam para quem exclui: os que a pessoa deixou em outra ficam com o administrador de lá.
        $moved = Envelope::withoutGlobalScopes()->where('sender_id', $user->id)->where('account_id', $user->account_id)->exists();
        try {
            $erasure->user($user, $request->user());
        } catch (ValidationException) {
            // O motivo traz o nome da outra conta, que é da equipe do ODSign, e não deste administrador.
            return back()->with('error', "{$user->name} tem envelopes em outra conta. Bloqueie o acesso e fale com o atendimento para excluir.");
        }

        return back()->with('success', $moved ? "Usuário excluído. Os envelopes e modelos de {$user->name} passaram para você." : 'Usuário excluído.');
    }

    // ---------------------------------------------------------------- API: tokens e webhooks
    /**
     * Conta dona da API (tokens e webhooks): sempre a do usuário. Sem conta (ex.: Superadmin da plataforma) não há API:
     * um token sem conta passaria sem o escopo do tenant e alcançaria os envelopes de todas as contas.
     */
    protected function apiAccountId(Request $request, ?Webhook $webhook = null): int
    {
        $accountId = (int) $request->user()->account_id;
        abort_unless($accountId, 403, 'A API e os webhooks pertencem a uma conta.');
        abort_if($webhook && (int) $webhook->account_id !== $accountId, 404);

        return $accountId;
    }

    /** Volta para a página da API na aba certa (sem depender do Referer). */
    protected function toApi(string $tab = 'tokens'): RedirectResponse
    {
        return to_route('settings.api', $tab === 'tokens' ? [] : ['tab' => $tab]);
    }

    /**
     * Configurações › API: aba Tokens (tokens pessoais de acesso à API REST: cada um age em nome de quem o criou, com o
     * mesmo papel), aba Webhooks (da conta, só com a funcionalidade `webhooks`; sem ela, a aba não aparece e as rotas de
     * escrita recusam) e aba Aplicativos conectados (OAuth, em qualquer plano). A aba vem de `?tab=webhooks` ou
     * `?tab=aplicativos`. Token e segredo novos chegam uma única vez, pela sessão.
     */
    public function api(Request $request): Response
    {
        $user = $request->user();
        $accountId = $this->apiAccountId($request);
        $webhooks = feature('webhooks', $user);

        $tab = $request->query('tab');

        return Inertia::render('Settings/Api', [
            'tab' => match (true) {
                $webhooks && $tab === 'webhooks' => 'webhooks',
                $tab === 'aplicativos' => 'aplicativos',
                default => 'tokens',
            },
            'apiUrl' => rtrim((string) config('app.url'), '/').'/api/v1',
            'tokens' => ApiToken::personal()->where('user_id', $user->id)->latest()->latest('id')->get()->map(fn (ApiToken $t) => [
                'id' => $t->id, 'name' => $t->name, 'created_at' => $t->created_at?->toIso8601String(), 'last_used_at' => $t->last_used_at?->toIso8601String(),
            ]),
            'newToken' => session('newToken'),
            'webhooks' => $webhooks ? Webhook::where('account_id', $accountId)->with(['deliveries' => fn ($q) => $q->limit(10)])->latest()->get()->map(fn (Webhook $w) => [
                'id' => $w->id, 'url' => $w->url, 'events' => $w->events, 'active' => $w->active,
                'deliveries' => $w->deliveries->map(fn ($d) => ['id' => $d->id, 'event' => $d->event, 'status_code' => $d->status_code, 'attempts' => $d->attempts, 'error' => $d->error, 'delivered_at' => $d->delivered_at?->toIso8601String(), 'created_at' => $d->created_at?->toIso8601String()]),
            ]) : null,
            // Mesmo texto da referência da API e do guia de webhooks.
            'events' => array_map(fn (string $e) => ['key' => $e, 'description' => OpenApiSpec::EVENT_DESCRIPTIONS[$e] ?? null], Webhook::EVENTS),
            'newSecret' => $webhooks ? session('newWebhookSecret') : null,
            // Aplicativos conectados (OAuth): quem conectou, quando, as permissões e o último uso.
            'connections' => OauthConnection::where('account_id', $accountId)->whereNull('revoked_at')->with(['client', 'user'])->latest()->latest('id')->get()->map(fn (OauthConnection $c) => [
                'id' => $c->id,
                'app' => ['name' => $c->client?->name, 'logo_url' => $c->client?->logo_url, 'homepage_url' => $c->client?->homepage_url],
                'connected_by' => $c->user?->name,
                'connected_at' => $c->created_at?->toIso8601String(),
                'last_used_at' => $c->last_used_at?->toIso8601String(),
                'scopes' => collect($c->scopes ?? [])->filter(fn ($s) => isset(OAuthServer::SCOPES[$s]))->map(fn ($s) => ['key' => $s, 'label' => OAuthServer::SCOPES[$s]['label']])->values(),
            ]),
            'webhookTimeout' => min(60, max(1, (int) config('services.webhooks.timeout', 10))),
            // Referência da API, no site, e os guias da central de ajuda, que são nulos com ela desligada.
            'docs' => [
                'reference' => HelpCenter::apiReference(), 'quickstart' => HelpCenter::article('inicio-rapido-da-api'), 'token' => HelpCenter::article('token-de-api'),
                'webhooks' => HelpCenter::article('webhooks'), 'signature' => HelpCenter::article('validar-webhooks'), 'events' => HelpCenter::apiReference('eventos'),
            ],
        ]);
    }

    public function storeToken(Request $request)
    {
        $this->apiAccountId($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:60']], [], ['name' => 'nome do token']);
        [, $plain] = ApiToken::issue($request->user(), $data['name']);

        // Token exibido uma única vez, num aviso fixo da página (não em toast, que some antes de copiar).
        return $this->toApi()->with('success', 'Token criado. Copie agora: ele não será exibido de novo.')->with('newToken', $plain);
    }

    /**
     * Desconectar um aplicativo (OAuth): os tokens dele deixam de valer na hora, sem Desfazer, e ele é avisado
     * (connection.revoked) para apagar as credenciais. Para voltar, conecte de novo pelo aplicativo.
     */
    public function destroyConnection(Request $request, OauthConnection $oauthConnection, OAuthConnections $connections)
    {
        abort_unless((int) $oauthConnection->account_id === $this->apiAccountId($request), 404);
        $name = $oauthConnection->client?->name ?? 'Aplicativo';
        $connections->revoke($oauthConnection, 'admin', $request->user());

        return $this->toApi('aplicativos')->with('success', "{$name} desconectado. Ele não acessa mais a conta.");
    }

    /** Revogar vale na hora e sem Desfazer: um token revogado por vazamento não pode voltar. Só os próprios tokens. */
    public function destroyToken(Request $request, ApiToken $apiToken)
    {
        abort_unless((int) $apiToken->user_id === (int) $request->user()->id, 404);
        $apiToken->delete();

        return $this->toApi()->with('success', "Token \"{$apiToken->name}\" revogado. Ele não acessa mais a API.");
    }

    /** @return array<string, mixed> */
    protected function webhookRules(): array
    {
        return [
            // URL pública http/https (sem localhost, IPs privados, metadados de nuvem nem usuário/senha): proteção contra SSRF.
            'url' => ['bail', 'required', 'string', 'max:255', 'url:http,https', function (string $attribute, mixed $value, \Closure $fail) {
                if ($problem = OutboundUrl::problem((string) $value)) {
                    $fail($problem);
                }
            }],
            'events' => ['required', 'array', 'min:1', 'max:'.count(Webhook::EVENTS)],
            'events.*' => ['string', 'distinct', Rule::in(Webhook::EVENTS)],
        ];
    }

    public function storeWebhook(Request $request)
    {
        $accountId = $this->apiAccountId($request);
        $data = $request->validate($this->webhookRules(), [], ['url' => 'URL', 'events' => 'eventos']);
        $secret = 'whsec_'.Str::random(32);
        Webhook::create(['url' => $data['url'], 'events' => array_values($data['events']), 'account_id' => $accountId, 'secret' => $secret, 'active' => true]);

        // Segredo exibido uma única vez, num aviso fixo da página (não em toast, que some antes de copiar).
        return $this->toApi('webhooks')->with('success', 'Webhook criado. Copie o segredo agora: ele não será exibido de novo.')->with('newWebhookSecret', $secret);
    }

    public function updateWebhook(Request $request, Webhook $webhook)
    {
        $this->apiAccountId($request, $webhook);
        $data = $request->validate($this->webhookRules() + ['active' => ['boolean']], [], ['url' => 'URL', 'events' => 'eventos']);
        $webhook->update(['url' => $data['url'], 'events' => array_values($data['events'])] + (array_key_exists('active', $data) ? ['active' => (bool) $data['active']] : []));

        return $this->toApi('webhooks')->with('success', 'Webhook atualizado.');
    }

    public function destroyWebhook(Request $request, Webhook $webhook)
    {
        $this->apiAccountId($request, $webhook);
        $webhook->delete();

        return $this->toApi('webhooks')->with('success', 'Webhook excluído.');
    }

    public function testWebhook(Request $request, Webhook $webhook)
    {
        $this->apiAccountId($request, $webhook);
        $d = $webhook->deliveries()->create(['event' => 'test.ping', 'payload' => ['event' => 'test.ping', 'sent_at' => now()->toIso8601String()]]);
        DeliverWebhook::dispatchSync($d->id);
        $d->refresh();

        return $this->toApi('webhooks')->with($d->delivered_at ? 'success' : 'error', $d->delivered_at ? "Teste entregue (HTTP {$d->status_code})." : 'Falha no teste: '.($d->error ?? 'sem resposta'));
    }
}
