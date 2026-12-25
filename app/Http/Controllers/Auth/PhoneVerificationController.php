<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PhoneVerification;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Verification\VerificationCodes;
use App\Support\Phone;
use App\Support\RecentPassword;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Confirmação do celular pelo WhatsApp ou por SMS: obrigatória no primeiro acesso (quando o Superadmin exige) e
 * usada também para trocar o número em Meu perfil. O número só é gravado depois do código certo.
 */
class PhoneVerificationController extends Controller
{
    public function __construct(protected PhoneVerification $verification) {}

    /** Canal do código em andamento (o último usado nesta sessão) ou o primeiro disponível. */
    protected function channel(Request $request): ?string
    {
        return $this->verification->pick($request->session()->get('phone.channel'));
    }

    public function show(Request $request): Response
    {
        $user = $request->user();
        $channel = $this->channel($request);
        $codes = $channel ? $this->verification->codes($channel) : null;
        $pending = $codes?->pending('phone', $user);

        return Inertia::render('Auth/VerifyPhone', [
            'phone' => $pending?->phone ?? $user->phone,
            'masked' => $pending ? Phone::mask($pending->phone) : null,
            'step' => $pending ? 'code' : 'phone',
            'resendIn' => $codes?->cooldown('phone', $user) ?? 0,
            'available' => (bool) $channel,
            'channel' => $channel,
            // Por onde o código saiu: a reserva por SMS do WhatsApp por QR Code.
            'via' => $pending ? $codes->sentVia('phone', $user) : $channel,
            'channels' => collect($this->verification->channels())->map(fn ($c) => ['value' => $c, 'label' => PhoneVerification::LABELS[$c]])->values(),
            // Troca de número (já confirmado) x confirmação exigida para liberar o app.
            'changing' => (bool) $user->phone_verified_at,
            'current' => $user->phone_verified_at ? Phone::format($user->phone) : null,
            // Trocar o número confirmado (canal do código por SMS e da recuperação da senha) pede a senha atual.
            'passwordRequired' => $user->phone_verified_at && ! RecentPassword::fresh($request),
            'impersonating' => $request->session()->has('impersonator_id'),
            'ttl' => $codes?->ttl('phone') ?? VerificationCodes::TTL_MINUTES,
            // O navegador pede o SMS ao Firebase: a tela já baixa o SDK e abre as conexões com o Google.
            'firebase' => app(FirebasePhoneAuth::class)->available('phone'),
        ]);
    }

    public function send(Request $request)
    {
        // O celular é canal de entrada (código por SMS) e de recuperação da senha: é da própria pessoa.
        abort_if($request->session()->has('impersonator_id'), 403, 'O celular é da própria pessoa: não pode ser alterado no "acessar como".');
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30', Phone::rule()],
            'channel' => ['nullable', 'in:whatsapp,sms'],
        ], [], ['phone' => 'celular']);
        $user = $request->user();
        $phone = (string) Phone::normalize($data['phone']);
        if ($user->phone_verified_at && $user->phone === $phone) {
            return back()->withErrors(['phone' => 'Este número já está confirmado na sua conta.']);
        }
        if ($user->phone_verified_at) {
            RecentPassword::require($request);
        }
        $channel = $this->verification->pick($data['channel'] ?? $request->session()->get('phone.channel'));
        if (! $channel) {
            return back()->withErrors(['phone' => 'O envio de códigos está indisponível no momento. Tente de novo em alguns minutos.']);
        }
        $codes = $this->verification->codes($channel);
        try {
            $codes->send('phone', $user, $phone, ['account_id' => $user->account_id, 'user_id' => $user->id]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['phone' => $e->getMessage()]);
        }
        $request->session()->put('phone.channel', $channel);

        return back()->with('success', 'Código enviado '.($codes->sentVia('phone', $user) === 'sms' ? 'por SMS' : 'pelo WhatsApp').' para '.Phone::mask($phone).'.');
    }

    public function verify(Request $request)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'O celular é da própria pessoa: não pode ser alterado no "acessar como".');
        $request->validate(['code' => ['required', 'string', 'max:8192']], [], ['code' => 'código']);
        $user = $request->user();
        $changing = (bool) $user->phone_verified_at;
        $channel = $this->channel($request);
        try {
            if (! $channel) {
                throw new RuntimeException('Peça um código para continuar.');
            }
            $row = $this->verification->codes($channel)->verify('phone', $user, (string) $request->input('code'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }
        $user->forceFill(['phone' => $row->phone, 'phone_verified_at' => now()])->save();
        $request->session()->forget('phone.channel');

        return ($changing ? redirect()->route('settings.profile') : redirect()->intended(route('home')))
            ->with('success', $changing ? 'Celular alterado e confirmado.' : 'Celular confirmado. Tudo pronto!');
    }
}
