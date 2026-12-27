<!DOCTYPE html>
<html lang="en" dir="ltr">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#f5eedc">
        <meta name="mobile-web-app-capable" content="yes">
        <title>Offline · {{ \App\Tenancy\MadrasaHost::current()?->name ?? 'Madrasa Dar-e-Arqam' }}</title>
        @vite(['resources/css/app.css', 'resources/js/offline.tsx'])
    </head>
    <body class="min-h-svh bg-page font-sans antialiased">
        <div id="offline-root"></div>
    </body>
</html>
