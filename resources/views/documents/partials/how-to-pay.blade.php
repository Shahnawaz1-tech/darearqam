<div class="pay">
    @if ($account->qr_path)<img src="{{ \App\Support\Homepage\PublicImage::url($account->qr_path) }}" alt="{{ __('Payment QR code') }}">@endif
    <div>
        <h3>{{ __('How to pay') }}</h3>
        <div class="pay-lines">
            @if ($account->bank_name)<p><b>{{ __('Bank') }}:</b> <bdi>{{ $account->bank_name }}</bdi></p>@endif
            <p><b>{{ __('Account title') }}:</b> <bdi>{{ $account->account_title }}</bdi></p>
            @if ($account->account_number)<p><b>{{ __('Account number') }}:</b> <bdi dir="ltr">{{ $account->account_number }}</bdi></p>@endif
            @if ($account->raast_id)<p><b>{{ __('Raast ID') }}:</b> <bdi dir="ltr">{{ $account->raast_id }}</bdi></p>@endif
        </div>
        @if ($account->iban)<p><b>{{ __('IBAN') }}:</b> <bdi dir="ltr">{{ implode(' ', str_split($account->iban, 4)) }}</bdi></p>@endif
        <p>{{ __('Write challan number :number in the payment remarks, and show the bank receipt to the office.', ['number' => $number]) }}</p>
    </div>
</div>
