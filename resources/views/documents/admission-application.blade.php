@php
    // The answers beside the questions, as AdmissionForm::read() gives them.
    $documentLocale = in_array($locale ?? 'ur', ['ur', 'en', 'ar'], true) ? ($locale ?? 'ur') : 'ur';
    $label = fn (string $key, string $fallback): string => \App\Support\Admissions\PrintWords::of($key, $documentLocale) ?? $fallback;
@endphp
<!doctype html>
<html lang="{{ $documentLocale }}" dir="{{ $documentLocale === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $label('heading', 'Admission application') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2eee7; color: #28222b; font-family: Arial, sans-serif; }
        html[lang="ur"] body { font-family: "Noto Nastaliq Urdu", "Noto Naskh Arabic", serif; line-height: 2.3; }
        html[lang="ar"] body { font-family: "Noto Naskh Arabic", "Traditional Arabic", serif; line-height: 1.8; }
        .toolbar { max-width: 210mm; margin: 12px auto; text-align: end; }
        .toolbar button { border: 0; border-radius: 6px; padding: 10px 16px; background: #592c62; color: white; cursor: pointer; }
        .sheet { width: min(210mm, calc(100% - 24px)); margin: 0 auto 20px; padding: 18mm; background: white; }
        header { border-bottom: 2px solid #592c62; text-align: center; padding-bottom: 5mm; }
        header img { width: 18mm; height: 18mm; object-fit: contain; }
        h1, h2, p, dl, dd { margin: 0; }
        h1, h2 { color: #592c62; }
        h1 { font-size: 20pt; }
        h2 { font-size: 14pt; }
        section { margin-top: 5mm; }
        dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 3mm 5mm; }
        dl > div { border-bottom: 1px solid #e8dfd3; padding-bottom: 2mm; break-inside: avoid; }
        dt { font-size: 10pt; color: #514955; }
        dd { white-space: pre-wrap; overflow-wrap: anywhere; }
        footer { display: flex; justify-content: space-between; gap: 8mm; margin-top: 15mm; break-inside: avoid; }
        footer p { flex: 1; border-top: 1px solid #592c62; padding-top: 2mm; text-align: center; font-size: 10pt; }
        @page { size: A4 portrait; margin: 18mm; }
        @media (max-width: 600px) { .sheet { padding: 6mm; } dl { grid-template-columns: 1fr; } }
        @media print { body { background: white; } .toolbar { display: none; } .sheet { width: auto; margin: 0; padding: 0; } dl { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ $label('print', 'Print A4') }}</button></div>
    <main class="sheet">
        <header>
            @if (!empty($logo)) <img src="{{ $logo }}" alt=""> @endif
            <h1>{{ $institutionName }}</h1>
            <p>{{ $label('heading', 'Admission application') }}</p>
            @if ($application->admission_number)
                <p>{{ $label('number', 'Application number') }} <bdi dir="ltr">{{ $application->admission_number }}</bdi></p>
            @endif
        </header>
        @foreach ($sections as $section)
            <section>
                <h2>{{ $section['title'] ?? $label('section.'.$section['key'], $section['key']) }}</h2>
                <dl>
                    @foreach ($section['answers'] as $answer)
                        <div>
                            <dt>{{ $answer['label'] ?? $label($answer['key'], $answer['key']) }}</dt>
                            <dd>{{ \App\Support\Admissions\PrintWords::answer($answer, $documentLocale) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
        <footer>
            <p>{{ $label('guardianSignature', 'Guardian signature') }}</p>
            <p>{{ $label('administratorSignature', 'Administrator signature') }}</p>
            <p>{{ $label('date', 'Date') }}</p>
        </footer>
    </main>
</body>
</html>
