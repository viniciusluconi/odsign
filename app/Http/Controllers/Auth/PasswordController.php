<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PasswordController extends Controller
{
    public function forgot(WhatsAppService $whatsapp): Response
    {
        return Inertia::render('Auth/ForgotPassword', ['status' => session('status'), 'whatsapp' => $whatsapp->ready('password_reset')]);
    }

    /**
     * Recuperação pelo WhatsApp: código de 6 dígitos no celular confirmado da conta. A resposta é sempre a mesma
     * (não revela quais e-mails existem nem se têm celular); o código certo leva à tela de nova senha.
     */
    public function sendWhatsApp(Request $request, WhatsAppCodes $codes, WhatsAppService $whatsapp)
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $email = mb_strtolower(trim($data['email']));
        $request->session()->put('password.whatsapp_email', $email);
        $user = User::where('email', $email)->where('status', 'active')->first();
        if ($user && $user->phone && $user->phone_verified_at && $whatsapp->ready('password_reset')) {
            try {
                $codes->send('password', $user, $user->phone, ['account_id' => $user->account_id, 'user_id' => $user->id]);
            } catch (RuntimeException) {
                // Mesma tela de sempre: a falha (intervalo de reenvio, limite ou envio) fica no histórico do Superadmin.
            }
        }

        return redirect()->route('password.code');
    }

    public function codeForm(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('password.whatsapp_email');
        if (! $email) {
            return redirect()->route('password.request');
        }

        return Inertia::render('Auth/PasswordCode', ['email' => $email, 'ttl' => WhatsAppCodes::TTL_MINUTES, 'resendIn' => WhatsAppCodes::RESEND_SECONDS]);
    }

    public function verifyCode(Request $request, WhatsAppCodes $codes)
    {
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        $email = $request->session()->get('password.whatsapp_email');
        $user = $email ? User::where('email', $email)->where('status', 'active')->first() : null;
        try {
            if (! $user) {
                throw new RuntimeException('invalid');
            }
            $codes->verify('password', $user, (string) $request->input('code'));
        } catch (RuntimeException) {
            return back()->withErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }
        $request->session()->forget('password.whatsapp_email');

        return redirect()->route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);
    }

    public function sendLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Mesma resposta sempre, para não revelar quais e-mails existem.
        return back()->with('status', 'Se o e-mail estiver cadastrado, você receberá um link para criar uma nova senha.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', ['token' => $token, 'email' => $request->query('email', '')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Senha alterada. Entre com a nova senha.')
            : back()->withErrors(['email' => 'Link inválido ou expirado. Solicite outro.']);
    }
}
