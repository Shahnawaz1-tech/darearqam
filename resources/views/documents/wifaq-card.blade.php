<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Result Card') }} - {{ $level }} - {{ $year }}</title>
    @include('documents.partials.exam-sheet-style')
    <style>
        .totals { grid-template-columns: repeat(4, 1fr); }
        .facts { gap: 1mm 8mm; }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <section class="sheet framed">
        @include('documents.partials.exam-letterhead', ['heading' => __('Result Card'), 'under' => [__('Wifaq ul Madaris'), $level, $year]])
        <div class="who">
            <dl class="facts">
                <div><dt>{{ __('Student') }}:</dt><dd><bdi>{{ $row['name'] }}</bdi></dd></div>
                <div><dt>{{ __('Father name') }}:</dt><dd><bdi>{{ $row['father'] ?: '—' }}</bdi></dd></div>
                <div><dt>{{ __('Admission number') }}:</dt><dd><bdi>{{ $row['number'] ?: '—' }}</bdi></dd></div>
                <div><dt>{{ __('Wifaq roll number') }}:</dt><dd><bdi>{{ $row['rollNumber'] ?: '—' }}</bdi></dd></div>
                <div><dt>{{ __('Wifaq registration number') }}:</dt><dd><bdi>{{ $row['registration'] ?: '—' }}</bdi></dd></div>
            </dl>
        </div>
        @if ($papers !== [])
            <table style="margin-bottom: 4mm">
                <thead><tr><th class="name">{{ __('Subject') }}</th><th>{{ __('Total marks') }}</th><th>{{ __('Marks obtained') }}</th></tr></thead>
                <tbody>
                    @foreach ($papers as $paper)
                        <tr><td class="name"><bdi>{{ $paper['name'] }}</bdi></td><td>{{ $paper['total'] }}</td><td>{{ $paper['absent'] ? __('Absent') : $paper['marks'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <dl class="totals">
            <div><dt>{{ __('Total marks') }}</dt><dd>{{ $row['total'] ?? '—' }}</dd></div>
            <div><dt>{{ __('Marks obtained') }}</dt><dd>{{ $row['obtained'] ?? '—' }}</dd></div>
            <div><dt>{{ __('Grade') }}</dt><dd><bdi>{{ $row['grade'] ?: '—' }}</bdi></dd></div>
            <div><dt>{{ __('Result') }}</dt><dd>{{ \App\Support\Wifaq::outcomeName($row['outcome']) }}</dd></div>
        </dl>
        <p class="note">{{ __('Recorded by the madrasa from the Wifaq announcement. This is not a Wifaq certificate.') }}</p>
        <div class="signatures">
            <div>{{ __('Principal') }}</div>
            <div>{{ __('Madrasa stamp') }}</div>
        </div>
    </section>
</body>
</html>
