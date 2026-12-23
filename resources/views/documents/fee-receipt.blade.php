<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Fee receipt') }} {{ $payment->receipt_number }}</title>
    @include('documents.partials.finance-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    @php($total = $payments->sum(fn ($row) => $row->amount - $row->reversals->sum('amount')))
    <section class="sheet">
        @include('documents.partials.money-header', ['copy' => __('Fee receipt'), 'number' => $payments->first()->receipt_number])
        <h2>{{ __('Fee receipt') }}</h2>
        @if ($total === 0)<p class="void">{{ __('Reversed') }}</p>@endif
        <div class="grid">
            <div><b>{{ __('Student') }}:</b> <bdi>{{ $student?->name }}</bdi></div>
            <div><b>{{ __('Father name') }}:</b> <bdi>{{ $student?->father_name ?: '—' }}</bdi></div>
            <div><b>{{ __('Class') }}:</b> <bdi>{{ $student?->class?->name ?: '—' }}</bdi></div>
            <div><b>{{ __('Roll number') }}:</b> <bdi>{{ $student?->roll_number ?: $student?->admission_number ?: '—' }}</bdi></div>
            <div><b>{{ __('Paid on') }}:</b> {{ $day($payment->paid_at) }}</div>
            <div><b>{{ __('Paid by') }}:</b> {{ \App\Support\MoneyText::method($payment->method) }} @if ($payment->reference)<bdi>({{ $payment->reference }})</bdi>@endif</div>
        </div>
        <table>
            <thead><tr><th>{{ __('Receipt') }}</th><th>{{ __('Bill') }}</th><th>{{ __('Details') }}</th><th class="amount">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($payments as $row)
                    <tr>
                        <td><bdi dir="ltr">{{ $row->receipt_number }}</bdi></td>
                        <td><bdi dir="ltr">{{ $row->invoice?->invoice_number }}</bdi></td>
                        <td><bdi>{{ $row->invoice?->title }}</bdi></td>
                        <td class="amount">{{ $money($row->amount) }}</td>
                    </tr>
                    @foreach ($row->reversals as $reversal)
                        <tr><td></td><td></td><td>{{ __('Reversed') }}: <bdi>{{ $reversal->reason }}</bdi></td><td class="amount">{{ $money(-$reversal->amount) }}</td></tr>
                    @endforeach
                @endforeach
                <tr class="total"><td colspan="3">{{ __('Total received') }}</td><td class="amount">{{ $money($total) }}</td></tr>
                <tr><td colspan="3">{{ __('Left to pay today') }}</td><td class="amount">{{ $money($left) }}</td></tr>
            </tbody>
        </table>
        <div class="signatures"><div>{{ __('Received by') }}: <bdi>{{ $payment->recorded_by_name }}</bdi></div><div>{{ __('Stamp') }}</div></div>
    </section>
</body>
</html>
