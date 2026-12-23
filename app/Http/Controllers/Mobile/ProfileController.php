<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\EmailChanges;
use App\Services\Auth\PasswordLinks;
use App\Services\Auth\TwoFactor;
use App\Services\Auth\UserSessions;
use App\Services\Notifier;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Meu perfil e Segurança no app do celular (16/12/2026, as regras de Configurações do site): o nome, a troca do e-mail de
 * login pelo código enviado ao endereço novo (sempre com a senha atual), a troca da senha e o link para criar uma senha
 * sem a atual. A verificação em duas etapas fica em TwoFactorController.
 */
class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => self::payload($request->user())]);
    }

    /** @return array<string, mixed> o perfil e o estado da Segurança */
    public static function payload(User $user): array
    {
        $twoFactor = app(TwoFactor::class);

        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ? Phone::format($user->phone) : null,
            'phone_verified' => (bool) $user->phone_verified_at,
            'email_change' => EmailChanges::pending($user),
            'two_factor' => [
                'enabled' => TwoFactor::enabled($user),
                'method' => TwoFactor::method($user),
                'phone' => TwoFactor::destination($user) ?? ($user->phone && $user->phone_verified_at ? Phone::mask((string) $user->phone) : null),
                'whatsapp_available' => $twoFactor->whatsappAvailable($user),
                'required' => TwoFactor::required($user),
                'codes_left' => $twoFactor->recoveryCodesLeft($user),
            ],
        ];
    }

    /** Nome (o fuso segue o do site). */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']], [], ['name' => 'nome']);
        $request->user()->update(['name' => trim($data['name'])]);

        return response()->json(['message' => 'Perfil atualizado.', 'data' => self::payload($request->user()->fresh())]);
    }

    /** Pede a troca do e-mail de login: confere a senha atual e envia o código ao endereço novo (EmailChanges). */
    public function requestEmail(Request $request, EmailChanges $changes): JsonResponse
    {
        $user = $request->user();
        $request->merge(['email' => $request->string('email', '', true)->trim()->lower()->value()]);
        $data = $request->validate([
            'email' => ['required', 'email:filter', 'max:190', Rule::unique('users')->ignore($user->id)],
            'current_password' => ['required', 'string'],
        ], ['current_password.required' => 'Confirme com a sua senha atual.', 'email.unique' => 'Este e-mail já é usado por outra conta.'], ['email' => 'e-mail']);
        if (! auth()->guard('web')->getProvider()->validateCredentials($user, ['password' => $data['current_password']])) {
            throw ValidationException::withMessages(['current_password' => 'Senha atual incorreta.']);
        }
        if (Notifier::sameEmail($data['email'], $user->email)) {
            throw ValidationException::withMessages(['email' => 'Este já é o seu e-mail de login.']);
        }
        if (! $changes->request($user, $data['email'])) {
            throw ValidationException::withMessages(['email' => 'Um código acabou de ser enviado. Aguarde um minuto para pedir de novo.']);
        }

        return response()->json(['message' => "Enviamos um código para {$data['email']}.", 'data' => self::payload($user->fresh())]);
    }

    /** Confirma a troca com o código enviado ao endereço novo. */
    public function confirmEmail(Request $request, EmailChanges $changes): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.required' => 'Digite o código de 6 dígitos.', 'code.digits' => 'O código tem 6 dígitos.']);
        $result = $changes->confirmCode($request->user(), $data['code']);
        if ($result !== 'ok') {
            throw ValidationException::withMessages(['code' => match ($result) {
                'wrong' => 'Código incorreto. Confira o e-mail e tente de novo.',
                'taken' => 'O novo e-mail passou a ser usado por outra pessoa. Peça a troca com outro endereço.',
                default => 'O código venceu ou foi substituído. Peça a troca de novo.',
            }]);
        }

        return response()->json(['message' => 'E-mail de login trocado. Use o novo endereço para entrar.', 'data' => self::payload($request->user()->fresh())]);
    }

    public function cancelEmail(Request $request, EmailChanges $changes): JsonResponse
    {
        $changes->cancel($request->user());

        return response()->json(['message' => 'Troca de e-mail cancelada.', 'data' => self::payload($request->user()->fresh())]);
    }

    /**
     * Troca da senha com a atual (mínimo de 6, Password::defaults): este aparelho continua, e os navegadores e os outros
     * aparelhos entram de novo (UserSessions). Com a sessão do Firebase, a nova vai em `firebase`, que o app guarda.
     */
    public function password(Request $request, UserSessions $sessions): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['current_password.required' => 'Digite a senha atual.', 'password.confirmed' => 'As senhas não conferem.'], ['password' => 'senha nova']);
        $user = $request->user();
        if (! auth()->guard('web')->getProvider()->validateCredentials($user, ['password' => $data['current_password']])) {
            throw ValidationException::withMessages(['current_password' => 'Senha atual incorreta.']);
        }
        $user->update(['password' => $data['password']]);
        $session = $sessions->endOthers($request, $user);

        return response()->json(['message' => 'Senha alterada. Os outros navegadores e aparelhos precisam entrar de novo.'] + ($session ? ['firebase' => $session] : []));
    }

    /** "Não sabe a senha atual?": o link para criar uma senha nova vai ao e-mail da pessoa (como no site). */
    public function passwordLink(Request $request, PasswordLinks $links): JsonResponse
    {
        $user = $request->user();
        if (! $links->send($user, $user)) {
            throw ValidationException::withMessages(['email' => 'Um link acabou de ser enviado para o seu e-mail. Aguarde um minuto para pedir de novo.']);
        }

        return response()->json(['message' => "Enviamos para {$user->email} um link para criar uma nova senha. Ele vale por ".PasswordLinks::DAYS.' dias.']);
    }
}
