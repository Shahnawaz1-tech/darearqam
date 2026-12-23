<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Donation receipt') }} {{ $donation->number }}</title>
    @include('documents.partials.finance-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <section class="sheet">
        @include('documents.partials.money-header', ['copy' => __('Donation receipt'), 'number' => $donation->number])
        <h2>{{ __('Donation receipt') }}</h2>
        @if ($donation->cancelled_at)<p class="void">{{ __('Cancelled') }}</p>@endif
        <div class="grid">
            <div><b>{{ __('Received from') }}:</b> <bdi>{{ $donation->donor_name ?: __('A well-wisher') }}</bdi></div>
            <div><b>{{ __('Date') }}:</b> {{ $day($donation->received_on) }}</div>
            <div><b>{{ __('Fund') }}:</b> {{ \App\Models\Fund::label($donation->fund?->kind ?? 'general') }}</div>
            <div><b>{{ __('Paid by') }}:</b> {{ \App\Support\MoneyText::method($donation->method) }} @if ($donation->reference)<bdi>({{ $donation->reference }})</bdi>@endif</div>
        </div>
        <table>
            <tbody>
                <tr class="total"><td>{{ __('Amount') }}</td><td class="amount">{{ $money($donation->amount) }}</td></tr>
            </tbody>
        </table>
        @if ($donation->note)<p class="note"><bdi>{{ $donation->note }}</bdi></p>@endif
        <div class="signatures"><div>{{ __('Received by') }}: <bdi>{{ $donation->recorded_by_name }}</bdi></div><div>{{ __('Stamp') }}</div></div>
    </section>
</body>
</html>
