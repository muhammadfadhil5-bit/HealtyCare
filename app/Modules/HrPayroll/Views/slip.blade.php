<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Slip Gaji {{ $slip->period }}</title>
<style>body{font-family:sans-serif;max-width:640px;margin:2rem auto;font-size:14px}table{width:100%;border-collapse:collapse}td{padding:4px 0}.r{text-align:right}hr{margin:12px 0}@media print{button{display:none}}</style></head><body>
<button onclick="window.print()">Cetak</button><h2>Slip Gaji — {{ $slip->period }}</h2><div>{{ $emp->name ?? '' }} · NIP {{ $emp->nip ?? '-' }} · {{ $emp->position ?? '' }}</div><hr>
<pre style="font-family:inherit;white-space:pre-wrap">{{ $slip->detail }}</pre><hr>
<table><tr><td>Bruto</td><td class="r">Rp {{ number_format($slip->gross, 0, ',', '.') }}</td></tr><tr><td>Potongan</td><td class="r">Rp {{ number_format($slip->deductions, 0, ',', '.') }}</td></tr><tr><td><b>Diterima (netto)</b></td><td class="r"><b>Rp {{ number_format($slip->net, 0, ',', '.') }}</b></td></tr></table>
<p style="color:#666;font-size:12px">PPh 21 memakai TER bulanan (PMK 168/2023); masa Desember dihitung setahun.</p></body></html>
