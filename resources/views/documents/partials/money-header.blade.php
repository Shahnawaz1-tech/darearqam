<header>
    @if ($tenant->logo_path)<img src="{{ $tenant->logoUrl() }}" alt="">@endif
    <div>
        <h1><bdi>{{ $tenant->name }}</bdi></h1>
        <p><bdi>{{ $tenant->address }}</bdi> @if ($tenant->contact_phone)<bdi dir="ltr">{{ $tenant->contact_phone }}</bdi>@endif</p>
    </div>
    <div class="copy">@isset($copy)<b>{{ $copy }}</b>@endisset<bdi dir="{{ $numberDir ?? 'ltr' }}">{{ $number }}</bdi></div>
</header>
