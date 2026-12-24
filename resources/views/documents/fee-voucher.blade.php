<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Fee challan') }}</title>
    @include('documents.partials.finance-print-style')
</head>
<body>
    <div class="toolbar">
        @if ($left > 0)<p class="void">{{ __('Not all challans are here: :count more. Choose a class to print the rest.', ['count' => $left]) }}</p>@endif
        <button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button>
    </div>
    @foreach ($sheets as ['bill' => $bill, 'arrears' => $arrears, 'account' => $account])
        @php($student = $bill->student)
        @php($owedBefore = $arrears->sum(fn ($other) => $other->balance))
        <section class="sheet challan">
            @foreach ([__('Office copy'), __('Parent copy')] as $copy)
                @unless ($loop->first)<div class="cut"></div>@endunless
                <div class="slip">
                    @include('documents.partials.money-header', ['copy' => $copy, 'number' => $bill->invoice_number])
                    <h2>{{ __('Fee challan') }}@if ($bill->billing_month) — {{ $month($bill->billing_month) }}@endif</h2>
                    @if ($bill->cancelled_at)<p class="void">{{ __('Cancelled') }}</p>@endif
                    <div class="grid">
                        <div><b>{{ __('Student') }}:</b> <bdi>{{ $student?->name }}</bdi></div>
                        <div><b>{{ __('Father name') }}:</b> <bdi>{{ $student?->father_name ?: '—' }}</bdi></div>
                        <div><b>{{ __('Class') }}:</b> <bdi>{{ $student?->class?->name ?: '—' }}</bdi></div>
                        <div><b>{{ __('Roll number') }}:</b> <bdi>{{ $student?->roll_number ?: $student?->admission_number ?: '—' }}</bdi></div>
                        <div><b>{{ __('Due date') }}:</b> {{ $day($bill->due_date) }}</div>
                    </div>
                    <table class="tight">
                        <thead><tr><th>{{ __('Details') }}</th><th class="amount">{{ __('Amount') }}</th></tr></thead>
                        <tbody>
                            @foreach ($bill->lines() as $line)
                                <tr><td><bdi>{{ $line['name'] }}</bdi></td><td class="amount">{{ $money($line['amount']) }}</td></tr>
                            @endforeach
                            @if ($bill->discount_amount > 0)<tr><td>{{ __('Concession') }}</td><td class="amount">{{ $money(-$bill->discount_amount) }}</td></tr>@endif
                            @if ($bill->paid_amount > 0)<tr><td>{{ __('Already paid') }}</td><td class="amount">{{ $money(-$bill->paid_amount) }}</td></tr>@endif
                            @if ($owedBefore > 0)
                                <tr><td>{{ __('Unpaid from before') }}: <bdi>{{ $arrears->map(fn ($other) => $other->billing_month ? $month($other->billing_month) : $other->title)->join('، ') }}</bdi></td><td class="amount">{{ $money($owedBefore) }}</td></tr>
                            @endif
                            <tr class="total"><td>{{ __('Total to pay') }}</td><td class="amount">{{ $money($bill->balance + $owedBefore) }}</td></tr>
                        </tbody>
                    </table>
                    @if ($note)<p class="note"><bdi>{{ $note }}</bdi></p>@endif
                    @if ($loop->last && $account)
                        @include('documents.partials.how-to-pay', ['account' => $account, 'number' => $bill->invoice_number])
                    @endif
                    <div class="signatures"><div>{{ __('Received by') }}</div><div>{{ __('Date') }}</div></div>
                </div>
            @endforeach
        </section>
    @endforeach
</body>
</html>
