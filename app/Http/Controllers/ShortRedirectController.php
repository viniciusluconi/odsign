<?php

namespace App\Http\Controllers;

use App\Mail\EnvelopeNotification;
use App\Models\Partner;
use App\Models\Setting;
use App\Services\Billing\Referrals;
use App\Services\Links\ShortUrls;
use App\Services\Notifier;
use App\Support\ShortLink;
use App\Support\SiteLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Domínio curto (ods.li, routes/short.php): cada endereço só leva a outro. Os do app não consultam nada; os dos clientes, só o destino
 * (ShortUrls::open). O que não abre mostra uma página do ODSign com o motivo. Nada aqui fica guardado de quem abriu o link.
 */
class ShortRedirectController extends Controller
{
    public function home(): RedirectResponse
    {
        return self::to(SiteLinks::url() ?? rtrim((string) config('app.url'), '/').'/');
    }

    /** O token não é conferido aqui: a página de assinatura já diz o que houve com o link. */
    public function signing(string $token): RedirectResponse
    {
        return self::to(Notifier::url('signing.show', $token));
    }

    public function referral(Request $request, string $code): RedirectResponse
    {
        return self::to(Referrals::address($code, self::campaign($request)));
    }

    public function partner(Request $request, string $code): RedirectResponse
    {
        return self::to(Partner::address($code, self::campaign($request)));
    }

    /** Link criado por um cliente. */
    public function open(Request $request, string $code, ShortUrls $urls): Response
    {
        [$url, $reason] = $urls->open($code);

        return $url !== null ? self::to($url) : $this->unavailable($request, $reason);
    }

    public function missing(Request $request): Response
    {
        return $this->unavailable($request, ShortUrls::MISSING);
    }

    /** @param  string  $reason  ShortUrls::MISSING, BLOCKED ou PAUSED */
    protected function unavailable(Request $request, string $reason): Response
    {
        $response = Inertia::render('ShortLink', [
            'reason' => $reason,
            'domain' => ShortLink::domain(),
            // Onde avisar um link suspeito: o endereço de Denunciar e-mail (Configurações gerais) ou o Fale conosco do site.
            'reportUrl' => EnvelopeNotification::link(Setting::get('mail.report_url')) ?? SiteLinks::contact(),
        ])->toResponse($request);

        return $response->setStatusCode($reason === ShortUrls::BLOCKED ? 410 : 404)->setCache(['no_store' => true, 'private' => true]);
    }

    /** O que mais veio no link (a campanha de uma indicação) segue para o site. @return array<string, string> */
    protected static function campaign(Request $request): array
    {
        return array_filter($request->query(), 'is_string');
    }

    /** Sem guardar no navegador: o destino de um link de cliente pode mudar, e o de um bloqueado não abre mais. */
    protected static function to(string $url): RedirectResponse
    {
        return redirect()->away($url)->setCache(['no_store' => true, 'private' => true]);
    }
}
