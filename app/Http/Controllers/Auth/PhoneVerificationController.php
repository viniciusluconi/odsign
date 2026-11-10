<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Confirmação do celular pelo WhatsApp: obrigatória no primeiro acesso (quando o Superadmin exige) e usada
 * também para trocar o número em Meu perfil. O número só é gravado depois do código certo.
 */
class PhoneVerificationController extends Controller
{
    public function show(Request $request, WhatsAppService $whatsapp, WhatsAppCodes $codes): Response
    {
        $user = $request->user();
        $pending = $codes->pending('phone', $user);

        return Inertia::render('Auth/VerifyPhone', [
            'phone' => $pending?->phone ?? $user->phone,
            'masked' => $pending ? Phone::mask($pending->phone) : null,
            'step' => $pending ? 'code' : 'phone',
            'resendIn' => $codes->cooldown('phone', $user),
            'available' => $whatsapp->ready('phone_verification'),
            // Troca de número (já confirmado) x confirmação exigida para liberar o app.
            'changing' => (bool) $user->phone_verified_at,
            'current' => $user->phone_verified_at ? Phone::format($user->phone) : null,
            'ttl' => WhatsAppCodes::TTL_MINUTES,
        ]);
    }

    public function send(Request $request, WhatsAppCodes $codes)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', Phone::rule()]], [], ['phone' => 'celular']);
        $user = $request->user();
        $phone = (string) Phone::normalize($data['phone']);
        if ($user->phone_verified_at && $user->phone === $phone) {
            return back()->withErrors(['phone' => 'Este número já está confirmado na sua conta.']);
        }
        try {
            $codes->send('phone', $user, $phone, ['account_id' => $user->account_id, 'user_id' => $user->id]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['phone' => $e->getMessage()]);
        }

        return back()->with('success', 'Código enviado pelo WhatsApp para '.Phone::mask($phone).'.');
    }

    public function verify(Request $request, WhatsAppCodes $codes)
    {
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        $user = $request->user();
        $changing = (bool) $user->phone_verified_at;
        try {
            $row = $codes->verify('phone', $user, (string) $request->input('code'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }
        $user->forceFill(['phone' => $row->phone, 'phone_verified_at' => now()])->save();

        return ($changing ? redirect()->route('settings.profile') : redirect()->intended(route('home')))
            ->with('success', $changing ? 'Celular alterado e confirmado.' : 'Celular confirmado. Tudo pronto!');
    }
}
