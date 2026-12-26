<header class="letterhead">
    <img src="{{ $tenant->logoUrl() }}" alt="">
    <div>
        <p class="bismillah" lang="ar" dir="rtl">بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ</p>
        <h1><bdi>{{ $tenant->name }}</bdi></h1>
        @if ($tenant->tagline)<p><bdi>{{ $tenant->tagline }}</bdi></p>@endif
        @if ($tenant->address || $tenant->contact_phone)
            <p><bdi>{{ $tenant->address }}</bdi>@if ($tenant->address && $tenant->contact_phone) · @endif<bdi dir="ltr">{{ $tenant->contact_phone }}</bdi></p>
        @endif
    </div>
    <div class="side"></div>
</header>
<div class="title">
    <h2>{{ $heading }}</h2>
    @if (! empty($under))<p>@foreach (array_filter((array) $under) as $part)@unless ($loop->first) — @endunless<bdi>{{ $part }}</bdi>@endforeach</p>@endif
</div>
