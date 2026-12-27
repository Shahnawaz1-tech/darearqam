<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- The browser offers this as the name of the PDF. --}}
    <title>{{ implode(' - ', array_filter([__('Student Admission Form'), $who['admission_number'], $who['name']])) }}</title>
    @include('documents.partials.exam-sheet-style')
    <style>
        .sheet { gap: 2.2mm; padding: 6mm 9mm; border-top: 2.2mm solid var(--plum); }
        .sheet > * { flex: 0 0 auto; }

        .head { display: grid; grid-template: "logo name face" auto "logo about face" auto / 27mm 1fr 27mm; gap: .6mm 5mm; align-content: center; text-align: center; }
        .logo { grid-area: logo; align-self: center; width: 27mm; height: 27mm; object-fit: contain; }
        .name { grid-area: name; align-self: end; }
        .about { grid-area: about; align-self: start; }
        .head h1 { font-size: 26px; line-height: 1.25; color: var(--plum-deep); overflow-wrap: anywhere; }
        .head p { font-size: 11.5px; line-height: 1.5; color: var(--quiet); overflow-wrap: anywhere; text-wrap: balance; }
        .head .bismillah { font-size: 16px; line-height: 1.7; color: var(--plum-deep); }
        .head .reach { font-weight: 600; color: var(--ink); }
        .face { grid-area: face; align-self: center; position: relative; display: grid; place-items: center; width: 27mm; height: 34mm; border: 1px dashed var(--plum); border-radius: 1.5mm; background: var(--soft); padding: 2mm; font-size: 10.5px; color: var(--quiet); }
        .face:has(img) { border-style: solid; }
        .face img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; border-radius: 1.2mm; background: #fff; }

        .band { border-radius: 1.2mm; border-bottom: .9mm solid var(--gold); background: var(--plum); padding: 1.6mm 4mm 1.4mm; text-align: center; color: #fff; }
        .band h2 { font-size: 17px; line-height: 1.4; letter-spacing: .08em; text-transform: uppercase; }
        [dir="rtl"] .band h2 { letter-spacing: 0; }
        html[lang="ur"] .head h1, html[lang="ur"] .band h2 { font-family: "Noto Nastaliq Urdu", "Jameel Noori Nastaleeq", serif; line-height: 1.9; }
        html[lang="ur"] .band { padding-bottom: 2.4mm; }

        /* Each row is always full: the last boxes grow into the space that is left. */
        .cells { display: flex; flex-wrap: wrap; border-top: 1px solid var(--line); border-inline-start: 1px solid var(--line); }
        .cells > div { flex: 1 1 30%; min-width: 0; min-height: 9.4mm; border-bottom: 1px solid var(--line); border-inline-end: 1px solid var(--line); padding: .4mm 2.4mm .5mm; }
        .cells > .wide { flex-basis: 100%; }
        .cells dt { font-size: 10.5px; line-height: 1.35; color: var(--quiet); }
        .cells dd { min-height: 1.35em; font-size: 13.5px; line-height: 1.35; font-weight: 600; overflow-wrap: anywhere; white-space: pre-line; }
        [dir="rtl"] .cells dd { font-size: 13px; line-height: 1.45; }
        .numbers { border-color: var(--gold); }
        .numbers > div { border-color: var(--gold); background: #fbf7ec; text-align: center; }

        /* What is left of the page goes to the rows, for room to write by hand. */
        .part { display: flex; flex-direction: column; break-inside: avoid; }
        .part .cells { flex: 1; }
        /* The signatures never stand alone on a second page. */
        .part:has(.papers) { break-after: avoid; }
        .part h3, .close h3 { margin: 0; background: #efe6ef; padding: .6mm 2.4mm; font-size: 13px; line-height: 1.4; color: var(--plum-deep); }
        .part h3 { display: flex; align-items: center; gap: 2mm; border: 1px solid var(--line); border-bottom: 0; break-after: avoid; }
        .part h3 b { display: grid; place-items: center; min-width: 4.8mm; height: 4.8mm; border-radius: 1mm; background: var(--plum); font-size: 11px; line-height: 1; color: #fff; }

        .papers { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1mm 4mm; border: 1px solid var(--line); padding: 1.5mm 2.4mm; list-style: none; font-size: 12px; line-height: 1.4; }
        .papers li { display: flex; align-items: center; gap: 1.8mm; }
        .tick { display: grid; place-items: center; flex: 0 0 auto; width: 3.8mm; height: 3.8mm; border: 1.2px solid var(--plum); border-radius: .6mm; color: #fff; }
        .tick.yes { background: var(--plum); }
        .tick svg { width: 3mm; height: 3mm; }

        .sheet > .close { display: grid; flex-grow: 3; grid-template-columns: 1fr 1fr; gap: 4mm; break-inside: avoid; }
        .close section { display: flex; flex-direction: column; border: 1px solid var(--line); }
        .close h3 { border-bottom: 1px solid var(--line); }
        .close .in { display: flex; flex: 1; flex-direction: column; gap: 1mm; padding: 2.4mm; font-size: 11.5px; }
        .close ul { padding-inline-start: 4mm; }
        .office .in { position: relative; padding-inline-end: 28mm; }
        .line { display: flex; align-items: flex-end; gap: 2mm; min-height: 6mm; line-height: 1.4; }
        .line span { flex: 1; border-bottom: 1px solid var(--quiet); font-weight: 600; }
        .stamp { position: absolute; inset-inline-end: 2.4mm; top: 50%; display: grid; place-items: center; width: 23mm; height: 23mm; border: 1px dashed var(--line); border-radius: 50%; transform: translateY(-50%); font-size: 10.5px; color: var(--quiet); }
        .sign { display: flex; gap: 5mm; margin-top: auto; padding-top: 10mm; }
        .sign div { flex: 2; border-top: 1px solid var(--ink); padding-top: .6mm; text-align: center; font-size: 11px; font-weight: 600; }
        .sign div + div { flex: 1; }
        .sign small { display: block; font-size: 11px; font-weight: 400; }

        /* On paper the size is always A4: this is only for reading the form on a phone. */
        @media screen and (max-width: 640px) {
            .toolbar button { width: 100%; }
            .sheet { gap: 12px; padding: 16px 12px; border-radius: 0 0 10px 10px; }
            .head { grid-template: "logo name face" auto "about about about" auto / 60px 1fr 60px; gap: 8px 10px; }
            .logo { width: 60px; height: 60px; }
            .name { align-self: center; }
            .face { width: 60px; height: 76px; padding: 4px; font-size: 10px; line-height: 1.3; }
            .head h1 { font-size: 19px; }
            .head p { font-size: 12px; }
            .head .bismillah { font-size: 14px; }
            .band h2 { font-size: 15px; }
            /* Two in a row. An answer too long for half the screen takes the whole row. */
            .cells > div { flex-basis: 45%; min-width: fit-content; min-height: 46px; padding: 4px 9px 5px; }
            .cells dt { font-size: 11px; }
            .cells dd { font-size: 14px; }
            .numbers > div { text-align: start; }
            .part h3, .close h3 { padding: 5px 9px; font-size: 14px; }
            .papers { grid-template-columns: 1fr; gap: 8px; padding: 10px 9px; font-size: 13px; }
            .sheet > .close { grid-template-columns: 1fr; gap: 12px; }
            .close .in { padding: 10px 9px; font-size: 13px; }
            .office .in { padding-inline-end: 104px; }
        }
        /* No margin on the page itself, or the browser prints the web address in it. The sheet
           brings its own, on every page it runs over. */
        @page { size: A4 portrait; margin: 0; }
        @media print {
            .sheet:not(.framed) { min-height: 296mm; padding: 6mm 9mm; box-decoration-break: clone; -webkit-box-decoration-break: clone; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <main class="sheet">
        <header class="head">
            <img class="logo" src="{{ $tenant->logoUrl() }}" alt="">
            <div class="name">
                <p class="bismillah" lang="ar" dir="rtl">بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ</p>
                <h1><bdi>{{ $tenant->name }}</bdi></h1>
            </div>
            <div class="about">
                @if ($tagline !== '')<p><bdi>{{ $tagline }}</bdi></p>@endif
                @if ($tenant->address)<p class="reach"><bdi>{{ $tenant->address }}</bdi></p>@endif
                @if ($tenant->contact_phone || $tenant->contact_email)
                    <p class="reach"><bdi dir="ltr">{{ implode(' · ', array_filter([$tenant->contact_phone, $tenant->contact_email])) }}</bdi></p>
                @endif
            </div>
            <div class="face">
                {{ __('Paste a photo here') }}
                @if ($who['photo'])<img src="{{ $who['photo'] }}" alt="{{ __('Photo') }}" onerror="this.remove()">@endif
            </div>
        </header>

        <div class="band"><h2>{{ __('Student Admission Form') }}</h2></div>

        <dl class="cells numbers">
            @foreach ($numbers as $cell)
                <div><dt>{{ $cell['label'] }}</dt><dd><bdi @if ($cell['ltr']) dir="ltr" @endif>{{ $cell['value'] }}</bdi></dd></div>
            @endforeach
        </dl>

        @foreach ($parts as $part)
            @php($wide = count(array_filter(array_column($part['cells'], 'wide'))))
            <section class="part" style="flex-grow: {{ $wide + (int) ceil((count($part['cells']) - $wide) / 3) }}">
                <h3><b>{{ $loop->iteration }}</b> <bdi>{{ $part['title'] }}</bdi></h3>
                <dl class="cells">
                    @foreach ($part['cells'] as $cell)
                        <div @class(['wide' => $cell['wide']])><dt><bdi>{{ $cell['label'] }}</bdi></dt><dd><bdi @if ($cell['ltr']) dir="ltr" @endif>{{ $cell['value'] }}</bdi></dd></div>
                    @endforeach
                </dl>
            </section>
        @endforeach

        @if ($papers !== [])
            <section class="part">
                <h3><b>{{ count($parts) + 1 }}</b> {{ __('Documents received') }}</h3>
                <ul class="papers">
                    @foreach ($papers as $paper)
                        <li>
                            <span @class(['tick', 'yes' => $paper['received']]) role="img" aria-label="{{ $paper['received'] ? __('Received') : __('Not received') }}">
                                @if ($paper['received'])<svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 6.5 5 9.5 10 3"/></svg>@endif
                            </span>
                            <bdi>{{ $paper['name'] }}</bdi>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="close">
            <section>
                <h3>{{ __('Declaration of the parent or guardian') }}</h3>
                <div class="in">
                    @if (count($declarations) === 1)
                        <p>{{ $declarations[0] }}</p>
                    @else
                        <ul>@foreach ($declarations as $declaration)<li>{{ $declaration }}</li>@endforeach</ul>
                    @endif
                    <div class="sign">
                        <div>{{ __('Signature of the parent or guardian') }}@if ($signedBy)<small><bdi>{{ $signedBy }}</bdi></small>@endif</div>
                        <div>{{ __('Date') }}</div>
                    </div>
                </div>
            </section>
            <section class="office">
                <h3>{{ __('For office use only') }}</h3>
                <div class="in">
                    <p class="line">{{ __('Approved by') }}: <span><bdi>{{ $approvedBy }}</bdi></span></p>
                    <p class="line">{{ __('Date') }}: <span></span></p>
                    <div class="sign"><div>{{ __('Signature of the principal') }}</div></div>
                    <div class="stamp">{{ __('Stamp') }}</div>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
