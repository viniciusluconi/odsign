{{--
    Template base de e-mail v1.1 (Identidade visual v2, docs/identidade-visual/08-email/odsign-email-base.html). 600 px,
    tabelas e estilos inline (compatível com Outlook/Gmail), adaptado para celular pela media query. Só cores da paleta:
    branco #FFFFFF, nanquim #0E132F, ultramar #2F4BE3, luz #8EA5FD, névoa #E9EEFF, grafite #575D6F, selo #098356,
    linha #E4E3E4 (+ as de apoio do handoff: #C9D2FA na frase de apoio, #2A3046 no texto e #F0EEF4 na divisória dos
    detalhes) e danger #EC004C só no status de recusa/anulação. Inter (27/11/2026) em todo o e-mail, inclusive no código
    e nos dados técnicos (algarismos tabulares, sem fonte monoespaçada). Todo texto vindo de usuários passa por {{ }} ou htmlLine().
    Cantos: o mesmo raio nos quatro (destaque, cartão, botão, caixas e ícones), sem o canto reto do modelo (17/11/2026).
--}}
@php
    // Inter (a do app) servida pelo app: os WOFF2 400, 500, 600 e 700 que o build do Vite publica como
    // entradas próprias (vite.config.ts). No cliente que não baixa fontes (Gmail, Outlook no Windows), ou sem o manifesto do
    // build, fica a Arial.
    $font = "'Inter', Arial, Helvetica, sans-serif";
    $webFonts = collect([400 => 'Inter-Regular', 500 => 'Inter-Medium', 600 => 'Inter-SemiBold', 700 => 'Inter-Bold'])
        ->map(fn ($file) => rescue(fn () => \Illuminate\Support\Facades\Vite::asset("resources/fonts/web/inter/{$file}.woff2"), null, false))
        ->filter();
    // Tons das linhas de detalhes: status em 700 na cor da situação; "mono" = dados técnicos (ID, hash) em 500 tabular.
    $tones = ['success' => 'color:#098356;font-weight:700;', 'danger' => 'color:#EC004C;font-weight:700;', 'mono' => 'font-weight:500;font-variant-numeric:tabular-nums;word-break:break-all;'];
    $hasCard = $fromName || $lines || $messages || $details;
    $beforeDetails = $fromName || $lines || $messages;
@endphp
<!doctype html>
<html lang="pt-BR" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $mailSubject }}</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->
<style>
@foreach ($webFonts as $weight => $url)
    @font-face { font-family: 'Inter'; src: url('{{ $url }}') format('woff2'); font-weight: {{ $weight }}; font-style: normal; ascent-override: 96.875%; descent-override: 24.121%; line-gap-override: 0%; }
