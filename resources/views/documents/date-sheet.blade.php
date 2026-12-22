<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Date sheet') }} - {{ $exam->title }}</title>
    @include('documents.partials.exam-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <section class="sheet">
        <header>
            @if ($tenant->logo_path)<img src="{{ asset('storage/'.$tenant->logo_path) }}" alt="">@endif
            <div><h1><bdi>{{ $tenant->name }}</bdi></h1><p><bdi>{{ $tenant->address }}</bdi></p></div>
        </header>
        <h2>{{ __('Date sheet') }} — <bdi>{{ $exam->title }}</bdi></h2>
        <p><b>{{ __('Class') }}:</b> <bdi>{{ $exam->class?->name }}</bdi></p>
        <div class="scroll">
            <table>
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Time') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Hall') }}</th><th>{{ __('Total marks') }}</th></tr></thead>
                <tbody>
                    @foreach ($papers as $paper)
                        <tr>
                            <td>{{ $paper['date'] ? \Illuminate\Support\Carbon::parse($paper['date'])->locale(app()->getLocale())->translatedFormat('l, j F Y') : '—' }}</td>
                            <td dir="ltr">{{ $paper['time'] ?? '—' }}</td>
                            <td><bdi>{{ $paper['name'] }}</bdi></td>
                            <td><bdi>{{ $paper['hall'] ?: $exam->hall ?: '—' }}</bdi></td>
                            <td>{{ $paper['total_marks'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="signatures"><div>{{ __('Nazim-e-Imtihan') }}</div><div>{{ __('Principal') }}</div></div>
    </section>
</body>
</html>
