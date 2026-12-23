@include('documents.partials.exam-print-style')
<style>
    header p { font-size: 13px; }
    .slip { border: 1px solid #cbd5e1; padding: 8mm; margin-bottom: 8mm; break-inside: avoid; }
    .slip h2 { margin: 8px 0; font-size: 16px; }
    .copy { margin-inline-start: auto; text-align: end; font-size: 13px; }
    .copy b { display: block; color: #4a1259; }
    .amount { text-align: end; white-space: nowrap; }
    .total td, .total th { font-weight: 700; background: #f8fafc; }
    .total .amount { font-size: 16px; }
    .note { white-space: pre-line; font-size: 13px; margin: 10px 0 0; }
    .void { color: #b91c1c; font-weight: 700; text-align: center; font-size: 18px; margin: 8px 0; }
    .slip .signatures { margin-top: 28px; }
    .cut { border-top: 1px dashed #64748b; margin: 0 0 8mm; }
    .tight th, .tight td { padding: 4px 8px; font-size: 13px; }
    @media print { .slip { border: 1px solid #94a3b8; } }
</style>
