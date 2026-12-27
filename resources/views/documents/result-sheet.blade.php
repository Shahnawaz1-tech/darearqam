<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Result sheet') }} - {{ $exam->title }}</title>
    @include('documents.partials.exam-sheet-style')
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        th, td { padding: 1.2mm 1.4mm; }
        .many { font-size: 11px; }
        .many th { font-size: 10px; }
        th small { display: block; font-weight: 400; }
        .totals { grid-template-columns: repeat({{ $analysis['incomplete'] > 0 ? 7 : 6 }}, 1fr); margin: 0 0 4mm; }
        .signatures { margin-top: 0; }
    </style>
</head>
<body class="wide">
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <section class="sheet">
        @include('documents.partials.exam-letterhead', ['heading' => __('Result sheet').' — '.($exam->class?->name ?? ''), 'under' => [$exam->title, $exam->academic_year ?: $exam->session]])
        @unless ($exam->is_published)<p class="draft">{{ __('Draft for checking. These results are not published.') }}</p>@endunless
        <dl class="totals">
            <div><dt>{{ __('Students') }}</dt><dd>{{ $analysis['students'] }}</dd></div>
            <div><dt>{{ __('Pass') }}</dt><dd class="good">{{ $analysis['passed'] }}</dd></div>
            <div><dt>{{ __('Fail') }}</dt><dd class="bad">{{ $analysis['students'] - $analysis['passed'] - $analysis['incomplete'] }}</dd></div>
            @if ($analysis['incomplete'] > 0)<div><dt>{{ __('Incomplete') }}</dt><dd>{{ $analysis['incomplete'] }}</dd></div>@endif
            <div><dt>{{ __('Pass rate') }}</dt><dd><bdi>{{ round($analysis['passed'] / max(1, $analysis['students'] - $analysis['incomplete']) * 100, 1) }}%</bdi></dd></div>
            <div><dt>{{ __('Class average') }}</dt><dd><bdi>{{ $analysis['average'] ?? '—' }}%</bdi></dd></div>
            <div><dt>{{ __('Highest') }}</dt><dd><bdi>{{ $analysis['highest'] ?? '—' }}%</bdi></dd></div>
        </dl>
        <div class="scroll">
            <table class="{{ $papers->count() > 7 ? 'many' : '' }}">
                <thead>
                    <tr>
                        <th>{{ __('Position') }}</th><th>{{ __('Roll number') }}</th><th class="name">{{ __('Student') }}</th><th class="name">{{ __('Father name') }}</th>
                        @foreach ($papers as $paper)<th><bdi>{{ $paper['name'] }}</bdi><small>{{ $paper['total_marks'] }}</small></th>@endforeach
                        <th>{{ __('Obtained') }}<small>{{ $papers->sum('total_marks') }}</small></th><th>{{ __('Percentage') }}</th><th>{{ __('Grade') }}</th><th>{{ __('Result') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td><b>{{ $row['position'] ?? '—' }}</b></td>
                            <td><bdi>{{ $row['student']->roll_number ?: $row['student']->admission_number ?: '—' }}</bdi></td>
                            <td class="name"><bdi>{{ $row['student']->name }}</bdi></td>
                            <td class="name" style="font-weight:400"><bdi>{{ $row['student']->father_name ?: '—' }}</bdi></td>
                            @foreach ($papers as $paper)
                                @php($mark = $row['marks']->get($paper['subject_id']))
                                <td class="{{ $mark !== null && ($mark->is_absent || $mark->marks_obtained < $paper['passing_marks']) ? 'bad' : '' }}">{{ $mark === null ? '—' : ($mark->is_absent ? __('Absent') : $mark->marks_obtained) }}</td>
                            @endforeach
                            <td><b>{{ $row['obtained_marks'] }}</b>@if ($row['total_marks'] !== (int) $papers->sum('total_marks'))<small> / {{ $row['total_marks'] }}</small>@endif</td>
                            <td><bdi>{{ $row['missing'] !== [] ? '—' : $row['percentage'].'%' }}</bdi></td>
                            <td><bdi>{{ $row['grade'] ?? '—' }}</bdi></td>
                            @if ($row['missing'] !== [])
                                <td>{{ __('Incomplete') }}</td>
                            @else
                                <td class="{{ $row['passed'] ? 'good' : 'bad' }}">{{ $row['passed'] ? __('Pass') : __('Fail') }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="4" class="name">{{ __('Average marks') }}</td>@foreach ($analysis['subjects'] as $subject)<td>{{ $subject['average'] ?? '—' }}</td>@endforeach<td colspan="4"></td></tr>
                    <tr><td colspan="4" class="name">{{ __('Students who passed') }}</td>@foreach ($analysis['subjects'] as $subject)<td>{{ $subject['passed'] }}</td>@endforeach<td colspan="4"></td></tr>
                </tfoot>
            </table>
        </div>
        <div class="signatures">
            <div>{{ __('Class teacher') }}</div>
            <div>{{ __('Nazim-e-Imtihan') }}</div>
            <div>{{ __('Principal') }}</div>
        </div>
        <p class="printed">{{ __('Printed on :date', ['date' => $printedOn]) }}</p>
    </section>
</body>
</html>
