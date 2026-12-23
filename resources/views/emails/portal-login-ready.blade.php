<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Your login for :madrasa', ['madrasa' => $madrasa]) }}</title>
</head>
<body style="font-family:Arial,sans-serif;color:#1f2937;line-height:1.7">
    <p>{{ __('Assalamu alaikum :name,', ['name' => $recipientName]) }}</p>
    <p>{{ __(':madrasa has made a login for you. Your login email is:', ['madrasa' => $madrasa]) }} <strong dir="ltr">{{ $email }}</strong></p>
    <p><a href="{{ $link }}" style="display:inline-block;padding:10px 18px;border-radius:8px;background:#592c62;color:#ffffff;text-decoration:none">{{ __('Choose your password') }}</a></p>
    <p>{{ __('This link works once and for :days days. If it stops working, ask the madrasa office for a new one.', ['days' => $days]) }}</p>
</body>
</html>
