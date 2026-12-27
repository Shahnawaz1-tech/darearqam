<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Marks sheet') }} - {{ $exam->title }}</title>
    @include('documents.partials.exam-sheet-style')
    <style>
        .facts { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        /* A class of up to 30 fits on one page. Bigger ones get roomier lines. */
        .one-page { --row: 6mm; }
        .one-page th, .one-page td { padding-block: 0; line-height: 1.5; }
        .one-page .title { margin: 2mm 0; padding: 0; }
        .one-page .signatures { padding-top: 11mm; }
        .empty td { height: var(--row, 8mm); }
        @media (max-width: 640px) { .facts { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    @foreach ($papers as $paper)
        @php($students = $paper['students'])
        <section @class(['sheet', 'one-page' => $students->count() > 20 && $students->count() <= 30])>
            @include('documents.partials.exam-letterhead', ['heading' => __('Marks sheet'), 'under' => [$exam->title, $exam->academic_year ?: $exam->session]])
            <div class="who">
                <dl class="facts">
                    <div><dt>{{ __('Class') }}:</dt><dd><bdi>{{ $exam->class?->name ?: '—' }}</bdi></dd></div>
                    <div><dt>{{ __('Subject') }}:</dt><dd><bdi>{{ $paper['name'] }}</bdi></dd></div>
                    <div><dt>{{ __('Total marks') }}:</dt><dd>{{ $paper['total_marks'] }}</dd></div>
                    <div><dt>{{ __('Pass marks') }}:</dt><dd>{{ $paper['passing_marks'] }}</dd></div>
                    <div><dt>{{ __('Date') }}:</dt><dd><bdi>{{ $paper['date'] ? \Illuminate\Support\Carbon::parse($paper['date'])->locale(app()->getLocale())->translatedFormat($rtl ? 'l، j F Y' : 'l, j F Y') : '—' }}</bdi></dd></div>
                    <div><dt>{{ __('Students') }}:</dt><dd>{{ $students->count() }}</dd></div>
                </dl>
            </div>
            <div class="scroll">
                <table>
                    <thead><tr><th style="width:9mm">#</th><th style="width:30mm">{{ __('Roll number') }}</th><th class="name">{{ __('Student') }}</th><th class="name">{{ __('Father name') }}</th><th style="width:22mm">{{ __('Obtained') }}</th><th style="width:44mm">{{ __('Marks in words') }}</th></tr></thead>
                    <tbody class="empty">
                        @forelse ($students as $student)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td><bdi>{{ $student->roll_number ?: $student->admission_number ?: '—' }}</bdi></td>
                                <td class="name"><bdi>{{ $student->name }}</bdi></td>
                                <td class="name" style="font-weight:400"><bdi>{{ $student->father_name ?: '—' }}</bdi></td>
                                <td></td><td></td>
                            </tr>
                        @empty
                            <tr><td colspan="6">{{ __('Nothing to show.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="note">{{ __('Write "Absent" for a student who did not sit the paper.') }}</p>
            <div class="signatures">
                <div>{{ __('Examiner') }}</div>
                <div>{{ __('Nazim-e-Imtihan') }}</div>
            </div>
        </section>
    @endforeach
</body>
</html>
