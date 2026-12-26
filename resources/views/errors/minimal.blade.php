{{-- Every error page of the software. It stands alone: no database, no session, no built files. --}}
@php($locale = array_key_exists(app()->getLocale(), \App\Support\LocaleManager::LOCALES) ? app()->getLocale() : 'en')
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\LocaleManager::direction($locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $exception->getStatusCode() }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f7f8f6; color: #1d2b24; font: 1.125rem/1.8 'Segoe UI', system-ui, 'Noto Sans Arabic', Tahoma, sans-serif; }
        main { box-sizing: border-box; width: 100%; max-width: 34rem; padding: 2rem 1.5rem; text-align: center; }
        .code { margin: 0; font-size: 0.875rem; color: #5c6b63; }
        h1 { margin: 0.5rem 0 0; font-size: 1.25rem; line-height: 1.8; font-weight: 600; overflow-wrap: anywhere; }
        a { display: inline-block; margin-top: 1.5rem; padding: 0.5rem 1.25rem; border-radius: 0.75rem; background: #14633f; color: #fff; font-size: 1rem; text-decoration: none; }
        a:focus-visible { outline: 3px solid #14633f; outline-offset: 3px; }
        @media (prefers-color-scheme: dark) {
            body { background: #101613; color: #e8eeea; }
            .code { color: #a3b1a9; }
        }
    </style>
</head>
<body>
    <main>
        <p class="code">{{ $exception->getStatusCode() }}</p>
        <h1>{{ \App\Support\RefusedRequest::reason($exception) }}</h1>
        {{-- Inside a page of the software this stands in a window, where a link cannot lead anywhere. --}}
        @unless (request()->headers->has('X-Inertia') || $exception->getStatusCode() === 503)
            <a href="/">{{ __('To the first page') }}</a>
        @endunless
    </main>
</body>
</html>
