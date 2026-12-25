<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @include('documents.partials.finance-print-style')
</head>
<body>
    <div class="toolbar">
        @if ($left > 0)<p class="void">{{ __('Not all rows are here: :count more. Narrow the list to print the rest.', ['count' => $left]) }}</p>@endif
        <button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button>
    </div>
    <section class="sheet">
        @include('documents.partials.money-header', ['number' => $day(now($tenant->timezone ?: 'Asia/Karachi')), 'numberDir' => 'auto'])
        <h2>{{ $title }}</h2>
        @if ($subtitle)<p>{{ $subtitle }}</p>@endif
        @foreach ($tables as $table)
            @isset($table['heading'])<h3>{{ $table['heading'] }}</h3>@endisset
            <table class="tight">
                <thead>
                    <tr>
                        @foreach ($table['headings'] as $column => $heading)
                            <th @class(['amount' => in_array($column, $table['amounts'], true)])>{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($table['rows'] as $row)
                        <tr @class(['total' => $loop->last && ($table['total'] ?? false)])>
                            @foreach ($row as $column => $value)
                                <td @class(['amount' => in_array($column, $table['amounts'], true)])><bdi>{{ in_array($column, $table['amounts'], true) && is_int($value) ? $money($value) : $value }}</bdi></td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($table['headings']) }}">{{ __('Nothing to show.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endforeach
    </section>
</body>
</html>
