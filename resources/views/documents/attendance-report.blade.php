@php
    // Letters as teachers write them in a register; the colours only repeat them.
    $letters = ['present' => __('attendance.letter.present'), 'late' => __('attendance.letter.late'), 'half_day' => __('attendance.letter.half_day'), 'absent' => __('attendance.letter.absent'), 'leave' => __('attendance.letter.leave'), 'excused' => __('attendance.letter.excused')];
    $status = App\Services\Attendance\AttendanceReports::status(...);
    $date = fn ($day, string $format): string => $day->settings(['locale' => app()->getLocale()])->isoFormat($format);
    $whole = fn (string $text): string => "\u{2066}{$text}\u{2069}";
    $percent = fn (?float $rate): string => $rate === null ? '—' : $whole(rtrim(rtrim(number_format($rate, 1), '0'), '.').'%');
    $round = 2 * M_PI * 42;
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} – {{ $when }}</title>
    <style>
        :root { --brand: #673b67; --brand-dark: #4b2a4b; --brand-soft: #f7f1f7; --leaf: #6f9f56; --line: #e4dccb; --ink: #2b2530; --quiet: #6d6472; --paper: #fffdf8; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; padding: 16px; background: #f1eadb; color: var(--ink); font: 14px/1.5 "Instrument Sans", "Segoe UI", Arial, Tahoma, sans-serif; }
        [dir="rtl"] body { font-family: "Noto Naskh Arabic", "Segoe UI", Tahoma, Arial, sans-serif; line-height: 1.7; }
        h1, h2, h3, p, ul, dl, dd { margin: 0; padding: 0; }
        .toolbar { max-width: 210mm; margin: 0 auto 12px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: flex-end; }
        .toolbar a { color: #4b2a4b; font-weight: 600; text-decoration: underline; padding: 8px 4px; }
        .toolbar p { margin-inline-end: auto; color: #92400e; font-weight: 600; }
        button { min-height: 44px; border: 0; border-radius: 10px; background: var(--brand); color: #fff; padding: 0 18px; cursor: pointer; font: inherit; font-weight: 600; }
        button:focus-visible { outline: 3px solid var(--leaf); outline-offset: 2px; }
        .sheet { max-width: 210mm; margin: 0 auto 18px; background: var(--paper); border-radius: 14px; overflow: hidden; box-shadow: 0 6px 24px rgb(75 42 75 / 12%); }
        .top { display: flex; align-items: center; gap: 14px; padding: 16px 20px; background: var(--brand); color: #fff; border-bottom: 4px solid var(--leaf); }
        .top img { width: 58px; height: 58px; object-fit: contain; background: #fff; border-radius: 12px; padding: 4px; }
        .top h1 { font-size: 20px; line-height: 1.35; }
        .top p { font-size: 12px; opacity: .9; }
        .top .what { margin-inline-start: auto; text-align: end; }
        .top .what b { display: block; font-size: 15px; }
        .body { padding: 16px 20px 18px; display: grid; gap: 14px; }
        .who { display: flex; flex-wrap: wrap; gap: 6px 28px; align-items: end; border-bottom: 1px solid var(--line); padding-bottom: 12px; }
        .who h2 { font-size: 21px; line-height: 1.35; flex-basis: 100%; }
        .who dt, .tile dt { font-size: 11px; color: var(--quiet); }
        .who dd { font-weight: 600; }
        .figures { display: grid; grid-template-columns: 150px 1fr; gap: 16px; align-items: center; }
        .ring { position: relative; width: 132px; height: 132px; margin: 0 auto; }
        .ring svg { width: 100%; height: 100%; transform: rotate(-90deg); }
        .ring div { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; }
        .ring b { font-size: 25px; line-height: 1.2; }
        .ring small { font-size: 11px; color: var(--quiet); }
        .tiles { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; }
        .tile { border-radius: 12px; padding: 9px 10px; border-inline-start: 4px solid currentcolor; }
        .tile dd { font-size: 22px; font-weight: 700; line-height: 1.25; }
        .tile dt { color: inherit; }
        .before { grid-column: 1 / -1; font-size: 13px; color: var(--quiet); }
        .before b { color: var(--ink); }
        .present { background: #e8f3dd; color: #34552d; } .late { background: #fdf0c9; color: #8a4b06; } .half_day { background: #e3edfb; color: #1c4aa8; }
        .absent { background: #fde4e7; color: #a80f34; } .leave { background: #efe4f3; color: #5b3260; } .excused { background: #ebe8ec; color: #4a434f; }
        h3 { font-size: 14px; color: var(--brand-dark); margin-bottom: 6px; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; border: 1px solid var(--line); border-radius: 12px; overflow: hidden; }
        th, td { padding: 7px 10px; text-align: start; border-bottom: 1px solid var(--line); }
        tr:last-child > * { border-bottom: 0; }
        thead th { background: var(--brand-soft); color: var(--brand-dark); font-size: 12px; }
        tbody th { font-weight: 600; white-space: nowrap; }
        tbody th small { display: block; font-weight: 400; color: var(--quiet); }
        .mark { display: inline-block; border-radius: 8px; padding: 2px 10px; font-weight: 600; font-size: 13px; }
        .none { color: #a49aa8; }
        .off { color: var(--quiet); background: #faf5ea; }
        .month { table-layout: fixed; }
        .month th { text-align: center; padding: 6px 2px; }
        .month td { vertical-align: top; padding: 4px; height: 58px; border-inline-end: 1px solid var(--line); }
        .month td:last-child { border-inline-end: 0; }
        .month .day { display: block; font-size: 11px; font-weight: 700; color: var(--quiet); }
        .month .mark { display: flex; justify-content: space-between; gap: 4px; padding: 0 6px; margin-top: 2px; border-radius: 6px; font-size: 11px; line-height: 1.55; }
        .month .mark span { font-weight: 400; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .month .holiday { font-size: 10px; line-height: 1.3; color: var(--quiet); overflow-wrap: anywhere; }
        .legend { display: flex; flex-wrap: wrap; gap: 5px 14px; font-size: 11px; color: var(--quiet); margin-top: 6px; }
        .legend b { display: inline-block; min-width: 20px; text-align: center; border-radius: 5px; padding: 0 4px; }
        .notable { columns: 2; column-gap: 24px; list-style: none; font-size: 13px; }
        .notable li { display: flex; justify-content: space-between; gap: 8px; padding: 4px 0; border-bottom: 1px dashed var(--line); break-inside: avoid; }
        .note { border-radius: 12px; padding: 10px 14px; background: var(--brand-soft); border-inline-start: 4px solid var(--brand); }
        .note.good { background: #e8f3dd; border-color: var(--leaf); } .note.low { background: #fdf0c9; border-color: #d08a16; }
        .signatures { display: flex; justify-content: space-between; gap: 18px; margin-top: 30px; }
        .signatures div { flex: 1; max-width: 170px; border-top: 1px solid #8d8391; padding-top: 4px; text-align: center; font-size: 12px; color: var(--quiet); }
        .made { text-align: center; font-size: 11px; color: var(--quiet); }
        @media (max-width: 640px) {
            body { padding: 8px; }
            .top { flex-wrap: wrap; padding: 14px; } .top .what { margin-inline-start: 0; flex-basis: 100%; text-align: start; }
            .body { padding: 14px; }
            .figures { grid-template-columns: 1fr; } .tiles { grid-template-columns: repeat(2, 1fr); }
            th, td { padding: 7px 6px; } .mark { padding: 2px 7px; font-size: 12px; }
            .month td { height: 46px; padding: 2px; } .month .mark { justify-content: center; padding: 0 2px; } .month .mark span { display: none; }
            .notable { columns: 1; }
        }
        @page { size: A4 portrait; margin: 9mm; }
        @media print {
            body { padding: 0; background: #fff; }
            .toolbar { display: none; }
            .sheet { max-width: none; margin: 0; border-radius: 0; box-shadow: none; background: #fff; break-after: page; }
            .sheet:last-of-type { break-after: auto; }
            .top { border-radius: 10px; }
            .body { padding: 12px 4px 0; gap: 11px; }
            tr, .note, .figures, .signatures { break-inside: avoid; }
            /* The calendar already shows these, and one student must fit on one page. */
            .extra { display: none; }
            .ring { width: 112px; height: 112px; }
            .month td { height: 50px; padding: 3px; }
            .month .mark { font-size: 10px; line-height: 1.45; margin-top: 1px; }
            .signatures { margin-top: 24px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        @if ($left > 0)<p>{{ __('Not all reports are here: :count more. Choose one class to print the rest.', ['count' => $left]) }}</p>@endif
        @if (count($sheets) === 1)<a href="{{ request()->fullUrlWithQuery(['format' => 'pdf']) }}" rel="nofollow">{{ __('Download PDF') }}</a>@endif
        <button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button>
    </div>
    @foreach ($sheets as $sheet)
        @php
            ['student' => $student, 'counts' => $counts, 'rate' => $rate, 'before' => $before] = $sheet;
            $tiles = array_filter(['present' => $counts['present'], 'late' => $counts['late'], 'half_day' => $counts['half_day'], 'absent' => $counts['absent'], 'leave' => $counts['leave'], 'excused' => $counts['excused']],
                fn (int $count, string $key): bool => $count > 0 || in_array($key, ['present', 'late', 'absent', 'leave'], true), ARRAY_FILTER_USE_BOTH);
            $step = $rate === null || $before === null ? null : round($rate - $before, 1);
        @endphp
        <article class="sheet">
            <header class="top">
                <img src="{{ $tenant->logoUrl() }}" alt="">
                <div>
                    <h1><bdi>{{ $tenant->name }}</bdi></h1>
                    <p><bdi>{{ $tenant->address }}</bdi> @if ($tenant->contact_phone)<bdi dir="ltr">{{ $tenant->contact_phone }}</bdi>@endif</p>
                </div>
                <div class="what"><b>{{ $title }}</b><span>{{ $when }}</span></div>
            </header>
            <div class="body">
                <div class="who">
                    <h2><bdi>{{ $student->name }}</bdi></h2>
                    @foreach ([__('Father name') => $student->father_name, __('Class') => implode(' · ', array_filter([$student->class?->name, $student->section?->name])), __('Academic session') => $student->academicSession?->name, __('Admission number') => $student->admission_number, __('Roll number') => $student->roll_number] as $label => $value)
                        @if (filled($value))<dl><dt>{{ $label }}</dt><dd><bdi>{{ $value }}</bdi></dd></dl>@endif
                    @endforeach
                </div>

                <section class="figures" aria-label="{{ __('Attendance') }}">
                    <div class="ring">
                        <svg viewBox="0 0 100 100" aria-hidden="true">
                            <circle cx="50" cy="50" r="42" fill="none" stroke="#ece4d4" stroke-width="11" />
                            @if ($rate !== null && $rate > 0)
                                <circle cx="50" cy="50" r="42" fill="none" stroke="{{ $sheet['limit'] === null ? '#6f9f56' : '#d08a16' }}" stroke-width="11" stroke-linecap="round" stroke-dasharray="{{ round($round * $rate / 100, 2) }} {{ round($round, 2) }}" />
                            @endif
                        </svg>
                        <div><b>{{ $percent($rate) }}</b><small>{{ __('Attendance') }}</small></div>
                    </div>
                    <div class="tiles" style="grid-template-columns: repeat({{ count($tiles) }}, 1fr)">
                        @foreach ($tiles as $key => $count)
                            <dl class="tile {{ $key }}"><dt>{{ $status($key) }}</dt><dd>{{ $count }}</dd></dl>
                        @endforeach
                        <p class="before">
                            {{ __('Working days: :count.', ['count' => $sheet['working']]) }} {{ __('Sessions marked: :count.', ['count' => $sheet['marked']]) }}
                            @if ($step !== null)
                                {{ match ($period['kind']) { 'week' => __('The week before:'), 'month' => __('The month before:'), default => __('The time before:') } }} <b>{{ $percent($before) }}</b>
                                @if ($step != 0)<b style="color: {{ $step > 0 ? '#34552d' : '#a80f34' }}">{{ $whole(($step > 0 ? '▲ +' : '▼ −').abs($step)) }}</b>@endif
                            @endif
                            @if ($until){{ __('Counted up to :date.', ['date' => $day(Carbon\CarbonImmutable::parse($until))]) }}@endif
                        </p>
                    </div>
                </section>

                <section>
                    <h3>{{ $layout === 'months' ? __('Month by month') : __('Day by day') }}</h3>
                    @if ($layout === 'months')
                        <table>
                            <thead><tr><th scope="col">{{ __('Month') }}</th>@foreach (array_keys($tiles) as $key)<th scope="col">{{ $status($key) }}</th>@endforeach<th scope="col">{{ __('Attendance') }}</th></tr></thead>
                            <tbody>
                                @foreach ($sheet['months'] as $one)
                                    <tr><th scope="row">{{ $month($one['month']) }}</th>@foreach (array_keys($tiles) as $key)<td>{{ $one['counts'][$key] ?? 0 }}</td>@endforeach<td><b>{{ $percent($one['rate']) }}</b></td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @elseif ($layout === 'days')
                        <table>
                            <thead><tr><th scope="col">{{ __('Date') }}</th>@foreach ($sheet['sessions'] as $name)<th scope="col"><bdi>{{ $name }}</bdi></th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($sheet['days'] as $one)
                                    <tr @class(['off' => $one['off'] !== null])>
                                        <th scope="row">{{ $date($one['date'], 'dddd') }}<small>{{ $date($one['date'], 'D MMMM') }}</small></th>
                                        @if ($one['off'] !== null)
                                            <td colspan="{{ count($sheet['sessions']) }}">{{ $one['off'] === '' ? __('Day off') : __('Holiday') }} @if ($one['off'] !== '')– <bdi>{{ $one['off'] }}</bdi>@endif</td>
                                        @else
                                            @foreach ($one['marks'] as $mark)
                                                <td>
                                                    @if ($mark === null)<span class="none">{{ $one['ahead'] ? '' : '—' }}</span>
                                                    @else<span class="mark {{ $mark->status }}">{{ $status($mark->status) }}@if ($mark->status === 'late' && $mark->check_in) {{ $whole(substr($mark->check_in, 0, 5)) }}@endif</span>@endif
                                                </td>
                                            @endforeach
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <table class="month">
                            <thead><tr>@foreach (range(0, 6) as $at)<th scope="col">{{ $date($sheet['days'][0]['date']->subDays($lead)->addDays($at), 'ddd') }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach (array_chunk([...array_fill(0, $lead, null), ...$sheet['days']], 7) as $week)
                                    <tr>
                                        @foreach (array_pad($week, 7, null) as $one)
                                            <td @class(['off' => $one !== null && $one['off'] !== null])>
                                                @if ($one !== null)
                                                    <span class="day">{{ $one['date']->day }}</span>
                                                    @if ($one['off'] !== null)<span class="holiday"><bdi>{{ $one['off'] === '' ? __('Day off') : $one['off'] }}</bdi></span>@endif
                                                    @foreach ($one['marks'] as $at => $mark)
                                                        @if ($mark !== null)<b class="mark {{ $mark->status }}" title="{{ $sheet['sessions'][$at] }}: {{ $status($mark->status) }}"><span><bdi>{{ $sheet['sessions'][$at] }}</bdi></span>{{ $letters[$mark->status] ?? '' }}</b>@endif
                                                    @endforeach
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="legend">
                            @foreach (array_keys($letters) as $key)<span><b class="{{ $key }}">{{ $letters[$key] }}</b> {{ $status($key) }}</span>@endforeach
                            @if (count($sheet['sessions']) > 1)<span>{{ __('In each day, from top to bottom:') }} <bdi>{{ implode(' · ', $sheet['sessions']) }}</bdi></span>@endif
                        </div>
                    @endif
                </section>

                @if (count($sheet['by_session']) > 1)
                    <section>
                        <h3>{{ __('By session') }}</h3>
                        <table>
                            <thead><tr><th scope="col">{{ __('Attendance session') }}</th>@foreach (array_keys($tiles) as $key)<th scope="col">{{ $status($key) }}</th>@endforeach<th scope="col">{{ __('Attendance') }}</th></tr></thead>
                            <tbody>
                                @foreach ($sheet['by_session'] as $one)
                                    <tr><th scope="row"><bdi>{{ $one['name'] }}</bdi></th>@foreach (array_keys($tiles) as $key)<td>{{ $one['counts'][$key] ?? 0 }}</td>@endforeach<td><b>{{ $percent($one['rate']) }}</b></td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                @endif

                @if ($period['kind'] === 'month' && $sheet['notable'] !== [])
                    <section class="extra">
                        <h3>{{ __('Absent, late and on leave') }}</h3>
                        <ul class="notable">
                            @foreach (array_slice($sheet['notable'], 0, 16) as $one)
                                <li><span>{{ $date($one['date'], 'ddd D MMM') }} · <bdi>{{ $one['session'] }}</bdi></span><span class="mark {{ $one['status'] }}">{{ $status($one['status']) }}@if ($one['status'] === 'late' && $one['time']) {{ $whole($one['time']) }}@endif</span></li>
                            @endforeach
                            @if (count($sheet['notable']) > 16)<li>{{ __('And :count more in the calendar above.', ['count' => count($sheet['notable']) - 16]) }}</li>@endif
                        </ul>
                    </section>
                @endif

                @if ($sheet['full'])
                    <p class="note good">{{ __('MashaAllah! Present in every session.') }}</p>
                @elseif ($sheet['limit'] !== null)
                    <p class="note low">{{ __('The attendance is below :percent, the limit of the madrasa. Please speak with the office.', ['percent' => $whole($sheet['limit'].'%')]) }}</p>
                @else
                    <p class="note">{{ __('If something in this report is not right, please tell the office of the madrasa.') }}</p>
                @endif

                <div class="signatures">
                    <div>{{ __('Class teacher') }}</div>
                    <div>{{ __('Principal') }}</div>
                    <div>{{ __('Parent or guardian') }}</div>
                </div>
                <p class="made">{{ __('Made on :date', ['date' => $day(now($tenant->timezone ?: 'Asia/Karachi'))]) }}</p>
            </div>
        </article>
    @endforeach
</body>
</html>
