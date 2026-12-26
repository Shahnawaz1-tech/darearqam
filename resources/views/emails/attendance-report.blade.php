@php
    $rtl = in_array(app()->getLocale(), ['ur', 'ar'], true);
    $cells = [
        [__('Present'), ($counts['present'] ?? 0) + ($counts['half_day'] ?? 0), '#e8f3dd', '#34552d'],
        [__('Late'), $counts['late'] ?? 0, '#fdf0c9', '#8a4b06'],
        [__('Absent'), $counts['absent'] ?? 0, '#fde4e7', '#a80f34'],
        [__('Leave'), ($counts['leave'] ?? 0) + ($counts['excused'] ?? 0), '#efe4f3', '#5b3260'],
    ];
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:20px 10px;background:#f1eadb;font-family:Arial,Tahoma,sans-serif;color:#2b2530;line-height:1.7">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#fffdf8;border-radius:14px;overflow:hidden">
        <tr><td style="background:#673b67;color:#ffffff;padding:18px 22px;border-bottom:4px solid #6f9f56">
            <div style="font-size:18px;font-weight:bold"><bdi>{{ $madrasa }}</bdi></div>
            <div style="font-size:13px">{{ $heading }} · {{ $period }}</div>
        </td></tr>
        <tr><td style="padding:20px 22px">
            <p style="margin:0 0 4px">{{ __('Assalamu alaikum') }}</p>
            <p style="margin:0 0 14px;font-size:19px;font-weight:bold"><bdi>{{ $student }}</bdi>@if ($class) <span style="font-size:13px;font-weight:normal;color:#6d6472"><bdi>{{ $class }}</bdi></span>@endif</p>
            <p style="margin:0 0 14px;font-size:15px">{{ __('Attendance') }}: <b style="font-size:24px"><bdi dir="ltr">{{ $rate === null ? '—' : $rate.'%' }}</bdi></b></p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="6"><tr>
                @foreach ($cells as [$label, $count, $back, $ink])
                    <td width="25%" align="center" style="background:{{ $back }};color:{{ $ink }};border-radius:10px;padding:8px 4px"><div style="font-size:20px;font-weight:bold">{{ $count }}</div><div style="font-size:12px">{{ $label }}</div></td>
                @endforeach
            </tr></table>
            <p style="margin:20px 0;text-align:center"><a href="{{ $link }}" style="display:inline-block;background:#673b67;color:#ffffff;text-decoration:none;font-weight:bold;padding:11px 22px;border-radius:10px">{{ __('Open the full report') }}</a></p>
            <p style="margin:0;font-size:12px;color:#6d6472">{{ __('If something in this report is not right, please tell the office of the madrasa.') }}</p>
        </td></tr>
    </table>
</body>
</html>
