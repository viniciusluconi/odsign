<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\PasswordLinks;
use App\Services\Auth\UserSessions;
use App\Services\PhoneVerification;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Verification\VerificationCodes;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PasswordController extends Controller
{
    public function forgot(PhoneVerification $verification): Response
    {
        $channels = $verification->channels('password_reset');

        $sms = in_array('sms', $channels, true);

        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'), 'whatsapp' => in_array('whatsapp', $channels, true), 'sms' => $sms,
            // reCAPTCHA do código por SMS pelo Firebase (FirebasePhoneAuth::SERVER_PURPOSES); null: sai do servidor.
            'captcha' => $sms ? app(FirebasePhoneAuth::class)->captchaConfig('password') : null,
        ]);
    }

    /**
     * Recuperação pelo celular (WhatsApp ou SMS): código de 6 dígitos no celular confirmado da conta. A resposta é
     * sempre a mesma (não revela quais e-mails existem nem se têm celular); o código certo leva à tela de nova senha.
     */
    public function sendWhatsApp(Request $request, PhoneVerification $verification)
    {
        return $this->sendCode($request, $verification, 'whatsapp');
    }

    public function sendSms(Request $request, PhoneVerification $verification)
    {
        return $this->sendCode($request, $verification, 'sms');
    }

    protected function sendCode(Request $request, PhoneVerification $verification, string $channel): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $email = mb_strtolower(trim($data['email']));
        $request->session()->put('password.whatsapp_email', $email);
        $request->session()->put('password.channel', $channel);
        $user = User::where('email', $email)->where('status', 'active')->first();
        // O Superadmin recupera a senha só pelo link no e-mail: quem tomar o chip dele não chega à plataforma.
        if ($user && ! $user->is_superadmin && $user->phone && $user->phone_verified_at && in_array($channel, $verification->channels('password_reset'), true)) {
            try {
                $verification->codes($channel)->send('password', $user, $user->phone, ['account_id' => $user->account_id, 'user_id' => $user->id]);
            } catch (RuntimeException) {
                // Mesma tela de sempre: a falha (intervalo de reenvio, limite ou envio) fica no histórico do Superadmin.
            }
        }

        return redirect()->route('password.code');
    }

    public function codeForm(Request $request, PhoneVerification $verification): Response|RedirectResponse
    {
        $email = $request->session()->get('password.whatsapp_email');
        if (! $email) {
            return redirect()->route('password.request');
        }

        $channel = $request->session()->get('password.channel', 'whatsapp');

        return Inertia::render('Auth/PasswordCode', [
            'email' => $email, 'channel' => $channel, 'ttl' => $verification->codes($channel)->ttl('password'), 'resendIn' => VerificationCodes::RESEND_SECONDS,
            // O canal de verdade diria se a conta existe: o texto cita a reserva sempre que ela pode entrar.
            'smsReserve' => $channel === 'whatsapp' && $verification->smsReserve('password_reset'),
            'captcha' => $channel === 'sms' ? app(FirebasePhoneAuth::class)->captchaConfig('password') : null,
        ]);
    }

    public function verifyCode(Request $request, PhoneVerification $verification)
    {
        $codes = $verification->codes($request->session()->get('password.channel', 'whatsapp'));
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        $email = $request->session()->get('password.whatsapp_email');
        $user = $email ? User::where('email', $email)->where('status', 'active')->first() : null;
        try {
            if (! $user || $user->is_superadmin) {
                throw new RuntimeException('invalid');
            }
            $codes->verify('password', $user, (string) $request->input('code'));
        } catch (RuntimeException) {
            return back()->withErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }
        $request->session()->forget(['password.whatsapp_email', 'password.channel']);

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

    /** Nova senha pelo link: todos os navegadores e aparelhos da pessoa entram de novo com ela (UserSessions). */
    public function reset(Request $request, UserSessions $sessions)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) use ($sessions) {
            $user->forceFill(['password' => $password])->save();
            $sessions->end($user);
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Senha alterada. Entre com a nova senha.')
            : back()->withErrors(['email' => 'Link inválido ou expirado. Solicite outro.']);
    }

    /**
     * Link para criar a senha (convite ou "Enviar link para criar nova senha", PasswordLinks): a mesma tela da nova
     * senha, com o e-mail fixo. Link vencido, já usado (a senha mudou), de usuário bloqueado ou excluído: a tela explica
     * e leva à recuperação de senha.
     */
    public function createForm(Request $request, int $user, string $stamp): Response
    {
        $target = $this->linkUser($request, $user, $stamp);

        return Inertia::render('Auth/ResetPassword', [
            'token' => '',
            'email' => $target?->email ?? '',
            'action' => $target ? $request->getRequestUri() : null,
            'invite' => $target ? PasswordLinks::isInvite($target) : false,
        ]);
    }

    public function create(Request $request, int $user, string $stamp, UserSessions $sessions): RedirectResponse
    {
        $target = $this->linkUser($request, $user, $stamp);
        if (! $target) {
            return back()->with('error', 'Este link para criar a senha não vale mais.');
        }
        $data = $request->validate(['password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        // A senha nova muda a marca do link: este e os demais links enviados deixam de valer. Abrir o link confirma o e-mail.
        $target->forceFill(['password' => $data['password'], 'email_verified_at' => $target->email_verified_at ?? now()])->save();
        // O link de Meu perfil abre com a pessoa conectada: o navegador dela continua, e os outros entram de novo.
        $sessions->endOthers($request, $target);
        event(new PasswordReset($target));
        if ($request->user()?->is($target)) {
            return redirect()->route('settings.security')->with('success', 'Senha criada. Os outros navegadores e aparelhos precisam entrar de novo.');
        }

        return redirect()->route('login', ['email' => $target->email])->with('status', 'Senha criada. Entre com o seu e-mail e a nova senha.');
    }

    /** Dono do link, se o link ainda vale: assinatura e prazo, marca da senha atual e usuário ativo. */
    protected function linkUser(Request $request, int $id, string $stamp): ?User
    {
        $user = User::query()->find($id);

        return $user && $user->status === 'active' && $request->hasValidRelativeSignature() && PasswordLinks::valid($user, $stamp) ? $user : null;
    }
}
