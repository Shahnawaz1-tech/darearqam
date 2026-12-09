<!doctype html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Attendance report</title>
    <style>
        :root { color-scheme: light; font-family: Arial, "Noto Naskh Arabic", sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; color: #172033; direction: rtl; }
        .toolbar { display: flex; justify-content: flex-start; margin-bottom: 18px; }
        .toolbar button { border: 0; border-radius: 6px; padding: 10px 16px; background: #155e4b; color: #fff; font-weight: 700; cursor: pointer; }
        h1 { margin: 0 0 8px; font-size: 24px; }
        .meta { display: flex; flex-wrap: wrap; gap: 8px 24px; margin-bottom: 18px; color: #475569; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { padding: 8px; border: 1px solid #cbd5e1; text-align: right; vertical-align: top; }
        th { background: #e2e8f0; font-weight: 700; }
        .ltr { direction: ltr; text-align: left; white-space: nowrap; }
        @page { size: A4 landscape; margin: 12mm; }
        @media print { body { padding: 0; } .toolbar { display: none; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">پرنٹ کریں / Save as PDF</button></div>
    <h1>حاضری رپورٹ <span dir="ltr">/ Attendance report</span></h1>
    <div class="meta">
        <span>مدت / Period: <span class="ltr">{{ $dateFrom }} — {{ $dateTo }}</span></span>
        <span>سیشن / Session: {{ $session === 'all' ? 'تمام / All' : ucfirst($session) }}</span>
        <span>ریکارڈ / Records: {{ $records->count() }}</span>
        <span>تیار کردہ / Generated: <span class="ltr">{{ now()->format('Y-m-d H:i') }}</span></span>
    </div>
    <table>
        <thead>
            @if ($view === 'staff')
                <tr><th>تاریخ / Date</th><th>سیشن / Session</th><th>نام / Name</th><th>ای میل / Email</th><th>کردار / Role</th><th>حالت / Status</th><th>آمد / Check in</th><th>روانگی / Check out</th><th>نوٹ / Note</th></tr>
            @else
                <tr><th>تاریخ / Date</th><th>سیشن / Session</th><th>کلاس / Class</th><th>سیکشن / Section</th><th>رول نمبر / Roll no.</th><th>طالب علم / Student</th><th>حالت / Status</th><th>نوٹ / Note</th></tr>
            @endif
        </thead>
        <tbody>
            @forelse ($records as $record)
                @if ($view === 'staff')
                    <tr>
                        <td class="ltr">{{ $record->date->toDateString() }}</td><td>{{ ucfirst($record->session) }}</td>
                        <td dir="auto">{{ $record->user?->name }}</td><td class="ltr">{{ $record->user?->email }}</td>
                        <td>{{ $record->role_snapshot }}</td><td>{{ ucfirst($record->status) }}</td>
                        <td class="ltr">{{ $record->check_in }}</td><td class="ltr">{{ $record->check_out }}</td><td dir="auto">{{ $record->note }}</td>
                    </tr>
                @else
                    <tr>
                        <td class="ltr">{{ $record->date->toDateString() }}</td><td>{{ ucfirst($record->session) }}</td>
                        <td dir="auto">{{ $record->class?->name }}</td><td dir="auto">{{ $record->section?->name }}</td>
                        <td class="ltr">{{ $record->student?->roll_number ?? $record->student?->admission_number }}</td>
                        <td dir="auto">{{ $record->student?->name }}</td><td>{{ ucfirst($record->status) }}</td><td dir="auto">{{ $record->note }}</td>
                    </tr>
                @endif
            @empty
                <tr><td colspan="9" style="text-align:center">اس مدت کے لیے حاضری موجود نہیں / No attendance records for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
    <script>window.addEventListener('load', () => window.setTimeout(() => window.print(), 250));</script>
</body>
</html>
