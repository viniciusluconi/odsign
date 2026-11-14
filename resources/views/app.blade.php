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
    {{-- Nonce do Ziggy e do Vite só no endereço do login (CSP em App\Http\Middleware\SecureHeaders); no app, vazio. --}}
    @routes(null, \Illuminate\Support\Facades\Vite::cspNonce())
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>
