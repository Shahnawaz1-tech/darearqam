<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Result Card') }} - {{ $level }} - {{ $year }}</title>
    @include('documents.partials.exam-print-style')
    <style>
        .note { margin-top: 14px; font-size: 13px; }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <section class="sheet">
        <header>
            @if ($tenant->logo_path)<img src="{{ asset('storage/'.$tenant->logo_path) }}" alt="">@endif
            <div><h1><bdi>{{ $tenant->name }}</bdi></h1><p><bdi>{{ $tenant->address }}</bdi></p></div>
        </header>
        <h2>{{ __('Result Card') }} — {{ __('Wifaq ul Madaris') }} — <bdi>{{ $level }}</bdi> — <bdi>{{ $year }}</bdi></h2>
        <div class="grid">
            <div><b>{{ __('Student') }}:</b> <bdi>{{ $row['name'] }}</bdi></div>
            <div><b>{{ __('Father name') }}:</b> <bdi>{{ $row['father'] ?: '—' }}</bdi></div>
            <div><b>{{ __('Admission number') }}:</b> <bdi>{{ $row['number'] ?: '—' }}</bdi></div>
            <div><b>{{ __('Wifaq roll number') }}:</b> <bdi>{{ $row['rollNumber'] ?: '—' }}</bdi></div>
            <div><b>{{ __('Wifaq registration number') }}:</b> <bdi>{{ $row['registration'] ?: '—' }}</bdi></div>
        </div>
        <div class="summary">
            <div><small>{{ __('Total marks') }}</small><b>{{ $row['total'] ?? '—' }}</b></div>
            <div><small>{{ __('Marks obtained') }}</small><b>{{ $row['obtained'] ?? '—' }}</b></div>
            <div><small>{{ __('Grade') }}</small><b><bdi>{{ $row['grade'] ?: '—' }}</bdi></b></div>
            <div><small>{{ __('Result') }}</small><b>{{ \App\Support\Wifaq::outcomeName($row['outcome']) }}</b></div>
        </div>
        <p class="note">{{ __('Recorded by the madrasa from the Wifaq announcement. This is not a Wifaq certificate.') }}</p>
        <div class="signatures">
            <div>{{ __('Principal') }}</div>
            <div>{{ __('Madrasa stamp') }}</div>
        </div>
    </section>
</body>
</html>
