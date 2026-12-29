<header class="letterhead {{ !empty($resultCardHeader) ? 'result-letterhead' : '' }}">
    <img src="{{ $tenant->logoUrl() }}" alt="">
    <div>
        <p class="bismillah" lang="ar" dir="rtl">بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ</p>
        <h1><bdi>{{ $tenant->name }}</bdi></h1>
        @if (empty($resultCardHeader) && $tenant->tagline)<p><bdi>{{ $tenant->tagline }}</bdi></p>@endif
        @if ($tenant->address || $tenant->contact_phone)
            <p><bdi>{{ $tenant->address }}</bdi>@if ($tenant->address && $tenant->contact_phone) · @endif<bdi dir="ltr">{{ $tenant->contact_phone }}</bdi></p>
        @endif
    </div>
    @if (!empty($resultCardHeader) && !empty($photo))
        <img class="header-photo" src="{{ $photo }}" alt="" onerror="this.style.visibility='hidden'">
    @else
        <div class="side"></div>
    @endif
</header>
<div class="title">
    <h2>{{ $heading }}</h2>
    @if (! empty($under))<p>@foreach (array_filter((array) $under) as $part)@unless ($loop->first) — @endunless<bdi>{{ $part }}</bdi>@endforeach</p>@endif
</div>
