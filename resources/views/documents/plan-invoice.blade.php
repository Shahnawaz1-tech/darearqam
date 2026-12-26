<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Invoice') }} {{ $invoice->number() }}</title>
    @include('documents.partials.finance-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <section class="sheet">
        <header>
            <div>
                <h1>{{ __('Madrasa Management') }}</h1>
                <p>@foreach ($office as $line)<bdi>{{ $line }}</bdi>@if (! $loop->last) · @endif @endforeach</p>
            </div>
            <div class="copy"><b>{{ __('Invoice') }}</b><bdi dir="ltr">{{ $invoice->number() }}</bdi></div>
        </header>
        @if ($invoice->cancelled_at !== null)
            <p class="void">{{ __('Cancelled') }}</p>
        @elseif ($left === 0)
            <h2>{{ __('Paid') }}</h2>
        @endif
        <div class="grid" style="grid-template-columns: 1fr 1fr">
            <div><b>{{ __('Madrasa') }}:</b> <bdi>{{ $invoice->madrasa?->name }}</bdi></div>
            <div><b>{{ __('City') }}:</b> <bdi>{{ $invoice->madrasa?->city ?: '—' }}</bdi></div>
            <div><b>{{ __('Invoice date') }}:</b> {{ $day($invoice->issued_on) }}</div>
            <div><b>{{ __('Pay by') }}:</b> {{ $day($invoice->due_on) }}</div>
        </div>
        <table>
            <thead><tr><th>{{ __('For') }}</th><th class="amount">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                <tr>
                    <td>
                        <bdi>{{ $invoice->title }}</bdi>
                        @if ($invoice->period_from && $invoice->period_to)
                            <br><small>{{ __(':from to :to', ['from' => $day($invoice->period_from), 'to' => $day($invoice->period_to)]) }}</small>
                        @endif
                    </td>
                    <td class="amount">{{ $money($invoice->amount) }}</td>
                </tr>
                @foreach ($payments as $payment)
                    <tr>
                        <td>{{ __('Paid on') }} {{ $day($payment->paid_on) }} · {{ \App\Support\MoneyText::method($payment->method) }} · <bdi dir="ltr">{{ $payment->number() }}</bdi></td>
                        <td class="amount">{{ $money(-$payment->amount) }}</td>
                    </tr>
                    @if ($payment->refunded > 0)
                        <tr><td>{{ __('Paid back') }} · <bdi dir="ltr">{{ $payment->number() }}</bdi></td><td class="amount">{{ $money($payment->refunded) }}</td></tr>
                    @endif
                @endforeach
                <tr class="total"><td>{{ __('Left to pay') }}</td><td class="amount">{{ $money($left) }}</td></tr>
            </tbody>
        </table>
        @if ($invoice->note)<p class="note"><bdi>{{ $invoice->note }}</bdi></p>@endif
        @if ($accounts !== [])
            <h2>{{ __('How to pay') }}</h2>
            @foreach ($accounts as $account)
                <div class="pay"><div>
                    <h3><bdi>{{ $account['name'] }}</bdi></h3>
                    <p><b>{{ __('Account title') }}:</b> <bdi>{{ $account['account_title'] }}</bdi></p>
                    @if ($account['account_number'])<p><b>{{ __('Account number') }}:</b> <bdi dir="ltr">{{ $account['account_number'] }}</bdi></p>@endif
                    @if ($account['iban'])<p><b>{{ __('IBAN') }}:</b> <bdi dir="ltr">{{ trim(chunk_split($account['iban'], 4, ' ')) }}</bdi></p>@endif
                </div></div>
            @endforeach
        @endif
    </section>
</body>
</html>
