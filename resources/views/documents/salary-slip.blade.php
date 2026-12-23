<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Salary slip') }}</title>
    @include('documents.partials.finance-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    @foreach ($slips as $slip)
        <section class="sheet">
            @include('documents.partials.money-header', ['copy' => __('Salary slip'), 'number' => $slip->number])
            <h2>{{ __('Salary slip') }} — {{ $month($slip->month) }}</h2>
            @if ($slip->status === 'cancelled')<p class="void">{{ __('Cancelled') }}</p>@endif
            <div class="grid">
                <div><b>{{ __('Name') }}:</b> <bdi>{{ $slip->person?->name }}</bdi></div>
                <div><b>{{ __('Job') }}:</b> <bdi>{{ $slip->person?->job_title ?: '—' }}</bdi></div>
                @if ($slip->paid_on)
                    <div><b>{{ __('Paid on') }}:</b> {{ $day($slip->paid_on) }}</div>
                    <div><b>{{ __('Paid by') }}:</b> {{ \App\Support\MoneyText::method($slip->method) }} @if ($slip->reference)<bdi>({{ $slip->reference }})</bdi>@endif</div>
                @endif
            </div>
            <table>
                <thead><tr><th>{{ __('Details') }}</th><th class="amount">{{ __('Amount') }}</th></tr></thead>
                <tbody>
                    <tr><td>{{ __('Salary') }}</td><td class="amount">{{ $money($slip->basic) }}</td></tr>
                    @if ($slip->additions)<tr><td>{{ __('Additions') }}: <bdi>{{ $slip->additions_note }}</bdi></td><td class="amount">{{ $money($slip->additions) }}</td></tr>@endif
                    @if ($slip->deductions)<tr><td>{{ __('Deductions') }}: <bdi>{{ $slip->deductions_note }}</bdi></td><td class="amount">{{ $money(-$slip->deductions) }}</td></tr>@endif
                    <tr class="total"><td>{{ __('Net pay') }}</td><td class="amount">{{ $money($slip->net) }}</td></tr>
                </tbody>
            </table>
            <div class="signatures"><div>{{ __('Received by') }}</div><div>{{ __('Stamp') }}</div></div>
        </section>
    @endforeach
</body>
</html>
