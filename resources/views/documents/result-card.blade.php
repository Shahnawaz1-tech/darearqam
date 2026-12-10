<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <title>Result Card - {{ $student->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; color: #172033; font-family: Arial, "Noto Naskh Arabic", sans-serif; }
        .sheet { max-width: 210mm; min-height: 297mm; margin: auto; border: 1px solid #cbd5e1; padding: 18mm; }
        header { display: flex; align-items: center; gap: 16px; border-bottom: 3px solid #4a1259; padding-bottom: 12px; }
        header img { width: 70px; height: 70px; object-fit: contain; }
        h1 { margin: 0; color: #4a1259; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px 24px; margin: 16px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #cbd5e1; padding: 8px; text-align: start; }
        th { background: #f1f5f9; }
        .summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 18px; }
        .summary div { border: 1px solid #cbd5e1; padding: 10px; text-align: center; }
        .toolbar { max-width: 210mm; margin: 0 auto 12px; text-align: right; }
        button { border: 0; border-radius: 6px; background: #4a1259; color: #fff; padding: 9px 14px; cursor: pointer; }
        @page { size: A4 portrait; margin: 10mm; }
        @media print { body { padding: 0; } .sheet { border: 0; min-height: auto; } .toolbar { display: none; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print / Save PDF</button></div>
    <div class="sheet">
        <header>
            @if ($tenant->logo_path)<img src="{{ asset('storage/'.$tenant->logo_path) }}" alt="">@endif
            <div><h1>{{ $tenant->name }}</h1><p>{{ $tenant->address }}</p></div>
        </header>
        <h2 style="text-align:center">Result Card — {{ $exam->title }}</h2>
        <div class="grid">
            <div><b>Student:</b> {{ $student->name }}</div>
            <div><b>Father Name:</b> {{ $student->father_name ?: '—' }}</div>
            <div><b>Admission No:</b> {{ $student->admission_number ?: $student->roll_number ?: '—' }}</div>
            <div><b>Class:</b> {{ $student->class?->name ?: '—' }}</div>
            <div><b>Session:</b> {{ $exam->academic_year ?: $exam->session ?: '—' }}</div>
            <div><b>Status:</b> {{ $summary->passed ? 'Pass' : 'Fail' }}</div>
        </div>
        <table>
            <thead><tr><th>Subject</th><th>Obtained</th><th>Total</th><th>Grade</th></tr></thead>
            <tbody>
                @foreach ($results as $result)
                    <tr><td>{{ $result->subject?->name }}</td><td>{{ $result->marks_obtained }}</td><td>{{ $result->subject?->total_marks }}</td><td>{{ $result->grade ?: '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <div class="summary">
            <div><small>Total Marks</small><b>{{ $summary->total_marks }}</b></div>
            <div><small>Obtained</small><b>{{ $summary->obtained_marks }}</b></div>
            <div><small>Percentage</small><b>{{ $summary->percentage }}%</b></div>
            <div><small>Position</small><b>{{ $summary->position ?: '—' }}</b></div>
        </div>
        <div style="display:flex;justify-content:space-between;margin-top:90px">
            <div style="border-top:1px solid #64748b;padding-top:6px;width:220px;text-align:center">Class Teacher</div>
            <div style="border-top:1px solid #64748b;padding-top:6px;width:220px;text-align:center">Principal</div>
        </div>
    </div>
    <script>window.addEventListener('load', () => window.setTimeout(() => window.print(), 250));</script>
</body>
</html>
