<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Surat Keterangan Sakit</title><style>body{font-family:sans-serif;max-width:680px;margin:2rem auto;font-size:14px}hr{margin:12px 0}@media print{button{display:none}}</style></head><body>
<button onclick="window.print()">Cetak</button><h2 style="text-align:center">SURAT KETERANGAN SAKIT</h2><div style="text-align:center">{{ $outlet->name ?? 'Klinik' }}</div><hr>
<p>Yang bertanda tangan di bawah ini menerangkan bahwa:</p>
<table><tr><td width="120">Nama</td><td>: {{ $visit->patient->name }}</td></tr><tr><td>Tgl lahir</td><td>: {{ $visit->patient->birth_date?->format('d M Y') }}</td></tr><tr><td>No. RM</td><td>: {{ $visit->patient->mrn }}</td></tr></table>
<p>Berdasarkan pemeriksaan pada {{ $visit->visit_date->format('d M Y') }}, yang bersangkutan perlu beristirahat selama <b>{{ $days }} ({{ $days }}) hari</b>, mulai {{ $visit->visit_date->format('d M Y') }} sampai {{ $visit->visit_date->copy()->addDays($days - 1)->format('d M Y') }}.</p>
<p style="margin-top:48px;text-align:right">dr. {{ $visit->doctor->name ?? '-' }}</p></body></html>
