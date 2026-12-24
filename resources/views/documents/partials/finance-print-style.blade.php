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
    /* A challan's two copies and the payment box have to share one A4 page. */
    .challan { line-height: 1.45; }
    .challan .slip { padding: 5mm; margin-bottom: 4mm; }
    .challan .cut { margin-bottom: 4mm; }
    .challan header { padding-bottom: 6px; }
    .challan header img { width: 48px; height: 48px; }
    .challan h1 { font-size: 19px; }
    .challan .slip h2 { margin: 4px 0; }
    .challan .grid { margin: 6px 0; gap: 0 24px; }
    .challan table { margin-top: 6px; }
    .challan .tight th, .challan .tight td { padding: 2px 8px; }
    .challan .note { margin-top: 6px; }
    .challan .slip .signatures { margin-top: 22px; }
    .pay { display: flex; align-items: center; gap: 10px; border: 1px solid #94a3b8; padding: 6px 8px; margin-top: 6px; font-size: 12px; break-inside: avoid; }
    .pay > div { flex: 1; min-width: 0; }
    .pay img { width: 27mm; height: 27mm; object-fit: contain; }
    .pay h3 { margin: 0; font-size: 13px; }
    .pay p { margin: 0; overflow-wrap: anywhere; }
    .pay-lines { display: grid; grid-template-columns: 1fr 1fr; column-gap: 14px; }
    @media print { .slip { border: 1px solid #94a3b8; } }
</style>
