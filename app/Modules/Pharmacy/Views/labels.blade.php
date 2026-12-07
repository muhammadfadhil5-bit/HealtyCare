<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Etiket</title>
<style>body{font-family:sans-serif;margin:8px}.lbl{border:1px solid #000;width:260px;padding:8px;margin:0 8px 8px 0;display:inline-block;vertical-align:top;font-size:13px}.n{font-weight:bold;font-size:15px}@media print{button{display:none}}</style></head>
<body onload="window.print()">
{{-- Spec 11: etiket berisi nama obat, jumlah, aturan pakai (tanpa identitas pasien; PT-5). --}}
@foreach($d->lines as $l)@if($l['status'] === 'active')
    <div class="lbl" data-label><div class="n">{{ $l['item_name'] }}</div><div>{{ rtrim(rtrim(number_format((float) $l['qty'], 2, ',', ''), '0'), ',') }} {{ $l['unit'] ?? '' }}</div><div>{{ $l['instruction'] }}</div></div>
@endif @endforeach
<button onclick="window.print()">Cetak</button>
</body></html>
