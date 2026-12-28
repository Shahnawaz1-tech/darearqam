{{-- The PDF writer lays out tables and nothing newer. --}}
<style>
    body { color: #2b2530; font-size: 10pt; line-height: 1.45; }
    h1 { font-size: 15pt; margin: 0; color: #4b2a4b; }
    h2 { font-size: 14pt; margin: 0 0 4pt; }
    h3 { font-size: 11pt; margin: 14pt 0 5pt; color: #4b2a4b; }
    table { width: 100%; border-collapse: collapse; }
    .grid td, .grid th { border: 0.2mm solid #e4dccb; padding: 4pt 6pt; text-align: {{ $rtl ? 'right' : 'left' }}; vertical-align: top; }
    .grid thead th { background: #f7f1f7; color: #4b2a4b; font-size: 9pt; }
    .grid td.number, .grid th.number { text-align: center; }
    .head td { border-bottom: 0.6mm solid #6f9f56; padding: 0 0 8pt; vertical-align: middle; }
    .quiet { color: #6d6472; font-size: 8.5pt; }
    .tiles td { text-align: center; padding: 7pt 3pt; border: 1mm solid #ffffff; }
    .tiles b { font-size: 15pt; }
    .present { background: #e8f3dd; color: #34552d; } .late { background: #fdf0c9; color: #8a4b06; } .half_day { background: #e3edfb; color: #1c4aa8; }
    .absent { background: #fde4e7; color: #a80f34; } .leave { background: #efe4f3; color: #5b3260; } .excused { background: #ebe8ec; color: #4a434f; }
    .rate { background: #673b67; color: #ffffff; }
    .off { color: #6d6472; background: #faf5ea; }
</style>
<table class="head">
    <tr>
        @if (isset($pictures['logo']))<td width="52"><img src="var:logo" width="44" height="44" alt=""></td>@endif
        <td><h1>{{ $tenant?->name }}</h1><span class="quiet">{{ implode(' · ', array_filter([$tenant?->address, $tenant?->contact_phone])) }}</span></td>
        <td style="text-align: {{ $rtl ? 'left' : 'right' }}"><b>{{ $title }}</b><br>{{ $when }}</td>
    </tr>
</table>
