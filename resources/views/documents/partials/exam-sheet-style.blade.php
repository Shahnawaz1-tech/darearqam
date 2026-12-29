{{-- One look for every exam paper the madrasa prints: letterhead, tables, signatures. --}}
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;600;700&family=Noto+Naskh+Arabic:wght@400;600;700&family=Noto+Nastaliq+Urdu:wght@400;700&display=swap">
<style>
    :root { --plum: #673b67; --plum-deep: #492a49; --gold: #b08d3e; --soft: #f7f2f7; --line: #cdbfcd; --ink: #241c25; --quiet: #625763; --good: #2f6b2a; --bad: #a3142f; }
    * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { margin: 0; padding: 16px; background: #ece5d6; color: var(--ink); font: 13px/1.5 "Instrument Sans", "Segoe UI", Arial, sans-serif; }
    [dir="rtl"] body { font-family: "Noto Naskh Arabic", "Segoe UI", Tahoma, Arial, sans-serif; line-height: 1.7; }
    h1, h2, p, dl, dd, ul { margin: 0; padding: 0; }
    .toolbar { max-width: 210mm; margin: 0 auto 12px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: flex-end; }
    .toolbar p { margin-inline-end: auto; font-weight: 600; color: #8a4b06; }
    button { min-height: 42px; border: 0; border-radius: 8px; background: var(--plum); color: #fff; padding: 0 18px; cursor: pointer; font: inherit; font-weight: 600; }
    button:focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }
    .sheet { display: flex; flex-direction: column; max-width: 210mm; min-height: 281mm; margin: 0 auto 18px; padding: 9mm; background: #fff; box-shadow: 0 6px 24px rgb(75 42 75 / 14%); }
    .framed { border: 2px solid var(--plum); outline: 1px solid var(--gold); outline-offset: -6px; }
    .wide .toolbar, .wide .sheet { max-width: 297mm; }
    .wide .sheet { min-height: 0; }

    .letterhead { display: grid; grid-template-columns: 24mm 1fr 24mm; gap: 4mm; align-items: center; text-align: center; }
    .letterhead img { width: 22mm; height: 22mm; object-fit: contain; }
    .bismillah { font: 400 15px/1.8 "Noto Naskh Arabic", "Traditional Arabic", serif; color: var(--plum-deep); }
    .letterhead h1 { font-size: 24px; line-height: 1.3; color: var(--plum-deep); overflow-wrap: anywhere; }
    html[lang="ur"] .letterhead h1, html[lang="ur"] .title h2 { font-family: "Noto Nastaliq Urdu", "Jameel Noori Nastaleeq", serif; line-height: 2; }
    .letterhead p { font-size: 12px; color: var(--quiet); }
    .letterhead .bismillah { font-size: 15px; color: var(--plum-deep); }
    .title { margin: 4mm 0; border-block: 1px solid var(--gold); padding: 1.5mm 0; text-align: center; }
    .title h2 { font-size: 17px; color: var(--plum-deep); }
    .title p { font-size: 13px; font-weight: 600; }

    .who { display: flex; gap: 6mm; align-items: stretch; margin-bottom: 4mm; }
    .facts { flex: 1; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 8mm; align-content: center; }
    .facts div { display: flex; gap: 2mm; align-items: baseline; border-bottom: 1px dotted var(--line); padding: 1.3mm 0; }
    .facts dt { flex: 0 0 auto; font-size: 11.5px; color: var(--quiet); }
    .facts dd { min-width: 0; font-weight: 600; overflow-wrap: anywhere; }
    .photo { width: 25mm; height: 30mm; object-fit: cover; border: 1px solid var(--line); }
    .result-letterhead img.header-photo { width: 24mm; height: 29mm; object-fit: cover; border: 1px solid var(--line); justify-self: end; }
    .result-card .title { margin: 2mm 0 3mm; }

    .scroll { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid var(--line); padding: 1.6mm 2mm; text-align: center; }
    th { background: var(--plum); border-color: var(--plum-deep); color: #fff; font-size: 11.5px; font-weight: 600; }
    td.name, th.name { text-align: start; }
    td.name { font-weight: 600; }
    tbody tr:nth-child(even) td { background: var(--soft); }
    tfoot td { background: #efe6ef; font-weight: 700; }
    .good { color: var(--good); font-weight: 700; }
    .bad { color: var(--bad); font-weight: 700; }
    .empty td { height: 9mm; }

    .totals { display: grid; grid-template-columns: repeat(5, 1fr); margin-top: 4mm; border: 1.5px solid var(--plum); }
    .totals div { padding: 2mm 1mm; text-align: center; border-inline-start: 1px solid var(--line); }
    .totals div:first-child { border-inline-start: 0; }
    .totals dt { font-size: 11px; color: var(--quiet); }
    .totals dd { font-size: 17px; font-weight: 700; line-height: 1.5; }
    .totals small { font-size: 11px; font-weight: 400; color: var(--quiet); }
    .key { display: flex; flex-wrap: wrap; gap: 1mm 5mm; margin-top: 4mm; font-size: 11px; color: var(--quiet); list-style: none; }
    .key b { color: var(--ink); }
    .remarks { margin-top: 5mm; display: flex; gap: 3mm; align-items: baseline; }
    .remarks span { flex: 1; border-bottom: 1px solid var(--quiet); height: 6mm; }
    .note { margin-top: 3mm; font-size: 11.5px; color: var(--quiet); }
    .draft { margin-bottom: 3mm; border: 1.5px dashed #b45309; padding: 1.5mm 3mm; text-align: center; font-weight: 700; color: #8a4b06; }

    /* Pushed to the foot of the page, with room to sign above the line. */
    .signatures { display: flex; justify-content: space-between; gap: 8mm; margin-top: auto; padding-top: 20mm; break-inside: avoid; }
    .signatures div { flex: 1; max-width: 52mm; border-top: 1px solid var(--ink); padding-top: 1mm; text-align: center; font-size: 12px; font-weight: 600; }
    .printed { margin-top: 3mm; font-size: 10px; color: var(--quiet); text-align: center; }

    @media (max-width: 640px) {
        body { padding: 8px; }
        .sheet { min-height: 0; padding: 14px; }
        .letterhead { grid-template-columns: 44px 1fr; text-align: start; }
        .letterhead img { width: 44px; height: 44px; }
        .letterhead .side { display: none; }
        .result-letterhead { grid-template-columns: 44px minmax(0, 1fr) 48px; gap: 6px; text-align: center; }
        .result-letterhead img.header-photo { width: 48px; height: 58px; }
        .letterhead h1 { font-size: 18px; }
        .who { flex-direction: column-reverse; }
        .facts { grid-template-columns: 1fr; }
        .totals { grid-template-columns: repeat(2, 1fr); }
        .totals div { border: 1px solid var(--line); }
    }
    @page { size: A4 portrait; margin: 8mm; }
    @media print {
        body { padding: 0; background: #fff; }
        .toolbar { display: none; }
        .sheet { max-width: none; min-height: 280mm; margin: 0; box-shadow: none; break-after: page; }
        .sheet:last-of-type { break-after: auto; }
        /* Not 0: a border on the very edge of the page is cut in half. */
        .sheet:not(.framed) { padding: 0 .5mm; }
        .wide .sheet { min-height: 0; }
        .scroll { overflow: visible; }
        thead { display: table-header-group; }
        tfoot { display: table-row-group; }
        tr { break-inside: avoid; }
    }
</style>
