<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- The browser offers this as the name of the PDF. --}}
    <title>{{ implode(' - ', array_filter([__('Student Admission Form'), $who['admission_number'], $who['name']])) }}</title>
    @include('documents.partials.exam-sheet-style')
    <style>
        .sheet { gap: 2.2mm; padding: 7mm 8mm; border-top: 2.2mm solid var(--plum); }
        .sheet > * { flex: 0 0 auto; }

        .head { display: grid; grid-template-columns: 25mm 1fr 27mm; gap: 5mm; align-items: center; text-align: center; }
        .head > img { width: 25mm; height: 25mm; object-fit: contain; }
        .head h1 { font-size: 25px; line-height: 1.3; color: var(--plum-deep); overflow-wrap: anywhere; }
        .head p { font-size: 11.5px; color: var(--quiet); overflow-wrap: anywhere; }
        .head .bismillah { font-size: 15px; color: var(--plum-deep); }
        .face { position: relative; display: grid; place-items: center; width: 27mm; height: 33mm; border: 1px dashed var(--plum); border-radius: 1.5mm; background: var(--soft); padding: 2mm; font-size: 10.5px; color: var(--quiet); }
        .face:has(img) { border-style: solid; }
        .face img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; border-radius: 1.2mm; background: #fff; }

        .band { border-radius: 1.2mm; background: var(--plum); padding: 1.4mm 4mm; text-align: center; color: #fff; }
        .band h2 { font-size: 16px; letter-spacing: .06em; text-transform: uppercase; }
        [dir="rtl"] .band h2 { letter-spacing: 0; }
        html[lang="ur"] .head h1, html[lang="ur"] .band h2 { font-family: "Noto Nastaliq Urdu", "Jameel Noori Nastaleeq", serif; line-height: 1.9; }
        html[lang="ur"] .band { padding-bottom: 2.4mm; }

        /* Each row is always full: the last boxes grow into the space that is left. */
        .cells { display: flex; flex-wrap: wrap; border-top: 1px solid var(--line); border-inline-start: 1px solid var(--line); }
        .cells > div { flex: 1 1 30%; min-width: 0; min-height: 9.2mm; border-bottom: 1px solid var(--line); border-inline-end: 1px solid var(--line); padding: .4mm 2mm .5mm; }
        .cells > .wide { flex-basis: 100%; }
        .cells dt { font-size: 10px; line-height: 1.4; color: var(--quiet); }
        .cells dd { min-height: 1.4em; font-size: 13px; line-height: 1.4; font-weight: 600; overflow-wrap: anywhere; white-space: pre-line; }
        [dir="rtl"] .cells dt { font-size: 10.5px; line-height: 1.5; }
        [dir="rtl"] .cells dd { line-height: 1.45; }
        .numbers { border-color: var(--gold); }
        .numbers > div { flex-basis: 22%; border-color: var(--gold); background: #fbf7ec; }

        .part { break-inside: avoid; }
        /* The signatures never stand alone on a second page. */
        .part:has(.papers) { break-after: avoid; }
        .part h3 { display: flex; align-items: center; gap: 2mm; margin: 0; border: 1px solid var(--line); border-bottom: 0; background: #efe6ef; padding: .5mm 2mm; font-size: 12.5px; line-height: 1.45; color: var(--plum-deep); break-after: avoid; }
        .part h3 b { display: grid; place-items: center; min-width: 4.6mm; height: 4.6mm; border-radius: 1mm; background: var(--plum); font-size: 10.5px; line-height: 1; color: #fff; }

        .papers { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .8mm 4mm; border: 1px solid var(--line); padding: 1.3mm 2mm; list-style: none; font-size: 12px; line-height: 1.4; }
        .papers li { display: flex; align-items: center; gap: 1.6mm; }
        .tick { display: grid; place-items: center; flex: 0 0 auto; width: 3.8mm; height: 3.8mm; border: 1.2px solid var(--plum); border-radius: .6mm; color: #fff; }
        .tick.yes { background: var(--plum); }
        .tick svg { width: 3mm; height: 3mm; }

        .close { display: grid; grid-template-columns: 1fr 1fr; gap: 4mm; margin-top: auto; break-inside: avoid; }
        .close section { display: flex; flex-direction: column; border: 1px solid var(--line); }
        .close h3 { margin: 0; border-bottom: 1px solid var(--line); background: #efe6ef; padding: .7mm 2mm; font-size: 12.5px; line-height: 1.5; color: var(--plum-deep); }
        .close .in { display: flex; flex: 1; flex-direction: column; gap: 1mm; padding: 2mm; font-size: 11.5px; }
        .close ul { padding-inline-start: 4mm; }
        .office .in { position: relative; padding-inline-end: 27mm; }
        .line { display: flex; align-items: flex-end; gap: 2mm; min-height: 6mm; line-height: 1.4; }
        .line span { flex: 1; border-bottom: 1px solid var(--quiet); font-weight: 600; }
        .stamp { position: absolute; inset-inline-end: 2mm; top: 50%; display: grid; place-items: center; width: 23mm; height: 23mm; border: 1px dashed var(--line); border-radius: 50%; transform: translateY(-50%); font-size: 10.5px; color: var(--quiet); }
        .sign { display: flex; gap: 5mm; margin-top: auto; padding-top: 10mm; }
        .sign div { flex: 2; border-top: 1px solid var(--ink); padding-top: .6mm; text-align: center; font-size: 11px; font-weight: 600; }
        .sign div + div { flex: 1; }
        .sign small { display: block; font-size: 11px; font-weight: 400; }
        .printed { margin-top: 0; }

        @media (max-width: 640px) {
            .sheet { padding: 14px; }
            .head { grid-template-columns: 48px 1fr; text-align: start; }
            .head > img { width: 48px; height: 48px; }
            .head h1 { font-size: 18px; }
            .face { grid-column: 1 / -1; justify-self: center; }
            .cells > div { flex-basis: 45%; }
            .papers { grid-template-columns: 1fr; }
            .close { grid-template-columns: 1fr; }
        }
        /* No margin on the page itself, or the browser prints the web address in it. The sheet
           brings its own, on every page it runs over. */
        @page { size: A4 portrait; margin: 0; }
        @media print {
            .sheet:not(.framed) { min-height: 296mm; padding: 7mm 9mm 6mm; box-decoration-break: clone; -webkit-box-decoration-break: clone; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button></div>
    <main class="sheet">
        <header class="head">
            <img src="{{ $tenant->logoUrl() }}" alt="">
            <div>
                <p class="bismillah" lang="ar" dir="rtl">بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ</p>
                <h1><bdi>{{ $tenant->name }}</bdi></h1>
                @if ($tenant->tagline)<p><bdi>{{ $tenant->tagline }}</bdi></p>@endif
                @if ($tenant->address)<p><bdi>{{ $tenant->address }}</bdi></p>@endif
                @if ($tenant->contact_phone || $tenant->contact_email)
                    <p><bdi dir="ltr">{{ implode(' · ', array_filter([$tenant->contact_phone, $tenant->contact_email])) }}</bdi></p>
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
            <section class="part">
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
        {{-- Whose form it is, for a second page that comes loose. --}}
        <p class="printed"><bdi>{{ $who['name'] }}</bdi>@if ($who['admission_number']) · <bdi dir="ltr">{{ $who['admission_number'] }}</bdi>@endif · <bdi>{{ __('Printed on :date', ['date' => $printedOn]) }}</bdi></p>
    </main>
</body>
</html>
