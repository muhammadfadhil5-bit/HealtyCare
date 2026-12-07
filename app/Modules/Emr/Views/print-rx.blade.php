<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Resep</title><style>body{font-family:sans-serif;max-width:680px;margin:2rem auto;font-size:14px}hr{margin:12px 0}@media print{button{display:none}}</style></head><body>
<button onclick="window.print()">Cetak</button><h2>{{ $outlet->name ?? 'Klinik' }}</h2><div>Resep · {{ $visit->visit_date->format('d M Y') }} · Antrian {{ $visit->queue_code }}</div><hr>
<div><b>{{ $visit->patient->name }}</b> ({{ $visit->patient->mrn }})@if($visit->patient->allergies) · Alergi: {{ $visit->patient->allergies }}@endif</div><hr>
@forelse($c->prescriptions ?? [] as $i => $r)<div style="margin-bottom:8px"><b>R/ {{ $r['drug_name'] }}</b> &nbsp; No. {{ $r['qty'] ?? '-' }}<br><span>{{ $r['dosage'] ?? '' }} {{ $r['instruction'] ?? '' }}</span></div>@empty<div>Tidak ada resep.</div>@endforelse
<hr><div style="text-align:right">dr. {{ $visit->doctor->name ?? '-' }}</div></body></html>
