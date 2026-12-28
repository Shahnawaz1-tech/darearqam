@php
    $status = App\Services\Attendance\AttendanceReports::status(...);
    $percent = fn (?float $rate): string => $rate === null ? '—' : rtrim(rtrim(number_format($rate, 1), '0'), '.').'%';
    $shown = array_keys(array_filter($total['counts'], fn (int $count, string $key): bool => $count > 0 || in_array($key, ['present', 'late', 'absent', 'leave'], true), ARRAY_FILTER_USE_BOTH));
@endphp
@include('documents.pdf.layout')
<h2 style="margin-top: 10pt">{{ implode(' · ', array_filter([$class, $section])) }}</h2>
<table class="tiles">
    <tr>
        <td class="rate"><b>{{ $percent($total['rate']) }}</b><br>{{ __('Attendance') }}</td>
        @foreach ($shown as $key)<td class="{{ $key }}"><b>{{ $total['counts'][$key] }}</b><br>{{ $status($key) }}</td>@endforeach
    </tr>
</table>
<p class="quiet">{{ __('Working days: :count.', ['count' => $working]) }} {{ __('Counted up to :date.', ['date' => $day($until)]) }} {{ __('Students: :value', ['value' => count($rows)]) }}</p>
<h3>{{ __('Students') }}</h3>
<table class="grid">
    <thead><tr><th class="number">{{ __('Roll number') }}</th><th>{{ __('Name') }}</th>@if ($section === null)<th>{{ __('Section') }}</th>@endif @foreach ($shown as $key)<th class="number">{{ $status($key) }}</th>@endforeach<th class="number">{{ __('Attendance') }}</th></tr></thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                <td class="number">{{ $row['roll_number'] ?? '—' }}</td><td><b>{{ $row['name'] }}</b></td>@if ($section === null)<td>{{ $row['section'] }}</td>@endif
                @foreach ($shown as $key)<td class="number">{{ $row['counts'][$key] }}</td>@endforeach
                <td class="number @if ($row['is_low']) absent @endif"><b>{{ $percent($row['rate']) }}</b></td>
            </tr>
        @endforeach
    </tbody>
</table>
@foreach ([[__('By session'), __('Attendance session'), $sessions, 'name'], [__('By section'), __('Section'), $sections, 'name'], [$by_month ? __('Month by month') : __('Day by day'), $by_month ? __('Month') : __('Date'), $trend, 'period']] as [$heading, $first, $list, $name])
    @continue(count($list) < 2)
    <h3>{{ $heading }}</h3>
    <table class="grid">
        <thead><tr><th>{{ $first }}</th>@foreach ($shown as $key)<th class="number">{{ $status($key) }}</th>@endforeach<th class="number">{{ __('Attendance') }}</th></tr></thead>
        <tbody>
            @foreach ($list as $one)
                <tr><td><b>{{ $name === 'period' ? $period($one['period']) : $one['name'] }}</b></td>@foreach ($shown as $key)<td class="number">{{ $one['counts'][$key] }}</td>@endforeach<td class="number"><b>{{ $percent($one['rate']) }}</b></td></tr>
            @endforeach
        </tbody>
    </table>
@endforeach
@if ($absences !== [])
    <h3>{{ __('Absences') }}</h3>
    <table class="grid">
        <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Attendance session') }}</th><th class="number">{{ __('Roll number') }}</th><th>{{ __('Name') }}</th></tr></thead>
        <tbody>@foreach ($absences as $one)<tr><td>{{ $day($one['date']) }}</td><td>{{ $one['session'] }}</td><td class="number">{{ $one['roll_number'] ?? '—' }}</td><td>{{ $one['name'] }}</td></tr>@endforeach</tbody>
    </table>
    @if ($absences_left > 0)<p class="quiet">{{ __('And :count more. Choose a shorter time to see all of them.', ['count' => $absences_left]) }}</p>@endif
@endif
<p class="quiet" style="margin-top: 14pt; text-align: center">{{ __('Made on :date', ['date' => App\Support\MoneyText::day(now($tenant?->timezone ?: 'Asia/Karachi'))]) }}</p>
