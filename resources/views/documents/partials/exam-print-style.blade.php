<style>
    * { box-sizing: border-box; }
    body { margin: 0; padding: 16px; color: #172033; font-family: Arial, "Noto Naskh Arabic", "Jameel Noori Nastaleeq", Tahoma, sans-serif; line-height: 1.6; }
    .sheet { max-width: 210mm; margin: 0 auto 16px; border: 1px solid #cbd5e1; padding: 12mm; }
    header { display: flex; align-items: center; gap: 16px; border-bottom: 3px solid #4a1259; padding-bottom: 10px; }
    header img { width: 70px; height: 70px; object-fit: contain; }
    h1 { margin: 0; color: #4a1259; font-size: 22px; }
    h2 { text-align: center; font-size: 18px; margin: 14px 0; }
    header p { margin: 0; }
    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 4px 24px; margin: 12px 0; }
    .scroll { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: start; }
    th { background: #f1f5f9; }
    .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 8px; margin-top: 14px; }
    .summary div { border: 1px solid #cbd5e1; padding: 8px; text-align: center; }
    .summary small { display: block; }
    .signatures { display: flex; justify-content: space-between; gap: 16px; margin-top: 64px; }
    .signatures div { border-top: 1px solid #64748b; padding-top: 6px; width: 200px; text-align: center; }
    .toolbar { max-width: 210mm; margin: 0 auto 12px; text-align: end; }
    button { border: 0; border-radius: 6px; background: #4a1259; color: #fff; padding: 9px 14px; cursor: pointer; font: inherit; }
    @page { size: A4 portrait; margin: 10mm; }
    @media print {
        body { padding: 0; }
        .sheet { border: 0; margin: 0; padding: 0; break-after: page; }
        .sheet:last-of-type { break-after: auto; }
        .toolbar { display: none; }
        tr { break-inside: avoid; }
    }
</style>
