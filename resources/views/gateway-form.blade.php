@php($rtl = in_array(app()->getLocale(), ['ur', 'ar'], true))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $name }}</title>
        <style>
            body { display: grid; min-height: 100svh; margin: 0; place-content: center; justify-items: center; gap: 1rem; padding: 1.5rem;
                font: 1rem/1.7 system-ui, sans-serif; text-align: center; color: #1f2a24; background: #f5eedc; }
            button { padding: .7rem 1.4rem; border: 0; border-radius: .5rem; font: inherit; font-weight: 600; color: #fff; background: #14532d; cursor: pointer; }
        </style>
    </head>
    <body>
        <p>{{ __('You are being taken to the page of :gateway.', ['gateway' => $name]) }}</p>
        {{-- The gateway checks the signature in these fields, so nobody can change them on the way. --}}
        <form id="gateway" method="post" action="{{ $url }}">
            @foreach ($fields as $field => $value)
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endforeach
            <button type="submit">{{ __('Continue') }}</button>
        </form>
        <script nonce="{{ Vite::cspNonce() }}">document.getElementById('gateway').submit();</script>
    </body>
</html>