@endforeach
    body { margin: 0 !important; padding: 0 !important; width: 100% !important; background: #FFFFFF; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
    table { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
    img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
    a { color: #2F4BE3; }
    a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; }
    @media only screen and (max-width: 620px) {
        .od-container { width: 100% !important; }
        .od-px { padding-left: 20px !important; padding-right: 20px !important; }
        .od-hero { padding: 32px 24px !important; }
        .od-card { padding: 24px !important; }
        .od-h1 { font-size: 22px !important; line-height: 30px !important; }
        .od-label { width: 112px !important; }
    }
</style>
</head>
<body style="margin:0;padding:0;background:#FFFFFF;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#FFFFFF;opacity:0;">{{ $preheader }}&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF;">
<tr><td align="center" style="padding:0;">
<table role="presentation" class="od-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;font-family:{{ $font }};color:#0E132F;">

    {{-- 1 · Cabeçalho: logo horizontal (296 × 65, exibida com 148 px) com link para a plataforma --}}
    <tr><td class="od-px" style="padding:40px 0 28px;">
        <a href="{{ $siteUrl }}" target="_blank" style="text-decoration:none;"><img src="{{ $logoUrl }}" width="148" alt="{{ $appName }}" style="display:block;width:148px;max-width:148px;height:auto;max-height:48px;border:0;"></a>
    </td></tr>

    {{-- 2 · Destaque: ícone do modelo, título, frase de apoio e botão principal (ou código) sobre nanquim --}}
    <tr><td class="od-px" style="padding:0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr><td class="od-hero" bgcolor="#0E132F" style="background:#0E132F;border-radius:16px;padding:40px;">
            <img src="{{ $iconUrl }}" width="56" height="56" alt="" style="display:block;width:56px;height:56px;border:0;">
            <h1 class="od-h1" style="margin:28px 0 0;font-family:{{ $font }};font-size:26px;line-height:34px;font-weight:600;letter-spacing:-0.3px;color:#FFFFFF;">{{ $heading }}</h1>
            @if ($lead)
            <p style="margin:10px 0 0;font-family:{{ $font }};font-size:16px;line-height:24px;color:#C9D2FA;">{!! \App\Mail\EnvelopeNotification::htmlLine($lead) !!}</p>
            @endif
            @if ($code)
            <p style="margin:24px 0 0;font-family:{{ $font }};font-variant-numeric:tabular-nums;font-size:30px;line-height:38px;font-weight:500;letter-spacing:6px;color:#FFFFFF;">{{ $code }}</p>
            @elseif ($actionUrl)
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;">
            <tr><td bgcolor="#8EA5FD" style="background:#8EA5FD;border-radius:10px;mso-padding-alt:14px 26px;">
                <a href="{{ $actionUrl }}" target="_blank" style="display:inline-block;padding:14px 26px;font-family:{{ $font }};font-size:14px;line-height:20px;font-weight:600;color:#0E132F;text-decoration:none;border-radius:10px;">{{ $actionText ?? 'Abrir' }}</a>
            </td></tr>
            </table>
            @endif
        </td></tr>
        </table>
    </td></tr>

    {{-- 3 · Mensagem: remetente, texto do modelo, mensagens opcionais e detalhes do documento --}}
    @if ($hasCard)
    <tr><td style="height:24px;line-height:24px;font-size:0;">&nbsp;</td></tr>
    <tr><td class="od-px" style="padding:0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E4E3E4;border-radius:16px;border-collapse:separate;">
        <tr><td class="od-card" style="padding:32px;font-family:{{ $font }};">
            @if ($fromName)
            <p style="margin:0;font-family:{{ $font }};font-size:12px;line-height:16px;font-weight:600;letter-spacing:0.6px;text-transform:uppercase;color:#575D6F;">{{ $fromLabel }}</p>
            <p style="margin:6px 0 0;font-family:{{ $font }};font-size:16px;line-height:22px;font-weight:700;color:#0E132F;">{{ $fromName }}</p>
            @if ($fromEmail)
            <p style="margin:2px 0 0;font-family:{{ $font }};font-size:14px;line-height:20px;"><a href="mailto:{{ $fromEmail }}" style="color:#2F4BE3;text-decoration:underline;">{{ $fromEmail }}</a></p>
            @endif
            @endif
            @foreach ($lines as $line)
            <p style="margin:{{ $loop->first ? ($fromName ? '24px' : '0') : '12px' }} 0 0;font-family:{{ $font }};font-size:16px;line-height:24px;color:#2A3046;">{!! \App\Mail\EnvelopeNotification::htmlLine($line) !!}</p>
            @endforeach
            @foreach ($messages as $message)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:20px;">
            <tr><td bgcolor="#E9EEFF" style="background:#E9EEFF;border-radius:10px;padding:16px 20px;">
                <p style="margin:0;font-family:{{ $font }};font-size:12px;line-height:16px;font-weight:600;letter-spacing:0.6px;text-transform:uppercase;color:#2F4BE3;">{{ $message['label'] }}</p>
                <p style="margin:6px 0 0;font-family:{{ $font }};font-size:14px;line-height:22px;color:#0E132F;">{!! \App\Mail\EnvelopeNotification::htmlLine($message['text']) !!}</p>
            </td></tr>
            </table>
            @endforeach
            @if ($details)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:{{ $beforeDetails ? '24px' : '0' }};{{ $beforeDetails ? 'border-top:1px solid #F0EEF4;' : '' }}">
            @foreach ($details as $row)
            <tr>
                <td class="od-label" width="140" valign="top" style="width:140px;padding:{{ $loop->first ? ($beforeDetails ? '14px' : '0') : '8px' }} 12px 0 0;font-family:{{ $font }};font-size:13px;line-height:20px;color:#575D6F;">{{ $row['label'] }}</td>
                <td valign="top" style="padding:{{ $loop->first ? ($beforeDetails ? '14px' : '0') : '8px' }} 0 0;font-family:{{ $font }};font-size:13px;line-height:20px;font-weight:600;color:#0E132F;{{ $tones[$row['tone'] ?? ''] ?? '' }}">{{ $row['value'] }}</td>
            </tr>
            @endforeach
            </table>
            @endif
        </td></tr>
        </table>
    </td></tr>
    @endif

    {{-- 4 · Segurança --}}
    @if ($note)
    <tr><td class="od-px" style="padding:36px 0 0;font-family:{{ $font }};">
        <p style="margin:0;font-family:{{ $font }};font-size:13px;line-height:20px;font-weight:700;color:#0E132F;">{{ $noteTitle }}</p>
        <p style="margin:4px 0 0;font-family:{{ $font }};font-size:13px;line-height:20px;color:#575D6F;">{!! \App\Mail\EnvelopeNotification::htmlLine($note) !!}</p>
    </td></tr>
    @endif

    {{-- 4.1 · Convite a quem assinou sem conta (App\Support\SignerInvite) --}}
    @if (! empty($inviteUrl))
    <tr><td class="od-px" style="padding:28px 0 0;font-family:{{ $font }};">
        <p style="margin:0;font-family:{{ $font }};font-size:13px;line-height:20px;color:#575D6F;">Também precisa colher assinaturas? <a href="{{ $inviteUrl }}" target="_blank" style="color:#2F4BE3;font-weight:600;text-decoration:underline;">Experimente o {{ $appName }} grátis</a></p>
    </td></tr>
    @endif

    {{-- 5 · Rodapé fixo --}}
    <tr><td class="od-px" style="padding:36px 0 48px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #E4E3E4;">
        <tr><td style="padding:28px 0 0;font-family:{{ $font }};font-size:12px;line-height:19px;color:#575D6F;">
            <img src="{{ $symbolUrl }}" width="20" height="20" alt="{{ $appName }}" style="display:block;width:20px;height:20px;border:0;">
            <p style="margin:16px 0 0;">Copyright &copy; {{ $year }} {{ $company }}</p>
            <p style="margin:10px 0 0;">
                @if ($fromName && $fromLabel === \App\Mail\EnvelopeNotification::FROM_SENDER)
                Esta mensagem foi enviada por {{ $fromName }} por meio do <a href="{{ $siteUrl }}" target="_blank" style="color:#575D6F;text-decoration:underline;">{{ $appName }}</a>, plataforma de assinatura eletrônica. Se você não reconhece este envio, fale diretamente com o remetente.
                @else
                Esta mensagem foi enviada automaticamente pelo <a href="{{ $siteUrl }}" target="_blank" style="color:#575D6F;text-decoration:underline;">{{ $appName }}</a>, plataforma de assinatura eletrônica.
                @endif
            </p>
            @if (! empty($unsubscribeUrl))
            <p style="margin:16px 0 0;line-height:20px;"><a href="{{ $unsubscribeUrl }}" target="_blank" style="color:#0E132F;text-decoration:underline;">Parar de receber este aviso por e-mail</a></p>
            @endif
            @if ($legalLinks)
            <p style="margin:16px 0 0;line-height:20px;">
                @foreach ($legalLinks as $label => $href)
                <a href="{{ $href }}" target="_blank" style="color:#0E132F;text-decoration:underline;">{{ $label }}</a>@if (! $loop->last)&nbsp;&middot;&nbsp;@endif
                @endforeach
            </p>
            @endif
        </td></tr>
        </table>
    </td></tr>

</table>
</td></tr>
</table>
</body>
</html>
