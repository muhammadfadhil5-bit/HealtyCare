<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>{{ ['rujukan' => 'Surat Rujukan', 'kematian' => 'Surat Keterangan Kematian', 'aps' => 'Pernyataan Pulang Atas Permintaan Sendiri'][$doc] }}</title>
<style>body{font-family:sans-serif;max-width:720px;margin:24px auto;font-size:14px;line-height:1.5}h1{font-size:18px;text-align:center;margin:16px 0}table td{padding:2px 8px 2px 0;vertical-align:top}.sign{margin-top:48px;display:flex;justify-content:space-between}@media print{button{display:none}}</style></head>
<body onload="window.print()">
@php $p = $case->patient; $d = $case->disposition_data ?? []; $c = $case->visit->consultation; @endphp
<div><strong>{{ $outlet->name }}</strong><br>{{ $outlet->address ?? '' }}</div>
<h1>{{ ['rujukan' => 'SURAT RUJUKAN', 'kematian' => 'SURAT KETERANGAN KEMATIAN', 'aps' => 'PERNYATAAN PULANG ATAS PERMINTAAN SENDIRI (APS)'][$doc] }}</h1>
<table>
    <tr><td>Nama pasien</td><td>: {{ $p->name }}</td></tr>
    <tr><td>No. RM</td><td>: {{ $p->mrn }}</td></tr>
    <tr><td>Jenis kelamin / umur</td><td>: {{ $p->sex }} / {{ $p->age }} th</td></tr>
    <tr><td>Tiket IGD</td><td>: {{ $case->ticket }}, datang {{ $case->arrived_at->format('d/m/Y H.i') }}</td></tr>
    @if($doc === 'rujukan')
        <tr><td>Kepada</td><td>: {{ $d['hospital'] }}</td></tr>
        <tr><td>Alasan rujukan</td><td>: {{ $d['reason'] }}</td></tr>
        <tr><td>Diagnosa</td><td>: {{ collect($c?->diagnoses)->map(fn ($x) => trim(($x['icd10'] ?? '').' '.($x['name'] ?? '')))->join('; ') }}</td></tr>
        <tr><td>Tindakan/terapi</td><td>: {{ $c?->plan }}</td></tr>
    @elseif($doc === 'kematian')
        <tr><td>Waktu meninggal</td><td>: {{ \Illuminate\Support\Carbon::parse($d['time_of_death'])->format('d/m/Y H.i') }}</td></tr>
        <tr><td>Sebab</td><td>: {{ $d['cause'] }}</td></tr>
    @else
        <tr><td>Alasan</td><td>: {{ $d['reason'] }}</td></tr>
        <tr><td>Penanggung jawab</td><td>: {{ $d['responsible'] }}</td></tr>
    @endif
</table>
@if($doc === 'aps')<p>Saya yang bertanda tangan di bawah ini menyatakan menolak tindakan/perawatan lanjutan yang dianjurkan dokter dan meminta pasien pulang atas permintaan sendiri. Segala akibat dari keputusan ini menjadi tanggung jawab saya.</p>@endif
<div class="sign">
    @if($doc === 'aps')<div>Penanggung jawab<br><br><br>( {{ $d['responsible'] }} )</div>@endif
    <div>{{ now()->format('d/m/Y') }}<br>Dokter jaga IGD<br><br><br>( {{ $case->doctor?->name }} )</div>
</div>
<button onclick="window.print()">Cetak</button>
</body></html>
