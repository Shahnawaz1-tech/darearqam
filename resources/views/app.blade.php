<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ur', 'ar'], true) ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#f5eedc">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        @php($madrasaHost = $page['props']['madrasaHost'] ?? null)
        @if ($madrasaHost)
            {{-- At its own address the installed app carries the madrasa's name, not another one's seal. --}}
            <link rel="manifest" href="{{ route('madrasa.manifest', absolute: false) }}">
            <link rel="icon" href="{{ $madrasaHost['logo_url'] }}">
            <link rel="apple-touch-icon" href="{{ $madrasaHost['logo_url'] }}">
        @else
            <link rel="manifest" href="/manifest.webmanifest">
            <link rel="apple-touch-icon" href="/pwa-icon-192.png">
        @endif

        {{-- Apply the saved theme before first paint so pages never flash the wrong mode. --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function () {
                try {
                    var mode = localStorage.getItem('appearance') || 'system';
                    var dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
                } catch (e) {}
            })();
        </script>

        {{-- Metadata is rendered on the server so crawlers and link previews see it. --}}
        @php($seo = $page['props']['seo'] ?? null)
        @if ($seo)
            <meta name="description" content="{{ $seo['description'] }}">
            <link rel="canonical" href="{{ $seo['url'] }}">
            <meta property="og:type" content="website">
            <meta property="og:title" content="{{ $seo['title'] }}">
            <meta property="og:description" content="{{ $seo['description'] }}">
            <meta property="og:url" content="{{ $seo['url'] }}">
            @if ($seo['image'])
                <meta property="og:image" content="{{ $seo['image'] }}">
            @endif
            <meta name="twitter:card" content="summary">
        @else
            <meta name="robots" content="noindex, nofollow">
        @endif

        <title inertia>{{ $seo['title'] ?? $madrasaHost['name'] ?? config('app.name', 'Madrasa Dar e Arqam') }}</title>

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
