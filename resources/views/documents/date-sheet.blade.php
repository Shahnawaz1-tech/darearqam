<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Date sheet') }} - {{ $exam->title }}</title>
    @include('documents.partials.exam-sheet-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <section class="sheet framed">
        @include('documents.partials.exam-letterhead', ['heading' => __('Date sheet'), 'under' => [$exam->title, $exam->academic_year ?: $exam->session]])
        <div class="who">
            <dl class="facts">
                <div><dt>{{ __('Class') }}:</dt><dd><bdi>{{ $exam->class?->name ?: '—' }}</bdi></dd></div>
                <div><dt>{{ __('Subjects') }}:</dt><dd>{{ $papers->count() }}</dd></div>
            </dl>
        </div>
        <div class="scroll">
            <table>
                <thead><tr><th>#</th><th>{{ __('Date') }}</th><th>{{ __('Day') }}</th><th>{{ __('Time') }}</th><th class="name">{{ __('Subject') }}</th><th>{{ __('Hall') }}</th><th>{{ __('Total marks') }}</th></tr></thead>
                <tbody>
                    @foreach ($papers as $paper)
                        @php($day = $paper['date'] ? \Illuminate\Support\Carbon::parse($paper['date'])->locale(app()->getLocale()) : null)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><bdi>{{ $day?->translatedFormat('j F Y') ?? '—' }}</bdi></td>
                            <td><bdi>{{ $day?->translatedFormat('l') ?? '—' }}</bdi></td>
                            <td><bdi dir="ltr">{{ $paper['time'] ? \Illuminate\Support\Carbon::parse($paper['time'])->format('g:i A') : '—' }}</bdi></td>
                            <td class="name"><bdi>{{ $paper['name'] }}</bdi></td>
                            <td><bdi>{{ $paper['hall'] ?: $exam->hall ?: '—' }}</bdi></td>
                            <td>{{ $paper['total_marks'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="signatures"><div>{{ __('Nazim-e-Imtihan') }}</div><div>{{ __('Principal') }}</div></div>
        <p class="printed">{{ __('Printed on :date', ['date' => $printedOn]) }}</p>
    </section>
</body>
</html>
