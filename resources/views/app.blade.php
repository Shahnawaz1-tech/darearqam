<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Apply the saved theme before first paint so pages never flash the wrong mode. --}}
        <script>
            (function () {
                try {
                    var mode = localStorage.getItem('appearance') || 'system';
                    var dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
                    // Same for language direction, so Urdu pages never flash left-to-right.
                    var lang = localStorage.getItem('lang');
                    if (lang === 'ur' || lang === 'en') {
                        document.documentElement.lang = lang;
                        document.documentElement.dir = lang === 'ur' ? 'rtl' : 'ltr';
                    }
                } catch (e) {}
            })();
        </script>

        <title inertia>{{ config('app.name', 'Madrasa Dar e Arqam') }}</title>

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>