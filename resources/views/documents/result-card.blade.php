<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Result Card') }} - {{ $exam->title }}</title>
    @include('documents.partials.exam-sheet-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    @foreach ($cards as $card)
        @php(['student' => $student, 'section' => $section, 'summary' => $summary, 'rows' => $rows] = $card)
        @php($incomplete = ($summary->missing_subjects ?? []) !== [])
        @php($photo = $student->photoUrl())
        <section class="sheet framed">
            @include('documents.partials.exam-letterhead', ['heading' => __('Result Card'), 'under' => [$exam->title, $exam->academic_year ?: $exam->session]])
            <div class="who">
                <dl class="facts">
                    <div><dt>{{ __('Student') }}:</dt><dd><bdi>{{ $student->name }}</bdi></dd></div>
                    <div><dt>{{ __('Father name') }}:</dt><dd><bdi>{{ $student->father_name ?: '—' }}</bdi></dd></div>
                    <div><dt>{{ __('Admission number') }}:</dt><dd><bdi>{{ $student->admission_number ?: '—' }}</bdi></dd></div>
                    <div><dt>{{ __('Roll number') }}:</dt><dd><bdi>{{ $student->roll_number ?: '—' }}</bdi></dd></div>
                    <div><dt>{{ __('Class') }}:</dt><dd><bdi>{{ $exam->class?->name ?: '—' }}</bdi></dd></div>
                    <div><dt>{{ __('Section') }}:</dt><dd><bdi>{{ $section ?: '—' }}</bdi></dd></div>
                </dl>
                @if ($photo)<img class="photo" src="{{ $photo }}" alt="" onerror="this.remove()">@endif
            </div>
            <div class="scroll">
                <table>
                    <thead>
                        <tr><th>#</th><th class="name">{{ __('Subject') }}</th><th>{{ __('Total marks') }}</th><th>{{ __('Pass marks') }}</th><th>{{ __('Obtained') }}</th><th>{{ __('Percentage') }}</th><th>{{ __('Grade') }}</th><th>{{ __('Result') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="name"><bdi>{{ $row['subject'] }}</bdi></td>
                                <td>{{ $row['total'] }}</td>
                                <td>{{ $row['passing'] }}</td>
                                <td><b>{{ $row['absent'] ? __('Absent') : ($row['obtained'] ?? '—') }}</b></td>
                                <td><bdi>{{ $row['obtained'] === null || $row['total'] === 0 ? '—' : round($row['obtained'] / $row['total'] * 100, 1).'%' }}</bdi></td>
                                <td><bdi>{{ $row['grade'] === 'absent' ? '—' : ($row['grade'] ?: '—') }}</bdi></td>
                                @if ($row['obtained'] === null && ! $row['absent'])
                                    <td>—</td>
                                @else
                                    <td class="{{ $row['passed'] ? 'good' : 'bad' }}">{{ $row['passed'] ? __('Pass') : __('Fail') }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td></td><td class="name">{{ __('Total') }}</td><td>{{ $summary->total_marks }}</td><td></td><td>{{ $summary->obtained_marks }}</td><td><bdi>{{ $incomplete ? '—' : (float) $summary->percentage.'%' }}</bdi></td><td><bdi>{{ $summary->grade ?: '—' }}</bdi></td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            <dl class="totals">
                <div><dt>{{ __('Marks obtained') }}</dt><dd><bdi dir="ltr">{{ $summary->obtained_marks }} / {{ $summary->total_marks }}</bdi></dd></div>
                <div><dt>{{ __('Percentage') }}</dt><dd><bdi>{{ $incomplete ? '—' : (float) $summary->percentage.'%' }}</bdi></dd></div>
                <div><dt>{{ __('Grade') }}</dt><dd><bdi>{{ $summary->grade ?: '—' }}</bdi></dd></div>
                <div><dt>{{ __('Position') }}</dt><dd>{{ $summary->position ?: '—' }}@if ($summary->position && $among) <small>{{ __('of :count', ['count' => $among]) }}</small>@endif</dd></div>
                <div><dt>{{ __('Result') }}</dt>@if ($incomplete)<dd>{{ __('Incomplete') }}</dd>@else<dd class="{{ $summary->passed ? 'good' : 'bad' }}">{{ $summary->passed ? __('Pass') : __('Fail') }}</dd>@endif</div>
            </dl>
            @if ($incomplete)<p class="note">{{ __('Some marks are not entered yet. The percentage, grade and position follow when all are in.') }}</p>@endif
            <ul class="key" aria-label="{{ __('Grades') }}">
                @foreach ($rules['grades'] as $grade)
                    <li><b><bdi>{{ $grade['name'] }}</bdi></b> <bdi>{{ __('from :percent%', ['percent' => $grade['min']]) }}</bdi></li>
                @endforeach
            </ul>
            <p class="remarks">{{ __('Remarks') }}: <span></span></p>
            <div class="signatures">
                <div>{{ __('Class teacher') }}</div>
                <div>{{ __('Nazim-e-Imtihan') }}</div>
                <div>{{ __('Principal') }}</div>
            </div>
            <p class="printed">{{ __('Printed on :date', ['date' => $printedOn]) }}</p>
        </section>
    @endforeach
</body>
</html>
