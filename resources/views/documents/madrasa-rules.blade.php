@php
    // The caller supplies the version, ordered rules, institution details and translated labels.
    $documentLocale = in_array($locale ?? 'ur', ['ur', 'en', 'ar'], true) ? ($locale ?? 'ur') : 'ur';
    $documentRules = collect($rules ?? data_get($version, 'rules', []))
        ->filter(fn ($rule) => (bool) data_get($rule, 'is_active', true))
        ->sortBy('rule_number');
    $label = fn ($key, $fallback) => data_get($labels ?? [], $key, $fallback);
@endphp
<!doctype html>
<html lang="{{ $documentLocale }}" dir="{{ $documentLocale === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ data_get($version, 'title') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2eee7; color: #28222b; font-family: Arial, sans-serif; }
        html[lang="ur"] body { font-family: "Noto Nastaliq Urdu", "Noto Naskh Arabic", serif; line-height: 2.3; }
        html[lang="ar"] body { font-family: "Noto Naskh Arabic", "Traditional Arabic", serif; line-height: 1.8; }
        .toolbar { max-width: 210mm; margin: 12px auto; text-align: end; }
        .toolbar button { border: 0; border-radius: 6px; padding: 10px 16px; background: #592c62; color: white; cursor: pointer; }
        .sheet { width: min(210mm, calc(100% - 24px)); min-height: 280mm; margin: 0 auto 20px; padding: 18mm; background: white; }
        header { border-bottom: 2px solid #592c62; text-align: center; padding-bottom: 6mm; margin-bottom: 7mm; }
        header img { width: 18mm; height: 18mm; object-fit: contain; }
        h1, h2, p { margin: 0; }
        h1 { color: #592c62; font-size: 20pt; }
        h2 { font-size: 16pt; }
        .rule { display: flex; gap: 4mm; border-bottom: 1px solid #e8dfd3; padding: 3mm 0; break-inside: avoid; }
        .number { font-weight: bold; flex-shrink: 0; }
        .content { white-space: pre-wrap; overflow-wrap: anywhere; }
        footer { border-top: 1px solid #592c62; margin-top: 8mm; padding-top: 3mm; text-align: center; color: #592c62; font-size: 10pt; }
        @page { size: A4 portrait; margin: 18mm; }
        @media (max-width: 600px) { .sheet { min-height: auto; padding: 6mm; } .toolbar { padding: 0 12px; } }
        @media print {
            body { background: white; }
            .toolbar { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ $label('print', 'Print A4') }}</button></div>
    <main class="sheet">
        <header>
            @if (!empty($logo))
                <img src="{{ $logo }}" alt="">
            @endif
            <h1>{{ $institutionName ?? 'Madrasa Dar-e-Arqam' }}</h1>
            <h2>{{ data_get($version, 'title') }}</h2>
            <p>{{ $label('version', 'Version') }} {{ data_get($version, 'version_number') }}</p>
            @if (data_get($version, 'effective_date'))
                <p>{{ $label('effectiveDate', 'Effective date') }} {{ data_get($version, 'effective_date') }}</p>
            @endif
        </header>
        @foreach ($documentRules as $rule)
            <section class="rule">
                <span class="number">{{ data_get($rule, 'rule_number') }}.</span>
                <div>
                    @if (data_get($rule, 'title'))
                        <strong>{{ data_get($rule, 'title') }}</strong>
                    @endif
                    <p class="content">{{ data_get($rule, 'content_'.$documentLocale) ?: $label('missingTranslation', 'Translation unavailable') }}</p>
                </div>
            </section>
        @endforeach
        <footer>{{ $label('officialFooter', 'Madrasa Rules & Regulations') }}</footer>
    </main>
</body>
</html>
