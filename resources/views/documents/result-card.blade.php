<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Result Card') }} - {{ $exam->title }}</title>
    @include('documents.partials.exam-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    @foreach ($cards as $card)
        @php(['student' => $student, 'summary' => $summary, 'rows' => $rows] = $card)
        <section class="sheet">
            <header>
                @if ($tenant->logo_path)<img src="{{ asset('storage/'.$tenant->logo_path) }}" alt="">@endif
                <div><h1><bdi>{{ $tenant->name }}</bdi></h1><p><bdi>{{ $tenant->address }}</bdi></p></div>
            </header>
            <h2>{{ __('Result Card') }} — <bdi>{{ $exam->title }}</bdi></h2>
            <div class="grid">
                <div><b>{{ __('Student') }}:</b> <bdi>{{ $student->name }}</bdi></div>
                <div><b>{{ __('Father name') }}:</b> <bdi>{{ $student->father_name ?: '—' }}</bdi></div>
                <div><b>{{ __('Admission number') }}:</b> <bdi>{{ $student->admission_number ?: '—' }}</bdi></div>
                <div><b>{{ __('Roll number') }}:</b> <bdi>{{ $student->roll_number ?: '—' }}</bdi></div>
                <div><b>{{ __('Class') }}:</b> <bdi>{{ $exam->class?->name ?: '—' }}</bdi></div>
                <div><b>{{ __('Session') }}:</b> <bdi>{{ $exam->academic_year ?: $exam->session ?: '—' }}</bdi></div>
            </div>
            <div class="scroll">
                <table>
                    <thead><tr><th>{{ __('Subject') }}</th><th>{{ __('Total marks') }}</th><th>{{ __('Pass marks') }}</th><th>{{ __('Obtained') }}</th><th>{{ __('Grade') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td><bdi>{{ $row['subject'] }}</bdi></td>
                                <td>{{ $row['total'] }}</td>
                                <td>{{ $row['passing'] }}</td>
                                <td>{{ $row['absent'] ? __('Absent') : ($row['obtained'] ?? '—') }}</td>
                                <td><bdi>{{ $row['grade'] === 'absent' ? __('Absent') : ($row['grade'] ?: '—') }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="summary">
                <div><small>{{ __('Total marks') }}</small><b>{{ $summary->total_marks }}</b></div>
                <div><small>{{ __('Obtained') }}</small><b>{{ $summary->obtained_marks }}</b></div>
                <div><small>{{ __('Percentage') }}</small><b>{{ (float) $summary->percentage }}%</b></div>
                <div><small>{{ __('Grade') }}</small><b><bdi>{{ $summary->grade }}</bdi></b></div>
                <div><small>{{ __('Position') }}</small><b>{{ $summary->position ?: '—' }}</b></div>
                <div><small>{{ __('Result') }}</small><b>{{ $summary->passed ? __('Pass') : __('Fail') }}</b></div>
            </div>
            <div class="signatures">
                <div>{{ __('Class teacher') }}</div>
                <div>{{ __('Principal') }}</div>
            </div>
        </section>
    @endforeach
</body>
</html>
