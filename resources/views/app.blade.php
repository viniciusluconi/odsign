<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ config('app.name', 'ODSign') }}</title>
    {{-- Ícones (docs/identidade-visual/06-icone-app). O favicon é configurável no Superadmin e app.ts troca ao navegar entre o app e o painel; o .ico fica de reserva. --}}
    @php $favicon = request()->is('superadmin', 'superadmin/*') && auth()->user()?->is_superadmin ? \App\Support\Branding::superadminFaviconUrl() : \App\Support\Branding::faviconUrl(); @endphp
    <link rel="icon" id="favicon" href="{{ $favicon }}" @if (str_ends_with($favicon, '.svg')) type="image/svg+xml" @endif>
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#2F4BE3">
    {{-- O texto da página que não abriu (no fim do body): só depois de 8 s com ela vazia, e na hora sem JavaScript. --}}
    <style>
        #sem-pagina { position: fixed; inset: 0; display: grid; place-content: center; justify-items: center; gap: 1rem; padding: 1.5rem; visibility: hidden; color: var(--on-surface, CanvasText); background: var(--canvas, Canvas); font: var(--type-body-large, 1rem/1.5 system-ui, sans-serif); text-align: center; animation: sem-pagina 0s 8s forwards; }
        #sem-pagina > p { max-width: 24rem; margin: 0; }
        #app:not(:empty) ~ #sem-pagina { display: none; }
        @keyframes sem-pagina { to { visibility: visible; } }
    </style>
    <noscript><style>#sem-pagina { visibility: visible; }</style></noscript>
    @routes(nonce: Vite::cspNonce())
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
    <div id="sem-pagina" role="status">
        <p><strong>A página ainda não abriu.</strong></p>
        <noscript><p>O JavaScript está desligado neste navegador: ligue-o para abrir a página.</p></noscript>
        <p>Confira a internet e recarregue. Se continuar assim, atualize o navegador ou abra este endereço em outro.</p>
        <a href="" class="ods-button ods-button--primary">Recarregar</a>
    </div>
</body>
</html>
