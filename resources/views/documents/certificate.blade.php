<!doctype html>
<html lang="en" dir="ltr"><head><meta charset="utf-8"><title>{{ $certificate->title }}</title><style>*{box-sizing:border-box}body{margin:0;padding:24px;font-family:Arial,"Noto Naskh Arabic",sans-serif;color:#172033}.sheet{max-width:297mm;height:210mm;margin:auto;border:10px double #4a1259;padding:18mm;text-align:center;position:relative}.title{font-size:38px;color:#4a1259;margin:30px 0 20px}.body{max-width:220mm;margin:20px auto;font-size:20px;line-height:1.8}.meta{display:flex;justify-content:center;gap:30px;margin-top:25px}.meta span{border-bottom:1px solid #94a3b8;padding:5px 20px}.qr{position:absolute;right:18mm;bottom:18mm;width:120px}.signatures{position:absolute;left:18mm;right:18mm;bottom:18mm;display:flex;justify-content:space-between}.signatures div{width:220px;border-top:1px solid #64748b;padding-top:6px}.toolbar{text-align:right;max-width:297mm;margin:0 auto 10px}button{background:#4a1259;color:#fff;border:0;border-radius:6px;padding:9px 14px}@page{size:A4 landscape;margin:8mm}@media print{body{padding:0}.sheet{border:10px double #4a1259}.toolbar{display:none}}.rtl{direction:rtl}</style></head>
<body><div class="toolbar"><button onclick="window.print()">Print / Save PDF</button></div><div class="sheet">
<h1>{{ $tenant->name }}</h1><div>{{ $tenant->address }}</div><div class="title">{{ $certificate->title }}</div>
<div class="body">{{ $certificate->content }}</div>
<div class="meta"><span>Certificate No: {{ $certificate->certificate_number }}</span><span>Issue Date: {{ $certificate->issue_date->toDateString() }}</span></div>
@if (($certificate->data['hifz_completion_date'] ?? null) || ($certificate->data['quran_status'] ?? null) || ($certificate->data['examiner_name'] ?? null))
<div class="meta"><span>Hifz Completion: {{ $certificate->data['hifz_completion_date'] ?? '—' }}</span><span>Status: {{ $certificate->data['quran_status'] ?? '—' }}</span><span>Examiner: {{ $certificate->data['examiner_name'] ?? '—' }}</span></div>
@endif
<div class="signatures"><div>Authorized Signature</div><div>{{ $certificate->principal_name ?: 'Principal' }}</div></div>
<div class="qr">{!! $qrSvg !!}</div>
</div><script>window.addEventListener('load',()=>window.setTimeout(()=>window.print(),250));</script></body></html>
