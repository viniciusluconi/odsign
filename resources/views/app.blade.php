<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ config('app.name', 'OdSign') }}</title>
    {{-- favicon configurável no Superadmin; app.ts troca ao navegar entre o app e o painel --}}
    <link rel="icon" id="favicon" href="{{ request()->is('superadmin', 'superadmin/*') && auth()->user()?->is_superadmin ? \App\Support\Branding::superadminFaviconUrl() : \App\Support\Branding::faviconUrl() }}">
    @routes
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>
