<!doctype html>
<html lang="{{ $tenant?->default_locale ?: 'en' }}" dir="{{ in_array($tenant?->default_locale, ['ur', 'ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $status === 'valid' ? 'Certificate verified' : 'Certificate not verified' }}{{ $tenant ? ' — '.$tenant->name : '' }}</title>
    <style>
        :root { color-scheme: light; font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #172033; background: #f4f6f8; }
        * { box-sizing: border-box; }
        body { min-height: 100vh; margin: 0; padding: clamp(16px, 5vw, 56px) 14px; background: radial-gradient(ellipse at top, #f0e9f4 0, #f4f6f8 55%); }
        .layout { width: min(100%, 720px); margin: 0 auto; }
        .brand { display: flex; align-items: center; justify-content: center; gap: 12px; margin-bottom: 18px; color: #475569; text-align: start; }
        .brand-logo { width: 48px; height: 48px; flex: 0 0 48px; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; object-fit: contain; padding: 5px; }
        .brand-name { color: #4a1259; font-size: 1rem; font-weight: 750; }
        .brand-contact { margin-top: 3px; font-size: .78rem; }
        .card { overflow: hidden; border: 1px solid #e2e8f0; border-radius: 20px; background: #fff; box-shadow: 0 18px 50px #17203312; }
        .status { display: flex; align-items: flex-start; gap: 14px; padding: clamp(20px, 5vw, 32px); }
        .status.valid { background: #f0fdf4; border-bottom: 1px solid #dcfce7; }
        .status.invalid { background: #fff7f7; border-bottom: 1px solid #fee2e2; }
        .status-icon { display: grid; width: 44px; height: 44px; flex: 0 0 44px; place-items: center; border-radius: 50%; font-size: 24px; font-weight: 800; }
        .valid .status-icon { background: #dcfce7; color: #15803d; }
        .invalid .status-icon { background: #fee2e2; color: #b91c1c; }
        .status h1 { margin: 0; font-size: clamp(1.2rem, 4vw, 1.55rem); line-height: 1.25; }
        .status p { margin: 6px 0 0; color: #475569; font-size: .9rem; line-height: 1.55; }
        .details { padding: clamp(20px, 5vw, 32px); }
        .eyebrow { margin: 0 0 7px; color: #64748b; font-size: .72rem; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; }
        .certificate-title { margin: 0; color: #4a1259; font-size: clamp(1.35rem, 5vw, 2rem); line-height: 1.25; overflow-wrap: anywhere; }
        .certificate-number { display: inline-flex; max-width: 100%; margin-top: 14px; border: 1px solid #e9d5ef; border-radius: 999px; background: #fbf7fc; padding: 7px 12px; color: #4a1259; font-size: .8rem; font-weight: 750; overflow-wrap: anywhere; }
        .record { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); margin-top: 25px; border-top: 1px solid #e9edf2; }
        .record dt, .record dd { margin: 0; border-bottom: 1px solid #e9edf2; padding: 12px 0; font-size: .88rem; line-height: 1.45; }
        .record dt { padding-inline-end: 14px; color: #64748b; }
        .record dd { color: #172033; font-weight: 650; overflow-wrap: anywhere; }
        .note { margin: 20px 0 0; color: #64748b; font-size: .78rem; line-height: 1.55; }
        .invalid-panel { padding: clamp(24px, 6vw, 40px); text-align: center; }
        .invalid-panel .status-icon { margin: 0 auto 16px; }
        .footer { margin: 16px 0 0; color: #64748b; font-size: .75rem; text-align: center; }
        @media (max-width: 420px) {
            .brand { justify-content: flex-start; }
            .record { grid-template-columns: minmax(0, 1fr); margin-top: 18px; }
            .record dt { border-bottom: 0; padding: 11px 0 2px; font-size: .76rem; }
            .record dd { padding: 0 0 11px; }
        }
    </style>
</head>
<body>
    <main class="layout">
        @if ($tenant)
            <header class="brand">
                @if ($tenant->logo_path)
                    <img class="brand-logo" src="{{ asset('storage/'.$tenant->logo_path) }}" alt="{{ $tenant->name }} logo">
                @else
                    <span class="brand-logo" aria-hidden="true"></span>
                @endif
                <div>
                    <div class="brand-name">{{ $tenant->name }}</div>
                    @if ($tenant->contact_phone || $tenant->address)
                        <div class="brand-contact">{{ collect([$tenant->contact_phone, $tenant->address])->filter()->join(' · ') }}</div>
                    @endif
                </div>
            </header>
        @endif

        <section class="card" aria-live="polite">
            @if ($status === 'valid' && $certificate && $student)
                <div class="status valid">
                    <span class="status-icon" aria-hidden="true">✓</span>
                    <div>
                        <h1>Certificate verified</h1>
                        <p>This certificate matches an issued record from {{ $tenant->name }}.</p>
                    </div>
                </div>
                <div class="details">
                    <p class="eyebrow">Official document record</p>
                    <h2 class="certificate-title">{{ $certificate->title }}</h2>
                    <div class="certificate-number">Certificate No. {{ $certificate->certificate_number }}</div>

                    <dl class="record">
                        <dt>Student</dt><dd>{{ $student->name }}</dd>
                        <dt>Admission / roll number</dt><dd>{{ $student->admission_number ?: $student->roll_number ?: '—' }}</dd>
                        <dt>Class</dt><dd>{{ $className ?: '—' }}</dd>
                        <dt>Academic session</dt><dd>{{ $sessionName ?: '—' }}</dd>
                        <dt>Certificate type</dt><dd>{{ str($certificate->type)->replace('_', ' ')->title() }}</dd>
                        <dt>Issue date</dt><dd>{{ $certificate->issue_date->format('d M Y') }}</dd>
                    </dl>
                    <p class="note">This page confirms that the certificate number above is present in the madrasa’s records. It does not replace the original signed certificate.</p>
                </div>
            @else
                <div class="status invalid">
                    <span class="status-icon" aria-hidden="true">!</span>
                    <div>
                        <h1>Certificate could not be verified</h1>
                        <p>No matching certificate record was found. Check the QR code or contact the issuing madrasa.</p>
                    </div>
                </div>
                <div class="invalid-panel">
                    <p class="note">For your safety, this page does not display any student information when a certificate cannot be verified.</p>
                </div>
            @endif
        </section>
        <p class="footer">Secure document verification · Student information is limited to the details needed to confirm this record.</p>
    </main>
</body>
</html>
