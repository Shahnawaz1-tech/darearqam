<!doctype html>
<html lang="{{ $tenant->default_locale ?: 'en' }}" dir="{{ in_array($tenant->default_locale, ['ur', 'ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $certificate->title }} — {{ $certificate->certificate_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f5; color: #1f2937; font-family: Georgia, "Times New Roman", "Noto Naskh Arabic", serif; }
        .toolbar { display: flex; justify-content: flex-end; gap: 8px; width: min(1122px, calc(100vw - 24px)); margin: 14px auto 10px; }
        .toolbar button { border: 0; border-radius: 8px; background: #4a1259; color: #fff; padding: 10px 16px; font: 600 14px Arial, sans-serif; cursor: pointer; box-shadow: 0 4px 14px #4a125933; }
        .toolbar a { display: inline-flex; align-items: center; border: 1px solid #d7dce5; border-radius: 8px; background: #fff; color: #1f2937; padding: 10px 14px; font: 600 14px Arial, sans-serif; text-decoration: none; }
        .sheet { position: relative; width: min(1122px, calc(100vw - 24px)); aspect-ratio: 297 / 210; margin: 0 auto 20px; overflow: hidden; background: #fffdf7; box-shadow: 0 12px 40px #0f172a20; }
        .outer-border { position: absolute; inset: 3.3%; border: 3px solid #4a1259; }
        .inner-border { position: absolute; inset: 4.8%; border: 1px solid #b79554; }
        .corner { position: absolute; width: 7.5%; height: 10.5%; border-color: #b79554; }
        .corner.tl { left: 5.2%; top: 5.2%; border-left: 3px double; border-top: 3px double; }
        .corner.tr { right: 5.2%; top: 5.2%; border-right: 3px double; border-top: 3px double; }
        .corner.bl { left: 5.2%; bottom: 5.2%; border-left: 3px double; border-bottom: 3px double; }
        .corner.br { right: 5.2%; bottom: 5.2%; border-right: 3px double; border-bottom: 3px double; }
        .content { position: relative; z-index: 2; height: 100%; padding: 8% 9% 7.6%; text-align: center; }
        .institution { display: flex; align-items: center; justify-content: center; gap: 12px; }
        .institution-logo { width: clamp(28px, 6vw, 76px); height: clamp(28px, 6vw, 76px); object-fit: contain; }
        .institution-name { color: #4a1259; font-size: clamp(1rem, 3vw, 2.2rem); font-weight: 700; line-height: 1.1; }
        .institution-address { margin-top: 1.2%; color: #64748b; font: clamp(.55rem, 1vw, .85rem) Arial, sans-serif; }
        .rule { width: 20%; height: 1px; margin: 2.2% auto 1.3%; background: #b79554; }
        .document-title { margin: 1% 0 .5%; color: #4a1259; font-size: clamp(1rem, 3vw, 2.3rem); letter-spacing: .06em; text-transform: uppercase; }
        .subtitle { color: #b79554; font: 700 clamp(.55rem, 1vw, .85rem) Arial, sans-serif; letter-spacing: .18em; text-transform: uppercase; }
        .presented { margin-top: 2.4%; color: #64748b; font: clamp(.6rem, 1.1vw, .95rem) Arial, sans-serif; }
        .student-name { margin: .7% 0 .4%; color: #172033; font-size: clamp(1.1rem, 3.5vw, 2.5rem); font-weight: 700; overflow-wrap: anywhere; }
        .certificate-copy { max-width: 78%; margin: 1% auto 0; color: #334155; font-size: clamp(.62rem, 1.4vw, 1.18rem); line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere; }
        .hifz-details { display: flex; flex-wrap: wrap; justify-content: center; gap: 2.7%; margin-top: 1%; color: #475569; font: clamp(.52rem, .9vw, .78rem) Arial, sans-serif; }
        .certificate-meta { display: flex; flex-wrap: wrap; justify-content: center; gap: 4%; margin-top: 1.6%; color: #475569; font: clamp(.52rem, .9vw, .78rem) Arial, sans-serif; }
        .certificate-meta strong { color: #1f2937; }
        .signatures { position: absolute; left: 9.7%; bottom: 9%; display: flex; justify-content: space-between; align-items: flex-end; font-family: Arial, sans-serif; }
        .signature { width: clamp(100px, 20vw, 220px); text-align: center; }
        .signature-line { border-top: 1px solid #475569; padding-top: 1.5%; font-size: clamp(.55rem, .9vw, .78rem); font-weight: 700; }
        .signature-label { color: #64748b; font-size: clamp(.48rem, .75vw, .68rem); }
        .qr { position: absolute; right: 9.1%; bottom: 8.5%; width: clamp(42px, 8vw, 90px); text-align: center; }
        .qr svg { width: 100%; height: auto; }
        .qr-label { margin-top: 1mm; color: #64748b; font: clamp(.42rem, .65vw, .58rem) Arial, sans-serif; }
        @page { size: A4 landscape; margin: 0; }
        @media (max-width: 520px) {
            .toolbar { margin-top: 8px; }
            .toolbar button, .toolbar a { padding: 9px 11px; font-size: 12px; }
            .outer-border { border-width: 2px; }
            .corner { border-width: 2px !important; }
            .institution { gap: 5px; }
            .certificate-copy { line-height: 1.3; }
        }
        @media print {
            body { background: #fff; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .toolbar { display: none; }
            .sheet { width: 297mm; height: 210mm; aspect-ratio: auto; max-width: none; margin: 0; box-shadow: none; }
            .content { padding: 17mm 27mm 16mm; }
            .institution-logo { width: 20mm; height: 20mm; }
            .institution-name { font-size: 27pt; }
            .institution-address { margin-top: 3mm; font-size: 10pt; }
            .rule { width: 58mm; height: 1px; margin: 5mm auto 3mm; }
            .document-title { margin: 2mm 0 1mm; font-size: 28pt; }
            .subtitle { font-size: 10pt; }
            .presented { margin-top: 7mm; font-size: 11pt; }
            .student-name { margin: 2mm 0 1mm; font-size: 30pt; }
            .certificate-copy { max-width: 205mm; margin-top: 3mm; font-size: 14pt; line-height: 1.5; }
            .hifz-details { margin-top: 3mm; font-size: 9pt; }
            .certificate-meta { gap: 12mm; margin-top: 5mm; font-size: 9pt; }
            .signatures { left: 29mm; bottom: 19mm; }
            .signature { width: 58mm; }
            .signature-line { padding-top: 2mm; font-size: 9pt; }
            .signature-label { font-size: 8pt; }
            .qr { right: 27mm; bottom: 18mm; width: 24mm; }
            .qr-label { font-size: 7pt; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('admin.documents.index', ['section' => 'certificates']) }}">Back to certificates</a>
        <button type="button" onclick="window.print()">Print / Save PDF</button>
    </div>
    <main class="sheet">
        <div class="outer-border"></div>
        <div class="inner-border"></div>
        <div class="corner tl"></div><div class="corner tr"></div>
        <div class="corner bl"></div><div class="corner br"></div>
        <div class="content">
            <div class="institution">
                @if ($tenant->logo_path)
                    <img class="institution-logo" src="{{ asset('storage/'.$tenant->logo_path) }}" alt="{{ $tenant->name }} logo">
                @endif
                <div>
                    <div class="institution-name">{{ $tenant->name }}</div>
                    @if ($tenant->address)<div class="institution-address">{{ $tenant->address }}</div>@endif
                </div>
            </div>
            <div class="rule"></div>
            <div class="subtitle">Official Madrasa Record</div>
            <h1 class="document-title">{{ $certificate->title }}</h1>
            <div class="presented">This certificate is proudly presented to</div>
            <div class="student-name">{{ $certificate->student->name }}</div>
            @if ($certificate->student->admission_number)
                <div style="color:#64748b;font:9pt Arial,sans-serif;">Admission No. {{ $certificate->student->admission_number }}</div>
            @endif
            <div class="certificate-copy">{{ $certificate->content }}</div>

            @if (($certificate->data['hifz_completion_date'] ?? null) || ($certificate->data['quran_status'] ?? null) || ($certificate->data['examiner_name'] ?? null))
                <div class="hifz-details">
                    @if ($certificate->data['hifz_completion_date'] ?? null)<span><strong>Completion:</strong> {{ $certificate->data['hifz_completion_date'] }}</span>@endif
                    @if ($certificate->data['quran_status'] ?? null)<span><strong>Status:</strong> {{ $certificate->data['quran_status'] }}</span>@endif
                    @if ($certificate->data['examiner_name'] ?? null)<span><strong>Examiner:</strong> {{ $certificate->data['examiner_name'] }}</span>@endif
                </div>
            @endif

            @if (in_array($certificate->type, ['darja_completion', 'dars_nizami_completion'], true))
                <div class="hifz-details">
                    <span><strong>{{ __('Program') }}:</strong> {{ $certificate->data['program_name'] ?? '—' }}</span>
                    <span><strong>{{ __('Completion date') }}:</strong> {{ $certificate->data['program_completion_date'] ?? '—' }}</span>
                </div>
            @endif

            <div class="certificate-meta">
                <span>Certificate No: <strong>{{ $certificate->certificate_number }}</strong></span>
                <span>Issue Date: <strong>{{ $certificate->issue_date->toDateString() }}</strong></span>
            </div>
        </div>

        <div class="signatures">
            <div class="signature">
                <div class="signature-line">{{ $certificate->principal_name ?: 'Principal' }}</div>
                <div class="signature-label">Principal / Authorized Signatory</div>
            </div>
        </div>
        <div class="qr">
            {!! $qrSvg !!}
            <div class="qr-label">Scan to verify</div>
        </div>
    </main>
</body>
</html>
