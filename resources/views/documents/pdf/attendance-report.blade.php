@php
    $status = App\Services\Attendance\AttendanceReports::status(...);
    $date = fn ($day, string $format): string => $day->settings(['locale' => app()->getLocale()])->isoFormat($format);
    $percent = fn (?float $rate): string => $rate === null ? '—' : rtrim(rtrim(number_format($rate, 1), '0'), '.').'%';
    ['student' => $student, 'counts' => $counts] = $sheet;
    $shown = array_keys(array_filter($counts, fn (int $count, string $key): bool => $count > 0 || in_array($key, ['present', 'late', 'absent', 'leave'], true), ARRAY_FILTER_USE_BOTH));
    $facts = array_filter([
        [__('Father name'), $student->father_name], [__('Class'), implode(' · ', array_filter([$student->class?->name, $student->section?->name]))],
        [__('Academic session'), $student->academicSession?->name], [__('Admission number'), $student->admission_number], [__('Roll number'), $student->roll_number],
    ], fn (array $fact): bool => filled($fact[1]));
@endphp
@include('documents.pdf.layout')
<table style="margin-top: 10pt">
    <tr>
        <td style="vertical-align: top">
            <h2>{{ $student->name }}</h2>
            <table>
                @foreach (array_chunk($facts, 2) as $pair)
                    <tr>@foreach ($pair as [$label, $value])<td style="padding: 2pt 0"><span class="quiet">{{ $label }}</span><br><b>{{ $value }}</b></td>@endforeach</tr>
                @endforeach
            </table>
        </td>
        @if (isset($pictures['photo']))<td width="80" style="text-align: {{ $rtl ? 'left' : 'right' }}"><img src="var:photo" height="78" alt=""></td>@endif
    </tr>
</table>
<table class="tiles" style="margin-top: 8pt">
    <tr>
        <td class="rate"><b>{{ $percent($sheet['rate']) }}</b><br>{{ __('Attendance') }}</td>
        @foreach ($shown as $key)<td class="{{ $key }}"><b>{{ $counts[$key] }}</b><br>{{ $status($key) }}</td>@endforeach
    </tr>
</table>
<p class="quiet">
    {{ __('Working days: :count.', ['count' => $sheet['working']]) }} {{ __('Sessions marked: :count.', ['count' => $sheet['marked']]) }}
    @if ($until){{ __('Counted up to :date.', ['date' => App\Support\MoneyText::day(Carbon\CarbonImmutable::parse($until))]) }}@endif
</p>

@if (count($sheet['by_session']) > 1)
    <h3>{{ __('By session') }}</h3>
    <table class="grid">
        <thead><tr><th>{{ __('Attendance session') }}</th>@foreach ($shown as $key)<th class="number">{{ $status($key) }}</th>@endforeach<th class="number">{{ __('Attendance') }}</th></tr></thead>
        <tbody>
            @foreach ($sheet['by_session'] as $one)
                <tr><td><b>{{ $one['name'] }}</b></td>@foreach ($shown as $key)<td class="number">{{ $one['counts'][$key] ?? 0 }}</td>@endforeach<td class="number"><b>{{ $percent($one['rate']) }}</b></td></tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($layout === 'months')
    <h3>{{ __('Month by month') }}</h3>
    <table class="grid">
        <thead><tr><th>{{ __('Month') }}</th>@foreach ($shown as $key)<th class="number">{{ $status($key) }}</th>@endforeach<th class="number">{{ __('Attendance') }}</th></tr></thead>
        <tbody>
            @foreach ($sheet['months'] as $one)
                <tr><td><b>{{ App\Support\MoneyText::month($one['month']) }}</b></td>@foreach ($shown as $key)<td class="number">{{ $one['counts'][$key] ?? 0 }}</td>@endforeach<td class="number"><b>{{ $percent($one['rate']) }}</b></td></tr>
            @endforeach
        </tbody>
    </table>
@else
    <h3>{{ __('Day by day') }}</h3>
    <table class="grid">
        <thead><tr><th>{{ __('Date') }}</th>@foreach ($sheet['sessions'] as $name)<th>{{ $name }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($sheet['days'] as $one)
                @continue($one['ahead'])
                <tr>
                    <td><b>{{ $date($one['date'], 'dddd') }}</b> <span class="quiet">{{ $date($one['date'], 'D MMMM') }}</span></td>
                    @if ($one['off'] !== null)
                        <td class="off" colspan="{{ max(1, count($sheet['sessions'])) }}">{{ $one['off'] === '' ? __('Day off') : __('Holiday').' – '.$one['off'] }}</td>
                    @else
                        @foreach ($one['marks'] as $mark)<td class="{{ $mark?->status }}">{{ $mark === null ? '—' : $status($mark->status) }}@if ($mark?->status === 'late' && $mark->check_in) {{ substr($mark->check_in, 0, 5) }}@endif</td>@endforeach
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
<p class="quiet" style="margin-top: 14pt; text-align: center">{{ __('Made on :date', ['date' => App\Support\MoneyText::day(now($tenant?->timezone ?: 'Asia/Karachi'))]) }}</p>
