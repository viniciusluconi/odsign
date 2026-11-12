{{--
    Template base de e-mail (Identidade visual · 09). 600 px, tabelas e estilos inline (compatível com Outlook/Gmail),
    adaptado para celular pela media query. Só cores da paleta: branco #FFFFFF, nanquim #0E132F, ultramar #2F4BE3,
    luz #8EA5FD, névoa #E9EEFF, grafite #575D6F, selo #098356, linha #E4E3E4 (+ tintas do próprio arquivo de design:
    #C9D2FA na frase de apoio e #2A3046 no texto) e danger #EC004C só no status de recusa/anulação.
    Todo texto vindo de usuários passa por {{ }} ou htmlLine() (escapado).
--}}
@php
    $font = "'museo-sans', 'Segoe UI', Helvetica, Arial, sans-serif";
    $mono = "'Geist Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace";
    $tones = ['success' => 'color:#098356;font-weight:600;', 'danger' => 'color:#EC004C;font-weight:600;', 'mono' => "font-family:{$mono};font-weight:500;font-size:13px;word-break:break-all;"];
    $hasCard = $fromName || $lines || $messages || $details;
    // Museo Sans servida pelo app (mesmos arquivos do build do Vite); sem o manifesto do build, fica no fallback.
    $museo = fn (string $file) => rescue(fn () => \Illuminate\Support\Facades\Vite::asset("resources/fonts/web/{$file}"), null, false);
    $museoFaces = array_filter(['300 400' => $museo('MuseoSans-300.woff2'), '500' => $museo('MuseoSans-500.woff2'), '600 700' => $museo('MuseoSans-700.woff2')]);
@endphp
<!doctype html>
<html lang="pt-BR" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $mailSubject }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500&display=swap">
<style>
@foreach ($museoFaces as $weight => $url)
    @font-face { font-family: 'museo-sans'; src: url('{{ $url }}') format('woff2'); font-weight: {{ $weight }}; font-style: normal; }
