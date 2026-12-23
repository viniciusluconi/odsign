{{--
    Template de e-mail v2 (11/12/2026): corporativo e minimalista. Fundo cinza bem claro, um cartão branco com borda fina,
    sem fundos escuros e sem ícones; o único elemento em cor é o botão principal, no ultramar da marca. 600 px, tabelas e
    estilos inline (compatível com Outlook/Gmail), adaptado para celular pela media query. Só cores da paleta
    (resources/js/tokens.json): branco #FFFFFF, fundo do e-mail #F7F7F8, nanquim #0E132F, ultramar #2F4BE3, grafite
    #575D6F, linha #E4E3E4, linha de tabela #F0EEF4, selo #098356 e danger #EC004C só na situação de recusa/anulação.
    Inter em todo o e-mail, com a Arial de reserva (algarismos tabulares no código e nos dados técnicos, sem fonte
    monoespaçada). Todo texto vindo de usuários passa por {{ }} ou htmlLine(). Cantos: o mesmo raio nos quatro (cartão 8,
    botão e caixas 6).
--}}
@php
    // Inter (a do app) servida pelo app: os WOFF2 400, 500, 600 e 700 que o build do Vite publica como
    // entradas próprias (vite.config.ts). No cliente que não baixa fontes (Gmail, Outlook no Windows), ou sem o manifesto do
    // build, fica a Arial.
    $font = "'Inter', Arial, Helvetica, sans-serif";
    $webFonts = collect([400 => 'Inter-Regular', 500 => 'Inter-Medium', 600 => 'Inter-SemiBold', 700 => 'Inter-Bold'])
        ->map(fn ($file) => rescue(fn () => \Illuminate\Support\Facades\Vite::asset("resources/fonts/web/inter/{$file}.woff2"), null, false))
        ->filter();
    // Tons das linhas de detalhes: situação na cor dela; "mono" = dados técnicos (ID, hash) em 500 tabular.
    $tones = ['success' => 'color:#098356;', 'danger' => 'color:#EC004C;', 'mono' => 'font-weight:500;font-variant-numeric:tabular-nums;word-break:break-all;'];
    // Assunto que é nome de arquivo ("CONTRATO_DE_LOCACAO_2026") e nome ou e-mail longo não têm onde quebrar: sem isto, o cartão
    // passa da largura do celular. Vale para tudo dentro da célula.
    $wrap = 'word-break:break-word;overflow-wrap:anywhere;';
    $hasBody = $fromName || $lines || $messages || $details;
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
    body { margin: 0 !important; padding: 0 !important; width: 100% !important; background: #F7F7F8; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
    table { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
    img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
    a { color: #2F4BE3; }
    a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; }
    @media only screen and (max-width: 620px) {
        .od-container { width: 100% !important; }
        .od-px { padding-left: 16px !important; padding-right: 16px !important; }
        .od-card { padding: 28px 24px !important; }
        .od-h1 { font-size: 20px !important; line-height: 28px !important; }
        .od-label { width: 112px !important; }
    }
</style>
</head>
<body style="margin:0;padding:0;background:#F7F7F8;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#F7F7F8;opacity:0;">{{ $preheader }}&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F7F7F8" style="background:#F7F7F8;">
<tr><td align="center" style="padding:0;">
<table role="presentation" class="od-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;font-family:{{ $font }};color:#0E132F;">

    {{-- 1 · Cabeçalho: logo horizontal (296 × 65, exibida com 120 px) com link para a plataforma --}}
    <tr><td class="od-px" style="padding:40px 0 24px;">
        <a href="{{ $siteUrl }}" target="_blank" style="text-decoration:none;"><img src="{{ $logoUrl }}" width="120" alt="{{ $appName }}" style="display:block;width:120px;max-width:120px;height:auto;max-height:40px;border:0;"></a>
    </td></tr>

    {{-- 2 · Cartão: título, frase de apoio, botão (ou código) e, abaixo da divisória, remetente, texto, mensagens e detalhes --}}
    <tr><td class="od-px" style="padding:0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#FFFFFF" style="background:#FFFFFF;border:1px solid #E4E3E4;border-radius:8px;border-collapse:separate;">
        <tr><td class="od-card" style="padding:40px;font-family:{{ $font }};{{ $wrap }}">
            <h1 class="od-h1" style="margin:0;font-family:{{ $font }};font-size:22px;line-height:30px;font-weight:600;letter-spacing:-0.2px;color:#0E132F;">{{ $heading }}</h1>
            @if ($lead)
            <p style="margin:8px 0 0;font-family:{{ $font }};font-size:15px;line-height:24px;color:#575D6F;">{!! \App\Mail\EnvelopeNotification::htmlLine($lead) !!}</p>
            @endif
            @if ($code)
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:24px;">
            <tr><td bgcolor="#F7F7F8" style="background:#F7F7F8;border:1px solid #E4E3E4;border-radius:6px;padding:14px 24px;">
                <p style="margin:0;font-family:{{ $font }};font-variant-numeric:tabular-nums;font-size:28px;line-height:36px;font-weight:600;letter-spacing:6px;color:#0E132F;">{{ $code }}</p>
            </td></tr>
            </table>
            @elseif ($actionUrl)
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;">
            <tr><td bgcolor="#2F4BE3" style="background:#2F4BE3;border-radius:6px;mso-padding-alt:12px 24px;">
                <a href="{{ $actionUrl }}" target="_blank" style="display:inline-block;padding:12px 24px;font-family:{{ $font }};font-size:14px;line-height:20px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:6px;">{{ $actionText ?? 'Abrir' }}</a>
            </td></tr>
            </table>
            @endif

            @if ($hasBody)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:32px;border-top:1px solid #E4E3E4;">
            <tr><td style="padding:28px 0 0;font-family:{{ $font }};">
                @if ($fromName)
                <p style="margin:0;font-family:{{ $font }};font-size:13px;line-height:18px;color:#575D6F;">{{ $fromLabel }}</p>
                <p style="margin:4px 0 0;font-family:{{ $font }};font-size:15px;line-height:22px;font-weight:600;color:#0E132F;">{{ $fromName }}</p>
                @if ($fromEmail)
                <p style="margin:2px 0 0;font-family:{{ $font }};font-size:14px;line-height:20px;"><a href="mailto:{{ $fromEmail }}" style="color:#2F4BE3;text-decoration:none;">{{ $fromEmail }}</a></p>
                @endif
                @endif
                @foreach ($lines as $line)
                <p style="margin:{{ $loop->first ? ($fromName ? '20px' : '0') : '12px' }} 0 0;font-family:{{ $font }};font-size:15px;line-height:24px;color:#0E132F;">{!! \App\Mail\EnvelopeNotification::htmlLine($line) !!}</p>
                @endforeach
                @foreach ($messages as $message)
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:{{ $loop->first && ! $fromName && ! $lines ? '0' : '20px' }};">
                <tr><td bgcolor="#F7F7F8" style="background:#F7F7F8;border:1px solid #E4E3E4;border-radius:6px;padding:16px 20px;">
                    <p style="margin:0;font-family:{{ $font }};font-size:13px;line-height:18px;font-weight:600;color:#575D6F;">{{ $message['label'] }}</p>
                    <p style="margin:6px 0 0;font-family:{{ $font }};font-size:14px;line-height:22px;color:#0E132F;">{!! \App\Mail\EnvelopeNotification::htmlLine($message['text']) !!}</p>
                </td></tr>
                </table>
                @endforeach
                @if ($details)
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:{{ $fromName || $lines || $messages ? '20px' : '0' }};">
                @foreach ($details as $row)
                <tr>
                    <td class="od-label" width="140" valign="top" style="width:140px;padding:10px 12px 10px 0;{{ $loop->first ? '' : 'border-top:1px solid #F0EEF4;' }}font-family:{{ $font }};font-size:13px;line-height:20px;color:#575D6F;">{{ $row['label'] }}</td>
                    <td valign="top" style="padding:10px 0;{{ $loop->first ? '' : 'border-top:1px solid #F0EEF4;' }}font-family:{{ $font }};font-size:13px;line-height:20px;font-weight:600;color:#0E132F;{{ $tones[$row['tone'] ?? ''] ?? '' }}">{{ $row['value'] }}</td>
                </tr>
                @endforeach
                </table>
                @endif
            </td></tr>
            </table>
            @endif
        </td></tr>
        </table>
    </td></tr>

    {{-- 3 · Segurança --}}
    @if ($note)
    <tr><td class="od-px" style="padding:24px 0 0;font-family:{{ $font }};">
        <p style="margin:0;font-family:{{ $font }};font-size:12px;line-height:18px;font-weight:600;color:#0E132F;">{{ $noteTitle }}</p>
        <p style="margin:2px 0 0;font-family:{{ $font }};font-size:12px;line-height:18px;color:#575D6F;">{!! \App\Mail\EnvelopeNotification::htmlLine($note) !!}</p>
    </td></tr>
    @endif

    {{-- 4 · Rodapé fixo, só texto --}}
    <tr><td class="od-px" style="padding:24px 0 48px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #E4E3E4;">
        <tr><td style="padding:24px 0 0;font-family:{{ $font }};font-size:12px;line-height:18px;color:#575D6F;{{ $wrap }}">
            <p style="margin:0;">
                @if ($fromName && $fromLabel === \App\Mail\EnvelopeNotification::FROM_SENDER)
                Esta mensagem foi enviada por {{ $fromName }} por meio do <a href="{{ $siteUrl }}" target="_blank" style="color:#575D6F;text-decoration:underline;">{{ $appName }}</a>, plataforma de assinatura eletrônica. Se você não reconhece este envio, fale diretamente com o remetente.
                @else
                Esta mensagem foi enviada automaticamente pelo <a href="{{ $siteUrl }}" target="_blank" style="color:#575D6F;text-decoration:underline;">{{ $appName }}</a>, plataforma de assinatura eletrônica.
                @endif
            </p>
            @if (! empty($unsubscribeUrl))
            <p style="margin:12px 0 0;"><a href="{{ $unsubscribeUrl }}" target="_blank" style="color:#575D6F;text-decoration:underline;">Parar de receber este aviso por e-mail</a></p>
            @endif
            @if ($legalLinks)
            <p style="margin:12px 0 0;">
                @foreach ($legalLinks as $label => $href)
                <a href="{{ $href }}" target="_blank" style="color:#575D6F;text-decoration:underline;">{{ $label }}</a>@if (! $loop->last)&nbsp;&middot;&nbsp;@endif
                @endforeach
            </p>
            @endif
            <p style="margin:12px 0 0;">Copyright &copy; {{ $year }} {{ $company }}</p>
        </td></tr>
        </table>
    </td></tr>

</table>
</td></tr>
</table>
</body>
</html>