@endforeach
    body { margin: 0; padding: 0; width: 100% !important; background: #FFFFFF; -webkit-text-size-adjust: 100%; }
    table { border-collapse: collapse; }
    img { border: 0; outline: none; text-decoration: none; }
    a { color: #2F4BE3; }
    @media (max-width: 620px) {
        .od-container { width: 100% !important; }
        .od-px { padding-left: 16px !important; padding-right: 16px !important; }
        .od-hero { padding: 24px 20px 28px !important; }
        .od-card { padding: 24px 20px !important; }
        .od-h1 { font-size: 22px !important; line-height: 30px !important; }
        .od-btn, .od-btn a { display: block !important; text-align: center !important; }
        .od-label { width: 108px !important; }
    }
</style>
</head>
<body style="margin:0;padding:0;background:#FFFFFF;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">{{ $preheader }}&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF;">
<tr><td align="center">
<table role="presentation" class="od-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;font-family:{{ $font }};color:#0E132F;">

    {{-- 1 · Cabeçalho: logo horizontal (148 px) com link para a plataforma --}}
    <tr><td class="od-px" style="padding:40px 20px 28px;">
        <a href="{{ $appUrl }}" style="text-decoration:none;"><img src="{{ $logoUrl }}" width="148" alt="{{ $appName }}" style="display:block;width:148px;max-width:148px;height:auto;max-height:48px;"></a>
    </td></tr>

    {{-- 2 · Destaque: ícone do modelo, título, frase de apoio e botão principal sobre nanquim --}}
    <tr><td class="od-px" style="padding:0 20px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0E132F;border-radius:18px;">
        <tr><td class="od-hero" style="padding:32px 24px;">
            <img src="{{ $iconUrl }}" width="56" height="56" alt="" style="display:block;width:56px;height:56px;">
            <h1 class="od-h1" style="margin:28px 0 0;font-family:{{ $font }};font-size:26px;line-height:34px;font-weight:700;letter-spacing:-0.01em;color:#FFFFFF;">{{ $heading }}</h1>
            @if ($lead)
            <p style="margin:12px 0 0;font-family:{{ $font }};font-size:16px;line-height:24px;color:#C9D2FA;">{!! \App\Mail\EnvelopeNotification::htmlLine($lead) !!}</p>
            @endif
            @if ($code)
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;">
            <tr><td style="background:#8EA5FD;border-radius:0 10px 10px 10px;padding:14px 24px;font-family:{{ $mono }};font-size:28px;line-height:36px;font-weight:500;letter-spacing:0.18em;color:#0E132F;">{{ $code }}</td></tr>
            </table>
            @elseif ($actionUrl)
            <table role="presentation" class="od-btn" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;">
            <tr><td style="background:#8EA5FD;border-radius:0 10px 10px 10px;">
                <a href="{{ $actionUrl }}" target="_blank" style="display:inline-block;padding:14px 24px;font-family:{{ $font }};font-size:16px;line-height:20px;font-weight:600;color:#0E132F;text-decoration:none;border-radius:0 10px 10px 10px;">{{ $actionText ?? 'Abrir' }}</a>
            </td></tr>
            </table>
            @endif
        </td></tr>
        </table>
    </td></tr>

    {{-- 3 · Mensagem: remetente, texto do modelo, mensagens opcionais e detalhes do documento --}}
    @if ($hasCard)
    <tr><td class="od-px" style="padding:24px 20px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;border:1px solid #E4E3E4;border-radius:18px;">
        <tr><td class="od-card" style="padding:28px 24px;">
            @if ($fromName)
            <p style="margin:0;font-family:{{ $font }};font-size:12px;line-height:16px;font-weight:600;letter-spacing:0.06em;text-transform:uppercase;color:#575D6F;">{{ $fromLabel }}</p>
            <p style="margin:6px 0 0;font-family:{{ $font }};font-size:18px;line-height:26px;font-weight:700;color:#0E132F;">{{ $fromName }}</p>
            @if ($fromEmail)
            <p style="margin:2px 0 0;font-family:{{ $font }};font-size:15px;line-height:22px;"><a href="mailto:{{ $fromEmail }}" style="color:#2F4BE3;text-decoration:underline;">{{ $fromEmail }}</a></p>
            @endif
            @endif
            @foreach ($lines as $line)
            <p style="margin:{{ $loop->first ? ($fromName ? '20px' : '0') : '12px' }} 0 0;font-family:{{ $font }};font-size:16px;line-height:26px;color:#2A3046;">{!! \App\Mail\EnvelopeNotification::htmlLine($line) !!}</p>
            @endforeach
            @foreach ($messages as $message)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:20px;background:#E9EEFF;border-radius:12px;">
            <tr><td style="padding:16px 20px;">
                <p style="margin:0;font-family:{{ $font }};font-size:12px;line-height:16px;font-weight:600;letter-spacing:0.06em;text-transform:uppercase;color:#2F4BE3;">{{ $message['label'] }}</p>
                <p style="margin:6px 0 0;font-family:{{ $font }};font-size:15px;line-height:24px;color:#0E132F;">{!! \App\Mail\EnvelopeNotification::htmlLine($message['text']) !!}</p>
            </td></tr>
            </table>
            @endforeach
            @if ($details)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:{{ ($fromName || $lines || $messages) ? '24px' : '0' }};{{ ($fromName || $lines || $messages) ? 'border-top:1px solid #E4E3E4;' : '' }}">
            <tr><td style="padding-top:{{ ($fromName || $lines || $messages) ? '16px' : '0' }};">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                @foreach ($details as $row)
                <tr>
                    <td class="od-label" valign="top" style="width:124px;padding:5px 12px 5px 0;font-family:{{ $font }};font-size:14px;line-height:20px;color:#575D6F;">{{ $row['label'] }}</td>
                    <td valign="top" style="padding:5px 0;font-family:{{ $font }};font-size:14px;line-height:20px;font-weight:600;color:#0E132F;{{ $tones[$row['tone'] ?? ''] ?? '' }}">{{ $row['value'] }}</td>
                </tr>
                @endforeach
                </table>
            </td></tr>
            </table>
            @endif
        </td></tr>
        </table>
    </td></tr>
    @endif

    {{-- 4 · Segurança --}}
    @if ($note)
    <tr><td class="od-px" style="padding:32px 20px 0;">
        <p style="margin:0;font-family:{{ $font }};font-size:15px;line-height:22px;font-weight:700;color:#0E132F;">{{ $noteTitle }}</p>
        <p style="margin:4px 0 0;font-family:{{ $font }};font-size:14px;line-height:22px;color:#575D6F;">{!! \App\Mail\EnvelopeNotification::htmlLine($note) !!}</p>
    </td></tr>
    @endif

    {{-- 5 · Rodapé fixo --}}
    <tr><td class="od-px" style="padding:32px 20px 40px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #E4E3E4;">
        <tr><td style="padding-top:24px;font-family:{{ $font }};font-size:12px;line-height:19px;color:#575D6F;">
            <img src="{{ $symbolUrl }}" width="20" height="20" alt="" style="display:block;width:20px;height:20px;margin-bottom:16px;">
            <p style="margin:0;">Copyright &copy; {{ $year }} {{ $company }}</p>
            <p style="margin:10px 0 0;">
                @if ($fromName && $fromLabel === \App\Mail\EnvelopeNotification::FROM_SENDER)
                Esta mensagem foi enviada por {{ $fromName }} por meio do {{ $appName }}, plataforma de assinatura eletrônica. Se você não reconhece este envio, fale diretamente com o remetente.
                @else
                Esta mensagem foi enviada automaticamente pelo {{ $appName }}, plataforma de assinatura eletrônica.
                @endif
            </p>
            @if ($legalLinks)
            <p style="margin:14px 0 0;">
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
